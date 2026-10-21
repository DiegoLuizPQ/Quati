<?php

declare(strict_types=1);

namespace QuatiMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261021000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'CPF cifrado e índice HMAC único; mantém contas existentes com CPF pendente.';
    }
    public function up(Schema $schema): void
    {
        $table = $schema->getTable('users');
        $table->addColumn('cpf_cipher', 'text', ['notnull' => false]);
        $table->addColumn('cpf_lookup', 'string', ['length' => 64, 'notnull' => false]);
        $table->addUniqueIndex(['cpf_lookup'], 'uniq_users_cpf_lookup');
    }
    public function down(Schema $schema): void
    {
        $table = $schema->getTable('users');
        $table->dropIndex('uniq_users_cpf_lookup');
        $table->dropColumn('cpf_cipher');
        $table->dropColumn('cpf_lookup');
    }
}
