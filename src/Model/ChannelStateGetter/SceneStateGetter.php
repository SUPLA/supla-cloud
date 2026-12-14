<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\Scene;
use App\Enums\SceneInitiatiorType;
use App\Supla\SuplaServerAware;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'SceneState',
    description: 'State of a scene.',
    required: ['executing'],
    properties: [
        'executing' => OAS\Type::Boolean,
        'initiatorTypeId' => new OAS\Schema(type: 'integer', enum: [0, 1, 2, 3, 4, 5, 6, 7, 8]),
        'initiatorType' => new OAS\Schema(type: 'string', enum: ['UNKNOWN', 'DEVICE', 'CLIENT', 'IPC', 'MQTT', 'AMAZON_ALEXA', 'GOOGLE_HOME', 'ACTION_TRIGGER', 'SCENE']),
        'initiatorId' => new OAS\Schema(type: 'integer', nullable: true),
        'initiatorName' => new OAS\Schema(type: 'string', nullable: true),
        'millisecondsFromStart' => OAS\Type::Integer,
        'millisecondsToEnd' => OAS\Type::Integer
    ]
)]
class SceneStateGetter {
    use SuplaServerAware;

    public function getState(Scene $scene): array {
        [$initiatorType, $initiatorId, $initiatorNameBase64, $msFromStart, $msToEnd] = $this->suplaServer->getSceneSummary($scene);
        if ($msFromStart || $msToEnd) {
            return [
                'executing' => true,
                'initiatorTypeId' => intval($initiatorType),
                'initiatorType' => (new SceneInitiatiorType(intval($initiatorType)))->getKey(),
                'initiatorId' => intval($initiatorId),
                'initiatorName' => base64_decode($initiatorNameBase64),
                'millisecondsFromStart' => intval($msFromStart),
                'millisecondsToEnd' => intval($msToEnd),
            ];
        } else {
            return ['executing' => false];
        }
    }
}
