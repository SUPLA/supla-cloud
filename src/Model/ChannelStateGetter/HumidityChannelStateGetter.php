<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction;
use App\Supla\SuplaServerAware;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelStateHumidity',
    description: 'State of `HUMIDITY`.',
    properties: ['connected' => OAS\Type::Boolean, 'humidity' => new OAS\Schema(type: 'number', minimum: 0, maximum: 100, description: 'value provided by the sensor, including possibly configured delta adjustment')]
)]
class HumidityChannelStateGetter implements SingleChannelStateGetter {
    use SuplaServerAware;

    public function getState(IODeviceChannel $channel): array {
        $value = $this->suplaServer->getHumidityValue($channel);
        if ($value !== false) {
            return ['humidity' => $value];
        } else {
            return [];
        }
    }

    public function supportedFunctions(): array {
        return [
            ChannelFunction::HUMIDITY(),
            ChannelFunction::HUMIDITYANDTEMPERATURE(),
        ];
    }
}
