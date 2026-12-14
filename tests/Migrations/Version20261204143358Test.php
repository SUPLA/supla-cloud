<?php

namespace App\Tests\Migrations;

use PHPUnit\Framework\TestCase;
use SuplaBundle\Migrations\Migration\Version20261204143358;

class Version20261204143358Test extends TestCase {
    public static function setUpBeforeClass(): void {
        require_once __DIR__ . '/../../migrations/mariadb/2026/Version20261204143358.php';
    }

    public function testConvertsZeroAndPreservesCanonicalNullAndUnrelatedData(): void {
        $json = '{"mainThermometerChannelNo":0,"auxThermometerChannelNo":1,"auxThermometerChannelId":null,"other":{"empty":{},"number":1.0}}';
        $result = Version20261204143358::convertConfig($json, 10, fn(int $number) => [0 => 20, 1 => 21][$number] ?? null);

        $this->assertSame(
            '{"auxThermometerChannelId":null,"other":{"empty":{},"number":1.0},"mainThermometerChannelId":20}',
            $result
        );
    }

    public function testConvertsProtectedFieldNamesWithoutChangingOtherProperties(): void {
        $json = '{"hiddenConfigFields":["pumpSwitchChannelNo","unrelated"],"readOnlyConfigFields":["binarySensorChannelNo"],"empty":{}}';
        $this->assertSame(
            '{"hiddenConfigFields":["pumpSwitchChannelId","unrelated"],"readOnlyConfigFields":["binarySensorChannelId"],"empty":{}}',
            Version20261204143358::convertProperties($json)
        );
    }

    public function testInvalidNumbersDoNotResolveToChannelZeroAndSelfReferenceIsCleared(): void {
        $json = '{"mainThermometerChannelNo":0,"auxThermometerChannelNo":null,"binarySensorChannelNo":-1,'
            . '"masterThermostatChannelNo":"","pumpSwitchChannelNo":"0","heatOrColdSourceSwitchChannelNo":2}';
        $calls = [];
        $result = Version20261204143358::convertConfig($json, 10, function (int $number) use (&$calls) {
            $calls[] = $number;
            return $number === 0 ? 10 : null;
        });
        $this->assertSame([0, 2], $calls);
        $this->assertSame(
            '{"mainThermometerChannelId":null,"auxThermometerChannelId":null,"binarySensorChannelId":null,'
            . '"masterThermostatChannelId":null,"pumpSwitchChannelId":null,"heatOrColdSourceSwitchChannelId":null}',
            $result
        );
    }

    public function testMalformedJsonIsPreserved(): void {
        $this->assertSame('{"invalid":', Version20261204143358::convertConfig('{"invalid":', 1, fn() => 2));
        $this->assertSame('{"invalid":', Version20261204143358::convertProperties('{"invalid":'));
    }

    public function testReportsInvalidHistoricalNumbersWithoutResolvingThem(): void {
        $invalid = [];
        $result = Version20261204143358::convertConfig(
            '{"mainThermometerChannelNo":"0","auxThermometerChannelNo":-1,"binarySensorChannelNo":null}',
            1,
            fn() => throw new \LogicException('Invalid values must not be resolved.'),
            function (string $field, $value) use (&$invalid) {
                $invalid[$field] = $value;
            }
        );
        $this->assertSame(['mainThermometerChannelNo' => '0', 'auxThermometerChannelNo' => -1], $invalid);
        $this->assertSame('{"mainThermometerChannelId":null,"auxThermometerChannelId":null,"binarySensorChannelId":null}', $result);
    }

    public function testConvertsContainerNumbersWithinOriginalDeviceAndAccount(): void {
        $calls = [];
        $json = '{"sensors":[{"channelNo":0,"fillLevel":10},{"channelNo":4,"fillLevel":25}],"extra":{"empty":{},"number":1.0}}';
        $converted = Version20261204143358::convertContainerConfig(
            $json,
            31,
            42,
            function (int $deviceId, int $accountId, int $number) use (&$calls): ?int {
                $calls[] = [$deviceId, $accountId, $number];
                return [0 => 901, 4 => 905][$number] ?? null;
            }
        );
        $this->assertSame([[31, 42, 0], [31, 42, 4]], $calls);
        $this->assertSame(
            '{"sensors":[{"fillLevel":10,"channelId":901},{"fillLevel":25,"channelId":905}],"extra":{"empty":{},"number":1.0}}',
            $converted
        );
    }

    public function testContainerCanonicalValuesIncludingNullTakePrecedence(): void {
        $calls = [];
        $converted = Version20261204143358::convertContainerConfig(
            '{"sensors":[{"channelNo":0,"channelId":777},{"channelNo":1,"channelId":null}]}',
            1,
            2,
            function (int $deviceId, int $accountId, int $number) use (&$calls): int {
                $calls[] = $number;
                return 100 + $number;
            }
        );
        $this->assertSame([], $calls);
        $this->assertSame('{"sensors":[{"channelId":777},{"channelId":null}]}', $converted);
    }

    public function testInvalidContainerNumbersAndMalformedSlots(): void {
        $invalid = [];
        $calls = [];
        $json = '{"sensors":[{"channelNo":-1,"fillLevel":10},{"channelNo":"0","debug":"bad"},'
            . 'null,{"diagnostic":true},{"channelNo":0,"fillLevel":20}],"other":false}';
        $converted = Version20261204143358::convertContainerConfig(
            $json,
            1,
            2,
            function (int $deviceId, int $accountId, int $number) use (&$calls): ?int {
                $calls[] = $number;
                return 456;
            },
            function (string $reason, $value, int $index) use (&$invalid): void {
                $invalid[] = [$reason, $value, $index];
            }
        );
        $this->assertSame([0], $calls);
        $this->assertSame([['invalid_number', -1, 0], ['invalid_number', '0', 1]], $invalid);
        $this->assertSame(
            '{"sensors":[{"fillLevel":10,"channelId":null},{"debug":"bad","channelId":null},'
            . 'null,{"diagnostic":true},{"fillLevel":20,"channelId":456}],"other":false}',
            $converted
        );
    }

    public function testContainerChannelNumbersOutsideHistoricalRangeAreCleared(): void {
        $calls = [];
        $invalid = [];
        $converted = Version20261204143358::convertContainerConfig(
            '{"sensors":[{"channelNo":128},{"channelNo":null}]}',
            1,
            2,
            function (int $deviceId, int $accountId, int $number) use (&$calls): ?int {
                $calls[] = $number;
                return 22;
            },
            function (string $reason, $value, int $index) use (&$invalid): void {
                $invalid[] = [$reason, $value, $index];
            }
        );
        $this->assertSame([], $calls);
        $this->assertSame([['invalid_number', 128, 0]], $invalid);
        $this->assertSame('{"sensors":[{"channelId":null},{"channelId":null}]}', $converted);
    }

    public function testContainerReportsUnresolvedNumbersAndRejectsInvalidResolverIds(): void {
        $issues = [];
        $converted = Version20261204143358::convertContainerConfig(
            '{"sensors":[{"channelNo":0},{"channelNo":1},{"channelNo":2}]}',
            1,
            2,
            fn(int $deviceId, int $accountId, int $number) => [0 => null, 1 => 0, 2 => '42'][$number],
            function (string $reason, $value, int $index) use (&$issues): void {
                $issues[] = [$reason, $value, $index];
            }
        );
        $this->assertSame([
            ['unresolved_number', 0, 0],
            ['invalid_resolver_output', 1, 1],
            ['invalid_resolver_output', 2, 2],
        ], $issues);
        $this->assertSame('{"sensors":[{"channelId":null},{"channelId":null},{"channelId":null}]}', $converted);
    }

    public function testContainerMalformedJsonAndUnrelatedDataArePreserved(): void {
        $resolver = fn() => throw new \LogicException('Unexpected resolution.');
        $this->assertSame(
            '{"sensors":[null,{"diagnostic":"kept"}],"unrelated":{"empty":{}}}',
            Version20261204143358::convertContainerConfig('{"sensors":[null,{"diagnostic":"kept"}],"unrelated":{"empty":{}}}', 1, 2, $resolver)
        );
        $this->assertSame('{"sensors":', Version20261204143358::convertContainerConfig('{"sensors":', 1, 2, $resolver));
        $this->assertSame('{"unrelated":{}}', Version20261204143358::convertContainerConfig('{"unrelated":{}}', 1, 2, $resolver));
    }

    public function testValveExistingCanonicalValuesIncludingExplicitNullWin(): void {
        $issues = [];
        $converted = Version20261204143358::convertValveConfig(
            '{"sensorChannelNumbers":[0,null,4,-1,"5"],"floodSensorChannelIds":null,"other":{"empty":{}}}',
            fn(int $number) => $number === 0 ? 100 : null,
            function (string $reason, $value, int $slot) use (&$issues): void {
                $issues[] = [$reason, $value, $slot];
            }
        );
        $this->assertSame('{"floodSensorChannelIds":null,"other":{"empty":{}}}', $converted);
        $this->assertSame([], $issues);
    }

    public function testValveConvertsZeroAndPreservesNullSlotsAndUnrelatedValues(): void {
        $issues = [];
        $converted = Version20261204143358::convertValveConfig(
            '{"sensorChannelNumbers":[0,null,4,-1,"5"],"unrelated":{"decimal":1.0,"empty":{}}}',
            fn(int $number) => $number === 0 ? 51 : null,
            function (string $reason, $value, int $slot) use (&$issues): void {
                $issues[] = [$reason, $value, $slot];
            }
        );
        $this->assertSame('{"unrelated":{"decimal":1.0,"empty":{}},"floodSensorChannelIds":[51,null,null,null,null]}', $converted);
        $this->assertSame([
            ['unresolved_number', 4, 2],
            ['invalid_number', -1, 3],
            ['invalid_number', '5', 4],
        ], $issues);
    }

    public function testValveRenamesMetadataAndLeavesMalformedJsonUnchanged(): void {
        $this->assertSame(
            '{"hiddenConfigFields":["floodSensorChannelIds","other"],"readOnlyConfigFields":["floodSensorChannelIds"]}',
            Version20261204143358::convertValveProperties(
                '{"hiddenConfigFields":["sensorChannelNumbers","other"],"readOnlyConfigFields":["sensorChannelNumbers"]}'
            )
        );
        $this->assertSame('{broken', Version20261204143358::convertValveConfig('{broken', fn() => null));
        $this->assertSame('{broken', Version20261204143358::convertValveProperties('{broken'));
    }

    public function testConvertsContainerProtectedFieldsAndPreservesMalformedData(): void {
        $json = '{"hiddenConfigFields":["sensors.channelNo","unrelated",null,{}],'
            . '"readOnlyConfigFields":["sensors.channelNo"],"other":{"empty":{},"number":1.0}}';
        $this->assertSame(
            '{"hiddenConfigFields":["sensors.channelId","unrelated",null,{}],"readOnlyConfigFields":["sensors.channelId"],'
            . '"other":{"empty":{},"number":1.0}}',
            Version20261204143358::convertContainerProperties($json)
        );
        $malformed = '{"hiddenConfigFields":';
        $this->assertSame($malformed, Version20261204143358::convertContainerProperties($malformed));
        $this->assertSame(
            '{"hiddenConfigFields":"sensors.channelNo","other":{}}',
            Version20261204143358::convertContainerProperties('{"hiddenConfigFields":"sensors.channelNo","other":{}}')
        );
    }
}
