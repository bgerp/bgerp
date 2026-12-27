<?php


/**
 * CodeMirror 6 за текстови полета и редактори на файлове.
 */
class codemirror_Setup extends core_ProtoSetup
{
    public $version = '6.0';

    public $info = 'Текстов редактор CodeMirror 6';


    public function install()
    {
        $html = parent::install();
        $html .= core_Plugins::installPlugin('CodeMirror за текстови полета', 'codemirror_Plugin', 'type_Text', 'private');

        return $html;
    }
}
