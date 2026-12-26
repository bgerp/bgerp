<?php


/**
 * Клас 'plg_Current' - Прави текущ за сесията избран запис от модела
 *
 *
 * @category  bgerp
 * @package   plg
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2016 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class plg_Current extends core_Plugin
{
    /**
     * Моделите без текущ обект и без автоматичен избор в този хит - потребител|клас => true
     */
    protected static $noCurrent = array();


    /**
     * Връща указаната част (по подразбиране - id-то) на текущия за сесията запис
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param string   $part   поле от модела-домакин
     * @param bool|int $bForce Дали да редирект към мениджъра ако не е избран текущ обект. Ако е int и няма избран мениджър, автоматично се избира
     */
    public static function on_AfterGetCurrent($mvc, &$res, $part = 'id', $bForce = true)
    {
        if (!$res) {
            $modeKey = self::getModeKey($mvc->className);

            // Опитваме се да вземем от сесията текущия обект
            $res = Mode::get($modeKey)->{$part} ?? null;
            
            // Ако в сесията го има обекта, връщаме го
            if ($res) {
                
                return;
            }

            // Без текущ в сесията търсенето до края на хита дава същото, а е заявка при всяко питане
            $noCurrentKey = core_Users::getCurrent('id', false) . "|{$mvc->className}";
            if (!$bForce && isset(self::$noCurrent[$noCurrentKey])) {

                return;
            }

            $rec = null;
            $query = $mvc->getQuery();
            if($mvc->getField('state', false)){
                $query->where("#state NOT IN ('closed', 'rejected')");
            }

            $query->limit(2);

            // Генериране на събитие, преди изпълнението на заявката
            $mvc->invoke('BeforeSelectByForce', array(&$query));
            
            // Ако има точно един обект, който потребителя може да избере се избира автоматично
            if ($query->count() == 1 && !Mode::get("{$modeKey}_unset")) {
                $rec = $query->fetch();
            }
            
            if ($bForce === true) {
                if (core_Users::getCurrent() == -1) {
                    $bForce = false;
                    wp($rec, 'Предпазване от редирект на системния потребител');
                }
            }
            
            // Ако форсираме
            if ($bForce && !$rec) {
                if (is_numeric($bForce)) {
                    $rec = $mvc->fetch($bForce);
                }
                
                // Ако няма резултат, и името на класа е различно от класа на контролера (за да не стане безкрайно редиректване)
                if (empty($rec) && ($mvc->className != Request::get('Ctr'))) {
                    
                    // Подканваме потребителя да избере обект от модела, като текущ
                    redirect(array($mvc, 'SelectCurrent', 'ret_url' => true), false, '|Моля, изберете текущ/а|* |' . mb_strtolower(tr($mvc->singleTitle)));
                }
            }

            $currRes = false;
            // Избиране на  обект, ако е намерен подходящ
            if ($rec) {
                $currRes = self::setCurrent($mvc, $res, $rec);
            }
            
            // Ако няма резултат, и името на класа е различно от класа на контролера (за да не стане безкрайно редиректване)
            if (($currRes === false) && ($bForce)) {
                
                // Подканваме потребителя да избере обект от модела, като текущ
                redirect(array($mvc, 'SelectCurrent', 'ret_url' => true), false, '|Нямате права за избор на|* |' . mb_strtolower(tr($mvc->singleTitle)));
            }

            if (!$res) {
                self::$noCurrent[$noCurrentKey] = true;
            }
        }
    }
    
    
    /**
     * Слага id-то на даден мениджър в сесия
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param string   $action
     *
     * @return bool
     */
    public static function on_BeforeAction($mvc, &$res, $action)
    {
        if ($action == 'setcurrent') {
            $id = Request::get('id', 'int');
            
            expect($rec = $mvc->fetch($id));
            
            $mvc->requireRightFor('select', $rec);
            
            $mvc->selectCurrent($rec);
            
            if (!Request::get('ret_url')) {
                $res = new Redirect(array($mvc));
            } else {
                $res = new Redirect(getRetUrl());
            }
            
            return false;
        }

        if ($action == 'deselectcurrent') {
            $id = Request::get('id', 'int');
            expect($rec = $mvc->fetch($id));
            expect($mvc->haveRightFor('deselectcurrent', $rec));
            $mvc->unsetCurrent($rec);

            if (!Request::get('ret_url')) {
                $res = new Redirect(array($mvc), 'Избраният обект е махнат като текущ');
            } else {
                $res = new Redirect(getRetUrl(), 'Избраният обект е махнат като текущ');
            }

            return false;
        }

        if ($action == 'selectcurrent') {
            $mvc->requireRightFor('select');
            $form = cls::get('core_Form');
            $form->FLD('choice', "key(mvc={$mvc->className},select=name)", "caption={$mvc->singleTitle},input");
            
            $opt = array();
            $cnt = 0;
            $query = $mvc->getQuery();
            while ($rec = $query->fetch()) {
                if ($mvc->haveRightFor('select', $rec)) {
                    $opt[$rec->id] = $mvc->getRecTitle($rec);
                }
                $cnt++;
            }
            
            $retUrl = getRetUrl();
            if (!countR($retUrl) || $retUrl['Ctr'] == $mvc->className) {
                $retUrl = array('Portal', 'Show');
            }
            
            if (!countR($opt) && $cnt) {
                $form->setField('choice', 'input=none');
                $form->info = "<div style='padding:10px; background-color:yellow;'>" . tr('Липсват достъпни за избор') . ' ' . mb_strtolower(tr($mvc->title)) . '</div>';
            } else {
                $form->setOptions('choice', $opt);
                
                $key = self::getPermanentKey($mvc);
                
                $lastId = core_Permanent::get($key);
                
                if ($lastId && !empty($opt[$lastId])) {
                    $form->setDefault('choice', $lastId);
                }
                
                $rec = $form->input();
                
                if (countR($opt) == 1) {
                    $rec->choice = key($opt);
                }
                
                if (!empty($rec->choice) && ($form->isSubmitted() || countR($opt) == 1)) {
                    if ($mvc->haveRightFor('select')) {
                        $rec = $mvc->fetch($rec->choice);
                        Mode::push('getPublicDomain', false);
                        $mvc->selectCurrent($rec);
                        Mode::pop('getPublicDomain');
                        $res = new Redirect(getRetUrl());
                        
                        return false;
                    }
                }
                
                $form->toolbar->addSbBtn('Напред', 'choice', array('class' => 'fright'), 'ef_icon = img/16/arrow_right.png');
            }
            
            $form->toolbar->addBtn('Отказ', $retUrl, 'ef_icon = img/16/close-red.png');
            
            $form->title = 'Избор на текущ|* ' . mb_strtolower(tr($mvc->singleTitle));
            
            $res = $mvc->renderWrapping($form->renderHtml());
            
            return false;
        }
    }
    
    
    /**
     * Моделна функция, която задава текущия запис за посочения клас (mvc)
     *
     * @param core_Mvc $mvc   инстанция на mvc класа
     * @param $rec   mixed id към запис, който трябва да стана текущ или самия запис
     * @param bool $silent без статус съобщение за избора
     */
    public static function on_AfterSelectCurrent($mvc, &$res, $rec, $silent = false)
    {
        if (!is_object($rec)) {
            expect(is_numeric($rec), $rec);
            expect($rec = $mvc->fetch($rec));
        }

        // Кой е текущия обект
        $curId = $mvc->getCurrent('id', false);

        // Ако текущия обект е различен от избрания, избира се новия
        if ($curId != $rec->id) {
            self::setCurrent($mvc, $res, $rec, $silent);
        }
        
        if (!isset($res)) {
            $res = $rec->id;
        }
    }
    
    
    /**
     * Помощна функция, която записва в сесията текущия обект
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param stdClass $rec
     *
     * @return null|false
     */
    private static function setCurrent($mvc, &$res, &$rec, $silent = false)
    {
        // Ако текущия потребител няма права - не правим избор
        if (!$mvc->haveRightFor('select', $rec)) {
            
            return false;
        }
        
        $className = cls::getClassName($mvc);
        self::$noCurrent = array();
        
        // Задаваме новия текущ запис
        $modeKey = self::getModeKey($className);
        Mode::setPermanent($modeKey, $rec);
        
        // Слагане на нотификация
        if (!$silent) {
            $objectName = $mvc->getTitleById($rec->id);
            $singleTitle = mb_strtolower($mvc->singleTitle);
            
            // Добавяме статус съобщението
            core_Statuses::newStatus("|Успешен избор на {$singleTitle}|* \"{$objectName}\"");
        }
        
        // Извикваме събитие за да сигнализираме, че е сменен текущия елемент
        $mvc->invoke('afterChangeCurrent', array(&$res, $rec));
        
        $key = self::getPermanentKey($mvc);
        
        core_Permanent::set($key, $rec->id, 10000);
        Mode::get("{$modeKey}_unset", null);

        $res = $rec->id;
    }
    
    
    /**
     * Връща ключа за запис в перманентните настройки
     */
    private static function getPermanentKey($mvc)
    {
        $key = 'Select-' . cls::getClassName($mvc) . '-' . core_Users::getCurrent();

        return $key;
    }
    
    
    /**
     * Връща ключа от сесията, под който се държат текущите записи
     */
    private static function getModeKey($className)
    {
        return 'currentPlg_' . $className;
    }
    
    
    /**
     * Преди рендиране на таблицата
     */
    protected static function on_BeforeRenderListTable($mvc, &$tpl, $data)
    {
        if (!Mode::is('printing')) {
            $data->listFields['currentPlg'] = 'Текущ';
            $data->listTableMvc->FNC('currentPlg', 'varchar', 'tdClass=centerCol');
        }
    }
    
    
    /**
     * Слага съдържание на полето 'currentPlg'
     *
     * @param core_Mvc $mvc
     * @param stdClass $row
     * @param stdClass $rec
     */
    public static function on_AfterRecToVerbal($mvc, $row, $rec)
    {
        // Проверяваме имали текущ обект
        $currentId = $mvc->getCurrent('id', false);
        
        if ($rec->id == $currentId) {

            // Ако записа е текущия обект, маркираме го като избран
            if($mvc->haveRightFor('deselectcurrent', $rec)){
                $row->currentPlg = ht::createBtn('Отказ||Cancel', array($mvc, 'deselectcurrent', $rec->id, 'ret_url' => true), null, null, 'ef_icon = img/16/gray-close.png, title=Отказ на текущ');
            } else {
                $row->currentPlg = ht::createElement('img', array('src' => sbf('img/16/accept.png', ''), 'width' => '16', 'height' => '16'));
            }

            $row->ROW_ATTR['class'] = ($row->ROW_ATTR['class'] ?? '') . ' state-waiting';
        } elseif ($mvc->haveRightFor('select', $rec)) {

            // Ако записа не е текущия обект, но може да бъде избран добавяме бутон за избор
            $row->currentPlg = ht::createBtn('Избор||Select', array($mvc, 'SetCurrent', $rec->id, 'ret_url' => true), null, null, 'ef_icon = img/16/hand-point.png, title=Избор за текущ');

            core_RowToolbar::createIfNotExists($row->_rowTools);
            $row->_rowTools->addLink('Избор||Select', array($mvc, 'SetCurrent', $rec->id, 'ret_url' => true), 'ef_icon = img/16/hand-point.png, title=Избор за текущ');
        }
    }
    
    
    /**
     * След подготовка на тулбара за единичен изглед
     */
    public static function on_AfterPrepareSingleToolbar($mvc, $data)
    {
        $currentId = $mvc->getCurrent('id', false);
        if($currentId != $data->rec->id && $mvc->haveRightFor('select', $data->rec)){
            $data->toolbar->addBtn('Избор||Select', array($mvc, 'SetCurrent', $data->rec->id, 'ret_url' => true), 'ef_icon = img/16/hand-point.png, title=Избор за текущ');
        }
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие.
     */
    public static function on_AfterGetRequiredRoles($mvc, &$res, $action, $rec = null, $userId = null)
    {
        if ($action == 'select' && isset($rec)) {
            if ($rec->state == 'rejected') {
                
                // Никой не може да се логва в оттеглен обект
                $res = 'no_one';
            }
        }

        if($action == 'deselectcurrent' && isset($rec)){
            if($res != 'no_one'){
                $res = $mvc->getRequiredRoles('select', $rec, $userId);
                if (($rec->id ?? null) != $mvc->getCurrent('id', false)) {
                    $res = 'no_one';
                }
            }
        }
    }


    /**
     * След промяна на таблицата на модела
     *
     * @param core_Mvc $mvc
     */
    public static function on_AfterDbTableUpdated($mvc)
    {
        // Нов или променен запис може вече да се избира автоматично
        foreach (array_keys(self::$noCurrent) as $key) {
            if (substr($key, strpos($key, '|') + 1) == $mvc->className) {
                unset(self::$noCurrent[$key]);
            }
        }
    }


    /**
     * Маха от сесията избраната опция
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     */
    public static function on_AfterUnsetCurrent($mvc, &$res)
    {
        if (!$res) {
            $modeKey = self::getModeKey($mvc->className);
            Mode::setPermanent($modeKey, null);
            Mode::setPermanent("{$modeKey}_unset", true);
        }
    }
}
