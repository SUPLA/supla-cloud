<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction;
use App\Supla\SuplaServerAware;
use OpenApi\Spec as OAS;

#[OAS\Schema(component: 'ChannelStateOnOff', description: 'State of `THERMOSTAT`, `THERMOSTATHEATPOLHOMEPLUS`.', properties: ['connected' => OAS\Type::Boolean, 'on' => OAS\Type::Boolean])]
class OnOffChannelStateGetter implements SingleChannelStateGetter {
    use SuplaServerAware;

    public function getState(IODeviceChannel $channel): array {
        $value = $this->suplaServer->getCharValue($channel);
        return ['on' => $value == '1'];
    }

    public function supportedFunctions(): array {
        return [
            ChannelFunction::THERMOSTAT(),
            ChannelFunction::THERMOSTATHEATPOLHOMEPLUS(),
            ChannelFunction::PUMPSWITCH(),
            ChannelFunction::HEATORCOLDSOURCESWITCH(),
        ];
    }
}
