<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\ResetStorePassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-long-password';

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->a, $this->b] = Tenant::factory(2)->create()->all();
    }

    private function user(Tenant $tenant, string $email, UserRole $role = UserRole::Customer): User
    {
        return $this->asTenant($tenant, fn () => User::factory()->create([
            'email' => $email, 'role' => $role, 'password' => self::PASSWORD,
        ]));
    }

    private function login(Tenant $tenant, string $email, string $password = self::PASSWORD)
    {
        return $this->from($this->storeUrl($tenant, '/login'))
            ->post($this->storeUrl($tenant, '/login'), compact('email', 'password'));
    }

    #[DataProvider('homes')]
    public function test_login_leads_to_the_right_home(UserRole $role, string $home): void
    {
        $user = $this->user($this->a, 'sam@example.com', $role);

        $this->login($this->a, ' SAM@example.com')->assertRedirect($this->storeUrl($this->a, $home));
        $this->assertAuthenticatedAs($user);
    }

    /** @return list<array{UserRole, string}> */
    public static function homes(): array
    {
        return [[UserRole::Owner, '/admin'], [UserRole::Staff, '/admin'], [UserRole::Customer, '/account']];
    }

    public function test_an_account_only_works_in_its_own_store(): void
    {
        $this->user($this->a, 'sam@example.com');

        $this->login($this->b, 'sam@example.com')->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_wrong_passwords_are_rate_limited(): void
    {
        $this->user($this->a, 'sam@example.com');

        for ($i = 0; $i < 5; $i++) {
            $this->login($this->a, 'sam@example.com', 'wrong')->assertSessionHasErrors('email');
        }

        $this->login($this->a, 'sam@example.com')->assertTooManyRequests();
    }

    public function test_registration_only_creates_customers(): void
    {
        $this->user($this->b, 'new@example.com');

        $this->post($this->storeUrl($this->a, '/register'), [
            'name' => 'New', 'email' => 'New@Example.com', 'role' => 'owner', 'permissions' => ['orders'], 'tenant_id' => $this->b->id,
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertRedirect($this->storeUrl($this->a, '/account'));

        $user = User::withoutTenancy()->where('tenant_id', $this->a->id)->sole();
        $this->assertSame('new@example.com', $user->email);
        $this->assertSame(UserRole::Customer, $user->role);
        $this->assertTrue($user->permissions->isEmpty());
    }

    public function test_an_email_can_register_once_per_store(): void
    {
        $this->user($this->a, 'sam@example.com');

        $this->post($this->storeUrl($this->a, '/register'), [
            'name' => 'Sam', 'email' => 'SAM@example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertSessionHasErrors('email');
    }

    public function test_customers_and_guests_cannot_open_the_admin(): void
    {
        $this->get($this->storeUrl($this->a, '/admin'))->assertRedirect($this->storeUrl($this->a, '/login'));

        $this->actingAs($this->user($this->a, 'sam@example.com'))
            ->get($this->storeUrl($this->a, '/admin'))->assertForbidden();
    }

    public function test_logout_ends_the_session(): void
    {
        $this->actingAs($this->user($this->a, 'sam@example.com'))->post($this->storeUrl($this->a, '/logout'));

        $this->assertGuest();
    }

    public function test_a_reset_link_works_once_and_only_in_its_own_store(): void
    {
        Notification::fake();
        $userA = $this->user($this->a, 'sam@example.com');
        $userB = $this->user($this->b, 'sam@example.com');

        foreach ([$this->a, $this->b] as $tenant) {
            $this->post($this->storeUrl($tenant, '/forgot-password'), ['email' => 'sam@example.com'])->assertSessionHas('status');
        }

        $url = null;
        Notification::assertSentTo($userA, ResetStorePassword::class, function ($notification) use ($userA, &$url) {
            $url = $this->asTenant($this->a, fn () => $notification->toMail($userA)->actionUrl);

            return true;
        });
        Notification::assertSentTo($userB, ResetStorePassword::class);

        $this->assertStringStartsWith($this->storeUrl($this->a, '/reset-password/'), $url);
        $this->get($url)->assertOk()->assertSee('sam@example.com');

        $payload = [
            'token' => basename(parse_url($url, PHP_URL_PATH)), 'email' => 'sam@example.com',
            'password' => 'another-password', 'password_confirmation' => 'another-password',
        ];
        $this->post($this->storeUrl($this->b, '/reset-password'), $payload)->assertSessionHasErrors('email');
        $this->post($this->storeUrl($this->a, '/reset-password'), $payload)->assertRedirect($this->storeUrl($this->a, '/login'));
        $this->post($this->storeUrl($this->a, '/reset-password'), $payload)->assertSessionHasErrors('email');

        $this->assertTrue(Auth::getProvider()->getHasher()->check('another-password', User::withoutTenancy()->find($userA->id)->password));
        $this->assertTrue(Auth::getProvider()->getHasher()->check(self::PASSWORD, User::withoutTenancy()->find($userB->id)->password));
    }

    public function test_forgot_password_does_not_reveal_accounts(): void
    {
        Notification::fake();
        $this->user($this->a, 'sam@example.com');
        $message = fn (string $email) => $this->post($this->storeUrl($this->a, '/forgot-password'), compact('email'))
            ->assertSessionHasNoErrors()->getSession()->get('status');

        $this->assertSame($message('sam@example.com'), $message('nobody@example.com'));
    }

    public function test_changing_the_password_logs_out_other_sessions(): void
    {
        $user = $this->user($this->a, 'sam@example.com');
        $this->login($this->a, 'sam@example.com');
        $this->get($this->storeUrl($this->a, '/account'))->assertOk();

        $this->asTenant($this->a, fn () => $user->update(['password' => 'another-password']));
        Auth::forgetGuards();

        $this->get($this->storeUrl($this->a, '/account'))->assertRedirect($this->storeUrl($this->a, '/login'));
    }
}
