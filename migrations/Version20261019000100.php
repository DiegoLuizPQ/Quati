<?php

declare(strict_types=1);

namespace QuatiMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261019000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Identidade, tokens de uso único, sessões, MFA, auditoria e outbox cifrada.';
    }
    public function up(Schema $schema): void
    {
        $t = $schema->createTable('users');
        $t->addColumn('id', 'string', ['length' => 32]);
        $t->setPrimaryKey(['id']);
        foreach (['email_cipher','name_cipher','password_hash'] as $n) {
            $t->addColumn($n, 'text');
        }
        $t->addColumn('email_lookup', 'string', ['length' => 64]);
        $t->addUniqueIndex(['email_lookup']);
        $t->addColumn('status', 'string', ['length' => 16]);
        $t->addColumn('security_version', 'integer', ['default' => 1]);
        $t->addColumn('created_at', 'bigint');
        $t->addColumn('verified_at', 'bigint', ['notnull' => false]);
        $t->addColumn('totp_cipher', 'text', ['notnull' => false]);
        $t->addColumn('totp_last_step', 'bigint', ['default' => -1]);
        foreach (['action_tokens','auth_sessions','trusted_devices','recovery_codes'] as $name) {
            $t = $schema->createTable($name);
            $t->addColumn('id', 'string', ['length' => 32]);
            $t->setPrimaryKey(['id']);
            $t->addColumn('user_id', 'string', ['length' => 32]);
            $t->addColumn('verifier', 'string', ['length' => 64]);
            $t->addUniqueIndex(['verifier']);
            $t->addColumn('created_at', 'bigint');
            $t->addForeignKeyConstraint('users', ['user_id'], ['id'], ['onDelete' => 'CASCADE']);
            if ($name === 'action_tokens') {
                $t->addColumn('purpose', 'string', ['length' => 20]);
                $t->addColumn('payload', 'text', ['notnull' => false]);
                $t->addColumn('expires_at', 'bigint');
                $t->addColumn('consumed_at', 'bigint', ['notnull' => false]);
            } elseif ($name === 'recovery_codes') {
                $t->addColumn('consumed_at', 'bigint', ['notnull' => false]);
            } else {
                $t->addColumn('label', 'string', ['length' => 160]);
                $t->addColumn('last_seen', 'bigint');
                $t->addColumn('expires_at', 'bigint');
                $t->addColumn('revoked_at', 'bigint', ['notnull' => false]);
            }
            if ($name === 'auth_sessions') {
                $t->addColumn('trusted_id', 'string', ['length' => 32,'notnull' => false]);
            }
            $t->addIndex(['user_id']);
        }
        $t = $schema->createTable('audit_events');
        $t->addColumn('id', 'string', ['length' => 32]);
        $t->setPrimaryKey(['id']);
        $t->addColumn('user_id', 'string', ['length' => 32,'notnull' => false]);
        $t->addColumn('action', 'string', ['length' => 64]);
        $t->addColumn('result', 'string', ['length' => 16]);
        $t->addColumn('created_at', 'bigint');
        $t->addIndex(['user_id','created_at']);
        $t = $schema->createTable('mail_outbox');
        $t->addColumn('id', 'string', ['length' => 32]);
        $t->setPrimaryKey(['id']);
        $t->addColumn('payload_cipher', 'text', ['notnull' => false]);
        $t->addColumn('created_at', 'bigint');
        $t->addColumn('sent_at', 'bigint', ['notnull' => false]);
        $t->addColumn('attempts', 'integer', ['default' => 0]);
        $t->addColumn('lease_until', 'bigint', ['default' => 0]);
        $t = $schema->createTable('abuse_buckets');
        $t->addColumn('bucket', 'string', ['length' => 64]);
        $t->setPrimaryKey(['bucket']);
        $t->addColumn('hits', 'integer');
        $t->addColumn('expires_at', 'bigint');
        $t = $schema->createTable('privacy_requests');
        $t->addColumn('id', 'string', ['length' => 32]);
        $t->setPrimaryKey(['id']);
        $t->addColumn('user_id', 'string', ['length' => 32]);
        $t->addColumn('kind', 'string', ['length' => 24]);
        $t->addColumn('status', 'string', ['length' => 16]);
        $t->addColumn('created_at', 'bigint');
        $t->addIndex(['user_id']);
    }
    public function down(Schema $schema): void
    {
        foreach (['privacy_requests','abuse_buckets','mail_outbox','audit_events','recovery_codes','trusted_devices','auth_sessions','action_tokens','users'] as $n) {
            $schema->dropTable($n);
        }
    }
}
