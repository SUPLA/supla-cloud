<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction;
use App\Enums\HvacIpcActionMode;
use App\Enums\HvacIpcValueFlags;
use App\Supla\SuplaServerAware;
use App\Supla\SuplaServerIsDownException;
use App\Utils\NumberUtils;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelStateHvac',
    description: 'State of `HVAC` thermostat channels.',
    properties: [
        'connected' => OAS\Type::Boolean,
        'heating' => OAS\Type::Boolean,
        'cooling' => OAS\Type::Boolean,
        'manual' => OAS\Type::Boolean,
        'countdownTimer' => OAS\Type::Boolean,
        'thermometerError' => OAS\Type::Boolean,
        'clockError' => OAS\Type::Boolean,
        'forcedOffBySensor' => OAS\Type::Boolean,
        'weeklyScheduleTemporalOverride' => OAS\Type::Boolean,
        'batteryCoverOpen' => OAS\Type::Boolean,
        'calibrationError' => OAS\Type::Boolean,
        'mode' => OAS\Type::String,
        'temperatureHeat' => OAS\Type::Number,
        'temperatureCool' => OAS\Type::Number,
        'temperatureMain' => OAS\Type::Number,
        'humidityMain' => OAS\Type::Number
    ]
)]
class HvacChannelStateGetter implements SingleChannelStateGetter {
    use SuplaServerAware;

    public function getState(IODeviceChannel $channel): array {
        // VALUE:%isOn,%mode,%setpointTemperatureHeat,%setpointTemperatureCool,%flags,%tempMain,%humidityMain\n
        $value = $this->suplaServer->getRawValue('HVAC', $channel);
        $value = rtrim($value);
        $values = explode(',', substr($value, strlen('VALUE:')));
        if (count($values) !== 7) {
            throw new SuplaServerIsDownException('Invalid HVAC channel state: ' . $value);
        }
        [$isOn, $modeId, $tempHeat, $tempCool, $flags, $tempMain, $humidityMain] = $values;
        return [
            'heating' => HvacIpcValueFlags::HEATING()->isOn($flags),
            'cooling' => HvacIpcValueFlags::COOLING()->isOn($flags),
            'partially' => $isOn >= 3 ? $isOn - 2 : 0,
            'manual' => !HvacIpcValueFlags::WEEKLY_SCHEDULE()->isOn($flags),
            'countdownTimer' => HvacIpcValueFlags::COUNTDOWN_TIMER()->isOn($flags),
            'thermometerError' => HvacIpcValueFlags::THERMOMETER_ERROR()->isOn($flags),
            'clockError' => HvacIpcValueFlags::CLOCK_ERROR()->isOn($flags),
            'forcedOffBySensor' => HvacIpcValueFlags::FORCED_OFF_BY_SENSOR()->isOn($flags),
            'weeklyScheduleTemporalOverride' => HvacIpcValueFlags::WEEKLY_SCHEDULE_TEMPORAL_OVERRIDE()->isOn($flags),
            'batteryCoverOpen' => HvacIpcValueFlags::BATTERY_COVER_OPEN()->isOn($flags),
            'calibrationError' => HvacIpcValueFlags::CALIBRATION_ERROR()->isOn($flags),
            'mode' => (new HvacIpcActionMode(intval($modeId)))->getKey(),
            'temperatureHeat' => HvacIpcValueFlags::TEMPERATURE_HEAT_SET()->isOn($flags)
                ? NumberUtils::maximumDecimalPrecision($tempHeat / 100)
                : null,
            'temperatureCool' => HvacIpcValueFlags::TEMPERATURE_COOL_SET()->isOn($flags)
                ? NumberUtils::maximumDecimalPrecision($tempCool / 100)
                : null,
            'temperatureMain' => $tempMain > -27300
                ? NumberUtils::maximumDecimalPrecision($tempMain / 100)
                : null,
            'humidityMain' => $humidityMain > -1
                ? NumberUtils::maximumDecimalPrecision($humidityMain / 100)
                : null,
        ];
    }

    public function supportedFunctions(): array {
        return [
            ChannelFunction::HVAC_THERMOSTAT_HEAT_COOL(),
            ChannelFunction::HVAC_THERMOSTAT(),
            ChannelFunction::HVAC_THERMOSTAT_DIFFERENTIAL(),
            ChannelFunction::HVAC_DOMESTIC_HOT_WATER(),
            ChannelFunction::THERMOSTATHEATPOLHOMEPLUS(),
        ];
    }
}
