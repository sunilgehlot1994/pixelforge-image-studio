<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class GenerationFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_filters_include_submitting_as_queued_and_hide_other_users(): void
    {
        Http::fake(['pixelforge.promptedit.dev/v1/pricing' => Http::response(['rates' => [], 'tokens' => []])]);
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->generation($user, 'queued');
        $this->generation($user, 'submitting');
        $this->generation($user, 'succeeded');
        $this->generation($other, 'queued');

        $this->actingAs($user)->get('/studio?status=queued')->assertOk()->assertInertia(fn(Assert $page) => $page
            ->where('selectedStatus', 'queued')
            ->where('pagination.total', 2)
            ->has('generations', 2)
            ->where('statusFilters', ['queued', 'processing', 'succeeded', 'failed']));
        $this->get('/studio?status=succeeded')->assertOk()->assertInertia(fn(Assert $page) => $page
            ->where('pagination.total', 1)
            ->where('generations.0.status', 'succeeded'));
    }

    public function test_pagination_applies_after_filtering(): void
    {
        Http::fake(['pixelforge.promptedit.dev/v1/pricing' => Http::response(['rates' => [], 'tokens' => []])]);
        $user = User::factory()->create();
        for ($i = 0; $i < 31; $i++) {
            $this->generation($user, 'failed');
        }
        $this->generation($user, 'succeeded');

        $this->actingAs($user)->get('/studio?status=failed&page=2')->assertOk()->assertInertia(fn(Assert $page) => $page
            ->where('pagination.total', 31)
            ->where('pagination.current_page', 2)
            ->where('pagination.last_page', 2)
            ->has('generations', 1)
            ->where('generations.0.status', 'failed'));
    }

    private function generation(User $user, string $status): void
    {
        Generation::create([
            'user_id' => $user->id, 'status' => $status, 'prompt' => 'A landscape',
            'size' => '1024x1024', 'quality' => 'medium', 'estimated_provider_nanos' => 100,
        ]);
    }
}
