<?php


/**
 * Път до изпълнимия файл на tifig
 * 
 * @see https://github.com/monostream/tifig
 */
defIfNot('TIFIG_PATH', 'tifig');


/**
 * Път до изпълнимия файл на heif-convert (с приоритет пред tifig)
 */
//defIfNot('LIBHEIF_PATH', '/usr/local/bin/heif-convert');


/**
 * Драйвер за работа с .heic файлове.
 *
 * @category  vendors
 * @package   fileman
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2018 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fileman_webdrv_Heic extends fileman_webdrv_ImageT
{
    
    
    /**
     * Стартира конвертиране към JPG формат
     *
     * @param object $fRec   - Записите за файла
     * @param array  $params - Допълнителни параметри
     */
    public static function startConvertingToJpg($fRec, $params)
    {
        $libheif = defined('LIBHEIF_PATH') ? LIBHEIF_PATH : '';
        if (!$libheif) {
            // PHP-FPM може да изчисти PATH
            $path = (string) getenv('PATH');
            if ($path === '') {
                $path = '/usr/local/bin:/usr/bin:/bin';
            }
            // Current libheif uses heif-dec; older releases ship heif-convert.
            foreach (array('heif-dec', 'heif-convert') as $program) {
                $binary = PHP_OS_FAMILY === 'Windows' ? $program . '.exe' : $program;
                foreach (explode(PATH_SEPARATOR, $path) as $dir) {
                    if ($dir !== '' && is_executable(trim($dir, '"') . DIRECTORY_SEPARATOR . $binary)) {
                        $libheif = $program;
                        break 2;
                    }
                }
            }
        }
        if (!TIFIG_PATH && !$libheif) {
            fileman_webdrv_Heic::logAlert('Няма зададена стойност за "TIFIG_PATH" и "LIBHEIF_PATH"');
            
            core_Locks::release($params['lockId']);
            
            fileman_Indexes::createError($params);

            return ;
        }

        // Инстанция на класа
        $Script = cls::get('fconv_Script');

        // Вземаме името на файла без разширението
        $name = fileman_Files::getFileNameWithoutExt($fRec->fileHnd);

        // Задаваме пътя до изходния файла
        // libheif adds its own page numbers only when the input contains multiple images.
        $outFilePath = $Script->tempDir . $name . ($libheif ? '.jpg' : '-0.jpg');

        // Задаваме placeHolder' ите за входния и изходния файл
        $Script->setFile('INPUTF', $fRec->fileHnd);
        $Script->setFile('OUTPUTF', $outFilePath);

        $errFilePath = self::getErrLogFilePath($outFilePath);

        if ($libheif) {
            $Script->setProgram('heif-convert', $libheif);
            $Script->setCheckProgramsArr('heif-convert');

            $Script->lineExec('heif-convert [#INPUTF#] [#OUTPUTF#]', array('errFilePath' => $errFilePath));
        } else {
            $Script->setProgram('tifig', rtrim(TIFIG_PATH, '/'));
            $Script->setCheckProgramsArr('tifig');

            $Script->lineExec('tifig -i [#INPUTF#] -o [#OUTPUTF#]', array('errFilePath' => $errFilePath));
        }

        // Функцията, която ще се извика след приключване на обработката на файла
        $Script->callBack($params['callBack']);
        
        $params['errFilePath'] = $errFilePath;
        
        // Други необходими променливи
        $Script->params = serialize($params);
        $Script->fName = $name;
        $Script->outFilePath = $outFilePath;
        $Script->fh = $fRec->fileHnd;
        
        // Стартираме скрипта асинхронно
        if ($Script->run() === false) {
            fileman_Indexes::createError($params);
            core_Locks::release($params['lockId']);
        }
    }
}
