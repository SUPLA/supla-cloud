<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction;
use App\Supla\SuplaServerAware;
use OpenApi\Spec as OAS;

#[OAS\Schema(component: 'ChannelStateSensor', description: 'State of sensors, e.g. `OPENINGSENSOR_DOOR`, `MAILSENSOR`, `NOLIQUIDSENSOR`.', properties: ['connected' => OAS\Type::Boolean, 'hi' => OAS\Type::Boolean])]
class HiLowChannelStateGetter implements SingleChannelStateGetter {
    use SuplaServerAware;

    public function getState(IODeviceChannel $channel): array {
        $value = $this->suplaServer->getCharValue($channel);
        return ['hi' => $value == '1'];
    }

    public function supportedFunctions(): array {
        return [
            ChannelFunction::OPENINGSENSOR_ROLLERSHUTTER(),
            ChannelFunction::OPENINGSENSOR_ROOFWINDOW(),
            ChannelFunction::OPENINGSENSOR_DOOR(),
            ChannelFunction::OPENINGSENSOR_GARAGEDOOR(),
            ChannelFunction::OPENINGSENSOR_GATEWAY(),
            ChannelFunction::OPENINGSENSOR_GATE(),
            ChannelFunction::OPENINGSENSOR_WINDOW(),
            ChannelFunction::MAILSENSOR(),
            ChannelFunction::HOTELCARDSENSOR(),
            ChannelFunction::ALARM_ARMAMENT_SENSOR(),
            ChannelFunction::NOLIQUIDSENSOR(),
            ChannelFunction::CONTAINER_LEVEL_SENSOR(),
            ChannelFunction::FLOOD_SENSOR(),
            ChannelFunction::MOTION_SENSOR(),
            ChannelFunction::BINARY_SENSOR(),
            ChannelFunction::SMOKE_SENSOR(),
            ChannelFunction::CARBON_MONOXIDE_SENSOR(),
            ChannelFunction::GAS_SENSOR(),
        ];
    }
}
