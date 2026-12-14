<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StudioLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_studio_only_displays_the_signed_in_users_generations(): void
    {
        Http::fake(['pixelforge.promptedit.dev/v1/pricing' => Http::response(['rates' => [], 'tokens' => []])]);
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $ownGeneration = $this->generationFor($user, 'My image prompt');
        $this->generationFor($otherUser, 'Another user prompt');

        $this->actingAs($user)->get('/studio')->assertOk()->assertInertia(fn(Assert $page) => $page
            ->component('Studio')
            ->has('generations', 1)
            ->where('generations.0.id', $ownGeneration->id)
            ->where('generations.0.prompt', 'My image prompt'));
    }

    public function test_the_studio_refreshes_an_in_progress_generation_and_records_its_final_charge(): void
    {
        Http::fake([
            'pixelforge.promptedit.dev/v1/pricing' => Http::response(['rates' => [], 'tokens' => []]),
            'pixelforge.promptedit.dev/v1/generations/provider_123' => Http::response([
                'id' => 'provider_123',
                'status' => 'succeeded',
                'usage' => ['input_text_tokens' => 2, 'input_image_tokens' => 0, 'output_tokens' => 3, 'reasoning_tokens' => 1],
                'rates' => ['input_text_tokens' => '0.01', 'input_image_tokens' => '0.02', 'output_tokens' => '0.03', 'reasoning_tokens' => '0.04'],
                'image_url' => 'https://images.example.test/result.png',
            ]),
        ]);
        $user = User::factory()->create();
        $generation = $this->generationFor($user, 'My image prompt');
        $generation->update(['provider_id' => 'provider_123']);

        $this->actingAs($user)->get('/studio')->assertOk()->assertInertia(fn(Assert $page) => $page
            ->component('Studio')
            ->where('generations.0.status', 'succeeded')
            ->where('generations.0.provider_cost', '0.000000150')
            ->where('generations.0.user_charge', '0.00000018750')
            ->where('generations.0.image_url', 'https://images.example.test/result.png'));

        $generation->refresh();
        self::assertNotNull($generation->last_polled_at);
    }

    private function generationFor(User $user, string $prompt): Generation
    {
        return Generation::create([
            'user_id' => $user->id,
            'status' => 'queued',
            'prompt' => $prompt,
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'rates' => [],
            'estimated_provider_nanos' => 100,
        ]);
    }
}
