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

use App\Migrations\NoWayBackMigration;

/**
 * Store audit IP addresses as IPv4-mapped IPv6 or native IPv6.
 */
class Version20261230122443 extends NoWayBackMigration {
    public function migrate() {
        $this->addSql('DROP INDEX supla_audit_ipv4_idx ON supla_audit');
        $this->addSql('ALTER TABLE supla_audit ADD ip BINARY(16) DEFAULT NULL');
        $this->addSql("UPDATE supla_audit SET ip = INET6_ATON(CONCAT('::ffff:', INET_NTOA(ipv4))) WHERE ipv4 IS NOT NULL");
        $this->addSql('ALTER TABLE supla_audit DROP ipv4');
        $this->addSql('CREATE INDEX supla_audit_ip_idx ON supla_audit (ip)');
    }
}
