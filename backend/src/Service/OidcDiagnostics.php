<?php

declare(strict_types=1);

namespace App\Service;

final class OidcDiagnostics
{
    public function __construct(private Crypto $crypto, private SecurityEvents $events)
    {
    }
    public function record(string $request, string $stage, string $outcome, ?\Throwable $error = null, array $flags = []): string
    {
        $reference = substr($this->crypto->index('oidc-diagnostic:'.$request), 0, 24);
        $details = ['reference' => $reference, 'stage' => $stage, 'outcome' => $outcome];
        if ($error !== null) {
            $details['error_class'] = str_contains(get_class($error), '@anonymous') ? get_parent_class($error) : get_class($error);
            $details['error_file'] = basename($error->getFile());
            $details['error_line'] = $error->getLine();
        }
        foreach (['bridge_cookie_present', 'op_php_cookie_present', 'op_cookie_present', 'state_present', 'headers_sent'] as $key) {
            if (isset($flags[$key]) && is_bool($flags[$key])) {
                $details[$key] = $flags[$key];
            }
        }
        // Never accept messages, stack traces, request payloads or arbitrary caller context.
        try {
            $this->events->record('oidc.bridge', $details);
        } catch (\Throwable) {
            error_log('quati.oidc.diagnostic_unavailable');
        }
        return $reference;
    }
}
