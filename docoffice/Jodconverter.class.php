<?php


/**
 * Плъгин за конвертиране на офис документи с помощта на JodConverter
 *
 * @category  vendors
 * @package   docoffice
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class docoffice_Jodconverter extends core_Manager
{
    public $interfaces = 'docoffice_ConverterIntf';
    
    
    public $title = 'JodConverter';
    
    
    /**
     * Конвертиране на офис документи с помощта на Jodconverter
     *
     * @param string $fileHnd - Манупулатора на файла, който ще се конвертира
     * @param string      $toExt   - Разширението, в което ще се конвертира
     * @param array       $params  - Други параметри
     *                             $params['callBack'] - Класа и функцията, която ще се извикат след приключване на конвертирането
     *                             $params['fileInfoId'] - id към bgerp_FileInfo
     *                             $params['asynch'] - Дали скрипта да се стартира асинхронно или не
     */
    public static function convertDoc($fileHnd, $toExt, $params = array())
    {
        // Разширението да е в долния регистър
        $toExt = strtolower($toExt);
        $params += array('asynch' => true, 'outType' => null);
        $modern = docoffice_Setup::get('OFFICE_JODCONVERTER_VERSION', true) === '5.1.1';
        
        $Script = cls::get('fconv_Script');
        $worker = docoffice_Setup::getRestrictedOfficeCommand($Script);
        $sharedOffice = !$modern && !$worker;
        if ($sharedOffice) {
            docoffice_Office::prepareOffice();
        }
        
        // Вземаме целия път до jodconverter
        $jodPath = docoffice_Setup::getJodconverterPath();
        
        // Пътя до изходния файл
        $outFilePath = $Script->tempDir . fileman_Files::getFileNameWithoutExt($fileHnd) . '.' . $toExt;
        
        // Задаваме файловете и параметрите
        $Script->setFile('INPUTF', $fileHnd);
        $Script->setFile('OUTPUTF', $outFilePath);
        
        // Задаваме пътя, като параметър
        $Script->setParam('JODPATH', $jodPath, true);
        
        // Защитеният процес избира собствен порт при стартиране на задачата.
        if ($modern) {
            $lineExecStr = 'java -cp [#JODPATH#] org.jodconverter.cli.Convert';
            if (!$worker) {
                $Script->setParam('PORT', docoffice_Office::findEmptyPort());
                $lineExecStr .= ' --port [#PORT#]';
            }
            $lineExecStr .= ' --existing-process-action fail';
        } else {
            $lineExecStr = 'java -jar [#JODPATH#]';
            $sourceName = strstr($fileHnd, '/') ? $fileHnd : fileman_Files::fetchByFh($fileHnd, 'name');
            $extension = strtolower(pathinfo((string) $sourceName, PATHINFO_EXTENSION));
            // The bundled legacy CLI rejects extensions missing from its built-in registry.
            if (in_array($extension, array('dotx', 'potx', 'pages', 'numbers'), true)) {
                $Script->setParam('REGISTRY', getFullPath('docoffice/jodconverter/3.0b4/conf/document-formats.js'), true);
                $lineExecStr .= ' -r [#REGISTRY#]';
            }
        }
        if ($worker) {
            $lineExecStr = $worker . ' jod ' . $lineExecStr;
        }
        $lineExecStr .= ' [#INPUTF#] [#OUTPUTF#]';
        
        $errFilePath = fileman_webdrv_Generic::getErrLogFilePath($outFilePath);
        
        // Скрипта, който ще конвертира
        $Script->lineExec($lineExecStr, array('LANG' => $modern ? 'C.UTF-8' : 'en_US.UTF-8', 'HOME' => $Script->tempPath, 'errFilePath' => $errFilePath));
        
        // Функцията, която ще се извика след приключване на операцията
        $Script->callBack('docoffice_Jodconverter::afterConvertDoc');
        
        $params['errFilePath'] = $errFilePath;
        
        // Други необходими променливи
        $Script->params = serialize($params);
        $Script->outFilePath = $outFilePath;
        $Script->fh = $fileHnd;
        
        // Защитеният процес има до 180 секунди за конвертиране и време за спиране.
        $duration = $worker ? 210 : 100;
        static::lockJodconverter($duration, 60);
        docoffice_Office::lockOffice($duration, 60);
        
        // Увеличаваме броя на направените конвертирания с единица
        if ($sharedOffice) {
            docoffice_Office::increaseConvertCount();
        }
        
        // Стартираме скрипта синхронно
        $Script->setCheckProgramsArr('java');
        
        // Стартираме скрипта асинхронно
        if ($Script->run($params['asynch']) === false) {
            static::unlockJodconverter();
            docoffice_Office::unlockOffice();
            if ($params['outType']) {
                $params['type'] = $params['outType'];
            }
            fileman_Indexes::createError($params);
            
            return;
        }
        
        return $Script->outFilePath;
    }
    
    
    /**
     * Получава управелението след приключване на конвертирането.
     *
     * @param fconv_Script $script - Парамтри
     *
     * @return bool
     */
    public static function afterConvertDoc($script)
    {
        // Отключва офис пакета
        docoffice_Office::unlockOffice();
        
        // Отключваме Jodconverter
        docoffice_Jodconverter::unlockJodconverter();
        
        // Десериализираме параметрите
        $params = unserialize($script->params);
        
        // Ако има callBack функция
        if (!empty($params['callBack'])) {
            
            // Разделяме класа от метода
            $funcArr = explode('::', $params['callBack']);
            
            // Обект на класа
            $object = cls::get($funcArr[0]);
            
            // Метода
            $method = $funcArr[1];
            
            // Извикваме callBack функцията и връщаме резултата
            $result = call_user_func_array(array($object, $method), array($script));
            
            return $result;
        }
    }
    
    
    /**
     * Заключваме JodConverter
     *
     * @param int $maxDuration - Максималното време за което ще се опитаме да заключим
     * @param int $maxTray     - Максималният брой опити, за заключване
     */
    public static function lockJodconverter($maxDuration = 50, $maxTray = 30)
    {
        core_Locks::obtain('jodconverter', $maxDuration, 3 * $maxTray, $maxTray, false);
    }
    
    
    /**
     * Отключваме JodConverter
     */
    public static function unlockJodconverter()
    {
        core_Locks::release('jodconverter');
    }
}
