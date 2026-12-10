<?php
namespace App\Model\ChannelActionExecutor;

use App\Entity\ActionableSubject;
use App\Entity\EntityUtils;
use App\Entity\Main\IODeviceChannel;
use App\Exception\ApiExceptionWithDetails;
use Assert\Assertion;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelActionParamsMode',
    type: 'object',
    required: ['mode'],
    properties: [
        'mode' => new OAS\Schema(
            type: 'string',
            description: 'AT: NOT_SET, LOCKED, LOCKED_TEMPORARY_UNLOCK_ALLOWED, CMD_TEMPORARY_UNLOCK. '
                . 'Relay: NOT_SET, START_ON, START_OFF, FORCED_ON, FORCED_OFF, AUTOMATIC. Available modes depend on channel flags.'
        ),
        'durationSec' => new OAS\Schema(type: 'integer', minimum: 0, maximum: 64800, description: 'Only for CMD_TEMPORARY_UNLOCK; zero uses the effective duration.'),
    ]
)]
abstract class SetModeParametersActionExecutor extends SingleChannelActionExecutor {
    abstract protected function modes(): array;
    abstract protected function command(): string;
    abstract protected function validateCapability(IODeviceChannel $channel, string $mode): void;

    public function validateAndTransformActionParamsFromApi(ActionableSubject $subject, array $actionParams): array {
        Assertion::isInstanceOf($subject, IODeviceChannel::class, 'This action requires an individual channel.');
        Assertion::inArray($subject->getFunction()->getId(), EntityUtils::mapToIds($this->getSupportedFunctions()), 'Unsupported channel function.');
        Assertion::allInArray(array_keys($actionParams), ['mode', 'durationSec']);
        Assertion::keyExists($actionParams, 'mode', 'Mode is required.');
        Assertion::string($actionParams['mode']);
        Assertion::keyExists($this->modes(), $actionParams['mode'], 'Unsupported mode.');
        $this->validateCapability($subject, $actionParams['mode']);
        if (array_key_exists('durationSec', $actionParams)) {
            Assertion::true(
                $this->command() === 'ACTION-SET-AT-PARAMETERS' && $actionParams['mode'] === 'CMD_TEMPORARY_UNLOCK',
                'durationSec is only supported for temporary unlock.'
            );
            Assertion::integer($actionParams['durationSec']);
            Assertion::between($actionParams['durationSec'], 0, 64800);
        }
        return $actionParams;
    }

    public function execute(ActionableSubject $subject, array $actionParams = []) {
        $actionParams = $this->validateAndTransformActionParamsFromApi($subject, $actionParams);
        $params = [$this->modes()[$actionParams['mode']]];
        if (array_key_exists('durationSec', $actionParams)) {
            $params[] = $actionParams['durationSec'];
        }
        $result = $this->suplaServer->executeCommand($subject->buildServerActionCommand($this->command(), $params));
        if (!str_starts_with($result, 'OK:')) {
            throw new ApiExceptionWithDetails(
                'SUPLA Server was unable to execute the action.',
                ['error' => 'suplaServerError', 'response' => $result]
            );
        }
    }
}
