<?php

declare(strict_types=1);

// Administrative preauthorization. IDs, HTTPS callbacks and scopes must also match the OP registry.
return [
    'goootech-web' => [
        'redirect_uris' => ['https://goootech.net/oidc/callback.php'],
        'scopes' => array_merge(['openid', 'email', 'profile', 'goootech:avatar'], \App\Service\OidcContinuityPolicy::scopes()),
    ],
    'casaplanejada-web' => [
        'redirect_uris' => ['https://casaplanejada.goootech.net/oidc/callback.php'],
        'scopes' => array_merge(['openid', 'email', 'profile', 'goootech:avatar'], \App\Service\OidcContinuityPolicy::scopes()),
    ],
    'mutum-web' => [
        'redirect_uris' => ['https://mutum.goootech.net/oidc/callback'],
        'scopes' => array_merge(['openid', 'email', 'profile', 'goootech:cpf', 'goootech:avatar'], \App\Service\OidcContinuityPolicy::scopes()),
    ],
];
