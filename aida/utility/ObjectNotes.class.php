<?php


/**
 * Обектът, към който има бележки (папка, документ, нишка, файл или запис), и събирането им. Моделите с бележките идват от контекста
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ObjectNotes
{
    public static function resolve($handle, $userId = null)
    {
        if (!is_string($handle)) return null;
        $handle = trim($handle);
        $userId = $userId ?? core_Users::getCurrent();
        if (preg_match('/^#F([1-9]\d*)$/iD', $handle, $m)) {
            $rec = doc_Folders::fetch((int) $m[1]);
            if (!$rec || ($rec->access ?? '') === 'secret' || !doc_Folders::haveRightFor('single', $rec, $userId)) return null;

            return array('key' => '#F' . $rec->id, 'folder' => (int) $rec->id);
        }
        if (preg_match('/^thread:([1-9]\d*)$/D', $handle, $m)) {
            $rec = doc_Threads::fetch((int) $m[1]);
            if (!$rec || aida_SecretFolders::isSecret($rec->folderId) || !doc_Threads::haveRightFor('single', $rec, $userId)) return null;

            return array('key' => 'thread:' . $rec->id);
        }
        if (preg_match('/^(?:file:([A-Za-z0-9]+)|\[file=([A-Za-z0-9]+)\](?:[^\r\n]*\[\/file\])?)$/D', $handle, $m)) {
            $fh = $m[1] ?: $m[2];
            $rec = fileman_Files::fetchByFh($fh);
            if (!$rec || !fileman_Files::haveRightFor('single', $rec, $userId)
                || !static::allowsContext(array('objectClassId' => fileman_Files::getClassId(), 'objectId' => $rec->id))) return null;

            return array('key' => 'file:' . $rec->fileHnd);
        }
        if (preg_match('/^record:([a-z][A-Za-z0-9_]*):([1-9]\d*)$/D', $handle, $m)) {
            $target = aida_utility_RecordAccess::resolve($m[1], (int) $m[2]);
            if (isset($target->error) || !$target->mvc->haveRightFor('single', $target->rec, $userId)
                || !static::allowsContext(array('objectClassId' => $target->mvc->getClassId(), 'objectId' => $target->id))) return null;
            if (($target->mvc instanceof crm_Companies || $target->mvc instanceof crm_Persons) && !empty($target->rec->folderId)) {
                return static::resolve('#F' . $target->rec->folderId, $userId);
            }
            return array('key' => 'record:' . $target->mvc->className . ':' . $target->id);
        }
        if (preg_match('/^doc:([1-9]\d*)$/D', $handle, $m)) {
            $doc = doc_Containers::fetch((int) $m[1]) ? doc_Containers::getDocument((int) $m[1]) : null;
        } elseif (preg_match('/^#[a-z]+\d+!?$/iD', $handle)) {
            $doc = doc_Containers::getDocumentByHandle($handle);
        } else {
            return null;
        }
        if (!$doc || !$doc->haveRightFor('single', $userId) || aida_SecretFolders::isSecret($doc->fetchField('folderId'))) return null;
        $containerId = (int) $doc->fetchField('containerId');

        return array('key' => 'doc:' . $containerId, 'containerId' => $containerId);
    }


    public static function canReadKey($key, $userId)
    {
        return (bool) static::resolve($key, $userId);
    }


    /** Дали обектът не е от секретна папка */
    protected static function allowsContext($context)
    {
        return aida_SecretFolders::allowsContext($context);
    }


    /**
     * Видимите бележки към обектите
     *
     * @param array         $targets    от resolve()
     * @param array         $sources    функции (обекти, имена на умения или функция за тях, с пресметнат обем) => (ключ на обект => бележки)
     * @param array|Closure $skillKeys  заредените умения
     * @param bool          $withVolume дали да се пресметне обемът на бизнеса, когато не е записан
     *
     * @return array ключ на обект => бележки
     */
    public static function collect($targets, $sources, $skillKeys = array(), $withVolume = false)
    {
        $notes = array();
        if (!$targets) return $notes;
        foreach ($sources as $source) {
            foreach (call_user_func($source, $targets, $skillKeys, $withVolume) as $key => $found) {
                $notes[$key] = array_merge($notes[$key] ?? array(), $found);
            }
        }

        return $notes;
    }
}
