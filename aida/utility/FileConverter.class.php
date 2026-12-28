<?php


/**
 * Универсално конвертиране на файл от fileman към друг формат през наличните в
 * системата конвертори (офис пакет, poppler, ImageMagick, Inkscape, PDF генератор).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 *
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_utility_FileConverter
{
    /**
     * Кофа за получените файлове
     */
    const BUCKET = 'exportFiles';


    /**
     * Синоними на разширения, които означават един и същ формат
     */
    protected static $aliases = array('jpeg' => 'jpg', 'tif' => 'tiff', 'htm' => 'html');


    /**
     * Конверторите: от кои формати, към кои формати и с кой метод
     *
     * @return array
     */
    protected static function getConverters()
    {
        $images = array('jpg', 'png', 'gif', 'bmp', 'tiff', 'webp');

        return array(
            array('from' => array('doc', 'docx', 'dot', 'dotx', 'odt', 'ott', 'rtf', 'txt'),
                'to' => array('pdf', 'docx', 'doc', 'odt', 'rtf', 'txt', 'html'), 'method' => 'convertOffice'),
            array('from' => array('xls', 'xlsx', 'xlsm', 'xlt', 'xltx', 'ods', 'ots', 'csv'),
                'to' => array('pdf', 'xlsx', 'xls', 'ods', 'csv', 'html'), 'method' => 'convertOffice'),
            array('from' => array('ppt', 'pptx', 'pps', 'ppsx', 'odp'),
                'to' => array('pdf', 'pptx', 'ppt', 'odp'), 'method' => 'convertOffice'),
            array('from' => array('html'), 'to' => array('pdf'), 'method' => 'convertHtmlToPdf'),
            array('from' => array('html'), 'to' => array('doc'), 'method' => 'convertHtmlToDoc'),
            array('from' => array('html'), 'to' => array('docx', 'odt', 'rtf'), 'method' => 'convertOffice'),
            array('from' => array('pdf'), 'to' => array('txt'), 'method' => 'convertPdfToTxt'),
            array('from' => array('pdf'), 'to' => array('jpg'), 'method' => 'convertPdfToJpg'),
            array('from' => array('pdf'), 'to' => array('svg'), 'method' => 'convertVector'),
            array('from' => $images, 'to' => array_merge($images, array('pdf')), 'method' => 'convertImage'),
            array('from' => array('svg', 'eps', 'ai', 'cdr', 'vsd', 'vsdx'),
                'to' => array('pdf', 'png', 'jpg', 'svg'), 'method' => 'convertVector'),
        );
    }


    /**
     * Нормализира разширение/формат: малки букви, без точка, със синонимите
     *
     * @param string $ext
     *
     * @return string
     */
    public static function normalizeFormat($ext)
    {
        $ext = strtolower(trim((string) $ext, " .\t\n\r"));

        return self::$aliases[$ext] ?? $ext;
    }


    /**
     * Наличните конвертори за даден изходен формат
     *
     * @param string $from
     *
     * @return array - [целеви формат => метод]
     */
    public static function getTargets($from)
    {
        $from = self::normalizeFormat($from);
        $res = array();
        foreach (self::getConverters() as $conv) {
            if (!in_array($from, $conv['from'], true) || !self::isAvailable($conv['method'])) continue;
            foreach ($conv['to'] as $to) {
                if ($to !== $from && !isset($res[$to])) {
                    $res[$to] = $conv['method'];
                }
            }
        }

        return $res;
    }


    /**
     * Дали конверторът е настроен в системата
     *
     * @param string $method
     *
     * @return bool
     */
    protected static function isAvailable($method)
    {
        static $cache = array();
        if (isset($cache[$method])) return $cache[$method];

        switch ($method) {
            case 'convertOffice':
                $class = core_Packs::isInstalled('docoffice') ? docoffice_Setup::get('OFFICE_CONVERTER_CLASS', true) : null;
                $res = $class && cls::load($class, true);
                break;
            case 'convertHtmlToPdf':
                $res = doc_PdfCreator::canConvert();
                break;
            case 'convertPdfToJpg':
                $res = (bool) core_Packs::isInstalled('poppler');
                break;
            default:
                $res = true;
        }

        return $cache[$method] = $res;
    }


    /**
     * Конвертира файла към зададения формат
     *
     * @param string      $fh
     * @param string      $format   - целевият формат (разширение)
     * @param string|null $fileName - име на новия файл; по подразбиране името на източника
     * @param array       $params   - 'page' за PDF към изображение
     *
     * @return array - описание на новия файл или ['error' => ...]
     */
    public static function convert($fh, $format, $fileName = null, $params = array())
    {
        $fRec = $fh ? fileman_Files::fetchByFh($fh) : null;
        if (!$fRec || !fileman_Files::haveRightFor('single', $fRec)) {

            return array('error' => 'File not found or not accessible.', 'reason' => 'not_found');
        }

        $to = self::normalizeFormat($format);
        $from = self::normalizeFormat(fileman_Files::getExt($fRec->name ?? ''));
        if ($to === '') return array('error' => 'format is required.');
        if ($from === '') return array('error' => 'The source file has no extension, so its format is unknown.');
        if ($to === $from) return array('error' => "The file is already in .{$to} format.");

        // Цветовете ги прави само svgpdf
        if (isset($params['colorMode']) || isset($params['embedProfile'])) {
            if ($from !== 'svg' || $to !== 'pdf') {

                return array('error' => 'colorMode and embedProfile apply only to SVG to PDF.', 'code' => 'invalid_arguments', 'stage' => 'conversion');
            }
            if (!core_Packs::isInstalled('svgpdf')) {

                return array('error' => 'Install svgpdf to use SVG to PDF color options.', 'code' => 'missing_package', 'stage' => 'pdf_export');
            }
        }

        $targets = self::getTargets($from);
        if (!isset($targets[$to])) {
            $available = array_keys($targets);
            $msg = "No converter from .{$from} to .{$to}. ";
            $msg .= countR($available) ? ".{$from} files can be converted to: " . implode(', ', $available) . '.' : "There are no available conversions for .{$from} files.";

            return array('error' => $msg, 'sourceFormat' => $from, 'availableFormats' => $available);
        }

        $name = (string) $fileName !== '' ? $fileName : fileman_Files::getFileNameWithoutExt($fRec->fileHnd);
        $name = aida_utility_FileInfo::cleanName($name, $to, 'file', true);
        if (is_array($name)) return $name;

        return static::convertTo($targets[$to], $fRec, $from, $to, $name, $params);
    }


    /**
     * Конвертира с избрания метод и записва новия файл
     *
     * @return array
     */
    protected static function convertTo($method, $fRec, $from, $to, $name, $params)
    {
        try {
            $res = static::$method($fRec, $to, $params);
        } catch (core_exception_Expect $e) {
            reportException($e);
            $res = null;
        }
        $newFh = empty($res['error']) ? self::storeResult($res, $name) : null;
        if ($newFh) {

            return static::describe($newFh, array('sourceFormat' => $from, 'format' => $to));
        }

        return !empty($res['error']) ? $res : array('error' => "The conversion from .{$from} to .{$to} failed.");
    }


    /**
     * Записва резултата на конвертора в кофата с исканото име
     *
     * @param array|null $res - 'path' (+ 'tempDir'), 'content' или 'fh'
     * @param string     $name
     *
     * @return string|null
     */
    protected static function storeResult($res, $name)
    {
        $newFh = null;
        if (!empty($res['path']) && is_file($res['path']) && filesize($res['path'])) {
            $newFh = fileman_Files::absorb($res['path'], self::BUCKET, $name);
        } elseif (isset($res['content']) && is_string($res['content']) && $res['content'] !== '') {
            $newFh = fileman_Files::absorbStr($res['content'], self::BUCKET, $name);
        } elseif (!empty($res['fh'])) {
            $newFh = fileman_Files::copy($res['fh'], self::BUCKET, $name);
        }

        if (!empty($res['tempDir'])) {
            self::deleteTempDir($res['tempDir']);
        }

        return $newFh;
    }


    /**
     * Изтрива временната папка на конвертиращ скрипт, само ако е във временната папка на fconv
     *
     * @param string $dir
     */
    protected static function deleteTempDir($dir)
    {
        $tempRoot = realpath(fconv_Setup::get('TEMP_PATH'));
        $dir = realpath($dir);
        if ($tempRoot && $dir && dirname($dir) === $tempRoot) {
            core_Os::deleteDir($dir);
        }
    }


    /**
     * Офис документи през настроения конвертор на docoffice
     */
    protected static function convertOffice($fRec, $to, $params)
    {
        $class = cls::getClassName(docoffice_Setup::get('OFFICE_CONVERTER_CLASS', true));

        // Старият JODConverter няма изходни филтри за Office Open XML
        if ($class === 'docoffice_Jodconverter' && in_array($to, array('docx', 'xlsx', 'pptx'), true)
            && docoffice_Setup::get('OFFICE_JODCONVERTER_VERSION', true) !== '5.1.1') {
            $alt = array('docx' => 'doc or odt', 'xlsx' => 'xls or ods', 'pptx' => 'ppt or odp');

            return array('error' => "The office converter on this server cannot write .{$to}; convert to {$alt[$to]} instead.");
        }

        $converter = cls::getInterface('docoffice_ConverterIntf', $class);

        // Собствен тип: грешката не замества индексите за прегледа на файла
        $convParams = array('asynch' => false, 'callBack' => null, 'outType' => null,
            'type' => 'aiFileConvert', 'dataId' => $fRec->dataId ?? null, 'createdBy' => core_Users::getCurrent('id'));
        $path = $converter->convertDoc($fRec->fileHnd, $to, $convParams);
        if (!$path) return null;

        // Офис пакетът изнася картинките на HTML в отделни файлове, които иначе се губят
        if ($to === 'html') {
            self::inlineHtmlImages($path);
        }

        return array('path' => $path, 'tempDir' => dirname($path));
    }


    /**
     * Вгражда като data URI картинките, които стоят като файлове до HTML файла
     *
     * @param string $path
     */
    protected static function inlineHtmlImages($path)
    {
        $html = is_file($path) ? file_get_contents($path) : false;
        if (!is_string($html) || $html === '') return;

        $dir = dirname($path);
        $types = array('png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
            'bmp' => 'image/bmp', 'webp' => 'image/webp', 'svg' => 'image/svg+xml');
        $html = preg_replace_callback('/(\bsrc\s*=\s*)(["\'])([^"\'<>]+)\2/i', function ($m) use ($dir, $types) {
            $name = rawurldecode($m[3]);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            // Само файл точно до HTML-а, без пътища и външни адреси
            if (!isset($types[$ext]) || strpbrk($name, '/\\:') !== false || !is_file($dir . '/' . $name)) return $m[0];
            $data = file_get_contents($dir . '/' . $name);
            if (!is_string($data) || $data === '') return $m[0];

            return $m[1] . $m[2] . 'data:' . $types[$ext] . ';base64,' . base64_encode($data) . $m[2];
        }, $html);

        if (is_string($html)) {
            file_put_contents($path, $html);
        }
    }


    /**
     * HTML към PDF през PDF генератора на системата
     */
    protected static function convertHtmlToPdf($fRec, $to, $params)
    {
        $html = self::getHtml($fRec);
        if ($html === null) return null;
        $name = fileman_Files::getFileNameWithoutExt($fRec->fileHnd) . '.pdf';

        return array('fh' => doc_PdfCreator::convert($html, $name));
    }


    /**
     * HTML към Word (.doc)
     */
    protected static function convertHtmlToDoc($fRec, $to, $params)
    {
        $html = self::getHtml($fRec);
        if ($html === null) return null;

        return array('content' => docoffice_Office::htmlToDoc($html, fileman_Files::getFileNameWithoutExt($fRec->fileHnd) . '.html'));
    }


    /**
     * Съдържанието на HTML файл в UTF-8
     *
     * @param stdClass $fRec
     *
     * @return string|null
     */
    protected static function getHtml($fRec)
    {
        $html = fileman_Files::getContent($fRec->fileHnd);
        if (!is_string($html) || $html === '') return null;

        // Валиден UTF-8 не се разпознава: при много base64 данни detect() бърка кодировката (напр. CP1256)
        return mb_check_encoding($html, 'UTF-8') ? $html : i18n_Charset::convertToUtf8($html);
    }


    /**
     * Текстът на PDF файл
     */
    protected static function convertPdfToTxt($fRec, $to, $params)
    {
        return self::runScript($fRec->fileHnd, 'pdftotext -enc UTF-8 [#INPUTF#] [#OUTPUTF#]', 'pdftotext', $to);
    }


    /**
     * Страница от PDF като JPG
     */
    protected static function convertPdfToJpg($fRec, $to, $params)
    {
        $page = max(1, (int) ($params['page'] ?? 1));
        cls::load('poppler_Api');
        $error = null;
        $fh = poppler_Api::convertPdfToJpg($fRec->fileHnd ?? '', array('page' => $page), $error);

        return $fh ? array('fh' => $fh) : $error;
    }


    /**
     * Растерни изображения през ImageMagick
     */
    protected static function convertImage($fRec, $to, $params)
    {
        $cmd = 'convert [#INPUTF#] -auto-orient';

        // Форматите без многостраничност вземат само първия кадър
        if (!in_array($to, array('pdf', 'tiff', 'gif'), true)) {
            $cmd .= ' -delete 1--1';
        }

        // Без прозрачност - върху бял фон, а не черен
        if (in_array($to, array('jpg', 'bmp', 'pdf'), true)) {
            $cmd .= ' -background white -alpha remove -alpha off';
        }

        return self::runScript($fRec->fileHnd, $cmd . ' [#OUTPUTF#]', 'convert', $to);
    }


    /**
     * Векторни формати през Inkscape
     */
    protected static function convertVector($fRec, $to, $params)
    {
        $fh = $fRec->fileHnd;

        // Inkscape получава работно копие, когато файлът има картинки, които той би изпуснал
        if (self::normalizeFormat(fileman_Files::getExt($fRec->name ?? '')) === 'svg') {
            $fixed = aida_utility_InkscapeSvg::fixForInkscape(fileman_Files::getContent($fh));
            if ($fixed !== null) {
                $fh = fileman_Files::absorbStr($fixed, self::BUCKET, $fRec->name);
            }
        }

        switch ($to) {
            case 'pdf':
                $res = fileman_webdrv_Inkscape::toPdf($fh);
                break;
            case 'png':
                $res = fileman_webdrv_Inkscape::toPng($fh);
                break;
            case 'jpg':
                $res = fileman_webdrv_Inkscape::toJpg($fh);
                break;
            default:
                $res = fileman_webdrv_Inkscape::toSvgConvert($fh);
        }

        return array('fh' => $res);
    }


    /**
     * Синхронно изпълнение на една команда с входен и изходен файл
     *
     * @param string $fh - манипулатор или временен файл
     * @param string $lineExec - с [#INPUTF#] и [#OUTPUTF#]
     * @param string $program
     * @param string $toExt
     * @param bool   $pdfPreview - при забранено четене на PDF може да се опита с Poppler
     *
     * @return array|null
     */
    protected static function runScript($fh, $lineExec, $program, $toExt, $pdfPreview = false)
    {
        $Script = cls::get('fconv_Script');
        $Script->setFile('INPUTF', $fh);
        if ($program === 'pdftocairo') {
            // С -singlefile pdftocairo сам добавя разширението към префикса.
            $Script->stopRemote = true;
            $Script->setProgram('pdftocairo', poppler_Setup::get('PDFTOCAIRO_PATH'));
            $prefix = $Script->tempDir . 'page';
            $Script->setFile('OUTPUTF', $prefix);
            $outFilePath = $prefix . '.' . $toExt;
        } else {
            $outFilePath = $Script->tempDir . 'converted.' . $toExt;
            $Script->setFile('OUTPUTF', $outFilePath);
        }
        $errFilePath = fileman_webdrv_Generic::getErrLogFilePath($outFilePath);
        $Script->lineExec($lineExec, array('errFilePath' => $errFilePath));
        $Script->setCheckProgramsArr($program);

        if ($Script->run(false) === false) {
            self::deleteTempDir($Script->tempDir);

            return array('error' => "The required converter ({$program}) is unavailable. Ask an administrator to check its installation and configuration.",
                'reason' => 'converter_unavailable');
        }

        if (!is_file($outFilePath) || !filesize($outFilePath)) {
            $details = is_file($errFilePath) ? (string) file_get_contents($errFilePath) : 'No non-empty output file.';
            self::deleteTempDir($Script->tempDir);
            if ($pdfPreview && preg_match('/security policy [`\'"]PDF[\'"]/i', $details) && core_Packs::isInstalled('poppler')) {

                return array('reason' => 'pdf_policy');
            }
            log_System::add(__CLASS__, 'Conversion with ' . $program . ' failed: ' . $details, null, 'err');

            return array('error' => "The converter ({$program}) did not produce a non-empty .{$toExt} file. Check that the source is valid and supported; technical details are in the conversion log.",
                'reason' => 'conversion_failed');
        }

        return array('path' => $outFilePath, 'tempDir' => $Script->tempDir);
    }


    /**
     * PDF от HTML с генератора на системата
     *
     * @param string      $html
     * @param string|null $name
     *
     * @return array
     */
    public static function htmlToPdf($html, $name = null)
    {
        $name = (string) $name !== '' ? $name : 'pdf.pdf';
        try {
            $fh = doc_PdfCreator::convert($html, $name);
        } catch (core_exception_Expect $e) {
            reportException($e);
            $fh = null;
        }

        return static::describe($fh);
    }


    /**
     * Word (.doc) от HTML
     *
     * @param string      $html
     * @param string|null $name
     *
     * @return array
     */
    public static function htmlToWord($html, $name = null)
    {
        try {
            $fh = docoffice_Office::htmlToDoc($html, (string) $name !== '' ? $name : 'html.html', self::BUCKET);
        } catch (core_exception_Expect $e) {
            reportException($e);
            $fh = null;
        }

        return static::describe($fh);
    }


    /** Хендлърът, името и размерът на новия файл */
    protected static function describe($fh, $extra = array())
    {
        $rec = $fh ? fileman_Files::fetchByFh($fh) : null;
        if (!$rec) return array('error' => 'The file was not created. Ask an administrator to check the converters of the system.', 'reason' => 'conversion_failed');

        return array('fileHandle' => $rec->fileHnd, 'fileName' => $rec->name, 'size' => isset($rec->fileLen) ? (int) $rec->fileLen : null) + $extra;
    }
}
