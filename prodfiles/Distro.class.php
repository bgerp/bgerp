<?php


/**
 * Регистърът и файловите групи (distro) на заданията на артикула: кои файлове са в групите и къде, пращане на файл
 * от регистъра към машина (хранилище) и вземане на файл от машината. Групите и хранилищата си работят както преди -
 * регистърът ползва публичните им методи и права.
 *
 * @category  bgerp
 * @package   prodfiles
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class prodfiles_Distro
{
    /**
     * Дали за документа има файлови групи: пакетът distro е инсталиран и документът е артикул (групите са на заданията му)
     *
     * @param int $classId - на документа
     *
     * @return bool
     */
    public static function isAvailable($classId)
    {
        return core_Packs::isInstalled('distro') && core_Packs::isInstalled('planning')
            && cls::load('planning_Jobs', true) && ((int) $classId == (int) cat_Products::getClassId());
    }


    /**
     * Неоттеглените задания на артикула, най-новите първи
     *
     * @param int  $productId
     * @param bool $open      - само тези, по които още се работи
     *
     * @return array - id => запис
     */
    public static function getJobs($productId, $open = false)
    {
        $query = planning_Jobs::getQuery();
        $query->where(array("#productId = '[#1#]'", $productId));
        $query->where($open ? "#state IN ('draft', 'active', 'wakeup', 'stopped')" : "#state != 'rejected'");
        $query->show('id,threadId,containerId,folderId,state');
        $query->orderBy('id', 'DESC');

        return $query->fetchAll();
    }


    /**
     * Неоттеглените файлови групи в нишките на заданията, които потребителят вижда
     *
     * @param array    $jobs   - записите на заданията
     * @param int|null $userId
     *
     * @return array - id на групата => запис с jobId
     */
    public static function getGroups($jobs, $userId = null)
    {
        $byThread = array();
        foreach ($jobs as $job) {
            $byThread[$job->threadId] = $job->id;
        }
        if (!$byThread) {

            return array();
        }
        $res = array();
        $query = distro_Group::getQuery();
        $query->in('threadId', array_keys($byThread));
        $query->where("#state != 'rejected'");
        $query->orderBy('id', 'DESC');
        while ($gRec = $query->fetch()) {
            if (distro_Group::haveRightFor('single', $gRec, $userId)) {
                $gRec->jobId = $byThread[$gRec->threadId];
                $res[$gRec->id] = $gRec;
            }
        }

        return $res;
    }


    /**
     * Файловете в групите на заданията на артикула, по файл (съдържание): с файл в системата - по хендлъра, само в
     * хранилището - по хеша. Най-скоро променените първи.
     *
     * @param int      $productId
     * @param int|null $userId
     *
     * @return array - ключ => (object) fh|null, name, md5, modifiedOn, places => [(object) fileId, groupId, jobId, repoId, modifiedOn]
     */
    public static function getGroupFiles($productId, $userId = null)
    {
        $groups = self::getGroups(self::getJobs($productId), $userId);
        if (!$groups) {

            return array();
        }
        $res = array();
        $query = distro_Files::getQuery();
        $query->in('groupId', array_keys($groups));
        $query->orderBy('modifiedOn', 'DESC');
        $query->orderBy('id', 'DESC');
        while ($fRec = $query->fetch()) {
            $fh = trim((string) ($fRec->sourceFh ?? ''));
            $key = ($fh !== '') ? "fh:{$fh}" : 'md5:' . ($fRec->md5 ?? '') . ':' . ($fRec->name ?? '');
            if (!isset($res[$key])) {
                $res[$key] = (object) array('fh' => ($fh !== '') ? $fh : null, 'name' => (string) ($fRec->name ?? ''), 'md5' => $fRec->md5 ?? null,
                    'modifiedOn' => $fRec->modifiedOn ?? $fRec->createdOn ?? null, 'places' => array());
            }
            $res[$key]->places[] = (object) array('fileId' => $fRec->id, 'groupId' => $fRec->groupId, 'jobId' => $groups[$fRec->groupId]->jobId,
                'repoId' => $fRec->repoId ?? null, 'modifiedOn' => $fRec->modifiedOn ?? $fRec->createdOn ?? null);
        }

        return $res;
    }


    /**
     * Местата на файл от групите като текст: групата (и заданието ѝ) и хранилищата
     *
     * @param array $places - от getGroupFiles()
     * @param bool  $withJob
     *
     * @return string
     */
    public static function renderPlaces($places, $withJob = true)
    {
        $byGroup = array();
        foreach ($places as $place) {
            $byGroup[$place->groupId]['jobId'] = $place->jobId;
            if (!empty($place->repoId)) {
                $byGroup[$place->groupId]['repos'][$place->repoId] = distro_Repositories::getVerbal($place->repoId, 'name');
            }
        }
        $parts = array();
        $Group = cls::get('distro_Group');
        $Jobs = cls::get('planning_Jobs');
        foreach ($byGroup as $groupId => $info) {
            $part = $Group->getLink($groupId, 0);
            if ($withJob) {
                $part = $Jobs->getLink($info['jobId'], 0) . ' ' . $part;
            }
            if (!empty($info['repos'])) {
                $part .= ' - ' . implode(', ', $info['repos']);
            }
            $parts[] = $part;
        }

        return implode('; ', $parts);
    }


    /**
     * Местата на файл от групите за отговора на инструмент: задание, група, хранилище и как е минало последното
     * действие на хранилището с файла
     *
     * @param array $places - от getGroupFiles()
     * @param bool  $ours   - файлът е от системата: без действие на хранилището изтеглянето не е започнало
     *
     * @return array - [['job' => '#Job5', 'group' => '#Dst1', 'repository' => 'Клишета', 'transfer' => waiting|done|failed|not started], ...]
     */
    public static function describePlaces($places, $ours = true)
    {
        $states = self::getTransferStates(array_map(function ($p) { return (int) $p->fileId; }, $places));
        $Group = cls::get('distro_Group');
        $Jobs = cls::get('planning_Jobs');
        $res = array();
        foreach ($places as $place) {
            $row = array('job' => '#' . $Jobs->getHandle($place->jobId), 'group' => '#' . $Group->getHandle($place->groupId));
            if (!empty($place->repoId)) {
                $row['repository'] = distro_Repositories::fetchField($place->repoId, 'name');
            }
            if (isset($states[$place->fileId])) {
                $row['transfer'] = $states[$place->fileId];
            } elseif ($ours) {
                $row['transfer'] = 'not started';
            }
            $res[] = $row;
        }

        return $res;
    }


    /**
     * Как е минало последното действие на хранилището с всеки файл (изтегляне, архивиране): чака, готово, неуспешно
     *
     * @param array $fileIds - записи от distro_Files
     *
     * @return array - id на файла => waiting|done|failed; файл без действие липсва
     */
    public static function getTransferStates($fileIds)
    {
        $fileIds = array_filter(array_unique(array_map('intval', $fileIds)));
        if (!$fileIds) {

            return array();
        }
        $res = array();
        $query = distro_Actions::getQuery();
        $query->in('fileId', $fileIds);
        $query->show('fileId,state');
        $query->orderBy('id', 'DESC');
        while ($aRec = $query->fetch()) {
            if (!isset($res[$aRec->fileId])) {
                $res[$aRec->fileId] = ($aRec->state == 'closed') ? 'done' : (($aRec->state == 'rejected') ? 'failed' : 'waiting');
            }
        }

        return $res;
    }


    /**
     * Бележката за файл, взет от група: групата и хранилището
     *
     * @param stdClass $dRec - запис от distro_Files
     *
     * @return string
     */
    public static function getPlaceNote($dRec)
    {
        return '#' . cls::get('distro_Group')->getHandle($dRec->groupId) . (!empty($dRec->repoId) ? ' - ' . distro_Repositories::getVerbal($dRec->repoId, 'name') : '');
    }


    /**
     * Активните хранилища: id => име
     *
     * @return array
     */
    public static function getRepoOptions()
    {
        $res = array();
        foreach ((array) distro_Repositories::getReposArr() as $repoId) {
            $res[$repoId] = distro_Repositories::getVerbal($repoId, 'name');
        }

        return $res;
    }


    /**
     * Групата на заданието, в която се пращат файловете: последната неоттеглена или нова. Хранилищата се добавят към
     * групата; новата се активира, за да се създадат папките ѝ в хранилищата.
     *
     * @param stdClass $job   - записът на заданието
     * @param array    $repos - id на хранилищата
     *
     * @return int|null - id на групата; null, ако потребителят няма права
     */
    public static function forceGroup($job, $repos)
    {
        $Group = cls::get('distro_Group');
        $query = distro_Group::getQuery();
        $query->where(array("#threadId = '[#1#]' AND #state != 'rejected'", $job->threadId));
        $query->orderBy('id', 'DESC');
        $gRec = $query->fetch();
        if ($gRec) {
            $missing = array_diff($repos, keylist::toArray($gRec->repos));
            if ($missing) {
                $gRec->repos = keylist::merge($gRec->repos, keylist::fromArray(array_combine($missing, $missing)));
                $Group->save($gRec, 'repos');
            }
            if ($gRec->state != 'active') {
                $gRec->state = 'active';
                $Group->invoke('BeforeActivation', array($gRec));
                $gRec->_isActivated = true;
                $Group->save($gRec);
            }

            return (int) $gRec->id;
        }
        if (!distro_Group::haveRightFor('add', (object) array('threadId' => $job->threadId, 'originId' => $job->containerId))) {

            return null;
        }
        $title = self::getGroupTitle($job);
        $gRec = (object) array('title' => $title, 'repos' => keylist::fromArray(array_combine($repos, $repos)), 'threadId' => $job->threadId,
            'folderId' => $job->folderId, 'originId' => $job->containerId, 'state' => 'active');
        $Group->invoke('BeforeActivation', array($gRec));
        $gRec->_isActivated = true;

        return $Group->save($gRec) ? (int) $gRec->id : null;
    }


    /**
     * Заглавието на нова група: като на групата, създадена от заданието - заглавието на заданието, а плъгините на
     * заданията могат да го променят (събитие AfterPrepareDistroGroupTitle)
     *
     * @param stdClass $job
     *
     * @return string
     */
    public static function getGroupTitle($job)
    {
        $Jobs = cls::get('planning_Jobs');
        $row = $Jobs->getDocumentRow($job->id);
        $title = html_entity_decode((string) ($row->recTitle ?? $row->title ?? ''), ENT_COMPAT | ENT_HTML401, 'UTF-8');
        $Jobs->invoke('AfterPrepareDistroGroupTitle', array(&$title, $job));

        return str::limitLen($title, 128);
    }


    /**
     * Праща файлове към хранилищата през групата на заданието: всеки файл влиза в групата и хранилищата го изтеглят
     *
     * @param stdClass $job
     * @param array    $fhs   - хендлъри на файловете
     * @param array    $repos - id на хранилищата
     *
     * @return array - groupId, added (брой нови записи), known (вече бяха в групата); error при липса на права
     */
    public static function send($job, $fhs, $repos)
    {
        $groupId = self::forceGroup($job, $repos);
        if (!$groupId || !distro_Files::haveRightFor('add', (object) array('groupId' => $groupId))) {

            return array('error' => 'Нямате права да добавяте файлове във файловата група на заданието');
        }

        return array('groupId' => $groupId) + self::addToGroup($groupId, $fhs, $repos);
    }


    /**
     * Добавя файлове в група за хранилищата; без хранилища файлът е в групата като качен в нея (раздел „Система“)
     *
     * @param int   $groupId
     * @param array $fhs     - хендлъри на файловете
     * @param array $repos   - id на хранилищата
     *
     * @return array - added (брой нови записи), known (вече бяха в групата)
     */
    public static function addToGroup($groupId, $fhs, $repos)
    {
        $added = $known = 0;
        foreach ($fhs as $fh) {
            $fileRec = fileman_Files::fetchByFh($fh);
            if (!$fileRec) {
                continue;
            }
            $newRepos = array();
            foreach ($repos ? $repos : array(null) as $repoId) {
                $cond = $repoId ? array("#groupId = '[#1#]' AND #repoId = '[#2#]' AND #sourceFh = '[#3#]'", $groupId, $repoId, $fh)
                    : array("#groupId = '[#1#]' AND #repoId IS NULL AND #sourceFh = '[#2#]'", $groupId, $fh);
                if (distro_Files::fetch($cond)) {
                    $known++;
                } else {
                    $newRepos[] = $repoId;
                }
            }
            if (!$newRepos) {
                continue;
            }
            $rec = (object) array('groupId' => $groupId, 'sourceFh' => $fh, 'name' => $fileRec->name, 'md5' => $fileRec->md5 ?? null);
            if ($repos) {
                $rec->repos = keylist::fromArray(array_combine($newRepos, $newRepos));
                $rec->__addToRepo = true;
            }
            distro_Files::save($rec);
            $added += countR($newRepos);
        }

        return array('added' => $added, 'known' => $known);
    }


    /**
     * Заданието на файловата група: документът, от който е създадена, или заданието в нишката ѝ
     *
     * @param stdClass $gRec - запис от distro_Group
     *
     * @return stdClass|null - неоттеглено задание
     */
    public static function getGroupJob($gRec)
    {
        if (!$gRec || !cls::load('planning_Jobs', true)) {

            return null;
        }
        if (!empty($gRec->originId)) {
            $origin = doc_Containers::getDocument($gRec->originId);
            if ($origin && $origin->isInstanceOf('planning_Jobs')) {
                $job = $origin->rec();

                return ($job->state != 'rejected') ? $job : null;
            }
        }

        return !empty($gRec->threadId) ? (planning_Jobs::fetch(array("#threadId = '[#1#]' AND #state != 'rejected'", $gRec->threadId)) ?: null) : null;
    }


    /**
     * Качва в системата файл, който е само в хранилището (архивиране в групата); съдържанието идва след малко
     *
     * @param int $fileId - запис от distro_Files
     *
     * @return bool - дали действието е пуснато
     */
    public static function archive($fileId)
    {
        $fRec = distro_Files::fetch($fileId);
        if (!$fRec || !empty($fRec->sourceFh) || !self::canAct($fRec)) {

            return false;
        }
        distro_Actions::addToRepo($fRec, 'distro_ArchiveDriver');

        return true;
    }


    /**
     * Дали потребителят може да действа с файл от групата: групата е активна и я вижда
     *
     * @param stdClass $fRec - запис от distro_Files
     *
     * @return bool
     */
    public static function canAct($fRec)
    {
        return !empty($fRec->groupId) && distro_Group::canAddDetail($fRec->groupId);
    }
}
