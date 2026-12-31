<?php

namespace App\Model;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction;
use Assert\Assert;
use Assert\Assertion;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ReactionTrigger',
    description: 'Reaction trigger.',
    oneOf: [
        new OAS\Schema(ref: '#/components/schemas/ReactionTriggerLt'),
        new OAS\Schema(ref: '#/components/schemas/ReactionTriggerLe'),
        new OAS\Schema(ref: '#/components/schemas/ReactionTriggerGt'),
        new OAS\Schema(ref: '#/components/schemas/ReactionTriggerGe'),
        new OAS\Schema(ref: '#/components/schemas/ReactionTriggerEq'),
        new OAS\Schema(ref: '#/components/schemas/ReactionTriggerNe'),
        new OAS\Schema(ref: '#/components/schemas/ReactionTriggerChange')
    ]
)]
#[OAS\Schema(
    component: 'ReactionTriggerFieldNames',
    type: 'string',
    example: 'temperature',
    enum: [
        'temperature',
        'humidity',
        'brightness',
        'color_brightness',
        'color',
        'voltage_avg',
        'voltage1',
        'voltage2',
        'voltage3',
        'current_sum',
        'current1',
        'current2',
        'current3',
        'power_active_sum',
        'power_active1',
        'power_active2',
        'power_active3',
        'power_reactive_sum',
        'power_reactive1',
        'power_reactive2',
        'power_reactive3',
        'power_apparent_sum',
        'power_apparent1',
        'power_apparent2',
        'power_apparent3',
        'fae1',
        'fae2',
        'fae3',
        'fae_sum',
        'fae_balanced',
        'rae1',
        'rae2',
        'rae3',
        'rae_sum',
        'rae_balanced',
        'manually_closed',
        'flooding',
        'counter',
        'calculated_value'
    ]
)]
#[OAS\Components]
class ValueBasedTriggerValidator {
    private const GENERAL_PURPOSE_TEXT_MAX_BYTES = 250;

    private const FIELD_NAMES = [
        'temperature' => [ChannelFunction::THERMOMETER, ChannelFunction::HUMIDITYANDTEMPERATURE],
        'humidity' => [ChannelFunction::HUMIDITY, ChannelFunction::HUMIDITYANDTEMPERATURE],
        'brightness' => [ChannelFunction::DIMMER, ChannelFunction::DIMMERANDRGBLIGHTING],
        'color_brightness' => [ChannelFunction::RGBLIGHTING, ChannelFunction::DIMMERANDRGBLIGHTING],
        'color' => [ChannelFunction::RGBLIGHTING, ChannelFunction::DIMMERANDRGBLIGHTING],
        'white_temperature' => [ChannelFunction::DIMMER_CCT_AND_RGB, ChannelFunction::DIMMER_CCT],
        'voltage_avg' => [ChannelFunction::ELECTRICITYMETER],
        'voltage1' => [ChannelFunction::ELECTRICITYMETER],
        'voltage2' => [ChannelFunction::ELECTRICITYMETER],
        'voltage3' => [ChannelFunction::ELECTRICITYMETER],
        'current_sum' => [ChannelFunction::ELECTRICITYMETER],
        'current1' => [ChannelFunction::ELECTRICITYMETER],
        'current2' => [ChannelFunction::ELECTRICITYMETER],
        'current3' => [ChannelFunction::ELECTRICITYMETER],
        'power_active_sum' => [ChannelFunction::ELECTRICITYMETER],
        'power_active1' => [ChannelFunction::ELECTRICITYMETER],
        'power_active2' => [ChannelFunction::ELECTRICITYMETER],
        'power_active3' => [ChannelFunction::ELECTRICITYMETER],
        'power_reactive_sum' => [ChannelFunction::ELECTRICITYMETER],
        'power_reactive1' => [ChannelFunction::ELECTRICITYMETER],
        'power_reactive2' => [ChannelFunction::ELECTRICITYMETER],
        'power_reactive3' => [ChannelFunction::ELECTRICITYMETER],
        'power_apparent_sum' => [ChannelFunction::ELECTRICITYMETER],
        'power_apparent1' => [ChannelFunction::ELECTRICITYMETER],
        'power_apparent2' => [ChannelFunction::ELECTRICITYMETER],
        'power_apparent3' => [ChannelFunction::ELECTRICITYMETER],
        'fae1' => [ChannelFunction::ELECTRICITYMETER],
        'fae2' => [ChannelFunction::ELECTRICITYMETER],
        'fae3' => [ChannelFunction::ELECTRICITYMETER],
        'fae_sum' => [ChannelFunction::ELECTRICITYMETER],
        'fae_balanced' => [ChannelFunction::ELECTRICITYMETER],
        'rae1' => [ChannelFunction::ELECTRICITYMETER],
        'rae2' => [ChannelFunction::ELECTRICITYMETER],
        'rae3' => [ChannelFunction::ELECTRICITYMETER],
        'rae_sum' => [ChannelFunction::ELECTRICITYMETER],
        'rae_balanced' => [ChannelFunction::ELECTRICITYMETER],
        'manually_closed' => [ChannelFunction::VALVEOPENCLOSE],
        'flooding' => [ChannelFunction::VALVEOPENCLOSE],
        'is_on' => [
            ChannelFunction::HVAC_THERMOSTAT_DIFFERENTIAL,
            ChannelFunction::HVAC_DOMESTIC_HOT_WATER,
            ChannelFunction::THERMOSTATHEATPOLHOMEPLUS,
        ],
        'heating' => [ChannelFunction::HVAC_THERMOSTAT, ChannelFunction::HVAC_THERMOSTAT_HEAT_COOL],
        'cooling' => [ChannelFunction::HVAC_THERMOSTAT, ChannelFunction::HVAC_THERMOSTAT_HEAT_COOL],
        'heating_or_cooling' => [ChannelFunction::HVAC_THERMOSTAT, ChannelFunction::HVAC_THERMOSTAT_HEAT_COOL],
        'clock_error' => [
            ChannelFunction::HVAC_THERMOSTAT,
            ChannelFunction::HVAC_THERMOSTAT_HEAT_COOL,
            ChannelFunction::HVAC_THERMOSTAT_DIFFERENTIAL,
            ChannelFunction::HVAC_DOMESTIC_HOT_WATER,
            ChannelFunction::THERMOSTATHEATPOLHOMEPLUS,
        ],
        'thermometer_error' => [
            ChannelFunction::HVAC_THERMOSTAT,
            ChannelFunction::HVAC_THERMOSTAT_HEAT_COOL,
            ChannelFunction::HVAC_THERMOSTAT_DIFFERENTIAL,
            ChannelFunction::HVAC_DOMESTIC_HOT_WATER,
            ChannelFunction::THERMOSTATHEATPOLHOMEPLUS,
        ],
        'is_battery_cover_open' => [],
        'battery_powered' => [],
        'battery_level' => [],
        'counter' => [
            ChannelFunction::IC_HEATMETER,
            ChannelFunction::IC_WATERMETER,
            ChannelFunction::IC_GASMETER,
            ChannelFunction::IC_ELECTRICITYMETER,
        ],
        'calculated_value' => [
            ChannelFunction::IC_HEATMETER,
            ChannelFunction::IC_WATERMETER,
            ChannelFunction::IC_GASMETER,
            ChannelFunction::IC_ELECTRICITYMETER,
        ],
        'calibration_failed' => [
            ChannelFunction::CONTROLLINGTHEROLLERSHUTTER,
            ChannelFunction::CONTROLLINGTHEROOFWINDOW,
            ChannelFunction::CONTROLLINGTHEFACADEBLIND,
            ChannelFunction::TERRACE_AWNING,
            ChannelFunction::PROJECTOR_SCREEN,
            ChannelFunction::CURTAIN,
            ChannelFunction::ROLLER_GARAGE_DOOR,
            ChannelFunction::VERTICAL_BLIND,
        ],
        'calibration_in_progress' => [
            ChannelFunction::CONTROLLINGTHEROLLERSHUTTER,
            ChannelFunction::CONTROLLINGTHEROOFWINDOW,
            ChannelFunction::CONTROLLINGTHEFACADEBLIND,
            ChannelFunction::TERRACE_AWNING,
            ChannelFunction::PROJECTOR_SCREEN,
            ChannelFunction::CURTAIN,
            ChannelFunction::ROLLER_GARAGE_DOOR,
            ChannelFunction::VERTICAL_BLIND,
        ],
        'calibration_lost' => [
            ChannelFunction::CONTROLLINGTHEROLLERSHUTTER,
            ChannelFunction::CONTROLLINGTHEROOFWINDOW,
            ChannelFunction::CONTROLLINGTHEFACADEBLIND,
            ChannelFunction::TERRACE_AWNING,
            ChannelFunction::PROJECTOR_SCREEN,
            ChannelFunction::CURTAIN,
            ChannelFunction::ROLLER_GARAGE_DOOR,
            ChannelFunction::VERTICAL_BLIND,
        ],
        'motor_problem' => [
            ChannelFunction::CONTROLLINGTHEROLLERSHUTTER,
            ChannelFunction::CONTROLLINGTHEROOFWINDOW,
            ChannelFunction::CONTROLLINGTHEFACADEBLIND,
            ChannelFunction::TERRACE_AWNING,
            ChannelFunction::PROJECTOR_SCREEN,
            ChannelFunction::CURTAIN,
            ChannelFunction::ROLLER_GARAGE_DOOR,
            ChannelFunction::VERTICAL_BLIND,
            ChannelFunction::VALVEOPENCLOSE,
        ],
        'invalid_value' => [
            ChannelFunction::CONTAINER,
            ChannelFunction::SEPTIC_TANK,
            ChannelFunction::WATER_TANK,
        ],
        'alarm' => [
            ChannelFunction::CONTAINER,
            ChannelFunction::SEPTIC_TANK,
            ChannelFunction::WATER_TANK,
        ],
        'warning' => [
            ChannelFunction::CONTAINER,
            ChannelFunction::SEPTIC_TANK,
            ChannelFunction::WATER_TANK,
        ],
        'invalid_sensor_state' => [
            ChannelFunction::CONTAINER,
            ChannelFunction::SEPTIC_TANK,
            ChannelFunction::WATER_TANK,
        ],
        'sound_alarm_on' => [
            ChannelFunction::CONTAINER,
            ChannelFunction::SEPTIC_TANK,
            ChannelFunction::WATER_TANK,
        ],
    ];

    private const REQUIRES_FIELD_NAME = [
        ChannelFunction::THERMOMETER,
        ChannelFunction::HUMIDITY,
        ChannelFunction::HUMIDITYANDTEMPERATURE,
        ChannelFunction::DIMMER,
        ChannelFunction::DIMMER_CCT,
        ChannelFunction::DIMMER_CCT_AND_RGB,
        ChannelFunction::DIMMERANDRGBLIGHTING,
        ChannelFunction::ELECTRICITYMETER,
        ChannelFunction::IC_ELECTRICITYMETER,
        ChannelFunction::IC_GASMETER,
        ChannelFunction::IC_HEATMETER,
        ChannelFunction::IC_WATERMETER,
        ChannelFunction::HVAC_THERMOSTAT,
        ChannelFunction::HVAC_DOMESTIC_HOT_WATER,
        ChannelFunction::HVAC_DRYER,
        ChannelFunction::HVAC_FAN,
        ChannelFunction::THERMOSTAT,
        ChannelFunction::THERMOSTATHEATPOLHOMEPLUS,
    ];

    private const THRESHOLD_SUPPORT = [
        ChannelFunction::THERMOMETER,
        ChannelFunction::HUMIDITYANDTEMPERATURE,
        ChannelFunction::HUMIDITY,
        ChannelFunction::DEPTHSENSOR,
        ChannelFunction::DISTANCESENSOR,
        ChannelFunction::ELECTRICITYMETER,
        ChannelFunction::CONTROLLINGTHEROOFWINDOW,
        ChannelFunction::CONTROLLINGTHEROLLERSHUTTER,
        ChannelFunction::CONTROLLINGTHEFACADEBLIND,
        ChannelFunction::TERRACE_AWNING,
        ChannelFunction::PROJECTOR_SCREEN,
        ChannelFunction::CURTAIN,
        ChannelFunction::ROLLER_GARAGE_DOOR,
        ChannelFunction::VERTICAL_BLIND,
        ChannelFunction::WINDSENSOR,
        ChannelFunction::WEIGHTSENSOR,
        ChannelFunction::RAINSENSOR,
        ChannelFunction::PRESSURESENSOR,
        ChannelFunction::RGBLIGHTING,
        ChannelFunction::DIMMERANDRGBLIGHTING,
        ChannelFunction::DIMMER,
        ChannelFunction::IC_ELECTRICITYMETER,
        ChannelFunction::IC_GASMETER,
        ChannelFunction::IC_WATERMETER,
        ChannelFunction::IC_HEATMETER,
        ChannelFunction::GENERAL_PURPOSE_METER,
        ChannelFunction::GENERAL_PURPOSE_MEASUREMENT,
        ChannelFunction::HVAC_THERMOSTAT,
        ChannelFunction::HVAC_THERMOSTAT_HEAT_COOL,
        ChannelFunction::HVAC_THERMOSTAT_DIFFERENTIAL,
        ChannelFunction::HVAC_DOMESTIC_HOT_WATER,
        ChannelFunction::THERMOSTATHEATPOLHOMEPLUS,
        ChannelFunction::CONTAINER,
        ChannelFunction::SEPTIC_TANK,
        ChannelFunction::WATER_TANK,
    ];

    const BOOLEAN_FIELD_NAMES = [
        'calibration_failed',
        'calibration_in_progress',
        'calibration_lost',
        'motor_problem',
        'clock_error',
        'thermometer_error',
        'is_battery_cover_open',
        'battery_powered',
        'heating',
        'cooling',
        'heating_or_cooling',
        'is_on',
        'flooding',
        'manually_closed',
        'invalid_value',
        'alarm',
        'warning',
        'invalid_sensor_state',
        'sound_alarm_on',
        'connected',
    ];

    #[OAS\Schema(
        component: 'ReactionTriggerChange',
        description: 'Reaction trigger based any state (on every change).',
        properties: ['on_change' => new OAS\Schema(type: 'object', properties: ['name' => new OAS\Schema(ref: '#/components/schemas/ReactionTriggerFieldNames')])]
    )]
    public function validate(IODeviceChannel $channel, array $trigger): void {
        Assertion::count($trigger, 1, 'Invalid trigger. Only one on_change or on_change_to section can be defined.');
        if (isset($trigger['on_change'])) {
            Assertion::isArray($trigger['on_change'], 'on_change_to must be an object');
            if ($trigger['on_change']) {
                $extraKeys = array_diff_key($trigger['on_change'], array_flip(['name', 'duration_sec']));
                Assertion::noContent(array_keys($extraKeys), 'Unknown trigger keys: ' . implode(', ', array_keys($extraKeys)));
                Assertion::true(
                    isset($trigger['on_change']['name']) || isset($trigger['on_change']['duration_sec']),
                    'Only name and duration_sec can be defined inside on_change trigger.'
                );
            }
            $this->validateFieldName($channel, $trigger['on_change']);
            $this->validateDuration($trigger['on_change']);
        } elseif (isset($trigger['on_change_to'])) {
            Assertion::isArray($trigger['on_change_to'], 'on_change_to must be an object');
            $onChangeTo = $trigger['on_change_to'];
            $extraKeys = array_diff_key($onChangeTo, array_flip(['lt', 'le', 'gt', 'ge', 'eq', 'ne', 'name', 'resume', 'duration_sec']));
            Assertion::noContent(array_keys($extraKeys), 'Unknown trigger keys: ' . implode(', ', array_keys($extraKeys)));
            $this->validateFieldName($channel, $onChangeTo);
            $this->validateDuration($onChangeTo);
            if (array_intersect_key($onChangeTo, array_flip(['lt', 'le', 'gt', 'ge']))) {
                if (!isset($onChangeTo['name']) || !str_contains($onChangeTo['name'], 'battery')) {
                    Assertion::inArray($channel->getFunction()->getId(), self::THRESHOLD_SUPPORT, 'Threshold trigger unsupported for this function.');
                }
                $this->validateThresholdTrigger($onChangeTo);
            } elseif (array_intersect_key($onChangeTo, array_flip(['eq', 'ne']))) {
                $this->validateEqualityTrigger($channel, $onChangeTo);
            } else {
                throw new \InvalidArgumentException('Unrecognized trigger format.');
            }
        } else {
            throw new \InvalidArgumentException('Missing on_change_to and on_change definition.');
        }
    }

    private function validateFieldName(IODeviceChannel $channel, array $onChangeTo): void {
        if (isset($onChangeTo['name']) && str_contains($onChangeTo['name'], 'battery')) {
            return;
        }
        $possibleFieldNames = array_filter(self::FIELD_NAMES, function ($functionIds) use ($channel) {
            return in_array($channel->getFunction()->getId(), $functionIds);
        });
        $possibleFieldNames['connected'] = [];
        $possibleFieldNames = array_keys($possibleFieldNames);
        if (isset($onChangeTo['name'])) {
            Assertion::inArray($onChangeTo['name'], $possibleFieldNames, 'Unsupported field name %s. Supported: %s.');
        } elseif (in_array($channel->getFunction()->getId(), self::REQUIRES_FIELD_NAME)) {
            Assertion::inArray('default', $possibleFieldNames, 'Missing trigger field definition.' /* i18n */);
        }
    }

    #[OAS\Schema(
        component: 'ReactionTriggerLt',
        description: 'Reaction trigger based on numeric state (less than).',
        properties: [
            'on_change_to' => new OAS\Schema(
                type: 'object',
                required: ['lt'],
                properties: ['lt' => OAS\Type::Number, 'name' => new OAS\Schema(ref: '#/components/schemas/ReactionTriggerFieldNames'), 'resume' => new OAS\Schema(properties: ['ge' => OAS\Type::Number])]
            )
        ]
    )]
    #[OAS\Schema(
        component: 'ReactionTriggerLe',
        description: 'Reaction trigger based on numeric state (less than or equal).',
        properties: [
            'on_change_to' => new OAS\Schema(
                type: 'object',
                required: ['le'],
                properties: ['le' => OAS\Type::Number, 'name' => new OAS\Schema(ref: '#/components/schemas/ReactionTriggerFieldNames'), 'resume' => new OAS\Schema(properties: ['gt' => OAS\Type::Number])]
            )
        ]
    )]
    #[OAS\Schema(
        component: 'ReactionTriggerGt',
        description: 'Reaction trigger based on numeric state (greater than).',
        properties: [
            'on_change_to' => new OAS\Schema(
                type: 'object',
                required: ['gt'],
                properties: ['gt' => OAS\Type::Number, 'name' => new OAS\Schema(ref: '#/components/schemas/ReactionTriggerFieldNames'), 'resume' => new OAS\Schema(properties: ['le' => OAS\Type::Number])]
            )
        ]
    )]
    #[OAS\Schema(
        component: 'ReactionTriggerGe',
        description: 'Reaction trigger based on numeric state (greater than or equal).',
        properties: [
            'on_change_to' => new OAS\Schema(
                type: 'object',
                required: ['ge'],
                properties: ['ge' => OAS\Type::Number, 'name' => new OAS\Schema(ref: '#/components/schemas/ReactionTriggerFieldNames'), 'resume' => new OAS\Schema(properties: ['lt' => OAS\Type::Number])]
            )
        ]
    )]
    private function validateThresholdTrigger(array $onChangeTo): void {
        $mainCondition = array_intersect_key($onChangeTo, array_flip(['lt', 'le', 'gt', 'ge']));
        Assertion::count($mainCondition, 1, 'You must define only one condition for the threshold (lt, le, gt or ge).');
        $operator = key($mainCondition);
        Assertion::numeric($onChangeTo[$operator], 'Threshold must be numeric.');
        if (isset($onChangeTo['resume'])) {
            $resume = $onChangeTo['resume'];
            $resumeOperator = ['lt' => 'ge', 'le' => 'gt', 'ge' => 'lt', 'gt' => 'le'][$operator];
            Assertion::isArray($resume, 'Invalid resume');
            Assertion::count($resume, 1, 'Invalid resume');
            Assertion::keyExists($resume, $resumeOperator, "Resume for this trigger must have a $resumeOperator operator.");
            Assertion::numeric($resume[$resumeOperator], 'Threshold must be numeric.');
            if (in_array($operator, ['lt', 'le'])) {
                Assertion::lessOrEqualThan(
                    $onChangeTo[$operator],
                    $resume[$resumeOperator],
                    'Resume value must be greater than monitored value.'
                );
            } else {
                Assertion::greaterOrEqualThan(
                    $onChangeTo[$operator],
                    $resume[$resumeOperator],
                    'Resume value must be less than monitored value.'
                );
            }
        }
    }

    #[OAS\Schema(
        component: 'ReactionTriggerEq',
        description: 'Reaction trigger based on numeric, binary or general-purpose-text state (equal); text channels accept valid UTF-8 strings up to 250 bytes without NUL, including empty text.',
        properties: [
            'on_change_to' => new OAS\Schema(
                type: 'object',
                required: ['eq'],
                properties: ['eq' => new OAS\Schema(oneOf: [new OAS\Schema(type: 'number'), new OAS\Schema(type: 'string')]), 'name' => new OAS\Schema(ref: '#/components/schemas/ReactionTriggerFieldNames')]
            )
        ]
    )]
    #[OAS\Schema(
        component: 'ReactionTriggerNe',
        description: 'Reaction trigger based on numeric, binary or general-purpose-text state (not equal); text channels accept valid UTF-8 strings up to 250 bytes without NUL, including empty text.',
        properties: [
            'on_change_to' => new OAS\Schema(
                type: 'object',
                required: ['ne'],
                properties: ['ne' => new OAS\Schema(oneOf: [new OAS\Schema(type: 'number'), new OAS\Schema(type: 'string')]), 'name' => new OAS\Schema(ref: '#/components/schemas/ReactionTriggerFieldNames')]
            )
        ]
    )]
    private function validateEqualityTrigger(IODeviceChannel $channel, array $onChangeTo): void {
        $mainCondition = array_intersect_key($onChangeTo, array_flip(['eq', 'ne']));
        Assertion::count($mainCondition, 1, 'You must define only one condition for the threshold (eq, ne).');
        $operator = key($mainCondition);
        $fieldName = $onChangeTo['name'] ?? 'default';
        if ($channel->getFunction()->getId() === ChannelFunction::GENERAL_PURPOSE_TEXT) {
            Assertion::string($onChangeTo[$operator], 'Text comparison value must be a string.');
            Assertion::true(
                !array_key_exists('name', $onChangeTo),
                'Text comparison does not support a field name.'
            );
            $textValue = $onChangeTo[$operator];
            Assertion::true(
                preg_match('//u', $textValue) === 1,
                'Text comparison value must be valid UTF-8.'
            );
            Assertion::true(
                !str_contains($textValue, "\0"),
                'Text comparison value must not contain NUL bytes.'
            );
            Assertion::lessOrEqualThan(
                strlen($textValue),
                self::GENERAL_PURPOSE_TEXT_MAX_BYTES,
                'Text comparison value must not exceed 250 bytes.'
            );
        } elseif (in_array($channel->getFunction()->getId(), self::THRESHOLD_SUPPORT) && !in_array($fieldName, self::BOOLEAN_FIELD_NAMES)) {
            Assertion::numeric($onChangeTo[$operator], 'Threshold must be numeric.');
        } else {
            Assertion::inArray(
                $onChangeTo[$operator],
                ['hi', 'closed', 'on', 'lo', 'low', 'open', 'off'],
                'Invalid comparison value: ' . var_export($onChangeTo[$operator], true)
            );
        }
    }

    private function validateDuration(array $onChangeTo): void {
        if (isset($onChangeTo['duration_sec'])) {
            Assert::that($onChangeTo['duration_sec'])->integer()->greaterOrEqualThan(0)->lessOrEqualThan(3600);
        }
    }
}
