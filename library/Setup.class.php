<?php


/**
 * Библиотека: общите файлове на фирмата - снимки, бланки, сертификати, лога, видео.
 * Частта за Аида е library_Aida в smart и се включва само когато я има
 *
 * @category  bgerp
 * @package   library
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class library_Setup extends core_ProtoSetup
{
    public $version = '0.1';
    public $startCtr = 'library_Files';
    public $startAct = 'list';
    public $info = 'Библиотека с общите файлове на фирмата';
    public $managers = array('library_Kinds', 'library_Groups', 'library_Files', 'library_Versions', 'library_Uses');
    public $roles = 'libraryMaster';
    public $defClasses = 'library_FileButton';

    public $menuItems = array(array(1.999905, 'Документи', 'Библиотека', 'library_Files', 'default', 'powerUser'));

    public $cronSettings = array(
        array('systemId' => 'Library file text', 'description' => 'Добавя текста от файловете към търсенето в Библиотеката',
            'controller' => 'library_Files', 'action' => 'IndexText', 'period' => 10, 'offset' => 4, 'timeLimit' => 60),
    );


    public function install()
    {
        $html = parent::install();
        $buckets = cls::get('fileman_Buckets');
        $html .= $buckets->createBucket(library_Files::INPUT_BUCKET, 'Качени за Библиотеката', null, '600MB', 'powerUser', 'powerUser');
        $html .= $buckets->createBucket(library_Files::BUCKET, 'Файлове в Библиотеката', null, '600MB', 'powerUser', 'powerUser');
        $html .= cls::get('core_Plugins')->installPlugin('Достъп до файловете в Библиотеката', 'library_plg_FileAccess', 'fileman_Files', 'private');
        if (cls::load('library_Aida', true)) $html .= library_Aida::install();

        return $html;
    }


    public function loadSetupData($itr = '')
    {
        $res = parent::loadSetupData($itr);
        if (cls::load('library_Aida', true)) $res .= library_Aida::loadSetupData();

        return $res;
    }


    public function deinstall()
    {
        $html = parent::deinstall();
        if ($this->canDeinstall() && cls::load('library_Aida', true)) $html .= library_Aida::deinstall();

        return $html;
    }
}
