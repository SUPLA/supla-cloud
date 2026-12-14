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

namespace App\Entity\Main;

use App\Entity\ActionableSubject;
use App\Entity\BelongsToUser;
use App\Enums\ActionableSubjectType;
use App\Enums\ChannelFunction;
use App\Repository\AccessIdRepository;
use Assert\Assertion;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\MaxDepth;

#[ORM\Table(name: 'supla_push_notification')]
#[ORM\Entity(repositoryClass: \App\Repository\PushNotificationRepository::class)]
class PushNotification implements ActionableSubject {
    use BelongsToUser;

    #[Groups(['basic'])]
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    private $id;

    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'pushNotifications')]
    private $user;

    #[ORM\JoinColumn(name: 'channel_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: IODeviceChannel::class, inversedBy: 'pushNotifications')]
    private $channel;

    #[ORM\OneToOne(targetEntity: SceneOperation::class, mappedBy: 'pushNotification')]
    private ?SceneOperation $sceneOperation = null;

    #[ORM\OneToOne(targetEntity: ValueBasedTrigger::class, mappedBy: 'pushNotification')]
    private ?ValueBasedTrigger $reaction = null;

    #[ORM\JoinColumn(name: 'iodevice_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: IODevice::class, inversedBy: 'pushNotifications')]
    private $device;

    #[Groups(['notification.accessIds'])]
    #[MaxDepth(1)]
    #[ORM\JoinTable(name: 'supla_rel_aid_pushnotification')]
    #[ORM\JoinColumn(name: 'push_notification_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'access_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\ManyToMany(targetEntity: AccessID::class, inversedBy: 'pushNotifications', cascade: ['persist'])]
    private $accessIds;

    #[ORM\Column(name: 'managed_by_device', type: 'boolean', options: ['default' => 0])]
    private $managedByDevice = false;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'title', type: 'string', length: 5000, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $title;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'body', type: 'string', length: 5000, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $body;

    #[ORM\Column(name: 'sound', type: 'integer', nullable: true)]
    private $sound;

    public function __construct(User $user) {
        $this->user = $user;
        $this->accessIds = new ArrayCollection();
    }

    public function getId() {
        return $this->id;
    }

    public function getUser(): User {
        return $this->user;
    }

    public function getFunction(): ChannelFunction {
        return ChannelFunction::NOTIFICATION();
    }

    #[Groups(['basic'])]
    public function getPossibleActions(): array {
        return $this->getFunction()->getDefaultPossibleActions();
    }

    public function buildServerActionCommand(string $command, array $actionParams = []): string {
        $payload = base64_encode(json_encode($actionParams));
        $params = implode(',', [$this->getUser()->getId(), $payload]);
        return "$command:$params";
    }

    #[Groups(['basic'])]
    public function getOwnSubjectType(): string {
        return ActionableSubjectType::NOTIFICATION;
    }

    public function getSubject() {
        if ($this->sceneOperation) {
            return $this->sceneOperation->getOwningScene();
        }
        return $this->reaction ?: $this->channel ?: $this->device;
    }

    public function getTitle(): ?string {
        return $this->title;
    }

    public function setTitle(string $title): void {
        Assertion::maxLength($title, 2000);
        $this->title = $title;
    }

    public function getBody(): ?string {
        return $this->body;
    }

    public function setBody(string $body): void {
        Assertion::maxLength($body, 4000);
        $this->body = $body;
    }

    /** @return Collection|AccessID[] */
    public function getAccessIds(): Collection {
        return $this->accessIds;
    }

    /** @param AccessID[]|Collection $locations */
    public function setAccessIds($accessIds): void {
        $this->accessIds = $accessIds;
    }

    public function getChannel(): ?IODeviceChannel {
        return $this->channel;
    }

    public function setChannel(IODeviceChannel $channel): void {
        $this->channel = $channel;
    }

    public function initFromValidatedActionParams(array $actionParam, AccessIdRepository $aidRepository) {
        $this->setTitle($actionParam['title'] ?? '');
        $this->setBody($actionParam['body'] ?? '');
        $accessIds = array_map(function (int $aid) use ($aidRepository) {
            return $aidRepository->findForUser($this->getUser(), $aid);
        }, $actionParam['accessIds']);
        $this->setAccessIds($accessIds);
    }

    public function isManagedByDevice(): bool {
        return $this->managedByDevice;
    }
}
