<?php
namespace App\Model\ChannelStateGetter;

use App\Entity\Main\IODeviceChannel;
use App\Enums\ChannelFunction as CF;
use App\Supla\SuplaServerAware;
use App\Utils\ColorUtils;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelStateBrightness',
    description: 'State of `DIMMER`',
    properties: ['connected' => OAS\Type::Boolean, 'brightness' => new OAS\Schema(type: 'integer', minimum: 0, maximum: 100, description: 'current dimmer brightness value in percent'), 'on' => OAS\Type::Boolean]
)]
#[OAS\Schema(
    component: 'ChannelStateColor',
    description: 'State of `RGBLIGHTING`',
    properties: [
        'connected' => OAS\Type::Boolean,
        'color' => new OAS\Schema(type: 'string', description: 'integer (hex) value of a current color, ranging from `0x000001` to `0xFFFFFF`'),
        'color_brightness' => new OAS\Schema(type: 'integer', minimum: 0, maximum: 100, description: 'color brightness in percent'),
        'on' => OAS\Type::Boolean
    ]
)]
#[OAS\Schema(
    component: 'ChannelStateColorAndBrightness',
    description: 'State of `DIMMERANDRGBLIGHTING`',
    properties: [
        'connected' => OAS\Type::Boolean,
        'color' => new OAS\Schema(type: 'string', description: 'integer (hex) value of a current color, ranging from `0x000001` to `0xFFFFFF`'),
        'color_brightness' => new OAS\Schema(type: 'integer', minimum: 0, maximum: 100, description: 'color brightness in percent'),
        'brightness' => new OAS\Schema(type: 'integer', minimum: 0, maximum: 100, description: 'current dimmer brightness value in percent'),
        'white_temperature' => new OAS\Schema(type: 'integer', minimum: 0, maximum: 100, description: 'current dimmer white temperature value in percent'),
        'on' => OAS\Type::Boolean
    ]
)]
class ColorAndBrightnessChannelStateGetter implements SingleChannelStateGetter {
    use SuplaServerAware;

    public function getState(IODeviceChannel $channel): array {
        $value = $this->suplaServer->getRgbwValue($channel);
        $result = [];
        if ($value !== false) {
            $hasColor = in_array(
                $channel->getFunction(),
                [CF::RGBLIGHTING(), CF::DIMMERANDRGBLIGHTING(), CF::DIMMER_CCT_AND_RGB()]
            );
            $hasBrightness = in_array(
                $channel->getFunction(),
                [CF::DIMMERANDRGBLIGHTING(), CF::DIMMER_CCT_AND_RGB(), CF::DIMMER(), CF::DIMMER_CCT()]
            );
            $hasWhiteTemperature = in_array(
                $channel->getFunction(),
                [CF::DIMMER_CCT_AND_RGB(), CF::DIMMER_CCT()]
            );
            if ($hasColor) {
                $result['color'] = ColorUtils::decToHex($value['color']);
                $result['color_brightness'] = $value['color_brightness'];
                $result['hue'] = ColorUtils::decToHue($value['color']);
                [$h, $s,] = ColorUtils::decToHsv($value['color']);
                [$r, $g, $b] = ColorUtils::hsvToRgb([$h, $s, $value['color_brightness']]);
                $result['hsv'] = ['hue' => $h, 'saturation' => $s, 'value' => $value['color_brightness']];
                $result['rgb'] = ['red' => $r, 'green' => $g, 'blue' => $b];
                $result['on'] = $value['color_brightness'] > 0;
            }
            if ($hasBrightness) {
                $result['brightness'] = $value['brightness'];
                $result['on'] = ($result['on'] ?? false) || $value['brightness'] > 0;
            }
            if ($hasWhiteTemperature) {
                $result['white_temperature'] = $value['white_temperature'];
            }
        }
        return $result;
    }

    public function supportedFunctions(): array {
        return [
            CF::DIMMER(),
            CF::RGBLIGHTING(),
            CF::DIMMERANDRGBLIGHTING(),
            CF::DIMMER_CCT(),
            CF::DIMMER_CCT_AND_RGB(),
        ];
    }
}
