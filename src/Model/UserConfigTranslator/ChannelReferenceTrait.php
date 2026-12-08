<?php

namespace App\Model\UserConfigTranslator;

use App\Auth\Voter\AccessIdSecurityVoter;
use App\Entity\Main\IODeviceChannel;
use App\Enums\IoDeviceFlags;
use Assert\Assertion;
use Doctrine\DBAL\LockMode;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

trait ChannelReferenceTrait {
    private function lockReference(IODeviceChannel $subject, IODeviceChannel $candidate, int $channelId): IODeviceChannel {
        $repository = $this->entityManager->getRepository(IODeviceChannel::class);
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->refresh($candidate, LockMode::PESSIMISTIC_WRITE);
            $candidate = $repository->findForUser($subject->getUser(), $channelId);
            $this->entityManager->refresh($candidate->getIoDevice(), LockMode::PESSIMISTIC_WRITE);
            if ($candidate->getIoDevice()->getId() !== $subject->getIoDevice()->getId()) {
                $this->entityManager->refresh($subject->getIoDevice(), LockMode::PESSIMISTIC_WRITE);
            }
        }
        return $candidate;
    }

    private function assertReferenceAccess(IODeviceChannel $candidate): void {
        if (!$this->authorizationChecker->isGranted(AccessIdSecurityVoter::PERMISSION_NAME, $candidate)) {
            throw new AccessDeniedException();
        }
    }

    private function assertPhysicalReference(IODeviceChannel $subject, IODeviceChannel $candidate): void {
        Assertion::false($candidate->isVirtual());
        Assertion::false($candidate->getIoDevice()->isVirtual());
        Assertion::false($subject->getIoDevice()->isVirtual());
    }

    private function sensorForUser(IODeviceChannel $subject, int $channelId): IODeviceChannel {
        try {
            $candidate = $this->entityManager->getRepository(IODeviceChannel::class)->findForUser($subject->getUser(), $channelId);
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $exception) {
            throw new \InvalidArgumentException('Invalid channel ID given: ' . $channelId, previous: $exception);
        }
        $candidate = $this->lockReference($subject, $candidate, $channelId);
        if ($candidate->getIoDevice()->getId() !== $subject->getIoDevice()->getId()) {
            $this->assertPhysicalReference($subject, $candidate);
            Assertion::true(
                IoDeviceFlags::SUPLAN_SUPPORTED()->isOn($candidate->getIoDevice()->getFlagsInt())
                && IoDeviceFlags::SUPLAN_SUPPORTED()->isOn($subject->getIoDevice()->getFlagsInt()),
                'Both devices must support SupLAN.'
            );
            $this->assertReferenceAccess($candidate);
        }
        return $candidate;
    }
}
