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

use App\Entity\BelongsToUser;
use App\Entity\HasRelationsCount;
use App\Entity\HasRelationsCountTrait;
use Assert\Assertion;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\MaxDepth;

#[ORM\Table(name: 'supla_location')]
#[ORM\Entity(repositoryClass: \App\Repository\LocationRepository::class)]
class Location implements HasRelationsCount {
    use BelongsToUser;
    use HasRelationsCountTrait;

    #[Groups(['basic'])]
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    private $id;

    #[Groups(['password'])]
    #[ORM\Column(name: 'password', type: 'string', length: 32, nullable: false)]
    private $password;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'caption', type: 'string', length: 100, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $caption;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'enabled', type: 'boolean', nullable: false)]
    private $enabled;

    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false)]
    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'locations')]
    private $user;

    #[Groups(['location.accessids'])]
    #[MaxDepth(1)]
    #[ORM\JoinTable(name: 'supla_rel_aidloc')]
    #[ORM\JoinColumn(name: 'location_id', referencedColumnName: 'id')]
    #[ORM\InverseJoinColumn(name: 'access_id', referencedColumnName: 'id')]
    #[ORM\ManyToMany(targetEntity: AccessID::class, inversedBy: 'locations', cascade: ['persist'])]
    private $accessIds;

    #[Groups(['location.iodevices'])]
    #[MaxDepth(1)]
    #[ORM\OneToMany(targetEntity: IODevice::class, mappedBy: 'location')]
    private $ioDevices;

    #[Groups(['location.channelGroups'])]
    #[MaxDepth(1)]
    #[ORM\OneToMany(targetEntity: IODeviceChannelGroup::class, mappedBy: 'location')]
    private $channelGroups;

    #[Groups(['scenes'])]
    #[MaxDepth(1)]
    #[ORM\OneToMany(targetEntity: Scene::class, mappedBy: 'location')]
    private $scenes;

    #[Groups(['location.channels'])]
    #[MaxDepth(1)]
    #[ORM\OneToMany(targetEntity: IODeviceChannel::class, mappedBy: 'location')]
    private $channels;

    #[ORM\OneToMany(targetEntity: IODevice::class, mappedBy: 'originalLocation')]
    private $ioDevices_ol;

    /**
     * @param User|null $user
     */
    public function __construct($user = null) {
        $this->enabled = true;
        $this->accessIds = new ArrayCollection();
        $this->ioDevices = new ArrayCollection();
        $this->ioDevices_ol = new ArrayCollection();
        $this->channelGroups = new ArrayCollection();
        $this->scenes = new ArrayCollection();
        $this->channels = new ArrayCollection();

        if ($user) {
            $this->user = $user;
            if ($user->getAccessIDS()->count() > 0) {
                $aid = $user->getAccessIDS()->get(0);

                if ($aid !== null) {
                    $this->accessIds->add($aid);
                    $aid->getLocations()->add($this);
                    $user->getLocations()->add($this);
                }
            }
        }
    }

    public function getCaption() {
        return $this->caption;
    }

    public function setCaption($caption) {
        $this->caption = $caption;
    }

    public function generatePassword(): string {
        Assertion::null($this->password);
        $this->setPassword(bin2hex(random_bytes(2)));
        return $this->getPassword();
    }

    public function getPassword() {
        return $this->password;
    }

    public function setPassword($password) {
        $this->password = $password;
    }

    public function getUser() {
        return $this->user;
    }

    public function getId() {
        return $this->id;
    }

    /** @return IODevice[]|Collection */
    public function getIoDevices(): Collection {
        return $this->ioDevices;
    }

    /** @return IODevice[]|Collection */
    public function getIoDevicesByOriginalLocation(): Collection {
        return $this->ioDevices_ol;
    }

    /** @return IODeviceChannelGroup[]|Collection */
    public function getChannelGroups(): Collection {
        return $this->channelGroups;
    }

    /** @return Scene[]|Collection */
    public function getScenes(): Collection {
        return $this->scenes;
    }

    /** @return IODeviceChannel[]|Collection */
    public function getChannels(): Collection {
        return $this->channels;
    }

    /** @return AccessID[]|Collection */
    public function getAccessIds(): Collection {
        return $this->accessIds;
    }

    public function getEnabled(): bool {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled) {
        $this->enabled = $enabled;
    }
}
