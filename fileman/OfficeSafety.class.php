<?php


/**
 * Ограничен прочит на OOXML и OpenDocument без разархивиране на диск и без изпълнение.
 *
 * @category  bgerp
 * @package   fileman
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class fileman_OfficeSafety
{
    const FLAT = array('fods', 'fodt', 'fodp', 'fodg');

    const PARTS = array(
        'docx' => 'word/document.xml', 'dotx' => 'word/document.xml',
        'xlsx' => 'xl/workbook.xml', 'xltx' => 'xl/workbook.xml',
        'pptx' => 'ppt/presentation.xml', 'potx' => 'ppt/presentation.xml', 'ppsx' => 'ppt/presentation.xml',
        'odt' => 'content.xml', 'ott' => 'content.xml', 'ods' => 'content.xml', 'ots' => 'content.xml',
        'odp' => 'content.xml', 'otp' => 'content.xml', 'odg' => 'content.xml', 'otg' => 'content.xml',
    );

    const MAX_FILE = 100 * 1024 * 1024;
    const MAX_XML = 48 * 1024 * 1024;
    const MAX_TOTAL = 192 * 1024 * 1024;
    const MAX_PARTS = 4096;
    const ACTIVE_FUNCTION = '~\b(?:WEBSERVICE|FILTERXML|RTD|IMAGE|HYPERLINK|CALL|REGISTER(?:\.ID)?|EXEC|RUN|IMPORT(?:XML|DATA|HTML|RANGE)|DDE)\s*\(~i';


    /** Проверка на изнасяните CSV/TSV без стартиране на офис програма. */
    public static function checkDelimited($path)
    {
        if (!$path || !is_readable($path) || filesize($path) > self::MAX_FILE || !($stream = fopen($path, 'rb'))) {

            return false;
        }
        try {
            while (($line = fgets($stream, 1048577)) !== false) {
                if (strlen($line) >= 1048576 || strpos($line, "\0") !== false) {

                    return false;
                }
                $line = str_replace("\xEF\xBB\xBF", '', $line);
                if (preg_match('~(?:^|[,;:\t|])[\x01-\x20"]*[=+@-]~', $line)
                    && (preg_match(self::ACTIVE_FUNCTION, $line) || preg_match('~\|[^|\r\n]*!~', $line))) {

                    return false;
                }
            }

            return feof($stream);
        } finally {
            fclose($stream);
        }
    }


    public static function check($path, $ext)
    {
        if (!$path || !is_file($path) || !is_readable($path) || filesize($path) > self::MAX_FILE || !class_exists('XMLReader')) {

            return false;
        }
        $errors = libxml_use_internal_errors(true);
        try {
            if (in_array($ext, self::FLAT, true)) {
                $xml = file_get_contents($path, false, null, 0, self::MAX_XML + 1);

                return $xml && strlen($xml) <= self::MAX_XML && self::checkXml($xml, 'document');
            }

            return isset(self::PARTS[$ext]) && class_exists('ZipArchive') && self::checkPackage($path, self::PARTS[$ext]);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }
    }


    private static function checkPackage($path, $main)
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CHECKCONS) !== true) {

            return false;
        }
        try {
            if ($zip->numFiles > self::MAX_PARTS || $zip->locateName($main) === false
                || ($main !== 'content.xml' && $zip->locateName('_rels/.rels') === false)
                || $zip->locateName($main === 'content.xml' ? 'META-INF/manifest.xml' : '[Content_Types].xml') === false) {

                return false;
            }

            $total = 0;
            $names = array();
            $xmlParts = array();
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = strtolower(rawurldecode($stat['name'] ?? ''));
                $size = (int) ($stat['size'] ?? -1);
                $total += $size;
                if (!$name || $size < 0 || $total > self::MAX_TOTAL || !empty($stat['encryption_method'])
                    || isset($names[$name]) || preg_match('~[\\\\\x00-\x1f]|^/|//|(?:^|/)\.{1,2}(?:/|$)~', $name)
                    || (substr($name, -4) === '.bin' && !preg_match('~^(?:xl|word)/printersettings/printersettings\d+\.bin$~', $name))
                    || preg_match('~(?:^|/)(?:macros?\.xml|(?:activex|embeddings|macrosheets|intlmacrosheets|externallinks|querytables|scripts|basic|webextensions)/|connections\.xml)~', $name)) {

                    return false;
                }
                $names[$name] = true;
                if (preg_match('~\.(?:xml|rels|vml|svg)$~', $name)) {
                    if ($size > self::MAX_XML) {

                        return false;
                    }
                    $xmlParts[$i] = $size;
                }
            }

            $roots = array('word/document.xml' => 'document', 'xl/workbook.xml' => 'workbook', 'ppt/presentation.xml' => 'presentation',
                'content.xml' => 'document-content', 'META-INF/manifest.xml' => 'manifest', '[Content_Types].xml' => 'types', '_rels/.rels' => 'relationships');
            foreach ($xmlParts as $i => $size) {
                $name = $zip->getNameIndex($i);
                $xml = $zip->getFromIndex($i, $size + 1);
                // OpenDocument може да пази празна конфигурация на клавишните комбинации.
                if ($main === 'content.xml' && $name === 'Configurations2/accelerator/current.xml' && $size === 0 && $xml === '') {
                    continue;
                }
                if (!$xml || strlen($xml) !== $size || !self::checkXml($xml, $roots[$name] ?? null)) {

                    return false;
                }
                unset($xml);
            }

            return true;
        } finally {
            $zip->close();
        }
    }


    /** Само обикновена хипервръзка може да сочи навън. */
    private static function allowedTarget($target, $link, $external = false)
    {
        $target = trim(rawurldecode($target));
        if (!$external && !preg_match('~^(?:[a-z][a-z0-9+.-]*:|/|\\\\)~i', $target)) {

            return true;
        }

        return $link && preg_match('~^(?:https?://|mailto:)~i', $target);
    }


    /** Проверяваме инструкции и формули, без да тълкуваме обикновения текст като команда. */
    private static function activeExpression($text)
    {
        return strlen($text) > 65536
            || preg_match('~\b(?:DDE(?:AUTO)?|INCLUDETEXT|INCLUDEPICTURE|LINK|DATABASE|MACROBUTTON)\b~i', $text)
            || preg_match(self::ACTIVE_FUNCTION, $text) || preg_match('~\||(?:https?|file|ftp)://~i', $text);
    }


    private static function checkXml($xml, $root)
    {
        libxml_clear_errors();
        $reader = new XMLReader();
        if (strpos($xml, "\0") !== false || stripos($xml, '<!DOCTYPE') !== false || !$reader->XML($xml, null, LIBXML_NONET)) {

            return false;
        }
        $field = '';
        $checkAttributes = preg_match('~(?:href|formula|instr|expression|action)\s*=~i', $xml);
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::DOC_TYPE || $reader->nodeType === XMLReader::ENTITY_REF) {

                return false;
            }
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }

            $tag = strtolower($reader->localName);
            if ($reader->depth === 0 && $root !== null && $tag !== $root) {

                return false;
            }
            if (in_array($tag, array('oleobject', 'object-ole', 'script', 'event-listener', 'ddeitem', 'dde-source',
                'altchunk', 'documentmacros', 'macros', 'encryption-data', 'externalreference', 'webextension'), true)) {

                return false;
            }
            if ($tag === 'relationship') {
                $type = strtolower($reader->getAttribute('Type') ?? '');
                $target = $reader->getAttribute('Target') ?? '';
                $external = strcasecmp($reader->getAttribute('TargetMode') ?? '', 'External') === 0;
                // В OOXML единичната начална наклонена черта сочи корена на пакета.
                if (!$external && substr($target, 0, 1) === '/') {
                    $target = substr($target, 1);
                }
                if (!$type || !$target || preg_match('~/(?:vba|activex|oleobject|attachedtemplate|macrosheet|externallink|webextension)~', $type)
                    || !self::allowedTarget($target, substr($type, -10) === '/hyperlink', $external)) {

                    return false;
                }
            } elseif ($tag === 'override' || $tag === 'default') {
                // Euro-Office декларира тип за .bin и когато няма нито един OLE обект.
                $type = strtolower($reader->getAttribute('ContentType') ?? '');
                if (preg_match('~macroenabled|vbaproject|activex|macrosheet~', $type)
                    || ($tag === 'override' && strpos($type, 'oleobject') !== false)) {

                    return false;
                }
            } elseif ($tag === 'fldchar') {
                $field = '';
            } elseif ($tag === 'instrtext' || $tag === 'delinstrtext') {
                // Word може да раздели една инструкция между няколко фрагмента.
                $field .= $reader->readString();
                if (self::activeExpression($field)) {

                    return false;
                }
            } elseif (in_array($tag, array('f', 'formula', 'formula1', 'formula2', 'definedname', 'calculatedcolumnformula', 'totalsrowformula'), true)) {
                if (self::activeExpression($reader->readString())) {

                    return false;
                }
            }
            if ($checkAttributes && $reader->hasAttributes && $reader->moveToFirstAttribute()) {
                do {
                    $attr = strtolower($reader->localName);
                    if (($attr === 'href' && !self::allowedTarget($reader->value, $tag === 'a'))
                        || (($attr === 'formula' || $attr === 'instr' || $attr === 'expression') && self::activeExpression($reader->value))
                        || ($attr === 'action' && stripos($reader->value, 'macro') !== false)) {

                        return false;
                    }
                } while ($reader->moveToNextAttribute());
                $reader->moveToElement();
            }
        }

        return !libxml_get_last_error();
    }
}
