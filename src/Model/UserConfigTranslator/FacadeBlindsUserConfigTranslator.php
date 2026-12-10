<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\HasUserConfig;
use App\Enums\ChannelFunction;
use App\Utils\NumberUtils;
use Assert\Assertion;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelConfigFacadeBlinds',
    description: 'Config for `CONTROLLINGTHEROLLERSHUTTER` function.',
    properties: [
        'openingTimeS' => OAS\Type::Number,
        'closingTimeS' => OAS\Type::Number,
        'tiltingTimeS' => OAS\Type::Number,
        'timeSettingAvailable' => OAS\Type::Boolean,
        'recalibrateAvailable' => OAS\Type::Boolean,
        'autoCalibrationAvailable' => OAS\Type::Boolean,
        'motorUpsideDown' => OAS\Type::Boolean,
        'buttonsUpsideDown' => OAS\Type::Boolean,
        'tiltControlType' => OAS\Type::String,
        'timeMargin' => new OAS\Schema(oneOf: [new OAS\Schema(type: 'integer', minimum: 0, maximum: 100), new OAS\Schema(type: 'string', enum: ['DEVICE_SPECIFIC'])]),
        'tilt0Angle' => OAS\Type::Integer,
        'tilt100Angle' => OAS\Type::Integer
    ]
)]
class FacadeBlindsUserConfigTranslator extends UserConfigTranslator {
    use FixedRangeParamsTranslator;

    private const FACADEBLIND_TYPES = [
        'UNKNOWN',
        'STANDS_IN_POSITION_WHILE_TILTING',
        'CHANGES_POSITION_WHILE_TILTING',
        'TILTS_ONLY_WHEN_FULLY_CLOSED',
    ];

    public function getConfig(HasUserConfig $subject): array {
        $subjectConfig = $subject->getUserConfig();
        if (array_key_exists('tiltControlType', $subjectConfig)) {
            $config = [
                'tiltingTimeS' => NumberUtils::maximumDecimalPrecision($subject->getUserConfigValue('tiltingTimeMs', 0) / 1000, 1),
                'tilt0Angle' => $subject->getUserConfigValue('tilt0Angle', 0),
                'tilt100Angle' => $subject->getUserConfigValue('tilt100Angle', 0),
                'tiltControlType' => $subject->getUserConfigValue('tiltControlType', self::FACADEBLIND_TYPES[0]),
            ];
            return $config;
        } else {
            return ['waitingForConfigInit' => true];
        }
    }

    public function setConfig(HasUserConfig $subject, array $config) {
        if (array_key_exists('tiltingTimeS', $config)) {
            $subject->setUserConfigValue('tiltingTimeMs', intval($this->getValueInRange($config['tiltingTimeS'], 0, 600) * 1000));
        }
        if (array_key_exists('tilt0Angle', $config)) {
            $subject->setUserConfigValue('tilt0Angle', intval($this->getValueInRange($config['tilt0Angle'], 0, 180)));
        }
        if (array_key_exists('tilt100Angle', $config)) {
            $subject->setUserConfigValue('tilt100Angle', intval($this->getValueInRange($config['tilt100Angle'], 0, 180)));
        }
        if (array_key_exists('tiltControlType', $config)) {
            if (!$config['tiltControlType']) {
                $config['tiltControlType'] = self::FACADEBLIND_TYPES[0];
            }
            Assertion::inArray($config['tiltControlType'], self::FACADEBLIND_TYPES);
            $subject->setUserConfigValue('tiltControlType', $config['tiltControlType']);
        }
    }

    public function supports(HasUserConfig $subject): bool {
        return in_array($subject->getFunction()->getId(), [
            ChannelFunction::CONTROLLINGTHEFACADEBLIND,
            ChannelFunction::VERTICAL_BLIND,
        ]);
    }
}
