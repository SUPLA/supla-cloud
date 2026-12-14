<?php
/*
 Copyright (C) AC SOFTWARE SP. Z O.O.

 This program is free software; you can redistribute it and/or
 modify it under the terms of the GNU General Public License
 as published by the Free Software Foundation; either version 2
 of the License, or (at your option) any later version.
 */

namespace App\Controller\Api;

use App\Auth\Voter\AccessIdSecurityVoter;
use App\Auth\SuplaOAuth2Authenticator;
use App\Entity\Main\SupLanAcl;
use App\Enums\SupLanAclOrigin;
use App\Enums\SupLanAclPermissions;
use App\Enums\SupLanAclStatus;
use App\Enums\IoDeviceFlags;
use App\Model\Transactional;
use App\Model\SupLan\SupLanAclConfigurationSynchronizer;
use Assert\Assertion;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use OpenApi\Spec as OAS;
use Symfony\Component\Routing\Attribute\Route;

#[OAS\Schema(
    component: 'ResourceAccessEntry',
    properties: [
        'id' => OAS\Type::Integer,
        'origin' => new OAS\Schema(type: 'string', enum: ['CONFIGURATION', 'MANUAL']),
        'permissions' => new OAS\Schema(type: 'array', description: 'CONTROL also includes READ.', items: new OAS\Schema\Items(type: 'string', enum: ['READ', 'CONTROL', 'ACTION'])),
        'status' => new OAS\Schema(type: 'string', enum: ['pending', 'accepted', 'rejected']),
        'revision' => OAS\Type::Integer,
        'actions' => new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string'))
    ]
)]
class SupLanController extends RestController {
    use Transactional;

    public function __construct(
        private EntityManagerInterface $resourceAccessEntityManager,
        private SupLanAclConfigurationSynchronizer $supLanAclSynchronizer
    ) {
    }

    #[IsGranted(new Expression("is_granted('ROLE_CHANNELS_R') and is_granted('ROLE_IODEVICES_R')"))]
    #[Route('/resource-access', name: 'resourceAccess_list', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/resource-access')]
    #[OAS\Parameter(name: 'deviceId', in: 'query', schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(name: 'status', in: 'query', schema: new OAS\Schema(type: 'string', enum: ['pending', 'accepted', 'rejected']))]
    #[OAS\Parameter(name: 'permission', in: 'query', schema: new OAS\Schema(type: 'string', enum: ['READ', 'CONTROL', 'ACTION']))]
    #[OAS\Response(
        response: 200,
        description: 'Resource access entries',
        content: new OAS\MediaType\Json(type: 'object', properties: ['items' => new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ResourceAccessEntry'))])
    )]
    public function listAction(Request $request): JsonResponse {
        $statusFilter = $request->query->get('status');
        $status = $statusFilter !== null ? SupLanAclStatus::fromString($statusFilter)->getValue() : null;
        $permission = $request->query->get('permission');
        if ($permission !== null) {
            $permission = strtoupper($permission);
        }
        if ($permission !== null && !in_array($permission, ['READ', 'CONTROL', 'ACTION'], true)) {
            throw new BadRequestHttpException('Invalid permission filter.');
        }

        $builder = $this->resourceAccessEntityManager->createQueryBuilder()
            ->select('a', 'source', 'sourceChannel', 'destination', 'configuration', 'bindingTarget')
            ->from(SupLanAcl::class, 'a')
            ->join('a.sourceDevice', 'source')
            ->join('a.sourceChannel', 'sourceChannel')
            ->join('a.destinationDevice', 'destination')
            ->leftJoin('a.configurationChannel', 'configuration')
            ->leftJoin('a.bindingTargetChannel', 'bindingTarget')
            ->where('a.user = :user')
            ->andWhere('source.user = :user')
            ->andWhere('destination.user = :user')
            ->andWhere('sourceChannel.user = :user')
            ->andWhere('sourceChannel.iodevice = source')
            ->andWhere('(a.configurationChannel IS NULL OR configuration.user = :user)')
            ->andWhere('(a.configurationChannel IS NULL OR configuration.iodevice = source OR configuration.iodevice = destination)')
            ->andWhere('(a.bindingTargetChannel IS NULL OR bindingTarget.user = :user)')
            ->andWhere('(a.bindingTargetChannel IS NULL OR bindingTarget.iodevice = destination)')
            ->setParameter('user', $this->getUser())
            ->orderBy('a.id', 'ASC');
        $accessId = $request->attributes->get(SuplaOAuth2Authenticator::REQUEST_ATTRIBUTE_ACCESS_ID);
        if ($accessId) {
            $locationIds = $accessId->getLocations()->map(fn($location) => $location->getId())->toArray();
            if (!$locationIds) {
                return new JsonResponse(['items' => []]);
            }
            $builder
                ->join('source.location', 'sourceLocation')
                ->join('destination.location', 'destinationLocation')
                ->leftJoin('configuration.iodevice', 'configurationDevice')
                ->leftJoin('bindingTarget.iodevice', 'bindingDevice')
                ->andWhere('sourceLocation.id IN (:locations)')
                ->andWhere('destinationLocation.id IN (:locations)')
                ->andWhere('COALESCE(IDENTITY(sourceChannel.location), IDENTITY(source.location)) IN (:locations)')
                ->andWhere(
                    '(a.configurationChannel IS NULL OR COALESCE(IDENTITY(configuration.location), '
                    . 'IDENTITY(configurationDevice.location)) IN (:locations))'
                )
                ->andWhere(
                    '(a.bindingTargetChannel IS NULL OR COALESCE(IDENTITY(bindingTarget.location), '
                    . 'IDENTITY(bindingDevice.location)) IN (:locations))'
                )
                ->setParameter('locations', $locationIds);
        }
        if (($deviceId = $request->query->get('deviceId')) !== null) {
            if (!ctype_digit((string)$deviceId) || (int)$deviceId < 1) {
                throw new BadRequestHttpException('Invalid deviceId.');
            }
            $builder->andWhere('(IDENTITY(a.sourceDevice) = :device OR IDENTITY(a.destinationDevice) = :device)')
                ->setParameter('device', (int)$deviceId);
        }
        if ($status !== null) {
            $builder->andWhere('a.status = :status')->setParameter('status', $status);
        }
        if ($permission !== null) {
            $matchingMasks = match ($permission) {
                'READ' => [1, 2, 3, 5, 6, 7],
                'CONTROL' => [2, 3, 6, 7],
                'ACTION' => [4, 5, 6, 7],
            };
            $builder->andWhere('a.permissions IN (:matchingMasks)')->setParameter('matchingMasks', $matchingMasks);
        }
        $entries = $builder->getQuery()->getResult();
        return new JsonResponse([
            'items' => array_map(fn(SupLanAcl $entry) => $this->toArray($entry), $entries),
        ]);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_RW') and is_granted('ROLE_IODEVICES_RW')"), subject: 'entry')]
    #[Route(
        '/resource-access/{entry}/{action}',
        requirements: ['entry' => '\d+', 'action' => 'approve|reject|remove'],
        name: 'resourceAccess_action',
        methods: ['POST']
    )]
    #[OAS\Operation\Post(
        path: '/resource-access/{entry}/{action}',
        requestBody: new OAS\RequestBody(
            required: true,
            content: new OAS\MediaType\Json(
                required: ['expectedStatus', 'permissions', 'revision'],
                properties: [
                    'expectedStatus' => new OAS\Schema(type: 'string', enum: ['pending', 'accepted', 'rejected']),
                    'permissions' => new OAS\Schema(
                        type: 'array',
                        description: 'Exact expected permissions as returned by the API; include READ whenever CONTROL is present.',
                        items: new OAS\Schema\Items(type: 'string', enum: ['READ', 'CONTROL', 'ACTION'])
                    ),
                    'revision' => OAS\Type::Integer
                ]
            )
        )
    )]
    #[OAS\Parameter(name: 'entry', in: 'path', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(name: 'action', in: 'path', required: true, schema: new OAS\Schema(type: 'string', enum: ['approve', 'reject', 'remove']))]
    #[OAS\Response(response: 200, description: 'Updated resource access entry', content: new OAS\MediaType\Json(ref: '#/components/schemas/ResourceAccessEntry'))]
    #[OAS\Response(response: 204, description: 'Resource access entry removed')]
    #[OAS\Response(response: 409, description: 'Snapshot is stale')]
    public function actionAction(SupLanAcl $entry, string $action, Request $request): Response {
        $content = $request->getContent();
        $rawData = json_decode($content);
        $data = json_decode($content, true);
        Assertion::isArray($data);
        Assertion::keyIsset($data, 'expectedStatus');
        Assertion::keyIsset($data, 'permissions');
        Assertion::keyIsset($data, 'revision');
        if (
            !is_object($rawData)
            || !property_exists($rawData, 'permissions')
            || !is_array($rawData->permissions)
        ) {
            throw new BadRequestHttpException('Permissions must be a JSON array.');
        }
        try {
            $expectedPermissions = SupLanAclPermissions::maskFromInput($data['permissions']);
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }
        Assertion::integer($data['revision']);
        $expectedStatus = SupLanAclStatus::fromString((string)$data['expectedStatus'])->getValue();
        $user = $this->getUser();
        $id = $entry->getId();
        try {
            $this->transactionWithAccountLock($user, function () use ($entry, $id, $action, $data, $expectedStatus, $expectedPermissions, $user): void {
                $lockedEntry = $this->resourceAccessEntityManager->createQuery(sprintf("SELECT a FROM %s a WHERE a.id = :id", SupLanAcl::class))
                    ->setParameter('id', $id)
                    ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                    ->setHint(Query::HINT_REFRESH, true)
                    ->getOneOrNullResult();
                if (!$lockedEntry) {
                    throw new NotFoundHttpException();
                }
                $this->refreshEntryRelations($entry, LockMode::PESSIMISTIC_WRITE);
                if (!$this->hasCurrentOwnership($entry) || !$this->canReadEntry($entry)) {
                    throw new NotFoundHttpException();
                }
                $sourceDevice = $entry->getSourceDevice();
                $destination = $entry->getDestinationDevice();
                $sourceChannel = $entry->getSourceChannel();
                $status = $entry->getStatus()->getValue();
                $permissions = $entry->getPermissions();
                $revision = $entry->getRevision();
                if ($entry->getOrigin()->getValue() !== SupLanAclOrigin::MANUAL) {
                    throw new ConflictHttpException('Automatic access entries cannot be changed manually.');
                }
                if (
                    $status !== $expectedStatus
                    || SupLanAclPermissions::semanticMask($permissions) !== SupLanAclPermissions::semanticMask($expectedPermissions)
                    || $revision !== (int)$data['revision']
                ) {
                    throw new ConflictHttpException(json_encode(['refreshRequired' => true]));
                }
                if ($action === 'approve' && $status === SupLanAclStatus::ACCEPTED) {
                    throw new ConflictHttpException('This access entry is already accepted.');
                }
                if ($action === 'approve') {
                    $destinationPeerEligible = !$destination->isVirtual()
                        && IoDeviceFlags::SUPLAN_SUPPORTED()->isOn($destination->getFlagsInt());
                    if (!$destinationPeerEligible) {
                        throw new ConflictHttpException('Destination is no longer eligible for Resource access.');
                    }
                    if (
                        $sourceChannel->getType()->getId() !== $entry->getSourceType()
                        || $sourceChannel->getFunction()->getId() !== $entry->getSourceFunction()
                    ) {
                        throw new ConflictHttpException('The resource changed; refresh before approving.');
                    }
                }
                if ($action === 'remove') {
                    $this->resourceAccessEntityManager->remove($entry);
                } else {
                    $newStatus = $action === 'approve' ? SupLanAclStatus::ACCEPTED : SupLanAclStatus::REJECTED;
                    if ($action === 'reject' && $status !== SupLanAclStatus::PENDING) {
                        throw new ConflictHttpException(json_encode(['refreshRequired' => true]));
                    }
                    $entry->decide(new SupLanAclStatus($newStatus));
                }
                $createPeer = $action === 'approve' && $entry->getPeerRequested();
                $this->resourceAccessEntityManager->flush();
                $this->supLanAclSynchronizer->persistAclRules($user->getId(), $sourceDevice->getId(), $destination->getId(), $createPeer);
                $this->suplaServer->postponeCommand('USER-ON-DEVICE-CONFIG-CHANGED', [$user->getId(), $destination->getId()]);
                $this->suplaServer->postponeCommand('USER-ON-DEVICE-CONFIG-CHANGED', [$user->getId(), $sourceDevice->getId()]);
            });
        } catch (ConflictHttpException $e) {
            if (str_contains($e->getMessage(), '"refreshRequired"')) {
                return new JsonResponse(['refreshRequired' => true], Response::HTTP_CONFLICT);
            }
            throw $e;
        }

        if ($action === 'remove') {
            return new Response(null, Response::HTTP_NO_CONTENT);
        }
        return new JsonResponse($this->toArray($entry));
    }

    private function canReadEntry(SupLanAcl $entry): bool {
        return $this->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $entry->getSourceChannel())
            && $this->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $entry->getSourceDevice())
            && $this->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $entry->getDestinationDevice())
            && (!$entry->getConfigurationChannel()
                || $this->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $entry->getConfigurationChannel()))
            && (!$entry->getBindingTargetChannel()
                || $this->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $entry->getBindingTargetChannel()));
    }

    private function refreshEntryRelations(SupLanAcl $entry, ?int $lockMode = null): void {
        $this->resourceAccessEntityManager->refresh($entry, $lockMode);
        $this->resourceAccessEntityManager->refresh($entry->getSourceDevice(), $lockMode);
        $this->resourceAccessEntityManager->refresh($entry->getSourceChannel(), $lockMode);
        $this->resourceAccessEntityManager->refresh($entry->getDestinationDevice(), $lockMode);
        if ($entry->getConfigurationChannel()) {
            $this->resourceAccessEntityManager->refresh($entry->getConfigurationChannel(), $lockMode);
        }
        if ($entry->getBindingTargetChannel()) {
            $this->resourceAccessEntityManager->refresh($entry->getBindingTargetChannel(), $lockMode);
        }
    }

    private function hasCurrentOwnership(SupLanAcl $entry): bool {
        $userId = $this->getUser()->getId();
        $source = $entry->getSourceDevice();
        $destination = $entry->getDestinationDevice();
        $channel = $entry->getSourceChannel();
        $configuration = $entry->getConfigurationChannel();
        $binding = $entry->getBindingTargetChannel();
        return $entry->getUser()->getId() === $userId
            && $source->getUser()->getId() === $userId
            && $destination->getUser()->getId() === $userId
            && $channel->getUser()->getId() === $userId
            && $channel->getIoDevice()->getId() === $source->getId()
            && (!$configuration || (
                    $configuration->getUser()->getId() === $userId
                    && in_array($configuration->getIoDevice()->getId(), [$source->getId(), $destination->getId()], true)
                ))
            && (!$binding || (
                    $binding->getUser()->getId() === $userId
                    && $binding->getIoDevice()->getId() === $destination->getId()
                ));
    }

    private function toArray(SupLanAcl $entry): array {
        $origin = $entry->getOrigin()->getValue() === SupLanAclOrigin::CONFIGURATION ? 'CONFIGURATION' : 'MANUAL';
        $status = [
            SupLanAclStatus::PENDING => 'PENDING',
            SupLanAclStatus::ACCEPTED => 'ACCEPTED',
            SupLanAclStatus::REJECTED => 'REJECTED',
        ][$entry->getStatus()->getValue()];
        $source = $entry->getSourceChannel();
        $sourceDevice = $entry->getSourceDevice();
        $destination = $entry->getDestinationDevice();
        $configuration = $entry->getConfigurationChannel();
        $bindingTarget = $entry->getBindingTargetChannel();
        $canManageEntries = $this->isGranted('ROLE_CHANNELS_RW') && $this->isGranted('ROLE_IODEVICES_RW');
        $actions = !$canManageEntries
            ? []
            : ($origin === 'MANUAL'
                ? ($status === 'PENDING' ? ['approve', 'reject', 'remove'] : ($status === 'REJECTED' ? ['approve', 'remove'] : ['remove']))
                : ['viewConfiguration']);
        return [
            'id' => $entry->getId(),
            'source' => [
                'deviceId' => $sourceDevice->getId(),
                'deviceName' => $sourceDevice->getName(),
                'deviceUrl' => '/devices/' . $sourceDevice->getId(),
                'channelId' => $source->getId(),
                'channelCaption' => $source->getCaption(),
                'channelUrl' => '/channels/' . $source->getId(),
            ],
            'destination' => [
                'deviceId' => $destination->getId(),
                'deviceName' => $destination->getName(),
                'deviceUrl' => '/devices/' . $destination->getId(),
            ],
            'origin' => $origin,
            'configuration' => $configuration ? [
                'channelId' => $configuration->getId(),
                'channelCaption' => $configuration->getCaption(),
                'channelUrl' => '/channels/' . $configuration->getId(),
                'key' => $entry->getConfigurationKey(),
                'bindingTarget' => $bindingTarget ? [
                    'channelId' => $bindingTarget->getId(),
                    'channelCaption' => $bindingTarget->getCaption(),
                    'channelUrl' => '/channels/' . $bindingTarget->getId(),
                ] : null,
            ] : null,
            'permissions' => SupLanAclPermissions::namesForMask($entry->getPermissions()),
            'status' => strtolower($status),
            'createdAt' => $entry->getCreatedAt()->format(DATE_ATOM),
            'decidedAt' => $entry->getDecidedAt()?->format(DATE_ATOM),
            'revision' => $entry->getRevision(),
            'actions' => $actions,
        ];
    }
}
