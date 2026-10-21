<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\Mime\{Address,Email};
use Twig\Environment;

/** Presentation only: token generation, expiry and consumption stay in AccountService. */
final class TransactionalEmail
{
    private const ACTIONS = [
        'verify' => ['Confirme seu e-mail no Quati', 'Confirme seu e-mail', 'Você iniciou a criação de uma conta Quati, o acesso aos produtos Goootech. Confirme este endereço para continuar.', 'Confirmar meu e-mail', 'confirmar'],
        'reset' => ['Redefina sua senha no Quati', 'Redefina sua senha', 'Recebemos uma solicitação para redefinir a senha da sua conta Quati. Use o botão abaixo para escolher uma nova senha.', 'Redefinir minha senha', 'redefinir'],
        'activate' => ['Conclua seu cadastro no Quati', 'Conclua seu cadastro', 'Seu cadastro ainda não foi confirmado. Pelo link abaixo, você poderá definir uma nova senha e confirmar seu e-mail. A conta só será concluída depois de salvar a senha.', 'Concluir meu cadastro', 'concluir-cadastro'],
        'email' => ['Confirme seu novo e-mail no Quati', 'Confirme seu novo e-mail', 'Foi solicitada a utilização deste endereço na sua conta Quati. Confirme o novo e-mail para concluir a alteração.', 'Confirmar novo e-mail', 'confirmar-email'],
    ];
    private string $origin;

    public function __construct(private Environment $twig, string $origin)
    {
        $parts = parse_url($origin);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || !in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw new \InvalidArgumentException('Origem de e-mail inválida.');
        }
        $this->origin = rtrim($origin, '/');
    }

    public function action(string $purpose, string $url, int $expiresAt): array
    {
        $definition = self::ACTIONS[$purpose] ?? throw new \InvalidArgumentException('Finalidade de e-mail inválida.');
        if (!preg_match('~^'.preg_quote($this->origin.'/'.$definition[4], '~').'#token=[a-f0-9]{64}$~D', $url)) {
            throw new \InvalidArgumentException('Link de e-mail inválido.');
        }
        return $this->render('action', [
            'subject' => $definition[0], 'heading' => $definition[1], 'message' => $definition[2],
            'action_label' => $definition[3], 'action_url' => $url,
            'validity' => in_array($purpose, ['reset', 'activate'], true) ? '30 minutos' : '1 hora',
            'expires' => (new \DateTimeImmutable('@'.$expiresAt))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('d/m/Y \à\s H:i:s'),
            'reason' => 'Você recebeu este e-mail porque houve uma solicitação usando este endereço no Quati.',
            'guidance' => 'Se você não fez esta solicitação, ignore este e-mail. Não compartilhe este link.',
        ]);
    }

    public function security(string $message): array
    {
        return $this->render('security', [
            'subject' => 'Aviso de segurança do Quati', 'heading' => 'Atualização de segurança', 'message' => $message,
            'reason' => 'Você recebeu este aviso porque houve uma alteração de segurança na sua conta Quati.',
            'guidance' => 'Se não reconhece esta ação, acesse sua conta pelo endereço oficial e revise sua segurança: '.$this->origin.'/conta',
        ]);
    }

    private function render(string $template, array $data): array
    {
        $data += ['origin' => $this->origin, 'logo_url' => $this->origin.'/assets/brand/email-goootech-v1.png', 'preheader' => $data['heading']];
        return [
            'subject' => $data['subject'],
            'text' => trim($this->twig->render('email/'.$template.'.txt.twig', $data)),
            'html' => $this->twig->render('email/'.$template.'.html.twig', $data),
        ];
    }

    private function legacy(array $payload): string
    {
        $url = null;
        if (preg_match('~'.preg_quote($this->origin, '~').'/(?:confirmar|redefinir|concluir-cadastro|confirmar-email)#token=[a-f0-9]{64}(?![a-f0-9])~', $payload['text'], $match)) {
            $url = $match[0];
        }
        return $this->twig->render('email/legacy.html.twig', [
            'origin' => $this->origin, 'logo_url' => $this->origin.'/assets/brand/email-goootech-v1.png',
            'preheader' => 'Uma mensagem da sua conta Quati', 'heading' => $payload['subject'], 'message' => $payload['text'],
            'action_url' => $url, 'action_label' => 'Continuar no Quati',
            'reason' => 'Mensagem transacional da sua conta Quati.',
            'guidance' => 'Se não reconhece uma alteração na sua conta, revise sua segurança no endereço oficial: '.$this->origin.'/conta',
        ]);
    }

    /** Read old encrypted payloads without rewriting them or guessing their expiration. */
    public function message(array $payload, string $from, string $id): Email
    {
        $html = $payload['html'] ?? $this->legacy($payload);
        $email = (new Email())->from(new Address(Address::create($from)->getAddress(), 'Goootech | Quati'))
            ->to($payload['to'])->subject($payload['subject'])->text($payload['text'])->html($html);
        $email->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');
        $email->getHeaders()->addTextHeader('X-Auto-Response-Suppress', 'All');
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new \InvalidArgumentException('Mensagem inválida.');
        }
        $email->getHeaders()->addIdHeader('Message-ID', $id.'@'.parse_url($this->origin, PHP_URL_HOST));
        return $email;
    }
}
