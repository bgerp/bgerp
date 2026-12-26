<?php


/**
 * Клас 'ai_TaskEngine' - изпълнението на задачите по разписание при инсталация без smart
 *
 * Със smart работи неговият клас със същото име. Тук Аида още не е свързана с отдалечена услуга: задачите се
 * създават и редактират, но не се стартират. Функциите са същите като в smart.
 *
 * @category  bgerp
 * @package   ai
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_TaskEngine
{
    /** Защо задачите не се изпълняват */
    const NOT_CONNECTED = 'Аида още не е свързана. Задачите се пазят, но не се изпълняват.';


    // Изпълненията като данни

    /** Защо задачите не могат да се изпълняват в тази инсталация; null - могат */
    public static function getProblem()
    {
        return self::NOT_CONNECTED;
    }


    /** Изпълнението като данни */
    public static function describeRun($session)
    {
        return null;
    }


    /** Едно изпълнение; null, ако го няма */
    public static function getRun($sessionId)
    {
        return null;
    }


    /** Изпълнението, пуснато със същия ключ; null, ако няма такова */
    public static function findRun($key)
    {
        return null;
    }


    /** Броят на изпълненията на задачата */
    public static function countRuns($taskId)
    {
        return ai_ScheduledTaskRuns::count(array('#taskId = [#1#]', (int) $taskId));
    }


    /** Изпълненията на задачата след дадената сесия, по реда им */
    public static function getRunsAfter($taskId, $sessionId)
    {
        return array();
    }


    /** Дали може да се пусне още едно изпълнение */
    public static function hasCapacity()
    {
        return false;
    }


    // Показването на изпълненията

    /** Състоянието на още неотчетена сесия като текст; null, ако я няма */
    public static function getStateCaption($sessionId)
    {
        return null;
    }


    /** Източниците към отговора на изпълнението като HTML */
    public static function renderSources($sessionId)
    {
        return '';
    }


    /** Списъкът със сесиите на задачата */
    public static function getRunsUrl($taskId)
    {
        return null;
    }


    // Стартирането

    /** Създава сесията на изпълнението, без да я пуска */
    public static function open($request)
    {
        ai_DialogEngine::refuse(self::NOT_CONNECTED);
    }


    /** Свързва сесията с реда ѝ в историята на задачата */
    public static function attachRun($sessionId, $runId)
    {
    }


    /** Пуска изпълнението */
    public static function dispatch($sessionId)
    {
    }


    // Границите на изпълнението: инструментите на модела се проверяват там, където работи той

    /** Главната сесия на изпълнението */
    public static function rootSession($session)
    {
        return null;
    }


    /** Спира, ако изпълнението вече не е разрешено */
    public static function assertExecution($session)
    {
        return null;
    }


    /** Инструментите, които не се ползват в изпълнение по разписание */
    public static function forbiddenTools()
    {
        return array();
    }


    /** Спира инструмент без разрешение от собственика */
    public static function authorizeTool($sessionId, $name, $args)
    {
    }


    /** Записва документите от успешно извикване на инструмент към задачата */
    public static function collectReferences($sessionId, $kind, $handles, $args)
    {
        return array();
    }
}
