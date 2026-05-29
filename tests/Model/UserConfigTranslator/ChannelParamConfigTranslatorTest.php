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

namespace App\Tests\Model\UserConfigTranslator;

use App\Entity\EntityUtils;
use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFlags;
use App\Enums\ChannelFunction;
use App\Model\UserConfigTranslator\BinarySensorUserConfigTranslator;
use App\Model\UserConfigTranslator\DigiglassParamTranslator;
use App\Model\UserConfigTranslator\ElectricityMeterUserConfigTranslator;
use App\Model\UserConfigTranslator\GeneralPurposeMeasurementConfigTranslator;
use App\Model\UserConfigTranslator\GeneralPurposeTextConfigTranslator;
use App\Model\UserConfigTranslator\HumidityAdjustmentConfigTranslator;
use App\Model\UserConfigTranslator\ImpulseCounterUserConfigTranslator;
use App\Model\UserConfigTranslator\NumberOfAttemptsToOpenOrCloseParamTranslator;
use App\Model\UserConfigTranslator\OpeningClosingTimeUserConfigTranslator;
use App\Model\UserConfigTranslator\RelayTimeMsUserConfigTranslator;
use App\Model\UserConfigTranslator\RelayTimeSUserConfigTranslator;
use App\Model\UserConfigTranslator\RollerShutterUserConfigTranslator;
use App\Model\UserConfigTranslator\SubjectConfigTranslator;
use App\Model\UserConfigTranslator\TemperatureAdjustmentConfigTranslator;
use PHPUnit\Framework\TestCase;

class ChannelParamConfigTranslatorTest extends TestCase {
    /** @var SubjectConfigTranslator */
    private $configTranslator;

    /** @before */
    public function createTranslator() {
        $this->configTranslator = new SubjectConfigTranslator([
            new RelayTimeMsUserConfigTranslator(),
            new RelayTimeSUserConfigTranslator(),
            new OpeningClosingTimeUserConfigTranslator(),
            new ElectricityMeterUserConfigTranslator(),
            new ImpulseCounterUserConfigTranslator(),
            new HumidityAdjustmentConfigTranslator(),
            new TemperatureAdjustmentConfigTranslator(),
            new BinarySensorUserConfigTranslator(),
            new GeneralPurposeMeasurementConfigTranslator(),
            new GeneralPurposeTextConfigTranslator(),
            new DigiglassParamTranslator(),
            new NumberOfAttemptsToOpenOrCloseParamTranslator(),
            new RollerShutterUserConfigTranslator(),
        ]);
    }

    /** @dataProvider paramsConfigsExamples */
    public function testGettingConfigFromParams(
        ChannelFunction $channelFunction,
        array $params,
        array $expectedConfig
    ) {
        $channel = new IODeviceChannel();
        $channel->setFunction($channelFunction);
        $this->configTranslator->setConfig($channel, $expectedConfig);
        $channel->setFunction($channelFunction);
        $channel->setParam1($params[0] ?? 0);
        $channel->setParam2($params[1] ?? 0);
        $channel->setParam3($params[2] ?? 0);
        $channel->setParam4($params[3] ?? 0);
        $channel->setTextParam1($params[4] ?? null);
        $channel->setTextParam2($params[5] ?? null);
        $channel->setTextParam3($params[6] ?? null);
        $config = $this->configTranslator->getConfig($channel);
        $this->assertEquals($expectedConfig, array_intersect_key($config, $expectedConfig));
    }

    /** @dataProvider paramsConfigsExamples */
    public function testSettingParamsFromConfig(
        ChannelFunction $channelFunction,
        array $expectedParams,
        array $config
    ) {
        $channel = new IODeviceChannel();
        EntityUtils::setField($channel, 'id', 1);
        $channel->setFunction($channelFunction);
        $channel->setParam1(111);
        $channel->setParam2(222);
        $channel->setParam3(333);
        $channel->setParam4(444);
        $channel->setTextParam1('aaa');
        $channel->setTextParam2('bbb');
        $channel->setTextParam3('ccc');
        $this->configTranslator->setConfig($channel, $config);
        $this->assertEquals($expectedParams[0] ?? 111, $channel->getParam1());
        $this->assertEquals($expectedParams[1] ?? 222, $channel->getParam2());
        $this->assertEquals($expectedParams[2] ?? 333, $channel->getParam3());
        $this->assertEquals($expectedParams[3] ?? 444, $channel->getParam4());
        $this->assertEquals($expectedParams[4] ?? 'aaa', $channel->getTextParam1());
        $this->assertEquals($expectedParams[5] ?? 'bbb', $channel->getTextParam2());
        $this->assertEquals($expectedParams[6] ?? 'ccc', $channel->getTextParam3());
        $actualConfig = $this->configTranslator->getConfig($channel);
        $this->assertEquals(array_intersect_key($actualConfig, $config), $config);
    }

    /** @dataProvider paramsConfigsExamples */
    public function testClearingParamsConfig(
        ChannelFunction $channelFunction,
        array $expectedParams,
        array $config,
        ?array $expectedDefaults = []
    ) {
        $channel = new IODeviceChannel();
        EntityUtils::setField($channel, 'id', 1);
        $channel->setFunction($channelFunction);
        $channel->setParam1(111);
        $channel->setParam2(222);
        $channel->setParam3(333);
        $channel->setParam4(444);
        $channel->setTextParam1('aaa');
        $channel->setTextParam2('bbb');
        $channel->setTextParam3('ccc');
        $this->configTranslator->setConfig($channel, $config);
        $this->configTranslator->clearConfig($channel);
        $this->assertEquals(($expectedParams[0] ?? null) !== null ? $expectedDefaults[0] ?? 0 : 111, $channel->getParam1());
        $this->assertEquals(($expectedParams[1] ?? null) !== null ? 0 : 222, $channel->getParam2());
        $this->assertEquals(($expectedParams[2] ?? null) !== null ? 0 : 333, $channel->getParam3());
        $this->assertEquals(($expectedParams[3] ?? null) !== null ? 0 : 444, $channel->getParam4());
        $this->assertEquals(($expectedParams[4] ?? null) !== null ? '' : 'aaa', $channel->getTextParam1());
        $this->assertEquals(($expectedParams[5] ?? null) !== null ? '' : 'bbb', $channel->getTextParam2());
        $this->assertEquals(($expectedParams[6] ?? null) !== null ? '' : 'ccc', $channel->getTextParam3());
    }

    public static function paramsConfigsExamples() {
        // the examples below omits testing of controllingChannels and sensorChannels on purpose;
        // they are tested in the ControllingAnyLockRelatedSensorIntegrationTest
        // @codingStandardsIgnoreStart
        return [
            [ChannelFunction::NONE(), [], []],
            [ChannelFunction::CONTROLLINGTHEDOORLOCK(), [700], ['relayTimeMs' => 700], [500]],
            [ChannelFunction::CONTROLLINGTHEGARAGEDOOR(), [700], ['relayTimeMs' => 700], [500]],
            [ChannelFunction::CONTROLLINGTHEGATE(), [700], ['relayTimeMs' => 700], [500]],
            [ChannelFunction::CONTROLLINGTHEGATEWAYLOCK(), [700], ['relayTimeMs' => 700], [500]],
            [ChannelFunction::CONTROLLINGTHEROLLERSHUTTER(), [null, null, null, 1], ['bottomPosition' => 1]],
            [ChannelFunction::ELECTRICITYMETER(), [null, 123, null, null, 'PLN'], ['pricePerUnit' => 0.0123, 'currency' => 'PLN']],
            [ChannelFunction::ELECTRICITYMETER(), [null, 123, null, null, 'PLN'], ['pricePerUnit' => 0.0123, 'currency' => 'PLN']],
            [ChannelFunction::HUMIDITY(), [null, null, null], ['humidityAdjustment' => 1.24]],
            [ChannelFunction::HUMIDITYANDTEMPERATURE(), [null, null, null], ['temperatureAdjustment' => 1.23, 'humidityAdjustment' => 1.24]],
            [ChannelFunction::LIGHTSWITCH(), [], []],
            [ChannelFunction::MAILSENSOR(), [null, null, null], ['invertedLogic' => true]],
            [ChannelFunction::BINARY_SENSOR(), [null, null, null], ['invertedLogic' => true]],
            [ChannelFunction::FLOOD_SENSOR(), [null, null, null], ['invertedLogic' => false]],
            [ChannelFunction::MOTION_SENSOR(), [null, null, null], ['invertedLogic' => true]],
            [ChannelFunction::SMOKE_SENSOR(), [null, null, null], ['invertedLogic' => true]],
            [ChannelFunction::CARBON_MONOXIDE_SENSOR(), [null, null, null], ['invertedLogic' => false]],
            [ChannelFunction::GAS_SENSOR(), [null, null, null], ['invertedLogic' => true]],
            [ChannelFunction::NOLIQUIDSENSOR(), [null, null, null], ['invertedLogic' => false]],
            [ChannelFunction::OPENINGSENSOR_DOOR(), [null, null, null], ['invertedLogic' => false]],
            [ChannelFunction::OPENINGSENSOR_GARAGEDOOR(), [null, null, null], ['invertedLogic' => true]],
            [ChannelFunction::OPENINGSENSOR_GATE(), [null, null, null], ['invertedLogic' => false]],
            [ChannelFunction::OPENINGSENSOR_GATEWAY(), [null, null, null], ['invertedLogic' => true]],
            [ChannelFunction::OPENINGSENSOR_ROLLERSHUTTER(), [null, null, null], ['invertedLogic' => false]],
            [ChannelFunction::OPENINGSENSOR_WINDOW(), [null, null, null], ['invertedLogic' => true]],
            [ChannelFunction::STAIRCASETIMER(), [], ['relayTimeS' => 101.1]],
            [ChannelFunction::THERMOMETER(), [null, null], ['temperatureAdjustment' => 1.23]],
            [ChannelFunction::GENERAL_PURPOSE_TEXT(), [], ['keepHistory' => false, 'refreshIntervalMs' => 1234]],
            [ChannelFunction::DIGIGLASS_VERTICAL(), [2, 1000], ['sectionsCount' => 2, 'regenerationTimeStart' => 1000]],
            [ChannelFunction::DIGIGLASS_HORIZONTAL(), [2, 1000], ['sectionsCount' => 2, 'regenerationTimeStart' => 1000]],
        ];
        // @codingStandardsIgnoreEnd
    }

    public function testNotOverwritingExistingParamsFromConfigIfNotGiven() {
        $channel = new IODeviceChannel();
        $channel->setFunction(ChannelFunction::HUMIDITYANDTEMPERATURE());
        $this->configTranslator->setConfig($channel, ['temperatureAdjustment' => 1.23, 'humidityAdjustment' => 1.24]);
        $this->configTranslator->setConfig($channel, ['temperatureAdjustment' => 1]);
        $this->assertEquals(100, $channel->getUserConfigValue('temperatureAdjustment'));
        $this->assertEquals(124, $channel->getUserConfigValue('humidityAdjustment'));
    }

    /** @dataProvider alarmSensorFunctions */
    public function testAlarmSensorOptionalConfig(ChannelFunction $function) {
        $channel = new IODeviceChannel();
        $channel->setFunction($function);
        $channel->setUserConfigValue('filteringTimeMs', 100);
        $channel->setUserConfigValue('timeout', 10);
        $channel->setUserConfigValue('sensitivity', 50);
        $config = ['invertedLogic' => true, 'filteringTimeMs' => 250, 'timeoutS' => 2.5, 'sensitivity' => 75];
        $this->configTranslator->setConfig($channel, $config);
        $this->assertEquals($config, $this->configTranslator->getConfig($channel));
    }

    public static function alarmSensorFunctions(): array {
        return [
            [ChannelFunction::SMOKE_SENSOR()],
            [ChannelFunction::CARBON_MONOXIDE_SENSOR()],
            [ChannelFunction::GAS_SENSOR()],
        ];
    }

    /** @dataProvider localAlarmValues */
    public function testLocalAlarmIndicationRead($value) {
        $channel = new IODeviceChannel();
        $channel->setFunction(ChannelFunction::SMOKE_SENSOR());
        $channel->setUserConfigValue('localAlarmIndication', $value);
        $this->assertSame($value, $this->configTranslator->getConfig($channel)['localAlarmIndication']);
    }

    public static function localAlarmValues(): array {
        return [[true], [false]];
    }

    public function testLocalAlarmIndicationMissingAndPreservesOtherSettings() {
        $channel = new IODeviceChannel();
        $channel->setFunction(ChannelFunction::SMOKE_SENSOR());
        $channel->setUserConfig(['invertedLogic' => true, 'filteringTimeMs' => 100, 'timeout' => 10, 'sensitivity' => 50]);
        $this->assertArrayNotHasKey('localAlarmIndication', $this->configTranslator->getConfig($channel));
        $channel->setUserConfigValue('localAlarmIndication', false);
        $this->configTranslator->setConfig($channel, ['localAlarmIndication' => true]);
        $this->assertSame([
            'invertedLogic' => true, 'filteringTimeMs' => 100, 'timeout' => 10, 'sensitivity' => 50, 'localAlarmIndication' => true,
        ], $channel->getUserConfig());
        $this->configTranslator->setConfig($channel, ['invertedLogic' => false]);
        $this->assertTrue($channel->getUserConfigValue('localAlarmIndication'));
        $this->configTranslator->setConfig($channel, ['localAlarmIndication' => false]);
        $this->assertFalse($channel->getUserConfigValue('localAlarmIndication'));
        (new BinarySensorUserConfigTranslator())->clearConfig($channel);
        $this->assertFalse($channel->getUserConfigValue('localAlarmIndication'));
    }

    public function testLocalAlarmIndicationNullIsNotExposed() {
        $channel = new IODeviceChannel();
        $channel->setFunction(ChannelFunction::SMOKE_SENSOR());
        $channel->setUserConfigValue('localAlarmIndication', null);
        $this->assertArrayNotHasKey('localAlarmIndication', $this->configTranslator->getConfig($channel));
    }

    /** @dataProvider invalidLocalAlarmValues */
    public function testLocalAlarmIndicationRejectsInvalidValues($value) {
        $channel = new IODeviceChannel();
        $channel->setFunction(ChannelFunction::SMOKE_SENSOR());
        $channel->setUserConfigValue('localAlarmIndication', true);
        $this->expectException(\InvalidArgumentException::class);
        $this->configTranslator->setConfig($channel, ['localAlarmIndication' => $value]);
    }

    public static function invalidLocalAlarmValues(): array {
        return [[null], [0], [1], ['true'], [[]]];
    }

    /** @dataProvider unsupportedLocalAlarmConfigurations */
    public function testLocalAlarmIndicationCannotBeEnabledWithoutDeviceSupport(array $userConfig) {
        $channel = new IODeviceChannel();
        $channel->setFunction(ChannelFunction::SMOKE_SENSOR());
        $channel->setUserConfig($userConfig);
        $this->expectException(\InvalidArgumentException::class);
        $this->configTranslator->setConfig($channel, ['localAlarmIndication' => true]);
    }

    public static function unsupportedLocalAlarmConfigurations(): array {
        return [ [[]], [['localAlarmIndication' => null]] ];
    }

    public function testReturningDefaultsIfNoneSet() {
        $channel = new IODeviceChannel();
        $channel->setFunction(ChannelFunction::CONTROLLINGTHEGATE());
        $config = $this->configTranslator->getConfig($channel);
        $this->assertEquals([
            'relayTimeMs' => 500,
            'numberOfAttemptsToOpen' => 5,
            'numberOfAttemptsToClose' => 5,
            'timeSettingAvailable' => true,
            'stateVerificationMethodActive' => false,
        ], $config);
    }

    public function testReturningInfoFromFlagsNoneSet() {
        $channel = new IODeviceChannel();
        $channel->setFunction(ChannelFunction::CONTROLLINGTHEGATE());
        $config = $this->configTranslator->getConfig($channel);
        $this->assertTrue($config['timeSettingAvailable']);
        EntityUtils::setField($channel, 'flags', ChannelFlags::getAllFeaturesFlag());
        $config = $this->configTranslator->getConfig($channel);
        $this->assertFalse($config['timeSettingAvailable']);
    }

    public function testDefault0IfConfigEmptyString() {
        $channel = new IODeviceChannel();
        $channel->setFunction(ChannelFunction::IC_GASMETER());
        $this->configTranslator->setConfig($channel, ['initialValue' => '']);
        $config = $this->configTranslator->getConfig($channel);
        $this->assertEquals(0, $config['initialValue']);
    }
}
