<?php


/**
 * Разрешава четенето по aida_ReadAccess в инструментите на Аида.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_plg_ReadAccess extends core_Plugin
{
    // Класът с границата за секретни папки
    const SECRET_FOLDERS = 'aida_SecretFolders';


    public static function on_BeforeGetRequiredRoles($mvc, &$res, $action, $rec = null, $userId = null)
    {
        if (!aida_ReadAccess::grants($mvc, $action, $rec, $userId)) return;
        $res = 'powerUser';

        return false;
    }


    /**
     * Без ролите за всички листът е само със собствените записи, а в инструмента Аида чете всички: сериите етикети,
     * линиите и складовите документи (те - пак само от нишките на потребителя).
     * Върви преди обработчиците на модела и на acc_plg_DocumentSummary, които прочитат филтъра
     */
    public static function on_AfterPrepareListFilter($mvc, &$data)
    {
        if (!Mode::is('aiToolInvocation')) return;
        $class = $mvc->className ?? null;
        if ($class === 'label_Prints') {
            // Етикетът на документ от секретна папка остава скрит
            (static::SECRET_FOLDERS)::excludeSecretObjects($data->query);
            if (!aida_ReadAccess::grants($mvc, 'list') || haveRole($mvc->rolesForAllSources ?? 'no_one')) return;
            if (Request::get('author') === null) Request::push(array('author' => '|-1|'));
        } elseif (isset(aida_ReadAccess::READ_ONLY[$class]) && $mvc->hasPlugin('acc_plg_DocumentSummary') && ($mvc->filterFieldUsers ?? null) !== false) {
            // acc_plg_DocumentSummary пази ролите разделени с |, а haveRole() иска запетаи
            $rolesForAll = str_replace('|', ',', (string) ($mvc->filterRolesForAll ?? ''));
            if (!aida_ReadAccess::grants($mvc, 'list') || (trim($rolesForAll, ', ') !== '' && haveRole($rolesForAll))) return;
            if (Request::get('users') === null) Request::push(array('users' => self::allUsers()));
        }
    }


    /**
     * Ролите, които потребителят получава в инструментите за четене (aida_ReadAccess::ADDED_ROLES)
     */
    public static function on_AfterRead($mvc, &$rec)
    {
        if (($mvc->className ?? null) === 'core_Users') aida_ReadAccess::addRoles($rec);
    }


    /**
     * Всички потребители като избора „Всички“ на type_Users, който се предлага само на ролите за всички
     */
    protected static function allUsers()
    {
        $ids = array(-1, 0);
        $query = core_Users::getQuery();
        $query->show('id');
        while ($rec = $query->fetch()) $ids[] = (int) $rec->id;

        return keylist::fromArray(array_combine($ids, $ids));
    }
}
