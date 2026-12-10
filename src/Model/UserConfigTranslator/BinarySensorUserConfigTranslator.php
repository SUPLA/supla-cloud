<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\HasUserConfig;
use App\Enums\ChannelFunction;
use App\Utils\NumberUtils;
use Assert\Assertion;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelConfigInvertedLogic',
    description: 'Config for sensors.',
    properties: [
        'invertedLogic' => OAS\Type::Boolean,
        'filteringTimeMs' => new OAS\Schema(type: 'integer', minimum: 30, maximum: 3000),
        'timeoutS' => new OAS\Schema(type: 'number', minimum: 0.1, maximum: 3600),
        'sensitivity' => new OAS\Schema(type: 'integer', minimum: 0, maximum: 100),
        'localAlarmIndication' => new OAS\Schema(type: 'boolean', description: 'Local alarm indication, present only when the device reports a boolean value.')
    ]
)]
class BinarySensorUserConfigTranslator extends UserConfigTranslator {
    use FixedRangeParamsTranslator;

    public function getConfig(HasUserConfig $subject): array {
        $config = [
            'invertedLogic' => $subject->getUserConfigValue('invertedLogic', false),
        ];
        if ($subject->getUserConfigValue('filteringTimeMs') > 0) {
            $config['filteringTimeMs'] = $subject->getUserConfigValue('filteringTimeMs');
        }
        if ($subject->getUserConfigValue('timeout') !== null) {
            $config['timeoutS'] = NumberUtils::maximumDecimalPrecision($subject->getUserConfigValue('timeout') / 10, 1);
        }
        if ($subject->getUserConfigValue('sensitivity') !== null) {
            $config['sensitivity'] = $subject->getUserConfigValue('sensitivity');
        }
        $localAlarmIndication = $subject->getUserConfigValue('localAlarmIndication');
        if (is_bool($localAlarmIndication)) {
            $config['localAlarmIndication'] = $localAlarmIndication;
        }
        return $config;
    }

    public function setConfig(HasUserConfig $subject, array $config) {
        if (array_key_exists('localAlarmIndication', $config)) {
            Assertion::boolean($config['localAlarmIndication']);
            Assertion::boolean($subject->getUserConfigValue('localAlarmIndication'), 'Local alarm indication is not supported.');
            $subject->setUserConfigValue('localAlarmIndication', $config['localAlarmIndication']);
        }
        if (array_key_exists('invertedLogic', $config)) {
            $subject->setUserConfigValue('invertedLogic', boolval($config['invertedLogic']));
        }
        if (array_key_exists('filteringTimeMs', $config) && is_numeric($config['filteringTimeMs'])) {
            Assertion::notNull($subject->getUserConfigValue('filteringTimeMs'));
            $subject->setUserConfigValue('filteringTimeMs', intval($this->getValueInRange($config['filteringTimeMs'], 30, 3000)));
        }
        if (array_key_exists('timeoutS', $config) && is_numeric($config['timeoutS'])) {
            Assertion::notNull($subject->getUserConfigValue('timeout'));
            $subject->setUserConfigValue('timeout', intval($this->getValueInRange($config['timeoutS'] * 10, 1, 36000)));
        }
        if (array_key_exists('sensitivity', $config) && is_numeric($config['sensitivity'])) {
            Assertion::notNull($subject->getUserConfigValue('sensitivity'));
            Assertion::between($config['sensitivity'], 0, 100, 'Sensitivity must be between 0 and 100.');
            $subject->setUserConfigValue('sensitivity', intval($config['sensitivity']));
        }
    }

    public function clearConfig(HasUserConfig $subject): void {
        $config = array_map(function () {
            return null;
        }, $this->getConfig($subject));
        unset($config['localAlarmIndication']);
        $this->setConfig($subject, $config);
    }

    public function supports(HasUserConfig $subject): bool {
        return in_array($subject->getFunction()->getId(), [
            ChannelFunction::MAILSENSOR,
            ChannelFunction::NOLIQUIDSENSOR,
            ChannelFunction::OPENINGSENSOR_DOOR,
            ChannelFunction::OPENINGSENSOR_GARAGEDOOR,
            ChannelFunction::OPENINGSENSOR_GATE,
            ChannelFunction::OPENINGSENSOR_GATEWAY,
            ChannelFunction::OPENINGSENSOR_ROLLERSHUTTER,
            ChannelFunction::OPENINGSENSOR_ROOFWINDOW,
            ChannelFunction::OPENINGSENSOR_WINDOW,
            ChannelFunction::HOTELCARDSENSOR,
            ChannelFunction::ALARM_ARMAMENT_SENSOR,
            ChannelFunction::CONTAINER_LEVEL_SENSOR,
            ChannelFunction::FLOOD_SENSOR,
            ChannelFunction::MOTION_SENSOR,
            ChannelFunction::BINARY_SENSOR,
            ChannelFunction::SMOKE_SENSOR,
            ChannelFunction::CARBON_MONOXIDE_SENSOR,
            ChannelFunction::GAS_SENSOR,
        ]);
    }
}
