<?php


/**
 * Генериране на PDF файлове от HTML файл чрез web kit
 *
 *
 * @category  bgerp
 * @package   doc
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class doc_PdfCreator extends core_Manager
{
    const PDF_BUCKET = 'pdf';
    
    
    /**
     * Заглавие
     */
    public $title = 'Генерирани PDF документи';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'doc_Wrapper, plg_Created, plg_RowTools2';
    
    
    /**
     * Кой има право да го чете?
     */
    public $canRead = 'admin, ceo';
    
    
    /**
     * Кой има право да го променя?
     */
    public $canEdit = 'no_one';
    
    
    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'admin';
    
    
    /**
     * Кой има право да го види?
     */
    public $canView = 'admin, ceo';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'admin, ceo';
    
    
    /**
     * Кой има право да изтрива?
     */
    public $canDelete = 'no_one';
    
    
    /**
     * Кой има права за имейли-те?
     */
    public $canEmail = 'admin, ceo';
    
    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('name', 'varchar', 'caption=Име,mandatory');
        $this->FLD('fileHnd', 'fileman_FileType(bucket=' . self::PDF_BUCKET . ')', 'caption=Файл,mandatory');
        $this->FLD('md5', 'varchar(32)', 'caption=MD5');
        
        $this->setDbUnique('md5');
    }
    
    
    /**
     * Създава pdf файл и връща манипулатора му
     */
    public static function convert($html, &$name)
    {
        // Шаблона
        $htmlET = $html;
        
        $html = (string) $html;
        
        // Различните генератори и режими могат да вградят различни ресурси.
        $generator = doc_Setup::get('BGERP_PDF_GENERATOR', true);
        $class = is_numeric($generator) ? core_Classes::getName($generator) : $generator;
        $prefix = '';
        if ($class === 'webkittopdf_Converter' && webkittopdf_Setup::isOffline()) {
            $prefix = 'webkit-offline:';
        } elseif ($class === 'chromephp_Browser' && chromephp_Setup::isOffline()) {
            $prefix = 'chrome-offline:';
        }
        $md5 = md5($prefix . "<div class='wide'>" . $html . '</div>');
        $fileHnd = self::fetchField("#md5='{$md5}'", 'fileHnd');
        if ($fileHnd && isDebug()) {
            doc_PdfCreator::delete("#fileHnd = '{$fileHnd}'");
            $fileHnd = null;
        }
        
        //Ако не съществува
        if (!$fileHnd) {
            $css = self::getCssStr($htmlET);
            
            $html = self::removeFormAttr($html);
            
            //Добавяме всички стилове inline
            $html = self::wrapHtmlForInlining($html);
            
            // Инстанция на класа
            $CssToInlineInst = cls::get(csstoinline_Setup::get('CONVERTER_CLASS'));
            
            // Стартираме процеса
            $html = $CssToInlineInst->convert($html, $css);
            
            $html = str::cut($html, '<div id="begin">', '<div id="end">');
            
            $name = self::createPdfName($name);
            
            $PdfCreatorInst = cls::getInterface('doc_ConvertToPdfIntf', $generator);
            
            // Емулираме xhtml режим
            Mode::push('text', 'xhtml');
            
            $jsArr = array();
            
            if ($htmlET instanceof core_ET) {
                // Вземаме всички javascript файлове, които ще се добавят
                $jsArr['JS'] = $htmlET->getArray('JS', false);
                
                // Вземаме всеки JQUERY код, който ще се добави
                $jsArr['JQUERY_CODE'] = $htmlET->getArray('JQUERY_CODE', false);
            }
            
            try {
                // Стартираме конвертирането
                $fileHnd = $PdfCreatorInst->convert($html, $name, self::PDF_BUCKET, $jsArr);
            } catch (core_exception_Expect $e) {
                reportException($e);
                
                throw new $e($e->getMessage());
            } finally {
                Mode::pop('text');
            }
            
            // Неуспешното конвертиране не се записва - иначе заема md5-а и следващите опити падат
            if (!empty($fileHnd)) {
                doc_PdfCreator::delete(array("#md5 = '[#1#]'", $md5));

                //Записваме данните за текущия файл
                $rec = new stdClass();
                $rec->name = $name;
                $rec->md5 = $md5;
                $rec->fileHnd = $fileHnd;

                doc_PdfCreator::save($rec);
            }
        }
        
        return $fileHnd;
    }


    /**
     * Поставя обвивката в body, без да влага цял HTML документ в div.
     *
     * @param string $html
     * @return string
     */
    protected static function wrapHtmlForInlining($html)
    {
        $fragment = '<div id="begin"><div class=\'wide\'>' . $html . '</div><div id="end">';
        if (!preg_match('/<!doctype\s+html\b|<(html|head|body)\b/i', $html)) {
            return $fragment;
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (!$dom->documentElement) {
            return '<html><head></head><body>' . $fragment . '</body></html>';
        }

        $body = $dom->getElementsByTagName('body')->item(0);
        if (!$body) {
            $body = $dom->createElement('body');
            $dom->documentElement->appendChild($body);
        }
        $wide = $dom->createElement('div');
        $wide->setAttribute('class', 'wide');
        while ($body->firstChild) {
            $wide->appendChild($body->firstChild);
        }
        $begin = $dom->createElement('div');
        $begin->setAttribute('id', 'begin');
        $end = $dom->createElement('div');
        $end->setAttribute('id', 'end');
        $begin->appendChild($wide);
        $begin->appendChild($end);
        $body->appendChild($begin);

        return $dom->saveHTML($dom->documentElement);
    }
    
    
    /**
     * Проверява дали може да се направи конвертирането
     *
     * @return bool
     */
    public static function canConvert()
    {
        try {
            $PdfCreatorInst = cls::getInterface('doc_ConvertToPdfIntf', doc_Setup::get('BGERP_PDF_GENERATOR', true));
            
            $res = $PdfCreatorInst->isEnabled();
        } catch (core_exception_Expect $e) {
            reportException($e);
            $res = false;
        }
        
        return $res;
    }
    
    
    /**
     * Връща всичкия css
     *
     * @param string|core_ET $html
     *
     * @return string
     */
    public static function getCssStr($html)
    {
        //Вземаме всичките css стилове
        $css = getFileContent('css/common.css') .
            "\n" . getFileContent('css/Application.css');
        
        // Ако е инстанция на core_ET
        if ($html instanceof core_ET) {
            
            // Вземаме масива с всички чакащи CSS файлове
            $cssArr = $html->getArray('CSS', false);
            foreach ((array) $cssArr as $cssPath) {
                try {
                    
                    // Опитваме се да вземаме съдържанието на CSS
                    $css .= "\n" . getFileContent($cssPath);
                } catch (core_exception_Expect $e) {
                    
                    // Ако възникне грешка, добавяме в лога
                    self::logErr("Не може да се взема CSS файла: {$cssPath}");
                }
            }
            
            // Вземаме всички стилове
            $styleArr = $html->getArray('STYLES', false);
            foreach ((array) $styleArr as $styles) {
                $css .= "\n" . $styles;
            }
        }
        
        $css .= "\n" . getFileContent('css/email.css') .
            "\n" . getFileContent('css/pdf.css');
        
        return $css;
    }
    
    
    /**
     * Изчиства всико което е между <form> ... </form>
     */
    public static function removeFormAttr($html)
    {
        // Шаблон за намиране на <form ... </form>
        $pattern = '/\<form.*\<\/form\>/is';
        
        // Премахваме всико което е между <form> ... </form>
        $res = preg_replace_callback($pattern, array(get_called_class(), 'removeMatchedFormAttr'), $html);
        
        if (($res === null) || ($res === false)) {
            $res = $html;
        }
        
        return $res;
    }
    
    
    /**
     * Премахва form елементите, ако вътре няма нещо с клас `staticFormView`
     *
     * @param array $matches
     *
     * @return string
     */
    protected static function removeMatchedFormAttr($matches)
    {
        if ($matches[0]) {
            if (!preg_match('/class\s*=\s*(\'|\")staticFormView(\'|\")/i', $matches[0], $m)) {
                
                return '';
            }
        }
        
        return $matches[0];
    }
    
    
    /**
     * Преобразува името на файла да е с разширение .pdf
     */
    public static function createPdfName($name)
    {
        $name = mb_strtolower($name);
        
        //Проверява разширението дали е PDF
        if (($dotPos = mb_strrpos($name, '.')) !== false) {
            //Вземаме разширението
            $ext = mb_strtolower(mb_substr($name, $dotPos + 1));
            
            //Ако разширението е pdf връщаме
            if ($ext == 'pdf') {
                
                return $name;
            }
        }
        
        $name = $name . '.pdf';
        
        return $name;
    }
    
    
    /**
     * След началното установяване на този мениджър, ако е зададено -
     * той сетъпва външния пакет, чрез който ще се генерират pdf-те
     */
    public static function on_AfterSetupMVC($mvc, &$res)
    {
        //Създаваме, кофа, където ще държим всички генерирани PDF файлове
        $Bucket = cls::get('fileman_Buckets');
        $res .= $Bucket->createBucket(self::PDF_BUCKET, 'PDF-и на документи', null, '104857600', 'user', 'user');
    }
}
