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

use App\Entity\Main\ClientApp;
use App\EventListener\UnavailableInMaintenance;
use App\Model\ApiVersions;
use App\Model\Transactional;
use App\Supla\SuplaServerAware;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use OpenApi\Spec as OAS;
use Symfony\Component\Routing\Attribute\Route;

#[OAS\Schema(
    component: 'ClientApp',
    type: 'object',
    properties: [
        'id' => new OAS\Schema(type: 'integer', description: 'Identifier'),
        'name' => new OAS\Schema(type: 'string', description: 'Name from the device'),
        'caption' => new OAS\Schema(type: 'string', description: 'Caption set by the user'),
        'enabled' => OAS\Type::Boolean,
        'connected' => new OAS\Schema(type: 'boolean', description: 'Whether the app is connected now or not, sent only if requested by the `include` param'),
        'lastAccessDate' => new OAS\Schema(type: 'string', format: 'date-time'),
        'lastAccessIpv4' => new OAS\Schema(type: 'string', format: 'ipv4'),
        'regDate' => new OAS\Schema(type: 'string', format: 'date-time'),
        'regIpv4' => new OAS\Schema(type: 'string', format: 'ipv4'),
        'softwareVersion' => OAS\Type::String,
        'protocolVersion' => OAS\Type::Integer,
        'accessIdId' => OAS\Type::Integer,
        'accessId' => new OAS\Schema(description: 'Access identifier, if requested by the `include` param', ref: '#/components/schemas/AccessIdentifier')
    ]
)]
class ClientAppController extends RestController {
    use Transactional;
    use SuplaServerAware;

    protected function getDefaultAllowedSerializationGroups(Request $request): array {
        return [
            'accessId', 'connected',
            'accessId' => 'clientApp.accessId',
        ];
    }

    #[IsGranted('ROLE_CLIENTAPPS_R')]
    #[Route('/client-apps', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/client-apps', operationId: 'getClientApps', summary: 'Get Client Apps', tags: ['Client Apps'])]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['accessId', 'connected']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ClientApp')))]
    public function getClientAppsAction(Request $request) {
        $clientApps = $this->getUser()->getClientApps();
        $view = $this->serializedView($clientApps, $request);
        if (ApiVersions::V2_3()->isRequestedEqualOrGreaterThan($request)) {
            $view->setHeader('X-Total-Count', count($clientApps));
        }
        return $view;
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CLIENTAPPS_RW')"), subject: 'clientApp')]
    #[Route('/client-apps/{clientApp}', methods: ['PUT'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Put(
        path: '/client-apps/{id}',
        operationId: 'updateClientApp',
        summary: 'Update the client app',
        tags: ['Client Apps'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(properties: ['accessIdId' => new OAS\Schema(type: 'integer', nullable: true), 'caption' => new OAS\Schema(type: 'string', nullable: true), 'enabled' => new OAS\Schema(type: 'boolean', nullable: true)])
        )
    )]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '201', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/ClientApp'))]
    public function putClientAppAction(Request $request, ClientApp $clientApp) {
        return $this->transactional(function (EntityManagerInterface $entityManager) use ($clientApp, $request) {
            $data = $request->request->all();
            $clientApp->setCaption($data['caption'] ?? '');
            $reloadClient = false;
            $desiredEnabled = $data['enabled'] ?? false;
            if ($desiredEnabled != $clientApp->getEnabled()) {
                $reloadClient = true;
                $clientApp->setEnabled($desiredEnabled);
            }
            $desiredAccessId = $data['accessIdId'] ?? 0;
            if ($desiredAccessId && (!$clientApp->getAccessId() || $clientApp->getAccessId()->getId() != $desiredAccessId)) {
                $reloadClient = true;
                foreach ($this->getUser()->getAccessIDS() as $accessID) {
                    if ($accessID->getId() == $desiredAccessId) {
                        $clientApp->setAccessId($accessID);
                        break;
                    }
                }
            }
            $entityManager->persist($clientApp);
            if ($reloadClient) {
                $this->suplaServer->clientReconnect($clientApp);
            }
            return $this->serializedView($clientApp, $request, ['accessId']);
        });
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CLIENTAPPS_RW')"), subject: 'clientApp')]
    #[Route('/client-apps/{clientApp}', methods: ['DELETE'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Delete(path: '/client-apps/{id}', operationId: 'deleteClientApp', summary: 'Delete the client app', tags: ['Client Apps'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '204', description: 'Success')]
    public function deleteClientAppAction(ClientApp $clientApp): Response {
        return $this->transactional(function (EntityManagerInterface $entityManager) use ($clientApp) {
            $entityManager->remove($clientApp);
            $this->suplaServer->clientReconnect($clientApp);
            return new Response('', Response::HTTP_NO_CONTENT);
        });
    }
}
