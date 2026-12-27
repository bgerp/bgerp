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
    // Кофата на файловете, прикачени в чата на Аида
    const CHAT_BUCKET = 'aiDialogs';

    // Плъгинът, който прилага границата към моделите
    const PLUGIN = 'aida_plg_SecretFolders';

    /** Обхват на кеша по модел: false за обикновено четене, true за Аида, номер на извикване за файловете */
    protected static $cacheScopes = array();

    /** Прикачените данни могат да се различават при следващото извикване на инструмент. */
    protected static $fileScope = 0;

    /** Секретните папки; null - още не са прочетени */
    protected static $folders = null;

    /** Условията на всеки модел: клас => масив */
    protected static $conditions = array();

    /** Записите на секретните основания, които кодът на отворени документи зарежда в този инструмент: клас => id-та */
    protected static $origins = array();

    /** Проверените основания: id на контейнер => true */
    protected static $originIds = array();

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
            // Основанието може вече да е в кеша като липсващ запис
            if (!empty(self::$origins[$class])) $scope .= '|' . implode(',', self::$origins[$class]);
        }
        if ((self::$cacheScopes[$class] ?? false) !== $scope) $mvc->_cachedRecords = array();
        self::$cacheScopes[$class] = $scope;
    }


    /** Папките и условията се четат наново */
    protected static function reset()
    {
        self::$folders = self::$sessionData = null;
        self::$conditions = self::$origins = self::$originIds = array();
    }


    /** Attach in memory so the policy also works before the next package setup. */
    public static function attach()
    {
        // Вика се при старта на всеки инструмент
        self::reset();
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


    /** Секретно е съдържание, прикачено само в секретни папки и не дадено от потребителя в чата */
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
        if (!Mode::is('aiToolInvocation')) self::reset();
        Mode::push('aiSecretFolderCheck', true);
        try {
            $conditions = self::conditions($query->mvc);
            $origins = self::$origins[get_class($query->mvc)] ?? array();
            if ($conditions && $origins) $conditions = array('(' . implode(' AND ', $conditions) . ' OR #id IN (' . implode(',', $origins) . '))');
            // Правилата влизат още в getQuery(), а core_Query пази реда на равностойните условия. Преди изпълнение
            // отиват след условията на заявката: подзаявката им се вика само за редовете, които са ги минали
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
            if ($folders = self::secretFolders()) {
                $query->where(self::notFound('doc_Containers', array('docClass' => $classField, 'docId' => $objectField), 'IN', $folders));
            }
        } finally {
            Mode::pop('aiSecretFolderCheck');
        }
    }


    /**
     * Секретното основание на отворен документ се зарежда до края на инструмента: препратката не е тайна, а без
     * основанието си документът не може да се покаже. Съдържанието му го пази requireReadable().
     *
     * @param core_Mvc        $mvc
     * @param object|int|null $rec  Запис или id
     */
    public static function allowOrigin($mvc, $rec)
    {
        if (!$rec || !self::active() || !isset($mvc->fields['originId']) || !cls::haveInterface('doc_DocumentIntf', $mvc)) return;
        if (!is_object($rec)) $rec = is_numeric($rec) ? $mvc->fetch((int) $rec) : null;
        $originId = (int) ($rec->originId ?? 0);
        if (!$originId || isset(self::$originIds[$originId])) return;

        self::withoutBoundary(function () use ($rec, $originId) {
            $folders = self::secretFolders();
            // Скрит документ не открива основанието си
            if (in_array((int) ($rec->folderId ?? 0), $folders, true)) return;
            self::$originIds[$originId] = true;
            $origin = $folders ? doc_Containers::fetch($originId, 'id,folderId,threadId,docClass,docId', false) : null;
            if (!$origin || !in_array((int) $origin->folderId, $folders, true)) return;
            $class = core_Classes::getName((int) $origin->docClass);
            if (!$class) return;
            $ids = array('doc_Containers' => $originId, 'doc_Threads' => $origin->threadId, 'doc_Folders' => $origin->folderId, $class => $origin->docId);
            foreach ($ids as $name => $id) self::$origins[$name][(int) $id] = (int) $id;
        });
    }


    /** Съдържанието на секретен документ не се показва, дори когато записът му е зареден като основание */
    public static function requireReadable($mvc, $id)
    {
        if (!self::active() || !isset($mvc->fields['folderId'])) return;
        $rec = is_object($id) ? $id : $mvc->fetch((int) $id);
        if ($rec && in_array((int) ($rec->folderId ?? 0), self::withoutBoundary(function () { return self::secretFolders(); }), true)) throw new aida_exception_SecretFolder();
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


    /** Секретните папки: прочитат се веднъж за инструмента */
    protected static function secretFolders()
    {
        if (self::$folders === null) {
            $query = cls::get('doc_Folders')->getQuery();
            $query->where("#access = 'secret'");
            $query->show('id');
            self::$folders = array();
            while ($rec = $query->fetch()) self::$folders[] = (int) $rec->id;
        }

        return self::$folders;
    }


    /**
     * Няма ред на модела със същите стойности в (или извън) секретна папка. Подзаявката търси по индекса за всеки
     * прочетен ред; с LIMIT тя спира на първия намерен и базата не я превръща в четене на всички секретни редове.
     *
     * @param string $class    doc_Files, doc_Containers или doc_Threads
     * @param array  $keys     Поле на този модел => поле на търсения
     * @param string $in       IN или NOT IN
     * @param array  $folders
     *
     * @return string
     */
    protected static function notFound($class, $keys, $in, $folders)
    {
        $column = function ($field) { return '`sf`.`' . str::phpToMysqlName($field) . '`'; };
        $where = array();
        foreach ($keys as $field => $outer) $where[] = $column($field) . " = #{$outer}";
        $where[] = $column('folderId') . " {$in} (" . implode(',', $folders) . ')';
        // Папка 0 не е папка
        if ($in !== 'IN') $where[] = $column('folderId') . ' > 0';

        return '(SELECT 1 FROM `' . cls::get($class)->dbTableName . '` AS `sf` WHERE ' . implode(' AND ', $where) . ' LIMIT 1) IS NULL';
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
            . ' secret folders, whatever the user\'s rights: a document there, or a file whose content is attached only there.'
            . ' It is not missing and not a fault; a file the user attaches in this conversation is readable.';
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


    protected static function conditions($mvc)
    {
        $class = get_class($mvc);
        if (!isset(self::$conditions[$class])) self::$conditions[$class] = self::rules($mvc);

        return self::$conditions[$class];
    }


    /**
     * Условията на модела. Документ се крие само по папката си, а запис без папка - по документа или нишката, към
     * които сочи: в него може да има копие на съдържанието, а без документа не може и да се покаже.
     */
    protected static function rules($mvc)
    {
        if ($mvc instanceof doc_Folders) return array("(#access IS NULL OR #access != 'secret')");

        $folders = self::secretFolders();
        if (!$folders) return array();
        $rules = array();
        // Функционалните полета нямат SQL колона
        $fields = array_filter($mvc->fields ?? array(), function ($field) {
            return ($field->kind ?? null) !== 'FNC';
        });
        if (isset($fields['folderId'])) $rules[] = '(#folderId IS NULL OR #folderId NOT IN (' . implode(',', $folders) . '))';

        foreach (isset($fields['folderId']) ? array() : $fields as $field => $definition) {
            $type = $definition->type ?? null;
            $target = is_object($type) ? ($type->params['mvc'] ?? null) : null;
            // Keylist (|1|2|) не е id, а поле от самия контейнер или нишка се решава от ключа към тях
            if (!in_array($target, array('doc_Threads', 'doc_Containers'), true) || $type instanceof type_Keylist
                || in_array($definition->externalClass ?? null, array('doc_Threads', 'doc_Containers'), true)) continue;
            $rules[] = self::notFound($target, array('id' => $field), 'IN', $folders);
        }

        // Files remain restricted even through myFiles, extraction indexes or an alternate handle.
        $type = $fields['dataId']->type ?? null;
        $dataField = $mvc instanceof fileman_Data ? 'id' : (is_object($type) && ($type->params['mvc'] ?? null) === 'fileman_Data' ? 'dataId' : null);
        if ($dataField) {
            // Повечето файлове не са в секретна папка, а често прикачен файл се намира веднага извън тях
            $visible = array("#{$dataField} IS NULL", self::notFound('doc_Files', array('dataId' => $dataField), 'IN', $folders),
                'NOT (' . self::notFound('doc_Files', array('dataId' => $dataField), 'NOT IN', $folders) . ')');
            // Ред на doc_Files от несекретна папка сам показва, че съдържанието не е тайна
            if ($mvc instanceof doc_Files) array_unshift($visible, '#folderId > 0');
            if ($session = self::sessionData()) $visible[] = "#{$dataField} IN (" . implode(',', $session) . ')';
            $rules[] = '(' . implode(' OR ', $visible) . ')';
        }

        return $rules;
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
                if ($mvc instanceof doc_Folders) {
                    $folderId = $record->id ?? null;
                    if (($record->access ?? null) === 'secret') throw new aida_exception_SecretFolder();
                }
                if (self::isSecret($folderId)) throw new aida_exception_SecretFolder();
                if ($mvc instanceof fileman_Data && self::isSecretData($record->id ?? null)) throw new aida_exception_SecretFolder();
                $hasFolder = isset($mvc->fields['folderId']);
                foreach ($mvc->fields ?? array() as $field => $definition) {
                    if (empty($record->{$field})) continue;
                    $type = $definition->type ?? null;
                    $target = is_object($type) ? ($type->params['mvc'] ?? null) : null;
                    if ($target === 'fileman_Data' && self::isSecretData($record->{$field})) throw new aida_exception_SecretFolder();
                    if ($target === 'doc_Folders' && self::isSecret($record->{$field})) throw new aida_exception_SecretFolder();
                    // Документ може да сочи секретен (напр. основанието му), но не и да е в секретна нишка
                    if (in_array($target, array('doc_Threads', 'doc_Containers'), true) && (!$hasFolder || in_array($field, array('threadId', 'containerId'), true))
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
