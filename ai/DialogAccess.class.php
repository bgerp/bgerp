<?php


/**
 * Режим на достъп на разговорите с Аида: вътрешен или партньорски.
 *
 * Режимът се записва веднъж, при създаването на разговора, и не се сменя. Няма запис - вътрешен.
 * Непознат режим (напр. записан от по-нова версия) се отказва на всички.
 *
 * @category bgerp
 * @package  ai
 */
class ai_DialogAccess extends core_Manager
{
    /** Разговор на служител */
    const INTERNAL = 'internal';


    /** Разговор на външен клиент. Служител с роля aiMaster само го чете. */
    const PARTNER = 'partner';


    public $title = 'Режим на достъп на диалозите';

    public $loadList = 'plg_Created';

    // Записва го само кодът, който създава разговора.
    public $canList = 'no_one';
    public $canSingle = 'no_one';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'no_one';


    /** @var array dialogId => режим, в рамките на заявката */
    protected static $modes = array();


    public function description()
    {
        $this->FLD('dialogId', 'key(mvc=ai_Dialogs)', 'caption=Диалог, mandatory, input=none');
        // Не е enum: непознат режим трябва да се прочете такъв, какъвто е, за да бъде отказан
        $this->FLD('mode', 'varchar(16)', 'caption=Режим, mandatory, notNull, input=none');

        $this->setDbUnique('dialogId');
    }


    /** Между качването и init на ai таблицата липсва: тогава няма и партньорски разговори. */
    protected static function storageReady()
    {
        static $ready = false;
        if (!$ready) {
            $mvc = cls::get(__CLASS__);
            $ready = $mvc->db->tableExists($mvc->dbTableName);
        }

        return $ready;
    }


    /** Зарежда режимите на редовете в списък с една заявка. */
    public static function preload($dialogIds)
    {
        $ids = array();
        foreach ((array) $dialogIds as $id) {
            $id = (int) $id;
            if ($id > 0 && !isset(self::$modes[$id])) $ids[$id] = $id;
        }
        if (!$ids) return;

        $found = array();
        if (self::storageReady()) {
            $query = self::getQuery();
            $query->in('dialogId', $ids);
            $query->show('dialogId,mode');
            while ($rec = $query->fetch()) $found[(int) $rec->dialogId] = (string) ($rec->mode ?? '');
        }
        foreach ($ids as $id) self::$modes[$id] = $found[$id] ?? self::INTERNAL;
    }


    /** Режимът на разговора; незаписаният още разговор е вътрешен. */
    public static function getMode($dialogId)
    {
        $dialogId = (int) $dialogId;
        if ($dialogId <= 0) return self::INTERNAL;
        self::preload(array($dialogId));

        return self::$modes[$dialogId];
    }


    /** Записва режима на нов разговор. Записан режим не се сменя. */
    public static function setMode($dialogId, $mode)
    {
        $dialogId = (int) $dialogId;
        if ($dialogId <= 0 || !in_array($mode, array(self::INTERNAL, self::PARTNER), true)) error('Непознат режим на достъп');
        unset(self::$modes[$dialogId]);
        $current = self::getMode($dialogId);
        if ($current === $mode) return;
        if ($current !== self::INTERNAL) error('Режимът на достъп на разговора не може да се смени');

        // Без таблица записът спира с грешка: партньорски разговор не бива да остане като вътрешен
        self::save((object) array('dialogId' => $dialogId, 'mode' => $mode));
        self::$modes[$dialogId] = $mode;
    }


    /**
     * Допуска ли режимът действието във вътрешните екрани. Само стеснява: обичайните права важат след това.
     *
     * @param int      $dialogId
     * @param string   $action
     * @param int|null $userId  По подразбиране текущият потребител
     *
     * @return bool
     */
    public static function allows($dialogId, $action, $userId = null)
    {
        $mode = self::getMode($dialogId);
        if ($mode === self::INTERNAL) return true;
        if ($mode !== self::PARTNER || !in_array(strtolower((string) $action), array('single', 'read'), true)) return false;

        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();

        return $userId > 0 && core_Users::haveRole('aiMaster', $userId);
    }


    /** Вътрешният агент има инструментите на служител, затова не работи по друг разговор. */
    public static function requireInternal($dialogId)
    {
        if (self::getMode($dialogId) !== self::INTERNAL) error('Режимът на достъп на разговора не позволява това действие');
    }


    /**
     * Същото правило като SQL условие за четене в списък
     *
     * @param string $field      Полето с номера на диалога в заявката
     * @param bool   $isMaster   Има ли потребителят роля aiMaster
     *
     * @return string|null  null, ако няма какво да се ограничава
     */
    public static function getCondition($field, $isMaster)
    {
        if (!self::storageReady()) return null;

        $table = cls::get(__CLASS__)->dbTableName;
        $dialogId = str::phpToMysqlName('dialogId');
        $allowed = "'" . self::INTERNAL . "'" . ($isMaster ? ", '" . self::PARTNER . "'" : '');

        return "#{$field} NOT IN (SELECT `{$dialogId}` FROM `{$table}` WHERE `mode` NOT IN ({$allowed}))";
    }
}
