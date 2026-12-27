<?php


/**
 * Отпечатъците на собствените умения при клиента: по тях той и сървърът виждат има ли промяна
 *
 * Общ код за двете страни (виж aida_Skills): смятането трябва да е еднакво.
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_utility_SkillSet
{
    /** Началото на имената при сървъра: така собствено умение не съвпада с общо */
    const PREFIX = 'own_';


    /** Най-многото умения и дължината на текстовете в знаци */
    const MAX_SKILLS = 100;
    const MAX_NAME = 100;
    const MAX_DESCRIPTION = 800;
    const MAX_CONTENT = 60000;
    /** Собствените инструменти в едно умение и описанията им като JSON */
    const MAX_TOOLS = 30;
    const MAX_TOOLS_JSON = 60000;


    /** Отпечатъкът на едно умение; $tools са описанията на собствените му инструменти (виж aida_OwnTools::describe()) */
    public static function getHash($name, $description, $content, $tools = array())
    {
        return hash('sha256', json_encode(array_merge(array((string) $name, (string) $description, (string) $content), $tools ? array($tools) : array()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }


    /**
     * Отпечатъкът на всички
     *
     * @param array $hashes име => отпечатък
     *
     * @return string празен, ако няма умения
     */
    public static function getSetHash($hashes)
    {
        if (!$hashes) return '';
        ksort($hashes, SORT_STRING);

        return hash('sha256', json_encode($hashes, JSON_UNESCAPED_UNICODE));
    }


    /** Името без началото му: малки букви, цифри, тире и долна черта */
    public static function isName($name)
    {
        return is_string($name) && mb_strlen($name) <= self::MAX_NAME && preg_match('/^[\p{Ll}\p{Lo}\p{N}_-]+$/Du', $name);
    }
}
