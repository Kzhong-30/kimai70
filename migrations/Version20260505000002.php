<?php

namespace DoctrineMigrations;

use App\Doctrine\AbstractMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20260505000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add composite index on (user_id, status) for report_progress table';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('kimai2_report_progress');

        if (!$table->hasIndex('IDX_REPORT_USER_STATUS')) {
            $table->addIndex(['user_id', 'status'], 'IDX_REPORT_USER_STATUS');
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('kimai2_report_progress');

        if ($table->hasIndex('IDX_REPORT_USER_STATUS')) {
            $table->dropIndex('IDX_REPORT_USER_STATUS');
        }
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
