<?php

namespace App\Http\Controllers;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\PixelforgeEvent;
use App\Repositories\GenerationRepository;
use App\Services\Money;
use App\Services\PixelforgeClient;
use App\Services\WalletService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController
{
    public function index(Request $request, PixelforgeClient $client, GenerationRepository $generations): Response
    {
        $pricing = null;
        try {
            $pricing = $client->pricing();
        } catch (\Throwable $e) {
            report($e);
        }
        $requestedStatus = $request->query('status');
        $filter = is_string($requestedStatus) ? GenerationStatus::tryFrom($requestedStatus) : null;
        if ($filter === GenerationStatus::Submitting) {
            $filter = GenerationStatus::Queued;
        }
        $items = $generations->pageForUser($request->user(), $filter, max(1, $request->integer('page', 1)));
        foreach ($items as $item) {
            if (! $item->provider_id || $item->status->isTerminal()) {
                continue;
            }
            if ($item->last_polled_at && \Illuminate\Support\Facades\Date::parse($item->last_polled_at)->gt(now()->subSeconds(15))) {
                continue;
            }
            $item->update(['last_polled_at' => now()]);
            try {
                $this->applySnapshot($item, $client->retrieve($item->provider_id));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return Inertia::render('Studio', [
            'pricing' => $pricing,
            'statusFilters' => GenerationStatus::filterValues(),
            'generations' => $items->getCollection()->map(fn($g) => $this->present($g))->values(),
            'selectedStatus' => $filter ? $filter->value : 'all',
            'pagination' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function store(Request $request, PixelforgeClient $client, GenerationRepository $generations, WalletService $wallet): RedirectResponse
    {
        $data = $request->validate([
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', 'in:1024x1024,1536x1024,1024x1536'],
            'quality' => ['required', 'in:low,medium,high'],
            'reference_images' => ['nullable', 'array', 'max:4'],
            'reference_images.*' => ['required', 'url:http,https'],
            'request_key' => ['required', 'uuid'],
        ]);

        try {
            $prices = $client->pricing();
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Pixelforge pricing is unavailable. Please try again shortly.');
        }
        $rates = $prices['rates'];
        $tokens = $prices['tokens'];
        $textTokens = (int) ceil(mb_strlen($data['prompt']) / ($tokens['characters_per_text_token'] ?? 4));
        $reasoning = $tokens['reasoning'][$data['quality']];
        $output = $tokens['output'][$data['quality']][$data['size']];
        $usageEstimate = [
            'input_text_tokens' => (int) ceil($textTokens * (1 + ($tokens['text_token_variance'] ?? 0.15))),
            'input_image_tokens' => count($data['reference_images'] ?? []) * (int) $tokens['per_reference_image'],
            'output_tokens' => (int) $output,
            'reasoning_tokens' => (int) ceil(((int) $reasoning['min'] + (int) $reasoning['max']) / 2),
        ];
        $estimate = Money::providerNanos($usageEstimate, $rates);
        $generation = $generations->firstOrCreate($data['request_key'], [
            'user_id' => $request->user()->id,
            'status' => 'submitting', 'prompt' => $data['prompt'], 'size' => $data['size'], 'quality' => $data['quality'],
            'reference_images' => $data['reference_images'] ?? [], 'rates' => $rates, 'estimated_provider_nanos' => $estimate,
        ]);
        if ($generation->user_id !== $request->user()->id) {
            abort(409, 'This request key has already been used.');
        }
        $rejectedCodes = [
            'invalid_api_key', 'validation_failed', 'content_policy_violation', 'not_found',
            'idempotency_key_reused', 'rate_limit_exceeded', 'concurrency_limit_exceeded',
            'daily_limit_exceeded', 'overloaded',
        ];
        if ($generation->status === GenerationStatus::Failed && ! $generation->provider_id && in_array($generation->error_code, $rejectedCodes, true)) {
            $generation->update(['status' => 'submitting', 'error_code' => null, 'error_message' => null]);
        }
        if ($generation->provider_id || $generation->status !== GenerationStatus::Submitting) {
            return redirect('/studio');
        }

        $maximumUsage = [...$usageEstimate, 'reasoning_tokens' => (int) $reasoning['max']];
        $reservation = Money::providerNanos($maximumUsage, $rates) * 125;
        if (! $wallet->reserve($generation, $reservation)) {
            return back()->with('error', 'Not enough available credits. Buy credits or choose a smaller image.');
        }

        try {
            $response = $client->create([
                'prompt' => $data['prompt'], 'size' => $data['size'], 'quality' => $data['quality'],
                'reference_images' => $data['reference_images'] ?? [], 'metadata' => ['local_generation_id' => $generation->id],
            ], $generation->id);
            DB::transaction(function () use ($generation, $response, $generations) {
                $locked = $generations->findForUpdate($generation->id);
                if (! $locked) {
                    throw new ModelNotFoundException();
                }
                $locked->provider_id = $response['id'];
                if ($locked->status === GenerationStatus::Submitting) {
                    $locked->status = $response['status'];
                }
                $locked->save();
                PixelforgeEvent::whereNull('processed_at')->where('payload->data->object->metadata->local_generation_id', $generation->id)
                    ->get()->each(fn($event) => resolve(PixelforgeWebhookController::class)->apply($event, $generations));
            });
        } catch (ConnectionException $e) {
            report($e);

            return back()->with('error', 'Pixelforge did not confirm the request. Submit again to safely retry it.')->with('retry_same_key', true);
        } catch (RequestException $e) {
            report($e);
            $generation->refresh();
            $code = $e->response->json('error.code');
            if (! $generation->provider_id && in_array($code, $rejectedCodes, true)) {
                DB::transaction(function () use ($generation, $code, $wallet) {
                    $locked = Generation::query()->lockForUpdate()->findOrFail($generation->id);
                    if (! $locked->provider_id) {
                        $wallet->finish($locked, [
                            'status' => 'failed', 'provider_cost_nanos' => 0, 'user_charge_picos' => 0,
                            'error_code' => $code, 'error_message' => 'Pixelforge did not accept this request. No charge was applied.',
                        ]);
                    }
                });
            }

            $retryAfter = (int) $e->response->header('Retry-After');
            if ($code === 'overloaded' && $retryAfter === 0) {
                $retryAfter = 2;
            }
            if ($code === 'concurrency_limit_exceeded' && $retryAfter === 0) {
                $retryAfter = 5;
            }

            return back()->with('error', 'Pixelforge rejected the request. Review the prompt and retry.')
                ->with('retry_same_key', false)->with('retry_after', min(60, $retryAfter));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Pixelforge did not confirm the request. Submit again to safely retry it.')->with('retry_same_key', true);
        }

        return redirect('/studio');
    }

    public function show(Request $request, string $id, PixelforgeClient $client): JsonResponse
    {
        $generation = Generation::query()->where('user_id', $request->user()->id)->findOrFail($id);

        if ($generation->status === GenerationStatus::Succeeded && $generation->provider_id) {
            try {
                $snapshot = $client->retrieve($generation->provider_id);
                if (($snapshot['id'] ?? null) === $generation->provider_id && ($snapshot['status'] ?? null) === 'succeeded') {
                    $generation->update([
                        'image_url' => $snapshot['image_url'] ?? $generation->image_url,
                        'image_url_expires_at' => $snapshot['image_url_expires_at'] ?? $generation->image_url_expires_at,
                    ]);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json($this->present($generation));
    }

    private function present(Generation $g): array
    {
        return [
            'id' => $g->id, 'prompt' => $g->prompt, 'size' => $g->size, 'quality' => $g->quality,
            'status' => $g->status->value, 'image_url' => $g->image_url,
            'provider_id' => $g->provider_id, 'reference_images' => $g->reference_images ?? [],
            'usage' => $g->usage, 'rates' => $g->rates, 'error_code' => $g->error_code,
            'image_url_expires_at' => $g->image_url_expires_at?->toIso8601String(),
            'completed_at' => $g->completed_at?->toIso8601String(),
            'estimated_charge' => $g->estimated_charge, 'provider_cost' => $g->provider_cost,
            'user_charge' => $g->user_charge, 'error_message' => $g->error_message,
            'created_at' => $g->created_at->toIso8601String(),
        ];
    }

    private function applySnapshot(Generation $generation, array $item): void
    {
        DB::transaction(function () use ($generation, $item) {
            $locked = Generation::query()->lockForUpdate()->findOrFail($generation->id);
            $this->applyLockedSnapshot($locked, $item);
            $generation->refresh();
        });
    }

    private function applyLockedSnapshot(Generation $generation, array $item): void
    {
        $status = $item['status'] ?? null;
        if ($generation->status->isTerminal()) {
            return;
        }
        if ($status === 'processing' && $generation->status->canStartProcessing()) {
            $generation->update(['status' => 'processing']);

            return;
        }
        if (! in_array($status, ['succeeded', 'failed'], true)) {
            return;
        }
        $fields = ['status' => $status, 'completed_at' => $item['completed_at'] ?? now()];
        if ($status === 'succeeded') {
            $usage = $item['usage'] ?? [];
            $rates = $item['rates'] ?? $generation->rates ?? [];
            $cost = Money::providerNanos($usage, $rates);
            $fields += [
                'usage' => $usage, 'rates' => $rates, 'provider_cost_nanos' => $cost,
                'user_charge_picos' => $cost * 125, 'image_url' => $item['image_url'] ?? null,
                'image_url_expires_at' => $item['image_url_expires_at'] ?? null,
            ];
        } else {
            $fields += ['provider_cost_nanos' => 0, 'user_charge_picos' => 0,
                'error_code' => $item['error']['code'] ?? 'generation_failed',
                'error_message' => $item['error']['message'] ?? 'Generation failed. No charge was applied.'];
        }
        resolve(WalletService::class)->finish($generation, $fields);
    }
}
