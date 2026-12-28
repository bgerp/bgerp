<?php


/**
 * Файловете в кофата на Библиотеката се виждат с правата на записа си и не се променят направо
 *
 * @category  bgerp
 * @package   library
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class library_plg_FileAccess extends core_Plugin
{
    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if (empty($rec->bucketId) || $roles === 'no_one') return;
        static $bucketId;
        if (!isset($bucketId)) $bucketId = (int) fileman_Buckets::fetchByName(library_Files::BUCKET);
        if ((int) $rec->bucketId !== $bucketId) return;
        if (!in_array($action, array('single', 'download', 'viewfile', 'printfiles', 'regenerate', 'unblock'), true)) {
            $roles = 'no_one';

            return;
        }
        $file = library_Files::byHandle($rec->fileHnd ?? '');
        if (!$file || !library_Files::haveRightFor('single', $file, $userId)) $roles = 'no_one';
    }
}
