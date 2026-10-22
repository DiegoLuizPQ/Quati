<?php

declare(strict_types=1);

namespace SimpleSAML\Module\quati\Controller;

use App\Service\{AvatarService,OidcPersonalData};
use Laminas\Diactoros\ServerRequestFactory;
use SimpleSAML\Module\quati\AccessTokenVerifier;
use Symfony\Component\HttpFoundation\Response;

final class PersonalData
{
    public static function response(string $resource, array $ctx): Response
    {
        // Backend-only protocol: no selectors, query tokens, portal cookies or browser CORS.
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || ($_SERVER['QUERY_STRING'] ?? '') !== '' || !empty($_GET) || !empty($_POST) || isset($_SERVER['HTTP_ORIGIN']) || isset($_SERVER['HTTP_SEC_FETCH_MODE'])) {
            return OidcPersonalData::error('invalid_request', 400);
        }
        try {
            $verified = AccessTokenVerifier::verify(ServerRequestFactory::fromGlobals(), $ctx);
        } catch (\Throwable) {
            return OidcPersonalData::error('invalid_token', 401);
        }
        $scope = $resource === 'profile' ? 'goootech:cpf' : 'goootech:avatar';
        $client = $verified->getAttribute('quati_client');
        $scopes = $verified->getAttribute('oauth_scopes');
        if (!$ctx['trusted']->personalData($client->getIdentifier(), $client->isConfidential(), $client->getRedirectUris(), $scopes, $scope)) {
            return OidcPersonalData::error('insufficient_scope', 403, $scope);
        }
        try {
            return (new OidcPersonalData($ctx['db'], $ctx['crypto'], new AvatarService($ctx['crypto'], $ctx['root'].'/var/private/avatars')))->response($resource, $verified->getAttribute('oauth_user_id'), $ctx['origin']);
        } catch (\Throwable) {
            // No exception messages, subjects, tokens or personal data in the operational log.
            error_log('quati.personal_data.unavailable');
            return OidcPersonalData::error('temporarily_unavailable', 503);
        }
    }
}
