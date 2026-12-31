<?php


/**
 * Клас 'plg_TreeObject' - плъгин за обекти със дървовидна структура
 *
 * Полето, с което друг модел избира от дървото, е keylist(mvc=...,select=name,parentId=parentId)
 * и се показва като сгъваемо дърво. Пътят до обекта е getVerbal($id, 'name').
 *
 * Свойства на модела:
 * о parentFieldName - полето с бащата, по подразбиране parentId
 * о nameField - полето с името, по подразбиране name
 * о descendantsAsFeatures - false, когато обектите не са счетоводни признаци
 *
 * @category  bgerp
 * @package   plg
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class plg_TreeObject extends core_Plugin
{
    /**
     * След дефиниране на полетата на модела
     *
     * @param core_Mvc $mvc
     */
    public static function on_AfterDescription(core_Mvc $mvc)
    {
        setPartIfNot($mvc, 'parentFieldName', 'parentId');
        setPartIfNot($mvc, 'nameField', 'name');
        setPartIfNot($mvc, 'descendantsAsFeatures', true);
        
        // Създаваме поле за име, ако няма такова
        if (!$mvc->getField($mvc->nameField, false)) {
            $mvc->FLD($mvc->nameField, 'varchar(64)', 'caption=Наименование, mandatory');
        }
        
        // Поставяме поле за избор на баща, ако вече не съществува такова
        if (!$mvc->getField($mvc->parentFieldName, false)) {
            $mvc->FLD($mvc->parentFieldName, "key(mvc={$mvc->className},allowEmpty,select={$mvc->nameField})", 'caption=В състава на');
        }
        $mvc->setField($mvc->parentFieldName, 'silent');
        
        // Дали наследниците на обекта да са счетоводни пера
        if ($mvc->descendantsAsFeatures && !$mvc->getField('makeDescendantsFeatures', false)) {
            $mvc->FLD('makeDescendantsFeatures', 'enum(yes=Да,no=Не)', 'caption=Наследниците да бъдат ли счетоводни признаци?->Избор,notNull,value=yes');
        }
        
        $mvc->setField($mvc->nameField, 'tdClass=leafName');
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна
     */
    public static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $options = $mvc->prepareParentOptions($data->form->rec);
        if (countR($options)) {
            $data->form->setOptions($mvc->parentFieldName, $options);
        } else {
            $data->form->setReadOnly($mvc->parentFieldName);
        }
        
        if ($mvc->descendantsAsFeatures) {
            $data->form->setDefault('makeDescendantsFeatures', 'yes');
        }
    }
    
    
    /**
     * Връща възможните опции за избор на бащи на обекта
     */
    public static function on_AfterPrepareParentOptions($mvc, &$res, $rec)
    {
        if (!$res) {
            $where = '';
            if (!empty($rec->id)) {
                $where = "#id != {$rec->id}";
            }
            
            if ($mvc->getField('state', false)) {
                $where .= (($where != '') ? ' AND ' : '') . " #state != 'rejected'";
            }
            
            // При редакция оставяме само тези опции, в чиите бащи не участва текущия обект
            $options = $mvc->makeArray4Select($mvc->nameField, $where);
            if (countR($options) && isset($rec->id)) {
                foreach ($options as $id => $title) {
                    self::traverseTree($mvc, $id, $rec->id, $notAllowed);
                    if (countR($notAllowed) && in_array($id, $notAllowed)) {
                        unset($options[$id]);
                    }
                }
            }
            
            $res = $options;
        }
    }
    
    
    /**
     * Търси в дърво, дали даден обект не е баща на някой от бащите на друг обект
     *
     * @param int   $objectId   - ид на текущия обект
     * @param int   $needle     - ид на обекта който търсим
     * @param array $notAllowed - списък със забранените обекти
     * @param array $path
     *
     * @return void
     */
    private static function traverseTree($mvc, $objectId, $needle, &$notAllowed, $path = array())
    {
        // Добавяме текущия продукт
        $path[$objectId] = $objectId;
        
        // Ако стигнем до началния, прекратяваме рекурсията
        if ($objectId == $needle) {
            foreach ($path as $p) {
                
                // За всеки продукт в пътя до намерения ние го
                // добавяме в масива notAllowed, ако той, вече не е там
                $notAllowed[$p] = $p;
            }
            
            return;
        }
        
        // Намираме бащата на този обект и за него продължаваме рекурсивно
        if ($parentId = $mvc->fetchField($objectId, $mvc->parentFieldName)) {
            self::traverseTree($mvc, $parentId, $needle, $notAllowed, $path);
        }
    }
    
    
    /**
     * Подготвя вербалното име на опциите по нов по азбучен ред и с подробното им име
     *
     * @param core_Mvc $mvc
     *
     * @return void
     */
    private static function modifySelectOptions($mvc, &$options)
    {
        if (countR($options)) {
            foreach ($options as $id => &$title) {
                $title = $mvc->getVerbal($id, $mvc->nameField);
                $title = str_replace(array('&lt;', '&amp;'), array('<', '&'), $title);
            }
            
            // Сортираме опциите
            uasort($options, function ($a, $b) {
                if ($a == $b) {
                    
                    return 0;
                }
                
                return (strnatcasecmp($a, $b) < 0) ? -1 : 1;
            });
        }
    }
    
    
    /**
     * След подготовка на предложенията за избор в type_Keylist
     */
    public static function on_AfterPrepareSuggestions($mvc, &$res, $keylist)
    {
        // Подменяме предложенията с подробните
        self::modifySelectOptions($mvc, $res);
    }
    
    
    /**
     * Премахва от резултатите скритите от менютата за избор
     */
    public static function on_AfterMakeArray4Select($mvc, &$res, $fields = null, &$where = '', $index = 'id')
    {
        // Подменяме предложенията с подробните
        self::modifySelectOptions($mvc, $res);
    }
    
    
    /**
     * Премахва от резултатите скритите от менютата за избор
     */
    public static function on_AfterGetSelectArr($mvc, &$res, $fields = null, &$where = '', $index = 'id')
    {
        // Подменяме предложенията с подробните
        self::modifySelectOptions($mvc, $res);
    }
    
    
    /**
     * След извличане на записите от базата данни
     */
    public static function on_AfterPrepareListRecs(core_Mvc $mvc, $data)
    {
        if (!countR($data->recs)) {
            
            return;
        }
        
        // За всички записи
        foreach ($data->recs as &$rec) {
            
            // Взимаме баща им
            $parentId = $rec->{$mvc->parentFieldName};
            
            // Проверяваме дали е сетнат в $data->recs, ако не е го извличаме, продължаваме докато
            // всички бащи присъстват в $data->recs. Правим това за да се подсигурим, че при
            // вече филтрирани записи по някакъв признак, да не се показват само намерените
            // редове, а и техните бащи
            while ($parentId) {
                if (!isset($data->recs[$parentId]) && ($parentRec = $mvc->fetch($parentId))) {
                    $parentRec->show = true;
                    $rec->show = true;
                    $data->recs[$parentId] = $parentRec;
                    $parentId = $parentRec->{$mvc->parentFieldName};
                } else {
                    $parentId = null;
                }
            }
        }
        
        // Групираме записите по бащи
        $tree = array();
        foreach ($data->recs as $br) {
            $tree[$br->parentId][] = $br;
        }
        
        // Подготвяме дървото започвайки от обектите без бащи (корените)
        $tree = self::createTree($tree, $tree[null]);
        
        // Обръщаме дървото в обикновен масив за показване
        $data->recs = self::flattenTree($tree);
        
        // Клас за таблицата
        $data->listTableClass = 'treeView';
        
        // Имали полета, които искаме да сумираме
        if (isset($mvc->fieldsToSumOnChildren)) {
            $fieldsToSum = arr::make($mvc->fieldsToSumOnChildren);
            
            // Ако има
            if (countR($fieldsToSum)) {
                
                // Обхождаме записите
                foreach ($data->recs as $rec1) {
                    
                    // За всеки намираме му децата
                    $descendants = self::getDescendants($mvc, $rec1->id, $data->recs);
                    
                    // Ако има полета за сумиране
                    foreach ($fieldsToSum as $fld) {
                        $fieldType = $mvc->getFieldType($fld);
                        
                        // И типа им е Double или Int
                        if ($fieldType instanceof type_Int || $fieldType instanceof type_Double) {
                            
                            // Сумираме стойността на полето за всеки наследник
                            if (countR($descendants)) {
                                foreach ($descendants as $dRec) {
                                    if (isset($dRec->{$fld})) {
                                        $rec1->{$fld} += $dRec->{$fld};
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
    
    
    /**
     * Създава дърво от записите
     *
     * @param array $list   - масив
     * @param int   $parent - ид на бащата бащата (NULL ако няма)
     *
     * @return array $tree - записите в дървовидна структура
     */
    private static function createTree(&$list, $parent, $round = -1)
    {
        $round++;
        $tree = array();
        
        if (is_array($parent)) {
            foreach ($parent as $k => $l) {
                if (is_null($l->parentId)) {
                    $round = 0;
                }
                if (isset($list[$l->id])) {
                    $l->children = self::createTree($list, $list[$l->id], $round);
                }
                $l->_level = $round;
                $tree[] = $l;
            }
        }
        
        return $tree;
    }
    
    
    /**
     * Обръщане на дървовидния масив в нормален (децата стават редове след баща им)
     *
     * @param array $array
     *
     * @return array - сортираните записи
     */
    private static function flattenTree($array)
    {
        $return = array();
        
        foreach ($array as $key => $value) {
            $return[$value->id] = $value;
            if (countR($value->children ?? null)) {
                $return = $return + self::flattenTree($value->children);
            }
            $value->_childrenCount = countR($value->children ?? null);
            unset($value->children);
        }
        
        return $return;
    }
    
    
    /**
     * След подготовка на тулбара на единичен изглед
     */
    public static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        // Ако може да се добавя поделемент, показваме бутон за добавяне
        if ($mvc->haveRightFor('add')) {
            $url = array($mvc, 'add', 'parentId' => $data->rec->id);
            // Масив, защото запетаите в името разделят параметрите от низ
            $parentTitle = $data->rec->name ?? '';
            $data->toolbar->addBtn('Подниво||Sublevel', $url, array('ef_icon' => 'img/16/add-sub.png', 'title' => "Добавяне на ново подниво на|* '{$parentTitle}'"));
        }
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид.
     *
     * @param core_Mvc $mvc
     * @param stdClass $row Това ще се покаже
     * @param stdClass $rec Това е записа в машинно представяне
     */
    public static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (isset($fields['-list'])) {
            $row->ROW_ATTR ??= [];
            $row->ROW_ATTR['data-parentid'] = ($row->ROW_ATTR['data-parentid'] ?? '') . $rec->{$mvc->parentFieldName};
            $row->ROW_ATTR['data-id'] = ($row->ROW_ATTR['data-id'] ?? '') . $rec->id;
            $row->ROW_ATTR['data-manager'] = $mvc->className;
            $row->ROW_ATTR['class'] = ($row->ROW_ATTR['class'] ?? '') . ' treeLevel' . $rec->_level;
            
            // Ако може да се добавя поделемент, показваме бутон за добавяне
            if ($mvc->haveRightFor('add', (object) array($mvc->parentFieldName => $rec->id))) {
                $url = array($mvc, 'add', $mvc->parentFieldName => $rec->id);
                $img = ht::createElement('img', array('src' => sbf('img/16/add-sub.png', ''), 'style' => 'width: 13px; padding: 0px 2px;'));
                $parentTitle = $rec->{$mvc->nameField} ?? '';
                
                if (!$mvc->hasPlugin('plg_RowTools2')) {
                    $row->_addBtn = ht::createLink($img, $url, false, array('title' => "Добавяне на ново подниво на|* '{$parentTitle}'"));
                }
                
                core_RowToolbar::createIfNotExists($row->_rowTools);
                $row->_rowTools->addLink('Подниво||Sublevel', $url, array('ef_icon' => 'img/16/add-sub.png', 'title' => "Добавяне на ново подниво на|* '{$parentTitle}'"));
            }
            
            // Ако записа е намерен при търсене добавяме му клас
            if (($rec->show ?? null) === true) {
                $row->ROW_ATTR['class'] = ($row->ROW_ATTR['class'] ?? '') . ' searchResult';
            }
        }

        if (isset($fields['-single'])) {

            $mQuery = $mvc->getQuery();

            if ($mvc->getField('state', false)) {
                $mQuery->where("#state != 'rejected'");
            }

            $dArr = $mQuery->fetchAll();

            $descendants = self::getDescendants($mvc, $rec->id, $dArr);

            unset($descendants[$rec->id]);

            foreach ($descendants as $dId => $dRec) {
                $rec->personsCnt = ($rec->personsCnt ?? 0) + ($dRec->personsCnt ?? 0);
                $rec->companiesCnt = ($rec->companiesCnt ?? 0) + ($dRec->companiesCnt ?? 0);
            }
        }
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид.
     */
    public static function on_AfterPrepareListRows($mvc, &$data)
    {
        if (!countR($data->recs)) {
            
            return;
        }
        
        // За всеки обект
        foreach ($data->rows as $id => &$row) {
            $rec = $data->recs[$id];
            
            // Ако обекта има деца, добавяме бутоните за скриване/показване
            if (($rec->_childrenCount ?? 0) > 0) {
                $plusIcon = sbf('img/16/small-plus.png', '');
                $minusIcon = sbf('img/16/small-minus.png', '');
                $plus = "<img class='toggleBtn plus' src='{$plusIcon}' alt='' width='16' height='16' title='" . tr('Показване на наследниците') . "'/>";
                $minus = "<img class='toggleBtn minus' src='{$minusIcon}' alt='' width='16' height='16' title='" . tr('Скриване на наследниците') . "'/>";
                
                $row->{$mvc->nameField} = " {$plus}{$minus}" . $row->{$mvc->nameField};
            }
        }
    }
    
    
    /**
     * Извиква се след подготовката на колоните ($data->listFields)
     */
    public static function on_AfterPrepareListFields($mvc, $data)
    {
        if (!$mvc->hasPlugin('plg_RowTools2')) {
            arr::placeInAssocArray($data->listFields, array('_addBtn' => ' '), null, $mvc->nameField);
        }
    }
    
    
    /**
     * След рендиране на лист таблицата
     */
    public static function on_AfterRenderListTable($mvc, &$tpl, &$data)
    {
        jquery_Jquery::run($tpl, 'treeViewAction();');
    }
    
    
    /**
     * Връща масив от вида `< име на баща > => < име на наследник >`, ако няма баща е
     * `< име на наследник >` => `< име на наследник >`, ако бащата на обекта
     * има чекнато децата му да са свойства. За да е един обект свойство трябва или да има баща
     * и децата му да са свойства или да няма баща
     *
     * @param string $keylist - кейлист на обекти
     *
     * @return void
     */
    public static function on_AfterGetFeaturesArray($mvc, &$res, $keylist)
    {
        // Ако няма подготвен масив със свойства
        if (!$res) {
            $ids = keylist::toArray($keylist);
            
            $features = array();
            
            if (!countR($ids)) {
                
                return $features;
            }
            
            foreach ($ids as $id) {
                $rec = $mvc->fetch($id, "{$mvc->nameField},{$mvc->parentFieldName}");
                if (empty($rec)) continue;

                // Намираме името на обекта
                $nameVerbal = type_Varchar::escape($rec->{$mvc->nameField});
                $nameVerbal = strip_tags($nameVerbal);
                $keyVerbal = $nameVerbal;
                
                // Ако има баща и е указано децата му да са свойства
                if (!empty($rec->{$mvc->parentFieldName})) {
                    if ($mvc->fetchField($rec->{$mvc->parentFieldName}, 'makeDescendantsFeatures') == 'yes') {
                        $keyVerbal = $mvc->getVerbal($rec->{$mvc->parentFieldName}, $mvc->nameField);
                        $keyVerbal = strip_tags($keyVerbal);
                    } else {
                        
                        // Ако не трябва да са наследници пропускаме
                        continue;
                    }
                }
                
                // задаваме свойството
                $features[$keyVerbal] = $nameVerbal;
                
                // Ако е последното листо, то да си има стойност себе си
                if (!empty($rec->parentId)) {
                    if ($mvc->fetchField("#{$mvc->parentFieldName} = {$rec->parentId}")) {
                        $keyVerbal .= " » {$nameVerbal}";
                        $features[$keyVerbal] = $nameVerbal;
                    }
                }
            }
            
            // Връщаме намерените свойства
            $res = $features;
        }
    }
    
    
    /**
     * След подготовката на навигацията по сраници
     */
    public static function on_AfterPrepareListPager($mvc, &$data)
    {
        // Предефинираме метода, за да не заработи страницирането на данните
        // В $data->recs ни трябват всички записи, за да можем да подготвим дървовидната структура
        unset($data->pager);
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'delete' && isset($rec)) {
            if ($mvc->fetchField("#{$mvc->parentFieldName} = {$rec->id}")) {
                $requiredRoles = 'no_one';
            }
        }
    }
    
    
    /**
     * След като е готово вербалното представяне
     */
    public static function on_AfterGetVerbal($mvc, &$num, $rec, $part)
    {
        if ($part == $mvc->nameField) {
            $id = (is_object($rec)) ? ($rec->id ?? null) : $rec;
            if (!$id) {
                
                return ;
            }
            
            if (isset($mvc->nameFieldEn)) {
                $gRec = $mvc->fetchRec($rec, "{$mvc->nameField},{$mvc->nameFieldEn}");
                $lg = core_Lg::getCurrent();
                if ($lg == 'en' && !empty($gRec->{$mvc->nameFieldEn})) {
                    $num = $mvc->getVerbal($gRec, $mvc->nameFieldEn);
                } else {
                    $num = tr($num);
                }
            }
            
            $parent = $mvc->fetchField($id, $mvc->parentFieldName);
            $title = $num;
            $i = 0;
            
            if(!Mode::is('treeShortName')){
                Mode::push('treeShortName', true);
                while ($parent && ($pRec = $mvc->fetch($parent))) {
//                    $pName = type_Varchar::escape($pRec->{$mvc->nameField});
//                    $pName = type_Varchar::escape($mvc->getVerbal($pRec, $mvc->nameField));
                    $pName = $mvc->getVerbal($pRec, $mvc->nameField);
                    $title = $pName . ' » ' . $title;
                    $parent = $pRec->{$mvc->parentFieldName};
                    $i++;
                    if ($i > 20) {
                        wp($parent, $pRec);
                        break;
                    }
                }
                Mode::pop('treeShortName');
            }
            
            $num = $title;
        }
    }
    
    
    /**
     * Помощна ф-я връщаща масив със всички записи, които са наследници на даден запис
     */
    private static function getDescendants($mvc, $id, $allRecs, &$res = array())
    {
        $descendants = array();
        foreach ($allRecs as $key => $cRec) {
            if ($cRec->{$mvc->parentFieldName} == $id) {
                $descendants[$key] = $cRec;
            }
        }
        
        $res = array_merge($res, $descendants);
        
        if (countR($descendants)) {
            foreach ($descendants as $dRec) {
                self::getDescendants($mvc, $dRec->id, $allRecs, $res);
            }
        }
        
        return $res;
    }
    
    
    /**
     * Помощна ф-я връщаща масив със всички записи, които са наследници на даден запис
     */
    private static function getParents($mvc, $id, $allRecs, &$res = array())
    {
        $descendants = array();
        foreach ($allRecs as $key => $cRec) {
            if ($cRec->{$mvc->parentFieldName} == $id) {
                $descendants[$key] = $cRec;
            }
        }
        
        $res = array_merge($res, $descendants);
        
        if (countR($descendants)) {
            foreach ($descendants as $dRec) {
                self::getDescendants($mvc, $dRec->id, $allRecs, $res);
            }
        }
        
        return $res;
    }
    
    
    /**
     * Метод по подразбиране, връщащ обединението на множествата на записите, които
     * са наследници на друга група от записи
     *
     * @param core_Mvc     $mvc     - мениджър
     * @param array|NULL   $res     - намереното обединение
     * @param array|string $keylist - кейлист с записи, чиито наследници търсим
     */
    public static function on_AfterGetDescendantArray($mvc, &$res, $keylist)
    {
        if (!$res) {
            
            // Подсигуряваме се че работим с масив
            if (!is_array($keylist)) {
                $keylist = keylist::toArray($keylist);
            }
            
            $array = array();
            foreach ($keylist as $id) {
                $array[$id] = $id;
            }
            
            // Обхождаме ниво по ниво, за да влязат всички разклонения
            $parents = $array;
            while (countR($parents)) {
                $query = $mvc->getQuery();
                $query->in($mvc->parentFieldName, $parents);
                $query->show('id');
                $parents = array();
                while ($rec = $query->fetch()) {
                    
                    // Вече намереният не се обхожда пак - така цикъл в данните не спира работата
                    if (!isset($array[$rec->id])) {
                        $array[$rec->id] = $parents[$rec->id] = $rec->id;
                    }
                }
            }
            
            // Връщаме намерените резултати
            $res = $array;
        }
    }
    
    
    /**
     * Метод по подразбиране, връщащ обединението на множествата на записите, и техните бащи
     *
     * @param core_Mvc     $mvc     - мениджър
     * @param array|NULL   $res     - намереното обединение
     * @param array|string $keylist - кейлист с записи, чиито наследници търсим
     */
    public static function on_AfterGetParentsArray($mvc, &$res, $keylist)
    {
        if (!$res) {
            
            // Подсигуряваме се че работим с масив
            if (!is_array($keylist)) {
                $keylist = keylist::toArray($keylist);
            }
            
            $array = array();
            
            // За всяко от подадените ид-та
            foreach ($keylist as $id) {
                
                // Добавяме го към множеството
                $array[$id] = $id;
                $rec = $mvc->fetch($id);
                
                // Добавяме и всички негови бащи
                $parent = $rec->{$mvc->parentFieldName} ?? null;
                
                while ($parent && !isset($array[$parent]) && ($pRec = $mvc->fetch("#id = {$parent}", "id,{$mvc->parentFieldName}"))) {
                    $array[$pRec->id] = $pRec->id;
                    $parent = $pRec->{$mvc->parentFieldName};
                }
            }
            
            $res = $array;
        }
    }
}
