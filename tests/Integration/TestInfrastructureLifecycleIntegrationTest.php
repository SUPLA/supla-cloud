<?php

namespace App\Tests\Integration;

use App\Mailer\SuplaMailer;
use App\Supla\SuplaServer;
use App\Supla\SuplaServerMock;
use App\Tests\Integration\Traits\TestSuplaHttpClient;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;

class TestInfrastructureLifecycleIntegrationTest extends IntegrationTestCase {
    public function testSupportedContainerAccessResolvesWorkingDoctrineService(): void {
        self::assertSame([], TestMailerTransport::getMessages());
        self::assertSame([], TestSuplaHttpClient::$mockedResponses);
        self::assertSame([], SuplaServerMock::$mockedResponses);
        self::assertSame(self::getContainer()->get('doctrine'), $this->getDoctrine());
        self::assertInstanceOf(ManagerRegistry::class, $this->getDoctrine());
        self::assertSame(1, (int) $this->getDoctrine()->getConnection()->fetchOne('SELECT 1'));
    }

    #[DataProvider('lifecycleScenarios')]
    public function testContainerAccessRemainsAvailableAcrossBrowserKitKernelReboots(int $scenario): void {
        self::assertSame([], TestMailerTransport::getMessages());
        self::assertSame([], TestSuplaHttpClient::$mockedResponses);
        self::assertSame([], SuplaServerMock::$mockedResponses);
        $client = new TestClient($this->application->getKernel(), ['HTTPS' => true]);
        $beforeResponse = "OK:before-$scenario";
        $afterResponse = "OK:after-$scenario";
        $beforeSubject = "before reboot $scenario";
        $afterSubject = "after reboot $scenario";
        SuplaServerMock::mockResponse('LIFECYCLE-MOCK-CHECK', $beforeResponse);
        self::getContainer()->get(SuplaMailer::class)->send(
            (new Email())->to('before@example.test')->subject($beforeSubject)->text('first message')
        );

        $client->request('GET', '/api/server-info');
        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());

        $client->request('GET', '/api/server-info');
        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());

        $container = self::getContainer();
        self::assertInstanceOf(ManagerRegistry::class, $container->get('doctrine'));
        self::assertSame(1, (int) $this->getDoctrine()->getConnection()->fetchOne('SELECT 1'));
        self::assertSame($beforeResponse, $container->get(SuplaServer::class)->executeCommand('LIFECYCLE-MOCK-CHECK'));

        SuplaServerMock::mockResponse('LIFECYCLE-MOCK-CHECK', $afterResponse);
        $client->request('GET', '/api/server-info');
        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());

        self::assertSame($afterResponse, self::getContainer()->get(SuplaServer::class)->executeCommand('LIFECYCLE-MOCK-CHECK'));
        self::getContainer()->get(SuplaMailer::class)->send(
            (new Email())->to('after@example.test')->subject($afterSubject)->text('second message')
        );
        self::assertSame(
            [$beforeSubject, $afterSubject],
            array_map(static fn (Email $message) => $message->getSubject(), TestMailerTransport::getMessages())
        );
    }

    public static function lifecycleScenarios(): array {
        return [
            'first lifecycle' => [1],
            'repeated lifecycle' => [2],
        ];
    }
}
