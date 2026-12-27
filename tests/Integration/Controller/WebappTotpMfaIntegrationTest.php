<?php

namespace App\Tests\Integration\Controller;

use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\TestMailerTransport;
use App\Tests\Integration\Traits\ResponseAssertions;
use App\Tests\Integration\Traits\SuplaApiHelper;
use App\Model\Mfa\TotpMfa;
use App\Model\Mfa\Totp as TotpModel;
use App\Message\Emails\WebappMfaEnabledEmailNotification;
use App\Entity\Main\User;
use App\Entity\EntityUtils;
use OTPHP\TOTP as OtpTotp;
use Symfony\Component\Clock\NativeClock;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Messenger\MessageBusInterface;
use App\Tests\Integration\Traits\TestTimeProvider;

class WebappTotpMfaIntegrationTest extends IntegrationTestCase {
    use SuplaApiHelper;
    use ResponseAssertions;

    private $user;

    protected function initializeDatabaseForTests() {
        $this->user = $this->createConfirmedUser();
    }

    public function testTotpSetupAndBothWebappTokenRoutesRequireSecondFactor(): void {
        $client = self::createClient([], ['HTTPS' => true]);
        $client->request('POST', '/api/webapp-tokens', ['username' => 'supler@supla.org', 'password' => 'supla123']);
        $initialToken = json_decode($client->getResponse()->getContent(), true);
        $this->assertStatusCode(200, $client->getResponse());

        $client->request('GET', '/api/webapp-mfa/totp/status', [], [], [
            'HTTPS' => true,
            'HTTP_AUTHORIZATION' => 'Bearer ' . $initialToken['download_token'],
        ]);
        $this->assertStatusCode(403, $client->getResponse());

        $client->request('POST', '/api/webapp-mfa/totp/setup', ['password' => 'supla123'], [], [
            'HTTPS' => true,
            'HTTP_AUTHORIZATION' => 'Bearer ' . $initialToken['access_token'],
        ]);
        $setup = json_decode($client->getResponse()->getContent(), true);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertArrayHasKey('otpauthUri', $setup);
        $validSetupCode = OtpTotp::createFromSecret($setup['secret'], new NativeClock())->now();
        $invalidSetupCode = $validSetupCode === '999999' ? '999998' : '999999';

        $client->request('POST', '/api/webapp-mfa/totp/confirm', [
            'password' => 'incorrect',
            'code' => $validSetupCode,
        ], [], [
            'HTTPS' => true,
            'HTTP_AUTHORIZATION' => 'Bearer ' . $initialToken['access_token'],
        ]);
        $this->assertStatusCode(401, $client->getResponse());

        $client->request('POST', '/api/webapp-mfa/totp/confirm', [
            'password' => 'supla123',
            'code' => $invalidSetupCode,
        ], [], [
            'HTTPS' => true,
            'HTTP_AUTHORIZATION' => 'Bearer ' . $initialToken['access_token'],
        ]);
        $this->assertStatusCode(400, $client->getResponse());

        $client->request('POST', '/api/webapp-mfa/totp/confirm', [
            'password' => 'supla123',
            'code' => $validSetupCode,
        ], [], [
            'HTTPS' => true,
            'HTTP_AUTHORIZATION' => 'Bearer ' . $initialToken['access_token'],
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $queuedEmails = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT body FROM supla_email_notifications'
        );
        $this->assertCount(1, $queuedEmails);
        $this->assertStringNotContainsString($setup['secret'], $queuedEmails[0]['body']);
        $this->flushMessagesQueue($client);
        $this->assertCount(1, TestMailerTransport::getMessages());
        $this->assertStringNotContainsString($setup['secret'], TestMailerTransport::getMessages()[0]->getTextBody());
        $disabledFeatureMfa = new TotpMfa(new TotpModel(), $this->getEntityManager(), 'unrelated-secret', 'dev');
        $this->assertFalse($disabledFeatureMfa->isAvailable());
        $this->getEntityManager()->clear();
        $protectedUser = $this->getEntityManager()->getRepository(User::class)->findOneBy(['email' => 'supler@supla.org']);
        $protectedDecision = $disabledFeatureMfa->issueToken(
            $protectedUser,
            false,
            null,
            null,
            time(),
            static fn() => true,
            static fn() => 'password-only-token'
        );
        $this->assertSame('mfa_required', $protectedDecision['kind']);
        $client->request('POST', '/api/webapp-mfa/totp/setup', ['password' => 'supla123'], [], [
            'HTTPS' => true,
            'HTTP_AUTHORIZATION' => 'Bearer ' . $initialToken['access_token'],
        ]);
        $this->assertStatusCode(409, $client->getResponse());

        $this->getEntityManager()->clear();
        $freshUserAfterActivation = $this->getEntityManager()
            ->getRepository(User::class)
            ->findOneBy(['email' => 'supler@supla.org']);
        $freshUserAfterActivation->setPreference('unrelated-preference', 'updated-after-mfa-activation');
        $this->getEntityManager()->flush();

        $now = time() + 30;
        TestTimeProvider::setTime($now);
        $authCode = OtpTotp::createFromSecret($setup['secret'], new NativeClock())->at($now);
        $client->request('POST', '/api/webapp-auth', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
        ]);
        $authChallenge = json_decode($client->getResponse()->getContent(), true);
        $this->assertStatusCode(202, $client->getResponse());
        $this->assertArrayNotHasKey('access_token', $authChallenge);
        $client->request('POST', '/api/webapp-auth', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
            'mfa_challenge' => $authChallenge['mfa_challenge'],
            'mfa_code' => $authCode,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertArrayHasKey('access_token', json_decode($client->getResponse()->getContent(), true));
        $client->request('POST', '/api/webapp-auth', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
            'mfa_challenge' => $authChallenge['mfa_challenge'],
            'mfa_code' => $authCode,
        ]);
        $this->assertStatusCode(401, $client->getResponse());
        $client->request('POST', '/api/webapp-auth', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
        ]);
        $replayChallenge = json_decode($client->getResponse()->getContent(), true);
        $this->assertStatusCode(202, $client->getResponse());
        $client->request('POST', '/api/webapp-auth', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
            'mfa_challenge' => $replayChallenge['mfa_challenge'],
            'mfa_code' => $authCode,
        ]);
        $this->assertStatusCode(401, $client->getResponse());

        $now += 30;
        TestTimeProvider::setTime($now);
        $client->request('POST', '/api/webapp-auth', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
        ]);
        $windowReplayChallenge = json_decode($client->getResponse()->getContent(), true);
        $this->assertStatusCode(202, $client->getResponse());
        $client->request('POST', '/api/webapp-auth', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
            'mfa_challenge' => $windowReplayChallenge['mfa_challenge'],
            'mfa_code' => $authCode,
        ]);
        $this->assertStatusCode(401, $client->getResponse());

        $this->getEntityManager()->clear();
        $freshUser = $this->getEntityManager()->getRepository(User::class)->findOneBy(['email' => 'supler@supla.org']);
        $this->assertNotNull($freshUser);
        $totpMfa = self::getContainer()->get(TotpMfa::class);
        $expiredChallenge = $totpMfa->createChallenge($freshUser, time() - 301);
        $now += 30;
        TestTimeProvider::setTime($now);
        $validCode = OtpTotp::createFromSecret($setup['secret'], new NativeClock())->at($now);
        $client->request('POST', '/api/webapp-tokens', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
            'mfa_challenge' => $expiredChallenge,
            'mfa_code' => $validCode,
        ]);
        $this->assertStatusCode(409, $client->getResponse());
        $expiredResponse = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame('mfa_challenge_expired', $expiredResponse['error']);
        $this->assertArrayNotHasKey('access_token', $expiredResponse);

        $client->request('POST', '/api/webapp-tokens', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
        ]);
        $tokenChallenge = json_decode($client->getResponse()->getContent(), true);
        $this->assertStatusCode(202, $client->getResponse());
        $client->request('POST', '/api/webapp-tokens', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
            'mfa_challenge' => $tokenChallenge['mfa_challenge'],
            'mfa_code' => $validCode,
        ]);
        $this->assertStatusCode(200, $client->getResponse());
        $this->assertArrayHasKey('access_token', json_decode($client->getResponse()->getContent(), true));

        for ($successfulLogin = 1; $successfulLogin < 6; ++$successfulLogin) {
            $now += 30;
            TestTimeProvider::setTime($now);
            $nextCode = OtpTotp::createFromSecret($setup['secret'], new NativeClock())->at($now);
            $client->request('POST', '/api/webapp-auth', [
                'username' => 'supler@supla.org',
                'password' => 'supla123',
            ]);
            $successChallenge = json_decode($client->getResponse()->getContent(), true);
            $this->assertStatusCode(202, $client->getResponse());
            $client->request('POST', '/api/webapp-auth', [
                'username' => 'supler@supla.org',
                'password' => 'supla123',
                'mfa_challenge' => $successChallenge['mfa_challenge'],
                'mfa_code' => $nextCode,
            ]);
            $this->assertStatusCode(200, $client->getResponse());
        }

        $client->request('POST', '/api/webapp-auth', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
        ]);
        $limitedChallenge = json_decode($client->getResponse()->getContent(), true)['mfa_challenge'];
        $this->assertStatusCode(202, $client->getResponse());
        $invalidCode = $validCode === '999999' ? '999998' : '999999';
        for ($attempt = 0; $attempt < 4; ++$attempt) {
            $client->request('POST', '/api/webapp-auth', [
                'username' => 'supler@supla.org',
                'password' => 'supla123',
                'mfa_challenge' => $limitedChallenge,
                'mfa_code' => $invalidCode,
            ]);
            $this->assertStatusCode(401, $client->getResponse());
        }
        $client->request('POST', '/api/webapp-auth', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
            'mfa_challenge' => $limitedChallenge,
            'mfa_code' => $invalidCode,
        ]);
        $this->assertStatusCode(429, $client->getResponse());
        $client->request('POST', '/api/webapp-auth', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
            'mfa_challenge' => $limitedChallenge,
            'mfa_code' => $validCode,
        ]);
        $this->assertStatusCode(429, $client->getResponse());

        $this->getEntityManager()->clear();
        $disabledUser = $this->getEntityManager()->getRepository(User::class)->findOneBy(['email' => 'supler@supla.org']);
        $disabledUser->setEnabled(false);
        $this->getEntityManager()->flush();
        $client->request('POST', '/api/webapp-tokens', [
            'username' => 'supler@supla.org',
            'password' => 'supla123',
        ]);
        $this->assertStatusCode(409, $client->getResponse());
        $this->assertArrayNotHasKey('mfa_required', json_decode($client->getResponse()->getContent(), true));
        TestTimeProvider::reset();
    }

    public function testLegacyApiCredentialsCannotBypassMfaButRemainCompatibleWithoutIt(): void {
        $user = $this->user;
        $compatUsername = 'api_' . $user->getId();
        EntityUtils::setField($user, 'oauthCompatUserName', $compatUsername);
        EntityUtils::setField($user, 'oauthCompatUserPassword', $user->getPassword());
        $user->setOAuthOldApiCompatEnabled();
        $this->getEntityManager()->flush();

        $client = self::createClient([], ['HTTPS' => true]);
        foreach (['/api/webapp-tokens', '/api/webapp-auth'] as $endpoint) {
            $client->request('POST', $endpoint, ['username' => $compatUsername, 'password' => 'supla123']);
            $this->assertStatusCode(200, $client->getResponse());
        }

        $mfa = self::getContainer()->get(TotpMfa::class);
        $now = time() + 90;
        $setup = $mfa->startSetup($user, $now);
        $code = OtpTotp::createFromSecret($setup['secret'], new NativeClock())->at($now);
        $this->assertTrue($mfa->activate($user, $code, $now));

        foreach (['/api/webapp-tokens', '/api/webapp-auth'] as $endpoint) {
            $client->request('POST', $endpoint, ['username' => $compatUsername, 'password' => 'supla123']);
            $this->assertSame(401, $client->getResponse()->getStatusCode());
            $body = json_decode($client->getResponse()->getContent(), true);
            $this->assertArrayNotHasKey('mfa_required', $body);
            $this->assertArrayNotHasKey('access_token', $body);
            $this->assertArrayNotHasKey('secret', $body);
        }

        $unrelatedUser = $this->createConfirmedUser('another-user@supla.org', 'other1234');
        foreach (['/api/webapp-tokens', '/api/webapp-auth'] as $endpoint) {
            $client->request('POST', $endpoint, [
                'username' => $unrelatedUser->getEmail(),
                'password' => 'other1234',
            ]);
            $this->assertSame(200, $client->getResponse()->getStatusCode());
        }
    }

    public function testMfaPasswordFailuresAreRateLimitedAcrossSetupAndConfirm(): void {
        $client = self::createClient([], ['HTTPS' => true]);
        $client->request('POST', '/api/webapp-tokens', ['username' => 'supler@supla.org', 'password' => 'supla123']);
        $token = json_decode($client->getResponse()->getContent(), true)['access_token'];
        $headers = ['HTTPS' => true, 'HTTP_AUTHORIZATION' => 'Bearer ' . $token];

        for ($attempt = 0; $attempt < 4; ++$attempt) {
            $client->request('POST', '/api/webapp-mfa/totp/setup', ['password' => 'wrong'], [], $headers);
            $this->assertSame(401, $client->getResponse()->getStatusCode());
        }
        $client->request('POST', '/api/webapp-mfa/totp/confirm', ['password' => 'wrong', 'code' => '000000'], [], $headers);
        $this->assertSame(429, $client->getResponse()->getStatusCode());
        $client->request('POST', '/api/webapp-mfa/totp/setup', ['password' => 'supla123'], [], $headers);
        $this->assertSame(429, $client->getResponse()->getStatusCode());
    }

    public function testSetupExpiryCanBeRestartedAndTokenIssueRunsInsideTheUserLock(): void {
        $mfa = self::getContainer()->get(TotpMfa::class);
        $now = time() + 120;
        $setup = $mfa->startSetup($this->user, $now);
        $oldCode = OtpTotp::createFromSecret($setup['secret'], new NativeClock())->at($now);
        $this->assertFalse($mfa->activate($this->user, $oldCode, $setup['expiresAt']));

        $restartedSetup = $mfa->startSetup($this->user, $setup['expiresAt']);
        $this->assertNotSame($setup['secret'], $restartedSetup['secret']);
        $this->assertGreaterThan($setup['expiresAt'], $restartedSetup['expiresAt']);

        $callbackRanInTransaction = false;
        $decision = $mfa->issueToken(
            $this->user,
            false,
            null,
            null,
            $now,
            static fn() => true,
            function () use (&$callbackRanInTransaction): string {
                $callbackRanInTransaction = $this->getEntityManager()->getConnection()->isTransactionActive();
                return 'token-issued-under-user-lock';
            }
        );
        $this->assertTrue($callbackRanInTransaction);
        $this->assertSame('issued', $decision['kind']);
        $this->assertSame('token-issued-under-user-lock', $decision['value']);

        $passwordCheckedInTransaction = false;
        $passwordStatus = $mfa->checkPasswordAttempt($this->user, $now, function () use (&$passwordCheckedInTransaction): bool {
            $passwordCheckedInTransaction = $this->getEntityManager()->getConnection()->isTransactionActive();
            return true;
        });
        $this->assertTrue($passwordCheckedInTransaction);
        $this->assertSame('valid', $passwordStatus);
    }

    public function testNotificationEnqueueFailureRollsBackActivationAndCanBeRetried(): void {
        $mfa = self::getContainer()->get(TotpMfa::class);
        $now = time() + 120;
        $setup = $mfa->startSetup($this->user, $now);
        $code = OtpTotp::createFromSecret($setup['secret'], new NativeClock())->at($now);
        $bus = self::getContainer()->get(MessageBusInterface::class);

        try {
            $mfa->activate($this->user, $code, $now, function () use ($bus): void {
                $bus->dispatch(new WebappMfaEnabledEmailNotification($this->user));
                throw new \RuntimeException('Simulated durable queue failure.');
            });
            $this->fail('The failed notification enqueue should abort activation.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated durable queue failure.', $exception->getMessage());
        }

        $this->getDoctrine()->resetManager();
        $user = $this->getEntityManager()->find(User::class, $this->user->getId());
        $mfa = self::getContainer()->get(TotpMfa::class);
        $this->assertFalse($mfa->isEnabled($user));
        $this->assertSame(0, (int)$this->getEntityManager()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM supla_email_notifications'
        ));
        $bus = self::getContainer()->get(MessageBusInterface::class);
        $this->assertTrue($mfa->activate(
            $user,
            $code,
            $now,
            fn() => $bus->dispatch(new WebappMfaEnabledEmailNotification($user))
        ));
        $this->assertTrue($mfa->isEnabled($user));
        $queued = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT body FROM supla_email_notifications'
        );
        $this->assertCount(1, $queued);
    }

    protected static function createClient(array $options = [], array $server = []): KernelBrowser {
        self::ensureKernelShutdown();
        return parent::createClient($options, $server);
    }
}
