<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Backend\Controller;

use Mpc\MpcVidply\Enums\MediaType;
use Mpc\MpcVidply\Service\MediaFromUrlService;
use Mpc\MpcVidply\Service\MediaUrlImportSessionService;
use Mpc\MpcVidply\Utility\BackendLabel;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Resource\DefaultUploadFolderResolver;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

#[AsController]
final readonly class MediaImportAjaxController
{
    public function __construct(
        private MediaFromUrlService $mediaFromUrlService,
        private MediaUrlImportSessionService $sessionService,
        private DefaultUploadFolderResolver $uploadFolderResolver,
        private ResourceFactory $resourceFactory,
    ) {}

    public function importAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->canModifyMediaRecords()) {
            return new JsonResponse(['success' => false, 'errorMessage' => BackendLabel::translate('mediaUrlImport.error.accessDenied', 'Access denied.')], 403);
        }

        $body = $this->getRequestBody($request);
        $url = trim((string)($body['url'] ?? ''));
        $pid = (int)($body['pid'] ?? 0);
        $recordIdentifier = trim((string)($body['recordIdentifier'] ?? ''));
        $tableName = trim((string)($body['tableName'] ?? 'tx_mpcvidply_media'));
        $preferredMediaType = MediaType::tryFrom(trim((string)($body['currentMediaType'] ?? '')));

        if ($url === '') {
            return new JsonResponse(['success' => false, 'errorMessage' => BackendLabel::translate('mediaUrlImport.error.missingUrl', 'Please paste a media URL.')]);
        }

        if ($tableName !== 'tx_mpcvidply_media') {
            return new JsonResponse(['success' => false, 'errorMessage' => BackendLabel::translate('mediaUrlImport.error.invalidTable', 'Invalid table.')]);
        }

        if ($pid <= 0 || !$this->canAccessStoragePage($pid)) {
            return new JsonResponse(['success' => false, 'errorMessage' => BackendLabel::translate('mediaUrlImport.error.invalidStorage', 'Invalid or inaccessible storage folder.')]);
        }

        $targetFolder = $this->uploadFolderResolver->resolve(
            $this->getBackendUser(),
            $pid,
            $tableName,
            'media_file'
        );
        if (!$targetFolder instanceof Folder) {
            return new JsonResponse(['success' => false, 'errorMessage' => BackendLabel::translate('mediaUrlImport.error.noUploadFolder', 'Could not resolve an upload folder for this record.')]);
        }

        $result = $this->mediaFromUrlService->import($url, $targetFolder, $preferredMediaType);
        if (!$result->success) {
            return new JsonResponse($result->toArray());
        }

        if ($recordIdentifier !== '') {
            $recordKey = $this->sessionService->buildRecordKey($tableName, $recordIdentifier);
            $this->sessionService->store($recordKey, [
                'mediaType' => $result->mediaType,
                'mediaFileUid' => $result->mediaFileUid,
                'title' => $result->title,
                'artist' => $result->artist,
                'description' => $result->description,
                'duration' => $result->duration,
                'posterFileUid' => $result->posterFileUid,
                'detectedLabel' => $result->detectedLabel,
            ]);
        }

        return new JsonResponse($result->toArray());
    }

    public function refreshAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->canModifyMediaRecords()) {
            return new JsonResponse(['success' => false, 'errorMessage' => BackendLabel::translate('mediaUrlImport.error.accessDenied', 'Access denied.')], 403);
        }

        $body = $this->getRequestBody($request);
        $fileUid = (int)($body['fileUid'] ?? 0);
        $currentMediaType = trim((string)($body['currentMediaType'] ?? ''));
        $recordIdentifier = trim((string)($body['recordIdentifier'] ?? ''));
        $tableName = trim((string)($body['tableName'] ?? 'tx_mpcvidply_media'));

        if ($tableName !== 'tx_mpcvidply_media') {
            return new JsonResponse(['success' => false, 'errorMessage' => BackendLabel::translate('mediaUrlImport.error.invalidTable', 'Invalid table.')]);
        }

        if ($fileUid <= 0) {
            return new JsonResponse(['success' => false, 'errorMessage' => BackendLabel::translate('mediaUrlImport.error.noLinkedFile', 'No linked media file to refresh.')]);
        }

        try {
            $file = $this->resourceFactory->getFileObject($fileUid);
        } catch (\Throwable) {
            return new JsonResponse(['success' => false, 'errorMessage' => BackendLabel::translate('mediaUrlImport.error.fileNotFound', 'Media file not found.')]);
        }

        // The refresh writes a poster next to the media file, so the editor
        // needs read access to the file and write access to its folder.
        $storage = $file->getStorage();
        $parentFolder = $storage->getFolder(
            $storage->getFolderIdentifierFromFileIdentifier($file->getIdentifier())
        );
        if (
            !$this->mediaFromUrlService->isOnlineMediaFile($file)
            || !$file->checkActionPermission('read')
            || !$parentFolder->checkActionPermission('write')
        ) {
            return new JsonResponse(['success' => false, 'errorMessage' => BackendLabel::translate('mediaUrlImport.error.fileNotFound', 'Media file not found.')]);
        }

        $mediaType = MediaType::tryFrom($currentMediaType);
        $result = $this->mediaFromUrlService->refreshMetadata($file, $mediaType);

        if (!$result->success) {
            return new JsonResponse($result->toArray());
        }

        if ($recordIdentifier !== '') {
            $recordKey = $this->sessionService->buildRecordKey($tableName, $recordIdentifier);
            $this->sessionService->store($recordKey, [
                'mediaType' => $mediaType->value ?? $result->mediaType,
                'mediaFileUid' => $result->mediaFileUid,
                'title' => $result->title,
                'artist' => $result->artist,
                'description' => $result->description,
                'duration' => $result->duration,
                'posterFileUid' => $result->posterFileUid,
                'detectedLabel' => $result->detectedLabel,
                'refreshOnly' => true,
                'typeMismatchWarning' => $result->typeMismatchWarning,
            ]);
        }

        return new JsonResponse($result->toArray());
    }

    private function canModifyMediaRecords(): bool
    {
        return $this->getBackendUser()->check('tables_modify', 'tx_mpcvidply_media');
    }

    private function canAccessStoragePage(int $pid): bool
    {
        return BackendUtility::readPageAccess($pid, $this->getBackendUser()->getPagePermsClause(Permission::CONTENT_EDIT)) !== false;
    }

    /**
     * @return array<string, mixed>
     */
    private function getRequestBody(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
