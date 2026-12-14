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

use App\Model\ApiVersions;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\Traits\ResponseAssertions;
use App\Tests\Integration\Traits\SuplaApiHelper;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** @small */
class ServerControllerIntegrationTest extends IntegrationTestCase {
    use SuplaApiHelper;
    use ResponseAssertions;

    /** @var \App\Entity\Main\User */
    private $user;

    protected function initializeDatabaseForTests() {
        $this->user = $this->createConfirmedUser();
    }

    public function testGettingServerInfoWithoutAuthentication() {
        $client = self::createClient();
        $client->followRedirects(true);
        $client->request('GET', '/api/server-info');
        $response = $client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());
        $content = json_decode($response->getContent(), true);
        $this->assertArrayNotHasKey('username', $content);
    }

    public function testGettingServerInfoWithoutAuthentication22() {
        $client = self::createClient();
        $client->followRedirects(true);
        $client->request('GET', '/api/server-info', [], [], $this->versionHeader(ApiVersions::V2_2()));
        $response = $client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());
        $content = json_decode($response->getContent(), true);
        $this->assertFalse($content['authenticated']);
        $this->assertArrayNotHasKey('username', $content);
    }

    public function testGettingServerInfoWithoutAuthentication22InUrl() {
        $client = self::createClient();
        $client->followRedirects(true);
        $client->request('GET', '/api/v2.2.0/server-info');
        $response = $client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());
        $content = json_decode($response->getContent(), true);
        $this->assertFalse($content['authenticated']);
        $this->assertArrayNotHasKey('username', $content);
        $this->assertArrayNotHasKey('serverStatus', $content);
    }

    public function testGettingServerInfo() {
        $client = $this->createAuthenticatedClient();
        $client->request('GET', '/api/server-info');
        $response = $client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());
        $content = json_decode($response->getContent());
        $this->assertEquals(self::getContainer()->getParameter('supla.host'), $content->data->address);
        $this->assertNotEmpty($content->data->time);
        $this->assertFalse(property_exists($content->data, 'username')); // added in v2.2
    }

    public function testGettingServerInfoForVersion22() {
        $client = $this->createAuthenticatedClient();
        $client->request('GET', '/api/server-info', [], [], $this->versionHeader(ApiVersions::V2_2()));
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent());
        $this->assertEquals(self::getContainer()->getParameter('supla.host'), $content->address);
        $this->assertEquals('supler@supla.org', $content->username);
        $this->assertNotEmpty($content->time);
    }

    public function testGettingServerInfoForVersion22InUrl() {
        $client = $this->createAuthenticatedClient();
        $client->request('GET', '/api/v2.2.0/server-info');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent());
        $this->assertEquals(self::getContainer()->getParameter('supla.host'), $content->address);
        $this->assertEquals('supler@supla.org', $content->username);
        $this->assertNotEmpty($content->time);
    }

    public function testGettingServerInfoForVersion24() {
        $client = $this->createAuthenticatedClient();
        $client->request('GET', '/api/v2.4.0/server-info', [], [], $this->versionHeader(ApiVersions::V2_2()));
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent());
        $this->assertEquals(self::getContainer()->getParameter('supla.host'), $content->address);
        $this->assertEquals('supler@supla.org', $content->username);
        $this->assertNotEmpty($content->time);
        $this->assertEquals('OK', $content->serverStatus);
    }

    public function testServerInfoAdvertisesOauthAuthorizationApiVersion() {
        $client = self::createClient();
        $client->followRedirects(true);
        $client->request('GET', '/api/server-info');
        $response = $client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());
        $content = json_decode($response->getContent(), true);
        // v2.1 wraps the payload in 'data'; the capability must be present on
        // every API version, as it is a fact about this build, not about the
        // requested API version.
        $this->assertSame(1, $content['data']['oauthAuthorizationApiVersion']);
    }

    public function testServerInfoAdvertisesOauthAuthorizationApiVersionForVersion22() {
        $client = self::createClient();
        $client->followRedirects(true);
        $client->request('GET', '/api/server-info', [], [], $this->versionHeader(ApiVersions::V2_2()));
        $response = $client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());
        $content = json_decode($response->getContent(), true);
        $this->assertSame(1, $content['oauthAuthorizationApiVersion']);
        // the capability is an integer contract version, independent of the
        // generic application version string
        $this->assertIsString($content['cloudVersion']);
    }

    public function testServerInfoAdvertisesOauthAuthorizationApiVersionForVersion24() {
        $client = self::createClient();
        $client->followRedirects(true);
        $client->request('GET', '/api/v2.4.0/server-info');
        $response = $client->getResponse();
        $this->assertEquals(200, $response->getStatusCode());
        $content = json_decode($response->getContent(), true);
        $this->assertSame(1, $content['oauthAuthorizationApiVersion']);
    }

    protected static function createClient(array $options = [], array $server = []): KernelBrowser {
        self::ensureKernelShutdown();
        return parent::createClient($options, $server);
    }
}
