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
}
