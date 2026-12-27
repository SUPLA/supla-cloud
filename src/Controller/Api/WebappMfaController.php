<?php

namespace App\Controller\Api;

use App\Message\Emails\WebappMfaEnabledEmailNotification;
use App\Model\Mfa\Totp;
use App\Model\Mfa\TotpMfa;
use App\Model\TimeProvider;
use App\Model\UserManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/webapp-mfa')]
#[IsGranted('ROLE_WEBAPP')]
class WebappMfaController extends RestController {
    public function __construct(
        private readonly TotpMfa $totpMfa,
        private readonly Totp $totp,
        private readonly UserManager $userManager,
        private readonly TimeProvider $timeProvider,
        private readonly MessageBusInterface $messageBus
    ) {
    }

    #[Route('/totp/setup', methods: ['POST'])]
    public function setup(Request $request) {
        if (!$this->totpMfa->isAvailable()) {
            return $this->view(['error' => 'mfa_unavailable'], Response::HTTP_NOT_FOUND);
        }
        $user = $this->getUser();
        $now = $this->timeProvider->getTimestamp();
        $password = (string)$request->get('password', '');
        $passwordStatus = $this->totpMfa->checkPasswordAttempt(
            $user,
            $now,
            fn() => $this->userManager->isPasswordValid($user, $password)
        );
        if ($passwordStatus !== 'valid') {
            return $this->view(
                ['error' => $passwordStatus === 'blocked' ? 'locked' : 'invalid_password'],
                $passwordStatus === 'blocked' ? Response::HTTP_TOO_MANY_REQUESTS : Response::HTTP_UNAUTHORIZED
            );
        }
        $setup = $this->totpMfa->startSetup($user, $now);
        if ($setup === null) {
            return $this->view(['error' => 'totp_already_enabled'], Response::HTTP_CONFLICT);
        }
        return $this->view([
            'secret' => $setup['secret'],
            'expiresAt' => $setup['expiresAt'],
            'otpauthUri' => $this->totp->provisioningUri($setup['secret'], $user->getEmail(), 'SUPLA'),
        ]);
    }

    #[Route('/totp/confirm', methods: ['POST'])]
    public function confirm(Request $request) {
        if (!$this->totpMfa->isAvailable()) {
            return $this->view(['error' => 'mfa_unavailable'], Response::HTTP_NOT_FOUND);
        }
        $user = $this->getUser();
        $now = $this->timeProvider->getTimestamp();
        $password = (string)$request->get('password', '');
        $passwordStatus = $this->totpMfa->checkPasswordAttempt(
            $user,
            $now,
            fn() => $this->userManager->isPasswordValid($user, $password)
        );
        if ($passwordStatus !== 'valid') {
            return $this->view(
                ['error' => $passwordStatus === 'blocked' ? 'locked' : 'invalid_password'],
                $passwordStatus === 'blocked' ? Response::HTTP_TOO_MANY_REQUESTS : Response::HTTP_UNAUTHORIZED
            );
        }
        if (
            !$this->totpMfa->activate(
                $user,
                (string)$request->get('code', ''),
                $now,
                fn() => $this->messageBus->dispatch(new WebappMfaEnabledEmailNotification($user))
            )
        ) {
            return $this->view(['error' => 'invalid_or_expired_code'], Response::HTTP_BAD_REQUEST);
        }
        return $this->view(['enabled' => true, 'notificationQueued' => true]);
    }

    #[Route('/totp/status', methods: ['GET'])]
    public function status() {
        return $this->view([
            'enabled' => $this->totpMfa->isEnabled($this->getUser()),
            'available' => $this->totpMfa->isAvailable(),
        ]);
    }
}
