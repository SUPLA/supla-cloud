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
use App\Entity\Main\IODevice;
use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\SubDevice;
use App\Enums\ChannelFlags;
use App\Enums\ChannelFunction;
use App\Enums\ChannelFunctionAction;
use App\Enums\ChannelType;
use App\Enums\VirtualChannelType;
use App\EventListener\UnavailableInMaintenance;
use App\Exception\ApiException;
use App\Model\ApiVersions;
use App\Model\CalcfgQueueEligibility;
use App\Model\ChannelActionExecutor\ChannelActionExecutor;
use App\Model\ChannelStateGetter\ChannelStateGetter;
use App\Model\Dependencies\ChannelDependencies;
use App\Model\Schedule\ScheduleManager;
use App\Model\SupLan\SupLanAclConfigurationSynchronizer;
use App\Model\Transactional;
use App\Model\UserConfigTranslator\HiddenReadOnlyConfigFieldsUserConfigTranslator;
use App\Model\UserConfigTranslator\SubjectConfigTranslator;
use App\Model\VirtualChannel\VirtualChannelFactory;
use App\Repository\IODeviceChannelRepository;
use App\Repository\IODeviceRepository;
use App\Repository\LocationRepository;
use App\Repository\UserIconRepository;
use App\Supla\SuplaOcrClient;
use App\Supla\SuplaServerAware;
use App\Utils\ArrayUtils;
use Assert\Assertion;
use Assert\InvalidArgumentException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use OpenApi\Spec as OAS;
use Symfony\Component\Routing\Attribute\Route;

#[OAS\Schema(
    component: 'Channel',
    type: 'object',
    properties: [
        'id' => new OAS\Schema(type: 'integer', description: 'Identifier'),
        'channelNumber' => new OAS\Schema(type: 'integer', description: 'Channel ordinal number in its IO Device'),
        'caption' => new OAS\Schema(type: 'string', description: 'Caption'),
        'altIcon' => new OAS\Schema(type: 'integer', description: 'Chosen alternative icon idenifier. Should not be greater than the `function.maxAlternativeIconIndex`.'),
        'hidden' => new OAS\Schema(type: 'boolean', description: 'Whether this channel is shown on client apps or not'),
        'inheritedLocation' => new OAS\Schema(type: 'boolean', description: "Whether this channel inherits its IO Device's location (`true`) or not (`false`)"),
        'iodeviceId' => OAS\Type::Integer,
        'iodevice' => new OAS\Schema(ref: '#/components/schemas/Device', description: 'Only if requested by the `include` param.'),
        'locationId' => OAS\Type::Integer,
        'location' => new OAS\Schema(description: 'Channel location, if requested by the `include` param', ref: '#/components/schemas/Location'),
        'functionId' => new OAS\Schema(type: 'integer', example: 60),
        'function' => new OAS\Schema(ref: '#/components/schemas/ChannelFunction'),
        'possibleActions' => new OAS\Schema(type: 'array', description: 'What action can you execute on this subject?', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelFunctionAction')),
        'typeId' => new OAS\Schema(type: 'integer', example: 1000),
        'type' => new OAS\Schema(ref: '#/components/schemas/ChannelType'),
        'ownSubjectType' => new OAS\Schema(type: 'string', enum: ['channel']),
        'state' => new OAS\Schema(ref: '#/components/schemas/ChannelState'),
        'config' => new OAS\Schema(ref: '#/components/schemas/ChannelConfig'),
        'conflictDetails' => OAS\Type::Object,
        'userIconId' => OAS\Type::Integer,
        'userIcon' => new OAS\Schema(ref: '#/components/schemas/UserIcon', description: 'User Icon, if requested by the `include` param'),
        'connected' => OAS\Type::Boolean,
        'deletable' => OAS\Type::Boolean,
        'relationsCount' => new OAS\Schema(
            description: 'Counts of related entities.',
            properties: ['channelGroups' => OAS\Type::Integer, 'directLinks' => OAS\Type::Integer, 'schedules' => OAS\Type::Integer, 'scenes' => OAS\Type::Integer, 'sceneOperations' => OAS\Type::Integer, 'actionTriggers' => OAS\Type::Integer]
        ),
        'supportedFunctions' => new OAS\Schema(nullable: true, type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelFunction'))
    ]
)]
class ChannelController extends RestController {
    use SuplaServerAware;
    use Transactional;

    /** @var ChannelStateGetter */
    private $channelStateGetter;
    /** @var ChannelActionExecutor */
    private $channelActionExecutor;
    /** @var ScheduleManager */
    private $scheduleManager;
    /** @var IODeviceChannelRepository */
    private $channelRepository;

    public function __construct(
        ChannelStateGetter $channelStateGetter,
        ChannelActionExecutor $channelActionExecutor,
        ScheduleManager $scheduleManager,
        IODeviceChannelRepository $channelRepository
    ) {
        $this->channelStateGetter = $channelStateGetter;
        $this->channelActionExecutor = $channelActionExecutor;
        $this->scheduleManager = $scheduleManager;
        $this->channelRepository = $channelRepository;
    }

    protected function getDefaultAllowedSerializationGroups(Request $request): array {
        $groups = [
            'iodevice', 'location', 'connected', 'state', 'supportedFunctions', 'relationsCount', 'actionTriggers', 'userIcon',
            'location' => 'channel.location',
            'iodevice' => 'channel.iodevice',
            'relationsCount' => 'channel.relationsCount',
            'actionTriggers' => 'channel.actionTriggers',
            'userIcon' => 'channel.userIcon',
        ];
        if (!strpos($request->get('_route'), 'channels_list')) {
            $groups[] = 'iodevice.location';
        }
        return $groups;
    }

    #[IsGranted('ROLE_CHANNELS_R')]
    #[Route('/channels', name: 'channels_list', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/channels', operationId: 'getChannels', summary: 'Get Channels', tags: ['Channels'])]
    #[OAS\Parameter(name: 'function', in: 'query', explode: false, required: false, schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelFunctionEnumNames')))]
    #[OAS\Parameter(name: 'io', in: 'query', description: 'Return only `input` or `output` channels.', required: false, schema: new OAS\Schema(type: 'string', enum: ['input', 'output']))]
    #[OAS\Parameter(name: 'hasFunction', in: 'query', description: 'Return only channels with (`true`) or without (`false`) chosen functions.', required: false, schema: new OAS\Schema(type: 'boolean'))]
    #[OAS\Parameter(name: 'skipIds', in: 'query', explode: false, required: false, schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer')))]
    #[OAS\Parameter(name: 'deviceIds', in: 'query', explode: false, required: false, schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'integer')))]
    #[OAS\Parameter(name: 'type', in: 'query', explode: false, required: false, schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelTypeEnumNames')))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['iodevice', 'location', 'connected', 'state', 'supportedFunctions', 'relationsCount', 'actionTriggers', 'userIcon']))
    )]
    #[OAS\Parameter(description: 'Select an integration that the channels should be returned for.', in: 'query', name: 'forIntegration', required: false, schema: new OAS\Schema(type: 'string', enum: ['google-home', 'alexa']))]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Channel')))]
    public function getChannelsAction(Request $request) {
        $filters = function (QueryBuilder $builder, string $alias) use ($request) {
            if (($function = $request->get('function')) !== null) {
                $functionIds = EntityUtils::mapToIds(ChannelFunction::fromStrings(explode(',', $function)));
                $builder->andWhere("$alias.function IN(:functionIds)")->setParameter('functionIds', $functionIds);
            }
            if (($type = $request->get('type')) !== null) {
                $typeIds = EntityUtils::mapToIds(ChannelType::fromStrings(explode(',', $type)));
                $builder->andWhere("$alias.type IN(:typeIds)")->setParameter('typeIds', $typeIds);
            }
            if (($io = $request->get('io')) !== null) {
                Assertion::inArray($io, ['input', 'output']);
                $functionIds = $io == 'output' ? ChannelFunction::outputFunctions() : ChannelFunction::inputFunctions();
                $builder->andWhere("$alias.function IN(:ioFunctionIds)")->setParameter('ioFunctionIds', $functionIds);
            }
            if (($hasFunction = $request->get('hasFunction')) !== null) {
                if (filter_var($hasFunction, FILTER_VALIDATE_BOOLEAN)) {
                    $builder->andWhere("$alias.function != :noneFunctionId");
                } else {
                    $builder->andWhere("$alias.function = :noneFunctionId");
                }
                $builder->setParameter('noneFunctionId', ChannelFunction::NONE);
            }
            if (($skipIds = $request->get('skipIds')) !== null) {
                $skipIds = array_filter(array_map('intval', explode(',', $skipIds)));
                if ($skipIds) {
                    $builder->andWhere("$alias.id NOT IN(:skipIds)")->setParameter('skipIds', $skipIds);
                }
            }
            if (($deviceIds = $request->get('deviceIds')) !== null) {
                $deviceIds = array_filter(array_map('intval', explode(',', $deviceIds)));
                if ($deviceIds) {
                    $builder->andWhere("$alias.iodevice IN(:deviceIds)")->setParameter('deviceIds', $deviceIds);
                }
            }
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
        $channels = $this->channelRepository->findAllForUser($this->getUser(), $filters);
        $channels = $channels->filter(function (IODeviceChannel $channel) {
            return $this->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $channel);
        });
        $extraGroups = [];
        if (!ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            $extraGroups = ['iodevice.location'];
        }
        $result = $channels->getValues();
        $view = $this->serializedView($result, $request, $extraGroups);
        if (ApiVersions::V2_3()->isRequestedEqualOrGreaterThan($request)) {
            $view->setHeader('X-Total-Count', count($result));
        }
        return $view;
    }

    #[IsGranted('ROLE_CHANNELS_R')]
    #[Route('/channels/states', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/channels/states', operationId: 'getChannelsStates', summary: 'Get Channels states', tags: ['Channels'])]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(type: 'object')))]
    public function getChannelsStateAction(ChannelStateGetter $channelStateGetter, IODeviceRepository $deviceRepository) {
        [$channels, $devices] = $this->transactional(function () use ($deviceRepository, $channelStateGetter) {
            $channels = $this->channelRepository->findAllForUser($this->getUser())
                ->filter(fn(IODeviceChannel $channel) => $this->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $channel))
                ->map(function (IODeviceChannel $channel) use ($channelStateGetter) {
                    return [
                        'id' => $channel->getId(),
                        'iodeviceId' => $channel->getIoDevice()->getId(),
                        'state' => $channelStateGetter->getState($channel),
                        'checksum' => $channel->getChecksum(),
                    ];
                })
                ->toArray();
            $devices = $deviceRepository->findAllForUser($this->getUser())
                ->filter(fn(IODevice $device) => $this->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $device))
                ->map(function (IODevice $device) use ($channelStateGetter) {
                    return [
                        'id' => $device->getId(),
                        'connected' => $this->suplaServer->isDeviceConnected($device),
                        'checksum' => $device->getChecksum(),
                    ];
                })
                ->toArray();
            return [$channels, $devices];
        });
        return $this->view([
            'states' => $channels,
            'devices' => $devices,
        ]);
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_R') and is_granted('accessIdContains', subject)"),
        subject: 'channel'
    )]
    #[Route('/channels/{channel}', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/channels/{id}', operationId: 'getChannel', summary: 'Get Channel', tags: ['Channels'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['iodevice', 'location', 'connected', 'state', 'supportedFunctions', 'relationsCount', 'actionTriggers', 'userIcon']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Channel'))]
    public function getChannelAction(Request $request, IODeviceChannel $channel) {
        if (ApiVersions::V2_2()->isRequestedEqualOrGreaterThan($request)) {
            if (ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
                $extraGroups = ['location.relationsCount', 'channel.relationsCount'];
            } else {
                $extraGroups = ['iodevice.location'];
            }
            return $this->serializedView($channel, $request, $extraGroups);
        } else {
            $enabled = false;
            $connected = false;
            if ($channel->getIoDevice()->getEnabled()) {
                $enabled = true;
                $connected = $this->suplaServer->isChannelConnected($channel);
            }
            $result = array_merge(['connected' => $connected, 'enabled' => $enabled], $this->channelStateGetter->getState($channel));
            return $this->handleView($this->view($result, Response::HTTP_OK));
        }
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_RW') and is_granted('accessIdContains', subject)"),
        subject: 'channel'
    )]
    #[Route('/channels/{channel}', methods: ['PUT'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Put(
        path: '/channels/{id}',
        operationId: 'updateChannel',
        tags: ['Channels'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                properties: [
                    'functionId' => new OAS\Schema(ref: '#/components/schemas/ChannelFunctionEnumNames'),
                    'caption' => OAS\Type::String,
                    'altIcon' => OAS\Type::Integer,
                    'hidden' => OAS\Type::Boolean,
                    'locationId' => OAS\Type::Integer,
                    'inheritedLocation' => OAS\Type::Boolean,
                    'userIconId' => OAS\Type::Integer,
                    'config' => new OAS\Schema(ref: '#/components/schemas/ChannelConfig'),
                    'configBefore' => new OAS\Schema(ref: '#/components/schemas/ChannelConfig')
                ]
            )
        )
    )]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(description: 'Whether to perform actions that require data loss (e.g. delete schedules when changing channel function)', in: 'query', name: 'safe', required: false, schema: new OAS\Schema(type: 'boolean'))]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Channel'))]
    #[OAS\Response(response: '409', description: 'Channel update would result in data loss, and the safe parameter has been set to true.')]
    public function putChannelAction(
        Request $request,
        IODeviceChannel $channel,
        ChannelDependencies $channelDependencies,
        SubjectConfigTranslator $paramConfigTranslator,
        SupLanAclConfigurationSynchronizer $supLanAclSynchronizer,
        LocationRepository $locationRepository,
        UserIconRepository $userIconRepository
    ) {
        if (ApiVersions::V2_2()->isRequestedEqualOrGreaterThan($request)) {
            $requestData = $request->request->all();
            $result = $this->transactionWithAccountLock($channel->getUser(), function (EntityManagerInterface $em) use (
                $request,
                $requestData,
                $channel,
                $channelDependencies,
                $paramConfigTranslator,
                $supLanAclSynchronizer,
                $locationRepository,
                $userIconRepository
            ) {
                $em->refresh($channel, LockMode::PESSIMISTIC_WRITE);
                $previousConfig = $channel->getUserConfig();
                $newFunction = false;
                $functionHasBeenChanged = false;
                $newConfigToSet = $requestData['config'] ?? [];
                $changesConfirmed = ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)
                    ? !filter_var($request->get('safe', false), FILTER_VALIDATE_BOOLEAN)
                    : $request->get('confirm');
                if (ApiVersions::V3()->isRequestedEqualOrGreaterThan($request) && isset($requestData['config'])) {
                    Assertion::isArray($requestData['config'], null, 'config');
                    $currentConfig = json_decode(json_encode($paramConfigTranslator->getPublicConfig($channel)), true);
                    if (!$changesConfirmed || isset($requestData['configBefore'])) {
                        Assertion::keyExists($requestData, 'configBefore', 'You need to provide a configuration that has been fetched.');
                        Assertion::isArray($requestData['configBefore'], null, 'configBefore');
                        $configBefore = $requestData['configBefore'];
                    } else {
                        $configBefore = $currentConfig;
                    }
                    $newConfigToSet = ArrayUtils::mergeConfigs($configBefore, $newConfigToSet, $currentConfig);
                }
                if (isset($requestData['functionId'])) {
                    $function = ChannelFunction::fromString($requestData['functionId']);
                    $functionHasBeenChanged = $function->getId() !== $channel->getFunction()->getId();
                    if ($functionHasBeenChanged) {
                        $newFunction = $function;
                        Assertion::inArray(
                            $newFunction->getId(),
                            array_merge([ChannelFunction::NONE], EntityUtils::mapToIds(ChannelFunction::forChannel($channel))),
                            'Invalid function for channel.' // i18n
                        );
                        Assertion::false($channel->isVirtual(), 'Cannot change virtual channel function.');
                        if (!$changesConfirmed) {
                            $dependencies = $channelDependencies->getItemsThatDependOnFunction($channel);
                            $visibleDependencies = $channelDependencies->onlyDependenciesVisibleToUser($dependencies);
                            if (array_filter($visibleDependencies)) {
                                $view = $this->view(
                                    ['conflictOn' => 'function', 'dependencies' => $visibleDependencies],
                                    Response::HTTP_CONFLICT
                                );
                                $this->setSerializationGroups(
                                    $view,
                                    $request,
                                    ['scene', 'reaction.owningChannel'],
                                    ['scene', 'reaction.owningChannel']
                                );
                                return $view;
                            }
                        }
                        $cannotChangeMsg = 'Cannot change the channel function right now.'; // i18n
                        Assertion::true($this->suplaServer->userAction('BEFORE-CHANNEL-FUNCTION-CHANGE', $channel->getId()), $cannotChangeMsg);
                    }
                }
                if (!ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
                    $channelToReadConfig = new IODeviceChannel();
                    EntityUtils::setField($channelToReadConfig, 'id', $channel->getId());
                    EntityUtils::setField($channelToReadConfig, 'type', $channel->getType()->getId());
                    $functionId = $newFunction ? $newFunction->getId() : $channel->getFunction()->getId();
                    EntityUtils::setField($channelToReadConfig, 'function', $functionId);
                    $channelToReadConfig->setParam1($requestData['param1'] ?? 0);
                    $channelToReadConfig->setParam2($requestData['param2'] ?? 0);
                    $channelToReadConfig->setParam3($requestData['param3'] ?? 0);
                    $channelToReadConfig->setParam4($requestData['param4'] ?? 0);
                    $channelToReadConfig->setTextParam1($requestData['textParam1'] ?? null);
                    $channelToReadConfig->setTextParam2($requestData['textParam2'] ?? null);
                    $channelToReadConfig->setTextParam3($requestData['textParam3'] ?? null);
                    $newConfigToSet = $paramConfigTranslator->getConfig($channelToReadConfig);
                }
                $newLocation = false;
                if (isset($requestData['inheritedLocation']) && $requestData['inheritedLocation']) {
                    if (!$channel->hasInheritedLocation()) {
                        $newLocation = null;
                    }
                } elseif (isset($requestData['locationId'])) {
                    Assertion::integer($requestData['locationId']);
                    if ($channel->hasInheritedLocation() || $channel->getLocation()->getId() !== $requestData['locationId']) {
                        $location = $locationRepository->findForUser($channel->getUser(), $requestData['locationId']);
                        $newLocation = $location;
                    }
                }
                if ($newLocation !== false && !$changesConfirmed) {
                    $dependencies = $channelDependencies->getItemsThatDependOnLocation($channel);
                    $visibleDependencies = $channelDependencies->onlyDependenciesVisibleToUser($dependencies);
                    if (array_filter($visibleDependencies)) {
                        return $this->view(['conflictOn' => 'location', 'dependencies' => $visibleDependencies], Response::HTTP_CONFLICT);
                    }
                }
                $hiddenChanged = isset($requestData['hidden']) && $requestData['hidden'] !== $channel->getHidden();
                if ($hiddenChanged && !$changesConfirmed) {
                    $dependencies = $channelDependencies->getItemsThatDependOnVisibility($channel);
                    $visibleDependencies = $channelDependencies->onlyDependenciesVisibleToUser($dependencies);
                    if (array_filter($visibleDependencies)) {
                        return $this->view(['conflictOn' => 'hidden', 'dependencies' => $visibleDependencies], Response::HTTP_CONFLICT);
                    }
                }
                if (isset($requestData['caption'])) {
                    Assertion::string($requestData['caption']);
                    Assertion::maxLength($requestData['caption'], 100, 'Caption is too long.'); // i18n
                    $channel->setCaption($requestData['caption']);
                }
                if ($newFunction) {
                    $paramConfigTranslator->clearConfig($channel);
                    // The previous function's device-reported setting cannot establish support for the new function.
                    unset($newConfigToSet['localAlarmIndication']);
                    try {
                        $channelDependencies->clearDependencies($channel, false, $newFunction);
                    } catch (InvalidArgumentException $e) {
                        $e = 'You cannot change this function because it is required by another channel.'; // i18n
                        throw new ApiException($e);
                    }
                    $channel->setFunction($newFunction);
                    $channel->setUserIcon(null);
                    $channel->setAltIcon(0);
                    $em->persist($channel);
                }
                if (!$functionHasBeenChanged || !in_array($channel->getType()->getId(), [ChannelType::HVAC])) {
                    $paramConfigTranslator->setConfig($channel, $newConfigToSet);
                }
                if (isset($requestData['altIcon'])) {
                    Assertion::integer($requestData['altIcon']);
                    $channel->setAltIcon($requestData['altIcon']);
                }
                if (array_key_exists('userIconId', $requestData)) {
                    if ($requestData['userIconId'] === null) {
                        $channel->setUserIcon(null);
                    } else {
                        Assertion::integer($requestData['userIconId']);
                        $icon = $userIconRepository->findForUser($channel->getUser(), $requestData['userIconId']);
                        Assertion::eq(
                            $icon->getFunction()->getId(),
                            $channel->getFunction()->getId(),
                            'Chosen user icon is for other function.'
                        );
                        $channel->setUserIcon($icon);
                    }
                }
                if ($newLocation !== false) {
                    $channel->setLocation($newLocation);
                    $dependencies = $channelDependencies->getItemsThatDependOnLocation($channel);
                    foreach ($dependencies['channels'] as $depChannel) {
                        $depChannel->setLocation($channel->getLocation());
                        $em->persist($depChannel);
                    }
                }
                if ($hiddenChanged) {
                    $channel->setHidden(boolval($requestData['hidden']));
                    $dependencies = $channelDependencies->getItemsThatDependOnVisibility($channel);
                    foreach ($dependencies['channels'] as $depChannel) {
                        $depChannel->setHidden($channel->getHidden());
                        $em->persist($depChannel);
                    }
                }
                $em->persist($channel);
                $atIndex = 1;
                foreach ($this->channelRepository->findActionTriggers($channel) as $actionTrigger) {
                    $caption = trim(sprintf('%s AT#%d', $channel->getCaption(), $atIndex++));
                    $actionTrigger->setCaption($caption);
                    $em->persist($actionTrigger);
                }
                $supLanAclSynchronizer->synchronize($channel, $previousConfig, $newConfigToSet, $functionHasBeenChanged);
                if ($functionHasBeenChanged) {
                    $supLanAclSynchronizer->sourceFunctionChanged($channel);
                }
                return $channel;
            });
            return $result instanceof IODeviceChannel
                ? $this->getChannelAction($request, $result->clearRelationsCount())
                : $result;
        } else {
            $actionParams = json_decode($request->getContent(), true);
            $this->channelActionExecutor->executeAction($channel, ChannelFunctionAction::SET_RGBW_PARAMETERS(), $actionParams);
            return $this->handleView($this->view(null, Response::HTTP_OK));
        }
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_EA') and is_granted('accessIdContains', subject)"),
        subject: 'channel'
    )]
    #[Route('/channels/{channel}', methods: ['PATCH'])]
    #[OAS\Operation\Patch(
        path: '/channels/{id}',
        operationId: 'executeAction',
        tags: ['Channels'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                schema: new OAS\Schema(
                    description: 'Defines an action to execute on channel. The `action` key is always required. '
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
        content: new OAS\MediaType\Json(properties: ['status' => new OAS\Schema(type: 'integer', example: '400'), 'message' => new OAS\Schema(type: 'string', example: 'Cannot execute requested action on this channel.')])
    )]
    public function patchChannelAction(Request $request, IODeviceChannel $channel) {
        $params = json_decode($request->getContent(), true);
        Assertion::keyExists($params, 'action', 'Missing action.');
        $action = ChannelFunctionAction::fromString($params['action']);
        unset($params['action']);
        $this->channelActionExecutor->executeAction($channel, $action, $params);
        $status = ApiVersions::V2_2()->isRequestedEqualOrGreaterThan($request) ? Response::HTTP_NO_CONTENT : Response::HTTP_OK;
        $status = ApiVersions::V2_3()->isRequestedEqualOrGreaterThan($request) ? Response::HTTP_ACCEPTED : $status;
        return $this->handleView($this->view(null, $status));
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_RW') and is_granted('accessIdContains', subject)"),
        subject: 'channel'
    )]
    #[Route('/channels/{channel}/settings', methods: ['PATCH'])]
    #[OAS\Operation\Patch(
        path: '/channels/{id}/settings',
        operationId: 'configureChannel',
        tags: ['Channels'],
        requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(properties: ['action' => new OAS\Schema(type: 'string', enum: ['resetCounters', 'recalibrate', 'ocr:takePhoto'])]))
    )]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(
        response: '200',
        description: 'Success. actionResult is included for API v3 and later.',
        content: new OAS\MediaType\Json(schema: new OAS\Schema(allOf: [new OAS\Schema(ref: '#/components/schemas/Channel'), new OAS\Schema(properties: ['actionResult' => new OAS\Schema(ref: '#/components/schemas/CalcfgActionResult')])]))
    )]
    public function patchChannelSettingsAction(
        Request $request,
        IODeviceChannel $channel,
        SubjectConfigTranslator $paramConfigTranslator,
        ChannelStateGetter $channelStateGetter,
        SuplaOcrClient $ocr
    ) {
        $body = json_decode($request->getContent(), true);
        Assertion::keyExists($body, 'action', 'Missing action.');
        $channelConfig = $paramConfigTranslator->getConfig($channel);
        [$channel, $actionResult] = $this->transactional(function (EntityManagerInterface $em) use (
            $channelStateGetter,
            $ocr,
            $body,
            $channel,
            $channelConfig
        ) {
            $action = $body['action'];
            $result = null;
            if ($action === 'resetCounters') {
                Assertion::true($channelConfig['resetCountersAvailable'] ?? false, 'Cannot reset counters of this channel.');
                $result = $this->suplaServer->channelAction($channel, 'RESET-COUNTERS');
                Assertion::true($result->isAccepted(), 'Could not reset the counters.');
                if ($channelConfig['ocr'] ?? false) {
                    $ocr->resetCounter($channel);
                }
            } elseif ($action === 'recalibrate') {
                Assertion::true($channelConfig['recalibrateAvailable'] ?? false, 'Cannot recalibrate this channel.');
                $result = $this->suplaServer->channelAction($channel, 'RECALIBRATE');
                Assertion::true($result->isAccepted(), 'Could not recalibrate.');
            } elseif ($action === 'muteAlarm') {
                $state = $channelStateGetter->getState($channel);
                Assertion::true(
                    array_key_exists('soundAlarmOn', $state)
                        || CalcfgQueueEligibility::forChannel(
                            $channel,
                            CalcfgQueueEligibility::supportsMuteAlarm($channel),
                            false
                        )['muteAlarm'],
                    'Cannot mute alarm for this channel.'
                );
                $result = $this->suplaServer->channelAction($channel, 'MUTE-ALARM-SOUND');
                Assertion::true($result->isAccepted(), 'Could not mute alarm.');
            } elseif ($action === 'ocr:takePhoto') {
                Assertion::keyExists($channelConfig, 'ocr', 'This channel does not support OCR.');
                $result = $this->suplaServer->channelAction($channel, 'TAKE-OCR-PHOTO');
                Assertion::true($result->isAccepted(), 'Could not take OCR photo.');
            } elseif ($action === 'ocr:markLastMeasurementValid') {
                Assertion::keyExists($channelConfig, 'ocr', 'This channel does not support OCR.');
                Assertion::keyExists($body, 'imageId');
                $ocr->markLastMeasurementValid($channel, $body['imageId']);
            } elseif ($action === 'refreshState') {
                if (ChannelFlags::HAS_EXTENDED_CHANNEL_STATE()->isOn($channel->getFlags())) {
                    $this->suplaServer->channelAction($channel, 'UPDATE-CHANNEL-STATE');
                }
            } else {
                throw new ApiException('Invalid action given.');
            }
            $em->persist($channel);
            return [$channel, $result];
        });
        return $this->withActionResult($this->getChannelAction($request, $channel->clearRelationsCount()), $actionResult, $request);
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_R') and is_granted('accessIdContains', subject)"),
        subject: 'ioDevice'
    )]
    #[Route('/iodevices/{ioDevice}/channels', methods: ['GET'])]
    public function getIodeviceChannelsAction(Request $request, IODevice $ioDevice) {
        $channels = $this->channelRepository->findAllForUser(
            $this->getUser(),
            function (QueryBuilder $query, string $alias) use ($ioDevice) {
                $query->andWhere("$alias.iodevice = :io")->setParameter('io', $ioDevice);
            }
        );
        return $this->serializedView($channels, $request);
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_RW') and is_granted('accessIdContains', subject)"),
        subject: 'channel'
    )]
    #[Route('/channels/{channel}', methods: ['DELETE'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Delete(path: '/channels/{id}', operationId: 'deleteChannel', summary: 'Delete the channel', tags: ['Channels'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(description: 'Whether to perform actions that require data loss (e.g. delete schedules when deleting the channel)', in: 'query', name: 'safe', required: false, schema: new OAS\Schema(type: 'boolean'))]
    #[OAS\Response(response: '204', description: 'Success')]
    #[OAS\Response(response: '409', description: 'Channel deletion would result in data loss, and the safe parameter has been set to true.')]
    public function deleteChannelAction(
        IODeviceChannel $channel,
        Request $request,
        ChannelDependencies $channelDependencies,
        HiddenReadOnlyConfigFieldsUserConfigTranslator $hiddenConfigTranslator,
        SupLanAclConfigurationSynchronizer $supLanAclSynchronizer
    ) {
        $this->entityManager->detach($channel);
        $channel = $this->entityManager->find(IODeviceChannel::class, $channel->getId());
        $result = $this->transactionWithAccountLock($channel->getUser(), function (EntityManagerInterface $em) use (
            $channelDependencies,
            $channel,
            $hiddenConfigTranslator,
            $supLanAclSynchronizer,
            $request
        ) {
            $em->refresh($channel, LockMode::PESSIMISTIC_WRITE);
            if (!$channel->isDeletable()) {
                throw new ApiException('Cannot delete this channel.', Response::HTTP_FORBIDDEN);
            }
            if (filter_var($request->get('safe', false), FILTER_VALIDATE_BOOLEAN)) {
                $dependencies = $channelDependencies->getItemsThatDependOnFunction($channel);
                $channelsToRemoveWith = $channelDependencies->getChannelsToRemoveWith($channel);
                foreach ($channelsToRemoveWith as $channelToRemove) {
                    $dependencies = array_merge_recursive($dependencies, $channelDependencies->getItemsThatDependOnFunction($channelToRemove));
                }
                $dependencies = array_map(fn(array $deps) => EntityUtils::uniqueByIds($deps), $dependencies);
                if ($dependencies['channels'] ?? []) {
                    $removedIds = EntityUtils::mapToIds($channelsToRemoveWith);
                    $dependencies['channels'] = array_values(array_filter(
                        $dependencies['channels'],
                        fn(IODeviceChannel $ch) => !in_array($ch->getId(), $removedIds)
                    ));
                }
                if (count(array_filter($dependencies)) || $channelsToRemoveWith) {
                    $view = $this->view([
                        'conflictOn' => 'deletion',
                        'dependencies' => $dependencies,
                        'channelsToRemove' => $channelsToRemoveWith,
                    ], Response::HTTP_CONFLICT);
                    $this->setSerializationGroups(
                        $view,
                        $request,
                        ['scene', 'reaction.owningChannel'],
                        ['scene', 'reaction.owningChannel']
                    );
                    return $view;
                }
            }
            $channelsToRemoveWith = $channelDependencies->getChannelsToRemoveWith($channel);
            $idsToRemove = EntityUtils::mapToIds($channelsToRemoveWith);
            $idsToRemove[] = $channel->getId();
            $hiddenConfigTranslator->setIdsToIgnore($idsToRemove);
            $channelDependencies->clearDependencies($channel, true);
            foreach ($channelsToRemoveWith as $channelToRemove) {
                $channelDependencies->clearDependencies($channelToRemove, true);
                $em->remove($channelToRemove);
            }
            $channelId = $channel->getId();
            if ($channel->getSubDeviceId() > 0) {
                $subDevice = $em->getRepository(SubDevice::class)->findOneBy([
                    'id' => $channel->getSubDeviceId(),
                    'device' => $channel->getIoDevice(),
                ]);
                if ($subDevice) {
                    $em->remove($subDevice);
                }
            }
            $device = $em->find(IODevice::class, $channel->getIoDevice()->getId());
            $em->remove($channel);
            $device->onChannelRemoved();
            $em->persist($device);
            $em->flush();
            foreach ($idsToRemove as $removedId) {
                $supLanAclSynchronizer->channelDeleted($channel->getUser()->getId(), $removedId);
            }
            $this->suplaServer->userAction('ON-CHANNEL-DELETED', [$device->getId(), $channelId]);
        });
        return $result ?? new Response('', Response::HTTP_NO_CONTENT);
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_RW') and is_granted('accessIdContains', subject)"),
        subject: 'channel'
    )]
    #[Route('/channels/{channel}/subdevice', requirements: ['channel' => '^\d+$'], methods: ['PATCH'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Patch(
        path: '/channels/{channelId}/subdevice',
        operationId: 'executeSubDeviceAction',
        tags: ['Channels'],
        requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(properties: ['action' => OAS\Type::String]))
    )]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'channelId', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(
        response: '200',
        description: 'Success. actionResult is included for API v3 and later.',
        content: new OAS\MediaType\Json(schema: new OAS\Schema(allOf: [new OAS\Schema(ref: '#/components/schemas/Channel'), new OAS\Schema(properties: ['actionResult' => new OAS\Schema(ref: '#/components/schemas/CalcfgActionResult')])]))
    )]
    public function patchSubdeviceAction(Request $request, IODeviceChannel $channel) {
        $body = json_decode($request->getContent(), true);
        Assertion::keyExists($body, 'action', 'Missing action.');
        if ($body['action'] === 'identify') {
            Assertion::true(
                ChannelFlags::IDENTIFY_SUBDEVICE_AVAILABLE()->isOn($channel->getFlags()),
                'Device identification is unsupported in the firmware.' // i18n
            );
            $result = $this->suplaServer->channelAction($channel, 'IDENTIFY-SUBDEVICE');
            Assertion::true($result->isAccepted(), 'Could not send the identify command.'); // i18n
        } elseif ($body['action'] === 'restart') {
            Assertion::true(
                ChannelFlags::RESTART_SUBDEVICE_AVAILABLE()->isOn($channel->getFlags()),
                'Remote restart is unsupported in the firmware.' // i18n
            );
            $result = $this->suplaServer->channelAction($channel, 'RESTART-SUBDEVICE');
            Assertion::true($result->isAccepted(), 'Could not restart the device.'); // i18n
        } else {
            throw new ApiException('Invalid action given.');
        }
        return $this->withActionResult($this->getChannelAction($request, $channel->clearRelationsCount()), $result, $request);
    }

    #[IsGranted('ROLE_CHANNELS_RW')]
    #[Route('/channels', methods: ['POST'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Post(path: '/channels', operationId: 'createVirtualChannel', tags: ['Channels'], requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(properties: ['virtualChannelType' => OAS\Type::Integer])))]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Channel'))]
    public function createVirtualChannelAction(Request $request, VirtualChannelFactory $channelFactory) {
        $user = $this->getUser();
        Assertion::lessThan(
            $user->getChannels()->filter(fn(IODeviceChannel $ch) => $ch->isVirtual())->count(),
            $user->getLimits()['virtualChannels'],
            'Data sources limit has been exceeded' // i18n
        );
        $body = json_decode($request->getContent(), true);
        Assertion::keyExists($body, 'virtualChannelType', 'Missing virtual channel type.');
        Assertion::keyExists($body, 'virtualChannelConfig', 'Missing virtual channel type.');
        Assertion::true(VirtualChannelType::isValid($body['virtualChannelType']), 'Invalid virtual channel type.');
        Assertion::isArray($body['virtualChannelConfig'], 'Invalid virtual channel config.');
        $type = new VirtualChannelType($body['virtualChannelType']);
        $channel = $channelFactory->createVirtualChannel($user, $type, $body['virtualChannelConfig']);
        return $this->serializedView($channel, $request, [], Response::HTTP_CREATED);
    }
}
