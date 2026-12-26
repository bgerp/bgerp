<?php


/**
 * Клас 'doc_Files' - Всички файлове в документите
 *
 * @category  bgerp
 * @package   doc
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.11
 */
class doc_Files extends core_Manager
{


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'doc_Wrapper, plg_Sorting, plg_GroupByDate';


    /**
     * Тежките заявки на списъка (страниране, броене и записи) - от репликата
     */
    public $listOnReplica = true;
    
    
    /**
     * Заглавие
     */
    public $title = 'Файлове в папка';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'powerUser';
    
    
    /**
     * Кой може да добавя
     */
    public $canAdd = 'no_one';
    
    
    /**
     * Кой може да го редактира
     */
    public $canEdit = 'no_one';
    
    
    /**
     * Полетата, които ще се показват
     */
    public $listFields = 'fileHnd=Файл, ext=Тип, fileLen=Размер, threadId=Документ, date=Час';
    
    
    /**
     * По кое поле да се групира
     *
     * @see plg_GroupByDate
     */
    public $groupByDateField = 'date';


    /**
     * Групи разширения за филтъра по тип
     */
    protected static $typeGroups = array(
        'Картинки' => 'jpg,jpeg,png,gif,webp,bmp,tif,tiff,heic,svg,ico',
        'Документи' => 'pdf,doc,docx,odt,rtf,txt',
        'Таблици' => 'xls,xlsx,xlsm,ods,csv',
        'Презентации' => 'ppt,pptx,odp,pps,ppsx',
        'Дизайн и чертежи' => 'ai,eps,cdr,psd,indd,ps,dwg,dxf,evd,cf2,ard,dae',
        'Архиви' => 'zip,rar,7z,tar,gz,tgz',
        'Видео и аудио' => 'mp4,mov,avi,mkv,webm,wmv,mp3,wav,ogg,m4a',
        'Имейли' => 'eml,msg',
    );


    /**
     * Граници в MB за филтъра по размер: от (включително), до
     */
    protected static $sizeRanges = array(
        'small' => array(null, 1),
        'medium' => array(1, 10),
        'large' => array(10, 100),
        'huge' => array(100, null),
    );


    /**
     * JS функция след качване в „Моите файлове“. „placeFile_“ в името разрешава няколко файла,
     * но не е в началото, защото тогава диалогът търси поле във форма.
     */
    const UPLOAD_CALLBACK = 'myFiles_placeFile_';


    public function description()
    {
        $this->FLD('containerId', 'key(mvc=doc_Containers)', 'caption=Контейнер,notNull,value=0');
        $this->FLD('folderId', 'key(mvc=doc_Folders)', 'caption=Папка,notNull,value=0');
        $this->FLD('threadId', 'key(mvc=doc_Threads)', 'caption=Нишка,notNull,value=0');
        $this->FLD(
            'fileHnd',
            'varchar(' . strlen(fileman_Setup::get('HANDLER_PTR')) . ')',
            array('notNull' => true, 'caption' => 'Манипулатор')
        );
        $this->FLD('dataId', 'key(mvc=fileman_Data)', 'caption=Данни');
        $this->FLD('show', 'enum(yes=Да,isSearch=При търсене,no=Не)', 'caption=Показване');
        $this->FNC('date', 'datetime', 'caption=Дата,input=none');

        // Не се пазят тук, за да не расте таблицата - попълват се за показаните редове
        $this->FNC('ext', 'varchar', 'caption=Тип,input=none');
        $this->FNC('fileLen', 'fileman_FileSize', 'caption=Размер,input=none');

        $this->setDbUnique('containerId, fileHnd');

        $this->setDbIndex('containerId');
        $this->setDbIndex('folderId');
        $this->setDbIndex('dataId');
        $this->setDbIndex('fileHnd');
    }
    
    
    /**
     * Връща най-доброто място където се намира файла
     *
     * @param string $fh
     *
     * @return array
     */
    public static function getBestContainer($fh, $fInterface = null)
    {
        $fRec = fileman::fetchByFh($fh);
        
        expect($fRec);
        
        $resArr = array();
        
        // Масив с баркодовете
        $barcodesArr = fileman_Indexes::getInfoContentByFh($fRec->fileHnd, 'barcodes');
        
        // Ако има масив и съдържанието е празно
        if (is_array($barcodesArr)) {
            foreach ($barcodesArr as $barcodesArrPage) {
                foreach ($barcodesArrPage as $barcodeObj) {
                    
                    // Вземаме cid'a на баркода
                    $cid = doclog_Documents::getDocumentCidFromURL($barcodeObj->code);
                    
                    if ($cid) {
                        $doc = doc_Containers::getDocument($cid);
                        
                        $dRec = $doc->fetch();
                        if (!$dRec) continue;
                        
                        if ($dRec->state == 'rejected') {
                            continue;
                        }
                        
                        if ($fInterface && $dRec->folderId) {
                            $folderRec = doc_Folders::fetchRec($dRec->folderId);
                            
                            if (!$folderRec || !cls::haveInterface($fInterface, $folderRec->coverClass)) {
                                continue;
                            }
                        }
                        
                        $resArr['folderId'] = $dRec->folderId;
                        $resArr['threadId'] = $dRec->threadId;
                        $resArr['containerId'] = $dRec->containerId;
                        
                        break;
                    }
                }
            }
        }
        
        if (!empty($resArr)) {
            
            return $resArr;
        }
        
        $query = self::getQuery();
        $query->where(array("#dataId = '[#1#]'", $fRec->dataId));
        $query->orderBy('show', 'ASC');

        while ($rec = $query->fetch()) {
            if ($fInterface && $rec->folderId) {
                $folderRec = doc_Folders::fetchRec($rec->folderId);
                
                if (!$folderRec || !cls::haveInterface($fInterface, $folderRec->coverClass)) {
                    continue;
                }
            }
            
            $resArr['folderId'] = $rec->folderId;
            $resArr['threadId'] = $rec->threadId;
            $resArr['containerId'] = $rec->containerId;
        }
        
        return $resArr;
    }

    
    /**
     * Преизчислява дали да се показват файловете или не
     *
     * @param int $cId
     */
    public static function recalcFiles($cId)
    {
        if (!$cId) {
            
            return ;
        }

        static $rArr = array();

        $updateArr = array('hide' => array(), 'show' => array());

        if (!isset($rArr[$cId])) {
            $rArr[$cId] = array();
            $query = self::getQuery();
            $query->where(array("#containerId = '[#1#]'", $cId));

            // Всички файлове от контейнера
            while ($rec = $query->fetch()) {
                $dataId = $rec->dataId;
                if (!$dataId) {
                    $rec->show = 'no';
                    self::save($rec, 'show');

                    continue;
                }

                $rArr[$cId][] = array('dataId' => $dataId, 'folderId' => $rec->folderId);
            }
        }

        foreach ($rArr[$cId] as $dArr) {
            $dQuery = self::getQuery();
            $dQuery->where(array("#dataId = '[#1#]'", $dArr['dataId']));
            
            if ($dArr['folderId']) {
                $dQuery->where(array("#folderId = '[#1#]'", $dArr['folderId']));
            }
            
            $hideArr = array();
            $bestRec = null;
            
            // Всички файлове, които се съдържат в същата папка
            while ($dRec = $dQuery->fetch()) {
                $containerId = $dRec->containerId;
                
                if (!$containerId) {
                    $hideArr[$dRec->id] = $dRec;
                    continue;
                }
                
                $cRec = doc_Containers::fetch($containerId);
                
                if (!$cRec || $cRec->state == 'rejected') {
                    $hideArr[$dRec->id] = $dRec;
                    continue;
                }
                
                if (!isset($bestRec) || ($bestRec->createdOn > $cRec->createdOn)) {
                    if (isset($bestRec)) {
                        $hideArr[$bestRec->id] = $bestRec;
                    }
                    
                    $bestRec = $dRec;
                    $bestRec->createdOn = $cRec->createdOn;
                } else {
                    $hideArr[$dRec->id] = $dRec;
                }
            }
            
            $updateArr['hide'][] = $hideArr;
            $updateArr['show'][] = $bestRec;
        }

        // Скриваме файлове, които не трябва да се показват
        foreach ($updateArr['hide'] as $hideArr) {
            foreach ($hideArr as $hRec) {
                if (($hRec->show ?? null) != 'no') {
                    $hRec->show = 'no';
                    self::save($hRec, 'show');
                    $rArr[$cId] = null;
                }
            }
        }
        
        // Показваме файла
        foreach ($updateArr['show'] as $bestRec) {
            if (!$bestRec) continue;

            self::fixShow($bestRec);
            if (($bestRec->show ?? null) != 'yes') {
                if (($bestRec->show ?? null) != 'isSearch') {
                    $bestRec->show = 'yes';
                }
                self::save($bestRec, 'show');
                $rArr[$cId] = null;
            }
        }
    }


    /**
     * Поправя полето за показване
     * По подразбиране скриваме eml файловете + някои специфични (от имейлите) HTML файлове
     *
     * @param stdClass $bestRec
     */
    protected static function fixShow(&$bestRec)
    {
        if (!is_object($bestRec)) return;

        if (($bestRec->show ?? null) == 'yes') {
            if (!empty($bestRec->fileHnd)) {
                // За видимостта е нужно само името, дори когато файлът е блокиран.
                $name = fileman_Files::fetchField(array("#fileHnd = '[#1#]'", $bestRec->fileHnd), 'name');
                if ($name !== null) {
                    $nameAndExt = fileman::getNameAndExt(mb_strtolower((string) $name));
                    if (($nameAndExt['ext'] ?? null) == 'eml') {
                        $bestRec->show = 'isSearch';
                    }

                    if (($nameAndExt['ext'] ?? null) == 'html') {
                        if (preg_match('/[0-9]+\_[a-f0-9]{6}/', $nameAndExt['name'] ?? '')) {
                            $bestRec->show = 'isSearch';
                        }
                    }
                }
            }
        }
    }


    /**
     *
     *
     * @param int $cId
     */
    public static function deleteFilesForContainer($cId)
    {
        if (!$cId) {
            
            return ;
        }
        
        return self::delete(array("#containerId = '[#1#]'", $cId));
    }
    
    
    /**
     * Моментът, към който документът вижда версиите на файловете си
     *
     * Минал през активиране - към активирането; създаден направо извън чернова - към създаването;
     * чернова и заявка нямат момент и виждат последните версии.
     *
     * @param stdClass $docRec - записът на документа
     *
     * @return string|null
     */
    public static function getFilesTime($docRec)
    {
        if (!empty($docRec->activatedOn)) {
            
            return $docRec->activatedOn;
        }
        
        $state = $docRec->state ?? null;
        if ($state == 'rejected' && !empty($docRec->brState)) {
            $state = $docRec->brState;
        }
        
        if (!$state || $state == 'draft' || $state == 'pending') {
            
            return null;
        }
        
        return $docRec->createdOn ?? null;
    }
    
    
    /**
     * Дали документ с файла вижда версията, започнала в $from, т.е. тя е заключена
     *
     * Документът я вижда, ако моментът му (getFilesTime()) е след $from. Проверява се в базата:
     * по една заявка на вид документ.
     *
     * @param string $fh   - манипулатор на файла
     * @param string $from - начало на версията
     *
     * @return bool
     */
    public static function isVersionLocked($fh, $from)
    {
        foreach (self::getDocsByClass($fh) as $classId => $ids) {
            if (!cls::load($classId, true)) {
                continue;
            }
            
            // Без полетата на документите не може да се прецени - заключваме
            $Doc = cls::get($classId);
            if (!self::haveFilesTime($Doc)) {
                
                return true;
            }
            
            foreach (array_chunk(array_keys($ids), 500) as $chunk) {
                $dQuery = $Doc->getQuery();
                $dQuery->in('id', $chunk);
                $dQuery->where(array("#activatedOn > '[#1#]' OR (#activatedOn IS NULL AND #createdOn > '[#1#]'
                    AND #state NOT IN ('draft', 'pending')
                    AND (#state != 'rejected' OR #brState IS NULL OR #brState NOT IN ('draft', 'pending')))", $from));
                $dQuery->show('id');
                $dQuery->limit(1);
                if ($dQuery->fetch()) {
                    
                    return true;
                }
            }
        }
        
        return false;
    }
    
    
    /**
     * Моментите, към които документите с файла го виждат (getFilesTime()); без черновите
     *
     * @param string $fh - манипулатор на файла
     *
     * @return array|false - [containerId => момент]; false, ако за някой документ не може да се прецени
     */
    public static function getDocsTimes($fh)
    {
        $res = array();
        foreach (self::getDocsByClass($fh) as $classId => $ids) {
            if (!cls::load($classId, true)) {
                continue;
            }
            
            $Doc = cls::get($classId);
            if (!self::haveFilesTime($Doc)) {
                
                return false;
            }
            
            foreach (array_chunk(array_keys($ids), 500) as $chunk) {
                $dQuery = $Doc->getQuery();
                $dQuery->in('id', $chunk);
                $dQuery->show('id,activatedOn,createdOn,state,brState');
                while ($dRec = $dQuery->fetch()) {
                    $time = self::getFilesTime($dRec);
                    if ($time) {
                        $res[$ids[$dRec->id]] = $time;
                    }
                }
            }
        }
        
        return $res;
    }
    
    
    /**
     * Документите с файла по класове
     *
     * @param string $fh
     *
     * @return array - [docClass => [docId => containerId]]
     */
    private static function getDocsByClass($fh)
    {
        $query = self::getQuery();
        $query->EXT('docClass', 'doc_Containers', 'externalName=docClass,externalKey=containerId');
        $query->EXT('docId', 'doc_Containers', 'externalName=docId,externalKey=containerId');
        $query->where(array("#fileHnd = '[#1#]'", $fh));
        $query->show('containerId,docClass,docId');
        
        $docs = array();
        while ($rec = $query->fetch()) {
            if ($rec->docClass && $rec->docId) {
                $docs[$rec->docClass][$rec->docId] = $rec->containerId;
            }
        }
        
        return $docs;
    }
    
    
    /**
     * Дали документите от класа имат полетата за getFilesTime()
     */
    private static function haveFilesTime($Doc)
    {
        return $Doc->getField('activatedOn', false) && $Doc->getField('brState', false);
    }
    
    
    /**
     * Записваме/Обновяваме всики файлове в модела
     *
     * @param core_Mvc $invoker - Класа, за който се отнася
     * @param object   $rec     - Записите за съответния модел
     */
    public static function saveFile($invoker, $rec)
    {
        // Вземаме данните
        $id = $rec->id ?? null;
        $containerId = $rec->containerId ?? null;
        $folderId = $rec->folderId ?? null;
        $threadId = $rec->threadId ?? null;
        
        $show = 'yes';
        if (($rec->state ?? null) == 'rejected') {
            $show = 'no';
        }
        
        // Очакваме да има id
        expect($id);
        
        // Ако няна контейнер
        if (!$containerId) {
            
            // Намираме контейнера
            expect($rec = $invoker->fetch($id));
            $containerId = $rec->containerId ?? null;
            $folderId = $folderId ?: ($rec->folderId ?? null);
            $threadId = $threadId ?: ($rec->threadId ?? null);
        }
        
        // Очакваме да има такъв запис
        expect($containerId);
        
        // Вземаме всички линкнати файлове
        $linked = (array) $invoker->getLinkedFiles($rec);
        
        // Ако няма папка или тред
        if (!$folderId || !$threadId) {
            
            // Записите за контейнера
            expect($cRec = doc_Containers::fetch($containerId));
        }
        
        // Ако няма папка
        if (!$folderId) {
            $folderId = $cRec->folderId;
        }
        
        // Ако няма нишка
        if (!$threadId) {
            $threadId = $cRec->threadId;
        }
        
        $savedFh = array();
        
        // Вземаме всички файлове, за съответния контейнер (когато редактираме запис)
        $query = static::getQuery();
        $query->where("#containerId = '{$containerId}'");
        while ($fRec = $query->fetch()) {
            
            // Всички файлове от предишния запис
            $savedFh[$fRec->fileHnd] = $fRec->fileHnd;
        }

        // Обхождаме всички линкнати файлове
        foreach ($linked as $fh => $name) {
            if (!$fh) {
                continue;
            }

            // Данните за файла
            $dataId = fileman_Files::fetchByFh($fh, 'dataId');
            
            // Ако няма данни, да не се записва
            if (!$dataId) {
                continue;
            }
            
            // Ако файла е бил записан
            if ($savedFh[$fh] ?? null) {
                
                // Премахваме от масива
                unset($savedFh[$fh]);
                continue;
            }
            
            // Създаваме запис
            $nRec = new stdClass();
            $nRec->containerId = $containerId;
            $nRec->folderId = $folderId;
            $nRec->threadId = $threadId;
            $nRec->fileHnd = $fh;
            $nRec->dataId = $dataId;
            $nRec->show = $show;

            $fRec = fileman::fetchByFh($fh);
            if ($fRec) {
                cls::get('fileman_Files')->logRead('Добавяне към документ', $fRec->id);
            }

            static::save($nRec, null, 'IGNORE');
        }

        log_Data::flush();

        // Ако са останали файлоаве, които не са премахнати от записите
        if (countR($savedFh)) {
            
            // Обхождаме всики останали файлове
            foreach ($savedFh as $fileHnd => $dummy) {
                
                // Изтриваме ги от модела
                static::delete("#fileHnd = '{$fileHnd}' AND #containerId = '{$containerId}'");
            }
        }
        
        self::recalcFiles($containerId);
    }
    
    
    /**
     * Връща контейнерите с документи, в които се използва съответния файл
     *
     * @param int      $dataId
     * @param int|NULL $clsId
     * @param int      $resLimit
     * @param int      $qLimit
     * @param bool     $restrictAccess
     * @param bool     $restricViewAccess
     *
     * @return array
     */
    public static function getCidWithFile($dataId, $clsId = null, $resLimit = 5, $qLimit = 100, $restrictAccess = true, $restricViewAccess = true)
    {
        $fQuery = self::getQuery();
        $fQuery->where(array("#dataId = '[#1#]'", $dataId));
        
        if ($restrictAccess) {
            doc_Threads::restrictAccess($fQuery, null, true);
        }
        
        $fQuery->limit($qLimit);
        
        $fQuery->orderBy('id', 'DESC');
        
        $resArr = array();
        
        while ($fRec = $fQuery->fetch()) {
            if (!$fRec->containerId) {
                continue;
            }
            
            $cRec = doc_Containers::fetch($fRec->containerId);
            
            if (!$cRec || $cRec->state == 'rejected') {
                continue;
            }
            
            if ($clsId && $cRec->docClass == $clsId) {
                $resArr[$fRec->containerId] = $fRec->containerId;
            }
            
            if (!--$resLimit) {
                break;
            }
        }
        
        return $resArr;
    }


    /**
     * Връща `id` на папката, която ще се използва в `range`
     *
     * @param $folderId
     */
    public static function getFolderRange($folderId)
    {

        return "__folder__"  .$folderId;
    }


    /**
     *
     *
     * @param doc_Files $mvc
     * @param stdClass  $data
     */
    public static function on_AfterPrepareListFilter($mvc, $data)
    {
        $sPrefix = '__';
        $folderPrefix = $sPrefix . 'folder__';
        
        // Подготваме масив за избор
        $suggArr = array();
        $suggArr[$sPrefix . 'myFiles'] = 'Моите файлове';
        $suggArr[$folderPrefix . 'allFolders'] = 'Всички папки';
        
        // Последните разгледани папки на текущия потребител
        $lastFoldersArr = (array) bgerp_Recently::getLastFolderIds(5);

        $lastFolderId = Mode::get('lastfolderId');

        if ($lastFolderId && empty($lastFoldersArr[$lastFolderId])) {
            $lastFoldersArr[$lastFolderId] = $lastFolderId;
        }

        // При отваряне от корица папката може да не е сред последно разгледаните.
        $range = Request::get('range');
        if (is_string($range) && preg_match("/^{$folderPrefix}([1-9][0-9]*)$/D", $range, $matches)) {
            $folderId = (int) $matches[1];
            $lastFoldersArr[$folderId] = $folderId;
        }

        foreach ($lastFoldersArr as $folderId) {
            if ($folderId) {
                $fRec = doc_Folders::fetch($folderId);
                if ($fRec && doc_Folders::haveRightFor('single', $fRec)) {
                    $suggArr[$folderPrefix . $folderId] = $fRec->title ?? '';
                }
            }
        }
        
        // Показваме избор на потребители
        if (haveRole('debug')) {
//         if (haveRole('admin, manager, ceo')) {
            $Users = cls::get('type_Users', array('params' => array('rolesForTeams' => 'admin, ceo, manager', 'rolesForAll' => 'ceo')));
            $uArr = $Users->prepareOptions();
            if (is_array($uArr) && !empty($uArr)) {
                $suggArr += $uArr;
            }
        }
        
        // Добавяме поле във формата за търсене
        $data->listFilter->FNC('search', 'varchar', 'caption=Ключови думи,input,silent,recently,inputmode=search');
        $data->listFilter->FNC('range', 'varchar', 'caption=Обхват,input,silent,autoFilter');
        
        $data->listFilter->FNC('fileType', 'varchar(64)', 'caption=Тип,input,silent,autoFilter,placeholder=Тип');
        $data->listFilter->FNC('fileSize', 'enum(,small=до 1 MB,medium=1 - 10 MB,large=10 - 100 MB,huge=над 100 MB)', 'caption=Размер,input,silent,autoFilter,placeholder=Размер');

        $typeArr = array('' => '');
        foreach (array_keys(self::$typeGroups) as $group) {
            $group = tr($group);
            $typeArr[$group] = $group;
        }
        foreach (array('pdf', 'docx', 'xlsx', 'jpg', 'png', 'ai', 'eps', 'cdr', 'zip') as $ext) {
            $typeArr[$ext] = $ext;
        }
        $data->listFilter->setSuggestions('fileType', $typeArr);

        $data->listFilter->setOptions('range', $suggArr);
        $data->listFilter->setDefault('range', key($suggArr));
        
        $data->listFilter->view = 'horizontal';
        $data->listFilter->toolbar->addSbBtn('Търсене', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        $data->listFilter->showFields = 'search,fileType,fileSize,range';
        
        $data->listFilter->input(null, 'silent');
        
        $usersArr = null;
        $filter = $data->listFilter->rec;

        $extArr = self::getExtensions($filter->fileType ?? '');
        $showHidden = $extArr && array_intersect($extArr, array('eml', 'html'));

        $data->query->where("#show = 'yes'");
        if ($showHidden || (($filter->search ?? null) && (preg_match("/(\.|\s|^|\-)+(eml|html)(\.|\s|$)+/i", $filter->search)))) {
            $data->query->orWhere("#show = 'isSearch'");
        }

        if (!empty($filter->range)) {
            if ($filter->range == $folderPrefix . 'allFolders') {
                $minLen = 3;
                if (mb_strlen($filter->search ?? '') <= $minLen) {
                    $msg = 'Когато се търси по "Всички папки" трябва да се попълни и "Ключови думи" с поне ' . ++$minLen . ' буквен стринг';
                    if (haveRole('manager')) {
                        $data->listFilter->setWarning('search, range', $msg);
                    } else {
                        $data->listFilter->setError('search, range', $msg);
                    }

                    if (!$data->listFilter->isSubmitted()) {
                        $data->query->where('1 = 0');

                        return ;
                    }
                }
            }
        }

        if (!empty($filter->range)) {
            // Ако се филтрира по папките на текущия потребител или файловете му
            if (stripos($filter->range, $sPrefix) === 0) {
                $fSearch = '';

                // Търсене по папка
                if (stripos($filter->range, $folderPrefix) === 0) {
                    $fSearch = substr($filter->range, strlen($folderPrefix));
                    
                    // Търсене по всички папки
                    if ($fSearch == 'allFolders') {
                        $data->query->isSlowQuery = true;
                        $data->query->useCacheForPager = true;
                        doc_Threads::restrictAccess($data->query);
                    } else {
                        // Показваме файловете в папката
                        // Ако има права за сингъла на папка няма нужда от restrictAccess
                        expect(is_numeric($fSearch));
                        $fRec = doc_Folders::fetch($fSearch);
                        doc_Folders::requireRightFor('single', $fRec);
                        $data->query->where(array("#folderId = '[#1#]'", $fSearch));
                    }
                    
                    // Подреждаме по последно модифициране на контейнера
                    $data->query->EXT('cModifiedOn', 'doc_Containers', 'externalKey=containerId, externalName=modifiedOn');
                    $data->query->orderBy('cModifiedOn', 'DESC');
                } else {
                    // Търсене по мои файлове
                    $usersArr = array(core_Users::getCurrent());
                }
            } else {
                // Ако се търси по потребител
                expect(isset($Users));
                $userList = $Users->fromVerbal($filter->range);
                $usersArr = type_Keylist::toArray($userList);
            }

            if (isset($usersArr)) {
                $data->query = fileman_Files::getQuery();

                // Веднага след качване репликата може още да няма новите файлове.
                $data->refreshMyFiles = $filter->range === '__myFiles' && Request::get('ajax_mode') && Request::get('refreshMyFiles');
                $data->query->onReplica = !$data->refreshMyFiles;

                if (isset($filter->search) && preg_match('/\.\w+/ui', $filter->search, $m)) {
                    $data->query->where(array("#name LIKE '%[#1#]'", $m[0]));
                } elseif (!$showHidden) {
                    $data->query->where("#name NOT LIKE '%.html'");
                    $data->query->where("#name NOT LIKE '%.eml'");
                }

                if (!empty($usersArr[-1])) {
                    $data->query->isSlowQuery = true;
                    $data->query->useCacheForPager = true;
                }
                
                // TODO - след JOIN може да се увеличи с restrictAccess
                fileman_Files::prepareFilesQuery($data->query, $usersArr);
            }
        }

        // Премахваме нашите файлове
        $ourImgArr = core_Permanent::get('ourImgEmailArr');
        if ($ourImgArr) {
            $data->query->notIn('dataId', $ourImgArr);
        }

        self::filterByTypeAndSize($data->query, $extArr, $filter->fileSize ?? null);

        // Налагане на условията за търсене
        if (!empty($filter->search)) {
            $data->query->EXT('searchKeywords', 'fileman_Data', 'externalKey=dataId');

            plg_Search::applySearch($filter->search, $data->query, 'searchKeywords');
        }

        $data->query->orderBy('id', 'DESC');
    }


    /**
     * Разширенията от филтъра по тип: име на група или разширения, разделени със запетая или интервал
     *
     * @param string $type
     *
     * @return array|null - null, ако не се филтрира
     */
    protected static function getExtensions($type)
    {
        $type = mb_strtolower(trim($type));
        if ($type === '') {

            return null;
        }

        foreach (self::$typeGroups as $group => $extensions) {
            if ($type == mb_strtolower($group) || $type == mb_strtolower(tr($group))) {

                return explode(',', $extensions);
            }
        }

        // Същите знаци като във fileman_Files::getExt()
        preg_match_all('/[a-z0-9_$]+/', $type, $matches);

        return $matches[0];
    }


    /**
     * Ограничава по тип и размер. Свързва другите таблици само при избран филтър.
     *
     * @param core_Query  $query  - към doc_Files или fileman_Files
     * @param array|null  $extArr
     * @param string|null $size   - ключ от $sizeRanges
     */
    protected static function filterByTypeAndSize($query, $extArr, $size)
    {
        if (isset($extArr)) {
            if (!$extArr) {
                $query->where('1 = 0');

                return;
            }

            $nameField = 'name';
            if (!($query->mvc instanceof fileman_Files)) {
                $nameField = 'fileName';
                $query->EXT($nameField, 'fileman_Files', 'externalName=name,externalKey=fileHnd,externalFieldName=fileHnd');
            }
            $list = "'" . implode("','", $extArr) . "'";
            $query->where("LOWER(SUBSTRING_INDEX(#{$nameField}, '.', -1)) IN ({$list})");
        }

        if (isset(self::$sizeRanges[$size])) {
            list($from, $to) = self::$sizeRanges[$size];
            $query->EXT('dataLen', 'fileman_Data', 'externalName=fileLen,externalKey=dataId');
            if (isset($from)) {
                $query->where('#dataLen >= ' . $from * 1048576);
            }
            if (isset($to)) {
                $query->where('#dataLen < ' . $to * 1048576);
            }
        }
    }


    /**
     * Типът и размерът на показаните файлове - с по една заявка за страницата
     */
    public static function on_AfterPrepareListRecs($mvc, &$res, $data)
    {
        $dataIds = $handles = array();
        foreach ((array) ($data->recs ?? null) as $rec) {
            if (!empty($rec->dataId)) {
                $dataIds[$rec->dataId] = $rec->dataId;
            }
            if (!empty($rec->fileHnd)) {
                $handles[$rec->fileHnd] = $rec->fileHnd;
            }
        }

        $sizes = $names = array();
        if ($dataIds) {
            $query = fileman_Data::getQuery();
            $query->in('id', $dataIds);
            $query->show('fileLen');
            while ($dRec = $query->fetch()) {
                $sizes[$dRec->id] = $dRec->fileLen;
            }
        }
        if ($handles) {
            $query = fileman_Files::getQuery();
            $query->in('fileHnd', $handles);
            $query->show('fileHnd,name');
            while ($fRec = $query->fetch()) {
                $names[$fRec->fileHnd] = $fRec->name;
            }
        }

        foreach ((array) ($data->recs ?? null) as $rec) {
            $rec->fileLen = $sizes[$rec->dataId ?? null] ?? null;
            $rec->ext = fileman_Files::getExt($names[$rec->fileHnd ?? null] ?? '');
        }
    }


    /**
     * Бутон за качване в „Моите файлове“
     */
    public static function on_AfterPrepareListToolbar($mvc, &$res, $data)
    {
        if (($data->listFilter->rec->range ?? null) != '__myFiles') {

            return;
        }

        // Общата кофа за прикачени файлове
        $bucketId = fileman_Buckets::fetchByName('Notes');
        if (!$bucketId || !fileman_Upload::haveRightFor('add') || !fileman_Buckets::canAddFileToBucket($bucketId)) {

            return;
        }

        $attr = fileman_Files::getPickerAttributes($bucketId, self::UPLOAD_CALLBACK);
        $data->toolbar->addFnBtn('Качване', '', array(
            'id' => 'btnUpload',
            'ef_icon' => 'img/16/add.png',
            'title' => 'Качване на файлове',
            'data-file-picker' => $attr['data-file-resume'] ?? $attr['data-file-picker'],
            'data-file-upload-only' => '1',
            'data-file-refresh' => tr('Обнови списъка||Refresh list'),
            'data-dialog-title' => tr('Качване на файлове'),
        ) + $attr);
        $data->haveUploadBtn = true;
    }


    /** Използваме същите права, филтри, подредба и страниране като при отваряне на списъка. */
    public static function on_BeforeRenderList($mvc, &$tpl, $data)
    {
        if (empty($data->refreshMyFiles)) {

            return;
        }

        $data->listTableMvc = clone $mvc;
        core_App::outputJson(array(
            'table' => plg_RefreshRows::getContent($mvc->renderListTable($data)),
            'pager' => (string) $mvc->renderListPager($data),
        ));
    }


    /**
     * Скриптовете на бутона за качване
     */
    public static function on_AfterRenderListToolbar($mvc, &$tpl, $data)
    {
        if (empty($data->haveUploadBtn)) {

            return;
        }

        $tpl = new ET($tpl);
        fileman_Files::addPickerAssets($tpl);
        $tpl->push('doc/js/myFiles.js', 'JS', true);
    }


    /**
     * Извиква се преди запис в модела
     *
     * @param core_Mvc     $mvc     Мениджър, в който възниква събитието
     * @param int          $id      Тук се връща първичния ключ на записа, след като бъде направен
     * @param stdClass     $rec     Съдържащ стойностите, които трябва да бъдат записани
     * @param string|array $fields  Имена на полетата, които трябва да бъдат записани
     * @param string       $mode    Режим на записа: replace, ignore
     */
    public static function on_BeforeSave($mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        $mvc->fixShow($rec);
    }

    
    /**
     *
     * @param doc_Files $mvc
     * @param stdClass  $row
     * @param stdClass  $rec
     */
    public static function on_BeforeRecToVerbal($mvc, $row, $rec)
    {
        // Определяме датата
        setIfNot($rec->date, $rec->lastUse ?? null, $rec->lastOn ?? null, $rec->cModifiedOn ?? null);
        if (!isset($rec->date)) {
            $fRec = fileman_Files::fetchByFh($rec->fileHnd ?? null);
            $rec->date = $fRec->createdOn ?? null;
        }
        
        // TODO - ще се премахне след JOIN
        // Определяме най-добрия контейнер, в който да се показва файла
        if (!isset($rec->containerId)) {
            $query = self::getQuery();
            
            $query->where("#show = 'yes'");
            $query->where(array("#fileHnd = '[#1#]'", $rec->fileHnd));
            
            $query->orderBy('id', 'DESC');
            
            while ($oRec = $query->fetch()) {
                if (!$oRec->containerId) {
                    continue ;
                }
                
                try {
                    $doc = doc_Containers::getDocument($oRec->containerId);
                } catch (ErrorException $e) {
                    continue;
                }
                
                if ($doc->haveRightFor('single')) {
                    $dRec = $doc->fetch();
                    if (!$dRec) continue;
                    
                    $rec->containerId = $dRec->containerId;
                    $rec->threadId = $dRec->threadId;
                    $rec->folderId = $dRec->folderId;
                    
                    break;
                }
            }
        }
    }
    
    
    /**
     * Връща броя на файловете в съответната папка
     *
     * @param doc_Folders $folderId - id' то на папката, за която търсим
     *
     * @return int $count - Броя файловете
     */
    public static function getCountInFolder($folderId = null)
    {
        // Ако не е подадено $folderId, използваме id' то на последно активната папка
        $folderId = ($folderId) ? ($folderId) : mode::get('lastfolderId');
        
        // Ако все още няма папка, връщаме 0
        if (!$folderId) {
            
            return 0;
        }
        
        // Вземаме броя на файловете в папката
        $count = static::count("#folderId = '{$folderId}'");
        
        return $count;
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид.
     *
     * @param core_Manager $mvc
     * @param stdClass     $row Това ще се покаже
     * @param stdClass     $rec Това е записа в машинно представяне
     */
    public static function on_AfterRecToVerbal($mvc, $row, $rec)
    {
        $url = null;
        $doc = null;
        $attr = array();
        if (!empty($rec->containerId)) {
            try {
                // Документа
                $doc = doc_Containers::getDocument($rec->containerId);
                
                // Полетата на документа във вербален вид
                $docRow = $doc->getDocumentRow();
                
                // Атрибутеите на линка
                $attr['title'] = '|*' . $docRow->title;
                
                // Документа да е линк към single' а на документа
                $row->threadId = $doc->getLink(35, $attr);
            } catch (ErrorException $e) {
                // Не се прави нищо
            }
            
            try {
                // id' то на контейнера на пъривя документ
                $firstContainerId = !empty($rec->threadId) ? doc_Threads::fetchField($rec->threadId, 'firstContainerId') : null;
                if ($firstContainerId != $rec->containerId) {
                    
                    // Първия документ в нишката
                    $docProxy = doc_Containers::getDocument($firstContainerId);
                    
                    // Полетата на документа във вербален вид
                    $docProxyRow = $docProxy->getDocumentRow();
                    
                    // Атрибутеите на линка
                    $attr['title'] = 'Първи документ|*: ' . $docProxyRow->title;
                    
                    // Темата да е линк към single' а на първиа документ документа
                    $firstContainerLink = $docProxy->getLink(35, $attr);
                    $row->threadId = $row->threadId . ' « ' . $firstContainerLink;
                }
            } catch (ErrorException $e) {
                // Не се прави нищо
            }
            
            if ($doc) {
                $fRec = fileman::fetchByFh($rec->fileHnd);
                if ($doc && $fRec && fileman::haveRightFor('single', $fRec) && $doc->haveRightFor('single')) {
                    $url = array($doc, 'viewFile', $rec->containerId, 'fh' => $fRec->fileHnd);
                }
            }
        }
        
        // Името на файла да е линк към сингъл изгледа му
        $row->fileHnd = fileman_Files::getLink($rec->fileHnd, null, $url);
    }
    
    
    /**
     * Променяме folderId на папката
     *
     * @param object $cRec - Запис от doc_Containers
     */
    public static function updateRec($cRec)
    {
        // Ако няма containerId не се прави нищо
        if (!is_object($cRec) || empty($cRec->id) || empty($cRec->folderId)) {
            
            return ;
        }
        
        // Вземаем всички записи от модела от съответния контейнер
        $query = static::getQuery();
        $query->where("#containerId = '{$cRec->id}'");
        
        // Обхождаме всички записи
        while ($rec = $query->fetch()) {
            
            // Ако се е променило id' то на папката
            if ($rec->folderId != $cRec->folderId) {
                
                $rec->folderId = $cRec->folderId;
                
                static::save($rec, 'folderId');
            }
        }
    }
}
