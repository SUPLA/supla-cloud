<?php

namespace App\Model\UserConfigTranslator;

use App\Entity\ActionableSubject;
use App\Entity\HasUserConfig;
use App\Entity\Main\IODeviceChannel;
use App\Entity\Main\PushNotification;
use App\Enums\ActionableSubjectType;
use App\Enums\ChannelFunction;
use App\Enums\ChannelFunctionAction;
use App\Model\ChannelActionExecutor\ChannelActionExecutor;
use App\Model\CurrentUserAware;
use App\Repository\ActionableSubjectRepository;
use App\Serialization\RequestFiller\SubjectActionFiller;
use App\Utils\JsonArrayObject;
use Assert\Assertion;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use OpenApi\Spec as OAS;

#[OAS\Schema(
    component: 'ChannelConfigActionTrigger',
    description: 'Config for `ACTION_TRIGGER`',
    properties: [
        'actionTriggerCapabilities' => new OAS\Schema(type: 'array', readOnly: true, description: 'List of supported triggers. Set only by the device.', items: new OAS\Schema\Items(type: 'string')),
        'disablesLocalOperation' => new OAS\Schema(type: 'boolean', readOnly: true, description: 'Tells if enabling the AT disables local function.'),
        'relatedChannelId' => new OAS\Schema(type: 'integer', readOnly: true, description: 'Paired channel set by the device.'),
        'hideInChannelsList' => new OAS\Schema(type: 'integer', readOnly: true, description: "Whether to display the channel in the main channels list (it's false for ATs with paired channel)."),
        'actions' => new OAS\Schema(type: 'object', description: 'List of configured AT actions.')
    ]
)]
class ActionTriggerParamsTranslator extends UserConfigTranslator {
    use CurrentUserAware;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SubjectActionFiller $subjectActionFiller,
        private readonly ChannelActionExecutor $channelActionExecutor,
        private readonly ActionableSubjectRepository $subjectRepository
    ) {
    }

    public function getConfig(HasUserConfig $subject): array {
        if ($subject instanceof IODeviceChannel) {
            return [
                'actionTriggerCapabilities' => $subject->getProperties()['actionTriggerCapabilities'] ?? [],
                'disablesLocalOperation' => $subject->getProperties()['disablesLocalOperation'] ?? [],
                'relatedChannelId' => $subject->getParam1() ?: null,
                'hideInChannelsList' => !!$subject->getParam1() && !$subject->getConflictDetails(),
                'actions' => new JsonArrayObject($this->getActions($subject)),
            ];
        } else {
            return [];
        }
    }

    public function setConfig(HasUserConfig $subject, array $config) {
        if (array_key_exists('actions', $config)) {
            $actions = $config['actions'] ?: [];
            Assertion::isArray($actions);
            $supportedTriggers = $this->getConfig($subject)['actionTriggerCapabilities'];
            Assertion::allInArray(array_keys($actions), $supportedTriggers, '%s trigger is not supported by the hardware.'); // i18n
            $actions = array_map(function (array $action) use ($subject) {
                return $this->adjustAction($subject, $action);
            }, $actions);
            $this->clearOldNotifications($subject->getUserConfigValue('actions', []));
            $subject->setUserConfigValue('actions', $actions);
        }
    }

    public function supports(HasUserConfig $subject): bool {
        return in_array($subject->getFunction()->getId(), [
            ChannelFunction::ACTION_TRIGGER,
        ]);
    }

    public function clearConfigForDeletion(HasUserConfig $subject): void {
        $this->clearOldNotifications($subject->getUserConfigValue('actions', []));
    }

    public function removeActionsReferencingSubject(IODeviceChannel $actionTrigger, ActionableSubject $subject): void {
        $actions = $actionTrigger->getUserConfigValue('actions', []);
        $removedActions = array_filter($actions, function (array $action) use ($subject) {
            return ($action['subjectType'] ?? null) === $subject->getOwnSubjectType()
                && ($action['subjectId'] ?? null) === $subject->getId();
        });
        if (!$removedActions) {
            return;
        }
        $this->clearOldNotifications($removedActions);
        $actionTrigger->setUserConfigValue('actions', array_diff_key($actions, $removedActions));
    }

    private function adjustAction(HasUserConfig $subject, array $action): array {
        Assertion::keyExists($action, 'subjectType');
        $subjectType = ActionableSubjectType::fromString($action['subjectType']);
        Assertion::keyExists($action, 'action');
        $actionToExecute = $action['action'];
        Assertion::keyExists($actionToExecute, 'id');
        $actionDefinition = ['subjectType' => $subjectType->getValue()];
        if ($action['subjectType'] === ActionableSubjectType::OTHER) {
            Assertion::inArray(
                $actionToExecute['id'],
                [ChannelFunctionAction::AT_DISABLE_LOCAL_FUNCTION, ChannelFunctionAction::AT_FORWARD_OUTSIDE]
            );
            $actionDefinition['action'] = ['id' => $actionToExecute['id']];
        } else {
            [$triggerSubject, $channelFunctionAction, $actionParam] = $this->subjectActionFiller->getSubjectAndAction(
                $subject->getUser(),
                array_merge($action, ['actionId' => $actionToExecute['id'], 'actionParam' => $actionToExecute['param'] ?? []])
            );
            if ($triggerSubject instanceof PushNotification) {
                $triggerSubject->setChannel($subject);
                $this->entityManager->persist($triggerSubject);
                $this->entityManager->flush();
            }
            $actionDefinition['subjectId'] = $triggerSubject->getId();
            $actionDefinition['action'] = ['id' => $channelFunctionAction->getId(), 'param' => $actionParam];
        }
        return $actionDefinition;
    }

    private function clearOldNotifications(array $actionsConfig) {
        foreach ($actionsConfig as $action) {
            if ($action['subjectType'] === ActionableSubjectType::NOTIFICATION) {
                $notification = $this->entityManager->find(PushNotification::class, $action['subjectId'] ?? 0);
                if ($notification) {
                    $this->entityManager->remove($notification);
                }
            }
        }
    }

    private function getActions(HasUserConfig $channel): array {
        $triggers = $channel->getUserConfig()['actions'] ?? [];
        return array_filter(array_map(function (array $triggerDef) use ($channel) {
            if ($triggerDef['subjectId'] ?? false) {
                try {
                    $subject = $this->subjectRepository->findForUser($channel->getUser(), $triggerDef['subjectType'], $triggerDef['subjectId']);
                    $ap = $this->channelActionExecutor->transformActionParamsForApi(
                        $subject,
                        new ChannelFunctionAction($triggerDef['action']['id']),
                        $triggerDef['action']['param'] ?: []
                    );
                    $triggerDef['action']['param'] = $ap ?: null;
                } catch (NotFoundHttpException) {
                    return null;
                }
            }
            return $triggerDef;
        }, $triggers));
    }
}
