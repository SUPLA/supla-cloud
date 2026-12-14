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

use App\Entity\Main\AccessID;
use App\EventListener\UnavailableInMaintenance;
use App\Model\AccessIdManager;
use App\Model\ApiVersions;
use App\Model\Transactional;
use App\Repository\AccessIdRepository;
use App\Repository\ClientAppRepository;
use App\Repository\LocationRepository;
use App\Supla\SuplaServerAware;
use App\Utils\PasswordStrengthValidator;
use Assert\Assertion;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use OpenApi\Spec as OAS;
use Symfony\Component\Routing\Attribute\Route;

#[OAS\Schema(
    component: 'ActiveHoursDef',
    type: 'object',
    properties: [
        new OAS\Property(property: '1', schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer'))),
        new OAS\Property(property: '2', schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer'))),
        new OAS\Property(property: '3', schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer'))),
        new OAS\Property(property: '4', schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer'))),
        new OAS\Property(property: '5', schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer'))),
        new OAS\Property(property: '6', schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer'))),
        new OAS\Property(property: '7', schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer')))
    ]
)]
#[OAS\Schema(
    component: 'AccessIdentifier',
    type: 'object',
    description: 'Access Identifier object (AID).',
    properties: [
        'id' => new OAS\Schema(type: 'integer', description: 'Identifier'),
        'caption' => new OAS\Schema(type: 'string', description: 'Caption'),
        'enabled' => new OAS\Schema(type: 'boolean', description: '`true` if enabled'),
        'activeFrom' => new OAS\Schema(type: 'string', format: 'date-time'),
        'activeTo' => new OAS\Schema(type: 'string', format: 'date-time'),
        'activeHours' => new OAS\Schema(ref: '#/components/schemas/ActiveHoursDef'),
        'activeNow' => new OAS\Schema(type: 'boolean', description: '`true` if active now. Returned only if requested by the `include` parameter.'),
        'relationsCount' => new OAS\Schema(description: 'Counts of related entities.', properties: ['locations' => OAS\Type::Integer, 'clientApps' => OAS\Type::Integer]),
        'password' => new OAS\Schema(type: 'string', description: 'Location password (plain text). Returned only if requested by the `include` parameter.'),
        'locations' => new OAS\Schema(type: 'array', description: 'Array of locations, if requested by the `include` param', items: new OAS\Schema\Items(ref: '#/components/schemas/Location'))
    ]
)]
class AccessIDController extends RestController {
    use Transactional;
    use SuplaServerAware;

    /** @var AccessIdManager */
    private $accessIdManager;
    /** @var AccessIdRepository */
    private $accessIdRepository;

    public function __construct(AccessIdManager $accessIdManager, AccessIdRepository $accessIdRepository) {
        $this->accessIdManager = $accessIdManager;
        $this->accessIdRepository = $accessIdRepository;
    }

    /** @inheritDoc */
    protected function getDefaultAllowedSerializationGroups(Request $request): array {
        return [
            'locations', 'clientApps', 'password', 'activeNow',
            'locations' => 'accessId.locations',
            'clientApps' => 'accessId.clientApps',
            'activeNow' => 'accessId.activeNow',
        ];
    }

    protected function getAccessIDS() {
        $result = [];
        $user = $this->getUser();

        if ($user !== null) {
            foreach ($user->getAccessIDS() as $aid) {
                $locations = [];

                foreach ($aid->getLocations() as $location) {
                    $locations[] = $location->getId();
                }

                $result[] = [
                    'id' => $aid->getId(),
                    'password' => $aid->getPassword(),
                    'caption' => $aid->getCaption(),
                    'enabled' => $aid->getEnabled() === true ? true : false,
                    'locations' => $locations,
                ];
            }
        }

        return ['accessids' => $result];
    }

    #[IsGranted('ROLE_ACCESSIDS_R')]
    #[Route('/accessids', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/accessids', operationId: 'getAccessIdentifiers', summary: 'Get Access Identifiers', tags: ['Access Identifiers'])]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['locations', 'clientApps', 'password', 'activeNow']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/AccessIdentifier')))]
    public function getAccessidsAction(Request $request) {
        if (ApiVersions::V2_2()->isRequestedEqualOrGreaterThan($request)) {
            $accessIds = $this->accessIdRepository->findAllForUser($this->getUser());
            return $this->serializedView($accessIds, $request);
        } else {
            return $this->view($this->getAccessIDS(), Response::HTTP_OK);
        }
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_ACCESSIDS_R')"), subject: 'accessId')]
    #[Route('/accessids/{accessId}', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/accessids/{id}', operationId: 'getAccessIdentifier', summary: 'Get AID by ID', tags: ['Access Identifiers'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['locations', 'clientApps', 'password', 'activeNow']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/AccessIdentifier'))]
    public function getAccessidAction(Request $request, AccessID $accessId) {
        return $this->serializedView($accessId, $request, ['accessId.relationsCount']);
    }

    #[IsGranted('ROLE_ACCESSIDS_RW')]
    #[Route('/accessids', methods: ['POST'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Post(path: '/accessids', operationId: 'createAccessIdentifier', summary: 'Create a new Access Identifier', tags: ['Access Identifiers'])]
    #[OAS\Response(response: '201', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/AccessIdentifier'))]
    public function postAccessidAction(Request $request) {
        $user = $this->getUser();
        $accessIdCount = $user->getAccessIDS()->count();
        Assertion::lessThan($accessIdCount, $user->getLimitAid(), 'Access identifier limit has been exceeded'); // i18n
        $aid = $this->transactional(function (EntityManagerInterface $em) use ($request, $user) {
            $aid = $this->accessIdManager->createID($user);
            $em->persist($aid);
            return $aid;
        });
        if (ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            return $this->serializedView($aid, $request, ['location.relationsCount'], Response::HTTP_CREATED);
        } else {
            return $this->getAccessidAction($request, $aid);
        }
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_ACCESSIDS_RW')"), subject: 'accessId')]
    #[Route('/accessids/{accessId}', methods: ['DELETE'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Delete(path: '/accessids/{id}', operationId: 'deleteAccessIdentifier', summary: 'Delete the access identifier', tags: ['Access Identifiers'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '204', description: 'Success')]
    public function deleteAccessidAction(AccessID $accessId) {
        Assertion::greaterThan($this->getUser()->getAccessIDS()->count(), 1, 'You cannot delete your last access identifier.'); //i18n
        $result = $this->transactional(function (EntityManagerInterface $em) use ($accessId) {
            $em->remove($accessId);
            return new Response('', Response::HTTP_NO_CONTENT);
        });
        $this->suplaServer->reconnect();
        return $result;
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_ACCESSIDS_RW')"), subject: 'accessId')]
    #[Route('/accessids/{accessId}', methods: ['PUT'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Put(
        path: '/accessids/{id}',
        operationId: 'updateAccessIdentifier',
        summary: 'Update the access identifier',
        tags: ['Access Identifiers'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                properties: [
                    'enabled' => OAS\Type::Boolean,
                    'caption' => OAS\Type::String,
                    'password' => new OAS\Schema(type: 'string', description: 'Provide new password if you want to change it.'),
                    'activeFrom' => new OAS\Schema(type: 'string', format: 'date-time'),
                    'activeTo' => new OAS\Schema(type: 'string', format: 'date-time'),
                    'activeHours' => new OAS\Schema(ref: '#/components/schemas/ActiveHoursDef'),
                    'locationsIds' => new OAS\Schema(type: 'array', description: 'Location identifiers to assign to this AID.', items: new OAS\Schema\Items(type: 'integer')),
                    'clientAppsIds' => new OAS\Schema(
                        type: 'array',
                        description: 'Client Apps identifiers to assign to this Access Identifier. If client app is connected to any other AID, '
                                . 'it will be disconnected from the old one before assigning.',
                        items: new OAS\Schema\Items(type: 'integer')
                    )
                ]
            )
        )
    )]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/AccessIdentifier'))]
    public function putAccessidAction(
        Request $request,
        AccessID $accessId,
        LocationRepository $locationRepository,
        ClientAppRepository $clientAppRepository
    ) {
        $requestData = $request->request;
        if (($caption = $request->get('caption')) !== null) {
            Assertion::string($caption);
            $accessId->setCaption($caption);
        }
        if (($enabled = $request->get('enabled')) !== null) {
            Assertion::boolean($enabled);
            $accessId->setEnabled($enabled);
        }
        if ($requestData->has('activeFrom')) {
            $activeFrom = $requestData->get('activeFrom');
            if ($activeFrom) {
                Assertion::string($activeFrom);
                Assertion::integer(strtotime($activeFrom));
                $accessId->setActiveFrom(new \DateTime($activeFrom));
            } else {
                $accessId->setActiveFrom(null);
            }
        }
        if ($requestData->has('activeTo')) {
            $activeTo = $requestData->get('activeTo');
            if ($activeTo) {
                Assertion::string($activeTo);
                Assertion::integer(strtotime($activeTo));
                $accessId->setActiveTo(new \DateTime($activeTo));
            } else {
                $accessId->setActiveTo(null);
            }
        }
        if ($requestData->has('activeHours')) {
            $activeHours = $requestData->all()['activeHours'];
            if ($activeHours) {
                Assertion::isArray($activeHours);
                $accessId->setActiveHours($activeHours);
            } else {
                $accessId->setActiveHours(null);
            }
        }
        if (($newPassword = $request->get('password')) !== null) {
            Assertion::string($newPassword);
            PasswordStrengthValidator::create()
                ->minLength(8)
                ->maxLength(32)
                ->validate($newPassword);
            $accessId->setPassword($newPassword);
        }
        $this->transactional(function (EntityManagerInterface $em) use ($clientAppRepository, $locationRepository, $request, $accessId) {
            if (($locationsIds = $request->get('locationsIds')) !== null) {
                Assertion::isArray($locationsIds);
                Assertion::allInteger($locationsIds);
                $locations = array_map(function (int $locationId) use ($locationRepository) {
                    return $locationRepository->findForUser($this->getCurrentUser(), $locationId);
                }, $locationsIds);
                $accessId->updateLocations($locations);
                $em->persist($accessId);
            }
            if (($clientAppsIds = $request->get('clientAppsIds')) !== null) {
                Assertion::isArray($clientAppsIds);
                Assertion::allInteger($clientAppsIds);
                $clientApps = array_map(function (int $clientAppId) use ($clientAppRepository) {
                    return $clientAppRepository->findForUser($this->getCurrentUser(), $clientAppId);
                }, $clientAppsIds);
                foreach ($accessId->getClientApps() as $clientApp) {
                    $clientApp->setAccessId(null);
                    $em->persist($clientApp);
                }
                foreach ($clientApps as $clientApp) {
                    $clientApp->setAccessId($accessId);
                    $em->persist($clientApp);
                }
            }
            $em->persist($accessId);
        });
        $this->suplaServer->reconnect();
        return $this->getAccessidAction($request, $accessId->clearRelationsCount());
    }
}
