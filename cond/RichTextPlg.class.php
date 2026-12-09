<?php


/**
 * Пасаж
 *
 *
 * @category  bgerp
 * @package   cond
 *
 * @author    Kristiyan Serafimov <kristian.plamenov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class cond_RichTextPlg extends core_Plugin
{
    /**
     * За конвертиране на съществуващи MySQL таблици от предишни версии
     */
    public $oldClassName = 'passage_RichTextPlg';
    
    
    /**
     * Добавя бутон за качване на документ
     *
     * @param core_Mvc              $mvc
     * @param core_ObjectCollection $toolbarArr
     * @param array                 $attr
     */
    public static function on_AfterGetToolbar($mvc, &$toolbarArr, &$attr)
    {
        // Ако има права за добавяне
        if (cond_Texts::haveRightFor('list') && ($mvc->params['passage'] ?? null)) {
            // id
            ht::setUniqId($attr);
            $id = $attr['id'];
            
            // Име на функцията и на прозореца
            $callbackName = 'placePassage_' . $id;
            
            $args = "'resizable=yes,scrollbars=yes,status=no,location=no,menubar=no'";
            if (!Mode::is('screenMode', 'narrow')) {
                $args .= " + ',width=' + Math.round(screen.availWidth * 0.8) + ',height=' + Math.round(screen.availHeight * 0.8)";
            }
            
            Request::setProtected('groupName, callback');
            
            // URL за добавяне на документи
            $url = toUrl(array('cond_Texts', 'Dialog', 'callback' => $callbackName, 'groupName' => $mvc->params['passage']));
            
            // JS фунцкията, която отваря прозореца
            $js = "openWindow('{$url}', '{$callbackName}', {$args}); return false;";
            
            // Бутон за отвяряне на прозореца
            $addPassage = new ET("<a class=rtbutton title='" . tr('Добавяне на пасаж') . "' onclick=\"{$js}\">" . tr('Пасаж') . '</a>');
            
            // JS функцията
            $callback = "function {$callbackName}(passage) {
                var ta = get$('{$id}');
                rp(passage, ta, 1);
                
                return false;
            }";
            
            // Добавяме скрипта
            $addPassage->appendOnce($callback, 'SCRIPTS');
            
            // Добавяне в групата за добавяне на документ
            $toolbarArr->add($addPassage, 'filesAndDoc', 1000.056);
        }
    }


    /**
     * Поставя форматираното съдържание на всеки пасаж в неговия изглед.
     */
    public static function on_CatchRichtextBlocks($mvc, &$html, &$blocks)
    {
        $pattern = '/\[passage=([0-9]{1,32})\](.*?)\[\/passage\][\r\n]{0,2}/is';
        $html = preg_replace_callback($pattern, function ($match) use ($mvc, &$blocks) {
            if (!$match[1]) {
                return $match[0];
            }

            $place = $mvc->getPlace();
            $body = $match[2] === '' ? '' : $mvc->formatRichtextFragment($match[2]);
            $blocks[$place] = new ET(cond_Texts::replaceView($body, $match[1]));

            return core_ET::toPlace($place);
        }, $html);
    }
}
