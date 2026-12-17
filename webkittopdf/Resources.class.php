<?php


/**
 * Подготовка на ресурсите на печатната страница без HTTP заявки.
 *
 * @category  vendors
 * @package   webkittopdf
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class webkittopdf_Resources
{
    /** Ограничаваме общото разрастване на HTML при вграждане. */
    private $remaining = 33554432;


    /** Корен на публикуваните статични файлове на приложението. */
    private $root;


    /** Базови адреси на инсталацията. */
    private $bases;


    /** Подготвя пълната страница след заместване на маркерите на документа. */
    public static function embed($html)
    {
        $resources = new self();
        $resources->root = realpath(EF_SBF_PATH);
        $resources->bases = array(getBoot(true) . '/', getBoot(false) . '/');
        $doc = new DOMDocument();
        expect($doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT),
            'Грешка при подготовката на ресурсите за PDF');
        $xpath = new DOMXPath($doc);

        foreach ($xpath->query('//*[@srcset]') as $node) {
            $node->removeAttribute('srcset');
        }
        foreach ($xpath->query('//img') as $img) {
            $src = trim($img->getAttribute('src'));
            $data = $resources->image($src);
            if ($data) {
                $img->setAttribute('src', $data);
            } else {
                $notice = $doc->createElement('span');
                $notice->appendChild($doc->createTextNode(tr('Изображението не е налично')));
                $notice->setAttribute('style', 'display:inline-block;padding:2px 5px;border:1px dashed #999;color:#444;background:#fff;font:12px/1.35 sans-serif;white-space:normal;');
                $img->parentNode->replaceChild($notice, $img);
            }
        }

        foreach ($xpath->query('//script[@src] | //link[@href]') as $node) {
            $script = $node->nodeName === 'script';
            $attr = $script ? 'src' : 'href';
            $data = null;
            if ($script || strtolower($node->getAttribute('rel')) === 'stylesheet') {
                $data = $resources->asset($node->getAttribute($attr), $script ? 'js' : 'css');
            }
            if ($data) {
                $node->setAttribute($attr, $data);
            } else {
                $node->parentNode->removeChild($node);
            }
        }
        foreach ($xpath->query('//style') as $style) {
            $style->textContent = $resources->css($style->textContent);
        }
        foreach ($xpath->query('//*[@style]') as $node) {
            $node->setAttribute('style', $resources->css($node->getAttribute('style')));
        }

        return '<!doctype html>' . $doc->saveHTML($doc->documentElement);
    }


    /** Приема само пътища на тази инсталация, без мрежови и файлови обвивки. */
    private function local($url)
    {
        foreach ($this->bases as $base) {
            if (strpos($url, $base) === 0) {
                $url = substr($url, strlen($base));
                break;
            }
        }

        return preg_match('~^[^/:?#\\\\]+/~', $url) ? $url : null;
    }


    /** Вече вградено изображение, статичен файл или локално генериран код. */
    private function image($src)
    {
        if (stripos($src, 'data:') === 0) {
            if (preg_match('~^data:image/(png|jpeg|gif|webp|svg\+xml);base64,~i', $src, $match)) {
                $bytes = base64_decode(substr($src, strlen($match[0])), true);
                if ($bytes && ($match[1] === 'svg+xml' || @getimagesizefromstring($bytes))) {

                    return $src;
                }
            }

            return null;
        }
        $url = $this->local($src);
        if (!$url) {

            return null;
        }
        if (preg_match('~^(?:' . preg_quote(EF_APP_NAME, '~') . '/)?(L/B/|barcode_Qr/Generate/|barcode_Generator/S/)~i', $url, $match)) {

            return $this->barcode(substr($url, strlen($match[0]) - strlen($match[1])));
        }

        return $this->asset($src, 'image');
    }


    /** Вгражда публикуваните таблици със стилове и ресурсите, посочени в тях. */
    private function css($css, $dir = '')
    {
        return preg_replace_callback('~(@import\s+)?url\(\s*(["\x27]?)([^)"\x27]+)\2\s*\)~i', function ($match) use ($dir) {
            $url = trim($match[3]);
            if (stripos($url, 'data:') === 0 || strpos($url, '#') === 0) {

                return $match[0];
            }
            $data = $this->asset($url, $match[1] ? 'css' : 'style', $dir);

            return $match[1] . 'url("' . ($data ?: 'data:,') . '")';
        }, $css);
    }


    /** Чете само разрешени типове от публичното дърво, без временните адреси за сваляне. */
    private function asset($src, $type, $dir = '')
    {
        static $types = array('png' => 'image/png', 'gif' => 'image/gif', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp', 'svg' => 'image/svg+xml', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
            'ttf' => 'font/ttf', 'css' => 'text/css', 'js' => 'application/javascript');

        if (!$this->root || !$this->remaining || ($dir && $type === 'css')) {

            return null;
        }
        $path = rawurldecode(preg_split('~[?#]~', $src, 2)[0]);
        $prefix = EF_SBF . '/' . EF_APP_NAME . '/';
        if ($dir && !preg_match('~^/|[:\\\\]~', $path)) {
            $path = $dir . '/' . $path;
        } else {
            $path = $this->local($path);
            if (!$path || strpos($path, $prefix) !== 0 || in_array('..', explode('/', $path), true)) {

                return null;
            }
            $path = $this->root . '/' . substr($path, strlen($prefix));
        }
        $file = strpos($path, "\0") === false ? realpath($path) : false;
        $download = defined('EF_DOWNLOAD_ROOT') ? EF_DOWNLOAD_ROOT : '_dl_';
        if (!$file || strpos($file, $this->root . '/') !== 0 || strpos($file, $this->root . '/' . $download . '/') === 0 ||
            !is_file($file) || !is_readable($file)) {

            return null;
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = $types[$ext] ?? '';
        if (!$mime || ($type === 'style' ? in_array($ext, array('js', 'css')) :
            ($type === 'image' ? strpos($mime, 'image/') !== 0 : $type !== $ext))) {

            return null;
        }

        $bytes = file_get_contents($file, false, null, 0, min(8388608, $this->remaining) + 1);
        if (!$bytes || strlen($bytes) > min(8388608, $this->remaining) ||
            ($type === 'image' && $ext !== 'svg' && !@getimagesizefromstring($bytes))) {

            return null;
        }
        $this->remaining -= strlen($bytes);
        if ($ext === 'css') {
            $bytes = $this->css($bytes, dirname($file));
        }

        return 'data:' . $mime . ';base64,' . base64_encode($bytes);
    }


    /** Генерира кодовете без извикване на контролери и без отчитане на прочетен имейл. */
    private function barcode($url)
    {
        if (!extension_loaded('gd') || strlen($url) > 8192 || !$this->remaining) {

            return null;
        }
        $type = 'qr';
        $size = null;
        $params = array();
        if (preg_match('~^L/B/([0-9]{1,20})/m/([a-z0-9_-]{1,64})/?$~iD', $url, $m)) {
            $text = bgerp_plg_Blank::getUrlForShow($m[1], $m[2]);
        } else {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $args);
            if (stripos($url, 'barcode_Generator/S/') === 0) {
                $code = is_string($args['t'] ?? null) ? barcode_Generator::getPrintCode($args['t']) : null;
                if (!$code) {

                    return null;
                }
                $type = $code['type'];
                $text = $code['content'];
                $size = $code['size'];
                $params = $code['params'];
            } else {
                $text = $args['text'] ?? null;
                $pixels = $args['pixelPerPoint'] ?? null;
                $frame = $args['outerFrame'] ?? null;
                if (!is_string($text) || !is_string($args['protect'] ?? null) || !is_string($pixels) || !is_string($frame) ||
                    !ctype_digit($pixels) || $pixels < 1 || $pixels > 16 || !ctype_digit($frame) || $frame > 16 ||
                    !hash_equals(barcode_Qr::getProtectSalt($text, $pixels, $frame), $args['protect'])) {

                    return null;
                }
                $params = array('pixelPerPoint' => (int) $pixels, 'outerFrame' => (int) $frame);
            }
        }

        $params['outFileName'] = 'php://output';
        $params['saveAndPrint'] = false;
        ob_start();
        try {
            $img = barcode_Generator::getImg($type, $text, $size, $params);
            if ($img) {
                imagepng($img);
            }
            $bytes = ob_get_contents();
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return null;
        } finally {
            ob_end_clean();
        }
        if (substr($bytes, 0, 8) !== "\x89PNG\r\n\x1a\n" || strlen($bytes) > $this->remaining) {

            return null;
        }
        $this->remaining -= strlen($bytes);

        return 'data:image/png;base64,' . base64_encode($bytes);
    }
}
