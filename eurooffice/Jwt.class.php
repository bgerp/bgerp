<?php


/**
 * Подпис JWT (HS256) за обмена с Euro-Office
 *
 * @category  vendors
 * @package   eurooffice
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class eurooffice_Jwt
{
    /**
     * Подписва данните
     *
     * @param array  $payload
     * @param string $secret
     *
     * @return string
     */
    public static function encode($payload, $secret)
    {
        $head = self::base64(json_encode(array('alg' => 'HS256', 'typ' => 'JWT')));
        $body = self::base64(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return "{$head}.{$body}." . self::base64(hash_hmac('sha256', "{$head}.{$body}", (string) $secret, true));
    }


    /**
     * Проверява подписа и връща данните
     *
     * @param string $token
     * @param string $secret - без тайна нищо не се приема
     *
     * @return array|null - null при грешен подпис или формат
     */
    public static function decode($token, $secret)
    {
        if (!is_string($token)) {

            return null;
        }
        $parts = explode('.', $token);
        if ((string) $secret === '' || countR($parts) != 3) {

            return null;
        }

        list($head, $body, $sign) = $parts;
        $header = json_decode((string) self::unbase64($head), true);
        if (($header['alg'] ?? null) !== 'HS256') {

            return null;
        }

        $expected = self::base64(hash_hmac('sha256', "{$head}.{$body}", (string) $secret, true));
        if (!hash_equals($expected, $sign)) {

            return null;
        }

        $payload = json_decode((string) self::unbase64($body), true);

        $now = time();
        if (!is_array($payload)
            || (array_key_exists('exp', $payload) && (!is_int($payload['exp']) || $payload['exp'] <= $now))
            || (array_key_exists('nbf', $payload) && (!is_int($payload['nbf']) || $payload['nbf'] > $now))) {

            return null;
        }

        return $payload;
    }


    /**
     * Base64 за адреси, без допълване
     */
    protected static function base64($str)
    {
        return rtrim(strtr(base64_encode($str), '+/', '-_'), '=');
    }


    /**
     * Обратното на base64()
     */
    protected static function unbase64($str)
    {
        return base64_decode(strtr($str, '-_', '+/'));
    }
}
