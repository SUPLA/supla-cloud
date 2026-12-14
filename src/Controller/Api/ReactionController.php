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

use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\ValueBasedTrigger;
use App\Model\ApiVersions;
use App\Model\Transactional;
use App\Serialization\RequestFiller\ValueBasedTriggerRequestFiller;
use Assert\Assertion;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use OpenApi\Spec as OAS;
use Symfony\Component\Routing\Attribute\Route;

#[OAS\Schema(
    component: 'Reaction',
    type: 'object',
    properties: [
        'id' => new OAS\Schema(type: 'integer', description: 'Identifier'),
        'actionId' => new OAS\Schema(ref: '#/components/schemas/ChannelFunctionActionIds'),
        'actionParam' => new OAS\Schema(nullable: true, ref: '#/components/schemas/ChannelActionParams'),
        'subjectType' => new OAS\Schema(ref: '#/components/schemas/ActionableSubjectTypeNames'),
        'subjectId' => OAS\Type::Integer,
        'owningChannelId' => new OAS\Schema(description: 'ID of the channel that this reaction belongs to.', type: 'integer'),
        'trigger' => new OAS\Schema(ref: '#/components/schemas/ReactionTrigger'),
        'subject' => new OAS\Schema(description: 'Only if requested by the `include` param.', ref: '#/components/schemas/ActionableSubject')
    ]
)]
class ReactionController extends RestController {
    use Transactional;

    protected function getDefaultAllowedSerializationGroups(Request $request): array {
        $groups = [
            'subject', 'owningChannel',
            'subject' => 'reaction.subject',
            'owningChannel' => 'reaction.owningChannel',
        ];
        return $groups;
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_RW')"), subject: 'channel')]
    #[Route('/channels/{channel}/reactions', methods: ['POST'])]
    #[OAS\Operation\Post(
        path: '/channels/{channel}/reactions',
        operationId: 'createChannelReaction',
        summary: 'Create channel reaction',
        tags: ['Channels'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                properties: [
                    'subjectId' => OAS\Type::Integer,
                    'subjectType' => new OAS\Schema(ref: '#/components/schemas/ActionableSubjectTypeNames'),
                    'actionId' => new OAS\Schema(ref: '#/components/schemas/ChannelFunctionActionIds'),
                    'actionParam' => new OAS\Schema(nullable: true, ref: '#/components/schemas/ChannelActionParams'),
                    'trigger' => new OAS\Schema(ref: '#/components/schemas/ReactionTrigger'),
                    'enabled' => OAS\Type::Boolean
                ]
            )
        )
    )]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'channel', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['subject', 'owningChannel']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Reaction'))]
    public function postChannelReactionsAction(IODeviceChannel $channel, Request $request, ValueBasedTriggerRequestFiller $requestFiller) {
        $this->ensureApiVersion24($request);
        $vbt = $this->transactional(function (EntityManagerInterface $em) use ($request, $requestFiller, $channel) {
            $user = $this->getUser();
            Assertion::false($user->isLimitReactionsExceeded(), 'Reactions limit has been exceeded'); // i18n
            $vbt = new ValueBasedTrigger($channel);
            $requestFiller->fillFromRequest($request, $vbt);
            $em->persist($vbt);
            return $vbt;
        });
        return $this->serializedView($vbt, $request, [], Response::HTTP_CREATED);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_RW')"), subject: 'channel')]
    #[Route('/channels/{channel}/reactions/{vbt}', methods: ['PUT'])]
    #[OAS\Operation\Put(
        path: '/channels/{channel}/reactions/{reaction}',
        operationId: 'updateChannelReaction',
        summary: 'Update channel reaction',
        tags: ['Channels'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                properties: [
                    'subjectId' => OAS\Type::Integer,
                    'subjectType' => new OAS\Schema(ref: '#/components/schemas/ActionableSubjectTypeNames'),
                    'actionId' => new OAS\Schema(ref: '#/components/schemas/ChannelFunctionActionIds'),
                    'actionParam' => new OAS\Schema(nullable: true, ref: '#/components/schemas/ChannelActionParams'),
                    'trigger' => new OAS\Schema(ref: '#/components/schemas/ReactionTrigger'),
                    'enabled' => OAS\Type::Boolean
                ]
            )
        )
    )]
    #[OAS\Parameter(description: 'Channel ID', in: 'path', name: 'channel', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(description: 'Reaction ID', in: 'path', name: 'reaction', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['subject', 'owningChannel']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Reaction'))]
    public function putChannelReactionAction(
        IODeviceChannel $channel,
        ValueBasedTrigger $vbt,
        Request $request,
        ValueBasedTriggerRequestFiller $requestFiller
    ) {
        $this->ensureApiVersion24($request);
        $this->ensureVbtBelongsToChannel($vbt, $channel);
        $vbt = $this->transactional(function (EntityManagerInterface $em) use ($vbt, $request, $requestFiller, $channel) {
            $requestFiller->fillFromRequest($request, $vbt);
            $em->persist($vbt);
            return $vbt;
        });
        return $this->serializedView($vbt, $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_R')"), subject: 'channel')]
    #[Route('/channels/{channel}/reactions', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/channels/{channel}/reactions', operationId: 'getChannelReactions', summary: 'Get channel reactions', tags: ['Channels'])]
    #[OAS\Parameter(description: 'Channel ID', in: 'path', name: 'channel', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['subject', 'owningChannel']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Reaction')))]
    public function getChannelReactionsAction(IODeviceChannel $channel, Request $request) {
        $this->ensureApiVersion24($request);
        return $this->serializedView($channel->getOwnReactions(), $request);
    }

    #[IsGranted('ROLE_CHANNELS_R')]
    #[Route('/reactions', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/reactions', operationId: 'getReactions', summary: 'Get reactions', tags: ['Channels'])]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['subject', 'owningChannel']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Reaction')))]
    public function getReactionsAction(Request $request) {
        $this->ensureApiVersion24($request);
        $reactions = $this->getCurrentUser()->getValueBasedTriggers();
        return $this->serializedView($reactions, $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_R')"), subject: 'channel')]
    #[Route('/channels/{channel}/reactions/{vbt}', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/channels/{channel}/reactions/{reaction}', operationId: 'getChannelReaction', summary: 'Get channel reaction', tags: ['Channels'])]
    #[OAS\Parameter(description: 'Channel ID', in: 'path', name: 'channel', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(description: 'Reaction ID', in: 'path', name: 'reaction', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['subject', 'owningChannel']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Reaction'))]
    public function getChannelReactionAction(IODeviceChannel $channel, ValueBasedTrigger $vbt, Request $request) {
        $this->ensureApiVersion24($request);
        $this->ensureVbtBelongsToChannel($vbt, $channel);
        return $this->serializedView($vbt, $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_RW')"), subject: 'channel')]
    #[Route('/channels/{channel}/reactions/{vbt}', methods: ['DELETE'])]
    #[OAS\Operation\Delete(path: '/channels/{channel}/reactions/{reaction}', operationId: 'deleteChannelReaction', summary: 'Delete channel reaction', tags: ['Channels'])]
    #[OAS\Parameter(description: 'Channel ID', in: 'path', name: 'channel', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(description: 'Reaction ID', in: 'path', name: 'reaction', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '204', description: 'Success')]
    public function deleteChannelReactionAction(IODeviceChannel $channel, ValueBasedTrigger $vbt, Request $request) {
        $this->ensureApiVersion24($request);
        $this->ensureVbtBelongsToChannel($vbt, $channel);
        $this->transactional(function (EntityManagerInterface $em) use ($vbt) {
            $em->remove($vbt);
        });
        return new Response('', Response::HTTP_NO_CONTENT);
    }

    private function ensureApiVersion24(Request $request) {
        if (!ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        }
    }

    private function ensureVbtBelongsToChannel(ValueBasedTrigger $vbt, IODeviceChannel $channel): void {
        if ($channel->getId() !== $vbt->getOwningChannel()->getId()) {
            throw new NotFoundHttpException();
        }
    }
}
