<?php

namespace App\Model\ChannelStateGetter;

use App\Enums\ElectricityMeterSupportBits;
use App\Utils\ElectricityMeterValueConverter;
use App\Utils\NumberUtils;
use App\Utils\StringUtils;
use Assert\Assertion;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelStateElectricityMeterPhase',
    properties: [
        'number' => OAS\Type::Integer,
        'frequency' => OAS\Type::Number,
        'voltage' => OAS\Type::Number,
        'current' => OAS\Type::Number,
        'powerActive' => OAS\Type::Number,
        'powerReactive' => OAS\Type::Number,
        'powerApparent' => OAS\Type::Number,
        'powerFactor' => OAS\Type::Number,
        'phaseAngle' => OAS\Type::Number,
        'totalForwardActiveEnergy' => OAS\Type::Number,
        'totalReverseActiveEnergy' => OAS\Type::Number,
        'totalForwardReactiveEnergy' => OAS\Type::Number,
        'totalReverseReactiveEnergy' => OAS\Type::Number
    ]
)]
#[OAS\Schema(
    component: 'ChannelStateElectricityMeter',
    description: 'State of `ELECTRICITYMETER`',
    properties: [
        'connected' => OAS\Type::Boolean,
        'support' => new OAS\Schema(
            type: 'integer',
            description: 'A bitmask indicating which measurements are supported by the electricity meter. '
                    . 'See https://github.com/SUPLA/supla-cloud/blob/master/src/Enums/ElectricityMeterSupportBits.php for more info. '
                    . 'All not supported measurements will not be present in the response.'
        ),
        'totalCost' => OAS\Type::Number,
        'pricePerUnit' => OAS\Type::Number,
        'currency' => OAS\Type::String,
        'phases' => new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelStateElectricityMeterPhase'))
    ]
)]
class ElectricityMeterChannelState {
    private $state = [];

    /**
     * Multipliers of the values returned by the SUPLA-Server.
     * The order of these elements IS important, because it represents the order in which the values are returned from the SUPLA-Server.
     * @var array
     */
    private static $SUPLA_SERVER_VALUES_MULTIPLIERS = [
        'voltage' => 100,
        'current' => 1000,
        'powerActive' => ElectricityMeterValueConverter::RAW_POWER_PRECISION,
        'powerReactive' => ElectricityMeterValueConverter::RAW_POWER_PRECISION,
        'powerApparent' => ElectricityMeterValueConverter::RAW_POWER_PRECISION,
        'powerFactor' => 1000,
        'phaseAngle' => 10,
        'totalForwardActiveEnergy' => ElectricityMeterValueConverter::RAW_ENERGY_PRECISION,
        'totalReverseActiveEnergy' => ElectricityMeterValueConverter::RAW_ENERGY_PRECISION,
        'totalForwardReactiveEnergy' => ElectricityMeterValueConverter::RAW_ENERGY_PRECISION,
        'totalReverseReactiveEnergy' => ElectricityMeterValueConverter::RAW_ENERGY_PRECISION,
    ];

    public function __construct(array $valuesFromSuplaServer) {
        $this->state['support'] = intval(array_shift($valuesFromSuplaServer));
        $frequency = NumberUtils::maximumDecimalPrecision(array_shift($valuesFromSuplaServer) * 0.01, 2);
        $this->state['currency'] = array_pop($valuesFromSuplaServer);
        $this->state['pricePerUnit'] = NumberUtils::maximumDecimalPrecision(array_pop($valuesFromSuplaServer) * 0.0001, 4);
        $this->state['totalCost'] = NumberUtils::maximumDecimalPrecision(array_pop($valuesFromSuplaServer) * 0.01, 2);
        Assertion::eq(0, count($valuesFromSuplaServer) % count(self::$SUPLA_SERVER_VALUES_MULTIPLIERS), 'Invalid EM state.');
        $numberOfPhases = count($valuesFromSuplaServer) / count(self::$SUPLA_SERVER_VALUES_MULTIPLIERS);
        $measurementIndex = 0;
        $this->state['phases'] = [];
        for ($phase = 0; $phase < $numberOfPhases; $phase++) {
            $this->state['phases'][$phase] = ['number' => ($phase + 1)];
            if ($this->isSupported('frequency')) {
                $this->state['phases'][$phase]['frequency'] = $frequency;
            }
        }
        foreach (array_keys(self::$SUPLA_SERVER_VALUES_MULTIPLIERS) as $name) {
            if ($this->isSupported($name)) {
                $multiplier = $this->getMultiplier($name);
                for ($phase = 0; $phase < $numberOfPhases; $phase++) {
                    $value = ($valuesFromSuplaServer[$measurementIndex + $phase] ?? 0) / $multiplier;
                    $this->state['phases'][$phase][$name] =
                        NumberUtils::maximumDecimalPrecision($value, round(log10($multiplier)));
                }
            }
            $measurementIndex += $numberOfPhases;
        }
    }

    private function isSupported(string $name): bool {
        if ($name === 'current') {
            return $this->state['support'] & ElectricityMeterSupportBits::CURRENT
                || $this->state['support'] & ElectricityMeterSupportBits::CURRENT_OVER65A;
        }
        if ($name === 'powerActive') {
            return $this->state['support'] & ElectricityMeterSupportBits::POWER_ACTIVE
                || $this->state['support'] & ElectricityMeterSupportBits::POWER_ACTIVE_KW;
        }
        if ($name === 'powerReactive') {
            return $this->state['support'] & ElectricityMeterSupportBits::POWER_REACTIVE
                || $this->state['support'] & ElectricityMeterSupportBits::POWER_REACTIVE_KVAR;
        }
        if ($name === 'powerApparent') {
            return $this->state['support'] & ElectricityMeterSupportBits::POWER_APPARENT
                || $this->state['support'] & ElectricityMeterSupportBits::POWER_APPARENT_KVA;
        }
        $bitName = StringUtils::camelCaseToSnakeCase($name);
        return $this->state['support'] & ElectricityMeterSupportBits::$bitName()->getValue();
    }

    public function toArray(): array {
        return $this->state;
    }

    private function getMultiplier(string $name): int {
        return self::$SUPLA_SERVER_VALUES_MULTIPLIERS[$name];
    }
}
