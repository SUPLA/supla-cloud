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

namespace App\EventListener;

use App\Exception\ApiException;
use App\Exception\ApiExceptionWithDetails;
use Assert\InvalidArgumentException;
use Doctrine\DBAL\Exception\DriverException;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\KernelEvents;

class ApiExceptionHandler implements EventSubscriberInterface {
    private $isDebug;
    /** @var LoggerInterface */
    private $logger;

    public function __construct($isDebug, LoggerInterface $logger, string $appEnv) {
        $this->isDebug = $isDebug || $appEnv === 'dev';
        $this->logger = $logger;
    }

    public function onException(ExceptionEvent $event) {
        $request = $event->getRequest();
        if ($request->isMethod('OPTIONS')) {
            return;
        }
        $isApiRequest = preg_match('#/api/#', $request->getRequestUri());
        $exception = $event->getThrowable();
        $errorResponse = $this->chooseErrorResponse($exception);
        if ($isApiRequest || in_array('application/json', $request->getAcceptableContentTypes())) {
            $event->setResponse($errorResponse);
        } elseif (!($exception instanceof HttpException)) {
            $responseContent = json_decode($errorResponse->getContent(), true);
            $event->setThrowable(new ApiException($responseContent['message'], $responseContent['status']));
        }
        $loggerContext = ['exceptionMessage' => $exception->getMessage(), 'trace' => $exception->getTraceAsString()];
        if ($errorResponse->getStatusCode() >= 500) {
            $this->logger->error('API Error', $loggerContext);
        } elseif ($errorResponse->getStatusCode() != 400) {
            $this->logger->notice('API Exception', $loggerContext);
        }
    }

    private function chooseErrorResponse(\Throwable $e): JsonResponse {
        if ($e instanceof HttpException) {
            return $this->createErrorResponse($e, $e->getStatusCode());
        } elseif ($e instanceof InvalidArgumentException) {
            return $this->createErrorResponse($e, 400);
        } elseif ($e instanceof DriverException && (int)$e->getCode() === 1020) {
            // MariaDB rejects some locking reads against an older REPEATABLE READ snapshot.
            return $this->createErrorResponse($e, 409, 'The resource was changed concurrently. Please reload it and try again.');
        } else {
            return $this->createErrorResponse($e, 500, $this->isDebug ? $e->getMessage() : 'Internal server error');
        }
    }

    private function createErrorResponse(\Throwable $e, int $status, ?string $message = null): JsonResponse {
        $data = [
            'status' => $status,
            'message' => $message ?: $e->getMessage(),
        ];
        if ($this->isDebug) {
            $data['trace'] = $e->getTraceAsString();
        }
        if ($e instanceof ApiExceptionWithDetails) {
            $data['details'] = $e->getDetails();
        }
        if ($e instanceof InvalidArgumentException && $e->getPropertyPath()) {
            if (!isset($data['details'])) {
                $data['details'] = [];
            }
            $data['details']['propertyPath'] = $e->getPropertyPath();
        }
        return new JsonResponse($data, $status);
    }

    public static function getSubscribedEvents() {
        return [KernelEvents::EXCEPTION => 'onException'];
    }
}
