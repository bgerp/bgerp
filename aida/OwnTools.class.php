<?php


/**
 * Собствените инструменти на инсталацията: пакет от всяко хранилище може да даде на Аида свои
 *
 * Класът е {пакет}_AidaTools във файла {пакет}/AidaTools.class.php и важи, докато пакетът е инсталиран:
 *  - getTools() връща име => description (какво прави), params (JSON схема на аргументите), write (променя ли данни; без него
 *    се смята, че променя) и sends (изпраща ли нещо навън).
 *  - run($name, $args) връща масив с данните или array('error' => 'причината'). Работи от името на питащия и сам проверява правата му.
 * Аида научава за инструмента от умение, което го посочва с името {пакет}.{име} (виж bgerp/aida/README.md).
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_OwnTools
{
    /** Името на класа след името на пакета */
    const SUFFIX = '_AidaTools';


    /** Инструментът: {пакет}.{име} */
    const NAME_PATTERN = '/^([a-z][a-z0-9_]*)\.([a-z][a-zA-Z0-9]*)$/D';


    /**
     * Инструментите на инсталираните пакети
     *
     * @return array {пакет}.{име} => description, params, write и sends
     */
    public static function getAll()
    {
        static $tools;
        if (isset($tools)) return $tools;
        $tools = array();
        foreach (core_Packs::getUsedPacksNamesArr() as $pack) {
            if (!preg_match('/^[a-z][a-z0-9_]*$/D', $pack) || !getFullPath("{$pack}/AidaTools.class.php")) continue;
            try {
                foreach (cls::get($pack . self::SUFFIX)->getTools() as $name => $tool) {
                    if (!preg_match(self::NAME_PATTERN, "{$pack}.{$name}")) throw new RuntimeException("Невалидно име на инструмент на Аида: {$pack}.{$name}");
                    $tools["{$pack}.{$name}"] = array('description' => (string) ($tool['description'] ?? ''), 'write' => ($tool['write'] ?? true) !== false, 'sends' => !empty($tool['sends']),
                        // Само масиви: отпечатъкът на умението трябва да е същият и след пренасянето му
                        'params' => json_decode(json_encode($tool['params'] ?? array()), true) + array('type' => 'object', 'properties' => array()));
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // Грешка в един пакет не спира Аида
                reportException($e);
            }
        }
        ksort($tools, SORT_STRING);

        return $tools;
    }


    /** @return array резултатът или error */
    public static function run($name, $args)
    {
        if (!isset(self::getAll()[$name])) return array('error' => "Unknown tool: {$name}", 'reason' => 'not_found');
        list($pack, $tool) = explode('.', $name);
        $res = cls::get($pack . self::SUFFIX)->run($tool, $args);

        return is_array($res) ? $res : array('error' => "{$name} returned no data", 'reason' => 'failed');
    }


    /**
     * Описанията на посочените в умение инструменти; непознатите се пропускат
     *
     * @param string[] $names
     *
     * @return array списък от name, description и params
     */
    public static function describe($names)
    {
        $res = array();
        foreach (array_intersect_key(self::getAll(), array_flip($names)) as $name => $tool) $res[] = array('name' => $name, 'description' => $tool['description'], 'params' => $tool['params']);

        return $res;
    }
}
