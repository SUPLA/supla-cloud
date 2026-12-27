<?php

namespace App\Model\Mfa;

use App\Entity\Main\User;
use App\Entity\Main\UserMfa;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\LockMode;

/**
 * WebApp-only TOTP state and short-lived login challenges.
 *
 * State is stored independently from user preferences. Every state transition
 * locks the owning user row in the database, making setup, attempts, and
 * one-time challenge consumption atomic across workers and hosts.
 */
class TotpMfa {
    private const SETUP_TTL = 600;
    private const CHALLENGE_TTL = 300;
    private const MAX_FAILED_ATTEMPTS = 5;
    private const BLOCK_TTL = 300;
    private ?bool $mfaStorageAvailable = null;

    public function __construct(
        private readonly Totp $totp,
        private readonly EntityManagerInterface $entityManager,
        private readonly string $appSecret,
        private readonly string $environment,
        private readonly bool $enabledOutsideTest = false
    ) {
    }

    public function isAvailable(): bool {
        $environment = strtolower($this->environment);
        return function_exists('sodium_crypto_secretbox')
            && ($environment === 'test' || (!in_array($environment, ['prod', 'production'], true) && $this->enabledOutsideTest))
            && $this->hasMfaStorage();
    }

    public function isEnabled(User $user): bool {
        return $this->withLockedState($user, false, static fn (?UserMfa $state) => $state?->isEnabled() ?? false);
    }

    public function isBlocked(User $user, int $now): bool {
        return $this->withLockedState(
            $user,
            false,
            fn (?UserMfa $state) => $state !== null && $this->isBlockedState($state, $now)
        );
    }

    public function startSetup(User $user, int $now): ?array {
        return $this->withLockedState($user, true, function (UserMfa $state) use ($now): ?array {
            if ($state->isEnabled()) {
                return null;
            }
            $secret = $this->totp->generateSecret();
            $state->setPendingTotpSecret($this->encrypt($secret));
            $state->setPendingExpiresAt($now + self::SETUP_TTL);
            return ['secret' => $secret, 'expiresAt' => $now + self::SETUP_TTL];
        });
    }

    public function activate(User $user, string $code, int $now, ?callable $onActivated = null): bool {
        return $this->withLockedState($user, false, function (?UserMfa $state) use ($code, $now, $onActivated): bool {
            if (
                !$state || $state->isEnabled() || !$state->getPendingTotpSecret()
                || ($state->getPendingExpiresAt() ?? 0) <= $now || $this->isBlockedState($state, $now)
            ) {
                return false;
            }
            $step = $this->totp->matchingStep($this->decrypt($state->getPendingTotpSecret()), $code, $now);
            if ($step === null) {
                $this->recordFailure($state, $now);
                return false;
            }
            $state->setTotpSecret($state->getPendingTotpSecret());
            $state->setPendingTotpSecret(null);
            $state->setPendingExpiresAt(null);
            $state->setLastTotpStep($step);
            $state->setFailedAttempts(0);
            $state->setBlockedUntil(null);
            if ($onActivated) {
                $onActivated();
            }
            return true;
        });
    }

    public function createChallenge(User $user, int $now): ?string {
        return $this->withLockedState($user, false, function (?UserMfa $state) use ($user, $now): ?string {
            if (!$state || !$state->isEnabled() || $this->isBlockedState($state, $now)) {
                return null;
            }
            $nonce = bin2hex(random_bytes(16));
            $expiresAt = $now + self::CHALLENGE_TTL;
            $state->setLoginChallengeNonce($nonce);
            $state->setLoginChallengeExpiresAt($expiresAt);
            return $this->signChallenge($user, $nonce, $expiresAt);
        });
    }

    public function verifyChallenge(User $user, string $challenge, string $code, int $now): bool {
        return $this->withLockedState($user, false, function (?UserMfa $state) use ($user, $challenge, $code, $now): bool {
            if (!$state || !$state->isEnabled() || $this->isBlockedState($state, $now)) {
                return false;
            }
            $claims = $this->verifyChallengeSignature($user, $challenge, $now);
            if (
                !$claims
                || !hash_equals((string)$state->getLoginChallengeNonce(), $claims['nonce'])
                || $state->getLoginChallengeExpiresAt() !== $claims['exp']
            ) {
                return false;
            }

            $step = $this->totp->matchingStep($this->decrypt((string)$state->getTotpSecret()), $code, $now);
            if ($step === null || ($state->getLastTotpStep() !== null && $step <= $state->getLastTotpStep())) {
                $this->recordFailure($state, $now);
                if ($this->isBlockedState($state, $now)) {
                    $state->setLoginChallengeNonce(null);
                    $state->setLoginChallengeExpiresAt(null);
                }
                return false;
            }

            // Success consumes this challenge and resets prior failures. A
            // valid login must not itself contribute to the lock threshold.
            $state->setLoginChallengeNonce(null);
            $state->setLoginChallengeExpiresAt(null);
            $state->setLastTotpStep($step);
            $state->setFailedAttempts(0);
            $state->setBlockedUntil(null);
            return true;
        });
    }

    /**
     * Serialize the MFA decision with token creation. The callback runs while
     * the user row is locked, so activation cannot commit between the check
     * and OAuth token persistence.
     *
     * @return array{kind: string, value?: mixed, challenge?: string}
     */
    public function issueToken(
        User $user,
        bool $compatIdentifier,
        ?string $challenge,
        ?string $code,
        int $now,
        callable $verifyPassword,
        callable $issue
    ): array {
        return $this->withLockedState($user, false, function (?UserMfa $state) use (
            $user,
            $compatIdentifier,
            $challenge,
            $code,
            $now,
            $verifyPassword,
            $issue
        ): array {
            if (!$state || !$state->isEnabled()) {
                return ['kind' => 'issued', 'value' => $issue()];
            }
            if ($compatIdentifier) {
                return ['kind' => 'compat_denied'];
            }
            if ($state->getPasswordBlockedUntil() !== null && $state->getPasswordBlockedUntil() > $now) {
                return ['kind' => 'blocked'];
            }
            if (!$verifyPassword()) {
                $passwordBlocked = $this->recordPasswordAttemptFailure($state, $now);
                return ['kind' => $passwordBlocked ? 'blocked' : 'bad_password'];
            }
            $this->resetPasswordAttemptFailures($state);
            if (!function_exists('sodium_crypto_secretbox')) {
                return ['kind' => 'protected_unavailable'];
            }
            if ($this->isBlockedState($state, $now)) {
                return ['kind' => 'blocked'];
            }
            if (!$challenge && !$code) {
                $nonce = bin2hex(random_bytes(16));
                $expiresAt = $now + self::CHALLENGE_TTL;
                $state->setLoginChallengeNonce($nonce);
                $state->setLoginChallengeExpiresAt($expiresAt);
                return ['kind' => 'mfa_required', 'challenge' => $this->signChallenge($user, $nonce, $expiresAt)];
            }
            if (!$challenge || !$code) {
                return ['kind' => 'invalid'];
            }
            if ($state->getLoginChallengeNonce() === null) {
                return ['kind' => 'invalid'];
            }

            if (($state->getLoginChallengeExpiresAt() ?? 0) <= $now) {
                $state->setLoginChallengeNonce(null);
                $state->setLoginChallengeExpiresAt(null);
                return ['kind' => 'challenge_expired'];
            }
            $claims = $this->verifyChallengeSignature($user, $challenge, $now);
            if (!$claims) {
                return ['kind' => 'invalid'];
            }
            if (
                !hash_equals($state->getLoginChallengeNonce(), $claims['nonce'])
                || $state->getLoginChallengeExpiresAt() !== $claims['exp']
            ) {
                return ['kind' => 'challenge_expired'];
            }
            $step = $this->totp->matchingStep($this->decrypt((string)$state->getTotpSecret()), $code, $now);
            if ($step === null || ($state->getLastTotpStep() !== null && $step <= $state->getLastTotpStep())) {
                $this->recordFailure($state, $now);
                if ($this->isBlockedState($state, $now)) {
                    $state->setLoginChallengeNonce(null);
                    $state->setLoginChallengeExpiresAt(null);
                }
                return ['kind' => $this->isBlockedState($state, $now) ? 'blocked' : 'invalid'];
            }

            $state->setLoginChallengeNonce(null);
            $state->setLoginChallengeExpiresAt(null);
            $state->setLastTotpStep($step);
            $state->setFailedAttempts(0);
            $state->setBlockedUntil(null);
            return ['kind' => 'issued', 'value' => $issue()];
        });
    }

    /**
     * Admission, password verification, and failure accounting are one
     * serialized transition; a successful concurrent request cannot clear a
     * lock created by another request.
     */
    public function checkPasswordAttempt(User $user, int $now, callable $verify): string {
        return $this->withLockedState($user, true, function (UserMfa $state) use ($now, $verify): string {
            if ($state->getPasswordBlockedUntil() !== null && $state->getPasswordBlockedUntil() > $now) {
                return 'blocked';
            }
            if (!$verify()) {
                return $this->recordPasswordAttemptFailure($state, $now) ? 'blocked' : 'invalid';
            }
            $this->resetPasswordAttemptFailures($state);
            return 'valid';
        });
    }

    /**
     * Fail-closed guard for OAuth password grants that do not carry the WebApp
     * MFA challenge. The supplied grant runs under the same user-row lock used
     * by MFA activation.
     *
     * @return array{kind: string, value?: mixed}
     */
    public function issuePasswordGrant(User $user, callable $issue): array {
        return $this->withLockedState($user, false, static function (?UserMfa $state) use ($issue): array {
            return $state?->isEnabled()
                ? ['kind' => 'mfa_required']
                : ['kind' => 'issued', 'value' => $issue()];
        });
    }

    public function isProtected(User $user): bool {
        return $this->isEnabled($user);
    }

    private function withLockedState(User $user, bool $create, callable $callback): mixed {
        if (!$this->hasMfaStorage()) {
            return $callback(null);
        }
        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($user, $create, $callback) {
            // The user row serializes first-time state creation as well as all
            // later MFA transitions, including across DB connections/hosts.
            $lockedUser = $entityManager->find(User::class, $user->getId(), LockMode::PESSIMISTIC_WRITE);
            if (!$lockedUser) {
                return $callback(null);
            }
            $entityManager->refresh($lockedUser);
            $repository = $entityManager->getRepository(UserMfa::class);
            $state = $repository->findOneBy(['user' => $lockedUser]);
            if ($state) {
                $entityManager->refresh($state);
            } elseif ($create) {
                $state = new UserMfa($lockedUser);
                $entityManager->persist($state);
            }
            return $callback($state);
        });
    }

    private function hasMfaStorage(): bool {
        if ($this->mfaStorageAvailable === null) {
            $this->mfaStorageAvailable = $this->entityManager->getConnection()
                ->createSchemaManager()
                ->tablesExist(['supla_user_mfa']);
        }
        return $this->mfaStorageAvailable;
    }

    private function recordPasswordAttemptFailure(UserMfa $state, int $now): bool {
        $attempts = $state->getPasswordFailedAttempts() + 1;
        $state->setPasswordFailedAttempts($attempts);
        if ($attempts >= self::MAX_FAILED_ATTEMPTS) {
            $state->setPasswordBlockedUntil($now + self::BLOCK_TTL);
            return true;
        }
        return false;
    }

    private function resetPasswordAttemptFailures(UserMfa $state): void {
        $state->setPasswordFailedAttempts(0);
        $state->setPasswordBlockedUntil(null);
    }

    private function recordFailure(UserMfa $state, int $now): void {
        $failures = $state->getFailedAttempts() + 1;
        $state->setFailedAttempts($failures);
        if ($failures >= self::MAX_FAILED_ATTEMPTS) {
            $state->setBlockedUntil($now + self::BLOCK_TTL);
        }
    }

    private function isBlockedState(UserMfa $state, int $now): bool {
        return $state->getBlockedUntil() !== null && $state->getBlockedUntil() > $now;
    }

    private function signChallenge(User $user, string $nonce, int $expiresAt): string {
        $payload = json_encode(['uid' => $user->getId(), 'exp' => $expiresAt, 'nonce' => $nonce], JSON_THROW_ON_ERROR);
        $encoded = $this->base64UrlEncode($payload);
        return $encoded . '.' . $this->base64UrlEncode(hash_hmac('sha256', $encoded, $this->appSecret, true));
    }

    private function verifyChallengeSignature(User $user, string $challenge, int $now): ?array {
        [$payload, $signature] = array_pad(explode('.', $challenge, 2), 2, '');
        $expected = $this->base64UrlEncode(hash_hmac('sha256', $payload, $this->appSecret, true));
        if ($payload === '' || !hash_equals($expected, $signature)) {
            return null;
        }
        $claims = json_decode($this->base64UrlDecode($payload), true);
        if (
            !is_array($claims)
            || ($claims['uid'] ?? null) !== $user->getId()
            || !is_int($claims['exp'] ?? null)
            || $claims['exp'] <= $now
            || !is_string($claims['nonce'] ?? null)
            || !preg_match('/^[a-f0-9]{32}$/', $claims['nonce'])
        ) {
            return null;
        }
        return $claims;
    }

    private function encrypt(string $value): string {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($value, $nonce, $this->encryptionKey()));
    }

    private function decrypt(string $value): string {
        $decoded = base64_decode($value, true);
        if ($decoded === false || strlen($decoded) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return '';
        }
        $nonce = substr($decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plaintext = sodium_crypto_secretbox_open(substr($decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $this->encryptionKey());
        return $plaintext === false ? '' : $plaintext;
    }

    private function encryptionKey(): string {
        return hash('sha256', $this->appSecret . '|webapp-totp', true);
    }

    private function base64UrlEncode(string $value): string {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): string {
        $decoded = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
        return $decoded === false ? '' : $decoded;
    }
}
