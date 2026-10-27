<?php

declare(strict_types=1);
// Capability characterization only. Never loaded by production or enabled as a grant.
require __DIR__.'/require-e2e.php';
require dirname(__DIR__).'/oidc/vendor/autoload.php';

use Laminas\Diactoros\{ServerRequest,Response};
use League\OAuth2\Server\{CryptKey,ResourceServer};
use League\OAuth2\Server\ResponseTypes\BearerTokenResponse;
use SimpleSAML\Module\oidc\Services\Container;
use SimpleSAML\Module\oidc\ModuleConfig;
use SimpleSAML\Module\oidc\Repositories\{RefreshTokenRepository,AccessTokenRepository,ClientRepository,ScopeRepository};
use SimpleSAML\Module\oidc\Factories\Entities\{RefreshTokenEntityFactory,AccessTokenEntityFactory};
use SimpleSAML\Module\oidc\Server\Grants\RefreshTokenGrant;
use SimpleSAML\Module\oidc\Server\TokenIssuers\RefreshTokenIssuer;
use SimpleSAML\Module\oidc\Server\AuthorizationServer;
use SimpleSAML\Module\oidc\Helpers;

// Schedule instrumentation only: reads/writes and validation remain in native repositories.
final class BarrierRefreshRepository extends RefreshTokenRepository
{
    public ?string $barrier = null;
    public function isRefreshTokenRevoked($tokenId): bool
    {
        $revoked = parent::isRefreshTokenRevoked($tokenId);
        if (!$revoked && $this->barrier !== null) {
            touch($this->barrier.'.'.getmypid());
            $deadline = microtime(true)+5;
            while (count(glob($this->barrier.'.*')) < 2) {
                if (microtime(true)>$deadline) throw new RuntimeException('Probe barrier timed out.');
                usleep(10000);
            }
        }
        return $revoked;
    }
}

function nativeRefresh(Container $c, string $token, ?string $barrier = null): array
{
    $config=$c->get(ModuleConfig::class);
    $database=SimpleSAML\Database::getInstance();
    $database->write('PRAGMA busy_timeout=5000');
    $repo=new BarrierRefreshRepository($config,$database,null,$c->get(AccessTokenRepository::class),$c->get(RefreshTokenEntityFactory::class),$c->get(Helpers::class));
    $repo->barrier=$barrier;
    $grant=new RefreshTokenGrant($repo,$c->get(AccessTokenEntityFactory::class),$c->get(RefreshTokenIssuer::class));
    $grant->setRefreshTokenTTL(new DateInterval('PT5M'));
    $server=new AuthorizationServer($c->get(ClientRepository::class),$c->get(AccessTokenRepository::class),$c->get(ScopeRepository::class),new CryptKey($config->getProtocolPrivateKeyPath()),$config->getEncryptionKey(),new BearerTokenResponse(),$c->get(SimpleSAML\Module\oidc\Server\RequestRules\RequestRulesManager::class));
    $server->enableGrantType($grant,new DateInterval('PT5M'));
    $secret=json_decode(file_get_contents(dirname(__DIR__).'/var/e2e/client-secret.json'),true)['secret'];
    $request=(new ServerRequest([],[], 'https://localhost:18443/oidc/module.php/oidc/token','POST'))
        ->withParsedBody(['grant_type'=>'refresh_token','refresh_token'=>$token,'client_id'=>'mutum-web','client_secret'=>$secret]);
    try {
        $response=$server->respondToAccessTokenRequest($request,new Response());
        return ['status'=>$response->getStatusCode(),'tokens'=>json_decode((string)$response->getBody(),true,16,JSON_THROW_ON_ERROR)];
    } catch (League\OAuth2\Server\Exception\OAuthServerException $e) {
        return ['status'=>$e->getHttpStatusCode(),'error'=>$e->getErrorType()];
    }
}

function issueProbeToken(Container $c, $access): string
{
    $config=$c->get(ModuleConfig::class);
    $refresh=$c->get(RefreshTokenIssuer::class)->issue($access,new DateInterval('PT5M'));
    $response=new BearerTokenResponse();
    $response->setEncryptionKey($config->getEncryptionKey());
    $key=new CryptKey($config->getProtocolPrivateKeyPath());
    $response->setPrivateKey($key);
    $access->setPrivateKey($key);
    $response->setAccessToken($access);$response->setRefreshToken($refresh);
    return json_decode((string)$response->generateHttpResponse(new Response())->getBody(),true)['refresh_token'];
}

if (PHP_SAPI==='cli') ob_start();
try {
    $c=new Container();
    if (PHP_SAPI==='cli') {
        $input=json_decode(stream_get_contents(STDIN),true,8,JSON_THROW_ON_ERROR);
        $result=nativeRefresh($c,$input['token'],$input['barrier']??null);
        ob_end_clean();
        echo json_encode($result,JSON_THROW_ON_ERROR);
        exit;
    }
    $request=(new ServerRequest())->withHeader('Authorization',$_SERVER['HTTP_AUTHORIZATION']??'');
    $verified=$c->get(ResourceServer::class)->validateAuthenticatedRequest($request);
    if ($verified->getAttribute('oauth_client_id')!=='mutum-web') throw new RuntimeException('Unexpected probe client.');
    $access=$c->get(AccessTokenRepository::class)->findById($verified->getAttribute('oauth_access_token_id'));
    $original=issueProbeToken($c,$access);
    $first=nativeRefresh($c,$original);
    $child=$first['tokens']['refresh_token']??'';
    $replay=nativeRefresh($c,$original);
    $afterReplay=nativeRefresh($c,$child);
    $report=['native_rotation'=>$first['status']===200 && $child!==$original,'old_token_rejected'=>$replay['status']===400,'descendant_survives_replay'=>$afterReplay['status']===200];
    $race=issueProbeToken($c,$access);
    $barrier=dirname(__DIR__).'/var/e2e/refresh-barrier-'.bin2hex(random_bytes(8));
    $workers=[];
    for($i=0;$i<2;$i++) {
        $process=proc_open([PHP_BINARY,__FILE__],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($process)) throw new RuntimeException('Probe process unavailable.');
        fwrite($pipes[0],json_encode(['token'=>$race,'barrier'=>$barrier]));fclose($pipes[0]);
        $workers[]=[$process,$pipes];
    }
    $success=0;
    foreach($workers as [$process,$pipes]) {
        $output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($process)!==0) throw new RuntimeException('Native probe worker failed.');
        $result=json_decode($output,true,16,JSON_THROW_ON_ERROR);
        if(($result['status']??0)===200) $success++;
    }
    foreach(glob($barrier.'.*') as $marker) unlink($marker);
    $report['simultaneous_successes']=$success;
    $ctx=require dirname(__DIR__).'/oidc/vendor/simplesamlphp/simplesamlphp/modules/quati/bootstrap.php';
    $binding=(new App\Service\OidcSessionBindings($ctx['db']))->valid($access->getIdentifier(),'access');
    if(!$binding) throw new RuntimeException('Original central binding unavailable.');
    $ctx['db']->executeStatement('UPDATE auth_sessions SET revoked_at=? WHERE verifier=?',[time(),$binding['session_verifier']]);
    $report['central_binding_rejected']=(new App\Service\OidcSessionBindings($ctx['db']))->valid($access->getIdentifier(),'access')===null;
    $last=$afterReplay['tokens']['refresh_token']??'';
    $report['native_refresh_survives_central_revocation']=nativeRefresh($c,$last)['status']===200;
    header('Content-Type: application/json');header('Cache-Control: no-store');
    echo json_encode($report,JSON_THROW_ON_ERROR);
} catch(Throwable $e) {
    if (PHP_SAPI==='cli' && ob_get_level()>0) ob_end_clean();
    // Fixed diagnostic only: native exceptions can contain credentials or identifiers.
    error_log('quati.refresh_probe_failed '.get_class($e).' '.basename($e->getFile()).':'.$e->getLine());
    http_response_code(500);echo '{"error":"probe_failed"}';
}
