<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class TrustedProxyTest extends TestCase
{
    public function test_assets_use_the_forwarded_https_scheme_behind_a_proxy(): void
    {
        Route::get('/test-proxied-asset', fn() => asset('build/test.js'));

        $this->withServerVariables([
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ])->get('/test-proxied-asset')
            ->assertOk()
            ->assertSee('https://')
            ->assertDontSee('http://')
            ->assertSee('/build/test.js');
    }
}
