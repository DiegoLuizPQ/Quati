<?php

declare(strict_types=1);

// Synthetic previews only. No kernel, .env, database, SMTP or real tokens are loaded.
require dirname(__DIR__).'/vendor/autoload.php';
$root = dirname(__DIR__);
$origin = $argv[1] ?? 'https://quati.goootech.net';
$renderer = new App\Service\TransactionalEmail(new Twig\Environment(new Twig\Loader\FilesystemLoader($root.'/frontend/templates'), ['autoescape' => 'html', 'strict_variables' => true]), $origin);
$directory = $root.'/var/mail-previews';
if (!is_dir($directory)) {
    mkdir($directory, 0700, true);
}
$examples = [];
foreach (['verify' => 'confirmar','reset' => 'redefinir','activate' => 'concluir-cadastro','email' => 'confirmar-email'] as $type => $path) {
    $examples[$type] = $renderer->action($type, $origin.'/'.$path.'#token='.str_repeat('a', 64), time() + (in_array($type, ['reset','activate'], true) ? 1800 : 3600));
}
foreach (['password' => 'Sua senha do Quati foi alterada.', 'email-changed' => 'O e-mail da sua conta Quati foi alterado.', 'email-requested' => 'Foi solicitada uma alteração de e-mail na sua conta Quati.', 'mfa-enabled' => 'A verificação em duas etapas foi ativada no Quati.', 'mfa-disabled' => 'A verificação em duas etapas foi desativada no Quati.'] as $event => $message) {
    $examples[$event] = $renderer->security($message);
}
foreach ($examples as $name => $data) {
    file_put_contents($directory.'/'.$name.'.html', $data['html']);
    file_put_contents($directory.'/'.$name.'.txt', $data['text']);
    $email = $renderer->message(['to' => 'preview@example.test'] + $data, 'conta@goootech.net', md5('synthetic-preview-'.$name));
    file_put_contents($directory.'/'.$name.'.eml', $email->toString());
}
echo 'Prévias sintéticas em var/mail-previews; nenhuma mensagem enviada.'.PHP_EOL;
