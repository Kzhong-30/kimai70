<?php

namespace App\Service;

use App\Entity\ReportProgress;
use App\Entity\User;
use App\Message\ReportGenerationMessage;
use App\Repository\ReportProgressRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Uid\Uuid;

class ReportProgressService
{
    public function __construct(
        private readonly ReportProgressRepository $progressRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly string $projectDirectory
    ) {}

    public function createProgress(ReportGenerationMessage $message, User $user): ReportProgress
    {
        $jobId = $this->generateJobId();

        $progress = new ReportProgress();
        $progress->setJobId($jobId);
        $progress->setUser($user);
        $progress->setType($message->getType());
        $progress->setFormat($message->getFormat());
        $progress->setReportName($message->getReportName());
        $progress->setMetaData([
            'renderer_id' => $message->getRendererId(),
            'query_params' => $message->getQueryParams(),
            'options' => $message->getOptions(),
        ]);

        $expiresAt = new \DateTime();
        $expiresAt->add(new \DateInterval('P1D'));
        $progress->setExpiresAt($expiresAt);

        $this->progressRepository->save($progress);

        $message->setJobId($jobId);

        return $progress;
    }

    public function getProgressByJobId(string $jobId): ?ReportProgress
    {
        return $this->progressRepository->findByJobId($jobId);
    }

    public function getProgressByUser(User $user, int $limit = 10): array
    {
        return $this->progressRepository->findByUser($user, $limit);
    }

    public function updateProgress(string $jobId, int $progress, ?string $message = null): void
    {
        $reportProgress = $this->progressRepository->findByJobId($jobId);

        if ($reportProgress === null) {
            $this->logger->warning(sprintf('Report progress not found for job: %s', $jobId));

            return;
        }

        $reportProgress->setProgress($progress);
        if ($message !== null) {
            $reportProgress->setMessage($message);
        }

        $this->progressRepository->save($reportProgress);
    }

    public function startProcessing(string $jobId): void
    {
        $progress = $this->progressRepository->findByJobId($jobId);

        if ($progress === null) {
            return;
        }

        $progress->setStatus(ReportProgress::STATUS_PROCESSING);
        $progress->setStartedAt(new \DateTime());
        $progress->setProgress(0);
        $progress->setMessage('Starting report generation...');

        $this->progressRepository->save($progress);
    }

    public function complete(string $jobId, string $filePath, string $fileName): void
    {
        $progress = $this->progressRepository->findByJobId($jobId);

        if ($progress === null) {
            return;
        }

        $progress->setStatus(ReportProgress::STATUS_COMPLETED);
        $progress->setCompletedAt(new \DateTime());
        $progress->setProgress(100);
        $progress->setFilePath($filePath);
        $progress->setFileName($fileName);
        $progress->setMessage('Report completed successfully');

        $this->progressRepository->save($progress);
    }

    public function fail(string $jobId, string $errorMessage): void
    {
        $progress = $this->progressRepository->findByJobId($jobId);

        if ($progress === null) {
            return;
        }

        $progress->setStatus(ReportProgress::STATUS_FAILED);
        $progress->setCompletedAt(new \DateTime());
        $progress->setErrorMessage($errorMessage);
        $progress->setMessage('Report generation failed');

        $this->progressRepository->save($progress);
    }

    public function getReportDirectory(): string
    {
        $dir = $this->projectDirectory . '/var/reports';

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir;
    }

    public function generateFileName(string $format, ?string $reportName = null): string
    {
        $name = $reportName ?? 'kimai-export';
        $date = date('Y-m-d-His');
        $extension = $this->getExtensionByFormat($format);

        return sprintf('%s-%s.%s', $name, $date, $extension);
    }

    public function getExtensionByFormat(string $format): string
    {
        $extensions = [
            'csv' => 'csv',
            'xlsx' => 'xlsx',
            'pdf' => 'pdf',
            'html' => 'html',
        ];

        return $extensions[$format] ?? 'xlsx';
    }

    public function deleteExpiredReports(): int
    {
        $expired = $this->progressRepository->findExpired();
        $deleted = 0;

        $filesystem = new Filesystem();

        foreach ($expired as $progress) {
            if ($progress->hasFile()) {
                $filesystem->remove($progress->getFilePath());
            }
            $this->progressRepository->delete($progress);
            $deleted++;
        }

        return $deleted;
    }

    private function generateJobId(): string
    {
        return Uuid::v4()->toRfc4122();
    }
}
