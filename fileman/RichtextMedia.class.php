<?php


/**
 * Оформление на препратки към съществуващи файлове и снимки в конкретен ричтекст.
 */
class fileman_RichtextMedia
{
    const BLOCK = '~\[media=(auto|grid|stack|slider|gallery)\](.*?)\[/media\]~is';
    const ITEM = '~\[file=([a-z0-9]{4,32}(?:-[1-9][0-9]*)?)\]([^\[\]\r\n]*)\[/file\]|\[img=(#[^\[\]\r\n]+)\]~i';


    /** Еднакви проверки при избора и при визуализацията, включително за версия на файл. */
    public static function resolve($ref)
    {
        if (substr($ref, 0, 1) === '#') {
            if (!core_Packs::isInstalled('cms') || !cms_GalleryImages::haveRightFor('list') ||
                !preg_match('/^#[^\[\]\r\n]{1,128}$/uD', $ref)) return;
            $image = cms_GalleryImages::fetch(array("#title = '[#1#]'", substr($ref, 1)));
            if (empty($image->src) || empty($image->groupId) || !cms_GalleryGroups::haveRightFor('usegroup', $image->groupId)) return;
            $ref = $image->src;
        }
        if (!preg_match('/^[a-z0-9]{4,32}(?:-[1-9][0-9]*)?$/iD', $ref)) return;
        try {
            $file = fileman_Files::fetchByFh($ref);
        } catch (fileman_exception_UnsafeFile $e) {
            return;
        }
        if (!$file || !fileman_Files::haveRightFor('single', $file) || !fileman_Files::haveRightFor('download', $file) ||
            !fileman_FileSafety::canProcess($file)) return;

        return array($ref, $file);
    }


    /** Еднаква миниатюра в списъка и в лентата на галерията. */
    public static function getThumbnailUrl($fh)
    {
        $thumb = new thumb_Img($fh, 88, 88, 'fileman');

        return $thumb->getUrl('deferred');
    }


    public static function playerLabels()
    {
        return array('prev' => tr('Предишна снимка||Previous photo'), 'next' => tr('Следваща снимка||Next photo'));
    }


    /** Имената и разширенията в редактора не определят кои файлове са изображения. */
    public static function render($mvc, $html)
    {
        return preg_replace_callback(self::BLOCK, function ($match) use ($mvc) {
            $layout = strtolower($match[1]);
            $body = $match[2];
            if (!preg_match_all(self::ITEM, $body, $items, PREG_SET_ORDER) ||
                trim(preg_replace(self::ITEM, '', $body)) !== '') return $body;

            if (Mode::is('text', 'plain') || Mode::is('renderForLlm')) {
                // Оставяме файловите връзки на стандартния обработчик. Галерията в plain няма HTML.
                return preg_replace_callback(self::ITEM, function ($item) {
                    return isset($item[3]) ? substr($item[3], 1) : $item[0];
                }, $body);
            }

            $place = $mvc->getPlace();
            $compact = $layout == 'grid';
            $stack = $layout == 'stack' || (!$compact && count($items) == 1);
            $print = Mode::is('text', 'xhtml') || Mode::is('printing') || Mode::is('pdf');
            $player = !$print && count($items) > 1 && in_array($layout, array('slider', 'gallery')) &&
                core_Packs::isInstalled('slick');
            // При липсваща снимка показваме цялата група статично, включително съобщението за достъп.
            $sources = array();
            foreach ($items as $item) {
                $source = self::resolve(isset($item[3]) ? html_entity_decode($item[3], ENT_QUOTES, 'UTF-8') : $item[1]);
                $image = $source && thumb_Img::isAllowedForThumb($source[0]);
                if (!$image) $player = false;
                $sources[] = array($source, $image, $item[2]);
            }

            if ($player) {
                $labels = self::playerLabels();
                $prev = ht::escapeAttr($labels['prev']);
                $next = ht::escapeAttr($labels['next']);
                $tpl = new ET("<div class='fm-media-player fm-media-{$layout}' data-prev='{$prev}' data-next='{$next}'><div class='fm-slides'>");
                slick_Driver::addAssets($tpl, false);
                $tpl->push('fileman/css/mediaSlider.css', 'CSS', true);
                $tpl->push('fileman/js/mediaSlider.js', 'JS', true);
                jquery_Jquery::run($tpl, 'initFilemanMediaSliders();');
                jquery_Jquery::runAfterAjax($tpl, 'initFilemanMediaSliders');
            } else {
                $style = 'max-width:100%;margin:8px 0;text-align:center;';
                if (!$print) {
                    $cols = $stack ? 'minmax(0,1fr)' : ($compact ? 'repeat(auto-fill,minmax(min(100%,128px),1fr))' :
                        'repeat(auto-fit,minmax(min(100%,210px),1fr))');
                    $style .= "display:grid;grid-template-columns:{$cols};gap:10px;align-items:center";
                }
                $tpl = new ET("<div class='fm-media-{$layout}' style='{$style}'>");
            }

            $width = $compact ? 150 : 620;
            $box = $print ? ($stack ? 'display:block' : 'display:inline-block;vertical-align:middle;width:' . ($compact ? '24%' : '48%')) : 'min-width:0';
            foreach ($sources as list($source, $image, $caption)) {
                $data = $player && $layout === 'gallery' ? " data-thumb='" . ht::escapeAttr(self::getThumbnailUrl($source[0])) . "'" : '';
                $tpl->append("<div style='{$box}'{$data}>");
                if (!$source) {
                    $tpl->append($mvc->getNotAccessMsg());
                } elseif (!$image) {
                    $tpl->append(fileman_Files::getLink($source[0], $caption));
                } else {
                    $attr = array('alt' => $source[1]->name, 'style' => 'max-width:100%;height:auto');
                    if ($print) $attr['isAbsolute'] = true;
                    if ($player) $attr['loading'] = 'lazy';
                    $tpl->append(fancybox_Fancybox::getImage($source[0], array($width, $width), array(1600, 1600),
                        null, $attr, array('rel' => 'media-' . $place, 'data-fancybox' => 'media-' . $place)));
                }
                $tpl->append('</div>');
            }
            $tpl->append($player ? '</div></div>' : '</div>');
            $mvc->_htmlBoard[$place] = $tpl;

            return "[#{$place}#]";
        }, $html) ?? $html;
    }
}
