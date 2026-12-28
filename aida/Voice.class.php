<?php


/**
 * Клас 'aida_Voice' - диктовката в чата на инсталация без smart
 *
 * Записът отива до сървъра на Аида и обратно идва текстът. Не се пази нито тук, нито там.
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_Voice
{
    /** Най-големият запис в байтове: с base64 минава в една заявка до сървъра (до 4 MB). Двете минути на микрофона обикновено са около 2 MB */
    const MAX_AUDIO_BYTES = 3000000;


    /** Секундите, които чакаме текста */
    const TIMEOUT = 110;


    /** Обясненията на отказите; за останалите - виж aida_Servers::getErrorText() */
    const ERRORS = array(
        'no_subscription' => 'Няма наличен абонамент за Аида.',
        'not_available' => 'Не е настроено разпознаване на реч',
        'voice_failed' => 'Записът не беше разпознат. Опитайте отново или напишете съобщението',
        'rate_limited' => 'Вече се обработва гласова заявка. Опитайте след малко',
        'busy' => 'Вече се обработва гласова заявка. Опитайте след малко',
    );


    /**
     * Микрофонът на страницата, когато сървърът разпознава реч
     *
     * @param core_ET       $tpl
     * @param stdClass|null $dialog
     */
    public static function attach($tpl, $dialog = null)
    {
        if (!($tpl instanceof core_ET) || !ai_DialogExtras::canUseAi() || aida_Servers::getProblem() || !aida_Servers::canListen(aida_Servers::getIdForNew())) return;
        ai_utility_VoicePanel::attach($tpl, $dialog, true, false, self::MAX_AUDIO_BYTES);
    }


    /**
     * Отговаря на заявката на страницата с разпознатия текст
     *
     * @param ai_Dialogs $mvc
     */
    public static function respond($mvc)
    {
        ai_utility_VoicePanel::open($mvc, array('transcribe', 'poll'));
        $userId = (int) core_Users::getCurrent();
        core_Session::pause();
        $lock = 'aidaVoice' . $userId;
        if (!core_Locks::obtain($lock, self::TIMEOUT + 10, 1, 1)) ai_utility_VoicePanel::fail(self::ERRORS['busy'], 409);
        try {
            core_App::setTimeLimit(self::TIMEOUT + 20);
            $res = self::transcribe($userId);
        } finally {
            core_Locks::release($lock);
        }
        if (isset($res['error'])) ai_utility_VoicePanel::fail($res['error'], 502);
        core_App::outputJson($res);
    }


    /**
     * Праща записа от тялото на заявката. Не се повтаря: разпознаването е платено
     *
     * @return array text или error
     */
    protected static function transcribe($userId)
    {
        $input = fopen('php://input', 'rb');
        try {
            $recording = ai_utility_VoicePanel::copyRecording($input, self::MAX_AUDIO_BYTES);
            $audio = stream_get_contents($recording);
            fclose($recording);
        } catch (RuntimeException $e) {

            return array('error' => $e->getMessage());
        } finally {
            if (is_resource($input)) fclose($input);
        }
        $res = aida_Servers::call('voice.transcribe', array('initiatorId' => $userId, 'audio' => base64_encode($audio), 'language' => core_Lg::getCurrent()), aida_Servers::getIdForNew(), self::TIMEOUT);
        if (isset($res['error'])) {
            $code = $res['error']['code'];

            return array('error' => $code === 'no_subscription' && is_string($res['error']['details'] ?? null) ? $res['error']['details'] : (self::ERRORS[$code] ?? aida_Servers::getErrorText($code)));
        }
        $text = trim((string) ($res['result']['text'] ?? ''));

        return $text === '' ? array('error' => 'Не е разпозната реч. Опитайте отново.') : array('text' => $text);
    }
}
