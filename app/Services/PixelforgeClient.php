<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class PixelforgeClient
{
    private function request(): PendingRequest
    {
        return Http::baseUrl(config('services.pixelforge.base_url'))
            ->acceptJson()->timeout(12)
            ->withToken((string) config('services.pixelforge.api_key'));
    }

    public function pricing(): array
    {
        return Http::baseUrl(config('services.pixelforge.base_url'))->acceptJson()->get('pricing')->throw()->json();
    }

    public function create(array $data, string $key): array
    {
        return $this->request()->withHeaders(['Idempotency-Key' => $key])->post('generations', $data)->throw()->json();
    }

    public function usage(string $start, string $end): array
    {
        return $this->request()->get('usage', ['start_date' => $start, 'end_date' => $end])->throw()->json();
    }

    public function retrieve(string $id): array
    {
        return $this->request()->get('generations/' . $id)->throw()->json();
    }
}
