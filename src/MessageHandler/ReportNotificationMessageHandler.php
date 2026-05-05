<?php

namespace App\MessageHandler;

use App\Entity\User;
use App\Message\ReportNotificationMessage;
use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

#[AsMessageHandler]
final class ReportNotificationMessageHandler
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly UserRepository $userRepository,
        private readonly TranslatorInterface $translator,
        private readonly Environment $twig,
        private readonly LoggerInterface $logger
    ) {}

    public function __invoke(ReportNotificationMessage $message): void
    {
        try {
            $user = $this->userRepository->find($message->getUserId());

            if ($user === null) {
                $this->logger->warning(sprintf('User not found for notification: %d', $message->getUserId()));

                return;
            }

            if ($user->getEmail() === null) {
                $this->logger->info(sprintf('User %d has no email address', $user->getId()));

                return;
            }

            $this->sendReportReadyEmail($user, $message);

            $this->logger->info(sprintf('Report notification sent to user: %d', $user->getId()));
        } catch (\Exception $exception) {
            $this->logger->error(sprintf('Failed to send report notification: %s', $exception->getMessage()));
        }
    }

    private function sendReportReadyEmail(User $user, ReportNotificationMessage $message): void
    {
        $email = (new Email())
            ->to($user->getEmail())
            ->subject($this->translator->trans('report.email.subject', [], 'email'))
            ->html(
                $this->twig->render('email/report_ready.html.twig', [
                    'user' => $user,
                    'download_url' => $message->getDownloadUrl(),
                    'format' => $message->getFormat(),
                    'report_name' => $message->getReportName(),
                ])
            )
            ->text(
                $this->twig->render('email/report_ready.txt.twig', [
                    'user' => $user,
                    'download_url' => $message->getDownloadUrl(),
                    'format' => $message->getFormat(),
                    'report_name' => $message->getReportName(),
                ])
            );

        $this->mailer->send($email);
    }
}
