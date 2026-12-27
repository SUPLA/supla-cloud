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

namespace App\Controller\Api;

use App\Auth\OAuthScope;
use App\Auth\SuplaOAuth2;
use App\Auth\SuplaOAuth2Authenticator;
use App\Auth\UserLoginAttemptListener;
use App\Auth\UserProvider;
use App\Enums\AuthenticationFailureReason;
use App\Model\Audit\FailedAuthAttemptsUserBlocker;
use App\Model\Mfa\TotpMfa;
use App\Model\TimeProvider;
use App\Model\TargetSuplaCloudRequestForwarder;
use App\Model\UserManager;
use App\Repository\ApiClientRepository;
use App\Repository\UserRepository;
use App\Supla\SuplaAutodiscover;
use Assert\Assertion;
use OAuth2\OAuth2;
use OAuth2\OAuth2ServerException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\DisabledException;
use Symfony\Component\Security\Core\Exception\LockedException;
use OpenApi\Spec as OAS;

/**
 * Idea of issuing tokens without client & secret taken from the gist: https://gist.github.com/johnpancoast/359bad0255cb50ccd6ab13e4ac18e4e8
 */
class TokenController extends RestController {
    /** @var SuplaOAuth2 */
    private $server;
    /** @var RouterInterface */
    private $router;
    /** @var ApiClientRepository */
    private $apiClientRepository;
    /** @var FailedAuthAttemptsUserBlocker */
    private $failedAuthAttemptsUserBlocker;
    /** @var SuplaAutodiscover */
    private $autodiscover;
    /** @var TargetSuplaCloudRequestForwarder */
    private $suplaCloudRequestForwarder;
    /** @var UserRepository */
    private $userRepository;
    private UserManager $userManager;
    private TotpMfa $totpMfa;
    private TimeProvider $timeProvider;
    private UserLoginAttemptListener $loginAttemptListener;
    private UserProvider $userProvider;

    public function __construct(
        SuplaOAuth2 $server,
        RouterInterface $router,
        ApiClientRepository $apiClientRepository,
        FailedAuthAttemptsUserBlocker $failedAuthAttemptsUserBlocker,
        SuplaAutodiscover $autodiscover,
        TokenStorageInterface $tokenStorage,
        TargetSuplaCloudRequestForwarder $suplaCloudRequestForwarder,
        UserRepository $userRepository,
        UserManager $userManager,
        TotpMfa $totpMfa,
        TimeProvider $timeProvider,
        UserLoginAttemptListener $loginAttemptListener,
        UserProvider $userProvider
    ) {
        $this->server = $server;
        $this->router = $router;
        $this->apiClientRepository = $apiClientRepository;
        $this->failedAuthAttemptsUserBlocker = $failedAuthAttemptsUserBlocker;
        $this->autodiscover = $autodiscover;
        $this->tokenStorage = $tokenStorage;
        $this->suplaCloudRequestForwarder = $suplaCloudRequestForwarder;
        $this->userRepository = $userRepository;
        $this->userManager = $userManager;
        $this->totpMfa = $totpMfa;
        $this->timeProvider = $timeProvider;
        $this->loginAttemptListener = $loginAttemptListener;
        $this->userProvider = $userProvider;
    }

    #[Route('/webapp-auth', methods: ['POST'])]
    public function webappAuthAction(Request $request) {
        $username = $request->get('username');
        $password = $request->get('password');
        if (!$username || !$password) {
            return $this->view(
                ['error' => OAuth2::ERROR_INVALID_GRANT, 'error_description' => 'Invalid username and password combination'],
                Response::HTTP_UNAUTHORIZED
            );
        }
        $server = $this->autodiscover->getAuthServerForUser($username);
        if ($server->isLocal()) {
            return $this->issueTokenForWebappAction($request);
        } else {
            $challenge = $request->get('mfa_challenge');
            $code = $request->get('mfa_code');
            [$response, $status] = $this->suplaCloudRequestForwarder->issueWebappToken(
                $server,
                $username,
                $password,
                is_string($challenge) ? $challenge : null,
                is_string($code) ? $code : null
            );
            return $this->view($response, $status);
        }
    }

    #[Route('webapp-tokens', methods: ['POST'])]
    public function issueTokenForWebappAction(Request $request) {
        $username = (string)$request->get('username', '');
        $user = null;
        try {
            $authenticatedUser = $this->userProvider->loadUserByIdentifier($username);
            if ($authenticatedUser instanceof \App\Entity\Main\User) {
                $user = $authenticatedUser;
            }
        } catch (LockedException) {
            $this->loginAttemptListener->onAuthenticationFailure($username, AuthenticationFailureReason::BLOCKED());
            return $this->view(
                ['error' => 'locked', 'error_description' => 'Your account has been blocked for a while.'],
                Response::HTTP_TOO_MANY_REQUESTS
            );
        } catch (DisabledException) {
            $this->loginAttemptListener->onAuthenticationFailure($username, AuthenticationFailureReason::DISABLED());
            return $this->view(
                ['error' => 'disabled', 'error_description' => 'Your account has not been confirmed.'],
                Response::HTTP_CONFLICT
            );
        } catch (\Symfony\Component\Security\Core\Exception\UserNotFoundException) {
            // Preserve OAuth's normal invalid-credentials response.
        }
        if ($user) {
            $password = (string)$request->get('password', '');
            $challenge = $request->get('mfa_challenge');
            $code = $request->get('mfa_code');
            if (($challenge !== null && !is_string($challenge)) || ($code !== null && !is_string($code))) {
                return $this->view(['error' => 'invalid_mfa_code'], Response::HTTP_UNAUTHORIZED);
            }
            $decision = $this->totpMfa->issueToken(
                $user,
                preg_match('/^api_[0-9]+$/', $username) === 1,
                is_string($challenge) ? $challenge : null,
                is_string($code) ? $code : null,
                $this->timeProvider->getTimestamp(),
                fn() => $this->userManager->isPasswordValid($user, $password),
                fn() => $this->grantWebappToken($request)
            );
            if ($decision['kind'] === 'issued') {
                return $decision['value'];
            }
            if ($decision['kind'] === 'mfa_required') {
                return $this->view([
                    'mfa_required' => true,
                    'mfa_challenge' => $decision['challenge'],
                ], Response::HTTP_ACCEPTED);
            }
            if ($decision['kind'] === 'challenge_expired') {
                return $this->view(['error' => 'mfa_challenge_expired'], Response::HTTP_CONFLICT);
            }
            if ($decision['kind'] === 'protected_unavailable') {
                return $this->view(['error' => 'mfa_temporarily_unavailable'], Response::HTTP_SERVICE_UNAVAILABLE);
            }
            if ($decision['kind'] === 'blocked') {
                return $this->view(
                    ['error' => 'locked', 'error_description' => 'Your account has been blocked for a while.'],
                    Response::HTTP_TOO_MANY_REQUESTS
                );
            }
            if ($decision['kind'] === 'bad_password') {
                $this->loginAttemptListener->onAuthenticationFailure(
                    $username,
                    AuthenticationFailureReason::BAD_CREDENTIALS()
                );
                return $this->view(
                    ['error' => OAuth2::ERROR_INVALID_GRANT, 'error_description' => 'Invalid username and password combination'],
                    Response::HTTP_UNAUTHORIZED
                );
            }
            return $this->view(['error' => OAuth2::ERROR_INVALID_GRANT], Response::HTTP_UNAUTHORIZED);
        }
        return $this->grantWebappToken($request);
    }

    private function grantWebappToken(Request $request) {
        $webappClient = $this->apiClientRepository->getWebappClient();
        $grantType = $request->get('grant_type', 'password');
        $requestData = [
            'client_id' => $webappClient->getPublicId(),
            'client_secret' => $webappClient->getSecret(),
            'grant_type' => $grantType,
            'scope' => (string)OAuthScope::getScopeForWebappToken(),
        ];
        $requestData = array_merge($requestData, [
            'username' => $request->get('username'),
            'password' => $request->get('password'),
        ]);
        Assertion::notBlank($requestData['username'], 'Please enter a valid email address'); // i18n
        Assertion::notEmpty($requestData['password'], 'The password should be 8 or more characters.'); // i18n
        $tokenRequest = Request::create($this->router->generate('fos_oauth_server_token'), 'POST', $requestData);
        try {
            return $this->server->grantAccessToken($tokenRequest);
        } catch (OAuth2ServerException $e) {
            $username = $request->get('username');
            $user = $this->userRepository->findOneByEmail($username);
            if ($username && $this->failedAuthAttemptsUserBlocker->isAuthenticationFailureLimitExceeded($username)) {
                return $this->view(
                    ['error' => 'locked', 'error_description' => 'Your account has been blocked for a while.'],
                    Response::HTTP_TOO_MANY_REQUESTS
                );
            } elseif ($user && !$user->isEnabled()) {
                return $this->view(
                    ['error' => 'disabled', 'error_description' => 'Your account has not been confirmed.'],
                    Response::HTTP_CONFLICT
                );
            } else {
                return $e->getHttpResponse()->setStatusCode(401);
            }
        }
    }

    #[Route('/token-info', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/token-info', operationId: 'getTokenInfo', summary: 'Returns information about used access token', tags: ['Server'])]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(properties: ['userShortUniqueId' => OAS\Type::String, 'scope' => OAS\Type::String, 'expiresAt' => OAS\Type::Integer]))]
    public function tokenInfoAction(Request $request) {
        $accessToken = $request->attributes->get(SuplaOAuth2Authenticator::REQUEST_ATTRIBUTE_ACCESS_TOKEN);
        return $this->view([
            'userShortUniqueId' => $this->getUser()->getShortUniqueId(),
            'scope' => $accessToken->getScope(),
            'expiresAt' => $accessToken->getExpiresAt(),
        ]);
    }
}
