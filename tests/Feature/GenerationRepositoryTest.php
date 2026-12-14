<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use App\Repositories\GenerationRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class GenerationRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_and_queries_generations_through_the_repository(): void
    {
        $user = User::factory()->create();
        $repository = resolve(GenerationRepository::class);
        $id = (string) Str::uuid();

        $generation = $repository->firstOrCreate($id, [
            'user_id' => $user->id,
            'status' => 'submitting',
            'prompt' => 'A mountain at sunrise',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'rates' => [],
            'estimated_provider_nanos' => 0,
        ]);

        self::assertInstanceOf(Generation::class, $generation);
        self::assertSame([$id], $repository->recentForUser($user)->modelKeys());
        self::assertSame($id, $repository->findForUpdate($id)?->getKey());
    }
}
