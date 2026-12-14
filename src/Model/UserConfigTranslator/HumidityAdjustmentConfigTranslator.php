<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\HasUserConfig;
use App\Enums\ChannelFunction;
use App\Utils\NumberUtils;
use OpenApi\Spec as OAS;

#[OAS\Schema(component: 'ChannelConfigHumidity', description: 'Config for `HUMIDITY`', properties: ['humidityAdjustment' => OAS\Type::Number, 'minHumidityAdjustment' => OAS\Type::Number, 'maxHumidityAdjustment' => OAS\Type::Number])]
class HumidityAdjustmentConfigTranslator extends UserConfigTranslator {
    use FixedRangeParamsTranslator;

    public function getConfig(HasUserConfig $subject): array {
        return [
            'humidityAdjustment' => NumberUtils::maximumDecimalPrecision($subject->getUserConfigValue('humidityAdjustment', 0) / 100),
            'minHumidityAdjustment' => NumberUtils::maximumDecimalPrecision($subject->getProperty('minHumidityAdjustment', -1000) / 100),
            'maxHumidityAdjustment' => NumberUtils::maximumDecimalPrecision($subject->getProperty('maxHumidityAdjustment', 1000) / 100),
        ];
    }

    public function setConfig(HasUserConfig $subject, array $config) {
        $currentConfig = $this->getConfig($subject);
        if (array_key_exists('humidityAdjustment', $config)) {
            $adjustment = $this->getValueInRange(
                $config['humidityAdjustment'],
                $currentConfig['minHumidityAdjustment'],
                $currentConfig['maxHumidityAdjustment'],
                0
            );
            $subject->setUserConfigValue('humidityAdjustment', round($adjustment * 100));
        }
    }

    public function supports(HasUserConfig $subject): bool {
        return in_array($subject->getFunction()->getId(), [
            ChannelFunction::HUMIDITY,
            ChannelFunction::HUMIDITYANDTEMPERATURE,
        ]);
    }
}
