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
 * @method static SupLanAclOrigin CONFIGURATION()
 * @method static SupLanAclOrigin MANUAL()
 */
final class SupLanAclOrigin extends Enum {
    const CONFIGURATION = 1;
    const MANUAL = 2;
}
