<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\HasUserConfig;
use Assert\Assertion;

class HiddenReadOnlyConfigFieldsUserConfigTranslator extends UserConfigTranslator {
    use FixedRangeParamsTranslator;

    private array $idsToIgnore = [];

    public function getConfig(HasUserConfig $subject): array {
        return [
            'readOnlyConfigFields' => $this->addTankSensorApiFields($subject->getProperty('readOnlyConfigFields', [])),
            'hiddenConfigFields' => $this->addTankSensorApiFields($subject->getProperty('hiddenConfigFields', [])),
        ];
    }

    private function addTankSensorApiFields(array $fields): array {
        if (in_array('sensors.channelId', $fields, true)) {
            $fields[] = 'levelSensors';
            $fields[] = 'levelSensorChannelIds';
        }
        return $fields;
    }

    public function setConfig(HasUserConfig $subject, array $config) {
        if (!in_array($subject->getId(), $this->idsToIgnore) && $subject->getId() > 0) {
            $currentConfig = $this->getConfig($subject);
            $roFields = array_values(array_unique(array_merge(
                $currentConfig['readOnlyConfigFields'],
                $currentConfig['hiddenConfigFields'],
            )));
            $changedRoFields = array_intersect_key($config, array_flip($roFields));
            Assertion::noContent(
                $changedRoFields,
                'You cannot change the following config keys: ' . implode(', ', array_keys($changedRoFields))
            );
        }
    }

    public function supports(HasUserConfig $subject): bool {
        return $subject->getProperty('readOnlyConfigFields') || $subject->getProperty('hiddenConfigFields');
    }

    public function setIdsToIgnore(array $idsToIgnore): void {
        $this->idsToIgnore = $idsToIgnore;
    }
}
