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

namespace App\Controller\OAuth;

use App\Auth\ForwardRequestToTargetCloudException;
use App\Entity\Main\User;
use App\Model\Mfa\TotpMfa;
use App\Model\TargetSuplaCloudRequestForwarder;
use App\Auth\UserProvider;
use FOS\OAuthServerBundle\Controller\TokenController;
use OAuth2\OAuth2;
use OAuth2\OAuth2ServerException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use OpenApi\Spec as OAS;

#[OAS\Components]
class BrokerTokenController extends TokenController {
    /** @var TargetSuplaCloudRequestForwarder */
    private $suplaCloudRequestForwarder;
    private TotpMfa $totpMfa;
    private UserProvider $userProvider;

    public function __construct(
        OAuth2 $server,
        TargetSuplaCloudRequestForwarder $suplaCloudRequestForwarder,
        TotpMfa $totpMfa,
        UserProvider $userProvider
    ) {
        parent::__construct($server);
        $this->suplaCloudRequestForwarder = $suplaCloudRequestForwarder;
        $this->totpMfa = $totpMfa;
        $this->userProvider = $userProvider;
    }

    #[Route('/oauth/v2/token', name: 'fos_oauth_server_token', methods: ['GET', 'POST'])]
    #[Route('/api/{version}/oauth/v2/token', methods: ['GET', 'POST'])]
    #[Route('/api/oauth/v2/token', methods: ['GET', 'POST'])]
    #[OAS\Schema(
        component: 'AccessTokenRequestBody',
        required: ['grant_type', 'client_id', 'client_secret'],
        properties: [
            'grant_type' => new OAS\Schema(type: 'string', enum: ['authorization_code', 'refresh_token']),
            'client_id' => OAS\Type::String,
            'client_secret' => OAS\Type::String,
            'redirect_uri' => OAS\Type::String,
            'code' => OAS\Type::String,
            'refresh_token' => OAS\Type::String,
        ]
    )]
    #[OAS\Operation\Post(
        path: '/oauth/v2/token',
        operationId: 'issueAccessToken',
        summary: 'Issues an access token based on authorization_code or refresh_token.',
        security: [],
        tags: ['OAuth'],
        requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(ref: '#/components/schemas/AccessTokenRequestBody')),
        responses: [
            new OAS\Response(
                response: '200',
                description: 'Success',
                content: new OAS\MediaType\Json(
                    properties: [
                        'access_token' => OAS\Type::String,
                        'expires_in' => OAS\Type::Integer,
                        'token_type' => new OAS\Schema(type: 'string', enum: ['bearer']),
                        'scope' => OAS\Type::String,
                        'refresh_token' => OAS\Type::String,
                        'target_url' => OAS\Type::String,
                    ]
                )
            ),
        ]
    )]
    public function tokenAction(Request $request): Response {
        if ($request->query->has('code_verifier')) {
            return (new OAuth2ServerException((string)Response::HTTP_BAD_REQUEST, OAuth2::ERROR_INVALID_REQUEST))
                ->getHttpResponse();
        }

        try {
            $parameters = $this->getOAuthParameters($request);
            if (($parameters['grant_type'] ?? null) === 'password') {
                try {
                    $username = $parameters['username'] ?? null;
                    $user = $this->userProvider->loadUserByIdentifier(is_string($username) ? $username : '');
                } catch (AuthenticationException $e) {
                    return parent::tokenAction($request);
                }
                if ($user instanceof User) {
                    $decision = $this->totpMfa->issuePasswordGrant(
                        $user,
                        fn() => parent::tokenAction($request)
                    );
                    if ($decision['kind'] === 'mfa_required') {
                        return new JsonResponse(['error' => OAuth2::ERROR_INVALID_GRANT], Response::HTTP_UNAUTHORIZED);
                    }
                    return $decision['value'];
                }
            }
            return parent::tokenAction($request);
        } catch (ForwardRequestToTargetCloudException $e) {
            $targetCloud = $e->getTargetCloud();
            [$resp, $status] = $this->suplaCloudRequestForwarder->issueOAuthToken($targetCloud, $request, $e->getMappedClientData());
            return new Response(is_array($resp) ? json_encode($resp) : $resp, $status);
        }
    }

    /**
     * Keep MFA guard inputs aligned with OAuth2::grantAccessToken(): POST uses
     * form parameters only, while GET uses query parameters only.
     */
    private function getOAuthParameters(Request $request): array {
        return $request->isMethod('POST') ? $request->request->all() : $request->query->all();
    }
}
