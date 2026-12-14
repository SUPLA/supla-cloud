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

use App\Serialization\AbstractSerializer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

class AbstractSerializerTest extends TestCase {
    public function testNormalizerSelectionIsNotCachedForAllObjectsOfTheSameClass() {
        $customNormalizer = new class extends AbstractSerializer {
            public int $denormalizationChecks = 0;

            public function supportsNormalization($data, $format = null) {
                return $data instanceof \stdClass && ($data->custom ?? false);
            }

            public function supportsDenormalization($data, $type, $format = null, array $context = []): bool {
                ++$this->denormalizationChecks;
                return parent::supportsDenormalization($data, $type, $format, $context);
            }

            protected function addExtraFields(array &$normalized, $object, array $context) {
                $normalized['handledByCustomNormalizer'] = true;
            }
        };
        $serializer = new Serializer([$customNormalizer, new ObjectNormalizer()]);

        $this->assertSame(['custom' => false], $serializer->normalize((object)['custom' => false]));
        $this->assertSame(
            ['custom' => true, 'handledByCustomNormalizer' => true],
            $serializer->normalize((object)['custom' => true])
        );
        $this->assertInstanceOf(\stdClass::class, $serializer->denormalize([], \stdClass::class));
        $this->assertGreaterThan(0, $customNormalizer->denormalizationChecks);
    }
}
