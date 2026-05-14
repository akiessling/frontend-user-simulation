<?php

declare(strict_types=1);

namespace Plan2net\FrontendUserSimulation;

use TYPO3\CMS\Core\Database\Connection;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Authentication\AbstractAuthenticationService;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class FrontendSimulationAuthenticationService extends AbstractAuthenticationService
{
    private const STATUS_CODE_UNAUTHENTICATED = 100;
    private const STATUS_CODE_AUTHENTICATED = 200;
    /**
     * @var array<array-key, mixed>
     */
    private static ?array $user = [];
    private ServerRequestInterface $request;

    public function __construct(
        private readonly VerificationHashService $verificationHashService,
        private readonly ConnectionPool $connectionPool
    ) {
    }

    /**
     * @param array<string, mixed> $loginData
     * @param array<string, mixed> $authInfo
     */
    public function initAuth($mode, $loginData, $authInfo, $pObj): void
    {
        $request = $authInfo['request'] ?? null;
        if (!$request instanceof ServerRequestInterface) {
            throw new \RuntimeException('No request available for frontend user simulation authentication', 1149818627);
        }

        $this->request = $request;
        parent::initAuth($mode, $loginData, $authInfo, $pObj);
    }

    /**
     * @param array<string, mixed> $user
     * @throws Exception
     */
    public function authUser(array $user): int
    {
        $statusCode = self::STATUS_CODE_UNAUTHENTICATED;

        if (self::$user === null || self::$user === []) {
            $this->getUser();
        }
        $simulatedUserId = self::$user['uid'] ?? null;
        $userId = $user['uid'] ?? null;
        if (is_numeric($simulatedUserId) && is_numeric($userId) && (int)$simulatedUserId === (int)$userId) {
            $statusCode = self::STATUS_CODE_AUTHENTICATED;
        }

        return $statusCode;
    }

    /**
     * @return array<string, mixed>|false
     * @throws Exception
     */
    public function getUser(): array|false
    {
        $user = [];
        $arguments = $this->request->getQueryParams()['tx_frontendusersimulation'] ?? null;
        if (!is_array($arguments)) {
            return false;
        }

        $verificationHash = $arguments['verification'] ?? null;
        if (!is_string($verificationHash) || $verificationHash === '') {
            return false;
        }

        $cookieName = BackendUserAuthentication::getCookieName();
        $sessionId = $_COOKIE[$cookieName] ?? null;
        if (!is_string($sessionId) || $sessionId === '') {
            throw new \RuntimeException('No backend cookie found', 1149818621);
        }

        unset($arguments['verification']);
        $timeout = $arguments['timeout'] ?? null;
        $userId = $arguments['userid'] ?? null;
        if (!is_numeric($timeout) || !is_numeric($userId)) {
            return false;
        }

        $hashArguments = [
            'userid' => (string)$userId,
            'timeout' => (string)$timeout,
        ];
        if (
            $this->verificationHashService->generateVerificationHash($sessionId, $hashArguments) === $verificationHash
            && (int)$timeout > time()
        ) {
            self::$user = $user = $this->queryUserData((int)$userId);
        }

        return $user === null || $user === [] ? false : $user;
    }

    /**
     * @return array<string, mixed>|null
     * @throws Exception
     */
    public function queryUserData(int $userid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('fe_users');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class))
            ->add(GeneralUtility::makeInstance(HiddenRestriction::class));
        $user = $queryBuilder
            ->select('*')
            ->from('fe_users')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($userid, Connection::PARAM_INT))
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        return $user ?: null;
    }
}
