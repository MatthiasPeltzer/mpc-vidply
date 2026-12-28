<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Hooks;

use Mpc\MpcVidply\Dto\FileConversionResult;
use Mpc\MpcVidply\Service\SrtCaptionMigrationService;
use Mpc\MpcVidply\Utility\BackendLabel;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\ApplicationType;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

final class SrtCaptionConversionHook
{
    use CollectsSavedRecordsTrait;

    private const MEDIA_TABLE = 'tx_mpcvidply_media';

    public function __construct(
        private readonly SrtCaptionMigrationService $migrationService,
        private readonly FlashMessageService $flashMessageService,
    ) {}

    /**
     * Only records the DataHandler actually wrote are converted, so a denied
     * save cannot be used to rewrite caption files of a foreign record.
     */
    public function processDatamap_afterAllOperations(DataHandler $dataHandler): void
    {
        $mediaUids = array_keys($this->takeSavedRecords($dataHandler));
        if ($mediaUids === [] || !$this->isBackendRequest()) {
            return;
        }

        $batchResult = $this->migrationService->convertForMediaRecords($mediaUids);
        $this->enqueueFlashMessages($batchResult->results);
    }

    protected function getCollectedTable(): string
    {
        return self::MEDIA_TABLE;
    }

    private function isBackendRequest(): bool
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if (!$request instanceof ServerRequestInterface) {
            return false;
        }

        return ApplicationType::fromRequest($request)->isBackend();
    }

    /**
     * @param FileConversionResult[] $results
     */
    private function enqueueFlashMessages(array $results): void
    {
        if ($results === []) {
            return;
        }

        $queue = $this->flashMessageService->getMessageQueueByIdentifier(FlashMessageQueue::NOTIFICATION_QUEUE);

        foreach ($results as $result) {
            if ($result->status === FileConversionResult::STATUS_CONVERTED) {
                $queue->enqueue(new FlashMessage(
                    BackendLabel::translate(
                        'srtConversion.converted.message',
                        'Caption file "%1$s" was converted to WebVTT ("%2$s") and is ready for playback.',
                        $result->originalFileName,
                        $result->newFileName
                    ),
                    BackendLabel::translate('srtConversion.converted.title', 'Subtitle converted to WebVTT'),
                    ContextualFeedbackSeverity::INFO,
                    true
                ));
                continue;
            }

            if ($result->status === FileConversionResult::STATUS_FAILED) {
                $queue->enqueue(new FlashMessage(
                    BackendLabel::translate(
                        'srtConversion.failed.message',
                        'Could not convert subtitle file "%1$s": %2$s',
                        $result->originalFileName,
                        $result->message
                    ),
                    BackendLabel::translate('srtConversion.failed.title', 'Subtitle conversion failed'),
                    ContextualFeedbackSeverity::ERROR,
                    true
                ));
            }
        }
    }
}
