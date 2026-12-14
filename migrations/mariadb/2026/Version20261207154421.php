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
 * SupLan.
 */
class Version20261207154421 extends NoWayBackMigration {
    public function migrate() {
        $this->addSql('CREATE TABLE supla_suplan_acl (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, source_device_id INT NOT NULL, source_channel_id INT NOT NULL, destination_device_id INT NOT NULL, configuration_channel_id INT DEFAULT NULL, binding_target_channel_id INT DEFAULT NULL, origin TINYINT UNSIGNED NOT NULL COMMENT \'(DC2Type:tinyint)\', configuration_key VARCHAR(64) DEFAULT NULL, permissions TINYINT UNSIGNED NOT NULL COMMENT \'(DC2Type:tinyint)\', status TINYINT UNSIGNED NOT NULL COMMENT \'(DC2Type:tinyint)\', peer_requested TINYINT(1) DEFAULT NULL, source_type INT NOT NULL, source_function INT NOT NULL, revision INT UNSIGNED DEFAULT 1 NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:utcdatetime)\', decided_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:utcdatetime)\', open_request TINYINT(1) DEFAULT NULL, INDEX IDX_7B5040DBA76ED395 (user_id), INDEX IDX_7B5040DBFC3A541A (source_device_id), INDEX IDX_7B5040DBE41D08E (source_channel_id), INDEX IDX_7B5040DBC524772E (destination_device_id), INDEX IDX_7B5040DB8EC62DFA (configuration_channel_id), INDEX IDX_7B5040DB284CEE0B (binding_target_channel_id), INDEX suplan_acl_destination (user_id, destination_device_id, status, id), INDEX suplan_acl_resource (user_id, source_channel_id, status), INDEX suplan_acl_source (user_id, source_device_id, destination_device_id), UNIQUE INDEX suplan_acl_configuration (configuration_channel_id, configuration_key), UNIQUE INDEX suplan_acl_open_request (user_id, destination_device_id, source_channel_id, open_request), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8 COLLATE `utf8_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE supla_suplan_peer_state (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, source_device_id INT NOT NULL, destination_device_id INT NOT NULL, lifecycle TINYINT UNSIGNED DEFAULT 3 NOT NULL COMMENT \'(DC2Type:tinyint)\', peer_generation INT UNSIGNED DEFAULT 1 NOT NULL, acl_revision INT UNSIGNED DEFAULT 1 NOT NULL, change_revision BIGINT UNSIGNED DEFAULT 0 NOT NULL, provisioned_root_epoch INT UNSIGNED DEFAULT 0 NOT NULL, provisioned_peer_generation INT UNSIGNED DEFAULT 0 NOT NULL, canonical_acl VARBINARY(534) NOT NULL, source_empty_acked TINYINT(1) DEFAULT 0 NOT NULL, destination_empty_acked TINYINT(1) DEFAULT 0 NOT NULL, source_removed TINYINT(1) DEFAULT 0 NOT NULL, destination_removed TINYINT(1) DEFAULT 0 NOT NULL, dirty TINYINT(1) DEFAULT 0 NOT NULL, INDEX IDX_F87ABC4AA76ED395 (user_id), INDEX suplan_peer_dirty (user_id, dirty, id), INDEX suplan_peer_source (user_id, source_device_id, lifecycle), INDEX suplan_peer_destination (user_id, destination_device_id, lifecycle), UNIQUE INDEX suplan_peer_pair (source_device_id, destination_device_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8 COLLATE `utf8_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE supla_suplan_acl ADD CONSTRAINT FK_7B5040DBA76ED395 FOREIGN KEY (user_id) REFERENCES supla_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE supla_suplan_acl ADD CONSTRAINT FK_7B5040DBFC3A541A FOREIGN KEY (source_device_id) REFERENCES supla_iodevice (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE supla_suplan_acl ADD CONSTRAINT FK_7B5040DBE41D08E FOREIGN KEY (source_channel_id) REFERENCES supla_dev_channel (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE supla_suplan_acl ADD CONSTRAINT FK_7B5040DBC524772E FOREIGN KEY (destination_device_id) REFERENCES supla_iodevice (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE supla_suplan_acl ADD CONSTRAINT FK_7B5040DB8EC62DFA FOREIGN KEY (configuration_channel_id) REFERENCES supla_dev_channel (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE supla_suplan_acl ADD CONSTRAINT FK_7B5040DB284CEE0B FOREIGN KEY (binding_target_channel_id) REFERENCES supla_dev_channel (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE supla_suplan_peer_state ADD CONSTRAINT FK_F87ABC4AA76ED395 FOREIGN KEY (user_id) REFERENCES supla_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE supla_iodevice ADD suplan_root_epoch INT UNSIGNED DEFAULT NULL, ADD suplan_accepted_channels VARBINARY(512) DEFAULT NULL');
        $this->addSql('ALTER TABLE supla_suplan_peer_state ADD canonical_bindings VARBINARY(560) DEFAULT NULL');
    }
}
