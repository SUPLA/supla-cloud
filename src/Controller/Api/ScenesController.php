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
use App\Entity\ActionableSubject;
use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\IODeviceChannelGroup;
use App\Entity\Main\Scene;
use App\Entity\Main\SceneOperation;
use App\Enums\ActionableSubjectType;
use App\Enums\ChannelFunctionAction;
use App\Model\ApiVersions;
use App\Model\ChannelActionExecutor\ChannelActionExecutor;
use App\Model\Dependencies\SceneDependencies;
use App\Model\Transactional;
use App\Repository\SceneRepository;
use App\Serialization\RequestFiller\SceneRequestFiller;
use App\Utils\SceneUtils;
use Assert\Assertion;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'SceneOperation',
    type: 'object',
    properties: [
        'actionId' => new OAS\Schema(ref: '#/components/schemas/ChannelFunctionActionIds'),
        'actionParam' => new OAS\Schema(nullable: true, ref: '#/components/schemas/ChannelActionParams'),
        'delayMs' => new OAS\Schema(type: 'integer', description: 'Delay before this operation in scene, in milliseconds.'),
        'waitForCompletion' => new OAS\Schema(type: 'boolean', description: 'Whether to wait before proceeding with the scene until this operation completes.'),
        'subjectType' => new OAS\Schema(ref: '#/components/schemas/ActionableSubjectTypeNames'),
        'subjectId' => OAS\Type::Integer,
        'owningSceneId' => new OAS\Schema(description: 'ID of the scene that this operation belongs to.', type: 'integer'),
        'subject' => new OAS\Schema(description: 'Only if requested by the `include` param.', ref: '#/components/schemas/ActionableSubject')
    ]
)]
#[OAS\Schema(
    component: 'Scene',
    type: 'object',
    properties: [
        'id' => new OAS\Schema(type: 'integer', description: 'Identifier'),
        'caption' => new OAS\Schema(type: 'string', description: 'Caption'),
        'altIcon' => new OAS\Schema(type: 'integer', description: 'Chosen alternative icon idenifier. Should not be greater than the `function.maxAlternativeIconIndex`.'),
        'enabled' => new OAS\Schema(type: 'boolean', description: 'Whether this scene is enabled or not'),
        'hidden' => new OAS\Schema(type: 'boolean', description: 'Whether this scene is shown on client apps or not'),
        'estimatedExecutionTime' => new OAS\Schema(type: 'integer', description: 'Estimated execution time for this scene (in milliseconds).'),
        'ownSubjectType' => new OAS\Schema(type: 'string', enum: ['scene']),
        'possibleActions' => new OAS\Schema(type: 'array', description: 'What action can you execute on this subject?', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelFunctionAction')),
        'function' => new OAS\Schema(ref: '#/components/schemas/ChannelFunction'),
        'operations' => new OAS\Schema(description: 'Scene operations, only if requested in the `include` param', type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/SceneOperation')),
        'location' => new OAS\Schema(description: 'Channel location, if requested by the `include` param', ref: '#/components/schemas/Location'),
        'locationId' => OAS\Type::Integer,
        'functionId' => new OAS\Schema(type: 'integer', enum: [2000]),
        'userIconId' => OAS\Type::Integer,
        'config' => new OAS\Schema(ref: '#/components/schemas/ChannelConfig'),
        'state' => new OAS\Schema(ref: '#/components/schemas/SceneState'),
        'relationsCount' => new OAS\Schema(
            description: 'Counts of related entities.',
            properties: [
                    'sceneOperations' => new OAS\Schema(description: 'Number of scene operations, that this scene is used for an action.', type: 'integer'),
                    'directLinks' => OAS\Type::Integer,
                    'schedules' => OAS\Type::Integer,
                    'scenes' => new OAS\Schema(description: 'Number of scenes that this scene is used for an action.', type: 'integer'),
                    'operations' => new OAS\Schema(description: 'Number of scene operations that this scene has.', type: 'integer')
                ]
        )
    ]
)]
class ScenesController extends RestController {
    use Transactional;

    /** @var SceneRepository */
    private $sceneRepository;

    public function __construct(SceneRepository $sceneRepository) {
        $this->sceneRepository = $sceneRepository;
    }

    protected function getDefaultAllowedSerializationGroups(Request $request): array {
        $groups = [
            'location', 'state',
            'location' => 'scene.location',
            'state' => 'scene.state',
        ];
        if (!strpos($request->get('_route'), 'scenes_list')) {
            $groups = array_merge($groups, [
                'subject', 'operations',
                'subject' => 'sceneOperation.subject',
                'operations' => 'scene.operations',
            ]);
        }
        return $groups;
    }

    private function returnScenes(?callable $additionalConditions = null): Collection {
        return $this->sceneRepository->findAllForUser($this->getUser(), $additionalConditions)
            ->filter(function (Scene $scene) {
                return $this->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $scene);
            });
    }

    private function returnScenesFilteredBySubject(ActionableSubject $subject): Collection {
        $type = ActionableSubjectType::forEntity($subject);
        return $this->returnScenes()->filter(function (Scene $scene) use ($subject, $type) {
            return $scene->getOperations()->exists(function ($index, SceneOperation $sceneOperation) use ($subject, $type) {
                return $sceneOperation->getSubjectType() == $type && $sceneOperation->getSubject()->getId() == $subject->getId();
            });
        });
    }

    private function ensureApiVersion24(Request $request) {
        if (!ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        }
    }

    #[IsGranted('ROLE_SCENES_R')]
    #[Route('/scenes', name: 'scenes_list', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/scenes', operationId: 'getScenes', summary: 'Get Scenes', tags: ['Scenes'])]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['location', 'state']))
    )]
    #[OAS\Parameter(description: 'Select an integration that the scenes should be returned for.', in: 'query', name: 'forIntegration', required: false, schema: new OAS\Schema(type: 'string', enum: ['google-home', 'alexa']))]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Scene')))]
    public function getScenesAction(Request $request) {
        $this->ensureApiVersion24($request);
        $filters = function (QueryBuilder $builder, string $alias) use ($request) {
            if (($forIntegration = $request->get('forIntegration')) !== null) {
                if ($forIntegration === 'google-home') {
                    $builder->andWhere("$alias.userConfig IS NULL OR $alias.userConfig NOT LIKE :googleHomeFilter")
                        ->setParameter('googleHomeFilter', '%"googleHomeDisabled":true%');
                } elseif ($forIntegration === 'alexa') {
                    $builder->andWhere("$alias.userConfig IS NULL OR $alias.userConfig NOT LIKE :alexaFilter")
                        ->setParameter('alexaFilter', '%"alexaDisabled":true%');
                }
            }
        };
        return $this->serializedView($this->returnScenes($filters)->getValues(), $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_R')"), subject: 'channel')]
    #[Route('/channels/{channel}/scenes', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/channels/{channel}/scenes', operationId: 'getChannelScenes', summary: 'Get channel scenes', tags: ['Channels'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'channel', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['location', 'state']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Scene')))]
    public function getChannelScenesAction(IODeviceChannel $channel, Request $request) {
        $this->ensureApiVersion24($request);
        $scenes = $this->returnScenesFilteredBySubject($channel);
        return $this->serializedView($scenes->getValues(), $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELGROUPS_R')"), subject: 'channelGroup')]
    #[Route('/channel-groups/{channelGroup}/scenes', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/channel-groups/{channelGroup}/scenes', operationId: 'getChannelGroupScenes', summary: 'Get channel group scenes', tags: ['Channel Groups'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'channelGroup', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['location', 'state']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Scene')))]
    public function getChannelGroupScenesAction(IODeviceChannelGroup $channelGroup, Request $request) {
        $this->ensureApiVersion24($request);
        $directLinks = $this->returnScenesFilteredBySubject($channelGroup);
        return $this->serializedView($directLinks->getValues(), $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_SCENES_R')"), subject: 'scene')]
    #[Route('/scenes/{scene}/scenes', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/scenes/{scene}/scenes', operationId: 'getSceneScenes', summary: 'Get scene scenes', tags: ['Scenes'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'scene', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['location', 'state']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Scene')))]
    public function getSceneScenesAction(Scene $scene, Request $request) {
        $this->ensureApiVersion24($request);
        $directLinks = $this->returnScenesFilteredBySubject($scene);
        return $this->serializedView($directLinks->getValues(), $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_SCENES_R')"), subject: 'scene')]
    #[Route('/scenes/{scene}', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/scenes/{scene}', operationId: 'getScene', summary: 'Get Scene', tags: ['Scenes'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'scene', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['location', 'state', 'subject', 'operations']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Scene'))]
    public function getSceneAction(Request $request, Scene $scene) {
        $this->ensureApiVersion24($request);
        return $this->serializedView($scene, $request, ['scene.relationsCount', 'location.relationsCount']);
    }

    #[IsGranted('ROLE_SCENES_RW')]
    #[Route('/scenes', methods: ['POST'])]
    #[OAS\Operation\Post(
        path: '/scenes',
        operationId: 'createScene',
        summary: 'Create a scene',
        tags: ['Scenes'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                properties: [
                    'enabled' => OAS\Type::Boolean,
                    'hidden' => OAS\Type::Boolean,
                    'caption' => OAS\Type::String,
                    'locationId' => OAS\Type::Integer,
                    'altIcon' => OAS\Type::Integer,
                    'userIconId' => OAS\Type::Integer,
                    'operations' => new OAS\Schema(
                        type: 'array',
                        items: new OAS\Schema\Items(
                            properties: [
                                    'subjectId' => OAS\Type::Integer,
                                    'subjectType' => new OAS\Schema(ref: '#/components/schemas/ActionableSubjectTypeNames'),
                                    'delayMs' => OAS\Type::Integer,
                                    'waitForCompletion' => OAS\Type::Boolean,
                                    'actionId' => new OAS\Schema(ref: '#/components/schemas/ChannelFunctionActionIds'),
                                    'actionParam' => new OAS\Schema(nullable: true, ref: '#/components/schemas/ChannelActionParams')
                                ]
                        )
                    )
                ]
            )
        )
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Scene'))]
    public function postSceneAction(Request $request, SceneRequestFiller $sceneFiller, TranslatorInterface $translator) {
        $this->ensureApiVersion24($request);
        $scene = $this->transactional(function (EntityManagerInterface $em) use ($translator, $request, $sceneFiller) {
            $user = $this->getUser();
            $scene = $sceneFiller->fillFromRequest($request);
            if (!$scene->getCaption()) {
                $caption = $translator->trans('Scene', [], null, $user->getLocale()); // i18n
                $scene->setCaption($caption . ' #' . ($user->getScenes()->count() + 1));
            }
            Assertion::false($user->isLimitSceneExceeded(), 'Scenes limit has been exceeded'); // i18n
            $em->persist($scene);
            SceneUtils::updateDelaysAndEstimatedExecutionTimes($scene, $em);
            return $scene;
        });
        return $this->serializedView($scene, $request, ['scene.relationsCount'], Response::HTTP_CREATED);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_SCENES_RW')"), subject: 'scene')]
    #[Route('/scenes/{scene}', methods: ['PUT'])]
    #[OAS\Operation\Put(
        path: '/scenes/{scene}',
        operationId: 'updateScene',
        summary: 'Update the scene',
        tags: ['Scenes'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                properties: [
                    'enabled' => OAS\Type::Boolean,
                    'hidden' => OAS\Type::Boolean,
                    'caption' => OAS\Type::String,
                    'locationId' => OAS\Type::Integer,
                    'altIcon' => OAS\Type::Integer,
                    'userIconId' => OAS\Type::Integer,
                    'operations' => new OAS\Schema(
                        type: 'array',
                        items: new OAS\Schema\Items(
                            properties: [
                                    'subjectId' => OAS\Type::Integer,
                                    'subjectType' => new OAS\Schema(ref: '#/components/schemas/ActionableSubjectTypeNames'),
                                    'delayMs' => OAS\Type::Integer,
                                    'waitForCompletion' => OAS\Type::Boolean,
                                    'actionId' => new OAS\Schema(ref: '#/components/schemas/ChannelFunctionActionIds'),
                                    'actionParam' => new OAS\Schema(nullable: true, ref: '#/components/schemas/ChannelActionParams')
                                ]
                        )
                    )
                ]
            )
        )
    )]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'scene', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Scene'))]
    public function putSceneAction(Scene $scene, SceneRequestFiller $sceneFiller, Request $request) {
        $this->ensureApiVersion24($request);
        $sceneResponse = $this->transactional(function (EntityManagerInterface $em) use ($sceneFiller, $request, $scene) {
            $scene->getOperations()->forAll(function (int $index, SceneOperation $sceneOperation) use ($em) {
                $em->remove($sceneOperation);
                return true;
            });
            $scene = $sceneFiller->fillFromRequest($request, $scene);
            $em->persist($scene);
            SceneUtils::updateDelaysAndEstimatedExecutionTimes($scene, $em);
            return $this->getSceneAction($request, $scene);
        });
        return $sceneResponse;
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_SCENES_RW')"), subject: 'scene')]
    #[Route('/scenes/{scene}', methods: ['DELETE'])]
    #[OAS\Operation\Delete(path: '/scenes/{scene}', operationId: 'deleteScene', summary: 'Delete the scene', tags: ['Scenes'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'scene', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '204', description: 'Success')]
    public function deleteSceneAction(Scene $scene, Request $request, SceneDependencies $sceneDependencies) {
        $this->ensureApiVersion24($request);
        $shouldConfirm = filter_var($request->get('safe', false), FILTER_VALIDATE_BOOLEAN);
        if ($shouldConfirm) {
            $dependencies = $sceneDependencies->getDependencies($scene);
            if (array_filter($dependencies)) {
                $view = $this->view(['conflictOn' => 'deletion', 'dependencies' => $dependencies], Response::HTTP_CONFLICT);
                $this->setSerializationGroups($view, $request, ['scene'], ['scene']);
                return $view;
            }
        }
        $this->transactional(function (EntityManagerInterface $em) use ($sceneDependencies, $scene) {
            $sceneDependencies->clearDependencies($scene);
            $em->remove($scene);
        });
        return new Response('', Response::HTTP_NO_CONTENT);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_SCENES_EA') and is_granted('accessIdContains', subject)"), subject: 'scene')]
    #[Route('/scenes/{scene}', methods: ['PATCH'])]
    #[OAS\Operation\Patch(
        path: '/scenes/{scene}',
        operationId: 'executeScene',
        tags: ['Scenes'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                schema: new OAS\Schema(
                    description: 'Defines an action to execute on scene. The `action` key is always required. '
                        . 'The rest of the keys are params depending on the chosen action.',
                    externalDocs: new OAS\ExternalDocumentation(description: 'Github Wiki', url: 'https://github.com/SUPLA/supla-cloud/wiki/Channel-Actions'),
                    allOf: [new OAS\Schema(properties: ['action' => new OAS\Schema(ref: '#/components/schemas/ChannelFunctionActionEnumNames')]), new OAS\Schema(ref: '#/components/schemas/ChannelActionParams')]
                )
            )
        )
    )]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'scene', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(response: '202', description: 'Action has been committed.')]
    #[OAS\Response(
        response: '400',
        description: 'Invalid request',
        content: new OAS\MediaType\Json(properties: ['status' => new OAS\Schema(type: 'integer', example: '400'), 'message' => new OAS\Schema(type: 'string', example: 'Cannot execute requested action.')])
    )]
    public function patchSceneAction(Request $request, Scene $scene, ChannelActionExecutor $channelActionExecutor) {
        $this->ensureApiVersion24($request);
        $params = json_decode($request->getContent(), true);
        Assertion::keyExists($params, 'action', 'Missing action.');
        $action = ChannelFunctionAction::fromString($params['action']);
        unset($params['action']);
        $channelActionExecutor->executeAction($scene, $action, $params);
        return $this->handleView($this->view(null, Response::HTTP_ACCEPTED));
    }
}
