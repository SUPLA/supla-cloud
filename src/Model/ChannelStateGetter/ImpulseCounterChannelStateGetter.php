<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction;
use App\Supla\SuplaServerAware;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelStateImpulseCounter',
    description: 'State of `IC_ELECTRICITYMETER`, `IC_GASMETER`, `IC_WATERMETER`, `IC_HEATMETER`.',
    properties: [
        'connected' => OAS\Type::Boolean,
        'totalCost' => OAS\Type::Number,
        'impulsesPerUnit' => OAS\Type::Integer,
        'counter' => OAS\Type::Integer,
        'calculatedValue' => OAS\Type::Number,
        'currency' => OAS\Type::String,
        'unit' => OAS\Type::String
    ]
)]
class ImpulseCounterChannelStateGetter implements SingleChannelStateGetter {
    use SuplaServerAware;

    public function getState(IODeviceChannel $channel): array {
        return $this->suplaServer->getImpulseCounterValue($channel);
    }

    public function supportedFunctions(): array {
        return [
            ChannelFunction::IC_ELECTRICITYMETER(),
            ChannelFunction::IC_GASMETER(),
            ChannelFunction::IC_WATERMETER(),
            ChannelFunction::IC_HEATMETER(),
        ];
    }
}
