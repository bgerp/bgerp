<?php


/**
 * Клас 'minify_Plugin'
 *
 * Плъгин за минифициране на Статичните Браузърни Файлове
 *
 *
 * @category  vendors
 * @package   minify
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class minify_Plugin extends core_Plugin
{
    /**
     * Минифициране на css и js файлове
     */
    public static function on_BeforeSaveFile($mvc, $res, &$content, $path, $isFullPath = null)
    {
        $normalized = str_replace('\\', '/', $path ?? '');
        // Официалният TinyMCE 8 build използва синтаксис, който JSMin/JShrink повреждат.
        if (preg_match('#(?:^|/)tinymce/8\.10\.1/.*\.(?:js|css)$#', $normalized)) {
            return;
        }

        // JSMin слива регулярен израз със следващата функция в HTML редактора на TinyMCE 4.
        if (preg_match('#(?:^|/)tinymce/4\.7\.13/plugins/codemirror/CodeMirror/lib/codemirror(?:_\d+)?\.js$#', $normalized)) {
            return;
        }

        // JSMin отрязва вградения код на Web Workers в готовия пакет на miniPaint.
        if (preg_match('#(?:^|/)minipaint/5\.0\.1/bundle(?:_\d+)?\.js$#', $normalized)) {
            return;
        }

        // JSMin поврежда и готовия пакет на CodeMirror 6.
        if (preg_match('#(?:^|/)codemirror/js/editor\.min(?:_\d+)?\.js$#', $normalized)) {
            return;
        }

        // Preserve the distributed preview libraries, including shader template literals.
        if (preg_match('#(?:^|/)fileman/lib/(?:three-r146|cfb-1\.2\.2)/[^/]+\.js$#', $normalized)) {
            return;
        }

        $ext = str::getFileExt($path);

        try {
            if ($ext == 'css') {
                $content = minify_Css::process($content);
            } elseif ($ext == 'js') {
                $content = minify_Js::process($content);
            }
        } catch (core_exception_Redirect $t) {
            throw $t;
        } catch (Exception $t) {
            reportException('Грешка при minify', $t);
        } catch (Error $t) {
            reportException('Грешка при minify', $t);
        } catch (Throwable $t) {
            reportException('Грешка при minify', $t);
        }
    }
}
