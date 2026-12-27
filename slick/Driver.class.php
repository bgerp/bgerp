<?php


/**
 * Клас 'slick_Adapter'
 *
 * Адаптер за slick към bgERP
 *
 * @category  bgerp
 * @package   slick
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @link      https://github.com/kenwheeler/slick
 */
class slick_Driver extends core_BaseClass
{
    /**
     * Поддържани интерфейси
     */
    public $interfaces = 'cms_LibraryIntf';
    
    
    /**
     * Заглавие на класа
     */
    public $title = 'Slick слайдер';
    
    
    /**
     * Допълва дадената форма с параметрите на фигурата
     * Връща масив от имената на параметрите
     */
    public static function addFields(&$form)
    {
        $form->FLD('images', 'fileman_type_Files(bucket=gallery_Pictures,align=vertical)', 'caption=Картинки');
        $form->FLD('dots', 'enum(no=Няма,out=Отвън,inner=Отвътре)', 'caption=Точки');
        $form->FLD('arrows', 'enum(no=Няма,out=Отвън,inner=Отвътре)', 'caption=Стрелки');
        $form->FLD('autoplay', 'time(suggestions=1 сек.|2 сек.|3 сек.|5 сек.|10 сек.,uom=secunds)', 'caption=Смяна през,placeholder=Няма');
        $form->FLD('maxSize', 'int(min=0)', 'caption=Макс. разм.,placeholder=0,unit=px');
    }
    
    
    /** Общи ресурси за библиотеката и прегледа в редактора. */
    public static function getCoreAssets()
    {
        $ver = slick_Setup::get('VERSION');

        return array('js' => "slick/{$ver}/js/slick.js", 'css' => "slick/{$ver}/css/slick.css");
    }


    public static function addAssets($tpl, $theme = true)
    {
        $assets = self::getCoreAssets();
        $tpl->push($assets['js'], 'JS', true);
        $tpl->push($assets['css'], 'CSS', true);
        if ($theme) {
            $ver = slick_Setup::get('VERSION');
            $tpl->push("slick/{$ver}/css/slick-theme.css", 'CSS');
            if ($ver === '2.0.1') {
                $tpl->push('slick/lib/bgerp.css', 'CSS');
            }
        }
    }


    /**
     * Връща HTML представянето на обекта
     *
     * @param stdClass $rec Записа за елемента от модела-библиотека
     * @param $maxWidth int Максимална широчина на елемента
     * @param $isAbsolute bool Дали URL-тата да са абсолютни
     *
     * @return core_ET Представяне на обекта в HTML шабло
     */
    public static function render($rec, $maxwidth = 1200, $absolute = false)
    {
        // Ако е текстов режим, да не сработва
        if (Mode::is('text', 'plain')) {
            
            return '';
        }
        
        $images = keylist::toArray($rec->images ?? '');

        // Ако няма картинки - да не сработва
        if (!is_array($images) || !countR($images)) {
            
            return ;
        }

        $id = ht::getUniqId('slick' . ($rec->id ?? ''));
        $dots = $rec->dots ?? null;
        $arrows = $rec->arrows ?? null;
        $autoplay = $rec->autoplay ?? 0;
        $maxSize = $rec->maxSize ?? 0;
        $tpl = new ET("
            <div>
                <div id='{$id}' class='[#OUTER_ARROWS#] [#OUTER_DOTS#]'>
                [#SLICK_SLIDES#]
                </div>
            </div>
        ");
        
        if ($maxSize > 0) {
            $maxwidth = $maxSize;
        }
        if ($arrows == 'out') {
            $tpl->replace('outerArrows', 'OUTER_ARROWS');
        }
        
        if ($dots == 'out') {
            $tpl->replace('outerDots', 'OUTER_DOTS');
        }
        
        $style = '';
        foreach ($images as $fileId) {
            $img = new thumb_Img(array(fileman::idToFh($fileId), $maxwidth, $maxwidth, 'fileman', 'mode' => 'small-no-change', 'isAbsolute' => $absolute));
            $name = $img->getThumbName();
            $imageURL = $img->getUrl('forced');
            $slide = "\n    <div{$style}><img style='width:100%;height:auto;' alt='{$name}' src='{$imageURL}'/></div>";
            $tpl->append($slide, 'SLICK_SLIDES');
            $style = ' style="display:none;"';
        }
        
        self::addAssets($tpl);

        $options = array(
            'slidesToShow' => 1,
            'adaptiveHeight' => true,
            'slidesToScroll' => 1,
            'dots' => $dots != 'no',
            'arrows' => $arrows != 'no',
            'autoplay' => $autoplay > 0,
            'autoplaySpeed' => 1000 * $autoplay,
        );
        
        $options = json_encode($options);
        
        // Стартираме slick
        jquery_Jquery::run($tpl, "$('#{$id}').not('.slick-initialized').slick({$options});", true);
        
        $tpl->removeBlocks();
        
        return $tpl;
    }
}
