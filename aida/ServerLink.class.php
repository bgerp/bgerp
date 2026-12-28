<?php


/**
 * Клас 'aida_ServerLink' - заявките към сървъра на Аида
 *
 * Токънът е само в заглавието на заявката: не влиза в адреса, в журналите и в грешките.
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_ServerLink
{
    /** Версията на протокола */
    const PROTOCOL = 1;


    /** Пътят на входа при сървъра */
    const PATH = '/ai_Gateway/Api/';


    /** Най-големият отговор в байтове */
    const MAX_RESPONSE = 8388608;


    /** Секундите, които чакаме отговор; сървърът задържа проверката най-много 20 */
    const TIMEOUT = 30;


    /** Връзката остава отворена между заявките на процеса: новата по HTTPS струва няколко отивания и връщания */
    protected static $curl;


    /** Адресът е HTTPS. Без него минава само адрес от вътрешната мрежа, за проба */
    public static function isAllowed($address)
    {
        $parts = parse_url($address);
        if (empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) return false;
        $scheme = strtolower($parts['scheme'] ?? '');
        if ($scheme === 'https') return true;
        $host = strtolower(trim($parts['host'], '[]'));

        return $scheme === 'http' && ($host === 'localhost' || substr($host, -10) === '.localhost'
            || (filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)));
    }


    /**
     * Изпраща операция и връща отговора ѝ. Заявка не се повтаря оттук
     *
     * @param string $address
     * @param string $token
     * @param string $operation
     * @param array  $params
     * @param int    $timeout   секундите, които чакаме отговор
     *
     * @return array result или error с code, retryable, notSent - заявката не е тръгнала, и, когато е от сървъра, requestId
     */
    public static function call($address, $token, $operation, $params, $timeout = self::TIMEOUT)
    {
        if (!self::isAllowed($address)) return self::error('bad_address');
        // Знаците за нов ред биха добавили заглавия към заявката
        if (!preg_match('/^[\x21-\x7e]+$/D', $token)) return self::error('auth_failed');

        $body = '';
        if (!self::$curl) self::$curl = curl_init();
        $curl = self::$curl;
        // Маха настройките от предишната заявка, но не и отворената връзка
        curl_reset($curl);
        curl_setopt_array($curl, array(
            CURLOPT_URL => rtrim($address, '/') . self::PATH,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(array('operation' => $operation, 'params' => (object) $params), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            // Празното Expect спира изчакването на 100 Continue
            CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Accept: application/json', 'X-Aida-Protocol: ' . self::PROTOCOL, 'Authorization: Bearer ' . $token, 'Expect:'),
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            // Пренасочване би отнесло токъна на друг адрес
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => function ($curl, $chunk) use (&$body) {
                $body .= $chunk;

                return strlen($body) > self::MAX_RESPONSE ? 0 : strlen($chunk);
            },
        ));
        curl_exec($curl);
        $errno = curl_errno($curl);

        // 35 - няма общ протокол; 51, 58, 60, 77, 83 - сертификатът или собственият списък с издатели
        $isNotSent = $errno && !curl_getinfo($curl, CURLINFO_REQUEST_SIZE) ? array('notSent' => true) : array();
        if (in_array($errno, array(35, 51, 58, 60, 77, 83), true)) return self::error('certificate', false, $isNotSent);
        if ($errno === 23) return self::error('bad_response');
        if ($errno) return self::error('unreachable', true, $isNotSent);

        $response = json_decode($body, true, 128);
        if (is_array($response['result'] ?? null)) return array('result' => $response['result']);
        $code = $response['error']['code'] ?? null;
        if (!is_string($code) || !preg_match('/^[a-z_]{1,32}$/D', $code)) return self::error('bad_response', true);

        return array('error' => array('code' => $code, 'retryable' => !empty($response['error']['retryable']),
            'requestId' => is_string($response['error']['requestId'] ?? null) ? $response['error']['requestId'] : null) + $response['error']);
    }


    protected static function error($code, $retryable = false, $extra = array())
    {
        return array('error' => array('code' => $code, 'retryable' => $retryable) + $extra);
    }
}
