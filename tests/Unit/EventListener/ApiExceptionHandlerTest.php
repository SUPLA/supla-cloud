<?php

namespace App\Tests\Unit\EventListener;

use App\EventListener\ApiExceptionHandler;
use Doctrine\DBAL\Driver\PDO\Exception as PdoDriverException;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class ApiExceptionHandlerTest extends TestCase {
    public function testRecordChangedReturnsConflictForApiAndOtherRequests() {
        $handler = new ApiExceptionHandler(false, new NullLogger(), 'prod');
        foreach (['/api/channels/1', '/some-page'] as $path) {
            $event = $this->exceptionEvent($path, $this->driverException(1020));
            $handler->onException($event);
            if ($event->getResponse()) {
                $this->assertSame(409, $event->getResponse()->getStatusCode());
                $this->assertStringNotContainsString('SQLSTATE', $event->getResponse()->getContent());
            } else {
                $this->assertInstanceOf(HttpException::class, $event->getThrowable());
                $this->assertSame(409, $event->getThrowable()->getStatusCode());
            }
        }
    }

    public function testOtherDatabaseErrorsRemainServerErrors() {
        $event = $this->exceptionEvent('/api/channels/1', $this->driverException(1064));
        (new ApiExceptionHandler(false, new NullLogger(), 'prod'))->onException($event);
        $this->assertSame(500, $event->getResponse()->getStatusCode());
        $this->assertStringNotContainsString('SQLSTATE', $event->getResponse()->getContent());
    }

    private function exceptionEvent(string $path, \Throwable $exception): ExceptionEvent {
        return new ExceptionEvent(
            $this->createMock(HttpKernelInterface::class),
            Request::create($path),
            HttpKernelInterface::MAIN_REQUEST,
            $exception
        );
    }

    private function driverException(int $code): DriverException {
        $pdoException = new \PDOException('SQLSTATE database error');
        $pdoException->errorInfo = ['HY000', $code, 'database error'];
        return new DriverException(PdoDriverException::new($pdoException), null);
    }
}
