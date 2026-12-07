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

    public function __construct(
        private EntityManagerInterface $entityManager,
        private HvacThermostatConfigTranslator $hvacTranslator
    ) {
    }

    public function synchronize(IODeviceChannel $channel, array $previousConfig, array $changes, bool $functionChanged): void {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new LogicException('SupLAN configuration synchronization requires a transaction and account lock.');
        }
        foreach (self::READ_REFERENCES as $key) {
            $this->synchronizeReference($channel, $previousConfig, $changes, $functionChanged, $key);
        }
    }

    private function synchronizeReference(
        IODeviceChannel $channel,
        array $previousConfig,
        array $changes,
        bool $functionChanged,
        string $key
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

        $connection = $this->entityManager->getConnection();
        $entryId = $connection->fetchOne(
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

        $pairs = [];
        if ($entry) {
            $oldSource = $entry->getSourceDevice()->getId();
            $oldDestination = $entry->getDestinationDevice()->getId();
            $pairs["$oldSource:$oldDestination"] = [$oldSource, $oldDestination, false];
            $this->entityManager->remove($entry);
            // Doctrine inserts before deletes; release the unique configuration slot first.
            $this->entityManager->flush();
        }
        if ($source) {
            $sourceDevice = $source->getIoDevice()->getId();
            $destinationDevice = $channel->getIoDevice()->getId();
            $pairs["$sourceDevice:$destinationDevice"] = [$sourceDevice, $destinationDevice, true];
            $this->entityManager->persist(SupLanAcl::configurationRead($source, $channel, $key));
        }
        if (!$pairs) {
            return;
        }
        $this->entityManager->flush();
        uasort($pairs, fn(array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        foreach ($pairs as [$sourceDevice, $destinationDevice, $create]) {
            $connection->executeStatement(
                'CALL supla_suplan_project(?, ?, ?, ?)',
                [$channel->getUser()->getId(), $sourceDevice, $destinationDevice, (int)$create]
            );
        }
    }
    public function sourceFunctionChanged(IODeviceChannel $source): void {
        /** @var SupLanAcl[] $entries */
        $entries = $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(SupLanAcl::class, 'a')
            ->where('a.user = :user AND a.sourceChannel = :source')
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
