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

use App\Auth\Voter\AccessIdSecurityVoter;
use App\Entity\EntityUtils;
use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\IODeviceChannelGroup;
use App\Enums\ChannelFunction;
use App\Enums\ChannelFunctionAction;
use App\EventListener\UnavailableInMaintenance;
use App\Model\ApiVersions;
use App\Model\ChannelActionExecutor\ChannelActionExecutor;
use App\Model\Dependencies\ChannelGroupDependencies;
use App\Model\Transactional;
use App\Repository\ChannelGroupRepository;
use App\Serialization\RequestFiller\ChannelGroupRequestFiller;
use App\Supla\SuplaServerAware;
use Assert\Assertion;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use OpenApi\Spec as OAS;
use Symfony\Component\Routing\Attribute\Route;

#[OAS\Schema(
    component: 'ChannelGroup',
    type: 'object',
    properties: [
        'id' => new OAS\Schema(type: 'integer', description: 'Identifier'),
        'caption' => new OAS\Schema(type: 'string', description: 'Caption'),
        'altIcon' => new OAS\Schema(type: 'integer', description: 'Chosen alternative icon idenifier. Should not be greater than the `function.maxAlternativeIconIndex`.'),
        'hidden' => new OAS\Schema(type: 'boolean', description: 'Whether this channel group is shown on client apps or not'),
        'ownSubjectType' => new OAS\Schema(type: 'string', enum: ['channelGroup']),
        'functionId' => new OAS\Schema(type: 'integer', example: 60),
        'function' => new OAS\Schema(ref: '#/components/schemas/ChannelFunction'),
        'locationId' => OAS\Type::Integer,
        'location' => new OAS\Schema(description: 'Channel group location, if requested by the `include` param', ref: '#/components/schemas/Location'),
        'channels' => new OAS\Schema(type: 'array', description: 'Channel group channels, if requested by the `include` param', items: new OAS\Schema\Items(ref: '#/components/schemas/Channel')),
        'userIconId' => OAS\Type::Integer,
        'possibleActions' => new OAS\Schema(type: 'array', description: 'What action can you execute on this subject?', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelFunctionAction')),
        'state' => new OAS\Schema(type: 'object', example: '{2: {connected: true}, 45: {connected: true, on: false}}', additionalProperties: new OAS\Schema\AdditionalProperties(ref: '#/components/schemas/ChannelState')),
        'relationsCount' => new OAS\Schema(
            description: 'Counts of related entities.',
            properties: ['channels' => OAS\Type::Integer, 'directLinks' => OAS\Type::Integer, 'schedules' => OAS\Type::Integer, 'scenes' => OAS\Type::Integer, 'sceneOperations' => OAS\Type::Integer]
        )
    ]
)]
class ChannelGroupController extends RestController {
    use Transactional;
    use SuplaServerAware;

    /** @var ChannelActionExecutor */
    private $channelActionExecutor;
    /** @var ChannelGroupRepository */
    private $channelGroupRepository;

    public function __construct(ChannelActionExecutor $channelActionExecutor, ChannelGroupRepository $channelGroupRepository) {
        $this->channelActionExecutor = $channelActionExecutor;
        $this->channelGroupRepository = $channelGroupRepository;
    }

    protected function getDefaultAllowedSerializationGroups(Request $request): array {
        $groups = [
            'iodevice', 'location', 'state', 'relationsCount', 'userIcon',
            'location' => 'channelGroup.location',
            'iodevice' => 'channel.iodevice',
            'relationsCount' => 'channelGroup.relationsCount',
            'userIcon' => 'channelGroup.userIcon',
        ];
        if (!strpos($request->get('_route'), 'channelGroups_list')) {
            $groups[] = 'channels';
            $groups['channels'] = 'channelGroup.channels';
        }
        return $groups;
    }

    /** @return Collection|\App\Entity\Main\IODeviceChannelGroup[] */
    private function returnChannelGroups(?callable $filters = null): Collection {
        return $this->channelGroupRepository->findAllForUser($this->getUser(), $filters)
            ->filter(function (IODeviceChannelGroup $channelGroup) {
                return $this->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $channelGroup);
            });
    }

    #[IsGranted('ROLE_CHANNELGROUPS_R')]
    #[Route(path: '/channel-groups', name: 'channelGroups_list', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/channel-groups', operationId: 'getChannelGroups', summary: 'Get Channel Groups', tags: ['Channel Groups'])]
    #[OAS\Parameter(name: 'function', in: 'query', explode: false, required: false, schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelFunctionEnumNames')))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['iodevice', 'location', 'state', 'relationsCount', 'userIcon']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelGroup')))]
    public function getChannelGroupsAction(Request $request) {
        $filters = function (QueryBuilder $builder, string $alias) use ($request) {
            if (($function = $request->get('function')) !== null) {
                $functionIds = EntityUtils::mapToIds(ChannelFunction::fromStrings(explode(',', $function)));
                $builder->andWhere("$alias.function IN(:functionIds)")->setParameter('functionIds', $functionIds);
            }
        };
        return $this->serializedView($this->returnChannelGroups($filters)->getValues(), $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_R')"), subject: 'channel')]
    #[Route('/channels/{channel}/channel-groups', name: 'channels_channelGroups_list', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/channels/{id}/channel-groups', operationId: 'getChannelChannelGroups', summary: 'Get Channel Groups that the given channel belongs to', tags: ['Channels'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['iodevice', 'location', 'state', 'relationsCount', 'userIcon']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelGroup')))]
    public function getChannelChannelGroupsAction(IODeviceChannel $channel, Request $request) {
        $channelGroups = $this->returnChannelGroups()
            ->filter(function (IODeviceChannelGroup $channelGroup) use ($channel) {
                return in_array($channel->getId(), EntityUtils::mapToIds($channelGroup->getChannels()));
            });
        return $this->serializedView($channelGroups->getValues(), $request);
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELGROUPS_R') and is_granted('accessIdContains', subject)"),
        subject: 'channelGroup'
    )]
    #[Route('/channel-groups/{channelGroup}', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/channel-groups/{id}', operationId: 'getChannelGroup', summary: 'Get Channel Group', tags: ['Channel Groups'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['iodevice', 'location', 'state', 'relationsCount', 'channels', 'userIcon']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/ChannelGroup'))]
    public function getChannelGroupAction(Request $request, IODeviceChannelGroup $channelGroup) {
        return $this->serializedView($channelGroup, $request, ['location.relationsCount', 'channelGroup.relationsCount']);
    }

    #[IsGranted('ROLE_CHANNELGROUPS_RW')]
    #[Route('/channel-groups', methods: ['POST'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Post(
        path: '/channel-groups',
        operationId: 'createChannelGroup',
        summary: 'Create a new channel group',
        tags: ['Channel Groups'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                properties: [
                    'channelsIds' => new OAS\Schema(type: 'array', description: 'Channels identifiers that share the same function.', items: new OAS\Schema\Items(type: 'integer')),
                    'locationId' => new OAS\Schema(type: 'integer', nullable: true),
                    'userIconId' => new OAS\Schema(type: 'integer', nullable: true),
                    'caption' => new OAS\Schema(type: 'string', nullable: true),
                    'altIcon' => new OAS\Schema(type: 'integer', nullable: true),
                    'hidden' => new OAS\Schema(type: 'boolean', nullable: true)
                ]
            )
        )
    )]
    #[OAS\Response(response: '201', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/ChannelGroup'))]
    public function postChannelGroupAction(Request $request, ChannelGroupRequestFiller $channelGroupFiller) {
        $user = $this->getUser();
        Assertion::lessThan(
            $user->getChannelGroups()->count(),
            $user->getLimitChannelGroup(),
            'Channel group limit has been exceeded' // i18n
        );
        $channelGroup = $channelGroupFiller->fillFromRequest($request);
        Assertion::notInArray(
            $channelGroup->getFunction()->getId(),
            [
                ChannelFunction::DIGIGLASS_VERTICAL,
                ChannelFunction::DIGIGLASS_HORIZONTAL,
                ChannelFunction::HVAC_THERMOSTAT,
                ChannelFunction::HVAC_DOMESTIC_HOT_WATER,
                ChannelFunction::HVAC_THERMOSTAT_DIFFERENTIAL,
                ChannelFunction::HVAC_THERMOSTAT_HEAT_COOL,
                ChannelFunction::THERMOSTAT,
            ],
            'Channels groups are not supported for this function.' // i18n
        );
        $channelGroup = $this->transactional(function (EntityManagerInterface $em) use ($channelGroup) {
            $em->persist($channelGroup);
            return $channelGroup;
        });
        $this->suplaServer->reconnect();
        return $this->serializedView($channelGroup, $request, ['channelGroup.relationsCount'], Response::HTTP_CREATED);
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELGROUPS_RW') and is_granted('accessIdContains', subject)"),
        subject: 'channelGroup'
    )]
    #[Route('/channel-groups/{channelGroup}', methods: ['PUT'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Put(
        path: '/channel-groups/{id}',
        operationId: 'updateChannelGroup',
        summary: 'Update the channel group',
        tags: ['Channel Groups'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                properties: [
                    'channelsIds' => new OAS\Schema(type: 'array', description: 'Channels identifiers that share the same function.', items: new OAS\Schema\Items(type: 'integer')),
                    'locationId' => new OAS\Schema(type: 'integer', nullable: true),
                    'userIconId' => new OAS\Schema(type: 'integer', nullable: true),
                    'caption' => new OAS\Schema(type: 'string', nullable: true),
                    'altIcon' => new OAS\Schema(type: 'integer', nullable: true),
                    'hidden' => new OAS\Schema(type: 'boolean', nullable: true)
                ]
            )
        )
    )]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '201', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/ChannelGroup'))]
    public function putChannelGroupAction(
        IODeviceChannelGroup $channelGroup,
        ChannelGroupRequestFiller $channelGroupFiller,
        Request $request
    ) {
        $channelGroup = $channelGroupFiller->fillFromRequest($request, $channelGroup);
        $channelGroup = $this->transactional(function (EntityManagerInterface $em) use ($channelGroup) {
            $em->persist($channelGroup);
            return $channelGroup;
        });
        $this->suplaServer->reconnect();
        return $this->getChannelGroupAction($request, $channelGroup->clearRelationsCount());
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELGROUPS_RW') and is_granted('accessIdContains', subject)"),
        subject: 'channelGroup'
    )]
    #[Route('/channel-groups/{channelGroup}', methods: ['DELETE'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Delete(path: '/channel-groups/{id}', operationId: 'deleteChannelGroup', summary: 'Delete the channel group', tags: ['Channel Groups'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '204', description: 'Success')]
    public function deleteChannelGroupAction(
        Request $request,
        IODeviceChannelGroup $channelGroup,
        ChannelGroupDependencies $channelGroupDependencies
    ) {
        $result = $this->transactional(function (EntityManagerInterface $em) use ($channelGroupDependencies, $request, $channelGroup) {
            if ($request->get('safe', false)) {
                $dependencies = $channelGroupDependencies->getDependencies($channelGroup);
                if (array_filter($dependencies)) {
                    $view = $this->view(['conflictOn' => 'deletion', 'dependencies' => $dependencies], Response::HTTP_CONFLICT);
                    $this->setSerializationGroups($view, $request, ['scene'], ['scene']);
                    return $view;
                }
            } else {
                $channelGroupDependencies->clearDependencies($channelGroup);
            }
            $em->remove($channelGroup);
            return new Response('', Response::HTTP_NO_CONTENT);
        });
        if ($result->getStatusCode() === Response::HTTP_NO_CONTENT) {
            $this->suplaServer->reconnect();
        }
        return $result;
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELGROUPS_EA') and is_granted('accessIdContains', subject)"),
        subject: 'channelGroup'
    )]
    #[Route('/channel-groups/{channelGroup}', methods: ['PATCH'])]
    #[OAS\Operation\Patch(
        path: '/channel-groups/{id}',
        operationId: 'executeActionOnChannelGroup',
        tags: ['Channel Groups'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                schema: new OAS\Schema(
                    description: 'Defines an action to execute on channel group. The `action` key is always required. '
                        . 'The rest of the keys are params depending on the chosen action.',
                    externalDocs: new OAS\ExternalDocumentation(description: 'Github Wiki', url: 'https://github.com/SUPLA/supla-cloud/wiki/Channel-Actions'),
                    allOf: [new OAS\Schema(properties: ['action' => new OAS\Schema(ref: '#/components/schemas/ChannelFunctionActionEnumNames')]), new OAS\Schema(ref: '#/components/schemas/ChannelActionParams')]
                )
            )
        )
    )]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '202', description: 'Action has been committed.')]
    #[OAS\Response(
        response: '400',
        description: 'Invalid request',
        content: new OAS\MediaType\Json(properties: ['status' => new OAS\Schema(type: 'integer', example: '400'), 'message' => new OAS\Schema(type: 'string', example: 'Cannot execute requested action on this channel group.')])
    )]
    public function patchChannelGroupAction(Request $request, IODeviceChannelGroup $channelGroup) {
        $params = json_decode($request->getContent(), true);
        Assertion::keyExists($params, 'action', 'Missing action.');
        $action = ChannelFunctionAction::fromString($params['action']);
        unset($params['action']);
        $this->channelActionExecutor->executeAction($channelGroup, $action, $params);
        $status = ApiVersions::V2_3()->isRequestedEqualOrGreaterThan($request) ? Response::HTTP_ACCEPTED : Response::HTTP_NO_CONTENT;
        return $this->handleView($this->view(null, $status));
    }
}
