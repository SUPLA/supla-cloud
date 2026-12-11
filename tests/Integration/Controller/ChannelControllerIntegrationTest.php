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

namespace App\Tests\Integration\Controller;

use App\Auth\OAuthScope;
use App\Auth\SuplaOAuth2;
use App\DataFixtures\DevicesFixture;
use App\DataFixtures\NotificationsFixture;
use App\Entity\EntityUtils;
use App\Entity\Main\ChannelState;
use App\Entity\Main\DirectLink;
use App\Entity\Main\IODevice;
use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\IODeviceChannelGroup;
use App\Entity\Main\Location;
use App\Entity\Main\PushNotification;
use App\Entity\Main\Scene;
use App\Entity\Main\SceneOperation;
use App\Entity\Main\SubDevice;
use App\Entity\Main\User;
use App\Enums\ActionableSubjectType;
use App\Enums\ChannelConfigChangeScope;
use App\Enums\ChannelFlags;
use App\Enums\ChannelFunction;
use App\Enums\ChannelFunctionAction;
use App\Enums\ChannelType;
use App\Enums\ConnectionStatus;
use App\Enums\IoDeviceFlags;
use App\Enums\RgbwCommand;
use App\Model\ApiVersions;
use App\Model\UserConfigTranslator\SubjectConfigTranslator;
use App\Supla\SuplaServerMock;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\Traits\ResponseAssertions;
use App\Tests\Integration\Traits\SuplaApiHelper;
use App\Tests\Integration\Traits\SuplaAssertions;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;

/** @small */
class ChannelControllerIntegrationTest extends IntegrationTestCase {
    use SuplaApiHelper;
    use ResponseAssertions;
    use SuplaAssertions;

    /** @var User */
    private $user;
    /** @var \App\Entity\Main\IODevice */
    private $device;
    /** @var \App\Entity\Main\Location */
    private $location;
    /** @var \App\Entity\Main\OAuth\AccessToken */
    private $peronsalToken;

    protected function initializeDatabaseForTests() {
        $this->user = $this->createConfirmedUser();
        $this->location = $this->createLocation($this->user);
        $this->device = $this->createDevice($this->location, [
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH],
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEDOORLOCK],
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEGATE],
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEROLLERSHUTTER],
            [ChannelType::DIMMERANDRGBLED, ChannelFunction::DIMMERANDRGBLIGHTING],
            [ChannelType::VALVEOPENCLOSE, ChannelFunction::VALVEOPENCLOSE],
            [ChannelType::THERMOMETER, ChannelFunction::THERMOMETER],
            [ChannelType::RELAY, ChannelFunction::NONE],
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH],
            [
                ChannelType::RELAY,
                ChannelFunction::CONTROLLINGTHEFACADEBLIND,
                ['flags' => ChannelFlags::ROLLER_SHUTTER_STEP_BY_STEP_ACTIONS],
            ],
            [ChannelType::RELAY, ChannelFunction::PROJECTOR_SCREEN],
        ]);
        $this->createDevice($this->location, [
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH],
            [ChannelType::THERMOMETERDS18B20, ChannelFunction::THERMOMETER],
        ]);
        $oauth = self::getContainer()->get(SuplaOAuth2::class);
        $this->peronsalToken = $oauth->createPersonalAccessToken($this->user, 'TEST', new OAuthScope(OAuthScope::getSupportedScopes()));
        $this->getEntityManager()->persist($this->peronsalToken);
        $this->getEntityManager()->flush();
    }

    public function testGettingChannelInfo() {
        $client = $this->createAuthenticatedClient($this->user);
        $channel = $this->device->getChannels()[0];
        $client->request('GET', '/api/channels/' . $channel->getId());
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent());
        $this->assertTrue($content->enabled);
        $this->assertSuplaCommandExecuted('GET-RELAY-VALUE:1,1,1');
    }

    public function testGettingChannelInfoV23() {
        $client = $this->createAuthenticatedClient($this->user);
        $channel = $this->device->getChannels()[0];
        $client->apiRequestV23('GET', '/api/channels/' . $channel->getId());
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals(ChannelFunction::LIGHTSWITCH, $content['functionId']);
        $this->assertEquals(ChannelFunction::LIGHTSWITCH, $content['function']['id']);
        $this->assertNoSuplaCommandsExecuted();
        $this->assertArrayHasKey('param1', $content);
    }

    public function testGettingChannelInfoV24() {
        $client = $this->createAuthenticatedClient($this->user);
        $channel = $this->device->getChannels()[0];
        $client->apiRequestV24('GET', '/api/channels/' . $channel->getId());
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals(ChannelFunction::LIGHTSWITCH, $content['functionId']);
        $this->assertEquals(ChannelFunction::LIGHTSWITCH, $content['function']['id']);
        $this->assertArrayHasKey('relationsCount', $content);
        $this->assertArrayHasKey('ownSubjectType', $content);
        $this->assertArrayNotHasKey('param1', $content);
        $this->assertArrayNotHasKey('configHash', $content);
        $this->assertArrayHasKey('config', $content);
        $this->assertEquals(ActionableSubjectType::CHANNEL, $content['ownSubjectType']);
    }

    public function testChannelFlagsSurviveRegistrationUpdateHydrationAndApi(): void {
        $connection = $this->getEntityManager()->getConnection();
        $deviceId = $this->device->getId();
        $userId = $this->user->getId();
        $connection->executeStatement(
            'CALL supla_add_channel(?, ?, 0, 0, 0, ?, 127, ?, 0, ?, 0, 0)',
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH, $userId, $deviceId, 0x100000000]
        );
        $channelId = (int) $connection->fetchOne('SELECT id FROM supla_dev_channel WHERE iodevice_id = ? AND channel_number = 127', [$deviceId]);
        $this->assertGreaterThan(0, $channelId);
        $this->getEntityManager()->clear();
        $channel = $this->getEntityManager()->find(IODeviceChannel::class, $channelId);
        $this->assertSame(0x100000000, $channel->getFlags());
        $this->assertTrue(ChannelFlags::BUTTON_MODE_SUPPORTED()->isOn($channel->getFlags()));

        foreach ([0x2000000000, 0x2118010000, ChannelFlags::RELAY_MODE_START_SUPPORTED | ChannelFlags::HAS_EXTENDED_CHANNEL_STATE] as $flags) {
            $connection->executeStatement('UPDATE supla_dev_channel SET flags = ? WHERE id = ?', [ChannelFlags::HAS_EXTENDED_CHANNEL_STATE, $channelId]);
            $connection->executeStatement('CALL supla_update_channel_flags(?, ?, ?)', [$channelId, $userId, $flags]);
            $this->getEntityManager()->clear();
            $channel = $this->getEntityManager()->find(IODeviceChannel::class, $channelId);
            $expected = $flags | ChannelFlags::HAS_EXTENDED_CHANNEL_STATE;
            $this->assertSame($expected, $channel->getFlags());
            $this->assertNotSame($expected & 0xFFFFFFFF, $channel->getFlags());
        }

        $client = $this->createAuthenticatedClient($this->freshEntity($this->user));
        $client->apiRequestV24('GET', '/api/channels/' . $channelId);
        $this->assertStatusCode(200, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertTrue($content['config']['relayModeStartSupported']);
        $this->assertFalse($content['config']['relayModeForcedSupported']);
        $this->assertFalse($content['config']['relayModeAutomaticSupported']);
        $this->assertFalse($content['config']['relayModeNotSetSupported']);
        $this->assertArrayNotHasKey('buttonModeSupported', $content['config']);

        $client->apiRequestV23('GET', '/api/channels/' . $channelId);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertArrayNotHasKey('config', json_decode($client->getResponse()->getContent(), true));

        $connection->executeStatement(
            'CALL supla_add_channel(?, ?, 0, 0, 0, ?, 126, ?, 0, ?, 0, 0)',
            [ChannelType::ACTION_TRIGGER, ChannelFunction::ACTION_TRIGGER, $userId, $deviceId, 0x2118010000]
        );
        $actionTriggerId = (int) $connection->fetchOne('SELECT id FROM supla_dev_channel WHERE iodevice_id = ? AND channel_number = 126', [$deviceId]);
        $client->apiRequestV24('GET', '/api/channels/' . $actionTriggerId);
        $this->assertStatusCode(200, $client->getResponse());
        $config = json_decode($client->getResponse()->getContent(), true)['config'];
        $this->assertTrue($config['buttonModeSupported']);
        $this->assertTrue($config['buttonTemporaryUnlockSupported']);
        $this->assertArrayNotHasKey('relayModeStartSupported', $config);
        $connection->executeStatement('DELETE FROM supla_dev_channel WHERE id IN (?, ?)', [$channelId, $actionTriggerId]);
    }

    public function testGettingChannelInfoV3() {
        $client = $this->createAuthenticatedClient($this->user);
        $channel = $this->device->getChannels()[0];
        $client->apiRequestV3('GET', '/api/channels/' . $channel->getId());
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals(ChannelFunction::LIGHTSWITCH, $content['functionId']);
        $this->assertEquals(ChannelFunction::LIGHTSWITCH, $content['function']['id']);
        $this->assertArrayHasKey('relationsCount', $content);
        $this->assertArrayHasKey('ownSubjectType', $content);
        $this->assertArrayNotHasKey('param1', $content);
        $this->assertArrayHasKey('config', $content);
        $this->assertArrayHasKey('possibleActions', $content);
        $this->assertArrayHasKey('checksum', $content);
        $this->assertEquals('Toggle', $content['possibleActions'][2]['caption']);
        $this->assertEquals(ActionableSubjectType::CHANNEL, $content['ownSubjectType']);
    }

    public function testGettingChannelInfoWithDeviceLocationV24() {
        $client = $this->createAuthenticatedClient($this->user);
        $channel = $this->device->getChannels()[0];
        $client->apiRequestV24('GET', '/api/channels/' . $channel->getId() . '?include=iodevice,iodevice.location');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals(ChannelFunction::LIGHTSWITCH, $content['functionId']);
        $this->assertEquals(ChannelFunction::LIGHTSWITCH, $content['function']['id']);
        $this->assertArrayHasKey('relationsCount', $content);
        $this->assertArrayHasKey('iodevice', $content);
        $this->assertArrayHasKey('location', $content['iodevice']);
        $this->assertArrayNotHasKey('location', $content);
    }

    public function testGettingChannelsWithLocationsV24() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels?include=location,iodevice');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('location', $content[0]);
        $this->assertArrayHasKey('iodevice', $content[0]);
        $this->assertArrayHasKey('relationsCount', $content[0]);
        $this->assertArrayNotHasKey('location', $content[0]['iodevice']);
    }

    public function testFilteringByFunction() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels?function=LIGHTSWITCH,DIMMERANDRGBLIGHTING');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertCount(4, $content);
    }

    /**
     * @medium
     * @dataProvider alarmSensorApiCases
     */
    public function testAlarmSensorApi(int $functionId, string $name, int $value) {
        $device = $this->createDevice($this->location, [[ChannelType::SENSORNO, $functionId]]);
        $channel = $device->getChannels()[0];
        $channel->setUserConfigValue('invertedLogic', true);
        $this->getEntityManager()->flush();
        SuplaServerMock::mockResponse('GET-CHAR-VALUE', 'VALUE:' . $value);
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('GET', '/api/channels/' . $channel->getId() . '?include=state');
        $this->assertStatusCode(200, $client->getResponse());
        $body = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame($functionId, $body['function']['id']);
        $this->assertSame($name, $body['function']['name']);
        $this->assertTrue($body['config']['invertedLogic']);
        $this->assertTrue($body['state']['connected']);
        $this->assertSame((bool) $value, $body['state']['hi']);

        $client->apiRequestV24('GET', '/api/channels?function=' . $name);
        $this->assertStatusCode(200, $client->getResponse());
        $channels = json_decode($client->getResponse()->getContent(), true);
        $this->assertCount(1, $channels);
        $this->assertSame($channel->getId(), $channels[0]['id']);
        $this->getEntityManager()->remove($this->freshEntity($channel));
        $this->getEntityManager()->remove($this->freshEntity($device));
        $this->getEntityManager()->flush();
    }

    public static function alarmSensorApiCases(): array {
        return [
            [ChannelFunction::SMOKE_SENSOR, 'SMOKE_SENSOR', 0],
            [ChannelFunction::SMOKE_SENSOR, 'SMOKE_SENSOR', 1],
            [ChannelFunction::CARBON_MONOXIDE_SENSOR, 'CARBON_MONOXIDE_SENSOR', 0],
            [ChannelFunction::CARBON_MONOXIDE_SENSOR, 'CARBON_MONOXIDE_SENSOR', 1],
            [ChannelFunction::GAS_SENSOR, 'GAS_SENSOR', 0],
            [ChannelFunction::GAS_SENSOR, 'GAS_SENSOR', 1],
        ];
    }

    public function testLocalAlarmIndicationApiPersistsAndSynchronizes() {
        $device = $this->createDevice($this->location, [[ChannelType::SENSORNO, ChannelFunction::SMOKE_SENSOR]]);
        $channel = $device->getChannels()[0];
        $channel->setUserConfig(['localAlarmIndication' => false, 'invertedLogic' => true, 'sensitivity' => 50]);
        $this->getEntityManager()->flush();
        $client = $this->createAuthenticatedClient($this->user);
        $url = '/api/channels/' . $channel->getId();
        $client->apiRequestV24('GET', $url);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertFalse(json_decode($client->getResponse()->getContent(), true)['config']['localAlarmIndication']);
        SuplaServerMock::reset();
        $client->apiRequestV24('PUT', $url, ['config' => ['localAlarmIndication' => true]]);
        $this->assertStatusCode(200, $client->getResponse());
        $channel = $this->freshEntity($channel);
        $this->assertSame(['localAlarmIndication' => true, 'invertedLogic' => true, 'sensitivity' => 50], $channel->getUserConfig());
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,%d,%d,%d',
            $device->getId(),
            $channel->getId(),
            ChannelType::SENSORNO,
            ChannelFunction::SMOKE_SENSOR,
            ChannelConfigChangeScope::JSON_BASIC
        ));
        $client->apiRequestV24('GET', $url);
        $this->assertTrue(json_decode($client->getResponse()->getContent(), true)['config']['localAlarmIndication']);
    }

    public function testLocalAlarmIndicationApiOmitsNullAndMissing() {
        $device = $this->createDevice($this->location, [[ChannelType::SENSORNO, ChannelFunction::SMOKE_SENSOR]]);
        $channel = $device->getChannels()[0];
        $client = $this->createAuthenticatedClient($this->user);
        $url = '/api/channels/' . $channel->getId();
        foreach ([[], ['localAlarmIndication' => null]] as $userConfig) {
            $channel = $this->freshEntity($channel);
            $channel->setUserConfig($userConfig);
            $this->getEntityManager()->flush();
            $client->apiRequestV24('GET', $url);
            $this->assertStatusCode(200, $client->getResponse());
            $channel = $this->freshEntity($channel);
            $this->assertSame($userConfig, $channel->getUserConfig());
            $body = json_decode($client->getResponse()->getContent(), true);
            $this->assertArrayNotHasKey('localAlarmIndication', $body['config']);
        }
    }

    /** @medium */
    public function testAlarmSensorDisconnectedState() {
        $device = $this->createDevice($this->location, [[ChannelType::SENSORNC, ChannelFunction::GAS_SENSOR]]);
        $channel = $device->getChannels()[0];
        SuplaServerMock::mockResponse('IS-CHANNEL-CONNECTED', 'DISCONNECTED:' . $channel->getId());
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('GET', '/api/channels/' . $channel->getId() . '?include=state');
        $this->assertStatusCode(200, $client->getResponse());
        $body = json_decode($client->getResponse()->getContent(), true);
        $this->assertFalse($body['state']['connected']);
        $this->assertArrayNotHasKey('hi', $body['state']);
        $this->getEntityManager()->remove($this->freshEntity($channel));
        $this->getEntityManager()->remove($this->freshEntity($device));
        $this->getEntityManager()->flush();
    }

    public function testFilteringByType() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels?type=THERMOMETER');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertCount(1, $content);
    }

    public function testFilteringBySkipIds() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels?skipIds=1,2,3,4');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertCount(count($this->device->getChannels()) + 2 - 4, $content);
    }

    public function testFilteringByInput() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels?io=input');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertCount(2, $content);
    }

    public function testFilteringByInvalidInput() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels?io=unicorn');
        $response = $client->getResponse();
        $this->assertStatusCode(400, $response);
    }

    public function testFilteringByHasFunction() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels?hasFunction=1');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertLessThan(count($this->device->getChannels()) + 2, count($content));
    }

    public function testFilteringByHasFunctionNone() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels?hasFunction=0');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertCount(1, $content);
    }

    public function testFilteringByHasFunctionFalse() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels?hasFunction=false');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertCount(1, $content);
    }

    public function testFilteringByHasFunctionAnything() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels?hasFunction=unicorn');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertLessThan(count($this->device->getChannels()), count($content));
    }

    public function testFilteringByDeviceIds() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels?deviceIds=' . $this->device->getId());
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertCount(count($this->device->getChannels()), $content);
    }

    public function testGettingChannelsWithDeviceLocationsV24() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels?include=location,iodevice,iodevice.location');
        $response = $client->getResponse();
        $this->assertStatusCode(400, $response);
    }

    /**
     * @dataProvider changingChannelStateDataProvider
     */
    public function testChangingChannelState(int $channelId, string $action, string $expectedCommand, array $additionalRequest = []) {
        $client = $this->createAuthenticatedClient($this->user);
        $request = array_merge(['action' => $action], $additionalRequest);
        $client->apiRequest('PATCH', '/api/channels/' . $channelId, $request);
        $response = $client->getResponse();
        $this->assertStatusCode('2xx', $response);
        $this->assertSuplaCommandExecuted($expectedCommand);
    }

    public static function changingChannelStateDataProvider() {
        return [
            [1, 'turn-on', 'ACTION-TURN-ON:1,1,1'],
            [1, 'turn-off', 'ACTION-TURN-OFF:1,1,1'],
            [2, 'open', 'SET-CHAR-VALUE:1,1,2,1'],
            [3, 'open-close', 'SET-CHAR-VALUE:1,1,3,1'],
            [3, 'open', 'ACTION-OPEN:1,1,3'],
            [3, 'close', 'ACTION-CLOSE:1,1,3'],
            [4, 'shut', 'ACTION-SHUT-PARTIALLY:1,1,4,100,0,-1,0'],
            [4, 'reveal', 'ACTION-SHUT-PARTIALLY:1,1,4,0,0,-1,0'],
            [4, 'stop', 'SET-CHAR-VALUE:1,1,4,0'],
            [4, 'shut-partially', 'ACTION-SHUT-PARTIALLY:1,1,4,40,0,-1,0', ['percent' => 40]],
            [4, 'reveal-partially', 'ACTION-SHUT-PARTIALLY:1,1,4,40,0,-1,0', ['percent' => 60]],
            [4, 'shut-partially', 'ACTION-SHUT-PARTIALLY:1,1,4,60,1,-1,0', ['percent' => '+60']],
            [4, 'shut-partially', 'ACTION-SHUT-PARTIALLY:1,1,4,-60,1,-1,0', ['percent' => '-60']],
            [4, 'reveal-partially', 'ACTION-SHUT-PARTIALLY:1,1,4,-60,1,-1,0', ['percent' => '+60']],
            [4, 'reveal-partially', 'ACTION-SHUT-PARTIALLY:1,1,4,88,1,-1,0', ['percent' => '-88']],
            'rgb1' => [5, 'set-rgbw-parameters', 'SET-RGBW-VALUE:1,1,5,16711935,58,42,-1,0,-1',
                ['color' => 0xFF00FF, 'color_brightness' => 58, 'brightness' => 42]],
            'rgb2' => [5, 'set-rgbw-parameters', 'SET-RGBW-VALUE:1,1,5,16711935,-1,0,-1,0,-1', ['color' => '0xFF00FF', 'brightness' => 0]],
            'rgb3' => [5, 'set-rgbw-parameters', 'SET-RGBW-VALUE:1,1,5,16711935,-1,0,-1,0,-1', ['color' => 0xFF00FF, 'brightness' => 0]],
            'rgb4' => [5, 'set-rgbw-parameters', 'SET-RGBW-VALUE:1,1,5,16711935,-1,0,-1,0,-1', ['color' => '0xAA00AA', 'brightness' => 0]],
            'rgb5' => [5, 'set-rgbw-parameters', 'SET-RGBW-VALUE:1,1,5,16711935,58,42,-1,0,-1',
                ['color' => '0xFF00FF', 'color_brightness' => 58, 'brightness' => 42]],
            'rgb6' => [5, 'set-rgbw-parameters', 'SET-RGBW-VALUE:1,1,5,16711935,58,42,1,0,-1',
                ['color' => '0xFF00FF', 'color_brightness' => 58, 'brightness' => 42, 'turnOnOff' => 1]],
            'rgb7' => [5, 'set-rgbw-parameters', 'SET-RGBW-VALUE:1,1,5,16711935,58,42,3,0,-1',
                ['color' => '0xFF00FF', 'color_brightness' => 58, 'brightness' => 42, 'turnOnOff' => 3]],
            'rgb8' => [5, 'set-rgbw-parameters', 'SET-RGBW-VALUE:1,1,5,16711935,58,42,3,0,23',
                ['color' => '0xFF00FF', 'color_brightness' => 58, 'brightness' => 42, 'turnOnOff' => 3, 'white_temperature' => 23]],
            'rgb9' => [5, 'set-rgbw-parameters', 'SET-RAND-RGBW-VALUE:1,1,5,58,42,-1,0,-1',
                ['color' => 'random', 'color_brightness' => 58, 'brightness' => 42]],
            'rgb10' => [5, 'set-rgbw-parameters', 'SET-RGBW-VALUE:1,1,5,-1,58,-1,-1,11,-1',
                ['color_brightness' => 58, 'rgbw_command' => RgbwCommand::SET_COLOR_BRIGHTNESS_WITHOUT_TURN_ON->name]],
            [6, 'open', 'SET-CHAR-VALUE:1,1,6,1'],
            [6, 'close', 'SET-CHAR-VALUE:1,1,6,0'],
            [1, 'copy', 'ACTION-COPY:1,1,1,1,9', ['sourceChannelId' => 9]],
            [10, 'shut', 'ACTION-SHUT-PARTIALLY:1,1,10,100,0,100,0'],
            [10, 'reveal', 'ACTION-SHUT-PARTIALLY:1,1,10,0,0,0,0'],
            [10, 'shut-partially', 'ACTION-SHUT-PARTIALLY:1,1,10,80,0,-1,0', ['percentage' => 80]],
            [10, 'shut-partially', 'ACTION-SHUT-PARTIALLY:1,1,10,80,0,-1,0', ['percentage' => '80']],
            [10, 'shut-partially', 'ACTION-SHUT-PARTIALLY:1,1,10,-1,0,80,0', ['tilt' => 80]],
            [10, 'shut-partially', 'ACTION-SHUT-PARTIALLY:1,1,10,-1,0,0,0', ['tilt' => '0']],
            [10, 'shut-partially', 'ACTION-SHUT-PARTIALLY:1,1,10,-1,0,0,1', ['tilt' => '-0']],
            [10, 'shut-partially', 'ACTION-SHUT-PARTIALLY:1,1,10,70,0,80,0', ['percentage' => 70, 'tilt' => 80]],
            [10, 'shut-partially', 'ACTION-SHUT-PARTIALLY:1,1,10,70,1,-80,1', ['percentage' => '+70', 'tilt' => '-80']],
            [10, 'shut-partially', 'ACTION-SHUT-PARTIALLY:1,1,10,70,0,-80,1', ['percentage' => 70, 'tilt' => -80]],
            [10, 'reveal-partially', 'ACTION-SHUT-PARTIALLY:1,1,10,30,0,80,1', ['percentage' => 70, 'tilt' => -80]],
            [10, 'stop', 'SET-CHAR-VALUE:1,1,10,0'],
            [10, 'up-or-stop', 'ACTION-UP-OR-STOP:1,1,10'],
        ];
    }

    /**
     * @dataProvider gettingChannelStateDataProvider
     */
    public function testGettingChannelState(int $channelId, string $mockedCommand, string $mockedResponse, array $expectedState) {
        SuplaServerMock::mockResponse($mockedCommand, $mockedResponse);
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('GET', "/api/channels/{$channelId}?include=state");
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $body = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('state', $body);
        $bodyToCheck = array_intersect_key($body['state'], $expectedState);
        $this->assertCount(count($expectedState), $bodyToCheck);
        $this->assertEquals($expectedState, $bodyToCheck);
    }

    public static function gettingChannelStateDataProvider() {
        return [
            [1, 'IS-', "DISCONNECTED:1\n", ['connected' => false]],
            [1, 'IS-', "CONNECTED:1\n", ['connected' => true, 'connectedCode' => ConnectionStatus::CONNECTED()->getKey()]],
            [
                1,
                'IS-',
                "CONNECTED_BUT_NOT_AVAILABLE:1\n",
                ['connected' => true, 'connectedCode' => ConnectionStatus::CONNECTED_NOT_AVAILABLE()->getKey()],
            ],
            [
                1,
                'IS-',
                "OFFLINE_REMOTE_WAKEUP_NOT_SUPPORTED:1\n",
                ['connected' => false, 'connectedCode' => ConnectionStatus::OFFLINE_REMOTE_WAKEUP_NOT_SUPPORTED()->getKey()],
            ],
            [
                1,
                'IS-',
                "FIRMWARE_UPDATE_ONGOING:1\n",
                ['connected' => true, 'connectedCode' => ConnectionStatus::FIRMWARE_UPDATE_ONGOING()->getKey()],
            ],
            [1, 'GET-RELAY-VALUE:1,1,1', 'VALUE:1,0', ['on' => true]],
            [1, 'GET-RELAY-VALUE:1,1,1', 'VALUE:0,0', ['on' => false, 'currentOverload' => false]],
            [1, 'GET-RELAY-VALUE:1,1,1', 'VALUE:0,1', ['on' => false, 'currentOverload' => true]],
            [4, 'GET-ROLLERSHUTTER-VALUE', 'VALUE:-1,16', ['isCalibrating' => true, 'notCalibrated' => true, 'shut' => 0]],
            [4, 'GET-ROLLERSHUTTER-VALUE', 'VALUE:-1,0', ['isCalibrating' => false, 'notCalibrated' => true, 'shut' => 0]],
            [4, 'GET-ROLLERSHUTTER-VALUE', "VALUE:42,0\n", ['isCalibrating' => false, 'shut' => 42]],
            [10, 'GET-FACADE-BLIND-VALUE:1,1,10', 'VALUE:1,2,3,16', ['tiltPercent' => 2, 'isCalibrating' => true, 'shut' => 1]],
            [10, 'GET-FACADE-BLIND-VALUE:1,1,10', 'VALUE:1,2.234,3.01,0', ['tiltPercent' => 2, 'tiltAngle' => 3, 'isCalibrating' => false]],
        ];
    }

    public function testTryingToExecuteActionInvalidForChannel() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequest('PATCH', '/api/channels/' . 1, array_merge(['action' => 'open']));
        $response = $client->getResponse();
        $this->assertStatusCode('4xx', $response);
    }

    public function testTryingToExecuteInvalidAction() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequest('PATCH', '/api/channels/' . 1, array_merge(['action' => 'unicorn']));
        $response = $client->getResponse();
        $this->assertStatusCode('4xx', $response);
    }

    public function testChangingChannelRgbwState21() {
        $client = $this->createAuthenticatedClient($this->user);
        $request = ['color' => 0xFF00FF, 'color_brightness' => 58, 'brightness' => 42];
        $client->apiRequest('PUT', '/api/channels/5', $request, [], [], [], ApiVersions::V2_1);
        $response = $client->getResponse();
        $this->assertStatusCode('2xx', $response);
        $this->assertSuplaCommandExecuted('SET-RGBW-VALUE:1,1,5,16711935,58,42,-1,0,-1');
    }

    public function testFetchingStates() {
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('GET', '/api/channels/states');
        $response = $client->getResponse();
        $this->assertStatusCode('2xx', $response);
        $body = json_decode($response->getContent(), true);
        $this->assertCount(13, $body['states']);
        $this->assertCount(2, $body['devices']);
    }

    public function testChangingChannelFunctionClearsRelatedSensorInOtherDevices() {
        $client = $this->createAuthenticatedClient();
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $this->simulateAuthentication($this->user);
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::SENSORNO, ChannelFunction::OPENINGSENSOR_GATE],
        ]);
        $sensorChannel = $anotherDevice->getChannels()[0];
        $gateChannel = $this->device->getChannels()->filter(function (IODeviceChannel $channel) {
            return $channel->getFunction()->getId() == ChannelFunction::CONTROLLINGTHEGATE;
        })->first();
        $gateChannel = $this->getEntityManager()->find(IODeviceChannel::class, $gateChannel->getId());
        // assign sensor to the gate from other device
        $channelParamConfigTranslator->setConfig($gateChannel, ['openingSensorChannelId' => $sensorChannel->getId()]);
        $this->getEntityManager()->flush();
        $this->getEntityManager()->refresh($gateChannel);
        $this->assertEquals($sensorChannel->getId(), $gateChannel->getParam2());
        SuplaServerMock::reset();
        $client->apiRequestV24('PUT', '/api/channels/' . $sensorChannel->getId(), [
            'functionId' => ChannelFunction::OPENINGSENSOR_GARAGEDOOR,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->getEntityManager()->refresh($gateChannel);
        $this->getEntityManager()->refresh($sensorChannel);
        $this->assertEquals(0, $gateChannel->getParam2(), 'The paired sensor has not been cleared.');
        $this->assertEquals(ChannelFunction::OPENINGSENSOR_GARAGEDOOR, $sensorChannel->getFunction()->getId());
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,1000,70,%d',
            $sensorChannel->getIoDevice()->getId(),
            $sensorChannel->getId(),
            ChannelConfigChangeScope::CHANNEL_FUNCTION
        ));
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,2900,20,%d',
            $gateChannel->getIoDevice()->getId(),
            $gateChannel->getId(),
            ChannelConfigChangeScope::RELATIONS | ChannelConfigChangeScope::JSON_BASIC
        ));
        $this->assertSuplaCommandExecuted('USER-RECONNECT:1');
    }

    public function testCanChangeChannelFunctionToNone() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::SENSORNO, ChannelFunction::OPENINGSENSOR_GATE],
        ]);
        $sensorChannel = $anotherDevice->getChannels()[0];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $sensorChannel->getId(), [
            'functionId' => ChannelFunction::NONE,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $sensorChannel = $this->getEntityManager()->find(IODeviceChannel::class, $sensorChannel->getId());
        $this->assertEquals(ChannelFunction::NONE, $sensorChannel->getFunction()->getId());
        $this->assertSuplaCommandExecuted('USER-RECONNECT:1');
    }

    public function testChangingChannelFunctionFromPowerswitchToOpeningGateWithParam() {
        $client = $this->createAuthenticatedClient();
        $this->simulateAuthentication($this->user);
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::RELAY, ChannelFunction::POWERSWITCH],
        ]);
        $relayChannel = $anotherDevice->getChannels()[0];
        // change function to the opening gate with default params from GUI
        $client->apiRequestV23('PUT', '/api/channels/' . $relayChannel->getId(), [
            'functionId' => ChannelFunction::CONTROLLINGTHEGATEWAYLOCK,
            'param1' => 1000,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->getEntityManager()->refresh($relayChannel);
        $this->assertEquals(1000, $relayChannel->getParam1(), 'Opening time has been set.');
        $this->assertEquals(ChannelFunction::CONTROLLINGTHEGATEWAYLOCK, $relayChannel->getFunction()->getId());
        $this->assertSuplaCommandExecuted('USER-RECONNECT:1');
    }

    public function testChangingChannelConfig() {
        $client = $this->createAuthenticatedClient();
        $this->simulateAuthentication($this->user);
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::THERMOMETER, ChannelFunction::THERMOMETER],
        ]);
        $thermometerChannel = $anotherDevice->getChannels()[0];
        $client->apiRequestV3('PUT', '/api/channels/' . $thermometerChannel->getId(), ['config' => ['temperatureAdjustment' => 1.1]]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->getEntityManager()->refresh($thermometerChannel);
        $this->assertEquals(110, $thermometerChannel->getUserConfigValue('temperatureAdjustment'));
        $this->assertSuplaCommandExecuted('USER-RECONNECT:1');
    }

    public function testChangingChannelConfigWithoutReconnectIfFlagSet() {
        $client = $this->createAuthenticatedClient();
        $this->simulateAuthentication($this->user);
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::THERMOMETER, ChannelFunction::THERMOMETER],
        ]);
        $thermometerChannel = $anotherDevice->getChannels()[0];
        EntityUtils::setField(
            $thermometerChannel,
            'flags',
            $thermometerChannel->getFlags() | ChannelFlags::RUNTIME_CHANNEL_CONFIG_UPDATE
        );
        $this->persist($thermometerChannel);
        $client->apiRequestV3('PUT', '/api/channels/' . $thermometerChannel->getId(), ['config' => ['temperatureAdjustment' => 1.1]]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->getEntityManager()->refresh($thermometerChannel);
        $this->assertEquals(110, $thermometerChannel->getUserConfigValue('temperatureAdjustment'));
        $this->assertSuplaCommandNotExecuted('USER-RECONNECT:1');
    }

    public function testChangingChannelFunctionFromPowerswitchToOpeningGateWithConfig() {
        $client = $this->createAuthenticatedClient();
        $this->simulateAuthentication($this->user);
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::RELAY, ChannelFunction::POWERSWITCH],
        ]);
        $relayChannel = $anotherDevice->getChannels()[0];
        // change function to the opening gate with default params from GUI
        $client->apiRequestV3('PUT', '/api/channels/' . $relayChannel->getId(), [
            'functionId' => ChannelFunction::CONTROLLINGTHEGATEWAYLOCK,
            'config' => ['relayTimeMs' => 1500],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->getEntityManager()->refresh($relayChannel);
        $this->assertEquals(1500, $relayChannel->getParam1(), 'Opening time has been set.');
        $this->assertEquals(ChannelFunction::CONTROLLINGTHEGATEWAYLOCK, $relayChannel->getFunction()->getId());
    }

    public function testChangingChannelFunctionFromPowerswitchToOpeningGateWithoutParam() {
        $client = $this->createAuthenticatedClient();
        $this->simulateAuthentication($this->user);
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::RELAY, ChannelFunction::POWERSWITCH],
        ]);
        $relayChannel = $anotherDevice->getChannels()[0];
        // change function to the opening gate with default params from GUI
        $client->apiRequestV3('PUT', '/api/channels/' . $relayChannel->getId(), [
            'functionId' => ChannelFunction::CONTROLLINGTHEGATEWAYLOCK,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->getEntityManager()->refresh($relayChannel);
        $this->assertEquals(500, $relayChannel->getParam1(), 'Opening time has been set.');
        $this->assertEquals(ChannelFunction::CONTROLLINGTHEGATEWAYLOCK, $relayChannel->getFunction()->getId());
    }

    public function testChangingChannelCaptionToEmoji() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::SENSORNO, ChannelFunction::OPENINGSENSOR_GATE],
        ]);
        $sensorChannel = $anotherDevice->getChannels()[0];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $sensorChannel->getId(), [
            'caption' => 'Gate 🏎️',
            'hidden' => false,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $sensorChannel = $this->getEntityManager()->find(IODeviceChannel::class, $sensorChannel->getId());
        $this->assertEquals('Gate 🏎️', $sensorChannel->getCaption());
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,1000,60,%d',
            $anotherDevice->getId(),
            $sensorChannel->getId(),
            ChannelConfigChangeScope::CAPTION
        ));
        return $sensorChannel->getId();
    }

    /** @depends testChangingChannelCaptionToEmoji */
    public function testChangingChannelVisibilityAndNoCaption($channelId) {
        $sensorChannel = $this->freshEntityById(IODeviceChannel::class, $channelId);
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $sensorChannel->getId(), [
            'caption' => 'Gate 🏎️',
            'hidden' => true,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $sensorChannel = $this->getEntityManager()->find(IODeviceChannel::class, $sensorChannel->getId());
        $this->assertTrue($sensorChannel->getHidden());
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,1000,60,%d',
            $sensorChannel->getIoDevice()->getId(),
            $sensorChannel->getId(),
            ChannelConfigChangeScope::VISIBILITY
        ));
    }

    public function testChangingChannelLocation() {
        $anotherLocation = $this->createLocation($this->user);
        $anotherDevice = $this->createDevice($this->freshEntityById(Location::class, $this->location->getId()), [
            [ChannelType::SENSORNO, ChannelFunction::OPENINGSENSOR_GATE],
        ]);
        $sensorChannel = $anotherDevice->getChannels()[0];
        $previousChecksum = $sensorChannel->getChecksum();
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $sensorChannel->getId(), [
            'locationId' => $anotherLocation->getId(),
            'caption' => 'Inny caption',
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $sensorChannel = $this->freshEntity($sensorChannel);
        $this->assertEquals('Inny caption', $sensorChannel->getCaption());
        $this->assertEquals($anotherLocation->getId(), $sensorChannel->getLocation()->getId());
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,1000,60,%d',
            $anotherDevice->getId(),
            $sensorChannel->getId(),
            ChannelConfigChangeScope::CAPTION | ChannelConfigChangeScope::LOCATION
        ));
        $this->assertNotEquals($previousChecksum, $sensorChannel->getChecksum());
        return $sensorChannel->getId();
    }

    /** @depends testChangingChannelLocation */
    public function testChangingChannelLocationToInherited(int $channelId) {
        $sensorChannel = $this->freshEntityById(IODeviceChannel::class, $channelId);
        $client = $this->createAuthenticatedClient();
        SuplaServerMock::reset();
        $client->apiRequestV3('PUT', '/api/channels/' . $channelId, [
            'inheritedLocation' => true,
            'caption' => 'Inny caption',
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $sensorChannel = $this->getEntityManager()->find(IODeviceChannel::class, $sensorChannel->getId());
        $this->assertEquals('Inny caption', $sensorChannel->getCaption());
        $this->assertTrue($sensorChannel->hasInheritedLocation());
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,1000,60,%d',
            $sensorChannel->getIoDevice()->getId(),
            $sensorChannel->getId(),
            ChannelConfigChangeScope::LOCATION
        ));
        return $sensorChannel->getId();
    }

    public function testCannotChangeChannelFunctionToNotSupported() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::SENSORNO, ChannelFunction::OPENINGSENSOR_GATE],
        ]);
        $sensorChannel = $anotherDevice->getChannels()[0];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $sensorChannel->getId(), [
            'functionId' => ChannelFunction::THERMOMETER,
        ]);
        $this->assertStatusCode(400, $client->getResponse());
    }

    public function testChangingChannelFunctionDeletesExistingDirectLinks() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::SENSORNO, ChannelFunction::OPENINGSENSOR_GATE],
        ]);
        $sensorChannel = $anotherDevice->getChannels()[0];
        $directLink = new DirectLink($sensorChannel);
        $directLink->generateSlug(new NativePasswordHasher(4));
        $this->getEntityManager()->persist($directLink);
        $this->getEntityManager()->flush();
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV23('PUT', '/api/channels/' . $sensorChannel->getId(), [
            'functionId' => ChannelFunction::OPENINGSENSOR_GARAGEDOOR,
        ]);
        $this->assertStatusCode(409, $client->getResponse());
        $this->assertEmpty(SuplaServerMock::$executedCommands);
        return $sensorChannel->getId();
    }

    /** @depends testChangingChannelFunctionDeletesExistingDirectLinks */
    public function testChangingChannelFunctionDeletesExistingDirectLinksWhenConfirmed(int $sensorChannelId) {
        $sensorChannel = $this->getEntityManager()->find(IODeviceChannel::class, $sensorChannelId);
        $directLink = $sensorChannel->getDirectLinks()[0];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV23('PUT', '/api/channels/' . $sensorChannel->getId() . '?confirm=1', [
            'functionId' => ChannelFunction::OPENINGSENSOR_GARAGEDOOR,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertNull($this->getEntityManager()->find(DirectLink::class, $directLink->getId()));
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,1000,70,%d',
            $sensorChannel->getIoDevice()->getId(),
            $sensorChannel->getId(),
            ChannelConfigChangeScope::CHANNEL_FUNCTION | ChannelConfigChangeScope::JSON_BASIC,
        ));
        return $sensorChannel->getId();
    }

    /** @depends testChangingChannelFunctionDeletesExistingDirectLinksWhenConfirmed */
    public function testNotifiesSuplaServerAboutFunctionChange(int $sensorChannelId) {
        $this->assertSuplaCommandExecuted('USER-BEFORE-CHANNEL-FUNCTION-CHANGE:1,' . $sensorChannelId);
    }

    public function testChangingChannelFunctionDeletesExistingScenes() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEGATEWAYLOCK],
        ]);
        $gateChannel = $anotherDevice->getChannels()[0];
        $scene = new Scene($anotherDevice->getLocation());
        $scene->setOpeartions([new SceneOperation($gateChannel, ChannelFunctionAction::OPEN_CLOSE())]);
        $this->getEntityManager()->persist($scene);
        $this->getEntityManager()->flush();
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $gateChannel->getId() . '?safe=1', [
            'functionId' => ChannelFunction::CONTROLLINGTHEGATE,
        ]);
        $this->assertStatusCode(409, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertCount(1, $content['dependencies']['sceneOperations']);
        $this->assertArrayHasKey('owningScene', $content['dependencies']['sceneOperations'][0]); // important for frontend - it displays scene name
        return $gateChannel->getId();
    }

    /** @depends testChangingChannelFunctionDeletesExistingScenes */
    public function testChangingChannelFunctionDeletesExistingDirectLinksWhenNotSafe(int $gateChannelId) {
        $gateChannel = $this->getEntityManager()->find(IODeviceChannel::class, $gateChannelId);
        $sceneOperation = $gateChannel->getSceneOperations()[0];
        $scene = $sceneOperation->getOwningScene();
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $gateChannel->getId(), [
            'functionId' => ChannelFunction::CONTROLLINGTHEGATE,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertNull($this->getEntityManager()->find(SceneOperation::class, $sceneOperation->getId()));
        $this->assertNull($this->getEntityManager()->find(Scene::class, $scene->getId()));
        return $gateChannel->getId();
    }

    /** @depends testChangingChannelFunctionDeletesExistingDirectLinksWhenNotSafe */
    public function testChangingChannelFunctionAndSettingConfigAtTheSameTimeWorksV23(int $gateChannelId) {
        $gateChannel = $this->getEntityManager()->find(IODeviceChannel::class, $gateChannelId);
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV23('PUT', '/api/channels/' . $gateChannel->getId(), [
            'functionId' => ChannelFunction::CONTROLLINGTHEDOORLOCK,
            'param1' => 1566,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $gateChannel = $this->getEntityManager()->find(IODeviceChannel::class, $gateChannel->getId());
        $this->assertEquals(1566, $gateChannel->getParam1());
    }

    /** @depends testChangingChannelFunctionDeletesExistingDirectLinksWhenNotSafe */
    public function testChangingChannelFunctionAndSettingConfigAtTheSameTimeWorks(int $gateChannelId) {
        $gateChannel = $this->getEntityManager()->find(IODeviceChannel::class, $gateChannelId);
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $gateChannel->getId(), [
            'functionId' => ChannelFunction::CONTROLLINGTHEGATE,
            'config' => ['relayTimeMs' => 1567],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $gateChannel = $this->getEntityManager()->find(IODeviceChannel::class, $gateChannel->getId());
        $this->assertEquals(1567, $gateChannel->getParam1());
        $this->assertSuplaCommandExecuted('USER-RECONNECT:1');
        return $gateChannel->getId();
    }

    /** @depends testChangingChannelFunctionAndSettingConfigAtTheSameTimeWorks */
    public function testSavingParamsConfigInDatabaseAsJson(int $gateChannelId) {
        $gateChannel = $this->getEntityManager()->find(IODeviceChannel::class, $gateChannelId);
        $expectedConfig = [
            'relayTimeMs' => 1567,
            'openingSensorChannelId' => null,
            'openingSensorSecondaryChannelId' => null,
            'timeSettingAvailable' => true,
            'numberOfAttemptsToOpen' => 5,
            'numberOfAttemptsToClose' => 5,
            'stateVerificationMethodActive' => false,
            'relayModeStartSupported' => false,
            'relayModeForcedSupported' => false,
            'relayModeAutomaticSupported' => false,
            'relayModeNotSetSupported' => false,
        ];
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $config = $channelParamConfigTranslator->getConfig($gateChannel);
        $userConfig = array_diff_key($config, ['googleHome' => '', 'alexa' => '', 'closingRule' => '']);
        $this->assertEquals($expectedConfig, $userConfig);
    }

    /** @depends testChangingChannelFunctionDeletesExistingDirectLinksWhenNotSafe */
    public function testCannotStoreRubbishInConfig(int $gateChannelId) {
        $gateChannel = $this->getEntityManager()->find(IODeviceChannel::class, $gateChannelId);
        $client = $this->createAuthenticatedClient();
        SuplaServerMock::reset();
        $client->apiRequestV24('PUT', '/api/channels/' . $gateChannel->getId(), [
            'config' => ['unicorn' => 123],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $gateChannel = $this->getEntityManager()->find(IODeviceChannel::class, $gateChannel->getId());
        $this->assertArrayNotHasKey('unicorn', $gateChannel->getUserConfig());
        $this->assertSuplaCommandNotExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,2900,20,%d',
            $gateChannel->getIoDevice()->getId(),
            $gateChannel->getId(),
            ChannelConfigChangeScope::JSON_BASIC,
        ));
    }

    /** @depends testChangingChannelFunctionDeletesExistingDirectLinks */
    public function testChangingChannelFunctionToNoneClearsConfig(int $channelId) {
        $channel = $this->getEntityManager()->find(IODeviceChannel::class, $channelId);
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $channel->getId(), ['functionId' => ChannelFunction::NONE]);
        $this->assertStatusCode(200, $client->getResponse());
        $channel = $this->getEntityManager()->find(IODeviceChannel::class, $channel->getId());
        $this->assertEmpty($channel->getUserConfig());
        $this->assertEquals(0, $channel->getParam1());
        $this->assertEquals(0, $channel->getParam2());
        $this->assertEquals(0, $channel->getParam3());
    }

    public function testSettingConfigForActionTrigger() {
        $anotherDevice = $this->createDeviceSonoff($this->getEntityManager()->find(Location::class, $this->location->getId()));
        $trigger = $anotherDevice->getChannels()[2];
        $channel = $this->device->getChannels()[0];
        $actions = ['TURN_ON' => [
            'subjectId' => $channel->getId(), 'subjectType' => ActionableSubjectType::CHANNEL,
            'action' => ['id' => $channel->getPossibleActions()[0]->getId()]]];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $trigger->getId(), ['config' => ['actions' => $actions]]);
        $this->assertStatusCode(200, $client->getResponse());
        $trigger = $this->getEntityManager()->find(IODeviceChannel::class, $trigger->getId());
        $this->assertArrayHasKey('actions', $trigger->getUserConfig());
        $this->assertCount(1, $trigger->getUserConfig()['actions']);
        return $trigger->getId();
    }

    /** @depends testSettingConfigForActionTrigger */
    public function testGettingChannelActionTriggersCount(int $triggerId) {
        $trigger = $this->getEntityManager()->find(IODeviceChannel::class, $triggerId);
        $channelWithRelatedTrigger = $this->getEntityManager()->find(IODeviceChannel::class, $trigger->getParam1());
        $this->assertNotNull($channelWithRelatedTrigger);
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels/' . $channelWithRelatedTrigger->getId());
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('relationsCount', $content);
        $this->assertArrayHasKey('actionTriggers', $content['relationsCount']);
        $this->assertEquals(1, $content['relationsCount']['actionTriggers']);
    }

    /** @depends testSettingConfigForActionTrigger */
    public function testUpdatingCaptionForPairedActionTrigger(int $triggerId) {
        $trigger = $this->getEntityManager()->find(IODeviceChannel::class, $triggerId);
        $channelWithRelatedTrigger = $this->getEntityManager()->find(IODeviceChannel::class, $trigger->getParam1());
        $this->assertNotNull($channelWithRelatedTrigger);
        $client = $this->createAuthenticatedClient($this->user);
        SuplaServerMock::reset();
        $client->apiRequestV24('PUT', '/api/channels/' . $channelWithRelatedTrigger->getId(), [
            'caption' => 'Unicorn channel',
        ]);
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        /** @var IODeviceChannel $trigger */
        $trigger = $this->freshEntity($trigger);
        $this->assertEquals('Unicorn channel AT#1', $trigger->getCaption());
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,2900,140,%d',
            $channelWithRelatedTrigger->getIoDevice()->getId(),
            $channelWithRelatedTrigger->getId(),
            ChannelConfigChangeScope::CAPTION,
        ));
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,11000,700,%d',
            $trigger->getIoDevice()->getId(),
            $trigger->getId(),
            ChannelConfigChangeScope::CAPTION,
        ));
    }

    /** @depends testSettingConfigForActionTrigger */
    public function testGettingIoDeviceChannels(int $triggerId) {
        $trigger = $this->getEntityManager()->find(IODeviceChannel::class, $triggerId);
        $device = $trigger->getIoDevice();
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', "/api/iodevices/{$device->getId()}/channels");
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertCount(3, $content);
        $this->assertArrayHasKey('relationsCount', $content[0]);
        $this->assertEquals(1, $content[0]['relationsCount']['actionTriggers']);
    }

    /** @depends testSettingConfigForActionTrigger */
    public function testChangingChannelFunctionTriesToClearRelatedActionTriggers(int $triggerId) {
        $channel = $this->device->getChannels()[0];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $channel->getId() . '?safe=1', [
            'functionId' => ChannelFunction::POWERSWITCH,
        ]);
        $this->assertStatusCode(409, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('actionTriggers', $content['dependencies']);
        $this->assertCount(1, $content['dependencies']['actionTriggers']);
        $this->assertEquals($triggerId, $content['dependencies']['actionTriggers'][0]['id']);
        return $triggerId;
    }

    /** @depends testChangingChannelFunctionTriesToClearRelatedActionTriggers */
    public function testChangingChannelFunctionClearsRelatedActionTriggers(int $triggerId) {
        $channel = $this->device->getChannels()[0];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $channel->getId(), [
            'functionId' => ChannelFunction::POWERSWITCH,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $trigger = $this->getEntityManager()->find(IODeviceChannel::class, $triggerId);
        $this->assertEmpty($trigger->getUserConfig()['actions']);
    }

    public function testSettingConfigForActionTriggerV3() {
        $anotherDevice = $this->createDeviceSonoff($this->getEntityManager()->find(Location::class, $this->location->getId()));
        $trigger = $anotherDevice->getChannels()[2];
        $channel = $this->device->getChannels()[0];
        $actions = ['TURN_ON' => [
            'subjectId' => $channel->getId(), 'subjectType' => ActionableSubjectType::CHANNEL,
            'action' => ['id' => $channel->getPossibleActions()[0]->getId()]]];
        $client = $this->createAuthenticatedClient();
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $client->apiRequestV3('PUT', '/api/channels/' . $trigger->getId(), [
            'config' => ['actions' => $actions],
            'configBefore' => $channelParamConfigTranslator->getConfig($trigger),
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $trigger = $this->getEntityManager()->find(IODeviceChannel::class, $trigger->getId());
        $this->assertArrayHasKey('actions', $trigger->getUserConfig());
        $this->assertCount(1, $trigger->getUserConfig()['actions']);
    }

    public function testChangingChannelFunctionClearsRelatedActionTriggersOnly() {
        $anotherDevice = $this->createDeviceSonoff($this->getEntityManager()->find(Location::class, $this->location->getId()));
        $trigger = $anotherDevice->getChannels()[2];
        $channel1 = $this->device->getChannels()[0];
        $channel2 = $this->device->getChannels()[1];
        $actions = [
            'TURN_ON' => [
                'subjectId' => $channel1->getId(), 'subjectType' => ActionableSubjectType::CHANNEL,
                'action' => ['id' => $channel1->getPossibleActions()[0]->getId()]],
            'TURN_OFF' => [
                'subjectId' => $channel2->getId(), 'subjectType' => ActionableSubjectType::CHANNEL,
                'action' => ['id' => $channel2->getPossibleActions()[0]->getId()]],
        ];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $trigger->getId(), ['config' => ['actions' => $actions]]);
        $this->assertStatusCode(200, $client->getResponse());
        $trigger = $this->getEntityManager()->find(IODeviceChannel::class, $trigger->getId());
        $this->assertCount(2, $trigger->getUserConfig()['actions']);
        $client->apiRequestV24('PUT', '/api/channels/' . $channel2->getId(), [
            'functionId' => ChannelFunction::CONTROLLINGTHEGATEWAYLOCK,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $trigger = $this->getEntityManager()->find(IODeviceChannel::class, $trigger->getId());
        $this->assertCount(1, $trigger->getUserConfig()['actions']);
        $this->assertArrayHasKey('TURN_ON', $trigger->getUserConfig()['actions']);
    }

    public function testSettingConfigWithAtActionForActionTrigger() {
        $anotherDevice = $this->createDeviceSonoff($this->getEntityManager()->find(Location::class, $this->location->getId()));
        $trigger = $anotherDevice->getChannels()[2];
        $actions = ['TURN_ON' => [
            'subjectType' => ActionableSubjectType::OTHER,
            'action' => ['id' => ChannelFunctionAction::AT_FORWARD_OUTSIDE]]];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $trigger->getId(), ['config' => ['actions' => $actions]]);
        $this->assertStatusCode(200, $client->getResponse());
        $trigger = $this->getEntityManager()->find(IODeviceChannel::class, $trigger->getId());
        $this->assertArrayHasKey('actions', $trigger->getUserConfig());
        $this->assertCount(1, $trigger->getUserConfig()['actions']);
    }

    public function testChangingChannelFunctionCanSetSettingForTheNewFunction() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEDOORLOCK],
        ]);
        $channel = $anotherDevice->getChannels()[0];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV23('PUT', '/api/channels/' . $channel->getId(), [
            'functionId' => ChannelFunction::CONTROLLINGTHEGARAGEDOOR,
            'param1' => 2000,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $channel = $this->getEntityManager()->find(IODeviceChannel::class, $channel->getId());
        $this->assertEquals(ChannelFunction::CONTROLLINGTHEGARAGEDOOR, $channel->getFunction()->getId());
        $this->assertEquals(2000, $channel->getParam1());
    }

    public function testChangingChannelFunctionCanSetAltIconImmediately() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEDOORLOCK],
        ]);
        $channel = $anotherDevice->getChannels()[0];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV23('PUT', '/api/channels/' . $channel->getId(), [
            'functionId' => ChannelFunction::POWERSWITCH,
            'altIcon' => 1,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $channel = $this->getEntityManager()->find(IODeviceChannel::class, $channel->getId());
        $this->assertEquals(ChannelFunction::POWERSWITCH, $channel->getFunction()->getId());
        $this->assertEquals(1, $channel->getAltIcon());
    }

    public function testChangingChannelFunctionCanSetConfigImmediately() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEDOORLOCK],
        ]);
        $channel = $anotherDevice->getChannels()[0];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $channel->getId(), [
            'functionId' => ChannelFunction::CONTROLLINGTHEGATE,
            'config' => ['relayTimeMs' => 999],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $channel = $this->freshEntity($channel);
        $this->assertEquals(999, $channel->getParam1());
    }

    public function testOpeningValveIfFloodingFromWebClient() {
        SuplaServerMock::mockResponse('GET-VALVE-VALUE', "VALUE:1,1\n");
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequest('PATCH', '/api/channels/6', array_merge(['action' => 'open']));
        $response = $client->getResponse();
        $this->assertStatusCode('2XX', $response);
    }

    public function testOpeningValveIfManuallyShutFromWebClient() {
        SuplaServerMock::mockResponse('GET-VALVE-VALUE', "VALUE:1,2\n");
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequest('PATCH', '/api/channels/6', array_merge(['action' => 'open']));
        $response = $client->getResponse();
        $this->assertStatusCode('2XX', $response);
    }

    public function testPreventingToOpenValveIfManuallyShutFromApiClient() {
        SuplaServerMock::mockResponse('GET-VALVE-VALUE', "VALUE:1,2\n");
        self::ensureKernelShutdown();
        $client = self::createClient(
            ['debug' => false],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->peronsalToken->getToken(), 'HTTPS' => true]
        );
        $client->apiRequest('PATCH', '/api/v2.3.0/channels/6', array_merge(['action' => 'open']));
        $response = $client->getResponse();
        $this->assertStatusCode(409, $response);
        $body = json_decode($response->getContent(), true);
        $this->assertStringContainsString('closed manually', $body['message']);
    }

    public function testPreventingToOpenValveIfFloodingFromApiClient() {
        SuplaServerMock::mockResponse('GET-VALVE-VALUE', "VALUE:1,1\n");
        self::ensureKernelShutdown();
        $client = self::createClient(
            ['debug' => false],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->peronsalToken->getToken(), 'HTTPS' => true]
        );
        $client->apiRequest('PATCH', '/api/v2.3.0/channels/6', array_merge(['action' => 'open']));
        $response = $client->getResponse();
        $this->assertStatusCode(409, $response);
        $body = json_decode($response->getContent(), true);
        $this->assertStringContainsString('closed manually', $body['message']);
    }

    public function testCanOpenValveIfNotManuallyShutFromApiClient() {
        SuplaServerMock::mockResponse('GET-VALVE-VALUE', "VALUE:1,0\n");
        self::ensureKernelShutdown();
        $client = self::createClient(
            ['debug' => false],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->peronsalToken->getToken(), 'HTTPS' => true]
        );
        $client->apiRequest('PATCH', '/api/v2.3.0/channels/6', array_merge(['action' => 'open']));
        $response = $client->getResponse();
        $this->assertStatusCode(202, $response);
    }

    public function testResettingCounters() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::IMPULSECOUNTER, ChannelFunction::IC_WATERMETER],
        ]);
        $measurementChannel = $anotherDevice->getChannels()[0];
        EntityUtils::setField($measurementChannel, 'flags', ChannelFlags::RESET_COUNTERS_ACTION_AVAILABLE);
        $this->getEntityManager()->persist($measurementChannel);
        $this->getEntityManager()->flush();
        $client = $this->createAuthenticatedClient();
        $measurementChannelId = $measurementChannel->getId();
        $client->apiRequestV24('PATCH', "/api/channels/{$measurementChannelId}/settings", [
            'action' => 'resetCounters',
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertContains("RESET-COUNTERS:1,{$anotherDevice->getId()},{$measurementChannelId}", SuplaServerMock::$executedCommands);
    }

    public function testResettingCountersOfUnsupportedChannel() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEDOORLOCK],
        ]);
        $channel = $anotherDevice->getChannels()[0];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PATCH', "/api/channels/{$channel->getId()}/settings", [
            'action' => 'resetCounters',
        ]);
        $this->assertStatusCode(400, $client->getResponse());
    }

    public function testRecalibrating() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEROLLERSHUTTER],
        ]);
        $channel = $anotherDevice->getChannels()[0];
        EntityUtils::setField($channel, 'flags', ChannelFlags::RECALIBRATE_ACTION_AVAILABLE);
        $this->getEntityManager()->persist($channel);
        $this->getEntityManager()->flush();
        $client = $this->createAuthenticatedClient();
        $measurementChannelId = $channel->getId();
        $client->apiRequestV24('PATCH', "/api/channels/{$measurementChannelId}/settings", [
            'action' => 'recalibrate',
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertSuplaCommandExecuted("RECALIBRATE:1,{$anotherDevice->getId()},{$measurementChannelId}");
    }

    public function testMutingAlarm() {
        $septicDevice = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tankChannel = $septicDevice->getChannels()[0];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PATCH', "/api/channels/{$tankChannel->getId()}/settings", [
            'action' => 'muteAlarm',
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertSuplaCommandExecuted("MUTE-ALARM-SOUND:1,{$septicDevice->getId()},{$tankChannel->getId()}");
    }

    public function testMutingAlarmCanBeQueuedWhenSleepingDeviceIsOffline() {
        $septicDevice = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        EntityUtils::setField(
            $septicDevice,
            'flags',
            IoDeviceFlags::SLEEP_MODE_ENABLED | IoDeviceFlags::SYNC_DONE_SUPPORTED
        );
        $this->getEntityManager()->persist($septicDevice);
        $this->getEntityManager()->flush();
        $tankChannel = $septicDevice->getChannels()[0];
        SuplaServerMock::mockResponse('IS-', "OFFLINE_REMOTE_WAKEUP_NOT_SUPPORTED:1\n");

        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PATCH', "/api/channels/{$tankChannel->getId()}/settings", ['action' => 'muteAlarm']);

        $this->assertStatusCode(200, $client->getResponse());
        $this->assertSuplaCommandExecuted("MUTE-ALARM-SOUND:1,{$septicDevice->getId()},{$tankChannel->getId()}");
    }

    public function testMutingAlarmStillRequiresLiveStateForNonQueueableDevice() {
        $septicDevice = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tankChannel = $septicDevice->getChannels()[0];
        SuplaServerMock::mockResponse('IS-', "OFFLINE_REMOTE_WAKEUP_NOT_SUPPORTED:1\n");

        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PATCH', "/api/channels/{$tankChannel->getId()}/settings", ['action' => 'muteAlarm']);

        $this->assertStatusCode(400, $client->getResponse());
    }

    public function testChannelActionReturnsWaitingReceiptWithoutChangingGet() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $channel = $device->getChannels()[0];
        SuplaServerMock::mockResponse('MUTE-ALARM-SOUND', "WAITING_FOR_RESULT:{$channel->getId()},1793577600\n");
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PATCH', "/api/channels/{$channel->getId()}/settings", ['action' => 'muteAlarm']);
        $this->assertStatusCode(200, $client->getResponse());
        $body = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame(['status' => 'WAITING_FOR_RESULT', 'id' => $channel->getId(), 'queuedAt' => 1793577600], $body['actionResult']);
        $client->apiRequestV3('GET', "/api/channels/{$channel->getId()}");
        $resource = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayNotHasKey('actionResult', $resource);
        unset($body['actionResult']);
        $this->assertEquals($resource, $body);
    }

    public function testChannelActionReceiptsAcrossApiVersions() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $channel = $device->getChannels()[0];
        $client = $this->createAuthenticatedClient();
        foreach (['2.1.0', '2.2.0', '2.3.0', '2.4.0', '3'] as $version) {
            foreach (
                ['ACCEPTED' => "OK:{$channel->getId()}\n", 'QUEUED' => "QUEUED:{$channel->getId()},1793577600\n",
                'WAITING_FOR_RESULT' => "WAITING_FOR_RESULT:{$channel->getId()},1793577600\n"] as $status => $reply
            ) {
                SuplaServerMock::mockResponse('MUTE-ALARM-SOUND', $reply);
                $client->apiRequest('PATCH', "/api/channels/{$channel->getId()}/settings", ['action' => 'muteAlarm'], [], [], [], $version);
                $this->assertStatusCode(200, $client->getResponse());
                $body = $client->getResponseBody();
                if ($version === '3') {
                    $this->assertSame(['status' => $status, 'id' => $channel->getId(),
                        'queuedAt' => $status === 'ACCEPTED' ? null : 1793577600], $body['actionResult']);
                } else {
                    $this->assertArrayNotHasKey('actionResult', $body);
                }
            }
        }
    }

    public function testFetchingActionTriggers() {
        $client = $this->createAuthenticatedClient($this->user);
        $anotherDevice = $this->createDeviceSonoff($this->getEntityManager()->find(Location::class, $this->location->getId()));
        $client->apiRequestV24('GET', '/api/channels/' . $anotherDevice->getChannels()[0]->getId() . '?include=actionTriggers');
        $this->assertStatusCode(200, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('actionTriggersIds', $content);
        $this->assertEquals([$anotherDevice->getChannels()[2]->getId()], $content['actionTriggersIds']);
    }

    public function testDoesNotFetchOtherParam1AsActionTriggers() {
        $device = $this->createDevice($this->location, [
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH],
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH],
        ]);
        $firstChannel = $device->getChannels()[0];
        $secondChannel = $device->getChannels()[1];
        $firstChannel->setParam1($secondChannel->getId()); // pretending param1 as AT
        $this->getEntityManager()->persist($firstChannel);
        $this->getEntityManager()->flush();
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('GET', '/api/channels/' . $secondChannel->getId() . '?include=actionTriggers');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('relationsCount', $content);
        $this->assertEquals(0, $content['relationsCount']['actionTriggers']);
        $this->assertEmpty($content['actionTriggersIds']);
    }

    public function testChangingChannelFunctionClearsRelatedMeasurementChannel() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::RELAY, ChannelFunction::LIGHTSWITCH],
            [ChannelType::IMPULSECOUNTER, ChannelFunction::IC_WATERMETER],
        ]);
        $relay = $anotherDevice->getChannels()[0];
        $measurement = $anotherDevice->getChannels()[1];
        $client = $this->createAuthenticatedClient();
        // set measurement channel
        $client->apiRequestV24('PUT', '/api/channels/' . $relay->getId() . '?safe=1', [
            'config' => ['relatedMeterChannelId' => $measurement->getId()],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $relay = $this->freshEntity($relay);
        $measurement = $this->freshEntity($measurement);
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $this->assertEquals($relay->getId(), $channelParamConfigTranslator->getConfig($measurement)['relatedRelayChannelId']);
        $this->assertEquals($measurement->getId(), $channelParamConfigTranslator->getConfig($relay)['relatedMeterChannelId']);
        // change relay function
        $client->apiRequestV24('PUT', '/api/channels/' . $relay->getId(), [
            'functionId' => ChannelFunction::CONTROLLINGTHEGATE,
            'config' => ['relatedMeterChannelId' => $measurement->getId()], // old config should not influence the result
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $relay = $this->freshEntity($relay);
        $measurement = $this->freshEntity($measurement);
        $this->assertEquals(500, $relay->getParam1()); // default gate opening time
        $this->assertEquals(0, $measurement->getParam4());
    }

    public function testExecutingActionOnOfflineChannel() {
        SuplaServerMock::mockResponse('ACTION-TURN-ON:1,1,1', "FAILURE\n");
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequest('PATCH', '/api/channels/1', ['action' => ChannelFunctionAction::TURN_ON]);
        $response = $client->getResponse();
        $this->assertStatusCode('400', $response);
        $body = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('details', $body);
        $details = $body['details'];
        $this->assertEquals('suplaServerError', $details['error']);
    }

    public function testGettingChannelScenesCount() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEGATEWAYLOCK],
        ]);
        $gateChannel = $anotherDevice->getChannels()[0];
        $scene = new Scene($anotherDevice->getLocation());
        $scene->setOpeartions([
            new SceneOperation($gateChannel, ChannelFunctionAction::OPEN_CLOSE()),
            new SceneOperation($gateChannel, ChannelFunctionAction::OPEN_CLOSE(), [], 100),
        ]);
        $this->persist($scene);
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV24('GET', '/api/channels/' . $gateChannel->getId());
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('relationsCount', $content);
        $this->assertArrayHasKey('scenes', $content['relationsCount']);
        $this->assertArrayHasKey('sceneOperations', $content['relationsCount']);
        $this->assertEquals(1, $content['relationsCount']['scenes']);
        $this->assertEquals(2, $content['relationsCount']['sceneOperations']);
    }

    public function testSettingNotificationForActionTrigger() {
        $anotherDevice = $this->createDeviceSonoff($this->getEntityManager()->find(Location::class, $this->location->getId()));
        $trigger = $anotherDevice->getChannels()[2];
        $actions = ['TURN_ON' => [
            'subjectType' => ActionableSubjectType::NOTIFICATION,
            'action' => ['id' => ChannelFunctionAction::SEND, 'param' => ['body' => 'ABC', 'accessIds' => [1]]]]];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $trigger->getId(), ['config' => ['actions' => $actions]]);
        $this->assertStatusCode(200, $client->getResponse());
        $trigger = $this->getEntityManager()->find(IODeviceChannel::class, $trigger->getId());
        $this->assertArrayHasKey('actions', $trigger->getUserConfig());
        $this->assertCount(1, $trigger->getUserConfig()['actions']);
        $notificationId = $trigger->getUserConfigValue('actions')['TURN_ON']['subjectId'];
        $notification = $this->getEntityManager()->find(PushNotification::class, $notificationId);
        $this->assertNotNull($notification);
        $this->assertEquals('ABC', $notification->getBody());
        $this->assertEquals($trigger->getId(), $notification->getChannel()->getId());
        return $trigger->getId();
    }

    /** @depends testSettingNotificationForActionTrigger */
    public function testChangingNotificationForActionTrigger(int $triggerId) {
        $trigger = $this->getEntityManager()->find(IODeviceChannel::class, $triggerId);
        $previousNotificationId = $trigger->getUserConfigValue('actions')['TURN_ON']['subjectId'];
        $actions = ['TURN_ON' => [
            'subjectType' => ActionableSubjectType::NOTIFICATION,
            'action' => ['id' => ChannelFunctionAction::SEND, 'param' => ['body' => 'DEF', 'accessIds' => [1]]]]];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $trigger->getId(), ['config' => ['actions' => $actions]]);
        $this->assertStatusCode(200, $client->getResponse());
        $trigger = $this->getEntityManager()->find(IODeviceChannel::class, $trigger->getId());
        $this->assertArrayHasKey('actions', $trigger->getUserConfig());
        $this->assertCount(1, $trigger->getUserConfig()['actions']);
        $notificationId = $trigger->getUserConfigValue('actions')['TURN_ON']['subjectId'];
        $this->assertNotEquals($notificationId, $previousNotificationId);
        $notification = $this->getEntityManager()->find(PushNotification::class, $notificationId);
        $this->assertNotNull($notification);
        $this->assertEquals('DEF', $notification->getBody());
        $this->assertNull($this->getEntityManager()->find(PushNotification::class, $previousNotificationId));
    }

    public function testChangingChannelFunctionClearsOwnReactions() {
        $thermometer = $this->device->getChannels()[6];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('POST', "/api/channels/{$thermometer->getId()}/reactions", [
            'subjectType' => ActionableSubjectType::NOTIFICATION,
            'actionId' => ChannelFunctionAction::SEND,
            'actionParam' => ['body' => 'sdf', 'accessIds' => [1]],
            'trigger' => ['on_change_to' => ['lt' => 20, 'name' => 'temperature', 'resume' => ['ge' => 20]]],
        ]);
        $client->apiRequestV24('PUT', '/api/channels/' . $thermometer->getId() . '?safe=1', ['functionId' => ChannelFunction::NONE]);
        $this->assertStatusCode(409, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('ownReactions', $content['dependencies']);
        $this->assertCount(1, $content['dependencies']['ownReactions']);
        $client->apiRequestV24('PUT', '/api/channels/' . $thermometer->getId(), ['functionId' => ChannelFunction::NONE]);
        $this->assertStatusCode(200, $client->getResponse());
        $client->apiRequestV24('GET', "/api/channels/{$thermometer->getId()}/reactions");
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertEmpty($content);
    }

    public function testChangingChannelFunctionClearsRelatedReactions() {
        $thermometer = $this->device->getChannels()[6];
        $relay = $this->device->getChannels()[1];
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $thermometer->getId() . '?safe=1', ['functionId' => ChannelFunction::THERMOMETER]);
        $this->assertStatusCode(200, $client->getResponse());
        $client->apiRequestV24('POST', "/api/channels/{$thermometer->getId()}/reactions", [
            'subjectId' => $relay->getId(),
            'subjectType' => ActionableSubjectType::CHANNEL,
            'actionId' => ChannelFunctionAction::OPEN,
            'trigger' => ['on_change_to' => ['lt' => 20, 'name' => 'temperature', 'resume' => ['ge' => 20]]],
        ]);
        $this->assertStatusCode(201, $client->getResponse());
        $client->apiRequestV24('PUT', '/api/channels/' . $relay->getId() . '?safe=1', ['functionId' => ChannelFunction::POWERSWITCH]);
        $this->assertStatusCode(409, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('reactions', $content['dependencies']);
        $this->assertCount(1, $content['dependencies']['reactions']);
        $client->apiRequestV24('PUT', '/api/channels/' . $relay->getId(), ['functionId' => ChannelFunction::POWERSWITCH]);
        $this->assertStatusCode(200, $client->getResponse());
        $client->apiRequestV24('GET', "/api/channels/{$thermometer->getId()}/reactions");
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertEmpty($content);
    }

    public function testGettingChannelManagedNotificationsCount() {
        $device = $this->createDeviceSonoff($this->getEntityManager()->find(Location::class, $this->location->getId()));
        (new NotificationsFixture())->createDeviceNotification($this->getEntityManager(), $device);
        (new NotificationsFixture())->createChannelNotification($this->getEntityManager(), $device->getChannels()[0]);
        $notManaged = (new NotificationsFixture())->createChannelNotification($this->getEntityManager(), $device->getChannels()[0]);
        EntityUtils::setField($notManaged, 'managedByDevice', false);
        $this->getEntityManager()->persist($notManaged);
        $this->getEntityManager()->flush();
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('GET', '/api/channels/' . $device->getChannels()[0]->getId());
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('managedNotifications', $content['relationsCount']);
        $this->assertEquals(1, $content['relationsCount']['managedNotifications']);
    }

    public function testUpdatingConfigWithComparison() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::THERMOMETER, ChannelFunction::THERMOMETER],
        ]);
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $channel = $anotherDevice->getChannels()[0];
        $channelParamConfigTranslator->setConfig($channel, ['temperatureAdjustment' => 10]);
        $this->getEntityManager()->persist($channel);
        $this->getEntityManager()->flush();
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $channel->getId(), [
            'config' => ['temperatureAdjustment' => 9],
            'configBefore' => ['temperatureAdjustment' => 10],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $channel = $this->freshEntity($channel);
        $config = $channelParamConfigTranslator->getConfig($channel);
        $this->assertEquals(9, $config['temperatureAdjustment']);
        return $channel->getId();
    }

    /** @depends testUpdatingConfigWithComparison */
    public function testCantUpdateWithoutConfigBefore(int $channelId) {
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $channelId . '?safe=true', [
            'config' => ['temperatureAdjustment' => 9],
        ]);
        $this->assertStatusCode(400, $client->getResponse());
    }

    /** @depends testUpdatingConfigWithComparison */
    public function testCanUpdateCaptionWithoutConfigBefore(int $channelId) {
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $channelId, [
            'caption' => 'Unicorn channel',
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $channel = $this->getEntityManager()->find(IODeviceChannel::class, $channelId);
        $this->assertEquals('Unicorn channel', $channel->getCaption());
    }

    /** @depends testUpdatingConfigWithComparison */
    public function testUpdatingConfigWithConflictingConfigBefore(int $channelId) {
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $channelId, [
            'config' => ['temperatureAdjustment' => 13],
            'configBefore' => ['temperatureAdjustment' => 12],
        ]);
        $this->assertStatusCode(409, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('details', $content);
        $this->assertEquals(9, $content['details']['config']['temperatureAdjustment']);
        $this->assertEquals('temperatureAdjustment', $content['details']['conflictingField']);
    }

    /** @depends testUpdatingConfigWithComparison */
    public function testUpdatingConfigWhenBeforeDifferentButCurrentTheSame(int $channelId) {
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $channelId, [
            'config' => ['temperatureAdjustment' => 9],
            'configBefore' => ['temperatureAdjustment' => 12],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
    }

    public function testMergingExternalModifications() {
        $anotherDevice = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEGATE],
        ]);
        $gateChannel = $anotherDevice->getChannels()[0];
        $initialConfig = [
            'relayTimeMs' => 1567,
            'numberOfAttemptsToOpen' => 5,
            'numberOfAttemptsToClose' => 5,
        ];
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $gateChannel = $this->freshEntity($gateChannel);
        $channelParamConfigTranslator->setConfig($gateChannel, $initialConfig);
        $this->getEntityManager()->persist($gateChannel);
        $this->getEntityManager()->flush();
        $this->assertEquals($initialConfig, array_intersect_key($channelParamConfigTranslator->getConfig($gateChannel), $initialConfig));
        // external modification
        $channelParamConfigTranslator->setConfig($gateChannel, ['numberOfAttemptsToOpen' => 3]);
        $this->getEntityManager()->persist($gateChannel);
        $this->getEntityManager()->flush();
        // API modification
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $gateChannel->getId(), [
            'config' => array_replace($initialConfig, ['relayTimeMs' => 999]),
            'configBefore' => $initialConfig,
            'caption' => 'Updated together with configuration',
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $gateChannel = $this->freshEntity($gateChannel);
        $this->assertSame('Updated together with configuration', $gateChannel->getCaption());
        $this->assertEquals(
            [
                'relayTimeMs' => 999,
                'numberOfAttemptsToOpen' => 3,
                'numberOfAttemptsToClose' => 5,
            ],
            array_intersect_key($channelParamConfigTranslator->getConfig($gateChannel), $initialConfig)
        );
    }

    public function testConfigComparisonRefreshesChannelLoadedBeforeTransaction() {
        $device = $this->createDevice($this->getEntityManager()->find(Location::class, $this->location->getId()), [
            [ChannelType::THERMOMETER, ChannelFunction::THERMOMETER],
        ]);
        $channel = $device->getChannels()[0];
        $channel->setUserConfigValue('temperatureAdjustment', 1000);
        $this->flush();
        $channelId = $channel->getId();
        $client = $this->createAuthenticatedClient();
        $client->disableReboot();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        $called = false;
        $listener = function (\Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent $event) use ($channelId, &$called) {
            foreach ($event->getArguments() as $argument) {
                if ($argument instanceof IODeviceChannel && $argument->getId() === $channelId) {
                    $this->assertSame(1000, $argument->getUserConfigValue('temperatureAdjustment'));
                    $this->getEntityManager()->getConnection()->executeStatement(
                        'UPDATE supla_dev_channel SET user_config = ? WHERE id = ?',
                        ['{"temperatureAdjustment":1200}', $channelId]
                    );
                    $called = true;
                }
            }
        };
        $dispatcher->addListener(\Symfony\Component\HttpKernel\KernelEvents::CONTROLLER_ARGUMENTS, $listener);
        try {
            $client->apiRequestV3('PUT', '/api/channels/' . $channelId, [
                'config' => ['temperatureAdjustment' => 13],
                'configBefore' => ['temperatureAdjustment' => 10],
            ]);
        } finally {
            $dispatcher->removeListener(\Symfony\Component\HttpKernel\KernelEvents::CONTROLLER_ARGUMENTS, $listener);
        }
        $this->assertTrue($called);
        $this->assertStatusCode(409, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertEquals(12, $content['details']['config']['temperatureAdjustment']);
    }

    public function testCannotChangeLocationOfPairedChannelWithoutConfirmation() {
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $deviceLocation = $this->createLocation($this->user);
        $device1 = $this->createDevice($deviceLocation, [
            [ChannelType::SENSORNO, ChannelFunction::OPENINGSENSOR_GATE],
        ]);
        $device2 = $this->createDevice($deviceLocation, [
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEGATE],
        ]);
        $sensorChannel = $device1->getChannels()[0];
        $gateChannel = $device2->getChannels()[0];
        $channelParamConfigTranslator->setConfig($gateChannel, ['openingSensorChannelId' => $sensorChannel->getId()]);
        $this->flush();
        $location = $this->createLocation($this->user);
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $gateChannel->getId() . '?safe=true', [
            'locationId' => $location->getId(),
        ]);
        $this->assertStatusCode(409, $client->getResponse());
        return [$gateChannel->getId(), $sensorChannel->getId(), $location->getId()];
    }

    /** @depends testCannotChangeLocationOfPairedChannelWithoutConfirmation */
    public function testChangingLocationOfDependentChannelsWhenConfirmed($ids) {
        [$gateId, $sensorId, $locationId] = $ids;
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $gateId, [
            'locationId' => $locationId,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $gate = $this->freshEntityById(IODeviceChannel::class, $gateId);
        $sensor = $this->freshEntityById(IODeviceChannel::class, $sensorId);
        $this->assertEquals($locationId, $gate->getLocation()->getId());
        $this->assertEquals($locationId, $sensor->getLocation()->getId());
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,2900,20,%d',
            $gate->getIoDevice()->getId(),
            $gate->getId(),
            ChannelConfigChangeScope::LOCATION
        ));
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,1000,60,%d',
            $sensor->getIoDevice()->getId(),
            $sensor->getId(),
            ChannelConfigChangeScope::LOCATION
        ));
        return $ids;
    }

    /** @depends testChangingLocationOfDependentChannelsWhenConfirmed */
    public function testChangingLocationToInheritedWithDependencies($ids) {
        [$gateId, $sensorId, $locationId] = $ids;
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $gateId, [
            'inheritedLocation' => true,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $gate = $this->freshEntityById(IODeviceChannel::class, $gateId);
        $sensor = $this->freshEntityById(IODeviceChannel::class, $sensorId);
        $this->assertNotEquals($locationId, $gate->getLocation()->getId());
        $this->assertEquals($gate->getIoDevice()->getLocation()->getId(), $gate->getLocation()->getId());
        $this->assertEquals($gate->getLocation()->getId(), $sensor->getLocation()->getId());
        $this->assertTrue($gate->hasInheritedLocation());
        $this->assertFalse($sensor->hasInheritedLocation());
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,2900,20,%d',
            $gate->getIoDevice()->getId(),
            $gate->getId(),
            ChannelConfigChangeScope::LOCATION
        ));
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,1000,60,%d',
            $sensor->getIoDevice()->getId(),
            $sensor->getId(),
            ChannelConfigChangeScope::LOCATION
        ));
    }

    public function testCannotChangeHiddenOfPairedChannelWithoutConfirmation() {
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $deviceLocation = $this->createLocation($this->user);
        $device1 = $this->createDevice($deviceLocation, [
            [ChannelType::SENSORNO, ChannelFunction::OPENINGSENSOR_GATE],
        ]);
        $device2 = $this->createDevice($deviceLocation, [
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEGATE],
        ]);
        $sensorChannel = $device1->getChannels()[0];
        $gateChannel = $device2->getChannels()[0];
        $channelParamConfigTranslator->setConfig($gateChannel, ['openingSensorChannelId' => $sensorChannel->getId()]);
        $this->flush();
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $gateChannel->getId() . '?safe=true', ['hidden' => true]);
        $this->assertStatusCode(409, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertEquals('hidden', $content['conflictOn']);
        $this->assertCount(1, $content['dependencies']['channels']);
        $this->assertEquals($sensorChannel->getId(), $content['dependencies']['channels'][0]['id']);
        return [$gateChannel->getId(), $sensorChannel->getId()];
    }

    /** @depends testCannotChangeHiddenOfPairedChannelWithoutConfirmation */
    public function testChangingHiddenOfDependentChannelsWhenConfirmed($ids) {
        [$gateId, $sensorId] = $ids;
        $sensor = $this->freshEntityById(IODeviceChannel::class, $sensorId);
        $this->assertFalse($sensor->getHidden());
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $gateId, ['hidden' => true]);
        $this->assertStatusCode(200, $client->getResponse());
        $gate = $this->freshEntityById(IODeviceChannel::class, $gateId);
        $sensor = $this->freshEntityById(IODeviceChannel::class, $sensorId);
        $this->assertTrue($gate->getHidden());
        $this->assertTrue($sensor->getHidden());
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,2900,20,%d',
            $gate->getIoDevice()->getId(),
            $gate->getId(),
            ChannelConfigChangeScope::VISIBILITY
        ));
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:1,%d,%d,1000,60,%d',
            $sensor->getIoDevice()->getId(),
            $sensor->getId(),
            ChannelConfigChangeScope::VISIBILITY
        ));
    }

    public function testActionTriggerAndRelatedChannelVisibilityAreIndependent() {
        $device = $this->createDeviceSonoff($this->location);
        $parentId = $device->getChannels()[0]->getId();
        $atId = $device->getChannels()[2]->getId();
        $client = $this->createAuthenticatedClient();

        $client->apiRequestV3('PUT', "/api/channels/$atId?safe=true", ['hidden' => true]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertTrue($this->freshEntityById(IODeviceChannel::class, $atId)->getHidden());
        $this->assertFalse($this->freshEntityById(IODeviceChannel::class, $parentId)->getHidden());

        $client->apiRequestV3('PUT', "/api/channels/$parentId?safe=true", ['hidden' => true]);
        $this->assertStatusCode(200, $client->getResponse());
        $client->apiRequestV3('PUT', "/api/channels/$atId?safe=true", ['hidden' => false]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertFalse($this->freshEntityById(IODeviceChannel::class, $atId)->getHidden());
        $this->assertTrue($this->freshEntityById(IODeviceChannel::class, $parentId)->getHidden());

        $client->apiRequestV3('PUT', "/api/channels/$atId?safe=true", ['hidden' => true]);
        $this->assertStatusCode(200, $client->getResponse());
        $client->apiRequestV3('PUT', "/api/channels/$parentId?safe=true", ['hidden' => false]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertTrue($this->freshEntityById(IODeviceChannel::class, $atId)->getHidden());
    }

    public function testCannotLinkHiddenAndNotHiddenChannel() {
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $deviceLocation = $this->createLocation($this->user);
        $device1 = $this->createDevice($deviceLocation, [
            [ChannelType::SENSORNO, ChannelFunction::OPENINGSENSOR_GATE],
        ]);
        $device2 = $this->createDevice($deviceLocation, [
            [ChannelType::RELAY, ChannelFunction::CONTROLLINGTHEGATE],
        ]);
        $sensorChannel = $device1->getChannels()[0];
        $gateChannel = $device2->getChannels()[0];
        $sensorChannel->setHidden(true);
        $this->persist($sensorChannel);
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $gateChannel->getId(), [
            'config' => ['openingSensorChannelId' => $sensorChannel->getId()],
            'configBefore' => $channelParamConfigTranslator->getConfig($gateChannel),
        ]);
        $this->assertStatusCode(400, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertStringContainsString('must have the same visibilit', $content['message']);
    }

    public function testHidingChannelsOfLockedDevices() {
        $lockedDevice = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceLocked($this->location);
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('GET', '/api/channels?deviceIds=' . $lockedDevice->getId());
        $this->assertStatusCode(200, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertCount(2, $content);
        $this->assertTrue($content[0]['config']['hideInChannelsList']);
        $this->assertTrue($content[1]['config']['hideInChannelsList']);
    }

    public function testChangingChannelFunctionDoesNotWarnAboutOwnAts() {
        $location = $this->createLocation($this->user);
        $sonoff = $this->createDeviceSonoff($this->location);
        $channel = $sonoff->getChannels()[0];
        $at = $sonoff->getChannels()[2];
        $this->assertTrue($at->hasInheritedLocation());
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PUT', '/api/channels/' . $channel->getId() . '?safe=1', ['locationId' => $location->getId()]);
        $this->assertStatusCode(200, $client->getResponse());
        $at = $this->freshEntity($at);
        $this->assertFalse($at->hasInheritedLocation());
        $this->assertEquals($location->getId(), $at->getLocation()->getId());
    }

    public function testTranslatesPossibleActionCaptionForProjectorScreen() {
        $client = $this->createAuthenticatedClient($this->user);
        $rollerShutter = $this->device->getChannels()[3];
        $projectorScreen = $this->device->getChannels()[10];
        $client->apiRequestV3('GET', '/api/channels/' . $rollerShutter->getId());
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $rollerShutterContent = json_decode($response->getContent(), true);
        $this->assertEquals(ChannelFunction::CONTROLLINGTHEROLLERSHUTTER, $rollerShutterContent['functionId']);
        $client->apiRequestV3('GET', '/api/channels/' . $projectorScreen->getId());
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $projectorScreenContent = json_decode($response->getContent(), true);
        $this->assertEquals(ChannelFunction::PROJECTOR_SCREEN, $projectorScreenContent['functionId']);
        $this->assertArrayHasKey('possibleActions', $rollerShutterContent);
        $this->assertArrayHasKey('possibleActions', $projectorScreenContent);
        $this->assertEquals('Reveal', $rollerShutterContent['possibleActions'][0]['caption']);
        $this->assertEquals('Collapse', $projectorScreenContent['possibleActions'][0]['caption']);
    }

    public function testDeletingChannelWhenNotAllowed() {
        $sonoff = $this->createDeviceSonoff($this->location);
        $thermometer = $sonoff->getChannels()[1];
        $client = $this->createAuthenticatedClient();
        $client->request('DELETE', "/api/channels/{$thermometer->getId()}");
        $this->assertStatusCode(403, $client->getResponse());
        $sonoff = $this->freshEntity($sonoff);
        $this->assertCount(3, $sonoff->getChannels());
    }

    public function testDeletingChannel() {
        $sonoff = $this->createDeviceSonoff($this->location);
        EntityUtils::setField($sonoff, 'flags', IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION);
        $sonoff = $this->persist($sonoff);
        $thermometer = $sonoff->getChannels()[1];
        $this->assertTrue($thermometer->isDeletable());
        $client = $this->createAuthenticatedClient();
        $this->getEntityManager()->clear();
        $client->request('DELETE', "/api/channels/{$thermometer->getId()}");
        $this->assertStatusCode(204, $client->getResponse());
        $this->getEntityManager()->clear();
        $sonoff = $this->freshEntity($sonoff);
        $this->assertCount(2, $sonoff->getChannels());
        $this->assertFalse(EntityUtils::getField($sonoff, 'channelAdditionBlocked'));
        $this->assertSuplaCommandExecuted(sprintf('USER-ON-CHANNEL-DELETED:1,%s,%s', $sonoff->getId(), $thermometer->getId()));
    }

    public function testDeletingChannelAndBlockingAddition() {
        $sonoff = $this->createDeviceSonoff($this->location);
        EntityUtils::setField(
            $sonoff,
            'flags',
            IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION | IoDeviceFlags::BLOCK_ADDING_CHANNELS_AFTER_DELETION
        );
        $sonoff = $this->persist($sonoff);
        $this->assertTrue(IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION()->isOn($sonoff->getFlagsInt()));
        $thermometer = $sonoff->getChannels()[1];
        $client = $this->createAuthenticatedClient();
        $this->getEntityManager()->clear();
        $client->request('DELETE', "/api/channels/{$thermometer->getId()}");
        $this->assertStatusCode(204, $client->getResponse());
        $this->getEntityManager()->clear();
        $sonoff = $this->freshEntity($sonoff);
        $this->assertCount(2, $sonoff->getChannels());
        $this->assertTrue(EntityUtils::getField($sonoff, 'channelAdditionBlocked'));
    }

    public function testDeletingChannelWithConflict() {
        $sonoff = $this->createDeviceSonoff($this->location);
        $thermometer = $sonoff->getChannels()[1];
        EntityUtils::setField($thermometer, 'conflictDetails', '{"blah": 2}');
        $this->persist($thermometer);
        $client = $this->createAuthenticatedClient();
        $this->getEntityManager()->clear();
        $client->request('DELETE', "/api/channels/{$thermometer->getId()}");
        $this->assertStatusCode(204, $client->getResponse());
        $sonoff = $this->freshEntity($sonoff);
        $this->assertCount(2, $sonoff->getChannels());
    }

    public function testDeletingChannelFromSubdevicesOnly() {
        $sonoff = $this->createDeviceSonoff($this->location);
        $switch = $sonoff->getChannels()[0];
        EntityUtils::setField($switch, 'flags', ChannelFlags::ALWAYS_ALLOW_CHANNEL_DELETION);
        $switch = $this->persist($switch);
        $thermometer = $sonoff->getChannels()[1];
        $this->assertTrue($switch->isDeletable());
        $this->assertFalse($thermometer->isDeletable());
    }

    public function testDeletingChannelWithAskingAboutDependencies() {
        $sonoff = $this->createDeviceSonoff($this->location);
        EntityUtils::setField($sonoff, 'flags', IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION);
        $sonoff = $this->persist($sonoff);
        $psChannel = $sonoff->getChannels()[0];
        $cg = new IODeviceChannelGroup($this->user, $this->location, [$psChannel]);
        $this->getEntityManager()->persist($cg);
        $this->getEntityManager()->flush();
        $client = $this->createAuthenticatedClient();
        $client->request('DELETE', "/api/channels/{$psChannel->getId()}?safe=yes");
        $this->assertStatusCode(409, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('conflictOn', $content);
        $this->assertArrayHasKey('dependencies', $content);
        $this->assertArrayHasKey('sceneOperations', $content['dependencies']);
        $this->assertArrayHasKey('channelGroups', $content['dependencies']);
        $this->assertArrayHasKey('directLinks', $content['dependencies']);
        $this->assertArrayHasKey('schedules', $content['dependencies']);
        $this->assertArrayHasKey('reactions', $content['dependencies']);
        $this->assertCount(1, $content['dependencies']['channelGroups']);
        $this->assertEmpty($content['dependencies']['directLinks']);
        $this->assertEquals($cg->getId(), $content['dependencies']['channelGroups'][0]['id']);
    }

    public function testDeletingChannelWithoutAskingAboutDependenciesAndWithAtTrigger() {
        $sonoff = $this->createDeviceSonoff($this->location);
        EntityUtils::setField($sonoff, 'flags', IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION);
        $sonoff = $this->persist($sonoff);
        $psChannel = $sonoff->getChannels()[0];
        $cg = new IODeviceChannelGroup($this->user, $this->location, [$psChannel]);
        $this->getEntityManager()->persist($cg);
        $this->getEntityManager()->flush();
        $client = $this->createAuthenticatedClient();
        $client->request('DELETE', "/api/channels/{$psChannel->getId()}");
        $this->assertStatusCode(204, $client->getResponse());
        $this->assertNull($this->getEntityManager()->find(IODeviceChannelGroup::class, $cg->getId()));
        $sonoff = $this->freshEntity($sonoff);
        $this->assertCount(1, $sonoff->getChannels());
    }

    public function testDeletingChannelWithSubDeviceIdsWithConfirmation() {
        $sonoff = $this->createDeviceSonoff($this->location);
        EntityUtils::setField($sonoff, 'flags', IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION);
        $sonoff = $this->persist($sonoff);
        $psChannel = $sonoff->getChannels()[0];
        $thermometer = $sonoff->getChannels()[1];
        EntityUtils::setField($psChannel, 'subDeviceId', 1);
        EntityUtils::setField($thermometer, 'subDeviceId', 1);
        $this->persist($psChannel);
        $this->persist($thermometer);
        $client = $this->createAuthenticatedClient();
        $client->request('DELETE', "/api/channels/{$psChannel->getId()}?safe=yes");
        $this->assertStatusCode(409, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('conflictOn', $content);
        $this->assertArrayHasKey('channelsToRemove', $content);
        $this->assertCount(2, $content['channelsToRemove']);
    }

    public function testDeletingChannelWithSubDeviceIds() {
        $sonoff = $this->createDeviceSonoff($this->location);
        EntityUtils::setField($sonoff, 'flags', IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION);
        $sonoff = $this->persist($sonoff);
        $psChannel = $sonoff->getChannels()[0];
        $thermometer = $sonoff->getChannels()[1];
        EntityUtils::setField($psChannel, 'subDeviceId', 1);
        EntityUtils::setField($thermometer, 'subDeviceId', 1);
        $this->persist($psChannel);
        $this->persist($thermometer);
        $client = $this->createAuthenticatedClient();
        $client->request('DELETE', "/api/channels/{$psChannel->getId()}");
        $this->assertStatusCode(204, $client->getResponse());
        $sonoff = $this->freshEntity($sonoff);
        $this->assertCount(0, $sonoff->getChannels());
    }

    public function testDeletingFloodSensorRemovesItFromValveConfirm() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $valve = $device->getChannels()[11];
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $channelParamConfigTranslator->setConfig($valve, ['floodSensorChannelIds' => [
            $device->getChannels()[12]->getId(),
            $device->getChannels()[20]->getId(),
            $device->getChannels()[21]->getId(),
        ]]);
        $this->flush();
        $sensorFromSubDevice = $device->getChannels()[20];
        $client = $this->createAuthenticatedClient();
        $client->request('DELETE', "/api/channels/{$sensorFromSubDevice->getId()}?safe=yes");
        $this->assertStatusCode(409, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('conflictOn', $content);
        $this->assertArrayHasKey('channelsToRemove', $content);
        $this->assertCount(2, $content['channelsToRemove']);
        $this->assertCount(1, $content['dependencies']['channels']);
        $this->assertEquals($valve->getId(), $content['dependencies']['channels'][0]['id']);
        return $device->getId();
    }

    /** @depends testDeletingFloodSensorRemovesItFromValveConfirm */
    public function testDeletingFloodSensorRemovesItFromValve(int $deviceId) {
        $device = $this->freshEntityById(IODevice::class, $deviceId);
        $valve = $device->getChannels()[11];
        $sensorFromSubDevice = $device->getChannels()[20];
        $client = $this->createAuthenticatedClient();
        $client->request('DELETE', "/api/channels/{$sensorFromSubDevice->getId()}");
        $this->assertStatusCode(204, $client->getResponse());
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $valve = $this->freshEntity($valve);
        $config = $channelParamConfigTranslator->getConfig($valve);
        $this->assertSame([
            $device->getChannels()[12]->getId(),
            null,
            null,
        ], $config['floodSensorChannelIds']);
        $this->assertSame($config['floodSensorChannelIds'], $valve->getUserConfigValue('floodSensorChannelIds'));
    }

    public function testValveCleanupRespectsProtectedReferenceFields() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $valve = $device->getChannels()[11];
        $references = [
            $device->getChannels()[12]->getId(),
            $device->getChannels()[20]->getId(),
            $device->getChannels()[21]->getId(),
        ];
        $translator = self::getContainer()->get(SubjectConfigTranslator::class);
        $translator->setConfig($valve, ['floodSensorChannelIds' => $references]);
        $properties = [
            'hiddenConfigFields' => ['floodSensorChannelIds'],
            'readOnlyConfigFields' => ['floodSensorChannelIds'],
            'otherMetadata' => ['keep' => true],
        ];
        EntityUtils::setField($valve, 'properties', json_encode($properties));
        $this->flush();

        $dependencies = self::getContainer()->get(\App\Model\Dependencies\ChannelDependencies::class);
        try {
            $dependencies->clearDependencies($device->getChannels()[20], true);
            self::fail('Cleanup must respect protected reference fields.');
        } catch (\Assert\InvalidArgumentException $exception) {
            $this->assertStringContainsString('You cannot change the following config keys: floodSensorChannelIds', $exception->getMessage());
        }

        $this->assertSame($references, $valve->getUserConfigValue('floodSensorChannelIds'));
        $this->assertSame($properties, $valve->getProperties());
    }

    public function testValveApiAllowsRemovingButNotReAddingLegacyNonFloodReferences() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $valve = $device->getChannels()[11];
        $legacyId = $device->getChannels()[4]->getId();
        $floodId = $device->getChannels()[12]->getId();
        $valve->setUserConfigValue('floodSensorChannelIds', [$legacyId, null, $floodId]);
        $this->flush();

        $client = $this->createAuthenticatedClient();
        $url = '/api/channels/' . $valve->getId();
        $client->apiRequestV3('PUT', $url, ['config' => ['floodSensorChannelIds' => [$floodId]]]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertSame([$floodId], $this->freshEntity($valve)->getUserConfigValue('floodSensorChannelIds'));

        $client->apiRequestV3('PUT', $url, ['config' => ['floodSensorChannelIds' => [$floodId, $legacyId]]]);
        $this->assertStatusCode(400, $client->getResponse());
        $this->assertSame([$floodId], $this->freshEntity($valve)->getUserConfigValue('floodSensorChannelIds'));
    }

    public function testChangingValveReferencesUsesRuntimeUpdateWhenSupported() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $valve = $device->getChannels()[11];
        EntityUtils::setField($valve, 'flags', $valve->getFlags() | ChannelFlags::RUNTIME_CHANNEL_CONFIG_UPDATE);
        $this->persist($valve);
        $floodId = $device->getChannels()[12]->getId();

        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $valve->getId(), [
            'config' => ['floodSensorChannelIds' => [$floodId]],
        ]);

        $this->assertStatusCode(200, $client->getResponse());
        $this->assertSame([$floodId], $this->freshEntity($valve)->getUserConfigValue('floodSensorChannelIds'));
        $this->assertSuplaCommandNotExecuted('USER-RECONNECT:1');
    }

    public function testRemoteValveFloodSensorCreatesExactConfigurationReadAndPublishesRelationChange(): void {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $valve = $device->getChannels()[11];
        $remote = $this->createDevice($this->location, [[ChannelType::SENSORNO, ChannelFunction::FLOOD_SENSOR]]);
        EntityUtils::setField($valve, 'flags', $valve->getFlags() | ChannelFlags::RUNTIME_CHANNEL_CONFIG_UPDATE);
        EntityUtils::setField($device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($remote, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $remoteId = $remote->getChannels()[0]->getId();
        $client = $this->createAuthenticatedClient();
        SuplaServerMock::reset();

        $client->apiRequestV3('PUT', '/api/channels/' . $valve->getId(), [
            'config' => ['floodSensorChannelIds' => [$remoteId]],
        ]);

        $this->assertStatusCode(200, $client->getResponse());
        $entries = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT configuration_key, source_channel_id, source_device_id, destination_device_id, origin
             FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$valve->getId()]
        );
        $this->assertCount(1, $entries);
        $this->assertSame('floodSensor:0', $entries[0]['configuration_key']);
        $this->assertSame($remoteId, (int)$entries[0]['source_channel_id']);
        $this->assertSame($remote->getId(), (int)$entries[0]['source_device_id']);
        $this->assertSame($device->getId(), (int)$entries[0]['destination_device_id']);
        $this->assertSame(\App\Enums\SupLanAclOrigin::CONFIGURATION, (int)$entries[0]['origin']);
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:%d,%d,%d,%d,%d,%d',
            $valve->getUser()->getId(),
            $device->getId(),
            $valve->getId(),
            $valve->getType()->getId(),
            $valve->getFunction()->getId(),
            ChannelConfigChangeScope::RELATIONS | ChannelConfigChangeScope::JSON_BASIC
        ));
        $this->assertSuplaCommandNotExecuted('USER-RECONNECT:1');

        $client->apiRequestV3('PUT', '/api/channels/' . $valve->getId(), [
            'config' => ['floodSensorChannelIds' => [null, $remoteId]],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $client->apiRequestV3('PUT', '/api/channels/' . $valve->getId(), [
            'config' => ['floodSensorChannelIds' => [$remoteId]],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $movedEntry = $this->getEntityManager()->getConnection()->fetchAssociative(
            'SELECT configuration_key, source_channel_id FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$valve->getId()]
        );
        $this->assertSame('floodSensor:0', $movedEntry['configuration_key']);
        $this->assertSame($remoteId, (int)$movedEntry['source_channel_id']);
    }

    public function testAuthorizedRemoteDuplicateDoesNotAuthorizeRawDuplicateInAnotherSlot(): void {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $valve = $device->getChannels()[11];
        $remote = $this->createDevice($this->location, [[ChannelType::SENSORNO, ChannelFunction::FLOOD_SENSOR]]);
        EntityUtils::setField($valve, 'flags', $valve->getFlags() | ChannelFlags::RUNTIME_CHANNEL_CONFIG_UPDATE);
        EntityUtils::setField($device, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        EntityUtils::setField($remote, 'flags', IoDeviceFlags::SUPLAN_SUPPORTED);
        $this->flush();
        $remoteId = $remote->getChannels()[0]->getId();
        $client = $this->createAuthenticatedClient();
        $url = '/api/channels/' . $valve->getId();

        $client->apiRequestV3('PUT', $url, ['config' => ['floodSensorChannelIds' => [$remoteId]]]);
        $this->assertStatusCode(200, $client->getResponse());
        $valve = $this->freshEntity($valve);
        $valve->setUserConfigValue('floodSensorChannelIds', [
            $remoteId,
            $device->getChannels()[12]->getId(),
            $remoteId,
        ]);
        $this->flush();

        $client->apiRequestV3('PUT', $url, ['config' => ['floodSensorChannelIds' => [$remoteId, $remoteId]]]);

        $this->assertStatusCode(400, $client->getResponse());
        $entries = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT configuration_key, source_channel_id FROM supla_suplan_acl WHERE configuration_channel_id = ?',
            [$valve->getId()]
        );
        $this->assertSame(['configuration_key' => 'floodSensor:0', 'source_channel_id' => $remoteId], [
            'configuration_key' => $entries[0]['configuration_key'],
            'source_channel_id' => (int)$entries[0]['source_channel_id'],
        ]);
    }

    public function testCanChangeValveAndSensorsLocationsIndependently() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $anotherLocation = $this->createLocation($this->user);
        $valve = $device->getChannels()[11];
        $sensor = $device->getChannels()[20];
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $channelParamConfigTranslator->setConfig($valve, ['floodSensorChannelIds' => [$sensor->getId()]]);
        $this->flush();
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $valve->getId(), ['locationId' => $anotherLocation->getId()]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertEquals($anotherLocation->getId(), $this->freshEntity($valve)->getLocation()->getId());
        $this->assertEquals($this->location->getId(), $this->freshEntity($sensor)->getLocation()->getId());
        $anotherLocation2 = $this->createLocation($this->freshEntity($this->user));
        $this->flush();
        $client->apiRequestV3('PUT', '/api/channels/' . $sensor->getId(), ['locationId' => $anotherLocation2->getId()]);
        $this->assertEquals($anotherLocation->getId(), $this->freshEntity($valve)->getLocation()->getId());
        $this->assertEquals($anotherLocation2->getId(), $this->freshEntity($sensor)->getLocation()->getId());
    }

    public function testChangingTankSensorsPublishesRelationChange() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $this->flush();
        $translator = self::getContainer()->get(SubjectConfigTranslator::class);
        $client = $this->createAuthenticatedClient();
        SuplaServerMock::reset();
        $client->apiRequestV3('PUT', '/api/channels/' . $tank->getId(), [
            'config' => ['levelSensors' => [
                ['channelId' => $device->getChannels()[1]->getId(), 'fillLevel' => 10],
            ]],
            'configBefore' => $translator->getConfig($tank),
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertSuplaCommandExecuted(sprintf(
            'USER-ON-CHANNEL-CONFIG-CHANGED:%d,%d,%d,%d,%d,%d',
            $tank->getUser()->getId(),
            $device->getId(),
            $tank->getId(),
            $tank->getType()->getId(),
            $tank->getFunction()->getId(),
            ChannelConfigChangeScope::RELATIONS | ChannelConfigChangeScope::JSON_BASIC
        ));
    }

    public function testProtectedTankSensorReferencesCannotBeEdited() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $properties = $tank->getProperties();
        $properties['readOnlyConfigFields'] = ['sensors.channelId'];
        EntityUtils::setField($tank, 'properties', json_encode($properties));
        $this->flush();
        $translator = self::getContainer()->get(SubjectConfigTranslator::class);
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PUT', '/api/channels/' . $tank->getId(), [
            'config' => ['levelSensors' => [
                ['channelId' => $device->getChannels()[2]->getId(), 'fillLevel' => 10],
            ]],
            'configBefore' => $translator->getConfig($tank),
        ]);
        $this->assertStatusCode(400, $client->getResponse());
    }

    public function testTankApiPreservesSensorSlots() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $translator = self::getContainer()->get(SubjectConfigTranslator::class);
        $translator->setConfig($tank, ['levelSensors' => [
            ['channelId' => $device->getChannels()[1]->getId(), 'fillLevel' => 10, 'label' => 'lower'],
            null,
            ['channelId' => null, 'fillLevel' => 55, 'label' => 'unassigned'],
        ]]);
        $this->flush();

        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('GET', '/api/channels/' . $tank->getId());
        $this->assertStatusCode(200, $client->getResponse());
        $config = json_decode($client->getResponse()->getContent(), true)['config'];
        $this->assertSame([
            ['channelId' => $device->getChannels()[1]->getId(), 'fillLevel' => 10, 'label' => 'lower'],
            null,
            ['channelId' => null, 'fillLevel' => 55, 'label' => 'unassigned'],
        ], $config['levelSensors']);
        $this->assertSame([$device->getChannels()[1]->getId(), null, null], $config['levelSensorChannelIds']);
    }

    public function testDeletingLevelSensorRemovesItFromTankConfirm() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceSeptic($this->location);
        $tank = $device->getChannels()[0];
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $channelParamConfigTranslator->setConfig($tank, ['levelSensors' => [
            ['channelId' => $device->getChannels()[1]->getId(), 'fillLevel' => 10],
            ['channelId' => $device->getChannels()[9]->getId(), 'fillLevel' => 20],
            ['channelId' => $device->getChannels()[10]->getId(), 'fillLevel' => 30],
        ]]);
        $this->flush();
        $sensorFromSubDevice = $device->getChannels()[9];
        $client = $this->createAuthenticatedClient();
        $client->request('DELETE', "/api/channels/{$sensorFromSubDevice->getId()}?safe=yes");
        $this->assertStatusCode(409, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('conflictOn', $content);
        $this->assertArrayHasKey('channelsToRemove', $content);
        $this->assertCount(2, $content['channelsToRemove']);
        $this->assertCount(1, $content['dependencies']['channels']);
        $this->assertEquals($tank->getId(), $content['dependencies']['channels'][0]['id']);
        return $device->getId();
    }

    /** @depends testDeletingLevelSensorRemovesItFromTankConfirm */
    public function testDeletingLevelSensorRemovesItFromTank(int $deviceId) {
        $device = $this->freshEntityById(IODevice::class, $deviceId);
        $tank = $device->getChannels()[0];
        $sensorFromSubDevice = $device->getChannels()[10];
        $client = $this->createAuthenticatedClient();
        $client->request('DELETE', "/api/channels/{$sensorFromSubDevice->getId()}");
        $this->assertStatusCode(204, $client->getResponse());
        $channelParamConfigTranslator = self::getContainer()->get(SubjectConfigTranslator::class);
        $tank = $this->freshEntity($tank);
        $config = $channelParamConfigTranslator->getConfig($tank);
        $this->assertCount(3, $config['levelSensors']);
        $this->assertEquals(['channelId' => $device->getChannels()[1]->getId(), 'fillLevel' => 10], $config['levelSensors'][0]);
        $this->assertNull($config['levelSensors'][1]['channelId']);
        $this->assertNull($config['levelSensors'][2]['channelId']);
        $this->assertCount(3, $tank->getUserConfigValue('sensors'));
    }

    public function testDeletingThermometerUsedInManyChannelsDoesNotDuplicateDependencies() {
        $device = (new DevicesFixture())->setObjectManager($this->getEntityManager())->createDeviceGateway($this->device->getLocation());
        $this->flush();
        $thermometer = $device->getChannels()[9];
        $client = $this->createAuthenticatedClient();
        $client->request('DELETE', "/api/channels/{$thermometer->getId()}?safe=yes");
        $this->assertStatusCode(409, $client->getResponse());
        $content = json_decode($client->getResponse()->getContent(), true);
        $dependentChannelsIds = array_column($content['dependencies']['channels'], 'id');
        $removedChannelsIds = array_column($content['channelsToRemove'], 'id');
        $this->assertEquals(array_unique($dependentChannelsIds), $dependentChannelsIds);
        $this->assertEmpty(array_intersect($dependentChannelsIds, $removedChannelsIds));
        return $device->getId();
    }

    /** @depends testDeletingThermometerUsedInManyChannelsDoesNotDuplicateDependencies */
    public function testDeletingSubdeviceAlongWithChannels(int $deviceId) {
        /** @var IODevice $device */
        $device = $this->freshEntityById(IODevice::class, $deviceId);
        $thermometer = $device->getChannels()[9];
        $count = $device->getChannels()->count();
        $subDeviceId = $thermometer->getSubDeviceId();
        $client = $this->createAuthenticatedClient();
        $client->request('DELETE', "/api/channels/{$thermometer->getId()}");
        $this->assertStatusCode(204, $client->getResponse());
        $device = $this->freshEntity($device);
        $this->assertEquals($count - 6, $device->getChannels()->count());
        $subDevice = $this->getEntityManager()->getRepository(SubDevice::class)->findOneBy(['id' => $subDeviceId, 'device' => $device]);
        $this->assertNull($subDevice);
    }

    public function testDeletingDependentChannelsRecursively() {
        $sonoff = $this->createDeviceSonoff($this->location);
        EntityUtils::setField($sonoff, 'flags', IoDeviceFlags::ALWAYS_ALLOW_CHANNEL_DELETION);
        $sonoff = $this->persist($sonoff);
        $psChannel = $sonoff->getChannels()[0];
        $thermometer = $sonoff->getChannels()[1];
        EntityUtils::setField($psChannel, 'subDeviceId', 1);
        EntityUtils::setField($thermometer, 'subDeviceId', 1);
        $this->persist($psChannel);
        $this->persist($thermometer);
        $client = $this->createAuthenticatedClient();
        $client->request('DELETE', "/api/channels/{$thermometer->getId()}");
        $this->assertStatusCode(204, $client->getResponse());
        $sonoff = $this->freshEntity($sonoff);
        $this->assertCount(0, $sonoff->getChannels());
    }

    public function testIdentifyingSubDevice() {
        $device = $this->createDeviceSonoff($this->freshEntity($this->location));
        $channel = $device->getChannels()[0];
        EntityUtils::setField($channel, 'subDeviceId', 1);
        EntityUtils::setField($channel, 'flags', ChannelFlags::IDENTIFY_SUBDEVICE_AVAILABLE);
        $this->persist($channel);
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV3('PATCH', "/api/channels/{$channel->getId()}/subdevice", ['action' => 'identify']);
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $this->assertSame(['status' => 'ACCEPTED', 'id' => $channel->getId(), 'queuedAt' => null], $client->getResponseBody()['actionResult']);
        $this->assertSuplaCommandExecuted("IDENTIFY-SUBDEVICE:1,{$device->getId()},{$channel->getId()}");
        $client->apiRequestV24('PATCH', "/api/channels/{$channel->getId()}/subdevice", ['action' => 'identify']);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertArrayNotHasKey('actionResult', $client->getResponseBody());
    }

    public function testRestartingSubDevice() {
        $device = $this->createDeviceSonoff($this->freshEntity($this->location));
        $channel = $device->getChannels()[0];
        EntityUtils::setField($channel, 'subDeviceId', 1);
        EntityUtils::setField($channel, 'flags', ChannelFlags::RESTART_SUBDEVICE_AVAILABLE);
        $this->persist($channel);
        $client = $this->createAuthenticatedClient();
        $client->apiRequestV24('PATCH', "/api/channels/{$channel->getId()}/subdevice", ['action' => 'restart']);
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $this->assertSuplaCommandExecuted("RESTART-SUBDEVICE:1,{$device->getId()},{$channel->getId()}");
    }

    public function testGettingExtendedChannelState() {
        $device = $this->createDeviceSonoff($this->freshEntity($this->location));
        $channel = $device->getChannels()[0];
        EntityUtils::setField($channel, 'flags', ChannelFlags::HAS_EXTENDED_CHANNEL_STATE);
        $this->persist($channel);
        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('PATCH', "/api/channels/{$channel->getId()}/settings", ['action' => 'refreshState']);
        $this->assertArrayNotHasKey('actionResult', $client->getResponseBody());
        $client->apiRequestV3('GET', "/api/channels/{$channel->getId()}?include=state");
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $body = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('state', $body);
        $this->assertArrayHasKey('extendedState', $body['state']);
        $this->assertArrayHasKey('wifiRSSI', $body['state']['extendedState']);
    }

    /** @dataProvider batteryExtendedStates */
    public function testBatteryExtendedStateSerialization(array $extendedState) {
        $device = $this->createDeviceSonoff($this->freshEntity($this->location));
        $channel = $device->getChannels()[0];
        EntityUtils::setField($channel, 'flags', ChannelFlags::HAS_EXTENDED_CHANNEL_STATE);
        $this->persist($channel);
        $state = new ChannelState($channel);
        EntityUtils::setField($state, 'state', json_encode($extendedState));
        $this->persist($state);
        $channelId = $channel->getId();
        $this->getEntityManager()->clear();

        $client = $this->createAuthenticatedClient($this->user);
        $client->apiRequestV3('GET', "/api/channels/$channelId?include=state");
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertSame($extendedState, $client->getResponseBody()['state']['extendedState']);
    }

    public static function batteryExtendedStates(): array {
        return [
            'device state without percentage' => [['batteryState' => 'LOW', 'deviceBatteryState' => true]],
            'channel state' => [['batteryState' => 'OK']],
            'numeric device level' => [['batteryLevel' => 72, 'deviceBatteryLevel' => true, 'batteryPowered' => true, 'batteryHealth' => 95]],
            'level and state' => [['batteryLevel' => 72, 'batteryState' => 'LOW']],
            'unexpected state preserved' => [['batteryState' => 'UNKNOWN']],
        ];
    }
}
