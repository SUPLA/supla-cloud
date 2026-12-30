<?php
namespace App\Tests\Integration\Command\Cyclic;

use App\Command\Cyclic\ClearObsoleteAuditEntriesCommand;
use App\Enums\AuditedEvent;
use App\Model\Audit\Audit;
use App\Model\TimeProvider;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\Traits\TestTimeProvider;
use Symfony\Component\Console\Tester\CommandTester;

/** @small */
class AuditRetentionOverridesIntegrationTest extends IntegrationTestCase {
    public function testCustomRulesOverrideConfiguredRulesAndDefault() {
        $audit = self::getContainer()->get(Audit::class);
        $audit->newEntry(AuditedEvent::DIRECT_LINK_EXECUTION())->buildAndFlush();
        $audit->newEntry(AuditedEvent::AUTHENTICATION_FAILURE())->buildAndFlush();
        $audit->newEntry(AuditedEvent::SCHEDULE_BROKEN_DISABLED())->buildAndFlush();
        $command = new ClearObsoleteAuditEntriesCommand(
            $audit->getRepository(),
            self::getContainer()->get(TimeProvider::class),
            20,
            ['DIRECT_LINK_EXECUTION' => 2],
            ['DIRECT_LINK_EXECUTION' => 40, 'AUTHENTICATION_FAILURE' => 10]
        );
        $tester = new CommandTester($command);
        TestTimeProvider::setTime('+30 days');
        $this->assertSame(0, $tester->execute([]));
        $entries = $audit->getRepository()->findAll();
        $this->assertCount(1, $entries);
        $this->assertEquals(AuditedEvent::DIRECT_LINK_EXECUTION(), $entries[0]->getEvent());
        TestTimeProvider::setTime('+45 days');
        $this->assertSame(0, $tester->execute([]));
        $this->assertCount(0, $audit->getRepository()->findAll());
    }
}
