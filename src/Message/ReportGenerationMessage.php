<?php

namespace App\Message;

use App\Entity\User;

final class ReportGenerationMessage
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    public const TYPE_EXPORT = 'export';
    public const TYPE_REPORT = 'report';

    private ?string $jobId = null;
    private string $type;
    private int $userId;
    private ?string $rendererId = null;
    private array $queryParams = [];
    private string $format = 'xlsx';
    private ?string $reportName = null;
    private array $options = [];

    public function __construct(string $type = self::TYPE_EXPORT)
    {
        $this->type = $type;
    }

    public function getJobId(): ?string
    {
        return $this->jobId;
    }

    public function setJobId(string $jobId): self
    {
        $this->jobId = $jobId;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function setUser(User $user): self
    {
        $this->userId = $user->getId();

        return $this;
    }

    public function setUserId(int $userId): self
    {
        $this->userId = $userId;

        return $this;
    }

    public function getRendererId(): ?string
    {
        return $this->rendererId;
    }

    public function setRendererId(?string $rendererId): self
    {
        $this->rendererId = $rendererId;

        return $this;
    }

    public function getQueryParams(): array
    {
        return $this->queryParams;
    }

    public function setQueryParams(array $queryParams): self
    {
        $this->queryParams = $queryParams;

        return $this;
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    public function setFormat(string $format): self
    {
        $this->format = $format;

        return $this;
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

    public function getOptions(): array
    {
        return $this->options;
    }

    public function setOptions(array $options): self
    {
        $this->options = $options;

        return $this;
    }
}
