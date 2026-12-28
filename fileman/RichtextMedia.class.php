<?php


/**
 * Оформление на препратки към съществуващи файлове и снимки в конкретен ричтекст.
 */
class fileman_RichtextMedia
{
    const BLOCK = '~\[media=(auto|grid|stack|slider|gallery|audio|video|files)\](.*?)\[/media\]~is';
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


    /** Типът и размерът са от достъпната версия, независимо от надписа в текста. */
    public static function fileDetails($file)
    {
        $size = $file->fileLen ? cls::get('fileman_FileSize')->toVerbal($file->fileLen) : '0 B';

        return array('ext' => strtoupper(fileman_Files::getExt($file->name)),
            'size' => html_entity_decode($size, ENT_QUOTES, 'UTF-8'));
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


    /** Адресът запазва версията. Не създаваме временни публични копия на записите. */
    public static function getPlayback($fh, $file)
    {
        $mime = fileman_Download::getPlaybackMime($file->name);
        if (!$mime || ($file->state ?? '') === 'rejected') return;

        $kind = explode('/', $mime)[0];

        return array('kind' => $kind, 'src' => toUrl(array('fileman_Download', 'Play', 'fh' => $fh, 'kind' => $kind)));
    }


    public static function addPlaylistAssets($tpl)
    {
        $tpl->push('fileman/css/mediaPlaylist.css', 'CSS', true);
        $tpl->push('fileman/js/mediaPlaylist.js', 'JS', true);
    }


    public static function playbackError()
    {
        return tr('Записът не може да се възпроизведе.||This recording cannot be played.');
    }


    private static function resolveItem($item)
    {
        return self::resolve(isset($item[3]) ? html_entity_decode($item[3], ENT_QUOTES, 'UTF-8') : $item[1]);
    }


    private static function itemCaption($item, $file)
    {
        $label = isset($item[3]) ? substr($item[3], 1) : $item[2];
        $caption = trim(html_entity_decode($label, ENT_QUOTES, 'UTF-8'));

        return $caption === '' ? $file->name : $caption;
    }


    /** Компактен списък без зареждане на снимки и записи. */
    private static function renderFiles($mvc, $items, $print)
    {
        $tpl = new ET("<div class='fm-media-files'>");
        if (!$print) $tpl->push('fileman/css/mediaFiles.css', 'CSS', true);
        foreach ($items as $item) {
            $source = self::resolveItem($item);
            if (!$source) {
                $tpl->append('<div>' . $mvc->getNotAccessMsg() . '</div>');
                continue;
            }

            list($fh, $file) = $source;
            $caption = self::itemCaption($item, $file);
            if ($print) {
                $tpl->append('<div>');
                $tpl->append(fileman_Files::getLink($fh, $caption));
                $tpl->append('</div>');
                continue;
            }

            $url = ht::escapeAttr(fileman_Files::getUrlToSingle($fh));
            $name = ht::escapeAttr($caption);
            $details = self::fileDetails($file);
            $ext = ht::escapeAttr($details['ext'] ?: '–');
            $size = ht::escapeAttr($details['size']);
            $tpl->append("<a href='{$url}'><small>{$ext}</small><bdi>{$name}</bdi><small>{$size}</small></a>");
        }
        $tpl->append('</div>');

        return $tpl;
    }


    /** Връзките се запазват и без JavaScript. Недостъпните записи нямат адрес за възпроизвеждане. */
    private static function renderPlaylist($mvc, $kind, $items)
    {
        $error = ht::escapeAttr(self::playbackError());
        $tpl = new ET("<div class='fm-playlist' data-kind='{$kind}' data-error='{$error}'><ol>");
        $playable = false;
        foreach ($items as $item) {
            $source = self::resolve($item[1]);
            if (!$source) {
                $tpl->append('<li>' . $mvc->getNotAccessMsg() . '</li>');
                continue;
            }

            list($fh, $file) = $source;
            $track = self::getPlayback($fh, $file);
            $data = '';
            if ($track && $track['kind'] === $kind) {
                $data = " data-src='" . ht::escapeAttr($track['src']) . "'";
                $playable = true;
            }
            $url = ht::escapeAttr(fileman_Files::getUrlToSingle($fh));
            $name = ht::escapeAttr(self::itemCaption($item, $file));
            $tpl->append("<li{$data}><a href='{$url}'>{$name}</a></li>");
        }
        $tpl->append('</ol></div>');
        if ($playable) {
            self::addPlaylistAssets($tpl);
            jquery_Jquery::run($tpl, 'initFilemanMediaPlaylists();');
            jquery_Jquery::runAfterAjax($tpl, 'initFilemanMediaPlaylists');
        }

        return $tpl;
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

            $print = Mode::is('text', 'xhtml') || Mode::is('printing') || Mode::is('pdf');
            if ($layout === 'files') {
                $place = $mvc->getPlace();
                $mvc->_htmlBoard[$place] = self::renderFiles($mvc, $items, $print);

                return "[#{$place}#]";
            }
            if ($layout === 'video' || $layout === 'audio') {
                // За печат и имейл оставяме стандартните файлови връзки.
                if ($print || array_column($items, 3)) return $body;
                $place = $mvc->getPlace();
                $mvc->_htmlBoard[$place] = self::renderPlaylist($mvc, $layout, $items);

                return "[#{$place}#]";
            }

            $place = $mvc->getPlace();
            $compact = $layout == 'grid';
            $stack = $layout == 'stack' || (!$compact && count($items) == 1);
            $player = !$print && count($items) > 1 && in_array($layout, array('slider', 'gallery')) &&
                core_Packs::isInstalled('slick');
            // При липсваща снимка показваме цялата група статично, включително съобщението за достъп.
            $sources = array();
            foreach ($items as $item) {
                $source = self::resolveItem($item);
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
                $editUrl = $image ? fileman_Blanks::getEditUrl($source[0], $source[1]) : null;
                if ($editUrl) {
                    $data .= " class='fm-media-blank'";
                    $tpl->push('fileman/css/mediaFiles.css', 'CSS', true);
                }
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
                    if ($editUrl) {
                        // Отделна връзка, за да остане увеличението върху самата снимка.
                        $url = ht::escapeAttr($editUrl);
                        $tpl->append("<span class='fm-edit-blank'><a href='{$url}' target='_blank' rel='noopener'>"
                            . tr('Редактирай||Edit') . '</a></span>');
                    }
                }
                $tpl->append('</div>');
            }
            $tpl->append($player ? '</div></div>' : '</div>');
            $mvc->_htmlBoard[$place] = $tpl;

            return "[#{$place}#]";
        }, $html) ?? $html;
    }
}
