<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Crypto;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\{Attribute\AsCommand,Command\Command,Input\InputInterface,Output\OutputInterface};
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

#[AsCommand(name:'quati:mail:deliver', description:'Entrega até 50 notificações da outbox cifrada.')]
final class DeliverMailCommand extends Command
{
    public function __construct(private Connection $db, private Crypto $crypto, private MailerInterface $mailer, private string $from)
    {
        parent::__construct();
    }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $sent = 0;
        $failed = 0;
        $rows = $this->db->fetchAllAssociative('SELECT id FROM mail_outbox WHERE sent_at IS NULL AND attempts < 10 AND lease_until < ? ORDER BY created_at LIMIT 50', [time()]);
        foreach ($rows as $r) {
            $id = $r['id'];
            if ($this->db->executeStatement('UPDATE mail_outbox SET lease_until = ?, attempts = attempts + 1 WHERE id = ? AND sent_at IS NULL AND lease_until < ?', [time() + 120,$id,time()]) !== 1) {
                continue;
            }
            try {
                $cipher = $this->db->fetchOne('SELECT payload_cipher FROM mail_outbox WHERE id = ?', [$id]);
                $m = json_decode($this->crypto->decrypt($cipher, 'mail:'.$id), true, 8, JSON_THROW_ON_ERROR);
                $this->mailer->send((new Email())->from($this->from)->to($m['to'])->subject($m['subject'])->text($m['text']));
                $this->db->update('mail_outbox', ['sent_at' => time(),'payload_cipher' => null], ['id' => $id]);
                $sent++;
            } catch (\Throwable) {
                $failed++;/* Keep sanitized: no exception may expose SMTP DSN/recipient/token. */
            }
        }
        $output->writeln(sprintf('Enviados: %d. Falhas: %d.', $sent, $failed));
        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
