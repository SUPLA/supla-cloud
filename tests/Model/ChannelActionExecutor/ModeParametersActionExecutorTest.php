<?php
namespace App\Tests\Model\ChannelActionExecutor;

use App\Entity\EntityUtils;
use App\Entity\Main\IODeviceChannelGroup;
use App\Entity\Main\User;
use App\Enums\ChannelFlags;
use App\Enums\ChannelFunction;
use App\Enums\ChannelFunctionAction;
use App\Exception\ApiExceptionWithDetails;
use App\Model\ChannelActionExecutor\SetAtParametersActionExecutor;
use App\Model\ChannelActionExecutor\SetRelayParametersActionExecutor;
use App\Model\ChannelActionExecutor\SwitchToManualModeActionExecutor;
use App\Model\ChannelActionExecutor\SwitchToProgramModeActionExecutor;
use App\Supla\SuplaServer;
use App\Tests\Integration\Traits\UnitTestHelper;
use App\Tests\Traits\ChannelStub;
use PHPUnit\Framework\TestCase;

class ModeParametersActionExecutorTest extends TestCase {
    use UnitTestHelper;

    private const FLAGS = ChannelFlags::BUTTON_MODE_SUPPORTED | ChannelFlags::BUTTON_TEMPORARY_UNLOCK_SUPPORTED
        | ChannelFlags::RELAY_MODE_NOT_SET_SUPPORTED | ChannelFlags::RELAY_MODE_START_SUPPORTED
        | ChannelFlags::RELAY_MODE_FORCED_SUPPORTED | ChannelFlags::RELAY_MODE_AUTOMATIC_SUPPORTED
        | ChannelFlags::WEEKLY_SCHEDULE;

    /** @dataProvider validModes */
    public function testValidModes(string $class, string $function, array $params, string $command): void {
        $executor = new $class();
        $channel = (new ChannelStub(ChannelFunction::$function(), $this))->id(111)->flags(self::FLAGS);
        $server = $this->createMock(SuplaServer::class);
        $server->expects($this->once())->method('executeCommand')->with($command)->willReturn('OK:111');
        $executor->setSuplaServer($server);
        $this->assertSame($params, $executor->validateAndTransformActionParamsFromApi($channel, $params));
        $executor->execute($channel, $params);
    }

    public static function validModes(): array {
        $cases = [];
        foreach (['NOT_SET' => 0, 'LOCKED' => 1, 'LOCKED_TEMPORARY_UNLOCK_ALLOWED' => 6, 'CMD_TEMPORARY_UNLOCK' => 7] as $mode => $id) {
            $cases[] = [SetAtParametersActionExecutor::class, 'ACTION_TRIGGER', ['mode' => $mode], "ACTION-SET-AT-PARAMETERS:222,333,111,$id"];
        }
        foreach ([0, 64800] as $duration) {
            $cases[] = [
                SetAtParametersActionExecutor::class, 'ACTION_TRIGGER',
                ['mode' => 'CMD_TEMPORARY_UNLOCK', 'durationSec' => $duration],
                "ACTION-SET-AT-PARAMETERS:222,333,111,7,$duration",
            ];
        }
        foreach (['NOT_SET' => 0, 'START_ON' => 1, 'START_OFF' => 2, 'FORCED_ON' => 3, 'FORCED_OFF' => 4, 'AUTOMATIC' => 5] as $mode => $id) {
            $cases[] = [SetRelayParametersActionExecutor::class, 'POWERSWITCH', ['mode' => $mode], "ACTION-SET-RELAY-PARAMETERS:222,333,111,$id"];
        }
        return $cases;
    }

    /** @dataProvider invalidModes */
    public function testInvalidParameters(string $class, string $function, array $params, int $flags): void {
        $channel = (new ChannelStub(ChannelFunction::$function()))->flags($flags);
        $this->expectException(\InvalidArgumentException::class);
        (new $class())->validateAndTransformActionParamsFromApi($channel, $params);
    }

    public static function invalidModes(): array {
        $cases = [];
        foreach (
            [[], ['mode' => 2], ['mode' => 3], ['mode' => 'CMD_WEEKLY_SCHEDULE'], ['mode' => 'CMD_SWITCH_TO_MANUAL'],
            ['mode' => 'CMD_TEMPORARY_UNLOCK', 'durationSec' => -1],
            ['mode' => 'CMD_TEMPORARY_UNLOCK', 'durationSec' => 64801],
            ['mode' => 'CMD_TEMPORARY_UNLOCK', 'durationSec' => '1'],
            ['mode' => 'CMD_TEMPORARY_UNLOCK', 'durationSec' => 1.5],
            ['mode' => 'CMD_TEMPORARY_UNLOCK', 'durationSec' => null],
            ['mode' => 'CMD_TEMPORARY_UNLOCK', 'durationSec' => true],
            ['mode' => 'LOCKED', 'durationSec' => 0], ['mode' => 'LOCKED', 'extra' => true]] as $params
        ) {
            $cases[] = [SetAtParametersActionExecutor::class, 'ACTION_TRIGGER', $params, self::FLAGS];
        }
        foreach (
            [['mode' => 'CMD_WEEKLY_SCHEDULE'], ['mode' => 'CMD_SWITCH_TO_MANUAL'],
            ['mode' => 6], ['mode' => 7], ['mode' => 'START_ON', 'durationSec' => 0]] as $params
        ) {
            $cases[] = [SetRelayParametersActionExecutor::class, 'POWERSWITCH', $params, self::FLAGS];
        }
        $cases[] = [SetAtParametersActionExecutor::class, 'ACTION_TRIGGER', ['mode' => 'LOCKED'], 0];
        $cases[] = [SetAtParametersActionExecutor::class, 'ACTION_TRIGGER', ['mode' => 'CMD_TEMPORARY_UNLOCK'], ChannelFlags::BUTTON_MODE_SUPPORTED];
        foreach (['NOT_SET', 'START_ON', 'START_OFF', 'FORCED_ON', 'FORCED_OFF', 'AUTOMATIC'] as $mode) {
            $cases[] = [SetRelayParametersActionExecutor::class, 'POWERSWITCH', ['mode' => $mode], 0];
        }
        $cases[] = [SetRelayParametersActionExecutor::class, 'POWERSWITCH', ['mode' => 'FORCED_ON'], ChannelFlags::RELAY_MODE_START_SUPPORTED];
        $cases[] = [SetRelayParametersActionExecutor::class, 'POWERSWITCH', ['mode' => 'START_OFF'], ChannelFlags::RELAY_MODE_FORCED_SUPPORTED];
        $cases[] = [SetRelayParametersActionExecutor::class, 'HVAC_THERMOSTAT', ['mode' => 'NOT_SET'], self::FLAGS];
        return $cases;
    }

    public function testDiscoveryAndSeparateSwitchActions(): void {
        foreach (['ACTION_TRIGGER', 'POWERSWITCH'] as $function) {
            $channel = (new ChannelStub(ChannelFunction::$function(), $this))->id(111)->flags(self::FLAGS);
            $ids = EntityUtils::mapToIds($channel->getPossibleActions());
            $this->assertContains($function === 'ACTION_TRIGGER' ? 236 : 237, $ids);
            $this->assertContains(231, $ids);
            $this->assertContains(232, $ids);
            foreach ([SwitchToProgramModeActionExecutor::class => 'PROGRAM', SwitchToManualModeActionExecutor::class => 'MANUAL'] as $class => $mode) {
                $executor = new $class();
                $server = $this->createMock(SuplaServer::class);
                $server->expects($this->once())->method('executeCommand')->with("ACTION-SWITCH-TO-$mode-MODE:222,333,111")->willReturn('OK:111');
                $executor->setSuplaServer($server);
                $executor->execute($channel);
            }
            $channel->flags(0);
            $ids = EntityUtils::mapToIds($channel->getPossibleActions());
            $this->assertNotContains(231, $ids);
            $this->assertNotContains(232, $ids);
            $this->assertNotContains($function === 'ACTION_TRIGGER' ? 236 : 237, $ids);
        }
        $this->assertSame(236, ChannelFunctionAction::fromString('SET_AT_PARAMETERS')->getId());
        $this->assertSame(237, ChannelFunctionAction::fromString('SET_RELAY_PARAMETERS')->getId());
        $this->assertNotEmpty(ChannelFunctionAction::SET_AT_PARAMETERS()->getCaption());
        $this->assertNotEmpty(ChannelFunctionAction::SET_RELAY_PARAMETERS()->getCaption());
    }

    public function testServerFailureIsPropagated(): void {
        $channel = (new ChannelStub(ChannelFunction::ACTION_TRIGGER(), $this))->flags(self::FLAGS);
        $server = $this->createMock(SuplaServer::class);
        $server->method('executeCommand')->willReturn('FAIL:1');
        $executor = new SetAtParametersActionExecutor();
        $executor->setSuplaServer($server);
        $this->expectException(ApiExceptionWithDetails::class);
        $executor->execute($channel, ['mode' => 'CMD_TEMPORARY_UNLOCK']);
    }

    public function testSwitchRequiresWeeklyScheduleCapability(): void {
        $channel = (new ChannelStub(ChannelFunction::ACTION_TRIGGER()))->flags(ChannelFlags::BUTTON_MODE_SUPPORTED);
        $this->expectException(\InvalidArgumentException::class);
        (new SwitchToManualModeActionExecutor())->validateAndTransformActionParamsFromApi($channel, []);
    }

    public function testModeActionsRejectGroups(): void {
        $user = $this->createEntityMock(User::class, 222);
        $group = new IODeviceChannelGroup($user);
        $this->expectException(\InvalidArgumentException::class);
        (new SetRelayParametersActionExecutor())->validateAndTransformActionParamsFromApi($group, ['mode' => 'NOT_SET']);
    }
}
