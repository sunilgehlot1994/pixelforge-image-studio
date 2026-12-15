<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class TrustedProxyTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_production_registration_redirects_to_https_when_proxy_scheme_is_missing(): void
    {
        config(['app.url' => 'http://example.com']);
        $this->app->detectEnvironment(fn() => 'production');
        (new AppServiceProvider($this->app))->boot();
        $this->app->detectEnvironment(fn() => 'testing');

        $this->post('http://example.com/register', [
            'name' => 'Test Creator',
            'email' => 'creator@example.test',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ])->assertRedirect('https://example.com/studio');
    }
}
