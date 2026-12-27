<?php


/**
 * Пуска действие на собствената инсталация във фонов процес, без да го чака
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_BackgroundRequest
{
    /** Секунди, ако действието не освободи заявката си веднага */
    const TIMEOUT = 2;


    /**
     * Действието трябва да освободи заявката с core_App::flushAndClose(false). GET, а не HEAD както в core_Url::start():
     * по HTTPS Apache задържа отговора на HEAD до края на действието и всяко пускане чака целия срок
     *
     * @param string $url
     */
    public static function start($url)
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_FRESH_CONNECT => true, CURLOPT_TIMEOUT => self::TIMEOUT,
            // Локалният hosts/vhost може да дава друг сертификат
            CURLOPT_SSL_VERIFYHOST => 0, CURLOPT_SSL_VERIFYPEER => false));
        curl_exec($curl);
        curl_close($curl);
    }
}
