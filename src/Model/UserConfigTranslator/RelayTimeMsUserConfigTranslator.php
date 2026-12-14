<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\HasUserConfig;
use App\Enums\ChannelFlags;
use App\Enums\ChannelFunction;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelConfigControllingTheGate',
    description: 'Config for `CONTROLLINGTHEGARAGEDOOR` and `CONTROLLINGTHEGATE`.',
    properties: [
        'timeSettingAvailable' => new OAS\Schema(type: 'boolean', readOnly: true),
        'relayTimeMs' => OAS\Type::Integer,
        'openingSensorChannelId' => OAS\Type::Integer,
        'openingSensorSecondaryChannelId' => OAS\Type::Integer,
        'numberOfAttemptsToOpen' => new OAS\Schema(type: 'integer', minimum: 1, maximum: 5),
        'numberOfAttemptsToClose' => new OAS\Schema(type: 'integer', minimum: 1, maximum: 5),
        'stateVerificationMethodActive' => OAS\Type::Boolean,
        'closingRule' => new OAS\Schema(
            properties: [
                    'enabled' => OAS\Type::Boolean,
                    'maxTimeOpen' => new OAS\Schema(type: 'integer', minimum: 300, maximum: 28800),
                    'activeFrom' => new OAS\Schema(type: 'string', format: 'date-time'),
                    'activeTo' => new OAS\Schema(type: 'string', format: 'date-time'),
                    'activeHours' => new OAS\Schema(ref: '#/components/schemas/ActiveHoursDef'),
                    'activeNow' => new OAS\Schema(type: 'boolean', readOnly: true)
                ]
        )
    ]
)]
class RelayTimeMsUserConfigTranslator extends UserConfigTranslator {
    use FixedRangeParamsTranslator;

    private const TIMES = [
        ChannelFunction::CONTROLLINGTHEDOORLOCK => [500, 120000],
        ChannelFunction::CONTROLLINGTHEGARAGEDOOR => [500, 2000],
        ChannelFunction::CONTROLLINGTHEGATE => [500, 2000],
        ChannelFunction::CONTROLLINGTHEGATEWAYLOCK => [500, 120000],
    ];

    public function getConfig(HasUserConfig $subject): array {
        return [
            'relayTimeMs' => $subject->getParam1() ?: 500,
            'timeSettingAvailable' => !ChannelFlags::TIME_SETTING_NOT_AVAILABLE()->isSupported($subject->getFlags()),
        ];
    }

    public function setConfig(HasUserConfig $subject, array $config) {
        if (array_key_exists('relayTimeMs', $config) || !$subject->getParam1()) {
            $times = self::TIMES[$subject->getFunction()->getId()] ?? [500, 10000];
            $subject->setParam1($this->getValueInRange($config['relayTimeMs'] ?? 0, $times[0], $times[1]));
        }
    }

    public function supports(HasUserConfig $subject): bool {
        return in_array($subject->getFunction()->getId(), [
            ChannelFunction::CONTROLLINGTHEDOORLOCK,
            ChannelFunction::CONTROLLINGTHEGARAGEDOOR,
            ChannelFunction::CONTROLLINGTHEGATE,
            ChannelFunction::CONTROLLINGTHEGATEWAYLOCK,
        ]);
    }
}
