<?php

namespace App\Repositories;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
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

    /** @return LengthAwarePaginator<int, Generation> */
    public function pageForUser(User $user, ?GenerationStatus $status, int $page): LengthAwarePaginator
    {
        $query = Generation::query()->where('user_id', $user->getKey())->latest()->orderByDesc('id');

        if ($status === GenerationStatus::Queued) {
            $query->whereIn('status', [GenerationStatus::Queued->value, GenerationStatus::Submitting->value]);
        } elseif ($status) {
            $query->where('status', $status->value);
        }

        return $query->paginate(30, ['*'], 'page', $page);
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
