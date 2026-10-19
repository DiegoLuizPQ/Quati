<?php

declare(strict_types=1);

namespace QuatiMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261019000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Transações internas entre o portal e a fonte de autenticação SimpleSAMLphp.';
    }
    public function up(Schema $schema): void
    {
        $t = $schema->createTable('sso_handoffs');
        $t->addColumn('id', 'string', ['length' => 32]);
        $t->setPrimaryKey(['id']);
        foreach (['request_verifier','browser_verifier'] as $n) {
            $t->addColumn($n, 'string', ['length' => 64]);
        }$t->addUniqueIndex(['request_verifier']);
        $t->addColumn('state_cipher', 'text');
        $t->addColumn('user_id', 'string', ['length' => 32,'notnull' => false]);
        $t->addColumn('user_version', 'integer', ['notnull' => false]);
        $t->addColumn('session_verifier', 'string', ['length' => 64,'notnull' => false]);
        $t->addColumn('ticket_verifier', 'string', ['length' => 64,'notnull' => false]);
        $t->addColumn('created_at', 'bigint');
        $t->addColumn('expires_at', 'bigint');
        $t->addColumn('approved_at', 'bigint', ['notnull' => false]);
        $t->addColumn('consumed_at', 'bigint', ['notnull' => false]);
    }
    public function down(Schema $schema): void
    {
        $schema->dropTable('sso_handoffs');
    }
}
