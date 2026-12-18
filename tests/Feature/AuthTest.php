<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('AVOS');
    }

    public function test_login_with_username_or_email(): void
    {
        $user = $this->userWithRoles(['sales'], ['username' => 'rina', 'email' => 'rina@avitek.co.id']);

        $this->post('/login', ['username' => 'rina', 'password' => 'secret123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        $this->post('/login', ['username' => 'rina@avitek.co.id', 'password' => 'secret123'])->assertRedirect('/');
        $this->assertTrue(AuditLog::where('event', 'login')->where('user_id', $user->id)->exists());
    }

    public function test_wrong_password_is_rejected_and_logged(): void
    {
        $user = $this->userWithRoles(['sales'], ['username' => 'rina']);
        $this->post('/login', ['username' => 'rina', 'password' => 'nope'])->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->assertSame(1, $user->fresh()->failed_logins);
        $this->assertTrue(AuditLog::where('event', 'login_failed')->exists());
    }

    public function test_account_locks_after_ten_failures(): void
    {
        $user = $this->userWithRoles(['sales'], ['username' => 'rina']);
        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['username' => 'rina', 'password' => 'wrong']);
        }
        $this->assertTrue($user->fresh()->isLocked());

        // Even the right password is refused while locked.
        $this->post('/login', ['username' => 'rina', 'password' => 'secret123'])->assertSessionHasErrors('username');
        $this->assertGuest();

        $this->travel(16)->minutes();
        $this->post('/login', ['username' => 'rina', 'password' => 'secret123'])->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_inactive_user_cannot_sign_in(): void
    {
        $this->userWithRoles(['sales'], ['username' => 'rina', 'is_active' => false]);
        $this->post('/login', ['username' => 'rina', 'password' => 'secret123'])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_deactivated_user_is_signed_out_on_next_request(): void
    {
        $user = $this->userWithRoles(['sales']);
        $this->actingAs($user)->get('/')->assertOk();
        $user->update(['is_active' => false]);
        $this->actingAs($user->fresh())->get('/')->assertRedirect('/login');
    }

    public function test_temporary_password_forces_change(): void
    {
        $user = $this->userWithRoles(['sales'], ['must_change_password' => true]);
        $this->actingAs($user)->get('/customers')->assertRedirect(route('password.change'));

        $this->put('/password', ['current_password' => 'secret123', 'password' => 'newpass1', 'password_confirmation' => 'newpass1'])
            ->assertRedirect('/');
        $this->assertFalse($user->fresh()->must_change_password);
        $this->get('/customers')->assertOk();
    }

    public function test_password_minimum_length_is_six(): void
    {
        $user = $this->userWithRoles(['sales']);
        $this->actingAs($user)->put('/password', ['current_password' => 'secret123', 'password' => '12345', 'password_confirmation' => '12345'])
            ->assertSessionHasErrors('password');
    }

    public function test_forgot_password_sends_link_without_revealing_accounts(): void
    {
        Notification::fake();
        $user = $this->userWithRoles(['sales'], ['username' => 'rina', 'email' => 'rina@avitek.co.id']);

        $this->post('/forgot-password', ['username' => 'rina'])->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPasswordNotification::class);

        $this->post('/forgot-password', ['username' => 'nobody'])->assertSessionHas('status');
    }

    public function test_reset_link_sets_password(): void
    {
        Notification::fake();
        $user = $this->userWithRoles(['sales'], ['username' => 'rina', 'email' => 'rina@avitek.co.id']);
        $this->post('/forgot-password', ['username' => 'rina']);

        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->post('/reset-password', ['token' => $token, 'email' => 'rina@avitek.co.id', 'password' => 'brandnew', 'password_confirmation' => 'brandnew'])
            ->assertRedirect('/login');
        $this->post('/login', ['username' => 'rina', 'password' => 'brandnew'])->assertRedirect('/');
    }

    public function test_language_switch(): void
    {
        $user = $this->userWithRoles(['sales'], ['locale' => 'id']);
        $this->actingAs($user)->get('/')->assertSee('Keluar');
        $this->get('/locale/en');
        $this->assertSame('en', $user->fresh()->locale);
        $this->get('/')->assertSee('Sign out');
    }
}
