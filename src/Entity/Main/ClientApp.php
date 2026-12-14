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
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\MaxDepth;

#[ORM\Table(name: 'supla_client')]
#[ORM\UniqueConstraint(name: 'UNIQUE_CLIENTAPP', columns: ['user_id', 'guid'])]
#[ORM\Entity(repositoryClass: \App\Repository\ClientAppRepository::class)]
class ClientApp {
    use BelongsToUser;

    #[Groups(['basic'])]
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    private $id;

    #[ORM\Column(name: 'guid', type: 'binary', length: 16, nullable: false, unique: false)]
    private $guid;

    #[Groups(['clientApp.accessId'])]
    #[MaxDepth(1)]
    #[ORM\JoinColumn(name: 'access_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[ORM\ManyToOne(targetEntity: AccessID::class, inversedBy: 'clientApps')]
    private $accessId;

    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false)]
    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'clientApps')]
    private $user;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'name', type: 'string', length: 100, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $name;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'enabled', type: 'boolean', nullable: false)]
    private $enabled = false;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'reg_ipv4', type: 'ipaddress', nullable: true, options: ['unsigned' => true])]
    private $regIpv4;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'reg_date', type: 'utcdatetime')]
    private $regDate;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'last_access_ipv4', type: 'ipaddress', nullable: true, options: ['unsigned' => true])]
    private $lastAccessIpv4;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'last_access_date', type: 'utcdatetime')]
    private $lastAccessDate;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'software_version', type: 'string', length: 20, nullable: false)]
    private $softwareVersion;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'protocol_version', type: 'integer', nullable: false)]
    private $protocolVersion;

    #[ORM\Column(name: 'auth_key', type: 'string', length: 64, nullable: true)]
    private $authKey;

    #[Groups(['basic'])]
    #[ORM\Column(name: 'caption', type: 'string', length: 100, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $caption;

    #[ORM\Column(name: 'disable_after_date', type: 'utcdatetime', nullable: true)]
    private $disableAfterDate;

    #[ORM\Column(name: 'push_token', type: 'string', length: 255, nullable: true)]
    private $pushToken;

    #[ORM\Column(name: 'push_token_update_time', type: 'datetime', nullable: true)]
    private $pushTokenUpdateTime;

    #[ORM\Column(name: 'platform', type: 'tinyint', nullable: true, options: ['unsigned' => true])]
    private $platform;

    #[ORM\Column(name: 'app_id', type: 'integer', nullable: false, options: ['default' => 0])]
    private $appId = 0;

    #[ORM\Column(name: 'devel_env', type: 'boolean', options: ['default' => 0])]
    private $isDevEnv = false;

    #[ORM\Column(name: 'profile_name', type: 'string', length: 50, nullable: true, options: ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'])]
    private $profileName;

    public function getId(): int {
        return $this->id;
    }

    public function getAccessId(): ?AccessID {
        return $this->accessId;
    }

    public function setAccessId(?AccessID $accessId) {
        $this->accessId = $accessId;
    }

    public function getName(): string {
        return $this->name;
    }

    public function setName(string $name) {
        $this->name = $name;
    }

    public function getEnabled(): bool {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled) {
        $this->enabled = $enabled;
    }

    /** @return null|string */
    public function getRegIpv4() {
        return $this->regIpv4;
    }

    public function getRegDate() {
        return $this->regDate;
    }

    /** @return null|string */
    public function getLastAccessIpv4() {
        return $this->lastAccessIpv4;
    }

    public function getLastAccessDate() {
        return $this->lastAccessDate;
    }

    public function getSoftwareVersion() {
        return $this->softwareVersion;
    }

    public function getProtocolVersion() {
        return $this->protocolVersion;
    }

    public function getUser(): User {
        return $this->user;
    }

    public function getCaption(): string {
        return empty($this->caption) ? $this->getName() : $this->caption;
    }

    public function setCaption(string $caption) {
        $this->caption = $caption;
    }

    public function getDisableAfterDate() {
        return $this->disableAfterDate;
    }
}
