<?php


/**
 * От чие име се създава документ: Аида, питащият или колега, който инсталацията е разрешила.
 * Кой потребител е Аида и кои колеги са разрешени идва от контекста на командата, а не от питащия.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DocumentAuthor
{
    /**
     * Mode с автора на документ, който се записва от бутон на друг документ: ['class', 'userId']
     */
    const MODE = 'aidaDocumentAuthor';


    /**
     * По подразбиране имейлите са на питащия, останалото - на Аида. Продадените артикули се филтрират по
     * търговеца, който е създал справката, при всяко обновяване
     *
     * @return string ai или user
     */
    public static function getDefault($mvc, $driverClass = null)
    {
        if ($mvc instanceof frame2_Reports && $driverClass && cls::getClassName($driverClass) === 'sales_reports_SoldProductsRep') {
            return 'user';
        }

        return is_a($mvc, 'email_Outgoings') ? 'user' : 'ai';
    }


    /**
     * Потребителят, който става автор. Подадено id не се приема
     *
     * @param core_Mvc    $mvc
     * @param string|null $author      ai, user, ник на колега или null
     * @param mixed       $driverClass
     * @param array       $identity    aidaId: функция за id-то на Аида; authorId: функция, която по ник връща id на разрешен колега
     *
     * @return int
     */
    public static function resolve($mvc, $author, $driverClass, $identity)
    {
        if ($author !== null && !in_array($author, array('ai', 'user'), true)) {
            $id = self::getColleague($author, $identity);
            if ($id) return $id;

            throw new InvalidArgumentException('Invalid author. Use "ai", "user", the nick of a colleague allowed by the scheduled task, or omit author.');
        }
        if (($author ?? self::getDefault($mvc, $driverClass)) === 'user') {
            return core_Users::getCurrent();
        }

        $id = self::getAidaId($identity);
        $user = $id > 0 ? core_Users::fetch($id) : null;
        if (!$user || ($user->state ?? null) !== 'active') {
            throw new RuntimeException('Aida is missing or inactive. An administrator must initialize its package or restore its user before this document can be created.');
        }

        return $id;
    }


    /**
     * Разрешеният колега по ник или null
     */
    public static function getColleague($author, $identity)
    {
        if (!is_string($author) || in_array($author, array('ai', 'user'), true) || empty($identity['authorId'])) return null;

        return call_user_func($identity['authorId'], $author) ?: null;
    }


    /**
     * Дали потребителят е Аида
     */
    public static function isAida($userId, $identity)
    {
        return $userId > 0 && (int) $userId === self::getAidaId($identity);
    }


    /** Id-то на Аида или 0 */
    public static function getAidaId($identity)
    {
        return empty($identity['aidaId']) ? 0 : (int) call_user_func($identity['aidaId']);
    }
}
