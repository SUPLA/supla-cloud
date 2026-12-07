<?php

namespace App\Model\UserConfigTranslator;

use App\Auth\Voter\AccessIdSecurityVoter;
use App\Entity\HasUserConfig;
use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction as CF;
use App\Enums\IoDeviceFlags;
use App\Exception\ApiExceptionWithDetails;
use App\Model\ApiVersions;
use App\Utils\JsonArrayObject;
use App\Utils\NumberUtils;
use Assert\Assert;
use Assert\Assertion;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Annotations as OA;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @OA\Schema(schema="ChannelConfigHvacThermostatSchedule", description="Weekly schedule for thermostats.",
 *   @OA\Property(property="programSettings", type="object"),
 *   @OA\Property(property="quarters", type="array", minLength=672, maxLength=672, @OA\Items(type="integer"),
 *     description="Every item in the array represents the consequent quarter in the week and the chosen program. `0` is OFF. Starts with Monday."
 *   ),
 * )
 * @OA\Schema(schema="ChannelConfigHvacThermostat", description="Config for HVAC Thermostat.",
 *   @OA\Property(property="subfunction", type="string", description="Only for the `HVAC_THERMOSTAT` function."),
 *   @OA\Property(property="mainThermometerChannelId", type="integer"),
 *   @OA\Property(property="auxThermometerChannelId", type="integer"),
 *   @OA\Property(property="auxThermometerType", type="string"),
 *   @OA\Property(property="binarySensorChannelId", type="integer"),
 *   @OA\Property(property="antiFreezeAndOverheatProtectionEnabled", type="boolean"),
 *   @OA\Property(property="auxMinMaxSetpointEnabled", type="boolean"),
 *   @OA\Property(property="temperatureSetpointChangeSwitchesToManualMode", type="boolean"),
 *   @OA\Property(property="availableAlgorithms", type="array", readOnly=true, @OA\Items(type="string")),
 *   @OA\Property(property="usedAlgorithm", type="string"),
 *   @OA\Property(property="temperatureControlType", type="string"),
 *   @OA\Property(property="defaultTemperatureConstraintName", type="string", readOnly=true),
 *   @OA\Property(property="minOnTimeS", type="integer", minimum=0, maximum=3600),
 *   @OA\Property(property="minOffTimeS", type="integer", minimum=0, maximum=3600),
 *   @OA\Property(property="outputValueOnError", type="integer", minimum=-100, maximum=100),
 *   @OA\Property(property="weeklySchedule", ref="#/components/schemas/ChannelConfigHvacThermostatSchedule"),
 *   @OA\Property(property="altWeeklySchedule", ref="#/components/schemas/ChannelConfigHvacThermostatSchedule", description="Only for the `HVAC_THERMOSTAT` function."),
 *   @OA\Property(property="heatingModeAvailable", type="boolean"),
 *   @OA\Property(property="coolingModeAvailable", type="boolean"),
 *   @OA\Property(property="temperatures",
 *     @OA\Property(property="freezeProtection", type="float"),
 *     @OA\Property(property="heatProtection", type="float"),
 *     @OA\Property(property="auxMinSetpoint", type="float"),
 *     @OA\Property(property="auxMaxSetpoint", type="float"),
 *     @OA\Property(property="histeresis", type="float"),
 *     @OA\Property(property="auxHisteresis", type="float"),
 *     @OA\Property(property="eco", type="float"),
 *     @OA\Property(property="comfort", type="float"),
 *     @OA\Property(property="boost", type="float"),
 *     @OA\Property(property="belowAlarm", type="float"),
 *     @OA\Property(property="aboveAlarm", type="float"),
 *   ),
 *   @OA\Property(property="temperatureConstraints",
 *     @OA\Property(property="roomMin", type="float"),
 *     @OA\Property(property="roomMax", type="float"),
 *     @OA\Property(property="auxMin", type="float"),
 *     @OA\Property(property="auxMax", type="float"),
 *     @OA\Property(property="histeresisMin", type="float"),
 *     @OA\Property(property="histeresisMax", type="float"),
 *     @OA\Property(property="autoOffsetMin", type="float"),
 *     @OA\Property(property="autoOffsetMax", type="float"),
 *   )
 * )
 */
class HvacThermostatConfigTranslator extends UserConfigTranslator {
    use FixedRangeParamsTranslator;
    use ChannelNoToIdTranslator;

    public const PROGRAM_MODE_COOL = 'COOL';
    public const PROGRAM_MODE_HEAT = 'HEAT';
    public const PROGRAM_MODE_HEAT_COOL = 'HEAT_COOL';

    private EntityManagerInterface $entityManager;

    public function __construct(
        EntityManagerInterface $entityManager,
        private RequestStack $requestStack,
        private AuthorizationCheckerInterface $authorizationChecker
    ) {
        $this->entityManager = $entityManager;
    }

    public function supports(HasUserConfig $subject): bool {
        return in_array($subject->getFunction()->getId(), [
            CF::HVAC_THERMOSTAT,
            CF::HVAC_THERMOSTAT_HEAT_COOL,
            CF::HVAC_THERMOSTAT_DIFFERENTIAL,
            CF::HVAC_DOMESTIC_HOT_WATER,
        ]);
    }

    public function getConfig(HasUserConfig $subject): array {
        $userConfig = $subject->getUserConfig();
        if (array_key_exists('mainThermometerChannelId', $userConfig)) {
            $masterThermostatAvailable = $this->deviceChannelWithFunctionCount($subject, [
                    CF::THERMOSTAT(),
                    CF::HVAC_THERMOSTAT(),
                    CF::THERMOSTATHEATPOLHOMEPLUS(),
                    CF::HVAC_THERMOSTAT_DIFFERENTIAL(),
                    CF::HVAC_THERMOSTAT_HEAT_COOL(),
                    CF::HVAC_DOMESTIC_HOT_WATER(),
                ]) > 1;
            $config = [
                'mainThermometerChannelId' => $userConfig['mainThermometerChannelId'] ?? null,
                'auxThermometerChannelId' => $userConfig['auxThermometerChannelId'] ?? null,
                'auxThermometerType' => $subject->getUserConfigValue('auxThermometerType', 'NOT_SET'),
                'binarySensorChannelId' => $userConfig['binarySensorChannelId'] ?? null,
                'antiFreezeAndOverheatProtectionEnabled' => $subject->getUserConfigValue('antiFreezeAndOverheatProtectionEnabled', false),
                'auxMinMaxSetpointEnabled' => $subject->getUserConfigValue('auxMinMaxSetpointEnabled', false),
                'temperatureSetpointChangeSwitchesToManualMode' =>
                    $subject->getUserConfigValue('temperatureSetpointChangeSwitchesToManualMode', false),
                'availableAlgorithms' => $subject->getProperties()['availableAlgorithms'] ?? [],
                'usedAlgorithm' => $subject->getUserConfigValue('usedAlgorithm'),
                'minOnTimeS' => $subject->getUserConfigValue('minOnTimeS', 0),
                'minOffTimeS' => $subject->getUserConfigValue('minOffTimeS', 0),
                'outputValueOnError' => $subject->getUserConfigValue('outputValueOnError', 0),
                'weeklySchedule' => $this->adjustWeeklySchedule($subject->getUserConfigValue('weeklySchedule')),
                'temperatures' => $this->buildTemperaturesArray($subject),
                'temperatureConstraints' =>
                    array_map([$this, 'adjustTemperature'], $subject->getProperties()['temperatures'] ?? []) ?: new JsonArrayObject([]),
                'pumpSwitchAvailable' => $this->deviceChannelWithFunctionCount($subject, [CF::PUMPSWITCH()]) > 0,
                'pumpSwitchChannelId' => $userConfig['pumpSwitchChannelId'] ?? null,
                'masterThermostatAvailable' => $masterThermostatAvailable,
                'masterThermostatChannelId' => $userConfig['masterThermostatChannelId'] ?? null,
                'heatOrColdSourceSwitchAvailable' => $this->deviceChannelWithFunctionCount($subject, [CF::HEATORCOLDSOURCESWITCH()]) > 0,
                'heatOrColdSourceSwitchChannelId' => $userConfig['heatOrColdSourceSwitchChannelId'] ?? null,
                'heatingModeAvailable' => $this->isHeatingModeAvailable($subject),
                'coolingModeAvailable' => $this->isCoolingModeAvailable($subject),
                'readOnlyTemperatureConfigFields' => $subject->getProperty('readOnlyTemperatureConfigFields', []),
                'defaultTemperatureConstraintName' => $this->getDefaultTemperatureConstraintName($subject),
            ];
            if ($subject->getFunction()->getId() === CF::HVAC_THERMOSTAT) {
                $config['subfunction'] = $subject->getUserConfigValue('subfunction');
                $config['altWeeklySchedule'] = $this->adjustWeeklySchedule($subject->getUserConfigValue('altWeeklySchedule'));
            }
            if ($subject->getUserConfigValue('temperatureControlType', 'NOT_SUPPORTED') !== 'NOT_SUPPORTED') {
                $config['temperatureControlType'] = $subject->getUserConfigValue('temperatureControlType');
            }
            if ($subject->getProperty('localUILockingCapabilities')) {
                $config['localUILockingCapabilities'] = $subject->getProperty('localUILockingCapabilities', []);
                $config['localUILock'] = $subject->getUserConfigValue('localUILock', []);
                $minTemp = $subject->getUserConfigValue('minAllowedTemperatureSetpointFromLocalUI');
                $maxTemp = $subject->getUserConfigValue('maxAllowedTemperatureSetpointFromLocalUI');
                $config['minAllowedTemperatureSetpointFromLocalUI'] = $minTemp !== null ? $this->adjustTemperature($minTemp) : null;
                $config['maxAllowedTemperatureSetpointFromLocalUI'] = $maxTemp !== null ? $this->adjustTemperature($maxTemp) : null;
            }
            return $config;
        } else {
            return [
                'waitingForConfigInit' => true,
            ];
        }
    }

    public function setConfig(HasUserConfig $subject, array $config) {
        $channelConfig = $this->getConfig($subject);
        if (array_key_exists('mainThermometerChannelId', $config)) {
            $mainThermometerChannelId = $config['mainThermometerChannelId'];
            if ($mainThermometerChannelId) {
                Assertion::integer($mainThermometerChannelId);
                $thermometer = $this->readReference($subject, $mainThermometerChannelId);
                Assertion::true(HvacReferenceCompatibility::compatible($thermometer, 'mainThermometerChannelId'));
                Assertion::notEq(
                    $thermometer->getId(),
                    array_key_exists('auxThermometerChannelId', $config)
                        ? $config['auxThermometerChannelId'] : $subject->getUserConfigValue('auxThermometerChannelId')
                );
                $subject->setUserConfigValue('mainThermometerChannelId', $thermometer->getId());
            } else {
                $subject->setUserConfigValue('mainThermometerChannelId', null);
            }
        }
        if (array_key_exists('auxThermometerChannelId', $config)) {
            if ($config['auxThermometerChannelId']) {
                Assertion::numeric($config['auxThermometerChannelId']);
                $thermometer = $this->readReference($subject, (int)$config['auxThermometerChannelId']);
                Assertion::true(HvacReferenceCompatibility::compatible($thermometer, 'auxThermometerChannelId'));
                $mainThermometerChannelId = $subject->getUserConfigValue('mainThermometerChannelId');
                if ($mainThermometerChannelId) {
                    Assertion::notEq($thermometer->getId(), $mainThermometerChannelId);
                }
                $subject->setUserConfigValue('auxThermometerChannelId', $thermometer->getId());
            } else {
                $subject->setUserConfigValue('auxThermometerChannelId', null);
                $config['auxThermometerType'] = 'NOT_SET';
            }
        }
        if (array_key_exists('auxThermometerType', $config)) {
            if ($config['auxThermometerType']) {
                Assertion::inArray(
                    $config['auxThermometerType'],
                    ['NOT_SET', 'DISABLED', 'FLOOR', 'WATER', 'GENERIC_HEATER', 'GENERIC_COOLER']
                );
            }
            $subject->setUserConfigValue('auxThermometerType', $config['auxThermometerType'] ?: 'NOT_SET');
        }
        if (array_key_exists('binarySensorChannelId', $config)) {
            if ($config['binarySensorChannelId']) {
                Assertion::numeric($config['binarySensorChannelId']);
                $sensor = $this->readReference($subject, (int)$config['binarySensorChannelId']);
                Assertion::notEq($subject->getId(), $sensor->getId());
                Assertion::true(HvacReferenceCompatibility::compatible($sensor, 'binarySensorChannelId'));
                $subject->setUserConfigValue('binarySensorChannelId', $sensor->getId());
            } else {
                $subject->setUserConfigValue('binarySensorChannelId', null);
            }
        }
        if (array_key_exists('masterThermostatChannelId', $config)) {
            if ($config['masterThermostatChannelId']) {
                Assertion::numeric($config['masterThermostatChannelId']);
                $masterThermostat = $this->readReference($subject, (int)$config['masterThermostatChannelId']);
                Assertion::notEq($subject->getId(), $masterThermostat->getId());
                Assertion::true(HvacReferenceCompatibility::compatible($masterThermostat, 'masterThermostatChannelId'));
                Assertion::null(
                    $masterThermostat->getUserConfigValue('masterThermostatChannelId'),
                    'The master termostat you chose already has a master.' // i18n
                );
                Assertion::eq(
                    0,
                    $this->findSlaveThermostats($subject)->count(),
                    'You cannot to set a master thermostat for a channel that is master for others.' // i18n
                );
                $subject->setUserConfigValue('masterThermostatChannelId', $masterThermostat->getId());
            } else {
                $subject->setUserConfigValue('masterThermostatChannelId', null);
            }
        }
        if (array_key_exists('pumpSwitchChannelId', $config)) {
            if ($config['pumpSwitchChannelId']) {
                Assertion::numeric($config['pumpSwitchChannelId']);
                $pump = $this->channelIdToChannelFromDevice($subject, $config['pumpSwitchChannelId']);
                Assertion::true(HvacReferenceCompatibility::compatible($pump, 'pumpSwitchChannelId'));
                $subject->setUserConfigValue('pumpSwitchChannelId', $pump->getId());
            } else {
                $subject->setUserConfigValue('pumpSwitchChannelId', null);
            }
        }
        if (array_key_exists('heatOrColdSourceSwitchChannelId', $config)) {
            if ($config['heatOrColdSourceSwitchChannelId']) {
                Assertion::numeric($config['heatOrColdSourceSwitchChannelId']);
                $hcsSwitch = $this->channelIdToChannelFromDevice($subject, $config['heatOrColdSourceSwitchChannelId']);
                Assertion::true(HvacReferenceCompatibility::compatible($hcsSwitch, 'heatOrColdSourceSwitchChannelId'));
                $subject->setUserConfigValue('heatOrColdSourceSwitchChannelId', $hcsSwitch->getId());
            } else {
                $subject->setUserConfigValue('heatOrColdSourceSwitchChannelId', null);
            }
        }
        if (array_key_exists('antiFreezeAndOverheatProtectionEnabled', $config)) {
            $enabled = filter_var($config['antiFreezeAndOverheatProtectionEnabled'], FILTER_VALIDATE_BOOLEAN);
            $subject->setUserConfigValue('antiFreezeAndOverheatProtectionEnabled', $enabled);
            if (!$enabled) {
                $config['temperatures'] = array_merge($config['temperatures'] ?? [], [
                    'freezeProtection' => '',
                    'heatProtection' => '',
                ]);
            }
        }
        if (array_key_exists('auxMinMaxSetpointEnabled', $config)) {
            $enabled = filter_var($config['auxMinMaxSetpointEnabled'], FILTER_VALIDATE_BOOLEAN);
            $subject->setUserConfigValue('auxMinMaxSetpointEnabled', $enabled);
            if (!$enabled) {
                $config['temperatures'] = array_merge($config['temperatures'] ?? [], [
                    'auxMinSetpoint' => '',
                    'auxMaxSetpoint' => '',
                ]);
            }
        }
        if (array_key_exists('temperatureSetpointChangeSwitchesToManualMode', $config)) {
            $enabled = filter_var($config['temperatureSetpointChangeSwitchesToManualMode'], FILTER_VALIDATE_BOOLEAN);
            $subject->setUserConfigValue('temperatureSetpointChangeSwitchesToManualMode', $enabled);
        }
        if (array_key_exists('usedAlgorithm', $config) && $config['usedAlgorithm']) {
            $availableAlgorithms = $subject->getProperties()['availableAlgorithms'] ?? [];
            Assertion::inArray($config['usedAlgorithm'], $availableAlgorithms);
            $subject->setUserConfigValue('usedAlgorithm', $config['usedAlgorithm']);
        }
        if (array_key_exists('subfunction', $config) && $config['subfunction']) {
            Assertion::inArray($config['subfunction'], [self::PROGRAM_MODE_COOL, self::PROGRAM_MODE_HEAT]);
            $subject->setUserConfigValue('subfunction', $config['subfunction']);
        }
        if (array_key_exists('minOnTimeS', $config)) {
            if ($config['minOnTimeS']) {
                Assert::that($config['minOnTimeS'])->numeric()->between(0, 3600);
                $subject->setUserConfigValue('minOnTimeS', intval($config['minOnTimeS']));
            } else {
                $subject->setUserConfigValue('minOnTimeS', 0);
            }
        }
        if (array_key_exists('minOffTimeS', $config)) {
            if ($config['minOffTimeS']) {
                Assert::that($config['minOffTimeS'])->numeric()->between(0, 3600);
                $subject->setUserConfigValue('minOffTimeS', intval($config['minOffTimeS']));
            } else {
                $subject->setUserConfigValue('minOffTimeS', 0);
            }
        }
        if (array_key_exists('outputValueOnError', $config)) {
            if ($config['outputValueOnError']) {
                Assert::that($config['outputValueOnError'])->numeric()->between(-100, 100);
                $subject->setUserConfigValue('outputValueOnError', intval($config['outputValueOnError']));
            } else {
                $subject->setUserConfigValue('outputValueOnError', 0);
            }
        }
        if (array_key_exists('weeklySchedule', $config) && $config['weeklySchedule']) {
            Assertion::isArray($subject->getUserConfigValue('weeklySchedule'));
            Assertion::isArray($config['weeklySchedule']);
            $availableProgramModes = $subject->getFunction()->getId() === CF::HVAC_THERMOSTAT_HEAT_COOL
                ? [self::PROGRAM_MODE_HEAT, self::PROGRAM_MODE_COOL, self::PROGRAM_MODE_HEAT_COOL]
                : [self::PROGRAM_MODE_HEAT];
            $weeklySchedule = $this->validateWeeklySchedule($subject, $config['weeklySchedule'], $availableProgramModes);
            $subject->setUserConfigValue('weeklySchedule', $weeklySchedule);
        }
        if (array_key_exists('altWeeklySchedule', $config) && $config['altWeeklySchedule']) {
            Assertion::isArray($subject->getUserConfigValue('altWeeklySchedule'));
            Assertion::isArray($config['altWeeklySchedule']);
            $weeklySchedule = $this->validateWeeklySchedule($subject, $config['altWeeklySchedule'], ['COOL']);
            $subject->setUserConfigValue('altWeeklySchedule', $weeklySchedule);
        }
        if (array_key_exists('temperatureControlType', $config)) {
            $availableTypes = ['ROOM_TEMPERATURE', 'AUX_HEATER_COOLER_TEMPERATURE'];
            Assertion::inArray(
                $subject->getUserConfigValue('temperatureControlType'),
                $availableTypes,
                'temperatureControlType not supported for this channel'
            );
            Assertion::inArray($config['temperatureControlType'], $availableTypes);
            $subject->setUserConfigValue('temperatureControlType', $config['temperatureControlType']);
        }
        if (array_key_exists('temperatures', $config) && $config['temperatures']) {
            Assert::that($config['temperatures'])->isArray();
            $newTemps = $config['temperatures'];
            $temps = $subject->getUserConfigValue('temperatures', []);
            $currentTemperatures = $this->buildTemperaturesArray($subject);
            $readOnlyTemperatures = $subject->getProperty('readOnlyTemperatureConfigFields', []);
            foreach ($newTemps as $tempKey => $newTemp) {
                if (in_array($tempKey, $readOnlyTemperatures)) {
                    continue;
                }
                Assertion::inArray($tempKey, array_keys($currentTemperatures));
                $constraintName = [
                    'histeresis' => 'histeresis',
                    'auxHisteresis' => 'histeresis',
                    'auxMinSetpoint' => 'aux',
                    'auxMaxSetpoint' => 'aux',
                ][$tempKey] ?? $this->getDefaultTemperatureConstraintName($subject);
                $newTempForConfig = '';
                if (is_numeric($newTemp)) {
                    $newTempForConfig = $this->validateTemperature($subject, $newTemp, $constraintName);
                }
                if ($newTempForConfig !== ($temps[$tempKey] ?? '')) {
                    Assertion::notInArray($tempKey, $readOnlyTemperatures, 'Cannot change the temperature %s. It is read only.');
                    if (!$newTemp && $newTemp !== 0) {
                        if (isset($temps[$tempKey])) {
                            $temps[$tempKey] = null;
                        }
                        continue;
                    }
                    Assertion::numeric($newTemp);
                    $temps[$tempKey] = $newTempForConfig;
                }
            }
            $this->validateTemperatures($subject, $temps);
            $subject->setUserConfigValue('temperatures', $temps);
        }
        if (
            array_key_exists('minAllowedTemperatureSetpointFromLocalUI', $config) ||
            array_key_exists('maxAllowedTemperatureSetpointFromLocalUI', $config)
        ) {
            if (!array_key_exists('localUILock', $config)) {
                $config['localUILock'] = $subject->getUserConfigValue('localUILock', []);
            }
        }
        if (array_key_exists('localUILock', $config) && $subject->getProperty('localUILockingCapabilities')) {
            Assert::that($config['localUILock'], null, 'localUILock')->isArray()->maxCount(1);
            $newLock = $config['localUILock'][0] ?? null;
            if ($newLock) {
                $possibleValues = $subject->getProperty('localUILockingCapabilities', []);
                Assert::that($newLock, null, 'localUILock')->inArray($possibleValues);
                $subject->setUserConfigValue('localUILock', [$newLock]);
                if ($newLock === 'TEMPERATURE') {
                    $tempConfig = array_merge($channelConfig, $config);
                    $tempMin = $tempConfig['minAllowedTemperatureSetpointFromLocalUI'];
                    if (!is_numeric($tempMin)) {
                        $tempMin = $this->getTemperatureConstraint($subject, 'min');
                    }
                    $tempMax = $tempConfig['maxAllowedTemperatureSetpointFromLocalUI'];
                    if (!is_numeric($tempMax)) {
                        $tempMax = $this->getTemperatureConstraint($subject, 'max');
                    }
                    $tempMin = $this->validateTemperature($subject, $tempMin, $this->getDefaultTemperatureConstraintName($subject));
                    $tempMax = $this->validateTemperature($subject, $tempMax, $this->getDefaultTemperatureConstraintName($subject));
                    Assertion::lessThan($tempMin, $tempMax, 'Minimum temperature must be lower than maximum.');
                    $subject->setUserConfigValue('minAllowedTemperatureSetpointFromLocalUI', $tempMin);
                    $subject->setUserConfigValue('maxAllowedTemperatureSetpointFromLocalUI', $tempMax);
                }
            } else {
                $subject->setUserConfigValue('localUILock', []);
            }
        }
    }

    private function readReference(IODeviceChannel $subject, int $channelId): IODeviceChannel {
        $request = $this->requestStack->getCurrentRequest();
        if (!$request || !ApiVersions::V3()->isRequestedEqualOrGreaterThan($request)) {
            return $this->channelIdToChannelFromDevice($subject, $channelId);
        }
        $candidate = $this->entityManager->getRepository(IODeviceChannel::class)->findForUser($subject->getUser(), $channelId);
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->refresh($candidate, LockMode::PESSIMISTIC_WRITE);
            $candidate = $this->entityManager->getRepository(IODeviceChannel::class)->findForUser($subject->getUser(), $channelId);
            $this->entityManager->refresh($candidate->getIoDevice(), LockMode::PESSIMISTIC_WRITE);
            if ($candidate->getIoDevice()->getId() !== $subject->getIoDevice()->getId()) {
                $this->entityManager->refresh($subject->getIoDevice(), LockMode::PESSIMISTIC_WRITE);
            }
        }
        if ($candidate->getIoDevice()->getId() !== $subject->getIoDevice()->getId()) {
            if (!$this->authorizationChecker->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $candidate)) {
                throw new AccessDeniedException();
            }
            Assertion::false($candidate->isVirtual());
            Assertion::false($candidate->getIoDevice()->isVirtual());
            Assertion::false($subject->getIoDevice()->isVirtual());
            Assertion::true(IoDeviceFlags::SUPLAN_SUPPORTED()->isOn($candidate->getIoDevice()->getFlagsInt()));
            Assertion::true(IoDeviceFlags::SUPLAN_SUPPORTED()->isOn($subject->getIoDevice()->getFlagsInt()));
        }
        return $candidate;
    }

    private function adjustTemperature(int $temperature): float {
        return NumberUtils::maximumDecimalPrecision($temperature / 100);
    }

    private function getDefaultTemperatureConstraintName(HasUserConfig $subject): string {
        return $subject->getUserConfigValue('temperatureControlType') === 'AUX_HEATER_COOLER_TEMPERATURE' ? 'aux' : 'room';
    }

    private function getTemperatureConstraint(
        HasUserConfig $subject,
        string $minOrMax,
        string $constraintName = '',
        float $default = 0
    ): float {
        $constraints = $subject->getProperties()['temperatures'] ?? [];
        if (!$constraintName) {
            $constraintName = $this->getDefaultTemperatureConstraintName($subject);
        }
        $minOrMax = ucfirst($minOrMax);
        if (array_key_exists("{$constraintName}{$minOrMax}", $constraints)) {
            return $constraints["{$constraintName}{$minOrMax}"] / 100;
        } else {
            return $default ?: ($minOrMax === 'Max' ? 20 : 0);
        }
    }

    private function validateTemperature(HasUserConfig $subject, $valueFromApi, string $constraintName = ''): int {
        $adjustedTemperature = round($valueFromApi * 100);
        if ($constraintName) {
            $constraints = $subject->getProperties()['temperatures'] ?? [];
            if (array_key_exists("{$constraintName}Min", $constraints)) {
                Assertion::greaterOrEqualThan($adjustedTemperature / 100, $constraints["{$constraintName}Min"] / 100, null, $constraintName);
            }
            if (array_key_exists("{$constraintName}Max", $constraints)) {
                Assertion::lessOrEqualThan($adjustedTemperature / 100, $constraints["{$constraintName}Max"] / 100, null, $constraintName);
            }
        }
        return $adjustedTemperature;
    }

    private function adjustWeeklySchedule(?array $week): ?array {
        if ($week) {
            $quartersGoToChurch = array_merge(
                array_slice($week['quarters'], 24 * 4, 24 * 4), // Monday
                array_slice($week['quarters'], 2 * 24 * 4), // Tuesday - Saturday
                array_slice($week['quarters'], 0, 24 * 4) // Sunday
            );
            return [
                'programSettings' => array_map(function (array $programSettings) {
                    $programMode = $programSettings['mode'];
                    $min = in_array($programMode, [self::PROGRAM_MODE_HEAT, self::PROGRAM_MODE_HEAT_COOL])
                        ? $this->adjustTemperature($programSettings['setpointTemperatureHeat'])
                        : null;
                    $max = in_array($programMode, [self::PROGRAM_MODE_COOL, self::PROGRAM_MODE_HEAT_COOL])
                        ? $this->adjustTemperature($programSettings['setpointTemperatureCool'])
                        : null;
                    return ['mode' => $programMode, 'setpointTemperatureHeat' => $min, 'setpointTemperatureCool' => $max];
                }, $week['programSettings']),
                'quarters' => $quartersGoToChurch,
            ];
        } else {
            return null;
        }
    }

    private function validateWeeklySchedule(HasUserConfig $subject, array $weeklySchedule, array $availableProgramModes): array {
        Assert::that($weeklySchedule)->isArray()->notEmptyKey('quarters')->notEmptyKey('programSettings');
        Assert::that($weeklySchedule['programSettings'])
            ->isArray()
            ->all()
            ->isArray()
            ->keyExists('mode', 'setpointTemperatureHeat', 'setpointTemperatureCool');
        $availablePrograms = array_filter($weeklySchedule['programSettings'], function (array $settings) use ($availableProgramModes) {
            return in_array($settings['mode'], $availableProgramModes);
        });
        $availablePrograms = array_merge([0], array_keys($availablePrograms));
        Assert::that($weeklySchedule['quarters'])
            ->isArray()
            ->count(24 * 7 * 4)
            ->all()
            ->inArray($availablePrograms);
        $quartersGoToChurch = array_merge(
            array_slice($weeklySchedule['quarters'], 6 * 24 * 4), // Sunday
            array_slice($weeklySchedule['quarters'], 0, 6 * 24 * 4) // Monday - Saturday
        );
        return [
            'programSettings' => array_map(function (array $programSettings) use ($subject, $availableProgramModes) {
                $programMode = $programSettings['mode'];
                if ($programMode === 'NOT_SET') {
                    return ['mode' => $programMode, 'setpointTemperatureHeat' => 0, 'setpointTemperatureCool' => 0];
                }
                Assertion::inArray($programMode, $availableProgramModes);
                $min = 0;
                $max = 0;
                $tempConstraintName = $this->getDefaultTemperatureConstraintName($subject);
                if (in_array($programMode, [self::PROGRAM_MODE_HEAT, self::PROGRAM_MODE_HEAT_COOL])) {
                    $min = $this->validateTemperature($subject, $programSettings['setpointTemperatureHeat'], $tempConstraintName);
                }
                if (in_array($programMode, [self::PROGRAM_MODE_COOL, self::PROGRAM_MODE_HEAT_COOL])) {
                    $max = $this->validateTemperature($subject, $programSettings['setpointTemperatureCool'], $tempConstraintName);
                }
                if ($programMode === self::PROGRAM_MODE_HEAT_COOL) {
                    $constraints = $subject->getProperties()['temperatures'] ?? [];
                    $minOffset = $constraints['autoOffsetMin'] ?? 0;
                    $maxOffset = $constraints['autoOffsetMax'] ?? 0;
                    Assertion::lessOrEqualThan($min / 100, ($max - $minOffset) / 100, null, 'setpointTemperatureHeat');
                    if ($maxOffset && $min < $max - $maxOffset) {
                        throw new ApiExceptionWithDetails(
                            'Temperature difference is too big between {min}°C and {max}°C.', // i18n
                            ['min' => $min / 100, 'max' => $max / 100]
                        );
                    }
                }
                return ['mode' => $programMode, 'setpointTemperatureHeat' => $min, 'setpointTemperatureCool' => $max];
            }, $weeklySchedule['programSettings']),
            'quarters' => $quartersGoToChurch,
        ];
    }

    public function clearConfig(HasUserConfig $subject): void {
        $subject->setUserConfig([]);
    }

    private function validateTemperatures(HasUserConfig $subject, $temps) {
        $constraints = $subject->getProperties()['temperatures'] ?? [];
        if (isset($temps['auxMinSetpoint']) && isset($temps['auxMaxSetpoint'])) {
            $minOffset = $constraints['autoOffsetMin'] ?? 0;
            Assertion::lessOrEqualThan(
                $temps['auxMinSetpoint'] / 100,
                ($temps['auxMaxSetpoint'] - $minOffset) / 100,
                'Too small difference between aux setpoint temperatures.', // i18n
            );
        }
        if (
            $subject->getFunction()->getId() === CF::HVAC_THERMOSTAT_HEAT_COOL &&
            isset($temps['freezeProtection']) && isset($temps['heatProtection'])
        ) {
            $minOffset = $constraints['autoOffsetMin'] ?? 0;
            Assertion::lessOrEqualThan(
                $temps['freezeProtection'] / 100,
                ($temps['heatProtection'] - $minOffset) / 100,
                'Too small difference between freeze and overheat protection temperatures.', // i18n
            );
        }
    }

    private function deviceChannelWithFunctionCount(IODeviceChannel $channel, array $functions): int {
        $functionIds = array_map(fn(CF $fnc) => $fnc->getId(), $functions);
        return $channel->getIoDevice()
            ->getChannels()
            ->filter(fn(IODeviceChannel $ch) => in_array($ch->getFunction()->getId(), $functionIds))
            ->count();
    }

    private function findSlaveThermostats(IODeviceChannel $channel): Collection {
        $query = $this->entityManager->createQueryBuilder()
            ->select('c')
            ->from(IODeviceChannel::class, 'c')
            ->where('c.user = :user AND c.id != :channelId')
            ->setParameter('user', $channel->getUser())
            ->setParameter('channelId', $channel->getId())
            ->getQuery();
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
            $query->setHint(\Doctrine\ORM\Query::HINT_REFRESH, true);
        }
        $channels = $query->getResult();
        return new \Doctrine\Common\Collections\ArrayCollection(array_values(array_filter(
            $channels,
            fn(IODeviceChannel $ch) => $ch->getUserConfigValue('masterThermostatChannelId') === $channel->getId()
        )));
    }

    private function isHeatingModeAvailable(IODeviceChannel $subject) {
        $heatingFunctions = [
            CF::HVAC_THERMOSTAT,
            CF::HVAC_THERMOSTAT_HEAT_COOL,
            CF::HVAC_DOMESTIC_HOT_WATER,
            CF::HVAC_THERMOSTAT_DIFFERENTIAL,
        ];
        $hasHeatingFunction = in_array($subject->getFunction()->getId(), $heatingFunctions);
        $hasHeatSubfunction = $subject->getUserConfigValue('subfunction') !== 'COOL';
        $isCoolingOnly = in_array('subfunction', $subject->getProperty('readOnlyConfigFields', [])) && !$hasHeatSubfunction;
        return !$isCoolingOnly && ($hasHeatingFunction || $hasHeatSubfunction);
    }

    private function isCoolingModeAvailable(IODeviceChannel $subject) {
        $coolingFunctions = [
            CF::HVAC_THERMOSTAT,
            CF::HVAC_THERMOSTAT_HEAT_COOL,
        ];
        $hasCoolingFunction = in_array($subject->getFunction()->getId(), $coolingFunctions);
        $hasCoolSubfunction = $subject->getUserConfigValue('subfunction') === 'COOL';
        $isHeatingOnly = in_array('subfunction', $subject->getProperty('readOnlyConfigFields', [])) && !$hasCoolSubfunction;
        return !$isHeatingOnly && ($hasCoolingFunction || $hasCoolSubfunction);
    }

    private function buildTemperaturesArray(HasUserConfig $subject): array {
        $currentTemperatures = $subject->getUserConfigValue('temperatures', []);
        $temperatures = array_merge(
            ['auxMinSetpoint' => '', 'auxMaxSetpoint' => '', 'freezeProtection' => '', 'heatProtection' => '', 'histeresis' => ''],
            $currentTemperatures,
            array_map([$this, 'adjustTemperature'], array_filter($currentTemperatures))
        );
        $hiddenTemperatures = $subject->getProperty('hiddenTemperatureConfigFields', []);
        return array_diff_key($temperatures, array_flip($hiddenTemperatures));
    }
}
