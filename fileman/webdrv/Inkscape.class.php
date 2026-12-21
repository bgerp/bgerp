<?php


/**
 * Драйвер за работа с файлове поддържани от inkscape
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
class fileman_webdrv_Inkscape extends fileman_webdrv_ImageT
{
    /**
     * Височина на експортиране
     */
    public static $pngExportHeight = 2000;
    
    
    /**
     * Изходния тип на файла
     */
    public static $fileType = 'png';
    
    
    /**
     * Преобразува подадения файл в PDF
     *
     * @param string $file
     * @param bool   $cmyk
     * @param string $type
     * @param string $name
     * @param array  $otherParam
     *
     * @return string|NULL - Манипулатора на PDF файла
     */
    public static function toPdf($file, $cmyk = false, $type = 'auto', $name = '', $otherParam = array())
    {

        return self::convertTo($file, 'pdf', $type, $name, $cmyk, $otherParam);
    }
    
    
    /**
     * Преобразува подадения файл в PNG
     *
     * @param string $file
     * @param string $type
     * @param string $name
     * @param array  $otherParam
     *
     * @return string|NULL - Манипулатора на PNG файла
     */
    public static function toPng($file, $type = 'auto', $name = '', $otherParam = array())
    {

        return self::convertTo($file, 'png', $type, $name, false, $otherParam);
    }


    /**
     * Преобразува подадения файл в картинка
     *
     * @param string $file
     * @param string $type
     * @param string $name
     * @param array  $otherParam
     *
     * @return string|NULL - Манипулатора на PNG файла
     */
    public static function toJpg($file, $type = 'auto', $name = '', $otherParam = array())
    {

        return self::convertTo($file, 'jpg', $type, $name, false, $otherParam);
    }


    /**
     * Преобразува подадения файл в картинка
     *
     * @param string $file
     * @param string $type
     * @param string $name
     * @param array  $otherParam
     *
     * @return string|NULL - Манипулатора на PNG файла
     */
    public static function toSvgConvert($file, $type = 'auto', $name = '', $otherParam = array())
    {

        return self::convertTo($file, 'svg', $type, $name, false, $otherParam);
    }


    /**
     * Опцията за запис в [#OUTPUTF#] според версията на Inkscape (FILEMAN_INKSCAPE_VERSION):
     * 1.x няма --export-png=, --export-pdf= и --export-plain-svg= от 0.92
     *
     * @param string $type - png, pdf или plain-svg
     *
     * @return string
     */
    public static function getExportOption($type)
    {
        expect(in_array($type, array('png', 'pdf', 'plain-svg')), $type);
        if (version_compare((string) fileman_Setup::get('INKSCAPE_VERSION'), '1.0', '<')) {

            return "--export-{$type}=[#OUTPUTF#]";
        }

        return ($type == 'plain-svg') ? '--export-plain-svg --export-type=svg --export-filename=[#OUTPUTF#]' : "--export-type={$type} --export-filename=[#OUTPUTF#]";
    }


    /**
     * Област за PNG: по нарисуваното, цялата страница или областта на обект с всичко видимо в нея.
     *
     * @param string|null $area - null, page или идентификатор на SVG обект
     * @return string
     */
    public static function getPngAreaOption($area = null)
    {
        if ($area === null) return '--export-area-drawing';
        if ($area === 'page') return '--export-area-page';
        expect(is_string($area) && preg_match('/\A[A-Za-z_][A-Za-z0-9_-]*\z/', $area));

        return '--export-id=' . $area;
    }
    
    
    /**
     * Преобразува подадения файл в различни формати
     *
     * @param string $file
     * @param string $file       - pdf|png
     * @param string $type
     * @param string $name
     * @param bool   $cmyk
     * @param array  $otherParam
     *
     * @return string|NULL - Манипулатора на PNG файла
     */
    protected static function convertTo($file, $to = 'pdf', $type = 'auto', $name = '', $cmyk = false, $otherParam = array())
    {
        if (!$file) {
            
            return ;
        }
        
        expect(in_array($to, array('pdf', 'png', 'jpg', 'jpeg', 'svg')));
        
        $lineExec = 'inkscape [#INPUTF#]  --export-text-to-path  ' . self::getExportOption('pdf') . ' --export-area-page';

        if ($to == 'png') {
            $height = static::$pngExportHeight;
            $lineExec = 'inkscape [#INPUTF#] ' . self::getExportOption('png') . ' ' . self::getPngAreaOption($otherParam['exportArea'] ?? null);
            if (!empty($otherParam['exportHeight'])) {
                $lineExec .= ' --export-height=' . $otherParam['exportHeight'];
            }
            
            if (!empty($otherParam['exportWidth'])) {
                $lineExec .= ' --export-width=' . $otherParam['exportWidth'];
            }
        }

        if (($to == 'jpg') || ($to == 'jpeg')) {
            $lineExec = 'convert -density 150 [#INPUTF#] [#OUTPUTF#]';
            if (!empty($otherParam['exportHeight'])) {
                $lineExec .= ' --export-height=' . $otherParam['exportHeight'];
            }

            if (!empty($otherParam['exportWidth'])) {
                $lineExec .= ' --export-width=' . $otherParam['exportWidth'];
            }

//            $lineExec = "inkscape [#INPUTF#] --export-filename=[#OUTPUTF#] --export-dpi=96 --export-background=white --export-area-drawing";
        }

        if ($to == 'svg') {
            $lineExec = 'inkscape [#INPUTF#] --export-text-to-path ' . self::getExportOption('plain-svg') . ' --export-area-page';
        }
        
        cls::load('fileman_Files');
        
        $fileType = self::getFileTypeFromStr($file, $type);
        
        if ($fileType == 'string') {
            $name = ($name) ? $name : 'file.svg';
            $file = fileman::addStrToFile($file, $name);
        }
        
        if (!$name) {
            // Вземаме името на файла без разширението
            $name = fileman_Files::getFileNameWithoutExt($file);
        } else {
            $nameAndExt = fileman_Files::getNameAndExt($name);
            $name = $nameAndExt['name'];
        }
        
        // Инстанция на класа
        $Script = cls::get('fconv_Script');
        
        // Задаваме пътя до изходния файла
        $outFilePath = $Script->tempDir . $name . '_to.' . $to;
        
        // Задаваме placeHolder' ите за входния и изходния файл
        $Script->setFile('INPUTF', $file);
        $Script->setFile('OUTPUTF', $outFilePath);
        
        $Script->setProgram('inkscape', fileman_Setup::get('INKSCAPE_PATH'));
        
        $errFilePath = self::getErrLogFilePath($outFilePath);
        
        // Скрипта, който ще конвертира файла в PNG формат
        $Script->lineExec($lineExec, array('errFilePath' => $errFilePath));
        
        // Стартираме скрипта синхронно
        $Script->run(false);
        
        fileman_Indexes::haveErrors($outFilePath, array('type' => $to, 'errFilePath' => $errFilePath));
        
        $resFileHnd = null;
        
        if (is_file($outFilePath)) {
            if (!$cmyk) {
                $bucketName = 'fileIndex';
                if (!empty($otherParam['bucket'])) {
                    $bucketName = $otherParam['bucket'];
                }
                
                $resFileHnd = fileman::absorb($outFilePath, $bucketName);
            } else {
                $resFileHnd = fileman_webdrv_Pdf::rgbToCmyk($outFilePath);
            }
        }
        
        if ($resFileHnd) {
            if ($Script->tempDir) {
                // Изтриваме временната директория с всички файлове вътре
                core_Os::deleteDir($Script->tempDir);
            }
            
            if ($fileType == 'string') {
                fileman::deleteTempPath($file);
            }
        } else {
            if (is_file($errFilePath)) {
                $err = @file_get_contents($errFilePath);
                self::logWarning('Грешка при конвертиране: ' . $err);
            }
        }
        
        return $resFileHnd;
    }
    
    
    /**
     * Връща всички табове, които ги има за съответния файл
     *
     * @param object $fRec - Записите за файла
     *
     * @return array
     *
     * @Override
     *
     * @see fileman_webdrv_Office::getTabs
     */
    public static function getTabs($fRec)
    {
        // Вземаме табовете от родителя
        $tabsArr = parent::getTabs($fRec);
        
        try {
            self::getArchiveInst($fRec);
            
            // Директорията, в която се намираме вътре в архива
            $path = core_Type::escape(Request::get('path'));
            
            // Вземаме съдържанието
            $contentStr = self::getArchiveContent($fRec, $path);

            // Подготвяме стрелките
            $resArray = self::getArrows($fRec);
            $prevLink = $resArray['prevLink'];
            $nextLink = $resArray['nextLink'];

            // Таб за съдържанието
            $tabsArr['content'] = (object)
                array(
                    'title' => 'Съдържание',
                    'html' => "<div class='webdrvTabBody' style='white-space:pre-wrap;'><div class='webdrvFieldset'>{$prevLink}{$nextLink}{$contentStr}</div></div>",
                    'order' => 7,
                );
        } catch (fileman_Exception $e) {
            // Да не се показва таба за съръдържанието
        }
        
        return $tabsArr;
    }
    
    
    /**
     * Конвертиране в JPG формат
     *
     * @param object $fRec - Записите за файла
     *
     * @Override
     *
     * @see fileman_webdrv_Image::convertToJpg
     */
    public static function convertToJpg($fRec, $callBack = 'fileman_webdrv_Image::afterConvertToJpg')
    {
        $className = get_called_class();
        
        // Параметри необходими за конвертирането
        $params = array(
            'callBack' => "{$className}::afterConvertToPng",
            'dataId' => $fRec->dataId,
            'asynch' => true,
            'createdBy' => core_Users::getCurrent('id'),
            'type' => static::$fileType,
        );
        
        // Променливата, с която ще заключим процеса
        $params['lockId'] = static::getLockId($params['type'], $fRec->dataId);
        
        // Проверявама дали няма извлечена информация или не е заключен
        if (fileman_Indexes::isProcessStarted($params)) {
            
            return ;
        }
        
        // Заключваме процеса за определено време
        if (core_Locks::obtain($params['lockId'], 250, 0, 0,  false)) {
            
            // Стартираме конвертирането към JPG
            static::startConvertingToPng($fRec, $params);
        }
    }
    
    
    /**
     * Стартира конвертиране към PNG формат
     *
     * @param object $fRec   - Записите за файла
     * @param array  $params - Допълнителни параметри
     */
    public static function startConvertingToPng($fRec, $params)
    {
        // Инстанция на класа
        $Script = cls::get('fconv_Script');
        
        // Вземаме името на файла без разширението
        $name = fileman_Files::getFileNameWithoutExt($fRec->fileHnd);
        
        // Задаваме пътя до изходния файла
        $outFilePath = $Script->tempDir . $name . '.png';
        
        // Задаваме placeHolder' ите за входния и изходния файл
        $Script->setFile('INPUTF', $fRec->fileHnd);
        $Script->setFile('OUTPUTF', $outFilePath);
        
        $errFilePath = self::getErrLogFilePath($outFilePath);
        static::addPngPreviewCommand($Script, $fRec, $errFilePath);
        
        // Функцията, която ще се извика след приключване на обработката на файла
        $Script->callBack($params['callBack']);
        
        $params['errFilePath'] = $errFilePath;
        
        // Други необходими променливи
        $Script->params = serialize($params);
        $Script->fName = $name;
        $Script->outFilePath = $outFilePath;
        $Script->fh = $fRec->fileHnd;
        
        // Стартираме скрипта синхронно
        if ($Script->run() === false) {
            fileman_Indexes::createError($params);
            core_Locks::release($params['lockId']);
        }
    }


    protected static function addPngPreviewCommand($Script, $fRec, $errFilePath)
    {
        self::addInkscapePngCommand($Script, $errFilePath);
    }


    protected static function addInkscapePngCommand($Script, $errFilePath, $byWidth = false)
    {
        $Script->setProgram('inkscape', fileman_Setup::get('INKSCAPE_PATH'));
        $Script->setCheckProgramsArr('inkscape');
        $size = $byWidth ? '--export-width=' : '--export-height=';
        $Script->lineExec('inkscape [#INPUTF#] ' . self::getExportOption('png') . ' --export-area-drawing ' . $size . static::$pngExportHeight, array('errFilePath' => $errFilePath));
    }
    
    
    /**
     * Функция, която получава управлението след конвертирането на файл в JPG формат
     *
     * @param object $script - Обект със стойности
     *
     * @return bool TRUE - Връща TRUE, за да укаже на стартиралия го скрипт да изтрие всики временни файлове
     *              и записа от таблицата fconv_Process
     *
     * @access protected
     */
    public static function afterConvertToPng($script, &$fileHndArr = array())
    {
        // Десериализираме нужните помощни данни
        $params = unserialize($script->params);
        
        // Проверяваме дали е имало грешка при предишното конвертиране
        if (fileman_Indexes::haveErrors($script->outFilePath, $params)) {
            
            // Отключваме процеса
            core_Locks::release($params['lockId']);
            
            return false;
        }
        
        // Ако възникне грешка при качването на файла (липса на права)
        try {
            
            // Качваме файла в кофата и му вземаме манипулатора
            $fileHnd = fileman::absorb($script->outFilePath, 'fileIndex');
        } catch (core_exception_Expect $e) {
            
            // Създаваме запис в модела за грешка
            fileman_Indexes::createError($params);
            
            // Записваме грешката в лога
            fileman_Indexes::createErrorLog($params['dataId'], $params['type']);
        }
        
        $savedId = null;

        // Ако се качи успешно записваме манипулатора в масив
        if ($fileHnd) {

            // Масив с манипулатора на файла
            $fileHndArr[$fileHnd] = $fileHnd;
            
            // Текстовата част
            $params['content'] = $fileHndArr;
            
            // Обновяваме данните за запис във fileman_Indexes
            $savedId = fileman_Indexes::saveContent($params);
        }
        
        // Отключваме процеса
        core_Locks::release($params['lockId']);
        
        if ($savedId) {
            
            // Връща TRUE, за да укаже на стартиралия го скрипт да изтрие всики временни файлове
            // и записа от таблицата fconv_Process
            return true;
        }
    }
    
    
    /**
     * Връща информация за съдържанието на файла
     * Вика се от fileman_Indexes, за файлове, които нямат запис в модела за съответния тип
     *
     * @param string $fileHnd
     * @param string $type
     */
    public static function getInfoContentByFh($fileHnd, $type)
    {
        if ($type != 'jpg') {
            
            return false;
        }
        
        return fileman_Indexes::getInfoContentByFh($fileHnd, static::$fileType);
    }
}
