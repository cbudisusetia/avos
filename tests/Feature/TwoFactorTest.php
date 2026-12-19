<?php

namespace Tests\Feature;

use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function code(string $secret): string
    {
        return (new Google2FA)->getCurrentOtp($secret);
    }

    public function test_superuser_must_set_up_and_then_use_two_step_sign_in(): void
    {
        $this->seedBase();
        config(['avos.require_2fa_superuser' => true]);
        $su = $this->userWithRoles(['superuser'], ['username' => 'boss', 'password' => 'secret123']);

        // Forced to the security page until 2FA is on.
        $this->actingAs($su)->get(route('dashboard'))->assertRedirect(route('security'));
        $this->actingAs($su)->get(route('security'))->assertOk()->assertSee('<svg', false);
        $secret = session('2fa.setup');
        $this->actingAs($su)->post(route('security.enable'), ['code' => '000000', 'password' => 'secret123'])->assertSessionHasErrors('code');
        $this->actingAs($su)->post(route('security.enable'), ['code' => $this->code($secret), 'password' => 'secret123'])->assertRedirect(route('security'))->assertSessionHas('2fa.codes');
        $su->refresh();
        $this->assertTrue($su->hasTwoFactor());
        $this->assertNotSame($secret, $su->getRawOriginal('two_factor_secret')); // stored encrypted
        $codes = $su->two_factor_recovery_codes;
        $this->assertCount(8, $codes);
        $this->actingAs($su)->get(route('dashboard'))->assertOk();
        $this->actingAs($su)->post(route('security.disable'), ['code' => '123456', 'password' => 'secret123'])->assertSessionHasErrors('code');

        // Sign in: password alone is not enough.
        auth()->logout();
        $this->flushSession();
        $this->post('/login', ['username' => 'boss', 'password' => 'secret123'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->post(route('two-factor.verify'), ['code' => '111111'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($su);
        $this->assertCount(7, $su->fresh()->two_factor_recovery_codes); // recovery code used up

        // The same recovery code does not work twice.
        auth()->logout();
        $this->flushSession();
        $this->post('/login', ['username' => 'boss', 'password' => 'secret123']);
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        $otp = (new Google2FA)->getCurrentOtp($su->fresh()->two_factor_secret);
        $this->post(route('two-factor.verify'), ['code' => $otp])->assertSessionHasErrors('code'); // already used when turning it on
        $su->forceFill(['two_factor_last_step' => null])->save(); // as if 30 seconds later
        $this->post(route('two-factor.verify'), ['code' => $otp])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($su);
    }

    public function test_other_users_sign_in_normally_and_can_opt_in_and_out(): void
    {
        $this->seedBase();
        config(['avos.require_2fa_superuser' => true]);
        $sales = $this->userWithRoles(['sales'], ['username' => 'sari', 'password' => 'secret123']);
        $this->post('/login', ['username' => 'sari', 'password' => 'secret123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($sales);
        $this->get(route('dashboard'))->assertOk();

        $this->get(route('security'))->assertOk();
        $secret = session('2fa.setup');
        $this->post(route('security.enable'), ['code' => (new Google2FA)->getCurrentOtp($secret), 'password' => 'secret123'])->assertSessionHasNoErrors();
        $this->assertTrue($sales->fresh()->hasTwoFactor());

        // Superuser can reset it for a user who lost the phone and codes.
        $su = $this->userWithRoles(['superuser']);
        $tf = app(TwoFactor::class);
        $su->forceFill(['two_factor_secret' => $tf->newSecret(), 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => []])->save();
        $this->actingAs($su)->post(route('users.reset-2fa', $sales))->assertSessionHasNoErrors();
        $this->assertFalse($sales->fresh()->hasTwoFactor());
        $this->actingAs($sales)->post(route('users.reset-2fa', $su))->assertForbidden();
    }
}
