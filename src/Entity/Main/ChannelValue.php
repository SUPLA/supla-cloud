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
use App\Enums\ChannelFunction;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'supla_dev_channel_value')]
#[ORM\Entity(repositoryClass: \App\Repository\ChannelValueRepository::class)]
class ChannelValue {
    use BelongsToUser;

    #[ORM\JoinColumn(name: 'channel_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: IODeviceChannel::class)]
    private $channel;

    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false)]
    #[ORM\ManyToOne(targetEntity: User::class)]
    private $user;

    #[ORM\Column(name: 'update_time', type: 'utcdatetime', nullable: true)]
    private $updateTime;

    #[ORM\Column(name: 'valid_to', type: 'utcdatetime', nullable: true)]
    private $validTo;

    #[ORM\Column(name: 'value', type: 'binary', length: 8, nullable: false, unique: false)]
    private $value;

    public function getUser(): User {
        return $this->user;
    }

    public function getValue() {
        return stream_get_contents($this->value);
    }

    public function getValidTo(): ?\DateTime {
        return $this->validTo;
    }

    public static function packValue(ChannelFunction $fnc, $value, $value2 = 0): string {
        switch ($fnc->getId()) {
            case ChannelFunction::HUMIDITY:
                return pack('ll', 0, $value === null ? NAN : round($value * 1000));
            case ChannelFunction::HUMIDITYANDTEMPERATURE:
                return pack('ll', $value === null ? NAN : round($value * 1000), $value === null ? NAN : round($value2 * 1000));
            case ChannelFunction::RAINSENSOR:
                return pack('d', $value === null ? NAN : $value * 1000);
            default:
                return pack('d', $value ?? NAN);
        }
    }
}
