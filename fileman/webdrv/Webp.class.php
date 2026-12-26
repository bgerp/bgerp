<?php


/**
 * Драйвер за работа с .webp файлове.
 *
 * @category  vendors
 * @package   fileman
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2013 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fileman_webdrv_Webp extends fileman_webdrv_Image
{
    /**
     * Браузърът показва самия WebP, включително прозрачността и анимацията му.
     */
    public static function getOriginalPreview($file, $attr, $multiplier = 1)
    {
        $fh = $file->fileHnd ?? '';
        $name = $file->name ?? '';
        expect404($fh && fileman_Files::getExt($name) === 'webp');

        // Спазваме същите ограничения за преглед като при миниатюрите.
        $url = null;
        if (cls::get('fileman_Files')->invoke('BeforeGetPreviewUrl', array(&$url, $fh, 'fileman', false)) !== false) {
            $url = toUrl(array('fileman_Download', 'serve', 'fh' => $fh, 'preview' => 1));
        }
        expect404($url);

        $attr['src'] = $url;
        $attr['alt'] = $name;
        $attr['style'] = ($attr['style'] ?? '') . (Mode::is('printing')
            ? ' max-width: 100%; height: auto;' : ' max-height: calc(100vh - 8px);');
        $img = ht::createImg($attr);
        if ($multiplier > 1) {
            $img = ht::createElement('a', array('href' => $url), $img);
        }

        return $img;
    }
}
