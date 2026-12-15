<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class GenerationDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_owner_can_view_details_and_refresh_a_signed_image(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $generation = Generation::create([
            'user_id' => $owner->id, 'provider_id' => 'gen_detail', 'status' => 'succeeded',
            'prompt' => 'A mountain', 'size' => '1024x1024', 'quality' => 'low',
            'estimated_provider_nanos' => 100, 'usage' => ['output_tokens' => 3],
            'image_url' => 'https://images.example.test/old.png',
        ]);
        Http::fake([
            'pixelforge.promptedit.dev/v1/generations/gen_detail' => Http::response([
                'id' => 'gen_detail', 'status' => 'succeeded',
                'image_url' => 'https://images.example.test/fresh.png',
                'image_url_expires_at' => '2027-01-01T00:00:00Z',
            ]),
        ]);

        $this->actingAs($other)->getJson('/generations/' . $generation->id)->assertNotFound();
        Http::assertNothingSent();
        $this->actingAs($owner)->getJson('/generations/' . $generation->id)
            ->assertOk()->assertJsonPath('status', 'succeeded')
            ->assertJsonPath('provider_id', 'gen_detail')
            ->assertJsonPath('usage.output_tokens', 3)
            ->assertJsonPath('image_url', 'https://images.example.test/fresh.png');
        self::assertSame('https://images.example.test/fresh.png', $generation->fresh()->image_url);
    }
}
