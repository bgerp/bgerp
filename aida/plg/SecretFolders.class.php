<?php


/**
 * Прилага границата за секретни папки към моделите, само докато Аида изпълнява инструмент или команда.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_plg_SecretFolders extends core_Plugin
{
    // Класът с правилата
    const POLICY = 'aida_SecretFolders';


    /** Данните за проверка на правата върху прикачена стара версия. */
    public static function on_GetHistoricalFileInfo($mvc, &$file, $version)
    {
        if (!$file && $mvc instanceof fileman_Files) $file = (static::POLICY)::historicalFileInfo($version);
    }


    public static function on_BeforeGetQuery($mvc, &$res, $params = array())
    {
        (static::POLICY)::guardCache($mvc);
    }


    public static function on_AfterGetQuery($mvc, &$query)
    {
        (static::POLICY)::restrictQuery($query);
    }


    public static function on_BeforeSelect($mvc, &$res, $query)
    {
        (static::POLICY)::restrictQuery($query);
    }


    public static function on_BeforeCount($mvc, &$res, $query, &$condition = null)
    {
        (static::POLICY)::restrictQuery($query);
    }


    public static function on_BeforeDelete($mvc, &$res, $query, $condition = null)
    {
        (static::POLICY)::restrictQuery($query);
    }


    public static function on_BeforeSave($mvc, &$id, $rec, $fields = null, $mode = null)
    {
        (static::POLICY)::requireWritable($mvc, $rec);
    }


    public static function on_BeforeSaveArray($mvc, &$res, $records, $fields = null)
    {
        foreach ((array) $records as $rec) (static::POLICY)::requireWritable($mvc, $rec);
    }


    /** Документ, създаден от секретен, се показва и проверява, а кодът и правата му зареждат основанието */
    public static function on_BeforeRecToVerbal($mvc, &$row, &$rec, &$fields = array())
    {
        (static::POLICY)::allowOrigin($mvc, $rec);
    }


    public static function on_BeforeGetRequiredRoles($mvc, &$res, $action, $rec = null, $userId = null)
    {
        (static::POLICY)::allowOrigin($mvc, $rec);
    }


    public static function on_BeforeGetDocumentBody($mvc, &$res, $id)
    {
        (static::POLICY)::allowOrigin($mvc, $id);
        (static::POLICY)::requireReadable($mvc, $id);
    }

    /** Do not reuse human selector caches containing secret folder/document titles. */
    public static function on_AfterPrepareKeyOptions($mvc, &$options, $type, $where = '')
    {
        if (!(static::POLICY)::active()) return;

        $type->handler = md5(($type->handler ?? '') . '|aida-no-secret');
        if (!$options) return;

        // type_Key::getKeyField() е protected в по-стария bgerp
        $key = !empty($type->params['key']) ? $type->params['key'] : 'id';
        $query = $mvc->getQuery();
        $query->in($key, array_keys($options));
        $query->show($key);
        $allowed = array();
        while ($rec = $query->fetch()) {
            $value = $rec->{$key} ?? null;
            if ($value !== null) $allowed[$value] = true;
        }
        foreach ($options as $id => $title) {
            if ($id !== '' && $id !== 0 && !isset($allowed[$id])) unset($options[$id]);
        }
    }
}
