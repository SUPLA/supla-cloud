<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\Schedule;
use OpenApi\Spec as OAS;

#[OAS\Schema(component: 'ScheduleState', description: 'State of a schedule.', properties: ['enabled' => OAS\Type::Boolean])]
class ScheduleStateGetter {
    public function getState(Schedule $schedule): array {
        return [
            'enabled' => $schedule->getEnabled(),
        ];
    }
}
