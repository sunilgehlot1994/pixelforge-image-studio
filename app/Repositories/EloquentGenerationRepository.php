<?php

namespace App\Repositories;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final class EloquentGenerationRepository implements GenerationRepository
{
    public function recentForUser(User $user, int $limit = 30): Collection
    {
        return $user->generations()->latest()->limit($limit)->get();
    }

    public function firstOrCreate(string $id, array $attributes): Generation
    {
        return Generation::firstOrCreate(['id' => $id], $attributes);
    }

    public function findForUpdate(string $id): ?Generation
    {
        return Generation::whereKey($id)->lockForUpdate()->first();
    }
}
