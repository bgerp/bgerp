<?php


/**
 * Общи описания на драйверите за контролери
 *
 * @category  bgerp
 * @package   sens2
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class sens2_DriverDescriptions extends core_Manager
{
    /** @var string Заглавие на списъка */
    public $title = 'Описания на драйвери';

    /** @var string Заглавие на запис */
    public $singleTitle = 'Описание на драйвер';

    /** @var string Плъгини на регистъра */
    public $loadList = 'plg_Created, plg_Modified, plg_RowTools2, plg_Search, sens2_Wrapper';

    /** @var string Колони в каталога */
    public $listFields = 'driver,availability,description,notes,modifiedOn,modifiedBy';

    /** @var string Полета за търсене по модел и предназначение */
    public $searchFields = 'driver,description,notes';

    /** @var string Права за разглеждане */
    public $canRead = 'ceo,sens,admin';

    /** @var string Права за попълване на описания */
    public $canWrite = 'ceo,sens,admin';

    /** @var string Началните описания се редактират като ръчно въведените */
    public $canEditsysdata = 'ceo,sens,admin';

    /** @var string Запазваме реда и при изчистване на текста, за да не се внесе повторно */
    public $canDelete = 'no_one';


    /**
     * Едно описание за клас на драйвер, независимо от инсталацията на пакета му.
     */
    public function description()
    {
        $this->FLD('driver', 'varchar(128,ci)', 'caption=Драйвер,mandatory');
        $this->FNC('availability', 'enum(all=Всички статуси||All statuses,installed=Инсталиран||Installed,available=Наличен за инсталиране||Available to install,missing=Липсва код||Missing source)', 'caption=Статус,input=none');
        $this->FLD('description', 'text(rows=5)', 'caption=Описание,hint=Общо за всички контролери с този драйвер. Видимо за Аида при справки за показанията. Не въвеждайте данни за достъп.');
        $this->FLD('notes', 'text(rows=3)', 'caption=Особености,hint=Как се тълкуват показанията. Видимо за Аида при справки за показанията.');
        $this->setDbUnique('driver');
    }


    /**
     * Съществуващото описание остава свързано със същия клас.
     *
     * @param sens2_DriverDescriptions $mvc
     * @param stdClass $data
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = $data->form ?? null;
        if (!empty($form->rec->id)) {
            $form->setReadOnly('driver');
        } else {
            $form->setOptions('driver', array('' => '') + self::getRegisteredDrivers());
        }
    }


    /**
     * Драйверите в избора на контролер.
     *
     * @return array Име на клас => заглавие
     */
    public static function getRegisteredDrivers()
    {
        static $options;
        if (!isset($options)) {
            $options = array();
            $titles = core_Classes::getOptionsByInterface('sens2_ControllerIntf', 'title');
            foreach (core_Classes::getOptionsByInterface('sens2_ControllerIntf') as $id => $name) {
                $options[$name] = $titles[$id] ?? $name;
            }
        }

        return $options;
    }


    /**
     * Проверява наличието на кода, без да зарежда драйвера и зависимостите му.
     *
     * @param string $name
     * @return string installed, available или missing
     */
    public static function getAvailability($name)
    {
        // Match the loader's filename casing even on case-sensitive filesystems.
        if (!preg_match('/^[a-z0-9]+_[a-z0-9_]+$/iD', $name)
            || !($class = cls::getClassName($name, true)) || !getFullPath(str_replace('_', '/', $class) . '.class.php')) {

            return 'missing';
        }

        return isset(self::getRegisteredDrivers()[$name]) ? 'installed' : 'available';
    }


    /**
     * Статусът отразява текущата регистрация, независимо кога е въведен текстът.
     *
     * @param sens2_DriverDescriptions $mvc
     * @param stdClass $rec
     */
    public static function on_CalcAvailability($mvc, $rec)
    {
        $rec->availability = self::getAvailability($rec->driver ?? '');
    }


    /**
     * Търсене по име на класа, описание и наличност.
     *
     * @param sens2_DriverDescriptions $mvc
     * @param stdClass $data
     */
    protected static function on_AfterPrepareListFilter($mvc, $data)
    {
        $filter = $data->listFilter ?? null;
        $filter->view = 'horizontal';
        $filter->showFields = 'search,availability';
        $filter->setField('availability', 'input,silent,autoFilter');
        $filter->input('availability', 'silent');
        $filter->toolbar->addSbBtn('Филтрирай', 'default', 'ef_icon=img/16/funnel.png');
        $query = $data->query ?? null;
        $query->orderBy('driver');
        $availability = $filter->rec->availability ?? null;
        if ($availability && $availability !== 'all') {
            self::filterByAvailability($query, $availability);
        }
    }


    /**
     * Филтрира преди страницирането по изчислим статус, който не се пази в базата.
     *
     * @param core_Query $query
     * @param string $availability
     */
    public static function filterByAvailability($query, $availability)
    {
        $drivers = self::getQuery();
        $drivers->show('driver');
        $ids = array();
        while ($rec = $drivers->fetch()) {
            if (self::getAvailability($rec->driver ?? '') === $availability) {
                $ids[] = (int) ($rec->id ?? 0);
            }
        }

        if ($ids) {
            $query->in('id', $ids);
        } else {
            $query->where('1=0');
        }
    }


    /**
     * Всеки CSV допълва само липсващите описания, дори при променен файл.
     * Частните хранилища използват DriverDescriptions-{пакет}.csv и са с предимство.
     *
     * @return string Резултат от зареждането
     */
    public function loadSetupData()
    {
        $query = self::getQuery();
        $query->show('driver');
        $existing = array();
        while ($rec = $query->fetch()) {
            $existing[strtolower($rec->driver ?? '')] = true;
        }

        $created = 0;
        foreach (array_keys(core_App::getRepos()) as $repo) {
            foreach (glob($repo . '/sens2/data/DriverDescriptions*.csv') ?: array() as $path) {
                if (!is_readable($path)) continue;
                foreach (csv_Lib::getCsvRows(file_get_contents($path), ',', '"') as $row) {
                    $driver = trim($row[1] ?? '');
                    $key = strtolower($driver);
                    if (isset($existing[$key]) || empty($row[2]) || self::getAvailability($driver) === 'missing') continue;

                    $rec = (object) array('driver' => $driver, 'description' => $row[2], 'notes' => $row[3] ?? '');
                    if (self::save($rec, null, 'IGNORE')) {
                        $existing[$key] = true;
                        $created++;
                    }
                }
            }
        }

        return csv_Lib::cntToVerbal((object) array('created' => $created, 'updated' => 0, 'skipped' => 0), $this->className);
    }


    /**
     * Общото описание до избрания драйвер във формата и в единичния изглед.
     *
     * @param int $driver Идентификатор от core_Classes
     * @return string
     */
    public static function getInfo($driver)
    {
        $name = $driver ? core_Classes::getName($driver) : null;
        if (!$name) return '';
        $rec = self::fetch(array("#driver = '[#1#]'", $name));
        if (!$rec) return '';

        $parts = array();
        foreach (array('description', 'notes') as $field) {
            if (strlen($rec->{$field} ?? '')) {
                $parts[] = self::getVerbal($rec, $field);
            }
        }

        return implode('<br>', $parts);
    }
}
