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

namespace SuplaBundle\Migrations\Migration;

use App\Enums\ChannelFunction;
use App\Migrations\NoWayBackMigration;

/**
 * Convert HVAC, container and valve sensor channel numbers to channel IDs.
 */
class Version20261204143358 extends NoWayBackMigration {
    private const FIELDS = [
        'mainThermometer', 'auxThermometer', 'binarySensor',
        'masterThermostat', 'pumpSwitch', 'heatOrColdSourceSwitch',
    ];

    public function migrate() {
        $lastId = 0;
        $functions = implode(',', [
            ChannelFunction::HVAC_THERMOSTAT,
            ChannelFunction::HVAC_THERMOSTAT_HEAT_COOL,
            ChannelFunction::HVAC_THERMOSTAT_DIFFERENTIAL,
            ChannelFunction::HVAC_DOMESTIC_HOT_WATER,
            ChannelFunction::CONTAINER,
            ChannelFunction::SEPTIC_TANK,
            ChannelFunction::WATER_TANK,
            ChannelFunction::VALVEOPENCLOSE,
        ]);
        do {
            $channels = $this->getConnection()->fetchAllAssociative(
                'SELECT id, iodevice_id, user_id, func, user_config, properties FROM supla_dev_channel '
                . "WHERE id > ? AND func IN ($functions) ORDER BY id LIMIT 100",
                [$lastId]
            );
            foreach ($channels as $channel) {
                $lastId = (int)$channel['id'];
                $kind = match ((int)$channel['func']) {
                    ChannelFunction::CONTAINER, ChannelFunction::SEPTIC_TANK, ChannelFunction::WATER_TANK => 'container',
                    ChannelFunction::VALVEOPENCLOSE => 'valve',
                    default => 'HVAC',
                };
                $changes = [];
                if ($channel['user_config'] !== null) {
                    if (!(json_decode($channel['user_config']) instanceof \stdClass)) {
                        $this->log("Skipping malformed $kind user_config.", ['channelId' => $lastId]);
                    }
                    $resolveNumber = function (int $deviceId, int $userId, int $number): ?int {
                        $ids = $this->getConnection()->fetchFirstColumn(
                            'SELECT id FROM supla_dev_channel WHERE iodevice_id=? AND user_id=? AND channel_number=?',
                            [$deviceId, $userId, $number]
                        );
                        return count($ids) === 1 ? (int)$ids[0] : null;
                    };
                    $resolve = fn(int $number) => $resolveNumber((int)$channel['iodevice_id'], (int)$channel['user_id'], $number);
                    $reportIssue = function (string $reason, $value, int $slot) use ($lastId, $kind): void {
                        $this->log("Invalid historical $kind reference.", [
                            'channelId' => $lastId, 'slot' => $slot, 'number' => $value, 'reason' => $reason,
                        ]);
                    };
                    $config = match ($kind) {
                        'container' => self::convertContainerConfig(
                            $channel['user_config'],
                            (int)$channel['iodevice_id'],
                            (int)$channel['user_id'],
                            $resolveNumber,
                            $reportIssue
                        ),
                        'valve' => self::convertValveConfig($channel['user_config'], $resolve, $reportIssue),
                        default => self::convertConfig(
                            $channel['user_config'],
                            $lastId,
                            function (int $number) use ($resolve, $lastId): ?int {
                                $id = $resolve($number);
                                if ($id === null) {
                                    $this->log('Unresolved historical HVAC reference.', ['channelId' => $lastId, 'number' => $number]);
                                }
                                return $id;
                            },
                            function (string $field, $value) use ($lastId): void {
                                $this->log('Invalid historical HVAC reference.', ['channelId' => $lastId, 'field' => $field, 'value' => $value]);
                            }
                        ),
                    };
                    if ($config !== $channel['user_config']) {
                        $changes['user_config'] = $config;
                    }
                }
                if ($channel['properties'] !== null) {
                    if (!(json_decode($channel['properties']) instanceof \stdClass)) {
                        $this->log("Skipping malformed $kind properties.", ['channelId' => $lastId]);
                    }
                    $properties = match ($kind) {
                        'container' => self::convertContainerProperties($channel['properties']),
                        'valve' => self::convertValveProperties($channel['properties']),
                        default => self::convertProperties($channel['properties']),
                    };
                    if ($properties !== $channel['properties']) {
                        $changes['properties'] = $properties;
                    }
                }
                if ($changes) {
                    $assignments = array_map(fn($column) => $column . '=:' . $column, array_keys($changes));
                    $this->addSql(
                        'UPDATE supla_dev_channel SET ' . implode(',', $assignments) . ' WHERE id=:id',
                        array_merge($changes, ['id' => $lastId])
                    );
                }
            }
        } while (count($channels) === 100);
    }

    public static function convertValveConfig(string $json, callable $resolveNumber, ?callable $reportIssue = null): string {
        $config = json_decode($json);
        if (!$config instanceof \stdClass || !property_exists($config, 'sensorChannelNumbers')) {
            return $json;
        }

        if (!property_exists($config, 'floodSensorChannelIds')) {
            $numbers = $config->sensorChannelNumbers;
            if (is_array($numbers)) {
                $config->floodSensorChannelIds = [];
                foreach ($numbers as $slot => $number) {
                    if ($number === null) {
                        $config->floodSensorChannelIds[] = null;
                        continue;
                    }
                    if (!is_int($number) || $number < 0 || $number > 127) {
                        $reportIssue && $reportIssue('invalid_number', $number, $slot);
                        $config->floodSensorChannelIds[] = null;
                        continue;
                    }
                    $channelId = $resolveNumber($number);
                    if (!is_int($channelId) || $channelId <= 0) {
                        $reportIssue && $reportIssue('unresolved_number', $number, $slot);
                        $channelId = null;
                    }
                    $config->floodSensorChannelIds[] = $channelId;
                }
            } else {
                $reportIssue && $reportIssue('malformed_sensor_list', $numbers, -1);
                $config->floodSensorChannelIds = [];
            }
        }
        unset($config->sensorChannelNumbers);

        return json_encode($config, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    public static function convertValveProperties(string $json): string {
        return self::renameProtectedFields($json, ['sensorChannelNumbers' => 'floodSensorChannelIds']);
    }

    public static function convertConfig(string $json, int $channelId, callable $resolveNumber, ?callable $reportInvalid = null): string {
        $config = json_decode($json);
        if (!$config instanceof \stdClass) {
            return $json;
        }
        $changed = false;
        foreach (self::FIELDS as $field) {
            $legacy = $field . 'ChannelNo';
            $canonical = $field . 'ChannelId';
            if (!property_exists($config, $legacy)) {
                continue;
            }
            if (!property_exists($config, $canonical)) {
                $number = $config->$legacy;
                if ($number !== null && (!is_int($number) || $number < 0) && $reportInvalid) {
                    $reportInvalid($legacy, $number);
                }
                $id = is_int($number) && $number >= 0 ? $resolveNumber($number) : null;
                $config->$canonical = $field === 'mainThermometer' && $id === $channelId ? null : $id;
            }
            unset($config->$legacy);
            $changed = true;
        }
        return $changed ? json_encode($config, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) : $json;
    }

    public static function convertProperties(string $json): string {
        $renames = [];
        foreach (self::FIELDS as $field) {
            $renames[$field . 'ChannelNo'] = $field . 'ChannelId';
        }
        return self::renameProtectedFields($json, $renames);
    }

    public static function convertContainerConfig(
        string $json,
        int $deviceId,
        int $accountId,
        callable $resolveNumber,
        ?callable $reportReferenceIssue = null,
    ): string {
        $config = json_decode($json);
        if (!$config instanceof \stdClass || !isset($config->sensors) || !is_array($config->sensors)) {
            return $json;
        }

        $changed = false;
        foreach ($config->sensors as $index => $sensor) {
            if (!$sensor instanceof \stdClass || !property_exists($sensor, 'channelNo')) {
                continue;
            }

            $number = $sensor->channelNo;
            $hasCanonicalValue = property_exists($sensor, 'channelId');
            $isValidNumber = is_int($number) && $number >= 0 && $number < 128;
            if (!$hasCanonicalValue) {
                if ($number !== null && !$isValidNumber && $reportReferenceIssue !== null) {
                    $reportReferenceIssue('invalid_number', $number, $index);
                }
                $channelId = $number === null || !$isValidNumber
                    ? null
                    : $resolveNumber($deviceId, $accountId, $number);
                if ($isValidNumber && (!is_int($channelId) || $channelId <= 0) && $reportReferenceIssue !== null) {
                    $reportReferenceIssue(
                        $channelId === null ? 'unresolved_number' : 'invalid_resolver_output',
                        $number,
                        $index
                    );
                }
                $sensor->channelId = is_int($channelId) && $channelId > 0 ? $channelId : null;
            }
            unset($sensor->channelNo);
            $changed = true;
        }

        return $changed
            ? json_encode($config, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)
            : $json;
    }

    public static function convertContainerProperties(string $json): string {
        return self::renameProtectedFields($json, ['sensors.channelNo' => 'sensors.channelId']);
    }

    private static function renameProtectedFields(string $json, array $renames): string {
        $properties = json_decode($json);
        if (!$properties instanceof \stdClass) {
            return $json;
        }

        $changed = false;
        foreach (['hiddenConfigFields', 'readOnlyConfigFields'] as $key) {
            if (!isset($properties->$key) || !is_array($properties->$key)) {
                continue;
            }
            foreach ($properties->$key as &$name) {
                if (is_string($name) && isset($renames[$name])) {
                    $name = $renames[$name];
                    $changed = true;
                }
            }
            unset($name);
        }

        return $changed
            ? json_encode($properties, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)
            : $json;
    }
}
