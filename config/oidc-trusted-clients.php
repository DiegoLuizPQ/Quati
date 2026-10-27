<?php

declare(strict_types=1);

// Administrative preauthorization. IDs, HTTPS callbacks and scopes must also match the OP registry.
return [
    'mutum-web' => [
        'redirect_uris' => ['https://mutum.goootech.net/oidc/callback'],
        'scopes' => array_merge(['openid', 'email', 'profile', 'goootech:cpf', 'goootech:avatar'], \App\Service\OidcContinuityPolicy::scopes()),
    ],
];
