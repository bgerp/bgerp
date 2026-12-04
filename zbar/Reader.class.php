<?php


/**
 * Клас 'zbar_Reader' - Прочитана на баркодове от файл
 *
 * @category  vendors
 * @package   zbar
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2012 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class zbar_Reader
{
    /**
     * Масив със стойности, които ще се приемат за тип на баркод
     */
    protected static $barcodesArr = array('qr', 'ean', 'code', 'datamatrix', 'std', 'int', 'msi', 'codabar');


    /**
     * Резолюция, с която се рендират страниците на PDF за търсене на баркодове
     */
    protected static $pdfDensity = 300;


    /**
     * Максимален брой страници от PDF, в които се търсят баркодове
     */
    protected static $maxPdfPages = 10;


    /**
     * Проверява дали файлът е PDF по сигнатурата му
     *
     * @param string $filePath
     *
     * @return bool
     */
    protected static function isPdf($filePath)
    {
        $head = @file_get_contents($filePath, false, null, 0, 1024);

        return is_string($head) && (strpos($head, '%PDF-') !== false);
    }


    /**
     * Рендира първите страници на PDF като PNG в сиво
     *
     * @param string $pdfPath      - Пътя до PDF файла
     * @param string $outDir       - Папката за изображенията
     * @param string $timeLimitScr - Скрипт за ограничаване на времето
     *
     * @return array - Пътищата до изображенията на страниците
     */
    protected static function renderPdfPages($pdfPath, $outDir, $timeLimitScr)
    {
        core_Os::requireDir($outDir);

        $gs = escapeshellcmd(fileman_Setup::get('GHOSTSCRIPT_PATH'));
        $density = (int) self::$pdfDensity;
        $lastPage = (int) self::$maxPdfPages;
        $outPattern = escapeshellarg($outDir . '/page-%03d.png');

        $exec = $timeLimitScr . "{$gs} -q -dSAFER -dBATCH -dNOPAUSE -sDEVICE=pnggray -r{$density} -dFirstPage=1 -dLastPage={$lastPage} -sOutputFile={$outPattern} " . escapeshellarg($pdfPath) . ' 2>&1';

        $execOut = array();
        $execCode = 0;
        exec($exec, $execOut, $execCode);

        $pagesArr = glob($outDir . '/page-*.png');
        if (!is_array($pagesArr)) {
            $pagesArr = array();
        }

        if ($execCode || empty($pagesArr)) {
            log_System::add(get_called_class(), "Грешка при рендиране на PDF за баркодове (exit code {$execCode}): " . implode("\n", $execOut), null, 'warning');
        }

        return $pagesArr;
    }

    
    /**
     * Връща баркодовете във файла
     *
     * @param fileHnd - Манупулатор на файла, в който ще се търсят баркодове
     *
     * @return array $barcodesArr - Масив с типовете и баркодовете във файла
     */
    public static function getBarcodesFromFile($fh)
    {
        // Масива с намерените баркодове
        $barcodesArr = array();
        
        // Екстрактваме файла и вземаме пътя до екстрактнатия файл
        $filePath = fileman::extract($fh);
        
        if (!$filePath) {
            
            return $barcodesArr;
        }
        
        $timeLimitScr = fconv_Script::getTimeLimitScript();
        if ($timeLimitScr) {
            $timeLimitScr .= ' ';
        }

        // Временните файлове на ImageMagick (magick-*) в папката на извлечения файл, която се трие и при убит zbarimg
        $tmpDir = dirname($filePath);
        $magickTmpDir = $tmpDir . '/magick';
        core_Os::requireDir($magickTmpDir);

        // zbarimg рендира PDF през ImageMagick с 900 dpi (~600MB на страница), затова страниците се рендират предварително с gs
        $scanPaths = array($filePath);
        if (self::isPdf($filePath)) {
            $scanPaths = self::renderPdfPages($filePath, $tmpDir . '/pages', $timeLimitScr);
        }

        $allBarcodesArr = array();
        $errorCode = -1;
        if (!empty($scanPaths)) {
            $scanPathsEsc = implode(' ', array_map('escapeshellarg', $scanPaths));

            // Изпълняваме командата за намиране на баркодове
            exec('MAGICK_TMPDIR=' . escapeshellarg($magickTmpDir) . ' ' . $timeLimitScr . 'zbarimg -q ' . $scanPathsEsc, $allBarcodesArr, $errorCode);
        }

        // Изтриване на временния файл
        fileman::deleteTempPath($filePath);
        
        if (($errorCode !== 0) && ($errorCode !== 4)) {
            log_System::add('zbar_Reader', "Грешка (№{$errorCode}) при извличане на баркод от URL - '{$filePath}'", null, 'debug');
            
            throw new fileman_Exception('Възникна грешка при обработка.');
        }
        
        // Ако има окрит баркод
        if ((is_array($allBarcodesArr)) && countR($allBarcodesArr)) {
            $fBarcodeStr = '';
            
            // Обикаляме намерените баркодове
            foreach ($allBarcodesArr as $key => $barcode) {
                
                // Разделяме типа на баркода от съдържанието му
                list($barcodeType, $barcodeStr) = explode(':', (string) $barcode, 2) + array('', '');
                
                $barcodeType = trim($barcodeType);
                
                if (($barcodeType == '**** Error') || ($barcodeType == 'Output may be incorrect.')) {
                    continue;
                }
                
                $isBarcodeType = false;
                foreach (self::$barcodesArr as $bStr) {
                    if (stripos($barcodeType, $bStr) === 0) {
                        $isBarcodeType = true;
                        break;
                    }
                }
                
                if (!$isBarcodeType) {
                    if ($barcodeType || $barcodeStr) {
                        $fBarcodeStr .= "\n" . $barcodeType . ':' . $barcodeStr;
                    }
                    
                    continue;
                }
                if (!is_object($barcodesArr[$key] ?? null)) {
                    $barcodesArr[$key] = new stdClass();
                }
                
                if (!empty($fBarcodeStr)) {
                    $barcodeStr .= $fBarcodeStr;
                    $fBarcodeStr = '';
                }
                
                // Записваме намерените резултатис
                $barcodesArr[$key]->type = $barcodeType;
                $barcodesArr[$key]->code = $barcodeStr;
            }
            
            $barcodesArr = array_reverse($barcodesArr);
            
            if (!empty($fBarcodeStr)) {
                if (!empty($barcodesArr)) {
                    end($barcodesArr);
                    $key = key($barcodesArr);
                    $barcodesArr[$key]->code .= $fBarcodeStr;
                }
            }
        }
        
        return $barcodesArr;
    }
}
