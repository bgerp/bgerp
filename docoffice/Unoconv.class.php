<?php


/**
 * Плъгин за конвертиране на офис документи с помощта на unoconv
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
class docoffice_Unoconv extends core_Manager
{
    public $interfaces = 'docoffice_ConverterIntf';
    
    
    public $title = 'Unoconv';
    
    
    /**
     * Конвертиране на офис документи с помощта на unoconv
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
        $toExt = strtolower($toExt);
        $params += array('asynch' => true, 'outType' => null, 'callBack' => '');
        $Script = cls::get('fconv_Script');
        $worker = docoffice_Setup::getRestrictedOfficeCommand($Script);
        if (!$worker) {
            docoffice_Office::prepareOffice();
        }
        $pythonPath = docoffice_Setup::get('OFFICE_CONVERTER_PYTHON', true);
        $unoconv = docoffice_Setup::get('OFFICE_CONVERTER_UNOCONV', true);
        
        // Пътя до файла, в който ще се записва получения текст
        $outFilePath = $Script->tempDir . fileman_Files::getFileNameWithoutExt($fileHnd) . ".{$toExt}";
        
        // Задаваме файловете и параметрите
        $Script->setFile('INPUTF', $fileHnd);
        $Script->setParam('TOEXT', $toExt, true);
        $Script->setParam('UNOCONV', $unoconv, true);
        $lineExecStr = '[#UNOCONV#] -f [#TOEXT#]';
        if ($worker) {
            $Script->setFile('OUTPUTF', $outFilePath);
            $lineExecStr .= ' [#INPUTF#] [#OUTPUTF#]';
        } else {
            $port = docoffice_Office::getOfficePort();
            if ($port) {
                $Script->setParam('PORT', $port);
                $lineExecStr .= ' -p [#PORT#]';
            }
            $lineExecStr .= ' [#INPUTF#]';
        }
        
        if ($pythonPath) {
            $Script->setParam('PYTHON', $pythonPath, true);
            $lineExecStr = "[#PYTHON#] {$lineExecStr}";
        }
        if ($worker) {
            $lineExecStr = $worker . ' unoconv ' . $lineExecStr;
        }
        
        $errFilePath = fileman_webdrv_Generic::getErrLogFilePath($outFilePath);
        
        // Скрипта, който ще конвертира
        $Script->lineExec($lineExecStr, array('LANG' => 'en_US.UTF-8', 'HOME' => $Script->tempPath, 'errFilePath' => $errFilePath));
        
        // Функцията, която ще се извика след приключване на операцията
        $Script->callBack('docoffice_Unoconv::afterConvertDoc');
        
        $params['errFilePath'] = $errFilePath;
        
        // Други необходими променливи
        $Script->params = serialize($params);
        $Script->outFilePath = $outFilePath;
        $Script->fh = $fileHnd;
        
        $duration = $worker ? 210 : 100;
        static::lockUnoconv($duration, 60);
        docoffice_Office::lockOffice($duration, 60);
        
        // Увеличаваме броя на направените конвертирания с единица
        if (!$worker) {
            docoffice_Office::increaseConvertCount();
        }
        
        $Script->setCheckProgramsArr($unoconv);
        
        // Стартираме скрипта синхронно
        if ($Script->run($params['asynch']) === false) {
            static::unlockUnoconv();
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
        
        // Отключваме unoconv
        docoffice_Unoconv::unlockUnoconv();
        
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
     * Заключваме UNOCONV
     *
     * @param int $maxDuration - Максималното време за което ще се опитаме да заключим
     * @param int $maxTray     - Максималният брой опити, за заключване
     */
    public static function lockUnoconv($maxDuration = 50, $maxTray = 30)
    {
        core_Locks::obtain('unoconv', $maxDuration, 3 * $maxTray, $maxTray, false);
    }
    
    
    /**
     * Отключваме UNOCONV
     */
    public static function unlockUnoconv()
    {
        core_Locks::release('unoconv');
    }
}
