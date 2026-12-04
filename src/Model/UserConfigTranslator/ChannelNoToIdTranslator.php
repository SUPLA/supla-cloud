<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\Main\IODeviceChannel;
use Assert\Assertion;

trait ChannelNoToIdTranslator {
    protected function channelIdToChannelFromDevice(IODeviceChannel $channel, int $channelId): IODeviceChannel {
        $channelWithId = $channel->getIoDevice()
            ->getChannels()
            ->filter(fn(IODeviceChannel $ch) => $ch->getId() === $channelId)
            ->first();
        Assertion::isObject($channelWithId, 'Invalid channel ID given: ' . $channelId);
        return $channelWithId;
    }
}
