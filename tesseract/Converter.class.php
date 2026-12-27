<?php


/**
 * OCR обработка на файлове с помощта на Tesseract
 *
 * @category  vendors
 * @package   tesseract
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class tesseract_Converter extends core_Manager
{
    /**
     * Интерфейсни методи
     */
    public $interfaces = 'fileman_OCRIntf, fileman_FileActionsIntf';
    
    
    /**
     * Заглавие
     */
    public $title = 'Tesseract OCR';
    
    
    /**
     * Кои потребители имат права за OCR на докуемент
     */
    public static $canOCR = 'powerUser';
    
    
    /**
     * Позволените разширения
     */
    public static $allowedExt = array('pdf', 'bmp', 'pcx', 'dcx', 'jpeg', 'jpg', 'tiff', 'tif', 'gif', 'png');
    
    
    /**
     * Масив с програмите и функциите за определяне на пътя до тях
     */
    public $fconvProgramPaths = array('tesseract' => 'tesseract_Setup::TESSERACT_PATH');
    
    
    /**
     * Кода, който ще се изпълнява
     */
    public $fconvLineExec = 'tesseract [#INPUTF#] [#OUTPUTF#] -l [#LANGUAGE#] --psm [#PSM#] --oem [#OEM#]';
    
    
    public $canOcr = 'powerUser';
    
    
    /**
     * Интерфейсен метод на fileman_FileActionsIntf
     *
     * Връща масив с действия, които могат да се извършат с дадения файл
     *
     * @param stdClass $fRec - Обект са данни от модела
     *
     * @return array|NULL $arr - Масив с данните
     *                    $arr['url'] - array URL на действието
     *                    $arr['title'] - Заглавието на бутона
     *                    $arr['icon'] - Иконата
     */
    public static function getActionsForFile_($fRec)
    {
        $arr = null;
        
        if (self::haveRightFor('ocr') && self::canExtract($fRec)) {
            $btnParams = array();
            
            $btnParams['order'] = 60;
            $btnParams['title'] = 'Разпознаване на текст с tesseract';
            
            // Ако вече е извлечена текстовата част
            $procTextOcr = fileman_Indexes::isProcessStarted(array('type' => 'textOcr', 'dataId' => $fRec->dataId));
            if ($procTextOcr) {
                $btnParams['warning'] = 'Tesseract: Файлът е преминал през разпознаване на текст';
            } elseif (!self::haveTextForOcr($fRec)) {
                $btnParams['warning'] = 'Няма текст за разпознаване';
            }
            
            $arr = array();
            $arr['tesseract']['url'] = array(get_called_class(), 'getTextByOcr', $fRec->fileHnd, 'ret_url' => true);
            $arr['tesseract']['title'] = 'Tesseract OCR';
            $arr['tesseract']['icon'] = 'img/16/scanner2.png';
            $arr['tesseract']['btnParams'] = $btnParams;
        }
        
        return $arr;
    }
    
    
    /**
     * Екшъна за извличане на текст чрез OCR
     *
     * @see fileman_OCRIntf
     */
    public function act_getTextByOcr()
    {
        // Манипулатора на файла
        $fh = Request::get('id');
        
        // Вземаме записа за файла
        $fRec = fileman_Files::fetchByFh($fh);
        
        expect($fRec);
        
        // Очакваме да може да се извлича
        expect(static::canExtract($fRec));
        
        fileman_Files::requireRightFor('single', $fRec);
        
        $this->getTextByOcr($fRec);
        
        // URL' то където ще редиректваме
        $retUrl = getRetUrl();
        
        // Ако не може да се определи
        if (empty($retUrl)) {
            
            // URL' то където ще редиректваме
            $retUrl = array('fileman_Files', 'single', $fRec->fileHnd);
        }

        $retUrl['currentTab'] = 'text';
        $retUrl['#'] = 'fileDetail';
        
        if ($fRec->dataId && ($dRec = fileman_Data::fetch((int) $fRec->dataId))) {
            fileman_Data::resetProcess($dRec);
        }
        
        return new Redirect($retUrl);
    }
    
    
    /**
     *
     *
     * @param stdClass|string $fRec
     *
     * @return string|NULL
     *
     * @see fileman_OCRIntf
     */
    public function getTextByOcr($fRec)
    {
        // Инстанция на класа
        $me = get_called_class();
        
        // Параметри необходими за конвертирането
        $params = array(
            'callBack' => $me . '::afterGetTextByTesseract',
            'createdBy' => core_Users::getCurrent('id'),
            'type' => 'textOcr',
        );
        
        if (is_object($fRec)) {
            $params['dataId'] = $fRec->dataId;
            $params['asynch'] = true;
            $file = $fRec->fileHnd;
        } else {
            $params['asynch'] = false;
            $params['isPath'] = true;
            $file = $fRec;
        }
        
        $lId = fileman_webdrv_Generic::prepareLockId($fRec);
        
        // Променливата, с която ще заключим процеса
        $params['lockId'] = fileman_webdrv_Generic::getLockId($params['type'], $lId);
        
        // Проверявама дали няма извлечена информация или не е заключен
        if (core_Locks::isLocked($params['lockId'])) {
            if ($params['asynch']) {
                // Добавяме съобщение
                status_Messages::newStatus('|В момента се прави тази обработка');
            }
        } else {
            // Заключваме процеса за определено време
            if (core_Locks::obtain($params['lockId'], 300, 0, 0, false)) {
                
                // При подаден път няма запис, който да се логва
                if (is_object($fRec)) {
                    fileman_Data::logWrite('OCR обработка на файл с tesseract', $fRec->dataId);
                    fileman_Files::logWrite('OCR обработка на файл с tesseract', $fRec->id);
                }
                
                // Стартираме извличането
                return static::getText($file, $params);
            }
        }
    }
    
    
    /**
     * Вземаме текстова част от подадения файл
     *
     * @param string $fileHnd - Манипулатора на файла и път до файла
     * @param array  $params  - Допълнителни параметри
     *
     * @return string
     */
    public static function getText($fileHnd, $params)
    {
        core_App::setTimeLimit(300);
        
        $convArr = array();
        
        if (empty($params['isPath'])) {
            // Вземам записа за файла
            $fRec = fileman_Files::fetchByFh($fileHnd);
            
            // Очакваме да има такъв запис
            expect($fRec);
            
            // Очакваме да може да се извлече информация от файла
            expect(static::canExtract($fRec));
            
            $ext = fileman_Files::getExt($fRec->name);
        } else {
            if (core_Os::isWindows()) {
                $fileHnd = str_replace('\\', '/', $fileHnd);
            }
            expect(static::canExtract($fileHnd));
            
            $ext = fileman_Files::getExt($fileHnd);
        }
        
        $guard = fconv_Setup::getTextGuard('tesseract');

        // Ако е pdf файл, тогава го преобразуваме в tiff
        if ($ext == 'pdf' && core_Os::isWindows()) {
            $pdfPath = !empty($params['isPath']) ? $fileHnd : fileman::extract($fileHnd);
            $params['pageDir'] = fileman_Files::getTempPath();
            $convArr = static::getWindowsPdfPages($pdfPath, $params['pageDir']);
            if (!$convArr) {
                static::abortPdfConvert($pdfPath, $params);

                return '';
            }
            if (empty($params['isPath'])) {
                $params['delPath'] = $pdfPath;
            }
        } elseif ($ext == 'pdf') {
            $maxPageCnt = 9;
            $midPageCnt = (int) ($maxPageCnt / 3);
            
            if (empty($params['isPath'])) {
                $pdfPath = fileman::extract($fileHnd);
            } else {
                $pdfPath = $fileHnd;
            }
            
            $tiffPath = $pdfPath . '-%d.tiff';
            
            $pdfPathEsc = escapeshellarg($pdfPath);
            $tiffPathEsc = escapeshellarg($tiffPath);
            
            $density = 300;

            $readGuard = $guard ? escapeshellarg($guard) . ' --job-read ' : '';
            $pdfPageCnt = @exec("{$readGuard}pdfinfo {$pdfPathEsc}| grep Pages | awk '{print $2}'");
            $pdfPageCnt = ($pdfPageCnt && is_numeric($pdfPageCnt)) ? (int) $pdfPageCnt : 0;

            // Може и да е вектор или текст, тогава density трябва да е по-ниска стойност
            // За да не се получават огромни файлове
            if (!@exec("{$readGuard}grep -c -i '/image' {$pdfPathEsc}")) {
                $density = 72;
            } else {
                // Защита от пускане на много голям PDF файл, който да срине системата
                if ($pdfPageCnt) {
                    if ($pdfPageCnt > 200) {
                        static::abortPdfConvert($pdfPath, $params);

                        return '';
                    } elseif ($pdfPageCnt > 100) {
                        $density = 50;
                    } elseif ($pdfPageCnt > 60) {
                        $density = 72;
                    } elseif ($pdfPageCnt > 30) {
                        $density = 100;
                    } elseif ($pdfPageCnt > fileman_Setup::get('FILEINFO_MAX_PREVIEW_PAGES', true)) {
                        $density = 150;
                    }
                }
            }

            // Рендират се само страниците за OCR - по 3 от началото, средата и края при дълги документи
            $pageRanges = static::getPdfPageRanges($pdfPageCnt, $maxPageCnt);

            $timeLimit = fconv_Script::getTimeLimitScript();

            // Временните файлове на ImageMagick в отделна папка, която се трие и при убит процес
            $magickTmpDir = $pdfPath . '-magick';
            core_Os::requireDir($magickTmpDir);

            // Лимитите карат ImageMagick да спре с грешка, вместо да запълни паметта и /tmp (tmpfs)
            $limits = '-limit memory 256MiB -limit map 512MiB -limit disk 1GiB';

            foreach ($pageRanges as $range) {
                list($fromPage, $toPage) = $range;
                $pageSel = escapeshellarg($pdfPath . "[{$fromPage}-{$toPage}]");

                $exec = "convert {$limits} -background white +matte -density {$density} {$pageSel} -scene {$fromPage} -depth 8 {$tiffPathEsc}";
                if ($guard) {
                    $exec = escapeshellarg($guard) . " --job-files {$pdfPathEsc} {$tiffPathEsc} " . $exec;
                }
                if ($timeLimit) {
                    $exec = $timeLimit . ' ' . $exec;
                }
                $exec = 'MAGICK_TMPDIR=' . escapeshellarg($magickTmpDir) . ' ' . $exec;

                $execOut = array();
                $execCode = 0;
                exec($exec . ' 2>&1', $execOut, $execCode);
                if ($execCode) {
                    log_System::add(get_called_class(), "Грешка при конвертиране на PDF към TIFF (exit code {$execCode}): " . implode("\n", $execOut), null, 'warning');
                }
            }
            core_Os::deleteDir($magickTmpDir);

            $dir = dirname($pdfPath);
            
            // Вземаме всички файлове във временната директория
            $allFilesArr = scandir(dirname($pdfPath));
            
            $bName = basename($pdfPath);
            
            // Шаблон за намиране на името на файла
            $pattern = '/^' . preg_quote($bName, '/') . "\-(?'num'[0-9]+)\.tiff$" . '/i';
            
            $matchedFilesArr = array();
            
            // От всички открити файлове вземаме само тези, които съвпадат с търсенето
            foreach ((array) $allFilesArr as $file) {
                if (!preg_match($pattern, $file, $matches)) {
                    continue;
                }
                $matchedFilesArr[$matches['num']] = $file;
            }
            
            ksort($matchedFilesArr);
            
            $arrCnt = countR($matchedFilesArr);
            
            if ($arrCnt == 1) {
                // Ако е само един файл, използваме го
                
                reset($matchedFilesArr);
                $fKey = key($matchedFilesArr);
                
                $convArr[] = $matchedFilesArr[$fKey];
            } elseif ($arrCnt > $maxPageCnt) {
                
                // Вземаме по 3 от началото, средата и края
                
                $beginArr = array_slice($matchedFilesArr, 0, $midPageCnt);
                $midArr = array_slice($matchedFilesArr, (int) ($arrCnt / 2) - 1, $midPageCnt);
                $endArr = array_slice($matchedFilesArr, -1 * $midPageCnt);
                
                $convArr = array_merge($convArr, $beginArr);
                $convArr = array_merge($convArr, $midArr);
                $convArr = array_merge($convArr, $endArr);
            } else {
                // Ако са между 1-9 файла, използваме ги тях
                
                $convArr = $matchedFilesArr;
            }
            
            // Ако сме определили масив с файлове
            if (!empty($convArr)) {
                foreach ($convArr as &$cnvName) {
                    $cnvName = $dir . '/' . $cnvName;
                }
            }
            
            if (empty($params['isPath'])) {
                $params['delPath'] = $pdfPath;
            }

            // tesseract не чете PDF - без TIFF записваме грешка, за да не се опитва отново
            if (empty($convArr)) {
                static::abortPdfConvert($pdfPath, $params);

                return '';
            }
        }
        
        // Ако не сме определили файлове, използваме подадения
        if (empty($convArr)) {
            $convArr[] = $fileHnd;
        }
        
        $convArrCnt = countR($convArr);
        
        if ($convArrCnt > 1) {
            $params['asynch'] = false;
        }
        
        $ocrMode = tesseract_Setup::get('OCR_MODE');
        
        $resText = '';
        
        foreach ($convArr as $fileHnd) {
            $Script = cls::get('fconv_Script');
            
            // Пътя до файла, в който ще се записва получения текст
            $outputFile = $Script->tempDir . 'text';
            
            // Задаваме файловете и параметрите
            $Script->setFile('INPUTF', $fileHnd);
            $Script->setFile('OUTPUTF', $outputFile);
            
            // Задаваме параметрите
            $Script->setParam('LANGUAGE', tesseract_Setup::get('LANGUAGES'), true);
            $Script->setParam('PSM', tesseract_Setup::get('PAGES_MODE'), true);
            $Script->setParam('OEM', $ocrMode, true);
            
            // Заместваме програмата с пътя от конфига
            $Script->setProgram('tesseract', tesseract_Setup::get('PATH'));
            $Script->setProgramPath(get_called_class(), 'fconvProgramPaths');
            
            $errFilePath = fileman_webdrv_Generic::getErrLogFilePath($outputFile);
            
            if ($ocrMode == -1) {
                $versionArr = tesseract_Setup::getVersionAndSubVersion();
                
                $inst = cls::get('tesseract_Converter');
                
                if (($versionArr['version'] ?? 0) < 4) {
                    $inst->fconvLineExec = 'tesseract [#INPUTF#] [#OUTPUTF#] -l [#LANGUAGE#] -psm [#PSM#]';
                } else {
                    $inst->fconvLineExec = 'tesseract [#INPUTF#] [#OUTPUTF#] -l [#LANGUAGE#] --psm [#PSM#]';
                }
            }
            
            // Скрипта, който ще конвертира
            $lineParams = array('errFilePath' => $errFilePath);
            if (!core_Os::isWindows()) {
                $lineParams += array('LANG' => 'en_US.UTF-8', 'HOME' => $Script->tempPath);
            }
            $Script->lineExec(get_called_class() . '::fconvLineExec', $lineParams);
            
            // Функцията, която ще се извика след приключване на операцията, ако се стартира асинхронно
            if ($params['asynch']) {
                $Script->callBack($params['callBack']);
            }
            
            $params['errFilePath'] = $errFilePath;
            
            // Други допълнителни параметри
            $params['outFilePath'] = $outputFile . '.txt';
            if (empty($params['isPath'])) {
                $params['fh'] = $fileHnd;
            }
            $Script->params = $params;
            
            $Script->setCheckProgramsArr('tesseract');
            
            // Стартираме скрипта
            if ($Script->run($params['asynch']) === false) {
                fileman_Indexes::createError($params);
                if ($params['asynch']) {
                    static::cleanPdfPages($params);
                    core_Locks::release($params['lockId']);

                    return;
                }
            }
            
            $text = '';
            if (!$params['asynch']) {
                
                // Ако ще се стартира синхронно, вземаме текстовата част
                $text = @file_get_contents($params['outFilePath']);
                $text = i18n_Charset::convertToUtf8($text, 'UTF-8');
                
                $resText .= ($resText) ? "\n" : '';
                
                if (core_Os::deleteDir($Script->tempDir)) {
                    fconv_Processes::delete(array("#processId = '[#1#]'", $Script->id));
                }
                
                $resText .= $text;
            } else {
                // Добавяме съобщение
                status_Messages::newStatus('|Стартирано е извличането на текст с OCR', 'success');
            }
        }
        
        // Ако е стартирано синхронно, изтриваме временните файлове
        if (!$params['asynch']) {
            if ($resText) {
                $resText = trim($resText);
            }
            
            $params['content'] = $resText;
            
            if ($params['content'] !== '' || !fileman_Indexes::haveErrors($params['outFilePath'], $params)) {
                fileman_Indexes::saveContent($params);
            }
            core_Locks::release($params['lockId']);
            static::cleanPdfPages($params);
        }

        return $params['asynch'] ? $text : $resText;
    }


    /** Zero-based inclusive ranges, sampling the beginning, middle and end of long PDFs. */
    protected static function getPdfPageRanges($pages, $limit)
    {
        if ($pages <= $limit) {
            return array(array(0, ($pages ?: $limit) - 1));
        }

        $count = (int) ($limit / 3);
        $middle = (int) ($pages / 2) - 1;

        return array(array(0, $count - 1), array($middle, $middle + $count - 1), array($pages - $count, $pages - 1));
    }


    /** Rasterize in an isolated directory using the configured Windows Poppler installation. */
    protected static function getWindowsPdfPages($pdfPath, $dir)
    {
        $cairo = poppler_Setup::get('PDFTOCAIRO_PATH');
        $binDir = dirname(str_replace('\\', '/', $cairo));
        $pdfInfo = ($binDir === '.') ? 'pdfinfo' : $binDir . '/pdfinfo.exe';
        $info = static::runWindowsPoppler(array($pdfInfo, $pdfPath));
        if (!$info || !preg_match('/^Pages:\s*(\d+)/mi', $info, $match)) {
            return array();
        }
        $pages = (int) $match[1];
        if (!$pages || $pages > 200) {
            return array();
        }

        foreach (static::getPdfPageRanges($pages, 9) as list($first, $last)) {
            // Bound the longest side to approximately A4 at 300 dpi.
            $args = array($cairo, '-png', '-gray', '-scale-to', '3508',
                '-f', $first + 1, '-l', $last + 1, $pdfPath, $dir . '/page');
            if (static::runWindowsPoppler($args) === false) {
                return array();
            }
        }
        $images = glob($dir . '/page-*.png') ?: array();
        natsort($images);

        return array_values($images);
    }


    /** Pass paths directly to Poppler so cmd.exe cannot expand characters in filenames. */
    protected static function runWindowsPoppler($args)
    {
        $output = tmpfile();
        if (!$output) {
            return false;
        }
        $proc = @proc_open($args, array(1 => $output, 2 => $output), $pipes);
        $code = -1;
        if (is_resource($proc)) {
            $deadline = microtime(true) + 60;
            while (($status = proc_get_status($proc)) && $status['running'] && microtime(true) < $deadline) {
                usleep(50000);
            }
            if ($status && !$status['running']) {
                $code = $status['exitcode'];
            } else {
                proc_terminate($proc);
            }
            proc_close($proc);
        }
        rewind($output);
        $text = stream_get_contents($output, 32768);
        fclose($output);
        if ($code !== 0) {
            log_System::add(get_called_class(), basename($args[0]) . ' (exit ' . $code . '): ' . substr($text, 0, 1000), null, 'warning');

            return false;
        }

        return $text;
    }


    /**
     * Прекратява OCR на PDF без страници за разпознаване
     * Записва грешка в индекса, изтрива извлечения файл и отключва процеса
     *
     * @param string $pdfPath - Пътя до PDF файла
     * @param array  $params  - Параметрите на обработката
     */
    protected static function abortPdfConvert($pdfPath, $params)
    {
        if (!empty($params['pageDir'])) {
            core_Os::deleteDir($params['pageDir']);
        }
        if (!empty($params['dataId'])) {
            fileman_Indexes::createError($params);
            fileman_Indexes::createErrorLog($params['dataId'], $params['type'] ?? '');
        }

        if (empty($params['isPath'])) {
            static::deleteExtractedPdf($pdfPath);
        }

        if (!empty($params['lockId'])) {
            core_Locks::release($params['lockId']);
        }
    }


    /**
     * Изтрива временната папка с извлечения PDF и TIFF файловете
     *
     * @param string $pdfPath - Пътя до извлечения PDF файл
     */
    protected static function deleteExtractedPdf($pdfPath)
    {
        if ($pdfPath && is_file($pdfPath)) {
            fileman::deleteTempPath($pdfPath);
        }
    }


    /** Release the rendered pages and the source copy owned by fileman. */
    protected static function cleanPdfPages($params)
    {
        if (!empty($params['pageDir'])) {
            core_Os::deleteDir($params['pageDir']);
        }
        static::deleteExtractedPdf($params['delPath'] ?? '');
    }
    
    
    /**
     * Изпълнява се след приключване на обработката
     *
     * @param fconv_Script $script - Обект с данние
     * @param bool
     */
    public function afterGetTextByTesseract($script)
    {
        $params = $script->params;
        
        $params['content'] = @file_get_contents($params['outFilePath']);
        $params['content'] = trim($params['content']);
        
        if (!empty($params['content']) || !fileman_Indexes::haveErrors($params['outFilePath'], $params)) {
            
            // Записваме данните
            fileman_Indexes::saveContent($params);
        }

        static::cleanPdfPages($params);

        core_Locks::release($params['lockId']);
        
        return true;
    }
    
    
    /**
     * Проверява дали файл с даденото име може да се екстрактва
     *
     * @param stdClass|string $fRec
     *
     * @return bool - Дали може да се екстрактва от файла
     *
     * @see fileman_OCRIntf
     */
    public static function canExtract($fRec)
    {
        $name = $fRec;
        if (is_object($fRec)) {
            $name = $fRec->name;
        }
        $ext = strtolower(fileman_Files::getExt($name));
        
        // Ако разширението е в позволените
        if ($ext && in_array($ext, self::$allowedExt)) {
            // Ако всичко е OK връщаме TRUE
            return true;
        }
        
        return false;
    }
    
    
    /**
     * Бърза проврка дали има смисъл от OCR-ване на текста
     *
     * @param stdClass|string $fRec
     *
     * @see fileman_OCRIntf
     */
    public static function haveTextForOcr($fRec)
    {
        // @todo psm=0
        
        return true;
    }
    
    
    /**
     * След началното установяване на този мениджър
     */
    public static function loadSetupData()
    {
        // Вземаме конфига
        $conf = core_Packs::getConfig('fileman');
        
        $data = array();
        
        // Ако няма запис в модела
        if (!$conf->isConfigured('FILEMAN_OCR')) {
            
            // Да използваме текущия клас
            $data['FILEMAN_OCR'] = core_Classes::getId(get_called_class());
            
            // Добавяме в записите
            core_Packs::setConfig('fileman', $data);
        }
    }
}
