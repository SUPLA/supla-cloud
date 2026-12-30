<?php
namespace App\Tests\DependencyInjection;

use App\Command\Cyclic\ClearObsoleteAuditEntriesCommand;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class AuditRetentionEnvironmentTest extends KernelTestCase {
    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testEnvironmentOverridesAuditRetention() {
        putenv('SUPLA_AUDIT_RETENTION_DAYS=21');
        putenv('SUPLA_AUDIT_RETENTION_DAYS_BY_EVENT={"DIRECT_LINK_EXECUTION":7,"AUTHENTICATION_FAILURE":30}');
        self::bootKernel();
        $command = self::getContainer()->get(ClearObsoleteAuditEntriesCommand::class);
        $defaultDays = new \ReflectionProperty($command, 'deleteOlderThanDays');
        $customDays = new \ReflectionProperty($command, 'deleteOlderThanDaysCustom');
        $this->assertSame(21, $defaultDays->getValue($command));
        $this->assertSame([
            'DIRECT_LINK_EXECUTION' => 7,
            'AUTHENTICATION_FAILURE' => 30,
        ], $customDays->getValue($command));
    }
}
