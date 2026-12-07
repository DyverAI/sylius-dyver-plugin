<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261110120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Dyver connection';
    }

    public function up(Schema $schema): void
    {
        $connection = $schema->createTable('dyver_connection');
        $connection->addColumn('id', 'integer', ['autoincrement' => true]);
        $connection->addColumn('connection_id', 'string', ['length' => 36]);
        $connection->addColumn('store_url', 'string', ['length' => 2048]);
        $connection->addColumn('sealed_secret', 'text');
        $connection->addColumn('customer_name', 'string', ['length' => 255]);
        $connection->addColumn('markets', 'json');
        $connection->addColumn('connected_at', 'datetime_immutable');
        $connection->addColumn('last_request_at', 'datetime_immutable', ['notnull' => false]);
        $connection->setPrimaryKey(['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('dyver_connection');
    }
}
