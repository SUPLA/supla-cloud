<?php
/*
 Copyright (C) AC SOFTWARE SP. Z O.O.

 This program is free software; you can redistribute it and/or
 modify it under the terms of the GNU General Public License
 as published by the Free Software Foundation; either version 2
 of the License, or (at your option) any later version.
 */

namespace App\Tests\Integration\Controller;

use App\Auth\OAuthScope;
use App\Entity\EntityUtils;
use App\Entity\Main\AccessID;
use App\Entity\Main\IODevice;
use App\Entity\Main\OAuth\AccessToken;
use App\Enums\ChannelFunction;
use App\Enums\ChannelType;
use App\Enums\IoDeviceFlags;
use App\Repository\ApiClientRepository;
use App\Supla\SuplaServerMock;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\Traits\ResponseAssertions;
use App\Tests\Integration\Traits\SuplaApiHelper;
use App\Tests\Integration\Traits\SuplaAssertions;
use DateTime;

/** @small */
class SupLanControllerIntegrationTest extends IntegrationTestCase {
    use SuplaApiHelper;
    use ResponseAssertions;
    use SuplaAssertions;

    private $user;
    private ?IODevice $sourceDevice = null;
    private ?IODevice $destinationDevice = null;
    private ?int $entryId = null;

    protected function initializeDatabaseForTests() {
        $this->user = $this->createConfirmedUser(bin2hex(random_bytes(8)) . '@supla.org');
        $location = $this->createLocation($this->user);
        $this->sourceDevice = $this->createDevice($location, [[ChannelType::SENSORNO, ChannelFunction::HUMIDITY]]);
        $this->destinationDevice = $this->createDevice($location, [
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH],
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH],
        ]);
        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE supla_iodevice SET flags = COALESCE(flags, 0) | ? WHERE id = ?',
            [IoDeviceFlags::SUPLAN_SUPPORTED, $this->destinationDevice->getId()]
        );

        $this->entryId = $this->insertEntry();
    }

    private function insertEntry(
        int $origin = 2,
        int $status = 1,
        ?bool $peerRequested = false,
        ?int $configurationChannelId = null,
        ?string $configurationKey = null,
        ?int $bindingTargetChannelId = null
    ): int {
        $source = $this->sourceDevice->getChannels()[0];
        $connection = $this->getEntityManager()->getConnection();
        $connection->insert('supla_suplan_acl', [
            'user_id' => $this->user->getId(),
            'source_device_id' => $this->sourceDevice->getId(),
            'source_channel_id' => $source->getId(),
            'destination_device_id' => $this->destinationDevice->getId(),
            'origin' => $origin,
            'configuration_channel_id' => $configurationChannelId,
            'configuration_key' => $configurationKey,
            'binding_target_channel_id' => $bindingTargetChannelId,
            'permissions' => 1,
            'status' => $status,
            'peer_requested' => $origin === 1 ? null : (int)$peerRequested,
            'source_type' => $source->getType()->getId(),
            'source_function' => $source->getFunction()->getId(),
            'revision' => 1,
            'created_at' => gmdate('Y-m-d H:i:s'),
            'decided_at' => null,
            'open_request' => $origin === 1 ? null : ($status === 2 ? null : 1),
        ]);
        return (int)$connection->lastInsertId();
    }

    public function testUnifiedListReturnsStableEntryShapeAndOmitsTechnicalRequestContext() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/resource-access?deviceId=' . $this->destinationDevice->getId());

        $this->assertStatusCode(200, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        self::assertCount(1, $content['items']);
        self::assertSame($this->entryId, $content['items'][0]['id']);
        self::assertSame('MANUAL', $content['items'][0]['origin']);
        self::assertSame(['READ'], $content['items'][0]['permissions']);
        self::assertSame('pending', $content['items'][0]['status']);
        self::assertSame(['approve', 'reject', 'remove'], $content['items'][0]['actions']);
        self::assertArrayNotHasKey('peerRequested', $content['items'][0]);
        self::assertArrayNotHasKey('nextCursor', $content);
    }

    public function testListReturnsPermissionNamesAndControlImpliesRead() {
        $connection = $this->getEntityManager()->getConnection();
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/resource-access?deviceId=' . $this->destinationDevice->getId());
        $this->assertStatusCode(200, $client->getResponse());
        self::assertSame(['READ'], json_decode($client->getResponse()->getContent(), true)['items'][0]['permissions']);

        foreach ([2 => ['READ', 'CONTROL'], 4 => ['ACTION']] as $mask => $expected) {
            $connection->executeStatement('UPDATE supla_suplan_acl SET permissions = ? WHERE id = ?', [$mask, $this->entryId]);
            $client->apiRequestV24('GET', '/api/resource-access?deviceId=' . $this->destinationDevice->getId());
            $this->assertStatusCode(200, $client->getResponse());
            self::assertSame($expected, json_decode($client->getResponse()->getContent(), true)['items'][0]['permissions']);
        }
        $connection->executeStatement('UPDATE supla_suplan_acl SET permissions = 1 WHERE id = ?', [$this->entryId]);
    }

    public function testActionsAcceptPermissionNamesAndCompareControlSemantically() {
        $this->createRequestFixture();
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement('UPDATE supla_suplan_acl SET permissions = 2 WHERE id = ?', [$this->entryId]);

        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', [
            'expectedStatus' => 'pending',
            'permissions' => ['CONTROL', 'READ'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $result = json_decode($client->getResponse()->getContent(), true);
        self::assertSame(['READ', 'CONTROL'], $result['permissions']);
        self::assertSame(2, (int)$connection->fetchOne(
            'SELECT permissions FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        ));
    }

    public function testActionsRejectUnknownPermissionNamesWithoutMutation() {
        $client = $this->createAuthenticatedClient($this->user);
        foreach ([['READ', 'UNKNOWN'], ['READ', 'READ'], ['CONTROL'], [], 1, ['READ' => 'READ']] as $permissions) {
            $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', [
                'expectedStatus' => 'pending',
                'permissions' => $permissions,
                'revision' => 1,
            ]);
            $this->assertStatusCode(400, $client->getResponse());
        }
        self::assertSame(1, (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT status FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        ));
    }

    public function testActionsRequirePermissionsToBeAJsonArray() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24(
            'POST',
            '/api/resource-access/' . $this->entryId . '/approve',
            '{"expectedStatus":"pending","permissions":{"0":"READ"},"revision":1}'
        );
        $this->assertStatusCode(400, $client->getResponse());
        self::assertSame(1, (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT status FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        ));
    }

    public function testActionsAcceptUnorderedReadAndActionPermissionSet() {
        $this->createRequestFixture();
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement('UPDATE supla_suplan_acl SET permissions = 5 WHERE id = ?', [$this->entryId]);

        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/reject', [
            'expectedStatus' => 'pending',
            'permissions' => ['ACTION', 'READ'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $result = json_decode($client->getResponse()->getContent(), true);
        self::assertSame(['READ', 'ACTION'], $result['permissions']);
        self::assertSame('rejected', $result['status']);
    }

    public function testListReturnsAllEntriesWithoutPagination() {
        $ids = [$this->entryId];
        for ($i = 0; $i < 105; ++$i) {
            $ids[] = $this->insertEntry(
                origin: 1,
                status: 2,
                peerRequested: null,
                configurationChannelId: $this->destinationDevice->getChannels()[0]->getId(),
                configurationKey: "listTest:$i"
            );
        }
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/resource-access?deviceId=' . $this->destinationDevice->getId());

        $this->assertStatusCode(200, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        self::assertSame($ids, array_column($content['items'], 'id'));
        self::assertArrayNotHasKey('nextCursor', $content);
    }

    public function testSingleEntryEndpointIsNotAvailable() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/resource-access/' . $this->entryId);
        $this->assertStatusCode(404, $client->getResponse());
    }

    public function testStatusFilterAcceptsNamesAndNumericValues() {
        $client = $this->createAuthenticatedClient($this->user);
        foreach (['pending', 'PENDING', '1', '%20pending%20'] as $status) {
            $client->apiRequestV24('GET', '/api/resource-access?status=' . $status);
            $this->assertStatusCode(200, $client->getResponse());
            self::assertSame([$this->entryId], array_column(json_decode($client->getResponse()->getContent(), true)['items'], 'id'));
        }
        foreach (['invalid', '99'] as $status) {
            $client->apiRequestV24('GET', '/api/resource-access?status=' . $status);
            $this->assertStatusCode(400, $client->getResponse());
        }
    }

    public function testActionRejectsMissingAndOtherUsersEntries() {
        $otherUser = $this->createConfirmedUser(bin2hex(random_bytes(8)) . '@supla.org');
        $client = $this->createAuthenticatedClient($otherUser);
        $snapshot = ['expectedStatus' => 'pending', 'permissions' => ['READ'], 'revision' => 1];
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', $snapshot);
        $this->assertStatusCode(403, $client->getResponse());
        $client->apiRequestV24('POST', '/api/resource-access/2147483647/approve', $snapshot);
        $this->assertStatusCode(404, $client->getResponse());
        self::assertSame(1, (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT status FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        ));
    }

    public function testReadOnlyTokenGetsNoPermittedActions() {
        $client = $this->createReadOnlyClient();
        $client->request('GET', '/api/resource-access?deviceId=' . $this->destinationDevice->getId());

        $this->assertStatusCode(200, $client->getResponse());
        $item = json_decode($client->getResponse()->getContent(), true)['items'][0];
        self::assertSame([], $item['actions']);

        $client->request(
            'POST',
            '/api/resource-access/' . $this->entryId . '/approve',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['expectedStatus' => 'pending', 'permissions' => ['READ'], 'revision' => 1])
        );
        $this->assertStatusCode(403, $client->getResponse());
    }

    public function testStaleManualDecisionReturnsRefreshConflictWithoutMutatingEntry() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', [
            'expectedStatus' => 'rejected',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);

        $this->assertStatusCode(409, $client->getResponse());
        self::assertSame(
            ['refreshRequired' => true],
            json_decode($client->getResponse()->getContent(), true)
        );
        self::assertSame(1, (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT status FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        ));
    }

    public function testPeerApprovalProjectsAcceptedReadAndCreatesPeerState() {
        $this->createRequestFixture();
        $source = $this->sourceDevice->getChannels()[0];
        $connection = $this->getEntityManager()->getConnection();
        $this->prepareSourcePeerIdentity($source->getId(), $this->destinationDevice->getId());
        $connection->executeStatement(
            'UPDATE supla_suplan_acl SET peer_requested = 1 WHERE id = ?',
            [$this->entryId]
        );

        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', [
            'expectedStatus' => 'pending',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);

        $this->assertStatusCode(200, $client->getResponse());
        $result = json_decode($client->getResponse()->getContent(), true);
        self::assertSame('accepted', $result['status']);
        self::assertSame(2, $result['revision']);
        $peer = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_peer_state WHERE user_id = ? AND source_device_id = ? AND destination_device_id = ?',
            [$this->user->getId(), $this->sourceDevice->getId(), $this->destinationDevice->getId()]
        );
        self::assertNotFalse($peer);
        self::assertNotSame('', $peer['canonical_acl']);
    }

    public function testPeerApprovalDoesNotRevalidateAcceptedChannels() {
        $this->createRequestFixture();
        $connection = $this->getEntityManager()->getConnection();
        $source = $this->sourceDevice->getChannels()[0];
        $this->prepareSourcePeerIdentity($source->getId(), $this->destinationDevice->getId());
        $connection->executeStatement('UPDATE supla_suplan_acl SET peer_requested = 1 WHERE id = ?', [$this->entryId]);
        $connection->executeStatement('UPDATE supla_iodevice SET suplan_accepted_channels = NULL WHERE id = ?', [$this->sourceDevice->getId()]);

        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', [
            'expectedStatus' => 'pending',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        self::assertSame('accepted', json_decode($client->getResponse()->getContent(), true)['status']);
    }

    public function testStreamOnlyApprovalProjectsReadWithoutCreatingPeerState() {
        $this->createRequestFixture();
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', [
            'expectedStatus' => 'pending',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);

        $this->assertStatusCode(200, $client->getResponse());
        self::assertSame('accepted', json_decode($client->getResponse()->getContent(), true)['status']);
        self::assertSame(2, (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT status FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        ));
        self::assertSame(0, (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_peer_state WHERE user_id = ? AND source_device_id = ? AND destination_device_id = ?',
            [$this->user->getId(), $this->sourceDevice->getId(), $this->destinationDevice->getId()]
        ));
    }

    public function testActionApprovalProjectsActionAndRemovalPreservesIndependentRead() {
        $this->createRequestFixture();
        $connection = $this->getEntityManager()->getConnection();
        $sourceChannel = $this->sourceDevice->getChannels()[0];
        $sourceChannelId = $sourceChannel->getId();
        $connection->executeStatement(
            "UPDATE supla_dev_channel
                SET type = 11000, func = 700,
                    properties = JSON_OBJECT('actionTriggerCapabilities', JSON_ARRAY(1))
              WHERE id = ?",
            [$sourceChannelId]
        );
        $connection->executeStatement('DELETE FROM supla_suplan_acl WHERE id = ?', [$this->entryId]);
        $this->getEntityManager()->refresh($sourceChannel);
        $this->prepareSourcePeerIdentity($sourceChannelId, $this->destinationDevice->getId());
        $readEntryId = $this->insertEntry(origin: 2, status: 2, peerRequested: false);

        $this->inTransaction(function ($connection) use ($sourceChannelId) {
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [
                $this->user->getId(),
                $this->destinationDevice->getId(),
                $sourceChannelId,
                4,
                1,
                1,
            ]);
        });
        $actionEntryId = (int)$connection->fetchOne(
            'SELECT id FROM supla_suplan_acl
              WHERE user_id = ? AND destination_device_id = ? AND source_channel_id = ? AND open_request = 1',
            [$this->user->getId(), $this->destinationDevice->getId(), $sourceChannelId]
        );
        self::assertNotSame($readEntryId, $actionEntryId);

        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/resource-access?deviceId=' . $this->destinationDevice->getId());
        $this->assertStatusCode(200, $client->getResponse());
        $itemsById = [];
        foreach (json_decode($client->getResponse()->getContent(), true)['items'] as $item) {
            $itemsById[$item['id']] = $item;
        }
        self::assertSame('accepted', $itemsById[$readEntryId]['status']);
        self::assertSame(['READ'], $itemsById[$readEntryId]['permissions']);
        self::assertSame('pending', $itemsById[$actionEntryId]['status']);
        self::assertSame(['ACTION'], $itemsById[$actionEntryId]['permissions']);

        $client->apiRequestV24('POST', '/api/resource-access/' . $actionEntryId . '/approve', [
            'expectedStatus' => 'pending',
            'permissions' => ['ACTION'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        self::assertSame('accepted', json_decode($client->getResponse()->getContent(), true)['status']);
        $peer = $connection->fetchAssociative(
            'SELECT canonical_acl, acl_revision FROM supla_suplan_peer_state
              WHERE user_id = ? AND source_device_id = ? AND destination_device_id = ?',
            [$this->user->getId(), $this->sourceDevice->getId(), $this->destinationDevice->getId()]
        );
        self::assertSame(
            bin2hex("\x01" . pack('N', $sourceChannelId) . "\x05"),
            bin2hex($peer['canonical_acl'])
        );
        self::assertSame(1, (int)$peer['acl_revision']);

        $client->apiRequestV24('POST', '/api/resource-access/' . $actionEntryId . '/remove', [
            'expectedStatus' => 'accepted',
            'permissions' => ['ACTION'],
            'revision' => 2,
        ]);
        $this->assertStatusCode(204, $client->getResponse());
        self::assertSame(0, (int)$connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ?',
            [$actionEntryId]
        ));
        self::assertSame(2, (int)$connection->fetchOne(
            'SELECT status FROM supla_suplan_acl WHERE id = ?',
            [$readEntryId]
        ));
        $peer = $connection->fetchAssociative(
            'SELECT canonical_acl, acl_revision FROM supla_suplan_peer_state
              WHERE user_id = ? AND source_device_id = ? AND destination_device_id = ?',
            [$this->user->getId(), $this->sourceDevice->getId(), $this->destinationDevice->getId()]
        );
        self::assertSame(
            bin2hex("\x01" . pack('N', $sourceChannelId) . "\x01"),
            bin2hex($peer['canonical_acl'])
        );
        self::assertSame(2, (int)$peer['acl_revision']);
    }

    public function testRejectReconsiderAndRemoveUseEntryLifecycleAndPhysicalDeletion() {
        $this->createRequestFixture();
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/reject', [
            'expectedStatus' => 'pending',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $rejected = json_decode($client->getResponse()->getContent(), true);
        self::assertSame('rejected', $rejected['status']);
        self::assertSame(2, $rejected['revision']);
        self::assertSame(1, (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT open_request FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        ));

        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', [
            'expectedStatus' => 'rejected',
            'permissions' => ['READ'],
            'revision' => 2,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $accepted = json_decode($client->getResponse()->getContent(), true);
        self::assertSame('accepted', $accepted['status']);
        self::assertSame(3, $accepted['revision']);

        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/remove', [
            'expectedStatus' => 'accepted',
            'permissions' => ['READ'],
            'revision' => 3,
        ]);
        $this->assertStatusCode(204, $client->getResponse());
        self::assertSame(0, (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        ));
    }

    public function testControlExtensionLifecyclePreservesAcceptedManualReadAndReprojectsEffectivePermissions() {
        $this->createRequestFixture();
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', [
            'expectedStatus' => 'pending',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $readEntryId = $this->entryId;

        $sourceChannelId = $this->sourceDevice->getChannels()[0]->getId();
        $this->prepareSourcePeerIdentity($sourceChannelId, $this->destinationDevice->getId());
        $this->inTransaction(function ($connection) use ($sourceChannelId) {
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [
                $this->user->getId(), $this->destinationDevice->getId(), $sourceChannelId, 2, 1, 1,
            ]);
        });
        $connection = $this->getEntityManager()->getConnection();
        $controlEntryId = (int)$connection->fetchOne(
            'SELECT id FROM supla_suplan_acl
              WHERE user_id = ? AND destination_device_id = ? AND source_channel_id = ? AND open_request = 1',
            [$this->user->getId(), $this->destinationDevice->getId(), $sourceChannelId]
        );
        self::assertNotSame($readEntryId, $controlEntryId);

        $client->apiRequestV24('GET', '/api/resource-access?deviceId=' . $this->destinationDevice->getId());
        $this->assertStatusCode(200, $client->getResponse());
        $itemsById = [];
        foreach (json_decode($client->getResponse()->getContent(), true)['items'] as $item) {
            $itemsById[$item['id']] = $item;
        }
        self::assertSame('accepted', $itemsById[$readEntryId]['status']);
        self::assertSame(['READ'], $itemsById[$readEntryId]['permissions']);
        self::assertSame('pending', $itemsById[$controlEntryId]['status']);
        self::assertSame(['READ', 'CONTROL'], $itemsById[$controlEntryId]['permissions']);

        $client->apiRequestV24('POST', '/api/resource-access/' . $controlEntryId . '/reject', [
            'expectedStatus' => 'pending',
            'permissions' => ['READ', 'CONTROL'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        self::assertSame('rejected', json_decode($client->getResponse()->getContent(), true)['status']);
        self::assertSame(2, (int)$connection->fetchOne(
            'SELECT status FROM supla_suplan_acl WHERE id = ?',
            [$readEntryId]
        ));

        $client->apiRequestV24('POST', '/api/resource-access/' . $controlEntryId . '/approve', [
            'expectedStatus' => 'rejected',
            'permissions' => ['READ', 'CONTROL'],
            'revision' => 2,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        self::assertSame('accepted', json_decode($client->getResponse()->getContent(), true)['status']);
        $peer = $connection->fetchAssociative(
            'SELECT canonical_acl, acl_revision FROM supla_suplan_peer_state
              WHERE user_id = ? AND source_device_id = ? AND destination_device_id = ?',
            [$this->user->getId(), $this->sourceDevice->getId(), $this->destinationDevice->getId()]
        );
        self::assertSame(bin2hex("\x01" . pack('N', $sourceChannelId) . "\x02"), bin2hex($peer['canonical_acl']));
        self::assertSame(1, (int)$peer['acl_revision']);

        $client->apiRequestV24('POST', '/api/resource-access/' . $controlEntryId . '/remove', [
            'expectedStatus' => 'accepted',
            'permissions' => ['READ', 'CONTROL'],
            'revision' => 3,
        ]);
        $this->assertStatusCode(204, $client->getResponse());
        self::assertSame(0, (int)$connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ?',
            [$controlEntryId]
        ));
        self::assertSame(2, (int)$connection->fetchOne(
            'SELECT status FROM supla_suplan_acl WHERE id = ?',
            [$readEntryId]
        ));
        $peer = $connection->fetchAssociative(
            'SELECT canonical_acl, acl_revision FROM supla_suplan_peer_state
              WHERE user_id = ? AND source_device_id = ? AND destination_device_id = ?',
            [$this->user->getId(), $this->sourceDevice->getId(), $this->destinationDevice->getId()]
        );
        self::assertSame(bin2hex("\x01" . pack('N', $sourceChannelId) . "\x01"), bin2hex($peer['canonical_acl']));
        self::assertSame(2, (int)$peer['acl_revision']);
    }

    public function testPermissionWideningMakesPreviouslyLoadedDecisionSnapshotStale() {
        $this->createRequestFixture();
        $sourceChannelId = $this->sourceDevice->getChannels()[0]->getId();
        $this->prepareSourcePeerIdentity($sourceChannelId, $this->destinationDevice->getId());
        $this->inTransaction(function ($connection) use ($sourceChannelId) {
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [
                $this->user->getId(), $this->destinationDevice->getId(), $sourceChannelId, 2, 1, 1,
            ]);
        });

        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', [
            'expectedStatus' => 'pending',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(409, $client->getResponse());
        self::assertSame(['refreshRequired' => true], json_decode($client->getResponse()->getContent(), true));
        $request = $this->getEntityManager()->getConnection()->fetchAssociative(
            'SELECT status, permissions, revision FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        );
        self::assertSame(1, (int)$request['status']);
        self::assertSame(2, (int)$request['permissions']);
        self::assertSame(2, (int)$request['revision']);
    }

    public function testDifferentPermissionSnapshotConflictsWithoutStatusOrRevisionChange() {
        $this->createRequestFixture();
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', [
            'expectedStatus' => 'pending',
            'permissions' => ['ACTION'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(409, $client->getResponse());
        self::assertSame(['refreshRequired' => true], json_decode($client->getResponse()->getContent(), true));

        $request = $this->getEntityManager()->getConnection()->fetchAssociative(
            'SELECT status, permissions, revision FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        );
        self::assertSame(1, (int)$request['status']);
        self::assertSame(1, (int)$request['permissions']);
        self::assertSame(1, (int)$request['revision']);
    }

    public function testPeerControlAndStreamReadOrdersConvergeBeforeApiApproval() {
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement('DELETE FROM supla_suplan_acl WHERE id = ?', [$this->entryId]);

        $sourceChannelId = $this->sourceDevice->getChannels()[0]->getId();
        $peerFirstDestination = $this->destinationDevice;
        $this->prepareSourcePeerIdentity($sourceChannelId, $peerFirstDestination->getId());
        $this->inTransaction(function ($connection) use ($sourceChannelId, $peerFirstDestination) {
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [
                $this->user->getId(), $peerFirstDestination->getId(), $sourceChannelId, 2, 1, 1,
            ]);
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [
                $this->user->getId(), $peerFirstDestination->getId(), $sourceChannelId, 1, 2, 1,
            ]);
        });
        $peerFirst = $connection->fetchAssociative(
            'SELECT id, permissions, revision, peer_requested FROM supla_suplan_acl
              WHERE user_id = ? AND destination_device_id = ? AND source_channel_id = ? AND open_request = 1',
            [$this->user->getId(), $peerFirstDestination->getId(), $sourceChannelId]
        );
        self::assertSame(2, (int)$peerFirst['permissions']);
        self::assertSame(1, (int)$peerFirst['revision']);
        self::assertSame(1, (int)$peerFirst['peer_requested']);

        $streamFirstDestination = $this->createDevice($this->sourceDevice->getLocation(), [
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH],
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH],
        ]);
        $connection->executeStatement(
            'UPDATE supla_iodevice SET flags = COALESCE(flags, 0) | ? WHERE id = ?',
            [IoDeviceFlags::SUPLAN_SUPPORTED, $streamFirstDestination->getId()]
        );
        $this->prepareSourcePeerIdentity($sourceChannelId, $streamFirstDestination->getId());
        $this->inTransaction(function ($connection) use ($sourceChannelId, $streamFirstDestination) {
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [
                $this->user->getId(), $streamFirstDestination->getId(), $sourceChannelId, 1, 2, 1,
            ]);
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [
                $this->user->getId(), $streamFirstDestination->getId(), $sourceChannelId, 2, 1, 1,
            ]);
        });
        $streamFirst = $connection->fetchAssociative(
            'SELECT id, permissions, revision, peer_requested FROM supla_suplan_acl
              WHERE user_id = ? AND destination_device_id = ? AND source_channel_id = ? AND open_request = 1',
            [$this->user->getId(), $streamFirstDestination->getId(), $sourceChannelId]
        );
        self::assertSame(2, (int)$streamFirst['permissions']);
        self::assertSame(2, (int)$streamFirst['revision']);
        self::assertSame(1, (int)$streamFirst['peer_requested']);

        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/resource-access');
        $this->assertStatusCode(200, $client->getResponse());
        $pendingByDestination = [];
        foreach (json_decode($client->getResponse()->getContent(), true)['items'] as $item) {
            if (
                $item['status'] === 'pending'
                && $item['source']['channelId'] === $sourceChannelId
                && in_array($item['destination']['deviceId'], [
                    $peerFirstDestination->getId(),
                    $streamFirstDestination->getId(),
                ], true)
            ) {
                $pendingByDestination[$item['destination']['deviceId']] = $item;
            }
        }
        self::assertSame(['READ', 'CONTROL'], $pendingByDestination[$peerFirstDestination->getId()]['permissions']);
        self::assertSame(['READ', 'CONTROL'], $pendingByDestination[$streamFirstDestination->getId()]['permissions']);

        foreach ([[$peerFirstDestination, $peerFirst], [$streamFirstDestination, $streamFirst]] as [$destination, $request]) {
            $client->apiRequestV24('POST', '/api/resource-access/' . $request['id'] . '/approve', [
                'expectedStatus' => 'pending',
                'permissions' => ['READ', 'CONTROL'],
                'revision' => (int)$request['revision'],
            ]);
            $this->assertStatusCode(200, $client->getResponse());
            self::assertSame('accepted', json_decode($client->getResponse()->getContent(), true)['status']);
            $peer = $connection->fetchAssociative(
                'SELECT canonical_acl FROM supla_suplan_peer_state
                  WHERE user_id = ? AND source_device_id = ? AND destination_device_id = ?',
                [$this->user->getId(), $this->sourceDevice->getId(), $destination->getId()]
            );
            self::assertNotFalse($peer);
            self::assertSame(
                bin2hex("\x01" . pack('N', $sourceChannelId) . "\x02"),
                bin2hex($peer['canonical_acl'])
            );
        }
    }

    public function testFalseToTruePeerRequestWideningMakesLoadedDecisionSnapshotStale() {
        $this->createRequestFixture();
        $source = $this->sourceDevice->getChannels()[0];
        $this->prepareSourcePeerIdentity($source->getId(), $this->destinationDevice->getId());
        $this->inTransaction(function ($connection) {
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [
                $this->user->getId(),
                $this->destinationDevice->getId(),
                $this->sourceDevice->getChannels()[0]->getId(),
                1,
                1,
                1,
            ]);
        });

        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', [
            'expectedStatus' => 'pending',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(409, $client->getResponse());
        self::assertSame(['refreshRequired' => true], json_decode($client->getResponse()->getContent(), true));
        $request = $this->getEntityManager()->getConnection()->fetchAssociative(
            'SELECT status, revision, peer_requested FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        );
        self::assertSame(1, (int)$request['status']);
        self::assertSame(2, (int)$request['revision']);
        self::assertSame(1, (int)$request['peer_requested']);
    }

    public function testRemovingManualReadPreservesIndependentAcceptedConfigurationRead() {
        $this->createRequestFixture();
        $source = $this->sourceDevice->getChannels()[0];
        $this->prepareSourcePeerIdentity($source->getId(), $this->destinationDevice->getId());
        $configurationEntryId = $this->insertEntry(
            origin: 1,
            status: 2,
            peerRequested: null,
            configurationChannelId: $this->destinationDevice->getChannels()[1]->getId(),
            configurationKey: 'resourceAccessIndependentRead'
        );
        $this->inTransaction(function ($connection) {
            $connection->executeStatement('CALL supla_suplan_project(?, ?, ?, 1)', [
                $this->user->getId(),
                $this->sourceDevice->getId(),
                $this->destinationDevice->getId(),
            ]);
        });
        $connection = $this->getEntityManager()->getConnection();
        $peerBefore = $connection->fetchAssociative(
            'SELECT canonical_acl, acl_revision FROM supla_suplan_peer_state WHERE user_id = ? AND source_device_id = ? AND destination_device_id = ?',
            [$this->user->getId(), $this->sourceDevice->getId(), $this->destinationDevice->getId()]
        );
        self::assertNotFalse($peerBefore);
        self::assertNotSame('', $peerBefore['canonical_acl']);

        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', [
            'expectedStatus' => 'pending',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/remove', [
            'expectedStatus' => 'accepted',
            'permissions' => ['READ'],
            'revision' => 2,
        ]);
        $this->assertStatusCode(204, $client->getResponse());

        self::assertSame(0, (int)$connection->fetchOne('SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ?', [$this->entryId]));
        self::assertSame(2, (int)$connection->fetchOne(
            'SELECT status FROM supla_suplan_acl WHERE id = ? AND origin = 1',
            [$configurationEntryId]
        ));
        $peerAfter = $connection->fetchAssociative(
            'SELECT canonical_acl, acl_revision FROM supla_suplan_peer_state WHERE user_id = ? AND source_device_id = ? AND destination_device_id = ?',
            [$this->user->getId(), $this->sourceDevice->getId(), $this->destinationDevice->getId()]
        );
        self::assertSame($peerBefore['canonical_acl'], $peerAfter['canonical_acl']);
        self::assertSame((int)$peerBefore['acl_revision'], (int)$peerAfter['acl_revision']);
    }

    public function testRemovingThenEnsuringCreatesNewIdAndOldIdCannotActOnIt() {
        $this->createRequestFixture();
        $client = $this->createAuthenticatedClient($this->user);
        $oldId = $this->entryId;
        $client->apiRequestV24('POST', '/api/resource-access/' . $oldId . '/remove', [
            'expectedStatus' => 'pending',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(204, $client->getResponse());

        $this->inTransaction(function ($connection) {
            $connection->executeStatement('CALL supla_resource_access_pending(?, ?, ?, ?, ?, ?)', [
                $this->user->getId(),
                $this->destinationDevice->getId(),
                $this->sourceDevice->getChannels()[0]->getId(),
                1,
                2,
                1,
            ]);
        });
        $newId = (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT id FROM supla_suplan_acl WHERE user_id = ? AND destination_device_id = ? AND source_channel_id = ? AND open_request = 1',
            [$this->user->getId(), $this->destinationDevice->getId(), $this->sourceDevice->getChannels()[0]->getId()]
        );
        self::assertNotSame($oldId, $newId);

        $client->apiRequestV24('POST', '/api/resource-access/' . $oldId . '/approve', [
            'expectedStatus' => 'pending',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(404, $client->getResponse());
        self::assertSame(1, (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT status FROM supla_suplan_acl WHERE id = ?',
            [$newId]
        ));
    }

    public function testProjectionFailureRollsBackApprovalAndDoesNotNotify() {
        $this->createRequestFixture();
        $source = $this->sourceDevice->getChannels()[0];
        $connection = $this->getEntityManager()->getConnection();
        $this->prepareSourcePeerIdentity($source->getId(), $this->destinationDevice->getId());
        $connection->beginTransaction();
        try {
            $this->insertEntry(
                origin: 1,
                status: 2,
                peerRequested: null,
                configurationChannelId: $this->destinationDevice->getChannels()[0]->getId(),
                configurationKey: 'resourceAccessRollbackBaseline'
            );
            $connection->executeStatement('CALL supla_suplan_project(?, ?, ?, 1)', [
                $this->user->getId(),
                $this->sourceDevice->getId(),
                $this->destinationDevice->getId(),
            ]);
            $peerId = $connection->fetchOne(
                'SELECT id FROM supla_suplan_peer_state WHERE user_id = ? AND source_device_id = ? AND destination_device_id = ?',
                [$this->user->getId(), $this->sourceDevice->getId(), $this->destinationDevice->getId()]
            );
            $connection->executeStatement(
                'UPDATE supla_suplan_peer_state SET acl_revision = 4294967295, peer_generation = 4294967295 WHERE id = ?',
                [$peerId]
            );
            $connection->executeStatement('UPDATE supla_suplan_acl SET permissions = 2 WHERE id = ?', [$this->entryId]);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
        self::assertNotFalse($peerId);
        SuplaServerMock::reset();

        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/approve', [
            'expectedStatus' => 'pending',
            'permissions' => ['READ', 'CONTROL'],
            'revision' => 1,
        ]);

        $this->assertStatusCode(500, $client->getResponse());
        self::assertSame(1, (int)$connection->fetchOne(
            'SELECT status FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        ));
        self::assertSame(1, (int)$connection->fetchOne(
            'SELECT revision FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        ));
        self::assertSame(4294967295, (int)$connection->fetchOne(
            'SELECT acl_revision FROM supla_suplan_peer_state WHERE id = ?',
            [$peerId]
        ));
        self::assertSame(4294967295, (int)$connection->fetchOne(
            'SELECT peer_generation FROM supla_suplan_peer_state WHERE id = ?',
            [$peerId]
        ));
        $this->assertNoSuplaCommandsExecuted();
    }

    public function testAccessIdScopeHidesEntriesWhenEndpointLocationsAreOutOfScope() {
        $this->createRequestFixture();
        $allowedLocation = $this->sourceDevice->getLocation();
        $outsideLocation = $this->createLocation($this->user);
        $this->sourceDevice->getChannels()[0]->setLocation($outsideLocation);
        $this->flush();
        $client = $this->createScopedClient([$allowedLocation]);
        $client->request('GET', '/api/resource-access?deviceId=' . $this->destinationDevice->getId());
        $this->assertStatusCode(200, $client->getResponse());
        self::assertSame([], json_decode($client->getResponse()->getContent(), true)['items']);
    }

    public function testAccessIdScopeCoversConfigurationAndBindingChannelLocationOverrides() {
        $this->createRequestFixture();
        $allowedLocation = $this->sourceDevice->getLocation();
        $outsideLocation = $this->createLocation($this->user);
        $destinationChannel = $this->destinationDevice->getChannels()[0];
        $configurationChannel = $this->destinationDevice->getChannels()[1];

        $configurationEntryId = $this->insertEntry(
            origin: 1,
            status: 2,
            peerRequested: null,
            configurationChannelId: $configurationChannel->getId(),
            configurationKey: 'resourceAccessConfigLocation'
        );
        $configurationChannel->setLocation($outsideLocation);
        $this->flush();

        $client = $this->createScopedClient([$allowedLocation]);
        $client->request('GET', '/api/resource-access?deviceId=' . $this->destinationDevice->getId());
        $this->assertStatusCode(200, $client->getResponse());
        $items = json_decode($client->getResponse()->getContent(), true)['items'];
        self::assertCount(1, $items);
        self::assertSame($this->entryId, $items[0]['id']);
        $client->apiRequestV24('POST', '/api/resource-access/' . $configurationEntryId . '/remove', [
            'expectedStatus' => 'accepted',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);
        self::assertContains($client->getResponse()->getStatusCode(), [404, 409]);
        self::assertSame(1, (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ?',
            [$configurationEntryId]
        ));

        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_dev_channel SET location_id = NULL WHERE id = ?',
            [$configurationChannel->getId()]
        );
        $bindingEntryId = $this->insertEntry(
            origin: 1,
            status: 2,
            peerRequested: null,
            configurationChannelId: $this->sourceDevice->getChannels()[0]->getId(),
            configurationKey: 'resourceAccessBindingLocation',
            bindingTargetChannelId: $destinationChannel->getId()
        );
        $connection->executeStatement(
            'UPDATE supla_dev_channel SET location_id = ? WHERE id = ?',
            [$outsideLocation->getId(), $destinationChannel->getId()]
        );
        self::assertSame($outsideLocation->getId(), (int)$connection->fetchOne(
            'SELECT location_id FROM supla_dev_channel WHERE id = ?',
            [$destinationChannel->getId()]
        ));
        self::assertSame($destinationChannel->getId(), (int)$connection->fetchOne(
            'SELECT binding_target_channel_id FROM supla_suplan_acl WHERE id = ?',
            [$bindingEntryId]
        ));
        $client->request('GET', '/api/resource-access?deviceId=' . $this->destinationDevice->getId());
        $this->assertStatusCode(200, $client->getResponse());
        $visibleItems = json_decode($client->getResponse()->getContent(), true)['items'];
        self::assertCount(2, $visibleItems);
        self::assertNotContains($bindingEntryId, array_column($visibleItems, 'id'));
        $client->apiRequestV24('POST', '/api/resource-access/' . $bindingEntryId . '/remove', [
            'expectedStatus' => 'accepted',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);
        self::assertContains($client->getResponse()->getStatusCode(), [404, 409]);
        self::assertSame(1, (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ?',
            [$bindingEntryId]
        ));
    }

    public function testActionRequiresCurrentSourceChannelOwner() {
        $this->createRequestFixture();
        $foreignUser = $this->createConfirmedUser(bin2hex(random_bytes(8)) . '@supla.org');
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_dev_channel SET user_id = ? WHERE id = ?',
            [$foreignUser->getId(), $this->sourceDevice->getChannels()[0]->getId()]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $this->entryId . '/remove', [
            'expectedStatus' => 'pending',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);
        $this->assertStatusCode(404, $client->getResponse());
        self::assertSame(1, (int)$connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ?',
            [$this->entryId]
        ));
    }

    public function testAutomaticConfigurationEntryCannotBeRemovedManually() {
        $this->createRequestFixture();
        $automaticEntryId = $this->insertEntry(
            origin: 1,
            status: 2,
            peerRequested: null,
            configurationChannelId: $this->destinationDevice->getChannels()[0]->getId(),
            configurationKey: 'resourceAccessApiTest'
        );
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('POST', '/api/resource-access/' . $automaticEntryId . '/remove', [
            'expectedStatus' => 'accepted',
            'permissions' => ['READ'],
            'revision' => 1,
        ]);

        $this->assertStatusCode(409, $client->getResponse());
        self::assertSame(1, (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ? AND origin = 1',
            [$automaticEntryId]
        ));
    }

    private function createScopedClient(array $locations) {
        $accessId = new AccessID($this->user);
        $accessId->setPassword('resource-access-test');
        $accessId->setCaption('Resource access test');
        $accessId->updateLocations($locations);
        $this->getEntityManager()->persist($accessId);
        $token = new AccessToken();
        EntityUtils::setField($token, 'client', self::getContainer()->get(ApiClientRepository::class)->getWebappClient());
        EntityUtils::setField($token, 'user', $this->user);
        EntityUtils::setField($token, 'expiresAt', (new DateTime('2035-01-01T00:00:00'))->getTimestamp());
        $tokenString = 'resource-access-scope-' . bin2hex(random_bytes(8));
        EntityUtils::setField($token, 'token', $tokenString);
        EntityUtils::setField($token, 'scope', (string)(new OAuthScope(OAuthScope::getSupportedScopes())));
        EntityUtils::setField($token, 'accessId', $accessId);
        $this->getEntityManager()->persist($token);
        $this->getEntityManager()->flush();
        return $this->createInsulatedClient(['debug' => false], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $tokenString,
            'HTTPS' => true,
        ]);
    }

    private function createReadOnlyClient() {
        $token = new AccessToken();
        EntityUtils::setField($token, 'client', self::getContainer()->get(ApiClientRepository::class)->getWebappClient());
        EntityUtils::setField($token, 'user', $this->user);
        EntityUtils::setField($token, 'expiresAt', (new DateTime('2035-01-01T00:00:00'))->getTimestamp());
        $tokenString = 'resource-access-read-' . bin2hex(random_bytes(8));
        EntityUtils::setField($token, 'token', $tokenString);
        EntityUtils::setField($token, 'scope', (string)(new OAuthScope('channels_r iodevices_r')));
        $this->getEntityManager()->persist($token);
        $this->getEntityManager()->flush();
        return $this->createInsulatedClient(['debug' => false], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $tokenString,
            'HTTPS' => true,
        ]);
    }

    private function createRequestFixture(): void {
        $location = $this->sourceDevice->getLocation();
        $this->sourceDevice = $this->createDevice($location, [[ChannelType::SENSORNO, ChannelFunction::HUMIDITY]]);
        $this->destinationDevice = $this->createDevice($location, [
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH],
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH],
        ]);
        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE supla_iodevice SET flags = COALESCE(flags, 0) | ? WHERE id = ?',
            [IoDeviceFlags::SUPLAN_SUPPORTED, $this->destinationDevice->getId()]
        );
        $this->entryId = $this->insertEntry();
    }

    private function prepareSourcePeerIdentity(int $sourceChannelId, int $destinationDeviceId): void {
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'UPDATE supla_iodevice SET flags = COALESCE(flags, 0) | ? WHERE id IN (?, ?)',
                [IoDeviceFlags::SUPLAN_SUPPORTED, $this->sourceDevice->getId(), $destinationDeviceId]
            );
            $connection->executeStatement('CALL supla_suplan_accept_identity(?, ?, ?, ?)', [
                $this->user->getId(),
                $this->sourceDevice->getId(),
                7,
                pack('N', $sourceChannelId),
            ]);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    private function inTransaction(callable $operation) {
        $connection = $this->getEntityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $result = $operation($connection);
            $connection->commit();
            return $result;
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }
}
