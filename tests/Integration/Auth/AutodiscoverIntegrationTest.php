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

namespace App\Tests\Integration\Auth;

use App\Auth\AutodiscoverPublicClientStub;
use App\Entity\EntityUtils;
use App\Entity\Main\OAuth\ApiClient;
use App\Entity\Main\SettingsString;
use App\Entity\Main\User;
use App\Enums\InstanceSettings;
use App\Exception\ApiException;
use App\Kernel;
use App\Model\TargetCloudAuthTokenRotator;
use App\Model\TargetSuplaCloud;
use App\Supla\SuplaAutodiscover;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\TestClient;
use App\Tests\Integration\TestMailerTransport;
use App\Tests\Integration\Traits\ResponseAssertions;
use App\Tests\Integration\Traits\TestSuplaHttpClient;
use Symfony\Component\HttpFoundation\Response;

/**
 * For these tests to run, you need to launch your local instance of SUPLA Autodiscover from https://github.com/SUPLA/supla-autodiscover
 * The directories supla-cloud and supla-autodiscover should be next to each other (in the same parent dir).
 * Run AD with php8.4 -S localhost:8010 -t web web/app.php
 * Then run also the Cloud instance on its default port 8008.
 *
 * Then, update config/services.yml so the "Real" Autodiscover is being used in the tests instead of the Mocked one:
 *
 * App\Supla\SuplaAutodiscover: '@App\Supla\SuplaAutodiscoverReal'
 *
 * In .env.test.local add these:
 *
 * SUPLA_HOST_ADDRESS=localhost:8008
 * SUPLA_ACT_AS_BROKER_CLOUD=true
 * SUPLA_PROTOCOL=http
 *
 * These tests are disabled by default because of the demand for the specific environment. To run them, change the group name below
 * (this group name is excluded in the phpunit.dist.xml configuration file).
 *
 * @group AutodiscoverIntegrationTest
 */
class AutodiscoverIntegrationTest extends IntegrationTestCase {
    use ResponseAssertions;

    const AD_PROJECT_PATH = Kernel::VAR_PATH . '/../../supla-autodiscover';

    /** @var SuplaAutodiscover */
    private $autodiscover;
    private $clientId;
    private $clientSecret;

    /** @before */
    public function clearState() {
        $this->getDoctrine()->getRepository(SettingsString::class)->clearValue(InstanceSettings::TARGET_TOKEN);
        $this->getDoctrine()->getRepository(SettingsString::class)->clearValue(InstanceSettings::TARGET_TOKEN_ROTATION_PENDING_TOKEN);
        $this->getDoctrine()->getRepository(SettingsString::class)->clearValue(InstanceSettings::TARGET_TOKEN_ROTATION_PENDING_IDEMPOTENCY_KEY);
        $this->getDoctrine()->getRepository(SettingsString::class)->clearValue(InstanceSettings::TARGET_TOKEN_ROTATION_NEXT_AT);
        @unlink(SuplaAutodiscover::PUBLIC_CLIENTS_SAVE_PATH);
        @unlink(SuplaAutodiscover::BROKER_CLOUDS_SAVE_PATH);
        $path = realpath(self::AD_PROJECT_PATH);
        exec("$path/vendor/bin/phpunit -c $path/tests --filter testInvalidUrl", $output); // clears the database
        $this->autodiscover = self::getContainer()->get(SuplaAutodiscover::class);
        $this->executeAdCommand('public-clients:create');
        $publicClientConfigPath = $path . '/var/public-clients/0001.yml';
        $config = file_get_contents($publicClientConfigPath);
        $config = str_replace('enabled: false', 'enabled: true', $config);
        preg_match('#clientId: (.+)#', $config, $matches);
        $this->clientId = trim($matches[1]);
        preg_match('#secret: (.+)#', $config, $matches);
        $this->clientSecret = trim($matches[1]);
        file_put_contents($publicClientConfigPath, $config);
        $this->executeAdCommand('public-clients:update 1');
    }

    public function testRegisteringTargetCloud() {
        $result = $this->executeAdCommand("target-clouds:registration-tokens:issue http://localhost:8008 local@supla.org");
        $this->assertCount(3, $result);
        $command = $result[2];
        $this->assertStringStartsWith('php bin/console supla:register-target-cloud ', $command);
        $result = $this->executeCommand(substr($command, strlen('php bin/console ')));
        $this->assertStringContainsString('correctly', $result);
        @chmod(SuplaAutodiscover::PUBLIC_CLIENTS_SAVE_PATH, 0777);
    }

    public function testRotatingTargetCloudAuthToken() {
        $this->testRegisteringTargetCloud();
        $settings = $this->getDoctrine()->getRepository(SettingsString::class);
        $oldToken = $settings->getValue(InstanceSettings::TARGET_TOKEN);
        $beforeRotation = time();
        self::getContainer()->get(TargetCloudAuthTokenRotator::class)->rotate(true);
        $newToken = $settings->getValue(InstanceSettings::TARGET_TOKEN);

        $this->assertNotSame($oldToken, $newToken);
        $this->assertSame(strstr($oldToken, '_', true), strstr($newToken, '_', true));
        $this->assertFalse($settings->hasValue(InstanceSettings::TARGET_TOKEN_ROTATION_PENDING_TOKEN));
        $this->assertFalse($settings->hasValue(InstanceSettings::TARGET_TOKEN_ROTATION_PENDING_IDEMPOTENCY_KEY));
        $nextRotationAt = (int)$settings->getValue(InstanceSettings::TARGET_TOKEN_ROTATION_NEXT_AT);
        $this->assertGreaterThanOrEqual($beforeRotation + 5 * 86400, $nextRotationAt);
        $this->assertLessThanOrEqual($beforeRotation + 10 * 86400, $nextRotationAt);
    }

    public function testRotatedTargetCloudTokenWorksAndPreviousTokenDoesNot(): void {
        $this->testRegisteringTargetCloud();
        $settings = $this->getDoctrine()->getRepository(SettingsString::class);
        $previousToken = $settings->getValue(InstanceSettings::TARGET_TOKEN);

        self::getContainer()->get(TargetCloudAuthTokenRotator::class)->rotate(true);
        $replacementToken = $settings->getValue(InstanceSettings::TARGET_TOKEN);

        $this->autodiscover->verifyTargetCloudAuthToken();

        $settings->setValue(InstanceSettings::TARGET_TOKEN, $previousToken);
        try {
            $this->autodiscover->verifyTargetCloudAuthToken();
            $this->fail('The previous target Cloud token must be rejected by Autodiscover.');
        } catch (ApiException $e) {
            $this->assertSame(403, $e->getStatusCode());
        } finally {
            $settings->setValue(InstanceSettings::TARGET_TOKEN, $replacementToken);
        }
    }

    public function testSettingBrokerIps() {
        $this->testRegisteringTargetCloud();
        $this->treatAsBroker();
        $randomIp = long2ip(random_int(0, "4294967295"));
        $success = $this->autodiscover->setBrokerIpAddresses([$randomIp, '2.3.4.5']);
        $this->assertTrue($success);
        $brokerClouds = $this->autodiscover->getBrokerClouds();
        $this->assertEquals([$randomIp, '2.3.4.5'], $brokerClouds[0]['ips']);
        $this->assertEquals($randomIp, $brokerClouds[0]['ip']);
    }

    public function testRegisteringUserInAd() {
        $this->registerUser();
        $user = $this->getEntityManager()->find(User::class, 1);
        $this->getEntityManager()->remove($user); // let's pretend the user does not exist here
        $this->getEntityManager()->flush();
        $server = $this->autodiscover->getAuthServerForUser('adtest@supla.org');
        $this->assertFalse($server->isLocal());
    }

    public function testQueryingUserInfoAsBroker() {
        TestSuplaHttpClient::mockHttpRequest('http://localhost:8008/api/v2.3.0/register', function (array $request) {
            $this->assertSame('POST', $request['method']);
            $this->assertSame('adtest@supla.org', $request['payload']['email']);
            $brokerToken = $this->getDoctrine()->getRepository(SettingsString::class)->getValue(InstanceSettings::TARGET_TOKEN);
            $this->assertSame('Bearer ' . $brokerToken, $request['headers']['SUPLA-Broker-Token'] ?? null);
            return [true, json_encode(['accountEnabled' => false]), Response::HTTP_CONFLICT];
        });

        try {
            $this->testRegisteringUserInAd();
            $userData = [
                'email' => 'adtest@supla.org',
                'regulationsAgreed' => true,
                'password' => 'alamakota',
                'timezone' => 'Europe/Warsaw',
            ];
            self::ensureKernelShutdown();
            $client = $this->createClient();
            $client->apiRequest('POST', '/api/register-account', $userData);
            $this->assertStatusCode(409, $client->getResponse());
            $content = json_decode($client->getResponse()->getContent(), true);
            $this->assertFalse($content['accountEnabled']);
        } finally {
            TestSuplaHttpClient::reset();
        }
    }

    public function testDeletingUserDeletesItInAd() {
        $client = $this->registerUser();
        $result = $this->executeCommand('supla:delete-user adtest@supla.org', $client);
        $this->assertStringContainsString('has been deleted', $result);
        $server = $this->autodiscover->getAuthServerForUser('adtest@supla.org');
        $this->assertTrue($server->isLocal());
    }

    public function testGetTargetCloudClientId() {
        $this->testRegisteringTargetCloud();
        $this->treatAsBroker();
        $targetCloud = new TargetSuplaCloud('http://localhost:8008', true);
        $localClientId = $this->autodiscover->getTargetCloudClientId($targetCloud, $this->clientId);
        $this->assertNotNull($localClientId);
        return $localClientId;
    }

    public function testGetPublicIdBasedOnMappedId() {
        $localClientId = $this->testGetTargetCloudClientId();
        $publicId = $this->autodiscover->getPublicIdBasedOnMappedId($localClientId);
        $this->assertEquals($publicId, $this->clientId);
    }

    public function testUpdateTargetCloudCredentials() {
        $localClientId = $this->testGetTargetCloudClientId();
        $clientMock = $this->createMock(ApiClient::class);
        $clientMock->method('getPublicId')->willReturn('1_local');
        $clientMock->method('getSecret')->willReturn('XXX');
        $this->autodiscover->updateTargetCloudCredentials($localClientId, $clientMock);
        $publicId = $this->autodiscover->getPublicIdBasedOnMappedId('1_local');
        $this->assertEquals($publicId, $this->clientId);
    }

    public function testFetchTargetCloudClientSecret() {
        $this->testUpdateTargetCloudCredentials();
        $client = new AutodiscoverPublicClientStub($this->clientId);
        $client->setSecret($this->clientSecret);
        $data = $this->autodiscover->fetchTargetCloudClientSecret($client, new TargetSuplaCloud('http://localhost:8008', true));
        $this->assertEquals('XXX', $data['secret']);
        $this->assertEquals('1_local', $data['mappedClientId']);
    }

    public function testIssueRegistrationTokenForTargetCloud() {
        $this->testRegisteringTargetCloud();
        $this->treatAsBroker();
        $targetCloud = new TargetSuplaCloud('http://supla2.local');
        $token = $this->autodiscover->issueRegistrationTokenForTargetCloud($targetCloud, 'some@email.com');
        $this->assertNotNull($token);
    }

    public function testGetPublicClient() {
        $this->testRegisteringTargetCloud();
        $clientData = $this->autodiscover->getPublicClient($this->clientId);
        $this->assertNotNull($clientData);
        $this->assertEquals('New Public Client', $clientData['name']);
    }

    public function testRegisteringAnotherTargetCloudThroughBroker() {
        $this->testRegisteringTargetCloud();
        $this->treatAsBroker();
        TestSuplaHttpClient::mockHttpRequest('http://supla.private.pl/api/v2.3.0/server-info', ['cloudVersion' => '2.3.0']);
        $userData = [
            'email' => 'chief@supla.org',
            'targetCloud' => 'supla.private.pl',
        ];
        self::ensureKernelShutdown();
        $client = $this->createClient();
        $client->apiRequest('POST', '/api/register-target-cloud', $userData);
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $responseBody = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('token', $responseBody);
        $token = $responseBody['token'];
        $tempLocalSuplaCloud = new TargetSuplaCloud('http://supla.private.pl', true);
        $originalSuplaCloud = EntityUtils::getField($this->autodiscover, 'localSuplaCloud');
        EntityUtils::setField($this->autodiscover, 'localSuplaCloud', $tempLocalSuplaCloud);
        $instanceToken = $this->autodiscover->registerTargetCloud($token);
        EntityUtils::setField($this->autodiscover, 'localSuplaCloud', $originalSuplaCloud);
        $this->assertIsString($instanceToken);
    }

    public function testRegisteringAnotherTargetCloudThroughBrokerTwice() {
        $this->testRegisteringAnotherTargetCloudThroughBroker();
        TestSuplaHttpClient::mockHttpRequest('http://supla.private.pl/api/v2.3.0/server-info', ['cloudVersion' => '2.3.0']);
        $userData = [
            'email' => 'chief@supla.org',
            'targetCloud' => 'supla.private.pl',
        ];
        self::ensureKernelShutdown();
        $client = $this->createClient();
        $client->apiRequest('POST', '/api/register-target-cloud', $userData);
        $response = $client->getResponse();
        $this->assertStatusCode(409, $response);
    }

    public function testUnregisteringTargetCloud() {
        $this->testRegisteringAnotherTargetCloudThroughBroker();
        self::ensureKernelShutdown();
        $client = $this->createClient();
        $client->apiRequest('POST', '/api/remove-target-cloud', ['email' => 'chief@supla.org', 'targetCloud' => 'supla.private.pl']);
        $response = $client->getResponse();
        $this->assertStatusCode(204, $response);
        $this->flushMessagesQueue($client);
        $this->assertCount(1, TestMailerTransport::getMessages());
        $message = TestMailerTransport::getMessages()[0];
        preg_match('#confirm-target-cloud-deletion/([0-9]+)/([^\?]+)#', $message->getHtmlBody(), $match);
        $this->assertCount(3, $match);
        [, $targetCloudId, $token] = $match;
        $client->apiRequest('DELETE', "/api/remove-target-cloud/$targetCloudId/$token");
        $response = $client->getResponse();
        $this->assertStatusCode(204, $response);
    }

    public function testCanReregisterTargetCloudAfterUnregistration() {
        $this->testUnregisteringTargetCloud();
        TestSuplaHttpClient::mockHttpRequest('http://supla.private.pl/api/v2.3.0/server-info', ['cloudVersion' => '2.3.0']);
        $userData = [
            'email' => 'chief@supla.org',
            'targetCloud' => 'supla.private.pl',
        ];
        self::ensureKernelShutdown();
        $client = $this->createClient();
        $client->apiRequest('POST', '/api/register-target-cloud', $userData);
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
    }

    private function registerUser(): TestClient {
        $this->testRegisteringTargetCloud();
        $this->treatAsBroker();
        $userData = [
            'email' => 'adtest@supla.org',
            'regulationsAgreed' => true,
            'password' => 'supla123',
            'timezone' => 'Europe/Warsaw',
        ];
        self::ensureKernelShutdown();
        $client = $this->createClient();
        $client->apiRequest('POST', '/api/register', $userData);
        $this->assertStatusCode(201, $client->getResponse());
        return $client;
    }

    private function treatAsBroker(string $targetCloudUrl = 'http://localhost:8008') {
        $this->executeAdCommand("target-clouds:update $targetCloudUrl --set-broker --no-interaction");
    }

    private function executeAdCommand(string $command): array {
        $path = realpath(self::AD_PROJECT_PATH) . '/autodiscover';
        exec("php $path $command", $output);
        return $output;
    }
}
