<?php


/**
 * Клас 'cond_Ranges' - Модел за диапазони на номерата на документите
 *
 *
 * @category  bgerp
 * @package   cond
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.11
 */
class cond_Ranges extends core_Manager
{
    
    
    /**
     * За конвертиране на съществуващи MySQL таблици от предишни версии
     */
    public $oldClassName = 'doc_Ranges';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created,cond_Wrapper,plg_RowTools2,plg_State2';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ceo, admin';
    
    
    /**
     * Кой може да го редактира?
     */
    public $canWrite = 'ceo, admin';
    
    
    /**
     * Кой може да променя състоянието?
     */
    public $canChangestate = 'ceo, admin';
    
    
    /**
     * Кой има право да променя системните данни?
     */
    public $canEditsysdata = 'ceo, admin';
    
    
    /**
     * Заглавие
     */
    public $title = 'Диапазони на документите';
    
    
    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Диапазон на документите';
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'id,class,min,max,current,lastUsedOn,isDefault,users,roles,state,createdOn,createdBy';
    
    
    /**
     * Описание на модела на нишките от контейнери за документи
     */
    public function description()
    {
        // Информация за нишката
        $this->FLD('class', 'class(interface=doc_DocumentIntf,select=title)', 'mandatory,caption=Документ');
        $this->FLD('min', 'bigint(min=0)', 'mandatory,caption=От №, unit= включително (долна граница), class=w25');
        $this->FLD('max', 'bigint(Min=0)', 'mandatory,caption=До №, unit= включително (горна граница), class=w25');
        $this->FLD('isDefault', 'enum(no=Не,yes=Да)', 'maxRadio=1,caption=По подразбиране,notNull,value=no');
        $this->FLD('roles', 'keylist(mvc=core_Roles,select=role,groupBy=type,orderBy=orderByRole)', 'caption=Достъп->Роли,autohide');
        $this->FLD('users', 'userList', 'caption=Достъп->Потребители,autohide');
        
        $this->FLD('current', 'bigint', 'input=none,caption=Текущ,tdClass=italicText green');
        $this->FLD('lastUsedOn', 'datetime(format=smartTime)', 'input=none,caption=Последно');
        $this->FLD('systemId', 'varchar', 'input=none,caption=Системно ид');
        
        $this->setDbIndex('class');
        $this->setDbUnique('class,min,max');
        $this->setDbUnique('systemId');
    }


    /**
     * Добавя нов диапазон за документа
     *
     * @param mixed $class - клас
     * @param int $min   - минимален номер
     * @param int $max   - максимален номер
     * @param mixed $users - потребители
     * @param mixed $roles - роли
     * @param int|null $systemId - систем ид
     * @param boolean $updateExisting - да се обновява ли съществуващия
     * @return int
     * @throws core_exception_Expect
     */
    public static function add($class, $min, $max, $users = null, $roles = null, $systemId = null, $updateExisting = true)
    {
        $mvc = cls::get($class);
        
        expect($max > $min && (empty($min) || ($min && type_Int::isInt($min))) && type_Int::isInt($max));
        expect($users || $roles);
        $usersKeylist = isset($users) ? keylist::fromArray(arr::make($users, true)) : null;
        $rolesKeylist = isset($roles) ? core_Roles::getRolesAsKeylist($roles) : null;
        expect(!empty($usersKeylist) || !empty($rolesKeylist));
        
        $rec = (object)array('class' => $mvc->getClassId(), 'min' => $min, 'max' => $max, 'users' => $usersKeylist, 'roles' => $rolesKeylist);
        if(isset($systemId)){
            $rec->systemId = $systemId;
        }
        
        $exRec = $fields = null;
        if (!cls::get(get_called_class())->isUnique($rec, $fields, $exRec)) {
            $rec->id = $exRec->id;
            if($updateExisting !== true){
                $rec->min = $exRec->min;
                $rec->max = $exRec->max;
                $rec->users = $exRec->users;
                $rec->roles = $exRec->roles;
            }
        } else {
            $rec->state = 'active';
            
            if(!self::count("#class = {$mvc->getClassId()}")){
                $rec->isDefault = 'yes';
            }
        }
       
        return self::save($rec);
    }
    
    
    /**
     * Кои диапазони на класа може да избира потребителя
     * 
     * @param mixed $class - клас
     * @param int|null $cu - текущ потребител
     * 
     * @return array $res  - достъпните диапазони
     */
    public static function getAvailableRanges($class, $cu = null)
    {
        $cu = isset($cu) ? $cu : core_Users::getCurrent();
        
        $res = array();
        $mvc = cls::get($class);
        
        $query = self::getQuery();
        $query->where("#class = {$mvc->getClassId()} AND #state = 'active'");
        $query->where("#current IS NULL OR (#current IS NOT NULL AND #current < #max)");
        $query->orderBy('id', 'ASC');
        while($rec = $query->fetch()){
            
            // Диапазона е достъпен ако потребителя е ceo или е изрично посочен или има някоя от посочените роли или диапазона е без ограничение
            if(haveRole('ceo', $cu) || (keylist::isIn($cu, $rec->users) || haveRole($rec->roles, $cu) || (empty($rec->users) && empty($rec->roles)))){
                $res[$rec->id] = self::displayRange($rec);
            }
        }
        
        return $res;
    }
    
    
    /**
     * Кой е дефолтния диапазон, който може да избере потребителя
     * 
     * 1. Ако има достъп до само един диапазон - той
     * 2. Ако има достъп до няколко, като дефолтния е сред тях - той
     * 3. Ако има достъп до няколко, но без дефолтния - този с най-малко ид
     * 4. Ако няма достъп до дефолтния и няма достъп до никакви диапазони - първия свободен без ограничение по роли
     * 5. Ако няма достъп до дефолтния и няма достъп до никакви диапазони - първия свободен дори да е ограничен
     * 
     * @param mixed $class - клас
     * @param int|null $cu - текущ потребител
     * 
     * @return int         - дефолтния диапазон
     */
    public static function getDefaultRangeId($class, $cu = null)
    {
        $cu = isset($cu) ? $cu : core_Users::getCurrent();
        
        // Ако има достъп до само един диапазон, той е дефолтния
        $mvc = cls::get($class);
        $ranges = self::getAvailableRanges($class, $cu);
        if(countR($ranges) == 1){
            
            return key($ranges);
        }
        
        // Ако глобалния дефолтен за класа е достъпен за потребителя е той
        $globalDefaultRangeId = self::fetchField("#class={$mvc->getClassId()} AND #state = 'active' AND #isDefault = 'yes'", 'id');
        if(isset($globalDefaultRangeId) && array_key_exists($globalDefaultRangeId, $ranges)){
           
            return $globalDefaultRangeId;
        }
        
        // Ако има повече от 1 диапазон и нито един не е дефолтен, то дефолтен ще е този с по малко ид
        if(countR($ranges) > 1){
            
            return key($ranges);
        }
        
        // Ако няма глобален дефолт и няма налични тогава дефолтен е първия свободен въобще
        if(!isset($globalDefaultRangeId)){
            $query = self::getQuery();
            $query->where("#class={$mvc->getClassId()} AND #state = 'active'");
            $query->orderBy('id', 'ASC');
            $query->limit(1);
            
            $query2 = clone $query;
            
            // С приоритет е първия свободен без ограничение по роли/потребители
            $query->where("#users IS NULL AND #roles IS NULL");
            if($foundRec = $query->fetch()){
                
                return $foundRec->id;
            }
            
            // Ако няма такъв, първия свободен дори да е ограничен
            if($foundRec = $query2->fetch()){
                
                return $foundRec->id;
            }
        }
        
        // В краен вариант връщаме глобалния дефолт
        return $globalDefaultRangeId;
    }


    /**
     * Връща следващия номер на документа в зададения диапазон.
     *
     * За да се избегне race condition при едновременно контиране на документи,
     * логиката използва атомарен UPDATE вместо SELECT + UPDATE:
     *
     * - SELECT MAX подход (стар): чете максималния номер от таблицата с документи,
     *   изчислява следващия и го записва. При едновременни заявки двама потребители
     *   могат да прочетат един и същ MAX и да получат дублиран номер.
     *
     * - Атомарен UPDATE (нов): MySQL сериализира едновременните UPDATE-и върху един
     *   ред, гарантирайки че всеки потребител получава уникална стойност.
     *
     * GREATEST() синхронизира брояча `current` с реалните номера в таблицата
     * с документи, предпазвайки от дублиране при ръчни корекции или десинхронизация.
     *
     * @param int         $id          - ид на диапазона в cond_Ranges
     * @param mixed       $class       - класа на документа (напр. sales_Invoices)
     * @param string|null $numberField - полето с номера, ако е различно от дефолтното
     * @param bool        $increment   - дали да се инкрементира current (default: true)
     *                                   false = само преглед на следващия номер без запис
     *
     * @throws core_exception_Expect   - ако диапазонът е запълнен или затворен
     * @return int $next               - следващия номер за документа
     */
    public static function getNextNumber($id, $class, $numberField = null, $increment = true)
    {
        $mvc = cls::get($class);
        expect($rec = self::fetchRec($id));
        setIfNot($numberField, $mvc->numberFld);

        // Ако диапазонът е затворен, няма смисъл да продължаваме
        if ($rec->state == 'closed') {
            throw new core_exception_Expect('Избраният диапазон е запълнен. Моля изберете друг|*!', 'Несъответствие');
        }

        // Взима се реалния максимален номер от таблицата с документи в рамките на диапазона.
        // Използва се в GREATEST() за да се синхронизира брояча current с реалното
        // състояние на документите - предпазва от дублиране при десинхронизация на current
        $query = $mvc->getQuery();
        $query->between($numberField, $rec->min, $rec->max);
        $query->orderBy($numberField, 'DESC');
        $query->limit(1);
        $query->show($numberField);
        $realMax = $query->fetch()->{$numberField} ?? ($rec->min - 1);

        // Изчисляване на следващия номер
        $next = max(($rec->current ?? ($rec->min - 1)), $realMax) + 1;

        if ($next > $rec->max) {
            throw new core_exception_Expect('Избраният диапазон е запълнен. Моля изберете друг|*!', 'Несъответствие');
        }

        // Ако increment е false, само връщаме следващия номер без да пишем в базата
        // Използва се за валидации и проверки без страничен ефект върху брояча
        if ($increment === false) {
            return $next;
        }

        $now = dt::verbal2mysql(dt::now());
        $me = cls::get(get_called_class());

        $currentColName = str::phpToMysqlName('current');
        $minColName     = str::phpToMysqlName('min');
        $maxColName     = str::phpToMysqlName('max');
        $idColName      = str::phpToMysqlName('id');
        $stateColName   = str::phpToMysqlName('state');
        $lastUsedOnName = str::phpToMysqlName('lastUsedOn');

        // Атомарен UPDATE който едновременно:
        // 1. Взима по-голямото от current и реалния MAX от документите (GREATEST)
        // 2. Инкрементира с 1 за да получи следващия свободен номер
        // 3. Записва lastUsedOn за одитна следа
        //
        // WHERE условието гарантира че:
        // - Диапазонът е активен
        // - Следващия номер не надвишава горната граница
        //
        // Ако два потребителя извикат функцията едновременно, MySQL нарежда
        // UPDATE-ите последователно - всеки получава различна стойност на current
        $dbQuery = "UPDATE {$me->dbTableName} 
         SET {$currentColName} = LAST_INSERT_ID(GREATEST(COALESCE({$currentColName}, {$minColName} - 1), {$realMax}) + 1),
             {$lastUsedOnName} = '{$now}'
         WHERE {$idColName} = {$id}
           AND {$stateColName} = 'active'
           AND GREATEST(COALESCE({$currentColName}, {$minColName} - 1), {$realMax}) + 1 <= {$maxColName}";

        $me->db->query($dbQuery);

        // Ако UPDATE-а не е засегнал нито един ред, диапазонът е запълнен
        // (current + 1 > max) или е затворен между проверката по-горе и UPDATE-а
        if ($me->db->affectedRows() < 1) {
            throw new core_exception_Expect('Избраният диапазон е запълнен. Моля изберете друг|*!', 'Несъответствие');
        }

        // Номерът се чете от същата връзка чрез LAST_INSERT_ID, а не с повторно четене на реда,
        // което при паралелно активиране може да върне номера на другия процес
        return (int) $me->db->insertId();
    }


    /**
     * Обновява брояча на диапазона
     * 
     * @param int $id
     * 
     * @return void
     */
    public static function updateRange($id)
    {
        // Без кеш - броячът току-що е променен от getNextNumber()
        expect($rec = self::fetch($id, '*', false));
        if($rec->current >= $rec->max){
            $rec->state = 'closed';
        }
        
        self::save($rec, 'isDefault,state');
    }
    
    
    /**
     * Активира следващия дефолтен диапазон за документа
     * с приоритет са диапазоните без ограничение по роли
     * 
     * @param mixed $class
     * @param int $exceptId
     * 
     * @return void
     */
    private static function setNextDefault($class, $exceptId)
    {
        $class = cls::get($class);
        
        // Имали активен период без ограничение
        $query = self::getQuery();
        $query->where("#id != '{$exceptId}' AND #class = {$class->getClassId()} AND #state = 'active'");
        $query->orderBy('id', 'ASC');
        $query->limit(1);
        $query2 = clone $query;
        
        $query->where("#users IS NULL AND #roles IS NULL");
        $nextRec = $query->fetch();
        
        // Ако няма без ограничения, диапазон търсим първия свободен въобще
        if(empty($nextRec)){
            $nextRec = $query2->fetch();
        }
        
        // Задаване на периода като дефолтен
        if(is_object($nextRec)){
            $nextRec->isDefault = 'yes';
            self::save($nextRec, 'isDefault');
        }
    }
    
    
    /**
     * Извиква се преди запис в модела
     */
    protected static function on_AfterSave(core_Mvc $mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        // Ако се затваря дефолтен период, да се активира следващия
        if(($rec->state ?? null) == 'closed' && ($rec->isDefault ?? null) == 'yes'){
            $rec->isDefault = 'no';
            $mvc->save_($rec, 'isDefault');
            self::setNextDefault($rec->class, $rec->id);
        }
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие.
     *
     * @param core_Mvc $mvc
     * @param string   $requiredRoles
     * @param string   $action
     * @param stdClass $rec
     * @param int      $userId
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if($action == 'delete' && isset($rec)) {
            if(!empty($rec->lastUsedOn) || !empty($rec->current)){
                $requiredRoles = 'no_one';
            }
        }
        
        if($action == 'edit' && isset($rec)) {
            if($rec->state == 'closed'){
                $requiredRoles = 'no_one';
            }
        }
        
        if($action == 'changestate' && isset($rec)){
            if(!empty($rec->systemId)){
                $requiredRoles = 'no_one';
            }
            
            if($rec->state == 'closed' && $rec->current >= $rec->max){
                $requiredRoles = 'no_one';
            }
        }
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна.
     *
     * @param core_Manager $mvc
     * @param stdClass     $data
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;
        
        // Да се показват само документе със закачения плъгин
        $documentOptions = core_Classes::getOptionsByInterface('doc_DocumentIntf', 'title');
        $documentIds = array_keys($documentOptions);
        foreach ($documentIds as $docClassId) {
            if(!cls::get($docClassId)->hasPlugin('doc_plg_Sequencer2')){
                unset($documentOptions[$docClassId]);
            }
        }
        
        $form->setOptions('class', $documentOptions);
    }
    
    
    /**
     * Извиква се след въвеждането на данните от Request във формата ($form->rec)
     *
     * @param core_Mvc  $mvc
     * @param core_Form $form
     */
    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if($form->isSubmitted()){
            $rec = $form->rec;
            
            if($rec->min >= $rec->max){
                $form->setError('min,max', "Горната граница трябва да е по-голяма от горната");
            }
            
            $query = self::getQuery();
            $query->where("#class = {$rec->class} AND #id != '{$rec->id}'");
            $query->show("min,max");
            $ranges = $query->fetchAll();
            
            foreach ($ranges as $exRange){
                if(!($exRange->max <= $rec->min || $exRange->min >= $rec->max)){
                    $form->setError('min,max', "Има припокриване с|* <b>{$exRange->min} - {$exRange->max}</b>");
                } elseif($rec->max == $exRange->min){
                    $form->setError('max', "Горната граница се припокрива с долната на друг диапазон|* <b>{$exRange->min} - {$exRange->max}</b>");
                } elseif($rec->min == $exRange->max){
                    $form->setError('min', "Долната граница се припокрива с горната на друг диапазон|* <b>{$exRange->min} - {$exRange->max}</b>");
                }
            }
            
            if(isset($rec->current)){
                if($rec->max < $rec->current){
                    $form->setError('max', "Горната граница не може да е по-малка от текущия номер|*: <b>{$rec->current}</b>");
                } elseif($rec->min > $rec->current){
                    $form->setError('min', "Долната граница не може да е по-голяма от текущия номер|*: <b>{$rec->current}</b>");
                }
            }

            if($rec->class == sales_Invoices::getClassId()){
                if($rec->max > 9999999999){
                    $form->setError('max', "За изходящи фактури, максималния номер трябва да е десетразряден");
                }
            }

            // Ако диапазона ще е дефолтен, всички останали няма да са дефолтни
            if($rec->isDefault == 'yes'){
                $id = $rec->id;
                array_walk($ranges, function($a) use ($id){
                    if($id != $a->id) {
                        $a->isDefault = 'no';
                    }
                });
                
                if(countR($ranges)){
                    $mvc->saveArray($ranges, 'id,isDefault');
                }
            }
        }
    }
    
    
    /**
     * Показване на диапазона
     * 
     * @param int $id
     * @return string $res
     */
    public static function displayRange($id)
    {
        $res = null;
        if($rec = self::fetchRec($id)){
            $Class = cls::get($rec->class);
            if($Class instanceof deals_InvoiceMaster){
                $rec->min = str_pad($rec->min, 10, '0', STR_PAD_LEFT);
                $rec->max = str_pad($rec->max, 10, '0', STR_PAD_LEFT);
            }
            $res = "{$rec->min} - {$rec->max}";
        }

        return $res;
    }
}
