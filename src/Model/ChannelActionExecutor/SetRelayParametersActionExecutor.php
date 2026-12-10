<?php
namespace App\Model\ChannelActionExecutor;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction;
use App\Enums\ChannelFunctionAction;
use Assert\Assertion;

class SetRelayParametersActionExecutor extends SetModeParametersActionExecutor {
    public function getSupportedFunctions(): array {
        return array_map(fn ($id) => new ChannelFunction($id), AtAndRelayModeActionSupport::RELAY_FUNCTIONS);
    }

    public function getSupportedAction(): ChannelFunctionAction {
        return ChannelFunctionAction::SET_RELAY_PARAMETERS();
    }

    protected function modes(): array {
        return AtAndRelayModeActionSupport::RELAY_MODES;
    }

    protected function command(): string {
        return 'ACTION-SET-RELAY-PARAMETERS';
    }

    protected function validateCapability(IODeviceChannel $channel, string $mode): void {
        Assertion::true((bool)($channel->getFlags() & AtAndRelayModeActionSupport::relayFlag($mode)), 'Relay mode is unsupported.');
    }
}
