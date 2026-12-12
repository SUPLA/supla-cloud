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
use Doctrine\DBAL\DriverManager;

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

    public function testRemovingSourcePreservesProvisionedEpochUntilDestinationAcknowledgesEmptyAcl() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $connection = $this->getEntityManager()->getConnection();
        foreach ([true, false] as $provisioned) {
            $connection->beginTransaction();
            try {
                $connection->executeStatement('UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (1, ?)', [$destination->getId()]);
                $connection->executeStatement('CALL supla_suplan_accept_identity(?, ?, ?, ?)', [1, 1, 123, pack('N', 1)]);
                $connection->executeStatement(
                    'INSERT INTO supla_suplan_acl
                        (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                         source_type, source_function, created_at)
                     SELECT 1, 1, id, ?, 2, 1, 2, type, func, UTC_TIMESTAMP() FROM supla_dev_channel WHERE id = 1',
                    [$destination->getId()]
                );
                $connection->executeStatement('CALL supla_suplan_project(?, ?, ?, ?)', [1, 1, $destination->getId(), 1]);
                $peer = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE source_device_id = 1');
                $this->assertSame('010000000101', bin2hex($peer['canonical_acl']));
                if ($provisioned) {
                    $connection->executeStatement('CALL supla_suplan_peer_prepare(?, ?, ?, ?, ?)', [1, $peer['id'], 1, 1, 123]);
                    $connection->executeStatement('CALL supla_suplan_peer_ack(?, ?, ?, ?, ?, ?, ?)', [1, $peer['id'], 123, 1, 1, 1, 0]);
                    $connection->executeStatement('CALL supla_suplan_peer_ack(?, ?, ?, ?, ?, ?, ?)', [1, $peer['id'], 123, 1, 1, 2, 0]);
                }
                $connection->executeStatement('DELETE FROM supla_iodevice WHERE id = 1');
                $connection->executeStatement('CALL supla_suplan_cleanup(?, ?)', [1, 1]);
                $after = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
                if (!$provisioned) {
                    $this->assertFalse($after);
                    continue;
                }
                $this->assertSame('', $after['canonical_acl']);
                $this->assertEquals(2, $after['lifecycle']);
                $this->assertEquals(1, $after['source_removed']);
                $this->assertEquals(0, $after['destination_removed']);
                $this->assertEquals(123, $after['provisioned_root_epoch']);
                $this->assertEquals(1, $after['source_empty_acked']);
                $this->assertEquals(0, $after['destination_empty_acked']);
                $this->assertEquals(1, $after['dirty']);
                $this->assertEquals(2, $after['change_revision']);

                // A disconnected destination can acknowledge later, but only with the exact context.
                foreach ([[124, 1, 2], [123, 2, 2], [123, 1, 1], [0, 1, 2]] as [$root, $generation, $revision]) {
                    try {
                        $connection->executeStatement('CALL supla_suplan_peer_ack(?, ?, ?, ?, ?, ?, ?)', [
                            1, $peer['id'], $root, $generation, $revision, 2, 1,
                        ]);
                        $this->fail('An invalid or stale ACK must be rejected');
                    } catch (Exception $e) {
                        $this->assertStringContainsString($root ? 'Stale SupLAN ACK' : 'Invalid SupLAN ACK', $e->getMessage());
                    }
                    $this->assertEquals($after, $connection->fetchAssociative(
                        'SELECT * FROM supla_suplan_peer_state WHERE id = ?',
                        [$peer['id']]
                    ));
                }
                $connection->executeStatement('CALL supla_suplan_peer_ack(?, ?, ?, ?, ?, ?, ?)', [
                    1, $peer['id'], 123, $after['peer_generation'], $after['acl_revision'], 2, 1,
                ]);
                $this->assertFalse($connection->fetchOne('SELECT id FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]));
            } finally {
                $connection->rollBack();
            }
        }
    }

    public function testValidAclViewUsesCurrentResourceAndDoesNotRequirePeerEligibility() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $otherUser = $this->createConfirmedUser('other-suplan@example.org');
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'INSERT INTO supla_suplan_acl
                    (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                     source_type, source_function, created_at)
                 SELECT 1, 1, id, ?, 2, 1, 2, type, func, UTC_TIMESTAMP() FROM supla_dev_channel WHERE id = 1',
                [$destination->getId()]
            );
            $id = (int)$connection->lastInsertId();
            $findEntry = fn() => $connection->fetchAssociative(
                'SELECT * FROM supla_v_suplan_valid_acl WHERE user_id = ? AND destination_device_id = ? AND source_channel_id = ?',
                [1, $destination->getId(), 1]
            );
            $entry = $findEntry();
            $this->assertEquals($id, $entry['id']);
            $this->assertEquals(1, $entry['permissions']);
            $this->assertEquals(2, $entry['origin']);
            $this->assertNull($entry['binding_target_channel_id']);

            // Legacy and virtual sources remain valid for Stream, independently of PEER.
            $connection->executeStatement('UPDATE supla_iodevice SET flags = 0, is_virtual = 1 WHERE id = 1');
            $connection->executeStatement('UPDATE supla_dev_channel SET is_virtual = 1 WHERE id = 1');
            $this->assertNotFalse($findEntry());

            foreach (['type', 'func'] as $column) {
                $connection->executeStatement("SAVEPOINT change_resource");
                $connection->executeStatement("UPDATE supla_dev_channel SET $column = $column + 100000 WHERE id = 1");
                $this->assertFalse($findEntry(), "Changed $column must invalidate the entry");
                $connection->executeStatement('ROLLBACK TO SAVEPOINT change_resource');
            }
            $connection->executeStatement('SAVEPOINT change_resource');
            $connection->executeStatement('UPDATE supla_dev_channel SET iodevice_id = ?, channel_number = 100 WHERE id = 1', [$destination->getId()]);
            $this->assertFalse($findEntry(), 'Changing the source device must invalidate the entry');
            $connection->executeStatement('ROLLBACK TO SAVEPOINT change_resource');
            $connection->executeStatement('SAVEPOINT change_resource');
            $connection->executeStatement('UPDATE supla_dev_channel SET user_id = ? WHERE id = 1', [$otherUser->getId()]);
            $this->assertFalse($findEntry(), 'Changing the channel owner must invalidate the entry');
            $connection->executeStatement('ROLLBACK TO SAVEPOINT change_resource');
            foreach ([1, 3] as $status) {
                $connection->executeStatement('UPDATE supla_suplan_acl SET status = ? WHERE id = ?', [$status, $id]);
                $this->assertFalse($findEntry());
            }
            $connection->executeStatement('UPDATE supla_suplan_acl SET status = 2 WHERE id = ?', [$id]);
            $this->assertNotFalse($findEntry());

            $connection->executeStatement(
                "UPDATE supla_dev_channel SET type = 11000, func = 700, properties = JSON_OBJECT('other', 1) WHERE id = 1"
            );
            $connection->executeStatement('UPDATE supla_suplan_acl SET source_type = 11000, source_function = 700, permissions = 4 WHERE id = ?', [$id]);
            $this->assertFalse($findEntry());
            $connection->executeStatement(
                "UPDATE supla_dev_channel SET properties = JSON_OBJECT('actionTriggerCapabilities', JSON_ARRAY(1)) WHERE id = 1"
            );
            $this->assertNotFalse($findEntry());
            $connection->executeStatement("UPDATE supla_dev_channel SET properties = JSON_OBJECT('actionTriggerCapabilities', JSON_ARRAY()) WHERE id = 1");
            $this->assertFalse($findEntry());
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
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [1, $destination->getId(), 1, 2, 1, 0]);
            $after = $connection->fetchAssociative('SELECT * FROM supla_suplan_acl WHERE id = ?', [$entry['id']]);
            $this->assertEquals(1, $after['permissions']);
            $this->assertEquals(0, $after['peer_requested']);
            $this->assertEquals(1, $after['revision']);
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

    public function testManualControlExtensionKeepsAcceptedReadAndProjectsOnlyAcceptedRights() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (1, ?)',
                [$destination->getId()]
            );
            $connection->executeStatement(
                'CALL supla_suplan_accept_identity(?, ?, ?, ?)',
                [1, 1, 7, pack('N', 1)]
            );
            $connection->executeStatement(
                'INSERT INTO supla_suplan_acl
                    (user_id, source_device_id, source_channel_id, destination_device_id, origin,
                     permissions, status, source_type, source_function, created_at)
                 SELECT 1, 1, id, ?, 2, 1, 2, type, func, UTC_TIMESTAMP()
                   FROM supla_dev_channel WHERE id = 1',
                [$destination->getId()]
            );

            // This eligible PEER demand asks only for the missing CONTROL bit.
            $connection->executeStatement(
                'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                [1, $destination->getId(), 1, 2, 1, 1]
            );

            $entries = $connection->fetchAllAssociative(
                'SELECT status, permissions, peer_requested FROM supla_suplan_acl
                  WHERE destination_device_id = ? ORDER BY id',
                [$destination->getId()]
            );
            self::assertCount(2, $entries);
            self::assertSame([2, 1], array_map('intval', array_column($entries, 'status')));
            self::assertSame([1, 2], array_map('intval', array_column($entries, 'permissions')));
            self::assertSame(1, (int)$entries[1]['peer_requested']);

            $connection->executeStatement(
                'CALL supla_suplan_project(?, ?, ?, ?)',
                [1, 1, $destination->getId(), 1]
            );
            $peer = $connection->fetchAssociative(
                'SELECT canonical_acl, acl_revision FROM supla_suplan_peer_state
                  WHERE user_id = 1 AND source_device_id = 1 AND destination_device_id = ?',
                [$destination->getId()]
            );
            self::assertSame('010000000101', bin2hex($peer['canonical_acl']));
            self::assertSame(1, (int)$peer['acl_revision']);

            // Removing the unaccepted extension is an effective no-op; the READ
            // contribution remains and no new peer replacement is generated.
            $connection->executeStatement(
                'DELETE FROM supla_suplan_acl WHERE destination_device_id = ? AND status = 1',
                [$destination->getId()]
            );
            $connection->executeStatement(
                'CALL supla_suplan_project(?, ?, ?, ?)',
                [1, 1, $destination->getId(), 0]
            );
            $after = $connection->fetchAssociative(
                'SELECT canonical_acl, acl_revision, change_revision, dirty FROM supla_suplan_peer_state
                  WHERE user_id = 1 AND source_device_id = 1 AND destination_device_id = ?',
                [$destination->getId()]
            );
            self::assertSame($peer['canonical_acl'], $after['canonical_acl']);
            self::assertSame((int)$peer['acl_revision'], (int)$after['acl_revision']);
            self::assertSame(1, (int)$after['change_revision']);
            self::assertSame(1, (int)$after['dirty']);
        } finally {
            $connection->rollBack();
        }
    }

    public function testActionDemandRequiresActionTriggerCapabilities() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (1, ?)',
                [$destination->getId()]
            );
            $connection->executeStatement(
                'CALL supla_suplan_accept_identity(?, ?, ?, ?)',
                [1, 1, 7, pack('N', 1)]
            );

            try {
                $connection->executeStatement(
                    'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                    [1, $destination->getId(), 1, 4, 1, 1]
                );
                self::fail('ACTION must not be requested for an incompatible resource.');
            } catch (Exception $e) {
                self::assertStringContainsString('Invalid SupLAN resource', $e->getMessage());
            }
            self::assertSame(
                0,
                (int)$connection->fetchOne(
                    'SELECT COUNT(*) FROM supla_suplan_acl WHERE destination_device_id = ?',
                    [$destination->getId()]
                )
            );

            $connection->executeStatement(
                "UPDATE supla_dev_channel
                    SET type = 11000, func = 700,
                        properties = JSON_OBJECT('actionTriggerCapabilities', JSON_ARRAY(1))
                  WHERE id = 1"
            );
            $connection->executeStatement(
                'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                [1, $destination->getId(), 1, 4, 1, 1]
            );
            $action = $connection->fetchAssociative(
                'SELECT permissions, status FROM supla_suplan_acl WHERE destination_device_id = ?',
                [$destination->getId()]
            );
            self::assertSame(4, (int)$action['permissions']);
            self::assertSame(1, (int)$action['status']);
        } finally {
            $connection->rollBack();
        }
    }

    public function testInvalidActionCapabilitiesLeaveAcceptedReadContributionUntouched() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (1, ?)',
                [$destination->getId()]
            );
            $connection->executeStatement(
                "UPDATE supla_dev_channel SET type = 11000, func = 700, properties = JSON_OBJECT('other', 1) WHERE id = 1"
            );
            $connection->executeStatement(
                'CALL supla_suplan_accept_identity(?, ?, ?, ?)',
                [1, 1, 7, pack('N', 1)]
            );
            $connection->executeStatement(
                'INSERT INTO supla_suplan_acl
                    (user_id, source_device_id, source_channel_id, destination_device_id, origin,
                     permissions, status, peer_requested, source_type, source_function, revision, created_at)
                 SELECT 1, 1, id, ?, 2, 1, 2, 0, type, func, 1, UTC_TIMESTAMP()
                   FROM supla_dev_channel WHERE id = 1',
                [$destination->getId()]
            );

            foreach (
                [
                "JSON_OBJECT('other', 1)",
                "JSON_OBJECT('actionTriggerCapabilities', JSON_ARRAY())",
                ] as $properties
            ) {
                $connection->executeStatement(
                    "UPDATE supla_dev_channel SET properties = $properties WHERE id = 1"
                );
                try {
                    $connection->executeStatement(
                        'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                        [1, $destination->getId(), 1, 4, 1, 1]
                    );
                    self::fail('ACTION without advertised capabilities must be rejected.');
                } catch (Exception $e) {
                    self::assertStringContainsString('Invalid SupLAN resource', $e->getMessage());
                }
                self::assertSame(
                    1,
                    (int)$connection->fetchOne(
                        'SELECT COUNT(*) FROM supla_suplan_acl
                          WHERE destination_device_id = ? AND origin = 2 AND status = 2 AND permissions = 1',
                        [$destination->getId()]
                    )
                );
                self::assertSame(
                    0,
                    (int)$connection->fetchOne(
                        'SELECT COUNT(*) FROM supla_suplan_acl
                          WHERE destination_device_id = ? AND open_request = 1',
                        [$destination->getId()]
                    )
                );
            }

            $connection->executeStatement(
                "UPDATE supla_dev_channel
                    SET properties = JSON_OBJECT('actionTriggerCapabilities', JSON_ARRAY(1))
                  WHERE id = 1"
            );
            $connection->executeStatement(
                'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                [1, $destination->getId(), 1, 4, 1, 1]
            );
            $request = $connection->fetchAssociative(
                'SELECT permissions, status FROM supla_suplan_acl
                  WHERE destination_device_id = ? AND open_request = 1',
                [$destination->getId()]
            );
            self::assertSame(4, (int)$request['permissions']);
            self::assertSame(1, (int)$request['status']);
            self::assertSame(
                1,
                (int)$connection->fetchOne(
                    'SELECT COUNT(*) FROM supla_suplan_acl
                      WHERE destination_device_id = ? AND status = 2 AND permissions = 1',
                    [$destination->getId()]
                )
            );
        } finally {
            $connection->rollBack();
        }
    }

    public function testIneligibleControlDemandCannotWidenEligibleReadRequest() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (1, ?)',
                [$destination->getId()]
            );
            $connection->executeStatement(
                'CALL supla_suplan_accept_identity(?, ?, ?, ?)',
                [1, 1, 7, pack('N', 1)]
            );

            // A reconcile-only/configuration CONTROL demand must not leak into
            // a separate approval-eligible DIY READ request.
            $connection->executeStatement(
                'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                [1, $destination->getId(), 1, 2, 1, 0]
            );
            $connection->executeStatement(
                'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                [1, $destination->getId(), 1, 1, 1, 1]
            );

            $request = $connection->fetchAssociative(
                'SELECT permissions, status, revision FROM supla_suplan_acl
                  WHERE destination_device_id = ? AND open_request = 1',
                [$destination->getId()]
            );
            self::assertSame(1, (int)$request['permissions']);
            self::assertSame(1, (int)$request['status']);
            self::assertSame(1, (int)$request['revision']);
        } finally {
            $connection->rollBack();
        }
    }

    public function testPeerAndStreamReadRequestsAreOrderIndependentAndEquivalentCallsAreNoOps() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $firstDestination = $this->createDeviceFull($user->getLocations()[0]);
        $secondDestination = $this->createDeviceFull($user->getLocations()[0]);
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (1, ?, ?)',
                [$firstDestination->getId(), $secondDestination->getId()]
            );
            $connection->executeStatement(
                'CALL supla_suplan_accept_identity(?, ?, ?, ?)',
                [1, 1, 7, pack('N', 1)]
            );

            // PEER READ first: repeat and then add equivalent STREAM READ.
            foreach ([1, 1, 2] as $mode) {
                $connection->executeStatement(
                    'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                    [1, $firstDestination->getId(), 1, 1, $mode, 1]
                );
            }
            $peerFirst = $connection->fetchAssociative(
                'SELECT permissions, peer_requested, revision FROM supla_suplan_acl WHERE destination_device_id = ?',
                [$firstDestination->getId()]
            );
            $this->assertEquals(1, $peerFirst['permissions']);
            $this->assertEquals(1, $peerFirst['peer_requested']);
            $this->assertEquals(1, $peerFirst['revision']);

            // STREAM READ first: equivalent retry is a no-op; PEER READ changes
            // only peer_requested and must therefore advance the revision.
            foreach ([2, 2] as $mode) {
                $connection->executeStatement(
                    'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                    [1, $secondDestination->getId(), 1, 1, $mode, 1]
                );
            }
            $streamFirst = $connection->fetchAssociative(
                'SELECT permissions, peer_requested, revision FROM supla_suplan_acl WHERE destination_device_id = ?',
                [$secondDestination->getId()]
            );
            $this->assertEquals(1, $streamFirst['permissions']);
            $this->assertEquals(0, $streamFirst['peer_requested']);
            $this->assertEquals(1, $streamFirst['revision']);

            $connection->executeStatement(
                'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                [1, $secondDestination->getId(), 1, 1, 1, 1]
            );
            $peerAdded = $connection->fetchAssociative(
                'SELECT permissions, peer_requested, revision FROM supla_suplan_acl WHERE destination_device_id = ?',
                [$secondDestination->getId()]
            );
            $this->assertEquals(1, $peerAdded['permissions']);
            $this->assertEquals(1, $peerAdded['peer_requested']);
            $this->assertEquals(2, $peerAdded['revision']);

            // Once PEER demand is recorded, equivalent requests in either mode
            // must not revise the request again.
            foreach ([1, 2, 1, 2] as $mode) {
                $connection->executeStatement(
                    'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                    [1, $secondDestination->getId(), 1, 1, $mode, 1]
                );
            }
            $equivalentNoOps = $connection->fetchAssociative(
                'SELECT permissions, peer_requested, revision FROM supla_suplan_acl WHERE destination_device_id = ?',
                [$secondDestination->getId()]
            );
            $this->assertEquals($peerFirst['permissions'], $equivalentNoOps['permissions']);
            $this->assertEquals($peerFirst['peer_requested'], $equivalentNoOps['peer_requested']);
            // The final state is transport-order independent, but STREAM-first
            // must record the false-to-true peer_requested transition.
            $this->assertEquals(2, $equivalentNoOps['revision']);
        } finally {
            $connection->rollBack();
        }
    }

    public function testRejectedReadDoesNotWidenOrRecordLaterPeerDemand() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (1, ?)',
                [$destination->getId()]
            );
            $connection->executeStatement(
                'CALL supla_suplan_accept_identity(?, ?, ?, ?)',
                [1, 1, 7, pack('N', 1)]
            );
            $connection->executeStatement(
                'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                [1, $destination->getId(), 1, 1, 2, 1]
            );
            $connection->executeStatement(
                'UPDATE supla_suplan_acl SET status = 3 WHERE destination_device_id = ?',
                [$destination->getId()]
            );

            $connection->executeStatement(
                'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                [1, $destination->getId(), 1, 2, 1, 1]
            );

            $rejected = $connection->fetchAssociative(
                'SELECT status, permissions, peer_requested, revision FROM supla_suplan_acl WHERE destination_device_id = ?',
                [$destination->getId()]
            );
            $this->assertEquals(3, $rejected['status']);
            $this->assertEquals(1, $rejected['permissions']);
            $this->assertEquals(0, $rejected['peer_requested']);
            $this->assertEquals(1, $rejected['revision']);
        } finally {
            $connection->rollBack();
        }
    }

    public function testStreamReadSupportsUnflaggedLegacyAndVirtualSourceChannelsWithoutPeerRows() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $legacySource = $this->createDevice($user->getLocations()[0], [
            [ChannelType::THERMOMETERDS18B20, ChannelFunction::THERMOMETER],
        ]);
        $virtualSource = $this->createDevice($user->getLocations()[0], [
            [ChannelType::THERMOMETERDS18B20, ChannelFunction::THERMOMETER],
        ]);
        $legacyChannel = $legacySource->getChannels()[0];
        $virtualChannel = $virtualSource->getChannels()[0];
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'UPDATE supla_iodevice SET flags = flags | 524288 WHERE id = ?',
                [$destination->getId()]
            );
            $connection->executeStatement(
                'UPDATE supla_dev_channel SET is_virtual = 1 WHERE id = ?',
                [$virtualChannel->getId()]
            );

            foreach ([$legacyChannel, $virtualChannel] as $channel) {
                $connection->executeStatement(
                    'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                    [1, $destination->getId(), $channel->getId(), 1, 2, 1]
                );
            }

            $this->assertEquals(2, $connection->fetchOne(
                'SELECT COUNT(*) FROM supla_suplan_acl WHERE destination_device_id = ?',
                [$destination->getId()]
            ));
            $this->assertEquals(2, $connection->fetchOne(
                'SELECT COUNT(*) FROM supla_suplan_acl WHERE destination_device_id = ? AND peer_requested = 0',
                [$destination->getId()]
            ));
            $this->assertEquals(0, $connection->fetchOne(
                'SELECT COUNT(*) FROM supla_suplan_peer_state WHERE destination_device_id = ?',
                [$destination->getId()]
            ));
        } finally {
            $connection->rollBack();
        }
    }

    public function testProjectionReadsAcceptedAclAfterOlderRepeatableReadSnapshot() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $connection = $this->getEntityManager()->getConnection();
        $other = DriverManager::getConnection($connection->getParams());
        $original = $connection->fetchAssociative(
            'SELECT flags, suplan_root_epoch, suplan_accepted_channels FROM supla_iodevice WHERE id = 1'
        );
        $snapshotSetting = $connection->fetchAssociative("SHOW SESSION VARIABLES LIKE 'innodb_snapshot_isolation'");
        $snapshotSetting = $snapshotSetting ? array_change_key_case($snapshotSetting) : [];
        $snapshotIsolation = in_array(strtoupper((string)($snapshotSetting['value'] ?? 'OFF')), ['1', 'ON'], true);
        try {
            $connection->executeStatement('UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (1, ?)', [$destination->getId()]);
            $connection->executeStatement(
                'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = 1',
                [pack('N', 1)]
            );
            $connection->executeStatement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $connection->beginTransaction();
            $this->assertEquals(0, $connection->fetchOne('SELECT COUNT(*) FROM supla_suplan_acl WHERE destination_device_id = ?', [$destination->getId()]));
            $other->executeStatement(
                'INSERT INTO supla_suplan_acl
                    (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                     source_type, source_function, created_at)
                 SELECT 1, 1, id, ?, 2, 1, 2, type, func, UTC_TIMESTAMP() FROM supla_dev_channel WHERE id = 1',
                [$destination->getId()]
            );
            $this->assertEquals(0, $connection->fetchOne('SELECT COUNT(*) FROM supla_suplan_acl WHERE destination_device_id = ?', [$destination->getId()]));
            try {
                $connection->executeStatement('CALL supla_suplan_project(?, ?, ?, ?)', [1, 1, $destination->getId(), 1]);
                $this->assertSame("010000000101", bin2hex($connection->fetchOne(
                    'SELECT canonical_acl FROM supla_suplan_peer_state WHERE source_device_id = 1 AND destination_device_id = ?',
                    [$destination->getId()]
                )));
            } catch (Exception $e) {
                if (!$snapshotIsolation) {
                    throw $e;
                }
                $this->assertStringContainsString('1020', $e->getMessage());
                $connection->close();
            }
        } finally {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $other->executeStatement('DELETE FROM supla_suplan_acl WHERE destination_device_id = ?', [$destination->getId()]);
            $other->executeStatement(
                'UPDATE supla_iodevice SET flags = ?, suplan_root_epoch = ?, suplan_accepted_channels = ? WHERE id = 1',
                array_values($original)
            );
            $other->close();
        }
    }

    public function testPendingRequestUsesCurrentEntryAfterOlderRepeatableReadSnapshot() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $connection = $this->getEntityManager()->getConnection();
        $other = DriverManager::getConnection($connection->getParams());
        $snapshotIsolationSetting = $connection->fetchAssociative(
            "SHOW SESSION VARIABLES LIKE 'innodb_snapshot_isolation'"
        );
        $snapshotIsolationSetting = $snapshotIsolationSetting ? array_change_key_case($snapshotIsolationSetting) : [];
        $snapshotIsolation = in_array(
            strtoupper((string)($snapshotIsolationSetting['value'] ?? 'OFF')),
            ['1', 'ON'],
            true
        );
        $previousDevices = $connection->fetchAllAssociative(
            'SELECT id, flags, suplan_root_epoch, suplan_accepted_channels
             FROM supla_iodevice WHERE id IN (1, ?)',
            [$destination->getId()]
        );
        try {
            // Establish valid peer identity before the old snapshot. The competing
            // transaction below changes only the pending ACL row; changing device
            // identity concurrently makes MariaDB reject its later locking read
            // with 1020, which is not the stale-ACL scenario this test targets.
            $connection->beginTransaction();
            $connection->executeStatement('UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (1, ?)', [
                $destination->getId(),
            ]);
            $connection->executeStatement(
                'CALL supla_suplan_accept_identity(?, ?, ?, ?)',
                [1, 1, 7, pack('N', 1)]
            );
            $connection->commit();

            $connection->executeStatement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $connection->beginTransaction();
            $connection->executeQuery(
                'SELECT id FROM supla_suplan_acl WHERE destination_device_id = ?',
                [$destination->getId()]
            )->fetchOne();
            $this->assertEquals(0, $connection->fetchOne(
                'SELECT COUNT(*) FROM supla_suplan_acl WHERE destination_device_id = ?',
                [$destination->getId()]
            ));

            $other->beginTransaction();
            try {
                $other->fetchOne('SELECT id FROM supla_user WHERE id = ? FOR UPDATE', [1]);
                $other->executeStatement(
                    'INSERT INTO supla_suplan_acl
                        (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                         peer_requested, source_type, source_function, revision, created_at, open_request)
                     SELECT 1, 1, id, ?, 2, 1, 1, 0, type, func, 1, UTC_TIMESTAMP(), 1
                     FROM supla_dev_channel WHERE id = 1',
                    [$destination->getId()]
                );
                $other->commit();
            } catch (\Throwable $e) {
                $other->rollBack();
                throw $e;
            }

            // The repeatable-read snapshot cannot see the inserted row. With
            // innodb_snapshot_isolation=OFF, the procedure's locking current
            // read sees and widens it. With it ON, MariaDB rejects the locking
            // read with ER_CHECKREAD (1020); that transaction must fail closed
            // and be retried from a fresh snapshot.
            $this->assertEquals(0, $connection->fetchOne(
                'SELECT COUNT(*) FROM supla_suplan_acl WHERE destination_device_id = ?',
                [$destination->getId()]
            ));
            if ($snapshotIsolation) {
                try {
                    $connection->executeStatement(
                        'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                        [1, $destination->getId(), 1, 2, 1, 1]
                    );
                    $this->fail('MariaDB snapshot isolation must reject the stale-snapshot locking read');
                } catch (Exception $e) {
                    $this->assertStringContainsString('1020', $e->getMessage());
                    $this->assertStringContainsString('supla_suplan_acl', $e->getMessage());
                }

                // MariaDB rolls back the complete transaction for ER_CHECKREAD.
                // Discard DBAL's stale transaction bookkeeping and inspect/retry
                // on the second connection using a fresh transaction snapshot.
                $connection->close();
                $unchanged = $other->fetchAssociative(
                    'SELECT status, permissions, peer_requested, revision FROM supla_suplan_acl
                     WHERE destination_device_id = ? AND open_request = 1',
                    [$destination->getId()]
                );
                $this->assertEquals(1, $unchanged['status']);
                $this->assertEquals(1, $unchanged['permissions']);
                $this->assertEquals(0, $unchanged['peer_requested']);
                $this->assertEquals(1, $unchanged['revision']);

                $other->beginTransaction();
                try {
                    $other->executeStatement(
                        'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                        [1, $destination->getId(), 1, 2, 1, 1]
                    );
                    $retried = $other->fetchAssociative(
                        'SELECT status, permissions, peer_requested, revision FROM supla_suplan_acl
                         WHERE destination_device_id = ? AND open_request = 1',
                        [$destination->getId()]
                    );
                    $other->commit();
                } catch (\Throwable $e) {
                    if ($other->isTransactionActive()) {
                        $other->rollBack();
                    }
                    throw $e;
                }
                $this->assertEquals(1, $retried['status']);
                $this->assertEquals(2, $retried['permissions']);
                $this->assertEquals(1, $retried['peer_requested']);
                $this->assertEquals(2, $retried['revision']);
            } else {
                $connection->executeStatement(
                    'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                    [1, $destination->getId(), 1, 2, 1, 1]
                );
                $current = $connection->fetchAssociative(
                    'SELECT status, permissions, peer_requested, revision FROM supla_suplan_acl
                     WHERE destination_device_id = ? FOR UPDATE',
                    [$destination->getId()]
                );
                $this->assertEquals(1, $current['status']);
                $this->assertEquals(2, $current['permissions']);
                $this->assertEquals(1, $current['peer_requested']);
                $this->assertEquals(2, $current['revision']);
            }
        } finally {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            // The concurrent connection committed the inserted open request;
            // remove it and restore fixture device state so this test is isolated.
            $other->beginTransaction();
            try {
                $other->executeStatement(
                    'DELETE FROM supla_suplan_acl
                     WHERE user_id = 1 AND destination_device_id = ? AND source_channel_id = 1
                       AND origin = 2 AND open_request = 1',
                    [$destination->getId()]
                );
                foreach ($previousDevices as $device) {
                    $other->executeStatement(
                        'UPDATE supla_iodevice
                         SET flags = ?, suplan_root_epoch = ?, suplan_accepted_channels = ?
                         WHERE id = ?',
                        [
                            $device['flags'],
                            $device['suplan_root_epoch'],
                            $device['suplan_accepted_channels'],
                            $device['id'],
                        ]
                    );
                }
                $other->commit();
            } catch (\Throwable $e) {
                $other->rollBack();
                throw $e;
            }
            $other->close();
        }
    }

    public function testStreamPendingDoesNotRequireSourcePeerIdentity() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $source = $this->createDevice($user->getLocations()[0], [
            [ChannelType::THERMOMETERDS18B20, ChannelFunction::THERMOMETER],
        ]);
        $channelId = $source->getChannels()[0]->getId();
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'UPDATE supla_iodevice SET flags = flags | 524288 WHERE id = ?',
                [$destination->getId()]
            );
            $connection->executeStatement(
                'UPDATE supla_iodevice
                 SET flags = flags & ~524288, suplan_root_epoch = NULL, suplan_accepted_channels = NULL
                 WHERE id = ?',
                [$source->getId()]
            );

            $connection->executeStatement(
                'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                [1, $destination->getId(), $channelId, 1, 2, 1]
            );
            $entry = $connection->fetchAssociative('SELECT * FROM supla_suplan_acl WHERE destination_device_id = ?', [
                $destination->getId(),
            ]);
            $this->assertNotFalse($entry);
            $this->assertEquals(1, $entry['permissions']);
            $this->assertEquals(0, $entry['peer_requested']);

            try {
                $connection->executeStatement(
                    'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                    [1, $destination->getId(), $channelId, 1, 1, 1]
                );
                $this->fail('Peer demand without an accepted Source identity must be rejected');
            } catch (Exception $e) {
                $this->assertStringContainsString('Invalid SupLAN peer resource', $e->getMessage());
            }
            $after = $connection->fetchAssociative('SELECT * FROM supla_suplan_acl WHERE id = ?', [$entry['id']]);
            $this->assertEquals(1, $after['permissions']);
            $this->assertEquals(0, $after['peer_requested']);
            $this->assertEquals(1, $after['revision']);
        } finally {
            $connection->rollBack();
        }
    }

    public function testAcceptedControlCoversManualStreamReadWithoutCreatingRequest() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'UPDATE supla_iodevice SET flags = flags | 524288 WHERE id = ?',
                [$destination->getId()]
            );
            $connection->executeStatement(
                'INSERT INTO supla_suplan_acl
                    (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                     source_type, source_function, revision, created_at)
                 SELECT 1, 1, id, ?, 2, 2, 2, type, func, 1, UTC_TIMESTAMP()
                 FROM supla_dev_channel WHERE id = 1',
                [$destination->getId()]
            );
            $accepted = $connection->fetchAssociative(
                'SELECT * FROM supla_suplan_acl WHERE destination_device_id = ?',
                [$destination->getId()]
            );

            $connection->executeStatement(
                'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                [1, $destination->getId(), 1, 1, 2, 1]
            );

            $this->assertEquals(1, $connection->fetchOne(
                'SELECT COUNT(*) FROM supla_suplan_acl WHERE destination_device_id = ?',
                [$destination->getId()]
            ));
            $after = $connection->fetchAssociative('SELECT * FROM supla_suplan_acl WHERE id = ?', [$accepted['id']]);
            $this->assertEquals(2, $after['permissions']);
            $this->assertEquals($accepted['revision'], $after['revision']);
            $this->assertEquals($accepted['created_at'], $after['created_at']);
        } finally {
            $connection->rollBack();
        }
    }

    public function testPeerDemandAfterStreamReadApprovalDoesNotMutateAcceptedEntry() {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $destination = $this->createDeviceFull($user->getLocations()[0]);
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (1, ?)',
                [$destination->getId()]
            );
            $connection->executeStatement(
                'CALL supla_suplan_accept_identity(?, ?, ?, ?)',
                [1, 1, 7, pack('N', 1)]
            );

            // A STREAM-only READ request is accepted without creating a peer.
            $connection->executeStatement(
                'CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)',
                [1, $destination->getId(), 1, 1, 2, 1]
            );
            $entry = $connection->fetchAssociative(
                'SELECT id, permissions, status, peer_requested, revision, created_at, decided_at, open_request
                 FROM supla_suplan_acl WHERE destination_device_id = ?',
                [$destination->getId()]
            );
            $this->assertEquals(1, $entry['permissions']);
            $this->assertEquals(0, $entry['peer_requested']);
            $this->assertEquals(1, $entry['revision']);
            $this->assertEquals(0, $connection->fetchOne(
                'SELECT COUNT(*) FROM supla_suplan_peer_state WHERE destination_device_id = ?',
                [$destination->getId()]
            ));

            // Simulate the Cloud approval transition; the subsequent calls are
            // the actual Core peer-demand procedure calls under test.
            $connection->executeStatement(
                'UPDATE supla_suplan_acl
                 SET status = 2, decided_at = UTC_TIMESTAMP(6), open_request = NULL
                 WHERE id = ? AND status = 1',
                [$entry['id']]
            );
            $acceptedBefore = $connection->fetchAssociative(
                'SELECT id, permissions, status, peer_requested, revision, created_at, decided_at, open_request
                 FROM supla_suplan_acl WHERE id = ?',
                [$entry['id']]
            );
            $this->assertEquals(2, $acceptedBefore['status']);
            $this->assertNull($acceptedBefore['open_request']);

            $expectedAcl = "\x01" . pack('N', 1) . "\x01";
            for ($attempt = 0; $attempt < 2; ++$attempt) {
                // Repeated PEER use must remain a technical no-op for consent.
                $connection->executeStatement(
                    'CALL supla_suplan_peer_demand(?, ?, ?)',
                    [1, $destination->getId(), 1]
                );
                $peer = $connection->fetchAssociative(
                    'SELECT canonical_acl FROM supla_suplan_peer_state
                     WHERE user_id = 1 AND source_device_id = 1 AND destination_device_id = ?',
                    [$destination->getId()]
                );
                $this->assertNotFalse($peer);
                $this->assertSame($expectedAcl, $peer['canonical_acl']);
                $acceptedAfter = $connection->fetchAssociative(
                    'SELECT id, permissions, status, peer_requested, revision, created_at, decided_at, open_request
                     FROM supla_suplan_acl WHERE id = ?',
                    [$entry['id']]
                );
                $this->assertSame($acceptedBefore, $acceptedAfter);
            }
        } finally {
            $connection->rollBack();
        }
    }

    public function testProjectionRejectsBindingOverflowWithoutTruncatingThePreviousSnapshot(): void {
        $user = $this->getEntityManager()->getRepository(\App\Entity\Main\User::class)->find(1);
        $source = $this->createDevice($user->getLocations()[0], array_fill(0, 71, [
            ChannelType::HVAC, ChannelFunction::HVAC_THERMOSTAT,
        ]));
        $target = $this->createDevice($user->getLocations()[0], [[ChannelType::RELAY, ChannelFunction::PUMPSWITCH]]);
        $relay = $target->getChannels()[0]->getId();
        $ids = array_map(fn($channel) => $channel->getId(), $source->getChannels()->toArray());
        sort($ids);
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement('UPDATE supla_iodevice SET flags = flags | 524288 WHERE id IN (?, ?)', [
                $source->getId(), $target->getId(),
            ]);
            $connection->executeStatement('CALL supla_suplan_accept_identity(?, ?, ?, ?)', [1, $source->getId(), 1, pack('N*', ...$ids)]);
            $project = fn() => $connection->executeStatement('CALL supla_suplan_project(?, ?, ?, ?)', [
                1, $source->getId(), $target->getId(), 1,
            ]);
            $read = fn() => $connection->fetchAssociative(
                'SELECT canonical_bindings, change_revision FROM supla_suplan_peer_state WHERE source_device_id = ?',
                [$source->getId()]
            );
            foreach (array_reverse($ids) as $index => $id) {
                if ($index === 70) {
                    $project();
                    $before = $read();
                    $this->assertSame(implode('', array_map(fn($id) => pack('NN', $id, $relay), array_slice($ids, 1))), $before['canonical_bindings']);
                }
                $connection->executeStatement(
                    'INSERT INTO supla_suplan_acl
                        (user_id, source_device_id, source_channel_id, destination_device_id, configuration_channel_id,
                         configuration_key, binding_target_channel_id, origin, permissions, status, source_type, source_function, created_at)
                     SELECT 1, ?, id, ?, id, ?, ?, 1, 1, 2, type, func, UTC_TIMESTAMP() FROM supla_dev_channel WHERE id = ?',
                    [$source->getId(), $target->getId(), 'pumpSwitchChannelId', $relay, $id]
                );
            }
            try {
                $project();
                $this->fail('A 71st pair must be rejected');
            } catch (Exception $e) {
                $this->assertStringContainsString('binding capacity exceeded', $e->getMessage());
            }
            $this->assertSame($before, $read());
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
