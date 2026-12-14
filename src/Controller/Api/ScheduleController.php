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

use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\IODeviceChannelGroup;
use App\Entity\Main\Scene;
use App\Entity\Main\Schedule;
use App\Entity\Main\ScheduledExecution;
use App\EventListener\UnavailableInMaintenance;
use App\Model\ApiVersions;
use App\Model\Schedule\ScheduleManager;
use App\Repository\ActionableSubjectRepository;
use App\Repository\ScheduleListQuery;
use App\Repository\ScheduleRepository;
use Assert\Assert;
use Assert\Assertion;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use OpenApi\Spec as OAS;
use Symfony\Component\Routing\Attribute\Route;

#[OAS\Schema(
    component: 'ScheduleConfigEntry',
    type: 'object',
    properties: [
        'crontab' => OAS\Type::String,
        'action' => new OAS\Schema(type: 'object', properties: ['id' => new OAS\Schema(ref: '#/components/schemas/ChannelFunctionActionIds'), 'param' => new OAS\Schema(nullable: true, ref: '#/components/schemas/ChannelActionParams')])
    ]
)]
#[OAS\Schema(
    component: 'ScheduleScheduledExecution',
    type: 'object',
    properties: [
        'actionId' => new OAS\Schema(ref: '#/components/schemas/ChannelFunctionActionIds'),
        'actionParam' => new OAS\Schema(nullable: true, ref: '#/components/schemas/ChannelActionParams'),
        'plannedTimestamp' => new OAS\Schema(type: 'string', format: 'date-time'),
        'resultTimestamp' => new OAS\Schema(type: 'string', format: 'date-time'),
        'failed' => OAS\Type::Boolean,
        'result' => new OAS\Schema(type: 'object', properties: ['id' => new OAS\Schema(type: 'integer', enum: [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10]), 'caption' => OAS\Type::String])
    ]
)]
#[OAS\Schema(
    component: 'Schedule',
    type: 'object',
    properties: [
        'id' => new OAS\Schema(type: 'integer', description: 'Identifier'),
        'caption' => new OAS\Schema(type: 'string', description: 'Caption'),
        'subjectType' => new OAS\Schema(ref: '#/components/schemas/ActionableSubjectTypeNames'),
        'subjectId' => OAS\Type::Integer,
        'dateStart' => new OAS\Schema(type: 'string', format: 'date-time'),
        'dateEnd' => new OAS\Schema(type: 'string', format: 'date-time'),
        'retry' => OAS\Type::Boolean,
        'enabled' => OAS\Type::Boolean,
        'mode' => new OAS\Schema(type: 'string', enum: ['once', 'minutely', 'daily', 'crontab']),
        'config' => new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ScheduleConfigEntry')),
        'subject' => new OAS\Schema(description: 'Only if requested by the `include` param.', ref: '#/components/schemas/ActionableSubject'),
        'closestExecutions' => new OAS\Schema(
            description: 'Only if requested by the `include` param.',
            type: 'object',
            properties: [
                    'past' => new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ScheduleScheduledExecution')),
                    'future' => new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/ScheduleScheduledExecution'))
                ]
        )
    ]
)]
class ScheduleController extends RestController {
    /** @var ScheduleRepository */
    private $scheduleRepository;
    /** @var ScheduleManager */
    private $scheduleManager;
    /** @var ActionableSubjectRepository */
    private $subjectRepository;
    private EntityManagerInterface $entityManager;

    public function __construct(
        ScheduleRepository $scheduleRepository,
        ActionableSubjectRepository $subjectRepository,
        ScheduleManager $scheduleManager,
        EntityManagerInterface $entityManager
    ) {
        $this->scheduleRepository = $scheduleRepository;
        $this->scheduleManager = $scheduleManager;
        $this->subjectRepository = $subjectRepository;
        $this->entityManager = $entityManager;
    }

    protected function getDefaultAllowedSerializationGroups(Request $request): array {
        if (ApiVersions::V2_3()->isRequestedEqualOrGreaterThan($request)) {
            return ['subject', 'closestExecutions', 'subject' => 'schedule.subject'];
        } else {
            return ['channel', 'iodevice', 'location', 'closestExecutions'];
        }
    }

    #[IsGranted('ROLE_SCHEDULES_R')]
    #[Route('/schedules', methods: ['GET'])]
    #[OAS\Operation\Get(path: '/schedules', operationId: 'getSchedules', summary: 'Get Schedules', tags: ['Schedules'])]
    #[OAS\Parameter(
        description: 'List of extra fields to include in the response.',
        in: 'query',
        name: 'include',
        required: false,
        explode: false,
        schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string', enum: ['subject', 'closestExecutions']))
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/Schedule')))]
    public function getSchedulesAction(Request $request) {
        return $this->returnSchedules(ScheduleListQuery::create()->filterByUser($this->getUser()), $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_R')"), subject: 'channel')]
    #[Route('/channels/{channel}/schedules', methods: ['GET'])]
    public function getChannelSchedulesAction(IODeviceChannel $channel, Request $request) {
        return $this->returnSchedules(ScheduleListQuery::create()->filterByChannel($channel), $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELGROUPS_R')"), subject: 'channelGroup')]
    #[Route('/channel-groups/{channelGroup}/schedules', methods: ['GET'])]
    public function getChannelGroupSchedulesAction(IODeviceChannelGroup $channelGroup, Request $request) {
        return $this->returnSchedules(ScheduleListQuery::create()->filterByChannelGroup($channelGroup), $request);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_SCENES_R')"), subject: 'scene')]
    #[Route('/scenes/{scene}/schedules', methods: ['GET'])]
    public function getSceneSchedulesAction(Scene $scene, Request $request) {
        return $this->returnSchedules(ScheduleListQuery::create()->filterByScene($scene), $request);
    }

    private function returnSchedules(ScheduleListQuery $query, Request $request) {
        if (count($sort = explode('|', $request->get('sort', ''))) == 2) {
            $query->orderBy($sort[0], $sort[1]);
        }
        $schedules = $this->scheduleRepository->findByQuery($query);
        $view = $this->serializedView($schedules, $request);
        $view->setHeader('X-Total-Count', $this->getUser()->getSchedules()->count());
        return $view;
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_SCHEDULES_R')"), subject: 'schedule')]
    #[Route('/schedules/{schedule}', methods: ['GET'])]
    public function getScheduleAction(Request $request, Schedule $schedule) {
        return $this->serializedView($schedule, $request, ['subject.relationsCount']);
    }

    #[IsGranted('ROLE_SCHEDULES_RW')]
    #[Route('/schedules', methods: ['POST'])]
    #[UnavailableInMaintenance]
    public function postScheduleAction(Request $request) {
        Assertion::false($this->getCurrentUser()->isLimitScheduleExceeded(), 'Schedule limit has been exceeded'); // i18n
        $data = $request->request->all();
        $schedule = $this->fillSchedule(new Schedule($this->getCurrentUser()), $data, $request);
        $this->entityManager->persist($schedule);
        $this->entityManager->flush();
        if ($schedule->isSubjectEnabled()) {
            $this->scheduleManager->enable($schedule);
        }
        return $this->serializedView($schedule, $request, ['subject.relationsCount'], Response::HTTP_CREATED);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_SCHEDULES_RW')"), subject: 'schedule')]
    #[Route('/schedules/{schedule}', methods: ['PUT'])]
    #[UnavailableInMaintenance]
    public function putScheduleAction(Request $request, Schedule $schedule) {
        $data = $request->request->all();
        if (!ApiVersions::V2_3()->isRequestedEqualOrGreaterThan($request)) {
            $data['subjectId'] = $data['channelId'] ?? null;
            $data['subjectType'] = 'channel';
        }
        $this->fillSchedule($schedule, $data, $request);
        return $this->entityManager->transactional(function ($em) use ($schedule, $request, $data) {
            $this->scheduleManager->deleteScheduledExecutions($schedule);
            $em->persist($schedule);
            if (!$schedule->getEnabled() && ($request->get('enable') || ($data['enabled'] ?? false))) {
                $this->scheduleManager->enable($schedule);
            } elseif ($schedule->getEnabled() && (!($data['enabled'] ?? true) || !$schedule->isSubjectEnabled())) {
                $this->scheduleManager->disable($schedule);
            }
            if ($schedule->getEnabled()) {
                $this->scheduleManager->generateScheduledExecutions($schedule);
            }
            return $this->view($schedule, Response::HTTP_OK);
        });
    }

    /** @return \App\Entity\Main\Schedule */
    private function fillSchedule(Schedule $schedule, array $data, Request $request) {
        if (!ApiVersions::V2_3()->isRequestedEqualOrGreaterThan($request)) {
            $data['subjectId'] = $data['channelId'] ?? null;
            $data['subjectType'] = 'channel';
        }
        if (!ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            if (isset($data['timeExpression']) && isset($data['actionId']) && !isset($data['config'])) {
                $data['config'] = [
                    [
                        'crontab' => $data['timeExpression'],
                        'action' => ['id' => $data['actionId'], 'param' => $data['actionParam'] ?? null],
                    ],
                ];
            }
        }
        Assert::that($data)
            ->notEmptyKey('subjectId')
            ->notEmptyKey('subjectType')
            ->notEmptyKey('mode')
            ->notEmptyKey('config');
        $subject = $this->subjectRepository->findForUser($this->getUser(), $data['subjectType'], $data['subjectId']);
        $data['subject'] = $subject;
        $schedule->fill($data);
        $this->scheduleManager->validateSchedule($schedule);
        return $schedule;
    }

    #[IsGranted('ROLE_SCHEDULES_RW')]
    #[Route('/schedules', methods: ['PATCH'])]
    #[UnavailableInMaintenance]
    public function patchSchedulesAction(Request $request) {
        $data = $request->request->all();
        $this->entityManager->transactional(function () use ($data) {
            if (isset($data['enable'])) {
                foreach ($this->getCurrentUser()->getSchedules() as $schedule) {
                    if (in_array($schedule->getId(), $data['enable']) && !$schedule->getEnabled()) {
                        $this->scheduleManager->enable($schedule);
                    }
                }
            }
        });
        return $this->view(null, Response::HTTP_NO_CONTENT);
    }

    #[IsGranted(new Expression("subject.belongsToUser(user) and is_granted('ROLE_SCHEDULES_RW')"), subject: 'schedule')]
    #[Route('/schedules/{schedule}', methods: ['DELETE'])]
    #[UnavailableInMaintenance]
    public function deleteScheduleAction(Schedule $schedule) {
        $this->scheduleManager->delete($schedule);
        return new Response('', Response::HTTP_NO_CONTENT);
    }

    /**
     * @deprecated
     */
    #[IsGranted('ROLE_SCHEDULES_R')]
    #[Route('/schedules/next-run-dates', methods: ['POST'])]
    public function getNextRunDatesAction(Request $request) {
        Assertion::false(ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request), 'Endpoint not available in v2.4.');
        $data = $request->request->all();
        $temporarySchedule = new Schedule($this->getCurrentUser(), $data);
        $nextRunDates = $this->scheduleManager->getNextScheduleExecutions($temporarySchedule, '+7days', 3);
        return $this->view(array_map(function (ScheduledExecution $execution) {
            return $execution->getPlannedTimestamp()->format(DateTime::ATOM);
        }, $nextRunDates), Response::HTTP_OK);
    }

    #[IsGranted('ROLE_SCHEDULES_R')]
    #[Route('/schedules/next-schedule-executions', methods: ['POST'])]
    public function getNextScheduleExecutionsAction(Request $request) {
        $data = $request->request->all();
        if (!ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            if (isset($data['timeExpression']) && isset($data['actionId']) && !isset($data['config'])) {
                $data['config'] = [
                    [
                        'crontab' => $data['timeExpression'],
                        'action' => ['id' => $data['actionId'] ?? null, 'param' => $data['actionParam'] ?? null],
                    ],
                ];
            }
        }
        $temporarySchedule = new Schedule($this->getCurrentUser(), $data);
        if ($temporarySchedule->getConfig()) {
            $scheduleExecutions = $this->scheduleManager->getNextScheduleExecutions($temporarySchedule, '+6months', 3);
            return $this->view($scheduleExecutions, Response::HTTP_OK);
        } else {
            return $this->view([], Response::HTTP_OK);
        }
    }
}
