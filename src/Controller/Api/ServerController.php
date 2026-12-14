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

use App\Auth\OAuthAuthorizationApi;
use App\Model\ApiVersions;
use App\Model\RealClientIpResolver;
use App\Supla\SuplaServerAware;
use App\Twig\FrontendConfig;
use DateTime;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use OpenApi\Spec as OAS;
use Symfony\Component\Routing\Attribute\Route;

class ServerController extends RestController {
    use SuplaServerAware;

    /** @var string */
    private $suplaVersion;
    /** @var string */
    private $suplaVersionFull;
    /** @var bool */
    private $actAsBrokerCloud;
    /** @var string */
    private $suplaServerHost;
    /** @var FrontendConfig */
    private $frontendConfig;

    public function __construct(
        FrontendConfig $frontendConfig,
        string $suplaServerHost,
        string $suplaVersion,
        string $suplaVersionFull,
        bool $actAsBrokerCloud
    ) {
        $this->frontendConfig = $frontendConfig;
        $this->suplaServerHost = $suplaServerHost;
        $this->suplaVersion = $suplaVersion;
        $this->actAsBrokerCloud = $actAsBrokerCloud;
        $this->suplaVersionFull = $suplaVersionFull;
    }

    #[Route('/server-info', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/server-info', operationId: 'getServerInfo', summary: 'Get the server info', security: [], tags: ['Server'])]
    #[OAS\Response(
        response: '200',
        description: 'Success',
        content: new OAS\MediaType\Json(
            properties: [
                        'address' => new OAS\Schema(type: 'string', description: 'SUPLA Server address (to be used in smartphones)'),
                        'time' => new OAS\Schema(type: 'string', format: 'date-time', description: 'Current server time'),
                        'timezone' => new OAS\Schema(properties: ['name' => new OAS\Schema(type: 'string', example: 'UTC'), 'offset' => OAS\Type::Integer]),
                        'authenticated' => OAS\Type::Boolean,
                        'cloudVersion' => OAS\Type::String,
                        'cloudVersionFull' => OAS\Type::String,
                        'apiVersion' => OAS\Type::String,
                        'serverStatus' => new OAS\Schema(type: 'string', description: 'SUPLA Server status'),
                        'supportedApiVersions' => new OAS\Schema(type: 'array', example: ['2.1.0', '2.2.0', '2.3.0'], items: new OAS\Schema\Items(type: 'string')),
                        'oauthAuthorizationApiVersion' => new OAS\Schema(type: 'integer', description: 'Version of the internal OAuth authorization API implemented by this instance'),
                        'config' => new OAS\Schema(type: 'object', description: 'Configuration options for frontend webapp')
                    ]
        )
    )]
    public function getServerInfoAction(Request $request, RealClientIpResolver $clientIpResolver, string $appEnv) {
        $dt = new DateTime();
        $result = [
            'address' => $this->suplaServerHost,
            'time' => $dt,
            'timezone' => [
                'name' => $dt->getTimezone()->getName(),
                'offset' => $dt->getOffset(),
            ],
            // Advertised on every API version: this is a fact about the
            // running build (it implements the internal OAuth authorization
            // contract), not about the requested API version.
            'oauthAuthorizationApiVersion' => OAuthAuthorizationApi::VERSION,
        ];
        if (ApiVersions::V2_2()->isRequestedEqualOrGreaterThan($request)) {
            $user = $this->getUser();
            $result['authenticated'] = !!$user;
            if ($user) { // TODO if has read user access
                $result['username'] = $user->getUsername();
            }
            $result['cloudVersion'] = $this->suplaVersion;
            $result['cloudVersionFull'] = $this->suplaVersionFull;
            $result['apiVersion'] = ApiVersions::fromRequest($request)->getValue();
            $result['supportedApiVersions'] = array_values(array_unique(ApiVersions::toArray()));
            if ($appEnv !== 'prod') {
                $result['env'] = $appEnv;
            }
            if ($this->actAsBrokerCloud) {
                $result['broker'] = true;
            }
            if ($request->headers->has('X-Cloud-Version')) {
                $result ['debug'] = [
                    'requestIp' => $request->getClientIp(),
                    'realIp' => $clientIpResolver->getRealIp(),
                    'headers' => iterator_to_array($request->headers->getIterator()),
                ];
            }
            $result['config'] = $this->frontendConfig->getConfig();
        } else {
            $result = ['data' => $result];
        }
        if (ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            $result['serverStatus'] = $this->suplaServer->getServerStatus();
        }
        return $this->view($result, Response::HTTP_OK);
    }

    #[Route('/server-status', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/server-status', operationId: 'getSuplaServerStatus', summary: 'Get the SUPLA Server status', security: [], tags: ['Server'])]
    #[OAS\Response(response: '200', description: 'Supla Server is alive', content: new OAS\MediaType\Json(properties: ['status' => new OAS\Schema(type: 'string', example: 'OK')]))]
    #[OAS\Response(response: '503', description: 'Supla Server is down', content: new OAS\MediaType\Json(properties: ['status' => OAS\Type::String]))]
    public function getServerStatusAction() {
        $serverStatus = $this->suplaServer->getServerStatus();
        $responseStatus = $serverStatus === 'OK' ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE;
        return $this->view(['status' => $serverStatus], $responseStatus);
    }
}
