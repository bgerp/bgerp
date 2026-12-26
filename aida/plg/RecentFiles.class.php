<?php


/**
 * В последните файлове на потребителя влизат само файловете, с които е работил самият той
 *
 * Аида работи от негово име: инструментите ѝ, ходовете, подагентите и фоновите задачи
 * поемат потребителя със sudo. Списъкът му „Файлове“ се подрежда по fileman_Log, затова
 * тези редове не се записват. Времето на последно използване на данните (fileman_Data)
 * се обновява както досега.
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
class aida_plg_RecentFiles extends core_Plugin
{
    /**
     * Закача плъгина към fileman_Log веднъж за процеса
     *
     * Нужно е само докато пакетът не е инициализиран: след това плъгинът е инсталиран постоянно.
     */
    public static function attach()
    {
        static $attached = false;
        if ($attached) return;

        if (cls::load('fileman_Log', true)) {
            cls::get('core_Plugins')->setPlugin('fileman_Log', get_called_class());
        }
        $attached = true;
    }


    /**
     * Редът не се записва, когато файлът се ползва от името на потребителя
     */
    public static function on_BeforeSave($mvc, &$id, &$rec, &$fields = null, $mode = null)
    {
        if (self::isOnBehalf()) return false;
    }


    /**
     * Дали текущият код ползва файловете от името на потребителя, а не той самият
     *
     * @return bool
     */
    public static function isOnBehalf()
    {
        if (Mode::is('aiToolInvocation')) return true;

        // sudo: фонова работа (ходове и инструменти на Аида, задачи) или външен преглед от името на подателя
        $current = Mode::get('currentUserRec');

        return is_object($current) && !empty($current->_isSudo);
    }
}
