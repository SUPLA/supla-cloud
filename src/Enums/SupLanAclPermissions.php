<?php
/*
 Copyright (C) AC SOFTWARE SP. Z O.O.

 This program is free software; you can redistribute it and/or
 modify it under the terms of the GNU General Public License
 as published by the Free Software Foundation; either version 2
 of the License, or (at your option) any later version.
 */

namespace App\Enums;

use MyCLabs\Enum\Enum;

/**
 * @method static SupLanAclPermissions READ()
 * @method static SupLanAclPermissions CONTROL()
 * @method static SupLanAclPermissions ACTION()
 */
final class SupLanAclPermissions extends Enum {
    const READ = 1;
    const CONTROL = 2;
    const ACTION = 4;

    /** Convert an API permission-name list to stored ACL bits. */
    public static function maskFromInput($permissions): int {
        if (!is_array($permissions) || !$permissions || !array_is_list($permissions)) {
            throw new \InvalidArgumentException('Invalid permissions.');
        }

        $mask = 0;
        foreach ($permissions as $permission) {
            if (
                !is_string($permission)
                || !self::isValidKey($permission)
                || ($mask & constant(self::class . '::' . $permission))
            ) {
                throw new \InvalidArgumentException('Invalid permissions.');
            }
            $mask |= constant(self::class . '::' . $permission);
        }
        if (($mask & self::CONTROL) && !($mask & self::READ)) {
            throw new \InvalidArgumentException('CONTROL permissions must include READ.');
        }
        return $mask;
    }

    public static function semanticMask(int $mask): int {
        return ($mask & self::CONTROL) ? $mask | self::READ : $mask;
    }

    /** @return string[] */
    public static function namesForMask(int $mask): array {
        $mask = self::semanticMask($mask);
        $permissions = [];
        foreach (self::keys() as $name) {
            if ($mask & constant(self::class . '::' . $name)) {
                $permissions[] = $name;
            }
        }
        return $permissions;
    }
}
