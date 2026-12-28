<?php


/**
 * Клас 'aida_utility_UserWords' - дали цитатът на модела е от съобщението на потребителя
 *
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_utility_UserWords
{
    /**
     * Дали думите са в съобщението - като цели думи, без значение от регистъра и празните места
     *
     * @param mixed       $words
     * @param string|null $message
     *
     * @return bool
     */
    public static function isQuoted($words, $message)
    {
        if (!is_string($words)) return false;
        $words = trim(preg_replace('/\s+/u', ' ', $words) ?? '', " \"'„“”«»");
        if (!preg_match('/[\pL\pN]/u', $words)) return false;
        $message = preg_replace('/\s+/u', ' ', (string) $message) ?? '';

        return (bool) preg_match('/(?<![\pL\pN])' . preg_quote($words, '/') . '(?![\pL\pN])/iu', $message);
    }
}
