<?php

namespace App\Model\SupLan;

use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\SupLanAcl;
use App\Enums\SupLanAclOrigin;
use App\Model\UserConfigTranslator\HvacReferenceCompatibility;
use App\Model\UserConfigTranslator\HvacThermostatConfigTranslator;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;

class SupLanAclConfigurationSynchronizer {
    private const READ_REFERENCES = [
        'mainThermometerChannelId', 'auxThermometerChannelId', 'binarySensorChannelId', 'masterThermostatChannelId',
    ];
    private const OUTBOUND_READ_BINDINGS = ['pumpSwitchChannelId', 'heatOrColdSourceSwitchChannelId'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private HvacThermostatConfigTranslator $hvacTranslator
    ) {
    }

    public function synchronize(IODeviceChannel $channel, array $previousConfig, array $changes, bool $functionChanged): void {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new LogicException('SupLAN configuration synchronization requires a transaction and account lock.');
        }
        $entriesToRemove = [];
        $entriesToCreate = [];
        $pairs = [];
        foreach (self::READ_REFERENCES as $key) {
            $this->synchronizeReference(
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
            $this->synchronizeBinding(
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
            $this->entityManager->getConnection()->executeStatement(
                'CALL supla_suplan_project(?, ?, ?, ?)',
                [$channel->getUser()->getId(), $sourceId, $destinationId, (int)$create]
            );
        }
    }

    private function synchronizeBinding(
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

    private function synchronizeReference(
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
            $this->entityManager->getConnection()->executeStatement(
                'CALL supla_suplan_project(?, ?, ?, 0)',
                [$source->getUser()->getId(), $sourceId, $destinationId]
            );
        }
    }

    public function channelDeleted(int $userId, int $channelId): void {
        $this->entityManager->getConnection()->executeStatement('CALL supla_suplan_resource_cleanup(?, ?)', [$userId, $channelId]);
    }

    public function deviceDeleted(int $userId, int $deviceId): void {
        $this->entityManager->getConnection()->executeStatement('CALL supla_suplan_cleanup(?, ?)', [$userId, $deviceId]);
    }
}
