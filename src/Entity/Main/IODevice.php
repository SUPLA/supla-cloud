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
use App\Entity\HasLocation;
use App\Entity\HasRelationsCount;
use App\Entity\HasRelationsCountTrait;
use App\Entity\HasUserConfigTrait;
use App\Entity\Main\Listeners\IODeviceEntityListener;
use App\Enums\IoDeviceFlags;
use App\Enums\Manufacturer;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Mapping\UniqueConstraint;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\MaxDepth;

#[ORM\Table(name: 'supla_iodevice')]
#[\Doctrine\ORM\Mapping\UniqueConstraint(name: 'UNIQUE_USER_GUID', columns: ['user_id', 'guid'])]
#[ORM\Entity(repositoryClass: \App\Repository\IODeviceRepository::class)]
#[ORM\EntityListeners([IODeviceEntityListener::class])]
class IODevice implements HasLocation, HasRelationsCount {
    use BelongsToUser;
    use HasRelationsCountTrait;
    use HasUserConfigTrait;

    #[Groups(['basic'])]
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    private $id;

    #[ORM\Column(name: 'guid', type: 'binary', length: 16, nullable: false)]
    private $guid;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'name', type: 'string', length: 100, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $name;

    #[Groups(['iodevice.location'])]
    #[MaxDepth(1)]
    #[ORM\JoinColumn(name: 'location_id', referencedColumnName: 'id', nullable: false)]
    #[ORM\ManyToOne(targetEntity: Location::class, inversedBy: 'ioDevices')]
    private $location;

    #[Groups(['iodevice.originalLocation'])]
    #[MaxDepth(1)]
    #[ORM\JoinColumn(name: 'original_location_id', referencedColumnName: 'id', nullable: true)]
    #[ORM\ManyToOne(targetEntity: Location::class, inversedBy: 'ioDevices_ol')]
    private $originalLocation;

    /**
     * @var IODeviceChannel[]
     */
    #[Groups(['iodevice.channels'])]
    #[MaxDepth(1)]
    #[ORM\OneToMany(targetEntity: IODeviceChannel::class, mappedBy: 'iodevice')]
    #[ORM\OrderBy(['channelNumber' => 'ASC'])]
    private $channels;

    /**
     * @var SubDevice[]
     */
    #[ORM\OneToMany(targetEntity: SubDevice::class, mappedBy: 'device')]
    private $subDevices;

    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false)]
    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'iodevices')]
    private $user;

    /**
     * @var PushNotification[]
     */
    #[ORM\OneToMany(targetEntity: PushNotification::class, mappedBy: 'device', cascade: ['remove'])]
    private $pushNotifications;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'enabled', type: 'boolean', nullable: false)]
    private $enabled = true;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'comment', type: 'string', length: 200, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $comment;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'reg_date', type: 'utcdatetime')]
    private $regDate;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'reg_ipv4', type: 'ipaddress', nullable: true, options: ['unsigned' => true])]
    private $regIpv4;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'last_connected', type: 'utcdatetime', nullable: true)]
    private $lastConnected;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'last_ipv4', type: 'ipaddress', nullable: true, options: ['unsigned' => true])]
    private $lastIpv4;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'software_version', type: 'string', length: 20, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $softwareVersion;

    #[ORM\Column(name: 'protocol_version', type: 'integer', nullable: false)]
    private $protocolVersion;

    #[ORM\Column(name: 'auth_key', type: 'string', length: 64, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $authKey;

    #[ORM\Column(name: 'flags', type: 'integer', nullable: true)]
    private $flags = 0;

    #[ORM\Column(name: 'suplan_root_epoch', type: 'integer', nullable: true, options: ['unsigned' => true])]
    private $suplanRootEpoch;

    #[ORM\Column(name: 'suplan_accepted_channels', type: 'binary', length: 512, nullable: true)]
    private $suplanAcceptedChannels;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'manufacturer_id', type: 'smallint', nullable: true)]
    private $manufacturer;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'product_id', type: 'smallint', nullable: true)]
    private $productId;

    #[ORM\Column(name: 'user_config', type: 'string', length: 4096, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $userConfig;

    #[ORM\Column(name: 'properties', type: 'string', length: 2048, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $properties;

    #[ORM\Column(name: 'channel_addition_blocked', type: 'boolean', nullable: false, options: ['default' => false])]
    private $channelAdditionBlocked = false;

    #[Groups(['pairingResult'])]
    #[ORM\Column(name: 'pairing_result', type: 'string', length: 512, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $pairingResult;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'is_virtual', type: 'boolean', nullable: false, options: ['default' => false])]
    private bool $isVirtual = false;

    #[Groups(['basic'])]
    #[ORM\Column(
        name: 'checksum',
        type: 'string',
        length: 32,
        nullable: false,
        options: ['charset' => 'ascii', 'collation' => 'ascii_bin', 'default' => '', 'fixed' => true]
    )]
    private string $checksum = '';

    public function __construct() {
        $this->channels = new ArrayCollection();
        $this->pushNotifications = new ArrayCollection();
    }

    public function getEnabled() {
        return $this->enabled;
    }

    public function setEnabled($enabled) {
        $this->enabled = $enabled;
    }

    public function getComment() {
        return $this->comment;
    }

    public function setComment($comment) {
        $this->comment = $comment;
    }

    public function getName() {
        return $this->name;
    }

    public function getLocation(): Location {
        return $this->location;
    }

    public function setLocation(Location $location) {
        $this->location = $location;
    }

    /** @return Location|null */
    public function getOriginalLocation() {
        return $this->originalLocation;
    }

    /** @return Collection|IODeviceChannel[] */
    public function getChannels(): Collection {
        return $this->channels;
    }

    /** @return Collection|SubDevice[] */
    public function getSubDevices(): Collection {
        return $this->subDevices;
    }

    public function getUser(): User {
        return $this->user;
    }

    public function getRegDate() {
        return $this->regDate;
    }

    /** @return null|string */
    public function getRegIpv4() {
        return $this->regIpv4;
    }

    public function getLastConnected() {
        return $this->lastConnected;
    }

    /** @return null|string */
    public function getLastIpv4() {
        return $this->lastIpv4;
    }

    public function getId() {
        return $this->id;
    }

    public function getGUID() {
        $guid = $this->guid;
        if (get_resource_type($guid) == 'stream') {
            $guid = bin2hex(stream_get_contents($guid, -1, 0));
        };
        return $guid;
    }

    #[Groups(['basic'])]
    public function getGUIDString(): string {
        $guid = $this->getGUID();
        return strtoupper(substr($guid, 0, 8) . '-'
            . substr($guid, 8, 4) . '-'
            . substr($guid, 12, 4) . '-'
            . substr($guid, 16, 4) . '-'
            . substr($guid, 20, 12));
    }

    public function getSoftwareVersion() {
        return $this->softwareVersion;
    }

    public function getProtocolVersion() {
        return $this->protocolVersion;
    }

    public function getManufacturer(): Manufacturer {
        return new Manufacturer($this->manufacturer);
    }

    public function getProductId(): ?int {
        return $this->productId;
    }

    public function isLocked(): bool {
        return IoDeviceFlags::DEVICE_LOCKED()->isOn($this->flags);
    }

    #[Groups(['basic'])]
    public function getFlags(): array {
        return [
            'identifyDeviceAvailable' => IoDeviceFlags::IDENTIFY_DEVICE_AVAILABLE()->isOn($this->flags),
            'pairingSubdevicesAvailable' => IoDeviceFlags::PAIRING_SUBDEVICES_AVAILABLE()->isOn($this->flags),
            'automaticFirmwareUpdatesSupported' => IoDeviceFlags::AUTOMATIC_FIRMWARE_UPDATE_SUPPORTED()->isOn($this->flags),
            'factoryResetSupported' => IoDeviceFlags::FACTORY_RESET_SUPPORTED()->isOn($this->flags),
            'setCfgModePasswordSupported' => IoDeviceFlags::SET_CFG_MODE_PASSWORD_SUPPORTED()->isOn($this->flags),
            'enterConfigurationModeAvailable' => IoDeviceFlags::ENTER_CONFIGURATION_MODE_AVAILABLE()->isOn($this->flags),
            'remoteRestartAvailable' => IoDeviceFlags::REMOTE_RESTART_AVAILABLE()->isOn($this->flags),
            'syncDoneSupported' => IoDeviceFlags::SYNC_DONE_SUPPORTED()->isOn($this->flags),
            'suplanSupported' => IoDeviceFlags::SUPLAN_SUPPORTED()->isOn($this->flags),
        ];
    }

    public function getFlagsInt(): int {
        return intval($this->flags);
    }

    public function unlock() {
        $this->flags &= ~IoDeviceFlags::DEVICE_LOCKED;
    }

    #[Groups(['basic'])]
    public function isSleepModeEnabled(): bool {
        return IoDeviceFlags::SLEEP_MODE_ENABLED()->isSupported($this->flags);
    }

    public function isSyncDoneSupported(): bool {
        return IoDeviceFlags::SYNC_DONE_SUPPORTED()->isOn($this->flags);
    }

    /** @return Collection|PushNotification[] */
    public function getPushNotifications(): Collection {
        $criteria = Criteria::create();
        $criteria->where(Criteria::expr()->isNull('channel'));
        return $this->pushNotifications->matching($criteria);
    }

    public function getProperties(): array {
        return $this->properties ? (json_decode($this->properties, true) ?: []) : [];
    }

    public function onChannelRemoved() {
        if (IoDeviceFlags::BLOCK_ADDING_CHANNELS_AFTER_DELETION()->isOn($this->flags)) {
            $this->channelAdditionBlocked = true;
        }
    }

    public function getPairingResult(): ?array {
        return json_decode($this->pairingResult ?: '', true) ?: null;
    }

    public function isVirtual(): bool {
        return $this->isVirtual;
    }

    public function getChecksum(): string {
        return $this->checksum;
    }
}
