<?php


/**
 * Файлови чернови на Аида: работни копия на таблици и текстови файлове, които агентите
 * създават и променят стъпково и записват във fileman
 *
 * Черновата принадлежи на разговора (главната сесия и нейните подагенти). Трайният
 * резултат е файлът във fileman; черновата се чисти след KEEP_DAYS дни без промяна.
 *
 * @category  bgerp
 * @package   ai
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_FileDrafts extends core_Manager
{
    /**
     * Дни, след които неизползвана чернова се изтрива
     */
    const KEEP_DAYS = 30;


    /**
     * Заглавие
     */
    public $title = 'Файлови чернови на Аида';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Файлова чернова';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, plg_Modified, plg_RowTools2, ai_Wrapper';


    /**
     * Права
     */
    public $canList = 'debug';
    public $canRead = 'debug';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'aiMaster,admin';


    /**
     * Полета в списъка
     */
    public $listFields = 'id, kind, name, rootSessionId, dialogId, fileHnd, state, savedOn, modifiedOn';


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('kind', 'enum(spreadsheet=Таблица, text=Текст)', 'caption=Вид, notNull');
        $this->FLD('name', 'varchar(255)', 'caption=Име на файла');
        $this->FLD('content', 'blob(16777215, serialize, compress)', 'caption=Съдържание, column=none, single=none');
        $this->FLD('rootSessionId', ai_DialogEngine::getKeyType('session'), 'caption=Разговор->Главна сесия');
        $this->FLD('dialogId', 'key(mvc=ai_Dialogs, allowEmpty)', 'caption=Разговор->Диалог');
        $this->FLD('sourceFh', 'fileman_FileType(size=48,bucket=exportFiles)', 'caption=Отворена от файл, column=none');
        $this->FLD('baseDataId', 'key(mvc=fileman_Data,allowEmpty)', 'caption=Данни при отваряне или последен запис, column=none');
        $this->FLD('fileHnd', 'fileman_FileType(bucket=exportFiles)', 'caption=Записан файл');
        $this->FLD('state', 'enum(open=Отворена, saved=Записана)', 'caption=Състояние, notNull, default=open');
        $this->FLD('savedOn', 'datetime', 'caption=Записана на');

        $this->setDbIndex('rootSessionId');
        $this->setDbIndex('modifiedOn');
    }


    /** Главната сесия на разговора, в който Аида работи в момента */
    protected static function getRootSessionId()
    {
        return ai_DialogEngine::getCurrentSession()['rootId'] ?? null;
    }


    /**
     * Има ли разговор, в който да се пазят чернови
     *
     * @return bool
     */
    public static function isAvailable()
    {
        return (bool) self::getRootSessionId();
    }


    /**
     * Създава чернова за текущия разговор
     *
     * @param string      $kind    - spreadsheet|text
     * @param string      $name    - име на файла
     * @param array       $content - структурата на черновата
     * @param string|null $sourceFh - файлът, от който е отворена
     * @param int|null    $baseDataId - данните при отваряне
     *
     * @return stdClass
     */
    public static function create($kind, $name, $content, $sourceFh = null, $baseDataId = null)
    {
        $rec = (object) array(
            'kind'          => $kind,
            'name'          => $name,
            'content'       => $content,
            'rootSessionId' => self::getRootSessionId(),
            'sourceFh'      => $sourceFh,
            'baseDataId'    => $baseDataId,
            'state'         => 'open',
        );
        if ($rec->rootSessionId && cls::load('ai_Dialogs', true)) {
            $dialog = ai_Dialogs::getDialogOfSession($rec->rootSessionId);
            $rec->dialogId = $dialog->id ?? null;
        }
        self::save($rec);

        return $rec;
    }


    /**
     * Чернова по id, ако е на текущия разговор
     *
     * @param int $draftId
     *
     * @return stdClass|null
     */
    public static function getDraft($draftId)
    {
        $rec = self::fetch((int) $draftId, '*', false);
        $root = self::getRootSessionId();

        return $rec && $root && (int) $rec->rootSessionId === $root ? $rec : null;
    }


    /**
     * Записва новото съдържание на чернова
     *
     * @param stdClass $rec
     * @param array    $content
     */
    public static function store($rec, $content)
    {
        $rec->content = $content;
        self::save($rec, 'content');
    }


    /**
     * Отбелязва записания файл
     *
     * @param stdClass $rec
     * @param string   $fh
     * @param string   $name
     * @param int|null $dataId
     * @param array|null $content - обновена чернова спрямо записаната версия
     */
    public static function markSaved($rec, $fh, $name, $dataId = null, $content = null)
    {
        $rec->fileHnd = $fh;
        $rec->baseDataId = $dataId;
        $rec->name = $name;
        $rec->state = 'saved';
        $rec->savedOn = dt::now();
        $fields = 'fileHnd, baseDataId, name, state, savedOn';
        if ($content !== null) {
            $rec->content = $content;
            $fields .= ', content';
        }
        self::save($rec, $fields);
    }


    /**
     * Изтрива черновите без промяна повече от KEEP_DAYS дни
     */
    public function cron_Maintain()
    {
        $this->delete(array("#modifiedOn < '[#1#]'", dt::addDays(-self::KEEP_DAYS)));
    }
}
