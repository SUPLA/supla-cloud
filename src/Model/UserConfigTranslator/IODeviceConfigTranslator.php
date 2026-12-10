<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\Main\IODevice;
use App\Model\TimeProvider;
use App\Utils\NumberUtils;
use Assert\Assert;
use Assert\Assertion;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'DeviceConfig',
    description: 'Configuration of the IO Device.',
    properties: [
        'statusLed' => OAS\Type::String,
        'screenBrightness' => new OAS\Schema(type: 'object', properties: ['auto' => OAS\Type::Boolean, 'level' => new OAS\Schema(type: 'integer', minimum: -100, maximum: 100)]),
        'buttonVolume' => new OAS\Schema(type: 'integer', minimum: 0, maximum: 100),
        'automaticTimeSync' => OAS\Type::Boolean,
        'homeScreen' => new OAS\Schema(type: 'object', properties: ['content' => OAS\Type::String, 'offDelay' => new OAS\Schema(type: 'integer', description: 'Number of seconds or `0` to disable.'), 'offDelayType' => OAS\Type::String]),
        'userInterface' => new OAS\Schema(type: 'object', properties: ['disabled' => OAS\Type::Boolean, 'minAllowedTemperatureSetpointFromLocalUI' => OAS\Type::Number, 'maxAllowedTemperatureSetpointFromLocalUI' => OAS\Type::Number]),
        'userInterfaceConstraints' => new OAS\Schema(type: 'object', properties: ['minAllowedTemperatureSetpoint' => OAS\Type::Number, 'maxAllowedTemperatureSetpoint' => OAS\Type::Number]),
        'homeScreenContentAvailable' => OAS\Type::String,
        'firmwareUpdatePolicy' => OAS\Type::String,
        'inputActivation' => new OAS\Schema(type: 'string', enum: ['GND', 'VCC', 'GND_OR_VCC'], description: 'Optional device input activation mode. Only modes reported in inputActivationAvailable can be selected.'),
        'inputActivationAvailable' => new OAS\Schema(type: 'array', readOnly: true, description: 'Optional device-reported modes. Missing or empty means editing is unavailable.', items: new OAS\Schema\Items(type: 'string', enum: ['GND', 'VCC', 'GND_OR_VCC'])),
        'thermalProtection' => new OAS\Schema(
            type: 'object',
            description: 'Optional; present when reported by the device.',
            properties: ['threshold' => new OAS\Schema(type: 'number', description: 'Threshold in °C, stored with 0.1°C precision.'), 'enabled' => OAS\Type::Boolean]
        ),
        'thermalProtectionConstraints' => new OAS\Schema(
            type: 'object',
            readOnly: true,
            description: 'Optional device-reported limits; editing is unavailable if absent or inconsistent.',
            properties: [
                    'minThreshold' => new OAS\Schema(type: 'number', readOnly: true, description: 'Minimum in °C.'),
                    'maxThreshold' => new OAS\Schema(type: 'number', readOnly: true, description: 'Maximum in °C.'),
                    'disableAllowed' => new OAS\Schema(type: 'boolean', readOnly: true)
                ]
        )
    ]
)]
readonly class IODeviceConfigTranslator {
    private const INPUT_ACTIVATION_MODES = ['GND', 'VCC', 'GND_OR_VCC'];

    public function __construct(private HvacThermostatConfigTranslator $hvacConfigTranslator, private TimeProvider $timeProvider) {
    }

    public function getConfig(IODevice $device): array {
        $config = $device->getUserConfig();
        $props = $device->getProperties();
        unset($config['inputActivationAvailable']);
        $availableModes = $this->getInputActivationAvailable($device);
        if (is_string($config['inputActivation'] ?? null) && $availableModes) {
            $config['inputActivationAvailable'] = $availableModes;
        }
        if (array_key_exists('thermalProtection', $config)) {
            $thermal = $config['thermalProtection'];
            $constraints = $this->getThermalProtectionConstraints($device);
            if ($constraints !== null) {
                $config['thermalProtection']['threshold'] = NumberUtils::maximumDecimalPrecision($thermal['threshold'] / 10);
                $config['thermalProtectionConstraints'] = $constraints;
            } else {
                unset($config['thermalProtection']);
            }
        }
        if ($props['homeScreenContentAvailable'] ?? false) {
            $config['homeScreenContentAvailable'] = $props['homeScreenContentAvailable'];
        }
        if ($config['userInterface'] ?? false) {
            $config['userInterfaceConstraints'] = $this->getUserInterfaceConstraints($device);
            if ($config['userInterface']['disabled'] === 'partial') {
                $config['userInterface']['minAllowedTemperatureSetpointFromLocalUI'] =
                    NumberUtils::maximumDecimalPrecision($config['userInterface']['minAllowedTemperatureSetpointFromLocalUI'] / 100);
                $config['userInterface']['maxAllowedTemperatureSetpointFromLocalUI'] =
                    NumberUtils::maximumDecimalPrecision($config['userInterface']['maxAllowedTemperatureSetpointFromLocalUI'] / 100);
            }
        }
        if ($config['screenBrightness'] ?? false) {
            $auto = $config['screenBrightness']['level'] === 'auto';
            $config['screenBrightness'] = [
                'auto' => $auto,
                'level' => $config['screenBrightness'][$auto ? 'adjustment' : 'level'],
            ];
        }
        if ($props['modbus'] ?? false) {
            $config['modbus'] = $config['modbus'] ?? [];
            if (!($config['modbus']['serialConfig'] ?? false)) {
                $config['modbus']['serialConfig']['mode'] = 'DISABLED';
            }
            if (!($config['modbus']['networkConfig'] ?? false)) {
                $config['modbus']['networkConfig']['mode'] = 'DISABLED';
            }
            $config['modbusConstraints'] = $this->getModbusConstraints($device);
            try {
                $config['modbus'] = $this->adjustModbusConfig($device, $config['modbus']);
            } catch (InvalidConfigurationException $e) {
            }
        }
        if ($props['otaUpdate'] ?? false) {
            $otaUpdate = $props['otaUpdate'];
            $timestamp = $otaUpdate['timestamp'] ?? 0;
            if ($this->timeProvider->getTimestamp('-1 hour') < $timestamp) {
                $config['otaUpdate'] = $props['otaUpdate'];
            }
        }
        $config = array_merge($config, array_intersect_key($props, array_flip(['setCfgModePassword'])));
        return $config;
    }

    public function setConfig(IODevice $device, array $config): void {
        $currentConfig = $this->getConfig($device);
        unset($config['inputActivationAvailable']);
        if (array_key_exists('thermalProtectionConstraints', $config)) {
            Assertion::true(
                isset($currentConfig['thermalProtectionConstraints'])
                    && $config['thermalProtectionConstraints'] == $currentConfig['thermalProtectionConstraints'],
                'Thermal protection constraints are read-only.'
            );
            unset($config['thermalProtectionConstraints']);
        }
        if (array_key_exists('thermalProtection', $config) && !array_key_exists('thermalProtection', $currentConfig)) {
            throw new \InvalidArgumentException(
                'Thermal protection cannot be edited: device configuration or constraints are unavailable or inconsistent.'
            );
        }
        $config = array_diff_key($config, ['homeScreenContentAvailable' => '']);
        Assertion::allInArray(array_keys($config), array_keys($currentConfig));
        foreach ($config as $settingName => $value) {
            Assertion::keyExists($currentConfig, $settingName, 'Cannot set this setting in this device: ' . $settingName);
            if ($settingName === 'statusLed') {
                Assertion::inArray($value, ['OFF_WHEN_CONNECTED', 'ALWAYS_OFF', 'ON_WHEN_CONNECTED'], null, 'statusLed');
            }
            if ($settingName === 'inputActivation') {
                Assertion::string($value, null, 'inputActivation');
                Assertion::inArray($value, self::INPUT_ACTIVATION_MODES, null, 'inputActivation');
                Assertion::inArray($value, $currentConfig['inputActivationAvailable'] ?? [], 'Input activation mode is not available on this device.');
            }
            if ($settingName === 'powerStatusLed') {
                Assertion::inArray($value, ['DISABLED', 'ENABLED'], null, 'statusLed');
            }
            if ($settingName === 'screenBrightness') {
                Assert::that($value, null, 'screenBrightness')->isArray()->keyIsset('level');
                $auto = $value['auto'] ?? false;
                if ($auto) {
                    Assert::that($value['level'], null, 'level')->integer()->between(-100, 100);
                    $value = ['level' => 'auto', 'adjustment' => $value['level']];
                } else {
                    Assert::that($value['level'], null, 'level')->integer()->between(1, 100);
                    $value = ['level' => $value['level']];
                }
            }
            if ($settingName === 'buttonVolume') {
                Assert::that($value, null, 'buttonVolume')->integer()->between(0, 100);
            }
            if ($settingName === 'userInterface') {
                Assert::that($value, null, 'userInterface')->isArray()->keyExists('disabled');
                Assertion::inArray($value['disabled'], [true, false, 'partial'], null, 'userInterface.disabled');
                if (is_bool($value['disabled'])) {
                    $value = ['disabled' => $value['disabled']];
                } else {
                    $constraints = $this->getUserInterfaceConstraints($device);
                    $tempMin = $value['minAllowedTemperatureSetpointFromLocalUI'] ?? null;
                    if (!is_numeric($tempMin)) {
                        $tempMin = $constraints['minAllowedTemperatureSetpoint'];
                    }
                    $tempMax = $value['maxAllowedTemperatureSetpointFromLocalUI'] ?? null;
                    if (!is_numeric($tempMax)) {
                        $tempMax = $constraints['maxAllowedTemperatureSetpoint'];
                    }
                    Assertion::greaterOrEqualThan($tempMin, $constraints['minAllowedTemperatureSetpoint'], null, 'minTemp');
                    Assertion::lessOrEqualThan($tempMax, $constraints['maxAllowedTemperatureSetpoint'], null, 'maxTemp');
                    Assertion::lessThan($tempMin, $tempMax, 'Minimum temperature must be lower than maximum temperature.'); // i18n
                    $value = [
                        'disabled' => 'partial',
                        'minAllowedTemperatureSetpointFromLocalUI' => round($tempMin * 100),
                        'maxAllowedTemperatureSetpointFromLocalUI' => round($tempMax * 100),
                    ];
                }
            }
            if ($settingName === 'automaticTimeSync') {
                Assert::that($value, null, 'automaticTimeSync')->boolean();
            }
            if ($settingName === 'thermalProtection') {
                $value = $this->buildThermalProtectionConfig($device, $value);
            }
            if ($settingName === 'firmwareUpdatePolicy') {
                Assertion::inArray($value, ['DISABLED', 'SECURITY_ONLY', 'ALL_ENABLED', 'FORCED_OFF'], null, 'firmwareUpdatePolicy');
                if ($value === 'FORCED_OFF') {
                    Assertion::eq($currentConfig['firmwareUpdatePolicy'], 'FORCED_OFF', 'FORCED_OFF policy can be set only on device.');
                }
            }
            if ($settingName === 'homeScreen') {
                $homeScreenConfig = [];
                Assert::that($value, null, 'homeScreen')->isArray();
                Assertion::allInArray(array_keys($value), ['content', 'offDelay', 'offDelayType'], null, 'homeScreen');
                $contentAvailable = $device->getProperties()['homeScreenContentAvailable'] ?? [];
                $hasOffDelay = ($currentConfig['homeScreen']['offDelay'] ?? false) !== false;
                $hasDelayType = $currentConfig['homeScreen']['offDelayType'] ?? false;
                if ($contentAvailable) {
                    Assert::that($value, null, 'homeScreen.content')->keyExists('content');
                    Assertion::inArray($value['content'], $contentAvailable, null, 'homeScreen.content');
                    $homeScreenConfig['content'] = $value['content'];
                }
                if ($hasOffDelay) {
                    Assert::that($value, null, 'homeScreen.offDelay')->keyExists('offDelay');
                    Assert::that($value['offDelay'], null, 'homeScreen.offDelay')->integer()->between(0, 3600);
                    $homeScreenConfig['offDelay'] = $value['offDelay'];
                }
                if ($hasDelayType) {
                    Assertion::keyExists($value, 'offDelayType', null, 'homeScreen.offDelayType');
                    Assertion::inArray($value['offDelayType'], ['ALWAYS_ENABLED', 'ENABLED_WHEN_DARK'], null, 'homeScreen.offDelayType');
                    $homeScreenConfig['offDelayType'] = $value['offDelayType'];
                }
                $value = $homeScreenConfig;
            }
            if ($settingName === 'modbus') {
                try {
                    $value = $this->buildModbusConfig($device, $value);
                } catch (InvalidConfigurationException $e) {
                    throw new \InvalidArgumentException('Invalid configuration for modbus: ' . $e->getMessage(), 400, $e);
                }
            }
            $device->setUserConfigValue($settingName, $value);
        }
    }

    private function getInputActivationAvailable(IODevice $device): array {
        $modes = $device->getProperties()['inputActivationAvailable'] ?? null;
        if (!is_array($modes) || !array_is_list($modes)) {
            return [];
        }
        return array_values(array_filter($modes, fn ($mode) => is_string($mode) && in_array($mode, self::INPUT_ACTIVATION_MODES, true)));
    }

    private function getThermalProtectionConstraints(IODevice $device): ?array {
        $thermal = $device->getUserConfig()['thermalProtection'] ?? null;
        $props = $device->getProperties()['thermalProtection'] ?? null;
        if (
            !is_array($thermal) || !is_array($props)
            || !is_int($thermal['threshold'] ?? null) || !is_bool($thermal['enabled'] ?? null)
            || !is_int($props['minThreshold'] ?? null) || !is_int($props['maxThreshold'] ?? null)
            || !is_bool($props['disableAllowed'] ?? null)
            || $props['minThreshold'] > $props['maxThreshold']
            || $thermal['threshold'] < $props['minThreshold'] || $thermal['threshold'] > $props['maxThreshold']
            || (!$thermal['enabled'] && !$props['disableAllowed'])
        ) {
            return null;
        }
        return [
            'minThreshold' => NumberUtils::maximumDecimalPrecision($props['minThreshold'] / 10),
            'maxThreshold' => NumberUtils::maximumDecimalPrecision($props['maxThreshold'] / 10),
            'disableAllowed' => $props['disableAllowed'],
        ];
    }

    private function buildThermalProtectionConfig(IODevice $device, $value): array {
        $constraints = $this->getThermalProtectionConstraints($device);
        Assertion::notNull($constraints, 'Thermal protection cannot be edited: device configuration or constraints are incomplete or inconsistent.');
        Assertion::isArray($value, 'Thermal protection must be an object.');
        Assertion::allInArray(array_keys($value), ['threshold', 'enabled'], null, 'thermalProtection');
        $result = $device->getUserConfig()['thermalProtection'];
        if (array_key_exists('threshold', $value)) {
            $threshold = $value['threshold'];
            Assertion::true((is_int($threshold) || is_float($threshold)) && is_finite($threshold), 'Invalid thermal protection threshold.');
            Assertion::greaterOrEqualThan($threshold, $constraints['minThreshold'], null, 'thermalProtection.threshold');
            Assertion::lessOrEqualThan($threshold, $constraints['maxThreshold'], null, 'thermalProtection.threshold');
            $result['threshold'] = (int) round($threshold * 10);
        }
        if (array_key_exists('enabled', $value)) {
            Assertion::boolean($value['enabled'], null, 'thermalProtection.enabled');
            Assertion::true($value['enabled'] || $constraints['disableAllowed'], 'Disabling thermal protection is not allowed.');
            $result['enabled'] = $value['enabled'];
        }
        return $result;
    }

    private function getUserInterfaceConstraints(IODevice $device): array {
        $roomMins = [];
        $roomMaxs = [];
        foreach ($device->getChannels() as $channel) {
            if ($this->hvacConfigTranslator->supports($channel)) {
                $config = $this->hvacConfigTranslator->getConfig($channel);
                $constraints = $config['temperatureConstraints'] ?? [];
                if (isset($constraints['roomMin'])) {
                    $roomMins[] = $constraints['roomMin'];
                }
                if (isset($constraints['roomMax'])) {
                    $roomMaxs[] = $constraints['roomMax'];
                }
            }
        }
        return [
            'minAllowedTemperatureSetpoint' => $roomMins ? max($roomMins) : -1000,
            'maxAllowedTemperatureSetpoint' => $roomMaxs ? min($roomMaxs) : 1000,
        ];
    }

    private function buildModbusConfig(IODevice $device, array $config): array {
        $currentCfg = $this->getConfig($device)['modbus'] ?? [];
        $fullConfig = array_replace_recursive($currentCfg, $config);
        return $this->adjustModbusConfig($device, $fullConfig);
    }

    private function adjustModbusConfig(IODevice $device, array $config) {
        $constraints = $this->getModbusConstraints($device);
        $configTree = new TreeBuilder('modbus');
        $children = $configTree->getRootNode()->ignoreExtraKeys()->children()
            ->enumNode('role')->values(array_merge($constraints['availableRoles'], ['NOT_SET']))->defaultValue('NOT_SET')->end()
            ->integerNode('modbusAddress')->min(1)->max(247)->defaultValue(1)->end()
            ->integerNode('slaveTimeoutMs')->min(0)->max(10000)->defaultValue(0)->end()
            ->arrayNode('serialConfig')->ignoreExtraKeys()->addDefaultsIfNotSet()->children();
        $children->enumNode('mode')->values(array_merge($constraints['availableSerialModes'], ['DISABLED']))->defaultValue('DISABLED')->end();
        $availableBaudrates = $constraints['availableSerialBaudrates'];
        if ($availableBaudrates) {
            $defaultBaudRate = in_array(19200, $availableBaudrates) ? 19200 : $availableBaudrates[0];
            $children->enumNode('baudrate')->values($availableBaudrates)->defaultValue($defaultBaudRate)->end();
        }
        if ($constraints['availableSerialStopbits']) {
            $children->enumNode('stopBits')->values($constraints['availableSerialStopbits'])
                ->defaultValue($constraints['availableSerialStopbits'][0])->end();
        }
        $children->end()->end()
            ->arrayNode('networkConfig')->ignoreExtraKeys()->addDefaultsIfNotSet()->children()
            ->enumNode('mode')->values(array_merge($constraints['availableNetworkModes'], ['DISABLED']))->defaultValue('DISABLED')->end()
            ->integerNode('port')->min(0)->max(65535)->defaultValue(502)->end()
            ->end()->end()
            ->end();
        if (!$constraints['availableSerialModes']) {
            $config['serialConfig'] = ['mode' => 'DISABLED'];
        }
        if (!$constraints['availableNetworkModes']) {
            $config['networkConfig'] = ['mode' => 'DISABLED'];
        }
        $processor = new Processor();
        return $processor->process($configTree->buildTree(), ['modbus' => $config]);
    }

    private function getModbusConstraints(IODevice $device): array {
        $props = $device->getProperty('modbus', []);
        return [
            'availableRoles' => array_values(array_intersect($props['availableProtocols'] ?? [], ['MASTER', 'SLAVE'])),
            'availableSerialModes' => array_values(array_intersect($props['availableProtocols'] ?? [], ['RTU', 'ASCII'])),
            'availableNetworkModes' => array_values(array_intersect($props['availableProtocols'] ?? [], ['TCP', 'UDP'])),
            'availableSerialBaudrates' => $props['availableBaudrates'] ?? [],
            'availableSerialStopbits' => $props['availableStopbits'] ?? [],
        ];
    }
}
