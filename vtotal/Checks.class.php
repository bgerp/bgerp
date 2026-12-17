<?php


/**
 * Проверки на файлови данни във VirusTotal.
 *
 * @category  bgerp
 * @package   vtotal
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 */
class vtotal_Checks extends core_Master
{
    /**
     * Заглавие
     */
    public $title = 'Проверки във VirusTotal';
    
    
    /**
     * Кой има право да чете?
     */
    public $canRead = 'debug, admin';
    
    
    /**
     * Кой има право да променя?
     */
    public $canEdit = 'no_one';
    
    
    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'no_one';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'debug, admin';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'debug, admin';
    
    
    /**
     * Кой може да го види?
     */
    public $canView = 'debug, admin';
    
    
    /**
     * Кой може да го изтрие?
     */
    public $canDelete = 'debug, admin';
    
    
    /**
     * @var string Url нужно на VirusTotal за Api-то
     */
    private static $VTScanUrl = 'https://www.virustotal.com/vtapi/v2/file/report';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, plg_Sorting';
    
    
    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('firstCheck', 'datetime(format=smartTime)', 'caption=Последно от вирус тотал');
        $this->FLD('lastCheck', 'datetime(format=smartTime)', 'caption=Последно проверяване от системата');
        $this->FLD('filemanDataId', 'key(mvc=fileman_Data,select=id)', 'caption=Файл');
        $this->FLD('md5', 'varchar', 'caption=Хеш на съответния файл, silent');
        $this->FLD('timesScanned', 'int', 'caption=Пъти сканиран този файл, notNull, value=0, oldFieldName=timesScaned');
        $this->FLD('rateByVT', 'varchar(8)', 'caption=Опасност');

        $this->setDbIndex('timesScanned');
        $this->setDbIndex('createdOn');
        $this->setDbUnique('filemanDataId');
    }
    
    
    /** Проверената версия може вече да не е текуща за никой файл. */
    protected static function on_AfterSave($mvc, &$id, $rec, $fields = null)
    {
        if (!$id || ($fields && !isset(arr::make($fields, true)['rateByVT']))) {

            return;
        }
        $check = self::fetch((int) $id, 'filemanDataId,rateByVT', false);
        $rateByVT = (string) ($check->rateByVT ?? '');

        // Без присъда от VirusTotal (напр. при проверка с Avast) оценката на файловете не се пипа
        if (strpos($rateByVT, '|') === false) {

            return;
        }
        $rate = fileman_FileSafety::vtRate($rateByVT);
        if ($rate > 0) {
            fileman_FileSafety::markData($check->filemanDataId ?? null, $rate);
        } else {
            fileman_FileSafety::recheckData($check->filemanDataId ?? null);
        }
    }


    /** Отблокираната присъда се пази с „!“ отпред. */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec)
    {
        $rate = (string) ($rec->rateByVT ?? '');
        if (substr($rate, 0, 1) === '!') {
            $row->rateByVT = core_Type::escape(substr($rate, 1)) . ' ' . tr('(отблокиран)');
        }
    }


    public function act_manualCheck()
    {
        $this->requireRightFor('admin, debug');
        
        $md5 = Request::get('md5');
        $query = fileman_Files::getQuery();
        $query->where(array("#fileHnd = '[#1#]'", Request::get('fileHnd')));
        $query->limit(1);
        $rec = $query->fetch();
        $this->putNewFileForCheck($rec, $md5);
        
        // Форсираме сканирането на файла по крон, ако вече е бил сканиран
        $cRec = $this->fetch(array("#filemanDataId = '[#1#]'", $rec->dataId));
        if ($cRec) {
            $maxScanLimit = vtotal_Setup::get('MAX_SCAN_OF_FILE');
            $sArr = array();
            if ($maxScanLimit && $cRec->timesScanned && ($cRec->timesScanned >= $maxScanLimit)) {
                $cRec->timesScanned = $maxScanLimit - 1;
                $sArr['timesScanned'] = 'timesScanned';
            }
            
            if (isset($cRec->lastCheck)) {
                $cRec->lastCheck = null;
                $sArr['lastCheck'] = 'lastCheck';
            }
            
            if (!empty($sArr)) {
                $this->save($cRec, $sArr);
            }
        }
        
        return new Redirect(array('vtotal_Checks', null, 'md5' => $md5));
    }
    
    
    /**
     *
     *
     * @param string $VTResult обект от тип stdClass VirusTotalRespone
     *
     * @return type_Percent колко опасен е съответния файл
     */
    public function getDangerRate($VTResult)
    {
        return fileman_FileSafety::vtRate(($VTResult->positives ?? 0) . '|' . ($VTResult->total ?? 0));
    }
    
    
    /**
     * Проверява дали Avast е инсталиран на работната машината
     *
     * @return bool
     */
    public static function isAvastInstalled()
    {
        $inst = cls::get('vtotal_Setup');
        $isInstalled = $inst->checkConfig();
        
        if (is_null($isInstalled)) {
            
            return true;
        }
        
        return false;
    }
    
    
    /**
     *
     *
     * @param string $path Път до файла, който трябва да се сканира
     *
     * @return int Краен резултар дали е опасен.
     *             1 -> да опасен е
     *             0 -> не е опасе
     */
    public function AvastSingleFileScan($path)
    {
        expect(is_file($path));
        $path = escapeshellarg($path);
        $command = escapeshellcmd(vtotal_Setup::get('AVAST_COMMAND') . ' ' . $path);
        $output = exec($command, $output, $code);
        
        preg_match("/(?'file'.+?)\[(?'result'.+?)\]/", $output, $matches);
        
        return !empty($matches[0]) ? 1 : 0;
    }
    
    
    /**
     *
     *
     * @param string $md5Hash Хеш за проверка на файл през VirusTotal MD5
     * @param array|null $diagnostics HTTP, cURL и JSON диагностика
     *
     * @return mixed
     *               При неуспешно повикване връща int respone_code
     *               При успешно повикване връща stdClass Обект от VirusTotal отговор
     */
    public static function VTGetReport($md5Hash, &$diagnostics = null)
    {
        $post = array(
            'resource' => $md5Hash,
            'apikey' => vtotal_Setup::get('API_KEY'),
        );
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, self::$VTScanUrl);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        $responce = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $diagnostics = array(
            'httpCode' => $httpCode,
            'curlErrno' => curl_errno($ch),
            'curlError' => curl_error($ch),
        );
        curl_close($ch);
        
        // API v2 връща HTTP 204 при изчерпана квота.
        if ($httpCode == '204' || $httpCode == '429') {
            
            return (object) array(
                'response_code' => -3
            );
        } elseif ($httpCode == '403') {
            
            return (object) array(
                'response_code' => -1
            );
        }
        
        $result = json_decode((string) $responce);
        $diagnostics['jsonError'] = json_last_error_msg();
        $body = (string) $responce;
        if (!empty($post['apikey'])) {
            $body = str_replace($post['apikey'], '[redacted]', $body);
            $diagnostics['curlError'] = str_replace($post['apikey'], '[redacted]', $diagnostics['curlError']);
        }
        $diagnostics['body'] = substr($body, 0, 1000);

        return $result;
    }
    
    
    /**
     *
     *
     * @param stdClass    $fRec
     * @param string      $md5
     * @param string|null $counter
     */
    public function putNewFileForCheck(&$fRec, $md5, &$counter = null)
    {
        $checkFile = (object) array('filemanDataId' => $fRec->dataId,
            'firstCheck' => null, 'lastCheck' => null, 'md5' => $md5, 'timesScanned' => 0);
        $result = $this->save($checkFile, null, 'IGNORE');
        if (!$result) {
            $cRec = $this->fetch(array('#filemanDataId = [#1#]', (int) ($fRec->dataId ?? 0)));
            $fRec->dangerRate = fileman_FileSafety::vtRate($cRec->rateByVT ?? '');
            fileman_Files::save($fRec, 'dangerRate');
        } else {
            $counter++;
        }
    }
    
    
    /**
     *
     *
     * @return array
     */
    protected static function getDangerExtension()
    {
        static $extensionsArr = array();
        
        if (empty($extensionsArr)) {
            $extensionStr = mb_strtolower(vtotal_Setup::get('DANGER_EXTENSIONS'));
            $extensionsArr = arr::make($extensionStr, true);
        }
        
        return $extensionsArr;
    }
    
    
    /**
     * Функция по крон, която проверява по 4 файла взети от fileman_Files и
     * ги поставя в този модел за инспекция
     */
    public function cron_MoveFilesFromFilemanLog()
    {
        $dangerExtensionsArr = $this->getDangerExtension();
        
        $archiveExtensions = array(
            'ZIP', 'RAR', 'GZIP', '7Z', 'GZ', 'ISO'
        );
        
        $query = fileman_Files::getQuery();
        $query->where('#dangerRate IS NULL');
        $query->orderBy('#createdOn', 'DESC');
        $query->limit(300);
        
        $counter = 0;
        
        while ($rec = $query->fetch()) {
            if ($counter == vtotal_Setup::get('NUMBER_OF_ITEMS_TO_SCAN_BY_VIRUSTOTAL')) {
                break;
            }
            
            if (!$rec->dataId) {
                $rec->dangerRate = 0;
                fileman_Files::save($rec, 'dangerRate');
                continue;
            }
            
            $extension = pathinfo($rec->name, PATHINFO_EXTENSION);
            
            if (in_array(strtoupper($extension), $archiveExtensions)) {
                $fileHnd = $rec->fileHnd;
                $fRec = fileman_Files::fetchByFh($fileHnd);
                
                // throw fileman_Exception - ако размера е над допустимия за обработка,
                // трябва да го прихванеш
                try {
                    $archivInst = fileman_webdrv_Archive::getArchiveInst($fRec);
                } catch (fileman_Exception $e) {
                    // Проверка във VT
                    $vtotalFilemanDataObject = fileman_Data::fetch($rec->dataId);
                    $this->putNewFileForCheck($rec, $vtotalFilemanDataObject->md5, $counter);
                    continue;
                }
                
                try {
                    $entriesArr = $archivInst->getEntries();
                } catch (ErrorException $e) {
                    self::logWarning("Грешка при обработка на архив - {$fRec->dataId}: " . $e->getMessage());
                    
                    // Проверка във VT
                    $vtotalFilemanDataObject = fileman_Data::fetch($rec->dataId);
                    $this->putNewFileForCheck($rec, $vtotalFilemanDataObject->md5, $counter);
                    continue;
                }
                
                $archiveHaveExt = false;
                
                foreach ($entriesArr as $entry) {
                    $size = $entry->getSize();
                    
                    if (!$size) {
                        continue;
                    }
                    
                    // Гледаме размера след разархивиране да не е много голям
                    // Защита от "бомби" - от препълване на сървъра
                    if ($size > archive_Setup::get('MAX_LEN')) {
                        continue;
                    }
                    
                    $path = $entry->getPath();
                    
                    $ext = pathinfo($path, PATHINFO_EXTENSION);
                    
                    if (!$ext) {
                        continue;
                    }
                    
                    // Проверка на разширението дали е от сканируемите
                    if (empty($dangerExtensionsArr[mb_strtolower($ext)])) {
                        continue;
                    }
                    
                    $archiveHaveExt = true;
                    
                    // След като открием файла който ще пратим към VT
                    try {
                        $extractedPath = $archivInst->extractEntry($path);
                    } catch (ErrorException $e) {
                        $archiveHaveExt = false;
                        continue;
                    }
                    
                    if (!is_file($extractedPath)) {
                        $archiveHaveExt = false;
                        continue;
                    }
                    
                    $md5 = @md5_file($extractedPath);
                    
                    if (!$md5) {
                        $archiveHaveExt = false;
                        continue;
                    }
                    
                    // Проверка във VT
                    $this->putNewFileForCheck($rec, $md5, $counter);
                    break;
                }
                
                if (!$archiveHaveExt) {
                    $vtotalFilemanDataObject = fileman_Data::fetch($rec->dataId);
                    $this->putNewFileForCheck($rec, $vtotalFilemanDataObject->md5, $counter);
                }
                
                // Изтриваме временната директория за съхранение на архива.
                $archivInst->deleteTempPath();
            } elseif (empty($dangerExtensionsArr[mb_strtolower($extension)])) {
                $cRec = $this->fetch(array('#filemanDataId = [#1#]', (int) ($rec->dataId ?? 0)));
                
                if ($cRec) {
                    $rec->dangerRate = fileman_FileSafety::vtRate($cRec->rateByVT ?? '');
                    fileman_Files::save($rec, 'dangerRate');
                } else {
                    $rec->dangerRate = 0;
                    
                    $fQuery = fileman_Files::getQuery();
                    $fQuery->where("#dataId = {$rec->dataId}");
                    
                    while ($fRec = $fQuery->fetch()) {
                        $extensionFRec = pathinfo($fRec->name, PATHINFO_EXTENSION);
                        if (!isset($fRec->dangerRate) && empty($dangerExtensionsArr[mb_strtolower($extensionFRec)])) {
                            $fRec->dangerRate = 0;
                            fileman_Files::save($fRec, 'dangerRate');
                        }
                    }
                }
            } elseif ($rec->dangerRate == null) {
                $vtotalFilemanDataObject = fileman_Data::fetch($rec->dataId);
                $this->putNewFileForCheck($rec, $vtotalFilemanDataObject->md5, $counter);
            }
        }
    }
    
    
    /**
     * Функция по крон, която врема запосите от този модел и
     * прави определени функции според техния вид
     */
    public function cron_VTCheck()
    {
        $dangerExtensionsArr = $this->getDangerExtension();
        
        $now = dt::now();
        $query = self::getQuery();
        $query->where('#lastCheck IS NULL');
        $query->orWhere('ADDDATE(#lastCheck, INTERVAL ' . vtotal_Setup::get('BETWEEN_TIME_SCANS') . " SECOND) < '{$now}'");
        $query->orderBy('#createdOn', 'DESC');
        $query->limit(vtotal_Setup::get('NUMBER_OF_ITEMS_TO_SCAN_BY_VIRUSTOTAL'));
        
        $maxScanLimit = vtotal_Setup::get('MAX_SCAN_OF_FILE');
        
        if ($maxScanLimit > 0) {
            $query->where(array("#timesScanned < '[#1#]'", $maxScanLimit));
        }

        $maxDate = vtotal_Setup::get('BETWEEN_TIME_SCANS');
        $maxDate *= $maxScanLimit;
        $maxDate = max($maxDate, 6 * core_DateTime::SECONDS_IN_MONTH);

        if ($maxDate) {
            $query->where(array("#createdOn >= '[#1#]'", core_DateTime::subtractSecs($maxDate)));
        }

        $isAvastInstalled = $this->isAvastInstalled();
        
        while ($rec = $query->fetch()) {
            $result = self::VTGetReport($rec->md5, $diagnostics);
            $error = null;
            $errorType = 'warning';
            
            if (!is_object($result) || !isset($result->response_code)) {
                $error = 'Няма валиден отговор от VirusTotal (' . gettype($result) . '): ' .
                    json_encode($diagnostics, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            } elseif ($result->response_code == -1) {
                $error = '|*403: |Нямате права за достъп, моля прегледайте API ключа за VirusTotal';
                $errorType = 'err';
            } elseif ($result->response_code == -3) {
                $error = ($diagnostics['httpCode'] ?? 429) . ': Достигнат лимит на заявките към VirusTotal';
                $errorType = 'notice';
            }

            if ($error !== null) {
                // Обединяваме повторенията в рамките на час; нов запис поне веднъж дневно.
                log_System::add(get_called_class(), $error, $rec->id ?? null, $errorType, 10, 3600, 86400);

                break;
            }

            if ($result->response_code == 0) {
                $rec->timesScanned = $rec->timesScanned + 1;
                
                if ($isAvastInstalled) {
                    $dQuery = fileman_Data::getQuery();
                    $dRec = $dQuery->fetch($rec->filemanDataId);
                    $dangerRate = $this->AvastSingleFileScan($dRec->path);
                    fileman_FileSafety::markData($rec->filemanDataId ?? null, $dangerRate);
                    
                    $fsQuery = fileman_Files::getQuery();
                    $fsQuery->where("#dataId = {$rec->filemanDataId}");
                    
                    while ($fRec = $fsQuery->fetch()) {
                        $fRec->dangerRate = $dangerRate;
                        fileman_Files::save($fRec, 'dangerRate');
                    }
                } else {
                    if ($maxScanLimit && ($rec->timesScanned >= $maxScanLimit)) {
                        $fQuery = fileman_Files::getQuery();
                        $fQuery->where("#dataId = {$rec->filemanDataId}");
                        while ($fRec = $fQuery->fetch()) {
                            $fRec->dangerRate = -1;
                            fileman_Files::save($fRec, 'dangerRate');
                        }
                    }
                }
                $rec->lastCheck = dt::now();
                $this->save($rec);
            } elseif ($result->response_code == 1) {
                $rateByVT = ($result->positives ?? 0) . '|' . ($result->total ?? 0);

                // Отблокираното от администратор остава, докато няма нови засичания
                $oldRate = (string) ($rec->rateByVT ?? '');
                if (substr($oldRate, 0, 1) === '!' && (int) ($result->positives ?? 0) <= (int) substr($oldRate, 1)) {
                    $rateByVT = '!' . $rateByVT;
                }
                $dangerRate = fileman_FileSafety::vtRate($rateByVT);

                $rec->timesScanned = $rec->timesScanned + 1;
                $rec->firstCheck = $result->scan_date;
                $rec->lastCheck = dt::now();
                $rec->rateByVT = $rateByVT;
                $this->save($rec);

                $fsQuery = fileman_Files::getQuery();
                $fsQuery->where("#dataId = {$rec->filemanDataId}");

                if ($dangerRate > 0) {
                    fileman_Data::logNotice('Файл с вирус', $rec->filemanDataId);
                }
                
                while ($fRec = $fsQuery->fetch()) {
                    $fRec->dangerRate = $dangerRate;
                    fileman_Files::save($fRec, 'dangerRate');

                    if ($dangerRate > 0) {
                        fileman_Files::logNotice('Файл с вирус', $fRec->id);
                        
                        $extensionFRec = mb_strtolower(pathinfo($fRec->name, PATHINFO_EXTENSION));
                        
                        if (empty($dangerExtensionsArr[$extensionFRec])) {
                            $dangerExtensionsArr[$extensionFRec] = $extensionFRec;
                            
                            core_Packs::setConfig('vtotal', array('VTOTAL_DANGER_EXTENSIONS' => implode(',', $dangerExtensionsArr)));
                        }
                        
                        // Автоматично оттегляне на имейлите с вируси
                        $eQuery = email_Incomings::getQuery();
                        $eQuery->where("#routeBy = 'country'");
                        $eQuery->orWhere("#routeBy = 'toBox'");
                        $eQuery->orWhere("#routeBy = 'fromTo'");
                        $eQuery->where("#state != 'rejected'");
                        $eQuery->where(array("#emlFile = '[#1#]'", $fRec->id));
                        $eQuery->orWhere(array("#htmlFile = '[#1#]'", $fRec->id));
                        $eQuery->orLike('files', '|' . $fRec->id . '|');
                        
                        while ($eRec = $eQuery->fetch()) {
                            if ($eRec->routeBy == 'fromTo' && $eRec->folderId) {
                                $coverClass = doc_Folders::getCover($eRec->folderId);
                                
                                // Ако ще се рутира към пощенска кутия или проект
                                if ($coverClass) {
                                    if ((!$coverClass->instance instanceof email_Inboxes) && (!$coverClass->instance instanceof doc_UnsortedFolders)) {
                                        continue;
                                    }
                                }
                            }
                            
                            if (email_Incomings::reject($eRec)) {
                                if ($eRec->threadId) {
                                    $tRec = doc_Threads::fetch($eRec->threadId);
                                }
                                
                                // Ако оттегляме първия документ в нишка, то оттегляме цялата нишка
                                if ($tRec->firstContainerId == $eRec->containerId) {
                                    doc_Threads::rejectThread($eRec->threadId);
                                    
                                    doc_Threads::logWrite('Оттегляне на нишка с вирусусен имейл', $tRec->id);
                                    doc_Threads::logNotice('Оттегляне на нишка с вирусусен имейл', $tRec->id);
                                } else {
                                    email_Incomings::logWrite('Оттегляне на имейл с вирус', $eRec->id);
                                }
                                
                                email_Incomings::logNotice('Оттегляне на имейл с вирус', $eRec->id);
                            }
                        }
                    }
                }
            }
        }
    }
    
    
    /**
     * Добавя филтър към перата
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    protected static function on_AfterPrepareListFilter($mvc, $data)
    {
        $data->listFilter->input(null, 'silent');
        
        if (!empty($data->listFilter->rec->md5)) {
            $data->query->where(array("#md5 = '[#1#]'", $data->listFilter->rec->md5));
        }
        
        $data->query->orderBy('lastCheck', 'DESC');
    }
}
