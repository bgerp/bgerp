<?php


/**
 * Границата на Аида: съдържанието на секретните папки не стига до нея, каквито и да са правата на потребителя.
 * Връзката към разговора и сесията (прикачените файлове, споделеният кеш, дневникът) е в наследника:
 * затова тези методи се викат със static::.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_SecretFolders
{
    // Над толкова id-та списъкът остава подзаявка: огромен текст във всяка заявка е по-скъп от нея
    const MAX_INLINE_IDS = 5000;

    // До толкова id-та се пази пълният списък (литерал е само в blockedMasters()) и толкова стойности на поле се четат в referenced()
    const MAX_INTERNAL_IDS = 100000;

    // По толкова секретни id-та се търсят в индекса на поле: под eq_range_index_dive_limit (200) базата брои по индекса, не по статистиката
    const LOOKUP_CHUNK = 100;

    // Колко секунди от първото изчисление всички инструменти ползват вече изчислените списъци
    const SHARE_SECONDS = 120;

    // Кофата на файловете, прикачени в чата на Аида
    const CHAT_BUCKET = 'aiDialogs';

    // Плъгинът, който прилага границата към моделите
    const PLUGIN = 'aida_plg_SecretFolders';

    /** Обхват на кеша по модел: false за обикновено четене, true за Аида, номер на извикване за файловете */
    protected static $cacheScopes = array();

    /** Прикачените данни могат да се различават при следващото извикване на инструмент. */
    protected static $fileScope = 0;

    /** Списъците със секретни id-та: ключ => масив или null (твърде голям, остава подзаявка) */
    protected static $idLists = array();

    /** Пълните списъци над MAX_INLINE_IDS: ключ => масив */
    protected static $fullLists = array();

    /** Условията на всеки модел: клас => масив. Зависят само от списъците, затова се смятат веднъж с тях */
    protected static $conditions = array();

    /** Споделените списъци на сесията: прочетени ли са, от кога са, има ли нови за запис */
    protected static $shared = array('loaded' => false, 'since' => null, 'changed' => false);

    /** Съдържанието на файловете от чата на сесията (виж sessionData()); null - още не е прочетено */
    protected static $sessionData = null;

    /** Изрично прикачените версии в същата сесия: fileHnd => версия => dataId */
    protected static $sessionVersions = array();


    public static function active()
    {
        return Mode::is('aiToolInvocation') && !Mode::is('aiSecretFolderCheck');
    }


    /**
     * core_Mvc::fetch() вика getQuery() преди кеша. Чистим го при смяна на режима,
     * а за файловите данни и при нов инструмент с евентуално различни прикачени версии.
     */
    public static function guardCache($mvc)
    {
        $class = get_class($mvc);
        $scope = self::active();
        if ($scope) {
            $field = $mvc->fields['dataId'] ?? null;
            $type = $field->type ?? null;
            if ($mvc instanceof fileman_Data || ($type->params['mvc'] ?? null) === 'fileman_Data') $scope = self::$fileScope;
        }
        if ((self::$cacheScopes[$class] ?? false) !== $scope) $mvc->_cachedRecords = array();
        self::$cacheScopes[$class] = $scope;
    }


    /** Attach in memory so the policy also works before the next package setup. */
    public static function attach()
    {
        // Вика се при старта на всеки инструмент: списъците идват от сесията или се изчисляват наново
        self::$idLists = self::$fullLists = self::$conditions = array();
        self::$shared = array('loaded' => false, 'since' => null, 'changed' => false);
        self::$sessionData = null;
        self::$fileScope++;
        static $attached = false;
        if ($attached) return;

        $plugins = cls::get('core_Plugins');
        $plugins->setPlugin('core_mvc', static::PLUGIN, 'family');
        foreach ((array) cls::getSingletons() as $mvc) {
            if ($mvc instanceof core_Mvc) $mvc->load(static::PLUGIN);
        }
        $attached = true;
    }


    /** Internal metadata checks must see the access flag, without returning folder content. */
    public static function isSecret($folderId)
    {
        if (!(int) $folderId) return false;

        Mode::push('aiSecretFolderCheck', true);
        try {
            return doc_Folders::fetchField((int) $folderId, 'access', false) === 'secret';
        } finally {
            Mode::pop('aiSecretFolderCheck');
        }
    }


    /** Секретно е съдържание, прикачено само в секретни папки и не дадено от потребителя в чата (виж secretData()) */
    public static function isSecretData($dataId)
    {
        $dataId = (int) $dataId;
        if (!$dataId || isset(self::sessionData()[$dataId])) return false;

        return self::isAttachedIn($dataId, "#aiFolderAccess = 'secret'")
            && !self::isAttachedIn($dataId, "#folderId > 0 AND (#aiFolderAccess IS NULL OR #aiFolderAccess != 'secret')");
    }


    /** Прикачено ли е съдържанието в документ от папка, отговаряща на условието (aiFolderAccess - достъпът ѝ) */
    protected static function isAttachedIn($dataId, $condition)
    {
        $query = cls::get('doc_Files')->getQuery();
        $query->EXT('aiFolderAccess', 'doc_Folders', 'externalName=access,externalKey=folderId');
        $query->where(array('#dataId = [#1#]', (int) $dataId));
        $query->where($condition);
        $query->limit(1);

        return (bool) $query->fetch();
    }


    /** Background prompt preparation can apply the same boundary outside a tool invocation. */
    public static function restrictQuery($query, $force = false)
    {
        if (!$force && !self::active()) return;

        // Фоновите проверки извън инструмент виждат промените веднага
        if (!Mode::is('aiToolInvocation')) {
            self::$idLists = self::$fullLists = self::$conditions = array();
            self::$sessionData = null;
        }
        Mode::push('aiSecretFolderCheck', true);
        try {
            $conditions = self::conditions($query->mvc);
            // Правилата влизат още в getQuery(), а core_Query пази реда на равностойните условия: преди изпълнение
            // отиват след условията на заявката, иначе подзаявката им се вика за всеки ред преди думите от търсенето
            if ($conditions && is_array($query->where ?? null)) {
                $query->where = array_values(array_diff($query->where, $conditions));
            }
            foreach ($conditions as $condition) $query->where($condition);
        } finally {
            Mode::pop('aiSecretFolderCheck');
        }
    }


    /**
     * Изключва записите, които сочат през клас и обект документ в секретна папка (напр. серия етикети).
     * Правилата по модел не следят такива препратки, затова го вика моделът, който ги показва
     */
    public static function excludeSecretObjects($query, $classField = 'classId', $objectField = 'objectId')
    {
        if (!self::active()) return;
        Mode::push('aiSecretFolderCheck', true);
        try {
            $folders = self::blocked('folderId', 'doc_Folders', 'id', "#access = 'secret'");
            $documents = $folders === array() ? array() : self::secretDocuments('containerId');
        } finally {
            Mode::pop('aiSecretFolderCheck');
        }
        // Над MAX_INTERNAL_IDS списък няма: по-добре нищо, отколкото тайна
        if ($documents === null) {
            $query->where('1 = 0');

            return;
        }
        foreach ($documents as $classId => $ids) {
            $query->where("(#{$classField} IS NULL OR #{$objectField} IS NULL OR #{$classField} != " . (int) $classId
                . " OR #{$objectField} NOT IN (" . self::sqlList($ids) . '))');
        }
    }


    /** Context validation also runs outside a tool, before any prompt is built. */
    public static function allowsContext($context)
    {
        Mode::push('aiToolInvocation', false);
        try {
            return self::checkContext($context);
        } finally {
            Mode::pop('aiToolInvocation');
        }
    }


    /** Четене без границата - за данни, които по правило не са в секретни папки (сделките) */
    public static function withoutBoundary($callback)
    {
        Mode::push('aiSecretFolderCheck', true);
        try {
            return $callback();
        } finally {
            Mode::pop('aiSecretFolderCheck');
        }
    }


    protected static function checkContext($context)
    {
        $context = (array) $context;
        if (self::isSecret($context['folderId'] ?? null)) return false;
        foreach (array('containerId' => 'doc_Containers', 'threadId' => 'doc_Threads') as $key => $class) {
            if (!empty($context[$key]) && self::isSecret($class::fetchField((int) $context[$key], 'folderId', false))) return false;
        }
        if (!empty($context['objectClassId']) && !empty($context['objectId'])) {
            $class = core_Classes::getName((int) $context['objectClassId']);
            if (!$class || !cls::load($class, true) || !cls::isSubclass($class, 'core_Manager')) return true;
            $mvc = cls::get($class);
            if ($mvc instanceof core_Mvc) {
                $rec = $mvc->fetch((int) $context['objectId'], '*', false);
                Mode::push('aiToolInvocation', true);
                try {
                    self::requireWritable($mvc, $rec);
                } catch (aida_exception_SecretFolder $e) {
                    return false;
                } finally {
                    Mode::pop('aiToolInvocation');
                }
            }
        }

        return true;
    }


    /** Use model metadata for subqueries; model field names are not SQL column names. */
    protected static function select($class, $field, $conditions)
    {
        $mvc = cls::get($class);
        $where = preg_replace_callback('/#([a-zA-Z][a-zA-Z0-9]*)/', function ($match) {
            return '`' . str::phpToMysqlName($match[1]) . '`';
        }, implode(' AND ', $conditions));

        return 'SELECT `' . str::phpToMysqlName($field) . '` FROM `' . $mvc->dbTableName . '` WHERE ' . $where;
    }


    protected static function exclude($field, $value)
    {
        return "(#{$field} IS NULL OR #{$field} NOT IN (" . self::sqlList($value) . '))';
    }


    /** Списък с id-та или подзаявка - съдържанието на IN (...) */
    protected static function sqlList($value)
    {
        return is_array($value) ? implode(',', $value) : $value;
    }


    /**
     * Секретните стойности на поле като готов списък с id-та, а над MAX_INLINE_IDS - като подзаявка.
     * Така заявките на Аида не четат и не заключват doc_folders, doc_threads и doc_containers (MyISAM).
     * Списъкът се изчислява веднъж за инструмента (виж attach()) с една заявка по индекса.
     */
    protected static function blocked($key, $class, $field, $where)
    {
        $ids = self::remember($key, function () use ($key, $class, $field, $where) {
            $query = cls::get($class)->getQuery();
            $query->where($where);
            $query->show($field);
            $query->limit(self::MAX_INTERNAL_IDS + 1);
            $ids = array();
            $rowsRead = 0;
            while ($rec = $query->fetch()) {
                $rowsRead++;
                $id = (int) ($rec->{$field} ?? 0);
                if ($id) $ids[$id] = $id;
            }
            sort($ids);
            $count = count($ids);
            // Лимитът е по редове: при повтарящи се стойности (dataId) пълен лимит значи непрочетени редове
            $complete = $rowsRead <= self::MAX_INTERNAL_IDS;
            if ($complete && $count <= self::MAX_INLINE_IDS) return array($ids, $count . ' ids');
            if ($complete) {
                self::$fullLists[$key] = $ids;
            } elseif (static::hasStepLog()) {
                // Точният брой показва дали прагът си струва да се вдигне
                $countQuery = cls::get($class)->getQuery();
                $countQuery->where($where);
                $count = $countQuery->count();
            }

            return array(null, $count . ' ids, over ' . self::MAX_INLINE_IDS . ' - subquery kept');
        });

        return $ids ?? self::select($class, $field, array($where));
    }


    /**
     * Секретните документи от всички видове: клас => id-та. Контейнерът на документа и основанието му са
     * и в doc_containers, затова една заявка за сесията замества по една за всеки вид главен документ.
     *
     * @param string $field  containerId - документите в секретни папки; originId - създадените от тях
     *
     * @return array|null  null - твърде много, правилото остава заявка по вида
     */
    protected static function secretDocuments($field)
    {
        return self::remember("documents:{$field}", function () use ($field) {
            $folders = self::blocked('folderId', 'doc_Folders', 'id', "#access = 'secret'");
            $where = '#folderId IN (' . self::sqlList($folders) . ')';
            if ($field === 'originId') {
                $containers = self::blocked('containerId', 'doc_Containers', 'id', $where);
                // Над MAX_INLINE_IDS - само контейнерите, които наистина са основание: IN с целия списък струва секунди.
                // Списъкът е общ с правилото на doc_Containers и като всички останали е от началото на прозореца
                if (!is_array($containers) && isset(self::$fullLists['containerId'])) {
                    $containers = self::referenced('doc_Containers', 'originId', 'containerId', $containers);
                }
                // Дълъг IN или подзаявка може да обходи всички видове документи преди първия ред.
                // Само една кратка заявка по индекса си струва. Иначе rules() и blockedMasters()
                // проверяват originId на самия вид, както при твърде много намерени документи.
                if (!is_array($containers) || count($containers) > self::LOOKUP_CHUNK) {
                    return array(null, 'many origins - queries by type kept');
                }
                if ($containers === array()) return array(array(), '0 documents in 0 types');
                $where = '#originId IN (' . self::sqlList($containers) . ')';
            }
            $query = cls::get('doc_Containers')->getQuery();
            $query->where($where);
            $query->show('docClass,docId');
            $query->limit(self::MAX_INTERNAL_IDS + 1);
            $byClass = array();
            $count = 0;
            while ($rec = $query->fetch()) {
                $count++;
                $class = (int) ($rec->docClass ?? 0);
                $id = (int) ($rec->docId ?? 0);
                if ($class && $id) $byClass[$class][$id] = $id;
            }
            if ($count > self::MAX_INTERNAL_IDS) return array(null, 'over ' . self::MAX_INTERNAL_IDS . ' documents - queries by type kept');
            foreach ($byClass as $class => $ids) {
                sort($ids);
                $byClass[$class] = $ids;
            }

            return array($byClass, $count . ' documents in ' . count($byClass) . ' types');
        });
    }


    /**
     * Съдържанието на файловете (dataId), прикачено само в секретни папки: същото съдържание и в несекретна
     * папка не е тайна, а файл от чата на сесията потребителят е дал на Аида сам. Секретните и отворените
     * стойности са общи за сесиите (виж remember()), а тези от чата се изваждат за всеки инструмент.
     *
     * @param array|string $folders  Секретните папки - списък или подзаявка
     *
     * @return array|string  Списък или подзаявка
     */
    protected static function secretData($folders)
    {
        $inFolders = '#folderId IN (' . self::sqlList($folders) . ')';
        $data = self::blocked('dataId', 'doc_Files', 'dataId', $inFolders . ' AND #dataId IS NOT NULL');
        if ($data === array()) return array();
        $open = self::openData($folders);
        $session = self::sessionData();
        $full = is_array($data) ? $data : (self::$fullLists['dataId'] ?? null);
        if (is_array($full) && is_array($open)) {
            $rest = array_values(array_diff($full, $open, $session));
            if (count($rest) <= self::MAX_INLINE_IDS) return $rest;
        }

        // Над прага остава подзаявката, без отвореното съдържание и файловете от чата
        $sql = is_array($data) ? self::select('doc_Files', 'dataId', array($inFolders, '#dataId IS NOT NULL')) : $data;
        $dataColumn = '`' . str::phpToMysqlName('dataId') . '`';
        $folderColumn = '`' . str::phpToMysqlName('folderId') . '`';
        $except = array_values($session);
        if (is_array($open) && count($open) <= self::MAX_INLINE_IDS) {
            $except = array_merge($except, $open);
        } else {
            $table = '`' . cls::get('doc_Files')->dbTableName . '`';
            $sql .= " AND NOT EXISTS (SELECT 1 FROM {$table} AS `o` WHERE `o`.{$dataColumn} = {$table}.{$dataColumn}"
                . " AND `o`.{$folderColumn} > 0 AND `o`.{$folderColumn} NOT IN (" . self::sqlList($folders) . '))';
        }
        if ($except) $sql .= " AND {$dataColumn} NOT IN (" . implode(',', array_map('intval', $except)) . ')';

        return $sql;
    }


    /**
     * Секретното съдържание, прикачено и в несекретна папка. От различните секретни стойности към индекса на
     * dataId: многократно прикачен файл не умножава редовете. Папка 0 не е папка.
     *
     * @param array|string $folders  Секретните папки - списък или подзаявка
     *
     * @return array|null  null - над MAX_INTERNAL_IDS стойности, проверката остава в подзаявката
     */
    protected static function openData($folders)
    {
        return self::remember('openData', function () use ($folders) {
            $Files = cls::get('doc_Files');
            $table = '`' . $Files->dbTableName . '`';
            $data = '`' . str::phpToMysqlName('dataId') . '`';
            $folder = '`' . str::phpToMysqlName('folderId') . '`';
            $list = self::sqlList($folders);
            // STRAIGHT_JOIN пази реда: от шепата секретни стойности към индекса, не обратно
            $sql = "SELECT DISTINCT `s`.{$data} FROM (SELECT DISTINCT {$data} FROM {$table} WHERE {$folder} IN ({$list}) AND {$data} IS NOT NULL) AS `s`"
                . " STRAIGHT_JOIN {$table} AS `o` ON `o`.{$data} = `s`.{$data} WHERE `o`.{$folder} > 0 AND `o`.{$folder} NOT IN ({$list})"
                . ' LIMIT ' . (self::MAX_INTERNAL_IDS + 1);
            $ids = array();
            foreach (self::columnValues($Files->db, $sql, 'doc_Files', 'dataId') as $value) {
                if ((int) $value) $ids[(int) $value] = (int) $value;
            }
            sort($ids);
            if (count($ids) > self::MAX_INTERNAL_IDS) return array(null, 'over ' . self::MAX_INTERNAL_IDS . ' ids - subquery check kept');

            return array($ids, count($ids) . ' ids');
        });
    }


    /**
     * Файловете, посочени от потребителя в разговора: fileHnd => номер на версия (0 - текущата) => true.
     * null - извън разговор
     *
     * @return array|null
     */
    protected static function getSessionHandles()
    {
        return aida_Commands::$sessionFiles ? call_user_func(aida_Commands::$sessionFiles) : null;
    }


    /** Дали изчислените списъци се споделят със следващите инструменти */
    protected static function canShare()
    {
        return true;
    }


    protected static function readCache()
    {
        return core_Cache::get('aida_SecretFolders', 'lists');
    }


    protected static function writeCache($data, $minutes)
    {
        core_Cache::set('aida_SecretFolders', 'lists', $data, $minutes);
    }


    /** Води ли се дневник на стъпките: само тогава се смятат числа, нужни единствено за него */
    protected static function hasStepLog()
    {
        return false;
    }


    protected static function logStep($text)
    {
    }


    /**
     * Съдържанието на файловете, които потребителят е прикачил в чата на сесията (и на главната ѝ - за подагент):
     * дал ги е на Аида сам, затова секретно копие другаде не ги скрива. Брои се само файл от кофата на чата,
     * затова написан на ръка маркер на чужд файл не го отваря. Зависи от сесията и не се споделя.
     *
     * @return array  dataId => dataId
     */
    protected static function sessionData()
    {
        if (self::$sessionData !== null) return self::$sessionData;
        self::$sessionData = array();
        self::$sessionVersions = array();
        $handles = static::getSessionHandles();
        if ($handles === null) return self::$sessionData;

        self::$sessionData = self::withoutBoundary(function () use ($handles) {
            $bucketId = $handles ? fileman_Buckets::fetchByName(self::CHAT_BUCKET) : null;
            $ids = array();
            if ($bucketId) {
                $files = cls::get('fileman_Files')->getQuery();
                $files->in('fileHnd', array_keys($handles));
                $files->where(array('#bucketId = [#1#]', (int) $bucketId));
                $files->show('fileHnd,dataId');
                $numbered = $numbers = array();
                while ($rec = $files->fetch()) {
                    $fh = $rec->fileHnd ?? '';
                    $wanted = $handles[$fh] ?? array();
                    // Само маркер без номер дава текущото съдържание направо от файла.
                    if (isset($wanted[0])) {
                        $id = (int) ($rec->dataId ?? 0);
                        if ($id) $ids[$id] = $id;
                        unset($wanted[0]);
                    }
                    if ($wanted) {
                        $numbered[$fh] = $wanted;
                        $numbers += $wanted;
                    }
                }
                if ($numbered) {
                    $versions = cls::get('fileman_Versions')->getQuery();
                    $versions->in('fileHnd', array_keys($numbered));
                    $versions->in('version', array_keys($numbers));
                    $versions->show('fileHnd,version,dataId');
                    while ($rec = $versions->fetch()) {
                        // Номерът трябва да е поискан за този файл, а не за друг от същия разговор.
                        $fh = $rec->fileHnd ?? '';
                        $number = (int) ($rec->version ?? 0);
                        if (!isset($numbered[$fh][$number])) continue;
                        $id = (int) ($rec->dataId ?? 0);
                        if (!$id) continue;
                        $ids[$id] = $id;
                        self::$sessionVersions[$fh][$number] = $id;
                    }
                }
            }
            static::logStep('session files ' . count($ids));

            return $ids;
        });

        return self::$sessionData;
    }


    /** Само за прикачената стара версия, без данни или име от скритата текуща версия. */
    public static function historicalFileInfo($version)
    {
        if (!self::active() || empty($version->to)) return false;
        self::sessionData();
        $fh = $version->fileHnd ?? '';
        $id = self::$sessionVersions[$fh][$version->version ?? 0] ?? null;
        if (!$id || $id !== (int) ($version->dataId ?? 0)) return false;

        return self::withoutBoundary(function () use ($fh, $version) {
            $bucketId = fileman_Buckets::fetchByName(self::CHAT_BUCKET);
            if (!$bucketId) return false;
            $file = fileman_Files::fetch(array("#fileHnd = '[#1#]' AND #bucketId = [#2#]", $fh, (int) $bucketId),
                'id,bucketId,state,dangerRate,createdBy,createdOn', false);
            if ($file) $file->name = $version->name ?? '';

            return $file;
        });
    }


    /**
     * Грешката на инструмент за документ или файл, скрит от границата, иначе изглежда като липсващ запис.
     * Обяснява се само на потребител с права над записа: на другите не се издава, че съществува.
     *
     * @param mixed $result  Резултатът на инструмента
     * @param array $params  Параметрите му
     *
     * @return mixed
     */
    public static function explainMissing($result, $params)
    {
        if (!self::active() || !is_array($result) || !is_string($result['error'] ?? null) || trim($result['error']) === '') return $result;

        list($docs, $files) = self::handlesIn($params);
        $hidden = array();
        foreach ($docs as $handle) {
            $find = function () use ($handle) { return doc_Containers::getDocumentByHandle($handle); };
            if (self::isHidden($find, function ($document) { return $document->haveRightFor('single'); })) $hidden[] = '#' . ltrim($handle, '#');
        }
        foreach ($files as $fh) {
            $find = function () use ($fh) { return fileman_Files::fetchByFh($fh); };
            if (self::isHidden($find, function ($rec) { return fileman_Files::haveRightFor('single', $rec); })) $hidden[] = 'file ' . $fh;
        }
        if (!$hidden) return $result;

        $result['error'] = rtrim($result['error']) . ' Hidden by the secret-folder boundary: ' . implode(', ', $hidden) . '. Aida does not read'
            . ' secret folders, whatever the user\'s rights: a document there or created from one, or a file whose content is attached'
            . ' only there. It is not missing and not a fault; a file the user attaches in this conversation is readable.';
        $result['secretFolder'] = $hidden;

        return $result;
    }


    /** Хендлърите на документи и файлове в параметрите на инструмента, най-много по 10 */
    protected static function handlesIn($params)
    {
        $docs = $files = array();
        $visit = function ($value, $key, $depth) use (&$visit, &$docs, &$files) {
            if (is_array($value)) {
                if ($depth < 3) {
                    foreach ($value as $k => $v) $visit($v, is_int($k) ? $key : $k, $depth + 1);
                }

                return;
            }
            if (!is_string($value)) return;
            $value = trim($value);
            if (preg_match('/^(fh|fhs|fileHandles?|attachments)$|Fh$/i', (string) $key) && preg_match('/^[A-Za-z0-9]{3,32}(?:-[1-9][0-9]*)?$/', $value)) {
                $files[$value] = $value;
            } elseif ((substr($value, 0, 1) === '#' || preg_match('/Handles?$/i', (string) $key)) && preg_match('/^#?[A-Za-z]+\d+!?$/', $value)) {
                $docs[$value] = $value;
            }
        };
        $visit((array) $params, '', 0);

        return array(array_slice($docs, 0, 10), array_slice($files, 0, 10));
    }


    /** Невидим за Аида, но съществуващ и видим за потребителя */
    protected static function isHidden($find, $canSee)
    {
        try {
            if ($find()) return false;

            return (bool) self::withoutBoundary(function () use ($find, $canSee) {
                $object = $find();

                return $object && $canSee($object);
            });
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Обяснението е допълнение: без него остава грешката на инструмента
            reportException($e);

            return false;
        }
    }


    /**
     * Секретните нишки или контейнери, към които полето на модела наистина сочи - вместо подзаявка, която
     * MySQL проверява за всеки прочетен ред. Обикновено са шепа (напр. сторно на секретна експедиция) и се
     * смятат веднъж за прозореца на споделяне: с едно четене на индекса на полето, а над MAX_INTERNAL_IDS
     * различни стойности - от секретните към индекса на полето (направо, ако статистиката на индекса го казва,
     * иначе с второ четене): по пълния списък на части, а без него - с подзаявка; над MAX_INLINE_IDS остава подзаявката.
     * Остава и за поле без индекс в голяма таблица: всяко четене би я обходило цялата.
     *
     * @param string $class
     * @param string $field
     * @param string $listKey   threadId или containerId
     * @param string $subquery  Подзаявката със секретните нишки/контейнери
     *
     * @return array|string
     */
    protected static function referenced($class, $field, $listKey, $subquery)
    {
        $ids = self::remember("ref:{$class}:{$field}", function () use ($class, $field, $listKey, $subquery) {
            // doc_files.thread_id: 10 млн. реда и 24 s на bags, а подзаявката в правилото се материализира веднъж за заявка
            if (!self::isCheapToRead($class, $field)) return array(null, 'field not indexed - subquery kept');
            $full = self::$fullLists[$listKey] ?? null;
            $secret = null;
            $values = array();
            // Стойностите на полето (до MAX_INTERNAL_IDS) се четат по индекса му и се пресичат тук: IN с хиляди
            // литерали струва секунди само за плана (gsign: 6 s за шепа редове), колкото и голяма да е таблицата
            if (is_array($full) && !self::hasManyValues($class, $field)) {
                $values = self::distinctValues($class, $field, self::MAX_INTERNAL_IDS + 1);
                // Нулата също заема място в лимита: пълен лимит значи, че може да има непрочетени стойности
                if (count($values) <= self::MAX_INTERNAL_IDS) $secret = array_flip($full);
            }
            // Иначе секретните се търсят в индекса на полето по списъка, който вече е тук: подзаявката чете наново
            // doc_containers, а в MyISAM - целия ред на всеки секретен контейнер (doc_likes на bags: 19 783 реда, 10 s).
            // Списъкът важи и за модел в друга база (epbags), където doc_* таблиците ги няма
            if ($secret === null) {
                $values = is_array($full)
                    ? self::listedValues($class, $field, $full, self::MAX_INLINE_IDS + 1)
                    : self::secretValues($class, $field, $subquery, self::MAX_INLINE_IDS + 1);
            }
            $ids = array();
            foreach ($values as $value) {
                $id = (int) $value;
                if ($id && ($secret === null || isset($secret[$id]))) $ids[$id] = $id;
            }
            sort($ids);
            $count = count($ids);
            if ($count > self::MAX_INLINE_IDS) return array(null, 'over ' . self::MAX_INLINE_IDS . ' - subquery kept');

            return array($ids, $count . ' ids');
        });

        return $ids ?? $subquery;
    }


    /**
     * Различните стойности на поле без NULL (нулата също се връща), най-много $limit.
     * Собствена колона се чете направо с DISTINCT - при индекс по нея само от индекса: core_Query винаги
     * добавя id, а с него MyISAM отваря всеки ред на таблицата (doclog_used: 3 млн. реда и 21 s за първите
     * 5001 стойности).
     *
     * @param string      $class
     * @param string      $field
     * @param int         $limit
     * @param string|null $in     Съдържанието на IN (...): само стойностите сред него
     *
     * @return array
     */
    protected static function distinctValues($class, $field, $limit, $in = null)
    {
        $mvc = cls::get($class);
        $db = $mvc->db ?? null;
        $values = array();
        if ((($mvc->fields[$field]->kind ?? null) === 'FLD') && is_object($db) && !empty($mvc->dbTableName)) {
            $column = '`' . str::phpToMysqlName($field) . '`';
            $where = "{$column} IS NOT NULL" . ($in === null ? '' : " AND {$column} IN ({$in})");

            return self::columnValues($db, "SELECT DISTINCT {$column} FROM `{$mvc->dbTableName}` WHERE {$where} LIMIT " . (int) $limit, $class, $field);
        }

        // Поле от друг модел или израз няма собствена колона и се чете през заявката на модела
        $query = $mvc->getQuery();
        $query->where("#{$field} IS NOT NULL");
        if ($in !== null) $query->where("#{$field} IN ({$in})");
        $query->show($field);
        $query->groupBy($field);
        $query->limit($limit);
        while ($rec = $query->fetch()) {
            $values[] = $rec->{$field} ?? null;
        }

        return $values;
    }


    /**
     * Кои от секретните id-та в списъка са стойности на полето, най-много $limit - по индекса на полето, на части
     * от LOOKUP_CHUNK литерала: такъв IN MariaDB не превръща в подзаявка и брои по самия индекс, затова остаряла
     * статистика не обръща плана към обхождане на целия индекс.
     *
     * @param string $class
     * @param string $field
     * @param array  $ids    Секретните id-та
     * @param int    $limit
     *
     * @return array
     */
    protected static function listedValues($class, $field, $ids, $limit)
    {
        $values = array();
        foreach (array_chunk($ids, self::LOOKUP_CHUNK) as $chunk) {
            $in = implode(',', array_map('intval', $chunk));
            $values = array_merge($values, self::distinctValues($class, $field, $limit - count($values), $in));
            if (count($values) >= $limit) break;
        }

        return $values;
    }


    /**
     * Секретните нишки/контейнери, към които сочи полето, най-много $limit - от тях към индекса на полето.
     * Само без пълен списък (над MAX_INTERNAL_IDS секретни): подзаявката чете наново doc_containers/doc_threads.
     * С „поле IN (подзаявка)“ базата обхожда индекса на полето от началото и проверява всеки запис
     * (doclog_used: 5,6 млн. записа и 11 s за 5001 стойности на bags).
     *
     * @param string $class
     * @param string $field
     * @param string $subquery  SELECT `колона` FROM ... - секретните id-та (виж select())
     * @param int    $limit
     *
     * @return array
     */
    protected static function secretValues($class, $field, $subquery, $limit)
    {
        $mvc = cls::get($class);
        $db = $mvc->db ?? null;
        if (($mvc->fields[$field]->kind ?? null) !== 'FLD' || !is_object($db) || empty($mvc->dbTableName)
            || !preg_match('/^SELECT `(\w+)` FROM /', $subquery, $match)) {

            return self::distinctValues($class, $field, $limit, $subquery);
        }
        $key = "`s`.`{$match[1]}`";
        $column = '`r`.`' . str::phpToMysqlName($field) . '`';

        // STRAIGHT_JOIN пази реда: иначе базата пак тръгва от голямата таблица
        return self::columnValues($db, "SELECT DISTINCT {$key} FROM ({$subquery}) AS `s` STRAIGHT_JOIN `{$mvc->dbTableName}` AS `r` ON {$column} = {$key} LIMIT " . (int) $limit, $class, $field);
    }


    /**
     * Първата колона на всички редове от директна заявка към базата
     *
     * @param core_Db $db
     * @param string  $sql
     * @param string  $class
     * @param string  $field
     *
     * @return array
     */
    protected static function columnValues($db, $sql, $class, $field)
    {
        $dbRes = $db->query($sql);
        // Без резултат списъкът би излязъл празен и правилото би отпаднало
        expect(is_object($dbRes), $class, $field);
        $values = array();
        while ($row = $db->fetchArray($dbRes)) {
            $values[] = reset($row);
        }
        $db->freeResult($dbRes);

        return $values;
    }


    /**
     * Дали стойностите на полето се четат, без да се обхожда голяма таблица: по индекс, който започва с полето,
     * или таблицата е до MAX_INTERNAL_IDS реда по оценката на базата. Поле без собствена колона - както досега.
     *
     * @param string $class
     * @param string $field
     *
     * @return bool
     */
    protected static function isCheapToRead($class, $field)
    {
        $mvc = cls::get($class);
        if (($mvc->fields[$field]->kind ?? null) !== 'FLD') return true;
        foreach ((array) ($mvc->dbIndexes ?? array()) as $index) {
            if (strtoupper((string) ($index->type ?? '')) === 'FULLTEXT') continue;
            $fields = $index->fields ?? '';
            $first = is_array($fields) ? reset($fields) : explode(',', (string) $fields)[0];
            if (trim((string) $first) === $field) return true;
        }
        $db = $mvc->db ?? null;
        if (!is_object($db) || empty($mvc->dbTableName)) return false;
        $rows = $db->getTableInfo($mvc->dbTableName, 'TABLE_ROWS');

        return $rows !== false && (int) $rows <= self::MAX_INTERNAL_IDS;
    }


    /**
     * Дали по статистиката на индекса полето има над MAX_INTERNAL_IDS различни стойности. Тогава четенето им до
     * лимита е напразно - сечението пак идва от секретните (doclog_documents на bags: 100 001 скока по индекса,
     * 8 s при пет едновременни инструмента, а записите в MyISAM таблицата чакат след тях). Оценката само избира
     * пътя: резултатът е същият и когато е неточна или липсва.
     *
     * @param string $class
     * @param string $field
     *
     * @return bool
     */
    protected static function hasManyValues($class, $field)
    {
        $mvc = cls::get($class);
        $db = $mvc->db ?? null;
        if (($mvc->fields[$field]->kind ?? null) !== 'FLD' || !is_object($db) || empty($mvc->dbTableName)) return false;
        $column = str::phpToMysqlName($field);
        // Само метаданни: не чете индекса и не чака заключване на таблицата
        $dbRes = $db->query("SHOW INDEX FROM `{$mvc->dbTableName}` WHERE Seq_in_index = 1 AND Column_name = '{$column}'", true);
        if (!is_object($dbRes)) return false;
        $many = false;
        while ($row = $db->fetchArray($dbRes)) {
            $row = array_change_key_case($row, CASE_LOWER);
            if ((int) ($row['cardinality'] ?? 0) > self::MAX_INTERNAL_IDS) $many = true;
        }
        $db->freeResult($dbRes);

        return $many;
    }


    /**
     * Документите от вида, създадени от секретен документ, като готов списък - вместо подзаявка по основанието
     *
     * @param string $class
     *
     * @return array|null  null - твърде много, остава правилото по основанието
     */
    protected static function secretOriginIds($class)
    {
        $documents = self::secretDocuments('originId');
        if ($documents === null) return null;
        $ids = $documents[self::classId($class)] ?? array();

        return count($ids) <= self::MAX_INLINE_IDS ? $ids : null;
    }


    /** getClassId() чете базата при всяко извикване; getId() - от заредения списък, който има само активните класове */
    protected static function classId($class)
    {
        return core_Classes::getId($class, true) ?: $class::getClassId();
    }


    /** Стойността се изчислява веднъж за инструмента, а в инструмент - и за сесията (виж loadShared()). */
    protected static function remember($key, $compute)
    {
        if (!array_key_exists($key, self::$idLists)) self::loadShared();
        if (!array_key_exists($key, self::$idLists)) {
            list($value, $size) = call_user_func($compute);
            self::$idLists[$key] = $value;
            if (Mode::is('aiToolInvocation')) {
                self::$shared['changed'] = true;
                self::$shared['since'] = self::$shared['since'] ?? time();
            }
            static::logStep("{$key} {$size}");
        }

        return self::$idLists[$key];
    }


    /** Списъците не зависят от потребителя и сесията: всички инструменти ги ползват до SHARE_SECONDS. */
    protected static function loadShared()
    {
        if (self::$shared['loaded'] || !Mode::is('aiToolInvocation')) return;
        self::$shared['loaded'] = true;
        if (!static::canShare()) return;

        $data = self::readShared();
        if ($data === null) return;
        self::$idLists += (array) ($data['lists'] ?? array());
        self::$fullLists += (array) ($data['full'] ?? array());
        self::$shared['since'] = (int) $data['since'];
        static::logStep(count(self::$idLists) . ' shared lists, ' . (time() - self::$shared['since']) . 's old');
    }


    /** Вика се в края на инструмента: новите списъци остават за следващите. */
    public static function storeShared()
    {
        if (empty(self::$shared['changed'])) return;
        self::$shared['changed'] = false;
        if (!static::canShare()) return;

        // Възрастта е от първото изчисление: ново дописване не удължава живота на старите списъци
        $lists = self::$idLists;
        $full = self::$fullLists;
        try {
            // Друг инструмент може да е дописал същите списъци междувременно, а по-новите му не се заменят с по-стари
            $current = self::readShared();
            if ($current !== null && (int) $current['since'] > self::$shared['since']) return;
            if ($current !== null && (int) $current['since'] === self::$shared['since']) {
                $lists += (array) ($current['lists'] ?? array());
                $full += (array) ($current['full'] ?? array());
            }
            $data = array('since' => self::$shared['since'], 'lists' => $lists, 'full' => $full);
            static::writeCache($data, (int) ceil(self::SHARE_SECONDS / 60));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Без споделяне следващият инструмент само ги изчислява наново
            reportException($e);
        }
    }


    /** Споделените списъци, докато са по-млади от SHARE_SECONDS; иначе null */
    protected static function readShared()
    {
        $data = static::readCache();

        return is_array($data) && time() - (int) ($data['since'] ?? 0) < self::SHARE_SECONDS ? $data : null;
    }


    /**
     * Главните записи, които не минават правилата си: по една заявка на правило, за да ползва индекса
     * на полето - с OR между подзаявки MySQL сканира цялата таблица (cat_Products: 21 s). Големите
     * списъци с нишки и контейнери влизат тук като литерали - еднократно, около два пъти по-бързо.
     * Контейнерът и основанието на документ идват от общото четене на doc_containers (secretDocuments()).
     */
    protected static function blockedMasters($master, $rules)
    {
        $class = get_class($master);
        $isDocument = cls::haveInterface('doc_DocumentIntf', $master);
        $ids = $values = array();
        foreach ($rules as $rule) {
            list($field, $value) = $rule;
            // Правилото вече е готов списък със самите главни записи
            if ($field === 'id' && is_array($value)) {
                foreach ($value as $id) $ids[$id] = $id;
                continue;
            }
            $documents = $isDocument && in_array($field, array('containerId', 'originId'), true) ? self::secretDocuments($field) : null;
            if ($documents !== null) {
                foreach ($documents[self::classId($class)] ?? array() as $id) $ids[$id] = $id;
                continue;
            }
            $listKey = $rule[2] ?? null;
            if ($listKey !== null && !is_array($value) && isset(self::$fullLists[$listKey])) $value = self::$fullLists[$listKey];
            $where = $field === null ? "#access = 'secret'" : "#{$field} IN (" . self::sqlList($value) . ')';
            $part = self::blocked("master:{$class}:" . ($field ?? 'access'), $class, 'id', $where);
            if (is_array($part)) {
                foreach ($part as $id) $ids[$id] = $id;
            } else {
                $values[] = $part;
            }
        }
        sort($ids);
        if ($ids) $values[] = array_values($ids);

        return $values;
    }


    protected static function conditions($mvc)
    {
        $class = get_class($mvc);
        if (!isset(self::$conditions[$class])) {
            $conditions = array();
            foreach (self::rules($mvc) as $rule) {
                list($field, $value) = $rule;
                $conditions[] = $field === null ? $value : self::exclude($field, $value);
            }
            self::$conditions[$class] = $conditions;
        }

        return self::$conditions[$class];
    }


    /** Правилата на модела: [поле, секретни стойности, ключ на списъка], а за самите папки - [null, условие]. */
    protected static function rules($mvc, $seen = array())
    {
        $class = get_class($mvc);
        if (isset($seen[$class])) return array();
        $seen[$class] = true;

        if ($mvc instanceof doc_Folders) return array(array(null, "(#access IS NULL OR #access != 'secret')"));

        $folders = self::blocked('folderId', 'doc_Folders', 'id', "#access = 'secret'");
        if ($folders === array()) return array();
        $inFolders = '#folderId IN (' . self::sqlList($folders) . ')';
        $lists = array('threadId' => array('doc_Threads', 'id', $inFolders), 'containerId' => array('doc_Containers', 'id', $inFolders));
        // Списък се изчислява само за връзка, която моделът наистина има
        $block = function ($key) use ($folders, $lists) {
            if ($key === 'folderId') return $folders;

            return $key === 'dataId' ? self::secretData($folders) : self::blocked($key, ...$lists[$key]);
        };
        $rules = array();
        // Функционалните селектори нямат SQL колона (напр. planning_Hr::centers).
        $fields = array_filter($mvc->fields ?? array(), function ($field) {
            return ($field->kind ?? null) !== 'FNC';
        });
        $relation = array('doc_Folders' => 'folderId', 'doc_Threads' => 'threadId', 'doc_Containers' => 'containerId');
        $isContainer = $mvc instanceof doc_Containers;
        $isThread = $mvc instanceof doc_Threads;
        $isDocument = isset($fields['folderId']) && !$isContainer && !$isThread && cls::haveInterface('doc_DocumentIntf', $mvc);
        // Документът и контейнерът са в папката на нишката си (doc_Threads::move() мести всеки документ и контейнера му):
        // папката покрива нишката и контейнера, без подзаявка към doc_threads/doc_containers на всеки ред
        $byFolder = $isDocument || (($isContainer || $isThread) && isset($fields['folderId']));
        // Поле, прочетено от контейнера или нишката през собствен ключ на модела: решава правилото на ключа
        $derived = function ($definition) use ($fields) {
            $from = $definition->externalClass ?? null;
            if (($definition->kind ?? null) !== 'EXT' || !in_array($from, array('doc_Containers', 'doc_Threads'), true)) return false;
            $key = $fields[$definition->externalKey ?? ''] ?? null;
            $keyType = is_object($key) ? ($key->type ?? null) : null;

            return is_object($keyType) && ($keyType->params['mvc'] ?? null) === $from;
        };
        // Препратка към нишка или контейнер: само секретните, към които полето наистина сочи
        $refs = function ($field, $key) use ($block, $class) {
            $value = $block($key);

            return is_array($value) ? $value : self::referenced($class, $field, $key, $value);
        };
        foreach ($relation as $field) {
            if (!isset($fields[$field]) || ($byFolder && $field !== 'folderId') || $derived($fields[$field])) continue;
            $rules[] = array($field, $refs($field, $field), $field);
        }

        // Files remain restricted even through myFiles, extraction indexes or an alternate handle.
        // Без ключ на списък: пълният списък на секретното съдържание не включва изключенията от secretData()
        if ($mvc instanceof fileman_Data) {
            $rules[] = array('id', $block('dataId'));
        } elseif (isset($fields['dataId'])) {
            $type = $fields['dataId']->type ?? null;
            if (is_object($type) && ($type->params['mvc'] ?? null) === 'fileman_Data') {
                $rules[] = array('dataId', $block('dataId'));
            }
        }

        // Follow document details and references with nonstandard key names as well.
        foreach ($fields as $field => $definition) {
            if (in_array($field, $relation, true)) continue;
            $type = $definition->type ?? null;
            $target = is_object($type) ? ($type->params['mvc'] ?? null) : null;
            if (!isset($relation[$target ?? '']) || $derived($definition)) continue;
            // Keylist (|1|2|) не съвпада с IN (1,2): правилото не изключва нищо, а referenced() сканира цялата таблица
            if ($type instanceof type_Keylist) continue;
            // Контейнерите на нишката (напр. първият) са в нейната папка
            if ($isThread && $byFolder && $target === 'doc_Containers') continue;
            if ($field === 'originId' && $isDocument && ($ids = self::secretOriginIds($class)) !== null) {
                $rules[] = array('id', $ids);
                continue;
            }
            $rules[] = array($field, $refs($field, $relation[$target]), $relation[$target]);
        }
        $masterKey = $mvc->masterKey ?? null;
        $master = $mvc->Master ?? null;
        if ($masterKey && $master instanceof core_Mvc) {
            $masterRules = self::rules($master, $seen);
            // A detail is visible only when its master passes the same policy.
            foreach ($masterRules ? self::blockedMasters($master, $masterRules) : array() as $value) {
                $rules[] = array($masterKey, $value);
            }
        }

        // Празен списък не изключва нищо и не става условие
        return array_values(array_filter($rules, function ($rule) {
            return $rule[1] !== array();
        }));
    }


    /** Check both the stored row and prospective location before a tool writes anything. */
    public static function requireWritable($mvc, $rec)
    {
        if (!self::active()) return;

        Mode::push('aiSecretFolderCheck', true);
        try {
            $records = array($rec);
            if (!empty($rec->id)) $records[] = $mvc->fetch($rec->id, '*', false);
            foreach ($records as $record) {
                if (!$record) continue;
                $record = (object) $record;
                $folderId = $record->folderId ?? null;
                if (!$folderId && !empty($record->threadId)) $folderId = doc_Threads::fetchField($record->threadId, 'folderId', false);
                if (!$folderId && !empty($record->containerId)) $folderId = doc_Containers::fetchField($record->containerId, 'folderId', false);
                if ($mvc instanceof doc_Folders) {
                    $folderId = $record->id ?? null;
                    if (($record->access ?? null) === 'secret') throw new aida_exception_SecretFolder();
                }
                if (self::isSecret($folderId)) throw new aida_exception_SecretFolder();
                if ($mvc instanceof fileman_Data && self::isSecretData($record->id ?? null)) throw new aida_exception_SecretFolder();
                foreach ($mvc->fields ?? array() as $field => $definition) {
                    if (empty($record->{$field})) continue;
                    $type = $definition->type ?? null;
                    $target = is_object($type) ? ($type->params['mvc'] ?? null) : null;
                    if ($target === 'fileman_Data' && self::isSecretData($record->{$field})) throw new aida_exception_SecretFolder();
                    if ($target === 'doc_Folders' && self::isSecret($record->{$field})) throw new aida_exception_SecretFolder();
                    if (in_array($target, array('doc_Threads', 'doc_Containers'), true)
                        && self::isSecret($target::fetchField($record->{$field}, 'folderId', false))) throw new aida_exception_SecretFolder();
                }
                $masterKey = $mvc->masterKey ?? null;
                $master = $mvc->Master ?? null;
                if ($masterKey && $master instanceof core_Mvc && !empty($record->{$masterKey})) {
                    $masterRec = $master->fetch($record->{$masterKey}, '*', false);
                    Mode::push('aiSecretFolderCheck', false);
                    try {
                        self::requireWritable($master, $masterRec);
                    } finally {
                        Mode::pop('aiSecretFolderCheck');
                    }
                }
            }
        } finally {
            Mode::pop('aiSecretFolderCheck');
        }
    }
}
