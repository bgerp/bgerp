<?php


/**
 * Само за полета с тип text(editor=codemirror,language=...).
 */
class codemirror_Plugin extends core_Plugin
{
    public static function on_AfterRenderInput($type, &$tpl, $name, $value = '', $attr = array())
    {
        if (($type->params['editor'] ?? '') !== 'codemirror') {

            return;
        }

        // При директно renderInput($name, $value) няма аргумент за атрибутите.
        if (empty($attr['id'])) {
            $attr['id'] = ht::getUniqId('codemirror');
            $tpl->prepend('<div id="' . $attr['id'] . '">');
            $tpl->append('</div>');
        }
        $options = codemirror_Editor::load($tpl, $type->params['language'] ?? 'text');
        $id = json_encode($attr['id'], JSON_HEX_TAG);
        $config = json_encode($options, JSON_HEX_TAG);
        jquery_Jquery::run($tpl, "bgCodeMirror.attach({$id}, {$config});");
    }
}
