<?php
/*
 Copyright (C) AC SOFTWARE SP. Z O.O.

 This program is free software; you can redistribute it and/or
 modify it under the terms of the GNU General Public License
 as published by the Free Software Foundation; either version 2
 of the License, or (at your option) any later version.
 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 GNU General Public License for more details.
 You should have received a copy of the GNU General Public License
 along with this program; if not, write to the Free Software
 Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA  02111-1307, USA.
 */

namespace App\Tests\Entity;

use App\Entity\EntityUtils;
use App\Entity\Main\IODevice;
use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelBits;
use App\Enums\ChannelFlags;
use App\Enums\ChannelFunction;
use App\Enums\ChannelFunctionAction;
use App\Enums\ChannelType;
use Assert\InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class IODeviceChannelTest extends TestCase {
    public function testSettingParams() {
        $channel = new \App\Entity\Main\IODeviceChannel();
        $channel->setParam(2, 3);
        $this->assertEquals(3, $channel->getParam2());
        $this->assertEquals(3, $channel->getParam(2));
    }

    public function testSettingInvalidParam() {
        $this->expectException(InvalidArgumentException::class);
        $channel = new IODeviceChannel();
        $channel->setParam(50, 3);
    }

    public function testSettingLocation() {
        $channel = new \App\Entity\Main\IODeviceChannel();
        $location = $this->createMock(\App\Entity\Main\Location::class);
        $channel->setLocation($location);
        $this->assertEquals($location, $channel->getLocation());
        $this->assertFalse($channel->hasInheritedLocation());
    }

    public function testGettingLocationFromDevice() {
        $channel = new \App\Entity\Main\IODeviceChannel();
        $location = $this->createMock(\App\Entity\Main\Location::class);
        $ioDevice = $this->createMock(IODevice::class);
        $ioDevice->method('getLocation')->willReturn($location);
        EntityUtils::setField($channel, 'iodevice', $ioDevice);
        $this->assertEquals($location, $channel->getLocation());
        $this->assertTrue($channel->hasInheritedLocation());
    }

    public function testSettingTheSameLocationAsDeviceClearsInheritance() {
        $channel = new \App\Entity\Main\IODeviceChannel();
        $location = $this->createMock(\App\Entity\Main\Location::class);
        $ioDevice = $this->createMock(IODevice::class);
        $ioDevice->method('getLocation')->willReturn($location);
        EntityUtils::setField($channel, 'iodevice', $ioDevice);
        $channel->setLocation($location);
        $this->assertEquals($location, $channel->getLocation());
        $this->assertFalse($channel->hasInheritedLocation());
    }

    public function testGettingUnknownFunction() {
        $channel = new \App\Entity\Main\IODeviceChannel();
        EntityUtils::setField($channel, 'function', 123);
        $this->assertEquals(ChannelFunction::UNSUPPORTED()->getName(), $channel->getFunction()->getName());
        $this->assertEquals(123, $channel->getFunction()->getId());
    }

    public function testGettingUnknownType() {
        $channel = new \App\Entity\Main\IODeviceChannel();
        EntityUtils::setField($channel, 'type', 123);
        $this->assertEquals(ChannelType::UNSUPPORTED()->getName(), $channel->getType()->getName());
        $this->assertEquals(123, $channel->getType()->getId());
    }

    public function testSettingChannelParams() {
        $channel = new \App\Entity\Main\IODeviceChannel();
        $channel->setParam(1, 1);
        $this->assertEquals(1, $channel->getParam(1));
        $channel->setParam(2, 10);
        $this->assertEquals(10, $channel->getParam(2));
        $channel->setParam(3, 33);
        $this->assertEquals(33, $channel->getParam(3));
        $channel->setParam(4, 11);
        $this->assertEquals(11, $channel->getParam(4));
    }

    public function testSettingInvalidChannelParam0() {
        $this->expectException(InvalidArgumentException::class);
        $channel = new \App\Entity\Main\IODeviceChannel();
        $channel->setParam(0, 111);
    }

    public function testSettingInvalidChannelParam5() {
        $this->expectException(InvalidArgumentException::class);
        $channel = new \App\Entity\Main\IODeviceChannel();
        $channel->setParam(5, 111);
    }

    public function testGettingPossibleActions() {
        $channel = new \App\Entity\Main\IODeviceChannel();
        $channel->setFunction(ChannelFunction::LIGHTSWITCH());
        $functionIds = EntityUtils::mapToIds($channel->getPossibleActions());
        $this->assertEquals([
            ChannelFunctionAction::TURN_ON,
            ChannelFunctionAction::TURN_OFF,
            ChannelFunctionAction::TOGGLE,
            ChannelFunctionAction::COPY,
        ], $functionIds);
    }

    public function testGettingPossibleActionsForRollerShutter() {
        $channel = new \App\Entity\Main\IODeviceChannel();
        $channel->setFunction(ChannelFunction::CONTROLLINGTHEROLLERSHUTTER());
        $functionIds = EntityUtils::mapToIds($channel->getPossibleActions());
        $this->assertEquals([
            ChannelFunctionAction::REVEAL,
            ChannelFunctionAction::SHUT,
            ChannelFunctionAction::REVEAL_PARTIALLY,
            ChannelFunctionAction::SHUT_PARTIALLY,
            ChannelFunctionAction::STOP,
            ChannelFunctionAction::COPY,
        ], $functionIds);
    }

    public function testGettingPossibleActionsForRollerShutterWithStartStopActionsSupported() {
        $channel = new \App\Entity\Main\IODeviceChannel();
        $channel->setFunction(ChannelFunction::CONTROLLINGTHEROLLERSHUTTER());
        EntityUtils::setField($channel, 'flags', ChannelFlags::getAllFeaturesFlag());
        $functionIds = EntityUtils::mapToIds($channel->getPossibleActions());
        $this->assertEquals([
            ChannelFunctionAction::REVEAL,
            ChannelFunctionAction::SHUT,
            ChannelFunctionAction::REVEAL_PARTIALLY,
            ChannelFunctionAction::SHUT_PARTIALLY,
            ChannelFunctionAction::STOP,
            ChannelFunctionAction::COPY,
            ChannelFunctionAction::UP_OR_STOP,
            ChannelFunctionAction::DOWN_OR_STOP,
            ChannelFunctionAction::STEP_BY_STEP,
        ], $functionIds);
    }

    public function testActionTriggerVisibilityCanBeChanged() {
        $channel = new IODeviceChannel();
        $channel->setFunction(ChannelFunction::ACTION_TRIGGER());
        $this->assertFalse($channel->getHidden());
        $channel->setHidden(true);
        $this->assertTrue($channel->getHidden());
        $channel->setHidden(false);
        $this->assertFalse($channel->getHidden());
    }

    public function testUnsignedChannelFlagsPreserveAllBits(): void {
        $channel = new IODeviceChannel();
        $cases = [
            [null, 0],
            [PHP_INT_MIN, PHP_INT_MIN],
            ['0', 0],
            ['00000000000000000000001', 1],
            ['9223372036854775807', PHP_INT_MAX],
            ['9223372036854775808', PHP_INT_MIN],
            ['9223372036854776320', PHP_INT_MIN | ChannelFlags::ALWAYS_ALLOW_CHANNEL_DELETION],
            ['17348803955089539072', -1097940118620012544],
            ['808457102774304768', 808457102774304768],
            ['18446744073709551615', -1],
        ];
        foreach ($cases as [$storedFlags, $expected]) {
            EntityUtils::setField($channel, 'flags', $storedFlags);
            $this->assertSame($expected, $channel->getFlags(), (string) $storedFlags);
        }
    }

    public function testLargeFlagsAreUsedForChannelDeletionAndActions(): void {
        $channel = new IODeviceChannel();
        $highBit = new class (PHP_INT_MIN) extends ChannelBits {
            const HIGH = PHP_INT_MIN;
        };
        EntityUtils::setField($channel, 'iodevice', new IODevice());
        EntityUtils::setField($channel, 'flags', '17348803955089539072');
        $this->assertFalse($channel->isDeletable());
        $this->assertTrue(ChannelFlags::HAS_EXTENDED_CHANNEL_STATE()->isOn($channel->getFlags()));
        $this->assertFalse(ChannelFlags::ALWAYS_ALLOW_CHANNEL_DELETION()->isOn($channel->getFlags()));
        $this->assertTrue($highBit->isOn($channel->getFlags()));

        EntityUtils::setField($channel, 'flags', '9223372036854776320');
        $this->assertTrue($channel->isDeletable());

        $channel->setFunction(ChannelFunction::CONTROLLINGTHEROLLERSHUTTER());
        EntityUtils::setField($channel, 'flags', '9223372036854775936');
        $this->assertContains(ChannelFunctionAction::STEP_BY_STEP, EntityUtils::mapToIds($channel->getPossibleActions()));
        EntityUtils::setField($channel, 'flags', '9223372036854775808');
        $this->assertNotContains(ChannelFunctionAction::STEP_BY_STEP, EntityUtils::mapToIds($channel->getPossibleActions()));
        EntityUtils::setField($channel, 'flags', '808457102774304768');
        $this->assertFalse($highBit->isOn($channel->getFlags()));
    }

    public function testFlagsOutsideTheUnsigned64BitRangeAreRejected(): void {
        $channel = new IODeviceChannel();
        EntityUtils::setField($channel, 'flags', '18446744073709551616');
        $this->expectException(\UnexpectedValueException::class);
        $channel->getFlags();
    }
}
