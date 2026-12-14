<?php

namespace App\Repositories;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

interface GenerationRepository
{
    /** @return Collection<int, Generation> */
    public function recentForUser(User $user, int $limit = 30): Collection;

    /** @param array<string, mixed> $attributes */
    public function firstOrCreate(string $id, array $attributes): Generation;

    public function findForUpdate(string $id): ?Generation;
}
