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

use App\Entity\Main\IODevice;
use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\PushNotification;
use App\Enums\ChannelFunctionAction;
use App\Model\ApiVersions;
use App\Model\ChannelActionExecutor\ChannelActionExecutor;
use App\Model\Transactional;
use App\Repository\AccessIdRepository;
use Assert\Assertion;
use Doctrine\Common\Collections\Criteria;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use OpenApi\Spec as OAS;
use Symfony\Component\Routing\Attribute\Route;

#[OAS\Schema(
    component: 'Notification',
    type: 'object',
    properties: [
        'id' => new OAS\Schema(type: 'integer', description: 'Identifier'),
        'title' => OAS\Type::String,
        'body' => OAS\Type::String,
        'ownSubjectType' => new OAS\Schema(type: 'string', enum: ['notification']),
        'possibleActions' => new OAS\Schema(type: 'array', description: 'What action can you execute on this subject?', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelFunctionAction')),
        'accessIds' => new OAS\Schema(type: 'array', description: 'Assigned access identifiers, only if requested in the `include` param', items: new OAS\Schema\Items(ref: '#/components/schemas/AccessIdentifier'))
    ]
)]
class NotificationController extends RestController {
    use Transactional;

    protected function getDefaultAllowedSerializationGroups(Request $request): array {
        return [
            'accessIds',
            'accessIds' => 'notification.accessIds',
        ];
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_R') and is_granted('accessIdContains', subject.getChannel())"),
        subject: 'notification'
    )]
    #[Route('/notifications/{notification}', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/notifications/{id}', operationId: 'getNotification', summary: 'Get Notification', tags: ['Notifications'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['accessIds']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Notification'))]
    public function getNotificationAction(Request $request, PushNotification $notification) {
        return $this->serializedView($notification, $request);
    }

    #[IsGranted('ROLE_CHANNELS_EA')]
    #[Route('/notifications', methods: ['PATCH'])]
    #[OAS\Operation\Patch(
        path: '/notifications',
        operationId: 'sendNotification',
        summary: 'Send a notification.',
        tags: ['Notifications'],
        requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(ref: '#/components/schemas/ChannelActionParamsSend'))
    )]
    #[OAS\Response(response: '202', description: 'Notification has been sent.')]
    #[OAS\Response(response: '400', description: 'Invalid request', content: new OAS\MediaType\Json(properties: ['status' => new OAS\Schema(type: 'integer', example: '400')]))]
    public function sendNotificationAction(Request $request, ChannelActionExecutor $channelActionExecutor) {
        if (!ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            throw $this->createNotFoundException();
        }
        $params = json_decode($request->getContent(), true);
        $channelActionExecutor->executeAction(new PushNotification($this->getUser()), ChannelFunctionAction::SEND(), $params);
        return $this->handleView($this->view(null, Response::HTTP_ACCEPTED));
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_RW') and is_granted('accessIdContains', subject.getChannel())"),
        subject: 'notification'
    )]
    #[Route('/notifications/{notification}', methods: ['PUT'])]
    #[OAS\Operation\Put(
        path: '/notifications/{notification}',
        operationId: 'updateNotification',
        tags: ['Notifications'],
        requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(ref: '#/components/schemas/ChannelActionParamsSend'))
    )]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'notification', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['accessIds']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Notification'))]
    public function updateNotificationAction(Request $request, PushNotification $notification, AccessIdRepository $aidRepository) {
        if (!ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            throw $this->createNotFoundException();
        }
        if (!$notification->isManagedByDevice()) {
            throw $this->createNotFoundException();
        }
        $params = json_decode($request->getContent(), true);
        Assertion::isArray($params);
        if (isset($params['title'])) {
            Assertion::string($params['title']);
            Assertion::notNull($notification->getTitle(), 'The title is set by the device and cannot be overridden.');
            $notification->setTitle($params['title']);
        }
        if (isset($params['body'])) {
            Assertion::string($params['body']);
            Assertion::notBlank($params['body'], 'Notification body must not be blank.');
            Assertion::notNull($notification->getBody(), 'The body is set by the device and cannot be overridden.');
            $notification->setBody($params['body']);
        }
        if (isset($params['accessIds'])) {
            $accessIds = array_map(function (int $aid) use ($aidRepository) {
                return $aidRepository->findForUser($this->getUser(), $aid);
            }, $params['accessIds']);
            $notification->setAccessIds($accessIds);
        } else {
            Assertion::notEmpty($notification->getAccessIds(), 'Notification must have recipients.'); // i18n
        }
        $this->transactional(function (EntityManagerInterface $em) use ($notification) {
            $em->persist($notification);
        });
        return $this->serializedView($notification, $request);
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_R') and is_granted('accessIdContains', subject)"),
        subject: 'channel'
    )]
    #[Route('/channels/{channel}/notifications', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/channels/{channel}/notifications', operationId: 'getChannelNotifications', tags: ['Channels'])]
    #[OAS\Parameter(name: 'channel', description: 'ID', in: 'path', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(name: 'onlyManaged', in: 'query', description: 'Return only notification managed by the device (i.e. originating from the firmware). Can be only set to `true`.', required: false, schema: new OAS\Schema(type: 'boolean'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['accessIds']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Notification')))]
    public function getChannelNotificationsAction(Request $request, IODeviceChannel $channel) {
        $criteria = Criteria::create();
        if (($onlyManaged = $request->get('onlyManaged')) !== null) {
            $onlyManaged = filter_var($onlyManaged, FILTER_VALIDATE_BOOLEAN);
            Assertion::true($onlyManaged, 'The onlyManaged param must be set to true or skipped.');
            $criteria->where(Criteria::expr()->eq('managedByDevice', true));
        }
        $notifications = $channel->getPushNotifications()->matching($criteria);
        return $this->serializedView($notifications, $request);
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_IODEVICES_R') and is_granted('accessIdContains', subject)"),
        subject: 'device'
    )]
    #[Route('/iodevices/{device}/notifications', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/iodevices/{device}/notifications', operationId: 'getIoDeviceNotifications', tags: ['Devices'])]
    #[OAS\Parameter(name: 'device', description: 'ID', in: 'path', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['accessIds']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Notification')))]
    public function getIoDeviceNotificationsAction(Request $request, IODevice $device) {
        $notifications = $device->getPushNotifications();
        return $this->serializedView($notifications, $request);
    }

    #[Route('/notifications', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/notifications', operationId: 'getNotifications', tags: ['Notifications'])]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Notification')))]
    public function getNotificationsAction(Request $request) {
        $user = $this->getCurrentUser();
        $notifications = array_values($user->getPushNotifications()
            ->filter(fn(PushNotification $notification) => $notification->getAccessIds()->count() > 0)
            ->toArray());
        return $this->serializedView($notifications, $request);
    }
}
