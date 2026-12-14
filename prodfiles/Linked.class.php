<?php


/**
 * Файловете, свързани с документа през „Връзка“ (doc_Linked): показват се в табчето „Файлове“ и всеки може да се вземе
 * в регистъра. Връзките си остават както са.
 *
 * @category  bgerp
 * @package   prodfiles
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class prodfiles_Linked
{
    /**
     * Неоттеглените връзки на документа към файлове, които потребителят вижда; най-новите първи
     *
     * @param int $classId  - на документа
     * @param int $objectId
     *
     * @return array - хендлър => (object) fh, name, links => [(object) id, comment, createdOn]
     */
    public static function getFiles($classId, $objectId)
    {
        $containerId = self::getContainerId($classId, $objectId);
        if (!$containerId || !doc_Linked::haveRightFor('viewlist')) {

            return array();
        }
        $res = array();
        foreach (doc_Linked::getRecsForType('doc', $containerId, false, 1000) as $lRec) {
            $fileId = self::getFileId($lRec, $containerId);
            $fRec = $fileId ? fileman_Files::fetch($fileId) : null;
            if (!$fRec) {
                continue;
            }
            $fh = $fRec->fileHnd;
            if (!isset($res[$fh])) {
                $res[$fh] = (object) array('fh' => $fh, 'name' => $fRec->name, 'links' => array());
            }
            $res[$fh]->links[] = (object) array('id' => $lRec->id, 'comment' => trim((string) ($lRec->comment ?? '')), 'createdOn' => $lRec->createdOn ?? null);
        }

        return $res;
    }


    /**
     * Файлът от връзката, ако тя е между документа и файл (в която и да е посока)
     *
     * @param stdClass $lRec        - запис от doc_Linked
     * @param int      $containerId - на документа
     *
     * @return int|null - id от fileman_Files
     */
    public static function getFileId($lRec, $containerId)
    {
        if (($lRec->outType ?? '') == 'doc' && (int) ($lRec->outVal ?? 0) == (int) $containerId && ($lRec->inType ?? '') == 'file') {

            return (int) $lRec->inVal;
        }
        if (($lRec->inType ?? '') == 'doc' && (int) ($lRec->inVal ?? 0) == (int) $containerId && ($lRec->outType ?? '') == 'file') {

            return (int) $lRec->outVal;
        }

        return null;
    }


    /**
     * Контейнерът на документа; документ без контейнер няма връзки
     *
     * @param int $classId
     * @param int $objectId
     *
     * @return int|null
     */
    public static function getContainerId($classId, $objectId)
    {
        $mvc = ($classId && cls::load($classId, true)) ? cls::get($classId) : null;
        if (!$mvc || !$objectId || !isset($mvc->fields['containerId'])) {

            return null;
        }

        return (int) $mvc->fetchField((int) $objectId, 'containerId') ?: null;
    }
}
