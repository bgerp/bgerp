<?php


/**
 * Информация за всички файлове във fileman_Files
 *
 * @category  vendors
 * @package   fileman
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fileman_Indexes extends core_Manager
{
    /**
     * Заглавие на таблицата
     */
    public $title = 'Информация за файловете';
    
    
    /**
     * Кой има право да чете?
     */
    public $canRead = 'ceo';
    
    
    /**
     * Кой има право да променя?
     */
    public $canEdit = 'no_one';
    
    
    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'no_one';
    
    
    /**
     * Кой има право да го види?
     */
    public $canView = 'admin';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'admin, debug';
    
    
    /**
     * Необходими роли за оттегляне на документа
     */
    public $canReject = 'no_one';
    
    
    /**
     * Кой има право да го изтрие?
     */
    public $canDelete = 'no_one';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'fileman_Wrapper, plg_RowTools2, plg_Created';
    
    
    public $interfaces = 'fileman_ProcessIntf';
    

    /**
     * На участъци от по колко записа да се бекъпва?
     */
    public $backupMaxRows = 50000;
    
    
    /**
     * Кои полета да определят рзличността при backup
     */
    public $backupDiffFields = 'createdOn';
    
    /**
     * Масив с разширенията и минималните размери, на които ще се пускат обработки за OCR, при генериране на ключови думи
     */
    public static $ocrIndexArr = array('jpg' => 10000, 'jpeg' => 10000, 'png' => 10000, 'bmp' => 50000, 'tif' => 20000, 'tiff' => 20000, 'pdf' => 20000);
    
    
    /**
     * Максимален размер на файлове, на които ще се пуска OCR
     */
    public static $ocrMax = 20000000;
    
    
    /**
     * Масив с кофи, които да не се индексират
     */
    protected static $ignoreBucketsForIndex = array('archive' => '*', 'fileIndex' => '*', 'Email' => 'eml,html');
    
    
    /**
     * Дали за този модел ще се прави репликация на SQL заявките
     */
    public $doReplication = false;
    
    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('dataId', 'key(mvc=fileman_Data)', 'caption=Файл,notNull');
        $this->FLD('type', 'varchar(32)', 'caption=Тип');
        $this->FLD('content', 'blob(1000000)', 'caption=Съдържание');

        $this->setDbUnique('dataId,type');
    }
    
    
    /**
     * Подготвя данните за информацията за файла
     */
    public static function prepare_(&$data, $fh)
    {
        // Записи за текущия файл
        $data->fRec = fileman_Files::fetchByFh($fh);
        $data->tabs = array();
        if (empty($data->fRec)) {

            return;
        }
        $reason = fileman_FileSafety::reason($data->fRec);
        if ($reason) {
            $title = $reason === 'missing_data' ? 'Липсват данни за файла' : 'Засечен е риск от вирус';
            $notice = new ET('<div class="fileman-safety" role="alert"><strong>[#1#]</strong>[#2#]</div>',
                tr($title), tr('Автоматичната обработка и прегледът са спрени.'));
            $notice->push('fileman/css/safety.css', 'CSS');
            $data->tabs['safety'] = (object) array('title' => 'Безопасност', 'order' => 1, 'html' => $notice);

            return;
        }
        
        // Разширението на файла
        $ext = fileman_Files::getExt($data->fRec->name);
        
        // Вземаме уеб-драйверите за това файлово разширение
        $webdrvArr = self::getDriver($ext, $data->fRec->name);

        // Обикаляме всички открити драйвери
        foreach ($webdrvArr as $drv) {
            
            // Стартираме процеса за извличане на данни
            $drv->startProcessing($data->fRec);
            
            // Комбиниране всички открити табове
            $data->tabs = arr::combine($data->tabs, $drv->getTabs($data->fRec));
        }
    }
    
    
    /**
     * Рендира информацията за файла
     */
    public static function render_($data)
    {
        // Масив с всички табове
        $tabsArr = $data->tabs ?? array();
        
        if (!countR($tabsArr)) {
            
            return false;
        }
        if (isset($tabsArr['safety']) && countR($tabsArr) === 1) {

            return $tabsArr['safety']->html;
        }
        
        if (empty($data->fhName)) {
            $data->fhName = 'id';
        }
        
        // Подреждаме масивити според order
        $tabsArr = static::orderTabs($tabsArr);
        $selectedTab = $data->currentTab ?? null;
        
        // Самостоятелната страница показва файла, ако има изглед
        if (!empty($data->bodyOnly) && empty($tabsArr[$selectedTab]) && !empty($tabsArr['preview'])) {
            $selectedTab = 'preview';
        }
        
        // Ако е избран някой таб
        if (!empty($tabsArr[$selectedTab])) {

            // Задаваме той да е текущия
            $currentTab = $selectedTab;
        } elseif (!empty($tabsArr['__defaultTab']->name) && !empty($tabsArr[$tabsArr['__defaultTab']->name])) {
            
            // Ако не е избран таб, избираме таба по подразбиране зададен от класа
            $currentTab = $tabsArr['__defaultTab']->name;
        } else {
            unset($tabsArr['__defaultTab']);
            
            // Ако нито едно от двете не сработи, вземаме първия таб
            $currentTab = key($tabsArr);
        }
        
        // Създаваме рендер на табове
        $tabs = cls::get('core_Tabs', array('htmlClass' => 'alphabet'));
        $body = '';
        
        // Обикаляме всички табове
        foreach ($tabsArr as $name => $rec) {
            
            // Ако не е таб
            if (strpos($name, '__') === 0) {
                continue;
            }
            
            if (!empty($data->localUrl)) {
                $urlArr = core_App::parseLocalUrl($data->localUrl);
                $urlArr['currentTab'] = $name;
                $urlArr['#'] = 'fileDetail';
            } else {
                $fileHnd = $data->rec->fileHnd ?? ($data->fRec->fileHnd ?? null);
                $urlArr = array($data->fhName => $fileHnd, 'currentTab' => $name, '#' => 'fileDetail');

                if (!empty($data->retUrl)) {
                    $urlArr['ret_url'] = $data->retUrl;
                }
            }
            
            // Ако е текущия таб таб
            if ($name == $currentTab) {
                $tabs->TAB($name, $rec->title, $urlArr);
                
                // Вземаме съдържанеито на тялот
                $body = $rec->html;
            } else {
                
                // Създаваме таб
                $tabs->TAB($name, $rec->title, $urlArr);
            }
        }
        
        // Рендираме съдържанието на таба
        $tpl = !empty($data->bodyOnly) ? new ET('[#1#]', $body) : $tabs->renderHtml($body, $currentTab);
        
        // Ако има подаден шаблон
        if (!empty($tabsArr[$currentTab]->tpl)) {
            
            // Добавяме чакащите елементи от шаблона
            $tpl->processContent($tabsArr[$currentTab]->tpl); // TODO вероятно ще се промени
        }
        
        return $tpl;
    }
    
    
    /**
     * Връща масив от инстанции на уеб-драйвери за съответното разширение
     * Първоначалните уеб-драйвери на файловете се намират в директорията 'fileman_webdrv'
     *
     * @param string      $ext
     * @param NULL|string $fName
     * @param array       $pathArr
     *
     * @return array
     */
    public static function getDriver_($ext, $fName = null, $pathArr = array('fileman_webdrv'))
    {
        // Разширението на файла
        $ext = strtolower($ext);
        
        
        // Масив с инстанциите на всички драйвери, които отговарят за съответното разширение
        $res = array();

        if($ext) {
             
            // Обхождаме масива с пътищата
            foreach ($pathArr as $path) {
                
                // Към пътя добавяме разширението за да получим драйвера
                $className = $path . '_' . $ext;
                
                // Ако има такъв клас
                if (cls::load($className, true)) {
                    
                    // Записваме инстанцията му
                    $res[] = cls::get($className);
                }
            }
        }

        // Ако не може да се намери нито един драйвер
        if (countR($res) == 0) {
            
            // Създаваме инстанция на прародителя на драйверите
            $res[] = cls::get('fileman_webdrv_Generic');
        }
        
        // Връщаме масива
        return $res;
    }
    
    
    /**
     * Връща десериализараната информация за съответния файл и съответния тип
     *
     * @param string $fileHnd - Манипулатор на файла
     * @param string      $type    - Типа на файла
     *
     * @return mixed $content - Десериализирания стринг
     */
    public static function getInfoContentByFh($fileHnd, $type)
    {
        // Записите за файла
        $fRec = fileman_Files::fetchByFh($fileHnd);
        
        // Вземаме разширението на файла, от името му
        $ext = fileman_Files::getExt($fRec->name);
        
        // Масив с всички драйвери
        $drivers = static::getDriver($ext, $fRec->name);
        
        // Обхождаме намерените драйверо
        foreach ($drivers as $driver) {
            
            // Проверяваме дали имат съответния метод
            if (method_exists($driver, 'getInfoContentByFh')) {
                
                // Вземамем съдържанието
                $content = $driver::getInfoContentByFh($fileHnd, $type);
                
                // Ако открием съдържание, връщаме него
                if ($content !== false) {
                    
                    return $content;
                }
            }
        }
        
        // Вземаме текстовата част за съответното $dataId
        $rec = fileman_Indexes::fetch(array("#dataId = '[#1#]' AND #type = '[#2#]'", $fRec->dataId, $type), '*', false);
        
        // Ако няма такъв запис
        if (!$rec) {
            
            return false;
        }
        
        return static::decodeContent($rec->content);
    }
    
    
    /**
     * Декодираме подадения текст
     *
     * @param string $content - Текста, който да декодираме
     *
     * @return string $content - Променения текст
     */
    public static function decodeContent($content)
    {
        // Вземаме конфигурацията
        $conf = core_Packs::getConfig('fileman');
        
        // Променяме мемори лимита
        ini_set('memory_limit', $conf->FILEMAN_DRIVER_MAX_ALLOWED_MEMORY_CONTENT);
        
        // Декодваме
        $content = base64_decode($content);
        
        // Декомпресираме
        $content = gzuncompress($content);
        
        // Десериализираме съдържанието
        $content = unserialize($content);
        
        return $content;
    }
    
    
    /**
     * Подреждане на табовете в зависимост от order
     */
    public static function orderTabs($tabsArr)
    {
        // Подреждаме масива
        core_Array::sortObjects($tabsArr);
        
        return $tabsArr;
    }
    
    
    /**
     * Проверява дали файла е заключен или записан в БД
     *
     * @param array $params - Масив с допълнителни променливи
     * @param bool  $trim
     *
     * @return bool - Връща TRUE ако файла е заключен или има запис в БД
     *
     * @access protected
     */
    public static function isProcessStarted($params, $trim = false)
    {
        // Ако няма lockId
        if (empty($params['lockId'])) {
            $params['lockId'] = fileman_webdrv_Generic::getLockId($params['type'], $params['dataId'] ?? null);
        }
        
        // Ако процеса е заключен
        if (core_Locks::isLocked($params['lockId'])) {
            
            return true;
        }
        
        // Ако има такъв запис
        if (!empty($params['dataId']) && $rec = fileman_Indexes::fetch("#dataId = '{$params['dataId']}' AND #type = '{$params['type']}'")) {
            $conf = core_Packs::getConfig('fileman');
            
            // Времето след което ще се изтрият
            $time = time() - $conf->FILEMAN_WEBDRV_ERROR_CLEAN;
            
            // Съдържанието
            $content = fileman_Indexes::decodeContent($rec->content);
            
            // Ако в индекса е записана грешка
            if ((is_object($content) && $content->errorProc) && (dt::mysql2timestamp($rec->createdOn) < $time)) {
                
                // Изтрива съответния запис
                fileman_Indexes::delete($rec->id);
                
                // Връщаме FALSE, за да укажем, че няма запис
                return false;
            }
            
            // Ако е обект
            if (is_object($content)) {
                    
                    // Вземаме грешката
                $content = $content->errorProc;
            }
            
            // Ако е задедено да се провери съдържанието
            if (($trim) && (!trim($content))) {
                
                return false;
            }
            
            return true;
        }
        
        return false;
    }
    
    
    /**
     * Подготвяме content частта за по добър запис
     *
     * @param string $text - Текста, който да променяме
     *
     * @return string $text - Променения текст
     */
    public static function prepareContent($text)
    {
        // Вземаме конфигурацията
        $conf = core_Packs::getConfig('fileman');
        
        // Променяме мемори лимита
        ini_set('memory_limit', $conf->FILEMAN_DRIVER_MAX_ALLOWED_MEMORY_CONTENT);
        
        // Сериализираме
        $text = serialize($text);
        
        // Компресираме
        $text = gzcompress($text);
        
        // Енкодваме
        $text = base64_encode($text);
        
        return $text;
    }
    
    
    /**
     * Записваме подадени параметри в модела
     *
     * @param array $params - Подадените параметри
     *                      $params['dataId'] - key fileman_Data
     *                      $params['type'] - Типа на файла
     *                      $params['createdBy'] - Създадено от
     *                      $params['content'] - Съдържанието
     *
     */
    public static function saveContent($params)
    {
        $dataId = $params['dataId'] ?? null;
        if (!$dataId && !is_numeric($dataId)) {
            
            return ;
        }
        
        $content = $params['content'] ?? null;
        
        $rec = new stdClass();
        $rec->dataId = $dataId;
        $rec->type = $params['type'] ?? null;
        $rec->createdBy = $params['createdBy'] ?? null;
        $rec->content = static::prepareContent($content);
        
        $saveType = 'IGNORE';
        
        // Ако новата стойност не е грешка, презаписваме предишната
        if (!is_object($content)) {
            if (!empty($content)) {
                $saveType = 'REPLACE';
            } else {
                $fRec = self::fetch(array("#dataId = '[#1#]' AND #type = '[#2#]'", $rec->dataId, $rec->type));
                if (!$fRec || !static::decodeContent($fRec->content)) {
                    $saveType = 'REPLACE';
                }
            }
        }
        
        $saveId = static::save($rec, null, $saveType);
        
        return $saveId;
    }
    
    
    /**
     * Проверява дали има грешка. Ако има грешка, записваме грешката в БД.
     *
     * @param string $file   - Пътя до файла, който ще се проверява
     * @param array  $params - Други допълнителни параметри
     *
     * @return bool - Ако не открие грешка, връща FALSE
     */
    public static function haveErrors($file, $params)
    {
        // Ако е файл в директория
        if (strstr($file, '/')) {
            
            // Ако е валиден файл
            $isValid = is_file($file);
            
            if (($errFilePath = $params['errFilePath'] ?? null) && is_file($errFilePath)) {
                $errContent = @file_get_contents($errFilePath);
                
                $errContent = trim($errContent);
                
                // Записваме грешката в дебъг лога
                if ($errContent) {
                    $fileContent = '';
                    if ($isValid) {
                        $fileContent = @file_get_contents($file);
                        $fileContent = trim($fileContent);
                    }
                    
                    if (!$fileContent) {
                        if ($isValid) {
                            fileman_Indexes::logNotice($errContent);
                        } else {
                            fileman_Indexes::logWarning($errContent);
                        }
                    }
                }
            }
        } else {
            
            // Ако е манупулатор на файл
            $isValid = fileman_Files::fetchField("#fileHnd='{$file}'");
        }
        
        // Ако има файл
        if ($isValid) {
            
            return false;
        }
        
        // Създаваме запис за грешка
        static::createError($params);
        
        // Записваме грешката в лога
        static::createErrorLog($params['dataId'] ?? null, $params['type'] ?? '');
        
        return true;
    }
    
    
    /**
     * Записваме грешка в модела
     */
    public static function createError($params)
    {
        // Ако няма файл, записваме грешката
        $error = new stdClass();
        $error->errorProc = 'Възникна грешка при обработка.';
        
        // Текстовата част
        $params['content'] = $error;
        
        // Обновяваме данните за запис във fileman_Indexes
        $savedId = fileman_Indexes::saveContent($params);
    }
    
    
    /**
     * Записва в лога ако възникне греша при асинхронното обработване на даден файл
     *
     * @param fileman_Data $dataId - id' то на данните на файла
     * @param string       $type   - Типа на файла
     */
    public static function createErrorLog($dataId, $type)
    {
        if ($dataId) {
            fileman_Data::logWarning("Възникна грешка при обработката на файла 'dataId={$dataId}' към '{$type}'", $dataId);
        } else {
            wp("Възникна грешка при обработката на файла към '{$type}'");
            fileman_Data::logNotice("Възникна грешка при обработката на файла към '{$type}'");
        }
    }
    
    
    /**
     * Изтрива индекса за съответните данни
     *
     * @param fileman_Data $dataId - id' то на данните
     */
    public static function deleteIndexesForData($dataId)
    {
        if (!$dataId) {
            
            return ;
        }
        
        // Паролата е вход за обработката, а не генериран индекс.
        fileman_Indexes::delete(array("#dataId = '[#1#]' AND #type != 'password'", $dataId));
        
        fileman_Data::resetProcess($dataId);
    }
    
    
    /**
     * Регенериране на ключови думи и индексирани записи
     */
    public function act_Regenerate()
    {
        requireRole('admin');
        
        $retUrl = getRetUrl();
        
        // Вземаме празна форма
        $form = cls::get('core_Form');
        
        $form->FNC('rType', 'enum(all=Всички, indexes=Индекси, keywords=Ключови думи)', 'caption=На, input=input, mandatory');
        $form->FNC('rLimit', 'int(min=0)', 'caption=Ограничение, input=input');
        
        $form->input('rType, rLimit', true);
        
        $form->setDefault('rLimit', 1000);
        
        if ($form->isSubmitted()) {
            core_App::setTimeLimit(300);
            
            $type = $form->rec->rType;
            $limit = $form->rec->rLimit;
            
            $res = '';
            
            // Изтриваме индексите
            if ($type == 'all' || $type == 'indexes') {
                $iQuery = self::getQuery();
                $iQuery->where("#type != 'password'");
                $iQuery->orderBy('createdOn', 'DESC');
                if ($limit) {
                    $iQuery->limit($limit);
                }
                
                while ($iRec = $iQuery->fetch()) {
                    fileman_Data::resetProcess($iRec->dataId);
                    
                    self::delete($iRec->id);
                }
            }
            
            // Премахваме флага, че е обработен на ключовите думи
            if ($type == 'all' || $type == 'keywords') {
                $dQuery = fileman_Data::getQuery();
                $dQuery->where("#processed = 'yes'");
                
                $dQuery->orderBy('lastUse', 'DESC');
                $dQuery->orderBy('createdOn', 'DESC');
                
                if ($limit) {
                    $dQuery->limit($limit);
                }
                
                while ($dRec = $dQuery->fetch()) {
                    $dRec->processed = 'no';
                    fileman_Data::save($dRec, 'processed');
                }
            }
            
            return new Redirect($retUrl, 'Данните са добавени в списъка за регенерация по крон');
        }
        
        $form->title = 'Регенериране на ключови думи и индексирани записи';
        
        // Добавяме бутоните на формата
        $form->toolbar->addSbBtn('Регенериране', 'repair', 'ef_icon = img/16/hammer_screwdriver.png');
        $form->toolbar->addBtn('Отказ', $retUrl, 'ef_icon = img/16/close-red.png');
        
        return $this->renderWrapping($form->renderHtml());
    }
    
    
    /**
     * Пуска обработка на текстовата част и пълним ключовите думи
     *
     * @param stdClass $dRec
     * @param datetime $endOn
     *
     * @return bool
     */
    public function processFile($dRec, $endOn)
    {
        if (dt::now() >= $endOn) {
            
            return false;
        }
        
        // Намираме всички файлове
        $fQuery = fileman_Files::getQuery();
        $fQuery->where(array("#dataId = '[#1#]'", $dRec->id));
        $fQuery->orderBy('createdOn', 'DESC');
        
        // Имената на файловете да са в ключовите полета
        $fArr = array();
        $fNameStr = '';
        while ($fRec = $fQuery->fetch()) {
            // Да не се обработват опасните файлове
            if (!fileman_FileSafety::canProcess($fRec)) {

                return true;
            }

            $fArr[$fRec->fileHnd] = $fRec;
            $fNameStr .= $fRec->name . ' ';
        }
        
        // Правим обработка, докато намерим някоя съдържание на файл
        $extArr = array();
        $content = false;
        $break = false;
        
        $ignoreBucketIdArr = array();
        foreach (self::$ignoreBucketsForIndex as $bucketName => $ext) {
            $bucketId = fileman_Buckets::fetchByName($bucketName);
            $ignoreBucketIdArr[$bucketId] = arr::make($ext, true);
        }
        
        foreach ($fArr as $hnd => $fRec) {
            if (dt::now() >= $endOn) {
                $break = true;
                break;
            }
            
            if (!$fRec) {
                continue;
            }
            
            $fName = $fRec->name;
            
            if (!$fRec) {
                continue;
            }
            
            $ext = fileman_Files::getExt($fName);
            
            // Игнорираме файлове, не трябва да индексираме
            if ($fRec->bucketId && ($ignoreExtArr = $ignoreBucketIdArr[$fRec->bucketId] ?? null)) {
                if ($ignoreExtArr['*'] ?? null) {
                    continue;
                }

                if ($ignoreExtArr[$ext] ?? null) {
                    continue;
                }
            }
            
            // Няма нужда за същото разширение да се прави обработка
            if (!empty($extArr[$ext])) {
                continue;
            }
            $extArr[$ext] = $ext;
            
            // Ако от преди това е извличано текстовата част, използваме нея
            $content = self::getTextForIndex($hnd);
            if ($content === false || !trim($content)) {
                
                // Намираме драйвера
                $drvInst = self::getDrvForMethod($ext, 'extractText', $fName);

                $dId = fileman_webdrv_Generic::prepareLockId($fRec);

                if ($drvInst) {
                    try {
                        // Извличаме текстовата част от драйвера
                        $drvInst->extractText($fRec);
                    } catch (ErrorException $e) {
                        reportException($e);
                    }

                    // Заключваме процеса и изчакваме докато се отключи
                    $lockId = fileman_webdrv_Generic::getLockId('text', $dId);
                    while (core_Locks::isLocked($lockId)) {
                        if (dt::now() >= $endOn) {
                            $break = true;
                            break;
                        }
                        usleep(500000);
                    }
                }
                
                // Ако не може да се определи текстова част
                // И ако отговора на условията, извличаме текстовата част с OCR
                $content = self::getTextForIndex($hnd);
                $minSize = self::$ocrIndexArr[$ext] ?? null;
                
                $ocrText = fileman_Indexes::getInfoContentByFh($hnd, 'textOcr');
                if ($ocrText === false) {
                    if (($content === false || !trim($content)) && isset($minSize) && ($dRec->fileLen > $minSize) && ($dRec->fileLen < self::$ocrMax)) {
                        $filemanOcr = fileman_Setup::get('OCR');
                        
                        if (!$filemanOcr || !cls::load($filemanOcr, true)) {
                            continue;
                        }
                        
                        $intf = cls::getInterface('fileman_OCRIntf', $filemanOcr);
                        
                        if (!$intf) {
                            continue;
                        }
                        if (!$intf->canExtract($fRec)) {
                            continue;
                        }
                        if (!$intf->haveTextForOcr($fRec)) {
                            continue;
                        }
                        
                        try {
                            $intf->getTextByOcr($fRec);
                        } catch (ErrorException $e) {
                            reportException($e);
                        }
                        
                        // Изчакваме докато завърши обработката
                        $lockId = fileman_webdrv_Generic::getLockId('textOcr', $dId);
                        while (core_Locks::isLocked($lockId)) {
                            if (dt::now() >= $endOn) {
                                $break = true;
                                break;
                            }
                            usleep(500000);
                        }
                        
                        $content = self::getTextForIndex($hnd);
                        
                        fileman_Data::logDebug('OCR обработка на данни', $dRec->id);
                    }
                }
            }
            
            // Ако открием текстова част, спираме процеса
            if ($content !== false) {
                break;
            }
            
            if ($break) {
                break;
            }
        }
        
        if ($break) {
            
            return false;
        }
        
        if ($content === false) {
            $content = '';
        }
        
        $content = $fNameStr . $content;
        
        $dRec->searchKeywords = plg_Search::normalizeText($content);
        
        fileman_Data::logDebug('Добавени ключови думи към файлове с дължина ' . strlen($dRec->searchKeywords) . ' символа', $dRec->id);
        
        fileman_Data::save($dRec, 'searchKeywords');
        
        $break = false;
        $bGet = $hGet = $vGet = $mGet = false;

        foreach ($fArr as $hnd => $fRec) {
            if (dt::now() >= $endOn) {
                $break = true;
                break;
            }
            
            if (!$fRec) {
                continue;
            }
            
            $fName = $fRec->name;
            
            if (!$fRec) {
                continue;
            }


            $ext = fileman_Files::getExt($fName);
            
            if (!$bGet) {
                // Максимален размер за автоматично търсене на баркод
                if ($fRec->fileLen < fileman_Setup::get('MAX_BARCODE_AUTO_FIND')) {
                    $drvInst = self::getDrvForMethod($ext, 'canGetBarcodes', $fName);
                    if ($drvInst && $drvInst->canGetBarcodes()) {
                        try {
                            usleep(500000);
                            $drvInst->getBarcodes($fRec);
                            $bGet = true;
                        } catch (ErrorException $e) {
                            reportException($e);
                        }
                    }
                } else {
                    $bGet = true;
                }
            }
            
            if (!$hGet) {
                $drvInst = self::getDrvForMethod($ext, 'convertToHtml', $fName);
                if ($drvInst) {
                    try {
                        usleep(500000);
                        $drvInst->convertToHtml($fRec);
                        $hGet = true;
                    } catch (ErrorException $e) {
                        reportException($e);
                    }
                }
            }

            if (!$vGet) {
                $drvInst = self::getDrvForMethod($ext, 'startVideoConverting', $fName);
                if ($drvInst) {
                    try {
                        usleep(500000);
                        $drvInst->startVideoConverting($fRec);
                        $vGet = true;
                    } catch (ErrorException $e) {
                        reportException($e);
                    }
                }
            }

            // Извличане на съдържанието в markdown - само за поддържаните файлове
            if (!$mGet) {

                // Игнорираме файловете от кофите, които не трябва да се индексират
                $skipBucket = false;
                if ($fRec->bucketId && ($ignoreExtArr = $ignoreBucketIdArr[$fRec->bucketId] ?? null)) {
                    $skipBucket = !empty($ignoreExtArr['*']) || !empty($ignoreExtArr[$ext]);
                }

                if (!$skipBucket) {
                    $drvInst = self::getDrvForMethod($ext, 'extractMarkdown', $fName);
                    if ($drvInst) {
                        try {
                            usleep(500000);
                            $drvInst->extractMarkdown($fRec);
                            $mGet = true;
                        } catch (ErrorException $e) {
                            reportException($e);
                        }
                    }
                }
            }

            if ($hGet && $bGet && $vGet && $mGet) {
                break;
            }
        }
        
        if ($break) {
            
            return false;
        }
        
        return true;
    }
    
    
    /**
     *
     *
     * @param string      $ext
     * @param string      $methodName
     * @param string|NULL $fName
     *
     * @return FALSE|stdClass
     */
    protected static function getDrvForMethod($ext, $methodName, $fName = null)
    {
        $webdrvArr = self::getDriver($ext, $fName);
        
        $drvInst = false;
        
        if (empty($webdrvArr)) {
            
            return $drvInst;
        }
        
        foreach ($webdrvArr as $drv) {
            if (!$drv) {
                continue;
            }
            
            if (!method_exists($drv, $methodName)) {
                continue;
            }
            
            $drvInst = $drv;
            
            break;
        }
        
        return $drvInst;
    }
    
    
    /**
     *
     * @param string $fh
     * @param boolean $convertToUtf8
     *
     * @return FALSE|string
     */
    public static function getTextForIndex($fh, $convertToUtf8 = true)
    {
        $text = fileman_Indexes::getInfoContentByFh($fh, 'text');
        $textOcr = fileman_Indexes::getInfoContentByFh($fh, 'textOcr');
        
        $content = false;
        
        if ($text !== false && is_string($text)) {
            $content = $text;
        }
        
        if (is_string($textOcr) && (trim($textOcr) !== '' || $content === false)) {
            $content = $textOcr;
        }

        if ($convertToUtf8 && $content !== false) {
            $content = self::toUtf8($content);
        }

        return $content;
    }


    /**
     * Извлеченият текст в UTF-8. Правилният UTF-8 не се пипа: разпознаването бърка кодировката му
     * при малко специални знаци и ги губи („60–70“ -> „6070“)
     *
     * @param string $text
     *
     * @return string
     */
    protected static function toUtf8($text)
    {
        // 7-битовият текст може да е в кодировка като ISO-2022-JP
        if (i18n_Charset::is7Bit($text) || !preg_match('//u', $text)) {

            return i18n_Charset::convertToUtf8($text);
        }

        // Двойно кодираната кирилица също е валиден UTF-8, но трябва да се поправи
        $charset = i18n_Charset::detect($text);
        $doubleEncoded = array('ISO-8859-1|CP1251', 'CP819|866', 'CP1251_REP_UTF8', 'CP1252_REP_UTF8', 'ISO-8859-1_REP_UTF8');
        if (in_array($charset, $doubleEncoded, true)) {
            $text = i18n_Charset::iconv($text, $charset, 'UTF-8//IGNORE');
        }

        return $text;
    }


    /**
     * Връща извлеченото съдържание на файла в markdown
     *
     * @param string  $fh
     * @param boolean $convertToUtf8
     *
     * @return FALSE|string
     */
    public static function getMarkdownForIndex($fh, $convertToUtf8 = true)
    {
        $content = fileman_Indexes::getInfoContentByFh($fh, 'markdown');

        // При грешка в обработката, в индекса се записва обект
        if ($content === false || !is_string($content)) {

            return false;
        }

        if ($convertToUtf8) {
            $content = self::toUtf8($content);
        }

        return $content;
    }


    /**
     * След извличане на записите от базата данни
     *
     * @param fileman_Indexes $mvc
     * @param stdClass        $data
     */
    public static function on_AfterPrepareListRecs(fileman_Indexes $mvc, $data)
    {
        foreach ($data->recs as $rec) {
            $rec->content = $mvc->decodeContent($rec->content);
            if ($rec->dataId && ($dRec = fileman_Data::fetch($rec->dataId))) {
                $rec->searchKeywords = $dRec->searchKeywords;
            }
        }
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид
     *
     * @param fileman_Indexes $mvc
     * @param stdClass        $data
     */
    public static function on_AfterPrepareListRows(fileman_Indexes $mvc, $data)
    {
        foreach ($data->rows as $id => $row) {
            $fileQuery = fileman_Files::getQuery();
            $fileQuery->where(array("#dataId = '[#1#]'", $data->recs[$id]->dataId));
            
            $fileLink = '';
            while ($fRec = $fileQuery->fetch()) {
                $fileLink .= ($fileLink) ? '<br>' : '';
                $fileLink .= fileman::getLinkToSingle($fRec->fileHnd);
                
                if ($fRec->bucketId) {
                    $bRec = fileman_Buckets::fetch($fRec->bucketId);
                    $fileLink .= '(' . $bRec->name . ')';
                }
            }
            $row->dataId .= ': ' . $fileLink;
            $row->searchKeywords = $data->recs[$id]->searchKeywords;
        }
    }
    
    
    /**
     * Подготовка на филтър формата
     *
     * @param fileman_Indexes $mvc
     * @param stdClass        $data
     */
    public static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->listFilter->view = 'horizontal';
        
        // Добавяме поле във формата за търсене
        $data->listFilter->FNC('indexType', 'enum(,text=Текст)', 'caption=Тип,placeholderType=all, allowEmpty,autoFilter');
        
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        
        $data->listFilter->showFields = 'indexType';
        
        $data->listFilter->input('indexType', 'silent');
        
        $data->query->orderBy('#createdOn', 'DESC');
        
        if ($data->listFilter->isSubmitted()) {
            if ($data->listFilter->rec->indexType) {
                if ($data->listFilter->rec->indexType == 'text') {
                    $data->listFields = 'id, dataId, type, searchKeywords=Ключови думи,content, createdOn, createdBy';
                    
                    $data->query->where("#type = 'text' OR #type = 'textOcr'");
                }
            }
        }
    }


    /**
     * Изтрива стари записи
     */
    public function cron_DeleteOldIndexes()
    {
        $before = dt::addDays(-1 * (fileman_Setup::get('INDEXES_KEEP_DAYS') / (24 * 3600)));

        $res = $this->delete(array("#createdOn <= '[#1#]'", $before));

        if ($res) {
            $this->logNotice("Бяха изтрити {$res} записа");

            return "Бяха изтрити {$res} записа от " . $this->className;
        }
    }


    /**
     * Разширения, за които извлеченият (от Tika) текст е таблично, таб-разделено
     * съдържание - вижте str::tabsToMarkdownTable()
     */
    protected static $tabularExtensions = array('xls', 'xlsx', 'xlsm', 'xlt', 'xltx', 'ods', 'ots', 'csv', 'tsv');


    /**
     * Дали файлът (по разширение) е от табличен тип, за когото си заслужава
     * $asMarkdownIfPossible преобразуването - вижте forceTextForIndex()
     *
     * @param string $fileHnd
     * @return bool
     */
    protected static function isTabularFileExt($fileHnd)
    {
        $fName = fileman_Files::fetchByFh($fileHnd, 'name');
        if (empty($fName)) return false;

        $ext = fileman_Files::getExt($fName);

        return in_array($ext, self::$tabularExtensions, true);
    }


    /**
     * Връща текстовото представяне на файла (ако няма кеширано го форсира)
     *
     * @param string  $fileHnd
     * @param boolean $asMarkdownIfPossible ако е true, с предимство се връща съдържанието в
     *                markdown (от програмата в FILEMAN_MARKDOWN - напр. markitdown), защото
     *                пази структурата на документа (заглавия, списъци, таблици) и се парсва
     *                по-лесно от AI модел. Ако няма такова съдържание (програмата не е
     *                настроена, файлът не се поддържа или извличането е празно), се минава
     *                по текстовия индекс, като за табличните файлове (xls/xlsx/ods/csv и др. -
     *                вижте $tabularExtensions) таб-разделените редове се преобразуват в
     *                markdown-подобни таблични редове
     * @param string|null $extractionStatus ready|processing|error|empty|unsupported|unavailable
     * @return string|null
     */
    public static function forceTextForIndex($fileHnd, $asMarkdownIfPossible = false, &$extractionStatus = null)
    {
        $withStatus = func_num_args() > 2;
        $extractionStatus = 'unavailable';
        $failed = false;

        // Съдържанието в markdown е с предимство - то е с максимално запазена структура.
        // При какъвто и да е проблем с markdown обработката (ненастроена/липсваща програма,
        // неочаквано изключение от драйвер) падаме обратно към текстовата логика по-долу,
        // вместо да чупим извикващия код.
        if ($asMarkdownIfPossible) {
            try {
                $markdownContent = self::forceMarkdownForIndex($fileHnd);

                if (is_string($markdownContent) && trim($markdownContent) !== '') {
                    $extractionStatus = 'ready';

                    return $markdownContent;
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);
                $failed = true;
            }
        }

        $fileTxtContent = fileman_Indexes::getTextForIndex($fileHnd);

        // Ако все още не е извлечен текста, форсираме извличането му
        if ($fileTxtContent === false) {
            $me = cls::get(get_called_class());
            $fRec = fileman::fetchByFh($fileHnd);
            $dataId = $fRec->dataId ?? null;
            if ($dataId) {
                $fData = fileman_Data::fetch($dataId);
                try {
                    if ($fData) $me->processFile($fData, dt::addSecs(120));
                } catch (core_exception_Redirect $e) {
                    throw $e;
                } catch (Throwable $e) {
                    if (!$withStatus) throw $e;
                    reportException($e);
                    $failed = true;
                }
                $fileTxtContent = fileman_Indexes::getTextForIndex($fileHnd);
            }
        }

        // Ако няма извлечено или е извлечен празен стринг няма да се върне нищо
        if (!is_string($fileTxtContent) || trim($fileTxtContent) === '') {
            if (!$withStatus) return null;
            try {
                $extractionStatus = self::getContentExtractionStatus($fileHnd, $asMarkdownIfPossible);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);
                $extractionStatus = 'error';
            }
            if ($failed && $extractionStatus !== 'processing') $extractionStatus = 'error';

            return null;
        }

        $fileTxtContent = trim($fileTxtContent);
        $extractionStatus = 'ready';

        if ($asMarkdownIfPossible && self::isTabularFileExt($fileHnd)) {
            $fileTxtContent = str::tabsToMarkdownTable($fileTxtContent);
        }

        return $fileTxtContent;
    }


    /**
     * Разграничава липсващия резултат от завършила празна или неуспешна обработка.
     */
    protected static function getContentExtractionStatus($fileHnd, $asMarkdownIfPossible)
    {
        $fRec = fileman_Files::fetchByFh($fileHnd);
        $dataId = $fRec->dataId ?? null;
        if (!$dataId) return 'unavailable';

        $types = $asMarkdownIfPossible ? array('markdown', 'text', 'textOcr') : array('text', 'textOcr');
        $failed = $empty = false;
        foreach ($types as $type) {
            $lockId = fileman_webdrv_Generic::getLockId($type, $dataId);
            if (core_Locks::isLocked($lockId)) return 'processing';

            $content = self::getInfoContentByFh($fileHnd, $type);
            if (is_object($content) && !empty($content->errorProc)) $failed = true;
            if (is_string($content) && trim($content) === '') $empty = true;
        }
        if ($failed) return 'error';
        if ($empty) return 'empty';

        $name = $fRec->name ?? '';
        $ext = strtolower(fileman_Files::getExt($name));
        if (self::getDrvForMethod($ext, 'extractText', $name) || isset(self::$ocrIndexArr[$ext])) {
            return 'unavailable';
        }

        if ($asMarkdownIfPossible) {
            $intf = fileman_webdrv_Generic::getMarkdownIntf();
            if ($intf) {
                if ($intf->canExtract($fRec)) return 'unavailable';
                // canExtract() може да откаже заради размер или настройки, а не заради формата.
                $converter = $intf->class ?? null;
                if (!$converter || !method_exists($converter, 'getAllowedExtArr')) return 'unavailable';
                $extensions = $converter->getAllowedExtArr();
                if (isset($extensions[$ext])) return 'unavailable';
            }
        }

        return 'unsupported';
    }


    /**
     * Връща съдържанието на файла в markdown (ако няма кеширано, форсира извличането му)
     *
     * За разлика от `forceTextForIndex()` тук съдържанието е с максимално запазена структура
     * (заглавия, списъци, таблици, връзки) - по-подходящо за подаване към AI модел
     *
     * @param string $fileHnd
     * @param int    $waitSecs - до колко секунди да се изчака обработката, ако е стартирана
     *
     * @return string|NULL
     */
    public static function forceMarkdownForIndex($fileHnd, $waitSecs = 120)
    {
        $content = self::getMarkdownForIndex($fileHnd);

        // Ако все още не е извлечено съдържанието, форсираме извличането му
        if ($content === false) {
            $fRec = fileman::fetchByFh($fileHnd);
            $dataId = $fRec->dataId ?? null;

            if ($dataId) {
                fileman_webdrv_Generic::extractMarkdown($fRec);

                // Изчакваме, докато приключи обработката
                $lockId = fileman_webdrv_Generic::getLockId('markdown', $dataId);
                $endOn = dt::addSecs($waitSecs);

                while (core_Locks::isLocked($lockId)) {
                    if (dt::now() >= $endOn) {
                        break;
                    }
                    usleep(500000);
                }

                $content = self::getMarkdownForIndex($fileHnd);
            }
        }

        // Ако няма извлечено или е извлечен празен стринг, няма да се върне нищо
        if (!is_string($content) || trim($content) === '') {

            return null;
        }

        return trim($content);
    }


    /**
     * Връща кратко текстово представяне на масива от файлове с ограничение до брой символи
     *
     * @param array   $filesArr  - масив от файл хендлъри => име на файл
     * @param int     $maxLen      - максимална дължина
     * @param boolean $asMarkdownIfPossible - вижте forceTextForIndex(); ако е true, новите
     *                редове се пазят (нужни за табличните редове), вместо целият текст да се
     *                сплеска в един ред, както прави обичайното почистване на whitespace
     * @return string $string  - стринг
     */
    public static function getShortTextSummary($filesArr, $maxLen = 10000, $asMarkdownIfPossible = false)
    {
        $string = '';
        foreach ($filesArr as $fileHnd => $fileName){
            $fileLen = fileman_Files::fetchByFh($fileHnd, 'fileLen');
            $fileLenVerbal = core_Type::getByName('fileman_FileSize')->toVerbal($fileLen);
            $fileLenVerbal = str_replace('&nbsp;', ' ', $fileLenVerbal);

            $fileTxtContent = self::forceTextForIndex($fileHnd, $asMarkdownIfPossible);
            if(empty($fileTxtContent)) continue;

            if ($asMarkdownIfPossible) {
                // Пазим новите редове (иначе табличните редове ще се слепят в един ред) -
                // чистим само хоризонталния whitespace (двойни интервали/табове в текста).
                $fileTxtContent = preg_replace('/[ \t]+/', ' ', trim($fileTxtContent));
                $fileTxtContent = preg_replace('/\n{2,}/', "\n", $fileTxtContent);
            } else {
                $fileTxtContent = str::removeWhiteSpace(trim($fileTxtContent), ' ');
            }

            $string .= "\n" . tr("|*& |Прикачен файл|*: {$fileName} ({$fileLenVerbal})") . "\n";
            $string .= tr("Извлечен текст|*: ");
            $strLen = mb_strlen($fileTxtContent);
            if(mb_strlen($fileTxtContent) > $maxLen){
                $rest = $strLen - $maxLen;
                $string .= mb_substr($fileTxtContent, 0, $maxLen);
                $string .= tr("|* (+{$rest} |още символа|* )") . "\n";
            } else {
                $string .= $fileTxtContent . "\n";
            }
        }

        return $string;
    }
}
