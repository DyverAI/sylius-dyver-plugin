<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261116120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Dyver store identity';
    }

    public function up(Schema $schema): void
    {
        $store = $schema->createTable('dyver_store');
        $store->addColumn('id', 'integer', ['autoincrement' => true]);
        $store->addColumn('instance_id', 'string', ['length' => 64]);
        $store->setPrimaryKey(['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('dyver_store');
    }
}
