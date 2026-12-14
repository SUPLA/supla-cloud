<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\HasUserConfig;
use App\Enums\ChannelFunction;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelConfigRollerShutter',
    description: 'Config for `CONTROLLINGTHEROLLERSHUTTER` function.',
    properties: [
        'bottomPosition' => OAS\Type::Integer,
        'openingTimeS' => OAS\Type::Number,
        'closingTimeS' => OAS\Type::Number,
        'timeSettingAvailable' => OAS\Type::Boolean,
        'recalibrateAvailable' => OAS\Type::Boolean,
        'autoCalibrationAvailable' => OAS\Type::Boolean,
        'motorUpsideDown' => OAS\Type::Boolean,
        'buttonsUpsideDown' => OAS\Type::Boolean,
        'timeMargin' => new OAS\Schema(oneOf: [new OAS\Schema(type: 'integer', minimum: 0, maximum: 100), new OAS\Schema(type: 'string', enum: ['DEVICE_SPECIFIC'])])
    ]
)]
class RollerShutterUserConfigTranslator extends UserConfigTranslator {
    use FixedRangeParamsTranslator;

    public function getConfig(HasUserConfig $subject): array {
        return [
            'bottomPosition' => $subject->getParam4(),
        ];
    }

    public function setConfig(HasUserConfig $subject, array $config) {
        if (array_key_exists('bottomPosition', $config)) {
            $subject->setParam4(intval($this->getValueInRange($config['bottomPosition'], 0, 100)));
        }
    }

    public function supports(HasUserConfig $subject): bool {
        return in_array($subject->getFunction()->getId(), [
            ChannelFunction::CONTROLLINGTHEROLLERSHUTTER,
        ]);
    }
}
