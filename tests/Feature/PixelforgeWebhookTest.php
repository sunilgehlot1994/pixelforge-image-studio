<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\PixelforgeEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class PixelforgeWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.pixelforge.webhook_secret' => 'test-webhook-secret']);
    }

    public function test_a_signed_success_event_records_cost_and_is_idempotent(): void
    {
        $generation = $this->generation();
        $payload = [
            'id' => 'evt_success_1',
            'type' => 'generation.succeeded',
            'data' => ['object' => [
                'id' => 'provider_123',
                'status' => 'succeeded',
                'metadata' => ['local_generation_id' => $generation->id],
                'usage' => ['input_text_tokens' => 2, 'input_image_tokens' => 0, 'output_tokens' => 3, 'reasoning_tokens' => 1],
                'rates' => ['input_text_tokens' => '0.01', 'input_image_tokens' => '0.02', 'output_tokens' => '0.03', 'reasoning_tokens' => '0.04'],
                'image_url' => 'https://images.example.test/result.png',
            ]],
        ];

        $this->sendSignedEvent($payload)->assertNoContent();
        $this->sendSignedEvent($payload)->assertNoContent();

        $generation->refresh();
        self::assertSame('succeeded', $generation->status->value);
        self::assertSame('provider_123', $generation->provider_id);
        self::assertSame(150, $generation->provider_cost_nanos);
        self::assertSame(18_750, $generation->user_charge_picos);
        self::assertSame('https://images.example.test/result.png', $generation->image_url);
        self::assertSame(1, PixelforgeEvent::count());
        self::assertNotNull(PixelforgeEvent::firstOrFail()->processed_at);
    }

    public function test_an_invalid_or_expired_signature_is_rejected(): void
    {
        $payload = ['id' => 'evt_bad', 'type' => 'generation.failed'];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = time() - 301;
        $signature = hash_hmac('sha256', $timestamp . '.' . $raw, 'test-webhook-secret');

        $this->call('POST', '/webhooks/pixelforge', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $raw)->assertBadRequest();

        self::assertDatabaseCount('pixelforge_events', 0);
    }

    public function test_failed_generation_events_apply_no_charge(): void
    {
        $generation = $this->generation();
        $payload = [
            'id' => 'evt_failed_1',
            'type' => 'generation.failed',
            'data' => ['object' => [
                'id' => 'provider_123',
                'status' => 'failed',
                'metadata' => ['local_generation_id' => $generation->id],
                'error' => ['code' => 'content_policy_violation', 'message' => 'Prompt rejected.'],
            ]],
        ];

        $this->sendSignedEvent($payload)->assertNoContent();

        $generation->refresh();
        self::assertSame('failed', $generation->status->value);
        self::assertSame(0, $generation->provider_cost_nanos);
        self::assertSame(0, $generation->user_charge_picos);
        self::assertSame('content_policy_violation', $generation->error_code);
    }

    public function test_a_late_failure_event_cannot_overwrite_a_completed_success(): void
    {
        $generation = $this->generation();
        $generation->update(['status' => 'succeeded', 'provider_cost_nanos' => 150, 'user_charge_picos' => 18_750]);
        $payload = [
            'id' => 'evt_late_failure',
            'type' => 'generation.failed',
            'data' => ['object' => [
                'id' => 'provider_123',
                'status' => 'failed',
                'metadata' => ['local_generation_id' => $generation->id],
                'error' => ['code' => 'late_error', 'message' => 'Late failure update'],
            ]],
        ];

        $this->sendSignedEvent($payload)->assertNoContent();

        $generation->refresh();
        self::assertSame('succeeded', $generation->status->value);
        self::assertSame(150, $generation->provider_cost_nanos);
        self::assertSame(18_750, $generation->user_charge_picos);
    }

    private function generation(): Generation
    {
        return Generation::create([
            'user_id' => User::factory()->create()->id,
            'status' => 'queued',
            'prompt' => 'An abstract landscape',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'rates' => [],
            'estimated_provider_nanos' => 100,
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function sendSignedEvent(array $payload): TestResponse
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $raw, 'test-webhook-secret');

        return $this->call('POST', '/webhooks/pixelforge', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $raw);
    }
}
