<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFlags;
use App\Enums\ChannelFunction;
use App\Supla\SuplaServerAware;
use App\Supla\SuplaServerIsDownException;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelStateActionTrigger',
    description: 'Current Action Trigger state. Mode and flags are omitted when unavailable.',
    properties: [
        'connected' => OAS\Type::Boolean,
        'buttonMode' => new OAS\Schema(type: 'string', enum: ['NOT_SET', 'LOCKED', 'LOCKED_TEMPORARY_UNLOCK_ALLOWED', 'UNKNOWN']),
        'weeklyScheduleEnabled' => OAS\Type::Boolean,
        'temporaryUnlockActive' => OAS\Type::Boolean,
    ],
)]
class ActionTriggerChannelStateGetter implements SingleChannelStateGetter {
    use SuplaServerAware;

    public function getState(IODeviceChannel $channel): array {
        if (!ChannelFlags::BUTTON_MODE_SUPPORTED()->isSupported($channel->getFlags())) {
            return [];
        }
        try {
            $value = $this->suplaServer->getActionTriggerValue($channel);
        } catch (SuplaServerIsDownException $exception) {
            return [];
        }
        if ($value === null) {
            return [];
        }
        [$mode, $flags] = $value;
        return [
            'buttonMode' => match ($mode) {
                0 => 'NOT_SET',
                1 => 'LOCKED',
                6 => 'LOCKED_TEMPORARY_UNLOCK_ALLOWED',
                default => 'UNKNOWN',
            },
            'weeklyScheduleEnabled' => (bool) ($flags & 1),
            'temporaryUnlockActive' => (bool) ($flags & 2),
        ];
    }

    public function supportedFunctions(): array {
        return [ChannelFunction::ACTION_TRIGGER()];
    }
}
