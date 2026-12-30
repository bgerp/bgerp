<?php


/** No boot, credentials, database or network. */
if (PHP_SAPI !== 'cli') exit;
require_once dirname(__DIR__, 2) . '/cms/DomainHost.class.php';
foreach (array('Rules','Content') as $file) require_once dirname(__DIR__) . '/' . $file . '.class.php';

$checks = 0;
function checkSeo($ok, $what)
{
    global $checks;
    if (!$ok) throw new RuntimeException($what);
    ++$checks;
}
function rejectsSeo($call, $what)
{
    try {
        $call();
    } catch (InvalidArgumentException $e) {
        checkSeo(true, $what);
        return;
    }
    throw new RuntimeException($what);
}

$site = (object) array('baseUrl'=>'https://docs.example.org/manual/');
$root = $site->baseUrl;
foreach (array($root . '../private', $root . '%2e%2e/private', $root . 'a%2fb',
    'https://docs.example.org.evil.invalid/manual/', 'https://user@docs.example.org/manual/') as $bad) {
    rejectsSeo(function () use ($site, $bad) { seo_Rules::pageUrl($site, $bad); }, 'Out-of-scope page ' . $bad);
}
checkSeo(seo_Rules::url($root . 'ново?q=secret#part') === $root . rawurlencode('ново'), 'No query / fragment retained');
checkSeo(seo_Rules::range('2024-02-28','2024-03-01') === array('2024-02-28','2024-03-01','2024-02-25','2024-02-27'), 'Leap year window');
rejectsSeo(function () { seo_Rules::date('2025-02-29'); }, 'Bad date');
rejectsSeo(function () { seo_Rules::range('2026-02-12','2026-02-01'); }, 'Inverted range');
checkSeo(seo_Rules::channel($site, 'https://www.google.com/') === 'google', 'Google referral');
checkSeo(seo_Rules::channel($site, 'https://www.google.com.invalid/') === 'referral', 'Exact host');
checkSeo(seo_Rules::period(array('to'=>'2026-03-01'))[0] === '2026-01-31', '30-day report period');
rejectsSeo(function () { seo_Rules::period(array('from'=>'2024-01-01', 'to'=>'2025-01-01')); }, 'Limit long periods');
checkSeo(seo_Rules::channel($site, $root) === 'internal', 'Internal origin');
checkSeo(seo_Rules::pageUrl($site, '/manual/a') === $root . 'a', 'CMS path');
checkSeo(seo_Rules::pageUrl($site, 'http://docs.example.org/manual/a') === $root . 'a', 'CMS identity does not depend on protocol');
rejectsSeo(function () use ($site) { seo_Rules::pageUrl($site, '//other.example.org/a'); }, 'Other domain');
checkSeo(seo_Rules::siteBase('docs.test', 'default.test', 'https') === 'https://docs.test/', 'Explicit CMS host wins');
checkSeo(seo_Rules::siteBase('localhost', 'default.test', 'https') === 'https://default.test/', 'Configured host');
checkSeo(seo_Rules::siteBase('localhost', 'https://Default.test/', 'http') === 'https://default.test/', 'Configured origin');
checkSeo(seo_Rules::siteBase('localhost', 'default.test:8080', 'http') === 'http://default.test:8080/', 'Configured test port');
foreach (array(null, '', '  ', 'user@other.test', 'https://bad.test/path', '//other.test', 'ftp://not-http.test',
    'https://bad.test?other.test', 'localhost:8000', 'host:65536', "bad.test'") as $value) {
    checkSeo(seo_Rules::siteBase('localhost', $value, 'http') === 'http://localhost/', 'No public origin inferred');
}
$_SERVER['HTTP_HOST'] = 'untrusted.test';
checkSeo(cms_DomainHost::display('localhost') === 'localhost', 'Ignore request host');
define('BGERP_VHOST', 'Cms.Example.test');
checkSeo(cms_DomainHost::display('localhost') === 'cms.example.test', 'Fallback to configured virtual host');
define('FORCE_BGERP_ABSOLUTE_HTTP_HOST', 'https://force.test:8080/');
checkSeo(cms_DomainHost::display('localhost') === 'force.test:8080', 'Forced virtual host');
define('BGERP_ABSOLUTE_HTTP_HOST', 'main.test');
checkSeo(cms_DomainHost::display('localhost') === 'main.test', 'Primary setting wins');
checkSeo(cms_DomainHost::display('docs.test') === 'docs.test', 'Explicit CMS sites are never remapped');
$local = (object) array('baseUrl'=>'http://localhost/', 'cmsDomainId'=>1);
checkSeo(seo_Rules::pageUrl($local, '/help?q=x') === '/help', 'Default site exposes paths');
checkSeo(seo_Rules::pageUrl($local, 'https://localhost/') === '/', 'Placeholder home');
foreach (array('//other.test/a','https://other.test/a','https://localhost//other.test/a','/../other','/%2fother.test') as $bad) {
    rejectsSeo(function () use ($local, $bad) { seo_Rules::pageUrl($local, $bad); }, 'Foreign or malformed default path');
}

class Mode
{
    static $stack = array();
    static function push($key, $value) { self::$stack[] = $value; }
    static function pop($key) { array_pop(self::$stack); }
}
class core_Lg extends Mode
{
    static function push($lang, $unused = null) { self::$stack[] = $lang; }
    static function pop($unused = null) { array_pop(self::$stack); }
}
class cms_Domains
{
    static function getPageTitle($title, $home, $domain) { return $home ? 'Home' : $title; }
    static function getSiteIdentity($domain) { return (object) array('homeTitle'=>'Home'); }
    static function fetch($id)
    {
        return (object) array('id'=>$id, 'state'=>$id == 4 ? 'closed' : 'active',
            'lang'=>$id == 3 ? 'en' : 'bg', 'seoDescription'=>'Domain ' . $id);
    }
}
class cms_Content
{
    private $id;
    static function getQuery() { return new self(); }
    static function getContentUrl($menu) { return $menu->id === 30 ? '/article' : '/'; }
    function where($cond) { $this->id = $cond[1]; }
    function orderBy($field) {}
    function fetch()
    {
        if (!$this->id) return false;
        $id = $this->id;
        $this->id = null;

        return (object) array('id'=>$id * 10, 'source'=>'TestSource', 'menu'=>'Menu ' . $id);
    }
    static function getCleanText($s) { return trim((string) $s) ?: null; }
    static function getSeoDescription($s) { return $s; }
    static function getPublicCanonicalUrl($loc, $domainId) { return 'https://' . Mode::$stack[0] . $loc; }
}
class cls
{
    static function getClassName($c, $silent) { return $c; }
    static function load($c, $silent) { return true; }
    static function existsMethod($c, $method) { return method_exists($c, $method); }
    static function get($c) { return new $c(); }
}
class TestSource
{
    static $fail = false;
    function getLlmsEntries($id)
    {
        if (self::$fail) throw new RuntimeException('Source failure');
        $page = (object) array('loc'=>'/article', 'richtext'=>'Documentation', 'title'=>'Name ' . $id, 'sourceId'=>$id,
            'sourceClass'=>'cms_Articles', 'seoTitle'=>'Guide', 'description'=>'');
        $other = clone $page;
        $other->loc = '/second';
        $other->sourceId++;
        $other->richtext = '';

        return $id === 10 ? array($page, $other, $page) : array($page);
    }
}
foreach (array(1=>'first.test', 2=>'second.test', 3=>'first.test') as $id=>$host) {
    $site = (object) array('baseUrl'=>'https://' . $host . '/', 'cmsDomainId'=>$id);
    $data = seo_Content::scan($site);
    $row = reset($data['rows']);
    checkSeo($row['key'] === $site->baseUrl . 'article', 'Scoped host');
    checkSeo($row['name'] === 'Name ' . ($id * 10), 'Scoped menu and language');
    if ($id === 3) checkSeo($row['titleOrigin'] === 'От началната страница' && $row['title'] === 'Home', 'Domain home title');
    else checkSeo($row['title'] === 'Guide', 'Explicit title');
    checkSeo($row['origin'] === 'От текста' && $row['description'] === 'Documentation', 'Description fallback');
    checkSeo($data['duplicates'] === ($id === 1 ? 2 : 0), 'Duplicates isolated to one language');
    checkSeo($data['duplicateTitle'] === $data['duplicates'] && !$data['duplicateDescription'] && !$data['duplicateUrl'], 'Title alone repeats');
    checkSeo($data['domainDescription'] === ($id === 1 ? 1 : 0) && !$data['missingDescription'], 'Inherited description is present');
    checkSeo(count($data['rows']) === ($id === 1 ? 2 : 1), 'Shared object counted once');
    if ($id === 1) checkSeo($data['rows']['cms_Articles:11']['description'] === 'Domain 1', 'Domain fallback');
    checkSeo(!Mode::$stack, 'Host and language restored');
}
$localReport = seo_Content::scan($local);
$one = $localReport['rows']['cms_Articles:10'];
$two = $localReport['rows']['cms_Articles:11'];
$one['title'] = null;
$two['description'] = null;
$two['origin'] = 'Липсва';
$two['type'] = 'Продукт';
$two['key'] = $one['key'];
$split = seo_Content::summarize(array($one, $two), 1, array());
checkSeo($split['missing'] === 2 && $split['missingTitle'] === 1 && $split['missingDescription'] === 1, 'Independent missing fields');
checkSeo($split['duplicateUrl'] === 2 && !$split['duplicateTitle'] && !$split['duplicateDescription'], 'Duplicate URL only');
checkSeo($split['byType']['Продукт']['missingDescription'] === 1 && !$split['byType']['Статия']['missingDescription'], 'Per type scope');
checkSeo($localReport['rows']['cms_Articles:10']['key'] === '/article', 'Cron scan without public host');
$local->baseUrl = seo_Rules::siteBase('localhost', 'default.test', 'https');
$configuredReport = seo_Content::scan($local);
checkSeo($configuredReport['rows']['cms_Articles:10']['key'] === 'https://default.test/article', 'Cron scan with configured host');
TestSource::$fail = true;
try {
    seo_Content::scan($site);
    throw new Exception('Expected source failure');
} catch (RuntimeException $e) {
    checkSeo(!Mode::$stack, 'Context restored after failure');
}
$site->cmsDomainId = 4;
try {
    seo_Content::scan($site);
    throw new Exception('Expected closed domain refusal');
} catch (DomainException $e) {
    checkSeo(true, 'Closed domain');
}
echo "SEO rules OK ({$checks})\n";
