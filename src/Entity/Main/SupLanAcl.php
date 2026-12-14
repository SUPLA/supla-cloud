<?php
/*
 Copyright (C) AC SOFTWARE SP. Z O.O.

 This program is free software; you can redistribute it and/or
 modify it under the terms of the GNU General Public License
 as published by the Free Software Foundation; either version 2
 of the License, or (at your option) any later version.
 */

namespace App\Entity\Main;

use App\Entity\BelongsToUser;
use App\Enums\SupLanAclOrigin;
use App\Enums\SupLanAclStatus;
use DateTime;
use Doctrine\ORM\Mapping as ORM;

/**
 * @ORM\Entity
 * @ORM\Table(name="supla_suplan_acl",
 *     uniqueConstraints={
 *         @ORM\UniqueConstraint(name="suplan_acl_configuration", columns={"configuration_channel_id", "configuration_key"}),
 *         @ORM\UniqueConstraint(name="suplan_acl_open_request", columns={"user_id", "destination_device_id", "source_channel_id", "open_request"})
 *     },
 *     indexes={
 *         @ORM\Index(name="suplan_acl_destination", columns={"user_id", "destination_device_id", "status", "id"}),
 *         @ORM\Index(name="suplan_acl_resource", columns={"user_id", "source_channel_id", "status"}),
 *         @ORM\Index(name="suplan_acl_source", columns={"user_id", "source_device_id", "destination_device_id"})
 *     })
 */
class SupLanAcl {
    use BelongsToUser;

    /**
     * @ORM\Id
     * @ORM\Column(name="id", type="integer")
     * @ORM\GeneratedValue(strategy="AUTO")
     */
    private $id;

    /** @ORM\ManyToOne(targetEntity="User") @ORM\JoinColumn(name="user_id", referencedColumnName="id", nullable=false, onDelete="CASCADE") */
    private $user;

    /** @ORM\ManyToOne(targetEntity="IODevice") @ORM\JoinColumn(name="source_device_id", referencedColumnName="id", nullable=false, onDelete="CASCADE") */
    private $sourceDevice;

    /** @ORM\ManyToOne(targetEntity="IODeviceChannel") @ORM\JoinColumn(name="source_channel_id", referencedColumnName="id", nullable=false, onDelete="CASCADE") */
    private $sourceChannel;

    /** @ORM\ManyToOne(targetEntity="IODevice") @ORM\JoinColumn(name="destination_device_id", referencedColumnName="id", nullable=false, onDelete="CASCADE") */
    private $destinationDevice;

    /** @ORM\Column(name="origin", type="tinyint", options={"unsigned"=true}) */
    private $origin;

    /** @ORM\ManyToOne(targetEntity="IODeviceChannel") @ORM\JoinColumn(name="configuration_channel_id", referencedColumnName="id", nullable=true, onDelete="CASCADE") */
    private $configurationChannel;

    /** @ORM\Column(name="configuration_key", type="string", length=64, nullable=true) */
    private $configurationKey;

    /** @ORM\ManyToOne(targetEntity="IODeviceChannel") @ORM\JoinColumn(name="binding_target_channel_id", referencedColumnName="id", nullable=true, onDelete="CASCADE") */
    private $bindingTargetChannel;

    /** @ORM\Column(name="permissions", type="tinyint", options={"unsigned"=true}) */
    private $permissions;

    /** @ORM\Column(name="status", type="tinyint", options={"unsigned"=true}) */
    private $status;

    /** @ORM\Column(name="peer_requested", type="boolean", nullable=true) */
    private $peerRequested;

    /** @ORM\Column(name="source_type", type="integer") */
    private $sourceType;

    /** @ORM\Column(name="source_function", type="integer") */
    private $sourceFunction;

    /** @ORM\Column(name="revision", type="integer", options={"unsigned"=true, "default"=1}) */
    private $revision = 1;

    /** @ORM\Column(name="created_at", type="utcdatetime") */
    private $createdAt;

    /** @ORM\Column(name="decided_at", type="utcdatetime", nullable=true) */
    private $decidedAt;

    /** @ORM\Column(name="open_request", type="boolean", nullable=true) */
    private $openRequest;

    public function getId(): ?int {
        return $this->id;
    }

    public function getUser(): User {
        return $this->user;
    }

    public function getConfigurationChannel(): ?IODeviceChannel {
        return $this->configurationChannel;
    }

    public function getRevision(): int {
        return $this->revision;
    }

    public function getCreatedAt(): DateTime {
        return $this->createdAt;
    }

    public function getDecidedAt(): ?DateTime {
        return $this->decidedAt;
    }

    public function getPeerRequested(): ?bool {
        return $this->peerRequested;
    }

    public function getSourceType(): int {
        return $this->sourceType;
    }

    public function getSourceFunction(): int {
        return $this->sourceFunction;
    }

    public function getOrigin(): SupLanAclOrigin {
        return new SupLanAclOrigin($this->origin);
    }

    public function getStatus(): SupLanAclStatus {
        return new SupLanAclStatus($this->status);
    }

    public function decide(SupLanAclStatus $status): void {
        $this->status = $status->getValue();
        $this->decidedAt = new DateTime();
        ++$this->revision;
        $this->openRequest = $this->status === SupLanAclStatus::ACCEPTED ? null : true;
    }

    public static function configurationRead(
        IODeviceChannel $source,
        IODevice $destinationDevice,
        IODeviceChannel $configurationChannel,
        string $configurationKey,
        ?IODeviceChannel $bindingTargetChannel = null
    ): self {
        $entry = new self();
        $entry->user = $configurationChannel->getUser();
        $entry->sourceDevice = $source->getIoDevice();
        $entry->sourceChannel = $source;
        $entry->destinationDevice = $destinationDevice;
        $entry->origin = SupLanAclOrigin::CONFIGURATION;
        $entry->configurationChannel = $configurationChannel;
        $entry->configurationKey = $configurationKey;
        $entry->bindingTargetChannel = $bindingTargetChannel;
        $entry->permissions = 1;
        $entry->status = SupLanAclStatus::ACCEPTED;
        $entry->sourceType = $source->getType()->getId();
        $entry->sourceFunction = $source->getFunction()->getId();
        $entry->createdAt = new DateTime();
        return $entry;
    }

    public function getBindingTargetChannel(): ?IODeviceChannel {
        return $this->bindingTargetChannel;
    }

    public function getSourceChannel(): IODeviceChannel {
        return $this->sourceChannel;
    }

    public function getSourceDevice(): IODevice {
        return $this->sourceDevice;
    }

    public function getDestinationDevice(): IODevice {
        return $this->destinationDevice;
    }

    public function getConfigurationKey(): ?string {
        return $this->configurationKey;
    }

    public function getPermissions(): int {
        return $this->permissions;
    }

    public function updateSource(IODeviceChannel $source): void {
        $this->sourceType = $source->getType()->getId();
        $this->sourceFunction = $source->getFunction()->getId();
    }
}
