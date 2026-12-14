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

namespace App\Tests\Unit\Serialization;

use App\Entity\Main\SceneOperation;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;

class SerializerAttributeMetadataTest extends TestCase {
    public function testSceneOperationAttributesPreserveSerializationMetadata() {
        $factory = new ClassMetadataFactory(new AttributeLoader());
        $attributes = $factory->getMetadataFor(SceneOperation::class)->getAttributesMetadata();

        $this->assertSame(['basic'], $attributes['userDelayMs']->getGroups());
        $this->assertSame('delayMs', $attributes['userDelayMs']->getSerializedName());
        $this->assertSame(['scene'], $attributes['owningScene']->getGroups());
        $this->assertSame(1, $attributes['owningScene']->getMaxDepth());
    }
}
