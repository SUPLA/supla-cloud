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

use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'supla_dev_channel_extended_value')]
#[ORM\Entity]
class IODeviceChannelExtendedValue {
    #[ORM\JoinColumn(name: 'channel_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: IODeviceChannel::class, inversedBy: 'extendedValues')]
    private $channel;

    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'channelExtendedValues')]
    private $user;

    #[ORM\Column(name: 'update_time', type: 'utcdatetime', nullable: true)]
    private $updateTime;

    #[ORM\Column(name: 'type', type: 'tinyint', nullable: false)]
    private $type;

    #[ORM\Column(name: 'value', type: 'binary', length: 1024, nullable: true)]
    private $value;
}
