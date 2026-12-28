<?php


/**
 * Прародителя на всички драйвери за файловете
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
class fileman_webdrv_Generic extends core_Manager
{
    /**
     * Кой таб да е избран по подразбиране
     */
    public static $defaultTab = 'info';
    
    
    /**
     * Zip инстанции на отворените архиви
     */
    public static $archiveInst = array();
    
    
    /**
     * Брой на документи, които да се показват в мета информацията, за "Съдържа се в:"
     */
    public static $metaInfoDocLimit = 20;
    
    
    /**
     * Суфикса за файла с грешките
     */
    protected static $errLogFileExt = '_err.log';
    
    
    /**
     * Кой може да разглежда драйвер
     */
    protected $canView = 'every_one';


    /**
     * Добавянето на парола изисква и достъп до конкретния файл.
     */
    protected $canAddpassword = 'no_one';
    
    public static function getArrows($fRec){
        $fileNavArr = core_Cache::get('doc_Files', 'fileNavArr|' . core_Users::getCurrent());

        $navHnd = $fRec->_fileHnd ?? $fRec->fileHnd;
        $prevUrl = $fileNavArr[$navHnd]['prev'] ?? null;
        $nextUrl = $fileNavArr[$navHnd]['next'] ?? null;

        $resArr = array('prevLink' => '', 'nextLink' => '');

        if ($prevUrl) {
            $resArr['prevLink'] = ht::createLink('', $prevUrl, false, 'ef_icon=img/prev.png,class=prevLink');
        }

        if ($nextUrl) {
            $resArr['nextLink'] = ht::createLink('', $nextUrl, false, 'ef_icon=img/next.png,class=nextLink');
        }

        return $resArr;
    }

    /**
     * Връща всички табове, които ги има за съответния файл
     *
     * @param object $fRec - Записите за файла
     *
     * @return array
     */
    public static function getTabs($fRec)
    {
        // Масив с всички табове
        $tabsArr = array();

        // URL за показване на информация за файла
        $infoUrl = toUrl(array('fileman_webdrv_Generic', 'Info', $fRec->fileHnd));

        // Подготвяме стрелките
        $resArray = self::getArrows($fRec);
        $prevLink = $resArray['prevLink'];
        $nextLink = $resArray['nextLink'];
        
        // Таб за информация
        $tabsArr['info'] = (object)
            array(
                'title' => 'Информация',
                'html' => "<div class='webdrvTabBody'><div class='webdrvFieldset'>{$prevLink}{$nextLink}
					<iframe src='{$infoUrl}'  ALLOWTRANSPARENCY='true' class='webdrvIframe'> </iframe></div></div>",
                'order' => 1,
            );

        // Таб за съдържанието на файла в markdown
        if (self::canShowMarkdownTab($fRec)) {
            $markdownUrl = toUrl(array('fileman_webdrv_Generic', 'Markdown', $fRec->fileHnd));

            $tabsArr['markdown'] = (object)
            array(
                'title' => 'Markdown',
                'html' => "<div class='webdrvTabBody'><div class='webdrvFieldset'>{$prevLink}{$nextLink}
					<iframe src='{$markdownUrl}' frameBorder='0' ALLOWTRANSPARENCY='true' class='webdrvIframe'> </iframe></div></div>",
                'order' => 5,
            );
        }

        if (haveRole('debug')) {
            $pos = Request::get('pos', 'int');
            $nPos = $pos + 1;
            $pPos = $pos - 1;
            $pPos = max(0, $pPos);

            $cUrl = getCurrentUrl();
            $pUrl = array();
            if ($pos > 0) {
                $pUrl = array_merge($cUrl, array('pos' => $pPos));
            }

            $nextLink = ht::createLink('', array_merge($cUrl, array('pos' => $nPos)), false, 'ef_icon=img/next.png,class=nextLink');
            $prevLink = ht::createLink('', $pUrl, false, 'ef_icon=img/prev.png,class=prevLink');

            $hexUrl = toUrl(array('fileman_webdrv_Generic', 'Hex', $fRec->fileHnd, 'pos' => $pos));
            // Таб за информация
            $tabsArr['hex'] = (object)
            array(
                'title' => 'HEX',
                'html' => "<div class='webdrvTabBody'><div class='webdrvFieldset'>{$prevLink}{$nextLink}
					<iframe src='{$hexUrl}'  ALLOWTRANSPARENCY='true' class='webdrvIframe'> </iframe></div></div>",
                'order' => 9999,
            );
        }

        $tabsArr['__defaultTab'] = (object) array('name' => static::$defaultTab, 'order' => 1000);
        
        return $tabsArr;
    }
    
    
    /**
     * Стартира извличането на информациите за файла
     *
     * @param object $fRec - Записите за файла
     */
    public static function startProcessing($fRec)
    {
        // Извличане на мета информцията за всички файлове
        static::getMetaData($fRec);

        // Извличане на съдържанието в markdown
        static::extractMarkdown($fRec);
    }


    /**
     * Връща интерфейса на програмата за извличане на съдържанието в markdown
     *
     * Програмата е зададена в конфигурацията на `fileman` (FILEMAN_MARKDOWN). Ако няма
     * такава (или пакетът ѝ не е инсталиран), markdown не се извлича.
     *
     * @return fileman_MarkdownIntf|FALSE
     */
    public static function getMarkdownIntf()
    {
        $markdownCls = fileman_Setup::get('MARKDOWN');

        if (!$markdownCls || !cls::load($markdownCls, true)) {

            return false;
        }

        return cls::getInterface('fileman_MarkdownIntf', $markdownCls, null, true);
    }


    /**
     * Извлича съдържанието на файла в markdown
     *
     * Резултатът се записва във `fileman_Indexes` с тип 'markdown'
     *
     * @param object|string $fRec - Записите за файла или път до файл
     *
     * @return NULL|string
     */
    public static function extractMarkdown($fRec)
    {
        $intf = static::getMarkdownIntf();

        if (!$intf || (is_object($fRec) && !fileman_FileSafety::canProcess($fRec))) {

            return ;
        }

        // Всеки драйвер минава от тук - извличаме само от поддържаните файлове
        if (!$intf->canExtract($fRec)) {

            return ;
        }

        return $intf->getMarkdown($fRec);
    }


    /**
     * Дали да се показва табът със съдържанието на файла в markdown
     *
     * @param object $fRec - Записите за файла
     *
     * @return bool
     */
    public static function canShowMarkdownTab($fRec)
    {
        // Табът е за дебъг - извлеченото съдържание се ползва от системата, не от потребителя
        if (!haveRole('debug')) {

            return false;
        }

        $content = fileman_Indexes::getInfoContentByFh($fRec->fileHnd, 'markdown');

        // Ако вече е правено извличане, показваме таба само ако е останало нещо
        if ($content !== false) {

            // Грешката от обработката също се показва
            if (is_object($content)) {

                return true;
            }

            return is_string($content) && (trim($content) !== '');
        }

        // Още няма извличане - табът има смисъл само ако има настроена програма,
        // която може да обработи файла
        $intf = static::getMarkdownIntf();

        return $intf && $intf->canExtract($fRec);
    }


    /**
     * Дали трябва да се показва съответния таб
     *
     * @param string $fileHnd
     * @param string $type
     * @param string $strip
     *
     * @return bool
     */
    public static function canShowTab($fileHnd, $type, $strip = true, $checkExist = false)
    {
        $rArr = fileman_Indexes::getInfoContentByFh($fileHnd, $type);
        
        if ($checkExist === true) {
            $fRec = fileman_Files::fetchByFh($fileHnd);
            $dataId = $fRec->dataId ?? null;
            $lockId = $dataId ? static::getLockId($type, $dataId) : null;

            // Докато извличането тече табът трябва да е видим, независимо от стария резултат
            if ($lockId && core_Locks::isLocked($lockId)) {

                return true;
            }

            if ($rArr === false) {

                return false;
            }
        }
        
        if (is_array($rArr) && empty($rArr)) {
            
            return false;
        }
        
        if (is_string($rArr) && $strip) {
            $rArr = strip_tags($rArr);
            
            if (!trim($rArr)) {
                
                return false;
            }
        }
        
        return true;
    }
    
    
    /**
     * Връща името на файла за грешките
     *
     * @param string $outFilePath
     *
     * @return string
     */
    public static function getErrLogFilePath($outFilePath)
    {
        return $outFilePath . self::$errLogFileExt;
    }
    
    
    /**
     * Вградените страници на табовете не зареждат темата на основната страница.
     * Не добавяме стилове в HTML съдържанието на самия файл.
     */
    protected static function on_AfterAction($mvc, &$res, $act)
    {
        $wrapper = Mode::get('wrapper');
        $isTab = in_array($wrapper, array('page_PreText', 'page_Waiting'), true)
            || ($wrapper === 'page_Empty' && strtolower($act) === 'preview')
            || ($wrapper === 'page_PureHtml' && strtolower($act) === 'hex');
        if (!$isTab || Mode::isReadOnly() || core_page_Wrapper::getInternalTheme() !== 'core_page_InternalV2') {
            return;
        }

        if (!($res instanceof core_ET)) {
            $res = new ET('[#1#]', $res);
        }
        $res->push('fileman/css/fileTabs.css', 'CSS');
    }


    /**
     * Екшън за показване текстовата част на файла
     */
    public function act_Text()
    {
        // Очакваме да има права за виждане
        $this->requireRightFor('view');
        
        // Манипулатора на файла
        $fileHnd = Request::get('id');
        
        // Вземаме записа за файла
        $fRec = fileman_Files::fetchByFh($fileHnd);
        
        // Очакваме да има права за разглеждане на записа
        $this->requireRightFor('view', $fRec);
        
        // Вземаме текста
        $content = fileman_Indexes::getInfoContentByFh($fileHnd, 'text');
        
        // Вземаме текста извлечен от OCR
        $ocrContent = fileman_Indexes::getInfoContentByFh($fileHnd, 'textOcr');
        
        // Ако има OCR съдържание
        if ($ocrContent !== false && !is_object($ocrContent)) {
            
            // Тогава съдържанието е равно на него
            $content = $ocrContent;
        } else {
            
            // Вземаме записа за съответния файл
            $rec = fileman_Files::fetchByFh($fileHnd);
            
            $paramsOcr = array();
            
            // Параметри за OCR
            $paramsOcr['dataId'] = $rec->dataId;
            $paramsOcr['type'] = 'textOcr';
        }
        
        // Ако нама такъв запис
        if (($content === false) || (($ocrContent === false) && (fileman_Indexes::isProcessStarted($paramsOcr)))) {
            
            // Сменяме мода на page_Waiting
            Mode::set('wrapper', 'page_Waiting');
            
            return ;
        }
        
        // Ако е обект и има съобщение за грешка
        if (is_object($content) && !empty($content->errorProc)) {
            
            // Сменяме мода
            Mode::set('wrapper', 'page_PreText');
            
            // Връщаме съобщението за грешка
            return static::getProcessingError($content->errorProc ?? '', $fileHnd);
        }
        
        // Сменяма wrapper'а да е празна страница
        Mode::set('wrapper', 'page_PreText');
        
        // Махаме ненужните празни редове
        $content = preg_replace('/([\r\n(\s|\t)*]|[\n\r(\s|\t)*]|[\n(\s|\t)*]){4,}/', '$1$1$1', $content);
        
        // Ескейпваме текстовата част
        $content = type_Varchar::escape($content);
        
        // Връщаме съдържанието
        return $content;
    }
    
    
    /**
     * Екшън за показване на съдържанието на файла в markdown
     */
    public function act_Markdown()
    {
        requireRole('debug');

        // Очакваме да има права за виждане
        $this->requireRightFor('view');

        // Манипулатора на файла
        $fileHnd = Request::get('id');

        // Вземаме записа за файла
        $fRec = fileman_Files::fetchByFh($fileHnd);

        // Очакваме да има права за разглеждане на записа
        $this->requireRightFor('view', $fRec);

        // Вземаме съдържанието в markdown
        $content = fileman_Indexes::getInfoContentByFh($fileHnd, 'markdown');

        // Ако няма такъв запис - обработката още не е приключила
        if ($content === false) {

            // Сменяме мода на page_Waiting
            Mode::set('wrapper', 'page_Waiting');

            return ;
        }

        // Ако е обект и има съобщение за грешка
        if (is_object($content) && $content->errorProc) {

            // Сменяме мода
            Mode::set('wrapper', 'page_PreText');

            // Връщаме съобщението за грешка
            return tr($content->errorProc);
        }

        // Сменяма wrapper'а да е празна страница
        Mode::set('wrapper', 'page_PreText');

        // Ескейпваме съдържанието
        $content = type_Varchar::escape($content);

        // Връщаме съдържанието
        return $content;
    }


    /**
     * Драйверът може да покаже оригинала вместо генерираните изображения.
     */
    public static function getOriginalPreview($file, $attr, $multiplier = 1)
    {
        return null;
    }


    /**
     * Екшън за показване превю
     */
    public function act_Preview()
    {
        // Очакваме да има права за виждане
        $this->requireRightFor('view');
        
        // Манипулатора на файла
        $fileHnd = Request::get('id');
        
        if (!$fileHnd) {
            $fileHnd = Request::get('fileHnd');
        }
        
        expect($fileHnd);
        
        // Вземаме записа за файла
        $fRec = fileman_Files::fetchByFh($fileHnd);
        
        expect($fRec);
        
        // Очакваме да има права за разглеждане на записа
        $this->requireRightFor('view', $fRec);
        
        $attr = array('class' => 'webdrv-preview', 'style' => 'margin: 0 auto 5px auto; display: block; max-width: 100%; height: auto;');
        $multiplier = fileman_Setup::get('WEBDRV_PREVIEW_MULTIPLIER');
        $original = static::getOriginalPreview($fRec, $attr, $multiplier);
        $jpgArr = $original === null ? fileman_Indexes::getInfoContentByFh($fileHnd, 'jpg') : array();
        
        // Ако няма такъв запис
        if ($jpgArr === false) {
            
            // Сменяме мода на page_Waiting
            Mode::set('wrapper', 'page_Waiting');
            
            return ;
        }
        
        // Ако е обект и има съобщение за грешка
        if (is_object($jpgArr) && !empty($jpgArr->errorProc)) {
            
            // Сменяме мода
            Mode::set('wrapper', 'page_PreText');
            
            // Връщаме съобщението за грешка
            return static::getProcessingError($jpgArr->errorProc ?? '', $fileHnd);
        }
        
        // Сменяма wrapper'а да е празна страница
        Mode::set('wrapper', 'page_Empty');
        
        if ($original !== null || ($jpgArr && countR($jpgArr))) {
            
            // Background' а на preview' то
            $bgImg = sbf('fileman/img/Preview_background.jpg');

            $style = Mode::is('screenMode', 'wide') ? "display: table-cell; vertical-align: middle;" : "";

            $jqRun = '';

            // Създаваме шаблон за preview на изображението
            $preview = new ET("<div id='imgBg' style='background-image:url(" . $bgImg . "); padding: 8px 0 0px; height: 598px; display: table;width: 100%;'><div  style='margin: 0 auto;" . $style . "'>[#THUMB_IMAGE#]</div></div>");
            
            if ($original !== null) {
                $preview->append($original, 'THUMB_IMAGE');

                return $preview;
            }

            $thumbWidthAndHeightArr = static::getPreviewWidthAndHeight();
            
            foreach ($jpgArr as $key => $jpgFh) {
                if ($key === 'otherPagesCnt') {
                    $str = '<div class="morePages" style="margin: 5px 0 0 5px; background: #fff; display: inline-block; padding: 2px; color: #444;">' . tr('Още страници') . ': ' . $jpgFh . '</div>';
                    
                    $preview->append($str, 'THUMB_IMAGE');
                } else {
                    $imgInst = new thumb_Img(array($jpgFh, $thumbWidthAndHeightArr['width'], $thumbWidthAndHeightArr['height'], 'fileman', 'verbalName' => 'Preview'));
                    
                    // Вземаме файла
                    $thumbnailImg = $imgInst->createImg($attr);
                    
                    if ($thumbnailImg) {
                        
                        // Ако е зададено да се увеличава превюто, добавяме линк който показва по-голямото изображение
                        if ($multiplier > 1) {
                            $bigImg = new thumb_Img(array($jpgFh, $multiplier * $thumbWidthAndHeightArr['width'], $multiplier * $thumbWidthAndHeightArr['height'], 'fileman', 'verbalName' => 'Preview X ' . $multiplier));
                            
                            $aAttr = array();
                            
                            // Вземаме URL към sbf директорията
                            $aAttr['href'] = $bigImg->getUrl();
                            
                            $thumbnailImg = ht::createElement('a', $aAttr, $thumbnailImg);
                        }
                        
                        // Добавяме към preview' то генерираното изображение
                        $preview->append($thumbnailImg, 'THUMB_IMAGE');
                    }
                }
            }
            if ($multiplier > 1) {
                $jqRun = "$('img.webdrv-preview').on('click', function(e){changeZoomImage(e.target)})";
            }
            
            jquery_Jquery::run($preview, $jqRun);
            
            return $preview;
        }
    }
    
    
    /**
     * Екшън за визуализране на баркодовете
     */
    public function act_Barcodes()
    {
        // Очакваме да има права за виждане
        $this->requireRightFor('view');
        
        // Манипулатора на файла
        $fileHnd = Request::get('id');
        
        // Вземаме записа за файла
        $fRec = fileman_Files::fetchByFh($fileHnd);
        
        // Очакваме да има права за разглеждане на записа
        $this->requireRightFor('view', $fRec);
        
        // Вземаме баркодовете
        $barcodes = fileman_Indexes::getInfoContentByFh($fileHnd, 'barcodes');
        
        // Ако нама такъв запис
        if ($barcodes === false) {
            
            // Сменяме мода на page_Waiting
            Mode::set('wrapper', 'page_Waiting');
            
            return ;
        }
        
        // Ако е обект и има съобщение за грешка
        if (is_object($barcodes) && $barcodes->errorProc) {
            
            // Сменяме мода
            Mode::set('wrapper', 'page_PreText');
            
            // Връщаме съобщението за грешка
            return tr($barcodes->errorProc);
        }
        
        $barcodeStr = '';

        // Ако е масив
        if (is_array($barcodes)) {

            // Обхождаме масива
            foreach ($barcodes as $barcode) {
                
                // Обхождаме вътрешния масив
                foreach ($barcode as $barcodeObj) {
                    
                    // TODO
                    
                    // Добавяме стринг
                    $barcodeStr .= "Тип: {$barcodeObj->type}\nБаркод: <span onmouseUp='selectInnerText(this);'>{$barcodeObj->code}</span>\n\n";
                }
            }
        }
        
        // Сменяма wrapper'а да е празна страница
        Mode::set('wrapper', 'page_PreText');
        
        return $barcodeStr;
    }
    
    
    /**
     * Екшън за визуализране на информация
     */
    public function act_Info()
    {
        // Очакваме да има права за виждане
        $this->requireRightFor('view');
        
        // Манипулатора на файла
        $fileHnd = Request::get('id');
        
        // Вземаме записа за файла
        $fRec = fileman_Files::fetchByFh($fileHnd);
        
        // Очакваме да има права за разглеждане на записа
        $this->requireRightFor('view', $fRec);
        
        // Вземаме текста
        $content = fileman_Indexes::getInfoContentByFh($fileHnd, 'metadata');
        $history = bgerp_F::renderFileHistory($fRec);
        
        // Ако нама такъв запис
        if ($content === false) {
            
            // Сменяме мода на page_Waiting
            Mode::set('wrapper', 'page_Waiting');
            return $history;
        }
        
        // Ако е обект и има съобщение за грешка
        if (is_object($content) && $content->errorProc) {
            
            // Сменяме мода
            Mode::set('wrapper', 'page_PreText');
            
            // Връщаме съобщението за грешка
            return $history . tr($content->errorProc);
        }
        
        // Парсираме информцията и превеждаме таговете на редовете
        $content = static::parseInfo($content);
        
        // Сменяма wrapper'а да е празна страница
        Mode::set('wrapper', 'page_PreText');
        
        $documentWithFile = '';

        if (haveRole('powerUser')) {
            try {
                // Опитваме се да вземем, документите, в които се използва файла
                $documentWithFile = fileman_Files::getDocumentsWithFile($fRec, static::$metaInfoDocLimit);
                $documentWithFile2 = doc_Linked::getListView('file', $fRec->id, 'file', true, 20);

                if ($documentWithFile && $documentWithFile2) {
                    $documentWithFile .= "\n" . $documentWithFile2;
                }

                if (!$documentWithFile && $documentWithFile2) {
                    $documentWithFile = $documentWithFile2;
                }
            } catch (core_exception_Expect $e) {
                // Няма да се показват документите
            }
        }

        $dangerRate = '';
        if (haveRole('powerUser') && fileman_Files::isDanger($fRec, 0.00001)) {
            $dangerRate = fileman_Files::getVerbal($fRec, 'dangerRate');
            $dangerRate = '<span class = "dangerFile">' . tr('Ниво на опасност|*: ') . $dangerRate . "</span>\n";
        }
        
        // Ако сме намерили някой файлове, където се използва
        $containsIn = '';
        if ($documentWithFile) {
            
            // Добавяме към съдържанието на инфото
            $containsIn = tr('Съдържа се в|*: ') . $documentWithFile . "\n";
        }
        
        // Типа на файла
        $type = fileman_Mimes::getMimeByExt(fileman_Files::getExt($fRec->name));
        
        // Вербалния размер на файла
        $size = fileman_Data::getFileSize($fRec->dataId);
        
        $tpl = new ET();
        $powerUser = haveRole('powerUser');
        if ($powerUser) {
            $createdOn = fileman_Files::getVerbal($fRec, 'createdOn');
            $createdBy = fileman_Files::getVerbal($fRec, 'createdBy');
        }

        // Информацията се показва в отделен iframe, който не наследява темата на страницата.
        if ($powerUser && !Mode::isReadOnly() && core_page_Wrapper::getInternalTheme() === 'core_page_InternalV2') {
            $tpl->push('fileman/css/fileInfo.css', 'CSS');
            $summary = '<dl class="fileInfo">'
                . '<dt>' . tr('Добавен на') . '</dt><dd>' . $createdOn . '</dd>'
                . '<dt>' . tr('Добавен от') . '</dt><dd>' . $createdBy . '</dd>'
                . ($size ? '<dt>' . tr('Размер') . '</dt><dd>' . $size . '</dd>' : '')
                . '</dl>';
        } else {
            $summary = $powerUser ? tr("|Добавен на|*: {$createdOn} |от|* {$createdBy}") . "\n" : '';
            if ($size) {
                $summary .= tr("|Размер|*: {$size}") . "\n";
            }
        }

        $tpl->append($dangerRate . $containsIn . $summary . $history . core_Type::escape($content));
        
        // Линковете вътре в документа, да се отварят в родителската страница
        $tpl->appendOnce('<base target="_parent" />', 'HEAD');
        
        // Добавяме стилове
        $tpl->appendOnce('body{line-height:150%;}', 'STYLES');
        
        // Връщаме съдържанието
        return $tpl;
    }


    /**
     * Показване на HEX частта на файла
     *
     * @return string
     */
    function act_Hex()
    {
        requireRole('debug');

        // Манипулатора на файла
        $fileHnd = Request::get('id');

        expect($fileHnd);

        // Вземаме записа за файла
        $fRec = fileman_Files::fetchByFh($fileHnd);

        expect($fRec);

        $content = fileman::getContent($fileHnd);
        $blockSize = 4096;
        $pos = Request::get('pos', 'int');

        $max = (int) (strlen($content)/$blockSize);
        if ($pos > $max) {
            status_Messages::newStatus('Достигнахте края на файла');
        }

        $pos = min($max, $pos);
        $pos = max(0, $pos);

        $content = substr($content, $blockSize * $pos, $blockSize);

        // Сменяма wrapper'а да е празна страница
        Mode::set('wrapper', 'page_PureHtml');

        return fileman_HexRenderer::render($content);
    }

    
    /**
     * Екшън за показване HTML частта на файла
     */
    public function act_Html()
    {
        // Очакваме да има права за виждане
        $this->requireRightFor('view');
        
        // Манипулатора на файла
        $fileHnd = Request::get('id');
        
        // Вземаме записа за файла
        $fRec = fileman_Files::fetchByFh($fileHnd);
        
        // Очакваме да има права за разглеждане на записа
        $this->requireRightFor('view', $fRec);
        
        // Вземаме текста
        $content = fileman_Indexes::getInfoContentByFh($fileHnd, 'html');
        
        // Ако нама такъв запис
        if ($content === false) {
            
            // Сменяме мода на page_Waiting
            Mode::set('wrapper', 'page_Waiting');
            
            return ;
        }
        
        // Ако е обект и има съобщение за грешка
        if (is_object($content) && $content->errorProc) {
            
            // Сменяме мода
            Mode::set('wrapper', 'page_PreText');
            
            // Връщаме съобщението за грешка
            return tr($content->errorProc);
        }
        
        // Сменяма wrapper'а да е празна страница
        Mode::set('wrapper', 'page_Html');
        
        // Връщаме съдържанието
        return $content;
    }
    
    
    /**
     * Подготвя стойността за заключване
     *
     * @param string|stdClass $res
     *
     * @return string|bool
     */
    public static function prepareLockId($res)
    {
        if (is_object($res)) {
            
            return $res->dataId;
        }
        
        if (is_file($res)) {
            
            return md5_file($res);
        }
        
        return false;
    }
    
    
    /**
     * Генерира и връща уникален стринг за заключване на процес за даден файл
     *
     * @param string $type - Типа, който ще заключим
     * @param object $fRec - Записите за файлва
     *
     * @return string $lockId - уникален стринг за заключване на процес за даден файл
     */
    public static function getLockId($type, $dataId)
    {
        // Генерираме уникален стринг за заключване на процес за даден файл
        $lockId = $type . $dataId;
        
        return $lockId;
    }
    
    
    /**
     * Намира баркода и ги записва в базата
     *
     * @param fconv_Script $script     -
     * @param array        $fileHndArr - Масив от манипулатори
     *
     * @return int $savedId - fileman_Indexes id' то на записа в
     */
    public static function saveBarcodes($script, $fileHndArr)
    {
        // Десериализираме нужните помощни данни
        $params = unserialize($script->params);
        
        // Променливата, с която ще заключим процеса
        $params['type'] = 'barcodes';
        $params['lockId'] = static::getLockId($params['type'], $params['dataId']);
        
        try {
            
            // Вземаме баркодовете
            $barcodesArr = static::findBarcodes($fileHndArr, $params['dataId'], $params['ext']);
        } catch (fileman_Exception $e) {
            
            // Добавяме съобщението за грешка
            $barcodesArr = new stdClass();
            $barcodesArr->errorProc = $e->getMessage();
            
            // Записваме грешката
            fileman_Indexes::createErrorLog($params['dataId'], $params['type']);
        }
        
        // Съдържанието
        $params['content'] = $barcodesArr;
        
        // Обновяваме данните за запис във fileman_Indexes
        $savedId = fileman_Indexes::saveContent($params);
        
        // Отключваме процеса
        core_Locks::release($params['lockId']);
        
        return $savedId;
    }
    
    
    /**
     * Намира баркодовете във подадените файлове
     *
     * @param mixed  $fh         - Манипулатор на файла или масив от манипулатори на файла
     * @param int    $fileInfoId - id' то на записа от fileman_Indexes, в който ще запишем получената информация
     * @param string $ext
     *
     * @access protected
     */
    public static function findBarcodes($fileHnd, $dataId, $ext)
    {
        // Проверяваме дали оригиналния файл е с допустимите размери и разширение за определяне на баркод
        if (!static::canReadBarcodes($dataId, $ext)) {
            
            return ;
        }
        
        // Ако е подаден манипулатор, а не масив
        if (!is_array($fileHnd)) {
            $fileHndArr = array();
            
            // Създаваме масива
            $fileHndArr[$fileHnd] = $fileHnd;
        } else {
            $fileHndArr = $fileHnd;
        }
        
        $barcodesArr = array();
        
        // Обхождаме масива с манупулаторите
        foreach ($fileHndArr as $fh) {
            if (!trim($fh)) {
                continue;
            }
            
            // Определяме баркодовете във файла
            $barcodes = zbar_Reader::getBarcodesFromFile($fh);
            
            // Ако няма открит баркод прескачаме
            if (!countR($barcodes)) {
                continue;
            }
            
            // Масив с всички баркодове
            $barcodesArr[] = $barcodes;
        }
        
        return $barcodesArr;
    }
    
    
    /**
     * Проверяваме дали оригиналния файл е с допустимите размери за определяне на баркод
     *
     * $param integer $dataId
     * $param string $ext
     */
    public static function canReadBarcodes($dataId, $ext)
    {
        // Вземаме записа за оригиналния файл
        $dRec = fileman_Data::fetch($dataId);
        
        $excludeExt = mb_strtolower(fileman_Setup::get('FILEINFO_EXCLUDE_FILE_EXT_BARCODE', true));
        $excludeExt = str_replace(array(',', ';'), array(' ', ' '), $excludeExt);
        $excludeExtArr = explode(' ', $excludeExt);
        $excludeExtArr = arr::make($excludeExtArr, true);
        unset($excludeExtArr['']);
        unset($excludeExtArr[' ']);
        if (!empty($excludeExtArr)) {
            $ext = mb_strtolower($ext);
            if (!empty($excludeExtArr[$ext])) {
                
                return false;
            }
        }
        
        // Вземаме размера на файла
        $fLen = $dRec->fileLen;
        
        // По голям или равен на 15kB
        // По малък или равен на 1mB
        // Проверяваме дали е в допустимите граници
        if (($fLen >= fileman_Setup::get('FILEINFO_MIN_FILE_LEN_BARCODE', true)) && ($fLen <= fileman_Setup::get('FILEINFO_MAX_FILE_LEN_BARCODE', true))) {
            
            return true;
        }
        
        return false;
    }
    
    
    /**
     * Извлича мета информацията
     *
     * @param object $fRec - Записите за файла
     */
    public static function getMetaData($fRec)
    {
        // Параметри необходими за конвертирането
        $params = array(
            'callBack' => 'fileman_webdrv_Generic::aftergetMetaData',
            'dataId' => $fRec->dataId,
            'asynch' => true,
            'createdBy' => core_Users::getCurrent('id'),
            'type' => 'metadata',
        );
        
        // Променливата, с която ще заключим процеса
        $params['lockId'] = static::getLockId($params['type'], $fRec->dataId);
        
        // Проверявама дали няма извлечена информация или не е заключен
        if (fileman_Indexes::isProcessStarted($params)) {
            
            return ;
        }
        
        // Заключваме процеса за определено време
        if (core_Locks::obtain($params['lockId'], 100, 0, 0, false)) {
            
            // Извличаме мета информцията с Apache Tika
            apachetika_Detect::extract($fRec->fileHnd, $params);
        }
    }
    
    
    /**
     * Получава управеленито след извличане на мета информцията
     *
     * @param fconv_Script $script - Обект с нужните данни
     *
     * @return bool - Дали е изпълнен успешно
     */
    public static function aftergetMetaData($script)
    {
        // Десериализираме нужните помощни данни
        $params = unserialize($script->params);
        
        // Проверяваме дали е имало грешка при предишното конвертиране
        if (fileman_Indexes::haveErrors($script->outFilePath, $params)) {
            
            // Отключваме процеса
            core_Locks::release($params['lockId']);
            
            return false;
        }
        
        // Вземаме съдъжанието на файла, който е генериран след обработката към .txt формат
        $params['content'] = file_get_contents($script->outFilePath);
        
        // Обновяваме данните за запис във fileman_Indexes
        $saveId = fileman_Indexes::saveContent($params);
        
        // Отключваме процеса
        core_Locks::release($params['lockId']);
        
        if ($saveId) {
            
            // Връща TRUE, за да укаже на стартиралия го скрипт да изтрие всики временни файлове
            // и записа от таблицата fconv_Process
            return true;
        }
    }
    
    
    /**
     * Взема баркодовете от файла
     *
     * @param object $fRec     - Записите за файла
     * @param string $callBack - Функцията, която ще се извика след приключване на процеса
     */
    public static function getBarcodes($fRec, $callBack = 'fileman_webdrv_Generic::afterGetBarcodes')
    {
        // Параметри необходими за конвертирането
        $params = array(
            'callBack' => $callBack,
            'dataId' => $fRec->dataId,
            'asynch' => true,
            'createdBy' => core_Users::getCurrent('id'),
            'type' => 'barcodes',
        );
        
        // Променливата, с която ще заключим процеса
        $params['lockId'] = static::getLockId($params['type'], $fRec->dataId);
        
        // Проверявама дали няма извлечена информация или не е заключен
        if (fileman_Indexes::isProcessStarted($params)) {
            
            return ;
        }
        
        // Заключваме процеса за определено време
        if (core_Locks::obtain($params['lockId'], 100, 0, 0, false)) {
            
            // Инстанция на класа
            $Script = cls::get('fconv_Script');
            
            // Функцията, която ще се извика след приключване на обработката на файла
            $Script->callBack($params['callBack']);
            
            $params['ext'] = fileman::getExt($fRec->name);
            
            // Други необходими променливи
            $Script->params = serialize($params);
            $Script->fName = $fRec->name;
            $Script->fh = $fRec->fileHnd;
            
            // Ако е подаден параметър за стартиране синхронно
            // Когато се геририра от офис документи PDF, и от полученич файл
            // се генерира JPG тогава трябва да се стартира синхронно
            // В другите случаи трябва да е асинхронно за да не чака потребителя
            if ($Script->run($params['asynch']) === false) {
                static::afterGetBarcodes($Script);
            }
        }
    }
    
    
    /**
     * Получава управеленито след вземането баркодовете
     *
     * @param fconv_Script $script - Обект с нужните данни
     *
     * @return bool - Дали е изпълнен успешно
     */
    public static function afterGetBarcodes($script)
    {
        if (static::saveBarcodes($script, $script->fh)) {
            
            return true;
        }
    }
    
    
    //
    //Begin: Функции за работа с архиви
    //
    
    
    /**
     * Връща съдържанието за записа в архива на текущата директория
     *
     * @param fileman_Files $frec - Запис на архива
     * @param string        $path - Директорията директорията във файла
     *
     * @return string $dirsAndFilesStr - Стринг с всички директории и файлове в текущата директория
     */
    public static function getArchiveContent($fRec, $path = null)
    {
        // Опитваме се да вземем инстанция на архива
        try {
            
            // Инстанция на архива
            $zip = self::getArchiveInst($fRec);
        } catch (fileman_Exception $e) {
            
            // Връщаме грешката
            return $e->getMessage();
        }
        
        // Резултата, който ще върнем
        $dirsAndFilesStr = '';
        
        // Ако е зададен пътя
        if ($path) {
            
            // Създаваме линк от пътя, който да сочи към предишната директория
            $link = ht::createLink($path, self::getBackFolderLinkInArchive());
            
            // Иконата на файла
            $sbfIcon = sbf('/img/16/back16.png', '');
            
            // Добавяме към стринга линк с икона
            $dirsAndFilesStr = "<span class='linkWithIcon' style='background-image:url({$sbfIcon});'>{$link}</span>";
        }
        
        // Броя на всички документи в архива
        $numFiles = $zip->numFiles;
        
        $zipContentArr = array();
        
        // Обхождаме всички документи в архива
        for ($i = 0; $i < $numFiles; $i++) {
            
            // Създаваме масив с файлове в архива
            $zipContentArr[$i] = $zip->statIndex($i);
        }
        
        // Вземаме всики директории и файлове в текущада директория на архива
        $filesArr = self::getFilesInArchive($zipContentArr, $path);
        
        // Размерите на файловете
        $fileSizesArr = self::getFileSizesInArchive($zipContentArr);
        
        // Подговаме стринга с папките
        $dirsStr = self::prepareDirsInArchive((array) ($filesArr['dirs'] ?? array()), $path);
        
        // Подготвяме стринга с файловете
        $filesStr = self::prepareFilesInArchive((array) ($filesArr['files'] ?? array()), $fRec->fileHnd, $fileSizesArr);
        
        // Ако има папки
        if ($dirsStr) {
            
            // Ако се намираме в поддиреткрия, добавяме интервал преди папките
            if ($path) {
                $dirsAndFilesStr .= "\n";
            }
            
            // Добавяме папките
            $dirsAndFilesStr .= $dirsStr;
        }
        
        // Ако има файлове, добавяме ги към стринга
        if ($filesStr) {
            ($dirsAndFilesStr) ? ($dirsAndFilesStr .= "\n" . $filesStr) : ($dirsAndFilesStr .= $filesStr);
        }
        
        // Затваряме връзката
        $zip->close();
        
        // Връщаме стринга с файловете и документите
        return $dirsAndFilesStr;
    }
    
    
    /**
     * Екшън за абсорбиране на файлове от архива
     */
    public function act_AbsorbFileInArchive()
    {
        // Очакваме да има права за виждане
        $this->requireRightFor('view');
        
        // Манипулатора на файла
        $fileHnd = Request::get('id');
        
        // Вземаме записа за файла
        $fRec = fileman_Files::fetchByFh($fileHnd);
        expect($fRec);
        
        // Очакваме да има права за разглеждане на записа
        $this->requireRightFor('view', $fRec);
        
        // Индекса на файла
        $index = Request::get('index', 'int');
        
        // Опитваме се да качим файла
        try {
            
            // Опитваме се да вземем манипулатора на файла
            $fileHnd = static::uploadFileFromArchive($fRec, $index);
        } catch (ErrorException $e) {
            // 7z връща и 255, когато няма откъде да прочете парола интерактивно.
            if (in_array($e->getCode(), array(2, 255)) && ($archiveAddPassUrl = static::getAddPasswordUrl($fileHnd))) {
                
                return new Redirect($archiveAddPassUrl, '|Добавете парола за отключване на архива', 'warning');
            } else {
                wp('Грешка при качване на файла от архива', $e->getMessage(), $fRec, $index, $e);

                return new Redirect(array('fileman_Files', 'single', $fileHnd), '|' . $e->getMessage());
            }
        }
        
        // Редиреткваме към single'а на качения файл
        return new Redirect(array('fileman_Files', 'single', $fileHnd, '#' => 'fileDetail'));
    }
    
    
    /**
     * Връща URL за добавяне на парола към файла
     * 
     * @param string $fh
     * @param boolean $checkExist
     * @param boolean $retUrl
     * @return null|array
     */
    public static function getAddPasswordUrl($fh, $checkExist = false, $retUrl = false)
    {
        $fRec = fileman::fetchByFh($fh);
        
        if (!$fRec || empty($fRec->dataId) || !cls::get(get_called_class())->haveRightFor('addpassword', $fRec)) {
            return ;
        }
        
        if ($checkExist && fileman_Indexes::fetchField(array("#dataId = '[#1#]' AND #type = 'password'", $fRec->dataId ?? null))) {
            
            return ;
        }
        
        $resArr = array(get_called_class(), 'addPassword', $fh);
        
        if ($retUrl) {
            $resArr['ret_url'] = $retUrl;
        }
        
        return $resArr;
    }


    /**
     * Съвместимост със съществуващите драйвери за архиви.
     */
    public static function getArchiveAddPassUrl($fh, $chekcExist = false, $retUrl = false)
    {
        return static::getAddPasswordUrl($fh, $chekcExist, $retUrl);
    }


    /**
     * Запазената парола е обща за всички обработки на качения файл.
     */
    public static function getPassword($fileHnd)
    {
        if (!fileman_Files::isFileHnd($fileHnd)) {
            return null;
        }

        $password = fileman_Indexes::getInfoContentByFh($fileHnd, 'password');

        return is_string($password) && $password !== '' ? $password : null;
    }


    /**
     * При грешка предлагаме парола само за драйверите, които я поддържат.
     */
    protected static function getProcessingError($message, $fileHnd)
    {
        $result = type_Varchar::escape(tr($message));
        $retUrl = array('fileman_Files', 'single', $fileHnd);
        if ($url = static::getAddPasswordUrl($fileHnd, false, $retUrl)) {
            $result .= '<br>' . tr('Ако файлът е защитен') . ' - ';
            $result .= ht::createLink(tr('добавете парола'), $url, false, 'target=_top,ef_icon=img/16/key.png');
        }

        return $result;
    }
    
    
    /**
     * Екшън за добавяне на парола за файла
     */
    function act_AddPassword()
    {
        $fh = Request::get('id');
        
        expect($fh);
        
        $fRec = fileman::fetchByFh($fh);
        expect($fRec && !empty($fRec->dataId));
        
        $this->requireRightFor('addpassword', $fRec);
        
        $form = cls::get('core_Form');
        
        $form->title = 'Добавяне на парола за отключване на файла';
        
        $form->FLD('pass', 'password', 'caption=Парола,mandatory');
        
        $form->input();
        
        $retUrl = getRetUrl();
        if (empty($retUrl)) {
            $retUrl = array('fileman_Files', 'single', $fh);
        }
        
        if ($form->isSubmitted()) {
            $this->invoke('BeforeSavePassword', array($form, $fRec));
        }

        if ($form->isSubmitted()) {
            $passwordRec = (object) array(
                'dataId' => $fRec->dataId ?? null,
                'type' => 'password',
                'createdBy' => core_Users::getCurrent(),
                'content' => fileman_Indexes::prepareContent($form->rec->pass ?? ''),
            );
            fileman_Indexes::save($passwordRec, null, 'REPLACE');
            $this->invoke('AfterSavePassword', array($fRec));
            fileman_Files::logWrite('Добавяне на парола за файл', $fRec->id ?? null);
            
            return new Redirect($retUrl);
        }
        
        $form->toolbar->addSbBtn('Запис', 'default', 'ef_icon = img/16/disk.png');
        $form->toolbar->addBtn('Отказ', $retUrl, 'ef_icon = img/16/close-red.png');
        
        return $this->renderWrapping($form->renderHtml());
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие.
     *
     * @param core_Mvc $mvc
     * @param string   $requiredRoles
     * @param string   $action
     * @param stdClass $rec
     * @param int      $userId
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        // Ако ще разглежда файла трябва да има права до сингъла му
        if ($rec && in_array($action, array('view', 'addpassword'))) {
            if (!fileman_Files::haveRightFor('single', $rec, $userId)
                || ($action === 'view' && !empty($rec->dataId) && !fileman_FileSafety::canProcess($rec))) {
                $requiredRoles = 'no_one';
            }
        }
    }
    
    
    /**
     * Качва подадение файл от архива
     *
     * @param fileman_Files $fRec  - Записа за файла
     * @param int           $index - Индекса на файла, който ще се качва
     */
    public static function uploadFileFromArchive($fRec, $index)
    {
        // Инстанция на архива
        $zip = self::getArchiveInst($fRec);
        
        $stat = $zip->statIndex($index);
        
        // Очакваме размера да е в допустимите граници
        expect($stat['size'] < archive_Setup::get('MAX_LEN'), tr('Размера след разархивиране е над допустимия'));
        
        // Вземаме съдържанието на файла
        $fileContent = $zip->getFromIndex($index);
        
        // Пътя до файла в архива
        $path = $zip->getNameIndex($index);
        
        // Името на файла
        $name = basename($path);
        
        // Затваряме връзката
        $zip->close();
        
        // Очакваме да има съдържание
        expect($fileContent, 'Файлът няма съдържание');
        
        // Добавяме файла в кофата
        $fh = fileman::absorbStr($fileContent, 'archive', $name);
        
        // Очакваме да няма грешка при добавянето
        expect($fh, 'Възникна грешка при обработката на файла', $name);
        
        return $fh;
    }
    
    
    /**
     * Връща всики файлове и директории в текущия път
     *
     * @param array  $zipContentArr - Масив с всички файлове и директории в архива
     * @param string $path          - Директорията в която търсим
     *
     * @return array $dirAndFiles - Масив с всички директории и файлове в архива
     *               $dirAndFiles['dirs'] - Всички директории в текущата директория на архива
     *               $dirAndFiles['files'] - Всички файлове в текущата директория на архива
     */
    public static function getFilesInArchive($zipContentArr, $path = null)
    {
        // Масив с всички файлове и директории
        $dirAndFiles = array();
        
        // Масив с всички директории и поддиректории
        $filesArr = array();
        
        // Дълбочината на директорията
        $depth = 0;
        
        // Обхождаме масива с всички директории и файлове в архива
        foreach ((array) $zipContentArr as $zipContent) {
            
            // Създаваме масив с всички директории и поддиректории
            $filesArr[$zipContent['index']] = (explode('/', $zipContent['name']));
        }
        
        // Ако е зададен пътя, определяме дълбочината
        if ($path) {
            
            // Намираме дълбочината на директорията
            $pathArr = explode('/', $path);
            $depth = countR($pathArr);
        }
        
        // Обхождаме всики директории и файлове
        foreach ($filesArr as $index => $file) {

            // Дали да прескочи
            $continue = false;

            // В зависимост от дълбочината обхождаме файловете
            for ($i = 0; $i < $depth; $i++) {

                // Ако пътя до файла е различен от директорията
                if ($file[$i] != $pathArr[$i]) {
                    
                    // Задаваме да се прескочи
                    $continue = true;
                    
                    // Прескачаме вътрешния цикъл
                    break;
                }
            }
            
            // Ако не сме в зададената директория прескачаме
            if (($continue) || !$file[$depth]) {
                continue;
            }
            
            // Ако е директория
            if (isset($file[$depth + 1])) {
                
                // Добавяме името на файла и индекса
                $dirAndFiles['dirs'][$file[$depth]] = $index;
            } else {
                
                // Ако не е директория, трябва да е файл
                $dirAndFiles['files'][$file[$depth]] = $index;
            }
        }
        
        return $dirAndFiles;
    }
    
    
    /**
     * Връща размера на файловете
     *
     * @param array $zipContentArr - Масив с всички файлове и директории в архива
     *
     * @return array
     */
    public static function getFileSizesInArchive($zipContentArr)
    {
        // Масив с размерите на файловете
        $sizesArr = array();
        
        // Обхождаме масива с всички директории и файлове в архива
        foreach ((array) $zipContentArr as $zipContent) {
            
            // Добавяме размера след разархивиране
            $sizesArr[$zipContent['index']] = $zipContent['size'];
        }
        
        return $sizesArr;
    }
    
    
    /**
     * Подготвя стринга с папките
     *
     * @param array  $filesArr - Масив с всики директории и файлове в текущада директория на архива
     * @param string $path     - Пътя до файла в архива
     */
    public static function prepareDirsInArchive($filesArr, $path)
    {
        $text = '';

        // Обхождаме всики директории
        foreach ($filesArr as $file => $index) {
            
            // Иконата за папките
            $icon = 'img/16/folder.png';
            
            // Генерираме новия път
            $newPath = ($path) ? $path . '/'. $file : $path . $file;
            
            // Вземаме текущото URL
            $url = getCurrentUrl();
            
            // Променяме пътя
            $url['path'] = $newPath;
            
            $url['#'] = 'fileDetail';
            
            // Създаваме линк
            $link = ht::createLink($file, $url);
            
            // SBF иконата
            $sbfIcon = sbf($icon, '');
            
            // Създаваме стринга
            $foldersStr = "<span class='linkWithIcon' style='background-image:url({$sbfIcon});'>{$link}</span>";
            $text .= ($text) ? "\n" . $foldersStr : $foldersStr;
        }
        
        return $text;
    }
    
    
    /**
     * Подготвя стринга с файловете
     *
     * @param array  $filesArr       - Масив с всики директории и файлове в текущада директория на архива
     * @param string $fileHnd        - Манипулатора на архива
     * @param array  $sizeContentArr - Масив с размерите на файла
     */
    public static function prepareFilesInArchive($filesArr, $fileHnd, $sizeContentArr = null)
    {
        $text = '';

        // Обхождаме вски файлове в текущата директория
        foreach ($filesArr as $file => $index) {
            
            //Разширението на файла
            $ext = fileman_Files::getExt($file);
            
            //Иконата на файла, в зависимост от разширението на файла
            $icon = "fileman/icons/16/{$ext}.png";
            
            //Ако не можем да намерим икона за съответното разширение, използваме иконата по подразбиране
            if (!is_file(getFullPath($icon))) {
                $icon = 'fileman/icons/16/default.png';
            }
            
            // Иконата в SBF директорията
            $sbfIcon = sbf($icon, '');
            
            // Ако размера след разархивиране е под допустимия
            if ($sizeContentArr[$index] < archive_Setup::get('MAX_LEN')) {
                $url = array(get_called_class(), 'absorbFileInArchive', $fileHnd, 'index' => $index);
            } else {
                $url = false;
            }
            
            // Създаваме линк, който сочи към екшън за абсорбиране на файла
            $link = ht::createLink($file, $url, null, array('target' => '_blank'));
            
            // Създаваме стринга
            $fileStr = "<span class='linkWithIcon' style='background-image:url({$sbfIcon});'>{$link}</span>";
            $text .= ($text) ? "\n" . $fileStr : $fileStr;
        }
        
        return $text;
    }
    
    
    /**
     * Връща линка към предишната директория
     */
    public static function getBackFolderLinkInArchive()
    {
        // Вземаме текущото URL
        $url = getCurrentUrl();
        
        $url['#'] = 'fileDetail';
        
        // Ако няма път, връщаме
        if (!$url['path']) {
            
            return;
        }
        
        // Ако има поддиретктория
        if (($slashPos = mb_strrpos($url['path'], '/')) !== false) {
            
            // Преобразуваме пътя на нея
            $url['path'] = mb_substr($url['path'], 0, $slashPos);
        } else {
            
            // Ако няма поддиреткроя, тогава връщаме празен стринг
            $url['path'] = '';
        }
        
        return $url;
    }
    
    
    /**
     * Връща инстанцията на архива
     */
    public static function getArchiveInst($fRec)
    {
        // Ако не сме създали инстанция преди
        if (empty(self::$archiveInst[$fRec->fileHnd])) {
            
            // Проверяваме големината на архива
            self::checkArchiveLen($fRec->dataId);
            
            // Пътя до архива
            $filePath = fileman_Files::fetchByFh($fRec->fileHnd, 'path');
            
            try {
                // Създаваме инстанция
                $zip = new ZipArchive();
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Exception $e) {
                $zip = false;
            }
            
            if (!$zip) {
                self::logWarning('Не е инсталиран разширението за ZipArchive');
                
                throw new fileman_Exception('Възникна грешка при отварянето на файла.');
            }
            
            // Отваряме архива да четем от него
            $open = $zip->open($filePath, ZIPARCHIVE::CHECKCONS);
            
            if ($open !== true) {
                throw new fileman_Exception('Възникна грешка при отварянето на файла.');
            }
            
            self::$archiveInst[$fRec->fileHnd] = $zip;
        } else {
            
            // Вземаме инстанцията от предишното генера
            $zip = self::$archiveInst[$fRec->fileHnd];
        }
        
        return $zip;
    }
    
    
    /**
     * Проверява дали архива е в допустимите размери за обработка
     */
    public static function checkArchiveLen($dataId)
    {
        // Записите за файла
        $dataRec = fileman_Data::fetch($dataId);
        
        // Дължината на файла
        $fLen = $dataRec->fileLen;
        
        // Ако дължината на файла е по голяма от максимално допустимата
        if ($fLen >= archive_Setup::get('MAX_LEN')) {
            
            // Инстанция на класа
            $fileSizeInst = cls::get('fileman_FileSize');
            
            // Създаваме съобщение за грешка
            $text = tr('Архивът е много голям|*: ') . fileman_Data::getVerbal($dataRec, 'fileLen');
            $text .= "\n" . tr('Допустимият размер е|*: ') . $fileSizeInst->toVerbal(archive_Setup::get('MAX_LEN'));
            
            // Очакваме да не сме влезли тука
            throw new fileman_Exception($text);
        }
    }
    
    
    //
    //END: Функции за работа с архиви
    //
    
    
    /**
     * Връща съдържанието на HTML таба
     *
     * @param string $htmlUrl - Линк към HTML файла
     * @param string $fPath   - Път към HTML файла
     * @param array $pArr
     *
     * @return core_ET|false - Текста, за създаване на таб
     */
    public static function getHtmlTabTpl($htmlUrl = null, $fPath = null, $pArr = array())
    {
        // Ако няма URL, връщаме FALSE
        if (!$htmlUrl && !$fPath) {
            
            return false;
        }

        setIfNot($htmlUrl, $fPath);
        setIfNot($fPath, $htmlUrl);

        setIfNot($pArr['webdrvTabBody'], 'webdrvTabBody');
        setIfNot($pArr['webdrvFieldset'], 'webdrvFieldset');
        setIfNot($pArr['webdrvIframe'], 'webdrvIframe');

        // Ако JS не е включен
        if (Mode::is('javascript', 'no')) {
            
            // HTML частта, ако не е включен JS
            $htmlPart = "<div class='{$pArr['webdrvTabBody']}'>
            				<div class='{$pArr['webdrvFieldset']}'>
                				<iframe src='{$htmlUrl}' SECURITY='restricted' frameBorder='0' ALLOWTRANSPARENCY='true' class='{$pArr['webdrvIframe']}'></iframe>
                			</div>
            			</div>";
        } else {
            
            // HTML частта, ако е включен JS
            $htmlTpl = new ET("
            					<div class='{$pArr['webdrvTabBody']}'>
                    				<div class='{$pArr['webdrvFieldset']}'>
                    					<iframe id=[#SANITIZEID#] SECURITY='restricted' frameBorder='0' ALLOWTRANSPARENCY='true' class='{$pArr['webdrvIframe']}'></iframe>
                    					[#SANITIZEJS#]
                					</div>
                				</div>
            				");
            
            // HTML частта със заместениете данни
            $htmlPart = hclean_JSSanitizer::sanitizeHtml($htmlTpl, $fPath);
        }
        
        return $htmlPart;
    }
    
    
    /**
     * Парсира стринга, превежда стринговете, които се явяват таговете на реда
     *
     * @param string $content - Стринга, който ще обработваме
     *
     * @return string
     */
    public static function parseInfo($content)
    {
        $newContent = '';
        
        // Опитваме се да оправим енкодинга
        $content = i18n_Charset::convertToUtf8($content);
        
        // Разделяме съдържанието в масив
        $contentArr = explode("\n", $content);
        
        // Обхождаме масива
        foreach ($contentArr as $contentLine) {
            
            // Ако няма съдържание прескачаме
            if (!trim($contentLine)) {
                continue;
            }
            
            // Ако има двуеточние с интервал
            if (strripos($contentLine, ': ') !== false) {

                // Разделяме реда на тагове и стойност
                list($tag, $value) = explode(': ', $contentLine, 2);
            } else {

                // Стойността е цялото поле
                $tag = null;
                $value = $contentLine;
            }
            
            // Ако дължината е повече от 70
            if (mb_strlen($value) > 70) {
                continue;
            }
            
            // Създаваме ред от съдържанието
            $nLink = '';
            
            // Ако има таг
            if ($tag) {
                
                // Ако все още има двуеточние
                if (strripos($tag, ':') !== false) {
                    
                    // Разделяма тага на части
                    $partTagArr = explode(':', $tag);
                    
                    // Обхождаме всички части
                    foreach ($partTagArr as $partTag) {
                        
                        // Добавяме към реда и превеждаме
                        $nLink .= ($nLink) ? ':' . tr($partTag) : tr($partTag);
                    }
                } else {
                    
                    // Ако няма двуеточни, само превеждаме и добавяме към реда
                    $nLink .= tr($tag);
                }
                
                // Към реда добавяме и стойността, без да я превеждаме
                $nLink .= ': ' . $value;
            } else {
                
                // Ако няма таг
                
                // Добавяме стойността
                $nLink .= $value;
            }
            
            // Получения ред го добавяме към новото съдържание
            $newContent .= ($newContent) ? "\n" . $nLink : $nLink;
        }
        
        // Връщаме новото съдържание
        return $newContent;
    }
    
    
    /**
     * Връща масив с височината и ширината за прегледа на изображението
     *
     * @return array
     */
    public static function getPreviewWidthAndHeight()
    {
        //Вземема конфигурационните константи
        $conf = core_Packs::getConfig('fileman');
        
        // В зависимост от широчината на екрана вземаме размерите на thumbnail изображението
        if (mode::is('screenMode', 'narrow')) {
            $thumbWidth = $conf->FILEMAN_PREVIEW_WIDTH_NARROW;
            $thumbHeight = $conf->FILEMAN_PREVIEW_HEIGHT_NARROW;
        } else {
            $thumbWidth = $conf->FILEMAN_PREVIEW_WIDTH;
            $thumbHeight = $conf->FILEMAN_PREVIEW_HEIGHT;
        }
        
        // Добавяме в масива
        $arr = array();
        $arr['width'] = $thumbWidth;
        $arr['height'] = $thumbHeight;
        
        return $arr;
    }
    
    
    /**
     * Помощна функция за вземане на типа на подададения стринг
     *
     * @param string $str
     * @param string $type
     *
     * @return string
     */
    protected static function getFileTypeFromStr($str, $type = 'auto')
    {
        if ($type == 'auto') {
            $len = strlen($str);
            if (($len == fileman_Setup::get('HANDLER_LEN')) && (strpos($str, '/') === false)) {
                $fileType = 'handler';
                $fRec = fileman_Files::fetchByFh($str);
                
                expect($fRec);
            } elseif ($len > 512) {
                $fileType = 'string';
            } else {
                $fileType = 'path';
            }
        } else {
            $fileType = $type;
        }
        
        expect(in_array($fileType, array('handler', 'string', 'path')));
        
        return $fileType;
    }
    
    
    /**
     * Връща линк към подадения обект
     * Тук нямаме обект - предефинираме я за да се излиза коректно име в лог-а на класа
     *
     * @param int $objId
     *
     * @return core_ET
     */
    public static function getLinkForObject($objId)
    {
        return new ET(get_called_class());
    }
}
