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
 * Convert HVAC *channelNo to *channelId references.
 */
class Version20261204143358 extends NoWayBackMigration {
    private const FIELDS = [
        'mainThermometer', 'auxThermometer', 'binarySensor',
        'masterThermostat', 'pumpSwitch', 'heatOrColdSourceSwitch',
    ];

    public function migrate() {
        $lastId = 0;
        $fncs = implode(',', [
            ChannelFunction::HVAC_THERMOSTAT,
            ChannelFunction::HVAC_THERMOSTAT_HEAT_COOL,
            ChannelFunction::HVAC_THERMOSTAT_DIFFERENTIAL,
            ChannelFunction::HVAC_DOMESTIC_HOT_WATER,
        ]);
        do {
            $channels = $this->getConnection()->fetchAllAssociative(
                'SELECT id, iodevice_id, user_id, user_config, properties FROM supla_dev_channel '
                . "WHERE id > ? AND func IN ($fncs) ORDER BY id LIMIT 100",
                [$lastId]
            );
            foreach ($channels as $channel) {
                $lastId = (int)$channel['id'];
                $changes = [];
                if ($channel['user_config'] !== null) {
                    if (!(json_decode($channel['user_config']) instanceof \stdClass)) {
                        $this->log('Skipping malformed HVAC user_config.', ['channelId' => $lastId]);
                    }
                    $config = self::convertConfig(
                        $channel['user_config'],
                        $lastId,
                        function (int $number) use ($channel, $lastId): ?int {
                            $id = $this->getConnection()->fetchOne(
                                'SELECT id FROM supla_dev_channel WHERE iodevice_id=? AND user_id=? AND channel_number=?',
                                [$channel['iodevice_id'], $channel['user_id'], $number]
                            );
                            if ($id === false) {
                                $this->log('Unresolved historical HVAC reference.', ['channelId' => $lastId, 'number' => $number]);
                                return null;
                            }
                            return (int)$id;
                        },
                        function (string $field, $value) use ($lastId): void {
                            $this->log('Invalid historical HVAC reference.', ['channelId' => $lastId, 'field' => $field, 'value' => $value]);
                        }
                    );
                    if ($config !== $channel['user_config']) {
                        $changes['user_config'] = $config;
                    }
                }
                if ($channel['properties'] !== null) {
                    if (!(json_decode($channel['properties']) instanceof \stdClass)) {
                        $this->log('Skipping malformed HVAC properties.', ['channelId' => $lastId]);
                    }
                    $properties = self::convertProperties($channel['properties']);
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
                foreach (self::FIELDS as $field) {
                    if ($name === $field . 'ChannelNo') {
                        $name = $field . 'ChannelId';
                        $changed = true;
                        break;
                    }
                }
            }
            unset($name);
        }
        return $changed ? json_encode($properties, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) : $json;
    }
}
