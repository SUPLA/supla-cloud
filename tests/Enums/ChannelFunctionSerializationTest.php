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
 */

namespace App\Tests\Enums;

use App\Enums\ChannelFunction;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

class ChannelFunctionSerializationTest extends TestCase {
    public function testBasicSerializationGroup() {
        $metadataFactory = new ClassMetadataFactory(new AttributeLoader());
        $serializer = new Serializer([new ObjectNormalizer($metadataFactory)]);
        $function = ChannelFunction::OPENINGSENSOR_GATE();

        $this->assertEquals([
            'id' => $function->getId(),
            'name' => $function->getName(),
            'caption' => $function->getCaption(),
            'possibleVisualStates' => $function->getPossibleVisualStates(),
            'maxAlternativeIconIndex' => $function->getMaxAlternativeIconIndex(),
            'output' => $function->isOutput(),
        ], $serializer->normalize($function, null, ['groups' => ['basic']]));
        $this->assertSame([], $serializer->normalize($function, null, ['groups' => ['other']]));
    }
}
