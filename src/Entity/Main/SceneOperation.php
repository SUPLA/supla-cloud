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
use App\Entity\HasSubject;
use App\Entity\HasSubjectTrait;
use App\Entity\Main\Listeners\SceneOperationEntityListener;
use App\Enums\ChannelFunctionAction;
use Assert\Assertion;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\MaxDepth;
use Symfony\Component\Serializer\Attribute\SerializedName;

#[ORM\Table(name: 'supla_scene_operation')]
#[ORM\Entity]
#[ORM\EntityListeners([SceneOperationEntityListener::class])]
class SceneOperation implements HasSubject {
    use HasSubjectTrait;

    #[Groups(['basic'])]
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    private $id;

    #[Groups(['scene'])]
    #[MaxDepth(1)]
    #[ORM\JoinColumn(name: 'owning_scene_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: Scene::class, inversedBy: 'operations')]
    private $owningScene;

    #[ORM\JoinColumn(name: 'channel_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: IODeviceChannel::class, inversedBy: 'sceneOperations')]
    private $channel;

    #[ORM\JoinColumn(name: 'channel_group_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: IODeviceChannelGroup::class, inversedBy: 'sceneOperations')]
    private $channelGroup;

    #[ORM\JoinColumn(name: 'scene_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: Scene::class, inversedBy: 'sceneOperations')]
    private $scene;

    #[ORM\JoinColumn(name: 'schedule_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: Schedule::class, inversedBy: 'sceneOperations')]
    private $schedule;

    #[ORM\JoinColumn(name: 'push_notification_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[ORM\OneToOne(targetEntity: PushNotification::class, inversedBy: 'sceneOperation', cascade: ['persist', 'remove'])]
    private $pushNotification;

    #[ORM\Column(name: 'action', type: 'integer', nullable: false)]
    private $action;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'action_param', type: 'string', nullable: true, length: 255)]
    private $actionParam;

    #[ORM\Column(name: 'delay_ms', type: 'integer', nullable: false, options: ['default' => 0])]
    private $delayMs = 0;

    #[Groups(['basic'])]
    #[SerializedName('delayMs')]
    #[ORM\Column(name: 'user_delay_ms', type: 'integer', nullable: false, options: ['default' => 0])]
    private $userDelayMs = 0;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'wait_for_completion', type: 'boolean', nullable: false, options: ['default' => 0])]
    private $waitForCompletion = false;

    public function __construct(
        ?ActionableSubject $subject,
        ChannelFunctionAction $action,
        array $actionParam = [],
        $userDelayMs = 0,
        $waitForCompletion = false
    ) {
        if ($subject) {
            $this->initializeSubject($subject);
        }
        $this->action = $action->getId();
        $this->setActionParam($actionParam);
        Assertion::between($userDelayMs, 0, 3600000, 'Maximum delay is 60 minutes.'); // i18n
        $this->userDelayMs = $userDelayMs;
        $this->delayMs = $userDelayMs;
        $this->waitForCompletion = $waitForCompletion;
    }

    public static function delayOnly(int $delayMs): self {
        return new self(null, ChannelFunctionAction::VOID(), [], $delayMs);
    }

    public function getId(): int {
        return $this->id;
    }

    public function getOwningScene(): Scene {
        return $this->owningScene;
    }

    public function getAction(): ChannelFunctionAction {
        return new ChannelFunctionAction($this->action);
    }

    #[Groups(['sceneOperation.subject'])]
    #[MaxDepth(1)]
    public function getSubject(): ?ActionableSubject {
        return $this->getTheSubject();
    }

    /** @return array|null */
    public function getActionParam() {
        return $this->actionParam ? json_decode($this->actionParam, true) : $this->actionParam;
    }

    /** @param array|null */
    public function setActionParam($actionParam) {
        if ($actionParam) {
            $params = json_encode($actionParam);
        } else {
            $params = null;
        }
        $this->actionParam = $params;
    }

    public function getUserDelayMs(): int {
        return $this->userDelayMs ?? 0;
    }

    public function setDelayMs(int $delayMs): void {
        $this->delayMs = $delayMs;
    }

    public function getDelayMs(): int {
        return $this->delayMs;
    }

    public function isWaitForCompletion(): bool {
        return $this->waitForCompletion;
    }
}
