<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\SecurityEvents;
use Symfony\Component\Console\{Attribute\AsCommand,Command\Command,Input\InputInterface,Output\OutputInterface};

#[AsCommand(name: 'quati:security:verify', description: 'Valida a assinatura dos registros locais de segurança existentes.')]
final class VerifySecurityEventsCommand extends Command
{
    public function __construct(private SecurityEvents $events)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $out): int
    {
        $valid = $this->events->verify();
        $out->writeln($valid ? 'Assinaturas válidas nos arquivos existentes. A remoção de arquivos exige detecção por cópia externa.' : 'Falha de integridade nos registros de segurança. Preserve os arquivos e investigue.');
        return $valid ? Command::SUCCESS : Command::FAILURE;
    }
}
