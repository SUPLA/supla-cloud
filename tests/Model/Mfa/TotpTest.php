<?php

namespace App\Tests\Model\Mfa;

use App\Model\Mfa\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase {
    public function testVerifiesRfc6238TestVector(): void {
        // RFC 6238 SHA-1 test key, represented in Base32.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertTrue((new Totp())->verify($secret, '287082', 59, 0));
    }

    public function testRejectsMalformedAndIncorrectCodes(): void {
        $totp = new Totp();

        $this->assertFalse($totp->verify('not a secret', '287082', 59));
        $this->assertFalse($totp->verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', '28708x', 59));
        $this->assertFalse($totp->verify('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', '000000', 59, 0));
    }

    public function testGeneratedSecretsAreAcceptedAsBase32(): void {
        $secret = (new Totp())->generateSecret();

        $this->assertMatchesRegularExpression('/^[A-Z2-7]+=*$/', $secret);
        $this->assertGreaterThanOrEqual(32, strlen($secret));
    }

    public function testMatchingStepRespectsTheTotpToleranceWindow(): void {
        $totp = new Totp();
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $code = '287082';

        $this->assertSame(1, $totp->matchingStep($secret, $code, 59, 0));
        $this->assertNull($totp->matchingStep($secret, $code, 90, 0));
        $previousStepCode = $totp->matchingStep($secret, '359152', 90, 1);
        $this->assertSame(2, $previousStepCode);
    }
}
