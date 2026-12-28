<?php

declare(strict_types=1);

namespace App\Tests;

use App\Command\DeliverMailCommand;
use App\Service\{AccountService,Crypto,SecurityEvents,TransactionalEmail};
use Doctrine\DBAL\{Connection,DriverManager,Schema\Schema};
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\{Mailer,MailerInterface};
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Twig\{Environment,Loader\FilesystemLoader};

final class TransactionalEmailTest extends TestCase
{
    private Connection $db;
    private Crypto $crypto;
    private TransactionalEmail $emails;
    private AccountService $accounts;
    private string $journal;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $schema = new Schema();
        (new \QuatiMigrations\Version20261019000100($this->db, new NullLogger()))->up($schema);
        (new \QuatiMigrations\Version20261019000200($this->db, new NullLogger()))->up($schema);
        (new \QuatiMigrations\Version20261019000300($this->db, new NullLogger()))->up($schema);
        (new \QuatiMigrations\Version20261021000100($this->db, new NullLogger()))->up($schema);
        (new \QuatiMigrations\Version20261228000100($this->db, new NullLogger()))->up($schema);
        foreach ($schema->toSql($this->db->getDatabasePlatform()) as $sql) {
            $this->db->executeStatement($sql);
        }
        $this->crypto = new Crypto(['v1' => base64_encode(random_bytes(32))], 'v1', ['v1' => base64_encode(random_bytes(32))], 'v1', base64_encode(random_bytes(32)));
        $this->emails = new TransactionalEmail(new Environment(new FilesystemLoader(dirname(__DIR__).'/frontend/templates'), ['autoescape' => 'html', 'strict_variables' => true]), 'https://auth.quati.test');
        $this->journal = dirname(__DIR__).'/var/mail-test-'.bin2hex(random_bytes(8));
        $this->accounts = new AccountService($this->db, $this->crypto, 'https://auth.quati.test', false, new SecurityEvents($this->db, $this->crypto, new NullLogger(), $this->journal), $this->emails);
    }

    protected function tearDown(): void
    {
        $this->db->close();
        (new \Symfony\Component\Filesystem\Filesystem())->remove($this->journal);
    }

    public function testAllActionPurposesHaveMatchingSafeHtmlTextBrandAndExactExpiry(): void
    {
        $paths = ['verify' => 'confirmar', 'reset' => 'redefinir', 'activate' => 'concluir-cadastro', 'email' => 'confirmar-email'];
        $subjects = ['verify' => 'Confirme seu e-mail no Quati', 'reset' => 'Redefina sua senha no Quati', 'activate' => 'Conclua seu cadastro no Quati', 'email' => 'Confirme seu novo e-mail no Quati'];
        foreach ($paths as $purpose => $path) {
            $url = 'https://auth.quati.test/'.$path.'#token='.str_repeat('a', 64);
            $mail = $this->emails->action($purpose, $url, 1800000000);
            self::assertSame($subjects[$purpose], $mail['subject']);
            self::assertStringContainsString($url, $mail['html']);
            self::assertStringContainsString($url, $mail['text']);
            self::assertStringContainsString('05:00:00', $mail['text']);
            self::assertStringContainsString('uso único', $mail['html']);
            self::assertStringContainsString('Quati — um produto Goootech', $mail['html']);
            self::assertStringContainsString('https://auth.quati.test/assets/brand/email-goootech-v1.png', $mail['html']);
            self::assertStringContainsString('alt="Goootech — Quati"', $mail['html']);
            self::assertStringNotContainsString('<script', $mail['html']);
            self::assertStringNotContainsString('data:image', $mail['html']);
            self::assertStringNotContainsString('<svg', $mail['html']);
            $dom = new \DOMDocument();
            self::assertTrue(@$dom->loadHTML($mail['html']));
            $xp = new \DOMXPath($dom);
            self::assertSame(2, $xp->query('//a[@href="'.$url.'"]')->length);
            self::assertSame(1, $xp->query('//img')->length);
            self::assertSame(0, $xp->query('//img[contains(@src,"token")]')->length);
        }
    }

    public function testExternalOrAlteredActionUrlIsRejected(): void
    {
        foreach (['https://evil.test/redefinir#token='.str_repeat('a', 64), 'https://auth.quati.test/confirmar#token='.str_repeat('a', 64), 'javascript:alert(1)'] as $url) {
            try {
                $this->emails->action('reset', $url, time() + 1800);
                self::fail('URL indevida aceita');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testSecurityAndLegacyContentAreEscapedWithoutInventingExpiry(): void
    {
        $unsafe = '<img src="https://evil.test/track" onerror="alert(1)"> & aviso';
        $mail = $this->emails->security($unsafe);
        self::assertSame('Aviso de segurança do Quati', $mail['subject']);
        self::assertStringContainsString('&lt;img', $mail['html']);
        self::assertStringNotContainsString('<img src="https://evil.test', $mail['html']);
        self::assertStringContainsString($unsafe, $mail['text']);
        self::assertStringNotContainsString('Válido até', $mail['html']);
        self::assertStringNotContainsString('ignore este', $mail['text']);
        $legacy = $this->emails->message(['to' => 'user@example.test', 'subject' => '<antigo>', 'text' => $unsafe], 'conta@goootech.net', str_repeat('b', 32));
        self::assertSame($unsafe, $legacy->getTextBody());
        self::assertStringContainsString('&lt;antigo&gt;', $legacy->getHtmlBody());
        self::assertStringNotContainsString('Válido até', $legacy->getHtmlBody());
        self::assertStringContainsString('&lt;img', $legacy->getHtmlBody());
        $url = 'https://auth.quati.test/redefinir#token='.str_repeat('a', 64);
        $old = $this->emails->message(['to' => 'user@example.test', 'subject' => 'Antigo', 'text' => 'Abra: '.$url], 'conta@goootech.net', str_repeat('b', 32));
        self::assertStringContainsString('href="'.$url.'"', $old->getHtmlBody());
    }

    public function testOutboxRemainsEncryptedAndExpiryMatchesStoredToken(): void
    {
        $this->accounts->register('person@example.test', 'senha longa para testar 2026', 'Pessoa', \App\Tests\CpfFixture::forEmail('person@example.test'));
        foreach (['verify', 'reset', 'activate', 'email'] as $purpose) {
            if ($purpose === 'reset') {
                $this->db->update('users', ['verified_at' => time()], []);
                $this->accounts->requestToken('person@example.test', 'reset');
            } elseif ($purpose === 'activate') {
                $this->db->update('users', ['verified_at' => null], []);
                $this->accounts->requestToken('person@example.test', 'reset');
            } elseif ($purpose === 'email') {
                $id = $this->db->fetchOne('SELECT id FROM users');
                $this->accounts->requestEmailChange($id, 'new@example.test');
            }
            $token = $this->db->fetchAssociative('SELECT * FROM action_tokens WHERE purpose = ?', [$purpose]);
            self::assertSame(in_array($purpose, ['reset', 'activate'], true) ? 1800 : 3600, (int)$token['expires_at'] - (int)$token['created_at']);
            $match = false;
            foreach ($this->db->fetchAllAssociative('SELECT * FROM mail_outbox') as $row) {
                self::assertStringNotContainsString('example.test', $row['payload_cipher']);
                self::assertStringNotContainsString('<html', $row['payload_cipher']);
                $payload = json_decode($this->crypto->decrypt($row['payload_cipher'], 'mail:'.$row['id']), true, 8, JSON_THROW_ON_ERROR);
                if (preg_match('/#token=([a-f0-9]{64})/', $payload['text'], $m) && hash('sha256', $m[1]) === $token['verifier']) {
                    $match = true;
                    $date = (new \DateTimeImmutable('@'.$token['expires_at']))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('d/m/Y \à\s H:i:s');
                    self::assertStringContainsString($date, $payload['text']);
                    self::assertStringContainsString($date, $payload['html']);
                }
            }
            self::assertTrue($match, $purpose);
        }
    }

    public function testDeliveryUsesMultipartNamedSenderStableIdAndDoesNotSendTwice(): void
    {
        $mail = $this->emails->security('A verificação em duas etapas foi ativada no Quati.');
        $this->accounts->queueMail('user@example.test', $mail['subject'], $mail['text'], $mail['html']);
        $this->accounts->queueMail('old@example.test', 'Mensagem antiga', 'Texto antigo');
        $transport = new class extends AbstractTransport {
            public array $messages = [];
            protected function doSend(SentMessage $message): void { $this->messages[] = $message->getOriginalMessage(); }
            public function __toString(): string { return 'memory://'; }
        };
        $command = new CommandTester(new DeliverMailCommand($this->db, $this->crypto, new Mailer($transport), 'conta@goootech.net', $this->emails));
        self::assertSame(0, $command->execute([]));
        self::assertCount(2, $transport->messages);
        foreach ($transport->messages as $email) {
            self::assertSame('conta@goootech.net', $email->getFrom()[0]->getAddress());
            self::assertSame('Goootech | Quati', $email->getFrom()[0]->getName());
            self::assertNotEmpty($email->getTextBody());
            self::assertNotEmpty($email->getHtmlBody());
            self::assertStringContainsString('multipart/alternative', $email->toString());
            self::assertSame('auto-generated', $email->getHeaders()->get('Auto-Submitted')->getBodyAsString());
            self::assertFalse($email->getHeaders()->has('List-Unsubscribe'));
        }
        self::assertSame(0, $command->execute([]));
        self::assertCount(2, $transport->messages);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT COUNT(*) FROM mail_outbox WHERE payload_cipher IS NOT NULL'));
    }

    public function testFailureKeepsCiphertextAndLeaseWithoutLeakingSecretsThenRetries(): void
    {
        $secret = 'token-and-smtp-password-never-log';
        $this->accounts->queueMail('private@example.test', 'Teste', $secret);
        $row = $this->db->fetchAssociative('SELECT * FROM mail_outbox');
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willThrowException(new \RuntimeException($secret));
        $command = new CommandTester(new DeliverMailCommand($this->db, $this->crypto, $mailer, 'conta@goootech.net', $this->emails));
        self::assertSame(1, $command->execute([]));
        self::assertStringNotContainsString($secret, $command->getDisplay());
        self::assertStringNotContainsString('private@example.test', $command->getDisplay());
        $failed = $this->db->fetchAssociative('SELECT * FROM mail_outbox');
        self::assertSame($row['payload_cipher'], $failed['payload_cipher']);
        self::assertSame(1, (int)$failed['attempts']);
        self::assertNull($failed['sent_at']);
        self::assertSame(0, $command->execute([])); // Active lease does not send again.
        $this->db->update('mail_outbox', ['lease_until' => 0], ['id' => $row['id']]);
        $ok = $this->createMock(MailerInterface::class);
        $ok->expects(self::once())->method('send')->with(self::callback(fn (Email $mail) => trim($mail->getHeaders()->get('Message-ID')->getBodyAsString(), '<>') === $row['id'].'@auth.quati.test'));
        self::assertSame(0, (new CommandTester(new DeliverMailCommand($this->db, $this->crypto, $ok, 'conta@goootech.net', $this->emails)))->execute([]));
    }
    public function testExhaustedOrCorruptQueueItemsNeverExposeTheirPayload(): void
    {
        $this->accounts->queueMail('private@example.test', 'Teste', 'private-token');
        $row = $this->db->fetchAssociative('SELECT * FROM mail_outbox');
        $this->db->update('mail_outbox', ['attempts' => 10], ['id' => $row['id']]);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $command = new CommandTester(new DeliverMailCommand($this->db, $this->crypto, $mailer, 'conta@goootech.net', $this->emails));
        self::assertSame(0, $command->execute([]));
        self::assertSame($row['payload_cipher'], $this->db->fetchOne('SELECT payload_cipher FROM mail_outbox'));
        $this->db->update('mail_outbox', ['attempts' => 0, 'payload_cipher' => 'corrupt-private-data'], ['id' => $row['id']]);
        self::assertSame(1, $command->execute([]));
        self::assertStringNotContainsString('corrupt-private-data', $command->getDisplay());
        self::assertSame(1, (int)$this->db->fetchOne('SELECT attempts FROM mail_outbox'));
    }

}
