<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction;
use App\Enums\RollerShutterStateBits;
use App\Supla\SuplaServerAware;
use App\Supla\SuplaServerIsDownException;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelStateRollerShutter',
    description: 'State of `CONTROLLINGTHEROLLERSHUTTER`',
    properties: [
        'connected' => OAS\Type::Boolean,
        'isCalibrating' => OAS\Type::Boolean,
        'notCalibrated' => OAS\Type::Boolean,
        'calibrationFailed' => OAS\Type::Boolean,
        'calibrationLost' => OAS\Type::Boolean,
        'motorProblem' => OAS\Type::Boolean,
        'shut' => new OAS\Schema(type: 'integer', maximum: 100, minimum: 0)
    ]
)]
class RollerShutterChannelStateGetter implements SingleChannelStateGetter {
    use SuplaServerAware;

    public function getState(IODeviceChannel $channel): array {
        // VALUE:%position,%flags
        $value = $this->suplaServer->getRawValue('ROLLERSHUTTER', $channel);
        $value = rtrim($value);
        $values = explode(',', substr($value, strlen('VALUE:')));
        if (count($values) !== 2) {
            throw new SuplaServerIsDownException('Invalid response for ROLLERSHUTTER: ' . $value);
        }
        [$position, $flags] = array_map('intval', $values);
        return [
            'notCalibrated' => $position === -1,
            'isCalibrating' => RollerShutterStateBits::CALIBRATION_IN_PROGRESS()->isOn($flags),
            'calibrationError' => RollerShutterStateBits::CALIBRATION_FAILED()->isOn($flags),
            'calibrationLost' => RollerShutterStateBits::CALIBRATION_LOST()->isOn($flags),
            'motorProblem' => RollerShutterStateBits::MOTOR_PROBLEM()->isOn($flags),
            'shut' => min(100, max(0, $position)),
        ];
    }

    public function supportedFunctions(): array {
        return [
            ChannelFunction::CONTROLLINGTHEROLLERSHUTTER(),
            ChannelFunction::TERRACE_AWNING(),
            ChannelFunction::PROJECTOR_SCREEN(),
            ChannelFunction::CURTAIN(),
            ChannelFunction::ROLLER_GARAGE_DOOR(),
            ChannelFunction::CONTROLLINGTHEROOFWINDOW(),
        ];
    }
}
