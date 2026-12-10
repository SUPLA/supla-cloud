<?php
/*
 Copyright (C) AC SOFTWARE SP. Z O.O.

 This program is free software; you can redistribute it and/or
 modify it under the terms of the GNU General Public License
 as published by the Free Software Foundation; either version 2
 of the License, or (at your option) any later version.
 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 GNU General Public License for more details.
 You should have received a copy of the GNU General Public License
 along with this program; if not, write to the Free Software
 Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA  02111-1307, USA.
 */

namespace App\DataFixtures;

use App\Entity\EntityUtils;
use App\Entity\Main\ChannelState;
use App\Entity\Main\IODevice;
use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\Location;
use App\Entity\Main\SupLanAcl;
use App\Entity\Main\SubDevice;
use App\Enums\ChannelFlags;
use App\Enums\ChannelFlags as Flags;
use App\Enums\ChannelFlistRelay as Functions;
use App\Enums\ChannelFlistRgbw;
use App\Enums\ChannelFunction;
use App\Enums\ChannelType;
use App\Enums\IoDeviceFlags;
use App\Enums\SupLanAclOrigin;
use App\Enums\SupLanAclPermissions;
use App\Enums\SupLanAclStatus;
use App\Tests\AnyFieldSetter;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;

class DevicesFixture extends SuplaFixture {
    const ORDER = LocationsFixture::ORDER + 1;
    const NUMBER_OF_RANDOM_DEVICES = 15;

    const DEVICE_SONOFF = 'deviceSonoff';
    const DEVICE_FULL = 'deviceFull';
    const DEVICE_RGB = 'deviceRgb';
    const DEVICE_HVAC = 'deviceHvac';
    const DEVICE_SUPLER = 'deviceSupler';
    const DEVICE_SUPLAN_GATE = 'deviceSupLanGate';
    const DEVICE_EVERY_FUNCTION = 'ALL-IN-ONE MEGA DEVICE';
    const DEVICE_MEASUREMENTS = 'deviceMeasurements';
    const RANDOM_DEVICE_PREFIX = 'randomDevice';

    /** @var EntityManagerInterface */
    private $entityManager;
    /** @var Generator */
    private $faker;

    public function __construct(private readonly string $appEnv = 'test') {
    }

    public function setObjectManager(ObjectManager $m): self {
        $this->entityManager = $m;
        $this->faker = Factory::create('pl_PL');
        return $this;
    }

    public function load(ObjectManager $manager): void {
        $this->setObjectManager($manager);
        $location = $this->getReference(LocationsFixture::LOCATION_OUTSIDE, Location::class);
        $this->createDeviceSonoff($location);
        $this->createDeviceFull($this->getReference(LocationsFixture::LOCATION_GARAGE, Location::class));
        $this->createDeviceRgb($this->getReference(LocationsFixture::LOCATION_BEDROOM, Location::class));
        $this->createEveryFunctionDevice($location, self::DEVICE_EVERY_FUNCTION);
        $hvac = $this->createDeviceHvac($this->getReference(LocationsFixture::LOCATION_BEDROOM, Location::class));
        $this->setReference(self::DEVICE_HVAC, $hvac);
        $this->createDeviceGeneralPurposeMeasurement($this->getReference(LocationsFixture::LOCATION_BEDROOM, Location::class));
        $this->createDeviceGateway($this->getReference(LocationsFixture::LOCATION_BEDROOM, Location::class));
        $septic = $this->createDeviceSeptic($this->getReference(LocationsFixture::LOCATION_BEDROOM, Location::class));
        $suplanGate = $this->createDeviceSupLanGate($location);
        $this->createResourceAccessExamples($suplanGate, $hvac, $septic);
        $this->createDeviceModbus($this->getReference(LocationsFixture::LOCATION_BEDROOM, Location::class));
        $this->createDeviceModeActions($location);
        $this->createDevice('EMPTY DEVICE', $location, []);
        $device = $this->createEveryFunctionDevice($location, 'SECOND MEGA DEVICE');
        foreach ($this->faker->randomElements($device->getChannels(), 3) as $noFunctionChannel) {
            $noFunctionChannel->setFunction(ChannelFunction::NONE());
            $this->entityManager->persist($noFunctionChannel);
        }
        $this->createDeviceManyGates($location);
        $nonDeviceLocations = [null, $location, $this->getReference(LocationsFixture::LOCATION_BEDROOM, Location::class)];
        for ($i = 0; $i < self::NUMBER_OF_RANDOM_DEVICES; $i++) {
            $name = strtoupper(implode('-', $this->faker->words($this->faker->numberBetween(1, 3))));
            $device = $this->createDeviceFull($this->getReference(LocationsFixture::LOCATION_GARAGE, Location::class), $name);
            foreach ($device->getChannels() as $channel) {
                $channel->setLocation($nonDeviceLocations[random_int(0, count($nonDeviceLocations) - 1)]);
                $manager->persist($channel);
            }
            $this->setReference(self::RANDOM_DEVICE_PREFIX . $i, $device);
        }
        $locationSupler = $this->getReference(LocationsFixture::LOCATION_SUPLER, Location::class);
        $suplerDevice = $this->createEveryFunctionDevice($locationSupler, 'SUPLER MEGA DEVICE');
        $this->setReference(self::DEVICE_SUPLER, $suplerDevice);
        $this->createDeviceLocked($location);
        if ($this->appEnv === 'dev') {
            $this->createCalcfgQueueDevice($location, false);
            $this->createCalcfgQueueDevice($location, true);
        }
        $manager->flush();
    }

    public function createCalcfgQueueDevice(Location $location, bool $sync): IODevice {
        $device = $this->createDevice($sync ? 'CALCFG SYNC SLEEPER' : 'CALCFG LEGACY SLEEPER', $location, [
            [ChannelType::CONTAINER, ChannelFunction::SEPTIC_TANK, ['userConfig' => json_encode([
                'muteAlarmSoundWithoutAdditionalAuth' => true,
            ])]],
            [ChannelType::IMPULSECOUNTER, ChannelFunction::IC_WATERMETER],
        ]);
        AnyFieldSetter::set($device, ['flags' => IoDeviceFlags::SLEEP_MODE_ENABLED
            | IoDeviceFlags::ENTER_CONFIGURATION_MODE_AVAILABLE | IoDeviceFlags::REMOTE_RESTART_AVAILABLE
            | IoDeviceFlags::IDENTIFY_DEVICE_AVAILABLE | IoDeviceFlags::FACTORY_RESET_SUPPORTED
            | IoDeviceFlags::AUTOMATIC_FIRMWARE_UPDATE_SUPPORTED | IoDeviceFlags::SET_CFG_MODE_PASSWORD_SUPPORTED
            | ($sync ? IoDeviceFlags::SYNC_DONE_SUPPORTED : 0)]);
        $this->entityManager->persist($device);
        $this->entityManager->flush();
        return $device;
    }

    public function createDeviceModeActions(Location $location): IODevice {
        return $this->createDevice('AT AND RELAY MODE ACTIONS', $location, [
            [ChannelType::ACTION_TRIGGER, ChannelFunction::ACTION_TRIGGER, [
                'caption' => 'Action trigger: all modes',
                'flags' => Flags::BUTTON_MODE_SUPPORTED | Flags::BUTTON_TEMPORARY_UNLOCK_SUPPORTED | Flags::WEEKLY_SCHEDULE,
            ]],
            [ChannelType::ACTION_TRIGGER, ChannelFunction::ACTION_TRIGGER, [
                'caption' => 'Action trigger: lock only',
                'flags' => Flags::BUTTON_MODE_SUPPORTED,
            ]],
            [ChannelType::RELAY, ChannelFunction::POWERSWITCH, [
                'caption' => 'Relay: all modes',
                'funcList' => Functions::POWERSWITCH,
                'flags' => Flags::RELAY_MODE_NOT_SET_SUPPORTED | Flags::RELAY_MODE_START_SUPPORTED
                    | Flags::RELAY_MODE_FORCED_SUPPORTED | Flags::RELAY_MODE_AUTOMATIC_SUPPORTED | Flags::WEEKLY_SCHEDULE,
            ]],
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH, [
                'caption' => 'Relay: start modes',
                'funcList' => Functions::LIGHTSWITCH,
                'flags' => Flags::RELAY_MODE_START_SUPPORTED,
            ]],
        ]);
    }

    protected function createDeviceSonoff(Location $location): IODevice {
        $device = $this->createDevice('SONOFF-DS by@fracz', $location, [
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH, [
                'funcList' => Functions::LIGHTSWITCH | Functions::POWERSWITCH,
                'properties' => json_encode(['overcurrentMaxAllowed' => 1000]),
            ]],
            [ChannelType::THERMOMETERDS18B20, ChannelFunction::THERMOMETER],
            [ChannelType::ACTION_TRIGGER, ChannelFunction::ACTION_TRIGGER],
        ], self::DEVICE_SONOFF);
        $at = $device->getChannels()[2];
        $at->setParam1($device->getChannels()[0]->getId());
        $this->entityManager->persist($at);
        return $device;
    }

    protected function createDeviceFull(Location $location, $name = 'UNI-MODULE'): IODevice {
        $device = $this->createDevice($name, $location, [
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH, ['funcList' => Functions::LIGHTSWITCH | Functions::POWERSWITCH]],
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEDOORLOCK, ['funcList' => Functions::getAllFeaturesFlag()]],
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEGATE, ['funcList' => Functions::getAllFeaturesFlag()]],
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEROLLERSHUTTER, [
                'funcList' => Functions::CONTROLLINGTHEROLLERSHUTTER,
                'flags' => Flags::RECALIBRATE_ACTION_AVAILABLE,
                'userConfig' => json_encode([
                    'timeMargin' => -1,
                    'motorUpsideDown' => false,
                    'buttonsUpsideDown' => false,
                ]),
            ]],
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEFACADEBLIND, [
                'funcList' => Functions::CONTROLLINGTHEFACADEBLIND | Functions::CONTROLLINGTHEROLLERSHUTTER,
                'userConfig' => json_encode([
                    'tiltControlType' => 'STANDS_IN_POSITION_WHILE_TILTING',
                    'timeMargin' => -1,
                    'motorUpsideDown' => false,
                    'buttonsUpsideDown' => false,
                ]),
            ]],
            [ChannelType::SENSORNO, ChannelFunction::OPENINGSENSOR_GATEWAY],
            [ChannelType::SENSORNC, ChannelFunction::OPENINGSENSOR_DOOR],
            [ChannelType::THERMOMETERDS18B20, ChannelFunction::THERMOMETER],
            [ChannelType::ACTION_TRIGGER, ChannelFunction::ACTION_TRIGGER],
            [
                ChannelType::BRIDGE,
                ChannelFunction::CONTROLLINGTHEROLLERSHUTTER,
                ['funcList' => Functions::getAllFeaturesFlag(), 'flags' => Flags::AUTO_CALIBRATION_AVAILABLE],
            ],
            [ChannelType::IMPULSECOUNTER, ChannelFunction::IC_WATERMETER, ['flags' => Flags::RESET_COUNTERS_ACTION_AVAILABLE]],
            [ChannelType::ACTION_TRIGGER, ChannelFunction::ACTION_TRIGGER],
        ], self::DEVICE_FULL);
        $at = $device->getChannels()[10];
        $at->setParam1($device->getChannels()[4]->getId());
        $this->entityManager->persist($at);
        return $device;
    }

    public function createEveryFunctionDevice(
        Location $location,
        $name = 'ALL-IN-ONE MEGA DEVICE'
    ): IODevice {
        $functionableTypes = array_filter(ChannelType::values(), function (ChannelType $type) {
            return count(ChannelType::functions()[$type->getValue()] ?? []);
        });
        $channels = array_values(array_map(function (ChannelType $type) {
            return array_map(function (ChannelFunction $function) use ($type) {
                return [$type->getValue(), $function->getValue(), $this->getDefaultChannelConfig($function)];
            }, ChannelType::functions()[$type->getValue()]);
        }, $functionableTypes));
        $channels = call_user_func_array('array_merge', $channels);
        return $this->createDevice($name, $location, $channels, $name);
    }

    protected function createDeviceRgb(Location $location): IODevice {
        return $this->createDevice('RGB-801', $location, [
            [ChannelType::RGBLEDCONTROLLER, ChannelFunction::DIMMERANDRGBLIGHTING, ['flags' => ChannelFlags::RGBW_COMMANDS_SUPPORTED]],
            [ChannelType::RGBLEDCONTROLLER, ChannelFunction::RGBLIGHTING],
            [ChannelType::RGBLEDCONTROLLER, ChannelFunction::DIMMER_CCT_AND_RGB, ['funcList' => ChannelFlistRgbw::getAllFeaturesFlag()]],
        ], self::DEVICE_RGB);
    }

    private function createDeviceManyGates(Location $location) {
        $channels = [];
        for ($i = 0; $i < 10; $i++) {
            $channels[] = [
                ChannelType::RELAY,
                ChannelFunction::CONTROLLINGTHEGATE,
                ['funcList' => Functions::getAllFeaturesFlag()],
            ];
        }
        $channels[8][2]['conflictDetails'] = '{"missing": true}';
        $channels[3][2]['conflictDetails'] = '{"type": 2000}';
        return $this->createDevice('OH-MY-GATES. This device also has ridiculously long name!', $location, $channels, 'gatesDevice');
    }

    public function createDeviceHvac(Location $location) {
        $sampleQuarters1 = array_map(
            'intval',
            str_split(
                str_repeat(
                    str_repeat('0', 6 * 4) .
                    str_repeat('1', 2 * 4) .
                    str_repeat('3', 6 * 4) .
                    str_repeat('2', 2 * 4) .
                    str_repeat('1', 6 * 4) .
                    str_repeat('0', 2 * 4),
                    5
                ) . str_repeat(
                    str_repeat('0', 8 * 4 + 2) .
                    str_repeat('2', 12 * 4) .
                    str_repeat('4', 2 * 4) .
                    str_repeat('0', 4 + 2),
                    2
                )
            )
        );
        $sampleQuarters2 = array_map('intval', str_split(str_replace('4', '1', implode('', $sampleQuarters1))));
        $hvac = $this->createDevice('HVAC-Monster', $location, [
            [ChannelType::THERMOMETER, ChannelFunction::THERMOMETER],
            [ChannelType::HUMIDITYANDTEMPSENSOR, ChannelFunction::HUMIDITYANDTEMPERATURE],
            [
                ChannelType::HVAC,
                ChannelFunction::HVAC_THERMOSTAT,
                [
                    'funcList' => Functions::HVAC_THERMOSTAT | Functions::HVAC_DOMESTIC_HOT_WATER,
                    'flags' => Flags::RUNTIME_CHANNEL_CONFIG_UPDATE | Flags::HAS_EXTENDED_CHANNEL_STATE,
                    'properties' => json_encode([
                        'availableAlgorithms' => ['ON_OFF_SETPOINT_MIDDLE', 'ON_OFF_SETPOINT_AT_MOST', 'PID'],
                        'temperatures' => [
                            'roomMin' => 1000,
                            'roomMax' => 3900,
                            'auxMin' => 500,
                            'auxMax' => 5000,
                            'histeresisMin' => 100,
                            'histeresisMax' => 500,
                            'autoOffsetMin' => 100,
                            'autoOffsetMax' => 200,
                        ],
                        'localUILockingCapabilities' => ['FULL', 'TEMPERATURE'],
                    ]),
                    'userConfig' => json_encode([
                        'subfunction' => 'HEAT',
                        'mainThermometerChannelId' => null,
                        'auxThermometerChannelId' => null,
                        'usedAlgorithm' => 'ON_OFF_SETPOINT_MIDDLE',
                        'temperatureControlType' => 'ROOM_TEMPERATURE',
                        'temperatures' => [
                            'freezeProtection' => 1000,
                            'heatProtection' => 3300,
                            'histeresis' => 200,
                            'auxHisteresis' => 330,
                            'auxMinSetpoint' => 550,
                            'auxMaxSetpoint' => 4000,
                        ],
                        'weeklySchedule' => [
                            'programSettings' => [
                                '1' => ['mode' => 'HEAT', 'setpointTemperatureHeat' => 2400, 'setpointTemperatureCool' => 0],
                                '2' => ['mode' => 'HEAT', 'setpointTemperatureHeat' => 2100, 'setpointTemperatureCool' => 0],
                                '3' => ['mode' => 'HEAT', 'setpointTemperatureHeat' => 1800, 'setpointTemperatureCool' => 0],
                                '4' => ['mode' => 'HEAT', 'setpointTemperatureHeat' => 2800, 'setpointTemperatureCool' => 0],
                            ],
                            'quarters' => $sampleQuarters1,
                        ],
                        'altWeeklySchedule' => [
                            'programSettings' => [
                                '1' => ['mode' => 'COOL', 'setpointTemperatureHeat' => 0, 'setpointTemperatureCool' => 2400],
                                '2' => ['mode' => 'COOL', 'setpointTemperatureHeat' => 0, 'setpointTemperatureCool' => 2100],
                                '3' => ['mode' => 'COOL', 'setpointTemperatureHeat' => 0, 'setpointTemperatureCool' => 1800],
                                '4' => ['mode' => 'COOL', 'setpointTemperatureHeat' => 0, 'setpointTemperatureCool' => 2800],
                            ],
                            'quarters' => $sampleQuarters1,
                        ],
                    ]),
                ],
            ],
            [
                ChannelType::HVAC,
                ChannelFunction::HVAC_THERMOSTAT_HEAT_COOL,
                [
                    'funcList' => Functions::HVAC_THERMOSTAT_HEAT_COOL,
                    'properties' => json_encode([
                        'availableAlgorithms' => ['ON_OFF_SETPOINT_MIDDLE'],
                        'temperatures' => [
                            'roomMin' => 1100,
                            'roomMax' => 4000,
                            'auxMin' => 500,
                            'auxMax' => 5000,
                            'histeresisMin' => 100,
                            'histeresisMax' => 500,
                            'autoOffsetMin' => 100,
                            'autoOffsetMax' => 2000,
                        ],
                        'localUILockingCapabilities' => ['TEMPERATURE'],
                    ]),
                    'userConfig' => json_encode([
                        'mainThermometerChannelId' => null,
                        'auxThermometerChannelId' => null,
                        'auxThermometerType' => 'FLOOR',
                        'temperatureControlType' => 'NOT_SUPPORTED',
                        'antiFreezeAndOverheatProtectionEnabled' => true,
                        'auxMinMaxSetpointEnabled' => true,
                        'temperatureSetpointChangeSwitchesToManualMode' => true,
                        'usedAlgorithm' => 'ON_OFF_SETPOINT_MIDDLE',
                        'minOnTimeS' => 60,
                        'minOffTimeS' => 120,
                        'outputValueOnError' => 42,
                        'temperatures' => [
                            'freezeProtection' => 1100,
                            'eco' => 1800,
                            'comfort' => 2000,
                            'boost' => 2500,
                            'heatProtection' => 3300,
                            'histeresis' => 200,
                            'belowAlarm' => 1200,
                            'aboveAlarm' => 3600,
                            'auxMinSetpoint' => 1000,
                            'auxMaxSetpoint' => 2000,
                        ],
                        'weeklySchedule' => [
                            'programSettings' => [
                                '1' => ['mode' => 'HEAT', 'setpointTemperatureHeat' => 2100, 'setpointTemperatureCool' => 0],
                                '2' => ['mode' => 'COOL', 'setpointTemperatureHeat' => 0, 'setpointTemperatureCool' => 2400],
                                '3' => ['mode' => 'HEAT_COOL', 'setpointTemperatureHeat' => 1800, 'setpointTemperatureCool' => 2200],
                                '4' => ['mode' => 'NOT_SET', 'setpointTemperatureHeat' => 0, 'setpointTemperatureCool' => 0],
                            ],
                            'quarters' => $sampleQuarters2,
                        ],
                    ]),
                ],
            ],
            [
                ChannelType::HVAC,
                ChannelFunction::HVAC_DOMESTIC_HOT_WATER,
                [
                    'subDeviceId' => 1,
                    'funcList' => Functions::HVAC_THERMOSTAT_HEAT_COOL | Functions::HVAC_DOMESTIC_HOT_WATER |
                        Functions::HVAC_THERMOSTAT | Functions::HVAC_THERMOSTAT_DIFFERENTIAL,
                    'properties' => json_encode([
                        'availableAlgorithms' => ['ON_OFF_SETPOINT_MIDDLE', 'ON_OFF_SETPOINT_AT_MOST'],
                        'temperatures' => [
                            'roomMin' => 1000,
                            'roomMax' => 4000,
                            'auxMin' => 500,
                            'auxMax' => 5000,
                            'histeresisMin' => 100,
                            'histeresisMax' => 500,
                            'autoOffsetMin' => 100,
                            'autoOffsetMax' => 2000,
                        ],
                        'readOnlyConfigFields' => [
                            //"mainThermometerChannelId",
                            //"auxThermometerChannelId",
                            "binarySensorChannelId",
                            //"auxThermometerType",
                            //"antiFreezeAndOverheatProtectionEnabled",
                            "usedAlgorithm",
                            //"minOnTimeS",
                            //"minOffTimeS",
                            //"outputValueOnError",
                            "subfunction",
                            //"auxMinMaxSetpointEnabled",
                            //"useSeparateHeatCoolOutputs",
                            //"masterThermostatChannelId",
                            //"heatOrColdSourceSwitchChannelId",
                            //"pumpSwitchChannelId",
                            //"temperatureSetpointChangeSwitchesToManualMode",
                        ],
                        'hiddenConfigFields' => [
                            //"mainThermometerChannelId",
//                            "auxThermometerChannelId",
                            //"binarySensorChannelId",
                            //"auxThermometerType",
                            "antiFreezeAndOverheatProtectionEnabled",
                            //"usedAlgorithm",
                            //"minOnTimeS",
                            //"minOffTimeS",
                            //"outputValueOnError",
                            //"subfunction",
                            //"auxMinMaxSetpointEnabled",
                            //"useSeparateHeatCoolOutputs",
                            //"masterThermostatChannelId",
                            //"heatOrColdSourceSwitchChannelId",
                            "pumpSwitchChannelId",
                            //"temperatureSetpointChangeSwitchesToManualMode",
                        ],
                        'readOnlyTemperatureConfigFields' => [
                            //"freezeProtection",
                            "eco",
                            //"comfort",
                            //"boost",
                            //"heatProtection",
                            //"histeresis",
                            //"auxHisteresis",
                            //"belowAlarm",
                            //"aboveAlarm",
                            //"auxMinSetpoint",
                            //"auxMaxSetpoint",
                        ],
                        'hiddenTemperatureConfigFields' => [
                            //"freezeProtection",
                            //"eco",
                            "comfort",
                            //"boost",
                            //"heatProtection",
                            //"histeresis",
                            //"auxHisteresis",
                            //"belowAlarm",
                            //"aboveAlarm",
                            //"auxMinSetpoint",
                            //"auxMaxSetpoint",
                        ],
                    ]),
                    'userConfig' => json_encode([
                        'mainThermometerChannelId' => null,
                        'auxThermometerChannelId' => null,
                        'binarySensorChannelId' => null,
                        'usedAlgorithm' => 'ON_OFF_SETPOINT_AT_MOST',
                        'antiFreezeAndOverheatProtectionEnabled' => true,
                        'temperatures' => [
                            'freezeProtection' => 1100,
                            'eco' => 180000,
                            'comfort' => 2000,
                            'boost' => 2500,
                        ],
                        'weeklySchedule' => [
                            'programSettings' => [
                                '1' => ['mode' => 'HEAT', 'setpointTemperatureHeat' => 2400, 'setpointTemperatureCool' => 0],
                                '2' => ['mode' => 'HEAT', 'setpointTemperatureHeat' => 2100, 'setpointTemperatureCool' => 0],
                                '3' => ['mode' => 'HEAT', 'setpointTemperatureHeat' => 1800, 'setpointTemperatureCool' => 0],
                                '4' => ['mode' => 'NOT_SET', 'setpointTemperatureHeat' => 2200, 'setpointTemperatureCool' => 0],
                            ],
                            'quarters' => $sampleQuarters2,
                        ],
                    ]),
                    'flags' => Flags::BATTERY_COVER_AVAILABLE,
                ],
            ],
            [ChannelType::SENSORNO, ChannelFunction::HOTELCARDSENSOR, ['subDeviceId' => 1]],
            [ChannelType::SENSORNO, ChannelFunction::NONE],
            [ChannelType::THERMOSTATHEATPOLHOMEPLUS, ChannelFunction::THERMOSTATHEATPOLHOMEPLUS],
            [ChannelType::RELAY, ChannelFunction::PUMPSWITCH],
            [ChannelType::RELAY, ChannelFunction::HEATORCOLDSOURCESWITCH],
            [ChannelType::RELAY, ChannelFunction::PUMPSWITCH],
        ], '');
        $channels = $hvac->getChannels();
        $channels[2]->setUserConfigValue('mainThermometerChannelId', $channels[1]->getId());
        $channels[3]->setUserConfigValue('mainThermometerChannelId', $channels[0]->getId());
        $channels[3]->setUserConfigValue('auxThermometerChannelId', $channels[1]->getId());
        $channels[4]->setUserConfigValue('binarySensorChannelId', $channels[5]->getId());
        AnyFieldSetter::set($hvac, [
            'userConfig' => json_encode([
                'statusLed' => 'OFF_WHEN_CONNECTED',
                'screenBrightness' => ['level' => 13],
                'buttonVolume' => 14,
                'userInterface' => ['disabled' => false],
                'automaticTimeSync' => false,
                'powerStatusLed' => 'DISABLED',
                'homeScreen' => ['content' => 'TEMPERATURE', 'offDelay' => 0, 'offDelayType' => 'ALWAYS_ENABLED'],
                'firmwareUpdatePolicy' => 'DISABLED',
                'thermalProtection' => ['threshold' => 650, 'enabled' => true],
                'inputActivation' => 'GND',
            ]),
            'properties' => json_encode([
                'homeScreenContentAvailable' => [
                    'NONE', 'TEMPERATURE', 'HUMIDITY', 'TIME', 'TIME_DATE', 'TEMPERATURE_TIME', 'MAIN_AND_AUX_TEMPERATURE',
                ],
                'thermalProtection' => ['minThreshold' => 400, 'maxThreshold' => 900, 'disableAllowed' => true],
                'inputActivationAvailable' => ['GND', 'VCC', 'GND_OR_VCC'],
            ]),
            'flags' => IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION | IoDeviceFlags::SUPLAN_SUPPORTED,
        ]);
        $this->entityManager->persist($hvac);
        $state = new ChannelState($hvac->getChannels()[3]);
        EntityUtils::setField($state, 'state', '{"batteryPowered": true}');
        $this->entityManager->persist($state);
        $this->entityManager->persist(AnyFieldSetter::set(new SubDevice(), [
            'id' => 1,
            'device' => $hvac,
            'regDate' => new DateTime(),
            'name' => 'Thermostat with hotel card sensor',
            'softwareVersion' => '2.' . random_int(0, 50),
            'productCode' => strtoupper($this->faker->randomLetter() . $this->faker->randomLetter()),
            'serialNumber' => $this->faker->uuid(),
        ]));
        return $hvac;
    }

    public function createDeviceGeneralPurposeMeasurement(Location $location) {
        $device = $this->createDevice('Measurement Freak', $location, [
            [
                ChannelType::GENERAL_PURPOSE_MEASUREMENT,
                ChannelFunction::GENERAL_PURPOSE_MEASUREMENT,
                [
                    'caption' => 'KPOP',
                    'properties' => json_encode([
                        'defaultValueDivider' => 78,
                        'defaultValueMultiplier' => 910,
                        'defaultValueAdded' => 1112,
                        'defaultValuePrecision' => 4,
                        'defaultUnitBeforeValue' => 'XCVB',
                        'defaultUnitAfterValue' => 'GHJK',
                    ]),
                    'userConfig' => json_encode([
                        'valueDivider' => 12,
                        'valueMultiplier' => 34,
                        'valueAdded' => 56,
                        'valuePrecision' => 2,
                        'refreshIntervalMs' => 2000,
                        'unitBeforeValue' => 'ABCD',
                        'unitAfterValue' => 'EFGH',
                        'noSpaceAfterValue' => false,
                        'keepHistory' => true,
                        'chartType' => 'CANDLE',
                    ]),
                ],
            ],
            [
                ChannelType::GENERAL_PURPOSE_METER,
                ChannelFunction::GENERAL_PURPOSE_METER,
                [
                    'caption' => 'KLOP rosnący',
                    'properties' => json_encode([
                        'defaultValueDivider' => 78,
                        'defaultValueMultiplier' => 910,
                        'defaultValueAdded' => 1112,
                        'defaultValuePrecision' => 4,
                        'defaultUnitBeforeValue' => 'XCVB',
                        'defaultUnitAfterValue' => 'GHJK',
                    ]),
                    'userConfig' => json_encode([
                        'valueDivider' => 0,
                        'valueMultiplier' => 34,
                        'valueAdded' => 56,
                        'valuePrecision' => 3,
                        'refreshIntervalMs' => 3000,
                        'unitBeforeValue' => 'ABCD',
                        'unitAfterValue' => 'EFGH',
                        'noSpaceAfterValue' => false,
                        'keepHistory' => true,
                        'chartType' => 'BAR',
                        'includeValueAddedInHistory' => true,
                        'fillMissingData' => true,
                        'counterType' => 'ALWAYS_INCREMENT',
                    ]),
                    'flags' => Flags::RESET_COUNTERS_ACTION_AVAILABLE,
                ],
            ],
            [
                ChannelType::GENERAL_PURPOSE_METER,
                ChannelFunction::GENERAL_PURPOSE_METER,
                [
                    'caption' => 'KLOP malejący',
                    'properties' => json_encode([
                        'defaultValueDivider' => 1,
                        'defaultValueMultiplier' => 1,
                        'defaultValueAdded' => 0,
                        'defaultValuePrecision' => 0,
                        'defaultUnitBeforeValue' => '',
                        'defaultUnitAfterValue' => 'ciastek',
                    ]),
                    'userConfig' => json_encode([
                        'valueDivider' => 1,
                        'valueMultiplier' => 1,
                        'valueAdded' => 0,
                        'valuePrecision' => 0,
                        'refreshIntervalMs' => 4000,
                        'unitBeforeValue' => '',
                        'unitAfterValue' => 'ciastek',
                        'noSpaceAfterValue' => false,
                        'keepHistory' => true,
                        'chartType' => 'LINEAR',
                        'includeValueAddedInHistory' => true,
                        'fillMissingData' => true,
                        'counterType' => 'ALWAYS_DECREMENT',
                    ]),
                ],
            ],
        ], self::DEVICE_MEASUREMENTS);
        $this->entityManager->persist($device);
        return $device;
    }

    public function createDeviceGateway(Location $location) {
        $device = $this->createDevice('GATEWAY-JEJ', $location, [
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH, ['funcList' => Functions::LIGHTSWITCH | Functions::POWERSWITCH]],
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH, [
                'funcList' => Functions::LIGHTSWITCH | Functions::POWERSWITCH,
                'subDeviceId' => 1,
                'flags' => Flags::IDENTIFY_SUBDEVICE_AVAILABLE | Flags::RESTART_SUBDEVICE_AVAILABLE,
            ]],
            [ChannelType::THERMOMETERDS18B20, ChannelFunction::THERMOMETER, ['subDeviceId' => 1]],
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH, [
                'funcList' => Functions::LIGHTSWITCH | Functions::POWERSWITCH,
                'subDeviceId' => 2,
                'flags' => Flags::RESTART_SUBDEVICE_AVAILABLE,
            ]],
            [ChannelType::THERMOMETERDS18B20, ChannelFunction::THERMOMETER, ['subDeviceId' => 2]],
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEGATE, ['funcList' => Functions::getAllFeaturesFlag(), 'subDeviceId' => 3]],
            [ChannelType::SENSORNO, ChannelFunction::NONE, ['subDeviceId' => 3]],
            [ChannelType::SENSORNO, ChannelFunction::NONE, ['subDeviceId' => 3]],
            [ChannelType::THERMOMETERDS18B20, ChannelFunction::THERMOMETER, ['subDeviceId' => 4]],
            [ChannelType::THERMOMETERDS18B20, ChannelFunction::THERMOMETER, ['subDeviceId' => 4]],
            [
                ChannelType::HVAC,
                ChannelFunction::HVAC_THERMOSTAT,
                [
                    'subDeviceId' => 4,
                    'funcList' => Functions::HVAC_THERMOSTAT,
                    'properties' => json_encode(['readOnlyConfigFields' => ['auxThermometerChannelId']]),
                    'userConfig' => json_encode(['mainThermometerChannelId' => null, 'auxThermometerChannelId' => null]),
                ],
            ],
            [
                ChannelType::HVAC,
                ChannelFunction::HVAC_THERMOSTAT,
                [
                    'subDeviceId' => 4,
                    'funcList' => Functions::HVAC_THERMOSTAT,
                    'properties' => json_encode(['readOnlyConfigFields' => ['auxThermometerChannelId']]),
                    'userConfig' => json_encode(['mainThermometerChannelId' => null, 'auxThermometerChannelId' => null]),
                ],
            ],
            [
                ChannelType::HVAC,
                ChannelFunction::HVAC_THERMOSTAT,
                [
                    'subDeviceId' => 4,
                    'funcList' => Functions::HVAC_THERMOSTAT,
                    'properties' => json_encode(['readOnlyConfigFields' => ['auxThermometerChannelId']]),
                    'userConfig' => json_encode(['mainThermometerChannelId' => null, 'auxThermometerChannelId' => null]),
                ],
            ],
            [
                ChannelType::HVAC,
                ChannelFunction::HVAC_THERMOSTAT,
                [
                    'subDeviceId' => 4,
                    'funcList' => Functions::HVAC_THERMOSTAT,
                    'properties' => json_encode(['readOnlyConfigFields' => ['auxThermometerChannelId']]),
                    'userConfig' => json_encode(['mainThermometerChannelId' => null, 'auxThermometerChannelId' => null]),
                ],
            ],
        ]);
        $channels = $device->getChannels();
        foreach ([10, 11, 12, 13] as $channelNumber) {
            $channels[$channelNumber]->setUserConfigValue('mainThermometerChannelId', $channels[8]->getId());
            $channels[$channelNumber]->setUserConfigValue('auxThermometerChannelId', $channels[9]->getId());
        }
        AnyFieldSetter::set($device, [
            'flags' => IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION
                | IoDeviceFlags::BLOCK_ADDING_CHANNELS_AFTER_DELETION
                | IoDeviceFlags::IDENTIFY_DEVICE_AVAILABLE
                | IoDeviceFlags::PAIRING_SUBDEVICES_AVAILABLE,
        ]);
        $this->entityManager->persist($device);
        $this->entityManager->persist(AnyFieldSetter::set(new SubDevice(), [
            'id' => 1,
            'device' => $device,
            'regDate' => new DateTime(),
            'name' => 'My Cool Subdevice',
            'softwareVersion' => '2.' . random_int(0, 50),
            'productCode' => strtoupper($this->faker->randomLetter() . $this->faker->randomLetter()),
            'serialNumber' => $this->faker->uuid(),
        ]));
        $this->entityManager->persist(AnyFieldSetter::set(new SubDevice(), [
            'id' => 3,
            'device' => $device,
            'regDate' => new DateTime(),
            'name' => 'Two Channels Subdeivce',
            'softwareVersion' => '3.' . random_int(0, 50),
            'productCode' => strtoupper($this->faker->randomLetter() . $this->faker->randomLetter()),
            'serialNumber' => $this->faker->uuid(),
        ]));
        $this->entityManager->persist(AnyFieldSetter::set(new SubDevice(), [
            'id' => 4,
            'device' => $device,
            'regDate' => new DateTime(),
            'name' => 'Floor Heating Controller',
            'softwareVersion' => '6.' . random_int(0, 50),
            'productCode' => strtoupper($this->faker->randomLetter() . $this->faker->randomLetter()),
            'serialNumber' => $this->faker->uuid(),
        ]));
        $this->entityManager->persist($device);
        return $device;
    }

    public function createDeviceSeptic(Location $location) {
        $device = $this->createDevice('SEPTIC-DEVICE', $location, [
            [
                ChannelType::CONTAINER,
                ChannelFunction::SEPTIC_TANK,
                [
                    'userConfig' => json_encode([
                        'warningAboveLevel' => 75,
                        'alarmAboveLevel' => 95,
                        'warningBelowLevel' => 25,
                        'alarmBelowLevel' => 15,
                        'muteAlarmSoundWithoutAdditionalAuth' => false,
                    ]),
                    'flags' => Flags::HAS_EXTENDED_CHANNEL_STATE,
                ],
            ],
            [ChannelType::SENSORNO, ChannelFunction::CONTAINER_LEVEL_SENSOR, ['flags' => Flags::HAS_EXTENDED_CHANNEL_STATE]],
            [ChannelType::SENSORNO, ChannelFunction::CONTAINER_LEVEL_SENSOR],
            [ChannelType::SENSORNO, ChannelFunction::CONTAINER_LEVEL_SENSOR],
            [ChannelType::SENSORNO, ChannelFunction::CONTAINER_LEVEL_SENSOR],
            [ChannelType::SENSORNO, ChannelFunction::CONTAINER_LEVEL_SENSOR],
            [ChannelType::SENSORNO, ChannelFunction::CONTAINER_LEVEL_SENSOR],
            [ChannelType::SENSORNO, ChannelFunction::CONTAINER_LEVEL_SENSOR],
            [ChannelType::SENSORNO, ChannelFunction::CONTAINER_LEVEL_SENSOR, ['subDeviceId' => 11]],
            [ChannelType::SENSORNO, ChannelFunction::CONTAINER_LEVEL_SENSOR, ['subDeviceId' => 11]],
            [ChannelType::SENSORNO, ChannelFunction::CONTAINER_LEVEL_SENSOR, ['subDeviceId' => 11]],
            [
                ChannelType::VALVEOPENCLOSE,
                ChannelFunction::VALVEOPENCLOSE,
                [
                    'userConfig' => json_encode([
                        'closeValveOnFloodType' => 'ALWAYS',
                    ]),
                    'flags' => Flags::FLOOD_SENSORS_SUPPORTED | Flags::VALVE_MOTOR_ALARM_SUPPORTED,
                ],
            ],
            [ChannelType::SENSORNO, ChannelFunction::FLOOD_SENSOR],
            [ChannelType::SENSORNO, ChannelFunction::FLOOD_SENSOR],
            [ChannelType::SENSORNO, ChannelFunction::FLOOD_SENSOR],
            [ChannelType::SENSORNO, ChannelFunction::FLOOD_SENSOR],
            [ChannelType::SENSORNO, ChannelFunction::FLOOD_SENSOR],
            [ChannelType::SENSORNO, ChannelFunction::FLOOD_SENSOR],
            [ChannelType::SENSORNO, ChannelFunction::FLOOD_SENSOR],
            [ChannelType::SENSORNO, ChannelFunction::FLOOD_SENSOR, ['subDeviceId' => 23]],
            [ChannelType::SENSORNO, ChannelFunction::FLOOD_SENSOR, ['subDeviceId' => 23]],
            [ChannelType::SENSORNO, ChannelFunction::FLOOD_SENSOR, ['subDeviceId' => 23]],
            [
                ChannelType::CONTAINER,
                ChannelFunction::WATER_TANK,
                [
                    'caption' => 'Full fill level tank',
                    'userConfig' => json_encode([
                        'warningAboveLevel' => 80,
                        'alarmAboveLevel' => 99,
                        'warningBelowLevel' => 40,
                        'alarmBelowLevel' => 33,
                        'muteAlarmSoundWithoutAdditionalAuth' => false,
                    ]),
                    'flags' => Flags::TANK_FILL_LEVEL_REPORTING_IN_FULL_RANGE,
                ],
            ],
        ]);
        $channels = $device->getChannels();
        $channels[0]->setUserConfigValue('sensors', [
            ['channelId' => $channels[1]->getId(), 'fillLevel' => 75],
            ['channelId' => $channels[2]->getId(), 'fillLevel' => 95],
            ['channelId' => $channels[3]->getId(), 'fillLevel' => 25],
            ['channelId' => $channels[4]->getId(), 'fillLevel' => 15],
        ]);
        $channels[22]->setUserConfigValue('sensors', [
            ['channelId' => $channels[1]->getId(), 'fillLevel' => 20],
        ]);
        $channels[11]->setUserConfigValue('floodSensorChannelIds', [
            $channels[12]->getId(), $channels[13]->getId(), $channels[14]->getId(),
        ]);
        $this->entityManager->persist(AnyFieldSetter::set(new SubDevice(), [
            'id' => 23,
            'device' => $device,
            'regDate' => new DateTime(),
            'name' => 'Flood sensor sub device',
            'softwareVersion' => '6.' . random_int(0, 50),
            'productCode' => strtoupper($this->faker->randomLetter() . $this->faker->randomLetter()),
            'serialNumber' => $this->faker->uuid(),
        ]));
        AnyFieldSetter::set($device, [
            'flags' => IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION | IoDeviceFlags::SUPLAN_SUPPORTED,
            'userConfig' => json_encode([
                'buttonVolume' => 33,
                'automaticTimeSync' => true,
                'firmwareUpdatePolicy' => 'FORCED_OFF',
            ]),
        ]);
        $this->entityManager->persist($device);
        return $device;
    }

    private function createDeviceSupLanGate(Location $location): IODevice {
        $device = $this->createDevice('SupLAN Gate', $location, [
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEGATE, ['funcList' => Functions::getAllFeaturesFlag()]],
            [ChannelType::SENSORNO, ChannelFunction::OPENINGSENSOR_GATEWAY],
            [ChannelType::THERMOMETERDS18B20, ChannelFunction::THERMOMETER],
            [ChannelType::SENSORNO, ChannelFunction::FLOOD_SENSOR],
            [ChannelType::RELAY, ChannelFunction::PUMPSWITCH],
            [ChannelType::RELAY, ChannelFunction::HEATORCOLDSOURCESWITCH],
            [
                ChannelType::VALVEOPENCLOSE,
                ChannelFunction::VALVEOPENCLOSE,
                ['flags' => Flags::FLOOD_SENSORS_SUPPORTED | Flags::VALVE_MOTOR_ALARM_SUPPORTED],
            ],
        ], self::DEVICE_SUPLAN_GATE);
        AnyFieldSetter::set($device, [
            'flags' => $device->getFlagsInt() | IoDeviceFlags::SUPLAN_SUPPORTED,
        ]);
        $this->entityManager->persist($device);
        return $device;
    }

    private function createResourceAccessExamples(IODevice $suplanGate, IODevice $hvac, IODevice $septic): void {
        $this->createManualResourceAccessExample(
            $suplanGate,
            $suplanGate->getChannels()[2],
            $hvac,
            SupLanAclStatus::PENDING,
            SupLanAclPermissions::READ,
            null
        );
        $this->createManualResourceAccessExample(
            $hvac,
            $hvac->getChannels()[0],
            $septic,
            SupLanAclStatus::REJECTED,
            SupLanAclPermissions::READ,
            new DateTime('-1 day')
        );

        $gateChannel = $suplanGate->getChannels()[0];
        $this->createManualResourceAccessExample(
            $suplanGate,
            $gateChannel,
            $hvac,
            SupLanAclStatus::ACCEPTED,
            SupLanAclPermissions::READ,
            new DateTime('-12 hours')
        );
        $this->createManualResourceAccessExample(
            $suplanGate,
            $gateChannel,
            $hvac,
            SupLanAclStatus::PENDING,
            SupLanAclPermissions::CONTROL,
            null,
            true
        );
        $this->createManualResourceAccessExample(
            $suplanGate,
            $gateChannel,
            $septic,
            SupLanAclStatus::REJECTED,
            SupLanAclPermissions::CONTROL,
            new DateTime('-6 hours'),
            true
        );

        /** @var IODevice $sonoff */
        $sonoff = $this->getReference(self::DEVICE_SONOFF, IODevice::class);
        AnyFieldSetter::set($sonoff, [
            'flags' => $sonoff->getFlagsInt() | IoDeviceFlags::SUPLAN_SUPPORTED,
        ]);
        $this->entityManager->persist($sonoff);
        $actionChannel = $sonoff->getChannels()[2];
        $this->createManualResourceAccessExample(
            $sonoff,
            $actionChannel,
            $hvac,
            SupLanAclStatus::PENDING,
            SupLanAclPermissions::ACTION,
            null,
            true
        );
        $this->createManualResourceAccessExample(
            $sonoff,
            $actionChannel,
            $septic,
            SupLanAclStatus::REJECTED,
            SupLanAclPermissions::READ | SupLanAclPermissions::ACTION,
            new DateTime('-3 hours'),
            true
        );
    }

    private function createManualResourceAccessExample(
        IODevice $sourceDevice,
        IODeviceChannel $sourceChannel,
        IODevice $destinationDevice,
        int $status,
        int $permissions,
        ?DateTime $decidedAt,
        bool $peerRequested = false
    ): void {
        $entry = AnyFieldSetter::set(new SupLanAcl(), [
            'user' => $sourceDevice->getUser(),
            'sourceDevice' => $sourceDevice,
            'sourceChannel' => $sourceChannel,
            'destinationDevice' => $destinationDevice,
            'origin' => SupLanAclOrigin::MANUAL,
            'configurationChannel' => null,
            'configurationKey' => null,
            'bindingTargetChannel' => null,
            'permissions' => $permissions,
            'status' => $status,
            'peerRequested' => $peerRequested,
            'sourceType' => $sourceChannel->getType()->getId(),
            'sourceFunction' => $sourceChannel->getFunction()->getId(),
            'revision' => $decidedAt ? 2 : 1,
            'createdAt' => new DateTime('-2 days'),
            'decidedAt' => $decidedAt,
            'openRequest' => $status === SupLanAclStatus::ACCEPTED ? null : true,
        ]);
        $this->entityManager->persist($entry);
    }

    public function createDeviceModbus(Location $location): IODevice {
        $device = $this->createDevice('MODBUS-DEVICE', $location, [
            [ChannelType::ELECTRICITYMETER, ChannelFunction::ELECTRICITYMETER],
        ]);
        // https://github.com/SUPLA/supla-cloud/issues/973#issuecomment-2824769139
        // @codingStandardsIgnoreStart
        AnyFieldSetter::set($device, [
            'flags' => IoDeviceFlags::AUTOMATIC_FIRMWARE_UPDATE_SUPPORTED | IoDeviceFlags::FACTORY_RESET_SUPPORTED | IoDeviceFlags::SET_CFG_MODE_PASSWORD_SUPPORTED,
            'userConfig' => '{"modbus": {"role": "MASTER", "modbusAddress": 1, "slaveTimeoutMs": 0, "serial": {"mode": "RTU", "baudrate": 19200, "stopBits": "ONE"}, "network": {"mode": "TCP", "port": 502}}}',
            'properties' => '{"modbus": {"availableProtocols": ["MASTER","SLAVE","RTU","ASCII","TCP","UDP"], "availableBaudrates": [4800,9600,19200,38400,57600,115200], "availableStopbits": ["ONE", "ONE_AND_HALF", "TWO"]}}',
        ]);
        // @codingStandardsIgnoreEnd
        $this->entityManager->persist($device);
        return $device;
    }

    public function createDeviceLocked(Location $location): IODevice {
        $device = $this->createDevice('LOCKED-DEVICE', $location, [
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH, ['funcList' => Functions::LIGHTSWITCH | Functions::POWERSWITCH]],
            [ChannelType::THERMOMETERDS18B20, ChannelFunction::THERMOMETER],
        ]);
        AnyFieldSetter::set($device, ['flags' => IoDeviceFlags::DEVICE_LOCKED | IoDeviceFlags::ENTER_CONFIGURATION_MODE_AVAILABLE]);
        $this->entityManager->persist($device);
        $this->entityManager->flush();
        return $device;
    }

    private function createDevice(string $name, Location $location, array $channelTypes, string $registerAs = ''): IODevice {
        $device = new IODevice();
        AnyFieldSetter::set($device, [
            'name' => $name,
            'guid' => random_int(0, 9999999),
            'regDate' => new DateTime(),
            'lastConnected' => new DateTime(),
            'regIpv4' => implode('.', [random_int(0, 255), random_int(0, 255), random_int(0, 255), random_int(0, 255)]),
            'softwareVersion' => '2.' . random_int(0, 50),
            'protocolVersion' => '2.' . random_int(0, 50),
            'location' => $location,
            'user' => $location->getUser(),
            'flags' => IoDeviceFlags::ENTER_CONFIGURATION_MODE_AVAILABLE
                | IoDeviceFlags::SLEEP_MODE_ENABLED
                | IoDeviceFlags::REMOTE_RESTART_AVAILABLE,
            'userConfig' => '{"statusLed": "ON_WHEN_CONNECTED"}',
        ]);
        $this->entityManager->persist($device);
        $this->entityManager->flush();
        foreach ($channelTypes as $channelNumber => $channelData) {
            $channel = new IODeviceChannel();
            if ($this->faker->boolean()) {
                $channel->setCaption($this->faker->sentence(3));
            }
            AnyFieldSetter::set($channel, [
                'iodevice' => $device,
                'user' => $location->getUser(),
                'type' => $channelData[0],
                'function' => $channelData[1],
                'channelNumber' => $channelNumber,
            ]);
            if (isset($channelData[2])) {
                AnyFieldSetter::set($channel, $channelData[2]);
            }
            $this->setChannelProperties($channel);
            $this->entityManager->persist($channel);
            $this->entityManager->flush();
        }
        $this->entityManager->refresh($device);
        if ($registerAs && $this->referenceRepository) {
            $this->setReference($registerAs, $device);
        }
        return $device;
    }

    private function setChannelProperties(IODeviceChannel $channel) {
        $channelProperties = [];
        switch ($channel->getType()->getId()) {
            case ChannelType::ACTION_TRIGGER:
                $possibleTriggers = ['TURN_ON', 'TURN_OFF', 'TOGGLE_X1', 'TOGGLE_X2', 'TOGGLE_X3', 'TOGGLE_X4', 'TOGGLE_X5',
                    'HOLD', 'SHORT_PRESS_X1', 'SHORT_PRESS_X2', 'SHORT_PRESS_X3', 'SHORT_PRESS_X4', 'SHORT_PRESS_X5'];
                $possibleTriggersForChannel = $this->faker->randomElements($possibleTriggers, $this->faker->numberBetween(1, 5));
                $channelProperties = ['actionTriggerCapabilities' => $possibleTriggersForChannel];
                break;
            case ChannelType::ELECTRICITYMETER:
                $possibleCounters = ['forwardActiveEnergy', 'reverseActiveEnergy', 'forwardReactiveEnergy', 'reverseReactiveEnergy',
                    'forwardActiveEnergyBalanced', 'reverseActiveEnergyBalanced'];
                $numberOfCounters = $this->faker->numberBetween(2, count($possibleCounters));
                $countersAvailable = $this->faker->randomElements($possibleCounters, $numberOfCounters);
                $channelProperties['countersAvailable'] = $countersAvailable;
                $channelProperties['availableCTTypes'] = ["100A_33mA", "200A_66mA", "400A_133mA"];
                $channelProperties['availablePhaseLedTypes'] = [
                    "OFF", "VOLTAGE_PRESENCE", "VOLTAGE_PRESENCE_INVERTED", "VOLTAGE_LEVEL", "POWER_ACTIVE_DIRECTION",
                ];
                break;
            case ChannelType::IMPULSECOUNTER:
                $channelProperties['ocr'] = [
                    'authKey' => 'aaabbbccc',
                    'availableLightingModes' => ['OFF', 'AUTO', 'ALWAYS_ON'],
                ];
                break;
        }
        if ($channelProperties) {
            EntityUtils::setField($channel, 'properties', json_encode($channelProperties));
        }
    }

    private function getDefaultChannelConfig(ChannelFunction $function): array {
        $configs = [
            ChannelFunction::VERTICAL_BLIND => [
                'funcList' => Functions::CONTROLLINGTHEFACADEBLIND | Functions::VERTICAL_BLIND,
                'userConfig' => json_encode([
                    'tiltControlType' => 'STANDS_IN_POSITION_WHILE_TILTING',
                    'timeMargin' => -1,
                    'motorUpsideDown' => false,
                    'buttonsUpsideDown' => false,
                ]),
            ],
            ChannelFunction::PROJECTOR_SCREEN => [
                'funcList' => Functions::PROJECTOR_SCREEN | Functions::TERRACE_AWNING,
                'flags' => Flags::RECALIBRATE_ACTION_AVAILABLE | Flags::ROLLER_SHUTTER_STEP_BY_STEP_ACTIONS | Flags::AUTO_CALIBRATION_AVAILABLE,
                'userConfig' => json_encode([
                    'timeMargin' => -1,
                    'buttonsUpsideDown' => false,
                ]),
            ],
            ChannelFunction::VALVEOPENCLOSE => [
                'userConfig' => json_encode([
                    'closeValveOnFloodType' => 1,
                ]),
            ],
            ChannelFunction::BINARY_SENSOR => [
                'userConfig' => json_encode([
                    'filteringTimeMs' => 30,
                    'timeout' => 1,
                ]),
            ],
            ChannelFunction::MOTION_SENSOR => [
                'userConfig' => json_encode([
                    'sensitivity' => 30,
                    'timeout' => 10,
                ]),
            ],
        ];
        return $configs[$function->getId()] ?? [];
    }
}
