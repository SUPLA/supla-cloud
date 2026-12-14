<?php

namespace App\Tests\Model\UserConfigTranslator;

use App\Entity\HasUserConfig;
use App\Model\UserConfigTranslator\HiddenReadOnlyConfigFieldsUserConfigTranslator;
use PHPUnit\Framework\TestCase;

class HiddenReadOnlyConfigFieldsUserConfigTranslatorTest extends TestCase {
    public function testProtectedFieldsUseCanonicalReferences(): void {
        $subject = $this->createMock(HasUserConfig::class);
        $subject->method('getProperty')->willReturnCallback(fn($name) => [
            'readOnlyConfigFields' => ['sensors.channelId', 'mainThermometerChannelId'],
            'hiddenConfigFields' => ['sensors.channelNo', 'pumpSwitchChannelNo'],
        ][$name]);

        $config = (new HiddenReadOnlyConfigFieldsUserConfigTranslator())->getConfig($subject);

        $this->assertSame(
            ['sensors.channelId', 'mainThermometerChannelId', 'levelSensors', 'levelSensorChannelIds'],
            $config['readOnlyConfigFields']
        );
        $this->assertSame(['sensors.channelNo', 'pumpSwitchChannelNo'], $config['hiddenConfigFields']);
    }
}
