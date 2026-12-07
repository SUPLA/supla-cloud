<?php
/*
 Copyright (C) AC SOFTWARE SP. Z O.O.

 This program is free software; you can redistribute it and/or
 modify it under the terms of the GNU General Public License
 as published by the Free Software Foundation; either version 2
 of the License, or (at your option) any later version.
 */

namespace App\Tests\Integration\Migrations;

use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\Traits\UserFixtures;
use App\Enums\ChannelFunction;
use App\Enums\ChannelType;
use Doctrine\DBAL\Exception;

/** @small */
class SupLanSqlProceduresIntegrationTest extends IntegrationTestCase {
    use UserFixtures;

    protected function initializeDatabaseForTests() {
        $user = $this->createConfirmedUser();
        $this->createDeviceFull($user->getLocations()[0]);
    }

    public function testAcceptedIdentityIsValidatedAndStoredAtomically() {
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement('UPDATE supla_iodevice SET flags = flags | 524288 WHERE id = 1');
            $channels = pack('N*', 1, 2);
            $connection->executeStatement('CALL supla_suplan_accept_identity(?, ?, ?, ?)', [1, 1, 7, $channels]);
            $identity = $connection->fetchAssociative(
                'SELECT suplan_root_epoch, suplan_accepted_channels FROM supla_iodevice WHERE id = 1'
            );
            $this->assertEquals(7, $identity['suplan_root_epoch']);
            $this->assertSame($channels, $identity['suplan_accepted_channels']);
            try {
                $connection->executeStatement('CALL supla_suplan_accept_identity(?, ?, ?, ?)', [1, 1, 8, pack('N*', 2, 1)]);
                $this->fail('Unsorted channels must be rejected');
            } catch (Exception $e) {
                $this->assertStringContainsString('Invalid SupLAN identity', $e->getMessage());
            }
            $this->assertEquals($identity, $connection->fetchAssociative(
                'SELECT suplan_root_epoch, suplan_accepted_channels FROM supla_iodevice WHERE id = 1'
            ));
            $connection->executeStatement('CALL supla_suplan_accept_identity(?, ?, ?, ?)', [1, 1, 9, '']);
            $this->assertSame('', $connection->fetchOne('SELECT suplan_accepted_channels FROM supla_iodevice WHERE id = 1'));
        } finally {
            $connection->rollBack();
        }
    }

    public function testDirtyAcknowledgementIsFencedByChangeRevision() {
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                "INSERT INTO supla_suplan_peer_state
                    (user_id, source_device_id, destination_device_id, canonical_acl, change_revision, dirty)
                 VALUES (1, 1, 2, X'', 2, 1)"
            );
            $peer = (int)$connection->lastInsertId();
            $connection->executeStatement('CALL supla_suplan_changed_ack(?, ?, ?)', [1, $peer, 1]);
            $this->assertEquals(1, $connection->fetchOne('SELECT dirty FROM supla_suplan_peer_state WHERE id = ?', [$peer]));
            $connection->executeStatement('CALL supla_suplan_changed_ack(?, ?, ?)', [1, $peer, 2]);
            $this->assertEquals(0, $connection->fetchOne('SELECT dirty FROM supla_suplan_peer_state WHERE id = ?', [$peer]));
        } finally {
            $connection->rollBack();
        }
    }

    public function testProjectionUnionsAcceptedOriginsAndIgnoresRedundantRemoval() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement('UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (1, ?)', [$destination->getId()]);
            $connection->executeStatement('CALL supla_suplan_accept_identity(?, ?, ?, ?)', [1, 1, 7, pack('N', 1)]);
            $connection->executeStatement(
                'INSERT INTO supla_suplan_acl
                    (user_id, source_device_id, source_channel_id, destination_device_id, configuration_channel_id,
                     configuration_key, origin, permissions, status,
                     source_type, source_function, created_at)
                 SELECT 1, 1, id, ?, ?, ?, 1, 1, 2, type, func, UTC_TIMESTAMP() FROM supla_dev_channel WHERE id = 1',
                [$destination->getId(), $destination->getChannels()[0]->getId(), 'mainThermometerChannelId']
            );
            $connection->executeStatement(
                'INSERT INTO supla_suplan_acl
                    (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                     source_type, source_function, created_at)
                 SELECT 1, 1, id, ?, 2, 1, 2, type, func, UTC_TIMESTAMP() FROM supla_dev_channel WHERE id = 1',
                [$destination->getId()]
            );
            $connection->executeStatement('CALL supla_suplan_project(?, ?, ?, ?)', [1, 1, $destination->getId(), 1]);
            $peer = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE source_device_id = 1');
            $this->assertSame("010000000101", bin2hex($peer['canonical_acl']));
            $connection->executeStatement('CALL supla_suplan_peer_prepare(?, ?, ?, ?, ?)', [1, $peer['id'], 1, 1, 7]);
            $this->assertEquals(0, $connection->fetchOne(
                'SELECT provisioned_root_epoch FROM supla_suplan_peer_state WHERE id = ?',
                [$peer['id']]
            ));
            $connection->executeStatement('CALL supla_suplan_peer_ack(?, ?, ?, ?, ?, ?, ?)', [1, $peer['id'], 7, 1, 1, 1, 0]);
            $this->assertEquals(7, $connection->fetchOne(
                'SELECT provisioned_root_epoch FROM supla_suplan_peer_state WHERE id = ?',
                [$peer['id']]
            ));
            try {
                $connection->executeStatement('CALL supla_suplan_peer_ack(?, ?, ?, ?, ?, ?, ?)', [1, $peer['id'], 7, 1, 99, 2, 0]);
                $this->fail('A stale ACK must be rejected');
            } catch (Exception $e) {
                $this->assertStringContainsString('Stale SupLAN ACK', $e->getMessage());
            }
            $connection->executeStatement('UPDATE supla_suplan_peer_state SET dirty = 0 WHERE id = ?', [$peer['id']]);
            $connection->executeStatement('DELETE FROM supla_suplan_acl ORDER BY id LIMIT 1');
            $connection->executeStatement('CALL supla_suplan_project(?, ?, ?, ?)', [1, 1, $destination->getId(), 0]);
            $after = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
            $this->assertEquals($peer['acl_revision'], $after['acl_revision']);
            $this->assertEquals($peer['change_revision'], $after['change_revision']);
            $this->assertEquals(0, $after['dirty']);
            $connection->executeStatement('UPDATE supla_suplan_acl SET permissions = 2');
            $connection->executeStatement('CALL supla_suplan_project(?, ?, ?, ?)', [1, 1, $destination->getId(), 0]);
            $after = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
            $this->assertSame('010000000102', bin2hex($after['canonical_acl']));
            $this->assertEquals(2, $after['acl_revision']);
            $this->assertEquals(1, $after['dirty']);
            $connection->executeStatement('DELETE FROM supla_suplan_acl');
            $connection->executeStatement('CALL supla_suplan_project(?, ?, ?, ?)', [1, 1, $destination->getId(), 0]);
            $after = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
            $this->assertSame('', $after['canonical_acl']);
            $this->assertEquals(2, $after['lifecycle']);
            $this->assertEquals(1, $after['dirty']);
            $connection->executeStatement('CALL supla_suplan_peer_ack(?, ?, ?, ?, ?, ?, ?)', [
                1, $peer['id'], 7, $after['peer_generation'], $after['acl_revision'], 1, 1,
            ]);
            $connection->executeStatement('CALL supla_suplan_peer_ack(?, ?, ?, ?, ?, ?, ?)', [
                1, $peer['id'], 7, $after['peer_generation'], $after['acl_revision'], 2, 1,
            ]);
            $this->assertEquals(3, $connection->fetchOne('SELECT lifecycle FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]));
            $connection->executeStatement(
                'INSERT INTO supla_suplan_acl
                    (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                     source_type, source_function, created_at)
                 SELECT 1, 1, id, ?, 2, 1, 2, type, func + 1, UTC_TIMESTAMP() FROM supla_dev_channel WHERE id = 1',
                [$destination->getId()]
            );
            $connection->executeStatement('CALL supla_suplan_project(?, ?, ?, ?)', [1, 1, $destination->getId(), 1]);
            $this->assertSame('', $connection->fetchOne('SELECT canonical_acl FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]));
            $connection->executeStatement(
                'UPDATE supla_suplan_acl a JOIN supla_dev_channel c ON c.id = a.source_channel_id SET a.source_function = c.func'
            );
            $connection->executeStatement('CALL supla_suplan_project(?, ?, ?, ?)', [1, 1, $destination->getId(), 1]);
            $reactivated = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
            $this->assertEquals(1, $reactivated['lifecycle']);
            $this->assertEquals(2, $reactivated['peer_generation']);
            $connection->executeStatement('DELETE FROM supla_dev_channel WHERE id = 1');
            $connection->executeStatement('CALL supla_suplan_resource_cleanup(?, ?)', [1, 1]);
            $cleaned = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
            $this->assertSame('', $cleaned['canonical_acl']);
            $this->assertEquals(2, $cleaned['lifecycle']);
            $connection->executeStatement('DELETE FROM supla_iodevice WHERE id = ?', [$destination->getId()]);
            $connection->executeStatement('CALL supla_suplan_cleanup(?, ?)', [1, $destination->getId()]);
            $cleaned = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
            $this->assertEquals(1, $cleaned['destination_removed']);
            $this->assertEquals(1, $cleaned['destination_empty_acked']);
            $connection->executeStatement('CALL supla_suplan_peer_ack(?, ?, ?, ?, ?, ?, ?)', [
                1, $peer['id'], 7, $cleaned['peer_generation'], $cleaned['acl_revision'], 1, 1,
            ]);
            $this->assertFalse($connection->fetchOne('SELECT id FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]));
        } finally {
            $connection->rollBack();
        }
    }

    public function testPendingRequestWidensWithoutChangingAcceptedEntries() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement('UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (1, ?)', [$destination->getId()]);
            $connection->executeStatement('CALL supla_suplan_accept_identity(?, ?, ?, ?)', [1, 1, 7, pack('N', 1)]);
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [1, $destination->getId(), 1, 1, 2, 0]);
            $this->assertEquals(0, $connection->fetchOne('SELECT COUNT(*) FROM supla_suplan_acl'));
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [1, $destination->getId(), 1, 1, 2, 1]);
            $entry = $connection->fetchAssociative('SELECT * FROM supla_suplan_acl WHERE source_channel_id = 1');
            $this->assertEquals(1, $entry['permissions']);
            $this->assertEquals(0, $entry['peer_requested']);
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [1, $destination->getId(), 1, 2, 1, 1]);
            $after = $connection->fetchAssociative('SELECT * FROM supla_suplan_acl WHERE id = ?', [$entry['id']]);
            $this->assertEquals(2, $after['permissions']);
            $this->assertEquals(1, $after['peer_requested']);
            $this->assertEquals(2, $after['revision']);
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [1, $destination->getId(), 1, 1, 2, 1]);
            $this->assertEquals(2, $connection->fetchOne('SELECT revision FROM supla_suplan_acl WHERE id = ?', [$entry['id']]));
            $connection->executeStatement('UPDATE supla_suplan_acl SET status = 3 WHERE id = ?', [$entry['id']]);
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [1, $destination->getId(), 1, 1, 2, 1]);
            $this->assertEquals(3, $connection->fetchOne('SELECT status FROM supla_suplan_acl WHERE id = ?', [$entry['id']]));
            $this->assertEquals(2, $connection->fetchOne('SELECT revision FROM supla_suplan_acl WHERE id = ?', [$entry['id']]));
        } finally {
            $connection->rollBack();
        }
    }

    public function testProjectionRejectsMoreThan89ChannelsWithoutCreatingPeer() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $source = $this->createDevice($user->getLocations()[0], array_fill(0, 90, [
            ChannelType::THERMOMETERDS18B20, ChannelFunction::THERMOMETER,
        ]));
        $ids = array_map(fn($channel) => $channel->getId(), $source->getChannels()->toArray());
        sort($ids);
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement('UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (1, ?)', [$source->getId()]);
            $connection->executeStatement('CALL supla_suplan_accept_identity(?, ?, ?, ?)', [1, $source->getId(), 1, pack('N*', ...$ids)]);
            foreach ($ids as $id) {
                $connection->executeStatement(
                    'INSERT INTO supla_suplan_acl
                        (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                         source_type, source_function, created_at)
                     SELECT 1, ?, id, 1, 2, 1, 2, type, func, UTC_TIMESTAMP() FROM supla_dev_channel WHERE id = ?',
                    [$source->getId(), $id]
                );
            }
            try {
                $connection->executeStatement('CALL supla_suplan_project(?, ?, ?, ?)', [1, $source->getId(), 1, 1]);
                $this->fail('A projection exceeding the wire capacity must be rejected');
            } catch (Exception $e) {
                $this->assertStringContainsString('capacity exceeded', $e->getMessage());
            }
            $this->assertEquals(0, $connection->fetchOne(
                'SELECT COUNT(*) FROM supla_suplan_peer_state WHERE source_device_id = ?',
                [$source->getId()]
            ));
        } finally {
            $connection->rollBack();
        }
    }
}
