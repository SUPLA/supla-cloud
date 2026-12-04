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

namespace App\Tests\Integration\Model\UserConfigTranslator;

use App\DataFixtures\DevicesFixture;
use App\Entity\Main\Location;
use App\Entity\Main\User;
use App\Enums\ChannelFunction;
use App\Model\UserConfigTranslator\SubjectConfigTranslator;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\Traits\SuplaApiHelper;

/** @small */
class TankConfigTranslatorIntegrationTest extends IntegrationTestCase {
    use SuplaApiHelper;

    private ?SubjectConfigTranslator $translator = null;
    private ?User $user;
    private ?Location $location;

    public function initializeDatabaseForTests() {
        $this->user = $this->createConfirmedUser();
        $this->location = $this->createLocation($this->user);
    }

    /** @before */
    public function init() {
        $this->translator = self::$container->get(SubjectConfigTranslator::class);
    }

    public function testTranslatingDefaultConfig() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $config = $this->translator->getConfig($tank);
        $this->assertArrayHasKey('warningAboveLevel', $config);
        $this->assertArrayHasKey('alarmAboveLevel', $config);
        $this->assertArrayHasKey('warningBelowLevel', $config);
        $this->assertArrayHasKey('alarmBelowLevel', $config);
        $this->assertArrayHasKey('muteAlarmSoundWithoutAdditionalAuth', $config);
        $this->assertArrayHasKey('fillLevelReportingInFullRange', $config);
        $this->assertEquals(75, $config['warningAboveLevel']);
        $this->assertEquals(95, $config['alarmAboveLevel']);
        $this->assertEquals(25, $config['warningBelowLevel']);
        $this->assertEquals(15, $config['alarmBelowLevel']);
        $this->assertEquals(false, $config['muteAlarmSoundWithoutAdditionalAuth']);
        $this->assertEquals(false, $config['fillLevelReportingInFullRange']);
        $this->assertSame([
            ['channelId' => $device->getChannels()[1]->getId(), 'fillLevel' => 75],
            ['channelId' => $device->getChannels()[2]->getId(), 'fillLevel' => 95],
            ['channelId' => $device->getChannels()[3]->getId(), 'fillLevel' => 25],
            ['channelId' => $device->getChannels()[4]->getId(), 'fillLevel' => 15],
        ], $config['levelSensors']);
        $this->assertSame([
            ['channelId' => $device->getChannels()[1]->getId(), 'fillLevel' => 20],
        ], $device->getChannels()[22]->getUserConfigValue('sensors'));
    }

    public function testTranslatingLevelSensors() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $tank->setUserConfigValue('sensors', [
            ['channelId' => $device->getChannels()[1]->getId(), 'fillLevel' => 10],
            ['channelId' => $device->getChannels()[3]->getId(), 'fillLevel' => 55],
        ]);
        $config = $this->translator->getConfig($tank);
        $this->assertArrayHasKey('levelSensorChannelIds', $config);
        $this->assertArrayHasKey('levelSensors', $config);
        $this->assertCount(2, $config['levelSensorChannelIds']);
        $this->assertEquals($device->getChannels()[1]->getId(), $config['levelSensorChannelIds'][0]);
        $this->assertEquals($device->getChannels()[3]->getId(), $config['levelSensorChannelIds'][1]);
        $this->assertCount(2, $config['levelSensors']);
        $this->assertEquals(['channelId' => $device->getChannels()[1]->getId(), 'fillLevel' => 10], $config['levelSensors'][0]);
    }

    public function testPreservingLevelSensorSlotOrder() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $tank->setUserConfigValue('sensors', [
            ['channelId' => $device->getChannels()[1]->getId(), 'fillLevel' => 55],
            ['channelId' => $device->getChannels()[3]->getId(), 'fillLevel' => 10],
        ]);
        $config = $this->translator->getConfig($tank);
        $this->assertEquals([$device->getChannels()[1]->getId(), $device->getChannels()[3]->getId()], $config['levelSensorChannelIds']);
        $this->assertEquals(
            [$device->getChannels()[1]->getId(), $device->getChannels()[3]->getId()],
            array_column($config['levelSensors'], 'channelId')
        );
    }

    public function testTranslatingCanonicalSensorSlotsPreservesOrderAndMetadata() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $tank->setUserConfigValue('sensors', [
            ['channelId' => $device->getChannels()[3]->getId(), 'fillLevel' => 55, 'label' => 'upper'],
            null,
            ['channelId' => null, 'fillLevel' => 10, 'label' => 'unassigned'],
        ]);

        $config = $this->translator->getConfig($tank);

        $this->assertSame([
            ['channelId' => $device->getChannels()[3]->getId(), 'fillLevel' => 55, 'label' => 'upper'],
            null,
            ['channelId' => null, 'fillLevel' => 10, 'label' => 'unassigned'],
        ], $config['levelSensors']);
        $this->assertSame([$device->getChannels()[3]->getId(), null, null], $config['levelSensorChannelIds']);
    }

    public function testHistoricalChannelNumberIsNotResolvedByTranslator() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $slot = ['channelNo' => 1, 'fillLevel' => 10, 'diagnostic' => 'legacy'];
        $tank->setUserConfigValue('sensors', [$slot]);

        $config = $this->translator->getConfig($tank);

        $this->assertSame([$slot], $config['levelSensors']);
        $this->assertSame([null], $config['levelSensorChannelIds']);
        $this->assertSame([$slot], $tank->getUserConfigValue('sensors'));
    }

    public function testSavingUnchangedMissingChannelIdDoesNotBreakTankEditing() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $staleSensor = ['channelId' => PHP_INT_MAX, 'fillLevel' => 35, 'label' => 'stale'];
        $tank->setUserConfigValue('sensors', [$staleSensor]);

        $this->translator->setConfig($tank, ['levelSensors' => [$staleSensor]]);

        $this->assertSame([$staleSensor], $tank->getUserConfigValue('sensors'));
        $this->assertSame([$staleSensor], $this->translator->getConfig($tank)['levelSensors']);
    }

    public function testEditingUnrelatedSettingPreservesMalformedSensorSlotsByPosition() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $slots = [
            'malformed scalar',
            ['fillLevel' => 75, 'diagnostic' => 'missing id'],
            ['channelId' => 'not-an-id', 'fillLevel' => 95, 'diagnostic' => 'invalid id'],
        ];
        $tank->setUserConfigValue('sensors', $slots);
        $config = $this->translator->getConfig($tank);

        $this->assertSame($slots, $config['levelSensors']);
        $this->assertSame([null, null, null], $config['levelSensorChannelIds']);

        $this->translator->setConfig($tank, [
            'levelSensors' => $config['levelSensors'],
            'muteAlarmSoundWithoutAdditionalAuth' => true,
        ]);

        $this->assertSame($slots, $tank->getUserConfigValue('sensors'));
        $this->assertTrue($tank->getUserConfigValue('muteAlarmSoundWithoutAdditionalAuth'));
    }

    /** @dataProvider newlyIntroducedMalformedSensorSlots */
    public function testRejectingNewMalformedSensorSlots($slot) {
        $this->expectException(\InvalidArgumentException::class);
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];

        $this->translator->setConfig($tank, ['levelSensors' => [$slot]]);
    }

    public static function newlyIntroducedMalformedSensorSlots() {
        return [
            ['malformed scalar'],
            [['fillLevel' => 10]],
            [['channelId' => 'not-an-id', 'fillLevel' => 10]],
        ];
    }

    public function testNewSensorMustHaveAnActiveSensorFunctionButExistingIncompatibleSlotCanBeRemoved() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $sensor = $device->getChannels()[1];
        $sensor->setFunction(ChannelFunction::LIGHTSWITCH());
        $slot = ['channelId' => $sensor->getId(), 'fillLevel' => 10];
        $tank->setUserConfigValue('sensors', [$slot]);

        $this->translator->setConfig($tank, ['levelSensors' => [$slot]]);
        $this->assertSame([$slot], $tank->getUserConfigValue('sensors'));

        $this->translator->setConfig($tank, ['levelSensors' => [
            ['channelId' => null, 'fillLevel' => 10],
        ]]);
        $this->assertSame([['channelId' => null, 'fillLevel' => 10]], $tank->getUserConfigValue('sensors'));

        $this->expectException(\InvalidArgumentException::class);
        $tank->setUserConfigValue('sensors', []);
        $this->translator->setConfig($tank, ['levelSensors' => [$slot]]);
    }

    public function testSettingSensorSlotsPreservesNullsAndMetadata() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $slots = [
            ['channelId' => $device->getChannels()[3]->getId(), 'fillLevel' => 55, 'label' => 'upper'],
            null,
            ['channelId' => null, 'fillLevel' => 10, 'label' => 'unassigned'],
        ];

        $this->translator->setConfig($tank, ['levelSensors' => $slots]);

        $this->assertSame($slots, $tank->getUserConfigValue('sensors'));
        $this->assertSame($slots, $this->translator->getConfig($tank)['levelSensors']);
    }

    public function testSettingLevelSensors() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $this->translator->setConfig($tank, ['levelSensors' => [
            ['channelId' => $device->getChannels()[2]->getId(), 'fillLevel' => 15],
            ['channelId' => $device->getChannels()[5]->getId(), 'fillLevel' => 75],
            ['channelId' => $device->getChannels()[6]->getId(), 'fillLevel' => 95],
        ]]);
        $sensorsConfig = $tank->getUserConfigValue('sensors');
        $this->assertEquals([
            ['channelId' => $device->getChannels()[2]->getId(), 'fillLevel' => 15],
            ['channelId' => $device->getChannels()[5]->getId(), 'fillLevel' => 75],
            ['channelId' => $device->getChannels()[6]->getId(), 'fillLevel' => 95],
        ], $sensorsConfig);
    }

    public function testSettingFullConfig() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $this->translator->setConfig($tank, [
            'levelSensors' => [
                ['channelId' => $device->getChannels()[5]->getId(), 'fillLevel' => 75],
                ['channelId' => $device->getChannels()[6]->getId(), 'fillLevel' => 95],
                ['channelId' => $device->getChannels()[7]->getId(), 'fillLevel' => 25],
                ['channelId' => $device->getChannels()[8]->getId(), 'fillLevel' => 15],
            ],
            'warningAboveLevel' => 75,
            'alarmAboveLevel' => 95,
            'warningBelowLevel' => 25,
            'alarmBelowLevel' => 15,
            'muteAlarmSoundWithoutAdditionalAuth' => true,
        ]);
        $this->assertEquals(75, $tank->getUserConfigValue('warningAboveLevel'));
        $this->assertEquals(95, $tank->getUserConfigValue('alarmAboveLevel'));
        $this->assertEquals(25, $tank->getUserConfigValue('warningBelowLevel'));
        $this->assertEquals(15, $tank->getUserConfigValue('alarmBelowLevel'));
        $this->assertTrue($tank->getUserConfigValue('muteAlarmSoundWithoutAdditionalAuth'));
    }

    public function testClearsWarningIfLevelIsRemovedSettingFullConfig() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $this->translator->setConfig($tank, [
            'levelSensors' => [['channelId' => $device->getChannels()[2]->getId(), 'fillLevel' => 65]],
            'warningAboveLevel' => 65,
        ]);
        $this->translator->setConfig($tank, [
            'levelSensors' => [['channelId' => $device->getChannels()[2]->getId(), 'fillLevel' => 25]],
        ]);
        $this->assertNull($tank->getUserConfigValue('warningAboveLevel'));
    }

    public function testCannotSetWarningToNotExistingLevel() {
        $this->expectExceptionMessage('is not an element');
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $this->translator->setConfig($tank, [
            'levelSensors' => [['channelId' => $device->getChannels()[2]->getId(), 'fillLevel' => 15]],
            'warningAboveLevel' => 25,
        ]);
    }

    public function testCannotSetTheSameLevelForTwoSensors() {
        $this->expectExceptionMessage('must have different fill');
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $this->translator->setConfig($tank, [
            'levelSensors' => [
                ['channelId' => $device->getChannels()[2]->getId(), 'fillLevel' => 15],
                ['channelId' => $device->getChannels()[3]->getId(), 'fillLevel' => 15],
            ],
        ]);
    }

    public function testCannotChangeSensorToAnExistingUnchangedSensorLevel() {
        $this->expectExceptionMessage('must have different fill');
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $firstSensor = ['channelId' => $device->getChannels()[2]->getId(), 'fillLevel' => 10];
        $secondSensor = ['channelId' => $device->getChannels()[3]->getId(), 'fillLevel' => 20];
        $this->translator->setConfig($tank, ['levelSensors' => [$firstSensor, $secondSensor]]);

        $this->translator->setConfig($tank, ['levelSensors' => [
            $firstSensor,
            ['channelId' => $secondSensor['channelId'], 'fillLevel' => 10],
        ]]);
    }

    public function testCannotAppendSensorAtAnExistingUnchangedSensorLevel() {
        $this->expectExceptionMessage('must have different fill');
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $existingSensor = ['channelId' => $device->getChannels()[2]->getId(), 'fillLevel' => 10];
        $this->translator->setConfig($tank, ['levelSensors' => [$existingSensor]]);

        $this->translator->setConfig($tank, ['levelSensors' => [
            $existingSensor,
            ['channelId' => $device->getChannels()[3]->getId(), 'fillLevel' => 10],
        ]]);
    }

    public function testCanSetWarningToNotExistingLevelIfFullLevelReporting() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tankWithFullLevelReporting = $device->getChannels()[22];
        $this->translator->setConfig($tankWithFullLevelReporting, [
            'levelSensors' => [['channelId' => $device->getChannels()[2]->getId(), 'fillLevel' => 15]],
            'warningAboveLevel' => 55,
        ]);
        $this->assertEquals(55, $tankWithFullLevelReporting->getUserConfigValue('warningAboveLevel'));
    }

    /** @dataProvider invalidWarningAlarmRanges */
    public function testInvalidWarningAlarmRanges(array $invalidConfig) {
        $this->expectException(\InvalidArgumentException::class);
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tankWithFullLevelReporting = $device->getChannels()[22];
        $this->translator->setConfig($tankWithFullLevelReporting, $invalidConfig);
    }

    public static function invalidWarningAlarmRanges() {
        return [
            [['warningAboveLevel' => 70, 'alarmAboveLevel' => 60, 'warningBelowLevel' => 50, 'alarmBelowLevel' => 40]],
            [['warningAboveLevel' => 70, 'alarmAboveLevel' => 80, 'warningBelowLevel' => 30, 'alarmBelowLevel' => 40]],
            [['warningAboveLevel' => 70, 'alarmAboveLevel' => 80, 'warningBelowLevel' => 90, 'alarmBelowLevel' => 80]],
            [['warningAboveLevel' => 70, 'alarmAboveLevel' => null, 'warningBelowLevel' => 90, 'alarmBelowLevel' => null]],
            [['warningAboveLevel' => null, 'alarmAboveLevel' => 80, 'warningBelowLevel' => null, 'alarmBelowLevel' => 90]],
            [['warningAboveLevel' => 60, 'alarmAboveLevel' => null, 'warningBelowLevel' => null, 'alarmBelowLevel' => 80]],
        ];
    }
}
