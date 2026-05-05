<?php

namespace App\MessageHandler;

use App\Entity\ExportableItem;
use App\Entity\ReportProgress;
use App\Entity\User;
use App\Export\Base\DispositionInlineInterface;
use App\Export\ServiceExport;
use App\Message\ReportGenerationMessage;
use App\Message\ReportNotificationMessage;
use App\Repository\ReportProgressRepository;
use App\Repository\UserRepository;
use App\Service\ExportQueryBuilder;
use App\Service\ReportProgressService;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler]
final class ReportGenerationMessageHandler
{
    public function __construct(
        private readonly ServiceExport $exportService,
        private readonly ReportProgressService $progressService,
        private readonly ReportProgressRepository $progressRepository,
        private readonly UserRepository $userRepository,
        private readonly ExportQueryBuilder $queryBuilder,
        private readonly MessageBusInterface $messageBus,
        private readonly LoggerInterface $logger
    ) {}

    public function __invoke(ReportGenerationMessage $message): void
    {
        $jobId = $message->getJobId();

        if ($jobId === null) {
            $this->logger->error('ReportGenerationMessage must have a jobId');

            return;
        }

        try {
            $this->progressService->startProcessing($jobId);

            $progress = $this->progressRepository->findByJobId($jobId);
            if ($progress === null) {
                throw new \RuntimeException(sprintf('Report progress not found for job: %s', $jobId));
            }

            if ($progress->getStatus() === ReportProgress::STATUS_FAILED) {
                $this->logger->info(sprintf('Job %s has been cancelled, skipping', $jobId));

                return;
            }

            $user = $this->userRepository->find($message->getUserId());
            if ($user === null) {
                throw new \RuntimeException(sprintf('User not found: %d', $message->getUserId()));
            }

            $this->logger->info(sprintf('Starting report generation for job: %s, user: %d', $jobId, $user->getId()));

            $response = $this->generateReport($message, $progress, $user);

            $this->saveReportToFile($response, $progress);

            $this->progressService->complete(
                $jobId,
                (string) $progress->getFilePath(),
                (string) $progress->getFileName()
            );

            $this->sendNotification($progress, $user);

            $this->logger->info(sprintf('Report generation completed for job: %s', $jobId));
        } catch (\Exception $exception) {
            $this->logger->error(sprintf('Report generation failed for job: %s: %s', $jobId ?? 'unknown', $exception->getMessage()));
            $this->progressService->fail($jobId ?? 'unknown', $exception->getMessage());

            throw $exception;
        }
    }

    private function generateReport(ReportGenerationMessage $message, ReportProgress $progress, User $user): Response
    {
        $jobId = $message->getJobId() ?? '';

        $this->progressService->updateProgress($jobId, 5, 'Preparing export query...');

        $query = $this->queryBuilder->buildFromArray($message->getQueryParams(), $user);

        $rendererId = $message->getRendererId();
        if ($rendererId === null) {
            throw new \RuntimeException('Missing export renderer');
        }

        $renderer = $this->exportService->getRendererById($rendererId);

        if ($renderer === null) {
            throw new \RuntimeException('Unknown export renderer: ' . $rendererId);
        }

        $this->progressService->updateProgress($jobId, 10, 'Fetching export items...');

        $entries = $this->getExportItems($query);
        $totalCount = count($entries);

        $this->progressService->updateProgress($jobId, 15, sprintf('Found %d items to export', $totalCount));

        if ($totalCount === 0) {
            $this->progressService->updateProgress($jobId, 20, 'No items found, generating empty report...');
        } else {
            $this->progressService->updateProgress($jobId, 25, sprintf('Processing %d items...', $totalCount));
        }

        if ($renderer instanceof DispositionInlineInterface && !$query->isMarkAsExported()) {
            $renderer->setDispositionInline(true);
        }

        $rendererProgress = 30;
        $this->progressService->updateProgress($jobId, $rendererProgress, 'Generating report content...');

        try {
            $response = $renderer->render($entries, $query);

            $rendererProgress = 80;
            $this->progressService->updateProgress($jobId, $rendererProgress, 'Report generated, saving to file...');
        } catch (\Exception $e) {
            $this->logger->error(sprintf('Renderer error for job %s: %s', $jobId, $e->getMessage()));

            throw new \RuntimeException('Failed to generate report: ' . $e->getMessage(), 0, $e);
        }

        if ($query->isMarkAsExported() && $totalCount > 0) {
            $this->progressService->updateProgress($jobId, 85, 'Marking items as exported...');

            try {
                $this->exportService->setExported($entries);
            } catch (\Exception $e) {
                $this->logger->warning(sprintf('Failed to mark items as exported for job %s: %s', $jobId, $e->getMessage()));
            }
        }

        $this->progressService->updateProgress($jobId, 90, 'Saving report to file...');

        return $response;
    }

    /**
     * @return ExportableItem[]
     */
    private function getExportItems(ExportQuery $query): array
    {
        return $this->exportService->getExportItems($query);
    }

    private function saveReportToFile(Response $response, ReportProgress $progress): void
    {
        $reportDir = $this->progressService->getReportDirectory();
        $fileName = $this->progressService->generateFileName(
            $progress->getFormat(),
            $progress->getReportName()
        );
        $filePath = $reportDir . '/' . $fileName;

        if ($response instanceof BinaryFileResponse) {
            $sourceFile = $response->getFile();
            if (is_string($sourceFile)) {
                copy($sourceFile, $filePath);
            } else {
                copy($sourceFile->getPathname(), $filePath);
            }
        } else {
            file_put_contents($filePath, $response->getContent());
        }

        $progress->setFilePath($filePath);
        $progress->setFileName($fileName);
    }

    private function sendNotification(ReportProgress $progress, User $user): void
    {
        if ($user->getEmail() === null) {
            $this->logger->info(sprintf('User %d has no email, skipping notification', $user->getId()));

            return;
        }

        $jobId = $progress->getJobId();
        if ($jobId === null) {
            return;
        }

        $downloadUrl = sprintf(
            '/report/download/%s',
            $jobId
        );

        $notification = new ReportNotificationMessage(
            $jobId,
            $user->getId(),
            $downloadUrl,
            $progress->getFormat()
        );

        $notification->setReportName($progress->getReportName());

        $this->messageBus->dispatch($notification);
    }
}
