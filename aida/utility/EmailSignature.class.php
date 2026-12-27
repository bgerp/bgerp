<?php


/**
 * Подписът на изходящ имейл: стандартният footer на родната форма (email_Outgoings::getFooter), добавян след текста.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_EmailSignature
{
    const PARAM = 'appendSignature';

    const DESCRIPTION = 'Default true: bgERP appends the user\'s signature with greeting. false: body has its own.';


    /**
     * Дали класът е изходящ имейл
     */
    public static function isEmail($mvc)
    {
        return $mvc instanceof email_Outgoings;
    }


    /**
     * Изважда appendSignature от параметрите
     *
     * @return array ['append' => bool] или ['error' => string]
     */
    public static function take(&$params)
    {
        $value = array_key_exists(self::PARAM, (array) $params) ? $params[self::PARAM] : true;
        unset($params[self::PARAM]);
        if ($value === null) $value = true;
        if (!is_bool($value)) return array('error' => self::PARAM . ' must be true or false.');

        return array('append' => $value);
    }


    /**
     * Добавя подписа към body според appendSignature; без подаден body остава
     * текстът на формата, който вече е с подпис.
     *
     * @param int|null $userId чийто е подписът; по подразбиране текущият потребител
     *
     * @return array|string параметрите без appendSignature или текст на грешка
     */
    public static function apply($params, $ctx, $userId = null)
    {
        $signature = self::take($params);
        if (isset($signature['error'])) return $signature['error'];

        $body = $params['body'] ?? null;
        if (!is_string($body) || trim($body) === '') {
            return $signature['append'] ? $params : 'body is required when ' . self::PARAM . ' is false.';
        }
        if ($signature['append']) {
            $params['body'] = self::append($body, self::footer($ctx, $params['originId'] ?? ($ctx->originId ?? null), $body, true, $userId));
        }

        return $params;
    }


    /**
     * Подписът в езика на имейла, както го слага родната форма
     *
     * @param object      $ctx  контекст от aida_utility_Handles::getContext()
     * @param int|null    $originId
     * @param string|null $body текстът, по който се уточнява езикът
     * @param bool        $withCountry с държавата на контрагента (при false - без)
     * @param int|null    $userId      чийто е подписът; по подразбиране този от контекста или текущият потребител
     */
    public static function footer($ctx, $originId = null, $body = null, $withCountry = true, $userId = null)
    {
        $userId = $userId ?? ($ctx->userId ?? null);
        $folderId = $ctx->folderId ?? null;
        $threadId = $ctx->threadId ?? null;
        if (!$threadId && $originId) $threadId = doc_Containers::fetchField($originId, 'threadId');
        if (!$folderId && $threadId) $folderId = doc_Threads::fetchField($threadId, 'folderId');

        $countryId = null;
        if ($withCountry && $folderId) {
            $contragent = doc_Folders::getContragentData($folderId);
            $countryId = is_object($contragent) ? ($contragent->countryId ?? null) : null;
        }

        core_Lg::push(email_Outgoings::getLanguage($originId, $threadId, $folderId, $body));
        try {
            return trim((string) email_Outgoings::getFooter($countryId, $userId));
        } finally {
            core_Lg::pop();
        }
    }


    /**
     * Добавя подписа след текста
     */
    public static function append($body, $footer)
    {
        $body = rtrim((string) $body);

        return $footer === '' ? $body : $body . "\n\n" . $footer;
    }


    /**
     * Маха подписа от края на текста по подразбиране на формата
     */
    public static function strip($body, $footers)
    {
        $trimmed = rtrim((string) $body);
        foreach ((array) $footers as $footer) {
            $len = strlen($footer);
            if ($len && substr($trimmed, -$len) === $footer) {
                return rtrim(substr($trimmed, 0, -$len));
            }
        }

        return $body;
    }


    /**
     * Полето в схемата на формата: тялото без подписа и appendSignature с подписа
     *
     * @param bool|null   $append       null = true, ако текущият текст е завършвал с подписа
     * @param string|null $languageBody записаният текст, по който се определя езикът на подписа при редакция
     */
    public static function describeInSchema(&$fields, $ctx, $originId, $append = null, $languageBody = null)
    {
        $footer = self::footer($ctx, $originId, $languageBody);
        $body = $fields['body']['value'] ?? null;
        if (is_string($body)) {
            $stripped = self::strip($body, array($footer, self::footer($ctx, $originId, $languageBody, false)));
            if ($append === null) $append = $stripped !== $body;
            $fields['body']['value'] = $stripped;
        }
        $fields[self::PARAM] = array(
            'caption' => 'Append signature',
            'type' => 'boolean',
            'value' => (bool) $append,
            'signature' => $footer,
            'description' => self::DESCRIPTION,
        );
    }


    /**
     * Контекстът на подписа за записан имейл: подписът в черновата е на създателя ѝ
     */
    protected static function recContext($rec)
    {
        $createdBy = (int) ($rec->createdBy ?? 0);

        return (object) array('folderId' => $rec->folderId ?? null, 'threadId' => $rec->threadId ?? null,
            'userId' => $createdBy > 0 ? $createdBy : null);
    }


    /**
     * Схемата за редакция на чернова: тялото без подписа, ако завършва с него; appendSignature казва дали ще се върне
     */
    public static function describeEditInSchema(&$fields, $rec)
    {
        self::describeInSchema($fields, self::recContext($rec), $rec->originId ?? null, null, (string) ($rec->body ?? ''));
    }


    /**
     * Редакция на чернова: подписът е част от записания текст, затова новият body се подава без него
     * и той се връща според appendSignature (по подразбиране - ако е бил в текущия текст).
     * body, върнат със същия подпис, не го дублира. Без body appendSignature само добавя или маха подписа.
     *
     * @return array|string параметрите без appendSignature или текст на грешка
     */
    public static function applyToEdit($params, $rec)
    {
        $given = array_key_exists(self::PARAM, $params) ? $params[self::PARAM] : null;
        unset($params[self::PARAM]);
        if ($given !== null && !is_bool($given)) return self::PARAM . ' must be true or false.';

        $ctx = self::recContext($rec);
        $originId = $rec->originId ?? null;
        $current = (string) ($rec->body ?? '');
        $bare = self::strip($current, array(self::footer($ctx, $originId, $current), self::footer($ctx, $originId, $current, false)));
        $signed = $bare !== $current;
        $append = $given === null ? $signed : $given;

        if (!array_key_exists('body', $params)) {
            if ($given === null || $append === $signed) return $params;
            $params['body'] = $append ? self::append($bare, self::footer($ctx, $originId, $bare)) : $bare;

            return $params;
        }

        $body = $params['body'];
        if (!$append || !is_string($body) || trim($body) === '') return $params;
        $body = self::strip($body, array(self::footer($ctx, $originId, $body), self::footer($ctx, $originId, $body, false)));
        $params['body'] = self::append($body, self::footer($ctx, $originId, $body));

        return $params;
    }
}
