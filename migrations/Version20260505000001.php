<?php

namespace DoctrineMigrations;

use App\Doctrine\AbstractMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20260505000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add report_progress table for async report generation';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('kimai2_report_progress');

        $table->addColumn('id', 'integer', ['autoincrement' => true, 'unsigned' => true]);
        $table->addColumn('job_id', 'string', ['length' => 64]);
        $table->addColumn('status', 'string', ['length' => 20]);
        $table->addColumn('progress', 'integer', ['default' => 0]);
        $table->addColumn('message', 'text', ['notnull' => false]);
        $table->addColumn('format', 'string', ['length' => 10, 'default' => 'xlsx']);
        $table->addColumn('type', 'string', ['length' => 20, 'default' => 'export']);
        $table->addColumn('report_name', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('file_path', 'string', ['length' => 500, 'notnull' => false]);
        $table->addColumn('file_name', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('error_message', 'text', ['notnull' => false]);
        $table->addColumn('meta_data', 'json', ['notnull' => false]);
        $table->addColumn('user_id', 'integer', ['unsigned' => true]);
        $table->addColumn('created_at', 'datetime', ['notnull' => true]);
        $table->addColumn('started_at', 'datetime', ['notnull' => false]);
        $table->addColumn('completed_at', 'datetime', ['notnull' => false]);
        $table->addColumn('expires_at', 'datetime', ['notnull' => false]);

        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['job_id'], 'UNIQ_REPORT_JOB_ID');
        $table->addIndex(['user_id'], 'IDX_REPORT_USER');
        $table->addIndex(['status'], 'IDX_REPORT_STATUS');
        $table->addIndex(['created_at'], 'IDX_REPORT_CREATED');

        $table->addForeignKeyConstraint(
            'kimai2_users',
            ['user_id'],
            ['id'],
            ['onDelete' => 'CASCADE'],
            'FK_REPORT_USER'
        );
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('kimai2_report_progress');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
