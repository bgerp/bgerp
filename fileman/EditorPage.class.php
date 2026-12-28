<?php


/**
 * Общ изглед на самостоятелните редактори на файлове.
 */
class fileman_EditorPage
{
    /** Връща дали редакторът следва светлия и тъмния режим на v2. */
    public static function prepare($tpl, $icon)
    {
        $v2 = core_page_Wrapper::getInternalTheme() === 'core_page_InternalV2';
        if ($v2) {
            cls::get('core_page_InternalV2')->applyThemeColors($tpl);
        }

        $tpl->appendOnce(ht::createElement('link', array(
            'id' => 'fileman-editor-icon', 'rel' => 'icon', 'type' => 'image/png',
            'href' => sbf($icon, ''), 'data-v2' => (int) $v2,
        )), 'HEAD');
        $tpl->push('fileman/css/editorPage.css', 'CSS');
        $tpl->push('fileman/js/editorPage.js', 'JS');

        return $v2;
    }
}
