<?php


/**
 * Редовете на документ на Заявка без връщане в чернова. Ядрото пуска редовете и партидите само
 * на чернова, затова за времето на една операция състоянието в базата става чернова - без хуковете,
 * т.е. без лог „върнат в чернова“, известия и запис в контейнера - и след нея пак е Заявка.
 * Правото е същото, с което потребителят връща Заявката в чернова: редакция на документа.
 * Документите с ревизии на редовете (doc_plg_MasterRevision) се променят нативно.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_utility_PendingEdit
{
    /**
     * Секунди, през които се чака операцията на друг процес върху същата Заявка
     */
    const LOCK_WAIT = 30;


    /**
     * Продължителност на заключването в секунди; белегът за възстановяване не изтича
     */
    const LOCK_DURATION = 600;


    /**
     * Най-много потребители в openedBy
     */
    const MAX_OPENED_BY = 10;


    /**
     * Текстът, когато друг процес променя същата Заявка
     */
    const BUSY_TEXT = 'Another operation is changing this request (Заявка). Read the document again before retrying.';


    /**
     * Отворените в този процес Заявки: containerId => [mvc, id, callbackActive]
     */
    protected static $open = array();


    /**
     * Действия, отложени до връщането на Заявката: containerId => [key => callable]
     */
    protected static $afterClose = array();


    /**
     * Дали е регистрирано връщането на Заявките при спиране на процеса
     */
    protected static $shutdownRegistered = false;


    /**
     * Изпълнява $callback; ако документът е Заявка, която потребителят може да редактира, за
     * времето на $callback тя е чернова. Вложените извиквания ползват вече отворената Заявка.
     *
     * @param core_Master $mvc
     * @param int         $id
     * @param callable    $callback
     * @param mixed       $busy     резултатът, когато друг процес не пусне Заявката навреме
     *
     * @return mixed резултатът на $callback
     */
    public static function run($mvc, $id, $callback, $busy = null)
    {
        $rec = $mvc->fetch((int) $id, 'id,containerId,state', false);
        $containerId = (int) ($rec->containerId ?? 0);
        if (!$containerId || !empty(self::$open[$containerId][2])) {

            return $callback();
        }

        // Чернова, която не е отворена от друг процес и няма белег от прекъснат, не се заключва
        $key = self::key($containerId);
        if (($rec->state ?? null) !== 'pending' && !core_Locks::isLocked(str::convertToFixedKey($key, 32, 4)) && !core_Permanent::get($key)) {

            return $callback();
        }

        if (!core_Locks::obtain($key, self::LOCK_DURATION, self::LOCK_WAIT, self::LOCK_WAIT)) {

            return $busy;
        }
        try {
            $rec = self::heal($mvc, $mvc->fetch((int) $id, '*', false));
            if (!self::canOpen($mvc, $rec)) {

                return $callback();
            }

            // Белегът е преди черновата: прекъснат процес оставя следа за възстановяването
            core_Permanent::set($key, (int) $rec->id, 0);
            self::$open[$containerId] = array($mvc, (int) $rec->id, false);
            self::registerShutdown();
            $error = null;
            try {
                if (!self::setState($mvc, $rec->id, 'pending', 'draft')) {
                    core_Permanent::remove($key);
                    unset(self::$open[$containerId]);

                    return $busy;
                }
                self::$open[$containerId][2] = true;

                return $callback();
            } catch (core_exception_Redirect $e) {
                $error = $e;
                throw $e;
            } catch (Throwable $e) {
                $error = $e;
                throw $e;
            } finally {
                if (isset(self::$open[$containerId])) {
                    self::$open[$containerId][2] = false;
                }
                try {
                    self::close($containerId);
                } catch (Throwable $restoreError) {
                    // redirect-catch: terminal - preserve the original interruption; report failed cleanup.
                    if (!$error) {
                        throw $restoreError;
                    }
                    reportException($restoreError);
                }
            }
        } finally {
            core_Locks::release($key);
        }
    }


    /**
     * Може ли изпълняващият потребител да промени редовете на Заявката без чернова
     *
     * @param core_Master   $mvc
     * @param stdClass|null $rec
     *
     * @return bool
     */
    public static function canOpen($mvc, $rec)
    {
        if (!is_object($rec) || ($rec->state ?? null) !== 'pending') {

            return false;
        }
        if ($mvc->hasPlugin('doc_plg_MasterRevision')) {

            return false;
        }

        return (bool) $mvc->haveRightFor('edit', $rec);
    }


    /** Дали run() е отворил тази Заявка като временна чернова за промяна на редовете. */
    public static function isTemporarilyOpen($mvc, $id)
    {
        $rec = $mvc->fetch($id, 'containerId', false);

        return !empty(self::$open[$rec->containerId ?? 0][2]);
    }


    /**
     * Документът е Заявка и я е отварял някой друг: за бележката в резултата на инструментите
     *
     * @param core_Master $mvc
     * @param int         $id
     * @param array       $skipUserIds кои да не се броят в openedBy
     *
     * @return array|null ['state' => 'pending', 'openedBy' => [nick, warehouse, lastOpened, canOpen]] или null
     */
    public static function describe($mvc, $id, $skipUserIds = array())
    {
        $rec = $mvc->fetch((int) $id, 'id,state', false);
        if (($rec->state ?? null) !== 'pending') {

            return null;
        }

        return array('state' => 'pending', 'openedBy' => self::openedBy($mvc, $id, $skipUserIds));
    }


    /**
     * describe() като изречение за текстовите резултати; празно, ако документът не е Заявка
     *
     * @param core_Master $mvc
     * @param int         $id
     *
     * @return string
     */
    public static function describeText($mvc, $id, $skipUserIds = array())
    {
        $info = self::describe($mvc, $id, $skipUserIds);

        return $info ? self::getText($info + array('docHandle' => '#' . $mvc->getHandle($id))) : '';
    }


    /**
     * Описаната Заявка като изречение
     *
     * @param array $info от describe() с docHandle
     *
     * @return string
     */
    public static function getText($info)
    {
        $names = array();
        foreach ($info['openedBy'] as $user) {
            $marks = array();
            if ($user['warehouse']) $marks[] = 'warehouse';
            if (isset($user['canOpen']) && !$user['canOpen']) $marks[] = 'cannot open it';
            $names[] = $user['nick'] . ($marks ? ' (' . implode(', ', $marks) . ')' : '');
        }

        return " {$info['docHandle']} is a request (Заявка) and stays one. Opened by others: " . ($names ? implode(', ', $names) : 'nobody') . '.';
    }


    /**
     * Активните потребители без изпълняващия и $skipUserIds, отворили документа или нишката му след
     * създаването му, последните първи
     *
     * @param core_Master $mvc
     * @param int         $id
     *
     * @return array [['nick' => ..., 'warehouse' => bool, 'lastOpened' => datetime, 'canOpen' => bool]]
     */
    public static function openedBy($mvc, $id, $skipUserIds = array())
    {
        $rec = $mvc->fetch((int) $id, 'id,threadId,createdOn', false);
        if (!is_object($rec)) {

            return array();
        }
        $since = !empty($rec->createdOn) ? (int) dt::mysql2timestamp($rec->createdOn) : 0;
        $skip = array((int) core_Users::getCurrent() => true) + array_fill_keys(array_map('intval', $skipUserIds), true);
        $seen = array();
        foreach (array(array($mvc->className, $rec->id), array('doc_Threads', $rec->threadId ?? null)) as $object) {
            if (empty($object[1])) {
                continue;
            }
            foreach ((array) log_Data::getObjectRecs($object[0], $object[1], 'read', null, 500) as $log) {
                $userId = (int) ($log->userId ?? 0);
                $time = (int) ($log->time ?? 0);
                // Нишката е можело да е отваряна и преди документа
                if ($userId < 1 || isset($skip[$userId]) || $time < $since) {
                    continue;
                }
                $seen[$userId] = max($seen[$userId] ?? 0, $time);
            }
        }
        arsort($seen);

        $res = array();
        foreach ($seen as $userId => $time) {
            if (countR($res) >= self::MAX_OPENED_BY) {
                break;
            }
            if (!core_Users::isActiveUserId($userId)) {
                continue;
            }
            $res[] = array(
                'nick'       => core_Users::fetchField($userId, 'nick'),
                'warehouse'  => (bool) core_Users::haveRole('storeWorker', $userId),
                'lastOpened' => dt::timestamp2Mysql($time),
                // Складът отваря документа и през зоната, без право за единичния изглед
                'canOpen'    => (bool) $mvc->haveRightFor('single', $id, $userId),
            );
        }

        return $res;
    }


    /**
     * Връща Заявките, оставени в чернова от спрян с фатална грешка процес
     */
    public static function closeAll()
    {
        foreach (array_keys(self::$open) as $containerId) {
            $key = self::key($containerId);
            // След неуспешен finally друг процес може вече да възстановява документа.
            if (!core_Locks::obtain($key, self::LOCK_DURATION, 1, 1)) {
                continue;
            }
            try {
                self::close($containerId);
            } catch (Throwable $e) {
                // redirect-catch: terminal - shutdown cannot redirect; retain the mark and report the failure.
                reportException($e);
            } finally {
                core_Locks::release($key);
            }
        }
    }


    /**
     * Затваря Заявката: състоянието и контейнерът отново са Заявка, белегът се маха
     *
     * @param int $containerId
     */
    protected static function close($containerId)
    {
        // closeAll() при спиране на процеса може вече да я е затворил
        if (!isset(self::$open[$containerId])) {

            return;
        }
        list($mvc, $id) = self::$open[$containerId];
        if (core_Permanent::get(self::key($containerId))) {
            self::restore($mvc, $id, $containerId);
        }
        unset(self::$open[$containerId]);

        $callbacks = self::$afterClose[$containerId] ?? array();
        unset(self::$afterClose[$containerId]);
        foreach ($callbacks as $callback) {
            $callback();
        }
    }


    /**
     * Изпълнява $callback веднага или, ако документът е временно отворена Заявка, след връщането ѝ
     *
     * @param core_Master $mvc
     * @param int         $id
     * @param string      $key      повторно отлагане със същия ключ не се натрупва
     * @param callable    $callback
     */
    public static function whenClosed($mvc, $id, $key, $callback)
    {
        $rec = $mvc->fetch((int) $id, 'id,containerId', false);
        $containerId = (int) ($rec->containerId ?? 0);
        if (empty(self::$open[$containerId][2])) {
            $callback();

            return;
        }
        self::$afterClose[$containerId][$key] = $callback;
    }


    /**
     * Белег без отворена Заявка: процесът е спрял преди да я върне - връщаме я сега
     *
     * @param core_Master   $mvc
     * @param stdClass|null $rec
     *
     * @return stdClass|null актуалният запис
     */
    protected static function heal($mvc, $rec)
    {
        if (!is_object($rec) || empty($rec->containerId)) {

            return $rec;
        }
        $key = self::key($rec->containerId);
        if (!core_Permanent::get($key)) {

            return $rec;
        }
        $containerId = $rec->containerId;
        $wasDraft = ($rec->state ?? null) === 'draft';
        $rec = self::restore($mvc, $rec->id, $containerId);
        if ($wasDraft && ($rec->state ?? null) === 'pending') {
            $mvc->logWrite('Възстановена заявка след прекъсната промяна от AI', $rec->id);
        }
        unset(self::$open[$containerId]);

        return $rec;
    }


    /**
     * Връща само временната чернова. Чужда промяна на състоянието не се презаписва.
     * При неуспех белегът остава и операцията не продължава като обикновена чернова.
     */
    protected static function restore($mvc, $id, $containerId)
    {
        $rec = $mvc->fetch((int) $id, '*', false);
        if (($rec->state ?? null) === 'draft') {
            self::setState($mvc, $id, 'draft', 'pending');
            $rec = $mvc->fetch((int) $id, '*', false);
            if (($rec->state ?? null) === 'draft') {
                throw new RuntimeException('The request could not be restored after an AI operation. Read the document before retrying.');
            }
        }
        if ($rec) {
            self::syncContainer($containerId, $rec->state);
        }
        core_Permanent::remove(self::key($containerId));

        return $rec;
    }


    /**
     * Условен запис само на състоянието - без хуковете на документа.
     * save_() не поддържа атомарна проверка на предишното състояние.
     *
     * @param core_Master $mvc
     * @param int         $id
     * @param string      $fromState
     * @param string      $state
     *
     * @return bool дали в базата е новото състояние
     */
    protected static function setState($mvc, $id, $fromState, $state)
    {
        $table = $mvc->dbTableName;
        $field = str::phpToMysqlName('state');
        $idField = str::phpToMysqlName('id');
        $definition = $mvc->getField('state');
        $fromSql = $definition->type->toMysql($fromState, $mvc->db, $definition->notNull ?? null, $definition->value ?? null);
        $toSql = $definition->type->toMysql($state, $mvc->db, $definition->notNull ?? null, $definition->value ?? null);
        $id = (int) $id;
        $mvc->db->query("UPDATE `{$table}` SET `{$field}` = {$toSql} WHERE `{$idField}` = {$id} AND `{$field}` = {$fromSql}");
        $changed = $mvc->db->affectedRows() === 1;
        $mvc->dbTableUpdated();

        return $changed;
    }


    /**
     * Контейнерът и кешът на документа следват върнатото състояние
     *
     * @param int $containerId
     */
    protected static function syncContainer($containerId, $state)
    {
        $container = doc_Containers::fetch((int) $containerId, 'id,state', false);
        if (($container->state ?? null) !== $state) {
            doc_Containers::update($containerId, false);
        }
        doc_DocumentCache::addToInvalidateCId($containerId);
    }


    /**
     * Регистрира closeAll() веднъж за процеса
     */
    protected static function registerShutdown()
    {
        if (!self::$shutdownRegistered) {
            register_shutdown_function(array(__CLASS__, 'closeAll'));
            self::$shutdownRegistered = true;
        }
    }


    /**
     * Ключът на заключването и на белега за Заявката
     *
     * @param int $containerId
     *
     * @return string
     */
    protected static function key($containerId)
    {
        return 'aiPendingEdit_' . (int) $containerId;
    }
}
