<?php
namespace App\Model\ChannelActionExecutor;

use App\Entity\ActionableSubject;
use App\Enums\ChannelFunction;
use App\Enums\ChannelFunctionAction;
use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFlags;
use App\Exception\ApiExceptionWithDetails;
use Assert\Assertion;

class SwitchToProgramModeActionExecutor extends SingleChannelActionExecutor {
    public function getSupportedFunctions(): array {
        return [
            ChannelFunction::HVAC_THERMOSTAT(),
            ChannelFunction::HVAC_THERMOSTAT_HEAT_COOL(),
            ChannelFunction::HVAC_THERMOSTAT_DIFFERENTIAL(),
            ChannelFunction::HVAC_DOMESTIC_HOT_WATER(),
            ChannelFunction::THERMOSTATHEATPOLHOMEPLUS(),
            ChannelFunction::ACTION_TRIGGER(),
            ...array_map(fn ($id) => new ChannelFunction($id), AtAndRelayModeActionSupport::RELAY_FUNCTIONS),
        ];
    }

    public function getSupportedAction(): ChannelFunctionAction {
        return ChannelFunctionAction::SWITCH_TO_PROGRAM_MODE();
    }

    public function execute(ActionableSubject $subject, array $actionParams = []) {
        $this->validateAndTransformActionParamsFromApi($subject, $actionParams);
        $command = $subject->buildServerActionCommand('ACTION-SWITCH-TO-PROGRAM-MODE');
        $this->executeSwitchCommand($subject, $command);
    }

    public function validateAndTransformActionParamsFromApi(ActionableSubject $subject, array $actionParams): array {
        parent::validateAndTransformActionParamsFromApi($subject, $actionParams);
        $function = $subject->getFunction()->getId();
        if ($function === ChannelFunction::ACTION_TRIGGER || in_array($function, AtAndRelayModeActionSupport::RELAY_FUNCTIONS, true)) {
            Assertion::isInstanceOf($subject, IODeviceChannel::class, 'This action requires an individual channel.');
            Assertion::true(ChannelFlags::WEEKLY_SCHEDULE()->isSupported($subject->getFlags()), 'Weekly schedule is unsupported.');
        }
        return $actionParams;
    }

    protected function executeSwitchCommand(ActionableSubject $subject, string $command): void {
        $result = $this->suplaServer->executeCommand($command);
        $function = $subject->getFunction()->getId();
        if (
            ($function === ChannelFunction::ACTION_TRIGGER || in_array($function, AtAndRelayModeActionSupport::RELAY_FUNCTIONS, true))
            && !str_starts_with($result, 'OK:')
        ) {
            throw new ApiExceptionWithDetails(
                'SUPLA Server was unable to execute the action.',
                ['error' => 'suplaServerError', 'response' => $result]
            );
        }
    }
}
