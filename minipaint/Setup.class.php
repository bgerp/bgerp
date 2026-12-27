<?php


/**
 * Редактиране на растерни изображения с miniPaint в браузъра.
 *
 * @package   minipaint
 * @license   GPL 3
 */
class minipaint_Setup extends core_ProtoSetup
{
    public $version = '0.1';

    public $info = 'Създаване и редактиране на изображения със слоеве в miniPaint';

    public $managers = array('minipaint_Projects');


    public function install()
    {
        $html = parent::install();
        $html .= core_Plugins::installPlugin('Редактиране с miniPaint', 'minipaint_Plugin', 'fileman_Files', 'private');
        $html .= core_Plugins::installPlugin('Ново изображение с miniPaint', 'minipaint_Plugin', 'fileman_Log', 'private');
        $html .= core_Plugins::installPlugin('Слоеве на версиите в miniPaint', 'minipaint_Plugin', 'fileman_Versions', 'private');

        return $html;
    }
}
