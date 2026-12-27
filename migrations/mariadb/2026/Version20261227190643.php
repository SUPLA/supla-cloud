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
 * TODO comment
 */
class Version20261227190643 extends NoWayBackMigration {
    public function migrate() {
        $this->addSql('CREATE TABLE supla_user_mfa (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, totp_secret VARCHAR(255) DEFAULT NULL, pending_totp_secret VARCHAR(255) DEFAULT NULL, pending_expires_at INT DEFAULT NULL, login_challenge_nonce VARCHAR(64) DEFAULT NULL, login_challenge_expires_at INT DEFAULT NULL, failed_attempts INT DEFAULT 0 NOT NULL, blocked_until INT DEFAULT NULL, UNIQUE INDEX UNIQ_354CE640A76ED395 (user_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8 COLLATE `utf8_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE supla_user_mfa ADD CONSTRAINT FK_354CE640A76ED395 FOREIGN KEY (user_id) REFERENCES supla_user (id) ON DELETE CASCADE');
    }
}
