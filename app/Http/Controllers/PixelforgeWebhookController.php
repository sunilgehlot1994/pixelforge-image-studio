<?php

namespace App\Http\Controllers;

use App\Models\PixelforgeEvent;
use App\Repositories\GenerationRepository;
use App\Services\Money;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class PixelforgeWebhookController
{
    public function __invoke(Request $request, GenerationRepository $generations): Response
    {
        $raw = $request->getContent();
        $parts = [];
        foreach (explode(',', (string) $request->header('Pixelforge-Signature')) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $parts[$key] = $value;
        }
        $time = (int) ($parts['t'] ?? 0);
        $expected = hash_hmac('sha256', $time . '.' . $raw, (string) config('services.pixelforge.webhook_secret'));
        if (! config('services.pixelforge.webhook_secret') || ! $time || abs(time() - $time) > 300 || ! hash_equals($expected, $parts['v1'] ?? '')) {
            return response('Invalid signature', 400);
        }
        $payload = json_decode($raw, true);
        if (! is_array($payload) || empty($payload['id']) || empty($payload['type'])) {
            return response('Invalid event', 400);
        }
        DB::transaction(function () use ($payload, $generations) {
            $inserted = DB::table('pixelforge_events')->insertOrIgnore([
                'event_id' => $payload['id'], 'payload' => json_encode($payload), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($inserted) {
                $this->apply(PixelforgeEvent::find($payload['id']), $generations);
            }
        });

        return response()->noContent();
    }

    public function apply(?PixelforgeEvent $event, GenerationRepository $generations): void
    {
        if (! $event || $event->processed_at) {
            return;
        }
        $payload = $event->payload;
        $item = $payload['data']['object'] ?? [];
        $localId = $item['metadata']['local_generation_id'] ?? null;
        if (! $localId) {
            return;
        }
        $generation = $generations->findForUpdate($localId);
        if (! $generation) {
            return;
        }
        $status = $item['status'] ?? null;
        if (in_array($status, ['succeeded', 'failed'], true)) {
            if (! $generation->status->isTerminal()) {
                $fields = ['status' => $status, 'completed_at' => $item['completed_at'] ?? now(), 'provider_id' => $item['id'] ?? $generation->provider_id];
                if ($status === 'succeeded') {
                    $usage = $item['usage'] ?? [];
                    $rates = $item['rates'] ?? $generation->rates ?? [];
                    $cost = Money::providerNanos($usage, $rates);
                    $fields += [
                        'usage' => $usage, 'rates' => $rates, 'provider_cost_nanos' => $cost,
                        'user_charge_picos' => $cost * 125,
                        'image_url' => $item['image_url'] ?? null,
                        'image_url_expires_at' => $item['image_url_expires_at'] ?? null,
                    ];
                } else {
                    $fields += ['provider_cost_nanos' => 0, 'user_charge_picos' => 0,
                        'error_code' => $item['error']['code'] ?? 'generation_failed',
                        'error_message' => $item['error']['message'] ?? 'Generation failed. No charge was applied.'];
                }
                resolve(WalletService::class)->finish($generation, $fields);
            }
        } elseif ($status === 'processing' && $generation->status->canStartProcessing()) {
            $generation->update(['provider_id' => $item['id'] ?? $generation->provider_id, 'status' => 'processing']);
        }
        $event->update(['generation_id' => $generation->id, 'processed_at' => now()]);
    }
}
