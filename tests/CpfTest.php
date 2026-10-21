<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\Cpf;
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class CpfTest extends TestCase
{
    public function testValidFormattedAndUnformattedCpfAndInvalidInputs(): void
    {
        self::assertSame('12345678909', Cpf::normalize('123.456.789-09'));
        self::assertSame('12345678909', Cpf::normalize('12345678909'));
        self::assertSame('01234567890', Cpf::normalize('012.345.678-90'));
        foreach (['', '12345678900', '1234567890', '123456789099', 'abc12345678909', '123 456 789 09', '１２３４５６７８９０９', "12345678909\nextra", ...array_map(fn ($d) => str_repeat((string)$d, 11), range(0, 9))] as $invalid) {
            try {
                Cpf::normalize($invalid);
                self::fail('Invalid CPF accepted.');
            } catch (\InvalidArgumentException $e) {
                self::assertSame('Informe um CPF válido.', $e->getMessage());
            }
        }
    }
    public function testIncrementalMigrationPreservesLegacyAccountsAndEnforcesUniqueness(): void
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $schema = new Schema();
        (new \QuatiMigrations\Version20261019000100($db, new NullLogger()))->up($schema);
        foreach ($schema->toSql($db->getDatabasePlatform()) as $sql) {
            $db->executeStatement($sql);
        }
        foreach (['old-a', 'old-b'] as $id) {
            $db->insert('users', ['id' => $id, 'email_cipher' => 'existing-email', 'email_lookup' => $id, 'name_cipher' => 'existing-name', 'password_hash' => 'existing-hash', 'status' => 'active', 'created_at' => 1]);
        }
        $before = $db->createSchemaManager()->introspectSchema();
        $after = clone $before;
        (new \QuatiMigrations\Version20261021000100($db, new NullLogger()))->up($after);
        $diff = $db->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($db->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) {
            $db->executeStatement($sql);
        }
        self::assertSame(2, (int)$db->fetchOne('SELECT COUNT(*) FROM users WHERE cpf_cipher IS NULL AND cpf_lookup IS NULL AND password_hash = ?', ['existing-hash']));
        $db->update('users', ['cpf_cipher' => 'cipher-a', 'cpf_lookup' => str_repeat('a', 64)], ['id' => 'old-a']);
        $this->expectException(\Doctrine\DBAL\Exception\UniqueConstraintViolationException::class);
        $db->update('users', ['cpf_cipher' => 'cipher-b', 'cpf_lookup' => str_repeat('a', 64)], ['id' => 'old-b']);
    }
}
