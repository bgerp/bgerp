<?php


/**
 * Клас 'jqdatepick_Plugin' - избор на дата
 *
 *
 * @category  vendors
 * @package   jqdatepick
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @todo:     Да се документира този клас
 */
class jqdatepick_Plugin extends core_Plugin
{
    /**
     * Изпълнява се преди рендирането на input
     */
    public function on_BeforeRenderInput(&$invoker, &$ret, $name, $value, &$attr = array())
    {
        ht::setUniqId($attr);
        // comboBoxInit измерва полето преди Datepick да добави своя клас.
        $attr['class'] = ($attr['class'] ?? '') . ' jqDateInput';
    }
    
    
    /**
     * Изпълнява се след рендирането на input
     */
    public function on_AfterRenderInput(&$invoker, &$tpl, $name, $value, $attr = array())
    {
        $conf = core_Packs::getConfig('jqdatepick');
        
        $tpl->push('jqdatepick/' . ($conf->JQDATEPICKER_VERSION ?? JQDATEPICKER_VERSION) . '/jquery.datepick.css', 'CSS', true);
        foreach (jqdatepick_Setup::getJsFiles(core_Lg::getCurrent()) as $file) {
            $tpl->push($file, 'JS', true);
        }
        
        // custom стилове за плъгина
        $tpl->push('jqdatepick/css/jquery.datepick-custom.css', 'CSS', true);
        
        $alignment = Mode::is('screenMode', 'narrow') ? 'top' : 'bottom';
        
        // Във v2 'bottom' обръща календара нагоре при нужда, а шестте реда запазват височината при смяна на месеца.
        // Изчистването не изпраща change. Уведомяваме формата, без да задействаме допълнителен onchange.
        jquery_Jquery::run($tpl, "
            var options = {
                renderer: $.datepick.weekOfYearRenderer,
                dateFormat: 'dd.mm.yyyy',
                alignment: '{$alignment}'
            };
            if ($('body').hasClass('modern-v2')) {
                options.showOnFocus = !$('#{$attr['id']}').hasClass('combo');
                options.alignment = 'bottom';
                options.fixedWeeks = true;
                options.showOtherMonths = true;
                options.showSpeed = 0;
                options.onShow = function (picker) {
                    $(this).trigger('datepick:show', [picker[0]]);
                };
                options.onSelect = function () {
                    $(this).trigger('datepick:select');
                };
            }
            $('#{$attr['id']}').datepick(options);
        ");
    }
}
