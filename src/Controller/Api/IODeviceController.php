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
use App\Entity\Main\SubDevice;
use App\EventListener\UnavailableInMaintenance;
use App\Exception\ApiException;
use App\Message\Emails\ConfirmationAfterDeviceUnlockEmailNotification;
use App\Message\Emails\ConfirmDeviceUnlockEmailNotification;
use App\Model\ApiVersions;
use App\Model\Dependencies\ChannelDependencies;
use App\Model\Dependencies\IODeviceDependencies;
use App\Model\SupLan\SupLanAclConfigurationSynchronizer;
use App\Model\Transactional;
use App\Model\UserConfigTranslator\HiddenReadOnlyConfigFieldsUserConfigTranslator;
use App\Model\UserConfigTranslator\IODeviceConfigTranslator;
use App\Repository\IODeviceChannelRepository;
use App\Repository\IODeviceRepository;
use App\Serialization\RequestFiller\IODeviceRequestFiller;
use App\Supla\SuplaAutodiscover;
use App\Supla\SuplaServerAware;
use App\Utils\ArrayUtils;
use Assert\Assert;
use Assert\Assertion;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use OpenApi\Spec as OAS;
use Symfony\Component\Routing\Attribute\Route;

#[OAS\Schema(
    component: 'Device',
    type: 'object',
    properties: [
        'id' => new OAS\Schema(type: 'integer', description: 'Identifier'),
        'name' => new OAS\Schema(type: 'string', description: 'Device name set in the firmware.'),
        'comment' => new OAS\Schema(type: 'string', description: 'Device caption / comment given by the user.'),
        'gUIDString' => new OAS\Schema(type: 'string', description: 'Unique device identifier (GUID).'),
        'enabled' => OAS\Type::Boolean,
        'lastConnected' => new OAS\Schema(type: 'string', format: 'date-time'),
        'lastIpv4' => new OAS\Schema(type: 'string', format: 'ipv4'),
        'regDate' => new OAS\Schema(type: 'string', format: 'date-time'),
        'regIpv4' => new OAS\Schema(type: 'string', format: 'ipv4'),
        'softwareVersion' => OAS\Type::String,
        'productId' => OAS\Type::Integer,
        'manufacturer' => new OAS\Schema(type: 'object', properties: ['id' => OAS\Type::Integer, 'caption' => OAS\Type::String, 'name' => OAS\Type::String]),
        'locationId' => OAS\Type::Integer,
        'location' => new OAS\Schema(description: 'Device location, if requested by the `include` param', ref: '#/components/schemas/Location'),
        'originalLocationId' => OAS\Type::Integer,
        'originalLocation' => new OAS\Schema(description: 'Device location that was specified in the device config during the first connection, if requested by the `include` param', ref: '#/components/schemas/Location'),
        'channels' => new OAS\Schema(type: 'array', description: 'Channels that belongs to this device, if requested by the `include` param', items: new OAS\Schema\Items(ref: '#/components/schemas/Channel')),
        'connected' => new OAS\Schema(type: 'boolean', description: 'Whether the device is now connected to the SUPLA Server.'),
        'relationsCount' => new OAS\Schema(description: 'Counts of related entities.', properties: ['channels' => OAS\Type::Integer, 'channelsWithConflict' => OAS\Type::Integer]),
        'flags' => OAS\Type::Object,
        'isSleepModeEnabled' => OAS\Type::Boolean,
        'config' => new OAS\Schema(ref: '#/components/schemas/DeviceConfig'),
        'pairingResult' => OAS\Type::Object
    ]
)]
class IODeviceController extends RestController {
    use SuplaServerAware;
    use Transactional;

    /** @var IODeviceChannelRepository */
    private $iodeviceRepository;
    private MessageBusInterface $messageBus;

    public function __construct(IODeviceRepository $iodeviceRepository, MessageBusInterface $messageBus) {
        $this->iodeviceRepository = $iodeviceRepository;
        $this->messageBus = $messageBus;
    }

    protected function getDefaultAllowedSerializationGroups(Request $request): array {
        $groups = [
            'channels', 'location', 'originalLocation', 'connected', 'accessids', 'state', 'pairingResult',
            'channels' => 'iodevice.channels',
            'location' => 'iodevice.location',
            'originalLocation' => 'iodevice.originalLocation',
            'accessids' => 'location.accessids',
        ];
        if (!ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            $groups[] = 'schedules';
            $groups['schedules'] = 'iodevice.schedules';
        }
        return $groups;
    }

    #[IsGranted('ROLE_IODEVICES_R')]
    #[Route('/iodevices', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/iodevices', operationId: 'getIoDevices', summary: 'Get Devices', tags: ['Devices'])]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['channels', 'location', 'originalLocation', 'connected', 'accessids']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Device')))]
    public function getIodevicesAction(Request $request) {
        $result = [];
        $user = $this->getUser();
        if (ApiVersions::V2_2()->isRequestedEqualOrGreaterThan($request)) {
            $result = $this->iodeviceRepository->findAllForUser($this->getUser());
            $result = $result->filter(
                function (IODevice $device) {
                    return $this->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $device);
                }
            );
            $result = $result->getValues();
        } else {
            if ($user !== null) {
                foreach ($user->getIODevices() as $device) {
                    $channels = [];
                    foreach ($device->getChannels() as $channel) {
                        $channels[] = [
                            'id' => $channel->getId(),
                            'chnnel_number' => $channel->getChannelNumber(),
                            'caption' => $channel->getCaption(),
                            'type' => [
                                'name' => 'TYPE_' . $channel->getType()->getName(),
                                'id' => $channel->getType()->getId(),
                            ],
                            'function' => [
                                'name' => 'FNC_' . $channel->getFunction()->getName(),
                                'id' => $channel->getFunction()->getId(),
                            ],
                        ];
                    }
                    $result[] = [
                        'id' => $device->getId(),
                        'location_id' => $device->getLocation()->getId(),
                        'enabled' => $device->getEnabled(),
                        'name' => $device->getName(),
                        'comment' => $device->getComment(),
                        'registration' => [
                            'date' => $device->getRegDate()->getTimestamp(),
                            'ip_v4' => $device->getRegIpv4(),
                        ],
                        'last_connected' => [
                            'date' => $device->getLastConnected()->getTimestamp(),
                            'ip_v4' => $device->getLastIpv4(),
                        ],
                        'guid' => $device->getGUIDString(),
                        'software_version' => $device->getSoftwareVersion(),
                        'protocol_version' => $device->getProtocolVersion(),
                        'channels' => $channels,
                    ];
                }
            }
            $result = ['iodevices' => $result];
        }
        $view = $this->serializedView($result, $request);
        if (ApiVersions::V2_3()->isRequestedEqualOrGreaterThan($request)) {
            $view->setHeader('X-Total-Count', count($result));
        }
        return $view;
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_IODEVICES_R') and is_granted('accessIdContains', subject)"),
        subject: 'ioDevice'
    )]
    #[Route('/iodevices/{ioDevice}', requirements: ['ioDevice' => '^\d+$'], methods: ['GET'])]
    #[OAS\Operation\Get(path: '/iodevices/{id}', operationId: 'getIoDevice', summary: 'Get Device', tags: ['Devices'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(oneOf: [new OAS\Schema(type: 'integer'), new OAS\Schema(type: 'string')]))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['channels', 'location', 'originalLocation', 'connected', 'accessids', 'pairingResult']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Device'))]
    public function getIodeviceAction(Request $request, IODevice $ioDevice) {
        if (ApiVersions::V2_2()->isRequestedEqualOrGreaterThan($request)) {
            $result = $ioDevice;
        } else {
            $enabled = $ioDevice->getEnabled();
            $connected = $this->suplaServer->isDeviceConnected($ioDevice);

            $channels = [];

            foreach ($ioDevice->getChannels() as $channel) {
                $channels[] = [
                    'id' => $channel->getId(),
                    'chnnel_number' => $channel->getChannelNumber(),
                    'caption' => $channel->getCaption(),
                    'type' => [
                        'name' => 'TYPE_' . $channel->getType()->getName(),
                        'id' => $channel->getType()->getId(),
                    ],
                    'function' => [
                        'name' => 'FNC_' . $channel->getFunction()->getName(),
                        'id' => $channel->getFunction()->getId(),
                    ],
                ];
            }

            $result[] = [
                'id' => $ioDevice->getId(),
                'location_id' => $ioDevice->getLocation()->getId(),
                'enabled' => $enabled,
                'connected' => $connected,
                'name' => $ioDevice->getName(),
                'comment' => $ioDevice->getComment(),
                'registration' => [
                    'date' => $ioDevice->getRegDate()->getTimestamp(),
                    'ip_v4' => $ioDevice->getRegIpv4(),
                ],
                'last_connected' => [
                    'date' => $ioDevice->getLastConnected()->getTimestamp(),
                    'ip_v4' => $ioDevice->getLastIpv4(),
                ],
                'guid' => $ioDevice->getGUIDString(),
                'software_version' => $ioDevice->getSoftwareVersion(),
                'protocol_version' => $ioDevice->getProtocolVersion(),
                'channels' => $channels,
            ];
        }
        return $this->serializedView($result, $request, ['location.relationsCount', 'iodevice.relationsCount']);
    }

    /**
     * Documented above (id oneOf).
     */
    #[IsGranted('ROLE_IODEVICES_R')]
    #[Route('/iodevices/{guid}', methods: ['GET'])]
    public function getIodeviceByGuidAction(Request $request, string $guid, IODeviceRepository $repository) {
        $ioDevice = $repository->findForUserByGuid($this->getUser(), $guid);
        $this->denyAccessUnlessGranted('accessIdContains', $ioDevice);
        return $this->getIodeviceAction($request, $ioDevice);
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_IODEVICES_RW') and is_granted('accessIdContains', subject)"),
        subject: 'ioDevice'
    )]
    #[Route('/iodevices/{ioDevice}', methods: ['PUT'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Put(
        path: '/iodevices/{id}',
        operationId: 'updateDevice',
        tags: ['Devices'],
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                properties: [
                    'enabled' => OAS\Type::Boolean,
                    'comment' => OAS\Type::String,
                    'locationId' => OAS\Type::Integer,
                    'config' => new OAS\Schema(ref: '#/components/schemas/DeviceConfig'),
                    'configBefore' => new OAS\Schema(ref: '#/components/schemas/DeviceConfig')
                ]
            )
        )
    )]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(description: 'Whether to perform actions that require data loss (e.g. disable schedules when disabling the device)', in: 'query', name: 'safe', required: false, schema: new OAS\Schema(type: 'boolean'))]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/Device'))]
    #[OAS\Response(response: '409', description: 'Device update would result in data loss, and the safe parameter has been set to true.')]
    public function putIodeviceAction(
        Request $request,
        IODevice $ioDevice,
        IODeviceRequestFiller $requestFiller,
        IODeviceDependencies $deviceDependencies,
        IODeviceConfigTranslator $configTranslator
    ) {
        $result = $this->transactional(function (EntityManagerInterface $em) use (
            $requestFiller,
            $request,
            $ioDevice,
            $deviceDependencies,
            $configTranslator
        ) {
            $requestData = $request->request->all();
            $enabledChanged = array_key_exists('enabled', $requestData) && $ioDevice->getEnabled() !== $requestData['enabled'];
            $locationChanged = array_key_exists('locationId', $requestData)
                && $ioDevice->getLocation()->getId() !== $requestData['locationId'];
            $shouldAsk = ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)
                ? filter_var($request->get('safe', false), FILTER_VALIDATE_BOOLEAN)
                : !$request->get('confirm', false);
            if ($shouldAsk) {
                if ($locationChanged) {
                    $locationDependencies = $deviceDependencies->getItemsThatDependOnLocation($ioDevice);
                    $visibleDependencies = $deviceDependencies->onlyDependenciesVisibleToUser($locationDependencies);
                    if (array_filter($visibleDependencies) && $shouldAsk) {
                        return $this->view(['conflictOn' => 'location', 'dependencies' => $visibleDependencies], Response::HTTP_CONFLICT);
                    }
                }
                if ($enabledChanged && !$requestData['enabled']) {
                    $dependencies = $deviceDependencies->getItemsThatDependOnEnabled($ioDevice);
                    $dependencies = $deviceDependencies->onlyDependenciesVisibleToUser($dependencies);
                    $dependencies = $deviceDependencies->onlyDependenciesFromOtherDevices($dependencies, $ioDevice);
                    if (array_filter($dependencies)) {
                        $view = $this->view(['conflictOn' => 'enabled', 'dependencies' => $dependencies], Response::HTTP_CONFLICT);
                        $this->setSerializationGroups(
                            $view,
                            $request,
                            ['scene', 'reaction.owningChannel'],
                            ['scene', 'reaction.owningChannel']
                        );
                        return $view;
                    }
                }
            }
            if (isset($requestData['config']) && ApiVersions::V3()->isRequestedEqualOrGreaterThan($request)) {
                Assertion::isArray($requestData['config'], null, 'config');
                $currentConfig = json_decode(json_encode($configTranslator->getConfig($ioDevice)), true);
                if ($shouldAsk || isset($requestData['configBefore'])) {
                    Assertion::keyExists($requestData, 'configBefore', 'You need to provide a configuration that has been fetched.');
                    Assertion::isArray($requestData['configBefore'], null, 'configBefore');
                    $configBefore = $requestData['configBefore'];
                } else {
                    $configBefore = $currentConfig;
                }
                $requestData['config'] = ArrayUtils::mergeConfigs($configBefore, $requestData['config'], $currentConfig);
            }
            $requestFiller->fillFromData($requestData, $ioDevice);
            $em->persist($ioDevice);
            if ($locationChanged) {
                $deviceDependencies->updateLocation($ioDevice, $ioDevice->getLocation());
            }
            if ($enabledChanged && !$ioDevice->getEnabled()) {
                $deviceDependencies->disableDependencies($ioDevice);
            }
            return $this->serializedView($ioDevice, $request, ['iodevice.schedules']);
        });
        return $result;
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_IODEVICES_RW') and is_granted('accessIdContains', subject)"),
        subject: 'ioDevice'
    )]
    #[Route('/iodevices/{ioDevice}', requirements: ['ioDevice' => '^\d+$'], methods: ['PATCH'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Patch(path: '/iodevices/{id}', operationId: 'executeDeviceAction', tags: ['Devices'], requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(properties: ['action' => OAS\Type::String])))]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Response(
        response: '200',
        description: 'Success. actionResult is included for API v3 and later.',
        content: new OAS\MediaType\Json(schema: new OAS\Schema(allOf: [new OAS\Schema(ref: '#/components/schemas/Device'), new OAS\Schema(properties: ['actionResult' => new OAS\Schema(ref: '#/components/schemas/CalcfgActionResult')])]))
    )]
    public function patchIodeviceAction(Request $request, IODevice $ioDevice, SuplaAutodiscover $ad) {
        $body = json_decode($request->getContent(), true);
        Assertion::keyExists($body, 'action', 'Missing action.');
        [$device, $actionResult] = $this->transactional(function (EntityManagerInterface $em) use ($ad, $body, $ioDevice) {
            $action = $body['action'];
            $result = null;
            if ($action === 'enterConfigurationMode') {
                Assertion::true($ioDevice->getFlags()['enterConfigurationModeAvailable'], 'Action is unsupported in the firmware.');
                $result = $this->suplaServer->deviceAction($ioDevice, 'ENTER-CONFIGURATION-MODE');
                Assertion::true($result->isAccepted(), 'Could not enter the configuration mode.'); // i18n
            } elseif ($action === 'restartDevice') {
                Assertion::true($ioDevice->getFlags()['remoteRestartAvailable'], 'Action is unsupported in the firmware.');
                $result = $this->suplaServer->deviceAction($ioDevice, 'RESTART-DEVICE');
                Assertion::true($result->isAccepted(), 'Could not restart the device.'); // i18n
            } elseif ($action === 'otaCheckUpdates') {
                Assertion::true($ioDevice->getFlags()['automaticFirmwareUpdatesSupported'], 'Action is unsupported in the firmware.');
                $result = $this->suplaServer->deviceAction($ioDevice, 'OTA-CHECK-UPDATES');
                Assertion::true($result->isAccepted(), 'Could not check updates.'); // i18n
            } elseif ($action === 'otaPerformUpdate') {
                Assertion::true($ioDevice->getFlags()['automaticFirmwareUpdatesSupported'], 'Action is unsupported in the firmware.');
                $result = $this->suplaServer->deviceAction($ioDevice, 'OTA-PERFORM-UPDATE');
                Assertion::true($result->isAccepted(), 'Could not perform firmware update.'); // i18n
            } elseif ($action === 'factoryReset') {
                Assertion::true($ioDevice->getFlags()['factoryResetSupported'], 'Action is unsupported in the firmware.');
                $result = $this->suplaServer->deviceAction($ioDevice, 'FACTORY-RESET');
                Assertion::true($result->isAccepted(), 'Could not perform factory reset.'); // i18n
            } elseif ($action === 'setCfgModePassword') {
                $userToken = $this->getCurrentUserToken();
                Assertion::true($this->isGranted('ROLE_WEBAPP'), 'Device password can be changed from the web interface only.');
                Assertion::true($ioDevice->getFlags()['setCfgModePasswordSupported'], 'Action is unsupported in the firmware.');
                Assertion::keyExists($body, 'password', 'Missing password.');
                Assert::that($body['password'])->string()
                    ->minLength(5, 'Password is too short.') // i18n
                    ->maxLength(64, 'Password is too long.'); // i18n
                $result = $this->suplaServer->deviceAction($ioDevice, 'SET-CFG-MODE-PASSWORD', [base64_encode($body['password'])]);
                Assertion::true($result->isAccepted(), 'Could not set device password.'); // i18n
            } elseif ($action === 'pairSubdevice') {
                Assertion::true($ioDevice->getFlags()['pairingSubdevicesAvailable'], 'Action is unsupported in the firmware.');
                $result = $this->suplaServer->deviceAction($ioDevice, 'PAIR-SUBDEVICE');
                Assertion::true($result->isAccepted(), 'Could not enter the configuration mode.'); // i18n
            } elseif ($action === 'identifyDevice') {
                Assertion::true($ioDevice->getFlags()['identifyDeviceAvailable'], 'Action is unsupported in the firmware.');
                $result = $this->suplaServer->deviceAction($ioDevice, 'IDENTIFY-DEVICE');
                Assertion::true($result->isAccepted(), 'Could not send the identify command.'); // i18n
            } elseif ($action === 'setTime') {
                Assertion::keyExists($body, 'time', 'Missing time.');
                $timestamp = strtotime($body['time']);
                Assertion::integer($timestamp, 'Unsupported date format given.');
                $timezoneName = $this->getCurrentUserOrThrow()->getTimezone();
                $dateTime = new \DateTime($body['time']);
                $dateTime->setTimezone(new \DateTimeZone($timezoneName));
                $suplaDayOfWeek = intval($dateTime->format('w')) + 1; // 1 - Sunday, ... 7 - Monday
                $params = $dateTime->format("Y,n,j,$suplaDayOfWeek,G,i,s,") . base64_encode($timezoneName);
                $result = $this->suplaServer->deviceAction($ioDevice, 'DEVICE-SET-TIME', [$params]);
                Assertion::true($result->isAccepted(), 'Could not set the device time.'); // i18n
            } elseif ($action === 'unlock') {
                Assertion::keyExists($body, 'email');
                Assertion::email($body['email']);
                $unlockCode = $ad->requestDeviceUnlockCode($ioDevice, $body['email']);
                $email = new ConfirmDeviceUnlockEmailNotification($body['email'], $ioDevice, $unlockCode);
                $this->messageBus->dispatch($email);
            } else {
                throw new ApiException('Invalid action given.');
            }
            $em->persist($ioDevice);
            return [$ioDevice, $result];
        });
        return $this->withActionResult($this->getIodeviceAction($request, $device->clearRelationsCount()), $actionResult, $request);
    }

    #[IsGranted('ROLE_IODEVICES_R')]
    #[Route('/subdevices', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/subdevices', operationId: 'getSubDevices', tags: ['Devices'])]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(type: 'object')))]
    public function getSubdevicesAction(Request $request) {
        $subdevices = $this->entityManager->getRepository(SubDevice::class)
            ->createQueryBuilder('sd')
            ->innerJoin('sd.device', 'io')
            ->where('io.user = :user')
            ->setParameter('user', $this->getCurrentUser())
            ->getQuery()
            ->getResult();
        return $this->serializedView($subdevices, $request);
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_IODEVICES_RW') and is_granted('accessIdContains', subject)"),
        subject: 'ioDevice'
    )]
    #[Route('/iodevices/{ioDevice}', methods: ['DELETE'])]
    #[UnavailableInMaintenance]
    #[OAS\Operation\Delete(path: '/iodevices/{id}', operationId: 'deleteDevice', summary: 'Delete the device', tags: ['Devices'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'id', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(description: 'Whether to perform actions that require data loss (e.g. delete schedules when deleting the device)', in: 'query', name: 'safe', required: false, schema: new OAS\Schema(type: 'boolean'))]
    #[OAS\Response(response: '204', description: 'Success')]
    #[OAS\Response(response: '409', description: 'Device deletion would result in data loss, and the safe parameter has been set to true.')]
    public function deleteIodeviceAction(
        IODevice $ioDevice,
        Request $request,
        IODeviceDependencies $deviceDependencies,
        ChannelDependencies $channelDependencies,
        HiddenReadOnlyConfigFieldsUserConfigTranslator $hiddenConfigTranslator,
        SupLanAclConfigurationSynchronizer $supLanAclSynchronizer
    ) {
        $deviceId = $ioDevice->getId();
        $result = $this->transactionWithAccountLock($ioDevice->getUser(), function (EntityManagerInterface $em) use (
            $hiddenConfigTranslator,
            $channelDependencies,
            $deviceDependencies,
            $ioDevice,
            $supLanAclSynchronizer,
            $deviceId,
            $request
        ) {
            $em->refresh($ioDevice, LockMode::PESSIMISTIC_WRITE);
            if (filter_var($request->get('safe', false), FILTER_VALIDATE_BOOLEAN)) {
                $dependencies = $deviceDependencies->getItemsThatDependOnEnabled($ioDevice);
                $dependencies = $deviceDependencies->onlyDependenciesVisibleToUser($dependencies);
                $dependencies = $deviceDependencies->onlyDependenciesFromOtherDevices($dependencies, $ioDevice);
                if (count(array_filter($dependencies))) {
                    $view = $this->view(['conflictOn' => 'deletion', 'dependencies' => $dependencies], Response::HTTP_CONFLICT);
                    $this->setSerializationGroups(
                        $view,
                        $request,
                        ['scene', 'reaction.owningChannel'],
                        ['scene', 'reaction.owningChannel']
                    );
                    return $view;
                }
            }
            $cannotDeleteMsg = 'Cannot delete this I/O Device right now.'; // i18n
            Assertion::true($this->suplaServer->userAction('BEFORE-DEVICE-DELETE', $ioDevice->getId()), $cannotDeleteMsg);
            $userId = $ioDevice->getUser()->getId();
            $hiddenConfigTranslator->setIdsToIgnore(EntityUtils::mapToIds($ioDevice->getChannels()));
            foreach ($ioDevice->getChannels() as $channel) {
                $channelDependencies->clearDependencies($channel, true);
            }
            foreach ($ioDevice->getChannels() as $channel) {
                $em->remove($channel);
            }
            $em->remove($ioDevice);
            $em->flush();
            $supLanAclSynchronizer->deviceDeleted($userId, $deviceId);
        });
        if ($result) {
            return $result;
        }
        $this->suplaServer->reconnect();
        $this->suplaServer->userAction('ON-DEVICE-DELETED', $deviceId);
        return new Response('', Response::HTTP_NO_CONTENT);
    }

    #[Route('/confirm-device-unlock/{device}', methods: ['PATCH'])]
    #[UnavailableInMaintenance]
    public function confirmDeviceUnlockAction(IODevice $device, Request $request, SuplaAutodiscover $ad) {
        if (!$device->isLocked()) {
            throw $this->createNotFoundException();
        }
        $body = json_decode($request->getContent(), true);
        Assertion::isArray($body);
        Assertion::keyExists($body, 'code');
        $unlockCode = $body['code'];
        Assertion::string($unlockCode);
        $ad->unlockDevice($device, $unlockCode);
        $this->transactional(function (EntityManagerInterface $em) use ($device) {
            $device->unlock();
            $em->persist($device);
        });
        $email = new ConfirmationAfterDeviceUnlockEmailNotification($device);
        $this->messageBus->dispatch($email);
        return $this->view($device);
    }
}
