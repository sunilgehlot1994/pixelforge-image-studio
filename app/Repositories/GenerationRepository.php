<?php

namespace App\Repositories;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Shamaseen\Repository\Utility\AbstractRepository;

/**
 * @extends AbstractRepository<Generation>
 */
class GenerationRepository extends AbstractRepository
{
    public function getModelClass(): string
    {
        return Generation::class;
    }

    /**
     * @return Collection<int, Generation>
     */
    public function recentForUser(User $user, int $limit = 30): Collection
    {
        return Generation::query()
            ->where('user_id', $user->getKey())
            ->latest()
            ->limit($limit)
            ->get();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function firstOrCreate(string $id, array $attributes): Generation
    {
        return Generation::query()->firstOrCreate(['id' => $id], $attributes);
    }

    public function findForUpdate(string $id): ?Generation
    {
        return Generation::query()->whereKey($id)->lockForUpdate()->first();
    }
}
