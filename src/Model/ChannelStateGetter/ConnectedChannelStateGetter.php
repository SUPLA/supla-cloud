<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction;
use App\Supla\SuplaServerAware;
use OpenApi\Spec as OAS;

#[OAS\Schema(component: 'ChannelStateConnected', properties: ['connected' => OAS\Type::Boolean, 'connectedCode' => OAS\Type::String])]
class ConnectedChannelStateGetter implements SingleChannelStateGetter {
    use SuplaServerAware;

    public function getState(IODeviceChannel $channel): array {
        $status = $this->suplaServer->getChannelConnectionStatus($channel);
        return [
            'connected' => $status->isConnected(),
            'connectedCode' => $status->getKey(),
        ];
    }

    public function supportedFunctions(): array {
        return ChannelFunction::values();
    }

    public static function getDefaultPriority(): int {
        return 1000;
    }
}
