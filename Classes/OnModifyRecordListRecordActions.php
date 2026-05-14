<?php

declare(strict_types=1);

namespace Plan2net\FrontendUserSimulation;

use Doctrine\DBAL\Exception;
use TYPO3\CMS\Backend\RecordList\Event\ModifyRecordListRecordActionsEvent;
use TYPO3\CMS\Backend\Template\Components\ActionGroup;
use TYPO3\CMS\Backend\Template\Components\Buttons\LinkButton;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final readonly class OnModifyRecordListRecordActions
{
    public function __construct(
        private VerificationHashService $verificationHashService,
        private ComponentFactory $componentFactory,
        private IconFactory $iconFactory,
    ) {
    }

    /**
     * @throws Exception
     */
    public function modifyRecordActions(ModifyRecordListRecordActionsEvent $event): void
    {
        $record = $event->getRecord();
        $recordData = $record->toArray();

        if (
            'fe_users' === $record->getMainType()
            && !$event->hasAction('simulateAction')
            && !filter_var($recordData['disable'] ?? false, FILTER_VALIDATE_BOOLEAN)
        ) {
            $event->setAction(
                action: $this->getActionLink($event),
                actionName: 'simulateAction',
                group: ActionGroup::primary,
                after: 'edit',
            );
        }
    }

    private function getActionLink(ModifyRecordListRecordActionsEvent $event): LinkButton
    {
        return $this->componentFactory->createLinkButton()
            ->setHref($this->getSimulationUrlFor($event->getRecord()->getUid()))
            ->setTitle('Simulate frontend user')
            ->setIcon($this->iconFactory->getIcon('actions-system-backend-user-switch', IconSize::SMALL))
            ->setAttributes([
                'target' => '_blank',
                'rel' => 'noopener noreferrer',
            ]);
    }

    private function getSimulationUrlFor(int $userId): string
    {
        $cookieName = BackendUserAuthentication::getCookieName();
        $sessionId = $_COOKIE[$cookieName] ?? null;
        if (!is_string($sessionId) || $sessionId === '') {
            throw new \RuntimeException('No backend cookie found', 1149818622);
        }

        $arguments['userid'] = (string) $userId;
        $arguments['timeout'] = (string) (time() + 3600);
        $arguments['verification'] = $this->verificationHashService->generateVerificationHash($sessionId, $arguments);

        $siteUrl = GeneralUtility::getIndpEnv('TYPO3_SITE_URL');
        if (!is_string($siteUrl)) {
            throw new \RuntimeException('Could not determine TYPO3 site URL', 1149818623);
        }

        return $siteUrl . '?' .
            GeneralUtility::implodeArrayForUrl('tx_frontendusersimulation', $arguments);
    }
}
