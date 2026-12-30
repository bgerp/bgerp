<?php


/** Resolve the CMS default for display without using a request, cron or CLI host. */
class cms_DomainHost
{
    public static function origin($value, $scheme)
    {
        $raw = trim((string) $value);
        if (!preg_match('~^(?:(https?)://)?([a-z0-9.-]+)(?::([0-9]{1,5}))?/?$~iD', $raw, $parts)) return null;
        $host = strtolower(rtrim($parts[2], '.'));
        $port = isset($parts[3]) ? (int) $parts[3] : null;
        if ($host === 'localhost' || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || ($port !== null && ($port < 1 || $port > 65535))) return null;

        return strtolower($parts[1] ?: $scheme) . '://' . $host . ($port ? ':' . $port : '') . '/';
    }


    public static function configured($scheme = 'https')
    {
        foreach (array('BGERP_ABSOLUTE_HTTP_HOST', 'FORCE_BGERP_ABSOLUTE_HTTP_HOST', 'BGERP_VHOST') as $name) {
            if (defined($name) && ($url = self::origin(constant($name), $scheme))) return $url;
        }

        return null;
    }


    public static function display($domain)
    {
        if ($domain !== 'localhost' || !($url = self::configured())) return $domain;

        return substr($url, strpos($url, '://') + 3, -1);
    }
}
