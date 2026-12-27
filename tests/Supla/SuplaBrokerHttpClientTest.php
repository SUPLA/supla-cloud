<?php

namespace App\Tests\Supla;

use App\Enums\InstanceSettings;
use App\Exception\ApiException;
use App\Repository\SettingsStringRepository;
use App\Supla\SuplaBrokerHttpClient;
use App\Supla\SuplaHttpClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SuplaBrokerHttpClientTest extends TestCase {
    public function testPlainRequestDoesNotReadOrSendStoredToken(): void {
        $settings = $this->createMock(SettingsStringRepository::class);
        $settings->expects($this->never())->method('hasValue');
        $httpClient = $this->createMock(SuplaHttpClient::class);
        $httpClient->expects($this->once())
            ->method('request')
            ->willReturnCallback(function ($url, $method, $payload, $headers) {
                $this->assertArrayNotHasKey('SUPLA-Broker-Token', $headers);
                return [true, '{}', 200];
            });

        $client = new SuplaBrokerHttpClient($httpClient, $settings, $this->createMock(LoggerInterface::class));
        $client->request('https://private.example/server-info', null, $status);
    }

    public function testStoredTokenIsAddedOnlyByExplicitMethod(): void {
        $settings = $this->createMock(SettingsStringRepository::class);
        $settings->method('hasValue')->with(InstanceSettings::TARGET_TOKEN)->willReturn(true);
        $settings->method('getValue')->with(InstanceSettings::TARGET_TOKEN)->willReturn('registration-token');
        $httpClient = $this->createMock(SuplaHttpClient::class);
        $httpClient->expects($this->once())
            ->method('request')
            ->willReturnCallback(function ($url, $method, $payload, $headers) {
                $this->assertSame('Bearer registration-token', $headers['SUPLA-Broker-Token']);
                return [true, '{}', 200];
            });

        $client = new SuplaBrokerHttpClient($httpClient, $settings, $this->createMock(LoggerInterface::class));
        $client->requestWithStoredToken('https://broker.example/api', null, $status, [], null, 'SUPLA-Broker-Token');
    }

    public function testTrustedRequestEnablesPeerTransportProtections(): void {
        $settings = $this->createMock(SettingsStringRepository::class);
        $httpClient = $this->createMock(SuplaHttpClient::class);
        $httpClient->expects($this->once())
            ->method('request')
            ->willReturnCallback(function ($url, $method, $payload, $headers, $trustedPeer) {
                $this->assertSame('https://target.example/api', $url);
                $this->assertTrue($trustedPeer);
                return [true, '{}', 200];
            });

        $client = new SuplaBrokerHttpClient($httpClient, $settings, $this->createMock(LoggerInterface::class));
        $client->requestTrusted('https://target.example/api', null, $status);
    }

    public function testTrustedRequestRejectsRedirectResponse(): void {
        $settings = $this->createMock(SettingsStringRepository::class);
        $httpClient = $this->createMock(SuplaHttpClient::class);
        $httpClient->method('request')->willReturn([true, '{}', 302]);
        $client = new SuplaBrokerHttpClient($httpClient, $settings, $this->createMock(LoggerInterface::class));

        $this->expectException(ApiException::class);
        $client->requestTrusted('https://target.example/api', null, $status);
    }

    public function testOAuthTokenRequestRedactsVerifierAndTokenResponseFromLogs(): void {
        $settings = $this->createMock(SettingsStringRepository::class);
        $httpClient = $this->createMock(SuplaHttpClient::class);
        $httpClient->expects($this->once())
            ->method('request')
            ->willReturn([true, '{"access_token":"issued-token","refresh_token":"issued-refresh"}', 200]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('debug')
            ->with('HTTP Request', $this->callback(function (array $context): bool {
                $this->assertSame('[redacted]', $context['payload']);
                $this->assertSame('[redacted]', $context['response']);
                $this->assertStringNotContainsString('secret-verifier', json_encode($context));
                $this->assertStringNotContainsString('issued-token', json_encode($context));
                return true;
            }));

        $client = new SuplaBrokerHttpClient($httpClient, $settings, $logger);
        $client->requestTrustedWithStoredToken(
            'https://target.example/oauth/v2/token',
            ['grant_type' => 'authorization_code', 'code_verifier' => 'secret-verifier'],
            $status,
            [],
            'POST',
            'SUPLA-Broker-Token'
        );
    }

    public function testWebappTokenErrorResponseRedactsPasswordAndMfaCodeFromLogs(): void {
        $httpClient = $this->createMock(SuplaHttpClient::class);
        $httpClient->method('request')
            ->willReturn([true, '{"error":"invalid_mfa_code","mfa_code":"123456"}', 401]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('notice')
            ->with('HTTP Request with error response', $this->callback(function (array $context): bool {
                $this->assertSame('[redacted]', $context['payload']);
                $this->assertSame('[redacted]', $context['response']);
                $this->assertStringNotContainsString('password-secret', json_encode($context));
                $this->assertStringNotContainsString('123456', json_encode($context));
                return true;
            }));

        $client = new SuplaBrokerHttpClient(
            $httpClient,
            $this->createMock(SettingsStringRepository::class),
            $logger
        );
        $client->requestTrustedWithStoredToken(
            'https://target.example/api/v2.3.0/webapp-tokens',
            ['username' => 'user@example.com', 'password' => 'password-secret', 'mfa_code' => '123456'],
            $status,
            [],
            'POST',
            'SUPLA-Broker-Token'
        );
    }

    public function testWebappTokenTransportExceptionDoesNotExposePayloadOrExceptionMessage(): void {
        $httpClient = $this->createMock(SuplaHttpClient::class);
        $httpClient->method('request')
            ->willThrowException(new \RuntimeException('Transport failed for password-secret and mfa_code 123456'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with('Target service does not respond.', $this->callback(function (array $context): bool {
                $this->assertSame('[redacted]', $context['payload']);
                $this->assertSame('[unavailable]', $context['response']);
                $this->assertArrayNotHasKey('exception', $context);
                $this->assertStringNotContainsString('password-secret', json_encode($context));
                $this->assertStringNotContainsString('123456', json_encode($context));
                return true;
            }));
        $client = new SuplaBrokerHttpClient(
            $httpClient,
            $this->createMock(SettingsStringRepository::class),
            $logger
        );

        $this->expectException(ApiException::class);
        $client->requestTrustedWithStoredToken(
            'https://target.example/api/v2.3.0/webapp-tokens',
            ['username' => 'user@example.com', 'password' => 'password-secret', 'mfa_code' => '123456'],
            $status,
            [],
            'POST',
            'SUPLA-Broker-Token'
        );
    }
}
