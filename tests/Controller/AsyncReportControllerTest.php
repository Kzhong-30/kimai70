<?php

namespace App\Tests\Controller;

use App\Entity\ReportProgress;
use App\Entity\User;
use App\Message\ReportGenerationMessage;
use Doctrine\ORM\EntityManager;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Messenger\Transport\TransportInterface;

#[Group('integration')]
class AsyncReportControllerTest extends AbstractControllerBaseTestCase
{
    public function testIsSecure(): void
    {
        $this->assertUrlIsSecured('/report/submit');
        $this->assertUrlIsSecured('/report/history');
        $this->assertUrlIsSecured('/report/history/page');
    }

    public function testIsSecureForRole(): void
    {
        $this->assertUrlIsSecuredForRole(User::ROLE_USER, '/report/submit');
        $this->assertUrlIsSecuredForRole(User::ROLE_USER, '/report/history');
        $this->assertUrlIsSecuredForRole(User::ROLE_USER, '/report/history/page');
    }

    public function testHistoryPage(): void
    {
        $client = $this->getClientForAuthenticatedUser(User::ROLE_USER);

        $this->request($client, '/report/history/page');
        self::assertTrue($client->getResponse()->isSuccessful());
    }

    public function testHistoryApi(): void
    {
        $client = $this->getClientForAuthenticatedUser(User::ROLE_USER);

        $this->request($client, '/report/history');
        self::assertTrue($client->getResponse()->isSuccessful());

        $response = json_decode($client->getResponse()->getContent(), true);
        self::assertIsArray($response);
    }

    public function testSubmitReport(): void
    {
        $client = $this->getClientForAuthenticatedUser(User::ROLE_USER);

        $this->request(
            $client,
            '/report/submit',
            'POST',
            [],
            [],
            [],
            json_encode([
                'renderer_id' => 'print',
                'query_params' => []
            ])
        );

        self::assertTrue($client->getResponse()->isSuccessful());

        $response = json_decode($client->getResponse()->getContent(), true);
        self::assertArrayHasKey('success', $response);
        self::assertTrue($response['success']);
        self::assertArrayHasKey('job_id', $response);
        self::assertNotEmpty($response['job_id']);
    }

    public function testSubmitReportMissingRenderer(): void
    {
        $client = $this->getClientForAuthenticatedUser(User::ROLE_USER);

        $this->request(
            $client,
            '/report/submit',
            'POST',
            [],
            [],
            [],
            json_encode([
                'query_params' => []
            ])
        );

        self::assertEquals(400, $client->getResponse()->getStatusCode());

        $response = json_decode($client->getResponse()->getContent(), true);
        self::assertArrayHasKey('error', $response);
    }

    public function testStatusNotFound(): void
    {
        $client = $this->getClientForAuthenticatedUser(User::ROLE_USER);

        $this->request($client, '/report/status/invalid-job-id');

        self::assertEquals(404, $client->getResponse()->getStatusCode());
    }

    public function testStatusAccessDeniedForOtherUser(): void
    {
        $client = $this->getClientForAuthenticatedUser(User::ROLE_USER);

        $em = $this->getEntityManager();
        $otherUser = $this->createUser();
        $otherUser->setRoles([User::ROLE_USER]);
        $otherUser->setEmail('other-test@example.com');
        $em->persist($otherUser);
        $em->flush();

        $progress = new ReportProgress();
        $progress->setJobId('test-job-id');
        $progress->setUser($otherUser);
        $progress->setStatus(ReportProgress::STATUS_COMPLETED);
        $progress->setFormat('xlsx');
        $progress->setType('export');
        $em->persist($progress);
        $em->flush();

        $this->request($client, '/report/status/test-job-id');

        self::assertEquals(403, $client->getResponse()->getStatusCode());
    }

    public function testReportProgressEntity(): void
    {
        $em = $this->getEntityManager();
        $user = $this->getUserByRole(User::ROLE_USER);

        $progress = new ReportProgress();
        $progress->setJobId('test-entity-job');
        $progress->setUser($user);
        $progress->setStatus(ReportProgress::STATUS_PENDING);
        $progress->setFormat('xlsx');
        $progress->setType('export');
        $progress->setProgress(0);

        $em->persist($progress);
        $em->flush();

        $savedProgress = $em->getRepository(ReportProgress::class)->findOneBy(['jobId' => 'test-entity-job']);

        self::assertNotNull($savedProgress);
        self::assertEquals('test-entity-job', $savedProgress->getJobId());
        self::assertEquals(ReportProgress::STATUS_PENDING, $savedProgress->getStatus());
        self::assertFalse($savedProgress->isCompleted());
        self::assertFalse($savedProgress->isFailed());
        self::assertTrue($savedProgress->isPending());

        $savedProgress->setStatus(ReportProgress::STATUS_PROCESSING);
        $savedProgress->setProgress(50);
        $em->flush();

        self::assertTrue($savedProgress->isProcessing());
        self::assertEquals(50, $savedProgress->getProgress());

        $savedProgress->setStatus(ReportProgress::STATUS_COMPLETED);
        $savedProgress->setProgress(100);
        $em->flush();

        self::assertTrue($savedProgress->isCompleted());
        self::assertEquals(100, $savedProgress->getProgress());
    }

    public function testCancelReport(): void
    {
        $client = $this->getClientForAuthenticatedUser(User::ROLE_USER);
        $em = $this->getEntityManager();
        $user = $this->getUserByRole(User::ROLE_USER);

        $progress = new ReportProgress();
        $progress->setJobId('cancel-test-job');
        $progress->setUser($user);
        $progress->setStatus(ReportProgress::STATUS_PENDING);
        $progress->setFormat('xlsx');
        $progress->setType('export');
        $em->persist($progress);
        $em->flush();

        $this->request(
            $client,
            '/report/cancel/cancel-test-job',
            'POST'
        );

        self::assertTrue($client->getResponse()->isSuccessful());

        $response = json_decode($client->getResponse()->getContent(), true);
        self::assertArrayHasKey('success', $response);
        self::assertTrue($response['success']);

        $em->clear();
        $savedProgress = $em->getRepository(ReportProgress::class)->findOneBy(['jobId' => 'cancel-test-job']);
        self::assertTrue($savedProgress->isFailed());
        self::assertEquals('Cancelled by user', $savedProgress->getErrorMessage());
    }

    public function testCancelCompletedReportNotAllowed(): void
    {
        $client = $this->getClientForAuthenticatedUser(User::ROLE_USER);
        $em = $this->getEntityManager();
        $user = $this->getUserByRole(User::ROLE_USER);

        $progress = new ReportProgress();
        $progress->setJobId('completed-cancel-test-job');
        $progress->setUser($user);
        $progress->setStatus(ReportProgress::STATUS_COMPLETED);
        $progress->setFormat('xlsx');
        $progress->setType('export');
        $em->persist($progress);
        $em->flush();

        $this->request(
            $client,
            '/report/cancel/completed-cancel-test-job',
            'POST'
        );

        self::assertEquals(400, $client->getResponse()->getStatusCode());
    }

    public function testReportGenerationMessage(): void
    {
        $message = new ReportGenerationMessage();

        self::assertEquals(ReportGenerationMessage::TYPE_EXPORT, $message->getType());

        $reportMessage = new ReportGenerationMessage(ReportGenerationMessage::TYPE_REPORT);
        self::assertEquals(ReportGenerationMessage::TYPE_REPORT, $reportMessage->getType());

        $message->setJobId('test-job-id-123');
        self::assertEquals('test-job-id-123', $message->getJobId());

        $message->setUserId(1);
        self::assertEquals(1, $message->getUserId());

        $message->setRendererId('test-renderer');
        self::assertEquals('test-renderer', $message->getRendererId());

        $message->setFormat('csv');
        self::assertEquals('csv', $message->getFormat());

        $message->setReportName('Test Report');
        self::assertEquals('Test Report', $message->getReportName());

        $message->setQueryParams(['test' => 'value']);
        self::assertEquals(['test' => 'value'], $message->getQueryParams());

        $message->setOptions(['option1' => true]);
        self::assertEquals(['option1' => true], $message->getOptions());
    }
}
