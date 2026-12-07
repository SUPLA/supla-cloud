<?php

namespace App\Tests\Integration\Model;

use App\DataFixtures\DevicesFixture;
use App\Entity\EntityUtils;
use App\Enums\ChannelFunction;
use App\Enums\ChannelType;
use App\Enums\IoDeviceFlags;
use App\Model\UserConfigTranslator\SubjectConfigTranslator;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\Traits\ResponseAssertions;
use App\Tests\Integration\Traits\SuplaApiHelper;

class SupLanAclConfigurationSynchronizerIntegrationTest extends IntegrationTestCase {
    use SuplaApiHelper;
    use ResponseAssertions;

    private $user;
    private $device;
    private $hvacChannel;

    protected function initializeDatabaseForTests() {
        $this->user = $this->createConfirmedUser();
        $location = $this->createLocation($this->user);
        $this->device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceHvac($location);
        $this->flush();
        $this->hvacChannel = $this->device->getChannels()[2];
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
        $config = self::$container->get(SubjectConfigTranslator::class)->getConfig($channel);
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
