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

namespace App\Command\Cyclic;

use App\Entity\Main\ClientApp;
use App\Entity\Main\IODevice;
use App\Entity\Main\User;
use App\Message\Common\FailedAuthAttemptNotification;
use App\Message\Common\NewClientAppNotification;
use App\Message\Common\NewIoDeviceNotification;
use App\Message\Common\SuccessfulAuthAttemptNotification;
use App\Message\EmailFromTemplateAsync;
use App\Message\UserOptOutNotifications;
use Assert\Assertion;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Messenger\MessageBusInterface;

class SendSuplaServerMessagesCommand extends AbstractCyclicCommand {
    private EntityManagerInterface $entityManager;
    private MessageBusInterface $messageBus;
    private LoggerInterface $logger;

    public function __construct(MessageBusInterface $messageBus, EntityManagerInterface $entityManager, LoggerInterface $logger) {
        parent::__construct();
        $this->entityManager = $entityManager;
        $this->messageBus = $messageBus;
        $this->logger = $logger;
    }

    protected function configure() {
        $this
            ->setHidden(true)
            ->setName('supla:cyclic:send-server-messages')
            ->setDescription('Sends notifications set up by supla-server.');
    }

    protected function execute(InputInterface $input, OutputInterface $output) {
        $messagesQuery = $this->entityManager->getConnection()
            ->executeQuery(
                'SELECT id, body, available_at, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age_seconds ' .
                'FROM supla_email_notifications WHERE queue_name = "supla-server" LIMIT 100'
            );
        while ($suplaServerMessage = $messagesQuery->fetchAssociative()) {
            $decodedBody = json_decode($suplaServerMessage['body'], true);
            $type = $decodedBody['type'] ?? 'email';
            $template = $decodedBody['template'] ?? null;
            $userId = $decodedBody['userId'] ?? null;
            $data = $decodedBody['data'] ?? [];
            if (!$template || !$userId) {
                $output->writeln('<error>No template or user id in the message! Do not sending this supla-server message.</error>');
                $output->writeln($suplaServerMessage['body']);
                $this->logger->warning('No template or user id in the message!', $suplaServerMessage);
            } elseif ($type === 'email') {
                try {
                    $message = $this->getMessage($template, $data, $userId, max(0, (int) $suplaServerMessage['age_seconds']));
                    if ($message) {
                        $this->messageBus->dispatch($message);
                    }
                } catch (\Throwable $e) {
                    $output->writeln('<error>Invalid message data.</error>');
                    $output->writeln($suplaServerMessage['body']);
                    $this->logger->warning('Invalid message sent from server.', $suplaServerMessage);
                }
            } else {
                $output->writeln('<error>Invalid message type.</error>');
                $output->writeln($suplaServerMessage['body']);
            }
            $this->entityManager->getConnection()
                ->executeQuery('DELETE FROM supla_email_notifications WHERE id = :id', ['id' => $suplaServerMessage['id']]);
            if ($output->isVerbose() || $output->isVeryVerbose()) {
                $output->writeln("<info>Dispatched supla server message ($template to user ID $userId)</info>");
            }
        }
        return 0;
    }

    private function getMessage(string $template, array $data, int $userId, int $ageSeconds) {
        switch ($template) {
            case UserOptOutNotifications::FAILED_AUTH_ATTEMPT:
            case UserOptOutNotifications::SUCCESSFUL_AUTH_ATTEMPT:
                $user = $this->entityManager->find(User::class, $userId);
                if (!$user || !$user->isEnabled() || $ageSeconds >= 3600) {
                    return null;
                }
                $ip = $data['ip'] ?? null;
                if ($ip !== null) {
                    Assertion::string($ip);
                }
                return $template === UserOptOutNotifications::FAILED_AUTH_ATTEMPT
                    ? new FailedAuthAttemptNotification($user, $ip, 3600 - $ageSeconds)
                    : new SuccessfulAuthAttemptNotification($user, $ip, 3600 - $ageSeconds);
            case UserOptOutNotifications::NEW_IO_DEVICE:
                $ioDevice = $this->entityManager->find(IODevice::class, $data['ioDeviceId'] ?? 0);
                Assertion::notNull($ioDevice);
                Assertion::eq($ioDevice->getUser()->getId(), $userId);
                return new NewIoDeviceNotification($ioDevice);
            case UserOptOutNotifications::NEW_CLIENT_APP:
                $clientApp = $this->entityManager->find(ClientApp::class, $data['clientAppId'] ?? 0);
                Assertion::notNull($clientApp);
                Assertion::eq($clientApp->getUser()->getId(), $userId);
                return new NewClientAppNotification($clientApp);
            default:
                return new EmailFromTemplateAsync($template, $userId, $data);
        }
    }

    public function getIntervalInMinutes(): int {
        return 1; // every minute
    }
}
