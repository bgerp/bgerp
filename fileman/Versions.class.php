<?php


/**
 * Клас 'fileman_Versions' - версии на съдържанието на файловете
 *
 * Всеки запис е една версия с номер 1, 2, 3..., включително текущата (с празно „до“).
 * Файл, чието съдържание не е сменяно, няма записи.
 *
 * @category  vendors
 * @package   fileman
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fileman_Versions extends core_Manager
{
    /**
     * След колко секунди без редакция промяната става нова версия
     */
    const NEW_VERSION_AFTER = 14400;
    
    
    /**
     * Разделител в манипулатора на стара версия: "{манипулатор на файла}-{номер}"
     */
    const HND_SEPARATOR = '-';
    
    
    /**
     * Заглавие на модула
     */
    public $title = 'Версии';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'debug';
    
    
    public $canAdd = 'no_one';
    
    
    /**
     * Номерираните версии на файловете, прочетени в заявката: [fileHnd => [version => запис]]
     */
    protected static $listCache = array();
    
    
    /**
     * Полета в списъка
     */
    public $listFields = 'id,fileHnd,version,dataId,from,to,editors,sessionKey,editedOn,createdOn,createdBy';
    
    
    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        cls::get('fileman_Files');
        
        // Файлов манипулатор - уникален 8 символен низ от малки лат. букви и цифри
        // Генериран случайно, поради което е труден за налучкване
        $this->FLD('fileHnd', 'varchar(' . strlen(fileman_Setup::get('HANDLER_PTR')) . ')', array('notNull' => true, 'caption' => 'Манипулатор'));
        
        // Номер на версията; празен е само в старите записи преди миграцията
        $this->FLD('version', 'int', 'caption=Версия');
        
        // Версия на данните на файла
        $this->FLD('dataId', 'key(mvc=fileman_Data, select=id)', array('caption' => 'Данни Id'));
        
        // От кога са били валидни тези данни
        $this->FLD('from', 'datetime(format=smartTime)', array('caption' => 'Валидност->от'));
        
        // До кога са били валидни тези данни; празно за текущата версия
        $this->FLD('to', 'datetime(format=smartTime)', array('caption' => 'Валидност->до'));
        
        $this->FLD('editors', 'keylist(mvc=core_Users,select=nick)', 'caption=Автори');
        
        // Сесия на редактора, в която е правена версията
        $this->FLD('sessionKey', 'varchar(128)', 'caption=Сесия');
        
        $this->FLD('editedOn', 'datetime(format=smartTime)', 'caption=Последна редакция');
        
        // Състояние на файла
        $this->FLD('state', 'enum(draft=Чернова,active=Активен,rejected=Оттеглен)', array('caption' => 'Състояние'));
        
        $this->FLD('name', 'varchar(collate=ascii_bin)', 'caption=Име на файла, notNull');
        
        // Името на версията в старите записи (0.1, 0.2...)
        $this->FLD('versionName', 'varchar', 'caption=Стар номер');
        
        // Кой е изпратил тази версия в историята
        $this->load('plg_Created,fileman_Wrapper');
        
        $this->setDbUnique('fileHnd,version');
        $this->setDbIndex('fileHnd, dataId');
        $this->setDbIndex('dataId');
    }
    
    
    /**
     * Отварянето на редактор и записът на чернова се синхронизират по същия файл
     */
    public static function getLockKey($fh)
    {
        return 'fileman_Versions_' . $fh;
    }


    /**
     * Записва нови данни на файла: като нова версия или като промяна на текущата
     *
     * Нова версия има при друга сесия на редактора, при над 4 часа от последната редакция
     * и когато текущата версия е заключена. Първата промяна пази оригинала като версия 1.
     *
     * @param string         $fh         - манипулатор на файла
     * @param int            $dataId     - новите данни
     * @param string|null    $sessionKey - сесия на редактора; без нея важат само 4-те часа
     * @param int|array|null $userIds    - авторите; по подразбиране текущият потребител
     * @param int|null       $expectedDataId - данните, от които е започнала редакцията
     * @param string|null    $conflict - changed при ново съдържание, editing при отворен редактор
     *
     * @return int|null - id на версията или null при конфликт или зает файл
     */
    public static function saveData($fh, $dataId, $sessionKey = null, $userIds = null, $expectedDataId = null, &$conflict = null)
    {
        expect($dataId, 'Липсват данни.');
        
        $conflict = null;
        $lockKey = self::getLockKey($fh);
        if (!core_Locks::obtain($lockKey)) {
            
            return null;
        }
        
        try {
            // Без кеша: друг процес може да е сменил файла преди заключването
            $fRec = fileman_Files::fetch(array("#fileHnd = '[#1#]'", $fh), '*', false);
            expect($fRec, 'Няма такъв запис');

            // Повторна проверка под ключа, преди да се създаде версия или копие при конфликт.
            if (Mode::is('aiToolInvocation') || Mode::is('officeFileSave')) {
                fileman_FileSafety::requireAllowed($fRec);
                if ($expectedDataId && $expectedDataId != ($fRec->dataId ?? null)) {
                    fileman_FileSafety::requireAllowed((object) array('name' => $fRec->name, 'dataId' => $expectedDataId));
                }
                fileman_FileSafety::requireAllowed((object) array('name' => $fRec->name, 'dataId' => $dataId));
            }

            if ($expectedDataId !== null) {
                if ($sessionKey === null && fileman_Files::isBeingEdited($fh)) {
                    $conflict = 'editing';

                    return null;
                }
                if (($fRec->dataId ?? null) != $expectedDataId) {
                    $conflict = 'changed';

                    return null;
                }
            }
            
            $cur = self::forceCurrent($fRec);
            if (($cur->dataId ?? null) == $dataId) {
                // forceCurrent() може да е записал първата версия и при същите данни.
                unset(self::$listCache[$fh]);
                
                return $cur->id ?? null;
            }
            
            $userIds = isset($userIds) ? (is_array($userIds) ? $userIds : array($userIds)) : array(core_Users::getCurrent());
            $editors = array();
            foreach ($userIds as $userId) {
                if ($userId > 0) {
                    $editors[$userId] = $userId;
                }
            }
            
            $now = dt::now();
            $blank = fileman_Files::isBlank($fRec);
            $isNew = $blank || self::isNewVersion($cur, $sessionKey, $now) || cls::get(get_called_class())->isLocked($cur);
            if ($isNew) {
                $rec = (object) array('fileHnd' => $fh, 'version' => $cur->version + 1, 'from' => $now, 'state' => 'active', 'editors' => '');
                if ($blank) {
                    // При първата промяна бланката отстъпва мястото си на версия 2.
                    $rec->id = $cur->id;
                } else {
                    $cur->to = $now;
                    self::save($cur, 'to');
                }
            } else {
                $rec = $cur;
                $oldDataId = $cur->dataId;
            }
            
            $rec->dataId = $dataId;
            $rec->sessionKey = $sessionKey;
            $rec->editedOn = $now;
            $rec->name = $fRec->name;
            $rec->editors = keylist::merge($rec->editors, $editors);
            self::save($rec);
            
            // Файлът сочи новите данни; старите остават в затворената версия или се освобождават
            fileman_Data::increaseLinks($dataId);
            if (!$isNew) {
                cls::get('fileman_Data')->decreaseLinks($oldDataId);
            }
            
            $fRec->dataId = $dataId;
            // Оценка за предишните байтове не освобождава новите от проверка.
            $fields = 'dataId,fileLen,modifiedOn,modifiedBy';
            if ($blank) {
                $fRec->state = 'active';
                $fields .= ',state';
            }
            if (isset($fRec->dangerRate) && $fRec->dangerRate <= 0) {
                $fRec->dangerRate = null;
                $fields .= ',dangerRate';
            }
            fileman_Files::save($fRec, $fields);
            if ($blank) {
                cls::get('fileman_Data')->decreaseLinks($cur->dataId);
                fileman_Log::delete(array('#fileId = [#1#] AND #dataId = [#2#]', $fRec->id, $cur->dataId));
                fileman_Log::updateLogInfo($fRec, 'upload');
            }
            fileman_Download::deleteFileFromSbf($fRec->id);
            unset(self::$listCache[$fh]);
            
            // Етикетът на версията в документите с файла се сменя
            if ($isNew) {
                $cQuery = doc_Files::getQuery();
                $cQuery->where(array("#fileHnd = '[#1#]'", $fh));
                $cQuery->show($blank ? 'id,containerId,dataId' : 'containerId');
                while ($cRec = $cQuery->fetch()) {
                    if ($blank && $cRec->dataId == $cur->dataId) {
                        $cRec->dataId = $dataId;
                        doc_Files::save($cRec, 'dataId');
                    }
                    doc_DocumentCache::addToInvalidateCId($cRec->containerId);
                }
            }
            
            // Създателят научава за нова версия от друг потребител
            $actorId = reset($userIds);
            if ($isNew && ($fRec->createdBy ?? 0) > 0 && $fRec->createdBy != $actorId) {
                $nick = type_Nick::normalize(core_Users::getNick($actorId));
                bgerp_Notifications::add($nick . ' |промени файла|* "' . $fRec->name . '"', array('fileman_Files', 'single', $fh), $fRec->createdBy);
            }
            
            return $rec->id;
        } finally {
            core_Locks::release($lockKey);
        }
    }
    
    
    /**
     * Създава нова версия на файла
     *
     * @deprecated - ползвай saveData()
     *
     * @param string      $fileHnd     - манипулатор на файла
     * @param int         $newDataId   - новите данни
     * @param string|null $versionName - не се ползва; номерата са 1, 2, 3...
     *
     * @return int|null - id на версията
     */
    public static function createNew($fileHnd, $newDataId, $versionName = null)
    {
        return self::saveData($fileHnd, $newDataId);
    }
    
    
    /**
     * Дали промяната трябва да е нова версия вместо обновяване на текущата
     *
     * @param stdClass    $cur        - текущата версия
     * @param string|null $sessionKey - сесия на редактора
     * @param string      $now        - момент на промяната
     *
     * @return bool
     */
    public static function isNewVersion($cur, $sessionKey, $now)
    {
        if ((string) ($cur->sessionKey ?? '') !== (string) $sessionKey) {
            
            return true;
        }
        
        $editedOn = $cur->editedOn ?? null;
        
        return !$editedOn || dt::secsBetween($now, $editedOn) > self::NEW_VERSION_AFTER;
    }
    
    
    /**
     * Дали версията е заключена, т.е. промяната ѝ трябва да е нова версия
     *
     * Заключва я документ извън чернова или вътрешна бележка към самата версия.
     *
     * @param stdClass $rec
     *
     * @return bool
     */
    public function isLocked_($rec)
    {
        return doc_Files::isVersionLocked($rec->fileHnd, $rec->from) || fileman_VersionNotes::notedIds(array($rec));
    }
    
    
    /**
     * Версията на файла към даден момент: последната, започнала преди него
     *
     * В секундата на смяната се вижда предишната версия; така заключването е сигурно.
     *
     * @param string $fh   - манипулатор на файла
     * @param string $time - момент
     *
     * @return stdClass|null - версията или null, ако файлът няма версии (важат текущите му данни)
     */
    public static function fetchByTime($fh, $time)
    {
        $query = self::getQuery();
        $query->where(array("#fileHnd = '[#1#]' AND #version > 0 AND #from < '[#2#]'", $fh, $time));
        $query->orderBy('version', 'DESC');
        $query->limit(1);
        $rec = $query->fetch();
        
        // Момент до създаването на файла вижда първата запазена версия
        if (!$rec) {
            $query = self::getQuery();
            $query->where(array("#fileHnd = '[#1#]' AND #version > 0", $fh));
            $query->orderBy('version', 'ASC');
            $query->limit(1);
            $rec = $query->fetch();
        }
        
        return $rec ? $rec : null;
    }
    
    
    /**
     * Манипулаторът, с който файлът се вижда към даден момент
     *
     * Ако тогава файлът е бил с други данни - манипулатор на старата версия, иначе - самият манипулатор.
     *
     * @param string      $fh   - манипулатор на файла
     * @param string|null $time - момент; без него - текущата версия
     *
     * @return string
     */
    public static function getHnd($fh, $time)
    {
        if (empty($time) || self::parseHnd($fh)) {
            
            return $fh;
        }
        
        // Данните не са сменяни след момента - без заявка към версиите
        $fRec = fileman_Files::fetchByFh($fh);
        if (!$fRec || (!empty($fRec->modifiedOn) && $fRec->modifiedOn < $time)) {
            
            return $fh;
        }
        
        $vRec = self::fetchByTime($fh, $time);
        if (!$vRec || empty($vRec->to)) {
            
            return $fh;
        }
        
        return $fh . self::HND_SEPARATOR . $vRec->version;
    }
    
    
    /**
     * Разделя манипулатор на стара версия
     *
     * @param string $hnd
     *
     * @return array|null - [манипулатор на файла, номер на версията] или null за обикновен манипулатор
     */
    public static function parseHnd($hnd)
    {
        $parts = explode(self::HND_SEPARATOR, (string) $hnd);
        if (countR($parts) != 2 || $parts[0] === '' || !ctype_digit($parts[1]) || !($parts[1] > 0)) {
            
            return null;
        }
        
        return array($parts[0], (int) $parts[1]);
    }
    
    
    /**
     * Записът на файла с данните на негова стара версия
     *
     * Записът е само за четене: fileman_Files::on_BeforeSave() не позволява да замени файла.
     *
     * @param string $fh      - манипулатор на файла
     * @param int    $version - номер на версията
     *
     * @return stdClass|false - false, ако няма такава версия
     */
    public static function getFileRec($fh, $version)
    {
        $fRec = fileman_Files::fetchByFh($fh);
        if (!$fRec && !Mode::is('aiToolInvocation')) {

            return false;
        }

        $vRec = self::fetch(array("#fileHnd = '[#1#]' AND #version = '[#2#]'", $fh, $version));
        // Прикачената стара версия може да е достъпна при скрито текущо съдържание.
        if (!$fRec && !empty($vRec->to)) {
            cls::get('fileman_Files')->invoke('GetHistoricalFileInfo', array(&$fRec, $vRec));
        }
        if (!$fRec || !$vRec) {
            
            return false;
        }
        
        // Текущата версия е самият файл
        if (empty($vRec->to)) {
            
            return $fRec;
        }
        
        if (empty($vRec->dataId)) {

            return false;
        }
        $rec = clone $fRec;
        $rec->fileHnd = $fh . self::HND_SEPARATOR . $version;
        $rec->dataId = $vRec->dataId;
        $rec->fileLen = fileman_Data::fetchField($vRec->dataId, 'fileLen');
        $rec->modifiedOn = $vRec->editedOn ?? $vRec->from ?? null;
        $rec->_version = $version;
        $rec->_fileHnd = $fh;
        
        return $rec;
    }
    
    
    /**
     * Номерираните версии на файла, по възходящ номер
     *
     * @param string $fh
     *
     * @return array - [version => запис]
     */
    public static function getList($fh)
    {
        if (!isset(self::$listCache[$fh])) {
            $query = self::getQuery();
            $query->where(array("#fileHnd = '[#1#]' AND #version > 0", $fh));
            $query->orderBy('version', 'ASC');
            
            self::$listCache[$fh] = array();
            while ($rec = $query->fetch()) {
                self::$listCache[$fh][$rec->version] = $rec;
            }
        }
        
        return self::$listCache[$fh];
    }
    
    
    /**
     * Версията от списъка, която се вижда към момента; като fetchByTime(), но без заявка
     *
     * @param array       $versions - от getList()
     * @param string|null $time     - без момент - последната
     *
     * @return stdClass|null
     */
    public static function getSeen($versions, $time)
    {
        if (empty($time)) {
            
            return end($versions) ?: null;
        }
        
        $seen = null;
        foreach ($versions as $rec) {
            if ($rec->from < $time || !$seen) {
                $seen = $rec;
            }
        }
        
        return $seen;
    }
    
    
    /**
     * Директен достъп по манипулатор. За партньор е нужен достъпен документ с точно тази версия.
     * Публичните връзки се проверяват отделно по документа или ключа, без да дават такова право.
     */
    public static function canReadVersion($file, $userId = null)
    {
        $fh = $file->_fileHnd ?? $file->fileHnd ?? '';
        if (!$fh) {

            return false;
        }
        $userId = (int) ($userId ?? core_Users::getCurrent());
        if ($userId == core_Users::SYSTEM_USER || ($userId > 0 && core_Users::isPowerUser($userId))) {

            return true;
        }

        // Без вход манипулаторът дава текущите данни, както при файл без версии (публични страници,
        // връзки F/D). Старите версии се дават само през документ или ключ.
        $versions = self::getList($fh);
        if (!$versions || $userId <= 0) {

            return empty($file->_version);
        }
        if (($file->state ?? '') == 'rejected' || !haveRole('partner', $userId)) {

            return false;
        }

        $version = $file->_version ?? end($versions)->version ?? null;
        $dataId = $versions[$version]->dataId ?? null;
        if (!$dataId || $dataId != ($file->dataId ?? null)) {

            return false;
        }
        foreach (doc_Files::getDocsTimes($fh) ?: array() as $cid => $time) {
            if ((self::getSeen($versions, $time)->version ?? null) != $version) {
                continue;
            }
            try {
                $doc = doc_Containers::getDocument((int) $cid);
                $rec = $doc->fetch();
                if (!empty($rec->state) && !in_array($rec->state, array('draft', 'pending', 'rejected')) && $doc->haveRightFor('single', $userId)) {

                    return true;
                }
            } catch (core_exception_Expect $e) {
                continue;
            }
        }

        return false;
    }


    /**
     * Етикетът до файла в показвания документ: версията, която той вижда, и по-новата, ако има
     *
     * @param stdClass $fRec - записът на файла
     *
     * @return string
     */
    public static function getDocLabel($fRec)
    {
        // Файл без промяна след създаването няма версии - без заявка
        $cId = Mode::get('saveObjectsToCid');
        if (!$cId || !empty($fRec->_version) || empty($fRec->modifiedOn) || $fRec->modifiedOn <= ($fRec->createdOn ?? '')) {
            
            return '';
        }
        
        $versions = self::getList($fRec->fileHnd);
        if (countR($versions) < 2) {
            
            return '';
        }
        
        $last = end($versions);
        $seen = self::getSeen($versions, self::getContainerTime($cId));
        $label = tr('в.||v.') . ($seen->version ?? '');
        $latest = $last->version ?? null;
        if (($seen->version ?? null) != $latest && core_Users::isPowerUser()) {
            $label .= ' (' . ht::createLink(tr('има||latest') . ' ' . tr('в.||v.') . $latest, array('fileman_Files', 'single', $fRec->fileHnd ?? null)) . ')';
        }
        
        return " <span class='quiet'>{$label}</span>";
    }
    
    
    /**
     * Моментът на документа в контейнера (doc_Files::getFilesTime())
     *
     * @param int $cId
     *
     * @return string|null
     */
    protected static function getContainerTime($cId)
    {
        // Без собствен кеш: документът се рисува и преди, и след активирането си в една заявка
        try {
            $docRec = doc_Containers::getDocument($cId)->fetch();
        } catch (core_Exception_Expect $e) {
            reportException($e);
            
            return null;
        }
        
        return $docRec ? doc_Files::getFilesTime($docRec) : null;
    }
    
    
    /**
     * Добавя раздел "Версии" за файл с номерирани версии
     *
     * @param stdClass $data - данните на изгледа на fileman_Files
     */
    public static function prepareFileTab($data)
    {
        if (empty($data->tabs) || empty($data->rec) || fileman_Files::isBlank($data->rec) || !core_Users::isPowerUser()) {
            
            return;
        }
        
        $versions = self::getList($data->rec->_fileHnd ?? $data->rec->fileHnd);
        if (!$versions) {
            
            return;
        }
        
        // Таблицата е нужна само в отворения раздел
        $tpl = new ET("<div class='webdrvTabBody'><div class='webdrvFieldset'>[#VERSIONS#]</div></div>");
        if (Request::get('currentTab') == 'versions') {
            $tpl->append(self::renderFileVersions($data->rec, $versions), 'VERSIONS');
        }
        
        $data->tabs['versions'] = (object) array('title' => 'Версии', 'html' => $tpl, 'order' => 50);
    }
    
    
    /**
     * Таблицата с версиите на файла и документите, които виждат всяка от тях
     *
     * @param stdClass $fRec     - записът на файла или на негова версия
     * @param array    $versions - от getList()
     *
     * @return core_ET
     */
    protected static function renderFileVersions($fRec, $versions)
    {
        $fh = $fRec->_fileHnd ?? $fRec->fileHnd;
        $last = end($versions);
        
        $docs = array();
        foreach ((array) doc_Files::getDocsTimes($fh) as $cId => $time) {
            $docs[self::getSeen($versions, $time)->version][] = $cId;
        }
        
        $canDownload = !fileman_Files::isDanger($fRec, 0);
        $canRestore = fileman_Files::haveRightFor('editfile', $fRec);
        $notes = Mode::isReadOnly() || Mode::is('text', 'plain') ? null : fileman_VersionNotes::getForFile($fRec);
        $canNote = isset($notes) && fileman_VersionNotes::canAccess($fRec, true);
        $me = cls::get(get_called_class());
        $rows = array();
        foreach (array_reverse($versions) as $vRec) {
            $isLast = ($vRec->version == $last->version);
            $hnd = $isLast ? $fh : ($fh . self::HND_SEPARATOR . $vRec->version);
            
            $row = new stdClass();
            $label = "<span class='versionPrefix'>" . tr('Версия') . ' </span>' . $vRec->version;
            $row->version = ht::createLink($label, array('fileman_Files', 'single', $hnd));
            if ($isLast) {
                $row->version .= " <span class='quiet'>" . tr('текуща') . '</span>';
            } elseif (($fRec->_version ?? null) == $vRec->version) {
                $row->version .= " <span class='quiet'>" . tr('отворена||viewing') . '</span>';
            }
            $row->from = $me->getVerbal($vRec, 'from');
            $row->editors = $me->getVerbal($vRec, 'editors');
            $row->size = fileman_Data::getFileSize($vRec->dataId);
            $row->docs = self::renderDocLinks($docs[$vRec->version] ?? array());
            if ($notes) {
                $row->notes = fileman_VersionNotes::renderNotes($vRec, $notes[$vRec->version] ?? array(), false);
            }

            $actions = array();
            if ($canDownload) {
                $actions[] = ht::createLink(tr('Свали||Download'), array('fileman_Download', 'Download', 'fh' => $hnd, 'forceDownload' => true), null, 'ef_icon=img/16/down16.png,title=Сваляне');
            }
            if ($canNote) {
                $actions[] = fileman_VersionNotes::getAddLink($vRec);
            }
            if (!$isLast && $canRestore && $vRec->dataId != $last->dataId) {
                $url = array(get_called_class(), 'restore', 'fh' => $fh, 'version' => $vRec->version, 'ret_url' => true);
                $warning = "Възстановяване на версия||Restore version|* {$vRec->version} |като нова версия||as a new version|*?";
                $actions[] = ht::createLink(tr('Възстанови||Restore'), $url, $warning, 'ef_icon=img/16/arrow_undo.png,title=Възстановяване като нова версия');
            }
            $row->tools = $actions ? "<span class='versionActions'>" . implode(' ', $actions) . '</span>' : '';
            
            $rows[] = $row;
        }
        
        $table = cls::get('core_TableView', array('mvc' => $me, 'tableClass' => 'listTable fileVersions'));
        $fields = 'version=Версия,from=От,editors=Автори,size=Размер,docs=Документи,notes=Бележки||Notes,tools=Действия';

        return $table->get($rows, core_TableView::filterEmptyColumns($rows, $fields, 'docs,notes,tools'));
    }
    
    
    /**
     * Връзки към документите, които потребителят може да види
     *
     * @param array $cIds
     *
     * @return string
     */
    protected static function renderDocLinks($cIds)
    {
        $links = array();
        foreach ($cIds as $cId) {
            try {
                $doc = doc_Containers::getDocument($cId);
            } catch (core_Exception_Expect $e) {
                continue;
            }
            
            if ($doc->haveRightFor('single')) {
                $links[] = $doc->getLink(0);
            }
        }
        
        return implode(', ', $links);
    }
    
    
    /**
     * Възстановява стара версия: данните ѝ стават нова версия на файла
     */
    public function act_Restore()
    {
        requireRole('powerUser');
        $fh = Request::get('fh');
        $version = Request::get('version', 'int');
        expect($fh && $version && !self::parseHnd($fh));
        
        $fRec = fileman_Files::fetchByFh($fh);
        expect($fRec, 'Няма такъв файл');
        fileman_Files::requireRightFor('editfile', $fRec);
        
        $vRec = self::fetch(array("#fileHnd = '[#1#]' AND #version = '[#2#]'", $fh, $version));
        expect($vRec, 'Няма такава версия');
        
        // Отделна сесия - възстановяването е нова версия, а не промяна на текущата
        if (!self::saveData($fh, $vRec->dataId, 'restore-' . $version . '-' . dt::now())) {
            
            return new Redirect(array('fileman_Files', 'single', $fh), '|Файлът се записва в момента. Опитайте отново.', 'error');
        }
        
        fileman_Files::logWrite('Възстановяване на версия ' . $version, $fRec->id);
        
        return new Redirect(array('fileman_Files', 'single', $fh), '|Възстановена е версия|* ' . $version);
    }
    
    
    /**
     * Почиства само разрешените за изтриване версии
     */
    public function cron_DeleteUnused()
    {
        if (fileman_Setup::get('DELETE_UNUSED_VERSIONS') !== 'yes') {

            return 'Почистването е изключено. Запазват се всички версии на файловете.';
        }

        $cronRec = core_Cron::getRecForSystemId('DeleteUnusedFileVersions');
        $deadline = time() + max(30, (int) (($cronRec->timeLimit ?? 0) * 0.8));
        $lastIdKey = 'fileman_Versions::lastDeleteId';
        $lastId = (int) core_Permanent::get($lastIdKey);
        $delCnt = 0;
        
        do {
            // Затворените версии след последно прегледаните, групирани по файл
            $query = self::getQuery();
            $query->where(array("#id > [#1#] AND #version > 0 AND #to IS NOT NULL", $lastId));
            $query->orderBy('id', 'ASC');
            $query->limit(500);
            $query->show('id,fileHnd');
            
            $files = array();
            while ($rec = $query->fetch()) {
                $files[$rec->fileHnd] = true;
                $lastId = $rec->id;
            }
            
            // Обходът е завършен - следващия път започва отначало
            if (empty($files)) {
                $lastId = 0;
                break;
            }
            
            foreach (array_keys($files) as $fh) {
                $delCnt += self::deleteUnused($fh);
            }
        } while (time() < $deadline);
        
        core_Permanent::set($lastIdKey, $lastId, core_Permanent::FOREVER_VALUE);
        
        return "Изтрити версии: {$delCnt}" . ($lastId ? ", продължава от id={$lastId}" : ', обходът е завършен');
    }
    
    
    /**
     * При изрично разрешено почистване остават текущата версия, тези с бележки
     * и версиите, които документите виждат към своя момент (doc_Files::getFilesTime()).
     *
     * @param string $fh
     *
     * @return int - броят изтрити версии
     */
    public static function deleteUnused($fh)
    {
        if (fileman_Setup::get('DELETE_UNUSED_VERSIONS') !== 'yes') {

            return 0;
        }

        $lockKey = self::getLockKey($fh);
        if (!core_Locks::obtain($lockKey)) {
            
            return 0;
        }
        
        try {
            unset(self::$listCache[$fh]);
            $versions = self::getList($fh);
            $times = doc_Files::getDocsTimes($fh);
            if (countR($versions) < 2 || $times === false) {
                
                return 0;
            }
            
            $keep = array(end($versions)->version => true);
            $noted = fileman_VersionNotes::notedIds($versions);
            foreach ($times as $time) {
                $keep[self::getSeen($versions, $time)->version] = true;
            }
            
            // Затворената версия държи връзка към данните си
            $cnt = 0;
            $Data = cls::get('fileman_Data');
            foreach ($versions as $vRec) {
                if (isset($keep[$vRec->version]) || isset($noted[$vRec->id]) || empty($vRec->to)) {
                    continue;
                }
                
                self::delete($vRec->id);
                $Data->decreaseLinks($vRec->dataId);
                $cnt++;
            }
            unset(self::$listCache[$fh]);
            
            return $cnt;
        } finally {
            core_Locks::release($lockKey);
        }
    }
    
    
    /**
     * Текущата версия на файла; създава я, ако липсва или данните на файла са сменени извън версиите
     *
     * @param stdClass $fRec - записът на файла
     *
     * @return stdClass
     */
    protected static function forceCurrent($fRec)
    {
        $cur = self::fetchLast($fRec->fileHnd);
        if ($cur && empty($cur->version)) {
            self::convertLegacy($fRec->fileHnd);
            $cur = self::fetchLast($fRec->fileHnd);
        }
        
        if ($cur && empty($cur->to) && $cur->dataId == $fRec->dataId) {
            
            return $cur;
        }
        
        $rec = (object) array('fileHnd' => $fRec->fileHnd, 'dataId' => $fRec->dataId, 'state' => 'active', 'name' => $fRec->name);
        if ($cur) {
            // Данните са сменени без версия: отделна версия от момента на промяната
            $changedOn = $fRec->modifiedOn ?? null;
            $rec->from = ($changedOn && $changedOn > $cur->from) ? $changedOn : dt::now();
            $rec->version = $cur->version + 1;
            if (empty($cur->to)) {
                $cur->to = $rec->from;
                self::save($cur, 'to');
            }
        } else {
            $rec->from = $fRec->createdOn;
            $rec->version = 1;
            $rec->editors = (($fRec->createdBy ?? 0) > 0) ? keylist::addKey('', $fRec->createdBy) : '';
        }
        self::save($rec);
        
        return $rec;
    }
    
    
    /**
     * Последният запис за файла; старите записи без номер са след номерираните
     *
     * @param string $fh
     *
     * @return stdClass|false
     */
    protected static function fetchLast($fh)
    {
        $query = self::getQuery();
        $query->where(array("#fileHnd = '[#1#]'", $fh));
        $query->orderBy('version', 'DESC');
        $query->limit(1);
        
        return $query->fetch();
    }
    
    
    /**
     * Номерира старите записи на файла и добавя текущата версия
     *
     * Старите записи пазят само заменените данни. Поредни записи с еднакви данни се сливат.
     *
     * @param string $fh
     */
    public static function convertLegacy($fh)
    {
        $fRec = fileman_Files::fetchByFh($fh);
        
        $query = self::getQuery();
        $query->where(array("#fileHnd = '[#1#]' AND #version IS NULL", $fh));
        $query->orderBy('createdOn', 'ASC');
        $query->orderBy('id', 'ASC');
        
        // Автор на заменените данни е този, който е заменил предходните
        $runs = array();
        $author = $fRec ? $fRec->createdBy : null;
        $lastTo = null;
        while ($rec = $query->fetch()) {
            self::addRun($runs, $rec->dataId, $rec->from, $rec->to, $author, $rec->id);
            $author = $rec->createdBy;
            $lastTo = $rec->to;
        }
        
        if (!$runs) {
            
            return;
        }
        
        if ($fRec && $fRec->dataId) {
            self::addRun($runs, $fRec->dataId, $lastTo, null, $author, null);
        }
        
        $version = 0;
        $Data = cls::get('fileman_Data');
        foreach ($runs as $run) {
            $ids = $run->ids;
            $id = array_shift($ids);
            $rec = $id ? self::fetch($id) : (object) array('fileHnd' => $fh, 'state' => 'active', 'name' => $fRec->name);
            $rec->version = ++$version;
            $rec->dataId = $run->dataId;
            $rec->from = $run->from;
            $rec->to = $run->to;
            $rec->editors = keylist::fromArray($run->editors);
            $rec->editedOn = $run->from;
            self::save($rec);
            
            // Сливаните и станалите текуща записи освобождават данните си; текущите ги държи файлът
            $released = $ids;
            if ($id && $run->to === null) {
                $released[] = $id;
            }
            foreach ($ids as $dupId) {
                self::delete($dupId);
            }
            foreach ($released as $dummy) {
                $Data->decreaseLinks($run->dataId);
            }
        }
        
        // Старият код не е сменял датата на промяна; getHnd() и етикетът в документите разчитат на нея
        $curFrom = end($runs)->from;
        if ($fRec && $curFrom && $curFrom > ($fRec->modifiedOn ?? '')) {
            $fRec->modifiedOn = $curFrom;
            $fRec->_notModified = true;
            fileman_Files::save($fRec, 'modifiedOn');
            unset($fRec->_notModified);
        }
        unset(self::$listCache[$fh]);
    }
    
    
    /**
     * Добавя данни към поредицата или ги слива с последните, ако са същите
     */
    private static function addRun(&$runs, $dataId, $from, $to, $author, $id)
    {
        $last = end($runs);
        if ($last && $last->dataId == $dataId) {
            $last->to = $to;
        } else {
            $last = (object) array('dataId' => $dataId, 'from' => $from, 'to' => $to, 'editors' => array(), 'ids' => array());
            $runs[] = $last;
        }
        
        if ($author > 0) {
            $last->editors[$author] = $author;
        }
        if ($id) {
            $last->ids[] = $id;
        }
    }
    
    
    /**
     * Изпълнява се след подготвянето на формата за филтриране
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param stdClass $data
     *
     * @return bool
     */
    protected static function on_AfterPrepareListFilter($mvc, &$res, $data)
    {
        $data->query->orderBy('createdOn', 'DESC');
    }
}
