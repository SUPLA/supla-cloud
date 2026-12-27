<?php

namespace App\Model\Mfa;

use OTPHP\TOTP as OtpTotp;
use Symfony\Component\Clock\NativeClock;

/**
 * Small adapter around OTPHP for the WebApp TOTP flow.
 */
class Totp {
    public function generateSecret(): string {
        return OtpTotp::generate(new NativeClock())->getSecret();
    }

    public function verify(string $secret, string $code, ?int $timestamp = null, int $window = 1): bool {
        return $this->matchingStep($secret, $code, $timestamp, $window) !== null;
    }

    public function matchingStep(string $secret, string $code, ?int $timestamp = null, int $window = 1): ?int {
        if (!preg_match('/^\d{6}$/', $code) || !preg_match('/^[A-Z2-7]+=*$/i', $secret) || $window < 0 || $window > 1) {
            return null;
        }
        $totp = OtpTotp::createFromSecret(strtoupper(rtrim($secret, '=')), new NativeClock());
        $totp->setDigits(6);
        $totp->setPeriod(30);
        $currentStep = intdiv($timestamp ?? time(), 30);
        for ($step = $currentStep - $window; $step <= $currentStep + $window; ++$step) {
            if ($step >= 0 && hash_equals($totp->at($step * 30), $code)) {
                return $step;
            }
        }
        return null;
    }

    public function provisioningUri(string $secret, string $label, string $issuer): string {
        $totp = OtpTotp::createFromSecret($secret, new NativeClock());
        $totp->setLabel($label);
        $totp->setIssuer($issuer);
        $totp->setDigits(6);
        $totp->setPeriod(30);
        return $totp->getProvisioningUri();
    }
}
