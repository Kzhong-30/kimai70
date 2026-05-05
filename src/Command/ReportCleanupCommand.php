<?php

namespace App\Command;

use App\Service\ReportProgressService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'kimai:report:cleanup', description: 'Clean up expired report files')]
final class ReportCleanupCommand extends Command
{
    public function __construct(private readonly ReportProgressService $progressService)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->text('Cleaning up expired reports...');

        $deleted = $this->progressService->deleteExpiredReports();

        if ($deleted > 0) {
            $io->success(sprintf('Cleaned up %d expired report(s)', $deleted));
        } else {
            $io->info('No expired reports found');
        }

        return Command::SUCCESS;
    }
}
