<?php
namespace App\Tests\Serialization;

use App\Entity\Main\AuditEntry;
use App\Enums\AuditedEvent;
use App\Serialization\AuditEntrySerializer;
use PHPUnit\Framework\TestCase;

class AuditEntrySerializerTest extends TestCase {
    /** @dataProvider versionsAndAddresses */
    public function testVersionedAddresses($version, $ip, $expected) {
        $entry = new AuditEntry(new \DateTime(), AuditedEvent::PASSWORD_RESET(), null, $ip, null, null);
        $serializer = new class extends AuditEntrySerializer {
            public function fields(AuditEntry $entry, array $context): array {
                $normalized = [];
                $this->addExtraFields($normalized, $entry, $context);
                return $normalized;
            }
        };
        $this->assertSame($expected, $serializer->fields($entry, ['version' => $version]));
    }

    public static function versionsAndAddresses(): array {
        return [
            ['2.3', '192.0.2.1', ['ipv4' => ip2long('192.0.2.1')]],
            ['2.4', '192.0.2.1', ['ipv4' => '192.0.2.1']],
            ['2.4', '2001:db8::1', ['ipv4' => null]],
            ['3', '192.0.2.1', ['ip' => '192.0.2.1']],
            ['3', '2001:db8::1', ['ip' => '2001:db8::1']],
        ];
    }
}
