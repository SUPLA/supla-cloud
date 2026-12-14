<?php
/*
 Copyright (C) AC SOFTWARE SP. Z O.O.

 This program is free software; you can redistribute it and/or
 modify it under the terms of the GNU General Public License
 as published by the Free Software Foundation; either version 2
 of the License, or (at your option) any later version.
 */

namespace App\Entity\Main;

use App\Enums\SupLanPeerLifecycle;
use Doctrine\ORM\Mapping as ORM;

/**
 * @ORM\Entity
 * @ORM\Table(name="supla_suplan_peer_state",
 *     uniqueConstraints={@ORM\UniqueConstraint(name="suplan_peer_pair", columns={"source_device_id", "destination_device_id"})},
 *     indexes={
 *         @ORM\Index(name="suplan_peer_dirty", columns={"user_id", "dirty", "id"}),
 *         @ORM\Index(name="suplan_peer_source", columns={"user_id", "source_device_id", "lifecycle"}),
 *         @ORM\Index(name="suplan_peer_destination", columns={"user_id", "destination_device_id", "lifecycle"})
 *     })
 */
class SupLanPeerState {
    /**
     * @ORM\Id
     * @ORM\Column(name="id", type="integer")
     * @ORM\GeneratedValue(strategy="AUTO")
     */
    private $id;

    /** @ORM\ManyToOne(targetEntity="User") @ORM\JoinColumn(name="user_id", referencedColumnName="id", nullable=false, onDelete="CASCADE") */
    private $user;

    // These IDs must survive deletion of either endpoint.
    /** @ORM\Column(name="source_device_id", type="integer") */
    private $sourceDeviceId;

    /** @ORM\Column(name="destination_device_id", type="integer") */
    private $destinationDeviceId;

    /** @ORM\Column(name="lifecycle", type="tinyint", options={"unsigned"=true, "default"=3}) */
    private $lifecycle = SupLanPeerLifecycle::DORMANT;

    /** @ORM\Column(name="peer_generation", type="integer", options={"unsigned"=true, "default"=1}) */
    private $peerGeneration = 1;

    /** @ORM\Column(name="acl_revision", type="integer", options={"unsigned"=true, "default"=1}) */
    private $aclRevision = 1;

    /** @ORM\Column(name="change_revision", type="bigint", options={"unsigned"=true, "default"=0}) */
    private $changeRevision = '0';

    /** @ORM\Column(name="provisioned_root_epoch", type="integer", options={"unsigned"=true, "default"=0}) */
    private $provisionedRootEpoch = 0;

    /** @ORM\Column(name="provisioned_peer_generation", type="integer", options={"unsigned"=true, "default"=0}) */
    private $provisionedPeerGeneration = 0;

    /** @ORM\Column(name="canonical_acl", type="binary", length=534) */
    private $canonicalAcl;

    /** @ORM\Column(name="canonical_bindings", type="binary", length=560, nullable=true) */
    private $canonicalBindings;

    /** @ORM\Column(name="source_empty_acked", type="boolean", options={"default"=false}) */
    private $sourceEmptyAcked = false;

    /** @ORM\Column(name="destination_empty_acked", type="boolean", options={"default"=false}) */
    private $destinationEmptyAcked = false;

    /** @ORM\Column(name="source_removed", type="boolean", options={"default"=false}) */
    private $sourceRemoved = false;

    /** @ORM\Column(name="destination_removed", type="boolean", options={"default"=false}) */
    private $destinationRemoved = false;

    /** @ORM\Column(name="dirty", type="boolean", options={"default"=false}) */
    private $dirty = false;

    public function getId(): ?int {
        return $this->id;
    }

    public function getLifecycle(): SupLanPeerLifecycle {
        return new SupLanPeerLifecycle($this->lifecycle);
    }
}
