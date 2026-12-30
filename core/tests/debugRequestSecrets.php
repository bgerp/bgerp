<?php

// Exercise the diagnostic copies without touching installation data or real credentials.
if (PHP_SAPI !== 'cli') exit("CLI only\n");
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
function defIfNot($name, $value) { if (!defined($name)) define($name, $value); }
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
class core_Setup {
    const CURRENT_VERSION = 'test';
    public static function get($name) { return null; }
}
require dirname(__DIR__) . '/Debug.class.php';

$bearer = 'aida_' . bin2hex(random_bytes(32));
$setupCookie = bin2hex(random_bytes(32));
$setupKey = bin2hex(random_bytes(16));
$_COOKIE['__Host-bgSetup-example'] = $setupCookie;
$ticket = '123.4.5.File1.6.' . bin2hex(random_bytes(32));
$previous = 'test/duplicate+grant';
$pathTicket = 'test_path_' . bin2hex(random_bytes(8));
$refererTicket = 'test_ref_' . bin2hex(random_bytes(8));
$query = 'page=4&ticket=' . rawurlencode($previous) . '&t%69cket=' . $ticket . '&size=7';
$url = '/ai_McpServer/download/?' . $query;
$_GET = array('ticket' => $ticket, 'virtual_url' => $url);
$_POST = array('page' => 4);
$_SERVER = array('HTTP_AUTHORIZATION' => 'Bearer ' . $bearer, 'REDIRECT_REDIRECT_HTTP_AUTHORIZATION' => 'Bearer ' . $bearer,
    'PHP_AUTH_PW' => 'x', 'REQUEST_URI' => $url, 'QUERY_STRING' => $query, 'REQUEST_METHOD' => 'GET',
    'HTTP_REFERER' => '/download/?ticket=' . $refererTicket, 'REDIRECT_URL' => '/download/ticket/' . $pathTicket . '/');
$_SERVER['HTTP_COOKIE'] = '__Host-bgSetup-example=' . $setupCookie . '; language=bg';
$_SERVER['THE_REQUEST'] = 'GET /?SetupKey=' . $setupKey . ' HTTP/1.1';
$inputs = array('GET' => $_GET, 'POST' => $_POST, 'SERVER' => $_SERVER);
core_Debug::init();
$copy = core_Debug::redactAuthorizationHeaders($inputs);
check($copy['SERVER']['HTTP_AUTHORIZATION'] === '[redacted]' && $copy['SERVER']['REDIRECT_REDIRECT_HTTP_AUTHORIZATION'] === '[redacted]', 'Header aliases');
check($copy['SERVER']['PHP_AUTH_PW'] === '[redacted]' && $copy['GET']['ticket'] === '[redacted]', 'Named credentials');
check($copy['SERVER']['REQUEST_URI'] === '/ai_McpServer/download/?page=4&ticket=[redacted]&t%69cket=[redacted]&size=7', 'Keep the route and unrelated parameters');
check($copy['SERVER']['REDIRECT_URL'] === '/download/ticket/[redacted]/' && $copy['SERVER']['HTTP_REFERER'] === '/download/?ticket=[redacted]', 'Referrer and path parameters');
check($copy['POST'] === $_POST && $inputs === array('GET' => $_GET, 'POST' => $_POST, 'SERVER' => $_SERVER), 'The application still receives original values');

// Reproduce a controller consuming its header before a later exception is reported.
unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_REDIRECT_HTTP_AUTHORIZATION']);
$dump = (object) array('value' => $ticket);
$dump->self = $dump;
$stack = array(array('function' => 'testCall', 'args' => array($inputs, $bearer, $previous, $dump)));
$state = core_Debug::prepareErrorState('TEST', '500 rejected ' . $bearer, $url, array($dump), $stack, $_SERVER, __FILE__, __LINE__);
check($state['httpStatusCode'] === 500 && $state['stack'][0]['function'] === 'testCall', 'Error code and call site');
check($state['contex']['REQUEST_METHOD'] === 'GET' && $dump->value === $ticket && $dump->self === $dump, 'Diagnostic objects are copied');
$setupError = core_Debug::formatSetupError(new ErrorException("Test <message> {$ticket} {$setupCookie}", 0, E_WARNING, '/example/private/ai/Setup.class.php', 546));
check(strpos($setupError, 'E_WARNING: Test &lt;message&gt;') !== false && strpos($setupError, 'ai/Setup.class.php:546') !== false
    && strpos($setupError, '/example/private') === false, 'Escape setup diagnostics and show only a short source location');
foreach (array($copy, $state, $setupError) as $record) {
    $encoded = json_encode($record, JSON_UNESCAPED_SLASHES);
    check(is_string($encoded), 'A report with recursive diagnostic objects can be encoded');
    foreach (array($bearer, $ticket, $previous, rawurlencode($previous), $pathTicket, $refererTicket, $setupCookie, $setupKey) as $secret) {
        check(strpos($encoded, $secret) === false, 'Credential in a diagnostic copy');
    }
}
echo "PASS: request snapshots and error reports redact credentials and preserve live input\n";
