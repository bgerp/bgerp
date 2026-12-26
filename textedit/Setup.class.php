<?php


defIfNot('TEXTEDIT_EXTENSIONS', 'txt,text,log,md,markdown,csv,tsv,json,jsonl,xml,yaml,yml,ini,html,htm,css,js,ts,php,sql');
defIfNot('TEXTEDIT_MAX_SIZE', 2 * 1024 * 1024);


/**
 * Редактиране в браузъра без отделен сървър.
 */
class textedit_Setup extends core_ProtoSetup
{
    public $version = '0.1';

    public $depends = 'codemirror=6.0';

    public $info = 'Редактиране на текстови файлове с версии и заключване';

    public $configDescription = array(
        'TEXTEDIT_EXTENSIONS' => array('varchar(512)', 'caption=Файлове->Разширения'),
        'TEXTEDIT_MAX_SIZE' => array('fileman_FileSize', 'caption=Файлове->Максимален размер,mandatory'),
    );


    public function install()
    {
        $html = parent::install();
        $html .= core_Plugins::installPlugin('Редактиране на текстови файлове', 'textedit_Plugin', 'fileman_Files', 'private');

        return $html;
    }
}
