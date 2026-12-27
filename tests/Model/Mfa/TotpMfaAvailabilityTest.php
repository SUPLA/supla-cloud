<?php

namespace App\Tests\Model\Mfa;

use App\Model\Mfa\Totp;
use App\Model\Mfa\TotpMfa;
use App\Entity\Main\User;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class TotpMfaAvailabilityTest extends TestCase {
    public function testFeatureIsAvailableOnlyInTestEnvironment(): void {
        $schemaManager = $this->createMock(AbstractSchemaManager::class);
        $schemaManager->method('tablesExist')->with(['supla_user_mfa'])->willReturn(true);
        $connection = $this->createMock(Connection::class);
        $connection->method('createSchemaManager')->willReturn($schemaManager);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        self::assertTrue((new TotpMfa(new Totp(), $entityManager, 'test-secret', 'test'))->isAvailable());
        self::assertFalse((new TotpMfa(new Totp(), $entityManager, 'prod-secret', 'prod'))->isAvailable());
        self::assertFalse((new TotpMfa(new Totp(), $entityManager, 'dev-secret', 'dev'))->isAvailable());
        self::assertTrue((new TotpMfa(new Totp(), $entityManager, 'dev-secret', 'dev', true))->isAvailable());
        self::assertFalse((new TotpMfa(new Totp(), $entityManager, 'prod-secret', 'prod', true))->isAvailable());
        self::assertFalse((new TotpMfa(new Totp(), $entityManager, 'prod-secret', 'production', true))->isAvailable());
    }

    public function testMissingMfaSchemaDoesNotBreakLegacyPasswordCompatibility(): void {
        $schemaManager = $this->createMock(AbstractSchemaManager::class);
        $schemaManager->method('tablesExist')->with(['supla_user_mfa'])->willReturn(false);
        $connection = $this->createMock(Connection::class);
        $connection->method('createSchemaManager')->willReturn($schemaManager);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $mfa = new TotpMfa(new Totp(), $entityManager, 'prod-secret', 'prod');

        self::assertFalse($mfa->isAvailable());
        self::assertSame(
            ['kind' => 'issued', 'value' => 'legacy-token'],
            $mfa->issuePasswordGrant(new User(), static fn() => 'legacy-token')
        );
    }
}
