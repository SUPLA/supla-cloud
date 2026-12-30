<?php
namespace App\Tests\Integration\Auth;

use App\Enums\AuthenticationFailureReason;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\Traits\SuplaApiHelper;
use Doctrine\DBAL\Exception;

class AuthenticationProceduresIntegrationTest extends IntegrationTestCase {
    use SuplaApiHelper;

    private function check(string $username, ?string $ip, bool $enabled = true): ?int {
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement('CALL supla_check_authentication_allowed(?, ?, ?, 3, 1200, @reason)', [$username, $ip, (int) $enabled]);
        $reason = $connection->fetchOne('SELECT @reason');
        return $reason === null ? null : (int) $reason;
    }

    public function testChecksAccountAndBruteForcePrecedence(): void {
        $user = $this->createConfirmedUser();
        $email = $user->getEmail();
        $connection = $this->getEntityManager()->getConnection();
        $this->assertNull($this->check($email, '2001:db8::1'));
        $this->assertSame(AuthenticationFailureReason::NOT_EXISTS, $this->check('missing@example.com', null));
        for ($i = 0; $i < 3; ++$i) {
            $connection->executeStatement('CALL supla_on_authentication_failure(?, ?, ?)', [$email, '2001:db8::1', 2]);
        }
        $this->assertSame(AuthenticationFailureReason::BLOCKED, $this->check($email, '2001:db8::1'));
        $this->assertNull($this->check($email, '2001:db8::2'));
        $this->assertSame(AuthenticationFailureReason::BLOCKED, $this->check($email, null));
        $this->assertNull($this->check($email, null, false));
        $connection->executeStatement('UPDATE supla_user SET enabled = 0 WHERE id = ?', [$user->getId()]);
        $this->assertSame(AuthenticationFailureReason::BLOCKED, $this->check($email, null));
        $this->assertSame(AuthenticationFailureReason::DISABLED, $this->check($email, null, false));
    }

    public function testSuccessAndPasswordResetInterruptFailureSeries(): void {
        $user = $this->createConfirmedUser();
        $email = $user->getEmail();
        $connection = $this->getEntityManager()->getConnection();
        for ($i = 0; $i < 2; ++$i) {
            $connection->executeStatement('CALL supla_on_authentication_failure(?, ?, 2)', [$email, '1.2.3.4']);
        }
        $connection->executeStatement('CALL supla_on_authentication_success(?, ?)', [$email, '1.2.3.4']);
        $connection->executeStatement('CALL supla_on_authentication_failure(?, ?, 2)', [$email, '1.2.3.4']);
        $this->assertNull($this->check($email, '1.2.3.4'));
        $connection->executeStatement(
            'INSERT INTO supla_audit (user_id, event, created_at, ip, text_param) VALUES (?, 3, UTC_TIMESTAMP(), CONCAT(UNHEX(?), INET6_ATON(?)), ?)',
            [$user->getId(), '00000000000000000000FFFF', '1.2.3.4', $email]
        );
        $connection->executeStatement('CALL supla_on_authentication_failure(?, ?, 2)', [$email, '1.2.3.4']);
        $connection->executeStatement('CALL supla_on_authentication_failure(?, ?, 2)', [$email, '1.2.3.4']);
        $connection->executeStatement('CALL supla_on_authentication_failure(?, ?, 3)', [$email, '1.2.3.4']);
        $this->assertNull($this->check($email, '1.2.3.4'));
    }

    public function testInvalidInputDoesNotWriteAuditOrNotification(): void {
        $user = $this->createConfirmedUser();
        $connection = $this->getEntityManager()->getConnection();
        $auditCount = (int) $connection->fetchOne('SELECT COUNT(*) FROM supla_audit');
        $notificationCount = (int) $connection->fetchOne('SELECT COUNT(*) FROM supla_email_notifications');
        try {
            $connection->executeStatement('CALL supla_on_authentication_failure(?, ?, ?)', [$user->getEmail(), 'invalid-ip', 2]);
            $this->fail('Invalid IP should be rejected.');
        } catch (Exception $e) {
            $this->assertSame($auditCount, (int) $connection->fetchOne('SELECT COUNT(*) FROM supla_audit'));
            $this->assertSame($notificationCount, (int) $connection->fetchOne('SELECT COUNT(*) FROM supla_email_notifications'));
        }
    }

    public function testCallerCanRollBackBothWrites(): void {
        $user = $this->createConfirmedUser();
        $connection = $this->getEntityManager()->getConnection();
        $auditCount = (int) $connection->fetchOne('SELECT COUNT(*) FROM supla_audit');
        $notificationCount = (int) $connection->fetchOne('SELECT COUNT(*) FROM supla_email_notifications');
        $connection->beginTransaction();
        $connection->executeStatement('CALL supla_on_authentication_success(?, ?)', [$user->getEmail(), '1.2.3.4']);
        $connection->rollBack();
        $this->assertSame($auditCount, (int) $connection->fetchOne('SELECT COUNT(*) FROM supla_audit'));
        $this->assertSame($notificationCount, (int) $connection->fetchOne('SELECT COUNT(*) FROM supla_email_notifications'));
    }

    public function testBlockedAndUnknownAccountFailuresDoNotEnqueueNotifications(): void {
        $user = $this->createConfirmedUser();
        $connection = $this->getEntityManager()->getConnection();
        $count = (int) $connection->fetchOne('SELECT COUNT(*) FROM supla_email_notifications');
        $connection->executeStatement('CALL supla_on_authentication_failure(?, ?, 3)', [$user->getEmail(), '1.2.3.4']);
        $connection->executeStatement('CALL supla_on_authentication_failure(?, ?, 1)', ['missing@example.com', '1.2.3.4']);
        $connection->executeStatement('UPDATE supla_user SET enabled = 0 WHERE id = ?', [$user->getId()]);
        $connection->executeStatement('CALL supla_on_authentication_failure(?, ?, 4)', [$user->getEmail(), '1.2.3.4']);
        $this->assertSame($count, (int) $connection->fetchOne('SELECT COUNT(*) FROM supla_email_notifications'));
        $this->assertSame(3, (int) $connection->fetchOne('SELECT COUNT(*) FROM supla_audit WHERE event = 2'));
    }
}
