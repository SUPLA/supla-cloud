<?php
namespace App\Model\Audit;

use App\Enums\AuthenticationFailureReason;
use App\Model\RealClientIpResolver;
use Doctrine\ORM\EntityManagerInterface;

readonly class FailedAuthAttemptsUserBlocker {
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RealClientIpResolver $clientIpResolver,
        private bool $enabled,
        private int $maxFailedAttempts,
        private int $blockTimeInSeconds,
    ) {
    }

    public function authenticationFailureReason(string $username): ?int {
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('CALL supla_check_authentication_allowed(?, ?, ?, ?, ?, @auth_reason)', [
            $username,
            $this->clientIpResolver->getRealIp(),
            (int) $this->enabled,
            $this->maxFailedAttempts,
            $this->blockTimeInSeconds,
        ]);
        $reason = $connection->fetchOne('SELECT @auth_reason');
        return $reason === null ? null : (int) $reason;
    }

    public function isAuthenticationFailureLimitExceeded(string $username): bool {
        return $this->authenticationFailureReason($username) === AuthenticationFailureReason::BLOCKED;
    }
}
