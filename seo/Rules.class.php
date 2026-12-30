<?php


/** Pure rules shared by the CMS and reports. */
class seo_Rules
{
    public static function date($value)
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
            || !checkdate((int) substr($value, 5), (int) substr($value, 8), (int) $value)) {
            throw new InvalidArgumentException('Невалидна дата. Използвайте ГГГГ-ММ-ДД.');
        }

        return $value;
    }


    public static function shift($day, $offset)
    {
        return (new DateTimeImmutable(self::date($day), new DateTimeZone('UTC')))->modify((int) $offset . ' days')->format('Y-m-d');
    }


    public static function period($params)
    {
        $to = ($params['to'] ?? '') ?: dt::today();
        $from = ($params['from'] ?? '') ?: self::shift($to, -29);

        return self::range($from, $to, $params['comparison'] ?? 'previous');
    }


    public static function range($from, $to, $comparison = 'previous')
    {
        $days = 1 + (int) ((strtotime(self::date($to) . ' UTC') - strtotime(self::date($from) . ' UTC')) / 86400);
        if ($days < 1 || $days > 366) throw new InvalidArgumentException('Изберете между 1 и 366 дни.');
        if ($comparison === 'year') {
            $previous = function ($d) {
                if (substr($d, 5) === '02-29') $d = substr($d, 0, 5) . '02-28';

                return ((int) $d - 1) . substr($d, 4);
            };

            return array($from, $to, $previous($from), $previous($to));
        }

        return array($from, $to, self::shift($from, -$days), self::shift($from, -1));
    }


    /** A request host, including a cron host, is never a site setting. */
    public static function siteBase($domain, $configured, $scheme)
    {
        $host = strtolower(trim($domain));
        if ($host === 'localhost' && trim((string) $configured) !== '') {
            $candidate = trim($configured);
            if (strpos($candidate, '://') === false) $candidate = $scheme . '://' . $candidate;
            $url = self::url($candidate);
            if ($url && strpbrk($candidate, '?#') === false && parse_url($url, PHP_URL_PATH) === '/') {
                return $url;
            }
        }

        return $scheme . '://' . $host . '/';
    }


    public static function authority($url)
    {
        $parts = parse_url($url);

        return strtolower(rtrim($parts['host'] ?? '', '.')) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }


    /** Only explicit public origins. Drop tracking parameters, fragments and personal query strings. */
    public static function url($raw)
    {
        $raw = trim((string) $raw);
        $p = parse_url($raw);
        if (!is_array($p) || !in_array(strtolower($p['scheme'] ?? ''), array('http','https'), true)
            || empty($p['host']) || isset($p['user']) || isset($p['pass'])
            || !filter_var($p['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) return null;
        $path = $p['path'] ?? '/';
        if (substr($path, 0, 2) === '//') return null;
        if (preg_match('~%(?:2f|5c|0[0-9a-f]|1[0-9a-f])|[\\\\\x00-\x1f]~i', $path)) return null;
        $parts = explode('/', rawurldecode($path));
        if (array_intersect($parts, array('.', '..')) || !mb_check_encoding(implode('/', $parts), 'UTF-8')) return null;
        $url = strtolower($p['scheme']) . '://' . self::authority($raw) . implode('/', array_map('rawurlencode', $parts));

        return strlen($url) <= 1800 ? $url : null;
    }


    /** The CMS domain ID selects the site. Its HTTP and HTTPS paths share a content identity. */
    public static function pageUrl($site, $value)
    {
        $host = self::authority($site->baseUrl);
        $origin = parse_url($site->baseUrl, PHP_URL_SCHEME) . '://' . $host;
        if (substr($value, 0, 1) === '/' && substr($value, 0, 2) !== '//') {
            $value = $origin . $value;
        }
        $url = self::url($value);
        if (!$url || self::authority($url) !== $host) {
            throw new InvalidArgumentException('Адресът е извън сайта.');
        }

        $path = parse_url($url, PHP_URL_PATH);

        return $host === 'localhost' ? $path : $origin . $path;
    }


    public static function channel($site, $referer)
    {
        $host = strtolower((string) parse_url((string) $referer, PHP_URL_HOST));
        if (!$host) return 'direct';
        if ($host === parse_url($site->baseUrl ?? '', PHP_URL_HOST)) return 'internal';
        if (preg_match('/^(www\.)?google\.(com|[a-z]{2}|co\.[a-z]{2}|com\.[a-z]{2})$/D', $host)) return 'google';
        if (in_array($host, array('www.bing.com','bing.com','duckduckgo.com','search.yahoo.com'), true)) return 'search';

        return 'referral';
    }
}
