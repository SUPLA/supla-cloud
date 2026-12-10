<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\ActionableSubject;
use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\IODeviceChannelGroup;
use App\Entity\Main\Scene;
use App\Entity\Main\Schedule;
use App\Supla\SuplaServerIsDownException;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelState',
    description: "The channel's state. The value and the format depends on the channel's function. "
        . 'Read more on [Github Wiki](https://github.com/SUPLA/supla-cloud/wiki/Channel-Functions-states).',
    externalDocs: new OAS\ExternalDocumentation(description: 'Github Wiki', url: 'https://github.com/SUPLA/supla-cloud/wiki/Channel-Functions-states'),
    oneOf: [
        new OAS\Schema(ref: '#/components/schemas/ChannelStateConnected'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateActionTrigger'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateBrightness'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateColor'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateColorAndBrightness'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateDepth'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateDistance'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateDouble'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateElectricityMeter'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateSensor'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateSensorPartial'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateHumidity'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateHumidityAndTemperature'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateHvac'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateTemperature'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateImpulseCounter'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateOnOff'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateRelay'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateRollerShutter'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateValve'),
        new OAS\Schema(ref: '#/components/schemas/SceneState'),
        new OAS\Schema(ref: '#/components/schemas/ChannelStateFacadeBlind')
    ]
)]
class ChannelStateGetter {
    /** @var SingleChannelStateGetter[] */
    private $stateGetters = [];
    /** @var SceneStateGetter */
    private $sceneStateGetter;
    /** @var ScheduleStateGetter */
    private $scheduleStateGetter;
    private LoggerInterface $logger;

    public function __construct(
        $stateGetters,
        SceneStateGetter $sceneStateGetter,
        ScheduleStateGetter $scheduleStateGetter,
        LoggerInterface $logger
    ) {
        $this->stateGetters = $stateGetters;
        $this->sceneStateGetter = $sceneStateGetter;
        $this->scheduleStateGetter = $scheduleStateGetter;
        $this->logger = $logger;
    }

    public function getState(ActionableSubject $subject): array {
        if ($subject instanceof IODeviceChannel) {
            $state = [];
            try {
                foreach ($this->stateGetters as $stateGetter) {
                    if (in_array($subject->getFunction(), $stateGetter->supportedFunctions())) {
                        $state = array_merge($state, $stateGetter->getState($subject));
                        if (!($state['connected'] ?? true)) {
                            break;
                        }
                    }
                }
            } catch (SuplaServerIsDownException $e) {
                $this->logger->error($e->getMessage());
                $state = ['connected' => false];
            }
            return $state;
        } elseif ($subject instanceof IODeviceChannelGroup) {
            return $this->getStateForChannelGroup($subject);
        } elseif ($subject instanceof Scene) {
            return $this->sceneStateGetter->getState($subject);
        } elseif ($subject instanceof Schedule) {
            return $this->scheduleStateGetter->getState($subject);
        } else {
            throw new InvalidArgumentException('Could not get state for entity ' . get_class($subject));
        }
    }

    public function getStateForChannelGroup(IODeviceChannelGroup $group): array {
        $state = [];
        foreach ($group->getChannels() as $channel) {
            $state[$channel->getId()] = $this->getState($channel);
        }
        return $state;
    }
}
