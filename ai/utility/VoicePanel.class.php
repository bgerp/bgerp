<?php


/**
 * Клас 'ai_utility_VoicePanel' - гласът на страницата на разговора: микрофонът, говорителите и заявките им
 *
 * Файлът е еднакъв в smart и bgerp. Кой разпознава речта, решава викащият: ai_Voice в smart, aida_Voice при клиент без него.
 *
 * @category  bgerp
 * @package   ai
 *
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_utility_VoicePanel
{
    /**
     * Добавя микрофона и говорителите към страницата
     *
     * @param core_ET       $tpl
     * @param stdClass|null $dialog
     * @param bool          $canListen
     * @param bool          $canSpeak
     * @param int           $maxBytes  най-големият запис
     */
    public static function attach($tpl, $dialog, $canListen, $canSpeak, $maxBytes)
    {
        $id = (int) ($dialog->id ?? 0);
        $token = core_Session::get('aiVoiceToken');
        if (!$token) {
            $token = bin2hex(random_bytes(32));
            core_Session::set('aiVoiceToken', $token);
        }
        $config = array(
            'url' => toUrl(array('ai_Dialogs', 'voice', $id ?: null)),
            'token' => $token, 'dialogId' => $id, 'userId' => core_Users::getCurrent(),
            'canAsk' => ai_Dialogs::haveRightFor('ask', $dialog) && !ai_Dialogs::getQuestionBlock(),
            'maxBytes' => $maxBytes, 'inlineSubmit' => true,
            'canListen' => $canListen, 'canSpeak' => $canSpeak,
        );
        $labels = array(
            'mic' => 'Запис на съобщение', 'stop' => 'Спиране и изпращане на записа',
            'speaker' => 'Прочитане на отговора', 'pause' => 'Пауза', 'resume' => 'Продължаване',
            'paused' => 'Озвучаването е на пауза',
            'recording' => 'Записва... След говорене 2 секунди тишина изпращат съобщението. Можете да натиснете и стоп.',
            'recordingManual' => 'Записва... Автоматичното спиране не е достъпно. Натиснете стоп, за да изпратите.',
            'transcribing' => 'Разпознаване на речта...', 'loading' => 'Подготвяне на гласа...',
            'recover' => 'Обнови отговора',
            'reconnecting' => 'Връзката прекъсна. Проверяваме отново за отговора...',
            'pollFailed' => 'Не успяхме да получим отговора. Натиснете „Обнови отговора“, когато връзката се възстанови.',
            'working' => 'Аида подготвя отговора...', 'stopAgent' => 'Спри Аида',
            'submitFailed' => 'Не успяхме да обновим разговора. Текстът е запазен в полето; отворете разговора, за да проверите дали е изпратен.',
            'playing' => 'Аида говори', 'muted' => 'Тих чат',
            'insecure' => 'Браузърът не счита тази страница за защитена. Отворете я през HTTPS с доверен сертификат. Текущ адрес:',
            'noMedia' => 'Браузърът не предоставя достъп до микрофон на тази страница. Отворете адреса директно в Safari или Chrome, извън вграден браузър на приложение.',
            'noRecorder' => 'Този браузър няма поддръжка за запис на звук (MediaRecorder). Обновете браузъра или iOS.',
            'denied' => 'Няма достъп до микрофона. Проверете разрешението в браузъра.',
            'failed' => 'Гласовата заявка не успя. Текстовият чат остава достъпен.',
            'blocked' => 'Браузърът спря автоматичния звук. Натиснете говорителя за пускане.',
            'draft' => 'Разпознатият текст е добавен към черновата. Прегледайте го и натиснете Изпращане.',
            'tooLarge' => 'Записът е твърде голям. Опитайте с по-кратко съобщение.',
            'empty' => 'Не е разпозната реч. Опитайте отново.',
        );
        foreach ($labels as $key => $label) $config['labels'][$key] = tr($label);
        $tpl->push('ai/js/voice.js', 'JS');
        $tpl->push('ai/css/voice.css', 'CSS');
        jquery_Jquery::run($tpl, 'aiVoiceInit(' . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');', true);
    }


    /**
     * Проверява гласовата заявка: само POST със сесиен токен и с право върху разговора. На poll отговаря веднага
     *
     * @param ai_Dialogs $mvc
     * @param array      $operations позволените: speak, transcribe, poll
     *
     * @return array операцията и разговорът; null за нов
     */
    public static function open($mvc, $operations)
    {
        self::requireToken();
        $id = Request::get('id', 'int');
        $dialog = $id ? $mvc->fetch($id) : null;
        if ($id) {
            expect($dialog && ($dialog->kind ?? null) === 'chat');
            $mvc->requireRightFor('single', $dialog);
        }
        // Липсващият параметър идва като празен низ, затова не се разчита на ??.
        $operation = Request::get('operation', 'varchar') ?: ($_SERVER['HTTP_X_AI_VOICE_OPERATION'] ?? null);
        expect(in_array($operation, $operations, true));
        if ($operation === 'poll') {
            expect($dialog);
            self::snapshot($mvc, $dialog);
        }
        if ($operation === 'transcribe') {
            $mvc->requireRightFor('ask', $dialog);
            if ($message = ai_Dialogs::getQuestionBlock()) self::fail($message, 409);
        }

        return array($operation, $dialog);
    }


    /** Проверява сесийния токен и при двоичния микрофонен вход. */
    public static function requireToken()
    {
        expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
        $savedToken = (string) core_Session::get('aiVoiceToken');
        $token = (string) (Request::get('voiceToken', 'varchar') ?: ($_SERVER['HTTP_X_AI_VOICE_TOKEN'] ?? ''));
        // Отворената страница пази токена на старата сесия - помага само презареждане.
        if (core_Users::getCurrent() <= 0 || $savedToken === '' || !hash_equals($savedToken, $token)) {
            self::fail('Сесията е изтекла или е сменена. Презаредете страницата, за да използвате гласа', 403);
        }
        expect(ai_DialogExtras::canUseAi());
    }


    /**
     * Приема ограничен двоичен запис без multipart и без постоянен файл.
     *
     * @param resource|false $input Входящ поток.
     * @param int $maxBytes Най-големият запис.
     * @return resource Временен файл, затварян от извикващия код.
     */
    public static function copyRecording($input, $maxBytes)
    {
        if (!is_resource($input) || !($output = tmpfile())) {
            throw new RuntimeException('Неуспешно приемане на аудиозаписа');
        }
        $accepted = false;
        try {
            $size = stream_copy_to_stream($input, $output, $maxBytes + 1);
            if ($size === false || $size <= 0 || $size > $maxBytes) {
                throw new RuntimeException('Невалиден или прекалено голям аудиозапис');
            }
            rewind($output);
            $accepted = true;

            return $output;
        } finally {
            if (!$accepted) fclose($output);
        }
    }


    /** Same-page voice turn: preserve the browser's user-activated audio element. */
    public static function snapshot($mvc, $dialog)
    {
        $mvc->requireRightFor('single', $dialog);
        ai_DialogTurns::maintainDialog($dialog->id);
        ai_Dialogs::markWatching($dialog->id);
        $active = ai_DialogTurns::getActiveTurn($dialog->id);
        $waiting = ai_DialogTurns::getWaitingTurn($dialog->id);
        $canAsk = !$active && $mvc->haveRightFor('ask', $dialog) && !ai_Dialogs::getQuestionBlock();
        if ($waiting && !empty($waiting->ask['options']) && empty($waiting->ask['allowFreeText'])) $canAsk = false;
        core_App::outputJson(array(
            'dialogId' => (int) $dialog->id,
            'voiceUrl' => toUrl(array($mvc, 'voice', $dialog->id)),
            'askUrl' => toUrl(array($mvc, 'ask', $dialog->id)),
            'singleUrl' => toUrl(array($mvc, 'single', $dialog->id, '#' => 'aiChatEnd')),
            'stopUrl' => $active ? toUrl(array($mvc, 'stop', $dialog->id, 'ret_url' => array($mvc, 'single', $dialog->id))) : null,
            'html' => $mvc->renderTurns($dialog)->getContent(),
            'signature' => ai_DialogTurns::getSignature((int) ($dialog->id ?? 0)),
            'working' => (bool) $active, 'canAsk' => (bool) $canAsk,
            'answerTo' => (int) ($waiting->id ?? 0), 'clientKey' => bin2hex(random_bytes(16)),
            'status' => $active ? ai_DialogTurns::getWorkingStatus($dialog, $active) : '',
        ));
    }


    /** Отказ с обяснение за потребителя */
    public static function fail($message, $status)
    {
        http_response_code($status);
        core_App::outputJson(array('error' => tr($message)));
    }
}
