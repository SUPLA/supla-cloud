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

use App\Entity\EntityUtils;
use App\Entity\Main\OAuth\AccessToken;
use App\Entity\Main\OAuth\ApiClient;
use App\Entity\Main\OAuth\ApiClientAuthorization;
use App\Entity\Main\OAuth\AuthCode;
use App\Entity\Main\User;
use App\Model\Mfa\TotpMfa;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\TestClient;
use App\Tests\Integration\Traits\ResponseAssertions;
use App\Tests\Integration\Traits\SuplaApiHelper;
use App\Tests\Integration\Traits\SuplaAssertions;
use FOS\OAuthServerBundle\Model\ClientManagerInterface;
use OAuth2\OAuth2;
use OTPHP\TOTP as OtpTotp;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Response;

class OAuthAuthenticationIntegrationTest extends IntegrationTestCase {
    use SuplaApiHelper;
    use ResponseAssertions;
    use SuplaAssertions;

    /** @var ApiClient */
    private $client;

    /** @var \App\Entity\Main\User */
    private $user;

    /** @before */
    public function init() {
        $clientManager = self::getContainer()->get(ClientManagerInterface::class);
        $client = $clientManager->createClient();
        $client->setRedirectUris(['https://unicorns.pl']);
        $client->setAllowedGrantTypes([OAuth2::GRANT_TYPE_AUTH_CODE, OAuth2::GRANT_TYPE_REFRESH_TOKEN]);
        $clientManager->updateClient($client);
        $this->client = $client;
        $this->user = $this->createConfirmedUser();
    }

    private function makeOAuthAuthorizeRequest(array $params = [], array $testCase = [], bool $insulate = true): TestClient {
        $testCase = array_merge(['grant' => true, 'login' => true], $testCase);
        $params = array_merge([
            'client_id' => $this->client->getPublicId(),
            'redirect_uri' => 'https://unicorns.pl',
            'response_type' => 'code',
            'scope' => 'account_r offline_access',
        ], $params);
        $client = $this->createHttpsClient(false);
        $client->request('GET', '/oauth/v2/auth?' . http_build_query($params));
        if (!$testCase['login'] || $client->getResponse()->getStatusCode() !== Response::HTTP_OK) {
            return $client;
        }

        $credentials = ['username' => 'supler@supla.org'];
        if ($testCase['grant']) {
            $credentials['password'] = 'supla123';
        } else {
            $client->apiRequest('POST', '/api/webapp-tokens', [
                'username' => 'supler@supla.org',
                'password' => 'supla123',
            ]);
            $tokenResponse = json_decode($client->getResponse()->getContent(), true);
            $credentials['target_token'] = $tokenResponse['access_token'];
        }
        $client->apiRequest('POST', '/api/oauth/authorize', $params + $credentials + ['decision' => 'approve']);
        return $client;
    }

    public function testGrantingAccess() {
        $this->makeOAuthAuthorizeRequest();
        $user = $this->getEntityManager()->find(User::class, $this->user->getId());
        $this->assertCount(1, $user->getApiClientAuthorizations());
        $authorization = $user->getApiClientAuthorizations()[0];
        $this->assertEquals($this->client->getId(), $authorization->getApiClient()->getId());
        $this->assertEquals('account_r offline_access', $authorization->getScope());
    }

    public function testPasswordGrantGuardUsesTheSameParametersAsOAuthForPostRequests(): void {
        $otherUser = $this->createConfirmedUser('other-user@supla.org', 'other-password');
        $this->enableMfaForUser();
        $otherUser->addApiClientAuthorization($this->client, 'account_r offline_access');
        $this->persist($otherUser);

        $this->client->setAllowedGrantTypes([
            OAuth2::GRANT_TYPE_AUTH_CODE,
            OAuth2::GRANT_TYPE_REFRESH_TOKEN,
            OAuth2::GRANT_TYPE_USER_CREDENTIALS,
        ]);
        self::getContainer()->get(ClientManagerInterface::class)->updateClient($this->client);
        self::ensureKernelShutdown();

        $requestClient = $this->createClient();
        $requestClient->apiRequest(
            'POST',
            '/oauth/v2/token?grant_type=refresh_token&username=' . rawurlencode('other-user@supla.org'),
            [
                'grant_type' => OAuth2::GRANT_TYPE_USER_CREDENTIALS,
                'client_id' => $this->client->getPublicId(),
                'client_secret' => $this->client->getSecret(),
                'username' => $this->user->getEmail(),
                'password' => 'supla123',
                'scope' => 'account_r',
            ]
        );
        $this->assertStatusCode(Response::HTTP_UNAUTHORIZED, $requestClient->getResponse());
        $this->assertSame('invalid_grant', $requestClient->getResponseBody()['error']);
        $this->assertArrayNotHasKey('access_token', $requestClient->getResponseBody());

        self::ensureKernelShutdown();
        $requestClient = $this->createClient();
        $requestClient->apiRequest(
            'POST',
            '/oauth/v2/token?grant_type=password&username=' . rawurlencode($this->user->getEmail()),
            [
                'grant_type' => OAuth2::GRANT_TYPE_USER_CREDENTIALS,
                'client_id' => $this->client->getPublicId(),
                'client_secret' => $this->client->getSecret(),
                'username' => $otherUser->getEmail(),
                'password' => 'other-password',
                'scope' => 'account_r offline_access',
            ]
        );
        $this->assertStatusCode(Response::HTTP_OK, $requestClient->getResponse());
        $this->assertArrayHasKey('access_token', $requestClient->getResponseBody());
        $this->assertArrayHasKey('refresh_token', $requestClient->getResponseBody());
        $refreshToken = $requestClient->getResponseBody()['refresh_token'];

        self::ensureKernelShutdown();
        $requestClient = $this->createClient();
        $requestClient->apiRequest(
            'POST',
            '/oauth/v2/token?grant_type=password&username=' . rawurlencode($this->user->getEmail()),
            [
                'grant_type' => OAuth2::GRANT_TYPE_REFRESH_TOKEN,
                'client_id' => $this->client->getPublicId(),
                'client_secret' => $this->client->getSecret(),
                'refresh_token' => $refreshToken,
            ]
        );
        $this->assertStatusCode(Response::HTTP_OK, $requestClient->getResponse());
        $this->assertArrayHasKey('access_token', $requestClient->getResponseBody());
    }

    public function testRedirectionAfterGrantingAccess() {
        $client = $this->makeOAuthAuthorizeRequest(['state' => 'horse']);
        $response = json_decode($client->getResponse()->getContent(), true);
        $targetUrl = $response['redirectUrl'];
        $this->assertStringContainsString('https://unicorns.pl?', $targetUrl);
        $this->assertStringContainsString('state=horse', $targetUrl);
        $this->assertStringContainsString('code=', $targetUrl);
    }

    public function testRequestForInvalidScopeResultsInRedirectionWithError() {
        $client = $this->createHttpsClient(false);
        $client->request('GET', '/oauth/v2/auth?' . http_build_query([
            'client_id' => $this->client->getPublicId(),
            'redirect_uri' => 'https://unicorns.pl',
            'response_type' => 'code',
            'state' => 'horse',
            'scope' => 'account_r unicorn',
        ]));
        $response = $client->getResponse();
        $this->assertTrue($response->isRedirection());
        $targetUrl = $response->headers->get('Location');
        $this->assertStringContainsString('https://unicorns.pl?', $targetUrl);
        $this->assertStringContainsString('error=invalid_scope', $targetUrl);
        $this->assertStringContainsString('state=horse', $targetUrl);
    }

    public function testRequestForInvalidResponseTypeResultsInRedirectionWithError() {
        $client = $this->makeOAuthAuthorizeRequest(['state' => 'horse', 'response_type' => 'unicorn']);
        $response = $client->getResponse();
        $this->assertTrue($response->isRedirection());
        $targetUrl = $response->headers->get('Location');
        $this->assertStringContainsString('https://unicorns.pl?', $targetUrl);
        $this->assertStringContainsString('error=unsupported_response_type', $targetUrl);
        $this->assertStringContainsString('state=horse', $targetUrl);
    }

    public function testRequestForInvalidRedirectUriResultsInError() {
        $client = $this->makeOAuthAuthorizeRequest(['state' => 'horse', 'redirect_uri' => 'https://horses.pl'], ['login' => false]);
        $response = $client->getResponse();
        $this->assertFalse($response->isRedirection());
        $this->assertStatusCode(400, $response);
    }

    public function testLogsOutAfterGrantingAccess() {
        $this->makeOAuthAuthorizeRequest();
        $client = $this->makeOAuthAuthorizeRequest([], ['login' => false]);
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $this->assertStringContainsString('<div id="vue-container"', $response->getContent());
    }

    public function testAnonymousUserCanDenyValidatedAuthorizationRequest(): void {
        $browser = $this->createHttpsClient(false);
        $browser->apiRequest('POST', '/api/oauth/authorize', [
            'client_id' => $this->client->getPublicId(),
            'redirect_uri' => 'https://unicorns.pl',
            'response_type' => 'code',
            'scope' => 'account_r',
            'state' => '0',
            'decision' => 'deny',
        ]);

        $this->assertStatusCode(Response::HTTP_OK, $browser->getResponse());
        $result = json_decode($browser->getResponse()->getContent(), true);
        $this->assertSame('denied', $result['outcome']);
        $this->assertStringContainsString('error=access_denied', $result['redirectUrl']);
        $this->assertStringContainsString('state=0', $result['redirectUrl']);
        $this->assertSame([], $this->getDoctrine()->getRepository(ApiClientAuthorization::class)->findBy(['apiClient' => $this->client]));
        $this->assertSame([], $this->getDoctrine()->getRepository(AuthCode::class)->findByClient($this->client));
    }

    private function issueTokenBasedOnAuthCode($authCode = null, array $params = []) {
        if (!$authCode) {
            $authCodes = $this->getDoctrine()->getRepository(AuthCode::class)->findByClient($this->client);
            $this->assertCount(1, $authCodes);
            $authCode = $authCodes[0];
        }
        $params = array_merge([
            'grant_type' => 'authorization_code',
            'client_id' => $this->client->getPublicId(),
            'client_secret' => $this->client->getSecret(),
            'redirect_uri' => 'https://unicorns.pl',
            'code' => $authCode->getToken(),
        ], $params);
        self::ensureKernelShutdown();
        $client = $this->createClient();
        $client->followRedirects();
        $client->apiRequest('POST', '/oauth/v2/token', $params);
        $this->assertStatusCode(200, $client->getResponse());
        $response = json_decode($client->getResponse()->getContent(), true);
        return $response;
    }

    private function enableMfaForUser(): void {
        $now = time();
        $mfa = self::getContainer()->get(TotpMfa::class);
        $setup = $mfa->startSetup($this->user, $now);
        $code = OtpTotp::createFromSecret($setup['secret'], new NativeClock())->at($now);
        $this->assertTrue($mfa->activate($this->user, $code, $now));
    }

    public function testIssuingTokenBasedOnAuthCode() {
        $this->makeOAuthAuthorizeRequest();
        $response = $this->issueTokenBasedOnAuthCode();
        $this->assertArrayHasKey('access_token', $response);
        $this->assertArrayHasKey('refresh_token', $response);
        $this->assertArrayHasKey('scope', $response);
        $this->assertArrayHasKey('target_url', $response);
        $this->assertEquals('account_r offline_access', $response['scope']);
    }

    public function testLegacyBrowserAuthorizationAndTokenExchangePreserveS256Binding() {
        $verifier = str_repeat('legacy_verifier_', 4);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $browserClient = $this->makeOAuthAuthorizeRequest([
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);
        $authCodes = $this->getDoctrine()->getRepository(AuthCode::class)->findByClient($this->client);
        $this->assertCount(1, $authCodes, sprintf(
            'OAuth browser response: %d %s %s',
            $browserClient->getResponse()->getStatusCode(),
            json_decode($browserClient->getResponse()->getContent(), true)['redirectUrl'] ?? '',
            substr($browserClient->getResponse()->getContent(), 0, 3000)
        ));
        $this->assertSame($challenge, $authCodes[0]->getCodeChallenge());
        $this->assertSame('S256', $authCodes[0]->getCodeChallengeMethod());

        $response = $this->issueTokenBasedOnAuthCode($authCodes[0], ['code_verifier' => $verifier]);
        $this->assertArrayHasKey('access_token', $response);
    }

    public function testLocalS256AuthorizationCodeRejectsInvalidVerifiersAndReplay(): void {
        $verifier = str_repeat('legacy_verifier_', 4);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $browser = $this->makeOAuthAuthorizeRequest([
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);
        $this->assertStatusCode(200, $browser->getResponse());
        $result = json_decode($browser->getResponse()->getContent(), true);
        parse_str(parse_url($result['redirectUrl'], PHP_URL_QUERY), $query);
        $params = [
            'grant_type' => 'authorization_code',
            'client_id' => $this->client->getPublicId(),
            'client_secret' => $this->client->getSecret(),
            'redirect_uri' => 'https://unicorns.pl',
            'code' => $query['code'],
        ];
        foreach ([null, str_repeat('wrong_verifier_', 4), 'short'] as $invalidVerifier) {
            $tokenClient = $this->createInsulatedClient();
            $request = $params;
            if ($invalidVerifier !== null) {
                $request['code_verifier'] = $invalidVerifier;
            }
            $tokenClient->apiRequest('POST', '/oauth/v2/token', $request);
            $this->assertStatusCode(400, $tokenClient->getResponse());
            $this->assertSame('invalid_grant', json_decode($tokenClient->getResponse()->getContent(), true)['error']);
        }

        $params['code_verifier'] = $verifier;
        $tokenClient = $this->createInsulatedClient();
        $tokenClient->apiRequest('POST', '/oauth/v2/token', $params);
        $this->assertStatusCode(200, $tokenClient->getResponse());
        $this->assertArrayHasKey('access_token', json_decode($tokenClient->getResponse()->getContent(), true));

        $tokenClient = $this->createInsulatedClient();
        $tokenClient->apiRequest('POST', '/oauth/v2/token', $params);
        $this->assertStatusCode(400, $tokenClient->getResponse());
        $this->assertSame('invalid_grant', json_decode($tokenClient->getResponse()->getContent(), true)['error']);
    }

    public function testErrorWhenWrongSecret() {
        $this->makeOAuthAuthorizeRequest();
        $authCodes = $this->getDoctrine()->getRepository(AuthCode::class)->findByClient($this->client);
        $params = [
            'grant_type' => 'authorization_code',
            'client_id' => $this->client->getPublicId(),
            'client_secret' => $this->client->getSecret() . 'a',
            'redirect_uri' => 'https://unicorns.pl',
            'code' => $authCodes[0]->getToken(),
        ];
        $client = $this->createInsulatedClient();
        $client->followRedirects();
        $client->apiRequest('POST', '/oauth/v2/token', $params);
        $this->assertStatusCode(400, $client->getResponse());
    }

    public function testNotIssuingRefreshTokenIfOfflineAccessNotRequested() {
        $this->makeOAuthAuthorizeRequest(['scope' => 'account_r']);
        $response = $this->issueTokenBasedOnAuthCode();
        $this->assertArrayHasKey('access_token', $response);
        $this->assertArrayNotHasKey('refresh_token', $response);
        $this->assertArrayHasKey('scope', $response);
        $this->assertEquals('account_r', $response['scope']);
    }

    public function testCannotAskForTokenWithUnsupportedScope() {
        $this->makeOAuthAuthorizeRequest(['scope' => 'restapi']);
        $authCodes = $this->getDoctrine()->getRepository(AuthCode::class)->findByClient($this->client);
        $this->assertEmpty($authCodes);
    }

    public function testAutomaticallyGrantForAlreadyAuthorizedClients() {
        $this->makeOAuthAuthorizeRequest();
        $this->makeOAuthAuthorizeRequest([], ['grant' => false]);
        $authCodes = $this->getDoctrine()->getRepository(AuthCode::class)->findByClient($this->client);
        $this->assertCount(2, $authCodes);
    }

    public function testAutomaticallyGrantForAlreadyAuthorizedClientsIfRequestedLessScope() {
        $this->makeOAuthAuthorizeRequest();
        $this->makeOAuthAuthorizeRequest(['scope' => 'account_r'], ['grant' => false]);
        $authCodes = $this->getDoctrine()->getRepository(AuthCode::class)->findByClient($this->client);
        $this->assertCount(2, $authCodes);
    }

    public function testRequiredRegrantingForAlreadyAuthorizedClientsIfRequestedBiggerScope() {
        $this->makeOAuthAuthorizeRequest();
        $this->makeOAuthAuthorizeRequest(['scope' => 'account_rw'], ['grant' => false]);
        $authCodes = $this->getDoctrine()->getRepository(AuthCode::class)->findByClient($this->client);
        $this->assertCount(1, $authCodes);
    }

    public function testRegrantingMergesScopes() {
        $this->makeOAuthAuthorizeRequest();
        $this->makeOAuthAuthorizeRequest(['scope' => 'account_rw']);
        $authCodes = $this->getDoctrine()->getRepository(AuthCode::class)->findByClient($this->client);
        $this->assertCount(2, $authCodes);
        $token = $this->issueTokenBasedOnAuthCode($authCodes[1]);
        $this->assertEquals('account_rw account_r', $token['scope']);
        $user = $this->getEntityManager()->find(User::class, $this->user->getId());
        $this->assertCount(1, $user->getApiClientAuthorizations());
        $authorization = $user->getApiClientAuthorizations()[0];
        $this->assertEquals($this->client->getId(), $authorization->getApiClient()->getId());
        $this->assertEquals('account_r offline_access account_rw', $authorization->getScope());
    }

    public function testAccessingApiWithGivenToken() {
        $this->makeOAuthAuthorizeRequest(['scope' => 'account_r']);
        $response = $this->issueTokenBasedOnAuthCode();
        self::ensureKernelShutdown();
        $client = $this->createClient(
            ['debug' => false],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $response['access_token'], 'HTTPS' => true]
        );
        $client->followRedirects();
        $client->request('GET', '/api/users/current');
        $this->assertStatusCode(200, $client->getResponse());
        $client->request('GET', '/api/iodevices');
        $this->assertStatusCode(403, $client->getResponse());
        $client->request('GET', '/api/unicorns');
        $this->assertStatusCode(404, $client->getResponse());
    }

    public function testAccessingApiWithExpiredToken() {
        $this->makeOAuthAuthorizeRequest(['scope' => 'account_r']);
        $response = $this->issueTokenBasedOnAuthCode();
        $token = $this->getEntityManager()->find(AccessToken::class, 2);
        EntityUtils::setField($token, 'expiresAt', strtotime('-1hour'));
        $this->getEntityManager()->persist($token);
        $this->getEntityManager()->flush();
        $client = $this->createInsulatedClient(
            ['debug' => false],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $response['access_token'], 'HTTPS' => true]
        );
        $client->request('GET', '/api/users/current');
        $this->assertStatusCode(401, $client->getResponse());
    }

    public function testRefreshingToken() {
        $this->makeOAuthAuthorizeRequest(['scope' => 'account_r offline_access']);
        $response = $this->issueTokenBasedOnAuthCode();
        $params = [
            'grant_type' => 'refresh_token',
            'client_id' => $this->client->getPublicId(),
            'client_secret' => $this->client->getSecret(),
            'refresh_token' => $response['refresh_token'],
        ];
        $client = $this->createInsulatedClient();
        $client->followRedirects();
        $client->apiRequest('POST', '/oauth/v2/token', $params);
        $this->assertStatusCode(200, $client->getResponse());
        $refreshResponse = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('access_token', $refreshResponse);
        $this->assertArrayHasKey('refresh_token', $refreshResponse);
        return [$response['refresh_token'], $refreshResponse['refresh_token'], $refreshResponse['access_token']];
    }

    public function testCanRefreshTokenWithNewRefreshToken() {
        [, $newRefreshToken,] = $this->testRefreshingToken();
        $params = [
            'grant_type' => 'refresh_token',
            'client_id' => $this->client->getPublicId(),
            'client_secret' => $this->client->getSecret(),
            'refresh_token' => $newRefreshToken,
        ];
        $client = $this->createInsulatedClient();
        $client->followRedirects();
        $client->apiRequest('POST', '/oauth/v2/token', $params);
        $this->assertStatusCode(200, $client->getResponse());
    }

    /**
     * This test ensures that a used refresh token can be used again, if access token has not been used yet.
     */
    public function testCanRefreshTokenWithOldRefreshTokenIfAccessTokenHasNotBeenUsed() {
        [$oldRefreshToken, ,] = $this->testRefreshingToken();
        $params = [
            'grant_type' => 'refresh_token',
            'client_id' => $this->client->getPublicId(),
            'client_secret' => $this->client->getSecret(),
            'refresh_token' => $oldRefreshToken,
        ];
        $client = $this->createInsulatedClient();
        $client->followRedirects();
        $client->apiRequest('POST', '/oauth/v2/token', $params);
        $this->assertStatusCode(200, $client->getResponse());
    }

    private function useAnAccessToken(string $accessToken): void {
        $client = $this->createInsulatedClient(
            ['debug' => false],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $accessToken, 'HTTPS' => true]
        );
        $client->followRedirects();
        $client->request('GET', '/api/users/current');
        $this->assertStatusCode(200, $client->getResponse());
    }

    /**
     * This tests if the Refresh Token Rotation works. The old refresh token gets expired when the access token is used for the first time.
     * @see https://auth0.com/blog/refresh-tokens-what-are-they-and-when-to-use-them/#Refresh-Token-Rotation
     */
    public function testCantRefreshTokenWithUsedRefreshToken() {
        [$usedRefreshToken, , $accessToken] = $this->testRefreshingToken();
        $this->useAnAccessToken($accessToken);
        $params = [
            'grant_type' => 'refresh_token',
            'client_id' => $this->client->getPublicId(),
            'client_secret' => $this->client->getSecret(),
            'refresh_token' => $usedRefreshToken,
        ];
        $client = $this->createInsulatedClient();
        $client->followRedirects();
        $client->apiRequest('POST', '/oauth/v2/token', $params);
        $this->assertStatusCode(400, $client->getResponse());
        $this->useAnAccessToken($accessToken);
    }

    /**
     * This detects if the Refresh Token Reuse Detection works.
     * @see https://auth0.com/blog/refresh-tokens-what-are-they-and-when-to-use-them/#Refresh-Token-Automatic-Reuse-Detection
     */
    public function testCantRefreshTokenWithNewRefreshTokenIfOldRefreshTokenWasUsedIncorrectly() {
        $this->markTestSkipped('RTRD disabled for now.');
        [$oldRefreshToken, $newRefreshToken, $newAccessToken] = $this->testRefreshingToken();
        $params = [
            'grant_type' => 'refresh_token',
            'client_id' => $this->client->getPublicId(),
            'client_secret' => $this->client->getSecret(),
            'refresh_token' => $oldRefreshToken,
        ];
        $this->useAnAccessToken($newAccessToken);
        $client = $this->createInsulatedClient();
        $this->executeCommand('supla:clean:obsolete-oauth-tokens', $client); // ensure the expired refresh token is not removed immediately
        $client->followRedirects();
        $client->apiRequest('POST', '/oauth/v2/token', $params);
        $this->assertStatusCode(400, $client->getResponse());
        $params = [
            'grant_type' => 'refresh_token',
            'client_id' => $this->client->getPublicId(),
            'client_secret' => $this->client->getSecret(),
            'refresh_token' => $newRefreshToken,
        ];
        $client = $this->createInsulatedClient();
        $client->followRedirects();
        $client->apiRequest('POST', '/oauth/v2/token', $params);
        $this->assertStatusCode(400, $client->getResponse());
        $client = $this->createInsulatedClient(
            ['debug' => false],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $newAccessToken, 'HTTPS' => true]
        );
        $client->request('GET', '/api/users/current');
        $this->assertStatusCode(401, $client->getResponse());
    }

    public function testCannotRefreshTokenWhenAppIsUnauthorizedByUser() {
        $this->makeOAuthAuthorizeRequest(['scope' => 'offline_access']);
        $response = $this->issueTokenBasedOnAuthCode();
        $params = [
            'grant_type' => 'refresh_token',
            'client_id' => $this->client->getPublicId(),
            'client_secret' => $this->client->getSecret(),
            'refresh_token' => $response['refresh_token'],
        ];

        $webapp = $this->createAuthenticatedClient();
        $authorizationRepository = $this->getDoctrine()->getRepository(ApiClientAuthorization::class);
        $authorization = $authorizationRepository->findOneByUserAndApiClient($this->user, $this->client);
        $webapp->apiRequest('DELETE', '/api/oauth-authorized-clients/' . $authorization->getId());
        $this->assertStatusCode(204, $webapp->getResponse());

        $client = $this->createInsulatedClient();
        $client->followRedirects();
        $client->apiRequest('POST', '/oauth/v2/token', $params);
        $this->assertStatusCode('4XX', $client->getResponse());
    }

    public function testCannotAccessApiWithGivenTokenWhenAppIsUnauthorizedByUser() {
        $this->makeOAuthAuthorizeRequest(['scope' => 'account_r']);
        $response = $this->issueTokenBasedOnAuthCode();

        $webapp = $this->createAuthenticatedClient();
        $authorizationRepository = $this->getDoctrine()->getRepository(ApiClientAuthorization::class);
        $authorization = $authorizationRepository->findOneByUserAndApiClient($this->user, $this->client);
        $webapp->apiRequest('DELETE', '/api/oauth-authorized-clients/' . $authorization->getId());
        $this->assertStatusCode(204, $webapp->getResponse());

        $client = $this->createInsulatedClient(
            ['debug' => false],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $response['access_token'], 'HTTPS' => true]
        );
        $client->followRedirects();
        $client->request('GET', '/api/users/current');
        $this->assertStatusCode(401, $client->getResponse());
    }

    public function testEnablingMqttWhenMqttBrokerScopeGiven() {
        $this->assertFalse($this->user->isMqttBrokerEnabled());
        $this->makeOAuthAuthorizeRequest(['scope' => 'mqtt_broker'], [], false);
        $response = $this->issueTokenBasedOnAuthCode();
        $this->assertArrayHasKey('access_token', $response);
        $this->assertArrayNotHasKey('refresh_token', $response);
        $this->assertArrayHasKey('scope', $response);
        $this->assertEquals('mqtt_broker', $response['scope']);
        $this->user = $this->getEntityManager()->find(User::class, $this->user->getId());
        $this->assertTrue($this->user->isMqttBrokerEnabled());
        $this->assertSuplaCommandExecuted('USER-ON-MQTT-SETTINGS-CHANGED:' . $this->user->getId());
    }
}
