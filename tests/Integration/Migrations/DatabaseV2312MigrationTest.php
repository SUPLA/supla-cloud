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

namespace App\Tests\Integration\Migrations;

use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\PushNotification;

class DatabaseV2312MigrationTest extends DatabaseMigrationTestCase {
    /** @before */
    public function prepare() {
        $this->loadDump('23.12');
        $this->initialize();
    }

    public function testMigratedCorrectly() {
        $this->migratedHvacAutoToHeatCool();
        $this->migratedEmojisInTextColumns();
        $this->migratedRollerShutterTimesToUserConfig();
        $this->migratedIcConfigFromParams();
        $this->migratedRelaysRelatedChannelsConfigFromParams();
        $this->migratedStaircaseTimerRelayTime();
        $this->migratedChannelReferences();
    }

    private function migratedChannelReferences(): void {
        $connection = $this->getEntityManager()->getConnection();
        $version = 'SuplaBundle\\Migrations\\Migration\\Version20261204143358';
        $this->assertSame($version, $connection->fetchOne('SELECT version FROM migration_versions WHERE version = ?', [$version]));
        $row = fn(int $id) => $connection->fetchAssociative(
            'SELECT user_config, properties FROM supla_dev_channel WHERE id = ?',
            [$id]
        );
        $hvac = $row(10000);
        $this->assertEquals((object)[
            'other' => (object)['empty' => new \stdClass(), 'number' => 1.0],
            'mainThermometerChannelId' => 1, 'auxThermometerChannelId' => 2,
            'binarySensorChannelId' => 3, 'masterThermostatChannelId' => null,
            'pumpSwitchChannelId' => null, 'heatOrColdSourceSwitchChannelId' => null,
        ], json_decode($hvac['user_config']));
        $this->assertSame([
            'hiddenConfigFields' => ['pumpSwitchChannelId', 'other'],
            'readOnlyConfigFields' => ['binarySensorChannelId'],
        ], json_decode($hvac['properties'], true));
        $this->assertSame(
            ['mainThermometerChannelId' => null, 'auxThermometerChannelId' => 2],
            json_decode($row(10001)['user_config'], true)
        );
        $container = $row(10002);
        $this->assertSame([
            ['fillLevel' => 10, 'channelId' => 1], ['channelId' => null], ['channelId' => null],
            ['channelId' => null], null, 'diagnostic',
        ], json_decode($container['user_config'], true)['sensors']);
        $this->assertSame([
            'hiddenConfigFields' => ['sensors.channelId'], 'readOnlyConfigFields' => ['sensors.channelId'],
        ], json_decode($container['properties'], true));
        foreach ([10003, 10004] as $id) {
            $this->assertSame([['channelId' => 1]], json_decode($row($id)['user_config'], true)['sensors']);
        }
        $valve = $row(10005);
        $this->assertSame([1, null, null, null, null], json_decode($valve['user_config'], true)['floodSensorChannelIds']);
        $this->assertEquals((object)['empty' => new \stdClass(), 'number' => 1.0], json_decode($valve['user_config'])->other);
        $this->assertSame([
            'hiddenConfigFields' => ['floodSensorChannelIds', 'other'],
            'readOnlyConfigFields' => ['floodSensorChannelIds'],
        ], json_decode($valve['properties'], true));
        $this->assertSame(['floodSensorChannelIds' => null], json_decode($row(10006)['user_config'], true));
        $this->assertSame('{broken', $row(10007)['user_config']);
        $this->assertSame(['binarySensorChannelId'], json_decode($row(10007)['properties'], true)['hiddenConfigFields']);
        $this->assertSame('{broken', $row(10008)['properties']);
        $this->assertSame(['mainThermometerChannelId' => 1], json_decode($row(10008)['user_config'], true));
        $this->assertSame([
            'mainThermometerChannelId' => null, 'auxThermometerChannelId' => null, 'binarySensorChannelId' => null,
            'masterThermostatChannelId' => 1, 'pumpSwitchChannelId' => null, 'heatOrColdSourceSwitchChannelId' => null,
        ], json_decode($row(10009)['user_config'], true));
        $this->assertSame('{"mainThermometerChannelNo":0,"sensorChannelNumbers":[0]}', $row(10010)['user_config']);
        for ($i = 0; $i < 101; ++$i) {
            $this->assertSame(['auxThermometerChannelId' => 1], json_decode($row(11000 + $i)['user_config'], true));
            $this->assertSame(
                [['channelId' => 1], ['channelId' => null]],
                json_decode($row(12000 + $i)['user_config'], true)['sensors']
            );
            $this->assertSame([1, null], json_decode($row(13000 + $i)['user_config'], true)['floodSensorChannelIds']);
        }
        $before = $row(10000);
        $connection->delete('migration_versions', ['version' => $version]);
        $this->executeCommand(['command' => 'doctrine:migrations:execute', 'versions' => [$version], '--up' => true]);
        $this->assertSame($before, $row(10000));
    }

    /**
     * @see Version20231219083453
     */
    private function migratedHvacAutoToHeatCool(): void {
        $hvacChannel = $this->freshEntityById(IODeviceChannel::class, 98);
        $weeklySchedule = $hvacChannel->getUserConfigValue('weeklySchedule');
        $this->assertEquals('HEAT_COOL', $weeklySchedule['programSettings']['3']['mode']);
    }

    /**
     * @see Version20231221114509
     */
    private function migratedEmojisInTextColumns(): void {
        $channel = $this->freshEntityById(IODeviceChannel::class, 1);
        $this->assertStringContainsString('❤️', $channel->getCaption());
        $channel = $this->freshEntityById(IODeviceChannel::class, 13);
        $this->assertStringContainsString('❤️', $channel->getUserConfigValue('unit'));
        $notification = $this->freshEntityById(PushNotification::class, 1);
        $this->assertStringContainsString('❤️', $notification->getBody());
    }

    /**
     * @see Version20240415113159
     */
    private function migratedRollerShutterTimesToUserConfig(): void {
        /** @var IODeviceChannel $rollerShutterChannel */
        $rollerShutterChannel = $this->freshEntityById(IODeviceChannel::class, 57);
        $this->assertEquals(0, $rollerShutterChannel->getParam1());
        $this->assertEquals(0, $rollerShutterChannel->getParam3());
        $this->assertEquals(12000, $rollerShutterChannel->getUserConfigValue('openingTimeMs'));
        $this->assertEquals(10000, $rollerShutterChannel->getUserConfigValue('closingTimeMs'));
    }

    /**
     * @see Version20240802194013
     */
    private function migratedIcConfigFromParams() {
        /** @var IODeviceChannel $icChannel */
        $icChannel = $this->freshEntityById(IODeviceChannel::class, 13);
        $this->assertNull($icChannel->getTextParam1());
        $this->assertNull($icChannel->getTextParam2());
        $this->assertEquals(0, $icChannel->getParam2());
        $this->assertEquals(55, $icChannel->getUserConfigValue('pricePerUnit'));
        $this->assertEquals(100330, $icChannel->getUserConfigValue('initialValue'));
        $this->assertEquals('PLN', $icChannel->getUserConfigValue('currency'));
    }

    /**
     * @see Version20240824185033
     */
    private function migratedRelaysRelatedChannelsConfigFromParams() {
        /** @var IODeviceChannel $powerSwitch */
        $powerSwitch = $this->freshEntityById(IODeviceChannel::class, 47);
        $this->assertEquals(0, $powerSwitch->getParam1());
        $this->assertEquals(78, $powerSwitch->getUserConfigValue('relatedMeterChannelId'));
        $gasMeter = $this->freshEntityById(IODeviceChannel::class, 78);
        $this->assertEquals(0, $gasMeter->getParam4());
        $staircaseTimer = $this->freshEntityById(IODeviceChannel::class, 49);
        $this->assertEquals(0, $staircaseTimer->getParam2());
        $this->assertEquals(80, $staircaseTimer->getUserConfigValue('relatedMeterChannelId'));
        $heatMeter = $this->freshEntityById(IODeviceChannel::class, 80);
        $this->assertEquals(0, $heatMeter->getParam4());
    }

    /**
     * @see Version20251102202544
     */
    private function migratedStaircaseTimerRelayTime() {
        /** @var IODeviceChannel $staircaseTimer */
        $staircaseTimer = $this->freshEntityById(IODeviceChannel::class, 49);
        $this->assertEquals(0, $staircaseTimer->getParam1());
        $this->assertEquals(25000, $staircaseTimer->getUserConfigValue('relayTimeMs'));
    }
}
