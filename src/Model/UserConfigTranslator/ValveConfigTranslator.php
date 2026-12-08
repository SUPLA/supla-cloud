<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\HasUserConfig;
use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFlags;
use App\Enums\ChannelFunction;
use App\Enums\ChannelType;
use Assert\Assertion;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

class ValveConfigTranslator extends UserConfigTranslator {
    use ChannelReferenceTrait;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuthorizationCheckerInterface $authorizationChecker
    ) {
    }

    public function getConfig(HasUserConfig $subject): array {
        $config = [];
        if ($subject instanceof IODeviceChannel) {
            if (ChannelFlags::FLOOD_SENSORS_SUPPORTED()->isSupported($subject->getFlags())) {
                $config['floodSensorChannelIds'] = $subject->getUserConfigValue('floodSensorChannelIds', []);
            }
            if ($subject->getUserConfigValue('closeValveOnFloodType')) {
                $config['closeValveOnFloodType'] = $subject->getUserConfigValue('closeValveOnFloodType');
            }
        }
        $config['motorAlarmSupported'] = ChannelFlags::VALVE_MOTOR_ALARM_SUPPORTED()->isSupported($subject->getFlags());
        return $config;
    }

    public function setConfig(HasUserConfig $subject, array $config) {
        $sensorIdsChanged = array_key_exists('floodSensorChannelIds', $config) && $config['floodSensorChannelIds'] !== null;
        if ($sensorIdsChanged) {
            Assertion::true(
                ChannelFlags::FLOOD_SENSORS_SUPPORTED()->isSupported($subject->getFlags()),
                'Flood sensors are not supported in this channel.'
            );
        }
        $sensorIds = $sensorIdsChanged ? $config['floodSensorChannelIds'] : $subject->getUserConfigValue('floodSensorChannelIds', []);
        Assertion::isArray($sensorIds, null, 'sensorChannelIds');
        Assertion::true(array_is_list($sensorIds), 'Expected a list.', 'floodSensorChannelIds');
        Assertion::maxCount($sensorIds, 20, 'Valve supports up to 20 sensors.'); // i18n
        $selectedIds = [];
        foreach ($sensorIds as $id) {
            if ($id === null) {
                continue;
            }
            Assertion::integer($id, null, 'floodSensorChannelIds');
            Assertion::false(isset($selectedIds[$id]), 'A flood sensor cannot be selected more than once.', 'floodSensorChannelIds');
            $selectedIds[$id] = true;
            $sensor = $this->sensorForUser($subject, $id);
            Assertion::same(
                $sensor->getType()->getId(),
                ChannelType::SENSORNO,
                'Only flood sensors can be chosen for valve sensors.',
                'floodSensorChannelIds'
            );
            Assertion::same(
                $sensor->getFunction()->getId(),
                ChannelFunction::FLOOD_SENSOR,
                'Only flood sensors can be chosen for valve sensors.',
                'floodSensorChannelIds'
            );
        }
        if ($sensorIdsChanged) {
            $subject->setUserConfigValue('floodSensorChannelIds', $sensorIds);
        }
        if ($config['closeValveOnFloodType'] ?? false) {
            Assertion::keyExists($this->getConfig($subject), 'closeValveOnFloodType', 'Cannot set close type for this channel.');
            Assertion::inArray($config['closeValveOnFloodType'], ['ALWAYS', 'ON_CHANGE']);
            $subject->setUserConfigValue('closeValveOnFloodType', $config['closeValveOnFloodType']);
        }
    }

    public function supports(HasUserConfig $subject): bool {
        return in_array($subject->getFunction()->getId(), [
            ChannelFunction::VALVEOPENCLOSE,
        ]);
    }
}
