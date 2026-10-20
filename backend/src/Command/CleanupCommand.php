<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\{Attribute\AsCommand,Command\Command,Input\InputInterface,Output\OutputInterface};

#[AsCommand(name:'quati:cleanup', description:'Aplica os prazos técnicos propostos de retenção.')]
final class CleanupCommand extends Command
{
    public function __construct(private Connection $db, private \App\Service\SecurityEvents $events)
    {
        parent::__construct();
    }
    protected function execute(InputInterface $input, OutputInterface $out): int
    {
        $now = time();
        $this->db->executeStatement('DELETE FROM oidc_session_bindings WHERE expires_at < ?', [$now - 86400]);
        $this->db->executeStatement('DELETE FROM sso_handoffs WHERE expires_at < ?', [$now - 86400]);
        $this->db->executeStatement('DELETE FROM abuse_buckets WHERE expires_at < ?', [$now]);
        $this->db->executeStatement('DELETE FROM action_tokens WHERE expires_at < ?', [$now - 86400]);
        foreach (['auth_sessions','trusted_devices'] as $table) {
            $this->db->executeStatement("DELETE FROM $table WHERE expires_at < ?", [$now - 2592000]);
        }
        $this->db->executeStatement('DELETE FROM audit_events WHERE created_at < ?', [$now - 7776000]);
        $this->events->prune();
        $this->db->executeStatement('DELETE FROM mail_outbox WHERE (sent_at IS NOT NULL AND sent_at < ?) OR created_at < ?', [$now - 86400,$now - 604800]);
        $out->writeln('Retenção técnica aplicada.');
        return Command::SUCCESS;
    }
}
