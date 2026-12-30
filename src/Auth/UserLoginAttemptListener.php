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

use App\Enums\AuthenticationFailureReason;
use App\Model\RealClientIpResolver;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Event\AuthenticationFailureEvent;
use Symfony\Component\Security\Http\Event\InteractiveLoginEvent;

class UserLoginAttemptListener {
    /** @var LoggerInterface */
    private $logger;
    /** @var RequestStack */
    private $requestStack;
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RealClientIpResolver $clientIpResolver,
        LoggerInterface $logger,
        RequestStack $requestStack
    ) {
        $this->logger = $logger;
        $this->requestStack = $requestStack;
    }

    public function onAuthenticationSuccess(string $username) {
        $this->recordAttempt('CALL supla_on_authentication_success(?, ?)', [$username, $this->clientIpResolver->getRealIp()]);
    }

    public function onAuthenticationFailure(string $username, AuthenticationFailureReason $reason) {
        $this->recordAttempt('CALL supla_on_authentication_failure(?, ?, ?)', [
            $username, $this->clientIpResolver->getRealIp(), $reason->getValue(),
        ]);
        $this->logger->debug('Invalid user auth', [
            // Do not log bearer/broker tokens, cookies, or request credentials.
            'clientIp' => $this->requestStack->getCurrentRequest()?->getClientIp(),
        ]);
    }

    private function recordAttempt(string $sql, array $parameters): void {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement($sql, $parameters);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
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
