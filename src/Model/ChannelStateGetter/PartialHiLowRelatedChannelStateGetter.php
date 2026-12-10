<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction;
use App\Repository\IODeviceChannelRepository;
use App\Supla\SuplaServerAware;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelStateSensorPartial',
    description: 'State of channels with paired partial sensors, e.g. `CONTROLLINGTHEGATE`, `CONTROLLINGTHEGARAGEDOOR`.',
    properties: ['connected' => OAS\Type::Boolean, 'hi' => OAS\Type::Boolean, 'partial_hi' => OAS\Type::Boolean]
)]
class PartialHiLowRelatedChannelStateGetter implements SingleChannelStateGetter {
    use SuplaServerAware;

    /** @var IODeviceChannelRepository */
    private $channelRepository;
    /** @var HiLowChannelStateGetter */
    private $hiLowChannelStateGetter;

    public function __construct(IODeviceChannelRepository $channelRepository, HiLowChannelStateGetter $hiLowChannelStateGetter) {
        $this->channelRepository = $channelRepository;
        $this->hiLowChannelStateGetter = $hiLowChannelStateGetter;
    }

    public function getState(IODeviceChannel $channel): array {
        $sensorId = $channel->getParam3();
        if ($sensorId) {
            $sensor = $this->channelRepository->find($sensorId);
            if ($sensor) {
                $state = $this->hiLowChannelStateGetter->getState($sensor);
                return ['partial_hi' => $state['hi']];
            }
        }
        return [];
    }

    public function supportedFunctions(): array {
        return [
            ChannelFunction::CONTROLLINGTHEGATE(),
            ChannelFunction::CONTROLLINGTHEGARAGEDOOR(),
        ];
    }
}
