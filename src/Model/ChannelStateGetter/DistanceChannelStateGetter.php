<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction;
use App\Supla\SuplaServerAware;
use OpenApi\Spec as OAS;

#[OAS\Schema(component: 'ChannelStateDepth', description: 'State of `DEPTHSENSOR`', properties: ['connected' => OAS\Type::Boolean, 'depth' => new OAS\Schema(type: 'integer', minimum: 0)])]
#[OAS\Schema(component: 'ChannelStateDistance', description: 'State of `DISTANCESENSOR`', properties: ['connected' => OAS\Type::Boolean, 'distance' => new OAS\Schema(type: 'integer', minimum: 0)])]
class DistanceChannelStateGetter implements SingleChannelStateGetter {
    use SuplaServerAware;

    public function getState(IODeviceChannel $channel): array {
        $value = $this->suplaServer->getDoubleValue($channel);
        if ($value !== false) {
            $key = $channel->getFunction() == ChannelFunction::DISTANCESENSOR() ? 'distance' : 'depth';
            return [$key => $value === -1 ? null : $value];
        } else {
            return [];
        }
    }

    public function supportedFunctions(): array {
        return [
            ChannelFunction::DISTANCESENSOR(),
            ChannelFunction::DEPTHSENSOR(),
        ];
    }
}
