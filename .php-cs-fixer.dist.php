<?php
declare(strict_types=1);
$finder=PhpCsFixer\Finder::create()->in(['backend','config','migrations','public','tests','oidc/config','oidc/modules'])->name('*.php')->exclude(['var','vendor'])->append(array_map(fn($n)=>__DIR__.'/bin/'.$n,['console','migrate','generate-secrets','install-oidc','register-oidc-client','diagnose-oidc','check-oidc-trust','authorize-mutum-profile']));
return (new PhpCsFixer\Config())->setRules(['@PSR12'=>true])->setFinder($finder)->setCacheFile(__DIR__.'/var/php-cs-fixer.cache');
