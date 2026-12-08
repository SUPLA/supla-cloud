<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\HasUserConfig;
use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFlags;
use App\Enums\ChannelFunction;
use App\Enums\ChannelType;
use App\Enums\IoDeviceFlags;
use App\Auth\Voter\AccessIdSecurityVoter;
use Assert\Assert;
use Assert\Assertion;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class TankConfigTranslator extends UserConfigTranslator {
    use ChannelNoToIdTranslator;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuthorizationCheckerInterface $authorizationChecker
    ) {
    }

    public function getConfig(HasUserConfig $subject): array {
        $levelSensors = $this->getSensorSlots($subject);
        return [
            'levelSensors' => $levelSensors,
            'levelSensorChannelIds' => array_map(
                fn($sensor) => is_array($sensor) && is_int($sensor['channelId'] ?? null) ? $sensor['channelId'] : null,
                $levelSensors
            ),
            'warningAboveLevel' => $subject->getUserConfigValue('warningAboveLevel'),
            'alarmAboveLevel' => $subject->getUserConfigValue('alarmAboveLevel'),
            'warningBelowLevel' => $subject->getUserConfigValue('warningBelowLevel'),
            'alarmBelowLevel' => $subject->getUserConfigValue('alarmBelowLevel'),
            'muteAlarmSoundWithoutAdditionalAuth' => boolval($subject->getUserConfigValue('muteAlarmSoundWithoutAdditionalAuth')),
            'fillLevelReportingInFullRange' =>
                ChannelFlags::TANK_FILL_LEVEL_REPORTING_IN_FULL_RANGE()->isOn($subject->getFlags()),
        ];
    }

    public function setConfig(HasUserConfig $subject, array $config) {
        if (
            array_key_exists('levelSensorChannelIds', $config)
            && !array_key_exists('levelSensors', $config)
            && $config['levelSensorChannelIds'] !== null
        ) {
            // request from ChannelDependencies clearing
            Assertion::isArray($config['levelSensorChannelIds'], null, 'levelSensorChannelIds');
            $currentConfig = $this->getConfig($subject);
            $sensors = $currentConfig['levelSensors'];
            foreach ($sensors as &$sensor) {
                if (is_array($sensor) && !in_array($sensor['channelId'] ?? null, $config['levelSensorChannelIds'], true)) {
                    $sensor['channelId'] = null;
                }
            }
            unset($sensor);
            $subject->setUserConfigValue('sensors', $sensors);
        }
        if (array_key_exists('levelSensors', $config) && $config['levelSensors'] !== null) {
            Assertion::isArray($config['levelSensors'], null, 'levelSensors');
            Assertion::true(array_is_list($config['levelSensors']), 'Expected a list.', 'levelSensors');

            $currentSlots = $this->getSensorSlots($subject);
            $currentApiSlots = $this->getConfig($subject)['levelSensors'];
            $slotsToValidate = [];
            $sensorFunctionIds = array_map(
                fn($function) => $function->getId(),
                ChannelType::functions()[ChannelType::SENSORNO]
            );
            $options = array_map(function ($lvlConfig, $index) use ($subject, $currentSlots, $currentApiSlots, &$slotsToValidate, $sensorFunctionIds) {
                // A positional round-trip is not a new reference; retain its raw payload exactly.
                if (array_key_exists($index, $currentApiSlots) && $lvlConfig === $currentApiSlots[$index]) {
                    return $currentSlots[$index];
                }
                if ($lvlConfig === null) {
                    return null;
                }
                Assertion::isArray($lvlConfig, null, 'levelSensors');
                Assertion::keyExists($lvlConfig, 'channelId', null, 'levelSensors');
                $id = $lvlConfig['channelId'];
                if ($id !== null) {
                    Assertion::integer($id, null, 'levelSensors');
                    try {
                        $sensor = $this->sensorForUser($subject, $id);
                    } catch (\InvalidArgumentException $exception) {
                        $existingSlot = $currentApiSlots[$index] ?? null;
                        if (!is_array($existingSlot) || ($existingSlot['channelId'] ?? null) !== $id) {
                            throw $exception;
                        }
                        $sensor = null;
                    }
                    if ($sensor !== null) {
                        $isCompatible = $sensor->getType()->getId() === ChannelType::SENSORNO
                            && in_array($sensor->getFunction()->getId(), $sensorFunctionIds, true);
                        $existingSlot = $currentApiSlots[$index] ?? null;
                        Assertion::true(
                            $isCompatible || (is_array($existingSlot) && ($existingSlot['channelId'] ?? null) === $id),
                            'Only active binary sensor functions can be chosen for tank sensors.',
                            'levelSensors'
                        );
                    }
                    Assertion::keyExists($lvlConfig, 'fillLevel', null, 'levelSensors');
                    $slotsToValidate[] = $lvlConfig;
                }
                return $lvlConfig;
            }, $config['levelSensors'], array_keys($config['levelSensors']));
            Assert::thatAll(array_column($slotsToValidate, 'fillLevel'), null, 'levelSensors.fillLevel')
                ->integer()->between(1, 100);
            $validSensorFillLevels = [];
            foreach ($config['levelSensors'] as $slot) {
                if (
                    !is_array($slot)
                    || !is_int($slot['channelId'] ?? null)
                    || !is_int($slot['fillLevel'] ?? null)
                    || $slot['fillLevel'] < 1
                    || $slot['fillLevel'] > 100
                ) {
                    continue;
                }
                try {
                    $sensor = $this->sensorForUser($subject, $slot['channelId']);
                } catch (\InvalidArgumentException) {
                    continue;
                }
                if (
                    $sensor->getType()->getId() === ChannelType::SENSORNO
                    && in_array($sensor->getFunction()->getId(), $sensorFunctionIds, true)
                ) {
                    $validSensorFillLevels[] = $slot['fillLevel'];
                }
            }
            Assertion::uniqueValues(
                $validSensorFillLevels,
                'Each container level sensor must have different fill level.' // i18n
            );
            Assertion::maxCount($options, 10, 'Container supports up to 10 sensors.'); // i18n
            $subject->setUserConfigValue('sensors', $options);
        }
        $configuredSlots = array_filter($this->getSensorSlots($subject), 'is_array');
        $availableFillLevels = array_merge([0], array_column($configuredSlots, 'fillLevel'));
        if (ChannelFlags::TANK_FILL_LEVEL_REPORTING_IN_FULL_RANGE()->isOn($subject->getFlags())) {
            $availableFillLevels = range(0, 100);
        }
        foreach (['warningAboveLevel', 'alarmAboveLevel', 'warningBelowLevel', 'alarmBelowLevel'] as $fillLevel) {
            if (array_key_exists($fillLevel, $config)) {
                if (is_int($config[$fillLevel])) {
                    Assertion::inArray($config[$fillLevel], $availableFillLevels, null, $fillLevel);
                    $subject->setUserConfigValue($fillLevel, $config[$fillLevel]);
                } else {
                    $subject->setUserConfigValue($fillLevel, null);
                }
            }
            $level = $subject->getUserConfigValue($fillLevel);
            if (is_int($level) && !in_array($level, $availableFillLevels)) {
                $subject->setUserConfigValue($fillLevel, null);
            }
        }
        if ($subject->getUserConfigValue('warningAboveLevel') !== null && $subject->getUserConfigValue('alarmAboveLevel') !== null) {
            Assertion::greaterThan(
                $subject->getUserConfigValue('alarmAboveLevel'),
                $subject->getUserConfigValue('warningAboveLevel'),
                'Alarm at level (and above) should be greater than the corresponding warning level.' // i18n
            );
        }
        if ($subject->getUserConfigValue('warningBelowLevel') !== null && $subject->getUserConfigValue('alarmBelowLevel') !== null) {
            Assertion::lessThan(
                $subject->getUserConfigValue('alarmBelowLevel'),
                $subject->getUserConfigValue('warningBelowLevel'),
                'Alarm at level (and below) should be lower than the corresponding warning level.' // i18n
            );
        }
        foreach (['warningBelowLevel', 'alarmBelowLevel'] as $below) {
            if ($subject->getUserConfigValue($below) !== null) {
                foreach (['warningAboveLevel', 'alarmAboveLevel'] as $above) {
                    if ($subject->getUserConfigValue($above) !== null) {
                        Assertion::greaterThan(
                            $subject->getUserConfigValue($above),
                            $subject->getUserConfigValue($below),
                            'Warning and alarm at level (and above) should be higher than the warning and alarm at level (and below).' // i18n
                        );
                    }
                }
            }
        }
        if (array_key_exists('muteAlarmSoundWithoutAdditionalAuth', $config)) {
            $subject->setUserConfigValue('muteAlarmSoundWithoutAdditionalAuth', boolval($config['muteAlarmSoundWithoutAdditionalAuth']));
        }
    }

    public function supports(HasUserConfig $subject): bool {
        return in_array($subject->getFunction()->getId(), [
            ChannelFunction::CONTAINER,
            ChannelFunction::SEPTIC_TANK,
            ChannelFunction::WATER_TANK,
        ]);
    }

    private function getSensorSlots(HasUserConfig $subject): array {
        $sensors = $subject->getUserConfigValue('sensors', []);
        return is_array($sensors) && array_is_list($sensors) ? $sensors : [];
    }

    private function sensorForUser(HasUserConfig $subject, int $channelId): IODeviceChannel {
        try {
            return $this->channelIdToChannelFromDevice($subject, $channelId);
        } catch (\InvalidArgumentException) {
            // Remote references are resolved within the owner's account below.
        }
        /** @var IODeviceChannel $candidate */
        try {
            $candidate = $this->entityManager->getRepository(IODeviceChannel::class)->findForUser($subject->getUser(), $channelId);
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $exception) {
            throw new \InvalidArgumentException('Invalid channel ID given: ' . $channelId, previous: $exception);
        }
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->refresh($candidate, LockMode::PESSIMISTIC_WRITE);
            $candidate = $this->entityManager->getRepository(IODeviceChannel::class)->findForUser($subject->getUser(), $channelId);
            $this->entityManager->refresh($candidate->getIoDevice(), LockMode::PESSIMISTIC_WRITE);
            if ($candidate->getIoDevice()->getId() !== $subject->getIoDevice()->getId()) {
                $this->entityManager->refresh($subject->getIoDevice(), LockMode::PESSIMISTIC_WRITE);
            }
        }
        Assertion::false($candidate->isVirtual());
        Assertion::false($candidate->getIoDevice()->isVirtual());
        Assertion::false($subject->getIoDevice()->isVirtual());
        Assertion::true(
            IoDeviceFlags::SUPLAN_SUPPORTED()->isOn($candidate->getIoDevice()->getFlagsInt())
            && IoDeviceFlags::SUPLAN_SUPPORTED()->isOn($subject->getIoDevice()->getFlagsInt()),
            'Both devices must support SupLAN.'
        );
        if (!$this->authorizationChecker->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $candidate)) {
            throw new AccessDeniedException();
        }
        return $candidate;
    }
}
