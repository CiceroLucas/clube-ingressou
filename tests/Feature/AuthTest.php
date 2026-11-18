<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function registration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Marina Costa',
            'email' => 'marina@example.com',
            'password' => 'Cinema123!',
            'password_confirmation' => 'Cinema123!',
        ], $overrides);
    }

    public function test_demo_mode_keeps_visitors_logged_out_and_hides_account_data(): void
    {
        $this->app['env'] = 'local';
        config(['cinema.demo' => true]);
        User::factory()->create(['email' => 'ana@ingressou.test']);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Ingressou')->where('initial.user', null));
        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('user', null)->assertJsonPath('wallet', null)
            ->assertJsonPath('subscription', null)->assertJsonPath('tickets', [])
            ->assertJsonPath('coupons', [])->assertJsonMissingPath('gate_sessions');
        $this->assertGuest();
    }

    public function test_registration_logs_in_a_customer_without_granting_staff_or_subscription_access(): void
    {
        $this->postJson('/api/register', $this->registration([
            'email' => '  MARINA@EXAMPLE.COM  ', 'is_staff' => true,
            'stripe_customer_id' => 'cus_injected',
        ]))->assertOk()->assertJsonStructure(['message', 'csrf_token']);

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('marina@example.com', $user->email);
        $this->assertTrue(Hash::check('Cinema123!', $user->password));
        $this->assertFalse($user->is_staff);
        $this->assertNull($user->stripe_customer_id);
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseCount('ticket_wallets', 0);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.is_staff', false)->assertJsonPath('subscription', null);
    }

    public function test_login_accepts_normalized_email_and_keeps_the_session_on_refresh(): void
    {
        $user = User::factory()->create(['email' => 'marina@example.com', 'password' => 'Cinema123!']);

        $this->postJson('/api/login', ['email' => ' MARINA@EXAMPLE.COM ', 'password' => 'Cinema123!'])
            ->assertOk()->assertJsonStructure(['message', 'csrf_token']);
        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('initial.user.id', $user->id));
    }

    public function test_invalid_credentials_do_not_authenticate_a_customer(): void
    {
        User::factory()->create(['email' => 'marina@example.com', 'password' => 'Cinema123!']);

        foreach (['marina@example.com', 'unknown@example.com'] as $email) {
            $this->postJson('/api/login', ['email' => $email, 'password' => 'Wrong123!'])
                ->assertUnprocessable()->assertJsonValidationErrors('email')
                ->assertJsonPath('errors.email.0', 'E-mail ou senha incorretos.');
            $this->assertGuest();
        }
    }

    public function test_registration_rejects_a_duplicate_email_regardless_of_case(): void
    {
        User::factory()->create(['email' => 'marina@example.com']);

        $this->postJson('/api/register', $this->registration(['email' => 'MARINA@example.com']))
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('users', 1);
        $this->assertGuest();
    }

    public function test_registration_rejects_passwords_that_do_not_match(): void
    {
        $this->postJson('/api/register', $this->registration(['password_confirmation' => 'Different123!']))
            ->assertUnprocessable()->assertJsonValidationErrors('password')
            ->assertJsonPath('errors.password.0', 'As senhas não coincidem.');
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_registration_requires_a_valid_email_and_at_least_eight_password_characters(): void
    {
        $this->postJson('/api/register', $this->registration([
            'email' => 'invalid', 'password' => 'short', 'password_confirmation' => 'short',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_logout_stays_logged_out_in_demo_mode_and_allows_another_login(): void
    {
        $this->app['env'] = 'local';
        config(['cinema.demo' => true]);
        $ana = User::factory()->create(['email' => 'ana@ingressou.test', 'password' => 'Cinema123!']);
        $other = User::factory()->create(['email' => 'marina@example.com', 'password' => 'Cinema123!']);
        $this->get('/')->assertOk();
        $loginToken = $this->postJson('/api/login', ['email' => $ana->email, 'password' => 'Cinema123!'], ['X-CSRF-TOKEN' => csrf_token()])
            ->assertOk()->json('csrf_token');

        $logout = $this->postJson('/api/logout', [], ['X-CSRF-TOKEN' => $loginToken])->assertOk()->assertJsonStructure(['csrf_token']);
        $this->assertNotSame($loginToken, $logout->json('csrf_token'));
        $this->assertGuest();
        $this->get('/')->assertOk();
        $this->assertGuest();
        $this->getJson('/api/dashboard')->assertJsonPath('user', null)->assertJsonPath('tickets', []);
        $this->postJson('/api/subscription/portal', [], ['X-CSRF-TOKEN' => $logout->json('csrf_token')])->assertUnauthorized();

        $this->postJson('/api/login', ['email' => $other->email, 'password' => 'Cinema123!'], ['X-CSRF-TOKEN' => $logout->json('csrf_token')])->assertOk();
        $this->assertAuthenticatedAs($other);
        $this->getJson('/api/dashboard')->assertJsonPath('user.id', $other->id);
    }

    public function test_login_is_rate_limited(): void
    {
        // Browsing the public catalogue must not consume the login attempt limit.
        for ($request = 0; $request < 12; $request++) {
            $this->getJson('/api/dashboard')->assertOk();
        }

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/login', ['email' => 'unknown@example.com', 'password' => 'Wrong123!'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/login', ['email' => 'unknown@example.com', 'password' => 'Wrong123!'])
            ->assertTooManyRequests();
    }
}
