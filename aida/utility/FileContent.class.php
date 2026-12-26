<?php


/**
 * Текстът на записан файл (markdown, чист текст или изходният код) и превръщането на HTML и кодировки.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_FileContent
{
    /**
     * Допълва описанието на файла със съдържанието му в поискания вид
     *
     * @param array  $result описанието от aida_utility_FileInfo::describe() или на изтегления файл
     * @param string $format markdown, text, raw, bbcode или file (без съдържание)
     *
     * @return array $result с content, contentFormat, contentStatus и retryAfter; contentMessage, само ако четецът на формата е казал причината
     */
    public static function read($result, $format = 'markdown')
    {
        $source = $result['content'] ?? null;
        $result['content'] = null;
        $result['contentFormat'] = null;
        $result['contentStatus'] = 'downloaded';
        if ($format === 'file') return $result;

        $fh = $result['fileHandle'] ?? '';
        if (($result['kind'] ?? '') === 'archive') {
            $result['contentStatus'] = 'unsupported';

            return $result;
        }

        $status = 'unavailable';
        $actualFormat = null;
        try {
            $ext = strtolower(fileman_Files::getExt($result['name'] ?? ''));
            $isXml = in_array($ext, array('xml', 'camt'), true);
            $formatted = $format === 'markdown' && $isXml
                ? aida_utility_XmlContent::format(fileman_Files::fetchByFh($fh)) : null;
            if ($format === 'markdown' && in_array($ext, array('mt940', 'sta', 'txt'), true)) {
                $formatted = aida_utility_BankStatement::readMt940($fh, $ext !== 'txt', $source);
            }
            if ($formatted !== null) {
                $source = $formatted['content'] ?? null;
                $status = $formatted['status'];
                $actualFormat = 'markdown';
                if (!empty($formatted['message'])) $result['contentMessage'] = $formatted['message'];
            } else {
                $type = $result['mimeType'] ?? $result['contentType'] ?? '';
                // SVG е текст: XML кодът му е съдържанието, индексът на файловете няма текст за него
                if ($ext === 'svg' && stripos($type, 'svg') === false) {
                    $type = 'image/svg+xml';
                }
                if ($source === null && !($isXml && $format === 'markdown')
                    && (!empty($result['textual']) || $format === 'raw'
                    || preg_match('~^(text/|image/svg\+xml|application/(.*\+(json|xml)|json|xml|javascript))~i', $type))) {
                    $source = fileman_Files::getContent($fh);
                }
                // A custom text extension may have only a generic binary MIME type.
                $rawUtf8 = $format === 'raw' && is_string($source) && stripos($type, 'application/octet-stream') === 0
                    && preg_match('//u', $source) && self::isTextual('text/plain', $source);
                if (is_string($source) && ($rawUtf8 || self::isTextual($type, $source))) {
                    $source = self::toUtf8($source, $result['contentType'] ?? $type);
                    if ($ext === 'svg') $source = self::elideEmbeddedData($source);
                    $actualFormat = $format === 'raw' ? 'raw' : ($ext === 'md' && $format === 'markdown' ? 'markdown' : 'text');
                    if ($format !== 'raw' && self::isHtml($type, $source)) {
                        $source = self::html($source, $result['url'] ?? '', $format);
                        $actualFormat = $format;
                        $result['converted'] = 'html2' . $format;
                    }
                    if ($ext === 'md' && $format === 'text') $source = self::html(markdown_Render::Convert($source), '', 'text');
                    $status = trim($source) === '' ? 'empty' : 'ready';
                } elseif ($format === 'raw') {
                    $source = null;
                    $status = 'unsupported';
                } else {
                    $markdown = $format === 'markdown' || $format === 'bbcode';
                    $source = fileman_Indexes::forceTextForIndex($fh, $markdown, $status);
                    if (is_string($source)) $source = trim($source);
                    $actualFormat = 'text';
                    if ($markdown && is_string($source) && trim($source) !== '') {
                        $indexed = fileman_Indexes::getMarkdownForIndex($fh);
                        // The core also converts tabular fallback text to Markdown.
                        if (is_string($indexed) && trim($indexed) !== ''
                            || trim($source) !== trim((string) fileman_Indexes::getTextForIndex($fh))) {
                            $actualFormat = 'markdown';
                        }
                    }
                }
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
            $source = null;
            $status = 'error';
        }
        $result['contentStatus'] = $status;
        if (is_string($source) && trim($source) !== '') {
            $result['content'] = $source;
            $result['contentStatus'] = 'ready';
            $result['contentFormat'] = $actualFormat;
        } else {
            $result['retryAfter'] = $status === 'processing' ? 15 : null;
        }

        return $result;
    }


    /**
     * SVG код без вградените файлове: base64 данните на картинка не се четат, а изяждат контекста
     *
     * @param string $svg
     *
     * @return string
     */
    public static function elideEmbeddedData($svg)
    {
        $res = preg_replace_callback('~(data:[a-z0-9.+/-]+;base64,)([A-Za-z0-9+/=\s]{400,}+)~i', function ($m) {
            return $m[1] . '[' . strlen(preg_replace('/\s+/', '', $m[2])) . ' base64 characters of an embedded file left out; ' . aida_Commands::name('files.view') . ' shows the picture]';
        }, $svg);

        return is_string($res) ? $res : $svg;
    }


    public static function html($html, $url, $format)
    {
        $hrefPattern = '/(<(?:a|base)\b[^>]*?\s)href\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))/i';
        if ($url !== '') {
            if (preg_match('/<base\b[^>]*>/i', $html, $baseTag) && preg_match($hrefPattern, $baseTag[0], $baseHref)) {
                $href = html_entity_decode($baseHref[2] !== '' ? $baseHref[2] : ($baseHref[3] ?? '') . ($baseHref[4] ?? ''), ENT_QUOTES, 'UTF-8');
                if ($href !== '') $url = self::absolutizeUrl($href, $url);
            }
            $html = preg_replace_callback($hrefPattern, function ($match) use ($url) {
                $href = html_entity_decode($match[2] !== '' ? $match[2] : ($match[3] ?? '') . ($match[4] ?? ''), ENT_QUOTES, 'UTF-8');
                if ($href !== '' && !preg_match('/^[a-z][a-z0-9+.-]*:/i', $href)) $href = self::absolutizeUrl($href, $url);

                return $match[1] . 'href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"';
            }, $html);
        }
        if ($format === 'bbcode') return html2text_Converter::toRichText($html);
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        // XPath, не getElementsByTagName(): обхождането му на PHP < 8.3 е квадратично
        $xpath = new DOMXPath($dom);
        foreach (array('script', 'style', 'head') as $tag) {
            foreach ($xpath->query('//' . $tag) as $node) $node->parentNode->removeChild($node);
        }
        if ($format === 'markdown') {
            // The document-layout converter drops anchor URLs; preserve public source links.
            foreach ($xpath->query('//a') as $node) {
                $href = $node->getAttribute('href');
                if ($href === '' || preg_match('~^(javascript|data|vbscript):~i', $href)) continue;
                $label = str_replace(array('\\', '[', ']'), array('\\\\', '\\[', '\\]'), trim($node->textContent));
                $href = str_replace(array(' ', '(', ')', "\n", "\r"), array('%20', '%28', '%29', '', ''), $href);
                $node->parentNode->replaceChild($dom->createTextNode('[' . ($label !== '' ? $label : $href) . '](' . $href . ')'), $node);
            }

            return aida_utility_DocumentContent::convertHtmlToLlmMarkdown($dom->saveHTML());
        }
        foreach ($xpath->query('//*') as $node) {
            $tag = strtolower($node->nodeName);
            if (in_array($tag, array('td', 'th'))) $node->appendChild($dom->createTextNode("\t"));
            if (in_array($tag, array('br', 'p', 'div', 'li', 'tr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'section'))) {
                $node->appendChild($dom->createTextNode("\n"));
            }
        }

        return trim(preg_replace('/\n[ \t]*\n(?:[ \t]*\n)*/', "\n\n", $dom->textContent));
    }


    public static function absolutizeUrl($location, $base)
    {
        $location = trim($location);

        if (preg_match('/^https?:\/\//i', $location)) {

            return $location;
        }

        $parts = @parse_url($base);
        $root = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

        if (substr($location, 0, 2) == '//') {

            return $parts['scheme'] . ':' . $location;
        }

        if (substr($location, 0, 1) == '/') {

            return $root . $location;
        }

        $path = isset($parts['path']) ? $parts['path'] : '/';
        if (substr($location, 0, 1) == '#') {

            return $root . $path . (isset($parts['query']) ? '?' . $parts['query'] : '') . $location;
        }
        if (substr($location, 0, 1) == '?') {

            return $root . $path . $location;
        }
        $dir = substr($path, 0, strrpos($path, '/') + 1);

        return $root . $dir . $location;
    }


    public static function toUtf8($body, $contentType)
    {
        $charset = null;
        if (preg_match('/charset\s*=\s*["\']?([\w\-]+)/i', (string) $contentType, $match)) {
            $charset = strtoupper($match[1]);
        }

        if ($charset && $charset != 'UTF-8' && $charset != 'UTF8') {
            $converted = @mb_convert_encoding($body, 'UTF-8', $charset);
            if ($converted !== false) {

                return $converted;
            }
        }

        if (mb_check_encoding($body, 'UTF-8')) {

            return $body;
        }

        $detected = mb_detect_encoding($body, array('UTF-8', 'Windows-1251', 'ISO-8859-1'), true);
        $converted = @mb_convert_encoding($body, 'UTF-8', $detected ? $detected : 'Windows-1251');

        return ($converted !== false) ? $converted : $body;
    }


    public static function isTextual($contentType, $body)
    {
        $typeParts = explode(';', (string) $contentType);
        $type = strtolower(trim($typeParts[0]));

        // Test original bytes, before charset conversion can make binary data look like UTF-8.
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $body)) return false;

        if (strpos($type, 'text/') === 0) {

            return true;
        }

        if (strpos($type, 'application/vnd.') === 0 && !preg_match('/\+(json|xml)$/', $type)
            || in_array($type, array('application/msword', 'application/rtf', 'application/x-rtf'))) return false;

        foreach (array('json', 'xml', 'csv', 'javascript', 'ecmascript', 'yaml', 'x-ndjson', 'geo+json') as $needle) {
            if (strpos($type, $needle) !== false) {

                return true;
            }
        }

        // Known binary MIME types must not be decoded as text.
        foreach (array('image/', 'audio/', 'video/', 'font/', 'application/pdf', 'application/zip', 'application/octet-stream') as $needle) {
            if (strpos($type, $needle) === 0 || $type === $needle) {

                return false;
            }
        }

        // Unknown MIME types fall back to the original bytes.
        return ($body === '') || mb_check_encoding($body, 'UTF-8');
    }


    public static function isHtml($contentType, $body)
    {
        if (stripos((string) $contentType, 'html') !== false) {

            return true;
        }

        if (stripos((string) $contentType, 'json') !== false) {

            return false;
        }

        return (boolean) preg_match('/^\s*(<!doctype\s+html|<html[\s>])/i', $body);
    }
}
