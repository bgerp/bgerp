<?php


/**
 * Вътрешни бележки към запазено съдържание на файл
 *
 * @category  vendors
 * @package   fileman
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class fileman_VersionNotes extends core_Manager
{
    const MAX_LENGTH = 2000;


    public $title = 'Бележки към версии на файлове';


    public $loadList = 'plg_Created,fileman_Wrapper';


    public $canRead = 'no_one';


    public $canWrite = 'no_one';


    public function description()
    {
        $this->FLD('versionId', 'key(mvc=fileman_Versions,select=version)', 'caption=Версия,mandatory');
        $this->FLD('body', 'text(rows=4)', 'caption=Вътрешна бележка,mandatory');
        $this->FLD('source', 'enum(user=Потребител,aida=Аида)', 'caption=Източник,mandatory');
        $this->setDbIndex('versionId');
    }


    /**
     * Записът на файл трябва да работи и преди инициализацията на новата таблица.
     */
    public static function storageReady()
    {
        static $ready;
        if (!isset($ready)) {
            $mvc = cls::get(get_called_class());
            $ready = $mvc->db->tableExists($mvc->dbTableName);
        }

        return $ready;
    }


    /**
     * Свалянето зависи от кофата. Външните потребители не виждат служебните бележки.
     */
    public static function canAccess($file, $write = false)
    {
        return !empty($file->id) && ($file->state ?? '') !== 'rejected' && core_Users::getCurrent() > 0 && core_Users::isPowerUser()
            && fileman_Files::haveRightFor('single', $file) && fileman_Files::haveRightFor('download', $file)
            && (!$write || (!fileman_Files::isBlank($file) && fileman_Files::haveRightFor('editfile', $file))) && self::storageReady();
    }


    /**
     * Една версия може да получи нови данни преди изпращането на формата.
     */
    public static function revision($version)
    {
        return substr(hash('sha256', $version->id . '/' . $version->dataId), 0, 20);
    }


    /**
     * Защитата при запис и почистване важи и без право за четене на текста.
     */
    public static function notedIds($versions)
    {
        $ids = array();
        $versionIds = array_map('intval', array_column($versions, 'id'));
        if (!$versionIds || !self::storageReady()) {

            return $ids;
        }
        $query = self::getQuery();
        $query->in('versionId', $versionIds);
        $query->show('versionId');
        while ($rec = $query->fetch()) {
            $ids[$rec->versionId] = true;
        }

        return $ids;
    }


    /**
     * Бележки по номер на версия, само за файла, до който имаме достъп.
     */
    public static function getForFile($file, $number = null)
    {
        if (!self::canAccess($file)) {

            return null;
        }
        $versions = fileman_Versions::getList($file->_fileHnd ?? $file->fileHnd);
        if (isset($number)) {
            $versions = isset($versions[$number]) ? array($versions[$number]) : array();
        }
        if (!$versions) {

            return array();
        }

        $numbers = array_column($versions, 'version', 'id');
        $notes = array();
        $query = self::getQuery();
        $query->in('versionId', array_map('intval', array_keys($numbers)));
        $query->orderBy('id', 'ASC');
        while ($rec = $query->fetch()) {
            $notes[$numbers[$rec->versionId]][] = array(
                'author' => core_Users::getNick((int) $rec->createdBy),
                'createdOn' => $rec->createdOn,
                'source' => $rec->source,
                'text' => $rec->body,
            );
        }

        return $notes;
    }


    /**
     * Бележката и промяната на съдържанието се подреждат с общото заключване на файла.
     */
    public static function appendNote($handle, $revision, $text, &$error = null, $source = 'user')
    {
        $error = null;
        $target = is_string($handle) ? fileman_Versions::parseHnd($handle) : null;
        $text = is_string($text) ? trim($text) : '';
        if (!$target || !in_array($source, array('user', 'aida'), true)) {
            $error = 'Липсва точна версия или валиден източник';

            return false;
        }
        if ($text === '' || mb_strlen($text) > self::MAX_LENGTH) {
            $error = 'Въведете бележка от 1 до ' . self::MAX_LENGTH . ' знака';

            return false;
        }

        list($fh, $number) = $target;
        $key = fileman_Versions::getLockKey($fh);
        if (!core_Locks::obtain($key)) {
            $error = 'Файлът се записва в момента. Опитайте отново.';

            return false;
        }
        try {
            $file = fileman_Files::fetch(array("#fileHnd = '[#1#]'", $fh), '*', false);
            if (!self::canAccess($file, true)) {
                $error = 'Липсва файл или право за добавяне на бележка';

                return false;
            }
            $version = fileman_Versions::fetch(array("#fileHnd = '[#1#]' AND #version = [#2#]", $fh, $number), '*', false);
            if (!$version || self::revision($version) !== $revision || (empty($version->to) && $version->dataId != $file->dataId)) {
                $error = 'Версията е променена или липсва. Отворете списъка с версии отново.';

                return false;
            }

            $rec = (object) array('versionId' => $version->id, 'body' => $text, 'source' => $source);
            if (!self::save($rec)) {
                $error = 'Неуспешен запис на бележката';

                return false;
            }
            fileman_Files::logWrite('Бележка към версия ' . $number, $file->id);

            return $rec->id;
        } finally {
            core_Locks::release($key);
        }
    }


    /**
     * Само обикновен текст, включително при цитиране на файл или шаблон.
     */
    public static function renderNotes($version, $notes, $canAdd)
    {
        $lines = array();
        foreach ($notes as $note) {
            $by = core_Type::escape($note['author']);
            if ($note['source'] === 'aida') {
                $by .= ' ' . tr('чрез Аида||via Aida');
            }
            $date = dt::mysql2verbal($note['createdOn'], 'd.m.Y H:i');
            $text = ET::escape(nl2br(htmlspecialchars($note['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')));
            $lines[] = "<div style='overflow-wrap:anywhere'><small class='quiet'>{$by}, {$date}</small><br>{$text}</div>";
        }
        if ($canAdd) {
            $lines[] = self::getAddLink($version);
        }

        return implode('', $lines);
    }


    /** Връзка към бележка за точното съдържание на версията. */
    public static function getAddLink($version)
    {
        Request::setProtected('noteHandle,noteRevision');
        try {
            $handle = $version->fileHnd . fileman_Versions::HND_SEPARATOR . $version->version;
            $url = array(get_called_class(), 'note', 'noteHandle' => $handle, 'noteRevision' => self::revision($version));

            return ht::createLink(tr('Бележка||Note'), $url, null, array('ef_icon' => 'img/16/comment_add.png', 'title' => tr('Добавяне на вътрешна бележка||Add internal note')));
        } finally {
            Request::removeProtected('noteHandle,noteRevision');
        }
    }


    public function act_Note()
    {
        Request::setProtected('noteHandle,noteRevision');
        $handle = Request::get('noteHandle', 'varchar');
        $revision = Request::get('noteRevision', 'varchar');
        expect($revision && ($target = fileman_Versions::parseHnd($handle)));
        list($fh, $number) = $target;
        $file = fileman_Files::fetchByFh($fh);
        expect(self::canAccess($file, true), 'Липсва право за добавяне на бележка');
        $retUrl = array('fileman_Files', 'single', $fh, 'currentTab' => 'versions', '#' => 'fileDetail');
        $form = cls::get('core_Form');
        $form->title = "Вътрешна бележка към версия||Internal note for version|* {$number} - " . fileman_Files::getVerbal($file, 'name');
        $form->FLD('body', 'text(rows=4)', 'caption=Бележка||Note,mandatory');
        $form->info = tr('Вижда се от вътрешните потребители с право за сваляне. Остава в bgERP при изпращане на файла.||Visible to internal users with download access. Stays in bgERP when you send the file.');
        $form->input();
        if ($form->isSubmitted()) {
            if (self::appendNote($handle, $revision, $form->rec->body ?? '', $error)) {

                return new Redirect($retUrl, '|Бележката е добавена към версия|* ' . $number);
            }
            $form->setError('body', $error);
        }
        $form->toolbar->addSbBtn('Запис', 'save', 'ef_icon=img/16/disk.png');
        $form->toolbar->addBtn('Отказ', $retUrl, 'ef_icon=img/16/close-red.png');

        return $this->renderWrapping($form->renderHtml());
    }
}
