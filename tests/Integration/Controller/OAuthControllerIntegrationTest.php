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
use App\Entity\Main\OAuth\AccessToken;
use App\Entity\Main\User;
use App\Model\ApiVersions;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\Traits\ResponseAssertions;
use App\Tests\Integration\Traits\SuplaApiHelper;
use PHPUnit\Framework\Attributes\Depends;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** @small */
class OAuthControllerIntegrationTest extends IntegrationTestCase {
    use SuplaApiHelper;
    use ResponseAssertions;

    /** @var User */
    private $user;

    protected function initializeDatabaseForTests() {
        $this->user = $this->createConfirmedUser();
    }

    public function testListOfAccessTokens() {
        $client = $this->createAuthenticatedClient();
        $client->apiRequest('GET', '/api/access-tokens');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertCount(1, $content);
        $this->assertArrayHasKey('id', $content[0]);
        $this->assertArrayHasKey('name', $content[0]);
        $this->assertArrayHasKey('scope', $content[0]);
        $this->assertArrayHasKey('issuerIp', $content[0]);
        $this->assertArrayHasKey('apiClientAuthorization', $content[0]);
        $this->assertArrayHasKey('isForWebapp', $content[0]);
        $this->assertArrayNotHasKey('token', $content[0]);
        $this->assertArrayHasKey('issuerSystem', $content[0]);
    }

    public function testCreatingPersonalAccessToken() {
        $client = $this->createAuthenticatedClient();
        $client->apiRequest('POST', '/api/oauth-personal-tokens', [
            'name' => 'My Sample Token',
            'scope' => (string)(new OAuthScope('account_r')),
        ]);
        $response = $client->getResponse();
        $this->assertStatusCode(201, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('token', $content);
        $this->assertArrayHasKey('name', $content);
        $this->assertArrayHasKey('scope', $content);
        $this->assertEquals('My Sample Token', $content['name']);
        return $content;
    }

    public function testDeletingPersonalAccessToken() {
        $token = $this->testCreatingPersonalAccessToken();
        $client = $this->createAuthenticatedClient();
        $client->apiRequest('DELETE', "/api/oauth-personal-tokens/$token[id]");
        $response = $client->getResponse();
        $this->assertStatusCode(204, $response);
    }

    public function testPersonalAccessTokenIsGrantedImplicitScopes() {
        $client = $this->createAuthenticatedClient();
        $client->apiRequest('POST', '/api/oauth-personal-tokens', [
            'name' => 'My Sample Token',
            'scope' => (string)(new OAuthScope('account_rw')),
        ]);
        $response = $client->getResponse();
        $this->assertStatusCode(201, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('scope', $content);
        $this->assertEquals('account_rw account_r', $content['scope']);
    }

    public function testCannotCreatePersonalAccessTokenWithRestapiScope() {
        $client = $this->createAuthenticatedClient();
        $client->apiRequest('POST', '/api/oauth-personal-tokens', [
            'name' => 'My Sample Token',
            'scope' => (string)(new OAuthScope('restapi')),
        ]);
        $response = $client->getResponse();
        $this->assertStatusCode(400, $response);
    }

    public function testCannotAskForPersonalTokenExposure() {
        $this->testCreatingPersonalAccessToken();
        $client = $this->createAuthenticatedClient();
        $client->apiRequest('GET', '/api/oauth-personal-tokens?include=token');
        $response = $client->getResponse();
        $this->assertStatusCode(400, $response);
    }

    public function testAccessApiWithPersonalAccessToken() {
        $tokenValue = $this->testCreatingPersonalAccessToken()['token'];
        $entityManager = $this->getEntityManager();
        $entityManager->clear();
        $token = $entityManager->getRepository(AccessToken::class)->findOneBy(['token' => $tokenValue]);
        $this->assertNotNull($token, 'HTTP-created personal token should be persisted.');
        $this->assertNull($token->getClient(), 'Personal tokens should not be associated with an OAuth client.');

        $client = self::createClient(['debug' => false], ['HTTP_AUTHORIZATION' => 'Bearer ' . $tokenValue, 'HTTPS' => true]);
        $client->followRedirects();
        $client->request('GET', '/api/users/current');
        $this->assertStatusCode(200, $client->getResponse());
        $client->request('GET', '/api/iodevices');
        $this->assertStatusCode(403, $client->getResponse());
        $client->request('GET', '/api/unicorns');
        $this->assertStatusCode(404, $client->getResponse());
    }

    public function testPersistedPreexistingPersonalTokenWithoutClientCanAccessApi() {
        $token = new AccessToken();
        $token->setUser($this->user);
        $token->setToken('PREEXISTING_PERSONAL_TOKEN');
        $token->setName('Preexisting personal token');
        $token->setScope((string)(new OAuthScope('account_r')));
        $entityManager = $this->getEntityManager();
        $entityManager->persist($token);
        $entityManager->flush();

        $entityManager->clear();
        $reloadedToken = $entityManager->getRepository(AccessToken::class)
            ->findOneBy(['token' => 'PREEXISTING_PERSONAL_TOKEN']);
        $this->assertNotNull($reloadedToken, 'Preexisting personal token should survive persistence and reload.');
        $this->assertNull($reloadedToken->getClient());

        $client = self::createClient(
            ['debug' => false],
            ['HTTP_AUTHORIZATION' => 'Bearer PREEXISTING_PERSONAL_TOKEN', 'HTTPS' => true]
        );
        $client->followRedirects();
        $client->request('GET', '/api/users/current');
        $this->assertStatusCode(200, $client->getResponse());
        $client->request('GET', '/api/iodevices');
        $this->assertStatusCode(403, $client->getResponse());
    }

    public function testRevokedPersonalTokenIsDeniedAndRemainsAbsent() {
        $tokenValue = $this->testCreatingPersonalAccessToken()['token'];
        $entityManager = $this->getEntityManager();
        $token = $entityManager->getRepository(AccessToken::class)->findOneBy(['token' => $tokenValue]);
        $this->assertNotNull($token);

        $client = $this->createAuthenticatedClient();
        $client->apiRequest('DELETE', '/api/oauth-personal-tokens/' . $token->getId());
        $this->assertStatusCode(204, $client->getResponse());

        $entityManager->clear();
        $this->assertNull(
            $entityManager->getRepository(AccessToken::class)->findOneBy(['token' => $tokenValue]),
            'Revoked token should remain absent after reloading from the database.'
        );

        $client = self::createClient(
            ['debug' => false],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $tokenValue, 'HTTPS' => true]
        );
        $client->request('GET', '/api/users/current');
        $this->assertStatusCode(401, $client->getResponse());
    }

    public function testFullAccessPersonalTokenDoesNotAllowToIssuePersonalTokens() {
        $client = $this->createAuthenticatedClient();
        $client->apiRequest('POST', '/api/oauth-personal-tokens', [
            'name' => 'My Sample Token',
            'scope' => (string)(new OAuthScope(OAuthScope::getSupportedScopes())),
        ]);
        $response = $client->getResponse();
        $this->assertStatusCode(201, $response);
        $token = json_decode($response->getContent(), true)['token'];
        $client = self::createClient(['debug' => false], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'HTTPS' => true]);
        $client->followRedirects();
        $client->request('GET', '/api/users/current');
        $this->assertStatusCode(200, $client->getResponse());
        $client->request('GET', '/api/oauth-personal-tokens');
        $this->assertStatusCode(403, $client->getResponse());
    }

    public function testCreatingOAuthApp() {
        $client = $this->createAuthenticatedClient();
        $client->apiRequest('POST', '/api/oauth-clients', [
            'name' => 'My Sample OAuth App',
            'description' => 'Sample OAuth App description',
            'redirectUris' => ['https://sample.app/authorize'],
        ]);
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('name', $content);
        $this->assertArrayHasKey('description', $content);
        $this->assertArrayHasKey('publicId', $content);
        $this->assertArrayHasKey('redirectUris', $content);
        $this->assertEquals('My Sample OAuth App', $content['name']);
        $this->assertCount(1, $content['redirectUris']);
        return $content;
    }

    #[Depends('testCreatingOAuthApp')]
    public function testFetchingOAuthAppDetails(array $content): void {
        $client = $this->createAuthenticatedClient();
        $client->apiRequest('GET', "/api/oauth-clients/$content[id]?include=secret");
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('name', $content);
        $this->assertArrayHasKey('secret', $content);
    }

    #[Depends('testCreatingOAuthApp')]
    public function testUpdatingOAuthAppUsesRouteEntityAndRequestBody(array $content): void {
        $client = $this->createAuthenticatedClient();
        $data = [
            'name' => 'Updated OAuth App',
            'description' => 'Updated description',
            'redirectUris' => ['https://example.com/callback'],
        ];
        $client->apiRequest('PUT', '/api/oauth-clients/' . $content['id'], $data);
        $this->assertStatusCode(200, $client->getResponse());
        $updated = $client->getResponseBody();
        $this->assertSame($content['id'], $updated['id']);
        $this->assertSame($data['name'], $updated['name']);
        $this->assertSame($data['redirectUris'], $updated['redirectUris']);

        $client->apiRequest('PUT', '/api/oauth-clients/999999999', $data);
        $this->assertStatusCode(404, $client->getResponse());
    }

    public function testLogout() {
        $client = self::createClient([], ['HTTPS' => true]);
        $client->request('POST', '/api/webapp-tokens', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
        ]);
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $accessToken = $content['access_token'];
        $client = self::createClient(['debug' => false], ['HTTP_AUTHORIZATION' => 'Bearer ' . $accessToken, 'HTTPS' => true]);
        $client->followRedirects();
        $client->request('POST', '/api/logout', [], [], $this->versionHeader(ApiVersions::V2_2()));
        $response = $client->getResponse();
        $this->assertEquals(204, $response->getStatusCode());
        // TODO sprawdz czy nie da sie ju znim logowac
    }

    /** @large */
    public function testListOfPersonalTokensDoesNotContainTokens() {
        $this->testCreatingPersonalAccessToken();
        $client = $this->createAuthenticatedClient();
        $client->apiRequest('GET', '/api/oauth-personal-tokens');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = json_decode($response->getContent(), true);
        $this->assertCount(1, $content);
        $this->assertArrayHasKey('id', $content[0]);
        $this->assertArrayHasKey('name', $content[0]);
        $this->assertArrayHasKey('scope', $content[0]);
        $this->assertArrayNotHasKey('token', $content[0]);
    }

    protected static function createClient(array $options = [], array $server = []): KernelBrowser {
        self::ensureKernelShutdown();
        return parent::createClient($options, $server);
    }
}
