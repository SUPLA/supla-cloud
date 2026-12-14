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

namespace App\Controller\Api;

use App\Exception\ApiException;
use App\Model\Transactional;
use App\Repository\ApiClientAuthorizationRepository;
use App\Utils\StringUtils;
use Assert\Assertion;
use FOS\RestBundle\Controller\Annotations\Get;
use FOS\RestBundle\Controller\Annotations\Post;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\MessageDigestPasswordHasher;
use OpenApi\Spec as OAS;

class MqttSettingsController extends RestController {
    use Transactional;

    /** @var ParameterBagInterface */
    private $parameterBag;
    /** @var ApiClientAuthorizationRepository */
    private $apiClientAuthorizationRepository;

    public function __construct(ParameterBagInterface $parameterBag, ApiClientAuthorizationRepository $apiClientAuthorizationRepository) {
        $this->parameterBag = $parameterBag;
        $this->apiClientAuthorizationRepository = $apiClientAuthorizationRepository;
    }

    /**
     * @Post("/integrations/mqtt-credentials")
     * @Security("is_granted('ROLE_MQTT_BROKER')")
     */
    #[OAS\Operation\Post(path: '/integrations/mqtt-credentials', operationId: 'createMqttBrokerCredentials', summary: 'Creates MQTT Broker credentials for the OAuth Client.', tags: ['Integrations'])]
    #[OAS\Response(
        response: '200',
        description: 'Success',
        content: new OAS\MediaType\Json(properties: ['host' => OAS\Type::String, 'protocol' => OAS\Type::String, 'port' => OAS\Type::Integer, 'tls' => OAS\Type::String, 'username' => OAS\Type::String, 'password' => OAS\Type::String])
    )]
    public function postMqttBrokerCredentialsAction() {
        $user = $this->getCurrentUserOrThrow();
        if (!$this->parameterBag->get('supla.mqtt_broker.enabled')) {
            throw new ApiException('MQTT Broker is not enabled on this Cloud instance.', Response::HTTP_CONFLICT);
        }
        if (!$user->isMqttBrokerEnabled()) {
            throw new ApiException('User has disabled MQTT support.', Response::HTTP_CONFLICT);
        }
        $client = $this->getCurrentApiClient();
        $authorization = $this->apiClientAuthorizationRepository->findOneByUserAndApiClient($user, $client);
        Assertion::notNull($authorization, 'Application is not authorized by the user.');
        $parameters = [
            'host' => 'supla.mqtt_broker.host',
            'protocol' => 'supla.mqtt_broker.protocol',
            'port' => 'supla.mqtt_broker.port',
            'tls' => 'supla.mqtt_broker.tls',
        ];
        $userSettings = [];
        if ($this->parameterBag->get('supla.mqtt_broker.integrated_auth')) {
            [$rawPassword, $encodedPassword] = self::generateMqttBrokerPassword(64);
            $authorization->setMqttBrokerAuthPassword($encodedPassword);
            $this->entityManager->persist($authorization);
            $this->entityManager->flush();
            $userSettings = [
                'username' => $user->getShortUniqueId(),
                'password' => $rawPassword,
            ];
        } else {
            $parameters['username'] = 'supla.mqtt_broker.username';
            $parameters['password'] = 'supla.mqtt_broker.password';
        }
        $parameters = array_map([$this->parameterBag, 'get'], $parameters);
        return $this->view(array_merge($parameters, $userSettings), 201);
    }

    /** @Get("/settings/mqtt-broker") */
    public function getMqttBrokerSettingsAction() {
        $user = $this->getCurrentUserOrThrow();
        $parameters = [
            'enabled' => 'supla.mqtt_broker.enabled',
            'host' => 'supla.mqtt_broker.host',
            'protocol' => 'supla.mqtt_broker.protocol',
            'port' => 'supla.mqtt_broker.port',
            'tls' => 'supla.mqtt_broker.tls',
            'integratedAuth' => 'supla.mqtt_broker.integrated_auth',
            'hasLocalCredentials' => 'supla.mqtt_broker.password',
        ];
        $parameters = array_map([$this->parameterBag, 'get'], $parameters);
        $parameters['hasLocalCredentials'] = !!$parameters['hasLocalCredentials'];
        $userSettings = [
            'userEnabled' => $user->isMqttBrokerEnabled(),
            'hasPassword' => $user->hasMqttBrokerAuthPassword(),
            'username' => $user->getShortUniqueId(),
        ];
        return $this->view(array_merge($parameters, $userSettings));
    }

    public static function generateMqttBrokerPassword(int $lenght = 32): array {
        $rawPassword = StringUtils::randomString($lenght);
        $mqttEncoder = new MessageDigestPasswordHasher('sha512', false, 1);
        $encodedPassword = $mqttEncoder->hash($rawPassword);
        return [$rawPassword, $encodedPassword];
    }
}
