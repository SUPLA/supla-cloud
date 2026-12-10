<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\HasUserConfig;
use App\Enums\ChannelFunction;
use App\Utils\NumberUtils;
use OpenApi\Spec as OAS;

#[OAS\Schema(component: 'ChannelConfigThermometer', description: 'Config for `THERMOMETER`', properties: ['temperatureAdjustment' => OAS\Type::Number, 'minTemperatureAdjustment' => OAS\Type::Number, 'maxTemperatureAdjustment' => OAS\Type::Number])]
#[OAS\Schema(
    component: 'ChannelConfigHumidityAndThermometer',
    description: 'Config for `HUMIDITYANDTEMPERATURE`',
    properties: [
        'temperatureAdjustment' => OAS\Type::Number,
        'humidityAdjustment' => OAS\Type::Number,
        'minTemperatureAdjustment' => OAS\Type::Number,
        'maxTemperatureAdjustment' => OAS\Type::Number,
        'minHumidityAdjustment' => OAS\Type::Number,
        'maxHumidityAdjustment' => OAS\Type::Number
    ]
)]
class TemperatureAdjustmentConfigTranslator extends UserConfigTranslator {
    use FixedRangeParamsTranslator;

    public function getConfig(HasUserConfig $subject): array {
        return [
            'temperatureAdjustment' => NumberUtils::maximumDecimalPrecision($subject->getUserConfigValue('temperatureAdjustment', 0) / 100),
            'minTemperatureAdjustment' => NumberUtils::maximumDecimalPrecision($subject->getProperty('minTemperatureAdjustment', -1000) / 100),
            'maxTemperatureAdjustment' => NumberUtils::maximumDecimalPrecision($subject->getProperty('maxTemperatureAdjustment', 1000) / 100),
        ];
    }

    public function setConfig(HasUserConfig $subject, array $config) {
        $currentConfig = $this->getConfig($subject);
        if (array_key_exists('temperatureAdjustment', $config)) {
            $adjustment = $this->getValueInRange(
                $config['temperatureAdjustment'],
                $currentConfig['minTemperatureAdjustment'],
                $currentConfig['maxTemperatureAdjustment'],
                0
            );
            $subject->setUserConfigValue('temperatureAdjustment', round($adjustment * 100));
        }
    }

    public function supports(HasUserConfig $subject): bool {
        return in_array($subject->getFunction()->getId(), [
            ChannelFunction::THERMOMETER,
            ChannelFunction::HUMIDITYANDTEMPERATURE,
        ]);
    }
}
