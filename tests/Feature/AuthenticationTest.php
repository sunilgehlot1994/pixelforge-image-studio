<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visitor_can_register_and_is_signed_in(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test Creator',
            'email' => 'creator@example.test',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ]);

        $user = User::where('email', 'creator@example.test')->firstOrFail();

        $response->assertRedirect('/studio');
        $this->assertAuthenticatedAs($user);
        self::assertTrue(Hash::check('secret-password', $user->password));
    }

    public function test_registration_rejects_mismatched_password_confirmation(): void
    {
        $this->from('/register')->post('/register', [
            'name' => 'Test Creator',
            'email' => 'creator@example.test',
            'password' => 'secret-password',
            'password_confirmation' => 'different-password',
        ])->assertRedirect('/register')->assertSessionHasErrors('password');

        self::assertDatabaseMissing('users', ['email' => 'creator@example.test']);
    }

    public function test_a_user_can_log_in_and_log_out(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret-password')]);

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-password'])
            ->assertRedirect('/studio');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_rejects_an_incorrect_password(): void
    {
        $user = User::factory()->create();

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
