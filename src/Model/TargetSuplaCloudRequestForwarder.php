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

namespace App\Model;

use App\Supla\SuplaBrokerHttpClient;
use Symfony\Component\HttpFoundation\Request;

class TargetSuplaCloudRequestForwarder {
    private SuplaBrokerHttpClient $brokerHttpClient;
    private RealClientIpResolver $clientIpResolver;
    private TrustedPeerDestinationSelector $trustedPeerDestinationSelector;

    /**
     * For the sake of tests.
     * @var callable|null
     */
    public static $requestExecutor;

    public function __construct(
        SuplaBrokerHttpClient $brokerHttpClient,
        RealClientIpResolver $clientIpResolver,
        TrustedPeerDestinationSelector $trustedPeerDestinationSelector
    ) {
        $this->brokerHttpClient = $brokerHttpClient;
        $this->clientIpResolver = $clientIpResolver;
        $this->trustedPeerDestinationSelector = $trustedPeerDestinationSelector;
    }

    public function issueWebappToken(
        TargetSuplaCloud $target,
        string $username,
        string $password,
        ?string $challenge = null,
        ?string $code = null
    ): array {
        $data = ['username' => $username, 'password' => $password];
        if ($challenge !== null) {
            $data['mfa_challenge'] = $challenge;
        }
        if ($code !== null) {
            $data['mfa_code'] = $code;
        }
        return $this->sendBrokerRequest($target, 'webapp-tokens', $data);
    }

    public function issueOAuthToken(TargetSuplaCloud $target, Request $request, array $mappedClientData): array {
        if ($request->getMethod() === 'POST') {
            $inputData = $request->request->all();
        } else {
            $inputData = $request->query->all();
        }
        $inputData = array_merge($inputData, [
            'client_id' => $mappedClientData['mappedClientId'],
            'client_secret' => $mappedClientData['secret'],
        ]);

        return $this->sendBrokerRequest($target, '/oauth/v2/token', $inputData);
    }

    /** Forward a fresh-password authorization request to its trusted owner. */
    public function authorizeOAuth(TargetSuplaCloud $target, array $authorizationData): array {
        return $this->sendBrokerRequest($target, '/api/internal/oauth/authorize', $authorizationData);
    }

    public function resetPasswordToken(TargetSuplaCloud $target, string $username): array {
        return $this->sendBrokerRequest($target, 'forgotten-password', ['email' => $username]);
    }

    public function resendActivationEmail(TargetSuplaCloud $target, string $username): array {
        return $this->sendBrokerRequest($target, 'register-resend', ['email' => $username]);
    }

    public function requestUserDeletion(TargetSuplaCloud $target, string $username, string $password): array {
        return $this->sendBrokerRequest($target, 'account-deletion', ['username' => $username, 'password' => $password], 'PUT');
    }

    public function getUserInfo(TargetSuplaCloud $target, string $username): array {
        return $this->sendBrokerRequest($target, 'user-info', ['username' => $username], 'PATCH');
    }

    public function registerUser(TargetSuplaCloud $target, Request $request): array {
        return $this->sendBrokerRequest($target, 'register', $request->request->all());
    }

    public function getInfo(TargetSuplaCloud $target, array $headers = []): ?array {
        [$response, $status] = $this->sendRequest($target, 'server-info', null, null, $headers);
        if ($status == 200) {
            return $response;
        } else {
            return null;
        }
    }

    /**
     * Probe a submitted origin only for private-cloud registration. This
     * narrow exception may read public server metadata, but does not establish
     * peer trust and never sends broker credentials.
     * @return array<string, mixed>|null
     */
    public function getRegistrationInfo(string $submittedOrigin): ?array {
        $origin = TargetSuplaCloud::canonicalOrigin($submittedOrigin);
        if (self::$requestExecutor) {
            [$response, $status] = (self::$requestExecutor)($origin, 'server-info', null);
        } else {
            $response = $this->brokerHttpClient->requestTrusted(
                $origin . '/api/v' . ApiVersions::V2_3 . '/server-info',
                null,
                $status
            );
        }
        return $status === 200 ? $response : null;
    }

    private function sendBrokerRequest(
        TargetSuplaCloud $target,
        string $apiEndpoint,
        ?array $data = null,
        ?string $method = null,
        array $headers = []
    ): array {
        return $this->sendRequest($target, $apiEndpoint, $data, $method, $headers, true);
    }

    private function sendRequest(
        TargetSuplaCloud $target,
        string $apiEndpoint,
        ?array $data = null,
        ?string $method = null,
        array $headers = [],
        bool $withBrokerToken = false
    ): array {
        $destination = $this->trustedPeerDestinationSelector->select($target);
        if (self::$requestExecutor) {
            return (self::$requestExecutor)($destination->getOrigin(), $apiEndpoint, $data);
        }
        if (!str_starts_with($apiEndpoint, '/')) {
            $apiEndpoint = '/api/v' . ApiVersions::V2_3 . '/' . $apiEndpoint;
        }
        if ($ip = $this->clientIpResolver->getRealIp()) {
            $headers['X-Real-Ip'] = $ip;
        }
        $fullUrl = $destination->getOrigin() . $apiEndpoint;
        if ($withBrokerToken) {
            $response = $this->brokerHttpClient->requestTrustedWithStoredToken(
                $fullUrl,
                $data,
                $responseStatus,
                $headers,
                $method,
                'SUPLA-Broker-Token'
            );
        } else {
            $response = $this->brokerHttpClient->requestTrusted($fullUrl, $data, $responseStatus, $headers, $method);
        }
        return [$response, $responseStatus];
    }
}
