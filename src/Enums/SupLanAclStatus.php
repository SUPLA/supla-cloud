<?php
/*
 Copyright (C) AC SOFTWARE SP. Z O.O.

 This program is free software; you can redistribute it and/or
 modify it under the terms of the GNU General Public License
 as published by the Free Software Foundation; either version 2
 of the License, or (at your option) any later version.
 */

namespace App\Enums;

use App\Exception\ApiException;
use MyCLabs\Enum\Enum;

/**
 * @method static SupLanAclStatus PENDING()
 * @method static SupLanAclStatus ACCEPTED()
 * @method static SupLanAclStatus REJECTED()
 */
final class SupLanAclStatus extends Enum {
    const PENDING = 1;
    const ACCEPTED = 2;
    const REJECTED = 3;

    public static function fromString(string $status): self {
        $status = trim($status);
        if (is_numeric($status)) {
            if (self::isValid((int)$status)) {
                return new self((int)$status);
            }
        } else {
            $status = strtoupper($status);
            if (self::isValidKey($status)) {
                return self::$status();
            }
        }
        throw new ApiException('Invalid status given: ' . $status, 400);
    }
}
