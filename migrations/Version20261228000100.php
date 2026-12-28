<?php

declare(strict_types=1);

namespace QuatiMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vínculo opcional com um único identificador Google por conta Quati.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $users = $schema->getTable('users');
        $users->addColumn('google_lookup', 'string', ['length' => 64, 'notnull' => false]);
        $users->addUniqueIndex(['google_lookup'], 'uniq_users_google_lookup');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Preserve os vínculos ao voltar o código.');
    }
}
