<?php

declare(strict_types=1);

use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

require dirname(__DIR__).'/vendor/autoload.php';

$twig = new Environment(new FilesystemLoader(dirname(__DIR__).'/frontend/templates'), ['strict_variables' => true]);
$twig->addFunction(new TwigFunction('csrf_token', static fn (string $name): string => 'test'));
$defaults = [
    'app' => ['flashes' => []], 'quati_version' => App\Release::VERSION,
    'email' => '', 'mfa' => false, 'googleMfa' => false,
    'data' => ['email' => 'conta@example.test'], 'step' => 'name',
];
foreach ([
    ['login', [], true],
    ['register', [], true],
    ['login', ['google' => false], false],
    ['register', ['google' => false], false],
    ['login', ['email' => 'conta@example.test'], false],
    ['login', ['mfa' => true, 'googleMfa' => true], false],
    ['register', ['step' => 'email'], false],
    ['register', ['step' => 'cpf'], false],
    ['register', ['step' => 'password'], false],
] as [$page, $context, $visible]) {
    $html = $twig->render("auth/$page.html.twig", $context + ['google' => true] + $defaults);
    $button = 'href="/google/iniciar"';
    $divider = 'class="auth-divider">ou</p>';
    if (substr_count($html, $button) !== (int) $visible || substr_count($html, $divider) !== (int) $visible) {
        throw new RuntimeException("Visibilidade incorreta do Google em $page.");
    }
    if ($visible && !(strpos($html, $button) < strpos($html, $divider)
        && strpos($html, $divider) < strpos($html, '<form ')
        && !str_contains($html, 'autofocus'))) {
        throw new RuntimeException("Ordem ou foco incorreto em $page.");
    }
}
echo "OK | Botão Google e divisor nas etapas iniciais de login e cadastro.\n";
