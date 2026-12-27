<?php

namespace App\Entity\Main;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'supla_user_mfa')]
class UserMfa {
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, unique: true, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(name: 'totp_secret', type: 'string', length: 255, nullable: true)]
    private ?string $totpSecret = null;

    #[ORM\Column(name: 'pending_totp_secret', type: 'string', length: 255, nullable: true)]
    private ?string $pendingTotpSecret = null;

    #[ORM\Column(name: 'pending_expires_at', type: 'integer', nullable: true)]
    private ?int $pendingExpiresAt = null;

    #[ORM\Column(name: 'login_challenge_nonce', type: 'string', length: 64, nullable: true)]
    private ?string $loginChallengeNonce = null;

    #[ORM\Column(name: 'login_challenge_expires_at', type: 'integer', nullable: true)]
    private ?int $loginChallengeExpiresAt = null;

    #[ORM\Column(name: 'failed_attempts', type: 'integer', options: ['default' => 0])]
    private int $failedAttempts = 0;

    #[ORM\Column(name: 'blocked_until', type: 'integer', nullable: true)]
    private ?int $blockedUntil = null;

    #[ORM\Column(name: 'last_totp_step', type: 'integer', nullable: true)]
    private ?int $lastTotpStep = null;

    #[ORM\Column(name: 'password_failed_attempts', type: 'integer', options: ['default' => 0])]
    private int $passwordFailedAttempts = 0;

    #[ORM\Column(name: 'password_blocked_until', type: 'integer', nullable: true)]
    private ?int $passwordBlockedUntil = null;

    public function __construct(User $user) {
        $this->user = $user;
    }

    public function isEnabled(): bool {
        return $this->totpSecret !== null;
    }

    public function getTotpSecret(): ?string {
        return $this->totpSecret;
    }

    public function setTotpSecret(?string $totpSecret): void {
        $this->totpSecret = $totpSecret;
    }

    public function getPendingTotpSecret(): ?string {
        return $this->pendingTotpSecret;
    }

    public function setPendingTotpSecret(?string $pendingTotpSecret): void {
        $this->pendingTotpSecret = $pendingTotpSecret;
    }

    public function getPendingExpiresAt(): ?int {
        return $this->pendingExpiresAt;
    }

    public function setPendingExpiresAt(?int $pendingExpiresAt): void {
        $this->pendingExpiresAt = $pendingExpiresAt;
    }

    public function getLoginChallengeNonce(): ?string {
        return $this->loginChallengeNonce;
    }

    public function setLoginChallengeNonce(?string $loginChallengeNonce): void {
        $this->loginChallengeNonce = $loginChallengeNonce;
    }

    public function getLoginChallengeExpiresAt(): ?int {
        return $this->loginChallengeExpiresAt;
    }

    public function setLoginChallengeExpiresAt(?int $loginChallengeExpiresAt): void {
        $this->loginChallengeExpiresAt = $loginChallengeExpiresAt;
    }

    public function getFailedAttempts(): int {
        return $this->failedAttempts;
    }

    public function setFailedAttempts(int $failedAttempts): void {
        $this->failedAttempts = $failedAttempts;
    }

    public function getBlockedUntil(): ?int {
        return $this->blockedUntil;
    }

    public function setBlockedUntil(?int $blockedUntil): void {
        $this->blockedUntil = $blockedUntil;
    }

    public function getLastTotpStep(): ?int {
        return $this->lastTotpStep;
    }

    public function setLastTotpStep(?int $lastTotpStep): void {
        $this->lastTotpStep = $lastTotpStep;
    }

    public function getPasswordFailedAttempts(): int {
        return $this->passwordFailedAttempts;
    }

    public function setPasswordFailedAttempts(int $attempts): void {
        $this->passwordFailedAttempts = $attempts;
    }

    public function getPasswordBlockedUntil(): ?int {
        return $this->passwordBlockedUntil;
    }

    public function setPasswordBlockedUntil(?int $blockedUntil): void {
        $this->passwordBlockedUntil = $blockedUntil;
    }
}
