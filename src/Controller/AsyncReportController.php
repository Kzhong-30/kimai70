<?php

namespace App\Controller;

use App\Entity\ReportProgress;
use App\Entity\User;
use App\Message\ReportGenerationMessage;
use App\Repository\ReportProgressRepository;
use App\Service\ReportProgressService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(path: '/report')]
#[IsGranted('ROLE_USER')]
final class AsyncReportController extends AbstractController
{
    public function __construct(
        private readonly ReportProgressService $progressService,
        private readonly ReportProgressRepository $progressRepository,
        private readonly MessageBusInterface $messageBus
    ) {}

    #[Route(path: '/submit', name: 'report_submit', methods: ['POST'])]
    public function submit(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!($user instanceof User)) {
            return $this->json(['error' => 'User not found'], Response::HTTP_UNAUTHORIZED);
        }

        $data = json_decode($request->getContent(), true) ?: [];

        $rendererId = $data['renderer_id'] ?? $data['renderer'] ?? null;
        if ($rendererId === null) {
            return $this->json(['error' => 'Missing renderer_id'], Response::HTTP_BAD_REQUEST);
        }

        $format = $this->getFormatFromRendererId($rendererId);

        $message = new ReportGenerationMessage(ReportGenerationMessage::TYPE_EXPORT);
        $message->setUser($user);
        $message->setRendererId($rendererId);
        $message->setFormat($format);
        $message->setQueryParams($data['query_params'] ?? $data);
        $message->setReportName($data['report_name'] ?? null);

        $progress = $this->progressService->createProgress($message, $user);

        $this->messageBus->dispatch($message);

        return $this->json([
            'success' => true,
            'job_id' => $progress->getJobId(),
            'status' => $progress->getStatus(),
            'message' => 'Report generation started',
        ]);
    }

    #[Route(path: '/status/{jobId}', name: 'report_status', methods: ['GET'])]
    public function status(string $jobId): JsonResponse
    {
        $progress = $this->progressRepository->findByJobId($jobId);

        if ($progress === null) {
            return $this->json(['error' => 'Job not found'], Response::HTTP_NOT_FOUND);
        }

        $user = $this->getUser();
        if ($user instanceof User && $progress->getUser()?->getId() !== $user->getId()) {
            if (!$this->isGranted('ROLE_SUPER_ADMIN')) {
                return $this->json(['error' => 'Access denied'], Response::HTTP_FORBIDDEN);
            }
        }

        $response = [
            'job_id' => $progress->getJobId(),
            'status' => $progress->getStatus(),
            'progress' => $progress->getProgress(),
            'message' => $progress->getMessage(),
            'format' => $progress->getFormat(),
            'created_at' => $progress->getCreatedAt()?->format(\DateTimeInterface::ATOM),
            'started_at' => $progress->getStartedAt()?->format(\DateTimeInterface::ATOM),
            'completed_at' => $progress->getCompletedAt()?->format(\DateTimeInterface::ATOM),
        ];

        if ($progress->isCompleted()) {
            $response['download_url'] = $this->generateUrl('report_download', ['jobId' => $progress->getJobId()]);
            $response['file_name'] = $progress->getFileName();
        }

        if ($progress->isFailed()) {
            $response['error_message'] = $progress->getErrorMessage();
        }

        return $this->json($response);
    }

    #[Route(path: '/download/{jobId}', name: 'report_download', methods: ['GET'])]
    public function download(string $jobId): Response
    {
        $progress = $this->progressRepository->findByJobId($jobId);

        if ($progress === null) {
            throw $this->createNotFoundException('Report not found');
        }

        $user = $this->getUser();
        if ($user instanceof User && $progress->getUser()?->getId() !== $user->getId()) {
            if (!$this->isGranted('ROLE_SUPER_ADMIN')) {
                throw $this->createAccessDeniedException();
            }
        }

        if (!$progress->isCompleted()) {
            return $this->json([
                'error' => 'Report not ready',
                'status' => $progress->getStatus(),
            ], Response::HTTP_ACCEPTED);
        }

        if ($progress->isExpired()) {
            throw $this->createNotFoundException('Report has expired');
        }

        $filePath = $progress->getFilePath();
        if ($filePath === null || !file_exists($filePath)) {
            throw $this->createNotFoundException('Report file not found');
        }

        $response = new BinaryFileResponse($filePath);
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $progress->getFileName() ?? 'report.' . $progress->getFormat()
        );

        return $response;
    }

    #[Route(path: '/history', name: 'report_history', methods: ['GET'])]
    public function history(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!($user instanceof User)) {
            return $this->json(['error' => 'User not found'], Response::HTTP_UNAUTHORIZED);
        }

        $limit = (int) $request->query->get('limit', 10);
        $limit = max(1, min(50, $limit));

        $reports = $this->progressRepository->findByUser($user, $limit);

        $result = [];
        foreach ($reports as $report) {
            $item = [
                'job_id' => $report->getJobId(),
                'status' => $report->getStatus(),
                'progress' => $report->getProgress(),
                'message' => $report->getMessage(),
                'format' => $report->getFormat(),
                'report_name' => $report->getReportName(),
                'created_at' => $report->getCreatedAt()?->format(\DateTimeInterface::ATOM),
                'completed_at' => $report->getCompletedAt()?->format(\DateTimeInterface::ATOM),
                'expires_at' => $report->getExpiresAt()?->format(\DateTimeInterface::ATOM),
                'is_expired' => $report->isExpired(),
            ];

            if ($report->isCompleted() && !$report->isExpired()) {
                $item['download_url'] = $this->generateUrl('report_download', ['jobId' => $report->getJobId()]);
                $item['file_name'] = $report->getFileName();
            }

            $result[] = $item;
        }

        return $this->json($result);
    }

    #[Route(path: '/cancel/{jobId}', name: 'report_cancel', methods: ['POST'])]
    public function cancel(string $jobId): JsonResponse
    {
        $progress = $this->progressRepository->findByJobId($jobId);

        if ($progress === null) {
            return $this->json(['error' => 'Job not found'], Response::HTTP_NOT_FOUND);
        }

        $user = $this->getUser();
        if ($user instanceof User && $progress->getUser()?->getId() !== $user->getId()) {
            if (!$this->isGranted('ROLE_SUPER_ADMIN')) {
                return $this->json(['error' => 'Access denied'], Response::HTTP_FORBIDDEN);
            }
        }

        if (!$progress->isPending() && !$progress->isProcessing()) {
            return $this->json(['error' => 'Cannot cancel a completed or failed job'], Response::HTTP_BAD_REQUEST);
        }

        $progress->setStatus(ReportProgress::STATUS_FAILED);
        $progress->setErrorMessage('Cancelled by user');
        $progress->setCompletedAt(new \DateTime());

        $this->progressRepository->save($progress);

        return $this->json([
            'success' => true,
            'message' => 'Job cancelled',
            'status' => $progress->getStatus(),
        ]);
    }

    #[Route(path: '/history/page', name: 'report_history_page', methods: ['GET'])]
    public function historyPage(Request $request): Response
    {
        $user = $this->getUser();
        if (!($user instanceof User)) {
            throw $this->createAccessDeniedException();
        }

        $limit = (int) $request->query->get('limit', 20);
        $limit = max(1, min(50, $limit));

        $reports = $this->progressRepository->findByUser($user, $limit);

        return $this->render('report/history.html.twig', [
            'reports' => $reports,
            'page_setup' => $this->getPageSetup(),
        ]);
    }

    private function getPageSetup(): object
    {
        return new class {
            public string $title = 'Report History';
            public ?string $help = null;
        };
    }

    private function getFormatFromRendererId(string $rendererId): string
    {
        $rendererId = strtolower($rendererId);

        if (str_contains($rendererId, 'csv')) {
            return 'csv';
        }

        if (str_contains($rendererId, 'pdf')) {
            return 'pdf';
        }

        if (str_contains($rendererId, 'html') || str_contains($rendererId, 'print')) {
            return 'html';
        }

        return 'xlsx';
    }
}
