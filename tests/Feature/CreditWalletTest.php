<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CreditWalletTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_adds_fake_credits_and_records_the_purchase(): void
    {
        $user = User::factory()->create(['balance_units' => 0]);
        $this->actingAs($user)->from('/studio')->post('/credits/buy')->assertRedirect('/studio');
        self::assertSame(1_000_000_000_000, $user->fresh()->balance_units);
        $this->assertDatabaseHas('credit_purchases', ['user_id' => $user->id, 'amount_units' => 1_000_000_000_000]);
    }

    public function test_insufficient_balance_blocks_provider_submission(): void
    {
        $user = User::factory()->create(['balance_units' => 0]);
        $this->fakeProvider();
        $this->submit($user)->assertSessionHas('error');
        Http::assertNotSent(fn($request) => $request->method() === 'POST');
        self::assertSame('insufficient_balance', Generation::firstOrFail()->error_code);
        self::assertSame(0, $user->fresh()->reserved_units);
    }

    public function test_success_settles_once_and_releases_the_unused_reservation(): void
    {
        config(['services.pixelforge.webhook_secret' => 'wallet-test']);
        $user = User::factory()->create(['balance_units' => 100_000]);
        $this->fakeProvider();
        $this->submit($user)->assertRedirect('/studio');
        $generation = Generation::firstOrFail();
        self::assertSame(23_750, $generation->reserved_units);
        self::assertSame(100_000, $user->fresh()->balance_units);
        self::assertSame(23_750, $user->fresh()->reserved_units);

        $this->deliver($generation, 'succeeded', 'evt_wallet')->assertNoContent();
        $this->deliver($generation, 'succeeded', 'evt_wallet')->assertNoContent();
        $this->deliver($generation, 'failed', 'evt_late')->assertNoContent();
        self::assertSame(81_250, $user->fresh()->balance_units);
        self::assertSame(0, $user->fresh()->reserved_units);
        self::assertSame(0, $generation->fresh()->reserved_units);
    }

    public function test_failure_releases_credits_without_charging(): void
    {
        config(['services.pixelforge.webhook_secret' => 'wallet-test']);
        $user = User::factory()->create(['balance_units' => 100_000]);
        $this->fakeProvider();
        $this->submit($user)->assertRedirect('/studio');
        $this->deliver(Generation::firstOrFail(), 'failed', 'evt_failed')->assertNoContent();
        self::assertSame(100_000, $user->fresh()->balance_units);
        self::assertSame(0, $user->fresh()->reserved_units);
    }

    public function test_pending_reservations_prevent_a_second_submission(): void
    {
        $user = User::factory()->create(['balance_units' => 30_000]);
        $this->fakeProvider();
        $this->submit($user)->assertRedirect('/studio');
        $this->submit($user)->assertSessionHas('error');
        Http::assertSentCount(3); // Two pricing requests and one generation request.
        self::assertSame(23_750, $user->fresh()->reserved_units);
    }

    public function test_pricing_outage_does_not_reserve_or_submit(): void
    {
        $user = User::factory()->create(['balance_units' => 100_000]);
        Http::fake(['pixelforge.promptedit.dev/v1/pricing' => Http::response([], 503)]);
        $this->submit($user)->assertSessionHas('error');
        self::assertSame(0, $user->fresh()->reserved_units);
        self::assertSame(100_000, $user->fresh()->balance_units);
        self::assertSame(0, Generation::count());
    }

    private function fakeProvider(): void
    {
        Http::fake([
            'pixelforge.promptedit.dev/v1/pricing' => Http::response([
                'rates' => ['input_text_tokens' => '0.01', 'input_image_tokens' => '0.02', 'output_tokens' => '0.03', 'reasoning_tokens' => '0.04'],
                'tokens' => ['characters_per_text_token' => 4, 'text_token_variance' => 0.15, 'per_reference_image' => 10,
                    'reasoning' => ['medium' => ['min' => 0, 'max' => 2]], 'output' => ['medium' => ['1024x1024' => 3]]],
            ]),
            'pixelforge.promptedit.dev/v1/generations' => Http::response(['id' => 'gen_wallet', 'status' => 'queued'], 202),
        ]);
    }

    private function submit(User $user): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->from('/studio')->post('/generations', [
            'prompt' => 'A', 'size' => '1024x1024', 'quality' => 'medium',
            'reference_images' => [], 'request_key' => (string) Str::uuid(),
        ]);
    }

    private function deliver(Generation $generation, string $status, string $eventId): \Illuminate\Testing\TestResponse
    {
        $raw = json_encode([
            'id' => $eventId, 'type' => 'generation.' . $status,
            'data' => ['object' => [
                'id' => 'gen_wallet', 'status' => $status, 'metadata' => ['local_generation_id' => $generation->id],
                'usage' => ['input_text_tokens' => 2, 'input_image_tokens' => 0, 'output_tokens' => 3, 'reasoning_tokens' => 1],
                'rates' => ['input_text_tokens' => '0.01', 'input_image_tokens' => '0.02', 'output_tokens' => '0.03', 'reasoning_tokens' => '0.04'],
            ]],
        ], JSON_THROW_ON_ERROR);
        $time = time();
        $signature = hash_hmac('sha256', $time . '.' . $raw, 'wallet-test');

        return $this->call('POST', '/webhooks/pixelforge', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_PIXELFORGE_SIGNATURE' => "t={$time},v1={$signature}",
        ], $raw);
    }
}
