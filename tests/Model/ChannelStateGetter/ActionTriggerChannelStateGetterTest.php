<?php
namespace App\Tests\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFlags;
use App\Model\ChannelStateGetter\ActionTriggerChannelStateGetter;
use App\Supla\SuplaServer;
use App\Supla\SuplaServerIsDownException;
use PHPUnit\Framework\TestCase;

class ActionTriggerChannelStateGetterTest extends TestCase {
    /** @dataProvider states */
    public function testState(?array $value, array $expected): void {
        $channel = $this->createMock(IODeviceChannel::class);
        $channel->method('getFlags')->willReturn(ChannelFlags::BUTTON_MODE_SUPPORTED);
        $server = $this->createMock(SuplaServer::class);
        $server->method('getActionTriggerValue')->with($channel)->willReturn($value);
        $getter = new ActionTriggerChannelStateGetter();
        $getter->setSuplaServer($server);
        $this->assertSame($expected, $getter->getState($channel));
    }

    public static function states(): array {
        return [
            [[0, 0], ['buttonMode' => 'NOT_SET', 'weeklyScheduleEnabled' => false, 'temporaryUnlockActive' => false]],
            [[1, 1], ['buttonMode' => 'LOCKED', 'weeklyScheduleEnabled' => true, 'temporaryUnlockActive' => false]],
            [[6, 2], ['buttonMode' => 'LOCKED_TEMPORARY_UNLOCK_ALLOWED', 'weeklyScheduleEnabled' => false, 'temporaryUnlockActive' => true]],
            [[6, 3], ['buttonMode' => 'LOCKED_TEMPORARY_UNLOCK_ALLOWED', 'weeklyScheduleEnabled' => true, 'temporaryUnlockActive' => true]],
            [[7, 128], ['buttonMode' => 'UNKNOWN', 'weeklyScheduleEnabled' => false, 'temporaryUnlockActive' => false]],
            [[4, 255], ['buttonMode' => 'UNKNOWN', 'weeklyScheduleEnabled' => true, 'temporaryUnlockActive' => true]],
            [null, []],
        ];
    }

    public function testUnsupportedChannelIsNotQueried(): void {
        $channel = $this->createMock(IODeviceChannel::class);
        $channel->method('getFlags')->willReturn(0);
        $server = $this->createMock(SuplaServer::class);
        $server->expects($this->never())->method('getActionTriggerValue');
        $getter = new ActionTriggerChannelStateGetter();
        $getter->setSuplaServer($server);
        $this->assertSame([], $getter->getState($channel));
    }

    public function testServerUnavailableLeavesConnectionStateUntouched(): void {
        $channel = $this->createMock(IODeviceChannel::class);
        $channel->method('getFlags')->willReturn(ChannelFlags::BUTTON_MODE_SUPPORTED);
        $server = $this->createMock(SuplaServer::class);
        $server->method('getActionTriggerValue')->willThrowException(new SuplaServerIsDownException());
        $getter = new ActionTriggerChannelStateGetter();
        $getter->setSuplaServer($server);
        $this->assertSame([], $getter->getState($channel));
    }
}
