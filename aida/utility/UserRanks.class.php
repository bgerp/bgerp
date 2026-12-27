<?php


/**
 * Рангът на потребителя до ника му в текста за Аида: така тя различава служителите от външните партньори.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_UserRanks
{
    /** Ранговете на bgERP по старшинство; powerPartner преди partner, защото го наследява */
    const RANKS = array('ceo', 'manager', 'officer', 'executive', 'powerPartner', 'partner');


    /**
     * Ранговете на активните потребители
     *
     * @return array  ник с малки букви => ранг
     */
    public static function getNickRanks()
    {
        static $map = null;
        if ($map !== null) return $map;

        $rankIds = array();
        foreach (self::RANKS as $rank) {
            $id = core_Roles::fetchByName($rank);
            if ($id) $rankIds[(int) $id] = $rank;
        }
        $map = array();
        $query = core_Users::getQuery();
        $query->where("#state = 'active'");
        $query->show('nick,roles,rolesInput');
        while ($rec = $query->fetch()) {
            $rank = self::pick($rankIds, keylist::toArray($rec->rolesInput ?? '')) ?? self::pick($rankIds, keylist::toArray($rec->roles ?? ''));
            if ($rank !== null && ($rec->nick ?? '') !== '') $map[strtolower($rec->nick)] = $rank;
        }

        return $map;
    }


    /** Рангът на активен потребител или null */
    public static function get($userId)
    {
        $nick = $userId > 0 ? core_Users::fetchField((int) $userId, 'nick') : null;

        return $nick ? (self::getNickRanks()[strtolower($nick)] ?? null) : null;
    }


    /**
     * Дописва ранга след всяко @ник на активен потребител, както bgERP разпознава споменаванията
     *
     * @param string $text
     *
     * @return string  "@Eli (manager)"; вече дописаното не се повтаря
     */
    public static function annotate($text)
    {
        $text = (string) $text;
        if (strpos($text, '@') === false || !preg_match_all('/\B@([\w.]*\w)/', $text, $matches, PREG_OFFSET_CAPTURE)) return $text;

        $ranks = self::getNickRanks();
        $res = '';
        $pos = 0;
        foreach ($matches[1] as $match) {
            list($nick, $offset) = $match;
            $rank = $ranks[strtolower($nick)] ?? null;
            $end = $offset + strlen($nick);
            if ($rank === null || substr($text, $end, strlen($rank) + 3) === " ({$rank})") continue;
            $res .= substr($text, $pos, $end - $pos) . " ({$rank})";
            $pos = $end;
        }

        return $res . substr($text, $pos);
    }


    /** Най-старшият ранг сред ролите */
    protected static function pick($rankIds, $roleIds)
    {
        foreach (self::RANKS as $rank) {
            $id = array_search($rank, $rankIds, true);
            if ($id !== false && isset($roleIds[$id])) return $rank;
        }

        return null;
    }
}
