<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\{Attribute\AsCommand,Command\Command,Input\InputInterface,Output\OutputInterface};

#[AsCommand(name: 'quati:security:check', description: 'Verifica permissões e temporários no runtime PHP atual, sem alterar arquivos.')]
final class SecurityCheckCommand extends Command
{
    public function __construct(private string $projectDir, private string $environment)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $out): int
    {
        $out->writeln('Diagnóstico local: PHP '.PHP_SAPI.'. Confira também a configuração efetiva do pool PHP-FPM.');
        $problems = 0;
        foreach (['var/sessions/'.$this->environment, 'var/private/avatars', 'var/private/security'] as $relative) {
            $path = $this->projectDir.'/'.$relative;
            if (!is_dir($path)) {
                $out->writeln('PENDENTE '.$relative.': será criado no primeiro uso; conferir após o teste.');
                continue;
            }
            $mode = fileperms($path) & 0777;
            $ok = $mode === 0700 && is_writable($path) && !is_link($path);
            $out->writeln(($ok ? 'OK ' : 'REVISAR ').$relative.' ('.decoct($mode).')');
            $problems += (int)!$ok;
        }
        $temporary = ini_get('upload_tmp_dir') ?: sys_get_temp_dir();
        $real = realpath($temporary);
        $public = realpath($this->projectDir.'/public');
        $private = $real !== false && $public !== false && $real !== $public && !str_starts_with($real, $public.DIRECTORY_SEPARATOR) && (fileperms($real) & 0077) === 0 && is_writable($real);
        $out->writeln(($private ? 'OK ' : 'REVISAR ').'temporários de upload: '.($private ? 'diretório privado e gravável.' : 'configure um diretório privado fora de public no PHP-FPM.'));
        $problems += (int)!$private;
        $free = disk_free_space($this->projectDir);
        if ($free !== false) {
            $ok = $free >= 512 * 1024 * 1024;
            $out->writeln(($ok ? 'OK ' : 'REVISAR ').'espaço livre: '.(int)floor($free / 1048576).' MiB.');
            $problems += (int)!$ok;
        }
        $out->writeln('Este diagnóstico não comprova criptografia de disco, backups, TLS, alertas externos ou restauração.');
        return $problems ? Command::FAILURE : Command::SUCCESS;
    }
}
