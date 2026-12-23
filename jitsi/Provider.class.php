<?php


/**
 * Стаи в Jitsi Meet. Без заявки към сървъра - стаята възниква при първото влизане.
 *
 * @category  bgerp
 * @package   jitsi
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 * @title     Jitsi Meet
 */
class jitsi_Provider
{
    public $interfaces = 'videocall_ProviderIntf';


    public function createRoom()
    {
        return bin2hex(random_bytes(16));
    }


    /** Часове, в които подписът за влизане важи */
    const TOKEN_HOURS = 12;


    public function getUrl($room)
    {
        $domain = strtolower(trim((string) jitsi_Setup::get('DOMAIN')));
        if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)*(:[0-9]{1,5})?$/D', $domain)) {

            return null;
        }

        return 'https://' . $domain . '/' . rawurlencode((string) $room);
    }


    /**
     * При зададени App ID и таен ключ адресът носи подписан токен за текущия потребител и тази стая.
     */
    public function getJoinUrl($room)
    {
        $url = $this->getUrl($room);
        $appId = trim((string) jitsi_Setup::get('APP_ID'));
        $secret = (string) jitsi_Setup::get('APP_SECRET');
        if ($url === null || ($appId === '' && $secret === '')) {

            return $url;
        }
        if ($appId === '' || $secret === '') {

            return null;
        }
        $claims = array('iss' => $appId, 'aud' => $appId, 'room' => $room,
            'sub' => preg_replace('/:\d+$/', '', (string) parse_url($url, PHP_URL_HOST)),
            'exp' => dt::mysql2timestamp(dt::now()) + self::TOKEN_HOURS * 3600);
        // Jitsi приема в context.user само низове
        $user = array_filter(array('name' => (string) core_Users::getCurrent('names'), 'email' => (string) core_Users::getCurrent('email')), 'strlen');
        if ($user) {
            $claims['context'] = array('user' => $user);
        }

        return $url . '?jwt=' . eurooffice_Jwt::encode($claims, $secret);
    }
}
