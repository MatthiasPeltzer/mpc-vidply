<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Tests\Functional;

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Creates real image files and attaches them to media records as posters.
 */
trait AttachesPostersTrait
{
    private function createStorage(): ResourceStorage
    {
        GeneralUtility::mkdir_deep(Environment::getPublicPath() . '/fileadmin');
        $storageRepository = $this->get(StorageRepository::class);
        $storage = $storageRepository->findByUid(
            $storageRepository->createLocalStorage('Test', 'fileadmin/', 'relative', '', true)
        );
        self::assertInstanceOf(ResourceStorage::class, $storage);
        $storage->setEvaluatePermissions(false);

        return $storage;
    }

    private function attachPoster(
        ResourceStorage $storage,
        int $referenceUid,
        int $mediaUid,
        string $fileName,
        string $alternative
    ): void {
        $file = $storage->createFile($fileName, $storage->getRootLevelFolder());
        $file->setContents((string)base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            true
        ));

        $this->getConnectionPool()->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
            'uid' => $referenceUid,
            'pid' => 4,
            'tablenames' => 'tx_mpcvidply_media',
            'fieldname' => 'poster',
            'uid_local' => $file->getUid(),
            'uid_foreign' => $mediaUid,
            'sorting_foreign' => 1,
            'alternative' => $alternative !== '' ? $alternative : null,
        ]);
    }
}
