<?php

declare(strict_types=1);

namespace QuatiMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261019000300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vincula artefatos nativos OIDC à sessão revogável do Quati, sem tokens brutos.';
    }
    public function up(Schema $schema): void
    {
        $t = $schema->createTable('oidc_session_bindings');
        $t->addColumn('verifier', 'string', ['length' => 64]);
        $t->setPrimaryKey(['verifier']);
        $t->addColumn('purpose', 'string', ['length' => 12]);
        $t->addColumn('user_id', 'string', ['length' => 32]);
        $t->addColumn('session_verifier', 'string', ['length' => 64]);
        $t->addColumn('user_version', 'integer');
        $t->addColumn('expires_at', 'bigint');
        $t->addColumn('consumed_at', 'bigint', ['notnull' => false]);
        $t->addIndex(['expires_at']);
    }
    public function down(Schema $schema): void
    {
        $schema->dropTable('oidc_session_bindings');
    }
}
