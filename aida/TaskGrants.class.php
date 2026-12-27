<?php


/**
 * Клас 'aida_TaskGrants' - допълнителните роли и колегите, от чието име работи задача по разписание
 *
 * Дал ги е собственикът в настройките на задачата и важат само докато се изпълнява нейна команда. Сървърът не ги определя.
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_TaskGrants
{
    /** Действащите права: userId, roles - keylist, authors - id => ник */
    protected static $grant;


    /**
     * Правата на изпълнението; null - без допълнителни. Важат само докато собственикът е администратор
     *
     * @param stdClass $turn запис от aida_Turns
     *
     * @return array|null
     */
    public static function forRun($turn)
    {
        $task = $turn->kind === 'task' ? (array) $turn->task : array();
        $grant = array('userId' => (int) ($task['userId'] ?? 0), 'roles' => (string) ($task['roles'] ?? ''), 'authors' => (array) ($task['authors'] ?? array()));

        return ($grant['roles'] === '' && !$grant['authors']) || !core_Users::haveRole('admin', $grant['userId']) ? null : $grant;
    }


    /** Включва правата; null ги изключва */
    public static function set($grant)
    {
        $isChanged = !empty(self::$grant['roles']) || !empty($grant['roles']);
        self::$grant = $grant;
        // haveRole() чете ролите от записа на потребителя (виж aida_plg_ServiceUser)
        if ($isChanged) cls::get('core_Users')->_cachedRecords = array();
    }


    /** Допълнителните роли на потребителя в момента: keylist или '' */
    public static function rolesFor($userId)
    {
        return self::$grant && self::$grant['userId'] === (int) $userId ? self::$grant['roles'] : '';
    }


    /**
     * Колегата с този ник, от чието име задачата може да работи
     *
     * @param string     $nick
     * @param array|null $grant по подразбиране действащите права
     *
     * @return int|null
     */
    public static function authorId($nick, $grant = null)
    {
        $grant = $grant ?? self::$grant;
        $nick = mb_strtolower(ltrim(trim((string) $nick), '@'));
        foreach ((array) ($grant['authors'] ?? array()) as $id => $authorNick) {
            if (mb_strtolower((string) $authorNick) === $nick) return (int) $id;
        }

        return null;
    }


    /**
     * Колегата, като който се изпълнява командата: id, null - без такъв, false - подаденият не е разрешен от задачата.
     * Създаването на документ от името на колега минава през authorId()
     *
     * @return int|null|false
     */
    public static function actorFor($command, $args)
    {
        if (!self::$grant) return null;
        if ($command === 'emails.send') return self::emailAuthor($args['docHandle'] ?? null);
        $author = $args['author'] ?? null;
        $isActing = $command === 'documents.changeState' || ($command === 'documents.edit' && ($args['form'] ?? null) === 'transport');
        if (!$isActing || !is_string($author) || in_array(trim($author), array('', 'ai', 'user'), true)) return null;

        return self::authorId($author) ?: false;
    }


    /** Имейлът тръгва от колегата, от чието име е черновата му */
    protected static function emailAuthor($handle)
    {
        if (empty(self::$grant['authors']) || !is_string($handle) || trim($handle) === '') return null;
        try {
            $doc = doc_Containers::getDocumentByHandle(trim($handle));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Невалиден хендъл: командата сама връща грешката
            return null;
        }
        if (!$doc || !$doc->isInstanceOf('email_Outgoings')) return null;
        $authorId = (int) $doc->fetchField('createdBy');

        return isset(self::$grant['authors'][$authorId]) ? $authorId : null;
    }
}
