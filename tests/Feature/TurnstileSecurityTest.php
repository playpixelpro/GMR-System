<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\SecuritySetting;
use App\Models\User;
use App\Services\TurnstileService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class TurnstileSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const SITE_KEY = '0x4AAAAAAATESTSITEKEY';

    private const SECRET_KEY = '0x4AAAAAAATESTSECRETKEY';

    private const HOSTNAME = 'gmr.nfa12.top';

    public function test_only_administrator_can_access_security_settings(): void
    {
        $rmec = User::factory()->create([
            'role' => 'RMEC',
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $staff = User::factory()->create([
            'role' => 'STAFF',
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $admin = $this->createAdmin();

        $this->actingAs($rmec)->get(route('settings.security'))->assertForbidden();
        $this->actingAs($rmec)->put(route('settings.security.update'), [])->assertForbidden();
        $this->actingAs($staff)->get(route('settings.security'))->assertForbidden();

        $this->actingAs($admin)
            ->get(route('settings.security'))
            ->assertOk()
            ->assertSee('Security')
            ->assertSee('Cloudflare Turnstile')
            ->assertSee('Not Configured');
    }

    public function test_auth_forms_do_not_block_users_when_turnstile_is_not_configured(): void
    {
        Http::fake();

        $branch = Branch::create(['name' => 'Test Branch']);
        $user = User::factory()->create([
            'email' => 'staff@example.test',
            'password' => Hash::make('ValidPassword123!'),
            'role' => 'STAFF',
            'branch_id' => $branch->id,
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('cf-turnstile')
            ->assertDontSee('challenges.cloudflare.com/turnstile/v0/api.js');

        $this->post(route('login.submit'), [
            'email' => $user->email,
            'password' => 'ValidPassword123!',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        Http::assertNothingSent();
    }

    public function test_admin_can_save_encrypted_turnstile_credentials_without_exposing_secret(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->put(route('settings.security.update'), [
                'turnstile_enabled' => '1',
                'turnstile_site_key' => self::SITE_KEY,
                'turnstile_secret_key' => self::SECRET_KEY,
                'turnstile_hostnames' => 'https://GMR.NFA12.TOP/, gmr.nfa12.top',
            ])
            ->assertRedirect();

        $setting = SecuritySetting::current();
        $this->assertNotNull($setting);
        $this->assertTrue($setting->isTurnstileActive());
        $this->assertSame(self::SITE_KEY, $setting->turnstile_site_key);
        $this->assertSame(self::SECRET_KEY, $setting->turnstile_secret_key);
        $this->assertSame([self::HOSTNAME], $setting->allowedHostnames());

        $rawSecret = DB::table('security_settings')->where('id', $setting->id)->value('turnstile_secret_key');
        $this->assertNotSame(self::SECRET_KEY, $rawSecret);

        $this->actingAs($admin)
            ->get(route('settings.security'))
            ->assertOk()
            ->assertSee('Active')
            ->assertSee('Saved (encrypted)')
            ->assertSee(self::SITE_KEY)
            ->assertDontSee(self::SECRET_KEY);

        $audit = AuditLog::query()->where('action', 'SECURITY_SETTINGS_UPDATED')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString(self::SECRET_KEY, json_encode($audit->metadata));
    }

    public function test_enabling_turnstile_requires_all_credentials(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->put(route('settings.security.update'), [
                'turnstile_enabled' => '1',
                'turnstile_site_key' => self::SITE_KEY,
                'turnstile_secret_key' => '',
                'turnstile_hostnames' => '',
            ])
            ->assertSessionHasErrors(['turnstile_enabled']);

        $this->assertNull(SecuritySetting::current());
    }

    public function test_blank_secret_preserves_existing_secret_and_clear_deactivates_turnstile(): void
    {
        $admin = $this->createAdmin();
        $this->configureTurnstile();

        $this->actingAs($admin)
            ->put(route('settings.security.update'), [
                'turnstile_enabled' => '1',
                'turnstile_site_key' => self::SITE_KEY,
                'turnstile_secret_key' => '',
                'turnstile_hostnames' => self::HOSTNAME,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(self::SECRET_KEY, SecuritySetting::current()?->turnstile_secret_key);
        $this->assertTrue(SecuritySetting::current()?->isTurnstileActive());

        $this->actingAs($admin)
            ->put(route('settings.security.update'), [
                'turnstile_enabled' => '1',
                'turnstile_site_key' => self::SITE_KEY,
                'turnstile_secret_key' => '',
                'clear_turnstile_secret' => '1',
                'turnstile_hostnames' => self::HOSTNAME,
            ])
            ->assertSessionHasNoErrors();

        $setting = SecuritySetting::current();
        $this->assertFalse($setting?->turnstile_enabled);
        $this->assertFalse($setting?->hasSecretKey());
        $this->assertFalse($setting?->isTurnstileActive());
    }

    public function test_production_rejects_localhost_hostnames(): void
    {
        $admin = $this->createAdmin();
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->actingAs($admin)
                ->withoutMiddleware(PreventRequestForgery::class)
                ->put(route('settings.security.update'), [
                    'turnstile_enabled' => '1',
                    'turnstile_site_key' => self::SITE_KEY,
                    'turnstile_secret_key' => self::SECRET_KEY,
                    'turnstile_hostnames' => 'gmr.nfa12.top, localhost',
                ])
                ->assertSessionHasErrors(['turnstile_hostnames']);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_active_turnstile_protects_login_and_fails_closed(): void
    {
        $this->configureTurnstile();

        $branch = Branch::create(['name' => 'Test Branch']);
        $user = User::factory()->create([
            'email' => 'verified@example.test',
            'password' => Hash::make('ValidPassword123!'),
            'role' => 'STAFF',
            'branch_id' => $branch->id,
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('challenges.cloudflare.com/turnstile/v0/api.js', false)
            ->assertSee('data-sitekey="'.self::SITE_KEY.'"', false)
            ->assertSee('data-action="login"', false);

        // Single sequence covers wrong action, wrong hostname, upstream 500,
        // valid token once, and replay rejection (Http::fake merges stubs).
        Http::fake([
            TurnstileService::SITEVERIFY_URL => Http::sequence()
                ->push([
                    'success' => true,
                    'action' => 'register',
                    'hostname' => self::HOSTNAME,
                ])
                ->push([
                    'success' => true,
                    'action' => 'login',
                    'hostname' => 'evil.example.com',
                ])
                ->push([], 500)
                ->push([
                    'success' => true,
                    'action' => 'login',
                    'hostname' => self::HOSTNAME,
                ])
                ->push([
                    'success' => false,
                    'error-codes' => ['timeout-or-duplicate'],
                ]),
        ]);

        // Missing token fails without calling Cloudflare
        $this->post(route('login.submit'), [
            'email' => $user->email,
            'password' => 'ValidPassword123!',
        ])->assertSessionHasErrors(['cf-turnstile-response']);
        $this->assertGuest();
        Http::assertNothingSent();

        // Wrong action rejected
        $this->post(route('login.submit'), [
            'email' => $user->email,
            'password' => 'ValidPassword123!',
            'cf-turnstile-response' => 'token-wrong-action',
        ])->assertSessionHasErrors(['cf-turnstile-response']);
        $this->assertGuest();

        // Wrong hostname rejected
        $this->post(route('login.submit'), [
            'email' => $user->email,
            'password' => 'ValidPassword123!',
            'cf-turnstile-response' => 'token-wrong-host',
        ])->assertSessionHasErrors(['cf-turnstile-response']);
        $this->assertGuest();

        // Upstream 500 fails closed
        $this->post(route('login.submit'), [
            'email' => $user->email,
            'password' => 'ValidPassword123!',
            'cf-turnstile-response' => 'token-upstream-error',
        ])->assertSessionHasErrors(['cf-turnstile-response']);
        $this->assertGuest();

        // Valid token succeeds once; replayed token fails
        $this->post(route('login.submit'), [
            'email' => $user->email,
            'password' => 'ValidPassword123!',
            'cf-turnstile-response' => 'single-use-token',
        ])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'));
        $this->post(route('login.submit'), [
            'email' => $user->email,
            'password' => 'ValidPassword123!',
            'cf-turnstile-response' => 'single-use-token',
        ])->assertSessionHasErrors(['cf-turnstile-response']);
        $this->assertGuest();
    }

    public function test_active_turnstile_protects_registration_and_forgot_password(): void
    {
        $this->configureTurnstile();
        $branch = Branch::firstOrCreate(['name' => 'South Cotabato']);
        $user = User::factory()->create([
            'email' => 'reset@example.test',
            'is_active' => true,
            'registration_expires_at' => null,
        ]);

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('data-action="register"', false);
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('data-action="forgot_password"', false);

        Http::fake([
            TurnstileService::SITEVERIFY_URL => Http::sequence()
                ->push([
                    'success' => false,
                    'error-codes' => ['invalid-input-response'],
                ])
                ->push([
                    'success' => false,
                    'error-codes' => ['invalid-input-response'],
                ])
                ->push([
                    'success' => true,
                    'action' => 'register',
                    'hostname' => self::HOSTNAME,
                ]),
        ]);

        $this->post(route('register.store'), [
            'name' => 'Bot User',
            'email' => 'bot@example.test',
            'branch_id' => $branch->id,
            'cf-turnstile-response' => 'bad-token',
        ])->assertSessionHasErrors(['cf-turnstile-response']);
        $this->assertDatabaseMissing('users', ['email' => 'bot@example.test']);

        $this->post(route('password.email'), [
            'email' => $user->email,
            'cf-turnstile-response' => 'bad-token',
        ])->assertSessionHasErrors(['cf-turnstile-response']);
        $this->assertFalse(Password::tokenExists($user, 'dummy'));

        $this->post(route('register.store'), [
            'name' => 'Legit Staff',
            'email' => 'legit@example.test',
            'branch_id' => $branch->id,
            'cf-turnstile-response' => 'good-register-token',
        ])->assertRedirect(route('register.confirmation'));
        $this->assertDatabaseHas('users', ['email' => 'legit@example.test']);
    }

    public function test_disabling_turnstile_allows_login_without_token_even_when_credentials_exist(): void
    {
        $setting = $this->configureTurnstile();
        $setting->update(['turnstile_enabled' => false]);

        $branch = Branch::create(['name' => 'Test Branch']);
        $user = User::factory()->create([
            'email' => 'allowed@example.test',
            'password' => Hash::make('ValidPassword123!'),
            'role' => 'STAFF',
            'branch_id' => $branch->id,
            'must_change_password' => false,
            'is_active' => true,
        ]);

        Http::fake();
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('cf-turnstile');

        $this->post(route('login.submit'), [
            'email' => $user->email,
            'password' => 'ValidPassword123!',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        Http::assertNothingSent();
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => 'ADMINISTRATOR',
            'must_change_password' => false,
            'is_active' => true,
        ]);
    }

    private function configureTurnstile(): SecuritySetting
    {
        return SecuritySetting::create([
            'turnstile_enabled' => true,
            'turnstile_site_key' => self::SITE_KEY,
            'turnstile_secret_key' => self::SECRET_KEY,
            'turnstile_hostnames' => self::HOSTNAME,
        ]);
    }
}
