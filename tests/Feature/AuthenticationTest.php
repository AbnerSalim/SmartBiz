<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_dashboard_routes(): void
    {
        foreach ([
            '/dashboard',
            '/devices',
            '/energy-analytics',
            '/motion-history',
            '/settings',
        ] as $path) {
            $this->get($path)->assertRedirect('/login');
        }

        $this->get('/dashboard/status')->assertRedirect('/login');
    }

    public function test_login_page_is_available_to_guests(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Sign in to your dashboard')
            ->assertSee('Remember me');
    }

    public function test_registration_page_is_available_to_guests(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee('Create account')
            ->assertSee('Confirm Password');
    }

    public function test_user_can_register_and_is_redirected_to_dashboard(): void
    {
        $response = $this->post('/register', [
            'name' => 'Smart Lighting Admin',
            'email' => 'admin@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertRedirect('/dashboard');

        $user = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('Password123!', $user->password));
    }

    public function test_registration_requires_unique_email_and_matching_password(): void
    {
        User::factory()->create([
            'email' => 'existing@example.com',
        ]);

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'existing@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'DifferentPassword123!',
        ])
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
    }

    public function test_user_can_login_and_is_redirected_to_dashboard(): void
    {
        $user = User::factory()->create([
            'email' => 'login@example.com',
            'password' => Hash::make('Password123!'),
        ]);

        $this->post('/login', [
            'email' => 'login@example.com',
            'password' => 'Password123!',
            'remember' => '1',
        ])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        User::factory()->create([
            'email' => 'login@example.com',
            'password' => Hash::make('Password123!'),
        ]);

        $this->post('/login', [
            'email' => 'login@example.com',
            'password' => 'WrongPassword!',
        ])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_authenticated_user_cannot_revisit_guest_auth_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $this->get('/login')->assertRedirect('/dashboard');
        $this->get('/register')->assertRedirect('/dashboard');
    }

    public function test_authenticated_user_can_logout_and_session_is_invalidated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect('/login');

        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
    }
}
