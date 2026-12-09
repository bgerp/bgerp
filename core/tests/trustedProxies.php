<?php

// Run with php -n, optionally passing "mandatory" to test forced HTTPS links.
require __DIR__ . '/redirectFixture.php';
define('EF_HTTPS', in_array('mandatory', $argv, true) ? 'MANDATORY' : 'OPTIONAL');
define('EF_APP_NAME_FIXED', true);
define('BGERP_ABSOLUTE_HTTP_HOST', 'erp.example');

function checkTransport($server, $secure, $scheme)
{
    $_SERVER = $server + array('HTTP_HOST' => 'erp.example', 'SCRIPT_NAME' => '/index.php', 'REQUEST_URI' => '/page');
    $linkScheme = EF_HTTPS === 'MANDATORY' ? 'https' : $scheme;
    if (core_App::isConnectionSecure() !== $secure || core_App::getUrlScheme() !== $scheme
        || core_App::getSelfURL() !== $linkScheme . '://erp.example/page'
        || core_App::getBoot('base') !== $linkScheme . '://erp.example') {
        throw new RuntimeException('Unexpected transport or link scheme for ' . json_encode($server));
    }
}

$forwarded = array('REMOTE_ADDR' => '192.0.2.10', 'HTTP_X_FORWARDED_PROTO' => 'https');
checkTransport(array('HTTPS' => 'on'), true, 'https');
checkTransport(array('REQUEST_SCHEME' => 'https'), true, 'https');
checkTransport(array('SERVER_PORT' => 443), false, 'http');
checkTransport($forwarded, false, 'https'); // Only URL generation had a legacy forwarded default.

define('BGERP_TRUSTED_PROXIES', '192.0.2.10, 2001:db8::1');
checkTransport($forwarded + array('HTTPS' => 'off'), true, 'https');
checkTransport(array('REMOTE_ADDR' => '2001:0db8::1') + $forwarded, true, 'https');
checkTransport(array('REMOTE_ADDR' => '192.0.2.11', 'HTTP_X_FORWARDED_FOR' => '192.0.2.10') + $forwarded, false, 'http');
foreach (array('http', 'https, http', '') as $scheme) {
    checkTransport(array('HTTPS' => 'on', 'HTTP_X_FORWARDED_PROTO' => $scheme) + $forwarded, false, 'http');
}
echo "PASS: request transport and generated URLs (" . EF_HTTPS . ")\n";
