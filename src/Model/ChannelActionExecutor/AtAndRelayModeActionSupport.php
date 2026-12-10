<?php
namespace App\Model\ChannelActionExecutor;

use App\Enums\ChannelFlags;
use App\Enums\ChannelFunction;

final class AtAndRelayModeActionSupport {
    public const RELAY_FUNCTIONS = [
        ChannelFunction::LIGHTSWITCH,
        ChannelFunction::POWERSWITCH,
        ChannelFunction::STAIRCASETIMER,
        ChannelFunction::CONTROLLINGTHEGATE,
        ChannelFunction::CONTROLLINGTHEDOORLOCK,
        ChannelFunction::CONTROLLINGTHEGARAGEDOOR,
        ChannelFunction::CONTROLLINGTHEGATEWAYLOCK,
    ];

    public const AT_MODES = [
        'NOT_SET' => 0,
        'LOCKED' => 1,
        'LOCKED_TEMPORARY_UNLOCK_ALLOWED' => 6,
        'CMD_TEMPORARY_UNLOCK' => 7,
    ];

    public const RELAY_MODES = [
        'NOT_SET' => 0,
        'START_ON' => 1,
        'START_OFF' => 2,
        'FORCED_ON' => 3,
        'FORCED_OFF' => 4,
        'AUTOMATIC' => 5,
    ];

    public static function relayFlags(): int {
        return ChannelFlags::RELAY_MODE_NOT_SET_SUPPORTED | ChannelFlags::RELAY_MODE_START_SUPPORTED
            | ChannelFlags::RELAY_MODE_FORCED_SUPPORTED | ChannelFlags::RELAY_MODE_AUTOMATIC_SUPPORTED;
    }

    public static function relayFlag(string $mode): int {
        return [
            'NOT_SET' => ChannelFlags::RELAY_MODE_NOT_SET_SUPPORTED,
            'START_ON' => ChannelFlags::RELAY_MODE_START_SUPPORTED,
            'START_OFF' => ChannelFlags::RELAY_MODE_START_SUPPORTED,
            'FORCED_ON' => ChannelFlags::RELAY_MODE_FORCED_SUPPORTED,
            'FORCED_OFF' => ChannelFlags::RELAY_MODE_FORCED_SUPPORTED,
            'AUTOMATIC' => ChannelFlags::RELAY_MODE_AUTOMATIC_SUPPORTED,
        ][$mode];
    }
}
