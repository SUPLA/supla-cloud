<?php

namespace App\Tests\Integration\Model;

use App\Controller\Api\ChannelController;
use App\DataFixtures\DevicesFixture;
use App\Entity\EntityUtils;
use App\Entity\Main\SupLanAcl;
use App\Enums\ChannelFunction;
use App\Enums\ChannelConfigChangeScope;
use App\Enums\ChannelType;
use App\Enums\IoDeviceFlags;
use App\EventListener\ApiExceptionHandler;
use App\Model\Dependencies\ChannelDependencies;
use App\Model\SupLan\SupLanAclConfigurationSynchronizer;
use App\Model\UserConfigTranslator\HvacThermostatConfigTranslator;
use App\Model\UserConfigTranslator\SubjectConfigTranslator;
use App\Repository\LocationRepository;
use App\Repository\UserIconRepository;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\Traits\ResponseAssertions;
use App\Tests\Integration\Traits\SuplaAssertions;
use App\Tests\Integration\Traits\SuplaApiHelper;
use App\Supla\SuplaServerMock;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\Small;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[Small]
class SupLanAclConfigurationSynchronizerIntegrationTest extends IntegrationTestCase {
    use SuplaApiHelper;
    use ResponseAssertions;
    use SuplaAssertions;

    private $user;
    private $device;
    private $hvacChannel;

    /** @before */
    public function prepareHvacFixture() {
        $this->user = $this->createConfirmedUser(bin2hex(random_bytes(8)) . '@supla.org');
        $location = $this->createLocation($this->user);
        $this->device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceHvac($location);
        $this->flush();
        $this->hvacChannel = $this->device->getChannels()[2];
    }

    public function testTranslatorCanValidateRemoteReferenceWithoutHttpRequest(): void {
        $thermometer = $this->createDevice($this->createLocation($this->user), [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($thermometer, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $authorization = $this->createMock(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn(true);
        $translator = new HvacThermostatConfigTranslator($this->getEntityManager(), $authorization);
        $thermometerId = $thermometer->getChannels()[0]->getId();

        $translator->setConfig($this->hvacChannel, ['mainThermometerChannelId' => $thermometerId]);

        $this->assertSame($thermometerId, $this->hvacChannel->getUserConfigValue('mainThermometerChannelId'));
        $this->assertEquals(0, $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$this->hvacChannel->getId()]
        ));
    }

    public function testTranslatorRejectsUnauthorizedRemoteReferenceWithoutHttpRequest(): void {
        $thermometer = $this->createDevice($this->createLocation($this->user), [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($thermometer, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $authorization = $this->createMock(AuthorizationCheckerInterface::class);
        $authorization->expects($this->once())->method('isGranted')->willReturn(false);
        $translator = new HvacThermostatConfigTranslator($this->getEntityManager(), $authorization);

        $this->expectException(AccessDeniedException::class);
        $translator->setConfig($this->hvacChannel, ['mainThermometerChannelId' => $thermometer->getChannels()[0]->getId()]);
    }

    public function testApiV24CanConfigureAndRemoveRemoteHvacReferences(): void {
        $thermometer = $this->createDevice($this->createLocation($this->user), [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        $pump = $this->createDevice($this->createLocation($this->user), [[ChannelType::RELAY, ChannelFunction::PUMPSWITCH]]);
        foreach ([$this->device, $thermometer, $pump] as $device) {
            EntityUtils::setField($device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        }
        $this->flush();
        $thermometerChannel = $thermometer->getChannels()[0];
        $pumpChannel = $pump->getChannels()[0];
        $client = $this->createAuthenticatedClient($this->user);
        $url = '/api/channels/' . $this->hvacChannel->getId();
        $client->apiRequestV24('PUT', $url, ['config' => [
            'mainThermometerChannelId' => $thermometerChannel->getId(),
            'pumpSwitchChannelId' => $pumpChannel->getId(),
        ]]);
        $this->assertStatusCode(200, $client->getResponse());

        $connection = $this->getEntityManager()->getConnection();
        $entries = $connection->fetchAllAssociativeIndexed(
            'SELECT configuration_key, source_channel_id, destination_device_id, binding_target_channel_id
             FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$this->hvacChannel->getId()]
        );
        $this->assertEquals($thermometerChannel->getId(), $entries['mainThermometerChannelId']['source_channel_id']);
        $this->assertEquals($this->device->getId(), $entries['mainThermometerChannelId']['destination_device_id']);
        $this->assertNull($entries['mainThermometerChannelId']['binding_target_channel_id']);
        $this->assertEquals($this->hvacChannel->getId(), $entries['pumpSwitchChannelId']['source_channel_id']);
        $this->assertEquals($pump->getId(), $entries['pumpSwitchChannelId']['destination_device_id']);
        $this->assertEquals($pumpChannel->getId(), $entries['pumpSwitchChannelId']['binding_target_channel_id']);

        $client->apiRequestV24('PUT', $url, ['config' => [
            'mainThermometerChannelId' => null,
            'pumpSwitchChannelId' => null,
        ]]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertEquals(0, $connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$this->hvacChannel->getId()]
        ));
    }

    public function testApiV24RejectsRemoteReferenceWithoutSuplanSupport(): void {
        $thermometer = $this->createDevice($this->createLocation($this->user), [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('PUT', '/api/channels/' . $this->hvacChannel->getId(), [
            'config' => ['mainThermometerChannelId' => $thermometer->getChannels()[0]->getId()],
        ]);
        $this->assertStatusCode(400, $client->getResponse());
        $this->assertEquals(0, $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$this->hvacChannel->getId()]
        ));
    }

    /** @dataProvider remoteHvacReadRoles */
    public function testRemoteReferenceCreatesAnIndependentConfigurationRead(string $key, int $type, int $function) {
        $source = $this->createDevice($this->createLocation($this->user), [[$type, $function]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($source, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $sourceChannelId = $source->getChannels()[0]->getId();
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $this->hvacChannel->getId(), [
            'config' => [$key => $sourceChannelId],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $entry = $this->getEntityManager()->getConnection()->fetchAssociative(
            'SELECT * FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$this->hvacChannel->getId(), $key]
        );
        $this->assertEquals($sourceChannelId, $entry['source_channel_id']);
        $this->assertEquals(1, $entry['permissions']);
    }

    /** @dataProvider sourceFirstRelayReferences */
    public function testHvacRelayReferenceCreatesExactSourceFirstBinding(string $key, int $function): void {
        $target = $this->createDevice($this->createLocation($this->user), [
            [ChannelType::RELAY, $function],
            [ChannelType::RELAY, $function],
        ]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($target, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $hvac = $this->device->getChannels()[2];
        $relay = $target->getChannels()[0];
        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $hvac->getId()), $this->device->getId()]
        );

        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => [$key => $relay->getId()],
        ]);

        $this->assertStatusCode(200, $client->getResponse());
        $entry = $this->getEntityManager()->getConnection()->fetchAssociative(
            'SELECT * FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), $key]
        );
        $this->assertEquals($this->device->getId(), $entry['source_device_id']);
        $this->assertEquals($hvac->getId(), $entry['source_channel_id']);
        $this->assertEquals($target->getId(), $entry['destination_device_id']);
        $this->assertEquals($relay->getId(), $entry['binding_target_channel_id']);
        $this->assertEquals(1, $entry['permissions']);
        $this->assertSame("\x01" . pack('N', $hvac->getId()) . "\x01", $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT canonical_acl FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$this->device->getId(), $target->getId()]
        ));
    }

    public static function sourceFirstRelayReferences(): array {
        return [
            ['pumpSwitchChannelId', ChannelFunction::PUMPSWITCH],
            ['heatOrColdSourceSwitchChannelId', ChannelFunction::HEATORCOLDSOURCESWITCH],
        ];
    }

    public function testDeletingExactRelayTargetAfterCascadePreservesIndependentRead(): void {
        $target = $this->createDevice($this->createLocation($this->user), [
            [ChannelType::RELAY, ChannelFunction::PUMPSWITCH],
            [ChannelType::RELAY, ChannelFunction::PUMPSWITCH],
        ]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField(
            $target,
            'flags',
            IoDeviceFlags::SUPLAN_SUPPORTED | IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION
        );
        $this->flush();
        $hvac = $this->device->getChannels()[2];
        $relay = $target->getChannels()[0];
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $hvac->getId()), $this->device->getId()]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => ['pumpSwitchChannelId' => $relay->getId()],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $connection->executeStatement(
            'INSERT INTO supla_suplan_acl
                (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                 source_type, source_function, created_at)
             SELECT user_id, source_device_id, source_channel_id, destination_device_id, 2, 1, 2,
                 source_type, source_function, created_at FROM supla_suplan_acl
             WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), 'pumpSwitchChannelId']
        );
        $manualId = $connection->lastInsertId();
        $peer = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$this->device->getId(), $target->getId()]
        );

        $client->apiRequestV3('DELETE', '/api/channels/' . $relay->getId());

        $this->assertStatusCode(204, $client->getResponse());
        $config = json_decode($connection->fetchOne(
            'SELECT user_config FROM supla_dev_channel WHERE id = ?',
            [$hvac->getId()]
        ), true);
        $this->assertNull($config['pumpSwitchChannelId']);
        $this->assertEquals(0, $connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), 'pumpSwitchChannelId']
        ));
        $this->assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ?', [$manualId]));
        $after = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
        $this->assertSame($peer['canonical_acl'], $after['canonical_acl']);
        $this->assertEquals($peer['acl_revision'], $after['acl_revision']);
        $this->assertEquals($peer['change_revision'] + 1, $after['change_revision']);
    }

    public function testRemovingBindingPublishesConfigWhenIndependentReadKeepsAclUnchanged(): void {
        $target = $this->createDevice($this->createLocation($this->user), [[ChannelType::RELAY, ChannelFunction::PUMPSWITCH]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($target, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $hvac = $this->device->getChannels()[2];
        $relay = $target->getChannels()[0];
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $hvac->getId()), $this->device->getId()]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => ['pumpSwitchChannelId' => $relay->getId()],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $connection->executeStatement(
            'INSERT INTO supla_suplan_acl
                (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                 source_type, source_function, created_at)
             SELECT user_id, source_device_id, source_channel_id, destination_device_id, 2, 1, 2,
                 source_type, source_function, created_at FROM supla_suplan_acl
             WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), 'pumpSwitchChannelId']
        );
        $manualId = $connection->lastInsertId();
        $peer = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$this->device->getId(), $target->getId()]
        );
        $connection->beginTransaction();
        try {
            $connection->executeStatement('CALL supla_suplan_changed_ack(?, ?, ?)', [
                $this->user->getId(), $peer['id'], $peer['change_revision'],
            ]);
            $connection->commit();
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }
        $this->assertEquals(0, $connection->fetchOne(
            'SELECT dirty FROM supla_suplan_peer_state WHERE id = ?',
            [$peer['id']]
        ));
        SuplaServerMock::reset();

        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => ['pumpSwitchChannelId' => null],
        ]);

        $this->assertStatusCode(200, $client->getResponse());
        $after = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
        $this->assertSame($peer['canonical_acl'], $after['canonical_acl']);
        $this->assertEquals($peer['acl_revision'], $after['acl_revision']);
        $this->assertSame('', $after['canonical_bindings']);
        $this->assertEquals($peer['change_revision'] + 1, $after['change_revision']);
        $this->assertEquals(1, $after['dirty']);
        $this->assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ?', [$manualId]));
        $this->assertEquals(0, $connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), 'pumpSwitchChannelId']
        ));
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:%d,%d,%d,6100,420,%d',
            $this->user->getId(),
            $this->device->getId(),
            $hvac->getId(),
            ChannelConfigChangeScope::RELATIONS | ChannelConfigChangeScope::JSON_BASIC,
        ));
    }

    /** @dataProvider sourceFirstRelayReferences */
    public function testRetargetOnSameDeviceOnlyChangesBindings(string $key, int $function): void {
        $target = $this->createDevice($this->createLocation($this->user), [
            [ChannelType::RELAY, $function],
            [ChannelType::RELAY, $function],
        ]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($target, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $hvac = $this->device->getChannels()[2];
        $relay = $target->getChannels()[0];
        $otherRelay = $target->getChannels()[1];
        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $hvac->getId()), $this->device->getId()]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => [$key => $relay->getId()],
        ]);
        $this->assertStatusCode(200, $client->getResponse());

        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'INSERT INTO supla_suplan_acl
                (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                 source_type, source_function, created_at)
             SELECT user_id, source_device_id, source_channel_id, destination_device_id, 2, 1, 2,
                 source_type, source_function, created_at FROM supla_suplan_acl
              WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), $key]
        );
        $read = fn() => $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$this->device->getId(), $target->getId()]
        );
        $before = $read();
        $this->assertSame(pack('NN', $hvac->getId(), $relay->getId()), $before['canonical_bindings']);
        foreach ([1, 2] as $attempt) {
            $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
                'config' => [$key => $otherRelay->getId()],
            ]);
            $this->assertStatusCode(200, $client->getResponse());
            $after = $read();
            $this->assertSame(pack('NN', $hvac->getId(), $otherRelay->getId()), $after['canonical_bindings']);
            $this->assertSame($before['canonical_acl'], $after['canonical_acl']);
            $this->assertEquals($before['acl_revision'], $after['acl_revision']);
            $this->assertEquals($before['peer_generation'], $after['peer_generation']);
            $this->assertEquals($before['change_revision'] + 1, $after['change_revision']);
        }
    }

    public function testRetargetingBindingProjectsBothOldAndNewPairs(): void {
        $oldTarget = $this->createDevice($this->createLocation($this->user), [[ChannelType::RELAY, ChannelFunction::PUMPSWITCH]]);
        $newTarget = $this->createDevice($this->createLocation($this->user), [[ChannelType::RELAY, ChannelFunction::PUMPSWITCH]]);
        foreach ([$this->device, $oldTarget, $newTarget] as $device) {
            EntityUtils::setField($device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        }
        $this->flush();
        $hvac = $this->device->getChannels()[2];
        $sourceDeviceId = $this->device->getId();
        $oldRelay = $oldTarget->getChannels()[0];
        $newRelay = $newTarget->getChannels()[0];
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $hvac->getId()), $sourceDeviceId]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => ['pumpSwitchChannelId' => $oldRelay->getId()],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $connection->executeStatement(
            'INSERT INTO supla_suplan_acl
                (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                 source_type, source_function, created_at)
             SELECT user_id, source_device_id, source_channel_id, destination_device_id, 2, 1, 2,
                 source_type, source_function, created_at FROM supla_suplan_acl
             WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), 'pumpSwitchChannelId']
        );
        $oldPair = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$sourceDeviceId, $oldTarget->getId()]
        );
        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => ['pumpSwitchChannelId' => $newRelay->getId()],
        ]);

        $this->assertStatusCode(200, $client->getResponse());
        $binding = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), 'pumpSwitchChannelId']
        );
        $this->assertEquals($newRelay->getId(), $binding['binding_target_channel_id']);
        $this->assertEquals($newTarget->getId(), $binding['destination_device_id']);
        $oldAfter = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$oldPair['id']]);
        $this->assertSame($oldPair['canonical_acl'], $oldAfter['canonical_acl']);
        $this->assertEquals($oldPair['acl_revision'], $oldAfter['acl_revision']);
        $this->assertEquals($oldPair['change_revision'] + 1, $oldAfter['change_revision']);
        $this->assertSame('', $oldAfter['canonical_bindings']);
        $this->assertSame(
            "\x01" . pack('N', $hvac->getId()) . "\x01",
            $connection->fetchOne(
                'SELECT canonical_acl FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
                [$sourceDeviceId, $newTarget->getId()]
            )
        );
    }

    public function testCrossedBindingRetargetProjectsOnlyFinalAclForEachPair(): void {
        $pumpDevice = $this->createDevice(
            $this->createLocation($this->user),
            [
                [ChannelType::RELAY, ChannelFunction::PUMPSWITCH],
                [ChannelType::RELAY, ChannelFunction::HEATORCOLDSOURCESWITCH],
            ]
        );
        $sourceDevice = $this->device;
        $hvac = $sourceDevice->getChannels()[2];
        $hocsDevice = $this->createDevice(
            $this->createLocation($this->user),
            [
                [ChannelType::RELAY, ChannelFunction::PUMPSWITCH],
                [ChannelType::RELAY, ChannelFunction::HEATORCOLDSOURCESWITCH],
            ]
        );
        foreach ([$sourceDevice, $pumpDevice, $hocsDevice] as $device) {
            EntityUtils::setField($device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        }
        $this->flush();

        $pump = $pumpDevice->getChannels()[0];
        $pumpOnHocsDevice = $hocsDevice->getChannels()[0];
        $hocs = $hocsDevice->getChannels()[1];
        $hocsOnPumpDevice = $pumpDevice->getChannels()[1];
        $sourceDeviceId = $sourceDevice->getId();
        $pumpDeviceId = $pumpDevice->getId();
        $hocsDeviceId = $hocsDevice->getId();
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $hvac->getId()), $sourceDeviceId]
        );

        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => [
                'pumpSwitchChannelId' => $pump->getId(),
                'heatOrColdSourceSwitchChannelId' => $hocs->getId(),
            ],
        ]);
        $this->assertStatusCode(200, $client->getResponse());

        $peerStates = $connection->fetchAllAssociative(
            'SELECT * FROM supla_suplan_peer_state
             WHERE source_device_id = ? AND destination_device_id IN (?, ?)
             ORDER BY destination_device_id',
            [$sourceDeviceId, $pumpDeviceId, $hocsDeviceId]
        );
        $this->assertCount(2, $peerStates);
        $connection->beginTransaction();
        try {
            foreach ($peerStates as $peer) {
                $connection->executeStatement('CALL supla_suplan_changed_ack(?, ?, ?)', [
                    $this->user->getId(),
                    $peer['id'],
                    $peer['change_revision'],
                ]);
            }
            $connection->commit();
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }
        $before = [];
        foreach (
            $connection->fetchAllAssociative(
                'SELECT * FROM supla_suplan_peer_state
             WHERE source_device_id = ? AND destination_device_id IN (?, ?)
             ORDER BY destination_device_id',
                [$sourceDeviceId, $pumpDeviceId, $hocsDeviceId]
            ) as $peer
        ) {
            $before[$peer['destination_device_id']] = $peer;
            $this->assertSame('0', (string)$peer['dirty']);
        }

        SuplaServerMock::reset();
        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => [
                'pumpSwitchChannelId' => $pumpOnHocsDevice->getId(),
                'heatOrColdSourceSwitchChannelId' => $hocsOnPumpDevice->getId(),
            ],
        ]);

        $this->assertStatusCode(200, $client->getResponse());
        $bindings = $connection->fetchAllAssociative(
            'SELECT configuration_key, binding_target_channel_id, destination_device_id
             FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key IN (?, ?)',
            [$hvac->getId(), 'pumpSwitchChannelId', 'heatOrColdSourceSwitchChannelId']
        );
        $bindingsByKey = [];
        foreach ($bindings as $binding) {
            $bindingsByKey[$binding['configuration_key']] = $binding;
        }
        $this->assertSame((string)$pumpOnHocsDevice->getId(), (string)$bindingsByKey['pumpSwitchChannelId']['binding_target_channel_id']);
        $this->assertSame((string)$hocsDeviceId, (string)$bindingsByKey['pumpSwitchChannelId']['destination_device_id']);
        $this->assertSame((string)$hocsOnPumpDevice->getId(), (string)$bindingsByKey['heatOrColdSourceSwitchChannelId']['binding_target_channel_id']);
        $this->assertSame((string)$pumpDeviceId, (string)$bindingsByKey['heatOrColdSourceSwitchChannelId']['destination_device_id']);

        $after = $connection->fetchAllAssociative(
            'SELECT * FROM supla_suplan_peer_state
             WHERE source_device_id = ? AND destination_device_id IN (?, ?)
             ORDER BY destination_device_id',
            [$sourceDeviceId, $pumpDeviceId, $hocsDeviceId]
        );
        $this->assertCount(2, $after);
        foreach ($after as $peer) {
            $previous = $before[$peer['destination_device_id']];
            $relay = $peer['destination_device_id'] == $pumpDeviceId ? $hocsOnPumpDevice : $pumpOnHocsDevice;
            $this->assertSame(pack('NN', $hvac->getId(), $relay->getId()), $peer['canonical_bindings']);
            $this->assertEquals($previous['change_revision'] + 1, $peer['change_revision']);
            $this->assertEquals(1, $peer['dirty']);
            foreach (['canonical_acl', 'peer_generation', 'acl_revision'] as $field) {
                $this->assertSame((string)$previous[$field], (string)$peer[$field], "$field changed for destination {$peer['destination_device_id']}.");
            }
        }
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:%d,%d,%d,6100,420,%d',
            $this->user->getId(),
            $sourceDeviceId,
            $hvac->getId(),
            ChannelConfigChangeScope::RELATIONS | ChannelConfigChangeScope::JSON_BASIC,
        ));
    }

    public function testDeletingTargetDeviceDrainsItsBindingPair(): void {
        $target = $this->createDevice($this->createLocation($this->user), [[ChannelType::RELAY, ChannelFunction::PUMPSWITCH]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($target, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $hvac = $this->device->getChannels()[2];
        $relay = $target->getChannels()[0];
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $hvac->getId()), $this->device->getId()]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => ['pumpSwitchChannelId' => $relay->getId()],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $peer = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$this->device->getId(), $target->getId()]
        );

        $client->apiRequestV3('DELETE', '/api/iodevices/' . $target->getId());

        $this->assertStatusCode(204, $client->getResponse());
        $config = json_decode($connection->fetchOne(
            'SELECT user_config FROM supla_dev_channel WHERE id = ?',
            [$hvac->getId()]
        ), true);
        $this->assertNull($config['pumpSwitchChannelId']);
        $this->assertEquals(0, $connection->fetchOne('SELECT COUNT(*) FROM supla_iodevice WHERE id = ?', [$target->getId()]));
        $this->assertEquals(0, $connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), 'pumpSwitchChannelId']
        ));
        $after = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
        $this->assertSame('', $after['canonical_acl']);
        $this->assertEquals(1, $after['dirty']);
        $this->assertEquals(1, $after['destination_removed']);
    }

    public function testTargetFunctionChangeDeletesBindingAndDoesNotRestoreIt(): void {
        $target = $this->createDevice($this->createLocation($this->user), [[ChannelType::RELAY, ChannelFunction::PUMPSWITCH]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($target, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $hvac = $this->device->getChannels()[2];
        $relay = $target->getChannels()[0];
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $hvac->getId()), $this->device->getId()]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => ['pumpSwitchChannelId' => $relay->getId()],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $connection->executeStatement(
            'INSERT INTO supla_suplan_acl
                (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                 source_type, source_function, created_at)
             SELECT user_id, source_device_id, source_channel_id, destination_device_id, 2, 1, 2,
                 source_type, source_function, created_at FROM supla_suplan_acl
             WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), 'pumpSwitchChannelId']
        );
        $manualId = $connection->lastInsertId();
        $peer = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$this->device->getId(), $target->getId()]
        );
        $client->apiRequestV3('PUT', '/api/channels/' . $relay->getId(), ['functionId' => ChannelFunction::NONE]);
        $this->assertStatusCode(200, $client->getResponse());

        $this->assertEquals(0, $connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), 'pumpSwitchChannelId']
        ));
        $this->assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ?', [$manualId]));
        $config = json_decode($connection->fetchOne(
            'SELECT user_config FROM supla_dev_channel WHERE id = ?',
            [$hvac->getId()]
        ), true);
        $this->assertNull($config['pumpSwitchChannelId']);
        $afterFunctionChange = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
        $this->assertSame($peer['canonical_acl'], $afterFunctionChange['canonical_acl']);
        $this->assertEquals($peer['acl_revision'], $afterFunctionChange['acl_revision']);

        $client->apiRequestV3('PUT', '/api/channels/' . $relay->getId(), [
            'functionId' => ChannelFunction::PUMPSWITCH,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $connection->beginTransaction();
        try {
            $connection->executeStatement(
                'CALL supla_suplan_project(?, ?, ?, 0)',
                [$this->user->getId(), $this->device->getId(), $target->getId()]
            );
            $connection->commit();
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }
        $this->assertEquals(0, $connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), 'pumpSwitchChannelId']
        ));
        $this->assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ?', [$manualId]));
        $afterRestore = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
        $this->assertSame($peer['canonical_acl'], $afterRestore['canonical_acl']);
        $this->assertEquals($peer['acl_revision'], $afterRestore['acl_revision']);
    }

    public function testUnrelatedCloudEditDoesNotAdoptRawJsonPumpTarget(): void {
        $target = $this->createDevice($this->createLocation($this->user), [[ChannelType::RELAY, ChannelFunction::PUMPSWITCH]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($target, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $hvac = $this->device->getChannels()[2];
        $relayId = $target->getChannels()[0]->getId();
        $hvac->setUserConfigValue('pumpSwitchChannelId', $relayId);
        $this->flush();
        $client = $this->createAuthenticatedClient($this->user);
        $configTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $config = $configTranslator->getConfig($hvac);
        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => array_replace($config, ['minOnTimeS' => 60]),
            'configBefore' => $config,
        ]);

        $this->assertStatusCode(200, $client->getResponse());
        $this->assertEquals($relayId, $this->freshEntity($hvac)->getUserConfigValue('pumpSwitchChannelId'));
        $this->assertEquals(0, $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), 'pumpSwitchChannelId']
        ));
    }

    public function testBindingRetargetProjectionFailureRollsBackConfigContributionAndPublication(): void {
        $oldTarget = $this->createDevice($this->createLocation($this->user), [[ChannelType::RELAY, ChannelFunction::PUMPSWITCH]]);
        $newTarget = $this->createDevice($this->createLocation($this->user), [[ChannelType::RELAY, ChannelFunction::PUMPSWITCH]]);
        foreach ([$this->device, $oldTarget, $newTarget] as $device) {
            EntityUtils::setField($device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        }
        $this->flush();
        $hvac = $this->device->getChannels()[2];
        $oldRelay = $oldTarget->getChannels()[0];
        $newRelay = $newTarget->getChannels()[0];
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $hvac->getId()), $this->device->getId()]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => ['pumpSwitchChannelId' => $oldRelay->getId()],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $oldPair = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$this->device->getId(), $oldTarget->getId()]
        );
        $connection->executeStatement(
            'UPDATE supla_suplan_peer_state SET peer_generation = 4294967295, acl_revision = 4294967295 WHERE id = ?',
            [$oldPair['id']]
        );
        SuplaServerMock::reset();

        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => ['pumpSwitchChannelId' => $newRelay->getId()],
        ]);

        $this->assertStatusCode(500, $client->getResponse());
        $this->assertEquals($oldRelay->getId(), $connection->fetchOne(
            "SELECT JSON_VALUE(user_config, '$.pumpSwitchChannelId') FROM supla_dev_channel WHERE id = ?",
            [$hvac->getId()]
        ));
        $binding = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), 'pumpSwitchChannelId']
        );
        $this->assertEquals($oldRelay->getId(), $binding['binding_target_channel_id']);
        $this->assertEquals($oldTarget->getId(), $binding['destination_device_id']);
        $this->assertSame(
            "\x01" . pack('N', $hvac->getId()) . "\x01",
            $connection->fetchOne('SELECT canonical_acl FROM supla_suplan_peer_state WHERE id = ?', [$oldPair['id']])
        );
        $this->assertEquals(0, $connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ? AND destination_device_id = ?',
            [$hvac->getId(), 'pumpSwitchChannelId', $newTarget->getId()]
        ));
        $this->assertEquals(0, $connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$this->device->getId(), $newTarget->getId()]
        ));
        $this->assertNoSuplaCommandsExecuted();
    }

    public function testDeletingRelayTargetWithoutIndependentReadDrainsHvacAcl(): void {
        $target = $this->createDevice($this->createLocation($this->user), [[ChannelType::RELAY, ChannelFunction::PUMPSWITCH]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField(
            $target,
            'flags',
            IoDeviceFlags::SUPLAN_SUPPORTED | IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION
        );
        $this->flush();
        $hvac = $this->device->getChannels()[2];
        $relay = $target->getChannels()[0];
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $hvac->getId()), $this->device->getId()]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $hvac->getId(), [
            'config' => ['pumpSwitchChannelId' => $relay->getId()],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $peer = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$this->device->getId(), $target->getId()]
        );

        $client->apiRequestV3('DELETE', '/api/channels/' . $relay->getId());

        $this->assertStatusCode(204, $client->getResponse());
        $config = json_decode($connection->fetchOne(
            'SELECT user_config FROM supla_dev_channel WHERE id = ?',
            [$hvac->getId()]
        ), true);
        $this->assertNull($config['pumpSwitchChannelId']);
        $this->assertEquals(0, $connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ?',
            [$hvac->getId(), 'pumpSwitchChannelId']
        ));
        $after = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
        $this->assertSame('', $after['canonical_acl']);
        $this->assertEquals(1, $after['dirty']);
        $this->assertGreaterThan($peer['change_revision'], $after['change_revision']);
    }

    public static function remoteHvacReadRoles(): array {
        return [
            ['auxThermometerChannelId', ChannelType::THERMOMETER, ChannelFunction::THERMOMETER],
            ['binarySensorChannelId', ChannelType::SENSORNO, ChannelFunction::SMOKE_SENSOR],
            ['masterThermostatChannelId', ChannelType::HVAC, ChannelFunction::HVAC_THERMOSTAT],
        ];
    }

    /** @dataProvider invalidRemoteMasterCases */
    public function testRemoteMasterCannotCreateAChain(string $case) {
        $masterDevice = $this->createDevice($this->createLocation($this->user), [[ChannelType::HVAC, ChannelFunction::HVAC_THERMOSTAT]]);
        $otherDevice = $this->createDevice($this->createLocation($this->user), [[ChannelType::HVAC, ChannelFunction::HVAC_THERMOSTAT]]);
        foreach ([$this->device, $masterDevice, $otherDevice] as $device) {
            EntityUtils::setField($device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        }
        $this->flush();
        $master = $masterDevice->getChannels()[0];
        $other = $otherDevice->getChannels()[0];
        if ($case === 'master-has-master') {
            $master->setUserConfigValue('masterThermostatChannelId', $other->getId());
        } else {
            $other->setUserConfigValue('masterThermostatChannelId', $this->hvacChannel->getId());
        }
        $this->flush();
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $this->hvacChannel->getId(), [
            'config' => ['masterThermostatChannelId' => $master->getId()],
        ]);
        $this->assertGreaterThanOrEqual(400, $client->getResponse()->getStatusCode());
        $this->assertLessThan(500, $client->getResponse()->getStatusCode());
    }

    public static function invalidRemoteMasterCases(): array {
        return [['master-has-master'], ['subject-has-slave']];
    }

    public function testSourceFunctionChangeDoesNotDeleteIndependentManualEntry() {
        $source = $this->createDevice($this->createLocation($this->user), [[ChannelType::SENSORNO, ChannelFunction::SMOKE_SENSOR]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($source, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $sourceChannelId = $source->getChannels()[0]->getId();
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $this->hvacChannel->getId(), ['config' => ['binarySensorChannelId' => $sourceChannelId]]);
        $this->assertStatusCode(200, $client->getResponse());
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'INSERT INTO supla_suplan_acl
                (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                 source_type, source_function, created_at)
             SELECT user_id, source_device_id, source_channel_id, destination_device_id, 2, 1, 2,
                 source_type, source_function, created_at FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$this->hvacChannel->getId()]
        );
        $manualId = $connection->lastInsertId();
        $client->apiRequestV3('PUT', "/api/channels/$sourceChannelId", ['functionId' => 'BINARY_SENSOR']);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ?', [$manualId]));
    }

    public function testRemovingOneRemoteAuxReferenceKeepsTheOtherReadWithoutChangingProjection() {
        $source = $this->createDevice($this->createLocation($this->user), [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($source, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $sourceChannelId = $source->getChannels()[0]->getId();
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $sourceChannelId), $source->getId()]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $channels = [$this->hvacChannel, $this->device->getChannels()[3]];
        foreach ($channels as $channel) {
            $client->apiRequestV3('PUT', '/api/channels/' . $channel->getId(), ['config' => ['auxThermometerChannelId' => $sourceChannelId]]);
            $this->assertStatusCode(200, $client->getResponse());
        }
        $peer = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$source->getId(), $this->device->getId()]
        );
        $client->apiRequestV3('PUT', '/api/channels/' . $channels[0]->getId(), ['config' => ['auxThermometerChannelId' => null]]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertEquals(1, $connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE source_channel_id = ? AND configuration_key = ?',
            [$sourceChannelId, 'auxThermometerChannelId']
        ));
        $after = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
        $this->assertSame($peer['canonical_acl'], $after['canonical_acl']);
        $this->assertEquals($peer['acl_revision'], $after['acl_revision']);
        $this->assertEquals($peer['change_revision'], $after['change_revision']);
    }

    public function testRemoteThermometerAclLifecyclePreservesIndependentRead() {
        $location = $this->createLocation($this->user);
        $first = $this->createDevice($location, [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        $second = $this->createDevice($location, [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        foreach ([$this->device, $first, $second] as $device) {
            EntityUtils::setField($device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        }
        $this->flush();
        $connection = $this->getEntityManager()->getConnection();
        foreach ([$first, $second] as $source) {
            $connection->executeStatement(
                'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
                [pack('N', $source->getChannels()[0]->getId()), $source->getId()]
            );
        }
        $client = $this->createAuthenticatedClient($this->user);
        $url = '/api/channels/' . $this->hvacChannel->getId();
        $client->apiRequestV3('PUT', $url, ['config' => ['mainThermometerChannelId' => $first->getChannels()[0]->getId()]]);
        $this->assertStatusCode(200, $client->getResponse());
        $connection = $this->getEntityManager()->getConnection();
        $entry = $connection->fetchAssociative('SELECT * FROM supla_suplan_acl WHERE configuration_channel_id = ?', [$this->hvacChannel->getId()]);
        $this->assertEquals($first->getChannels()[0]->getId(), $entry['source_channel_id']);
        $this->assertEquals($first->getId(), $entry['source_device_id']);
        $this->assertEquals($this->device->getId(), $entry['destination_device_id']);
        $this->assertSame('mainThermometerChannelId', $entry['configuration_key']);
        $this->assertEquals(1, $entry['origin']);
        $this->assertEquals(1, $entry['permissions']);
        $this->assertEquals(2, $entry['status']);
        $peer = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$first->getId(), $this->device->getId()]
        );
        $this->assertSame(bin2hex("\x01" . pack('N', $first->getChannels()[0]->getId()) . "\x01"), bin2hex($peer['canonical_acl']));
        $connection->executeStatement(
            'INSERT INTO supla_suplan_acl
                (user_id, source_device_id, source_channel_id, destination_device_id, origin, permissions, status,
                 source_type, source_function, created_at)
             SELECT user_id, source_device_id, source_channel_id, destination_device_id, 2, 1, 2,
                 source_type, source_function, created_at FROM supla_suplan_acl WHERE id = ?',
            [$entry['id']]
        );
        $manualId = $connection->lastInsertId();
        $client->apiRequestV3('PUT', $url, ['config' => ['mainThermometerChannelId' => $second->getChannels()[0]->getId()]]);
        $this->assertStatusCode(200, $client->getResponse());
        $connection = $this->getEntityManager()->getConnection();
        $replacement = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$this->hvacChannel->getId()]
        );
        $this->assertNotEquals($entry['id'], $replacement['id']);
        $this->assertEquals($second->getChannels()[0]->getId(), $replacement['source_channel_id']);
        $firstAfter = $connection->fetchAssociative('SELECT * FROM supla_suplan_peer_state WHERE id = ?', [$peer['id']]);
        $this->assertSame($peer['canonical_acl'], $firstAfter['canonical_acl']);
        $this->assertEquals($peer['acl_revision'], $firstAfter['acl_revision']);
        $secondPeer = $connection->fetchAssociative(
            'SELECT * FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$second->getId(), $this->device->getId()]
        );
        $this->assertSame(bin2hex("\x01" . pack('N', $second->getChannels()[0]->getId()) . "\x01"), bin2hex($secondPeer['canonical_acl']));
        $client->apiRequestV3('PUT', $url, ['config' => ['mainThermometerChannelId' => null]]);
        $this->assertStatusCode(200, $client->getResponse());
        $connection = $this->getEntityManager()->getConnection();
        $this->assertEquals(0, $connection->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$this->hvacChannel->getId()]
        ));
        $this->assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM supla_suplan_acl WHERE id = ?', [$manualId]));
        $this->assertSame('', $connection->fetchOne('SELECT canonical_acl FROM supla_suplan_peer_state WHERE id = ?', [$secondPeer['id']]));
    }

    public function testUnrelatedConfigEditDoesNotAdoptRawRemoteReference() {
        $location = $this->createLocation($this->user);
        $first = $this->createDevice($location, [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        $second = $this->createDevice($location, [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        foreach ([$this->device, $first, $second] as $device) {
            EntityUtils::setField($device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        }
        $this->flush();
        $client = $this->createAuthenticatedClient($this->user);
        $url = '/api/channels/' . $this->hvacChannel->getId();
        $client->apiRequestV3('PUT', $url, ['config' => ['mainThermometerChannelId' => $first->getChannels()[0]->getId()]]);
        $this->assertStatusCode(200, $client->getResponse());
        $channel = $this->freshEntity($this->hvacChannel);
        $channel->setUserConfigValue('mainThermometerChannelId', $second->getChannels()[0]->getId());
        $this->flush();
        $config = self::getContainer()->get(SubjectConfigTranslator::class)->getConfig($channel);
        $client->apiRequestV3('PUT', $url, [
            'config' => array_replace($config, ['minOnTimeS' => 60]),
            'configBefore' => $config,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $connection = $this->getEntityManager()->getConnection();
        $this->assertEquals($first->getChannels()[0]->getId(), $connection->fetchOne(
            'SELECT source_channel_id FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$this->hvacChannel->getId()]
        ));
        $connection->executeStatement('DELETE FROM supla_suplan_acl WHERE configuration_channel_id = ?', [$this->hvacChannel->getId()]);
        $client->apiRequestV3('PUT', $url, ['caption' => 'Unrelated edit']);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertEquals(0, $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$this->hvacChannel->getId()]
        ));
    }

    /** @dataProvider sourceInvalidationCases */
    public function testSourceInvalidationClearsRemoteReferenceAndProjection(string $operation) {
        $source = $this->createDevice($this->createLocation($this->user), [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($source, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED | IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION);
        $this->flush();
        $sourceId = $source->getId();
        $channelId = $source->getChannels()[0]->getId();
        $destinationId = $this->device->getId();
        $hvacId = $this->hvacChannel->getId();
        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $channelId), $sourceId]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', "/api/channels/$hvacId", ['config' => ['mainThermometerChannelId' => $channelId]]);
        $this->assertStatusCode(200, $client->getResponse());
        $connection = $this->getEntityManager()->getConnection();
        $this->assertSame("\x01" . pack('N', $channelId) . "\x01", $connection->fetchOne(
            'SELECT canonical_acl FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$sourceId, $destinationId]
        ));
        $connection->executeStatement(
            'UPDATE supla_suplan_peer_state SET provisioned_root_epoch = 7, provisioned_peer_generation = 1
             WHERE source_device_id = ? AND destination_device_id = ?',
            [$sourceId, $destinationId]
        );
        if ($operation === 'function') {
            $client->apiRequestV3('PUT', "/api/channels/$channelId", ['functionId' => 'NONE']);
            $this->assertStatusCode(200, $client->getResponse());
        } elseif ($operation === 'channel') {
            $client->apiRequestV3('DELETE', "/api/channels/$channelId");
            $this->assertStatusCode(204, $client->getResponse());
        } else {
            $client->apiRequestV3('DELETE', "/api/iodevices/$sourceId");
            $this->assertStatusCode(204, $client->getResponse());
        }
        $connection = $this->getEntityManager()->getConnection();
        $config = json_decode($connection->fetchOne('SELECT user_config FROM supla_dev_channel WHERE id = ?', [$hvacId]), true);
        $this->assertNull($config['mainThermometerChannelId']);
        $this->assertEquals(0, $connection->fetchOne('SELECT COUNT(*) FROM supla_suplan_acl WHERE configuration_channel_id = ?', [$hvacId]));
        $peer = $connection->fetchAssociative(
            'SELECT canonical_acl, dirty, source_removed FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$sourceId, $destinationId]
        );
        $this->assertSame('', $peer['canonical_acl']);
        $this->assertEquals(1, $peer['dirty']);
        $this->assertEquals($operation === 'device' ? 1 : 0, $peer['source_removed']);
    }

    public static function sourceInvalidationCases(): array {
        return [['function'], ['channel'], ['device']];
    }

    public function testRemoteDependenciesAreFoundWithoutAnAclEntry() {
        $source = $this->createDevice($this->createLocation($this->user), [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        $this->flush();
        $sourceChannel = $source->getChannels()[0];
        $this->hvacChannel->setUserConfigValue('mainThermometerChannelId', $sourceChannel->getId());
        $this->flush();
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $sourceChannel->getId() . '?safe=1', ['functionId' => 'NONE']);
        $this->assertStatusCode(409, $client->getResponse());
        $response = json_decode($client->getResponse()->getContent(), true);
        $this->assertContains($this->hvacChannel->getId(), array_column($response['dependencies']['channels'], 'id'));
        $client->apiRequestV3('PUT', '/api/channels/' . $sourceChannel->getId(), ['functionId' => 'NONE']);
        $this->assertStatusCode(200, $client->getResponse());
        $config = json_decode($this->getEntityManager()->getConnection()->fetchOne(
            'SELECT user_config FROM supla_dev_channel WHERE id = ?',
            [$this->hvacChannel->getId()]
        ), true);
        $this->assertNull($config['mainThermometerChannelId']);
    }

    /** @dataProvider sourceInvalidationCases */
    public function testSourceInvalidationRollsBackWhenProjectionFails(string $operation) {
        $source = $this->createDevice($this->createLocation($this->user), [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($source, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED | IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION);
        $this->flush();
        $sourceId = $source->getId();
        $channelId = $source->getChannels()[0]->getId();
        $hvacId = $this->hvacChannel->getId();
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $channelId), $sourceId]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', "/api/channels/$hvacId", ['config' => ['mainThermometerChannelId' => $channelId]]);
        $this->assertStatusCode(200, $client->getResponse());
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_suplan_peer_state SET peer_generation = 4294967295, acl_revision = 4294967295
             WHERE source_device_id = ? AND destination_device_id = ?',
            [$sourceId, $this->device->getId()]
        );
        if ($operation === 'function') {
            $client->apiRequestV3('PUT', "/api/channels/$channelId", ['functionId' => 'NONE']);
        } elseif ($operation === 'channel') {
            $client->apiRequestV3('DELETE', "/api/channels/$channelId");
        } else {
            $client->apiRequestV3('DELETE', "/api/iodevices/$sourceId");
        }
        $this->assertStatusCode(500, $client->getResponse());
        $connection = $this->getEntityManager()->getConnection();
        $this->assertEquals(ChannelFunction::THERMOMETER, $connection->fetchOne('SELECT func FROM supla_dev_channel WHERE id = ?', [$channelId]));
        $this->assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM supla_iodevice WHERE id = ?', [$sourceId]));
        $config = json_decode($connection->fetchOne('SELECT user_config FROM supla_dev_channel WHERE id = ?', [$hvacId]), true);
        $this->assertEquals($channelId, $config['mainThermometerChannelId']);
        $this->assertEquals($channelId, $connection->fetchOne(
            'SELECT source_channel_id FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$hvacId]
        ));
        $this->assertSame("\x01" . pack('N', $channelId) . "\x01", $connection->fetchOne(
            'SELECT canonical_acl FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$sourceId, $this->device->getId()]
        ));
        $connection->executeStatement(
            'UPDATE supla_suplan_peer_state SET peer_generation = 1, acl_revision = 1
             WHERE source_device_id = ? AND destination_device_id = ?',
            [$sourceId, $this->device->getId()]
        );
    }

    public function testRemovalUsesCurrentAclAfterOlderRepeatableReadSnapshot() {
        $location = $this->createLocation($this->user);
        $first = $this->createDevice($location, [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        $second = $this->createDevice($location, [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        foreach ([$this->device, $first, $second] as $device) {
            EntityUtils::setField($device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        }
        $this->flush();
        $connection = $this->getEntityManager()->getConnection();
        foreach ([$first, $second] as $source) {
            $connection->executeStatement(
                'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
                [pack('N', $source->getChannels()[0]->getId()), $source->getId()]
            );
        }
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PUT', '/api/channels/' . $this->hvacChannel->getId(), [
            'config' => ['mainThermometerChannelId' => $first->getChannels()[0]->getId()],
        ]);
        $this->assertStatusCode(200, $client->getResponse());

        $em = $this->getEntityManager();
        $connection = $em->getConnection();
        $other = DriverManager::getConnection($connection->getParams());
        $connection->executeStatement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $connection->beginTransaction();
        try {
            $aclId = $connection->fetchOne(
                'SELECT id FROM supla_suplan_acl WHERE configuration_channel_id = ?',
                [$this->hvacChannel->getId()]
            );
            $cachedEntry = $em->find(SupLanAcl::class, $aclId);
            $this->assertEquals($first->getId(), $cachedEntry->getSourceDevice()->getId());

            $other->beginTransaction();
            try {
                $other->fetchOne('SELECT id FROM supla_user WHERE id = ? FOR UPDATE', [$this->user->getId()]);
                $other->executeStatement(
                    'UPDATE supla_suplan_acl SET source_device_id = ?, source_channel_id = ? WHERE id = ?',
                    [$second->getId(), $second->getChannels()[0]->getId(), $aclId]
                );
                $other->executeStatement(
                    "UPDATE supla_dev_channel SET user_config = JSON_SET(user_config, '$.mainThermometerChannelId', ?) WHERE id = ?",
                    [$second->getChannels()[0]->getId(), $this->hvacChannel->getId()]
                );
                $other->executeStatement('CALL supla_suplan_project(?, ?, ?, 0)', [$this->user->getId(), $first->getId(), $this->device->getId()]);
                $other->executeStatement('CALL supla_suplan_project(?, ?, ?, 1)', [$this->user->getId(), $second->getId(), $this->device->getId()]);
                $other->commit();
            } catch (\Throwable $e) {
                $other->rollBack();
                throw $e;
            }

            // A plain read still sees the old version even after the other transaction commits.
            $this->assertEquals($first->getId(), $connection->fetchOne('SELECT source_device_id FROM supla_suplan_acl WHERE id = ?', [$aclId]));
            $channel = $em->find(\App\Entity\Main\IODeviceChannel::class, $this->hvacChannel->getId());
            try {
                self::getContainer()->get(ChannelController::class)->putChannelAction(
                    Request::create('/api/channels/' . $channel->getId() . '?version=3', 'PUT', [
                        'config' => ['mainThermometerChannelId' => null],
                    ]),
                    $channel,
                    self::getContainer()->get(ChannelDependencies::class),
                    self::getContainer()->get(SubjectConfigTranslator::class),
                    self::getContainer()->get(SupLanAclConfigurationSynchronizer::class),
                    self::getContainer()->get(LocationRepository::class),
                    self::getContainer()->get(UserIconRepository::class)
                );
                $this->fail('A stale locking read must result in a conflict.');
            } catch (DriverException $e) {
                $event = new ExceptionEvent(
                    $this->createMock(HttpKernelInterface::class),
                    Request::create('/api/channels/' . $channel->getId()),
                    HttpKernelInterface::MAIN_REQUEST,
                    $e
                );
                (new ApiExceptionHandler(false, new NullLogger(), 'prod'))->onException($event);
                $this->assertSame(409, $event->getResponse()->getStatusCode());
            }
        } finally {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
        }
        $this->assertEquals($second->getChannels()[0]->getId(), $other->fetchOne(
            'SELECT source_channel_id FROM supla_suplan_acl WHERE id = ?',
            [$aclId]
        ));
        $config = json_decode($other->fetchOne('SELECT user_config FROM supla_dev_channel WHERE id = ?', [$this->hvacChannel->getId()]), true);
        $this->assertEquals($second->getChannels()[0]->getId(), $config['mainThermometerChannelId']);
        $this->assertSame("\x01" . pack('N', $second->getChannels()[0]->getId()) . "\x01", $other->fetchOne(
            'SELECT canonical_acl FROM supla_suplan_peer_state WHERE source_device_id = ? AND destination_device_id = ?',
            [$second->getId(), $this->device->getId()]
        ));
        $other->close();
    }

    public function testBindingLimitRejectsThe71stBindingAndRollsBackConfigAndAcl(): void {
        $location = $this->createLocation($this->user);
        $source = $this->createDevice($location, array_fill(0, 71, [ChannelType::HVAC, ChannelFunction::HVAC_THERMOSTAT]));
        $target = $this->createDevice($location, [[ChannelType::RELAY, ChannelFunction::PUMPSWITCH]]);
        EntityUtils::setField($source, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($target, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $relay = $target->getChannels()[0]->getId();
        $ids = array_map(fn($channel) => $channel->getId(), $source->getChannels()->toArray());
        sort($ids);
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N*', ...$ids), $source->getId()]
        );
        $connection->executeStatement(
            'INSERT INTO supla_suplan_acl
                (user_id, source_device_id, source_channel_id, destination_device_id, configuration_channel_id,
                 configuration_key, binding_target_channel_id, origin, permissions, status, source_type, source_function, created_at)
             SELECT user_id, iodevice_id, id, ?, id, ?, ?, 1, 1, 2, type, func, UTC_TIMESTAMP()
             FROM supla_dev_channel WHERE iodevice_id = ? AND id < ?',
            [$target->getId(), 'pumpSwitchChannelId', $relay, $source->getId(), $ids[69]]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $payload = ['config' => ['pumpSwitchChannelId' => $relay]];
        $client->apiRequestV3('PUT', '/api/channels/' . $ids[69], $payload);
        $this->assertStatusCode(200, $client->getResponse());
        $readConfig = fn() => $connection->fetchOne('SELECT user_config FROM supla_dev_channel WHERE id = ?', [$ids[70]]);
        $before = $readConfig();
        $client->apiRequestV3('PUT', '/api/channels/' . $ids[70], $payload);
        $this->assertStatusCode(400, $client->getResponse());
        $this->assertStringContainsString('70 bindings', json_decode($client->getResponse()->getContent(), true)['message']);
        $this->assertSame($before, $readConfig());
        $this->assertEquals(70, $connection->fetchOne('SELECT COUNT(*) FROM supla_suplan_acl WHERE source_device_id = ?', [$source->getId()]));
    }

    public function testProjectionFailureRollsBackConfigAndAcl() {
        $source = $this->createDevice($this->createLocation($this->user), [[ChannelType::THERMOMETER, ChannelFunction::THERMOMETER]]);
        EntityUtils::setField($this->device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($source, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $sourceId = $source->getChannels()[0]->getId();
        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE supla_iodevice SET suplan_root_epoch = 7, suplan_accepted_channels = ? WHERE id = ?',
            [pack('N', $sourceId), $source->getId()]
        );
        $client = $this->createAuthenticatedClient($this->user);
        $url = '/api/channels/' . $this->hvacChannel->getId();
        $client->apiRequestV3('PUT', $url, ['config' => ['mainThermometerChannelId' => $sourceId]]);
        $this->assertStatusCode(200, $client->getResponse());
        $connection = $this->getEntityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE supla_suplan_peer_state SET peer_generation = 4294967295, acl_revision = 4294967295
             WHERE source_device_id = ? AND destination_device_id = ?',
            [$source->getId(), $this->device->getId()]
        );
        $client->apiRequestV3('PUT', $url, ['config' => ['mainThermometerChannelId' => null]]);
        $this->assertStatusCode(500, $client->getResponse());
        $connection = $this->getEntityManager()->getConnection();
        $this->assertEquals($sourceId, $connection->fetchOne(
            'SELECT source_channel_id FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$this->hvacChannel->getId()]
        ));
        $config = json_decode($connection->fetchOne('SELECT user_config FROM supla_dev_channel WHERE id = ?', [$this->hvacChannel->getId()]), true);
        $this->assertEquals($sourceId, $config['mainThermometerChannelId']);
    }
}
