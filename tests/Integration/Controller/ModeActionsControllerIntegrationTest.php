<?php
namespace App\Tests\Integration\Controller;

use App\DataFixtures\DevicesFixture;
use App\Entity\EntityUtils;
use App\Enums\ChannelFlags;
use App\Enums\ChannelFunction;
use App\Enums\ChannelFunctionAction;
use App\Enums\ChannelType;
use App\Enums\ActionableSubjectType;
use App\Enums\ScheduleMode;
use App\Supla\SuplaServerMock;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\Traits\ResponseAssertions;
use App\Tests\Integration\Traits\SuplaApiHelper;
use App\Tests\Integration\Traits\SuplaAssertions;

/** @small */
class ModeActionsControllerIntegrationTest extends IntegrationTestCase {
    use SuplaApiHelper;
    use ResponseAssertions;
    use SuplaAssertions;

    private $user;
    private $device;
    private $otherUser;

    protected function initializeDatabaseForTests() {
        $this->user = $this->createConfirmedUser();
        $this->otherUser = $this->createConfirmedUser('other@example.org');
        $location = $this->createLocation($this->user);
        $this->device = $this->createDevice($location, [
            [ChannelType::ACTION_TRIGGER, ChannelFunction::ACTION_TRIGGER, ['flags' =>
                ChannelFlags::BUTTON_MODE_SUPPORTED | ChannelFlags::BUTTON_TEMPORARY_UNLOCK_SUPPORTED | ChannelFlags::WEEKLY_SCHEDULE]],
            [ChannelType::RELAY, ChannelFunction::POWERSWITCH, ['flags' => ChannelFlags::RELAY_MODE_START_SUPPORTED | ChannelFlags::WEEKLY_SCHEDULE]],
        ]);
    }

    public function testApiExecutesModesAndSwitchActions(): void {
        $client = $this->createAuthenticatedClient($this->user);
        $at = $this->device->getChannels()[0];
        $relay = $this->device->getChannels()[1];
        $client->apiRequestV23('PATCH', '/api/channels/' . $at->getId(), [
            'action' => 'SET_AT_PARAMETERS', 'mode' => 'CMD_TEMPORARY_UNLOCK', 'durationSec' => 64800,
        ]);
        $this->assertStatusCode(202, $client->getResponse());
        $this->assertSuplaCommandExecuted("ACTION-SET-AT-PARAMETERS:{$this->user->getId()},{$this->device->getId()},{$at->getId()},7,64800");
        $client->apiRequestV23('PATCH', '/api/channels/' . $relay->getId(), ['action' => 'SET_RELAY_PARAMETERS', 'mode' => 'START_ON']);
        $this->assertStatusCode(202, $client->getResponse());
        $this->assertSuplaCommandExecuted("ACTION-SET-RELAY-PARAMETERS:{$this->user->getId()},{$this->device->getId()},{$relay->getId()},1");
        $client->apiRequestV23('PATCH', '/api/channels/' . $at->getId(), ['action' => 'SWITCH_TO_PROGRAM_MODE']);
        $this->assertStatusCode(202, $client->getResponse());
        $this->assertSuplaCommandExecuted("ACTION-SWITCH-TO-PROGRAM-MODE:{$this->user->getId()},{$this->device->getId()},{$at->getId()}");
        $client->apiRequestV23('PATCH', '/api/channels/' . $relay->getId(), ['action' => 'SWITCH_TO_MANUAL_MODE']);
        $this->assertStatusCode(202, $client->getResponse());
        $this->assertSuplaCommandExecuted("ACTION-SWITCH-TO-MANUAL-MODE:{$this->user->getId()},{$this->device->getId()},{$relay->getId()}");
    }

    public function testModeActionFixtureChannelsExposeTheirSupportedActions(): void {
        $fixture = new DevicesFixture();
        $fixture->setObjectManager($this->getEntityManager());
        $device = $fixture->createDeviceModeActions($this->createLocation($this->user));
        $channels = $device->getChannels();
        $atFull = EntityUtils::mapToIds($channels[0]->getPossibleActions());
        $atLimited = EntityUtils::mapToIds($channels[1]->getPossibleActions());
        $relayFull = EntityUtils::mapToIds($channels[2]->getPossibleActions());
        $relayLimited = EntityUtils::mapToIds($channels[3]->getPossibleActions());
        $this->assertContains(ChannelFunctionAction::SET_AT_PARAMETERS, $atFull);
        $this->assertContains(ChannelFunctionAction::SET_AT_PARAMETERS, $atLimited);
        $this->assertContains(ChannelFunctionAction::SET_RELAY_PARAMETERS, $relayFull);
        $this->assertContains(ChannelFunctionAction::SET_RELAY_PARAMETERS, $relayLimited);
        foreach ([$atFull, $relayFull] as $actions) {
            $this->assertContains(ChannelFunctionAction::SWITCH_TO_PROGRAM_MODE, $actions);
            $this->assertContains(ChannelFunctionAction::SWITCH_TO_MANUAL_MODE, $actions);
        }
        foreach ([$atLimited, $relayLimited] as $actions) {
            $this->assertNotContains(ChannelFunctionAction::SWITCH_TO_PROGRAM_MODE, $actions);
            $this->assertNotContains(ChannelFunctionAction::SWITCH_TO_MANUAL_MODE, $actions);
        }
    }

    public function testApiRejectsUnsupportedModesAndCoreFailure(): void {
        $client = $this->createAuthenticatedClient($this->user);
        $at = $this->device->getChannels()[0];
        $relay = $this->device->getChannels()[1];
        $client->apiRequestV23('PATCH', '/api/channels/' . $at->getId(), ['action' => 'SET_AT_PARAMETERS', 'mode' => 'CMD_WEEKLY_SCHEDULE']);
        $this->assertStatusCode(400, $client->getResponse());
        $client->apiRequestV23('PATCH', '/api/channels/' . $relay->getId(), ['action' => 'SET_RELAY_PARAMETERS', 'mode' => 'FORCED_ON']);
        $this->assertStatusCode(400, $client->getResponse());
        SuplaServerMock::$mockedResponses['^ACTION-SET-AT-PARAMETERS:'] = ['FAIL:1'];
        $client->apiRequestV23('PATCH', '/api/channels/' . $at->getId(), ['action' => 'SET_AT_PARAMETERS', 'mode' => 'CMD_TEMPORARY_UNLOCK']);
        $this->assertTrue($client->getResponse()->getStatusCode() >= 400);
    }

    public function testActionRequiresOwnership(): void {
        $client = $this->createAuthenticatedClient($this->otherUser);
        $channel = $this->device->getChannels()[0];
        $client->apiRequestV23('PATCH', '/api/channels/' . $channel->getId(), ['action' => 'SET_AT_PARAMETERS', 'mode' => 'LOCKED']);
        $this->assertTrue(in_array($client->getResponse()->getStatusCode(), [403, 404], true));
        $this->assertNoSuplaCommandsExecuted();
    }

    public function testActionTriggerStateIsReturnedOnlyToItsOwner(): void {
        $channel = $this->device->getChannels()[0];
        $client = $this->createAuthenticatedClient($this->user);
        SuplaServerMock::mockResponse('GET-ACTION-TRIGGER-VALUE', "VALUE:6,3\n");
        $client->apiRequestV3('GET', '/api/channels/states');
        $this->assertStatusCode(200, $client->getResponse());
        $body = json_decode($client->getResponse()->getContent(), true);
        $states = array_column($body['states'], 'state', 'id');
        $this->assertTrue($states[$channel->getId()]['connected']);
        $this->assertSame('LOCKED_TEMPORARY_UNLOCK_ALLOWED', $states[$channel->getId()]['buttonMode']);
        $this->assertTrue($states[$channel->getId()]['weeklyScheduleEnabled']);
        $this->assertTrue($states[$channel->getId()]['temporaryUnlockActive']);

        $client = $this->createAuthenticatedClient($this->otherUser);
        $client->apiRequestV3('GET', '/api/channels/states');
        $this->assertStatusCode(200, $client->getResponse());
        $body = json_decode($client->getResponse()->getContent(), true);
        $this->assertNotContains($channel->getId(), array_column($body['states'], 'id'));
    }

    public function testDisconnectedActionTriggerDoesNotReturnMode(): void {
        $channel = $this->device->getChannels()[0];
        $client = $this->createAuthenticatedClient($this->user);
        SuplaServerMock::mockResponse('IS-CHANNEL-CONNECTED', "DISCONNECTED:{$channel->getId()}\n");
        $client->apiRequestV3('GET', '/api/channels/states');
        $this->assertStatusCode(200, $client->getResponse());
        $body = json_decode($client->getResponse()->getContent(), true);
        $states = array_column($body['states'], 'state', 'id');
        $this->assertFalse($states[$channel->getId()]['connected']);
        $this->assertArrayNotHasKey('buttonMode', $states[$channel->getId()]);
    }

    public function testScenePreservesModeParameters(): void {
        $client = $this->createAuthenticatedClient($this->user);
        $channel = $this->device->getChannels()[0];
        $params = ['mode' => 'CMD_TEMPORARY_UNLOCK', 'durationSec' => 64800];
        $client->apiRequestV24('POST', '/api/scenes?include=operations,subject', [
            'caption' => 'Mode test',
            'enabled' => true,
            'operations' => [[
                'subjectId' => $channel->getId(),
                'subjectType' => ActionableSubjectType::CHANNEL,
                'actionId' => ChannelFunctionAction::SET_AT_PARAMETERS,
                'actionParam' => $params,
            ]],
        ]);
        $this->assertStatusCode(201, $client->getResponse());
        $scene = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame($params, $scene['operations'][0]['actionParam']);
    }

    public function testScheduleAcceptsPersistentModeButRejectsTemporaryUnlock(): void {
        $client = $this->createAuthenticatedClient($this->user);
        $channel = $this->device->getChannels()[0];
        $config = [['crontab' => '10 10 * * 1', 'action' => [
            'id' => ChannelFunctionAction::SET_AT_PARAMETERS,
            'param' => ['mode' => 'LOCKED'],
        ]]];
        $request = ['channelId' => $channel->getId(), 'mode' => ScheduleMode::DAILY, 'config' => $config];
        $client->apiRequest('POST', '/api/schedules', $request);
        $this->assertStatusCode(201, $client->getResponse());
        $request['config'][0]['action']['param'] = ['mode' => 'CMD_TEMPORARY_UNLOCK'];
        $client->apiRequest('POST', '/api/schedules', $request);
        $this->assertStatusCode(400, $client->getResponse());
    }
}
