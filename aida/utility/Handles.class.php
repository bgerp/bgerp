<?php


/**
 * Документите и папките по хендлъра им, с правата на текущия потребител.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Handles
{
    /**
     * Грешка при прекъснато търсене по хендлър - документът може да съществува
     */
    const TIMEOUT_ERROR = 'Looking up the document timed out; it may exist. Retry later and do not treat it as missing or create it again.';


    /**
     * Документът по хендлър, ако текущият потребител може да го види
     *
     * @param string $docHandle  хендлър на документ (със или без '#')
     *
     * @return object  {doc, mvc, masterId}  ИЛИ  {error, reason}
     */
    public static function getDocument($docHandle)
    {
        $docHandle = trim((string) $docHandle);
        if (!strlen($docHandle)) {
            return (object) array('error' => self::text('Missing parameter "docHandle"'), 'reason' => 'no_doc_handle');
        }

        try {
            $doc = doc_Containers::getDocumentByHandle($docHandle);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $error = self::getTimeoutError($e);
            if ($error !== null) return (object) $error;

            $doc = null;
        }

        if (empty($doc)) {
            return (object) array('error' => self::text('No document found with this handle'), 'reason' => 'missing_document');
        }

        $cu = core_Users::getCurrent();
        if (!$doc->haveRightFor('single', $cu)) {
            return (object) array('error' => self::text('The user does not have access to the document'), 'reason' => 'no_access');
        }

        $mvc = $doc->getInstance();
        if (!is_object($mvc)) {
            return (object) array('error' => self::text('Cannot determine the document class'), 'reason' => 'missing_document_mvc');
        }

        $masterId = $doc->that;
        if (empty($masterId)) {
            $masterRec = $doc->fetch();
            $masterId = $masterRec->id ?? null;
        }
        if (empty($masterId)) {
            return (object) array('error' => self::text('Cannot determine the document id'), 'reason' => 'missing_document_id');
        }

        return (object) array('doc' => $doc, 'mvc' => $mvc, 'masterId' => $masterId);
    }


    /**
     * Документът по хендлър, без проверка на правата. На PHP 7.4 предупреждението от mysqli може да пристигне като
     * ErrorException; грешка, която не значи липсващ документ, продължава нагоре
     *
     * @param string $docHandle
     *
     * @return core_ObjectReference|array|null  array('error', 'reason', 'dbErrorCode') при прекъснато търсене
     */
    public static function findDocument($docHandle)
    {
        try {
            return doc_Containers::getDocumentByHandle($docHandle) ?: null;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $error = self::getTimeoutError($e);
            if ($error !== null) return $error;
            if (!($e instanceof core_exception_Expect)) throw $e;

            return null;
        }
    }


    /**
     * Дали хендълът е на папка (#F123), а не на документ
     */
    public static function isFolder($handle)
    {
        return is_string($handle) && preg_match('/^#?F\d+$/', trim($handle));
    }


    /**
     * Корицата на папка по хендъл, ако текущият потребител може да я види
     *
     * @return object {folderRec, mvc, rec, handle} ИЛИ {error, reason}
     */
    public static function getFolderCover($folderHandle)
    {
        $folderRec = self::isFolder($folderHandle) ? doc_Folders::getByHandle(ltrim(trim($folderHandle), '#')) : null;
        if (!is_object($folderRec)) {
            return (object) array('error' => "No folder found with handle {$folderHandle}.", 'reason' => 'missing_folder');
        }
        $handle = doc_Folders::getHandle($folderRec->id);
        if (!cls::load($folderRec->coverClass ?? null, true)) {
            return (object) array('error' => "The cover of {$handle} is not available.", 'reason' => 'missing_cover');
        }
        $Cover = cls::get($folderRec->coverClass);
        $rec = $Cover->fetch($folderRec->coverId ?? null, '*', false);
        if (!is_object($rec) || !$Cover->haveRightFor('single', $rec)) {
            return (object) array('error' => "You do not have access to the cover of {$handle}.", 'reason' => 'no_rights');
        }

        return (object) array('folderRec' => $folderRec, 'mvc' => $Cover, 'rec' => $rec, 'handle' => $handle);
    }


    /**
     * От контекст връща запис
     *
     * @param string $hndl   Очаква да получи хендлър на документ, Id на нишка или хендлър на папка
     * @return string|object
     */
    public static function getContext($hndl)
    {
        $result = (object) [
            'type'     => null,
            'threadId' => null,
            'folderId' => null,
            'error'    => null
        ];

        if (empty($hndl)) {
            $result->type = 'error';
            $result->error = 'Липсва параметър "contextHandle"';
            return $result;
        }

        $cu = core_Users::getCurrent();
        $folderAbbr = doc_Folders::$folderAbbr;

        // #Fd123 (финансова сделка) също започва с #F - папка е само #F + цифри
        $isFolder = (bool) preg_match('/^#' . preg_quote($folderAbbr, '/') . '\d+$/', $hndl);

        if (strpos($hndl, '#' ) === 0 && !$isFolder) {

            $docHandle = substr($hndl, 1);

            // Опит за извличане на документ по хендлър
            try {
                $documentRec = doc_Containers::getDocumentByHandle($docHandle);
            } catch (core_exception_Expect $e) {
                $documentRec = null;
            }

            // Ако няма документ - грешка
            if (empty($documentRec)) {

                $result->type = 'error';
                $result->error = 'Няма документ с този хендлър';

                return $result;
            }
            $threadRec = doc_Threads::fetch($documentRec->fetchField('threadId'));
        }
        else if (strpos($hndl, '#F') === 0) {

            $potentialId = substr($hndl, 2);

            // Проверяваме дали се състои САМО от цифри
            if (!preg_match('/^\d+$/', $potentialId)) {
                $result->type = 'error';
                $result->error = "Невалиден формат на хендлърa за папка: {$hndl}";
                return $result;
            }

            $folderId = (int) $potentialId;
            $folderRec = doc_Folders::fetch($folderId);

            if (empty($folderRec)) {
                $result->type = 'error';
                $result->error = "Не е открита папка с този хендлър: {$hndl}";
                return $result;
            }
            // Проверка за права
            if (!doc_Folders::haveRightToObject($folderRec, $cu) && !aida_PartnerAccess::hasFolder($folderId)) {
                $result->type = 'error';
                $result->error = "Потребителят няма достъп до папката";
                return $result;
            }
        }
        else if (preg_match('/^[1-9]\d*$/', $hndl)) {
            $threadId = (int)$hndl;
            $threadRec = doc_Threads::fetch($threadId);

            // Ако няма достъп - връща се грешка
            if (!doc_Threads::haveRightFor('single', $threadRec)) {
                $result->type = 'error';
                $result->error = "Потребителят няма достъп до нишката";
                return $result;
            }
        }
        else {
            $result->type = 'error';
            $result->error = "Невалиден формат на хендлъра!";
            return $result;
        }

        if (!empty($threadRec)) {
            $result->type     = 'thread';
            $result->threadId = (int)$threadRec->id;
            $result->folderId = (int)$threadRec->folderId;
        } elseif (!empty($folderId)) {
            $result->type     = 'folder';
            $result->folderId = (int)$folderId;
        } else {
            $result->type  = 'error';
            $result->error = 'Не е открита нишка за контекста';
        }

        return $result;
    }


    /**
     * Предупреждение за прекъснато търсене по хендъл или null при друга грешка.
     */
    public static function getTimeoutError($e)
    {
        $code = self::getTimeoutCode($e);
        if ($code === null) return null;

        $error = array('error' => self::text(self::TIMEOUT_ERROR), 'reason' => 'timeout');
        if ($code) $error['dbErrorCode'] = $code;

        return $error;
    }


    /**
     * Код на прекъсването от SQL лимита, 0 при разпознаване само по текста, null при друга грешка
     */
    public static function getTimeoutCode($e)
    {
        for (; $e; $e = $e->getPrevious()) {
            $dump = ($e instanceof core_exception_Expect) ? $e->getDump() : null;
            $code = (int) (is_array($dump) ? ($dump['mysqlErrCode'] ?? 0) : $e->getCode());
            $text = $e->getMessage() . ' ' . (is_array($dump) ? (string) ($dump['mysqlErrMsg'] ?? '') : '');
            if (in_array($code, array(1969, 3024), true)) return $code;
            if (preg_match('~\([A-Z0-9]{5}/(1969|3024)\)~', $text, $matches)) return (int) $matches[1];
            if (preg_match('/max_statement_time|max_execution_time|maximum statement execution time/i', $text)) return 0;
        }

        return null;
    }


    /**
     * Съобщение за грешка: tr() маха маркерите |...|*
     */
    protected static function text($message)
    {
        return aida_utility_Text::clean(tr($message));
    }
}
