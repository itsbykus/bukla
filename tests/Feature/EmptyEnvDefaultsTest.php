<?php

/*
 * Docker Compose turns an unset `${VAR}` into an empty string, and env('X', 'default') then returns ''
 * instead of the default (Faz 9 CI and final review I4). Configs whose default matters treat '' as unset.
 */
function configWithEmptyEnv(string $file, string $var): array
{
    $before = getenv($var);
    putenv("{$var}=");
    $_ENV[$var] = $_SERVER[$var] = '';

    try {
        return require config_path($file);
    } finally {
        $before === false ? putenv($var) : putenv("{$var}={$before}");
        unset($_ENV[$var], $_SERVER[$var]);
    }
}

it('keeps the WhatsApp Graph version when the variable is empty', function () {
    expect(configWithEmptyEnv('whatsapp.php', 'WHATSAPP_GRAPH_VERSION')['graph_version'])->toBe('v23.0');
});

it('allows only this host to ask for certificates when the variable is empty', function () {
    expect(configWithEmptyEnv('bukla.php', 'BUKLA_TLS_ASK_IPS')['tls_ask_ips'])->toBe(['127.0.0.1', '::1']);
});

it('keeps the custom domain CNAME target when the variable is empty', function () {
    expect(configWithEmptyEnv('bukla.php', 'BUKLA_CUSTOM_DOMAIN_TARGET')['custom_domain_target'])->toBe('sites.bukla.app');
});
