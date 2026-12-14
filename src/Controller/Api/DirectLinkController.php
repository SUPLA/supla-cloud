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

use App\Entity\ActionableSubject;
use App\Entity\HasSubject;
use App\Entity\Main\DirectLink;
use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\IODeviceChannelGroup;
use App\Entity\Main\Scene;
use App\Enums\ActionableSubjectType;
use App\Enums\AuditedEvent;
use App\EventListener\UnavailableInMaintenance;
use App\Model\ApiVersions;
use App\Model\Transactional;
use App\Repository\AuditEntryRepository;
use App\Serialization\RequestFiller\DirectLinkRequestFiller;
use Assert\Assertion;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'DirectLink',
    type: 'object',
    properties: [
        'id' => new OAS\Schema(type: 'integer', description: 'Identifier'),
        'caption' => new OAS\Schema(type: 'string', description: 'Caption set by the user'),
        'active' => OAS\Type::Boolean,
        'disableHttpGet' => OAS\Type::Boolean,
        'enabled' => OAS\Type::Boolean,
        'subjectType' => new OAS\Schema(ref: '#/components/schemas/ActionableSubjectTypeNames'),
        'subjectId' => OAS\Type::Integer,
        'lastUsed' => new OAS\Schema(type: 'string', format: 'date-time'),
        'lastIpv4' => new OAS\Schema(type: 'string', format: 'ipv4'),
        'userId' => OAS\Type::Integer,
        'executionsLimit' => OAS\Type::Integer,
        'allowedActions' => new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ChannelFunctionActionEnumNames')),
        'activeDateRange' => new OAS\Schema(type: 'object', properties: ['dateStart' => new OAS\Schema(type: 'string', format: 'date-time'), 'dateEnd' => new OAS\Schema(type: 'string', format: 'date-time')]),
        'subject' => new OAS\Schema(description: 'Only if requested by the `include` param.', ref: '#/components/schemas/ActionableSubject')
    ]
)]
class DirectLinkController extends RestController {
    use Transactional;

    /** @var AuditEntryRepository */
    private $auditEntryRepository;

    public function __construct(AuditEntryRepository $auditEntryRepository) {
        $this->auditEntryRepository = $auditEntryRepository;
    }

    protected function getDefaultAllowedSerializationGroups(Request $request): array {
        return [
            'subject',
            'subject' => 'directLink.subject',
        ];
    }

    private function returnDirectLinks(): Collection {
        return $this->getUser()->getDirectLinks();
    }

    private function returnDirectLinksFilteredBySubject(ActionableSubject $subject): Collection {
        $type = ActionableSubjectType::forEntity($subject);
        return $this->returnDirectLinks()->filter(function (HasSubject $entity) use ($subject, $type) {
            return $entity->getSubjectType() == $type && $entity->getSubject()->getId() == $subject->getId();
        });
    }

    #[IsGranted('ROLE_DIRECTLINKS_R')]
    #[Route('/direct-links', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/direct-links', operationId: 'getDirectLinks', summary: 'Get Direct Links', tags: ['Direct Links'])]
    #[OAS\Parameter(name: 'subjectType', in: 'query', description: 'Return links only for particular subjectType. Must be used with subjectId.', required: false, schema: new OAS\Schema(ref: '#/components/schemas/ActionableSubjectTypeNames'))]
    #[OAS\Parameter(name: 'subjectId', in: 'query', description: 'Return links only for particular subjectId. Must be used with subjectType.', required: false, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['subject']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/DirectLink')))]
    public function getDirectLinksAction(Request $request) {
        $directLinks = $this->returnDirectLinks();
        if (!ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            if (($subjectType = $request->get('subjectType')) && ($subjectId = $request->get('subjectId'))) {
                $type = ActionableSubjectType::fromString($subjectType);
                $directLinks = $directLinks->filter(function (DirectLink $directLink) use ($subjectId, $type) {
                    return $directLink->getSubjectType() == $type && $directLink->getSubject()->getId() == $subjectId;
                });
            }
        }
        return $this->serializedView($directLinks->getValues(), $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_R')"), subject: 'channel')]
    #[Route('/channels/{channel}/direct-links', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/channels/{channel}/direct-links', operationId: 'getChannelDirectLinks', summary: 'Get channel direct links', tags: ['Channels'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'channel', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['subject']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/DirectLink')))]
    public function getChannelDirectLinksAction(IODeviceChannel $channel, Request $request) {
        $directLinks = $this->returnDirectLinksFilteredBySubject($channel);
        return $this->serializedView($directLinks->getValues(), $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELGROUPS_R')"), subject: 'channelGroup')]
    #[Route('/channel-groups/{channelGroup}/direct-links', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/channel-groups/{channelGroup}/direct-links', operationId: 'getChannelGroupDirectLinks', summary: 'Get channel group direct links', tags: ['Channel Groups'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'channelGroup', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['subject']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/DirectLink')))]
    public function getChannelGroupDirectLinksAction(IODeviceChannelGroup $channelGroup, Request $request) {
        $directLinks = $this->returnDirectLinksFilteredBySubject($channelGroup);
        return $this->serializedView($directLinks->getValues(), $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_SCENES_R')"), subject: 'scene')]
    #[Route('/scenes/{scene}/direct-links', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/scenes/{scene}/direct-links', operationId: 'getSceneDirectLinks', summary: 'Get scene direct links', tags: ['Scenes'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'scene', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['subject']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/DirectLink')))]
    public function getSceneDirectLinksAction(Scene $scene, Request $request) {
        $directLinks = $this->returnDirectLinksFilteredBySubject($scene);
        return $this->serializedView($directLinks->getValues(), $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_DIRECTLINKS_R')"), subject: 'directLink')]
    #[Route('/direct-links/{directLink}', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/direct-links/{directLink}', operationId: 'getDirectLink', summary: 'Get direct link', tags: ['Direct Links'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'directLink', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['subject']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(ref: '#/components/schemas/DirectLink'))]
    public function getDirectLinkAction(Request $request, DirectLink $directLink) {
        return $this->serializedView($directLink, $request, ['subject.relationsCount']);
    }

    #[IsGranted('ROLE_DIRECTLINKS_RW')]
    #[Route('/direct-links', methods: ['POST'])]
    #[UnavailableInMaintenance]
    public function postDirectLinkAction(
        Request $request,
        DirectLinkRequestFiller $filler,
        TranslatorInterface $translator,
        PasswordHasherFactoryInterface $passwordHasherFactory
    ) {
        $directLink = $filler->fillFromRequest($request);
        $user = $this->getUser();
        if (!$directLink->getCaption()) {
            $caption = $translator->trans('Direct link', [], null, $user->getLocale());
            $directLink->setCaption($caption . ' #' . ($user->getDirectLinks()->count() + 1));
        }
        Assertion::false($user->isLimitDirectLinkExceeded(), 'Direct links limit has been exceeded'); // i18n
        $slug = $this->transactional(function (EntityManagerInterface $em) use ($passwordHasherFactory, $directLink) {
            $slug = $directLink->generateSlug($passwordHasherFactory->getPasswordHasher($directLink));
            $directLink->setEnabled(true);
            $em->persist($directLink);
            return $slug;
        });
        $view = $this->serializedView($directLink, $request, ['subject.relationsCount'], Response::HTTP_CREATED);
        $view->getContext()->setAttribute('slug', $slug);
        return $view;
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_DIRECTLINKS_RW')"), subject: 'directLink')]
    #[Route('/direct-links/{directLink}', methods: ['PUT'])]
    #[UnavailableInMaintenance]
    public function putDirectLinkAction(
        DirectLink $directLink,
        DirectLinkRequestFiller $filler,
        Request $request
    ) {
        $updated = $filler->fillFromRequest($request);
        $directLink = $this->transactional(function (EntityManagerInterface $em) use ($directLink, $updated) {
            $directLink->setCaption($updated->getCaption());
            $directLink->setAllowedActions($updated->getAllowedActions());
            $directLink->setActiveFrom($updated->getActiveFrom());
            $directLink->setActiveTo($updated->getActiveTo());
            $directLink->setExecutionsLimit($updated->getExecutionsLimit());
            $directLink->setEnabled($updated->isEnabled());
            $directLink->setDisableHttpGet($updated->getDisableHttpGet());
            $em->persist($directLink);
            return $directLink;
        });
        return $this->getDirectLinkAction($request, $directLink);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_DIRECTLINKS_RW')"), subject: 'directLink')]
    #[Route('/direct-links/{directLink}', methods: ['DELETE'])]
    #[UnavailableInMaintenance]
    public function deleteDirectLinkAction(DirectLink $directLink) {
        return $this->transactional(function (EntityManagerInterface $em) use ($directLink) {
            $em->remove($directLink);
            return new Response('', Response::HTTP_NO_CONTENT);
        });
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_DIRECTLINKS_R')"), subject: 'directLink')]
    #[Route('/direct-links/{directLink}/audit', methods: ['GET'])]
    public function getDirectLinkAuditAction(DirectLink $directLink, Request $request) {
        $page = $request->get('page', 1);
        $pageSize = $request->get('pageSize', 10);
        Assertion::greaterOrEqualThan($page, 1, 'Page should be at least 1.');
        Assertion::between($pageSize, 5, 100, 'Page size should be between 5 and 100.');
        return $this->transactional(function (EntityManagerInterface $em) use ($directLink, $pageSize, $page) {
            $this->fixMysqlDistinctMode($em);
            $query = $this->auditEntryRepository->createQueryBuilder('ae')
                ->where('ae.event IN(:events)')
                ->andWhere('ae.intParam = :directLinkId')
                ->orderBy('ae.createdAt', 'DESC')
                ->setFirstResult(($page - 1) * $pageSize)
                ->setMaxResults($pageSize)
                ->setParameters([
                    'events' => [AuditedEvent::DIRECT_LINK_EXECUTION, AuditedEvent::DIRECT_LINK_EXECUTION_FAILURE],
                    'directLinkId' => $directLink->getId(),
                ]);
            $entries = new Paginator($query);
            $view = $this->view($entries, Response::HTTP_OK);
            $view->setHeader('X-Total-Count', count($entries));
            return $view;
        });
    }

    /**
     * Fixes "invalid syntax" error for correct SQL query with DISTINCT mode in MySQL 5.7+.
     * @see https://stackoverflow.com/a/37508414/878514
     * @see https://github.com/doctrine/doctrine2/issues/5622#issuecomment-231727355
     */
    private function fixMysqlDistinctMode(EntityManagerInterface $em) {
        $em->getConnection()->exec("SET sql_mode=(SELECT REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', ''));");
    }
}
