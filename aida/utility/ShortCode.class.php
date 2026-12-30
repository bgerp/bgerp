<?php


/**
 * Клас 'aida_utility_ShortCode' - къси кодове за всичко, което моделът преписва: xxxx-xxxx-xxxx-xxxx
 *
 * Дългите отпечатъци се преписват грешно и струват излишни стъпки. Моделът не бива да получава код,
 * по-дълъг от този.
 *
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_utility_ShortCode
{
    /** Значещи знаци в кода */
    const LENGTH = 16;


    /** Колко минути се пази състоянието зад код от keep() */
    const KEEP_MINUTES = 1440;


    /** Само сред последните издадени кодове допускаме един сгрешен знак. */
    const MAX_ISSUED = 100;


    /**
     * Къс код от шестнайсетичен отпечатък
     *
     * @param string $hash
     *
     * @return string
     */
    public static function format($hash)
    {
        return implode('-', str_split(substr($hash, 0, self::LENGTH), 4));
    }


    /** Значещите знаци за точно и приблизително сравнение, включително при старите дълги отпечатъци. */
    private static function normalize($given)
    {
        $given = str_replace('-', '', strtolower(trim($given)));
        if (strlen($given) >= 20 && ctype_xdigit($given)) return substr($given, 0, self::LENGTH);

        return $given;
    }


    /**
     * Дали подаденото е този код; тиретата и регистърът са без значение, а целият отпечатък също се приема.
     * Един сгрешен, пропуснат или излишен знак се прощава: различните кодове се различават в почти всички знаци.
     *
     * @param string $code  от format()
     * @param mixed  $given
     * @param int    $min   най-малко знаци; под LENGTH само за кодове от сесии, започнати преди късия вид
     *
     * @return bool
     */
    public static function matches($code, $given, $min = self::LENGTH)
    {
        if (!is_string($given)) return false;
        $given = self::normalize($given);
        $code = str_replace('-', '', $code);
        if (strlen($code) !== self::LENGTH) return false;
        if (strlen($given) > self::LENGTH + 1) return false;
        if (strlen($given) >= self::LENGTH - 1) return levenshtein($code, $given) <= 1;

        return strlen($given) >= $min && strpos($code, $given) === 0;
    }


    /**
     * Пази състояние за следващо извикване на текущия потребител и връща кода му
     *
     * @param string $owner за какво е състоянието
     * @param array  $state
     *
     * @return string
     */
    public static function keep($owner, $state)
    {
        $code = self::format(hash('sha256', serialize($state)));
        core_Cache::set('aidaShortCode', self::key($owner, $code), $state, self::KEEP_MINUTES);
        self::remember($owner, $code);

        return $code;
    }


    /**
     * Помни издаден код на текущия потребител, за да го намира resolve()
     *
     * @param string $owner
     * @param string $code
     */
    public static function remember($owner, $code)
    {
        $codes = core_Cache::get('aidaShortCode', self::key($owner, 'issued'));
        $codes = array_diff(is_array($codes) ? $codes : array(), array($code));
        $codes[] = $code;
        core_Cache::set('aidaShortCode', self::key($owner, 'issued'), array_slice($codes, -self::MAX_ISSUED), self::KEEP_MINUTES);
    }


    /**
     * Издаденият на потребителя код, който отговаря на преписания; null - няма такъв
     *
     * @param string        $owner
     * @param mixed         $given
     * @param callable|null $load Чете данните за точен код, когато се пазят отделно от keep().
     * @param array|null    $stored Вече прочетените данни за код извън списъка.
     *
     * @return string|null
     */
    public static function resolve($owner, $given, $load = null, &$stored = null)
    {
        $stored = null;
        if (!is_string($given)) return null;
        $codes = core_Cache::get('aidaShortCode', self::key($owner, 'issued'));
        if (!is_array($codes)) $codes = array();

        // По-нов близък код не трябва да измества точно преписания.
        $plain = self::normalize($given);
        if (strlen($plain) === self::LENGTH && ctype_xdigit($plain)) {
            $exact = self::format($plain);
            if (in_array($exact, $codes, true)) return $exact;
            // Състоянието може още да е валидно, след като кодът е отпаднал от списъка.
            $data = $load ? $load($exact) : core_Cache::get('aidaShortCode', self::key($owner, $exact));
            if (is_array($data)) {
                $stored = $data;

                return $exact;
            }
        }
        foreach (array_reverse($codes) as $code) {
            if (self::matches($code, $given)) return $code;
        }

        return null;
    }


    /**
     * Състоянието зад кода; null - няма такова за този потребител или е изтекло
     *
     * @param string $owner
     * @param mixed  $code
     * @param string $oldKey ключът на дългите подписани маркери от сесии, започнати преди късия вид
     *
     * @return array|null
     */
    public static function recall($owner, $code, $oldKey)
    {
        if (!is_string($code)) return null;
        // Дългият маркер започва с произволни знаци и не бива да се сравнява с късите
        if (strlen($code) > self::LENGTH + 5) {
            $signed = str::checkHash($code, 32, $oldKey . (int) core_Users::getCurrent());
            $state = $signed === false ? null : json_decode(base64_decode($signed, true) ?: '', true);

            return is_array($state) ? $state : null;
        }
        $code = self::resolve($owner, $code, null, $state);
        if ($code === null) return null;
        $state = $state ?? core_Cache::get('aidaShortCode', self::key($owner, $code));

        return is_array($state) ? $state : null;
    }


    /** Ключът е личен: чужд код не отваря нищо */
    protected static function key($owner, $code)
    {
        return $owner . '.' . (int) core_Users::getCurrent() . '.' . $code;
    }
}
