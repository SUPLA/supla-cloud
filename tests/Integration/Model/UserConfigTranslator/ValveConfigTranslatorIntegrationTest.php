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
use App\Model\UserConfigTranslator\SubjectConfigTranslator;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\Traits\SuplaApiHelper;

/** @small */
class ValveConfigTranslatorIntegrationTest extends IntegrationTestCase {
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

    public function testTranslatingValveSensors() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $valve = $device->getChannels()[11];
        $valve->setUserConfigValue('floodSensorChannelIds', [
            $device->getChannels()[12]->getId(),
            null,
            $device->getChannels()[13]->getId(),
        ]);
        $config = $this->translator->getConfig($valve);
        $this->assertArrayHasKey('floodSensorChannelIds', $config);
        $this->assertSame([$device->getChannels()[12]->getId(), null, $device->getChannels()[13]->getId()], $config['floodSensorChannelIds']);
    }

    public function testSettingValveSensors() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $valve = $device->getChannels()[11];
        $this->translator->setConfig($valve, ['floodSensorChannelIds' => [
            $device->getChannels()[12]->getId(),
            null,
            $device->getChannels()[17]->getId(),
        ]]);
        $channelIds = $valve->getUserConfigValue('floodSensorChannelIds');
        $this->assertSame([$device->getChannels()[12]->getId(), null, $device->getChannels()[17]->getId()], $channelIds);
    }

    public function testSettingValveSensorsEmpty() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $valve = $device->getChannels()[11];
        $this->translator->setConfig($valve, ['floodSensorChannelIds' => []]);
        $channelIds = $valve->getUserConfigValue('floodSensorChannelIds');
        $this->assertSame([], $channelIds);
    }

    public function testCanRemoveAndShiftAnExistingNonFloodSensorButCannotReAddIt() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $valve = $device->getChannels()[11];
        $legacyId = $device->getChannels()[4]->getId();
        $floodId = $device->getChannels()[17]->getId();
        $valve->setUserConfigValue('floodSensorChannelIds', [$legacyId, $floodId]);
        $this->translator->setConfig($valve, ['floodSensorChannelIds' => [$floodId]]);
        $this->assertSame([$floodId], $valve->getUserConfigValue('floodSensorChannelIds'));

        $this->expectExceptionMessage('Only flood sensors can be chosen for valve sensors');
        $this->translator->setConfig($valve, ['floodSensorChannelIds' => [$floodId, $legacyId]]);
    }

    public function testCantChooseNotBinarySensorForValveSensor() {
        $this->expectExceptionMessage('Only flood sensors can be chosen for valve sensors');
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $valve = $device->getChannels()[11];
        $this->translator->setConfig($valve, ['floodSensorChannelIds' => [
            $device->getChannels()[0]->getId(),
            $device->getChannels()[17]->getId(),
        ]]);
    }

    public function testCantChooseInvalidChannelIdForValveSensor() {
        $this->expectExceptionMessage('Invalid channel ID given');
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $valve = $device->getChannels()[11];
        $this->translator->setConfig($valve, ['floodSensorChannelIds' => [666]]);
    }

    public function testCannotSetMoreThanTwentyValveSensorSlots() {
        $this->expectExceptionMessage('Valve supports up to 20 sensors');
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $valve = $device->getChannels()[11];
        $this->translator->setConfig($valve, ['floodSensorChannelIds' => array_fill(0, 21, null)]);
    }
}
