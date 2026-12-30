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

use App\Enums\AuditedEvent;
use App\Model\Audit\AuditIpAddress;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * @ORM\Entity(repositoryClass="App\Repository\AuditEntryRepository")
 * @ORM\Table(name="supla_audit", indexes={
 *     @ORM\Index(name="supla_audit_event_idx", columns={"event"}),
 *     @ORM\Index(name="supla_audit_ip_idx", columns={"ip"}),
 *     @ORM\Index(name="supla_audit_created_at_idx", columns={"created_at"}),
 *     @ORM\Index(name="supla_audit_int_param", columns={"int_param"})
 * })
 */
class AuditEntry {
    /**
     * @ORM\Id
     * @ORM\Column(name="id", type="integer")
     * @ORM\GeneratedValue(strategy="AUTO")
     */
    private $id;

    /**
     * @ORM\Column(name="event", type="smallint", options={"unsigned"=true})
     * @Groups({"basic"})
     */
    private $event;

    /**
     * @ORM\ManyToOne(targetEntity="User", inversedBy="auditEntries")
     * @ORM\JoinColumn(name="user_id", referencedColumnName="id", nullable=true, onDelete="SET NULL")
     */
    private $user;

    /**
     * @ORM\Column(name="created_at", type="utcdatetime")
     * @Groups({"basic"})
     */
    private $createdAt;

    /**
     * @ORM\Column(name="ip", type="binary", length=16, nullable=true, options={"fixed"=true})
     */
    private $ip;

    /**
     * @ORM\Column(name="text_param", type="string", length=255, nullable=true)
     * @Groups({"basic"})
     */
    private $textParam;

    /**
     * @ORM\Column(name="int_param", type="integer", length=255, nullable=true)
     * @Groups({"basic"})
     */
    private $intParam;

    public function __construct(\DateTime $createdAt, AuditedEvent $event, $user, $ip, $textParam, $intParam) {
        $this->event = $event->getId();
        $this->user = $user;
        $this->ip = AuditIpAddress::pack($ip);
        $this->textParam = $textParam;
        $this->intParam = $intParam;
        $this->createdAt = $createdAt;
    }

    public function getId(): int {
        return $this->id;
    }

    public function getEvent(): AuditedEvent {
        return new AuditedEvent($this->event);
    }

    /** @return User|null */
    public function getUser() {
        return $this->user;
    }

    public function getCreatedAt(): \DateTime {
        return $this->createdAt;
    }

    /** @return null|string */
    public function getIpv4() {
        $ip = $this->getIp();
        return $ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $ip : null;
    }

    public function getIp(): ?string {
        return AuditIpAddress::unpack($this->ip);
    }

    public function getTextParam() {
        return $this->textParam;
    }

    public function getIntParam() {
        return $this->intParam;
    }
}
