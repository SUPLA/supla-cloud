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

namespace App\Serialization;

use App\Entity\Main\AuditEntry;
use App\Model\ApiVersions;

class AuditEntrySerializer extends AbstractSerializer {
    /**
     * @param AuditEntry $auditEntry
     * @inheritdoc
     */
    protected function addExtraFields(array &$normalized, $auditEntry, array $context) {
        if (ApiVersions::V3()->isRequestedEqualOrGreaterThan($context)) {
            unset($normalized['ipv4']);
            $normalized['ip'] = $auditEntry->getIp();
        } else {
            unset($normalized['ip']);
            $normalized['ipv4'] = $auditEntry->getIpv4();
            if (!ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($context)) {
                $normalized['ipv4'] = $normalized['ipv4'] ? ip2long($normalized['ipv4']) : null;
            }
        }
    }

    public function supportsNormalization($entity, $format = null) {
        return $entity instanceof AuditEntry;
    }
}
