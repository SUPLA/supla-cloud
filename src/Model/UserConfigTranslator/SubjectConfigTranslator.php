<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\HasUserConfig;
use App\Utils\JsonArrayObject;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelConfig',
    description: 'Configuration of the channel.',
    oneOf: [
        new OAS\Schema(type: 'object'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigActionTrigger'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigElectricityMeter'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigHumidityAndThermometer'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigHumidity'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigThermometer'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigImpulseCounter'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigInvertedLogic'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigStaircaseTimer'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigControllingTheGate'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigHvacThermostat'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigGeneralPurposeMeasurement'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigGeneralPurposeMeter'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigRollerShutter'),
        new OAS\Schema(ref: '#/components/schemas/ChannelConfigFacadeBlinds')
    ],
    properties: [
        'buttonModeSupported' => new OAS\Schema(type: 'boolean', readOnly: true, description: 'Device-advertised button mode capability, for Action Trigger channels.'),
        'buttonTemporaryUnlockSupported' => new OAS\Schema(type: 'boolean', readOnly: true, description: 'Device-advertised temporary button unlock capability, for Action Trigger channels.'),
        'relayModeStartSupported' => new OAS\Schema(type: 'boolean', readOnly: true, description: 'Device-advertised relay start mode capability.'),
        'relayModeForcedSupported' => new OAS\Schema(type: 'boolean', readOnly: true, description: 'Device-advertised relay forced mode capability.'),
        'relayModeAutomaticSupported' => new OAS\Schema(type: 'boolean', readOnly: true, description: 'Device-advertised relay automatic mode capability.'),
        'relayModeNotSetSupported' => new OAS\Schema(type: 'boolean', readOnly: true, description: 'Device-advertised relay not-set capability for no-op weekly schedule programs.')
    ]
)]
class SubjectConfigTranslator {
    /** @var UserConfigTranslator[] */
    private $translators = [];

    public function __construct(iterable $translators) {
        $this->translators = $translators;
    }

    public function getConfig(HasUserConfig $subject): array {
        $config = [];
        foreach ($this->translators as $translator) {
            if ($translator->supports($subject)) {
                $config = array_merge($config, $translator->getConfig($subject));
            }
        }
        return $config;
    }

    public function setConfig(HasUserConfig $subject, array $config): void {
        foreach ($this->translators as $translator) {
            if ($translator->supports($subject)) {
                $translator->setConfig($subject, $config);
            }
        }
    }

    public function clearConfig(HasUserConfig $subject) {
        foreach ($this->translators as $translator) {
            if ($translator->supports($subject)) {
                $translator->clearConfig($subject);
            }
        }
        $subject->setUserConfig([]);
    }

    public function clearConfigForDeletion(HasUserConfig $subject): void {
        foreach ($this->translators as $translator) {
            if ($translator->supports($subject)) {
                $translator->clearConfigForDeletion($subject);
            }
        }
        $subject->setUserConfig([]);
    }

    public function getPublicConfig(HasUserConfig $subject) {
        $config = $this->getConfig($subject);
        $config = (new JsonArrayObject($config))->jsonSerialize();
        if (is_array($config) && isset($config['googleHome']) && isset($config['googleHome']['pin'])) {
            unset($config['googleHome']['pin']);
        }
        return $config;
    }
}
