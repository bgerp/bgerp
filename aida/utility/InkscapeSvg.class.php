<?php


/**
 * SVG във вида, който Inkscape чете без загуби
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_InkscapeSvg
{
    const XLINK_NS = 'http://www.w3.org/1999/xlink';


    /**
     * Стандартните части на PNG; останалите (напр. C2PA от AI генераторите) Inkscape не понася
     */
    protected static $pngChunks = array('IHDR', 'PLTE', 'IDAT', 'IEND', 'tRNS', 'cHRM', 'gAMA', 'iCCP', 'sBIT', 'sRGB', 'cICP', 'mDCV', 'cLLI',
        'pHYs', 'sPLT', 'hIST', 'bKGD', 'tIME', 'tEXt', 'zTXt', 'iTXt', 'eXIf', 'acTL', 'fcTL', 'fdAT');


    /**
     * Привежда SVG код към вида, който Inkscape на сървъра преобразува в PDF/PNG без загуби
     *
     * @param string $svg
     *
     * @return string|null - поправеното съдържание или null, ако няма нужда или не е SVG
     */
    public static function fixForInkscape($svg)
    {
        if (!is_string($svg) || !preg_match('/\shref\s*=|data:image\/png/i', $svg)) return null;

        $dom = new DOMDocument();
        $prevErrors = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($svg, LIBXML_NONET | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErrors);
        if (!$loaded || !$dom->documentElement || $dom->documentElement->localName !== 'svg') return null;

        return self::prepareForInkscape($dom) ? $dom->saveXML() : null;
    }


    /**
     * Inkscape 0.92 чете само xlink:href - без него картинките и <use> изчезват в PDF-а.
     * PNG картинките губят нестандартните си части, с които Inkscape не ги зарежда.
     *
     * @param DOMDocument $dom
     *
     * @return bool - дали нещо е променено
     */
    public static function prepareForInkscape($dom)
    {
        $changed = false;
        $root = $dom->documentElement;
        // Списъкът от XPath е неизменен: обхождането на getElementsByTagName() на PHP < 8.3 е квадратично
        foreach ((new DOMXPath($dom))->query('//*') as $el) {
            if ($el->hasAttribute('href')) {
                if ($root->lookupNamespaceURI('xlink') !== self::XLINK_NS) {
                    $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xlink', self::XLINK_NS);
                }
                $value = $el->getAttribute('href');
                $el->removeAttribute('href');
                $el->setAttributeNS(self::XLINK_NS, 'xlink:href', $value);
                $changed = true;
            }
            $value = $el->getAttributeNS(self::XLINK_NS, 'href');
            if (preg_match('~^\s*data:image/png;base64,(.*)$~is', $value, $m)) {
                $data = base64_decode(preg_replace('/\s+/', '', $m[1]), true);
                $clean = ($data === false) ? $data : self::stripPngChunks($data);
                if ($clean !== $data) {
                    $el->setAttributeNS(self::XLINK_NS, 'xlink:href', 'data:image/png;base64,' . base64_encode($clean));
                    $changed = true;
                }
            }
        }

        return $changed;
    }


    /**
     * PNG само със стандартните си части
     *
     * @param string $data
     *
     * @return string - същите данни, ако не са PNG, повредени са или нямат нестандартни части
     */
    public static function stripPngChunks($data)
    {
        if (strncmp($data, "\x89PNG\r\n\x1a\n", 8) !== 0) return $data;

        $res = substr($data, 0, 8);
        $len = strlen($data);
        $pos = 8;
        while ($pos + 12 <= $len) {
            $size = unpack('N', substr($data, $pos, 4))[1];
            $type = substr($data, $pos + 4, 4);
            if ($size < 0 || $pos + 12 + $size > $len) return $data;
            if (in_array($type, self::$pngChunks, true)) {
                $res .= substr($data, $pos, 12 + $size);
            }
            $pos += 12 + $size;
            if ($type === 'IEND') {

                return (strlen($res) == $pos) ? $data : $res;
            }
        }

        return $data;
    }
}
