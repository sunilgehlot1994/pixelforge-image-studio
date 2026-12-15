<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class GenerationSubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_signed_in_user_can_submit_a_generation_and_reuse_its_idempotency_key(): void
    {
        Http::fake([
            'pixelforge.promptedit.dev/v1/pricing' => Http::response($this->pricing()),
            'pixelforge.promptedit.dev/v1/generations' => Http::response(['id' => 'gen_123', 'status' => 'queued'], 202),
        ]);
        $user = User::factory()->create();
        $key = (string) Str::uuid();
        $payload = $this->validPayload($key);

        $this->actingAs($user)->post('/generations', $payload)->assertRedirect('/studio');
        $this->post('/generations', $payload)->assertRedirect('/studio');

        $generation = Generation::firstOrFail();
        self::assertSame($key, $generation->id);
        self::assertSame($user->id, $generation->user_id);
        self::assertSame('gen_123', $generation->provider_id);
        self::assertSame('queued', $generation->status->value);
        self::assertSame(240, $generation->estimated_provider_nanos);

        Http::assertSentCount(3);
        Http::assertSent(fn($request) => $request->url() === 'https://pixelforge.promptedit.dev/v1/generations'
            && $request->hasHeader('Idempotency-Key', $key));
    }

    public function test_generation_submission_requires_authentication(): void
    {
        $this->post('/generations', $this->validPayload((string) Str::uuid()))
            ->assertRedirect('/login');
    }

    public function test_generation_submission_rejects_invalid_size_and_reference_urls(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/studio')->post('/generations', [
            ...$this->validPayload((string) Str::uuid()),
            'size' => '300x300',
            'reference_images' => ['javascript:alert(1)'],
        ])->assertRedirect('/studio')->assertSessionHasErrors(['size', 'reference_images.0']);
    }

    public function test_another_user_cannot_reuse_an_existing_request_key(): void
    {
        Http::fake([
            'pixelforge.promptedit.dev/v1/pricing' => Http::response($this->pricing()),
            'pixelforge.promptedit.dev/v1/generations' => Http::response(['id' => 'gen_123', 'status' => 'queued'], 202),
        ]);
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $payload = $this->validPayload((string) Str::uuid());

        $this->actingAs($owner)->post('/generations', $payload)->assertRedirect('/studio');
        $this->actingAs($otherUser)->post('/generations', $payload)->assertStatus(409);

        self::assertDatabaseCount('generations', 1);
    }

    public function test_a_provider_rejection_is_recorded_without_charging_the_user(): void
    {
        Http::fake([
            'pixelforge.promptedit.dev/v1/pricing' => Http::response($this->pricing()),
            'pixelforge.promptedit.dev/v1/generations' => Http::response([
                'error' => ['code' => 'validation_failed'],
            ], 422),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)->from('/studio')->post('/generations', $this->validPayload((string) Str::uuid()))
            ->assertRedirect('/studio')->assertSessionHas('error');

        $generation = Generation::firstOrFail();
        self::assertSame('failed', $generation->status->value);
        self::assertSame(0, $generation->provider_cost_nanos);
        self::assertSame(0, $generation->user_charge_picos);
        self::assertSame('validation_failed', $generation->error_code);
    }

    /** @return array<string, mixed> */
    private function validPayload(string $key): array
    {
        return [
            'prompt' => 'A mountain at sunrise',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'request_key' => $key,
        ];
    }

    /** @return array<string, mixed> */
    private function pricing(): array
    {
        return [
            'rates' => [
                'input_text_tokens' => '0.01', 'input_image_tokens' => '0.02',
                'output_tokens' => '0.03', 'reasoning_tokens' => '0.04',
            ],
            'tokens' => [
                'text_token_variance' => 0.15,
                'per_reference_image' => 10,
                'reasoning' => ['low' => ['min' => 2, 'max' => 2], 'medium' => ['min' => 2, 'max' => 2], 'high' => ['min' => 2, 'max' => 2]],
                'output' => [
                    'low' => ['1024x1024' => 3, '1536x1024' => 3, '1024x1536' => 3],
                    'medium' => ['1024x1024' => 3, '1536x1024' => 3, '1024x1536' => 3],
                    'high' => ['1024x1024' => 3, '1536x1024' => 3, '1024x1536' => 3],
                ],
            ],
        ];
    }
}
