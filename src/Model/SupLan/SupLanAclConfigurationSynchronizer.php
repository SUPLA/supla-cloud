<?php

namespace App\Model\SupLan;

use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\SupLanAcl;
use App\Enums\ChannelType;
use App\Enums\IoDeviceFlags;
use App\Enums\SupLanAclOrigin;
use App\Exception\ApiException;
use App\Model\UserConfigTranslator\HvacReferenceCompatibility;
use App\Model\UserConfigTranslator\HvacThermostatConfigTranslator;
use App\Model\UserConfigTranslator\TankConfigTranslator;
use App\Model\UserConfigTranslator\ValveConfigTranslator;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;

readonly class SupLanAclConfigurationSynchronizer {
    private const READ_REFERENCES = [
        'mainThermometerChannelId', 'auxThermometerChannelId', 'binarySensorChannelId', 'masterThermostatChannelId',
    ];
    private const OUTBOUND_READ_BINDINGS = ['pumpSwitchChannelId', 'heatOrColdSourceSwitchChannelId'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private HvacThermostatConfigTranslator $hvacTranslator,
        private TankConfigTranslator $tankTranslator,
        private ValveConfigTranslator $valveTranslator
    ) {
    }

    public function synchronize(IODeviceChannel $channel, array $previousConfig, array $changes, bool $functionChanged): void {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new LogicException('SupLAN configuration synchronization requires a transaction and account lock.');
        }
        $entriesToRemove = [];
        $entriesToCreate = [];
        $pairs = [];
        $this->synchronizeHvacRelations($channel, $previousConfig, $changes, $functionChanged, $entriesToRemove, $entriesToCreate, $pairs);
        $this->synchronizeTankSlots($channel, $previousConfig, $changes, $functionChanged, $entriesToRemove, $entriesToCreate, $pairs);
        $this->synchronizeValveSlots($channel, $previousConfig, $changes, $functionChanged, $entriesToRemove, $entriesToCreate, $pairs);

        foreach ($entriesToRemove as $entry) {
            $this->entityManager->remove($entry);
        }
        if ($entriesToRemove) {
            // Free unique configuration slots before inserting retargeted entries.
            $this->entityManager->flush();
        }
        foreach ($entriesToCreate as $entry) {
            $this->entityManager->persist($entry);
        }
        if ($entriesToCreate) {
            $this->entityManager->flush();
        }

        uasort($pairs, fn(array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        foreach ($pairs as [$sourceId, $destinationId, $create]) {
            $this->persistAclRules($channel->getUser()->getId(), $sourceId, $destinationId, $create);
        }
    }

    public function persistAclRules(int $userId, int $sourceId, int $destinationId, bool $createPeer): void {
        try {
            $this->entityManager->getConnection()->executeStatement(
                'CALL supla_suplan_project(?, ?, ?, ?)',
                [$userId, $sourceId, $destinationId, (int)$createPeer]
            );
        } catch (DriverException $e) {
            if ($e->getSQLState() === '45001') {
                throw new ApiException('SupLAN allows at most 70 bindings per source and destination device pair.', 400, $e);
            }
            throw $e;
        }
    }

    private function synchronizeValveSlots(
        IODeviceChannel $channel,
        array $previousConfig,
        array $changes,
        bool $functionChanged,
        array &$entriesToRemove,
        array &$entriesToCreate,
        array &$pairs
    ): void {
        if (!$functionChanged && !array_key_exists('floodSensorChannelIds', $changes)) {
            return;
        }
        $supportsValveSensors = $this->valveTranslator->supports($channel);
        if (!$supportsValveSensors && !$functionChanged) {
            return;
        }
        $previousSlots = $previousConfig['floodSensorChannelIds'] ?? [];
        $currentSlots = $channel->getUserConfigValue('floodSensorChannelIds', []);
        $previousSlots = is_array($previousSlots) && array_is_list($previousSlots) ? $previousSlots : [];
        $currentSlots = is_array($currentSlots) && array_is_list($currentSlots) ? $currentSlots : [];
        foreach (array_unique(array_merge(array_keys($previousSlots), array_keys($currentSlots))) as $index) {
            $key = "floodSensor:$index";
            $oldId = $previousSlots[$index] ?? null;
            $newId = $currentSlots[$index] ?? null;
            if (!$functionChanged && $oldId === $newId) {
                continue;
            }
            $entryId = $this->entityManager->getConnection()->fetchOne(
                'SELECT id FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ? FOR UPDATE',
                [$channel->getId(), $key]
            );
            /** @var SupLanAcl|null $entry */
            $entry = $entryId === false ? null : $this->entityManager->find(SupLanAcl::class, $entryId, LockMode::PESSIMISTIC_WRITE);
            $source = null;
            if ($supportsValveSensors && is_int($newId) && array_key_exists('floodSensorChannelIds', $changes)) {
                $candidate = $this->entityManager->getRepository(IODeviceChannel::class)->findForUser($channel->getUser(), $newId);
                if (
                    $candidate->getIoDevice()->getId() !== $channel->getIoDevice()->getId()
                    && $candidate->getType()->getId() === \App\Enums\ChannelType::SENSORNO
                    && $candidate->getFunction()->getId() === \App\Enums\ChannelFunction::FLOOD_SENSOR
                    && IoDeviceFlags::SUPLAN_SUPPORTED()->isOn($candidate->getIoDevice()->getFlagsInt())
                    && IoDeviceFlags::SUPLAN_SUPPORTED()->isOn($channel->getIoDevice()->getFlagsInt())
                    && !$candidate->isVirtual()
                    && !$candidate->getIoDevice()->isVirtual()
                    && !$channel->getIoDevice()->isVirtual()
                ) {
                    $source = $candidate;
                }
            }
            if (
                $source
                && in_array($newId, $previousSlots, true)
                && !$this->hasTransferableValveOccurrence($channel, $previousSlots, $currentSlots, $newId)
            ) {
                $source = null;
            }
            if ($entry && $source && $entry->getSourceChannel()->getId() === $source->getId()) {
                continue;
            }
            if ($entry) {
                $this->recordAffectedPair($pairs, $entry->getSourceDevice()->getId(), $entry->getDestinationDevice()->getId(), false);
                $entriesToRemove[] = $entry;
            }
            if ($source) {
                $this->recordAffectedPair($pairs, $source->getIoDevice()->getId(), $channel->getIoDevice()->getId(), true);
                $entriesToCreate[] = SupLanAcl::configurationRead(
                    source: $source,
                    destinationDevice: $channel->getIoDevice(),
                    configurationChannel: $channel,
                    configurationKey: $key
                );
            }
        }
    }

    private function hasTransferableValveOccurrence(
        IODeviceChannel $channel,
        array $previousSlots,
        array $currentSlots,
        int $sourceChannelId
    ): bool {
        foreach ($previousSlots as $index => $previousId) {
            if ($previousId !== $sourceChannelId || ($currentSlots[$index] ?? null) === $sourceChannelId) {
                continue;
            }
            if (
                $this->entityManager->getConnection()->fetchOne(
                    'SELECT 1 FROM supla_suplan_acl
                 WHERE configuration_channel_id = ? AND configuration_key = ?
                   AND source_channel_id = ? AND destination_device_id = ? AND origin = ?
                 LIMIT 1',
                    [
                    $channel->getId(),
                    "floodSensor:$index",
                    $sourceChannelId,
                    $channel->getIoDevice()->getId(),
                    \App\Enums\SupLanAclOrigin::CONFIGURATION,
                    ]
                )
            ) {
                return true;
            }
        }
        return false;
    }

    private function synchronizeHvacRelations(
        IODeviceChannel $channel,
        array $previousConfig,
        array $changes,
        bool $functionChanged,
        array &$entriesToRemove,
        array &$entriesToCreate,
        array &$pairs
    ): void {
        foreach (self::READ_REFERENCES as $key) {
            $this->synchronizeHvacReference(
                $channel,
                $previousConfig,
                $changes,
                $functionChanged,
                $key,
                $entriesToRemove,
                $entriesToCreate,
                $pairs
            );
        }
        foreach (self::OUTBOUND_READ_BINDINGS as $key) {
            $this->synchronizeHvacBinding(
                $channel,
                $previousConfig,
                $changes,
                $functionChanged,
                $key,
                $entriesToRemove,
                $entriesToCreate,
                $pairs
            );
        }
    }

    private function synchronizeTankSlots(
        IODeviceChannel $channel,
        array $previousConfig,
        array $changes,
        bool $functionChanged,
        array &$entriesToRemove,
        array &$entriesToCreate,
        array &$pairs
    ): void {
        if (
            !$functionChanged
            && !array_key_exists('levelSensors', $changes)
            && !array_key_exists('levelSensorChannelIds', $changes)
        ) {
            return;
        }
        $supportsTankSensors = $this->tankTranslator->supports($channel);
        if (!$supportsTankSensors && !$functionChanged) {
            return;
        }
        $previousSlots = $previousConfig['sensors'] ?? [];
        $currentSlots = $channel->getUserConfigValue('sensors', []);
        $previousSlots = is_array($previousSlots) && array_is_list($previousSlots) ? $previousSlots : [];
        $currentSlots = is_array($currentSlots) && array_is_list($currentSlots) ? $currentSlots : [];
        $keys = array_unique(array_merge(array_keys($previousSlots), array_keys($currentSlots)));
        foreach ($keys as $index) {
            $key = "sensor:$index";
            $oldId = is_array($previousSlots[$index] ?? null) ? ($previousSlots[$index]['channelId'] ?? null) : null;
            $newId = is_array($currentSlots[$index] ?? null) ? ($currentSlots[$index]['channelId'] ?? null) : null;
            if (!$functionChanged && $oldId === $newId) {
                continue;
            }
            $entryId = $this->entityManager->getConnection()->fetchOne(
                'SELECT id FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ? FOR UPDATE',
                [$channel->getId(), $key]
            );
            /** @var SupLanAcl|null $entry */
            $entry = $entryId === false ? null : $this->entityManager->find(SupLanAcl::class, $entryId, LockMode::PESSIMISTIC_WRITE);
            $source = null;
            if (
                $supportsTankSensors && is_int($newId)
                && (array_key_exists('levelSensors', $changes) || ($entry && $entry->getSourceChannel()->getId() === $newId))
            ) {
                $candidate = $this->entityManager->getRepository(IODeviceChannel::class)->findForUser($channel->getUser(), $newId);
                $functions = array_map(fn($function) => $function->getId(), ChannelType::functions()[ChannelType::SENSORNO]);
                if (
                    $candidate->getIoDevice()->getId() !== $channel->getIoDevice()->getId()
                    && $candidate->getType()->getId() === ChannelType::SENSORNO
                    && in_array($candidate->getFunction()->getId(), $functions, true)
                    && IoDeviceFlags::SUPLAN_SUPPORTED()->isOn($candidate->getIoDevice()->getFlagsInt())
                    && IoDeviceFlags::SUPLAN_SUPPORTED()->isOn($channel->getIoDevice()->getFlagsInt())
                    && !$candidate->isVirtual()
                    && !$candidate->getIoDevice()->isVirtual()
                    && !$channel->getIoDevice()->isVirtual()
                ) {
                    $source = $candidate;
                }
            }
            if ($entry && $source && $entry->getSourceChannel()->getId() === $source->getId()) {
                continue;
            }
            if ($entry) {
                $this->recordAffectedPair($pairs, $entry->getSourceDevice()->getId(), $entry->getDestinationDevice()->getId(), false);
                $entriesToRemove[] = $entry;
            }
            if ($source) {
                $this->recordAffectedPair($pairs, $source->getIoDevice()->getId(), $channel->getIoDevice()->getId(), true);
                $entriesToCreate[] = SupLanAcl::configurationRead(
                    source: $source,
                    destinationDevice: $channel->getIoDevice(),
                    configurationChannel: $channel,
                    configurationKey: $key
                );
            }
        }
    }

    private function synchronizeHvacBinding(
        IODeviceChannel $channel,
        array $previousConfig,
        array $changes,
        bool $functionChanged,
        string $key,
        array &$entriesToRemove,
        array &$entriesToCreate,
        array &$pairs
    ): void {
        if (
            !$functionChanged && (!array_key_exists($key, $changes)
                || ($previousConfig[$key] ?? null) === $channel->getUserConfigValue($key))
        ) {
            return;
        }
        $entryId = $this->entityManager->getConnection()->fetchOne(
            'SELECT id FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ? FOR UPDATE',
            [$channel->getId(), $key]
        );
        /** @var SupLanAcl|null $entry */
        $entry = $entryId === false ? null : $this->entityManager->find(SupLanAcl::class, $entryId, LockMode::PESSIMISTIC_WRITE);
        $target = null;
        $targetId = !$functionChanged && $this->hvacTranslator->supports($channel) ? $channel->getUserConfigValue($key) : null;
        if ($targetId) {
            $candidate = $this->entityManager->getRepository(IODeviceChannel::class)->findForUser($channel->getUser(), $targetId);
            if (
                $candidate->getIoDevice()->getId() !== $channel->getIoDevice()->getId()
                && HvacReferenceCompatibility::compatible($candidate, $key)
            ) {
                $target = $candidate;
            }
        }
        if (
            $entry && $target
            && $entry->getSourceChannel()->getId() === $channel->getId()
            && $entry->getDestinationDevice()->getId() === $target->getIoDevice()->getId()
            && $entry->getBindingTargetChannel()?->getId() === $target->getId()
        ) {
            return;
        }

        if ($entry) {
            $sourceId = $entry->getSourceDevice()->getId();
            $destinationId = $entry->getDestinationDevice()->getId();
            $this->recordAffectedPair($pairs, $sourceId, $destinationId, false);
            $entriesToRemove[] = $entry;
        }
        if ($target) {
            $sourceId = $channel->getIoDevice()->getId();
            $destinationId = $target->getIoDevice()->getId();
            $this->recordAffectedPair($pairs, $sourceId, $destinationId, true);
            $entriesToCreate[] = SupLanAcl::configurationRead(
                source: $channel,
                destinationDevice: $target->getIoDevice(),
                configurationChannel: $channel,
                configurationKey: $key,
                bindingTargetChannel: $target
            );
        }
    }

    private function synchronizeHvacReference(
        IODeviceChannel $channel,
        array $previousConfig,
        array $changes,
        bool $functionChanged,
        string $key,
        array &$entriesToRemove,
        array &$entriesToCreate,
        array &$pairs
    ): void {
        if (
            !$functionChanged && (!array_key_exists($key, $changes)
            || ($previousConfig[$key] ?? null) === $channel->getUserConfigValue($key))
        ) {
            return;
        }
        if (!$functionChanged && !$this->hvacTranslator->supports($channel)) {
            return;
        }

        $entryId = $this->entityManager->getConnection()->fetchOne(
            'SELECT id FROM supla_suplan_acl WHERE configuration_channel_id = ? AND configuration_key = ? FOR UPDATE',
            [$channel->getId(), $key]
        );
        /** @var SupLanAcl $entry */
        $entry = $entryId === false ? null : $this->entityManager->find(SupLanAcl::class, $entryId, LockMode::PESSIMISTIC_WRITE);
        $source = null;
        $sourceId = !$functionChanged && $this->hvacTranslator->supports($channel) ? $channel->getUserConfigValue($key) : null;
        if ($sourceId) {
            $candidate = $this->entityManager->getRepository(IODeviceChannel::class)->findForUser($channel->getUser(), $sourceId);
            if ($candidate->getIoDevice()->getId() !== $channel->getIoDevice()->getId()) {
                $source = $candidate;
            }
        }
        if (
            $entry && $source
            && $entry->getSourceChannel()->getId() === $source->getId()
            && $entry->getSourceDevice()->getId() === $source->getIoDevice()->getId()
            && $entry->getDestinationDevice()->getId() === $channel->getIoDevice()->getId()
        ) {
            return;
        }

        if ($entry) {
            $oldSource = $entry->getSourceDevice()->getId();
            $oldDestination = $entry->getDestinationDevice()->getId();
            $this->recordAffectedPair($pairs, $oldSource, $oldDestination, false);
            $entriesToRemove[] = $entry;
        }
        if ($source) {
            $sourceDevice = $source->getIoDevice()->getId();
            $destinationDevice = $channel->getIoDevice()->getId();
            $this->recordAffectedPair($pairs, $sourceDevice, $destinationDevice, true);
            $entriesToCreate[] = SupLanAcl::configurationRead(
                source: $source,
                destinationDevice: $channel->getIoDevice(),
                configurationChannel: $channel,
                configurationKey: $key
            );
        }
    }

    private function recordAffectedPair(array &$pairs, int $sourceId, int $destinationId, bool $create): void {
        $key = "$sourceId:$destinationId";
        $create = $create || ($pairs[$key][2] ?? false);
        $pairs[$key] = [$sourceId, $destinationId, $create];
    }

    public function sourceFunctionChanged(IODeviceChannel $source): void {
        /** @var SupLanAcl[] $entries */
        $entries = $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(SupLanAcl::class, 'a')
            ->where('a.user = :user AND (a.sourceChannel = :source OR a.bindingTargetChannel = :source)')
            ->orderBy('a.sourceDevice')
            ->addOrderBy('a.destinationDevice')
            ->addOrderBy('a.id')
            ->setParameter('user', $source->getUser())
            ->setParameter('source', $source)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(\Doctrine\ORM\Query::HINT_REFRESH, true)
            ->getResult();
        $pairs = [];
        foreach ($entries as $entry) {
            $sourceId = $entry->getSourceDevice()->getId();
            $destinationId = $entry->getDestinationDevice()->getId();
            $pairs["$sourceId:$destinationId"] = [$sourceId, $destinationId];
            if ($entry->getOrigin()->getValue() === SupLanAclOrigin::CONFIGURATION) {
                $key = $entry->getConfigurationKey();
                if (preg_match('/^sensor:\d+$/', $key)) {
                    $functions = array_map(fn($function) => $function->getId(), ChannelType::functions()[ChannelType::SENSORNO]);
                    if (
                        $entry->getPermissions() !== 1
                        || $source->getType()->getId() !== ChannelType::SENSORNO
                        || !in_array($source->getFunction()->getId(), $functions, true)
                    ) {
                        $this->entityManager->remove($entry);
                    } else {
                        $entry->updateSource($source);
                    }
                    continue;
                }
                if ($entry->getBindingTargetChannel()?->getId() === $source->getId()) {
                    if (
                        $entry->getPermissions() !== 1 || !in_array($key, self::OUTBOUND_READ_BINDINGS, true)
                        || !HvacReferenceCompatibility::compatible($source, $key)
                    ) {
                        $this->entityManager->remove($entry);
                    }
                    continue;
                }
                if (
                    $entry->getPermissions() !== 1 || !in_array($key, self::READ_REFERENCES, true)
                    || !HvacReferenceCompatibility::compatible($source, $key)
                ) {
                    $this->entityManager->remove($entry);
                } else {
                    $entry->updateSource($source);
                }
            }
        }
        $this->entityManager->flush();
        foreach ($pairs as [$sourceId, $destinationId]) {
            $this->persistAclRules($source->getUser()->getId(), $sourceId, $destinationId, false);
        }
    }

    public function channelDeleted(int $userId, int $channelId): void {
        $this->entityManager->getConnection()->executeStatement('CALL supla_suplan_resource_cleanup(?, ?)', [$userId, $channelId]);
    }

    public function deviceDeleted(int $userId, int $deviceId): void {
        $this->entityManager->getConnection()->executeStatement('CALL supla_suplan_cleanup(?, ?)', [$userId, $deviceId]);
    }
}
