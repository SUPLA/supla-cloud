<?php
namespace App\Serialization\RequestFiller;

use App\Entity\Main\Location;
use App\Model\CurrentUserAware;
use App\Repository\AccessIdRepository;
use Assert\Assertion;

class LocationRequestFiller extends AbstractRequestFiller {
    use CurrentUserAware;

    /** @var AccessIdRepository */
    private $accessIdRepository;

    public function __construct(AccessIdRepository $accessIdRepository) {
        $this->accessIdRepository = $accessIdRepository;
    }

    public function fillFromData(array $requestData, $entity = null) {
        $location = new Location();
        $user = $this->getCurrentUserOrThrow();
        $location->setEnabled(boolval($requestData['enabled'] ?? false));
        $location->setCaption($requestData['caption'] ?? '');
        Assertion::maxLength($location->getCaption(), 100, 'Caption is too long.'); // i18n
        $location->setPassword($requestData['password'] ?? '');
        if (isset($requestData['accessIdsIds'])) {
            Assertion::isArray($requestData['accessIdsIds']);
            foreach ($requestData['accessIdsIds'] as $id) {
                $accessId = $this->accessIdRepository->findForUser($user, $id);
                $location->getAccessIds()->add($accessId);
            }
        }
        return $location;
    }
}
