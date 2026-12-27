<?php

/** Show internal relationship notes only on the interactive CRM card. */
class ai_plg_ContragentProfile extends core_Plugin
{
    public static function on_AfterRenderSingle($mvc, &$tpl, $data)
    {
        if (Mode::isReadOnly() || Mode::is('renderForLlm') || Mode::is('text', 'plain') || Mode::is('printing') || Mode::is('pdf')
            || !haveRole('powerUser') || empty($data->rec->folderId)) return;
        $folder = (int) $data->rec->folderId;
        $target = ai_DialogExtras::resolveObject('#F' . $folder);
        $notes = $target ? ai_Briefs::getNotes(array($target), array(), true)[$target['key']] ?? array() : array();
        if (!$notes) return;
        $block = new ET('<details class="detail-info"><summary>[#title#]</summary>[#body#]</details>');
        $block->replace(tr('Бриф информация'), 'title');
        $block->replace(ai_Briefs::renderNotes($notes), 'body');
        $tpl->prepend($block, 'DETAILS');
    }
}
