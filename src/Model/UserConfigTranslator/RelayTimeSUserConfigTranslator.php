<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\HasUserConfig;
use App\Enums\ChannelFlags;
use App\Enums\ChannelFunction;
use App\Utils\NumberUtils;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelConfigStaircaseTimer',
    description: 'Config for `STAIRCASETIMER`.',
    properties: ['timeSettingAvailable' => new OAS\Schema(type: 'boolean', readOnly: true), 'relayTimeS' => new OAS\Schema(type: 'integer', minimum: 0, maximum: 7200), 'relatedMeterChannelId' => OAS\Type::Integer]
)]
class RelayTimeSUserConfigTranslator extends UserConfigTranslator {
    use FixedRangeParamsTranslator;

    public function getConfig(HasUserConfig $subject): array {
        return [
            'relayTimeS' => NumberUtils::maximumDecimalPrecision($subject->getUserConfigValue('relayTimeMs') / 1000, 1),
            'timeSettingAvailable' => !ChannelFlags::TIME_SETTING_NOT_AVAILABLE()->isSupported($subject->getFlags()),
        ];
    }

    public function setConfig(HasUserConfig $subject, array $config) {
        if (array_key_exists('relayTimeS', $config)) {
            $subject->setUserConfigValue('relayTimeMs', intval($this->getValueInRange($config['relayTimeS'], 0, 7200) * 1000));
        }
    }

    public function supports(HasUserConfig $subject): bool {
        return in_array($subject->getFunction()->getId(), [
            ChannelFunction::STAIRCASETIMER,
        ]);
    }
}
