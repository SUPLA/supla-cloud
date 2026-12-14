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
use App\Entity\Main\IODevice;
use App\Model\UserConfigTranslator\HvacThermostatConfigTranslator;
use App\Model\UserConfigTranslator\IODeviceConfigTranslator;
use App\Tests\Integration\Traits\TestTimeProvider;
use PHPUnit\Framework\TestCase;

class IODeviceConfigTranslatorTest extends TestCase {
    /** @var IODeviceConfigTranslator */
    private $translator;

    /** @before */
    public function init() {
        $hvacConfigTranslator = $this->createMock(HvacThermostatConfigTranslator::class);
        $this->translator = new IODeviceConfigTranslator($hvacConfigTranslator, new TestTimeProvider());
    }

    /** @dataProvider validConfigs */
    public function testValidConfigs(array $config) {
        $device = new IODevice();
        $device->setUserConfig([
            'statusLed' => 'OFF_WHEN_CONNECTED',
            'screenBrightness' => ['level' => 13],
            'buttonVolume' => 14,
            'userInterface' => ['disabled' => false],
            'automaticTimeSync' => false,
            'homeScreen' => ['content' => 'NONE', 'offDelay' => 0],
        ]);
        EntityUtils::setField($device, 'properties', json_encode([
            'homeScreenContentAvailable' => ["NONE", "TEMPERATURE", "HUMIDITY", "TIME", "TIME_DATE"],
            "modbus" => [
                "availableProtocols" => ["MASTER", "SLAVE", "RTU", "ASCII", "TCP", "UDP"],
                "availableBaudrates" => [4800, 9600, 19200, 38400, 57600, 115200],
                "availableStopbits" => ["ONE", "ONE_AND_HALF", "TWO"],
            ],
        ]));
        $this->translator->setConfig($device, $config);
        $newConfig = $this->translator->getConfig($device);
        $this->assertEquals(array_intersect_key($newConfig, $config), $config);
    }

    public static function validConfigs() {
        return [
            [['statusLed' => 'OFF_WHEN_CONNECTED']],
            [['statusLed' => 'ALWAYS_OFF']],
            [['screenBrightness' => ['level' => 1, 'auto' => false]]],
            [['screenBrightness' => ['level' => 12, 'auto' => false]]],
            [['screenBrightness' => ['level' => 12, 'auto' => true]]],
            [['screenBrightness' => ['level' => -12, 'auto' => true]]],
            [['buttonVolume' => 0]],
            [['buttonVolume' => 55]],
            [['buttonVolume' => 100]],
            [['userInterface' => ['disabled' => true]]],
            [['userInterface' => ['disabled' => false]]],
            [['userInterface' => [
                'disabled' => 'partial',
                'minAllowedTemperatureSetpointFromLocalUI' => 10,
                'maxAllowedTemperatureSetpointFromLocalUI' => 30,
            ]]],
            [['automaticTimeSync' => true]],
            [['automaticTimeSync' => false]],
            [['homeScreen' => ['content' => 'NONE', 'offDelay' => 100]]],
            [['homeScreen' => ['content' => 'TEMPERATURE', 'offDelay' => 300]]],
            [['homeScreen' => ['content' => 'NONE', 'offDelay' => 0]]],
        ];
    }

    /** @dataProvider invalidConfigs */
    public function testInvalidConfigs(array $config) {
        $this->expectException(\InvalidArgumentException::class);
        $this->testValidConfigs($config);
    }

    public static function invalidConfigs() {
        return [
            [['unicorn' => 'UNICORN']],
            [['statusLed' => 'UNICORN']],
            [['screenBrightness' => 'automobil']],
            [['screenBrightness' => -5]],
            [['screenBrightness' => ['level' => -12, 'auto' => false]]],
            [['screenBrightness' => ['level' => 102, 'auto' => false]]],
            [['screenBrightness' => ['level' => 0, 'auto' => false]]],
            [['screenBrightness' => ['level' => '53', 'auto' => false]]],
            [['screenBrightness' => ['level' => 50.3, 'auto' => false]]],
            [['screenBrightness' => ['level' => -101, 'auto' => true]]],
            [['buttonVolume' => 'auto']],
            [['buttonVolume' => -5]],
            [['buttonVolume' => 120]],
            [['buttonVolume' => '50']],
            [['buttonVolume' => 50.3]],
            [['userInterface' => true]],
            [['userInterface' => []]],
            [['userInterface' => ['unicorn' => 'rainbow']]],
            [['userInterface' => [
                'disabled' => 'partial',
                'minAllowedTemperatureSetpointFromLocalUI' => 20,
                'maxAllowedTemperatureSetpointFromLocalUI' => 10,
            ]]],
            [['userInterface' => [
                'disabled' => 'partial',
                'minAllowedTemperatureSetpointFromLocalUI' => -2000,
                'maxAllowedTemperatureSetpointFromLocalUI' => 10,
            ]]],
            [['automaticTimeSync' => 50.3]],
            [['automaticTimeSync' => 'true']],
            [['homeScreen' => ['content' => 'MAIN_AND_AUX_TEMPERATURE', 'offDelay' => 1000]]],
            [['homeScreen' => ['content' => 'UNICORN', 'offDelay' => 10000]]],
            [['homeScreen' => ['content' => 'NONE', 'offDelay' => 4000]]],
            [['homeScreen' => ['content' => 'NONE']]],
            [['homeScreen' => ['offDelay' => 10000]]],
            [['homeScreen' => ['content' => 'NONE', 'offDelay' => 1000, 'extra' => 'unicorn']]],
            [['homeScreen' => 2]],
            [['modbus' => ['role' => 'UNICORN']]],
            [['modbus' => ['serialConfig' => ['mode' => 'UNICORN']]]],
            [['modbus' => ['serialConfig' => ['baudrate' => 666]]]],
            [['modbus' => ['serialConfig' => ['stopBits' => 'UNICORN']]]],
        ];
    }

    public function testCantSetConfigThatIsNotSetByTheDevice() {
        $this->expectException(\InvalidArgumentException::class);
        $this->translator->setConfig(new IODevice(), ['statusLed' => 'ALWAYS_OFF']);
    }

    public function testIgnoresSettingHomeScreenContentAvailable() {
        $device = new IODevice();
        $this->translator->setConfig($device, ['homeScreenContentAvailable' => 'ALWAYS_OFF']);
        $this->assertEmpty($this->translator->getConfig($device));
    }

    public function testDefaultUserInterfaceConstraints() {
        $device = new IODevice();
        $device->setUserConfig(['userInterface' => ['disabled' => false]]);
        $config = $this->translator->getConfig($device);
        $this->assertArrayHasKey('userInterfaceConstraints', $config);
        $this->assertEquals(-1000, $config['userInterfaceConstraints']['minAllowedTemperatureSetpoint']);
        $this->assertEquals(1000, $config['userInterfaceConstraints']['maxAllowedTemperatureSetpoint']);
    }

    public function testSettingUserInterfacePartialWithoutTemperatures() {
        $device = new IODevice();
        $device->setUserConfig(['userInterface' => ['disabled' => false]]);
        $this->translator->setConfig($device, ['userInterface' => ['disabled' => 'partial']]);
        $config = $this->translator->getConfig($device);
        $this->assertArrayHasKey('userInterface', $config);
        $this->assertEquals(
            $config['userInterfaceConstraints']['minAllowedTemperatureSetpoint'],
            $config['userInterface']['minAllowedTemperatureSetpointFromLocalUI']
        );
        $this->assertEquals(
            $config['userInterfaceConstraints']['maxAllowedTemperatureSetpoint'],
            $config['userInterface']['maxAllowedTemperatureSetpointFromLocalUI']
        );
    }

    public function testSettingHomeScreenOffDelayType() {
        $device = new IODevice();
        $device->setUserConfig(['homeScreen' => ['content' => 'NONE', 'offDelay' => 100, 'offDelayType' => 'ALWAYS_ENABLED']]);
        EntityUtils::setField($device, 'properties', json_encode([
            'homeScreenContentAvailable' => ["NONE", "TEMPERATURE", "HUMIDITY", "TIME", "TIME_DATE"],
        ]));
        $this->translator->setConfig(
            $device,
            ['homeScreen' => ['content' => 'NONE', 'offDelay' => 100, 'offDelayType' => 'ENABLED_WHEN_DARK']]
        );
        $config = $this->translator->getConfig($device);
        $this->assertArrayHasKey('homeScreen', $config);
        $this->assertEquals('ENABLED_WHEN_DARK', $config['homeScreen']['offDelayType']);
    }

    public function testSettingOnlyModbusMode() {
        $device = new IODevice();
        $device->setUserConfig(['modbus' => ['serialConfig' => ['mode' => 'RTU', 'baudrate' => 9600, 'stopBits' => 'ONE']]]);
        EntityUtils::setField($device, 'properties', json_encode([
            "modbus" => [
                "availableProtocols" => ["MASTER", "SLAVE", "RTU", "ASCII", "TCP", "UDP"],
                "availableBaudrates" => [4800, 9600, 19200, 38400, 57600, 115200],
                "availableStopbits" => ["ONE", "ONE_AND_HALF", "TWO"],
            ],
        ]));
        $config = $this->translator->getConfig($device);
        $this->assertEquals('RTU', $config['modbus']['serialConfig']['mode']);
        $config['modbus']['serialConfig'] = ['mode' => 'ASCII'];
        $this->translator->setConfig($device, $config);
        $this->assertEquals(9600, $device->getUserConfigValue('modbus')['serialConfig']['baudrate']);
        $this->assertEquals('ASCII', $device->getUserConfigValue('modbus')['serialConfig']['mode']);
    }

    public function testClearingModbusSerial() {
        $device = new IODevice();
        $device->setUserConfig(['modbus' => ['serialConfig' => ['mode' => 'RTU', 'baudrate' => 9600, 'stopBits' => 'ONE']]]);
        EntityUtils::setField($device, 'properties', json_encode([
            "modbus" => [
                "availableProtocols" => ["MASTER", "SLAVE", "RTU", "ASCII", "TCP", "UDP"],
                "availableBaudrates" => [9600],
                "availableStopbits" => ['ONE'],
            ],
        ]));
        $config = $this->translator->getConfig($device);
        $config['modbus']['serialConfig'] = null;//['enabled' => false];
        $this->translator->setConfig($device, $config);
        $this->assertEquals('DISABLED', $device->getUserConfigValue('modbus')['serialConfig']['mode']);
    }

    public function testGettingModbusDefaults() {
        $device = new IODevice();
        $device->setUserConfig(['modbus' => []]);
        EntityUtils::setField($device, 'properties', json_encode([
            "modbus" => [
                "availableProtocols" => ["MASTER", "SLAVE", "RTU", "ASCII", "TCP", "UDP"],
                "availableBaudrates" => [9600, 19200],
                "availableStopbits" => ['ONE'],
            ],
        ]));
        $config = $this->translator->getConfig($device);
        $this->assertEquals('DISABLED', $config['modbus']['serialConfig']['mode']);
        $this->assertEquals(19200, $config['modbus']['serialConfig']['baudrate']);
    }

    public function testGettingModbusDefaultsWithoutSerialCapabilities() {
        $device = new IODevice();
        $device->setUserConfig(['modbus' => []]);
        EntityUtils::setField($device, 'properties', json_encode(['modbus' => ['availableProtocols' => ['TCP']]]));

        $config = $this->translator->getConfig($device);

        $this->assertEquals(['mode' => 'DISABLED'], $config['modbus']['serialConfig']);
        $this->assertEquals(['mode' => 'DISABLED', 'port' => 502], $config['modbus']['networkConfig']);
    }

    public function testDoesNotFailOnInvalidModbusConfig() {
        $device = new IODevice();
        $device->setUserConfig(['modbus' => ['serialConfig' => ['mode' => 'RTU', 'baudrate' => 666]]]);
        EntityUtils::setField($device, 'properties', json_encode([
            "modbus" => [
                "availableProtocols" => ["MASTER", "SLAVE", "RTU", "ASCII", "TCP", "UDP"],
                "availableBaudrates" => [9600, 19200],
                "availableStopbits" => ['ONE'],
            ],
        ]));
        $config = $this->translator->getConfig($device);
        $this->assertEquals('RTU', $config['modbus']['serialConfig']['mode']);
        $this->assertEquals(666, $config['modbus']['serialConfig']['baudrate']);
    }

    private function thermalDevice(array $thermal = ['threshold' => 210, 'enabled' => true], array $properties = [
        'minThreshold' => 50,
        'maxThreshold' => 300,
        'disableAllowed' => true,
    ]): IODevice {
        $device = new IODevice();
        $device->setUserConfig(['thermalProtection' => $thermal, 'buttonVolume' => 20]);
        EntityUtils::setField($device, 'properties', json_encode(['thermalProtection' => $properties]));
        return $device;
    }

    public function testThermalProtectionConversionAndPartialUpdates() {
        $device = $this->thermalDevice();
        $config = $this->translator->getConfig($device);
        $this->assertEquals(['threshold' => 21, 'enabled' => true], $config['thermalProtection']);
        $this->assertEquals(['minThreshold' => 5, 'maxThreshold' => 30, 'disableAllowed' => true], $config['thermalProtectionConstraints']);
        $this->translator->setConfig($device, ['thermalProtection' => ['threshold' => 21.26]]);
        $this->assertSame(['threshold' => 213, 'enabled' => true], $device->getUserConfigValue('thermalProtection'));
        $this->assertEquals(21.3, $this->translator->getConfig($device)['thermalProtection']['threshold']);
        $this->translator->setConfig($device, ['thermalProtection' => ['enabled' => false]]);
        $this->assertSame(['threshold' => 213, 'enabled' => false], $device->getUserConfigValue('thermalProtection'));
        $this->translator->setConfig($device, ['thermalProtection' => ['enabled' => true]]);
        $this->assertTrue($device->getUserConfigValue('thermalProtection')['enabled']);
    }

    /** @dataProvider validThermalThresholds */
    public function testThermalThresholdBounds($threshold, $expected) {
        $device = $this->thermalDevice();
        $this->translator->setConfig($device, ['thermalProtection' => ['threshold' => $threshold]]);
        $this->assertSame($expected, $device->getUserConfigValue('thermalProtection')['threshold']);
    }

    public static function validThermalThresholds() {
        return [[5, 50], [30, 300], [21.2, 212]];
    }

    /** @dataProvider invalidThermalUpdates */
    public function testInvalidThermalUpdates($value) {
        $this->expectException(\InvalidArgumentException::class);
        $this->translator->setConfig($this->thermalDevice(), ['thermalProtection' => $value]);
    }

    public static function invalidThermalUpdates() {
        return [
            [['threshold' => 4.99]], [['threshold' => 30.01]], [['threshold' => '21']],
            [['threshold' => null]], [['threshold' => NAN]], [['threshold' => INF]],
            [['threshold' => []]], [['enabled' => 0]], [['minThreshold' => 0]],
            [['maxThreshold' => 100]], [['disableAllowed' => true]], [false],
        ];
    }

    public function testCannotDisableThermalProtection() {
        $device = $this->thermalDevice(properties: ['minThreshold' => 50, 'maxThreshold' => 300, 'disableAllowed' => false]);
        $this->expectException(\InvalidArgumentException::class);
        $this->translator->setConfig($device, ['thermalProtection' => ['enabled' => false]]);
    }

    public function testCannotModifyThermalConstraints() {
        $device = $this->thermalDevice();
        $this->expectException(\InvalidArgumentException::class);
        $this->translator->setConfig($device, ['thermalProtectionConstraints' => ['minThreshold' => 0]]);
    }

    public function testFullConfigRoundTripKeepsReadOnlyConstraintsOutOfStoredConfig() {
        $device = $this->thermalDevice();
        $config = $this->translator->getConfig($device);
        $this->translator->setConfig($device, $config);
        $this->assertArrayNotHasKey('thermalProtectionConstraints', $device->getUserConfig());
        $this->assertSame(['threshold' => 210, 'enabled' => true], $device->getUserConfigValue('thermalProtection'));
    }

    /** @dataProvider incompleteThermalCapabilities */
    public function testIncompleteThermalCapabilitiesAreHiddenAndCannotBeChanged(array $thermal, array $properties) {
        $device = $this->thermalDevice($thermal, $properties);
        $this->assertArrayNotHasKey('thermalProtection', $this->translator->getConfig($device));
        $this->translator->setConfig($device, ['buttonVolume' => 30]);
        $this->assertSame(30, $device->getUserConfigValue('buttonVolume'));
        $this->expectException(\InvalidArgumentException::class);
        $this->translator->setConfig($device, ['thermalProtection' => ['enabled' => true]]);
    }

    public static function incompleteThermalCapabilities() {
        return [
            [['threshold' => 210, 'enabled' => true], ['minThreshold' => 50, 'disableAllowed' => true]],
            [['threshold' => 210, 'enabled' => true], ['minThreshold' => 300, 'maxThreshold' => 200, 'disableAllowed' => true]],
            [['threshold' => 210, 'enabled' => false], ['minThreshold' => 50, 'maxThreshold' => 300, 'disableAllowed' => false]],
            [['enabled' => true], ['minThreshold' => 50, 'maxThreshold' => 300, 'disableAllowed' => true]],
        ];
    }

    public function testUnsupportedThermalProtectionIsNotExposedOrWritable() {
        $device = new IODevice();
        $this->assertArrayNotHasKey('thermalProtection', $this->translator->getConfig($device));
        $this->expectException(\InvalidArgumentException::class);
        $this->translator->setConfig($device, ['thermalProtection' => ['enabled' => true]]);
    }

    private function inputActivationDevice($current, $available): IODevice {
        $device = new IODevice();
        $device->setUserConfig(['inputActivation' => $current, 'buttonVolume' => 20]);
        EntityUtils::setField($device, 'properties', json_encode(['inputActivationAvailable' => $available]));
        return $device;
    }

    /** @dataProvider validInputActivationModes */
    public function testInputActivationValidModes($available, $mode) {
        $device = $this->inputActivationDevice('GND', $available);
        $this->assertSame($available, $this->translator->getConfig($device)['inputActivationAvailable']);
        $this->translator->setConfig($device, ['inputActivation' => $mode]);
        $this->assertSame($mode, $device->getUserConfigValue('inputActivation'));
    }

    public static function validInputActivationModes() {
        return [
            [['GND'], 'GND'],
            [['GND', 'VCC'], 'VCC'],
            [['GND', 'VCC', 'GND_OR_VCC'], 'GND_OR_VCC'],
        ];
    }

    /** @dataProvider invalidInputActivationModes */
    public function testInputActivationRejectsInvalidModes($available, $mode) {
        $device = $this->inputActivationDevice('GND', $available);
        $this->expectException(\InvalidArgumentException::class);
        $this->translator->setConfig($device, ['inputActivation' => $mode]);
    }

    public static function invalidInputActivationModes() {
        return [
            [['GND'], 'VCC'], [['GND', 'VCC'], 'GND_OR_VCC'], [['GND'], 'UNKNOWN'],
            [['GND'], []], [['GND'], 1], [['GND'], null], [[], 'GND'], [null, 'GND'],
            ['GND', 'GND'], [['unexpected' => 'GND'], 'GND'],
        ];
    }

    public function testInputActivationFiltersUnknownModesAndAllowsRepair() {
        $device = $this->inputActivationDevice('UNKNOWN', ['UNKNOWN', 'GND', 1, 'VCC']);
        $this->assertSame(['GND', 'VCC'], $this->translator->getConfig($device)['inputActivationAvailable']);
        $this->translator->setConfig($device, ['inputActivation' => 'VCC']);
        $this->assertSame('VCC', $device->getUserConfigValue('inputActivation'));
    }

    public function testInputActivationPartialUpdateAndReadOnlyCapability() {
        $device = $this->inputActivationDevice('GND', ['GND']);
        $this->translator->setConfig($device, ['buttonVolume' => 30, 'inputActivationAvailable' => ['VCC']]);
        $this->assertSame('GND', $device->getUserConfigValue('inputActivation'));
        $this->assertSame(['GND'], $this->translator->getConfig($device)['inputActivationAvailable']);
        $this->assertArrayNotHasKey('inputActivationAvailable', $device->getUserConfig());
    }

    public function testInputActivationRequiresCurrentConfiguration() {
        $device = new IODevice();
        EntityUtils::setField($device, 'properties', json_encode(['inputActivationAvailable' => ['GND']]));
        $this->assertArrayNotHasKey('inputActivationAvailable', $this->translator->getConfig($device));
        $this->expectException(\InvalidArgumentException::class);
        $this->translator->setConfig($device, ['inputActivation' => 'GND']);
    }
}
