<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction;
use App\Supla\SuplaServerAware;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelStateTemperature',
    description: 'State of `THERMOMETER`.',
    properties: ['connected' => OAS\Type::Boolean, 'temperature' => new OAS\Schema(type: 'number', description: 'value provided by the sensor, including possibly configured delta adjustment')]
)]
#[OAS\Schema(
    component: 'ChannelStateHumidityAndTemperature',
    description: 'State of `HUMIDITYANDTEMPERATURE`.',
    properties: [
        'connected' => OAS\Type::Boolean,
        'temperature' => new OAS\Schema(type: 'number', description: 'value provided by the sensor, including possibly configured delta adjustment'),
        'humidity' => new OAS\Schema(type: 'number', minimum: 0, maximum: 100, description: 'value provided by the sensor, including possibly configured delta adjustment')
    ]
)]
class TemperatureChannelStateGetter implements SingleChannelStateGetter {
    use SuplaServerAware;

    public function getState(IODeviceChannel $channel): array {
        $value = $this->suplaServer->getTemperatureValue($channel);
        if ($value !== false) {
            return ['temperature' => $value];
        } else {
            return [];
        }
    }

    public function supportedFunctions(): array {
        return [
            ChannelFunction::THERMOMETER(),
            ChannelFunction::HUMIDITYANDTEMPERATURE(),
        ];
    }
}
