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

use App\Entity\EntityUtils;
use App\Entity\Main\Location;
use App\EventListener\UnavailableInMaintenance;
use App\Exception\ApiException;
use App\Model\ApiVersions;
use App\Model\LocationManager;
use App\Model\Transactional;
use App\Repository\LocationRepository;
use App\Serialization\RequestFiller\LocationRequestFiller;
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
    component: 'Location',
    type: 'object',
    description: 'Location object.',
    properties: [
        'id' => new OAS\Schema(type: 'integer', description: 'Identifier'),
        'caption' => new OAS\Schema(type: 'string', description: 'Caption'),
        'enabled' => new OAS\Schema(type: 'boolean', description: '`true` if enabled'),
        'relationsCount' => new OAS\Schema(description: 'Counts of related entities.', properties: ['channels' => OAS\Type::Integer, 'accessIds' => OAS\Type::Integer, 'channelGroups' => OAS\Type::Integer, 'ioDevices' => OAS\Type::Integer]),
        'password' => new OAS\Schema(type: 'string', nullable: true, description: 'Location password (plain text). Returned only if requested by the `include` param'),
        'accessIds' => new OAS\Schema(type: 'array', nullable: true, description: 'Array of AIDs, if requested by the `include` param', items: new OAS\Schema\Items(ref: '#/components/schemas/AccessIdentifier'))
    ]
)]
class LocationController extends RestController {
    use Transactional;
    use SuplaServerAware;

    /** @var LocationManager */
    private $locationManager;
    /** @var LocationRepository */
    private $locationRepository;

    public function __construct(LocationManager $locationManager, LocationRepository $locationRepository) {
        $this->locationManager = $locationManager;
        $this->locationRepository = $locationRepository;
    }

    protected function getDefaultAllowedSerializationGroups(Request $request): array {
        return [
            'channels', 'iodevices', 'accessids', 'channelGroups', 'password',
            'channels' => 'location.channels',
            'accessids' => 'location.accessids',
            'iodevices' => 'location.iodevices',
            'channelGroups' => 'location.channelGroups',
        ];
    }

    private function getLocations() {
        $result = [];
        $parent = $this->getUser();
        if ($parent !== null) {
            foreach ($parent->getLocations() as $location) {
                $iodev = [];
                $accessids = [];

                foreach ($location->getIoDevices() as $iodevice) {
                    $iodev[] = $iodevice->getId();
                }

                foreach ($location->getAccessIds() as $accessid) {
                    $accessids[] = $accessid->getId();
                }

                $result[] = [
                    'id' => $location->getId(),
                    'password' => $location->getPassword(),
                    'caption' => $location->getCaption(),
                    'iodevices' => $iodev,
                    'accessids' => $accessids,
                ];
            }
        }
        return ['locations' => $result];
    }

    #[IsGranted('ROLE_LOCATIONS_R')]
    #[Route('/locations', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/locations', operationId: 'getLocations', summary: 'Get locations', tags: ['Locations'])]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['channels', 'iodevices', 'accessids', 'channelGroups', 'password']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Location')))]
    public function getLocationsAction(Request $request) {
        if (ApiVersions::V2_2()->isRequestedEqualOrGreaterThan($request)) {
            $locations = $this->locationRepository->findAllForUser($this->getUser());
            return $this->serializedView($locations, $request);
        } else {
            return $this->handleView($this->view($this->getLocations(), Response::HTTP_OK));
        }
    }

    #[IsGranted('ROLE_LOCATIONS_RW')]
    #[Route('/locations', methods: ['POST'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Post(path: '/locations', operationId: 'createLocation', summary: 'Create a new location', tags: ['Locations'])]
    #[OAS\Response(response: '201', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Location'))]
    public function postLocationAction(Request $request) {
        $user = $this->getUser();
        $locationsCount = $user->getLocations()->count();
        Assertion::lessThan($locationsCount, $user->getLimitLoc(), 'Location limit has been exceeded'); // i18n
        $location = $this->transactional(function (EntityManagerInterface $em) use ($request, $user) {
            $location = $this->locationManager->createLocation($user);
            $em->persist($location);
            return $location;
        });
        if (ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            return $this->serializedView($location, $request, ['location.relationsCount'], Response::HTTP_CREATED);
        } else {
            return $this->getLocationAction($request, $location);
        }
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_LOCATIONS_R') and is_granted('accessIdContains', subject)"),
        subject: 'location'
    )]
    #[Route('/locations/{location}', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/locations/{id}', operationId: 'getLocation', summary: 'Get location by ID', tags: ['Locations'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['channels', 'iodevices', 'accessids', 'channelGroups', 'password']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Location'))]
    public function getLocationAction(Request $request, Location $location) {
        return $this->serializedView($location, $request, ['location.relationsCount']);
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_LOCATIONS_RW') and is_granted('accessIdContains', subject)"),
        subject: 'location'
    )]
    #[Route('/locations/{location}', methods: ['DELETE'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Delete(path: '/locations/{id}', operationId: 'deleteLocation', summary: 'Delete the location', tags: ['Locations'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '204', description: 'Success')]
    public function deleteLocationAction(Location $location) {
        $this->ensureNoRelatedEntities(
            $location->getIoDevices(),
            'Remove all the associated devices before you delete this location. Ids: {relatedIds}.' // i18n
        );
        $this->ensureNoRelatedEntities(
            $location->getIoDevicesByOriginalLocation(),
            'Remove all the devices using this location as an official before you delete it. Ids: {relatedIds}.' // i18n
        );
        $this->ensureNoRelatedEntities(
            $location->getChannels(),
            'Relocate all the associated channels before you delete this location. Ids: {relatedIds}.' // i18n
        );
        $this->ensureNoRelatedEntities(
            $location->getChannelGroups(),
            'Relocate all the associated channel groups before you delete this location. Ids: {relatedIds}.' // i18n
        );
        $this->ensureNoRelatedEntities(
            $location->getScenes(),
            'Remove all the associated scenes before you delete this location. Ids: {relatedIds}.' // i18n
        );
        Assertion::greaterThan($this->getUser()->getLocations()->count(), 1, 'You cannot delete your last location.'); // i18n
        $result = $this->transactional(function (EntityManagerInterface $em) use ($location) {
            $em->remove($location);
            return new Response('', Response::HTTP_NO_CONTENT);
        });
        $this->suplaServer->reconnect();
        return $result;
    }

    private function ensureNoRelatedEntities($entities, string $message) {
        ApiException::throwIf(count($entities), $message, ['relatedIds' => implode(', ', EntityUtils::mapToIds($entities))]);
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_LOCATIONS_RW') and is_granted('accessIdContains', subject)"),
        subject: 'location'
    )]
    #[Route('/locations/{location}', methods: ['PUT'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Put(
        path: '/locations/{id}',
        operationId: 'updateLocation',
        summary: 'Update the location',
        tags: ['Locations'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                properties: [
                    'enabled' => OAS\Type::Boolean,
                    'caption' => OAS\Type::String,
                    'password' => new OAS\Schema(type: 'string', description: 'Provide new password if you want to change it.'),
                    'accessIdsIds' => new OAS\Schema(type: 'array', description: 'Access Identifiers identifiers to assign to this location.', items: new OAS\Schema\Items(type: 'integer'))
                ]
            )
        )
    )]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Location'))]
    public function putLocationAction(
        Request $request,
        Location $location,
        LocationRequestFiller $filler
    ) {
        $updatedLocation = $filler->fillFromRequest($request);
        $location->setCaption(trim($updatedLocation->getCaption()));
        $location->setEnabled($updatedLocation->getEnabled());
        if ($updatedLocation->getPassword()) {
            $newPassword = $updatedLocation->getPassword();
            PasswordStrengthValidator::create()
                ->minLength(4)
                ->maxLength(32)
                ->validate($newPassword);
            $location->setPassword($newPassword);
        }
        $location->getAccessIds()->clear();
        foreach ($updatedLocation->getAccessIds() as $accessId) {
            $location->getAccessIds()->add($accessId);
        }
        $result = $this->transactional(function (EntityManagerInterface $em) use ($request, $location) {
            $em->persist($location);
            return $this->getLocationAction($request, $location->clearRelationsCount());
        });
        $this->suplaServer->reconnect();
        return $result;
    }
}
