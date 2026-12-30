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

namespace App\Auth;

use App\Enums\AuditedEvent;
use App\Enums\AuthenticationFailureReason;
use App\Message\Common\FailedAuthAttemptNotification;
use App\Message\Common\SuccessfulAuthAttemptNotification;
use App\Model\Audit\AuditAware;
use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Security\Core\Event\AuthenticationFailureEvent;
use Symfony\Component\Security\Http\Event\InteractiveLoginEvent;

class UserLoginAttemptListener {
    use AuditAware;

    /** @var UserRepository */
    private $userRepository;
    /** @var LoggerInterface */
    private $logger;
    /** @var RequestStack */
    private $requestStack;
    /** @var MessageBusInterface */
    private $messageBus;

    public function __construct(
        UserRepository $userRepository,
        MessageBusInterface $messageBus,
        LoggerInterface $logger,
        RequestStack $requestStack
    ) {
        $this->userRepository = $userRepository;
        $this->messageBus = $messageBus;
        $this->logger = $logger;
        $this->requestStack = $requestStack;
    }

    public function onAuthenticationSuccess(string $username) {
        $user = $this->userRepository->findOneByEmail($username);
        $entry = $this->auditEntry(AuditedEvent::AUTHENTICATION_SUCCESS())
            ->setTextParam($username)
            ->setUser($user)
            ->buildAndFlush();
        if ($user) {
            $this->messageBus->dispatch(new SuccessfulAuthAttemptNotification($user, $entry->getIpv4()));
        }
    }

    public function onAuthenticationFailure(string $username, AuthenticationFailureReason $reason) {
        $user = $this->userRepository->findOneByEmail($username);
        $entry = $this->auditEntry(AuditedEvent::AUTHENTICATION_FAILURE())
            ->setTextParam($username)
            ->setIntParam($reason->getValue())
            ->setUser($user)
            ->buildAndFlush();
        $this->logger->debug('Invalid user auth', [
            // Do not log bearer/broker tokens, cookies, or request credentials.
            'clientIp' => $this->requestStack->getCurrentRequest()->getClientIp(),
        ]);
        if ($user && $user->isEnabled() && $entry->getIntParam() != AuthenticationFailureReason::BLOCKED) {
            $this->messageBus->dispatch(new FailedAuthAttemptNotification($user, $entry->getIpv4()));
        }
    }

    /* these two methods are called when authenticating to authorize an OAuth app */
    public function onInteractiveAuthenticationSuccess(InteractiveLoginEvent $event) {
        $this->onAuthenticationSuccess($event->getAuthenticationToken()->getUsername());
    }

    public function onInteractiveAuthenticationFailure(AuthenticationFailureEvent $event) {
        $reason = AuthenticationFailureReason::fromException($event->getAuthenticationException());
        $this->onAuthenticationFailure($event->getAuthenticationToken()->getUsername(), $reason);
    }
}
