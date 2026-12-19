<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** Authenticator-app codes (TOTP, 30 s, 6 digits) and one-time recovery codes. */
class TwoFactor
{
    public function __construct(private Google2FA $g = new Google2FA) {}

    public function newSecret(): string
    {
        return $this->g->generateSecretKey(32);
    }

    public function qrSvg(User $user, string $secret): string
    {
        $uri = $this->g->getQRCodeUrl(config('app.name', 'AVOS'), $user->username ?: $user->email, $secret);

        return (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($uri);
    }

    /** Checks a code against a secret (one step either side allowed for clock drift). Returns the time step or false. */
    public function check(string $secret, string $code, ?int $lastStep = null): int|false
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) {
            return false;
        }
        $this->g->setWindow(1);
        $step = $this->g->verifyKeyNewer($secret, $code, $lastStep ?? 0);

        return $step === false ? false : (int) ($step === true ? $this->g->getTimestamp() : $step);
    }

    /** Code from the app, or one unused recovery code (which is then used up). */
    public function verify(User $user, string $code): bool
    {
        if (! $user->hasTwoFactor()) {
            return false;
        }
        $step = $this->check($user->two_factor_secret, $code, $user->two_factor_last_step);
        if ($step !== false) {
            $user->forceFill(['two_factor_last_step' => $step])->saveQuietly();

            return true;
        }
        $clean = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        $codes = $user->two_factor_recovery_codes ?? [];
        foreach ($codes as $i => $rc) {
            if ($clean !== '' && hash_equals(Str::upper(str_replace('-', '', $rc)), $clean)) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->saveQuietly();

                return true;
            }
        }

        return false;
    }

    /** @return string[] 8 codes like "K7QD-3MXP" */
    public function recoveryCodes(): array
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $codes = [];
        for ($n = 0; $n < 8; $n++) {
            $c = '';
            for ($i = 0; $i < 8; $i++) {
                $c .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $codes[] = substr($c, 0, 4).'-'.substr($c, 4);
        }

        return $codes;
    }
}
