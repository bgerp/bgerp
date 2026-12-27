<?php


/**
 * Авторството на Аида върху документите: пази обикновените проверки, но позволява на екипа
 * да редактира черновите ѝ, и записва нея за автор на документите, създадени от инструментите
 * ѝ (те слагат _aiAuthorId, а doc_DocumentPlg::on_BeforeSave вика getCreatedBy() преди записа).
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_plg_DocumentRights extends core_Plugin
{
    /** Дали авторът е Аида */
    protected static function isAida($userId)
    {
        return aida_ServiceUser::isAida($userId);
    }


    /**
     * Метод по подразбиране връщащ създателя на документа
     *
     * @param core_Mvc $mvc
     * @param mixed    $res
     * @param stdClass $rec
     *
     * @return void
     */
    public static function on_AfterGetCreatedBy($mvc, &$res, &$rec)
    {
        // Документ, създаден от инструмент на Аида - авторът е избран още при създаването му
        // (виж aida_utility_DocumentAuthor::resolve()) и не се подменя от логиката на документа
        if (empty($rec->id) && !isset($rec->_aiAuthorId)) {
            $author = Mode::get(aida_utility_DocumentAuthor::MODE);
            if (is_array($author) && ($author['class'] ?? null) === ($mvc->className ?? null)) {
                $rec->_aiAuthorId = $author['userId'];
            }
        }
        if (empty($rec->id) && isset($rec->_aiAuthorId)) {
            $rec->createdBy = $rec->_aiAuthorId;
        }
    }


    public static function on_BeforeGetRequiredRoles($mvc, &$res, $action, &$rec = null, $userId = null)
    {
        if ($action !== 'edit' || !$rec || !$mvc->hasPlugin('doc_DocumentPlg')) {
            return;
        }
        $document = $mvc->fetchRec($rec);
        $userId = $userId ?? core_Users::getCurrent();
        if (empty($document->id) || ($document->state ?? null) !== 'draft' || !static::isAida($document->createdBy ?? null)
            || !core_Users::haveRole('powerUser', $userId)) {
            return;
        }
        // Check visibility against the real stored author before relaxing edit authorship.
        if (!$mvc->haveRightFor('single', $document->id, $userId)) {
            return;
        }

        // Only the local rights argument changes; cached records and the document stay intact.
        $rec = clone $document;
        $rec->createdBy = $userId;
    }
}
