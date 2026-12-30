<?php


/**
 * Редове на работен график, описан по дни от седмицата
 *
 * Редовете се прилагат отгоре надолу - долният е с предимство. "Работа" задава наново часовете за деня,
 * "Почивка" вади своите часове. Денят е този, в който смяната започва.
 *
 * @category  bgerp
 * @package   hr
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class hr_ScheduleRules extends core_Detail
{
    /**
     * Заглавие
     */
    public $title = 'Работно време по дни';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Работно време';


    /**
     * Страница от менюто
     */
    public $pageMenu = 'Персонал';


    /**
     * Поле, връзка към мастъра
     */
    public $masterKey = 'scheduleId';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_RowTools2, plg_SaveAndNew, plg_Rejected, plg_Modified, plg_StructureAndOrder, hr_Wrapper';


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'dates=Дати,days=Дни,hours=Часове,type=Състояние';


    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'ceo, hrMaster, hrSchedules';


    /**
     * Кой има право да променя?
     */
    public $canEdit = 'ceo, hrMaster, hrSchedules';


    /**
     * Кой може да го изтрие? Редовете се оттеглят
     */
    public $canDelete = 'no_one';


    /**
     * Кой може да оттегля?
     */
    public $canReject = 'ceo, hrMaster, hrSchedules';


    /**
     * Кой може да възстановява?
     */
    public $canRestore = 'ceo, hrMaster, hrSchedules';


    /**
     * Редовете нямат поднива
     */
    public $canHaveSubLevel = false;


    /**
     * Дните от седмицата, както ги връща date('N')
     */
    private static $weekDays = array(1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat', 7 => 'sun');


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('scheduleId', 'key(mvc=hr_Schedules,select=name)', 'column=none,input=hidden,silent,mandatory');
        $this->FLD('type', 'enum(working=Работа,non-working=Почивка)', 'caption=Състояние,mandatory,maxRadio=2,columns=2,notNull,value=working');
        $this->FLD('days', 'set(mon=Пн,tue=Вт,wed=Ср,thu=Чт,fri=Пт,sat=Сб,sun=Нд,holiday=Празник,non-working=Неработен,workday=Отработван)', 'caption=Дни,hint=Без избор важи за всички дни. Празник / Неработен / Отработван са според календара');
        $this->FLD('hourFrom', 'hour', 'caption=Часове->От,hint=Без часове важи за целия ден');
        $this->FLD('hourTo', 'hour', 'caption=Часове->До,hint=Час преди началото е за следващия ден');
        $this->FLD('fromDate', 'date', 'caption=Дати->От,hint=Без дата няма ограничение');
        $this->FLD('toDate', 'date', 'caption=Дати->До,hint=За еднократен ред въведете една и съща дата');
    }


    /**
     * Записите, сред които се подрежда редът
     */
    public static function getSaoItems($rec)
    {
        $scheduleId = $rec->scheduleId ?? self::fetchField($rec->id, 'scheduleId');

        return self::getRules($scheduleId);
    }


    /**
     * Неоттеглените редове на графика по реда на прилагане
     *
     * @param int $scheduleId
     *
     * @return array
     */
    public static function getRules($scheduleId)
    {
        $query = self::getQuery();
        $query->where(array("#scheduleId = '[#1#]' AND #state != 'rejected'", $scheduleId));

        return $query->fetchAll();
    }


    /**
     * Равните по подредба са по реда на въвеждане
     */
    protected static function on_AfterGetQuery($mvc, $query)
    {
        // След подредбата от plg_StructureAndOrder, която е с приоритет -100
        $query->orderBy('#id', 'ASC', -200);
    }


    /**
     * Новият ред е последен, а мястото се сменя с "Нагоре" и "Надолу"
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $data->form->setField('saoPosition', 'input=none');
        $data->form->setField('saoRelative', 'input=none');
    }


    /**
     * Новият ред е последен и така е с предимство пред останалите
     */
    protected static function on_BeforeSave($mvc, &$id, $rec, $fields = null, $mode = null)
    {
        if (empty($rec->id) && !isset($rec->saoOrder)) {
            $rec->saoOrder = 1;
            foreach (self::getRules($rec->scheduleId) as $rule) {
                $rec->saoOrder = max($rec->saoOrder, ($rule->saoOrder ?? 0) + 1);
            }
        }
    }


    /**
     * Проверка на въведеното
     */
    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) {

            return;
        }

        $rec = $form->rec;
        if (!empty($rec->id)) {
            // Без избрано място plg_StructureAndOrder мести реда последен
            $rec->saoOrder = $mvc->fetchField($rec->id, 'saoOrder', false);
        }

        $from = $rec->hourFrom ?? '';
        $to = $rec->hourTo ?? '';
        if (($from === '') != ($to === '')) {
            $form->setError($from === '' ? 'hourFrom' : 'hourTo', 'Попълнете и двата часа или оставете и двата празни');
        } elseif ($from !== '' && $from == $to) {
            $form->setError('hourTo', 'Началото и краят съвпадат. За цял ден оставете часовете празни');
        }

        if (!empty($rec->fromDate) && !empty($rec->toDate) && $rec->fromDate > $rec->toDate) {
            $form->setError('toDate', 'Крайната дата е преди началната');
        }
    }


    /**
     * Редовете се добавят само към график, описан по дни от седмицата
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'add' && !empty($rec->scheduleId) && !hr_Schedules::isByDays($rec->scheduleId)) {
            $requiredRoles = 'no_one';
        }

        if ($action == 'edit' && ($rec->state ?? null) == 'rejected') {
            $requiredRoles = 'no_one';
        }
    }


    /**
     * Показва се само при график, описан по дни от седмицата
     */
    public function prepareDetail_($data)
    {
        if (!hr_Schedules::isByDays($data->masterId)) {
            $data->Order = -1;

            return $data;
        }

        return parent::prepareDetail_($data);
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        $from = !empty($rec->fromDate) ? $mvc->getVerbal($rec, 'fromDate') : '';
        $to = !empty($rec->toDate) ? $mvc->getVerbal($rec, 'toDate') : '';
        if ($from !== '' && $to !== '') {
            $row->dates = $from == $to ? $from : "{$from} – {$to}";
        } elseif ($from !== '') {
            $row->dates = tr('от') . ' ' . $from;
        } elseif ($to !== '') {
            $row->dates = tr('до') . ' ' . $to;
        }

        $row->days = !empty($rec->days) ? self::getDaysVerbal($rec->days, $mvc->getFieldType('days')) : tr('Всички');
        $row->hours = !empty($rec->hourFrom) ? "{$rec->hourFrom} – {$rec->hourTo}" : tr('Цял ден');
    }


    /**
     * Дните с обединени поредни: Пн – Пт, Празник
     *
     * @param string   $days
     * @param type_Set $Type
     *
     * @return string
     */
    private static function getDaysVerbal($days, $Type)
    {
        $days = type_Set::toArray($days);
        $res = $run = array();
        foreach (array_merge(self::$weekDays, array('')) as $day) {
            if (isset($days[$day])) {
                $run[] = $Type->toVerbal($day);
                unset($days[$day]);
                continue;
            }
            $res = array_merge($res, countR($run) > 2 ? array(reset($run) . ' – ' . end($run)) : $run);
            $run = array();
        }
        foreach ($days as $day) {
            $res[] = $Type->toVerbal($day);
        }

        return implode(', ', $res);
    }


    /**
     * Работното време за всеки ден. Интервалът е към деня, в който започва, дори да свършва на следващия
     *
     * @param int    $scheduleId
     * @param string $from         - първи ден (гггг-мм-дд)
     * @param string $to           - последен ден
     * @param array  $base         - работното време от наследения график в същия вид
     * @param bool   $forStatistic - без почивките само за празничните и неработните дни
     *
     * @return array - [ден => [[начало, край], ...]] като timestamps
     */
    public static function getIntervalsByDay($scheduleId, $from, $to, $base = array(), $forStatistic = false)
    {
        $rules = self::getRules($scheduleId);

        $needCalendar = false;
        foreach ($rules as $rule) {
            $needCalendar = $needCalendar || array_diff(type_Set::toArray($rule->days ?? null), self::$weekDays);
        }

        $res = array();
        for ($day = $from; $day <= $to; $day = dt::addDays(1, $day, false)) {
            $types = array(self::$weekDays[date('N', strtotime($day))]);
            if ($needCalendar) {
                $types[] = cal_Calendar::getDayStatus($day)->specialDay ?? '';
            }
            $res[$day] = self::applyRules($rules, $day, $types, $base[$day] ?? array(), $forStatistic);
        }

        return $res;
    }


    /**
     * Прилага редовете върху работното време на един ден
     *
     * @param array  $rules        - подредените редове
     * @param string $day          - гггг-мм-дд
     * @param array  $types        - денят от седмицата и видът му в календара
     * @param array  $ints         - наследеното работно време
     * @param bool   $forStatistic
     *
     * @return array - [[начало, край], ...]
     */
    public static function applyRules($rules, $day, $types, $ints = array(), $forStatistic = false)
    {
        $next = date('Y-m-d', strtotime("{$day} 12:00:00 +1 day"));
        $afterNext = date('Y-m-d', strtotime("{$day} 12:00:00 +2 day"));

        foreach ($rules as $rule) {
            if ((!empty($rule->fromDate) && $day < $rule->fromDate) || (!empty($rule->toDate) && $day > $rule->toDate)) {
                continue;
            }

            $days = type_Set::toArray($rule->days ?? null);
            if ($days) {
                if ($forStatistic) {
                    // Нормата включва и часовете, които се падат в празници
                    unset($days['holiday'], $days['non-working']);
                }
                if (!array_intersect($days, $types)) {
                    continue;
                }
            }

            $isWorking = ($rule->type ?? null) != 'non-working';
            $hourFrom = $rule->hourFrom ?? '';
            $hourTo = $rule->hourTo ?? '';
            if ($hourFrom === '' || $hourTo === '') {
                // Краят е секунда преди полунощ, за да не започва и следващият ден като работен
                $ints = $isWorking ? array(array(strtotime($day), strtotime($next) - 1)) : array();
                continue;
            }

            $isOvernight = $hourTo <= $hourFrom;
            $begin = strtotime("{$day} {$hourFrom}");
            $end = strtotime(($isOvernight ? $next : $day) . " {$hourTo}");
            if ($isWorking) {
                $ints = array(array($begin, $hourTo == '00:00' ? $end - 1 : $end));
                continue;
            }

            // При нощна смяна почивката може да е след полунощ
            $ints = self::cut($ints, $begin, $end);
            $ints = self::cut($ints, strtotime("{$next} {$hourFrom}"), strtotime(($isOvernight ? $afterNext : $next) . " {$hourTo}"));
        }

        return $ints;
    }


    /**
     * Вади почивка от работното време
     */
    private static function cut($ints, $begin, $end)
    {
        $res = array();
        foreach ($ints as $int) {
            if ($begin >= $int[1] || $end <= $int[0]) {
                $res[] = $int;
                continue;
            }
            if ($begin > $int[0]) {
                $res[] = array($int[0], $begin);
            }
            // Краят на деня е 23:59:59 - почивка до полунощ не оставя секунда работа
            if ($end < $int[1]) {
                $res[] = array($end, $int[1]);
            }
        }

        return $res;
    }


    /**
     * Разпределя интервали по дните, в които започват. По-дългите от денонощие се делят в полунощ
     *
     * @param array $ints - [[начало, край], ...]
     *
     * @return array - [ден => [[начало, край], ...]]
     */
    public static function splitByDay($ints)
    {
        $res = array();
        foreach ($ints as $int) {
            list($begin, $end) = $int;
            $isLong = $end - $begin > 24 * 60 * 60;
            while ($isLong && $begin < $end) {
                $day = date('Y-m-d', $begin);
                $midnight = strtotime(date('Y-m-d', strtotime("{$day} 12:00:00 +1 day")));
                $res[$day][] = array($begin, min($end, $midnight - 1));
                $begin = $midnight;
            }
            if (!$isLong) {
                $res[date('Y-m-d', $begin)][] = array($begin, $end);
            }
        }

        return $res;
    }
}
