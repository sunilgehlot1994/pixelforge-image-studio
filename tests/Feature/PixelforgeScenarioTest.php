<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\PixelforgeEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PixelforgeScenarioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.pixelforge.webhook_secret' => 'scenario-secret']);
    }

    /** @return array<string, array{string, string, int, int}> */
    public static function rejectedPrompts(): array
    {
        return [
            'blocked' => ['[blocked] A landscape', 'content_policy_violation', 400, 0],
            'overloaded' => ['[overloaded] A landscape', 'overloaded', 503, 2],
            'case insensitive marker forwarded' => ['[BLOCKED] A landscape', 'content_policy_violation', 400, 0],
        ];
    }

    #[DataProvider('rejectedPrompts')]
    public function test_provider_rejections_do_not_charge(string $prompt, string $code, int $status, int $retryAfter): void
    {
        $this->fakeProvider(Http::response(['error' => ['code' => $code]], $status));

        $this->submit($prompt)->assertSessionHas('retry_after', $retryAfter);

        $generation = Generation::firstOrFail();
        self::assertSame('failed', $generation->status->value);
        self::assertSame($code, $generation->error_code);
        self::assertSame(0, $generation->provider_cost_nanos);
        self::assertSame(0, $generation->user_charge_picos);
        $this->assertPromptSent($prompt);
    }

    public function test_a_slow_generation_remains_uncharged_until_it_completes(): void
    {
        $this->fakeProvider(Http::response(['id' => 'gen_slow', 'status' => 'queued'], 202));
        $this->submit('[slow] A mountain')->assertRedirect('/studio');
        $generation = Generation::firstOrFail();
        $this->assertPromptSent('[slow] A mountain');
        self::assertSame('queued', $generation->status->value);

        $this->event($generation, 'evt_processing', 'processing')->assertNoContent();
        $generation->refresh();
        self::assertSame('processing', $generation->status->value);
        self::assertNull($generation->user_charge_picos);

        $this->event($generation, 'evt_complete', 'succeeded')->assertNoContent();
        $generation->refresh();
        self::assertSame('succeeded', $generation->status->value);
        self::assertSame(150, $generation->provider_cost_nanos);
        self::assertSame(18_750, $generation->user_charge_picos);
    }

    public function test_a_forced_failure_after_acceptance_is_free(): void
    {
        $this->fakeProvider(Http::response(['id' => 'gen_fail', 'status' => 'queued'], 202));
        $this->submit('[fail] A mountain')->assertRedirect('/studio');
        $generation = Generation::firstOrFail();
        $this->assertPromptSent('[fail] A mountain');

        $this->event($generation, 'evt_failed', 'failed')->assertNoContent();
        $generation->refresh();
        self::assertSame('failed', $generation->status->value);
        self::assertSame(0, $generation->provider_cost_nanos);
        self::assertSame(0, $generation->user_charge_picos);
        self::assertSame('generation_failed', $generation->error_code);
    }

    public function test_duplicate_delivery_does_not_charge_twice_or_regress_state(): void
    {
        $this->fakeProvider(Http::response(['id' => 'gen_duplicate', 'status' => 'queued'], 202));
        $this->submit('[duplicate] A mountain')->assertRedirect('/studio');
        $generation = Generation::firstOrFail();
        $this->assertPromptSent('[duplicate] A mountain');

        $this->event($generation, 'evt_duplicate', 'succeeded')->assertNoContent();
        $this->event($generation, 'evt_duplicate', 'succeeded')->assertNoContent();
        $this->event($generation, 'evt_late_processing', 'processing')->assertNoContent();

        $generation->refresh();
        self::assertSame('succeeded', $generation->status->value);
        self::assertSame(150, $generation->provider_cost_nanos);
        self::assertSame(18_750, $generation->user_charge_picos);
        self::assertSame(2, PixelforgeEvent::count());
    }

    private function fakeProvider(mixed $response): void
    {
        Http::fake([
            'pixelforge.promptedit.dev/v1/pricing' => Http::response([
                'rates' => ['input_text_tokens' => '0.01', 'input_image_tokens' => '0.02', 'output_tokens' => '0.03', 'reasoning_tokens' => '0.04'],
                'tokens' => [
                    'text_token_variance' => 0.15,
                    'per_reference_image' => 10,
                    'reasoning' => ['medium' => ['min' => 2, 'max' => 2]],
                    'output' => ['medium' => ['1024x1024' => 3]],
                ],
            ]),
            'pixelforge.promptedit.dev/v1/generations' => $response,
        ]);
    }

    private function submit(string $prompt): TestResponse
    {
        return $this->actingAs(User::factory()->create())->from('/studio')->post('/generations', [
            'prompt' => $prompt,
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'request_key' => (string) Str::uuid(),
        ]);
    }

    private function assertPromptSent(string $prompt): void
    {
        Http::assertSent(fn($request) => $request->method() === 'POST'
            && $request->url() === 'https://pixelforge.promptedit.dev/v1/generations'
            && $request['prompt'] === $prompt);
    }

    private function event(Generation $generation, string $id, string $status): TestResponse
    {
        $raw = json_encode([
            'id' => $id,
            'type' => 'generation.' . $status,
            'data' => ['object' => [
                'id' => $generation->provider_id,
                'status' => $status,
                'metadata' => ['local_generation_id' => $generation->id],
                'usage' => ['input_text_tokens' => 2, 'input_image_tokens' => 0, 'output_tokens' => 3, 'reasoning_tokens' => 1],
                'rates' => ['input_text_tokens' => '0.01', 'input_image_tokens' => '0.02', 'output_tokens' => '0.03', 'reasoning_tokens' => '0.04'],
            ]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $raw, 'scenario-secret');

        return $this->call('POST', '/webhooks/pixelforge', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $raw);
    }
}
