<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction as CF;
use App\Enums\ChannelType;

final class HvacReferenceCompatibility {
    public const ROLES = [
        'mainThermometerChannelId', 'auxThermometerChannelId', 'binarySensorChannelId',
        'masterThermostatChannelId', 'pumpSwitchChannelId', 'heatOrColdSourceSwitchChannelId',
    ];

    public static function compatible(IODeviceChannel $channel, string $role, ?CF $function = null): bool {
        $type = $channel->getType()->getId();
        $functionId = ($function ?? $channel->getFunction())->getId();
        switch ($role) {
            case 'mainThermometerChannelId':
            case 'auxThermometerChannelId':
                return in_array($type, [ChannelType::THERMOMETER, ChannelType::HUMIDITYANDTEMPSENSOR], true)
                    && in_array($functionId, [CF::THERMOMETER, CF::HUMIDITYANDTEMPERATURE], true);
            case 'masterThermostatChannelId':
                return $type === ChannelType::HVAC && in_array($functionId, [
                    CF::HVAC_THERMOSTAT, CF::HVAC_THERMOSTAT_HEAT_COOL, CF::HVAC_THERMOSTAT_DIFFERENTIAL, CF::HVAC_DOMESTIC_HOT_WATER,
                ], true);
            case 'pumpSwitchChannelId':
            case 'heatOrColdSourceSwitchChannelId':
                return $type === ChannelType::RELAY
                    && $functionId === ($role === 'pumpSwitchChannelId' ? CF::PUMPSWITCH : CF::HEATORCOLDSOURCESWITCH);
            case 'binarySensorChannelId':
                $functions = array_map(fn(CF $fn) => $fn->getId(), ChannelType::functions()[ChannelType::SENSORNO]);
                return $type === ChannelType::SENSORNO && in_array($functionId, $functions, true);
        }
        return false;
    }
}
