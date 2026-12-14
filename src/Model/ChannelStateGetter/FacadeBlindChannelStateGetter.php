<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction;
use App\Enums\RollerShutterStateBits;
use App\Supla\SuplaServerAware;
use App\Supla\SuplaServerIsDownException;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelStateFacadeBlind',
    description: 'State of `CONTROLLINGTHEFACADEBLIND`',
    properties: [
        'connected' => OAS\Type::Boolean,
        'shut' => new OAS\Schema(type: 'integer', maximum: 100, minimum: 0),
        'tiltPercent' => new OAS\Schema(type: 'integer', maximum: 100, minimum: 0),
        'tiltAngle' => OAS\Type::Integer,
        'isCalibrating' => OAS\Type::Boolean,
        'notCalibrated' => OAS\Type::Boolean,
        'calibrationFailed' => OAS\Type::Boolean,
        'calibrationLost' => OAS\Type::Boolean,
        'motorProblem' => OAS\Type::Boolean
    ]
)]
class FacadeBlindChannelStateGetter implements SingleChannelStateGetter {
    use SuplaServerAware;

    public function getState(IODeviceChannel $channel): array {
        // VALUE:%shutPercent,%tiltPercent,%tiltAngle,%flags
        $value = $this->suplaServer->getRawValue('FACADE-BLIND', $channel);
        $value = rtrim($value);
        $values = explode(',', substr($value, strlen('VALUE:')));
        if (count($values) !== 4) {
            throw new SuplaServerIsDownException('Invalid response for FACADE-BLIND: ' . $value);
        }
        [$position, $tiltPercent, $tiltAngle, $flags] = array_map('intval', $values);
        return [
            'notCalibrated' => $position === -1,
            'isCalibrating' => RollerShutterStateBits::CALIBRATION_IN_PROGRESS()->isOn($flags),
            'calibrationError' => RollerShutterStateBits::CALIBRATION_FAILED()->isOn($flags),
            'calibrationLost' => RollerShutterStateBits::CALIBRATION_LOST()->isOn($flags),
            'motorProblem' => RollerShutterStateBits::MOTOR_PROBLEM()->isOn($flags),
            'shut' => min(100, max(0, $position)),
            'tiltPercent' => $tiltPercent,
            'tiltAngle' => $tiltAngle,
        ];
    }

    public function supportedFunctions(): array {
        return [
            ChannelFunction::CONTROLLINGTHEFACADEBLIND(),
            ChannelFunction::VERTICAL_BLIND(),
        ];
    }
}
