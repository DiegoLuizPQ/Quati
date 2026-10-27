<?php

declare(strict_types=1);

namespace QuatiMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261027000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Opt-in OIDC continuity: hashed families, rotations, access bindings and one-use activity challenges.';
    }
    public function up(Schema $schema): void
    {
        $t = $schema->createTable('oidc_continuity_families');
        $t->addColumn('id', 'string', ['length' => 64]);
        $t->setPrimaryKey(['id']);
        foreach (['user_id' => 32, 'session_verifier' => 64, 'client_id' => 80] as $n => $l) {
            $t->addColumn($n, 'string', ['length' => $l]);
        }
        $t->addColumn('user_version', 'integer');
        $t->addColumn('scopes', 'text');
        foreach (['created_at','expires_at','lock_version','challenge_at','human_at'] as $n) {
            $t->addColumn($n, 'bigint');
        }
        $t->addColumn('revoked_at', 'bigint', ['notnull' => false]);
        $t->addIndex(['session_verifier']);
        foreach (['refresh','access','activity'] as $kind) {
            $t = $schema->createTable('oidc_continuity_'.$kind);
            $t->addColumn('verifier', 'string', ['length' => 64]);
            $t->setPrimaryKey(['verifier']);
            $t->addColumn('family_id', 'string', ['length' => 64]);
            $t->addColumn('expires_at', 'bigint');
            $t->addForeignKeyConstraint('oidc_continuity_families', ['family_id'], ['id']);
            if ($kind !== 'access') {
                $t->addColumn('consumed_at', 'bigint', ['notnull' => false]);
            }
            if ($kind === 'activity') {
                $t->addColumn('access_verifier', 'string', ['length' => 64]);
            }
        }
    }
    public function down(Schema $schema): void
    {
        $this->abortIf(true, 'Security tombstones must not be dropped by downgrade. Disable the gate and revoke families first.');
    }
}
