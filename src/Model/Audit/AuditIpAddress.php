<?php
namespace App\Model\Audit;

class AuditIpAddress {
    private const IPV4_PREFIX = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    public static function pack($ip): ?string {
        if (!is_string($ip) || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return null;
        }
        $packed = inet_pton($ip);
        return strlen($packed) === 4 ? self::IPV4_PREFIX . $packed : $packed;
    }

    public static function unpack($packed): ?string {
        if (is_resource($packed)) {
            rewind($packed);
            $packed = stream_get_contents($packed);
        }
        if (!is_string($packed) || strlen($packed) !== 16) {
            return null;
        }
        if (substr($packed, 0, 12) === self::IPV4_PREFIX) {
            $packed = substr($packed, 12);
        }
        return inet_ntop($packed) ?: null;
    }
}
