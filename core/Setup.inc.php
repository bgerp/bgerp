<?php

/**
 * Скрипт 'Setup.inc.php' -  Инсталиране на bgERP
 *
 * @category  ef
 * @package   core
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 * @link
 */
 

/**********************************
 * Първоначални проверки за достъп до Setup-а
 **********************************/

// Ако извикването идва от крон-а го игнорираме
if ((($_GET['Ctr'] ?? '') == 'core_Cron' || ($_GET['Act'] ?? '') == 'cron')) {
    return;
}
      
 
// Срок за стартиране на процеса и за неактивния помощник. Не е срок на авторизацията.
DEFINE('SETUP_LOCK_PERIOD', 240);

defIfNot('BGERP_GIT_PATH', strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ? '"C:/Program Files (x86)/Git/bin/git.exe"' : 'git');

// Файлът се включва и от „За bgERP“. Отворен помощник и проблем с базата не дават права.
$setupCsrf = null;
if (($_GET['setupAccess'] ?? null) === '1') {
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'none'; form-action 'self'");
    // Проверката от сървъра не получава бисквитката на администратора.
    if (($_GET['step'] ?? '') === 'testSelfUrl') {
        exit(md5('setupAccess:probe'));
    }
    require_once __DIR__ . '/SetupRecovery.class.php';
    $setupCsrf = core_SetupRecovery::sessionCsrf(core_SetupRecovery::settings());
    if (!$setupCsrf) {
        header('Location: ?Step=BackReset', true, 303);
        exit;
    }
    if (!in_array($_GET['step'] ?? '1', array('1', '2', '4', 'setup'), true)
        || isset($_GET['update']) || isset($_GET['revert']) || isset($_GET['checkout'])
        || isset($_GET['checkoutMaxVersion']) || isset($_REQUEST['cancel'])) {
        core_SetupRecovery::verifyPost($setupCsrf);
    }
} elseif (!setupKeyValid()) {
    return;
}
if (!setupProcess() && !setupLock()) {
    halt('Грешка при стартиране на Setup.');
}

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
// header("Content-Encoding: none"); чупи behat/mink тестовете
header('X-Accel-Buffering: no');

// На коя стъпка се намираме в момента?
$step = ($_GET['step'] ?? '') ?: 1;
$texts['currentStep'] = in_array($step, array(1, 2, 3)) ? (int) $step : 4;
$efSaltGenerated = false;

$flagOK = $setupCsrf ? md5('setupAccess:probe') : md5($_GET['SetupKey'] . 'flagOK');
if ($step == 'testSelfUrl') {
    echo $flagOK;
    die;
}

// Какъв е протокол-а
$protocol = core_App::getUrlScheme() . '://';

if (isset($_SERVER['PHP_AUTH_USER']) && ($username = $_SERVER['PHP_AUTH_USER'])) {
    $password = isset($_SERVER['PHP_AUTH_PW']) ? $_SERVER['PHP_AUTH_PW'] : '';
    $auth = $username . ':' . $password . '@';
} else {
    $auth = '';
}

// Собственото URL
$selfUri = "{$protocol}{$auth}{$_SERVER['HTTP_HOST']}{$_SERVER['REQUEST_URI']}";
 

// Определяне на локалното URL и контекста
$opts = array(
    'http' => array(
                    'method' => 'GET',
                    'header' => "Accept-language: en\r\n",
                    'timeout' => 2
      ),
    "ssl" => array(
        "verify_peer"=>false,
        "verify_peer_name"=>false,
      )
);

$context = stream_context_create($opts);
if (defined('BGERP_ABSOLUTE_HTTP_HOST')) {
    $localUrl = str_replace("{$protocol}{$auth}{$_SERVER['HTTP_HOST']}", "{$protocol}{$auth}" . BGERP_ABSOLUTE_HTTP_HOST, $selfUri);
} else {
    $localUrl = $selfUri;
}

// Адреси за навигация. Командата за текущата заявка остава в $_GET.
$selfUrl = setupStepUrl($selfUri, $step);
$nextUrl = setupStepUrl($selfUri, round((float) $step) + 1);
 
// Определяме линка към приложението
$appUri = $selfUrl;
if (strpos($selfUrl, 'core_Packs/systemUpdate') !== false) {
    $appUri = substr($selfUrl, 0, strpos($selfUrl, 'core_Packs/systemUpdate'));
}
if (strpos($appUri, '?') !== false) {
    $appUri = substr($appUri, 0, strpos($appUri, '?'));
}

if (isset($_REQUEST['cancel'])) {
    setupUnlock();

    header("location: {$appUri}");
    exit;
}

// setupLock.tmp показва отворен помощник. Само един процес може да сменя кода или да инициализира.
if (($step == 2 && (isset($_GET['update']) || isset($_GET['revert']) || isset($_GET['checkout'])))
    || $step == 5 || $step === 'start') {
    $setupWorker = lockSetupWorker();
    if (!$setupWorker) {
        haltSetupBusy();
    }
}
 
header('Content-Type: text/html; charset=UTF-8');

// При обновяване статичните ресурси и шаблоните на приложението може да са недостъпни.
$texts['styles'] = <<<'CSS'
<style>
* { box-sizing: border-box; }
body {
    margin: 0;
    color: #23344b;
    font: 15px/1.5 system-ui, "Segoe UI", sans-serif;
    overflow-wrap: anywhere;
}
.setup-body { padding: 0 24px 24px; background: #f2f5f9; }
.setup-body > h1, .holder { max-width: 1080px; margin: auto; }
.setup-body > h1 {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 84px;
    overflow-wrap: normal;
    font-size: 24px;
    color: #132d4f;
}
h1 span { border-left: 1px solid #c8d3e1; padding-left: 14px; font-size: 18px; font-weight: 500; }
#logo { flex: none; border-spacing: 2px; background: white; border-radius: 4px; }
#logo td { width: 9px; height: 9px; padding: 0; }
.holder {
    padding: 0 30px 28px;
    background: white;
    border: 1px solid #dae2ec;
    border-radius: 14px;
    box-shadow: 0 4px 16px #16395f0a;
}
h2, h3 { margin: 0 0 12px; line-height: 1.35; color: #132d4f; }
h2 { font-size: 21px; }
h3 { font-size: 17px; }
a { color: #155eb5; }
:focus-visible { outline: 3px solid #4487cc; outline-offset: 2px; }
.msg { margin: 0; padding: 0; list-style: none; }
.steps {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 4px;
    margin-bottom: 24px;
    border-bottom: 1px solid #dfe6ef;
}
.menu {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 17px 0;
    margin-bottom: -1px;
    border-bottom: 3px solid transparent;
    font-weight: 600;
    color: #506079;
    text-decoration: none;
}
.menu span {
    display: grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: #edf1f7;
    font-size: 14px;
}
.menu:hover, .menu[aria-current] { color: #125eb5; border-color: #176bc9; }
.menu[aria-current] span, .menu:hover span { background: #176bc9; color: white; }
.stats { display: flex; flex-wrap: wrap; gap: 10px; }
.msg form { margin: 0; }
.msg button { background: transparent; padding-inline: 0; border: 0; cursor: pointer; font: inherit; width: 100%; }
.steps button.menu { padding: 17px 0; border-bottom: 3px solid transparent; font-weight: 600; }
.steps button.menu:hover, .steps button.menu[aria-current] { border-color: #176bc9; }
.stats a, .stats button {
    display: block;
    padding: 10px 16px;
    border-radius: 7px;
    background: #155eb5;
    color: white;
    text-decoration: none;
    text-align: center;
    font-weight: 600;
}
.stats a:hover, .stats button:hover { filter: brightness(.92); }
.stats .wrn, .stats .secondary { color: #244b7b; background: #edf3fa; }
.stats a[href*="revert="], .stats form[action*="revert="] button, .stats .err { background: #fff0ef; color: #ad2222; }
#setupUpdateLinks .stats > li { flex: 1 1 310px; min-width: 0; }
#setupUpdateLinks .stats > li:has(.repo-update, [href*="revert="], [action*="revert="]) { flex-basis: 100%; }
#setupUpdateLinks .repo-update {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto auto;
    align-items: center;
    gap: 6px 24px;
    padding: 14px 16px;
    background: #edf5ff;
    color: #155eb5;
    text-align: left;
}
.repo-update b { color: #142f53; }
.repo-update .commits { color: #375579; font-size: 14px; font-weight: 500; }
.holder > .stats .wrn { color: #8c4a06; background: #fff6df; }
#license { max-width: 80ch; margin: 30px auto; line-height: 1.7; }
#license h3 { margin-top: 24px; }
#license pre, #setupLog pre { white-space: pre-wrap; overflow-wrap: anywhere; }
.license-actions { justify-content: center; }
.lock-option, .hint {
    margin: 0 0 18px;
    padding: 14px 18px;
    background: #f3f7fc;
    border-radius: 8px;
    color: #415774;
}
.lock-option label { display: flex; align-items: center; gap: 8px; color: #192f4c; font-weight: 600; cursor: pointer; }
#lockUpdate { width: 18px; height: 18px; margin: 0; accent-color: #155eb5; }
.lock-option p { margin: 4px 0 0 26px; font-size: 14px; }
.repos { margin-top: 24px; border-collapse: collapse; width: 100%; text-align: left; }
.repos th, .repos td { padding: 9px 14px; border-bottom: 1px solid #e3eaf3; }
.repos th { background: #f3f6fa; color: #4a607d; font-size: 14px; font-weight: 600; }
.repos td:first-child { font-weight: 600; }
.repos td:last-child { color: #23588b; font-family: monospace; }
.check-title { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.check-title a { padding: 5px 10px; font-size: 14px; font-weight: 600; border-radius: 6px; text-decoration: none; }
.check-title a:hover { text-decoration: underline; }
.checks { margin-top: 18px; font-size: 14px; }
.checks > div { padding: 4px 10px; }
.checks .h {
    margin: 16px 0 4px;
    padding: 8px 10px;
    background: #f3f6fa;
    border-radius: 5px;
    font-weight: 600;
}
.checks b { font-weight: 600; }
.checks .inf { color: #43556f; }
.checks .new, #success, .debug-new, .debug-update { color: #16704f; }
.checks .err, .debug-error, .issues b.debug-error { color: #ad2222 !important; background: #fff0ef; }
.checks .wrn, .debug-warning, .issues b.debug-warning { color: #8c4a06 !important; background: #fff6df; }
.checks .err, .checks .wrn { border-left: 3px solid; margin: 4px 0; }
.checks .err::before { content: "Грешка · "; font-weight: 700; }
.checks .wrn::before { content: "Предупреждение · "; font-weight: 700; }

/* Вътрешният документ получава лога на части с напредването на инициализацията. */
#init { display: block; width: 100%; height: 600px; height: clamp(580px, 100vh - 230px, 900px); border: 0; }
.progress-view { display: flex; flex-direction: column; height: 100vh; gap: 16px; }
#progress { display: grid; grid-template-columns: 1fr auto; align-items: center; gap: 8px; }
#progressTitle { margin: 0; font-size: 19px; }
#progressPercents { margin-left: auto; color: #155eb5; font-size: 18px; font-weight: 700; }
#progressTrack { grid-column: 1 / -1; border-radius: 6px; background: #e6edf6; }
#progressIndicator { height: 9px; width: 0; border-radius: inherit; background: #176bc9; }
#startHeader { order: 1; display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
#startHeader h3 { flex: 1 1 320px; margin: 0; font-size: 16px; }
#startHeader .wrn { color: #8c4a06; }
#startHeader .debug-error { background: none; }
#startHeader a { font-size: 14px; }
#startHeader .debug-error + .stats .wrn { background: #155eb5; color: white; }
#startHeader .debug-error + .stats a.new { background: #edf3fa; color: #244b7b; }
.issues { order: 2; display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
.issues section { border: 1px solid #dce4ef; border-radius: 9px; min-width: 0; overflow: hidden; }
.issues h3, .log-title { display: flex; align-items: center; gap: 8px; font-size: 15px; }
.issues h3 { padding: 11px 14px; margin: 0; }
.issues b {
    min-width: 25px;
    padding: 2px 7px;
    border-radius: 6px;
    background: #edf1f7;
    color: #51637c;
    font-size: 13px;
    text-align: center;
    margin-left: auto;
}
.issues .active h3::before {
    content: "!";
    width: 18px;
    line-height: 18px;
    text-align: center;
    color: white;
    background: #c53737;
    border-radius: 50%;
    font-size: 13px;
}
.issues .active:last-child h3::before { background: #b66a0c; }
#copyErrors {
    display: none;
    margin: -4px 0 -4px auto;
    padding: 5px 10px;
    border: 0;
    border-radius: 6px;
    background: #edf5ff;
    color: #155eb5;
    font: 600 13px/1.5 system-ui, sans-serif;
    cursor: pointer;
}
.active #copyErrors { display: block; }
.active #errorCount { margin-left: 0; }
#copyErrors:hover, #copyErrors:focus { background: #dcecff; }
.error-copy-text { display: block; width: 100%; height: 8em; padding: 10px; font: inherit; }
.error-copy-text + #errors { display: none; }
.issue-list { overflow: auto; max-height: 28vh; font-size: 14px; }
.issue-list:empty::before { content: attr(data-empty); display: block; padding: 0 14px 12px; color: #536782; }
.issue-list a {
    display: block;
    padding: 8px 14px;
    border-top: 1px solid white;
    white-space: pre-line;
    text-decoration: none;
}
.issue-list a:hover, .issue-list a:focus { text-decoration: underline; }
.log-area { order: 3; display: flex; flex-direction: column; flex: 1; min-height: 140px; }
.log-title { margin: 0 0 8px; flex-wrap: wrap; }
.change-total { margin-left: auto; font-size: 14px; font-weight: 500; color: #16704f; }
#changeCount { display: inline-block; min-width: 25px; padding: 2px 7px; margin-left: 4px; background: #e4f6ed; border-radius: 6px; text-align: center; }
#setupLog {
    flex: 1;
    overflow: auto;
    border-radius: 8px;
    border: 1px solid #dce4ef;
    background: #f7f9fc;
    padding: 10px 14px;
    color: #3c526f;
    font: 14px/1.55 Consolas, monospace;
}
#setupLog ul { margin: 0; padding: 0; }
#setupLog li { list-style: none; }
#setupLog li::before { content: "• "; }
#setupLog h2, #setupLog h3, #setupLog h4 { margin: 8px 0 4px; font: bold 15px/1.5 system-ui, sans-serif; }
#setupLog :target, .checks :target { outline: 2px solid; scroll-margin: 48px; }
@media (max-width: 780px) {
    .setup-body { padding: 0 10px 10px; }
    .setup-body > h1 { min-height: 64px; gap: 8px; font-size: 20px; }
    h1 span { font-size: 15px; padding-left: 8px; }
    .holder { padding: 0 14px 16px; }
    .steps { grid-template-columns: 1fr 1fr; margin: 6px 0 16px; gap: 0; }
    .menu { padding: 10px 0; justify-content: flex-start; font-size: 14px; gap: 6px; }
    .menu span { width: 22px; height: 22px; font-size: 12px; }
    .stats li { width: 100%; }
    #setupUpdateLinks .stats > li { flex-basis: 100%; }
    #setupUpdateLinks .repo-update { grid-template-columns: minmax(0, 1fr) auto; gap: 2px 8px; padding: 10px 12px; }
    .repo-update .commits { grid-column: 1; }
    .repo-update .update-action { grid-column: 2; grid-row: 1 / 3; }
    .repos th, .repos td { padding: 8px 5px; font-size: 13px; }
    #init { height: 720px; height: max(720px, 100vh - 208px); }
}
@media (max-width: 630px) {
    .check-title span { width: 100%; }
    .progress-view { gap: 12px; }
    #progressTitle, #progressPercents { font-size: 16px; }
    .issues { grid-template-columns: 1fr; gap: 10px; }
    .issue-list { max-height: 15vh; }
    .issues h3 { padding: 8px 12px; }
    .issue-list:empty::before { padding: 0 12px 8px; }
    #startHeader .stats { width: 100%; }
    #setupLog { padding: 8px; font-size: 13px; }
}
@media (max-width: 380px) {
    #progressTitle, #progressPercents { font-size: 15px; }
    .issues h3 { gap: 5px; padding-inline: 8px; }
    #copyErrors { padding-inline: 6px; font-size: 12px; }
    .steps { grid-template-columns: 42% 58%; }
    .menu { font-size: 13px; }
    .stats a, .stats button { padding: 10px; }
}
</style>
CSS;

$texts['scripts'] = '<script>
' .
'/*
 * A JavaScript implementation of the RSA Data Security, Inc. MD5 Message
 * Digest Algorithm, as defined in RFC 1321.
 * Version 2.2 Copyright (C) Paul Johnston 1999 - 2009
 * Other contributors: Greg Holt, Andrew Kepert, Ydnar, Lostinet
 * Distributed under the BSD License
 * See http://pajhome.org.uk/crypt/md5 for more info.
 */
var hexcase=0;function hex_md5(a){return rstr2hex(rstr_md5(str2rstr_utf8(a)))}function hex_hmac_md5(a,b){return rstr2hex(rstr_hmac_md5(str2rstr_utf8(a),str2rstr_utf8(b)))}function md5_vm_test(){return hex_md5("abc").toLowerCase()=="900150983cd24fb0d6963f7d28e17f72"}function rstr_md5(a){return binl2rstr(binl_md5(rstr2binl(a),a.length*8))}function rstr_hmac_md5(c,f){var e=rstr2binl(c);if(e.length>16){e=binl_md5(e,c.length*8)}var a=Array(16),d=Array(16);for(var b=0;b<16;b++){a[b]=e[b]^909522486;d[b]=e[b]^1549556828}var g=binl_md5(a.concat(rstr2binl(f)),512+f.length*8);return binl2rstr(binl_md5(d.concat(g),512+128))}function rstr2hex(c){try{hexcase}catch(g){hexcase=0}var f=hexcase?"0123456789ABCDEF":"0123456789abcdef";var b="";var a;for(var d=0;d<c.length;d++){a=c.charCodeAt(d);b+=f.charAt((a>>>4)&15)+f.charAt(a&15)}return b}function str2rstr_utf8(c){var b="";var d=-1;var a,e;while(++d<c.length){a=c.charCodeAt(d);e=d+1<c.length?c.charCodeAt(d+1):0;if(55296<=a&&a<=56319&&56320<=e&&e<=57343){a=65536+((a&1023)<<10)+(e&1023);d++}if(a<=127){b+=String.fromCharCode(a)}else{if(a<=2047){b+=String.fromCharCode(192|((a>>>6)&31),128|(a&63))}else{if(a<=65535){b+=String.fromCharCode(224|((a>>>12)&15),128|((a>>>6)&63),128|(a&63))}else{if(a<=2097151){b+=String.fromCharCode(240|((a>>>18)&7),128|((a>>>12)&63),128|((a>>>6)&63),128|(a&63))}}}}}return b}function rstr2binl(b){var a=Array(b.length>>2);for(var c=0;c<a.length;c++){a[c]=0}for(var c=0;c<b.length*8;c+=8){a[c>>5]|=(b.charCodeAt(c/8)&255)<<(c%32)}return a}function binl2rstr(b){var a="";for(var c=0;c<b.length*32;c+=8){a+=String.fromCharCode((b[c>>5]>>>(c%32))&255)}return a}function binl_md5(p,k){p[k>>5]|=128<<((k)%32);p[(((k+64)>>>9)<<4)+14]=k;var o=1732584193;var n=-271733879;var m=-1732584194;var l=271733878;for(var g=0;g<p.length;g+=16){var j=o;var h=n;var f=m;var e=l;o=md5_ff(o,n,m,l,p[g+0],7,-680876936);l=md5_ff(l,o,n,m,p[g+1],12,-389564586);m=md5_ff(m,l,o,n,p[g+2],17,606105819);n=md5_ff(n,m,l,o,p[g+3],22,-1044525330);o=md5_ff(o,n,m,l,p[g+4],7,-176418897);l=md5_ff(l,o,n,m,p[g+5],12,1200080426);m=md5_ff(m,l,o,n,p[g+6],17,-1473231341);n=md5_ff(n,m,l,o,p[g+7],22,-45705983);o=md5_ff(o,n,m,l,p[g+8],7,1770035416);l=md5_ff(l,o,n,m,p[g+9],12,-1958414417);m=md5_ff(m,l,o,n,p[g+10],17,-42063);n=md5_ff(n,m,l,o,p[g+11],22,-1990404162);o=md5_ff(o,n,m,l,p[g+12],7,1804603682);l=md5_ff(l,o,n,m,p[g+13],12,-40341101);m=md5_ff(m,l,o,n,p[g+14],17,-1502002290);n=md5_ff(n,m,l,o,p[g+15],22,1236535329);o=md5_gg(o,n,m,l,p[g+1],5,-165796510);l=md5_gg(l,o,n,m,p[g+6],9,-1069501632);m=md5_gg(m,l,o,n,p[g+11],14,643717713);n=md5_gg(n,m,l,o,p[g+0],20,-373897302);o=md5_gg(o,n,m,l,p[g+5],5,-701558691);l=md5_gg(l,o,n,m,p[g+10],9,38016083);m=md5_gg(m,l,o,n,p[g+15],14,-660478335);n=md5_gg(n,m,l,o,p[g+4],20,-405537848);o=md5_gg(o,n,m,l,p[g+9],5,568446438);l=md5_gg(l,o,n,m,p[g+14],9,-1019803690);m=md5_gg(m,l,o,n,p[g+3],14,-187363961);n=md5_gg(n,m,l,o,p[g+8],20,1163531501);o=md5_gg(o,n,m,l,p[g+13],5,-1444681467);l=md5_gg(l,o,n,m,p[g+2],9,-51403784);m=md5_gg(m,l,o,n,p[g+7],14,1735328473);n=md5_gg(n,m,l,o,p[g+12],20,-1926607734);o=md5_hh(o,n,m,l,p[g+5],4,-378558);l=md5_hh(l,o,n,m,p[g+8],11,-2022574463);m=md5_hh(m,l,o,n,p[g+11],16,1839030562);n=md5_hh(n,m,l,o,p[g+14],23,-35309556);o=md5_hh(o,n,m,l,p[g+1],4,-1530992060);l=md5_hh(l,o,n,m,p[g+4],11,1272893353);m=md5_hh(m,l,o,n,p[g+7],16,-155497632);n=md5_hh(n,m,l,o,p[g+10],23,-1094730640);o=md5_hh(o,n,m,l,p[g+13],4,681279174);l=md5_hh(l,o,n,m,p[g+0],11,-358537222);m=md5_hh(m,l,o,n,p[g+3],16,-722521979);n=md5_hh(n,m,l,o,p[g+6],23,76029189);o=md5_hh(o,n,m,l,p[g+9],4,-640364487);l=md5_hh(l,o,n,m,p[g+12],11,-421815835);m=md5_hh(m,l,o,n,p[g+15],16,530742520);n=md5_hh(n,m,l,o,p[g+2],23,-995338651);o=md5_ii(o,n,m,l,p[g+0],6,-198630844);l=md5_ii(l,o,n,m,p[g+7],10,1126891415);m=md5_ii(m,l,o,n,p[g+14],15,-1416354905);n=md5_ii(n,m,l,o,p[g+5],21,-57434055);o=md5_ii(o,n,m,l,p[g+12],6,1700485571);l=md5_ii(l,o,n,m,p[g+3],10,-1894986606);m=md5_ii(m,l,o,n,p[g+10],15,-1051523);n=md5_ii(n,m,l,o,p[g+1],21,-2054922799);o=md5_ii(o,n,m,l,p[g+8],6,1873313359);l=md5_ii(l,o,n,m,p[g+15],10,-30611744);m=md5_ii(m,l,o,n,p[g+6],15,-1560198380);n=md5_ii(n,m,l,o,p[g+13],21,1309151649);o=md5_ii(o,n,m,l,p[g+4],6,-145523070);l=md5_ii(l,o,n,m,p[g+11],10,-1120210379);m=md5_ii(m,l,o,n,p[g+2],15,718787259);n=md5_ii(n,m,l,o,p[g+9],21,-343485551);o=safe_add(o,j);n=safe_add(n,h);m=safe_add(m,f);l=safe_add(l,e)}return Array(o,n,m,l)}function md5_cmn(h,e,d,c,g,f){return safe_add(bit_rol(safe_add(safe_add(e,h),safe_add(c,f)),g),d)}function md5_ff(g,f,k,j,e,i,h){return md5_cmn((f&k)|((~f)&j),g,f,e,i,h)}function md5_gg(g,f,k,j,e,i,h){return md5_cmn((f&j)|(k&(~j)),g,f,e,i,h)}function md5_hh(g,f,k,j,e,i,h){return md5_cmn(f^k^j,g,f,e,i,h)}function md5_ii(g,f,k,j,e,i,h){return md5_cmn(k^(f|(~j)),g,f,e,i,h)}function safe_add(a,d){var c=(a&65535)+(d&65535);var b=(a>>16)+(d>>16)+(c>>16);return(b<<16)|(c&65535)}function bit_rol(a,b){return(a<<b)|(a>>>(32-b))};
' .
'
</script>';

// Инициализацията продължава на четвъртата стъпка и при показването на журнала.
$texts['steps'] = '';
foreach (array(1 => 'Лиценз', 'Обновяване', 'Проверки', 'Инициализиране') as $number => $title) {
    $current = $number === $texts['currentStep'] ? " aria-current='step'" : '';
    $href = htmlspecialchars(setupStepUrl($selfUri, $number), ENT_QUOTES, 'UTF-8');
    if (!empty($setupCsrf) && $number === 3) {
        $texts['steps'] .= "<li class='step' id='step3'>" . setupPostButton($href, 'menu', "<span>3.</span> {$title}", '', " id='astep3'{$current}") . '</li>';
        continue;
    }
    $texts['steps'] .= "<li class='step' id='step{$number}'><a class='menu' id='astep{$number}'{$current}"
        . " href='{$href}'><span>{$number}.</span> {$title}</a></li>";
}

$layout =
"<!doctype html>
<html lang='bg'>
<head>
<meta http-equiv=\"Content-Type\" content=\"text/html; charset=UTF-8\">
<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">
<title>bgERP - настройване на системата (стъпка [#currentStep#] )</title>
[#styles#]


<link  rel=\"shortcut icon\" 
href=\"data:image/icon;base64,AAABAAEAEBAAAAAAAABoBAAAFgAAACgAAAAQAAAAIAAAAAEAIAAAAAAAAAQAAAAAAAAAAAAAAAAAAAAAAABaALPDWgCzw1oAs8N" . 'aALPDWgCzw////wDjqQD/46kA/+OpAP/jqQD/////AAB79eAAe/XgAHv14AB79eAAe/XgWgCzw1oAs8NaALPDWgCzw1oAs8P///8A46kA/+OpAP/jqQD/46kA/////wA' . 'Ae/XgAHv14AB79eAAe/XgAHv14FwAvLBcALywXAC8sFwAvLBcALyw////AO+4AO3vuADt77gA7e+4AO3///8AAJb34wCW9+MAlvfjAJb34wCW9+NfAMqcXwDKnF8Aypx' . 'fAMqcXwDKnP///wDxugDo8boA6PG6AOjxugDo////AACa+OQAmvjkAJr45ACa+OQAmvjkXwDKnF8AypxfAMqcXwDKnF8Aypz///8A8sUAzfPIAMXzyADF8sQAzv///wA' . 'ApvjLAK35vgCu+b4AqvnEAKr5xP///wD///8A////AP///wD///8A////AP///wD///8A////AP///wD///8A////AP///wD///8A////AP///wAAfS/MAH0vzAB9L8w' . 'AfS/MAH0vzP///wABAAXgAQAF4AEABeABAAXg////AAB9L8wAfS/MAH0vzAB9L8wAfS/MAIs9yACLPcgAiz3IAIs9yACLPcj///8AAQAF4AEABeABAAXgAQAF4P///wA' . 'Aiz3IAIs9yACLPcgAiz3IAIs9yACZTMUAmUzFAJlMxQCZTMUAmUzF////AAEABeABAAXgAQAF4AEABeD///8AAJlMxQCZTMUAmUzFAJlMxQCZTMUAql3BAKpdwQCqXrw' . 'Aql6+AKpdwv///wABAAXgAQAE4AEABOABAAXg////AACqXcIAql6+AKpevACqXcIAql3C////AP///wD///8A////AP///wD///8A////AP///wD///8A////AP///wD' . '///8A////AP///wD///8A////AABu9N4AbvTeAG703gBu9N4AbvTe////AN6hAP/eoQD/3qEA/96hAP////8AWQCuy1kArstZAK7LWQCuy1kArssAivbiAIr24gCK9uI' . 'AivbiAIr24v///wDqswD76rMA++qzAPvqswD7////AFoAt7haALe4WgC3uFoAt7haALe4AJr45ACa+OQAmvjkAJr45ACa+OT///8A8boA6PG6AOjxugDo8boA6P///wB' . 'dAMOkXQDDpF0Aw6RdAMOkXQDDpACa+OQAmvjkAJr45ACa+OQAmvjk////APG6AOjxugDo8boA6PG6AOj///8AYQDUkWEA1JFhANSRYQDUkWEA1JEAmvjkAJr45ACa+OQ' . 'AmvjkAJr45P///wDxugDo8boA6PG6AOjxugDo////AGEA1JFhANSRYQDUkWEA1JFhANSRBCAAAAQgAAAEIAAABCAAAAQgAAD//wAABCAAAAQgAAAEIAAABCAAAP//AAA' . "EIAAABCAAAAQgAAAEIAAABCAAAA==\" type=\"image/x-icon\">
<script type=\"text/javascript\"></script>
<meta name=\"format-detection\" content=\"telephone=no\">
<meta name=\"robots\" content=\"noindex,nofollow\">
[#scripts#]
</head>
<body class='setup-body'>
<h1><table id='logo' aria-hidden='true'>
    <tr>
        <td style='background-color:#F79600'> </td>
        <td style='background-color:#00B8EF'> </td>
        <td style='background-color:#CA005F'> </td>
    </tr>
    <tr>
        <td style='background-color:#4C9900'> </td>
        <td style='background-color:#050001'> </td>
        <td style='background-color:#4C9900'> </td>
    </tr>
    <tr>
        <td style='background-color:#CA005F'> </td>
        <td style='background-color:#00B8EF'> </td>
        <td style='background-color:#F79600'> </td>
    </tr>
    </table>bgERP <span>Настройване на системата</span></h1>
<div class='holder'>
<ul class='msg steps' aria-label='Стъпки'>[#steps#]</ul>
[#body#]

<!-- filled_with_start_initialization_JS --!>
        
</div>
</body>
</html>";

// 1. Проверка дали имаме config файл.
// 2. Проверка за връзка към MySQL
// 3. Проверка дали може да се чете/записва в UPLOADS, TMP, SBF
// 4. Проверка за необходимите модули на PHP
// 4. Провека за необходимите модули на Apache
// 6. Показване на прогрес барове
// 7. Стартиране на инсталацията

if (function_exists('opcache_reset')) {
    opcache_reset();
}

// Стъпка 1: Лиценз
if ($step == 1) {
    $licenseText =  markdown_Render::Convert(file_get_contents(__DIR__ . '/../LICENSE.md'), true);
    $texts['body'] = "<ul class='msg stats license-actions'><li>" .
        "\n<a href='{$nextUrl}'>Ако приемате лиценза по-долу, може да продължите »</a></li></ul>";
    $texts['body'] .= "\n<div id='license'>" . $licenseText . '</div>';
    $texts['body'] .= "\n<ul class='msg stats license-actions'><li>" .
        "\n<a href='{$nextUrl}'>Ако приемате лиценза по-горе, може да продължите »</a></li></ul>";
}


// Стъпка 2: Обновяване
if ($step == 2) {
    $log = array();
    $lockUpdate = ($_GET['lockUpdate'] ?? null) !== '0';

    // Минимална версия на PHP, при която е позволено обновяване / превключване към бранч (dev)
    // Заб.: При по-стар PHP НЕ позволяваме превключване от release tag (detached HEAD) към бранч,
    // защото така може да се изтегли по-нов код с несъвместим синтаксис.
    $minPhpForUpdate = '7.4.3';
    $phpVersionOkForUpdate = version_compare(PHP_VERSION, $minPhpForUpdate, '>=');

    $doUpdate = isset($_GET['update']);
    $doRevert = isset($_GET['revert']);
    $doCheckout = isset($_GET['checkout']);

    $checkUpdate = $doUpdate || $doRevert || $doCheckout;

    $repos = core_App::getRepos();
    $reposLastDate = '';

    switch ($checkUpdate) {
        // Не се изисква сетъп
        case false:
            $reposLastDate = "<table class='repos'><tr><th>Хранилище</th><th>Последен комит</th><th>Клон</th></tr>";
            foreach ($repos as $repoPath => $branch) {
                $reposLastDate .= '<tr><td>' . htmlspecialchars(basename($repoPath), ENT_QUOTES, 'UTF-8') . '</td><td>'
                    . gitLastCommitDate($repoPath, $log) . '</td><td>'
                    . htmlspecialchars((string) gitCurrentBranch($repoPath, $log), ENT_QUOTES, 'UTF-8') . '</td></tr>';
            }
            $reposLastDate .= '</table>';

            // Показваме бутони за ъпдейтване и информация за състоянието
            $verTag = core_Updates::getNewVersionTag();
            if ($verTag) {
                $links[] = "inf|{$selfUrl}&amp;update&amp;checkoutMaxVersion|Превключване на следваща версия $verTag »||";
            } else {
                $links[] = "inf|{$selfUrl}&amp;update|Проверка за по-нова версия »||";
            }
            $links[] = "wrn|{$nextUrl}|Продължаване без обновяване »";
            break;
        case true:
            $update = $_GET['update'] ?? null;
            $revert = $_GET['revert'] ?? null;
            $checkoutMaxVersion = isset($_GET['checkoutMaxVersion']);
            $checkout = $_GET['checkout'] ?? null;

            $selectedRepos = array();
            foreach ($repos as $repoPath => $branch) {
                if (basename($repoPath) === $update) {
                    $selectedRepos[] = $repoPath;
                }
            }
            $updateWithoutLock = !$lockUpdate && !$doRevert && !$doCheckout && !$checkoutMaxVersion && ($update === 'all' || count($selectedRepos) === 1);

            // Ако PHP е по-старо от минималната версия, забраняваме обновяване на кода
            $wantsCodeUpdate = (!empty($update) && $update !== '0') || !empty($checkout);
            
            // Ако се иска превключване към бранч (checkout), но PHP е под минимума – забраняваме.
            if (!empty($checkout) && !$phpVersionOkForUpdate) {
                $log[] = "err:Превключването към бранч е забранено при PHP " . PHP_VERSION . " (< {$minPhpForUpdate}). Кодът остава на release tag.";
                $log[] = "wrn:Препоръка: прехвърлете системата на PHP >= {$minPhpForUpdate}.";
                $links[] = "inf|{$nextUrl}|Продължете »";
                break;
            }

            if (!$phpVersionOkForUpdate && $wantsCodeUpdate) {
                $log[] = "err:Текущата PHP версия (" . PHP_VERSION . ") е много стара. Обновяването на кода е забранено.";
                $log[] = "wrn:Прехвърлете системата на PHP версия поне " . $minPhpForUpdate . " и стартирайте обновяването отново.";

                // Показваме само линк за продължаване (без обновяване)
                $links[] = "inf|{$nextUrl}|Продължете, без да обновявате кода »";
                break;
            }
            
            $updateAction = null;
            if ($checkoutMaxVersion) {
                $updateAction = 'Обновяване на системата - следваща версия на bgerp';
            } elseif ($update === 'all') {
                $updateAction = 'Обновяване на системата - всички хранилища';
            } elseif (count($selectedRepos)) {
                $updateAction = 'Обновяване на системата - хранилище: ' . $update;
            }
            if ($updateAction && !core_Packs::isFirstSetup()) {
                $updateAction .= ($updateWithoutLock || $checkoutMaxVersion) ? ' - без заключване' : ' - със заключване';
                core_Packs::logWrite($updateAction);
                // Setup приключва без стандартното събитие Shutdown.
                log_Data::flush();
            }

            if ($checkoutMaxVersion) {
                $links[] = checkoutMaxVersion($log) === false
                    ? "wrn|{$nextUrl}|Превключването не завърши. Продължаване с наличния код »"
                    : "inf|{$nextUrl}|Продължете »";
                break;
            }
            
            // Масив - лог за извършените действия
            $newVer = 0;
            $changed = 0;
            $failed = false;
            
            foreach ($repos as $repoPath => $branch) {
                $repoName = basename($repoPath);

                // Текущият бранч (при tag checkout е 'HEAD' = detached HEAD)
                $currBranch = gitCurrentBranch($repoPath, $log);
                if (!$currBranch) {
                    $log[] = 'err:[' . htmlspecialchars($repoName, ENT_QUOTES, 'UTF-8') . '] Не може да се определи текущият клон.';
                    $failed = true;
                    continue;
                }

                if (!isset($branch)) {
                    $branch = $currBranch;
                }

                // Ако сме на release tag (detached HEAD) и PHP е под минимума,
                // НЕ позволяваме автоматично превключване към бранч (dev), за да не се дръпне по-нов код.
                if (!$phpVersionOkForUpdate && $currBranch === 'HEAD') {
                    if (!empty($branch) && $branch !== 'HEAD') {
                        $log[] = "wrn:[{$repoName}] PHP (" . PHP_VERSION . ") < {$minPhpForUpdate}. Репозиторито е на release tag (detached HEAD) – пропускаме превключване към бранч '{$branch}'.";
                    }
                } else {
                    // Без заключване променяме кода само на избраните хранилища.
                    if ($branch && (!$updateWithoutLock || $update === 'all' || $update === $repoName) && !gitSetBranch($repoPath, $log, $branch)) {
                        $failed = true;
                        continue;
                    }
                }
                     
                // Ако имаме команда за revert на репозиторито - изпълняваме я
                if ($revert == $repoName && !gitRevertRepo($repoPath, $log)) {
                    $failed = true;
                }
                
                // Ако имаме команда за обновяване на репозитори - изпълняваме я
                $pullFailed = false;
                if ($update === $repoName || $update === 'all') {
                    if (!$updateWithoutLock) {
                        core_SystemLock::block('Pulling new bgERP code...', 7);
                    }
                    $pullFailed = !gitPullRepo($repoPath, $log, $branch);
                }
                 
                // Проверяваме за променени файлове в репозитори или за нова версия
                $localChanges = gitHasChanges($repoPath, $log);
                if ($pullFailed || $localChanges === null) {
                    $failed = true;
                }
                if ($localChanges) {
                    $links[] = "wrn|{$selfUrl}&amp;revert={$repoName}|В <b>[{$repoName}]</b> има променени файлове. Възстановете ги »";
                    $changed++;
                } elseif (!$pullFailed && $localChanges !== null) {
                    // При отказ не чакаме втори fetch за същото хранилище.
                    $available = gitHasNewVersion($repoPath, $log, $branch, $revision, $behind);
                    if ($available === null) {
                        $failed = true;
                    }
                    if (!$available) {
                        continue;
                    }
                    if ($phpVersionOkForUpdate) {
                        $commits = $behind ? $behind . ($behind == 1 ? ' комит напред' : ' комита напред') : 'Смяна на клон';
                        $label = htmlspecialchars($repoName, ENT_QUOTES, 'UTF-8');
                        $links[] = "repo-update|{$selfUrl}&amp;update=" . rawurlencode($repoName)
                            . "|<b>{$label}</b><span class='commits'>{$commits}</span><span class='update-action'>Обновете »</span>";
                    } else {
                        $links[] = "err|{$selfUrl}|Има по-нова версия на <b>[{$repoName}]</b>, но обновяването е забранено (PHP " . PHP_VERSION . " &lt; {$minPhpForUpdate}).";
                    }
                    $newVer++;
                }
            }
            if ($newVer > 1 && !$changed && $phpVersionOkForUpdate) {
                $links[] = "new|{$selfUrl}&amp;update=all|Обновете едновременно цялата система »";
            }
            
            if ($failed) {
                $links[] = "wrn|{$nextUrl}|Не всички хранилища са проверени или обновени. Продължаване с наличния код »";
            } elseif ($newVer || $changed) {
                $links[] = "wrn|{$nextUrl}|Продължете, без да променяте системата »";
            } else {
                $links[] = "inf|{$nextUrl}|Вие имате последната версия на <b>bgERP</b>, може да продължите »";
            }
            
            break;
    }
        
    $lockChecked = $lockUpdate ? " checked='checked'" : '';
    $texts['body'] = "<h2>Обновяване на кода</h2>
        <div class='lock-option'>
        <label><input type='checkbox' id='lockUpdate'{$lockChecked}> Заключване при обновяване</label>
        <p>Отметката важи само за изтеглянето на новия код. При инициализация системата винаги се заключва.</p>
        </div><div id='setupUpdateLinks'>" . linksToHtml($links) . '</div>';
    $texts['body'] .= "<script>
        (function () {
            var checkbox = document.getElementById('lockUpdate');
            var links = document.querySelectorAll('#setupUpdateLinks a, #setupUpdateLinks form');
            function updateLockLinks() {
                for (var i = 0; i < links.length; i++) {
                    var attr = links[i].tagName === 'FORM' ? 'action' : 'href';
                    var url = new URL(links[i][attr]);
                    if (url.searchParams.get('step') === '2' && url.searchParams.has('update')) {
                        url.searchParams.set('lockUpdate', checkbox.checked ? '1' : '0');
                        links[i][attr] = url.href;
                    }
                }
            }
            checkbox.addEventListener('change', updateLockLinks);
            updateLockLinks();
        }());
        </script>";
            
    // Статистика за различните класове съобщения
    $stat = array();
    
    $texts['body'] = ($texts['body'] ?? '') . logToHtml($log, $stat);
    $texts['body'] .= $reposLastDate;
    if (!empty($setupCsrf)) {
        $texts['body'] .= "<p>Клоновете и комитите се запазват преди промяна. <a href='?Step=BackReset'>Връщане на кода</a></p>";
    } elseif (defined('EF_SALT') && EF_SALT && defined('EF_INDEX_PATH') && is_file(__DIR__ . '/SetupRecovery.class.php')) {
        $texts['body'] .= "<p class='wrn'>Входът е през стара връзка. За връщане с бисквитка отворете обновяването от Пакети през HTTPS.</p>";
    }
}


// Ако се намираме на стъпка 3: Проверки
if ($step == 3) {

    $log = array();

    // Проверяваме дали имаме достъп за четене/запис до следните директории
    $log[] = 'h:Проверка и създаване на работните директории:';

    $folders = array(
        EF_SBF_PATH, // sbf root за приложението
        EF_TEMP_PATH, // временни файлове
        EF_UPLOADS_PATH // файлове на потребители
    );
        
    foreach ($folders as $path) {
        if (!is_dir($path)) {
            if (!mkdir($path, 0744, true)) {
                $log[] = "err:Не може да се създаде директорията: <b>`{$path}`</b>";
            } else {
                $log[] = "new:Създадена е директория: <b>`{$path}`</b>";
            }
        } else {
            if (!is_writable($path)) {
                $log[] = "err:Не може да се записва в директорията: <b>`{$path}`</b>";
            } else {
                $log[] = "inf:Налична директория: <b>`{$path}`</b>";
            }
        }
    }
    
    // Проверка дали локалните URL-та работят
    $log[] = 'h:Проверка дали локалните URL-та работят:';
    $res = @file_get_contents("{$localUrl}&step=testSelfUrl", false, $context, 0, 32);

    if ($res == $flagOK) {
        $log[] = 'inf:Локалните URL-та се достъпват';
    } else {
        $log[] = 'wrn:Локалните URL-та не се достъпват. Задайте стойност на константата BGERP_ABSOLUTE_HTTP_HOST или нагласете файла hosts, така че от PHP да се достъпват локалните URL';
    }

    // Необходими модули на PHP
    $log[] = 'h:Проверка за необходимите PHP модули:';
    $requiredPhpModules = array('imap', 'calendar', 'Core', 'ctype', 'date',
                                'exif', 'filter', 'ftp', 'gd', 'iconv', 'json',
                                'mbstring', 'mysqli', 'pcre', 'session', 'SimpleXML',
                                'SPL', 'standard', 'tokenizer', 'xml', 'zlib', 'soap', 'curl');
    
    $activePhpModules = get_loaded_extensions();
    
    foreach ($requiredPhpModules as $module) {
        if (in_array($module, $activePhpModules)) {
            $log[] = "inf:Наличен PHP модул: <b>`{$module}`</b>";
        } else {
            $log[] = "err:Липсващ PHP модул: <b>`{$module}`</b>";
        }
    }


    // Необходими модули на Apache
    $log[] = 'h:Проверка за необходимите Apache модули:';

    $requiredApacheModules = array('core', 'mod_headers', 'mod_mime', 'mod_rewrite', 'mod_deflate');
    
    
    if (function_exists('apache_get_modules')) {
        $activeApacheModules = apache_get_modules();
        
        foreach ($requiredApacheModules as $module) {
            if (in_array($module, $activeApacheModules)) {
                $log[] = "inf:Наличен Apache модул: <b>`{$module}`</b>";
            } else {
                $log[] = "err:Липсващ Apache модул: <b>`{$module}`</b>";
            }
        }
    } else {
        $log[] = 'inf:Apache не работи с mod-php';
    }
    

    // Проверка за налични програми
    if (!core_Os::isWindows()) {
        // Необходими програми на сървъра
        $log[] = 'h:Проверка за необходимите програми на сървъра:';
        
        $requiredPrograms = array('wget');
        
        foreach ($requiredPrograms as $program) {
            if (@exec('which ' . escapeshellcmd($program))) {
                $log[] = "inf:Налична програма: <b>`{$program}`</b>";
            } else {
                $log[] = "wrn:Липсваща програма: <b>`{$program}`</b>";
            }
        }
        
        $log[] = 'h:Проверка за необходимите параметри на сървъра:';
        
        $minMemoryLimit = 1000000;
        $memoryLimit = core_Os::getMemoryLimit();
        
        if (isset($memoryLimit)) {
            if ($memoryLimit > $minMemoryLimit) {
                $log[] = 'inf:Достатъчна оперативна памет';
            } else {
                if ($memoryLimit < (($minMemoryLimit / 2) + ($minMemoryLimit / 40))) {
                    $log[] = 'err:Оперативната памет е под допустимите минимални стойности';
                } else {
                    $log[] = 'wrn:Оперативната памет е под препоръчителните стойности';
                }
            }
        }
        
        $freeMemory = core_Os::getFreeMemory();
        if (isset($freeMemory)) {
            if ($freeMemory > ($minMemoryLimit / 10)) {
                $log[] = 'inf:Достатъчна свободна оперативна памет';
            } else {
                if ($memoryLimit < ($minMemoryLimit / 20)) {
                    $log[] = 'err:Свободната оперативната памет е под допустимите минимални стойности';
                } else {
                    $log[] = 'wrn:Свободната оперативната памет е под препоръчителните стойности';
                }
            }
        }
        
        $minFreeSpace = 200000;
        $freeRootSpace = core_Os::getFreePathSpace(EF_ROOT_PATH);
        $freeSbfSpace = core_Os::getFreePathSpace(EF_SBF_PATH);
        $freeTempSpace = core_Os::getFreePathSpace(EF_TEMP_PATH);
        
        $freeSpace = min(array($freeRootSpace, $freeSbfSpace, $freeTempSpace));
        
        if (isset($freeSpace)) {
            if ($freeSpace > $minFreeSpace) {
                $log[] = 'inf:Достатъчно свободно място на диска';
            } else {
                if ($freeSpace < $minFreeSpace / 2) {
                    $log[] = 'err:Свободното място в диска е под допустимите стойности';
                } else {
                    $log[] = 'wrn:Свободното място в диска е под препоръчителните стойности';
                }
            }
        }
    }
    
    // Проверка за връзка с MySQL сървъра
    $log[] = 'h:Проверка на сървъра на базата данни:';
    if (defined('EF_DB_USER') && defined('EF_DB_HOST') && defined('EF_DB_PASS') && defined('EF_DB_NAME')) {
        $DB = new core_Db(); 
        try {
            $DB->connect(true);
            $log[] = 'inf:Успешна връзка със сървъра: <b>`' . EF_DB_HOST .' `</b>';
        } catch (core_Exception_Expect $e) {
            $log[] = 'err: ' . $e->getMessage();
            reportException($e);
        }
    } else {
        $log[] = 'err:Недефинирани константи за връзка със сървъра на базата данни';
    }
    
    // Проверка за връзка с базата за LOG-те
    $log[] = 'h:Проверка на сървъра за LOG таблиците:';
    if (defined('LOG_DB_USER') && defined('LOG_DB_HOST') && defined('LOG_DB_PASS') && defined('LOG_DB_NAME')) {
        $DB =  cls::get(
                'core_Db',
                array('dbName' => LOG_DB_NAME,
                    'dbUser' => LOG_DB_USER,
                    'dbPass' => LOG_DB_PASS,
                    'dbHost' => LOG_DB_HOST,
                ));
        try {
            $DB->connect(true);
            $log[] = 'inf:Успешна връзка с LOG сървъра: <b>`' . LOG_DB_HOST .' : '. LOG_DB_NAME . ' `</b>';
        } catch (core_Exception_Expect $e) {
            $log[] = 'err: ' . $e->getMessage();
            reportException($e);
        }
    } else {
        $log[] = 'wrn: Недефинирани константи за връзка със сървъра за LOG таблиците';
    }
    

    // Ако не са дефинирани някой от константите EF_USERS_PASS_SALT, EF_SALT, EF_USERS_HASH_FACTOR ги дефинираме в bgerp.conf.php
    $consts = array();
    
    // Име на приложението
    if (!defined('EF_APP_TITLE')) {
        $consts['EF_APP_TITLE'] = 'bgERP';
    }
    
    // "Подправка" за кодиране на паролите
    if (!defined('EF_USERS_PASS_SALT')) {
        $consts['EF_USERS_PASS_SALT'] = getRandomString();
    }
    
    // Обща сол
    if (!defined('EF_SALT')) {
        $efSaltGenerated = $consts['EF_SALT'] = getEF_SALT();
    }
    
    // Препоръчителна стойност между 200 и 500
    if (!defined('EF_USERS_HASH_FACTOR')) {
        $consts['EF_USERS_HASH_FACTOR'] = 200;
    }
       
    if (!empty($consts)) {
        $log[] = 'h:Задаваме константи :';
    }

    $paths = array(
        'index-tpl' => EF_APP_PATH . '/_docs/webroot/index.php',
        'index' => EF_INDEX_PATH . '/index.php',
        'index-cfg' => EF_INDEX_PATH . '/index.cfg.php',
        'config' => EF_ROOT_PATH . '/conf/' . EF_APP_NAME . '.cfg.php',
        );
        
    if (file_exists($paths['config'])) {
        $resetCache = false;
        $src = file_get_contents($paths['config']);
        // В конфигурационния файл задаваме незададените константи
        if (!empty($consts)) {
            $constsLog = '';
            foreach ($consts as $name => $value) {
                $src .= "\n";
                $src .= "// Добавено от setup.inc.php \n";
                $src .= "DEFINE('" . $name . "', '{$value}');\n";
                $constsLog .= ($constsLog) ? ', ' . $name : $name;
            }
            if (false === @file_put_contents($paths['config'], $src)) {
                $log[] = 'err: Недостатъчни права за добавяне в <b>`' . $paths['config'] . '`</b>';
            } else {
                $log[] = "new: Записани константи <b>{$constsLog}</b>";
                $resetCache = true;
            }
        }
        if (defined('EF_DB_USER') && defined('EF_DB_PASS') && is_writable($paths['config'])) {
            if (EF_DB_USER == 'root' && EF_DB_PASS == 'USER_PASSWORD_FOR_DB') {
                $passwordDB = getRandomString();
                // Опитваме да сменим паролата на mysql-a
                @exec("mysqladmin -uroot -pUSER_PASSWORD_FOR_DB password {$passwordDB}", $output, $returnVar);
                if ($returnVar == 0) {
                    $src = str_replace('USER_PASSWORD_FOR_DB', $passwordDB, $src);
                    @file_put_contents($paths['config'], $src);
                    $log[] = 'new: Паролата на root на mysql-a е сменена';
                    $resetCache = true;
                } else {
                    $log[] = 'wrn: Паролата на root на mysql-a не е сменена - използвате шаблонна парола, която се разпространява с имиджите на bgERP';
                }
            }
        }
        
        if ($resetCache) {
            if (function_exists('opcache_reset')) {
                opcache_reset();
            }
        }
    }
    $log[] = 'h:Изчисляване на контролни суми (MD5):';
            
    foreach ($paths as $key => $path) {
        if (file_exists($path)) {
            $src = file_get_contents($path);
            $hashs[$key] = md5($src);
            $log[] = "inf:{$path} => <small>`" . $hashs[$key] . '`</small>';
        } else {
            $log[] = 'err:Липсва файла <b>`' . $path . '`</b>';
        }
    }

    if (isset($hashs['index-tpl'], $hashs['index']) && ($hashs['index-tpl'] != $hashs['index'])) {
        $log[] = 'wrn:Файлът <b>`index.php`</b> се различава от шаблона';
    }


    // Статистика за различните класове съобщения
    $stat = array();
    $texts['body'] = ($texts['body'] ?? '') . logToHtml($log, $stat);
    
    $errors = $stat['err'] ?? 0;
    $warnings = $stat['wrn'] ?? 0;
    if ($errors) {
        $action = "err|{$selfUrl}|Отстранете грешките и опитайте пак...";
    } elseif ($warnings) {
        $action = "wrn|{$nextUrl}|Има предупреждения. Ще продължите ли нататък? »";
    } else {
        $action = "inf|{$nextUrl}|&#10003; Всичко е наред. Продължете с инициализирането »";
    }
    $heading = "<h2 class='check-title'><span>Проверки на системата</span>";
    if ($errors) {
        $heading .= " <a href='#check-err' class='debug-error'>Грешки · {$errors}</a>";
    }
    if ($warnings) {
        $heading .= " <a href='#check-wrn' class='debug-warning'>Предупреждения · {$warnings}</a>";
    }
    $texts['body'] = $heading . '</h2>' . linksToHtml(array($action)) . $texts['body'];
}

// Ако се намираме на етапа на инициализиране, по-долу стартираме setup-а
if ($step == 4) {
    $stat = $log = array();
    $texts['body'] = "<h2>Инициализиране на системата</h2>"
        . "<p class='hint'>Докато се инициализират пакетите, системата ще бъде заключена за потребителите.</p>";
    $links = array("new|{$nextUrl}|Стартиране на инициализацията »");

    // Ако базата не е празна и се намираме в dev бранча - даваме възможност за директно стартиране
    if(getDbRows() > 0) {
        if (strtolower(BGERP_GIT_BRANCH) == 'dev') {
            $links[] = "secondary|{$selfUrl}&cancel| Стартирай bgERP »";
        }
    } elseif(getDbRows() === 0) {
        if(defined('BGERP_BACKUP_RESTORE_PATH')) {
            if(!is_dir(BGERP_BACKUP_RESTORE_PATH)) {
                $log[] .= "err: Не е директория `" . BGERP_BACKUP_RESTORE_PATH . "`";
            } elseif(!is_readable(BGERP_BACKUP_RESTORE_PATH)) {
                $log[] .= "err: Няма права за четене в `" . BGERP_BACKUP_RESTORE_PATH . "`";
            } elseif(file_exists(BGERP_BACKUP_RESTORE_PATH . 'app.cfg.php.zip')) {
                $log[] .= "err: Липсва файла `" . BGERP_BACKUP_RESTORE_PATH . "/app.cfg.php.zip`";
            } else {
                $links[] = 'secondary|' . setupStepUrl($selfUrl, 'restore') . '| Възстановяване от BACKUP »';
            }
        }
    } else {
        $texts['body'] .= "<h2 class='debug-error'>Има проблем с връзката с базата данни</h2>";
    }

    // Статистика за различните класове съобщения
    
    $texts['body'] .= linksToHtml($links) . logToHtml($log, $stat);
}

if(substr($step, 0, 7) == 'restore') {
    $log = array();
    $res = core_Backup::restore($log); 
    if($res) {
        $texts['body'] .= linksToHtml(array("new|{$selfUrl}&cancel| Стартирай bgERP »"));
    } else {
        $log[] .= "err: Неуспешно възстановяване от backup";
    }

    // Статистика за различните класове съобщения
    $stat = array();
    $texts['body'] = ($texts['body'] ?? '') . logToHtml($log, $stat);

}

if ($step == 5) {
    // Първоначално изтриване на Log-a
    if (file_put_contents(EF_SETUP_LOG_PATH, '', LOCK_EX) === false
        || !file_put_contents(EF_SETUP_LOG_PATH . '.result', 'pending', LOCK_EX)) {
        halt('Не може да се запише логът на инициализацията.');
    }
    releaseSetupWorker($setupWorker);
    // Двете заявки запазват пътя и порта на браузъра, с точно една стойност за step.
    $progressUrl = '?' . parse_url(addParams($selfUrl, array('step' => 'setup')), PHP_URL_QUERY);
    $startUrl = '?' . parse_url(addParams($selfUrl, array('step' => 'start')), PHP_URL_QUERY);
    $texts['body'] = ($texts['body'] ?? '') . "<iframe src='" . htmlspecialchars($progressUrl, ENT_QUOTES, 'UTF-8')
        . "' name='init' id='init' title='Инициализация на системата'></iframe>";

    $startMethod = !empty($setupCsrf) ? 'POST' : 'GET';
    $startBody = !empty($setupCsrf) ? "new URLSearchParams({setupCsrf: '{$setupCsrf}'})" : 'null';
    $jsStart = "<script>
        var xmlHttp = new XMLHttpRequest();
        xmlHttp.open('{$startMethod}', " . json_encode($startUrl, JSON_HEX_TAG) . ", true);
        xmlHttp.send({$startBody});
    </script>";
    // При прекъсната връзка презареждаме само журнала. Повторение на стъпка 5 би стартирало пакетите отначало.
    $jsStart .= <<<'HTML'
<script>
(function () {
    var frame = document.getElementById('init');
    var last = Date.now(), retries = 0;
    var monitor = setInterval(function () {
        var doc = frame.contentDocument;
        if (doc && doc.querySelector('#startHeader .stats')) {
            clearInterval(monitor);
            return;
        }
        if (doc && frame.contentWindow.setupPulse) last = Math.max(last, frame.contentWindow.setupPulse);
        // След резултата остава проверката за нов код, която може да отнеме минута.
        var timeout = doc && doc.getElementById('startHeader') ? 90000 : 30000;
        if (Date.now() - last < timeout) return;
        if (++retries > 3) {
            clearInterval(monitor);
            var link = document.createElement('a');
            link.href = frame.src;
            link.target = frame.name;
            link.textContent = 'Прекъсната връзка. Заредете отново само журнала »';
            frame.parentNode.insertBefore(link, frame);
            return;
        }
        last = Date.now();
        frame.src = frame.src;
    }, 5000);
}());
</script>
HTML;
    $layout = str_replace('<!-- filled_with_start_initialization_JS --!>', $jsStart, $layout);
}

/**********************************
 * Setup на bgerp
 **********************************/
if ($step == 'setup') {

    // Подтиска използването на сесията на сесията.
    core_Session::$mute = true;

    set_time_limit(1000);

    // Ориентирът е последният завършен журнал на тази инсталация.
    // При първо изпълнение ползваме приблизителния обем на стандартна инсталация.
    $rowsFile = EF_SETUP_LOG_PATH . '.rows';
    $expectedRows = is_file($rowsFile) ? (int) @file_get_contents($rowsFile) : 0;
    if ($expectedRows <= 0) $expectedRows = 25000;
    $logOffset = $logRows = $percents = 0;
    
    
    contentFlush("<!doctype html><html lang='bg'><head><meta charset='utf-8'>");
    contentFlush($texts['styles']);
    contentFlush(<<<'HTML'
</head>
<body class="progress-view">
<div id="progress">
    <h2 id="progressTitle">Инициализация на системата</h2>
    <span id="progressPercents" role="status">0 %</span>
    <div id="progressTrack"><div id="progressIndicator"></div></div>
</div>
<div class="issues" id="issueSummary">
    <section>
        <h3 id="errorTitle">Грешки
            <button type="button" id="copyErrors" aria-controls="errors" aria-live="polite" title="Копирай текста на всички грешки">Копирай всички</button>
            <b id="errorCount" aria-live="polite">0</b>
        </h3>
        <div class="issue-list" id="errors" data-empty="Няма записани грешки" aria-labelledby="errorTitle"></div>
    </section>
    <section>
        <h3 id="warningTitle">Предупреждения <b id="warningCount" aria-live="polite">0</b></h3>
        <div class="issue-list" id="warnings" data-empty="Няма записани предупреждения" aria-labelledby="warningTitle"></div>
    </section>
</div>
<div class="log-area">
    <h3 class="log-title" id="logTitle">Пълен журнал
        <span class="change-total" title="Брой съобщения за промени в базата данни">Промени <b id="changeCount">0</b></span>
    </h3>
    <div id="setupLog" tabindex="0" role="region" aria-labelledby="logTitle"></div>
</div>
<script>
var log = document.getElementById('setupLog');
var changes = 0;
var followLog = true;
log.onscroll = function () {
    followLog = log.scrollHeight - log.clientHeight - log.scrollTop <= 4;
};
function scrollSetupLog() {
    if (followLog) log.scrollTop = log.scrollHeight;
}
window.addEventListener('resize', scrollSetupLog);

var copyErrors = document.getElementById('copyErrors');
var copyReset;
copyErrors.onclick = function () {
    var list = document.getElementById('errors');
    var messages = [];
    for (var i = 0; i < list.children.length; i++) {
        messages.push(list.children[i].textContent.trim());
    }
    if (!messages.length) return;
    var text = messages.join('\n\n');

    function showCopyStatus(label) {
        clearTimeout(copyReset);
        copyErrors.textContent = label;
        copyReset = setTimeout(function () { copyErrors.textContent = 'Копирай всички'; }, 2200);
    }

    function copied() { showCopyStatus('Копирани ' + messages.length); }

    // При HTTP или отказан достъп до клипборда копираме само текста, без адресите на връзките.
    function copySelection() {
        var field = document.createElement('textarea');
        field.className = 'error-copy-text';
        field.readOnly = true;
        field.value = text;
        field.setAttribute('aria-label', 'Избрани грешки за ръчно копиране');
        list.parentNode.insertBefore(field, list);
        field.focus();
        field.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (ignore) {}
        if (ok) {
            field.remove();
            copyErrors.focus();
            copied();
        } else {
            // При пълна забрана оставяме целия текст маркиран за ръчно копиране.
            showCopyStatus('Копирай ръчно');
            field.onblur = function () { field.remove(); };
        }
    }

    try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(copied, copySelection);
            return;
        }
    } catch (ignore) {}
    copySelection();
};

function collectSetupIssues(part) {
    // Една промяна е един отчетен ред, независимо от броя оцветени полета в него.
    changes += part.querySelectorAll('li.debug-new, li.debug-update').length;
    document.getElementById('changeCount').textContent = changes;
    var issues = part.querySelectorAll('.debug-error, .debug-warning');
    for (var i = 0; i < issues.length; i++) {
        var row = issues[i];
        if (!part.contains(row)) continue;
        var type = row.classList.contains('debug-error') ? 'error' : 'warning';
        // Някои checkConfig() връщат собствен <li>. Браузърът затваря външния преди текста.
        if (type === 'warning') {
            var detail = row.nextElementSibling;
            if (/^(?:\|\*)?$/.test(row.textContent.trim()) && detail && detail.matches('li.red')) {
                row.textContent = '';
                while (detail.firstChild) row.appendChild(detail.firstChild);
                detail.remove();
            }
            if (!row.childElementCount && row.textContent.indexOf('|*') !== -1) {
                row.textContent = row.textContent.replace(/\|([^|]+)\|\*/g, '$1').replace(/\|\*/g, '');
            }
        }
        var list = document.getElementById(type + 's');
        var count = document.getElementById(type + 'Count');
        var link = document.createElement('a');
        if (!row.id) row.id = 'setup-' + type + '-' + list.childElementCount;
        link.href = '#' + row.id;
        link.title = 'Покажи в пълния журнал';
        link.className = 'debug-' + type;
        link.textContent = row.innerText || row.textContent;
        list.appendChild(link);
        list.parentNode.className = 'active';
        count.textContent = list.childElementCount;
        count.className = link.className;
    }
}
</script>
HTML
    );

    $hasNotices = false;
    do {
        // Четем състоянието преди лога, за да включим и последния запис на работния процес.
        $running = setupProcess();
        $result = readSetupResult();
        $setupLog = readSetupLog($logOffset);
        if ($setupLog !== '') {
            // Едно четене може да съдържа хиляди редове без нито един символ за нов ред.
            $logRows += preg_match_all('~<(?:li|h[234])\b~i', $setupLog);
            $nextPercent = min(98, (int) floor(98 * $logRows / $expectedRows));
            if ($nextPercent > $percents) {
                $percents = $nextPercent;
                showSetupProgress($percents);
            }
            $setupLog = setupLogClasses($setupLog);
            if (strpos($setupLog, 'debug-error') !== false || strpos($setupLog, 'debug-warning') !== false) {
                $hasNotices = true;
            }
            // Пълният журнал се допълва независимо от отделните списъци със съобщения.
            $html = json_encode($setupLog, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            contentFlush("<script>
                var part = document.createElement('div');
                part.innerHTML = {$html};
                document.getElementById('setupLog').appendChild(part);
                try {
                    collectSetupIssues(part);
                } catch (error) {
                    document.getElementById('issueSummary').style.display = 'none';
                }
                if (typeof scrollSetupLog === 'function') scrollSetupLog();
            </script>\n");
        }

        if (!$running || in_array($result, array('success', 'partial', 'failed'), true)) {
            break;
        }
        // И при дълга миграция без нови редове връзката с браузъра трябва да остане активна.
        $title = 'Инициализация на системата';
        if ($result === 'running') {
            list($since, , $operation) = core_SystemLock::getLockInfo();
            $elapsed = time() - (int) $since;
            if ($operation) $title = $operation;
            if ($since && $elapsed >= 2) $title .= " · {$elapsed} сек.";
        }
        $title = json_encode($title, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        contentFlush("<script>window.setupPulse = Date.now(); document.getElementById('progressTitle').textContent = {$title};</script>\n");
        sleep(2);
    } while (true);

    contentFlush("<script>document.getElementById('progressTitle').textContent = 'Инициализация на системата';</script>");
    $completed = $result === 'success';
    if ($completed) {
        // Липсващ или недостъпен ориентир не трябва да блокира завършването.
        if ($logRows > 0) @file_put_contents($rowsFile, $logRows, LOCK_EX);
        showSetupProgress(100);
    }

    sleep(1);
    Debug::log('Sleep 1 sec. in ' . __CLASS__);

    // Крайният резултат и връзките остават достъпни и при грешка в скрипта за журнала.
    contentFlush("<div id='startHeader' role='status'>");
    if (!$completed) {
        $status = $result === 'partial'
            ? 'Инициализацията завърши с грешки. Проверете засегнатите пакети.'
            : 'Инициализацията е прекъсната. Проверете журнала преди нов опит.';
        contentFlush("<h3 class='debug-error'>{$status}</h3>");
    } elseif ($hasNotices) {
        contentFlush("<h3 class='wrn'>Инициализацията завърши. Прегледайте съобщенията в журнала.</h3>");
    } else {
        contentFlush("<h3 id='success'>Инициализирането завърши успешно!</h3>");
    }
    
    $links = array();

    if (!$completed) {
        $retryUrl = addParams($selfUrl, array('step' => 3));
        $links[] = "wrn|{$retryUrl}|Повторете проверките »|_parent";
        $links[] = "new|{$appUri}|Стартиране на bgERP »|_parent";
    } else {
        // Показване на линк за обновяване/превключване – само когато наистина има разлика в кода
        // (а не заради LAST_DB_VERSION / тагове).
        $needUpdate = false;
        $needSwitchBranch = false;

        $currBranch = gitCurrentBranch(EF_APP_PATH, $log);

        // При detached HEAD или различен бранч от конфигурирания – предлагаме превключване
        if ($currBranch && ($currBranch == 'HEAD' || $currBranch != BGERP_GIT_BRANCH)) {
            $needSwitchBranch = true;
        } else {
            // Само ако сме на правилния бранч – проверяваме дали remote има нови комити
            $needUpdate = gitHasNewVersion(EF_APP_PATH, $log, BGERP_GIT_BRANCH);
        }


        // При стар PHP не позволяваме превключване от release tag (detached HEAD) към бранч,
        // защото така може да се изтегли по-нов код с несъвместим синтаксис.
        $minPhpForBranchSwitch = '7.4';
        $phpOkForBranchSwitch = version_compare(PHP_VERSION, $minPhpForBranchSwitch, '>=');

        if ($needSwitchBranch && !$phpOkForBranchSwitch) {
            $log[] = "wrn:Кодът е на release tag (detached HEAD), а PHP версията (" . PHP_VERSION . ") е под {$minPhpForBranchSwitch}. Превключването към '" . BGERP_GIT_BRANCH . "' е забранено. Останете на release tag или мигрирайте към PHP >= {$minPhpForBranchSwitch}.";
            $needSwitchBranch = false;
        }

        if ($needUpdate && !$phpOkForBranchSwitch) {
            $log[] = "wrn:Има нови комити в remote, но обновяването е забранено (PHP " . PHP_VERSION . " < {$minPhpForBranchSwitch}).";
            $needUpdate = false;
        }

        $updateUrl = setupStepUrl($selfUrl, 2);
        if ($needSwitchBranch) {
            $from = htmlspecialchars($currBranch, ENT_QUOTES, 'UTF-8');
            $to = htmlspecialchars(BGERP_GIT_BRANCH, ENT_QUOTES, 'UTF-8');
            $links[] = "inf|{$updateUrl}&amp;checkout=1|Кодът е на <b>{$from}</b>. Превключете към <b>{$to}</b> »|_parent";
        } elseif ($needUpdate) {
            $links[] = "inf|{$updateUrl}&amp;update=all|Има по-нова версия. Обновете я »|_parent";
        }
        $links[] = "new|{$appUri}|Стартиране на bgERP »|_parent";
    }

    contentFlush(linksToHtml($links) . "</div><script>if (typeof scrollSetupLog === 'function') scrollSetupLog();</script>");
    sleep(1);
    Debug::log('Sleep 1 sec. in ' . __CLASS__);

    contentFlush("<script>
                        document.cookie = 'setup=; expires=Thu, 01 Jan 1970 00:00:01 GMT;';
                </script>");
    contentFlush("</body></html>");

    setupUnlock();

    if(function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }

    exit;
}

/**********************************
 * Setup на bgerp самостоятелно инсталиране
 **********************************/
if ($step == 'start') {
    // Отказът на браузъра или проксито от дългата заявка не трябва да спира миграциите.
    ignore_user_abort(true);
    core_App::setTimeLimit(core_Packs::SETUP_TIME_LIMIT);

    // Затваряме връзката с извикване
    header("Connection: close");
    ob_implicit_flush();
    if (ob_get_level()) ob_end_flush();
    flush();
    
    // Подтиска използването на сесията на сесията.
    core_Session::$mute = true;


    if(function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }

    global $setupFlag;

    // При фатална грешка (памет, време) finally не се изпълнява и системата би останала заключена
    register_shutdown_function(function () {
        if (!empty($GLOBALS['setupFlag'])) {
            setupUnlock();
        }
    });

    $setupFlag = true;
    $result = 'failed';
    try {
        if (!file_put_contents(EF_SETUP_LOG_PATH . '.result', 'running', LOCK_EX)) {
            throw new RuntimeException('Не може да се запише състоянието на инициализацията.');
        }
        core_SystemLock::block('Подготовка на инициализацията');
        setupMarkInitialization(false);
        setlocale(LC_ALL, 'en_US.UTF8');
        $ef = new core_Setup();
        $res = $ef->install();
        file_put_contents(EF_SETUP_LOG_PATH, 'Стартирана инициализация ...' . $res, FILE_APPEND | LOCK_EX);
        $Packs = cls::get('core_Packs');
        $Packs->setupPack('bgerp');
        if (!core_ProtoSetup::$setupFailed) {
            setupMarkInitialization(true);
            $result = 'success';
        } else {
            $result = 'partial';
        }
    } catch (core_exception_Redirect $redirect) {
        file_put_contents(EF_SETUP_LOG_PATH, "<li class='debug-error'>Инициализацията е прекъсната от пренасочване.</li>", FILE_APPEND | LOCK_EX);
    } catch (Throwable $e) {
        $message = core_Debug::formatSetupError($e);
        file_put_contents(EF_SETUP_LOG_PATH, "<li class='debug-error'>{$message}</li>", FILE_APPEND | LOCK_EX);
        reportException($e);
    } finally {
        try {
            file_put_contents(EF_SETUP_LOG_PATH . '.result', $result, LOCK_EX);
        } finally {
            $setupFlag = false;
            setupUnlock();
            releaseSetupWorker($setupWorker);
        }
    }

    shutdown();
}

// Субституираме в лейаута
foreach ($texts as $place => $str) {
    $layout = str_replace("[#{$place}#]", $str, $layout);
}

if ($efSaltGenerated && !$setupCsrf) {
    $setKeyFortune = setupKey($efSaltGenerated);
    $layout = str_replace($_GET['SetupKey'], $setKeyFortune, $layout);
}

contentFlush($layout);

die;

//=======================
// Декларации функции
//=======================

/**
 * Преобразува лог от вътрешни операции към HTML
 */
function logToHtml($log, &$stat)
{
    $html = '';

    foreach ($log as $line) {
        list($class, $text) = explode(':', $line ?? '', 2) + array('', '');
        $id = !isset($stat[$class]) && ($class === 'err' || $class === 'wrn') ? " id='check-{$class}'" : '';
        $html .= "\n<div class='{$class}'{$id}>{$text}</div>";
        if (!isset($stat[$class])) {
            $stat[$class] = 0;
        }
        $stat[$class]++;
    }

    return $html !== '' ? "<div class='checks'>{$html}</div>" : '';
}


/**
 * Превръща масив от форматирани стрингове в линкве към следващи действия
 * Стринговете имат следния формат: "class|url|message|target";
 * Връща string с html
 */
function linksToHtml($links)
{
    $html = "\n<ul class='msg stats'>";

    foreach ($links as $l) {
        list($class, $url, $text, $target, $info) = array_pad(explode('|', $l, 5), 5, '');
        $url = htmlspecialchars($url, ENT_QUOTES, 'UTF-8', false);
        $action = !empty($GLOBALS['setupCsrf']) && preg_match('~(?:\?|&amp;)(?:step=(?:3|5|restore)|update|revert|checkout|cancel)(?:=|&|$)~', $url)
            ? setupPostButton($url, $class, $text, $target)
            : "<a href='{$url}' class='{$class}' target='{$target}'>{$text}</a>";
        $html .= "\n<li>\n{$action}\n{$info}</li>";
    }

    $html .= "</ul>";

    return $html;
}

function setupPostButton($url, $class, $text, $target, $attributes = '')
{
    $csrf = $GLOBALS['setupCsrf'];

    return "<form method='post' action='{$url}' target='{$target}'><input type='hidden' name='setupCsrf' value='{$csrf}'>"
        . "<button type='submit' class='{$class}'{$attributes}>{$text}</button></form>";
}


/**
 * Изпълнява git команда и връща стринговия резултат
 */
function gitExec($cmd, &$output)
{
    @exec(BGERP_GIT_PATH . " {$cmd}", $output, $returnVar);
    
    return ($returnVar == 0);
}


/**
 * Изтеглянето има собствен срок дори когато PHP не отчита чакането на външни процеси.
 */
function setupGitFetch($repoPath, $args, &$log)
{
    $seconds = defined('BGERP_GIT_FETCH_TIMEOUT') ? max(1, (int) BGERP_GIT_FETCH_TIMEOUT) : 60;
    $name = htmlspecialchars(basename($repoPath), ENT_QUOTES, 'UTF-8');
    $code = null;
    $helper = __DIR__ . '/SetupGit.class.php';
    if (is_readable($helper)) {
        try {
            require_once $helper;
        } catch (ParseError $e) {
            // Дори повреден помощен файл трябва да може да се поправи през Git.
            $log[] = "wrn:[{$name}] Грешка при зареждане на SetupGit.class.php.";
        }
    }
    if (class_exists('core_SetupGit', false) && method_exists('core_SetupGit', 'fetch')) {
        $code = core_SetupGit::fetch(BGERP_GIT_PATH, $repoPath, $args, $seconds);
    }

    // При непълна подмяна на файловете или ограничен PHP запазваме досегашния път до Git.
    if ($code === null) {
        $log[] = "wrn:[{$name}] Няма контрол на времето за Git. Ограничено е само чакането при бавна HTTP връзка.";
        $command = ' --git-dir=' . escapeshellarg($repoPath . '/.git')
            . ' -c http.lowSpeedLimit=1 -c http.lowSpeedTime=' . $seconds . ' fetch '
            . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';

        return gitExec($command, $unused);
    }
    if ($code === 124) {
        $log[] = "err:[{$name}] Изтеглянето беше прекратено след {$seconds} сек. Опитайте отново.";
    }

    return $code === 0;
}


/**
 * Връща датата на последния комит на дадено репозитори
 */
function gitLastCommitDate($repoPath, &$log)
{
    $command = " --git-dir=\"{$repoPath}/.git\" log -1 --pretty=format:'%ci'";

    $repoName = basename($repoPath);

    // Първият ред съдържа резултата
    if (gitExec($command, $res)) {
        return trim(substr(trim($res[0], "'"), 0, strpos($res[0], ' +')));
    }

    return false;
}


/**
 * Връща датата на последния комит на дадено репозитори
 */
function gitLastCommitHash($repoPath, $short = true)
{
    if ($short) {
        $command = " --git-dir=\"{$repoPath}/.git\" log -1 --format='%h'";
    } else {
        $command = " --git-dir=\"{$repoPath}/.git\" log -1 --format='%H'";
    }
    
    // Първият ред съдържа резултата
    if (gitExec($command, $res)) {
        
        return trim($res[0]);
    }
    
    return false;
}


/**
 * Връща текущият бранч на репозиторито или FALSE ако не е сетнат
 */
function gitCurrentBranch($repoPath, &$log)
{
    $command = " --git-dir=\"{$repoPath}/.git\" rev-parse --abbrev-ref HEAD 2>&1";

    $repoName = basename($repoPath);
 
    // Първият ред съдържа резултата
    if (gitExec($command, $res)) {

        return trim($res[0]);
    }
    
    return false;
}


/**
 * Брой комити зад origin за текущия HEAD, с опционално опресняване без промяна на кода.
 *
 * @return int|false FALSE при липсващ бранч или недостъпна Git информация
 */
function gitCommitsBehind($repoPath, $branch, $fetch = false)
{
    if (!$branch || $branch === 'HEAD') {
        return false;
    }

    if ($fetch) {
        // Ограничаваме чакането и обновяваме само remote ref, независимо от fetch конфигурацията.
        $refspec = '+refs/heads/' . $branch . ':refs/remotes/origin/' . $branch;
        $command = 'timeout --signal=TERM --kill-after=2s 10s env GIT_TERMINAL_PROMPT=0 '
            . 'GIT_SSH_COMMAND=' . escapeshellarg('ssh -o BatchMode=yes -o ConnectTimeout=5')
            . ' ' . BGERP_GIT_PATH . ' --git-dir=' . escapeshellarg($repoPath . '/.git')
            . ' -c gc.auto=0 fetch --quiet --no-tags --no-recurse-submodules --no-write-fetch-head --refmap= origin '
            . escapeshellarg($refspec) . ' 2>&1';
        @exec($command, $output, $exitCode);
        if ($exitCode !== 0) {
            return false;
        }
    }

    $range = 'HEAD..refs/remotes/origin/' . $branch;
    $command = ' --git-dir=' . escapeshellarg($repoPath . '/.git') . ' rev-list --count ' . escapeshellarg($range) . ' -- 2>&1';
    if (gitExec($command, $res)) {
        $count = trim($res[0] ?? '');
        if (ctype_digit($count)) {
            return (int) $count;
        }
    }

    return false;
}


/**
 * Помощникът и BackReset ползват една и съща ключалка. Подготвяме записа
 * и при влизане с валидна връзка, издадена преди подмяна на кода.
 */
function setupRecoverySettings()
{
    if (!defined('EF_INDEX_PATH') || !is_file(__DIR__ . '/SetupRecovery.class.php')) return null;
    require_once __DIR__ . '/SetupRecovery.class.php';
    $config = core_SetupRecovery::settings() ?: core_SetupRecovery::prepare();
    if ($config) require_once __DIR__ . '/SetupRollback.class.php';

    return $config;
}


function setupBeforeGitChange($repo, $revision, $branch, &$log)
{
    try {
        $config = setupRecoverySettings();
        if (!$config) {
            $log[] = 'wrn:Няма достъпно хранилище за BackReset. Автоматичното връщане на тази промяна няма да е възможно.';

            return null;
        }
        if ($config['lock'] !== EF_SETUP_LOG_PATH . '.lock') {
            throw new RuntimeException('Пътят на ключалката е сменен. Потвърдете ключа от Пакети.');
        }

        return core_SetupRollback::begin($config, $repo, $revision, $branch);
    } catch (RuntimeException $e) {
        $log[] = 'err:[' . htmlspecialchars(basename($repo), ENT_QUOTES, 'UTF-8')
            . '] Обновяването е спряно преди подмяната на кода. ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');

        return false;
    }
}


function setupAfterGitChange($change, &$log)
{
    if (!$change) return;
    try {
        core_SetupRollback::finish($change);
    } catch (RuntimeException $e) {
        $log[] = 'wrn:Проверете запазените версии в BackReset. ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    }
}


function setupMarkInitialization($success)
{
    try {
        if (setupRecoverySettings()) core_SetupRollback::initialization($success);
    } catch (RuntimeException $e) {
        file_put_contents(EF_SETUP_LOG_PATH, "<li class='debug-warning'>Проверете данните за връщане на кода.</li>", FILE_APPEND | LOCK_EX);
    }
}


/**
 * Сетва репозиторито в зададен бранч. Ако не е зададен го взима от конфигурацията
 */
function gitSetBranch($repoPath, &$log, $branch = null, $revision = null)
{
    $current = gitCurrentBranch($repoPath, $log);
    if (!$current) {
        return false;
    }
    if (!isset($branch) || $current === $branch) {
        return true;
    }

    $repoName = basename($repoPath);
    if ($revision === null && gitHasNewVersion($repoPath, $log, $branch, $revision) === null) {
        return false;
    }
    // Не презаписваме съществуващ локален клон с принудителен fetch.
    $git = ' --git-dir=' . escapeshellarg($repoPath . '/.git') . ' --work-tree=' . escapeshellarg($repoPath);
    $exists = gitExec($git . ' show-ref --verify --quiet ' . escapeshellarg('refs/heads/' . $branch), $unused);
    $target = $exists ? escapeshellarg($branch) : '-b ' . escapeshellarg($branch) . ' ' . escapeshellarg($revision);
    $change = setupBeforeGitChange($repoPath, $revision, $branch, $log);
    if ($change === false) return false;
    if (!gitExec($git . ' checkout ' . $target . ' 2>&1', $output)) {
        setupAfterGitChange($change, $log);
        $log[] = "err:[{$repoName}] Неуспешно превключване към {$branch}.";
        return false;
    }
    // Съществуващият локален клон се изравнява с отдалечения. Локалните комити остават за обновяването.
    gitExec($git . ' merge --ff-only ' . escapeshellarg($revision) . ' 2>&1', $unused);
    setupAfterGitChange($change, $log);
    $log[] = "new:[{$repoName}] Превключен клон {$branch}.";

    return true;
}


/**
 * Проверява отдалечения клон без checkout. null означава грешка, false — актуален код.
 * Подаваме проверения комит към обновяването, защото FETCH_HEAD може да се смени между заявките.
 */
function gitHasNewVersion($repoPath, &$log, $branch = BGERP_GIT_BRANCH, &$revision = null, &$behind = null)
{
    $revision = null;
    $behind = null;
    $repoName = basename($repoPath);
    $git = ' --git-dir=' . escapeshellarg($repoPath . '/.git');
    $branch = preg_replace('~^(origin/|refs/heads/)~', '', (string) $branch);
    $current = gitCurrentBranch($repoPath, $log);
    $tracking = 'refs/remotes/origin/' . $branch;
    if (!$current || !$branch || $branch === 'HEAD'
        || !gitExec($git . ' check-ref-format --branch ' . escapeshellarg($branch) . ' 2>&1', $unused)
        || !setupGitFetch($repoPath, array('origin', '+refs/heads/' . $branch . ':' . $tracking), $log)
        || !gitExec($git . ' rev-parse --verify ' . escapeshellarg($tracking) . ' 2>&1', $remote)) {
        $log[] = "err:[{$repoName}] Неуспешна проверка на origin/{$branch}. Проверете клона и достъпа до хранилището.";
        return null;
    }

    $revision = trim($remote[0] ?? '');
    if (!preg_match('/^[0-9a-f]{40}([0-9a-f]{24})?$/D', $revision)) {
        $log[] = "err:[{$repoName}] Не може да се определи версията на origin/{$branch}.";
        return null;
    }
    $ref = escapeshellarg('refs/heads/' . $branch);
    if ($current !== $branch) {
        $log[] = "wrn:[{$repoName}] Текущ клон " . htmlspecialchars($current, ENT_QUOTES, 'UTF-8')
            . ', зададен клон ' . htmlspecialchars($branch, ENT_QUOTES, 'UTF-8') . '.';
        if (!gitExec($git . ' show-ref --verify --quiet ' . $ref, $unused)) {
            return true;
        }
    }

    $range = escapeshellarg('refs/heads/' . $branch . '...' . $revision);
    if (!gitExec($git . ' rev-list --left-right --count ' . $range . ' -- 2>&1', $counts)
        || !preg_match('/^(\d+)\s+(\d+)$/', trim($counts[0] ?? ''), $matches)) {
        $log[] = "err:[{$repoName}] Неуспешно сравнение на версиите.";
        return null;
    }
    list(, $ahead, $behind) = $matches;
    if ($ahead && $behind) {
        $log[] = "wrn:[{$repoName}] Клонът {$branch} има и локални комити ({$ahead}). При обновяване ще бъдат слети с новите.";
    } elseif ($ahead) {
        $log[] = "wrn:[{$repoName}] Локалният клон е с {$ahead} комита напред спрямо origin/{$branch}.";
    }
    return $current !== $branch || $behind > 0;
}


/**
 * Дали има промени в локалното копие?
 */
function gitHasChanges($repoPath, &$log)
{
    $repoName = basename($repoPath);
    
    $command = ' --git-dir=' . escapeshellarg($repoPath . '/.git') . ' --work-tree=' . escapeshellarg($repoPath) . ' status --porcelain 2>&1';
    if (!gitExec($command, $rows)) {
        $log[] = "err:[{$repoName}] Неуспешна проверка на локалните промени.";
        return null;
    }

    $modified = false;
    foreach ($rows as $row) {
        $unknown = substr($row, 0, 2) === '??';
        $log[] = ($unknown ? 'inf:' : 'wrn:') . "[{$repoName}] " . htmlspecialchars($row, ENT_QUOTES, 'UTF-8');
        $modified = $modified || !$unknown;
    }

    return $modified;
}


/**
 * Слива новата версия с локалните комити. При конфликт отменя само започнатото тук сливане.
 */
function gitMergeLocal($git, $revision, $mergeHead)
{
    if (gitExec(' -c user.name=bgERP -c user.email=bgerp@localhost' . $git . ' merge --no-edit ' . escapeshellarg($revision) . ' 2>&1', $output)) {
        return true;
    }
    if (gitExec($mergeHead, $unused)) {
        gitExec($git . ' merge --abort 2>&1', $unused);
    }

    return false;
}


/**
 * Синхронизира с последната версия на зададения бранч
 */
function gitPullRepo($repoPath, &$log, $branch, $revision = null)
{
    $repoName = basename($repoPath);
    if ($revision === null && gitHasNewVersion($repoPath, $log, $branch, $revision) === null) {
        return false;
    }
    $git = ' --git-dir=' . escapeshellarg($repoPath . '/.git') . ' --work-tree=' . escapeshellarg($repoPath);
    // При локални комити сливаме, освен ако вече има започнато сливане - то е на човек и не го пипаме
    $mergeHead = $git . ' rev-parse -q --verify MERGE_HEAD 2>&1';
    $change = setupBeforeGitChange($repoPath, $revision, $branch, $log);
    if ($change === false) return false;
    $merged = gitCurrentBranch($repoPath, $log) === $branch
        && (gitExec($git . ' merge --ff-only ' . escapeshellarg($revision) . ' 2>&1', $output)
            || (!gitExec($mergeHead, $unused) && gitMergeLocal($git, $revision, $mergeHead)));
    setupAfterGitChange($change, $log);
    if (!$merged) {
        $log[] = "err:[{$repoName}] Неуспешно обновяване на {$branch}. Проверете текущия клон и локалните промени.";
        return false;
    }
    $log[] = "new:[{$repoName}] Клонът {$branch} е обновен до " . trim(gitLastCommitHash($repoPath), "'") . '.';

    return true;
}



/**
 * Унищожава локалните промени, на файловете, включени в репозиторито
 */
function gitRevertRepo($repoPath, &$log)
{
    $repoName = basename($repoPath);
    
    $command = " --git-dir=\"{$repoPath}/.git\" --work-tree=\"{$repoPath}\" reset --hard 2>&1";
    
    if (!gitExec($command, $arrRes)) {
        foreach ($arrRes as $val) {
            $log[] = (!empty($val))?("err: [<b>{$repoName}</b>] грешка при reset --hard :" . $val):'';
        }
        
        return false;
    }

    $log[] = "msg:Репозиторито <b>[{$repoName}]</b> е възстановено";
    
    return true;
}


/**
 * Праща съдържание към клиента
 */
function contentFlush($content)
{
    echo($content);
    
    if (ob_get_level()) ob_flush();
    flush();
}

function showSetupProgress($percents)
{
    contentFlush("<script>
        document.getElementById('progressIndicator').style.width = '{$percents}%';
        document.getElementById('progressPercents').textContent = '{$percents} %';
    </script>");
}


/**
 * Старите пакети обозначават редовете само с цвят. Изричното ниво от
 * checkConfig() е с предимство, дори предупреждението да има червен стил.
 */
function setupLogClasses($html)
{
    return preg_replace_callback('~<li\s+[^>]*>~i', function ($match) {
        $tag = $match[0];
        if (strpos($tag, 'debug-') !== false) return $tag;
        if (!preg_match('~\sclass\s*=\s*["\'](red|orange|green)["\']~i', $tag, $color)
            && !preg_match('~\sstyle\s*=\s*["\'](?:[^"\']*;)?\s*color\s*:\s*(red|#f00|#ff0000|orange|green|darkgreen)\s*(?=;|["\'])~i', $tag, $color)) {
            return $tag;
        }
        $levels = array('green' => 'update', 'darkgreen' => 'update', 'orange' => 'warning');
        $level = $levels[strtolower($color[1])] ?? 'error';
        if (preg_match('~\sclass\s*=\s*["\']~i', $tag)) {
            return preg_replace('~(\sclass\s*=\s*["\'])~i', '$1debug-' . $level . ' ', $tag, 1);
        }

        return '<li class="debug-' . $level . '"' . substr($tag, 3);
    }, $html) ?? $html;
}


/**
 * Ключалката се освобождава и при прекъсване на PHP процеса.
 */
function lockSetupWorker()
{
    // 'e' - външните програми, пуснати при инициализацията (напр. Office), не наследяват ключалката
    $file = fopen(EF_SETUP_LOG_PATH . '.lock', 'ce');
    if ($file && flock($file, LOCK_EX | LOCK_NB)) {
        touch(EF_SETUP_LOG_PATH . '.lock');

        return $file;
    }
    if ($file) {
        fclose($file);
    }

    return false;
}


/**
 * Изричното отключване важи и ако друг процес е наследил файла. Само затварянето не стига.
 */
function releaseSetupWorker($file)
{
    flock($file, LOCK_UN);
    fclose($file);
}


/**
 * Секунди от последното действие на обновяването или инициализацията
 */
function getSetupIdleTime()
{
    clearstatcache();
    $last = 0;
    foreach (array('', '.lock', '.result') as $suffix) {
        if (is_file(EF_SETUP_LOG_PATH . $suffix)) {
            $last = max($last, (int) @filemtime(EF_SETUP_LOG_PATH . $suffix));
        }
    }

    return $last ? max(0, time() - $last) : 0;
}


/**
 * Обяснява защо обновяването чака
 */
function haltSetupBusy()
{
    header('HTTP/1.1 503 Service Unavailable');
    header('Content-Type: text/html; charset=UTF-8');
    echo '<p>В момента върви друго обновяване или инициализация. Последното действие е преди '
        . round(getSetupIdleTime() / 60) . ' мин. Изчакайте да завърши и опитайте пак.</p>';
    exit;
}


/**
 * При прекъснат процес няма finally, но операционната система освобождава ключалката.
 */
function readSetupResult()
{
    $path = EF_SETUP_LOG_PATH . '.result';
    $state = @file_get_contents($path);
    if ($state === 'running') {
        $worker = lockSetupWorker();
        if ($worker) {
            // Може да е завършил нормално между четенето и заключването.
            $state = file_get_contents($path);
            fclose($worker);

            return in_array($state, array('success', 'partial'), true) ? $state : 'failed';
        }
    } elseif ($state === 'pending' && time() - filemtime($path) > SETUP_LOCK_PERIOD) {
        return 'failed';
    }

    return $state;
}


/**
 * Всеки изглед чете от своя позиция. При прекъсване новият изглед получава и предишните
 * съобщения. Стъпка 5 изчиства журнала преди следващото изпълнение.
 */
function readSetupLog(&$offset = 0)
{
    $file = fopen(EF_SETUP_LOG_PATH, 'rb');
    if (!$file) {
        return '';
    }
    try {
        if (!flock($file, LOCK_SH) || fseek($file, $offset) !== 0) {
            return '';
        }
        $log = (string) stream_get_contents($file);
        $offset += strlen($log);

        return $log;
    } finally {
        fclose($file);
    }
}


/**
 * Начало на режим на Setup на bgERP
 * - сетва семафора
 *
 * @return boolean
 */
function setupLock()
{
    if (!is_dir(EF_TEMP_PATH)) {
        mkdir(EF_TEMP_PATH, 0744, true);
    }

    return touch(EF_TEMP_PATH . '/setupLock.tmp');
}

/**
 * Край на режим на Setup на bgERP
 *
 *
 */
function setupUnlock()
{
    core_SystemLock::remove();
    @unlink(EF_TEMP_PATH . '/setupLock.tmp');
}
    
/**
 * Дали bgERP е в сетъп режим
 *
 * @return boolean
 */
function setupProcess()
{
    $path = EF_TEMP_PATH . '/setupLock.tmp';
    clearstatcache(true, $path);
    $started = is_file($path) ? @filemtime($path) : false;

    return ($started && time() - $started < SETUP_LOCK_PERIOD) || readSetupResult() === 'running';
}
    

/**
 * Проверява валидност на сетъп ключ
 *
 * @return boolean
 */
function setupKeyValid()
{
    $key = $_GET['SetupKey'] ?? null;

    // Същите два периода като преди подмяната на кода. Не зареждаме модели,
    // сесия или таблици, които може още да не са мигрирани.
    return is_string($key) && $key !== ''
        && (hash_equals(setupKey(), $key) || hash_equals(setupKey(null, -1), $key));
}


/**
 * Връща броя на записите в базата данни
 */
function getDbRows()
{
    // При празна база връща валиден setup ключ
    $db = new core_Db();
    $dbRes = $db->query("SELECT count(*) AS tablesCnt FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = '" . $db->dbName . "'");
    $res = $db->fetchArray($dbRes);
        
    return (int) array_values($res)[0]; 
}


/**
 * Добавя параметър в стринг представящ URL
 */
function addParams($url, $newParams)
{
    $purl = parse_url($url);
    
    if (!$purl) {
        return false;
    }
    
    $params = array();
    
    if (!empty($purl['query'])) {
        parse_str($purl['query'], $params);
    }
    
    // Добавяме новите параметри
    foreach ($newParams as $key => $value) {
        if ($value === null) {
            unset($params[$key]);
        } else {
            $params[$key] = $value;
        }
    }
    
    $purl['query'] = '';
    
    foreach ($params as $name => $value) {
        if (is_array($value)) {
            foreach ($value as $key => $v) {
                $purl['query'] .= ($purl['query'] ? '&' : '') . "{$name}[{$key}]=" . urlencode($v);
            }
        } else {
            $purl['query'] .= ($purl['query'] ? '&' : '') . "{$name}=" . urlencode($value);
        }
    }

    $res = '';
    
    if (isset($purl['scheme'])) {
        $res .= $purl['scheme'] . '://';
    }
    
    if (isset($purl['user'])) {
        $res .= $purl['user'] . ':';
        $res .= $purl['pass'];
        $res .= '@';
    }
    $res .= $purl['host'];
    
    if (!empty($purl['port'])) {
        $res .= ':' . $purl['port'];
    }
    
    // При вход през /?Step=BackReset второто добавяне може да получи URL без path.
    $res .= $purl['path'] ?? '/';
    
    if (isset($purl['query'])) {
        $res = rtrim($res, '/');
        $res .= '?' . $purl['query'];
    }
    
    if (isset($purl['fragment'])) {
        $res .= '#' . $purl['fragment'];
    }

    return $res;
}


/**
 * След подмяна на Setup старият код може да е оставил еднократна Git команда
 * в адреса на следващата стъпка. Не я повтаряме при връщане към обновяването.
 */
function setupStepUrl($url, $step)
{
    return addParams($url, array('step' => $step, 'update' => null, 'revert' => null, 'checkout' => null, 'checkoutMaxVersion' => null));
}


/**
 * Чекаутва до максималната възможна версия, която съдържа миграциите,
 * необходими за мигрирането на текущата база данни. Това е една версия
 * по-напред от текущата версия, до която е мигрирана базата
 */
function checkoutMaxVersion(&$log)
{
    // До коя версия трябва да чекаутнем?
    $verTag = core_Updates::getNewVersionTag();
    
    if ($verTag) {
        // Ако има такава - чекаутваме до тага й
        return gitSetTag(EF_APP_PATH, $log, $verTag);
    } else {
        $currBranch = gitCurrentBranch(EF_APP_PATH, $log);
        if ($currBranch != BGERP_GIT_BRANCH) {
            return gitSetBranch(EF_APP_PATH, $log, BGERP_GIT_BRANCH);
        }
    }

    return true;
}


/**
 * Сетва репозиторито в зададен бранч. Ако не е зададен го взима от конфигурацията
 */
function gitSetTag($repoPath, &$log, $tag)
{
    $repoName = basename($repoPath);

    if (!setupGitFetch($repoPath, array('--all', '--tags', '--prune'), $log)) {
        $log[] = "err:[{$repoName}] Неуспешно изтегляне на версиите.";

        return false;
    }
    $commandCheckOut = ' --git-dir=' . escapeshellarg($repoPath . '/.git') . ' --work-tree=' . escapeshellarg($repoPath)
        . ' checkout ' . escapeshellarg($tag) . ' 2>&1';
    $change = setupBeforeGitChange($repoPath, $tag, 'HEAD', $log);
    if ($change === false) return false;
    $checkedOut = gitExec($commandCheckOut, $arrRes);
    setupAfterGitChange($change, $log);
    if ($checkedOut) {
        $log[] = "new: [<b>{$repoName}</b>] превключен {$tag} таг.";

        return true;
    }

    foreach ($arrRes as $val) {
        $log[] = "err: [<b>{$repoName}</b>] грешка при превключване в {$tag}: " . htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    }

    return false;
}

if(function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}
