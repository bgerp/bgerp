<?php


/**
 * Отваряне, затваряне и преместване на нишка с проверките от екрана.
 * Преместването иска: достъп до нишката и право за преместване; отворена папка, избираема за първия документ
 * (restrictQueryOnlyFolderForDocuments) и приемаща го (canMoveToFolder); потвърждение, ако потребителят няма достъп до нея.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ThreadChange
{
    /**
     * Състояния на папки, в които не може да се мести нишка (както в списъка за избор в UI)
     */
    const FORBIDDEN_FOLDER_STATES = array('rejected', 'closed');


    /** opened - чака работа от нас, closed - готова или чака външен */
    public static function setState($params)
    {
        $threadId = $params['threadId'] ?? null;
        $state = $params['state'] ?? null;
        if (!is_int($threadId) || $threadId < 1) {
            return array('error' => 'threadId must be a positive integer.');
        }
        if (!in_array($state, array('opened', 'closed'), true)) {
            return array('error' => 'state must be opened or closed.');
        }

        $rec = doc_Threads::fetch($threadId, '*', false);
        if (!$rec || !doc_Threads::haveRightFor('single', $rec)) {
            return array('error' => 'Thread not found or not accessible.', 'reason' => 'missing_document');
        }
        $previousState = $rec->state ?? null;
        if (!in_array($previousState, array('opened', 'closed'), true)) {
            return array('error' => 'Only opened or closed threads can be changed.');
        }
        $folder = doc_Folders::fetch($rec->folderId ?? null);
        if (!$folder || in_array($folder->state ?? null, array('closed', 'rejected'), true)) {
            return array('error' => 'The folder is missing, closed or rejected.');
        }
        $result = array('threadId' => $threadId, 'previousState' => $previousState, 'state' => $state);
        if ($previousState === $state) {
            return array('changed' => false) + $result;
        }
        $action = $state === 'opened' ? 'open' : 'close';
        if (!doc_Threads::haveRightFor($action, $rec)) {
            return array('error' => 'The user is not allowed to change this thread state.', 'reason' => 'no_rights');
        }

        // Mirror the UI lifecycle without invoking a redirecting web action.
        $rec->state = $state;
        if (!doc_Threads::save($rec, 'state')) {
            return array('error' => 'The thread state could not be saved.', 'reason' => 'save_failed');
        }
        doc_Threads::updateThread($threadId);
        doc_Threads::logWrite($state === 'opened' ? 'Отвори нишка' : 'Затвори нишка', $threadId);

        return array('changed' => true) + $result;
    }


    /**
     * Премества една нишка в друга папка от името на текущия потребител.
     *
     * @param array $params - threadId | docHandle, folderHandle, force
     *
     * @return array - ['moved' => bool, ...] или ['error' => string] / ['warning' => string]
     */
    public static function move($params)
    {
        $folderHandle = $params['folderHandle'] ?? null;
        if (empty($folderHandle)) {

            return array('error' => 'Missing parameter "folderHandle"');
        }
        if (!is_string($folderHandle)) {

            return array('error' => 'folderHandle must be a string such as #F123.');
        }
        $folderHandle = trim($folderHandle);

        $force = $params['force'] ?? false;
        if ($force !== null && !is_bool($force)) {

            return array('error' => 'force must be a boolean.');
        }
        $force = (bool) $force;

        $threadId = self::resolveThreadId($params, $error);
        if ($error !== null) {

            return array('error' => $error);
        }

        $cu = core_Users::getCurrent();

        $threadRec = doc_Threads::fetch($threadId);
        if (empty($threadRec)) {

            return array('error' => 'Thread not found', 'reason' => 'missing_document');
        }

        // 1. Достъп до нишката - същата проверка като requireRightFor('single') в UI
        if (!doc_Threads::haveRightFor('single', $threadRec, $cu)) {

            return array('error' => 'The user does not have access to the thread', 'reason' => 'no_access');
        }

        // 2. Право за преместване - бутонът "Преместване" (достъп + първият документ позволява местене)
        if (!doc_Threads::haveRightFor('move', $threadRec, $cu)) {

            return array('error' => 'The user is not allowed to move this thread: its first document type cannot be moved to another folder', 'reason' => 'no_rights');
        }

        // 3. Целевата папка
        $folderRec = doc_Folders::getByHandle($folderHandle);
        if (empty($folderRec)) {

            return array('error' => 'Folder not found', 'reason' => 'missing_document');
        }

        if ((int) $folderRec->id === (int) $threadRec->folderId) {

            return array('error' => 'The thread is already in this folder', 'reason' => 'same_folder');
        }

        $folderState = $folderRec->state ?? null;
        if (in_array($folderState, self::FORBIDDEN_FOLDER_STATES, true)) {

            return array('error' => "The target folder is {$folderState}; threads can be moved only into open folders", 'reason' => 'closed_folder');
        }

        // 4. Папката трябва да е сред избираемите за първия документ, както в списъка за избор в UI
        $firstDoc = doc_Threads::getFirstDocument($threadRec->id);
        if (empty($firstDoc)) {

            return array('error' => 'The thread has no first document and cannot be moved', 'reason' => 'not_allowed');
        }

        if (!self::isFolderSelectable($firstDoc, $folderRec->id)) {

            return array('error' => "The target folder is not available for this thread: the user cannot see it or it is not allowed for the thread's first document type", 'reason' => 'not_allowed');
        }

        // 5. Първият документ трябва да може да бъде добавен в папката
        if (doc_Threads::canMoveToFolder($threadRec->id, $folderRec->id) === false) {

            return array('error' => 'The thread cannot be moved to the selected folder', 'reason' => 'not_allowed');
        }

        $fromFolderRec = doc_Folders::fetch($threadRec->folderId);

        $info = array(
            'threadId'       => (int) $threadRec->id,
            'threadTitle'    => self::cleanText(doc_Threads::getThreadTitle($threadRec->id)),
            'firstDocHandle' => '#' . $firstDoc->getHandle(),
            'fromFolder'     => self::describeFolder($fromFolderRec),
            'toFolder'       => self::describeFolder($folderRec),
        );

        // 6. Без достъп до целевата папка UI предупреждава и иска потвърждение
        $haveAccess = (bool) doc_Folders::haveRightToFolder($folderRec->id, $cu);
        if (!$haveAccess && !$force) {

            return array(
                'moved'   => false,
                'needsConfirmation' => true,
                'warning' => 'The user does not have access to the target folder and will lose access to the thread after the move.',
            ) + $info;
        }

        // Времеви лимит както в UI
        $time = (int) ceil(doc_Threads::getExpectationMoveTime($threadRec->id)) + 30;
        if ($time > (int) ini_get('max_execution_time')) {
            core_App::setTimeLimit($time);
        }

        try {
            doc_Threads::move($threadRec->id, $folderRec->id);
        } catch (core_exception_Expect $e) {
            wp('AIDA_THREADS_ERR', $e);
            log_System::logErr('AIDA_THREADS_ERR:' . $e->getMessage());

            return array('moved' => false, 'error' => 'A problem occurred while moving the thread', 'reason' => 'save_failed') + $info;
        }

        doc_Folders::logWrite('Преместена нишка от', $threadRec->folderId);
        doc_Folders::logWrite('Преместена нишка в', $folderRec->id);
        doc_Threads::logWrite('Преместена нишка', $threadRec->id);
        recently_Values::add('MoveFolders', $folderRec->id);

        $movedRec = doc_Threads::fetch($threadRec->id, '*', false);

        return array(
            'moved'                  => true,
            'documentCount'          => (int) ($movedRec->allDocCnt ?? 0),
            'userHasAccessAfterMove' => (bool) doc_Threads::haveRightFor('single', $movedRec, $cu),
        ) + $info;
    }


    /**
     * Намира id на нишката от threadId или от хендлър на документ в нея.
     *
     * @param array       $params
     * @param string|null $error
     *
     * @return int|null
     */
    protected static function resolveThreadId($params, &$error)
    {
        $error = null;
        $threadId = $params['threadId'] ?? null;
        $docHandle = $params['docHandle'] ?? null;

        if ($threadId !== null && $threadId !== '') {
            if (is_bool($threadId) || !(is_int($threadId) || (is_string($threadId) && ctype_digit($threadId))) || (int) $threadId <= 0) {
                $error = 'threadId must be a positive integer.';

                return null;
            }

            return (int) $threadId;
        }

        if ($docHandle !== null && $docHandle !== '') {
            if (!is_string($docHandle)) {
                $error = 'docHandle must be a string such as #Sal1400.';

                return null;
            }

            try {
                $document = doc_Containers::getDocumentByHandle(trim($docHandle));
            } catch (core_exception_Expect $e) {
                $document = null;
            }

            if (empty($document)) {
                $error = 'No document found with this handle';

                return null;
            }

            $threadId = (int) $document->fetchField('threadId');
            if ($threadId <= 0) {
                $error = 'The document is not in a thread';

                return null;
            }

            return $threadId;
        }

        $error = 'Missing parameter "threadId" or "docHandle"';

        return null;
    }


    /**
     * Дали папката е сред избираемите за преместване на нишка с този първи документ -
     * същото ограничение, което UI прилага върху списъка с папки (key2 с moveThread=...).
     *
     * @param mixed $firstDoc - doc_DocumentIntf на първия документ
     * @param int   $folderId
     *
     * @return bool
     */
    protected static function isFolderSelectable($firstDoc, $folderId)
    {
        $query = doc_Folders::getQuery();
        $query->where('#id = ' . (int) $folderId);
        $firstDoc->getInstance()->restrictQueryOnlyFolderForDocuments($query, true);

        return $query->count() > 0;
    }


    /**
     * Хендлър и заглавие на папка за резултата
     *
     * @param stdClass|null $folderRec
     *
     * @return array
     */
    protected static function describeFolder($folderRec)
    {
        if (!is_object($folderRec)) {

            return array('handle' => null, 'title' => null);
        }

        core_Lg::push('en');
        Mode::push('text', 'plain');
        try {
            $title = doc_Folders::getVerbal($folderRec, 'title');
        } finally {
            Mode::pop('text');
            core_Lg::pop();
        }

        return array(
            'handle' => doc_Folders::getHandle($folderRec->id),
            'title'  => self::cleanText($title),
        );
    }


    /**
     * Маха HTML и нови редове от вербална стойност
     *
     * @param mixed $value
     *
     * @return string
     */
    protected static function cleanText($value)
    {
        $value = html_entity_decode(strip_tags((string) $value), ENT_QUOTES, 'UTF-8');

        return trim(str_replace(array("\r\n", "\r", "\n"), ' ', $value));
    }
}
