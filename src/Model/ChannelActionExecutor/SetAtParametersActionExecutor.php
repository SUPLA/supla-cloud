<?php
namespace App\Model\ChannelActionExecutor;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFlags;
use App\Enums\ChannelFunction;
use App\Enums\ChannelFunctionAction;
use Assert\Assertion;

class SetAtParametersActionExecutor extends SetModeParametersActionExecutor {
    public function getSupportedFunctions(): array {
        return [ChannelFunction::ACTION_TRIGGER()];
    }

    public function getSupportedAction(): ChannelFunctionAction {
        return ChannelFunctionAction::SET_AT_PARAMETERS();
    }

    protected function modes(): array {
        return AtAndRelayModeActionSupport::AT_MODES;
    }

    protected function command(): string {
        return 'ACTION-SET-AT-PARAMETERS';
    }

    protected function validateCapability(IODeviceChannel $channel, string $mode): void {
        Assertion::true(ChannelFlags::BUTTON_MODE_SUPPORTED()->isSupported($channel->getFlags()), 'Button mode is unsupported.');
        if (in_array($mode, ['LOCKED_TEMPORARY_UNLOCK_ALLOWED', 'CMD_TEMPORARY_UNLOCK'], true)) {
            Assertion::true(
                ChannelFlags::BUTTON_TEMPORARY_UNLOCK_SUPPORTED()->isSupported($channel->getFlags()),
                'Temporary unlock is unsupported.'
            );
        }
    }
}
