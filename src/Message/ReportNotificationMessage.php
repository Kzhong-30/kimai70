<?php

namespace App\Message;

final class ReportNotificationMessage
{
    private string $jobId;
    private int $userId;
    private string $downloadUrl;
    private string $format;
    private ?string $reportName = null;
    private array $metaData = [];

    public function __construct(string $jobId, int $userId, string $downloadUrl, string $format)
    {
        $this->jobId = $jobId;
        $this->userId = $userId;
        $this->downloadUrl = $downloadUrl;
        $this->format = $format;
    }

    public function getJobId(): string
    {
        return $this->jobId;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function getDownloadUrl(): string
    {
        return $this->downloadUrl;
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    public function getReportName(): ?string
    {
        return $this->reportName;
    }

    public function setReportName(?string $reportName): self
    {
        $this->reportName = $reportName;

        return $this;
    }

    public function getMetaData(): array
    {
        return $this->metaData;
    }

    public function setMetaData(array $metaData): self
    {
        $this->metaData = $metaData;

        return $this;
    }
}
