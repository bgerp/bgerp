<?php


/**
 * При изричен автор Аида действието се записва като нейно, с правата на питащия. Закача се временно.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_plg_DocumentActionAudit extends core_Plugin
{
    /** Attach only after validation, before entering the native action. No persistent plugin setup. */
    public static function attach($mvc, $context, $author = null)
    {
        if ($author !== 'ai') return;

        $context->performerId = aida_utility_DocumentAuthor::resolve($mvc, 'ai', null, $context->identity ?? array());
        $context->executionUserId = core_Users::getCurrent();
        // Earlier entries in the worker belong to the caller, not to this action.
        log_Data::flush();
        $mvc->load('aida_plg_DocumentActionAudit');
        cls::get('log_Data')->load('aida_plg_DocumentActionAudit');
    }


    /** Loaded last, this hook runs before doc_DocumentPlg's default activation stamp. */
    public static function on_AfterActivation($mvc, &$rec)
    {
        $context = self::context();
        if (!$context || $mvc !== $context->mvc) return;
        $rec = $mvc->fetchRec($rec);
        if ((int) $rec->id !== (int) $context->rec->id || !empty($rec->activatedOn)) return;

        // The native hook uses the same fields and then continues its packaging/notification work.
        $rec->activatedOn = dt::now();
        $rec->activatedBy = $context->performerId;
        $mvc->save_($rec, 'activatedOn,activatedBy');
    }


    /** Also applies when native redirects defer the log flush to application shutdown. */
    public static function on_BeforeSave($mvc, &$id, &$rec, &$fields = null, $mode = null)
    {
        if (!($mvc instanceof log_Data) || !empty($rec->id) || ($rec->type ?? null) !== 'write') return;
        $context = self::context();
        if (!$context || (int) ($rec->userId ?? 0) !== (int) $context->executionUserId
            || (int) ($rec->objectId ?? 0) !== (int) $context->rec->id
            || ($rec->classCrc ?? null) != log_Classes::getClassCrc($context->mvc->className)) return;

        $rec->userId = $context->performerId;
    }


    private static function context()
    {
        $context = Mode::get('aiDocumentStateAction');

        return Mode::is('aiDocumentStateWorker') && !empty($context->started)
            && !empty($context->performerId) ? $context : null;
    }
}
