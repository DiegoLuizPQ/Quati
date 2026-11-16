<?php

declare(strict_types=1);

namespace SimpleSAML\Module\quati\Controller;

use App\Service\OidcPersonalData;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Laminas\Diactoros\ServerRequestFactory;
use OTPHP\TOTP;
use SimpleSAML\Module\quati\AccessTokenVerifier;
use Symfony\Component\HttpFoundation\{JsonResponse,Response};

/**
 * Server-to-server one-time TOTP verification for Mutum cancellation ONLY.
 * The code is never placed in tokens, sessions, redirect URLs or logs.
 */
final class CancellationMfa
{
    public static function response(array $ctx): Response
    {
        $headers=OidcPersonalData::headers();
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST'
            || ($_SERVER['QUERY_STRING']??'')!=='' || !empty($_GET)
            || isset($_SERVER['HTTP_ORIGIN']) || isset($_SERVER['HTTP_SEC_FETCH_MODE'])
            || !str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE']??'')), 'application/json')
            || (int)($_SERVER['CONTENT_LENGTH']??0)>512) {
            return OidcPersonalData::error('invalid_request',400);
        }
        try {
            $verified=AccessTokenVerifier::verify(ServerRequestFactory::fromGlobals(),$ctx);
        } catch (\Throwable) {
            return OidcPersonalData::error('invalid_token',401);
        }
        $client=$verified->getAttribute('quati_client');
        $scopes=$verified->getAttribute('oauth_scopes');
        if ($client->getIdentifier()!=='mutum-web'
            || !$client->isConfidential()
            || !in_array('openid',(array)$scopes,true)
            || !in_array('https://mutum.goootech.net/oidc/callback',$client->getRedirectUris(),true)) {
            return OidcPersonalData::error('insufficient_scope',403);
        }
        $raw=file_get_contents('php://input',false,null,0,513);
        if (!is_string($raw) || strlen($raw)>512) {
            return OidcPersonalData::error('invalid_request',400);
        }
        try {
            $input=json_decode($raw,true,4,JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return OidcPersonalData::error('invalid_request',400);
        }
        if (!is_array($input) || count($input)!==2
            || array_diff(array_keys($input),['purpose','code'])!==[]
            || ($input['purpose']??null)!=='mutum_license_cancellation'
            || !is_string($input['code'])
            || preg_match('/^[0-9]{6}$/D',$input['code'])!==1) {
            return OidcPersonalData::error('invalid_request',400);
        }
        $id=$verified->getAttribute('oauth_user_id');
        try {
            // One bucket per account/15-minute window; increment atomically,
            // even for invalid codes, with a hard limit of five attempts.
            $bucket=$ctx['crypto']->index('mutum-cancel-mfa:'.intdiv(time(),900).':'.$id);
            try {
                $ctx['db']->insert('abuse_buckets',[
                    'bucket'=>$bucket,'hits'=>0,'expires_at'=>time()+900
                ]);
            } catch (UniqueConstraintViolationException) {
            }
            if ($ctx['db']->executeStatement(
                'UPDATE abuse_buckets SET hits=hits+1 WHERE bucket=? AND hits<5',[$bucket]
            )!==1) {
                return new JsonResponse(['error'=>'rate_limited'],429,$headers);
            }
            $row=$ctx['db']->fetchAssociative(
                "SELECT totp_cipher,totp_last_step FROM users
                 WHERE id=? AND status='active' AND verified_at IS NOT NULL",[$id]
            );
            if (!$row || !$row['totp_cipher']) {
                return new JsonResponse(['error'=>'authenticator_required'],403,$headers);
            }
            // O motor OIDC tem Composer isolado: OTPHP esta nas dependencias
            // do portal Quati, e nao no oidc/composer.lock. Carregar o autoloader
            // principal somente apos autenticar token e validar o pedido.
            // Nao copiar segredo TOTP nem adicionar bibliotecas nao travadas.
            if (!class_exists(TOTP::class)) {
                $portalAutoload=$ctx['root'].'/vendor/autoload.php';
                if (!is_file($portalAutoload)) {
                    throw new \\RuntimeException('totp_runtime_unavailable');
                }
                require_once $portalAutoload;
            }
            if (!class_exists(TOTP::class)) {
                throw new \\RuntimeException('totp_runtime_unavailable');
            }
            $secret=$ctx['crypto']->decrypt($row['totp_cipher'],'totp:'.$id,true);
            $totp=TOTP::createFromSecret($secret);
            foreach ([0,-30,30] as $offset) {
                $timestamp=time()+$offset;
                $step=intdiv($timestamp,30);
                if ($step<=(int)$row['totp_last_step']
                    || !$totp->verify($input['code'],$timestamp)) {
                    continue;
                }
                if ($ctx['db']->executeStatement(
                    'UPDATE users SET totp_last_step=? WHERE id=? AND totp_last_step<?',
                    [$step,$id,$step]
                )===1) {
                    return new JsonResponse([
                        'verified'=>true,'sub'=>$id,'verified_at'=>time()
                    ],200,$headers);
                }
            }
            return new JsonResponse(['error'=>'invalid_code'],403,$headers);
        } catch (\Throwable) {
            error_log('quati.cancel_mfa.unavailable');
            return new JsonResponse(['error'=>'temporarily_unavailable'],503,$headers);
        }
    }
}
