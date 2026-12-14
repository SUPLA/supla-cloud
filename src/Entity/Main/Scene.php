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
use App\Entity\ActiveHours;
use App\Entity\BelongsToUser;
use App\Entity\EntityUtils;
use App\Entity\HasActivityConditions;
use App\Entity\HasIcon;
use App\Entity\HasLocation;
use App\Entity\HasRelationsCount;
use App\Entity\HasRelationsCountTrait;
use App\Entity\HasUserConfig;
use App\Entity\HasUserConfigTrait;
use App\Entity\Main\Listeners\SceneEntityListener;
use App\Enums\ActionableSubjectType;
use App\Enums\ChannelFunction;
use App\Enums\ChannelFunctionAction;
use Assert\Assertion;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\MaxDepth;

#[ORM\Table(name: 'supla_scene')]
#[ORM\Entity(repositoryClass: \App\Repository\SceneRepository::class)]
#[ORM\EntityListeners([SceneEntityListener::class])]
class Scene implements HasLocation, ActionableSubject, HasRelationsCount, HasUserConfig, HasIcon, HasActivityConditions {
    use BelongsToUser;
    use HasRelationsCountTrait;
    use HasUserConfigTrait;

    #[Groups(['basic'])]
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    private $id;

    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false)]
    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'scenes')]
    private $user;

    #[Groups(['scene.location'])]
    #[MaxDepth(1)]
    #[ORM\JoinColumn(name: 'location_id', referencedColumnName: 'id', nullable: false)]
    #[ORM\ManyToOne(targetEntity: Location::class, inversedBy: 'scenes')]
    private $location;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'caption', type: 'string', length: 255, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $caption;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'enabled', type: 'boolean', nullable: false)]
    private $enabled = true;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'hidden', type: 'boolean', nullable: false, options: ['default' => 0])]
    private $hidden = false;

    #[ORM\Column(name: 'user_config', type: 'string', length: 2048, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $userConfig;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'estimated_execution_time', type: 'integer', nullable: false, options: ['default' => 0])]
    private $estimatedExecutionTime = 0;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'alt_icon', type: 'tinyint', nullable: false, options: ['unsigned' => true, 'default' => 0])]
    private $altIcon = 0;

    #[ORM\JoinColumn(name: 'user_icon_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[ORM\ManyToOne(targetEntity: UserIcon::class, inversedBy: 'scenes')]
    private $userIcon;

    /**
     * @var Collection|SceneOperation[]
     */
    #[Groups(['scene.operations'])]
    #[MaxDepth(1)]
    #[ORM\OneToMany(targetEntity: SceneOperation::class, mappedBy: 'owningScene', cascade: ['persist'])]
    private $operations;

    /**
     * @var SceneOperation[]
     */
    #[MaxDepth(1)]
    #[ORM\OneToMany(targetEntity: SceneOperation::class, mappedBy: 'scene', cascade: ['remove'])]
    private $sceneOperations;

    /**
     * @var Schedule[]
     */
    #[ORM\OneToMany(targetEntity: Schedule::class, mappedBy: 'scene', cascade: ['remove'])]
    private $schedules;

    #[ORM\OneToMany(targetEntity: DirectLink::class, mappedBy: 'scene')]
    private $directLinks;

    /**
     * @var ValueBasedTrigger[]
     */
    #[MaxDepth(1)]
    #[ORM\OneToMany(targetEntity: ValueBasedTrigger::class, mappedBy: 'scene', cascade: ['remove'])]
    private $reactions;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'active_from', type: 'utcdatetime', nullable: true)]
    private $activeFrom;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'active_to', type: 'utcdatetime', nullable: true)]
    private $activeTo;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'active_hours', type: 'string', length: 768, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $activeHours;

    #[Groups(['basic'])]
    #[ORM\Column(
        name: 'activity_conditions',
        type: 'string',
        length: 1024,
        nullable: true,
        options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci']
    )]
    private $activityConditions;

    private $commandExecutionsCount = 0;

    public function __construct(Location $location) {
        $this->user = $location->getUser();
        $this->location = $location;
        $this->operations = new ArrayCollection();
        $this->sceneOperations = new ArrayCollection();
        $this->reactions = new ArrayCollection();
    }

    public function getId() {
        return $this->id;
    }

    public function isNew(): bool {
        return !$this->id;
    }

    #[Groups(['basic'])]
    public function getOwnSubjectType(): string {
        return ActionableSubjectType::SCENE;
    }

    /**
     * @return ChannelFunctionAction[]
     */
    #[Groups(['basic'])]
    public function getPossibleActions(): array {
        return $this->getFunction()->getDefaultPossibleActions();
    }

    public function getCaption(): string {
        return $this->caption ?? '';
    }

    public function setCaption(string $caption) {
        $this->caption = $caption;
    }

    public function getUser(): User {
        return $this->user;
    }

    public function getLocation(): Location {
        return $this->location;
    }

    public function setLocation(Location $location): void {
        $this->location = $location;
    }

    public function isEnabled(): bool {
        return $this->enabled ?? false;
    }

    public function setEnabled(bool $enabled): void {
        $this->enabled = $enabled;
    }

    public function isHidden(): bool {
        return $this->hidden;
    }

    public function setHidden(bool $hidden): void {
        $this->hidden = $hidden;
    }

    public function getEstimatedExecutionTime(): int {
        return $this->estimatedExecutionTime;
    }

    public function setEstimatedExecutionTime(int $estimatedExecutionTime): void {
        $this->estimatedExecutionTime = $estimatedExecutionTime;
    }

    /** @return SceneOperation[]|ArrayCollection */
    public function getOperations() {
        return $this->operations;
    }

    public function setOpeartions($operations) {
        $this->commandExecutionsCount = 0;
        $this->operations->clear();
        foreach ($operations as $operation) {
            EntityUtils::setField($operation, 'owningScene', $this);
            $this->operations->add($operation);
        }
    }

    public function getAltIcon(): int {
        return intval($this->altIcon);
    }

    public function setAltIcon($altIcon) {
        Assertion::between($altIcon, 0, $this->getFunction()->getMaxAlternativeIconIndex(), 'Invalid alternative icon has been chosen.');
        $this->altIcon = intval($altIcon);
    }

    public function getUserIcon(): ?UserIcon {
        return $this->userIcon;
    }

    public function setUserIcon(?UserIcon $userIcon) {
        $this->userIcon = $userIcon;
    }

    public function getDirectLinks(): Collection {
        return $this->directLinks;
    }

    public function getSchedules(): Collection {
        return $this->schedules;
    }

    public function getReactions(): Collection {
        return $this->reactions;
    }

    /** @return SceneOperation[] */
    public function getOperationsThatReferToThisScene(): Collection {
        return $this->sceneOperations;
    }

    #[Groups(['basic'])]
    public function getFunction(): ChannelFunction {
        return ChannelFunction::SCENE();
    }

    public function buildServerActionCommand(string $command, array $actionParams = []): string {
        $params = array_merge([$this->getUser()->getId(), $this->getId()], $actionParams);
        $params = implode(',', $params);
        return "$command:$params";
    }

    public function removeOperation(SceneOperation $sceneOperation, EntityManagerInterface $entityManager) {
        $this->getOperations()->removeElement($sceneOperation);
        $entityManager->remove($sceneOperation);
        if ($this->getOperations()->isEmpty()) {
            $entityManager->remove($this);
        } else {
            $entityManager->persist($this);
        }
    }

    public function getProperties(): array {
        return [];
    }

    public function getCommandExecutionsCount(): int {
        return $this->commandExecutionsCount;
    }

    public function setCommandExecutionsCount(int $commandExecutionsCount): void {
        $this->commandExecutionsCount = $commandExecutionsCount;
    }

    public function getActiveFrom(): ?\DateTime {
        return $this->activeFrom;
    }

    public function setActiveFrom(?\DateTime $activeFrom): void {
        $this->activeFrom = $activeFrom;
    }

    public function getActiveTo(): ?\DateTime {
        return $this->activeTo;
    }

    public function setActiveTo(?\DateTime $activeTo): void {
        $this->activeTo = $activeTo;
    }

    public function getActiveHours(): ?array {
        return ActiveHours::fromString($this->activeHours)->toArray();
    }

    public function setActiveHours(?array $activeHours): void {
        $this->activeHours = ActiveHours::fromArray($activeHours)->toString();
    }

    public function getActivityConditions(): array {
        return $this->activityConditions ? json_decode($this->activityConditions, true) : [];
    }

    public function setActivityConditions(?array $activityConditions): void {
        $this->activityConditions = $activityConditions ? json_encode($activityConditions) : null;
    }
}
