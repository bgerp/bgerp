<?php


/**
 * Типовете на файловете на документите (prodfiles_Files): списъкът е на фирмата. Потребителят въвежда нов тип направо
 * във формата за качване; генераторите (prodfiles_FileGeneratorIntf) и пакетите намират своя тип по кода му.
 *
 * @category  bgerp
 * @package   prodfiles
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 * @title     Типове файлове
 */
class prodfiles_FileTypes extends core_Manager
{
    /**
     * Заглавие
     */
    public $title = 'Типове файлове||File types';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Тип файл||File type';


    /**
     * Плъгини
     */
    public $loadList = 'plg_Created, plg_Modified, plg_RowTools2, plg_State2, plg_Sorting, prodfiles_Wrapper';


    /**
     * Права: типовете се пазят, ненужният се затваря
     */
    public $canList = 'admin';

    public $canAdd = 'admin';

    public $canEdit = 'admin';

    public $canEditsysdata = 'admin';

    public $canChangestate = 'admin';

    public $canDelete = 'no_one';


    /**
     * Полета в списъка
     */
    public $listFields = 'name,rejectOld,sysId,state,createdOn,createdBy';


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('name', 'varchar(64)', 'caption=Наименование,mandatory');
        $this->FLD('rejectOld', 'enum(ask=Питай||Ask,yes=Да,no=Не)', 'caption=Оттегляне на стара версия||Reject the old version,notNull,value=ask,maxRadio=3,hint=Нов файл от типа оттегля ли предишните от неговата група; генерираният - само предишните генерирани');
        $this->FLD('sysId', 'varchar(32,nullIfEmpty)', 'caption=Код,input=none,hint=За програмите, които сами записват файлове от типа');

        $this->setDbUnique('name');
        $this->setDbUnique('sysId');
    }


    /**
     * Типът по id, код или наименование, без да се създава
     *
     * @param int|string $kind
     *
     * @return stdClass|null
     */
    public static function getByKind($kind)
    {
        if (is_numeric($kind)) {

            return self::fetch((int) $kind) ?: null;
        }
        $kind = self::normalizeName($kind);
        if ($kind === '') {

            return null;
        }
        $rec = self::fetch(array("#sysId = '[#1#]'", $kind));

        return $rec ?: self::fetchByName($kind);
    }


    /**
     * Типът по наименование, без значение от главните букви
     *
     * @param string $name
     *
     * @return stdClass|null
     */
    public static function fetchByName($name)
    {
        $name = mb_strtolower(self::normalizeName($name));
        if ($name === '') {

            return null;
        }
        $query = self::getQuery();
        while ($rec = $query->fetch()) {
            if (mb_strtolower($rec->name) === $name) {

                return $rec;
            }
        }

        return null;
    }


    /**
     * Типът с това наименование; нов, ако го няма
     *
     * @param string $name
     *
     * @return int|null
     */
    public static function force($name)
    {
        $name = self::normalizeName($name);
        if ($name === '') {

            return null;
        }
        $rec = self::fetchByName($name);
        if ($rec) {

            return (int) $rec->id;
        }

        return (int) self::save((object) array('name' => $name, 'rejectOld' => 'ask', 'state' => 'active')) ?: null;
    }


    /**
     * Типът на програма по кода му; нов, ако го няма. Съществуващ тип със същото наименование и без код получава кода.
     * Наименованието и настройката на записания тип не се пипат - администраторът може да ги е сменил.
     *
     * @param string      $sysId
     * @param string      $name
     * @param string|null $rejectOld - ask, yes или no за нов тип
     *
     * @return int|null
     */
    public static function forceBySysId($sysId, $name, $rejectOld = null)
    {
        $sysId = trim((string) $sysId);
        if ($sysId === '') {

            return null;
        }
        $rec = self::fetch(array("#sysId = '[#1#]'", $sysId));
        if ($rec) {

            return (int) $rec->id;
        }
        $rec = self::fetchByName($name);
        if ($rec && empty($rec->sysId)) {
            $rec->sysId = $sysId;
            self::save($rec, 'sysId');

            return (int) $rec->id;
        }
        $name = self::normalizeName($name);
        if ($rec || $name === '') {
            $name = $sysId;
        }
        $rejectOld = in_array($rejectOld, array('ask', 'yes', 'no'), true) ? $rejectOld : 'ask';

        return (int) self::save((object) array('name' => $name, 'sysId' => $sysId, 'rejectOld' => $rejectOld, 'state' => 'active')) ?: null;
    }


    /**
     * Наименованията на действащите типове за предложения в полето
     *
     * @return array - наименование => наименование
     */
    public static function getTypeNames()
    {
        $res = array();
        $query = self::getQuery();
        $query->where("#state != 'closed'");
        $query->orderBy('name', 'ASC');
        while ($rec = $query->fetch()) {
            $res[$rec->name] = $rec->name;
        }

        return $res;
    }


    /**
     * Наименованието на типа
     *
     * @param int $id
     *
     * @return string
     */
    public static function getName($id)
    {
        return (string) (self::fetchField((int) $id, 'name') ?? '');
    }


    /**
     * Наименование без излишните интервали
     *
     * @param mixed $name
     *
     * @return string
     */
    protected static function normalizeName($name)
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $name));
    }


    /**
     * Наименованието без излишните интервали и уникално
     */
    public static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) {

            return;
        }
        $form->rec->name = self::normalizeName($form->rec->name ?? '');
        $same = self::fetchByName($form->rec->name);
        if ($same && (int) $same->id !== (int) ($form->rec->id ?? 0)) {
            $form->setError('name', 'Вече има такъв тип');
        }
    }
}
