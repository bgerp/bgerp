<?php


/**
 * Клас 'page_Wrapper' - Опаковка на страниците
 *
 *
 * @category  ef
 * @package   page
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class core_page_Wrapper extends core_BaseClass
{
    /**
     * Прави стандартна 'обвивка' на изгледа
     */
    public function render_($content)
    {
        // Определяме каква да е темата обвивката на страницата
        if (!($tplName = Mode::get('wrapper'))) {
            if (Mode::is('printing')) {
                $tplName = 'page_Print';
            } elseif (haveRole('admin,ceo,manager,officer,executive')) {
                $tplName = 'core_page_Internal';
            } else {
                $tplName = 'cms_page_External';
            }
        }
        
        // Определяне на темите, в случаите, когато се изисква външната или вътрешната обвивка
        if ($tplName == 'core_page_Internal') {
            $tplName = self::getInternalTheme();
        }
        
        // Избираме edit иконата само ако в крайното съдържание действително е
        // включена форма за въвеждане. Така временни, отхвърлени при подготовката
        // форми не променят иконата на страницата.
        $hasInputForm = $content instanceof core_ET && countR($content->getArray('POST_INPUT_FORM_FAVICON'));
        Mode::set('renderedInputForm', (bool) $hasInputForm);

        // Зареждаме опаковката
        $wrapperTpl = cls::get($tplName);
        
        if ($content instanceof core_Redirect) {
            cls::get('core_ET')->replace($content, 'PAGE_CONTENT');
        }
        
        $wrapperTpl->prepare();
        
        self::replaceSpecialPlaceholders($wrapperTpl);
        
        // Изпращаме на изхода опаковано съдържанието
        $wrapperTpl->replace($content, 'PAGE_CONTENT');
        
        $wrapperTpl->output();
    }
    
    
    /**
     * Връща класа на избраната вътрешна тема (настройка "Вътрешен изглед -> Тема")
     *
     * @return string
     */
    public static function getInternalTheme()
    {
        // По подразбиране е класическата тема; новата (v2) се включва само с изричен избор
        $theme = core_Setup::get('INTERNAL_THEME');
        $tplName = ($theme == 'v2') ? 'core_page_InternalV2' : 'core_page_InternalModern';
        
        if (!cls::load($tplName, true)) {
            $tplName = 'core_page_InternalModern';
        }
        
        return $tplName;
    }


    /** Само за елементи на вътрешния екран, извън печат и експорти. */
    public static function isInternalV2()
    {
        if (Mode::isReadOnly() || Mode::is('text', 'plain') || Mode::is('exporting') || Mode::is('renderForLlm')) {
            return false;
        }

        $wrapper = Mode::get('wrapper');
        if ($wrapper && $wrapper !== 'core_page_Internal') {
            return $wrapper === 'core_page_InternalV2';
        }

        return ($wrapper || haveRole('admin,ceo,manager,officer,executive')) && self::getInternalTheme() === 'core_page_InternalV2';
    }
    
    
    /**
     * Замества специалните плейсхолдъри
     *
     * @param core_ET|string $tpl
     */
    protected static function replaceSpecialPlaceholders(&$tpl)
    {
        if (!($tpl instanceof core_ET)) {

//            return $tpl;
            
            $tpl = new ET($tpl);
        }
        
        // Вземаме плейсхолдерите
        $placeHolders = $tpl->getPlaceHolders();
        
        // Заместваме специалните плейсхолдери, със съдържанието към което те сочат
        foreach ($placeHolders as $place) {
            $method = explode('::', $place);
            
            if (countR($method) != 2) {
                continue;
            }
            
            $html = call_user_func($method);
            
            if ($html instanceof core_ET) {
                $content = $html->getContent(null, 'CONTENT', false, false);
            } else {
                $content = $html;
            }
            
            if (strpos($content ?? '', '::') !== false) {
                self::replaceSpecialPlaceholders($html);
            }
            
            $tpl->replace($html, $place);
        }
    }
}
