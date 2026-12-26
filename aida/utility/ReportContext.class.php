<?php


/**
 * Папката и контекстът на нова справка.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ReportContext
{
    /** Older purchase drivers parse the translated duration as Bulgarian when calculating dates. */
    public static function withCalculationLanguage($mvc, $rec, callable $operation)
    {
        if (!($mvc instanceof frame2_Reports) || empty($rec->driverClass)
            || cls::getClassName($rec->driverClass) !== 'purchase_reports_PurchasedItems'
            || method_exists('purchase_reports_PurchasedItems', 'getPeriodBounds')) {
            return $operation();
        }

        $depth = count(Mode::$stack);
        core_Lg::push('bg');
        try {
            return $operation();
        } finally {
            // The legacy driver also pushes a language and may throw before restoring it.
            while (count(Mode::$stack) > $depth) Mode::pop();
        }
    }


    /**
     * Shared by schema preparation and saving; never silently bypass denied access.
     */
    public static function resolve($mvc, $contextHandle, &$params)
    {
        if (!($mvc instanceof frame2_Reports)) {
            return array('contextHandle' => $contextHandle);
        }
        $userId = core_Users::getCurrent();
        if ($userId <= 0 || !$mvc->haveRightFor('add')) {
            return array('error' => 'You cannot create reports.');
        }

        if (isset($params['driverClass']) && $params['driverClass'] !== '') {
            if (!is_string($params['driverClass']) && !is_int($params['driverClass'])) {
                return array('error' => 'driverClass must be a report class name or numeric class ID.');
            }
            $selected = null;
            foreach (aida_utility_ReportCatalog::available() as $report) {
                if ((string) $params['driverClass'] === (string) $report['id'] || $params['driverClass'] === $report['class']) {
                    $selected = $report['id'];
                    break;
                }
            }
            if (!$selected) {
                return array('error' => 'The report class is not available to the current user. Call ' . aida_Commands::name('reports.getTypes') . '.');
            }
            $params['driverClass'] = $selected;
        }

        if (strlen(trim((string) $contextHandle))) {
            $ctx = aida_utility_Handles::getContext($contextHandle);
            if (!is_object($ctx) || ($ctx->type ?? null) === 'error' || empty($ctx->folderId)) {
                return array('error' => 'Invalid or inaccessible report context.');
            }
            if (!empty($ctx->threadId) && !doc_Threads::haveRightFor('single', $ctx->threadId)) {
                return array('error' => 'You cannot access the context thread.');
            }
            $folder = doc_Folders::fetch($ctx->folderId);
            if (!self::accessible($folder, $userId)) {
                return array('error' => 'The context folder is inaccessible, closed or rejected.');
            }
            if ($mvc->canAddToFolder($folder->id)) {
                return self::folderContext($mvc, $folder->id);
            }
        }

        $folderError = null;
        $folderId = self::getDefaultFolder($userId, true, $folderError);
        if (!$folderId) {
            return array('error' => $folderError ?: 'The standard report folder could not be prepared.');
        }
        if (!self::accessible(doc_Folders::fetch($folderId), $userId)) {
            return array('error' => 'The standard report folder is inaccessible, closed or rejected. Supply another accessible folder.');
        }

        return self::folderContext($mvc, $folderId);
    }


    /**
     * Resolve "Отчети [nick]" using the existing cover/folder mechanism.
     * Kept here so the commands also work with an independently deployed bgERP.
     * With $force=false, only look up an existing accessible folder.
     */
    public static function getDefaultFolder($userId = null, $force = true, &$error = null)
    {
        $error = null;
        $userId = $userId ?? core_Users::getCurrent();
        if ($userId <= 0 || !($nick = core_Users::fetchField($userId, 'nick'))) {
            $error = 'Cannot determine a signed-in user and nickname for the personal report folder.';
            return null;
        }

        $name = 'Отчети ' . $nick;
        // Keep the same lock key if a newer bgERP is deployed alongside this class.
        $lock = 'frame2ReportFolder:' . md5(mb_strtolower($name, 'UTF-8'));
        if ($force) {
            $timeLimit = (int) ini_get('max_execution_time');
            try {
                $locked = core_Locks::obtain($lock, 20, 3, 3);
            } finally {
                // Older core_App can lower a caller's larger or unlimited budget to 20s.
                $currentLimit = (int) ini_get('max_execution_time');
                if ($currentLimit > 0 && ($timeLimit === 0 || $currentLimit < $timeLimit)) {
                    set_time_limit($timeLimit);
                }
            }
            if (!$locked) {
                $error = 'The personal report folder is locked by another request. Retry this call shortly.';
                return null;
            }
        }
        try {
            $rec = (object) array('name' => $name, 'inCharge' => $userId, 'access' => 'private', 'shared' => '', 'state' => 'active');
            // isUnique is a concrete method with an output reference. The magic
            // forceCoverAndFolder call cannot replace the caller's $rec argument.
            $coverMvc = cls::get('doc_UnsortedFolders');
            $uniqueFields = array('name');
            $existing = null;
            $coverMvc->isUnique($rec, $uniqueFields, $existing);
            if ($existing) {
                $rec = $existing;
                if (in_array($rec->state ?? null, array('closed', 'rejected'), true)) {
                    $error = 'The existing personal report project is closed or rejected. Supply another accessible folder.';
                    return null;
                }
                if (!doc_Folders::haveRightToObject($rec, $userId)) {
                    $error = 'You cannot access the existing personal report project. Supply another accessible folder.';
                    return null;
                }
            }
            $folderId = $rec->folderId ?? null;
            if ((!$folderId || !doc_Folders::fetch($folderId)) && $force) {
                if (empty($rec->id) && !doc_UnsortedFolders::haveRightFor('add')) {
                    $error = 'You cannot create a new personal report project. Supply an existing accessible folder.';
                    return null;
                }
                $folderId = doc_UnsortedFolders::forceCoverAndFolder($rec);
            }
            $folder = $folderId ? doc_Folders::fetch($folderId) : null;
            if (!$folder) {
                $error = 'The personal report folder does not exist after resolving its project.';
                return null;
            }
            if (in_array($folder->state ?? null, array('closed', 'rejected'), true)) {
                $error = 'The personal report folder is closed or rejected. Supply another accessible folder.';
                return null;
            }
            if (!doc_Folders::haveRightToObject($folder, $userId)) {
                $error = 'You cannot access the personal report folder. Supply another accessible folder.';
                return null;
            }

            return $folderId;
        } finally {
            if ($force) core_Locks::release($lock);
        }
    }


    private static function accessible($folder, $userId)
    {
        return $folder && !in_array($folder->state ?? null, array('closed', 'rejected'), true)
            && doc_Folders::haveRightToObject($folder, $userId);
    }


    private static function folderContext($mvc, $folderId)
    {
        if (!$mvc->canAddToFolder($folderId) || !$mvc->haveRightFor('add', (object) array('folderId' => $folderId))) {
            return array('error' => 'You cannot create reports in this folder.');
        }

        return array('contextHandle' => '#F' . $folderId);
    }
}
