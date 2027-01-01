<?php


/**
 * Клас 'core_Master' - Мениджър за единичните данни на бизнес обекти
 *
 *
 * @category  ef
 * @package   core
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class core_Master extends core_Manager
{
    /**
     * Мениджърите на детайлите записи към обекта
     */
    public $details;
    
    
    /**
     * Титлата на обекта в единичен изглед
     */
    public $singleTitle;
    
    
    /**
     * Кой е основния детайл
     */
    public $mainDetail;
    
    
    /**
     * Опашка на записите чакащи ъпдейт
     */
    protected $updateQueue = array();
    
    
    /**
     * Записи, чието показване чака края на shutdown на мастъра
     */
    protected $lockedUntilShutdown = array();
    
    
    /**
     * Клас на горния таб
     */
    public $tabTopClass;

    
    /**
     * Дефолтен шаблон за единичен изглед
     */
    public $singleLayoutStr = "\n<div class='singleView'>[#SingleToolbar#]<br><div class='{{class}}'><h2>[#SingleTitle#]</h2>" .
            "\n<table class='listTable' style='border:none;'>{{fieldsHtml}}\n</table>\n" .
            '<!--ET_BEGIN DETAILS-->[#DETAILS#]<!--ET_END DETAILS--></div></div>';
    
    
    /**
     * Изпълнява се след конструирането на мениджъра
     */
    public static function on_AfterDescription(core_Master &$mvc)
    {
        $mvc->attachDetails($mvc->details);
    }
    
    
    /**
     * Връща линк към подадения обект
     *
     * @param int $objId
     *
     * @return core_ET
     */
    public static function getLinkForObject($objId)
    {
        $me = get_called_class();
        $inst = cls::get($me);
        
        if ($objId) {
            $title = $inst->getTitleForId($objId);
        } else {
            $title = $inst->className;
        }

        if (!trim($title ?? '')) {
            $title = $inst->singleTitle ? $inst->singleTitle : $inst->title;
            if ($objId) {
                $title .= ' №' . $objId;
            }
        }

        if (!trim($title ?? '')) {
            $title = '????????';
        }

        $linkArr = array();
        
        if (self::haveRightFor('single', $objId)) {
            if ($objId) {
                $linkArr = array(get_called_class(), 'single', $objId);
            } else {
                if (self::haveRightFor('list')) {
                    $linkArr = array(get_called_class(), 'list');
                }
            }
        }

        // Ако има урл при двоен клик - да се добави като дата атрибут
        $attr = array();
        $doubleClickUrl = $inst->getUrlForDblClick($objId, $linkArr);
        if(isset($doubleClickUrl)){
            $doubleClickDataUrl = toUrl($doubleClickUrl);
            $attr['data-doubleclick'] = $doubleClickDataUrl;
        }

        $link = ht::createLink($title, $linkArr, false, $attr);
        
        return $link;
    }
    
    
    /**
     * Връща единичния изглед на обекта
     */
    public function act_Single()
    {
        // Създаваме обекта $data
        $data = new stdClass();
        
        // Трябва да има id
        expect($id = Request::get('id', 'int'));
        
        // Трябва да има $rec за това $id
        if (!($data->rec = $this->fetch($id))) {
            // Имаме ли въобще права за единичен изглед?
            $this->requireRightFor('single');
        }
        
        $data->details = arr::make($this->details);
        
        expect($data->rec, $data, $id, Request::get('id', 'int'));
        
        // Проверяваме дали потребителя може да вижда списък с тези записи
        $this->requireRightFor('single', $data->rec);
        
        // Подготвяме данните за единичния изглед
        $this->prepareSingle($data);
        
        // Ако модето е че се иска пхп дата тя се връща
        if (Mode::is('dataType', 'php')) {
            
            return $data;
        }
        
        // Рендираме изгледа
        $tpl = $this->renderSingle($data);
        
        // Опаковаме изгледа
        $tpl = $this->renderWrapping($tpl, $data);
        
        if (!Request::get('ajax_mode')) {
            if (Mode::is('printing')) {
                $this->logRead('Отпечатване', $id);
            } elseif (Mode::is('pdf')) {
                $this->logRead('PDF', $id);
            } else {
                $this->logRead('Виждане', $id);
            }
        }
        
        return $tpl;
    }
    
    
    /**
     * Подготвя данните (в обекта $data) необходими за единичния изглед
     */
    public function prepareSingle_($data)
    {
        setIfNot($data->tabTopParam, 'TabTop');
        
        if (empty($data->details) && isset($this->details)) {
            $data->details = arr::make($this->details);
        }
        
        // Подготвяме полетата за показване
        $this->prepareSingleFields($data);
        
        // Подготвяме вербалните стойности на записа
        $data->row = $this->recToVerbal($data->rec, arr::combine($data->singleFields, '-single'));
        
        /*
         * Запомняме състоянието на $data->rec. Ще сравним това състояние със стойността
         * на $data->rec след изпълнение на всички `prepare' методи (заедно с техните прихващачи)
         */
        expect(is_object($data->rec));
        $oldRec = clone $data->rec;
        
        // Подготвяме титлата
        $this->prepareSingleTitle($data);
        
        // Подготвяме лентата с инструменти
        if (empty($data->skipToolbar)) {
            $this->prepareSingleToolbar($data);
        } else {
            $data->toolbar = cls::get('core_Toolbar');
        }
        
        // Подготвяме детайлите
        if (countR($data->details)) {
            
            // Добавяме текущ таб, ако го има в заявката
            $data->Tab = Request::get('Tab');
            
            foreach ($data->details as $var => $class) {
                $this->loadSingle($var, $class);
                if (empty($data->Tab)) {
                    $data->Tab = $var;
                }
                
                if ($var == $class) {
                    $method = 'prepareDetail';
                } else {
                    $method = 'prepare' . $var;
                }
                $detailData = $data->{$var} = new stdClass();
                $detailData->masterMvc = $this;
                $detailData->masterId = $data->rec->id;
                $detailData->masterData = $data;
                if ($data->Tab == $var) {
                    $detailData->isCurrent = true;
                } else {
                    $detailData->isCurrent = false;
                }
                $this->{$var}->$method($detailData);
            }
        }

        // Премахваме помощните полета, за да не се преизчисляват полетата на мастера по погрешка
        if (is_object($data->rec)) {
            $dRec = clone $data->rec;
        } else {
            $dRec = array();
        }

        $newDRec = new stdClass();
        foreach ((array) $dRec as $dRecKey => $dRecVal) {
            if (strpos($dRecKey, '__') === 0) {
                if (!(property_exists($oldRec, $dRecKey))) {

                    continue;
                }
            }

            $newDRec->{$dRecKey} = $dRecVal;
        }

        /*
         * Сравняваме стойността на $data->rec с предварително запомнената му стойност преди
         * изпълнението на `prepare` методите. Ако двете стойности се окажат различни, изчисляваме
         * $data->row отново. Така гарантираме, че евентуални промени на $data->rec в `prepare`
         * методите ще рефлектира върху $data->row (и в края на краищата - върху това, което вижда
         * потребителя). За отбелязване е, че така получаваме възможност мениджър-детайл да
         * промени $data->rec (чрез $data->masterData->rec) и тези промени да се отразят на екрана.
         *
         * По принцип recToVerbal() е метод на View слоя и като такъв той изглежда се извиква
         * прекалено рано (още преди `prepare` методите). Оказва се, обаче, че не може просто
         * да преместим извикването му по-назад (напр. тук) заради наличието на (неясно колко)
         * `prepare` методи (и техни прихващачи), които използват $data->row. Вероятно това не
         * би трябвало да е така, но промяната му би била прекалено рискова. По тази причина
         * правим компромиса да изчислим $data->row втори път, ако се налага.
         */
        if (serialize($newDRec) != serialize($oldRec)) {
            wp('Преизчисляване на полетата на мастера', $data->rec, $oldRec, serialize($newDRec), serialize($oldRec));

            // $data->rec се е променил в някой `prepare` метод - преизчисляваме $data->row.
            // подсигуряваме, че всички полета на $data->row които не са генерирани в
            // recToVerbal() a другаде, ще бъдат запазени.
            $newRow = $this->recToVerbal($data->rec, arr::combine($data->singleFields, '-single'));
            foreach (array_keys((array) $newRow) as $n) {
                $data->row->{$n} = $newRow->{$n};
            }
            
            // Добавяме в лога
            self::logWrite('Преизчисляване на полетата на мастера', $data->rec->id, 7);
        }
        
        return $data;
    }
    
    
    /**
     * Подготвя списъка с полетата, които ще се показват в единичния изглед
     */
    public function prepareSingleFields_($data)
    {
        if (isset($this->singleFields)) {
            
            // Ако са зададени $this->listFields използваме ги тях за колони
            $data->singleFields = arr::make($this->singleFields, true);
        } else {
            
            // Използваме за колони, всички полета, които не са означени с column = 'none'
            $fields = $this->selectFields("#single != 'none'");
            
            if (countR($fields)) {
                foreach ($fields as $name => $fld) {
                    $data->singleFields[$name] = ltrim($fld->caption, '@');
                }
            }
        }

        $show = $this->selectFields("#single == 'show'");

        foreach($data->singleFields as $field => $_) {
            if((is_scalar($data->rec->{$field} ?? null) && strlen($data->rec->{$field} ?? '') == 0) || ($data->rec->{$field} ?? null) === null) {
                if(!($show[$field] ?? null)) {
                    unset($data->singleFields[$field]);
                }
            }
        }
        
        if (countR($data->singleFields)) {
            
            // Ако титлата съвпада с името на полето, вадим името от caption
            foreach ($data->singleFields as $field => $caption) {
                if (($field == $caption) && ($this->fields[$field]->caption ?? null)) {
                    $data->singleFields[$field] = $this->fields[$field]->caption;
                }
            }
        }
        
        return $data;
    }
    
    
    /**
     * Подготвя титлата в единичния изглед
     */
    public function prepareSingleTitle_($data)
    {
        $title = $this->getTitleById($data->rec->id);
        
        // Ако в името има '||' се предполага че трябва да се преведе
        if (strpos($title ?? '', '||') !== false) {
            $title = tr($title);
        }
        
        $data->title = $this->singleTitle . "|* <b style='color:green;'>{$title}</b>";
        
        return $data;
    }
    
    
    /**
     * Подготвя лентата с инструменти за единичния изглед
     */
    public function prepareSingleToolbar_($data)
    {
        $data->toolbar = cls::get('core_Toolbar');
        
        $data->toolbar->class = 'SingleToolbar';
        
        if (isset($data->rec->id) && $this->haveRightFor('edit', $data->rec)) {
            $data->toolbar->addBtn(
                'Редакция',
                array(
                    $this,
                    'edit',
                    $data->rec->id,
                    'ret_url' => true
                ),
                'id=btnEdit',
                'ef_icon = img/16/edit-icon.png,title=Редактиране на записа'
            );
        }
        
        if (isset($data->rec->id) && $this->haveRightFor('delete', $data->rec)) {
            $data->toolbar->addBtn(
                'Изтриване',
                array(
                    $this,
                    'delete',
                    $data->rec->id,
                    'ret_url' => toUrl(array($this), 'local')
                ),
                'id=btnDelete,warning=Наистина ли желаете да изтриете документа?,order=31,title=Изтриване на записа',
                'ef_icon = img/16/delete.png'
            );
        }
        
        return $data;
    }
    
    
    /**
     * Рендираме общия изглед за 'List'
     */
    public function renderSingle_($data)
    {
        // Рендираме общия лейаут
        $tpl = $this->renderSingleLayout($data);
        
        // Рендираме заглавието
        $data->row->SingleTitle = $this->renderSingleTitle($data);
        
        // Ако е зададено да се рендира
        if (!($data->noToolbar ?? null)) {
            
            // Рендираме лентата с инструменти
            $data->row->SingleToolbar = $this->renderSingleToolbar($data);
        }
        
        // Поставяме данните от реда
        $tpl->placeObject($data->row);
        
        // Поставяме детайлите
        if (countR($data->details) && ($data->noDetails ?? null) !== true) {
            $detailInline = array();
            $detailTabbed = array();
            foreach ($data->details as $var => $class) {
                $order = ($data->{$var}->Order ?? null) ? $data->{$var}->Order : 10 * (countR($detailInline) + countR($detailTabbed) + 1);
                
                // Стойност -1 в подредбата има смисъл на отказ, детайла да се покаже в този матер
                if ($order === -1) {
                    continue;
                }
                
                if ($data->{$var}->TabCaption ?? null) {
                    $detailTabbed[$var] = $order;
                } else {
                    $detailInline[$var] = $order;
                }
            }
            
            if (countR($detailInline)) {
                asort($detailInline);
                
                foreach ($detailInline as $var => $order) {
                    $class = $data->details[$var];
                    
                    if ($var == $class) {
                        $method = 'renderDetail';
                    } else {
                        $method = 'render' . $var;
                    }
                    
                    if ($tpl->isPlaceholderExists($var)) {
                        $tpl->replace($this->{$var}->$method($data->{$var}), $var);
                    } else {
                        $tpl->append($this->{$var}->$method($data->{$var}), 'DETAILS');
                    }
                }
            }
            
            // Добавяме табове
            if (countR($detailTabbed)) {
                asort($detailTabbed);
                $tabArray = array();
                
                // Подготвяме горни и долни табове
                $tabTop = cls::get('core_Tabs', array('htmlClass' => 'alphabet', 'urlParam' => $data->tabTopParam));
                $tabBottom = cls::get('core_Tabs', array('htmlClass' => 'alphabet'));

                // При експорт за LLM: поисканият таб (select) и списък на всички табове на детайлите
                // owner е "клас|ид" на изнасяния документ - вложено рендиран мастер не го пипа
                $llmTabs = Mode::get('llmDetailTabs');
                $llmOwner = $this->className . '|' . ($data->rec->id ?? '');
                $llmTabs = (is_object($llmTabs) && ($llmTabs->owner ?? null) === $llmOwner) ? $llmTabs : null;

                foreach ($detailTabbed as $var => $order) {
                    $url = getCurrentUrl();
                    
                    // Ако е зададено детайла да е в горния таб, добавяме го, иначе е в долния
                    if (($data->{$var}->Tab ?? null) == 'top') {
                        $tab = &$tabTop;
                        
                        // Да се погрижим да се затвори долния таб ако е бил отворен
                        unset($url[$tabBottom->getUrlParam()]);
                    } else {
                        $tab = &$tabBottom;
                    }
                    
                    $url[$tab->getUrlParam()] = $var;
                    $url['#'] = (($data->{$var}->Tab ?? null) == 'top') ? "detail{$data->tabTopParam}" : 'detailTabs';
                    
                    if (!($data->{$var}->disabled ?? null)) {
                        $tab->TAB($var, ($data->{$var}->TabCaption ?? null) ? $data->{$var}->TabCaption : $var, toUrl($url));
                        if ($llmTabs) {
                            $caption = $data->{$var}->TabCaption ?? $var;
                            $caption = ($caption instanceof core_ET) ? $caption->getContent() : tr($caption);
                            $llmTabs->tabs[$var] = trim(strip_tags($caption));
                        }
                    }
                }
                
                $detailsTpl = new ET('');
                
                // Ако има избран детайл от горния таб, показваме го, ако няма винаги рендираме първия
                $selectedTop = $tabTop->getSelected();
                $llmSelect = $llmTabs->select ?? null;
                if (isset($llmSelect) && array_key_exists($llmSelect, $tabTop->getTabs())) {
                    $selectedTop = $llmSelect;
                } elseif ($llmTabs && !array_key_exists((string) $selectedTop, $tabTop->getTabs())) {
                    // Поисканият от Аида таб е долен - горе остава първият
                    $selectedTop = null;
                }
                if (!$selectedTop) {
                    $selectedTop = $tabTop->getFirstTab();
                }
                if ($llmTabs && $selectedTop) {
                    $llmTabs->shown[$selectedTop] = $selectedTop;
                }
                
                // Ако има избран детайл от горния таб рендираме го
                if ($selectedTop) {
                    if (!Mode::is('printing') && !Mode::is('text', 'xhtml') && !Mode::is('pdf')) {
                        $method = ($selectedTop == $data->details[$selectedTop]) ? 'renderDetail' : 'render' . $selectedTop;
                        if ($this->{$selectedTop} && is_callable(array($this->{$selectedTop}, $method))) {
                            $selectedHtml = $this->{$selectedTop}->$method($data->{$selectedTop});
                            $tabHtml = $tabTop->renderHtml($selectedHtml, $selectedTop);
                            
                            $tabHtml = new ET("<div style='margin-top:20px;' class='tab-top {$this->tabTopClass}'><a id='detail{$data->tabTopParam}'></a>[#1#]</div>", $tabHtml);
                            $detailsTpl->append($tabHtml);
                        }
                    }
                }

                $tabBottom->htmlId = 'Bottom-tab-' . cls::getClassName($this);
                $tabBottom->tabGroup = 'Bottom-tab-' . cls::getClassName($this);

                // Проверяваме имали избран детайл от долния таб
                $selectedBottom = $tabBottom->getSelected();
                if (isset($llmSelect) && array_key_exists($llmSelect, $tabBottom->getTabs())) {
                    $selectedBottom = $llmSelect;
                }

                // Ако няма и горния детайл няма табове, показваме първия таб на долния
                if (!$selectedBottom && !countR($tabTop->getTabs())) {
                    $selectedBottom = $tabBottom->getFirstTab();
                }
                if ($llmTabs && $selectedBottom) {
                    $llmTabs->shown[$selectedBottom] = $selectedBottom;
                }
                
                // Ако има избран детайл от долния таб, добавяме го
                if ($selectedBottom) {
                    if (!Mode::is('printing') && !Mode::is('text', 'xhtml') && !Mode::is('pdf')) {
                        $method = ($selectedBottom == $data->details[$selectedBottom]) ? 'renderDetail' : 'render' . $selectedBottom;
                        
                        if ($this->{$selectedBottom} && is_callable(array($this->{$selectedBottom}, $method))) {
                            $selectedHtml = $this->{$selectedBottom}->$method($data->{$selectedBottom});
                            
                            // Ако е избран долен таб, и детайла му е само един, и няма горни табове, го рендираме без таб
                            if (countR($tabBottom->getTabs()) == 1 && !countR($tabTop->getTabs())) {
                                $tabHtml = $selectedHtml;
                            } else {
                                $tabHtml = $tabBottom->renderHtml($selectedHtml, $selectedBottom);
                            }
                            
                            if ($tabHtml) {
                                $tabHtml = new ET("<div class='clearfix21'></div><div class='docStatistic'><a id='detailTabs'></a>[#1#]</div>", $tabHtml);
                                $detailsTpl->append($tabHtml);
                            }
                        }
                    }
                }
                
                // Добавяме табовете
                $tpl->append($detailsTpl, 'DETAILS');
            }
        }
        
        return $tpl;
    }
    
    
    /**
     * Подготвя шаблона за единичния изглед
     */
    public function renderSingleLayout_(&$data)
    {
        // Ако има кустом зададен изглед за в сесията да се взима той
        if ($singleLayout = Mode::get("singleLayout-{$this->className}{$data->rec->id}")) {
            if ($singleLayout instanceof core_ET) {
                $data->singleLayout = $singleLayout;
            }
        }
        
        if (isset($data->singleLayout)) {
            if (!($data->singleLayout instanceof core_ET)) {
                $data->singleLayout = new ET($data->singleLayout);
            }
            
            return $data->singleLayout;
        }
        
        if (isset($this->singleLayoutFile)) {
            $layoutText = getTplFromFile($this->singleLayoutFile);
            if (Mode::is('screenMode', 'narrow') && isset($this->singleLayoutFileNarrow)) {
                $layoutText = getTplFromFile($this->singleLayoutFileNarrow);
            }
        } elseif (isset($this->singleLayoutTpl)) {
            $layoutText = $this->singleLayoutTpl;
        } else {
            if (countR($data->singleFields)) {
                $lastGroup = '';
                $fieldsHtml = '';
                foreach ($data->singleFields as $field => $caption) {
                    if (strpos($caption, '->')) {
                        list($group, $caption) = explode('->', $caption);
                        $group = tr($group);
                        $fieldsHtml .= "\n<!--ET_BEGIN {$field}-->";
                        if ($group != $lastGroup) {
                            $fieldsHtml .= "<tr><td colspan=2 style='padding-left:0px;padding-top:15px;font-weight:bold;border-left:none;border-right:none;'>{$group}</td></tr>\n";
                        }
                        $lastGroup = $group;
                    } else {
                        $lastGroup = '';
                    }
                    
                    $caption = tr($caption);
                    
                    $unit = $this->fields[$field]->unit ?? null;
                    if ($unit) {
                        $unit = ' ' . tr($unit);
                    }
                    
                    if ($this->fields[$field]->inlineTo ?? null) {
                        $fieldsHtml = str_replace("[#{$this->fields[$field]->inlineTo}_inline#]", " {$caption} [#{$field}#]{$unit}", $fieldsHtml);
                    } else {
                        $fieldsHtml .= "\n<tr><td>" . tr($caption) . "</td><td>[#{$field}#]{$unit}[#{$field}_inline#]</td></tr><!--ET_END {$field}-->";
                    }
                }
            }
            
            $class = ($this->cssClass ?? null) ? $this->cssClass : $this->className;
            
            $layoutText = str_replace(array('{{class}}', '{{fieldsHtml}}'), array($class, $fieldsHtml), $this->singleLayoutStr);
        }
        
        if (is_string($layoutText)) {
            $layoutText = tr('|*' . $layoutText);
        }
        
        return new ET($layoutText);
    }
    
    
    /**
     * Рендира титлата на обекта в single view
     */
    public function renderSingleTitle_($data)
    {
        return new ET('[#1#]', tr($data->title));
    }
    
    
    /**
     * Рендира лентата с инструменти на единичния изглед
     */
    public function renderSingleToolbar_($data)
    {
        if (cls::isSubclass($data->toolbar, 'core_Toolbar')) {
            
            return $data->toolbar->renderHtml();
        }
    }
    
    
    /**
     * Връща ролите, които могат да изпълняват посоченото действие
     */
    public function getRequiredRoles_(&$action, $rec = null, $userId = null)
    {
        if ($action == 'single') {
            if (!($requiredRoles = ($this->canSingle ?? null))) {
                $requiredRoles = $this->getRequiredRoles('read', $rec, $userId);
            }
        } else {
            $requiredRoles = parent::getRequiredRoles_($action, $rec, $userId);
        }
        
        return $requiredRoles;
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие.
     *
     * Забранява изтриването на вече използвани сметки
     *
     * @param core_Mvc      $mvc
     * @param string        $requiredRoles
     * @param string        $action
     * @param stdClass|NULL $rec
     * @param int|NULL      $userId
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        $pSingleSuffix = 'psingle';
        
        if ($action != 'admin' && $action != 'view' && $action != 'psingle' && !(stripos($action, $pSingleSuffix))) {
            // Ако няма достъп до някое действие, но има достъп до частния сингъл
            // Проверяваме правата за частните действия
            if ((($userId && !haveRole($requiredRoles, $userId) || ($requiredRoles == 'no_one'))) && $mvc->haveRightFor($pSingleSuffix, $rec, $userId)) {
                $pAction = strtolower($action);
                $pAction = $pAction . 'psingle';
                
                $canPAction = 'can' . ucfirst($pAction);
                
                if (isset($mvc->{$canPAction})) {
                    $requiredRoles = $mvc->getRequiredRoles($pAction, $rec, $userId);
                }
            }
        }
    }
    
    
    /**
     * Връща името на полето, в което ще се записват достъпните сингъли в сесията
     *
     * @return string
     */
    public static function getAllowedContainerName_()
    {
        return 'AllowedContainerIdArr';
    }


    /**
     * Има ли текущата сесия временно разрешение за преглед на този контейнер?
     */
    public function hasPsingleGrant($rec, $userId = null)
    {
        $allowed = Mode::get($this->getAllowedContainerName());
        if (!$allowed || (isset($userId) && $userId != core_Users::getCurrent())) {
            return false;
        }

        $containerId = $rec->containerId ?? null;
        $id = is_object($rec) ? ($rec->id ?? null) : $rec;
        if (!$containerId && $id) {
            $containerId = $this->fetchField($id, 'containerId');
        }

        return $containerId && !empty($allowed[$containerId]);
    }
    
    
    /**
     * Прикачане на детайли към този мастър
     *
     * @param array|string $details
     */
    public function attachDetails_($details)
    {
        // Списъка с детайлите става на масив
        $details = arr::make($details, true);
        $this->details = arr::make($this->details, true);
        
        if (!empty($details)) {
            
            // Зарежда mvc класовете
            
            $this->load($details);
            
            
            foreach ($details as $var => $class) {
                $this->details[$var] = $class;
                if (empty($this->{$var}->Master) || !($this->{$var}->Master instanceof core_Master)) {
                    if ($this->{$var} instanceof core_Manager) {
                        $this->{$var}->Master = &$this;
                        $this->{$var}->masterClass = $this->className;
                        $detailFields = $this->{$var}->selectFields();
                        foreach ($detailFields as $fld) {
                            if ($fld->type instanceof type_Key) {
                                if ($fld->type->params['mvc'] == $this->className) {
                                    $this->{$var}->MasterKey = $fld->name;
                                }
                            }
                        }
                    }
                }
            }
        }
    }
    
    
    /**
     * Има ли този мастер прикачен зададения детайл?
     *
     * @param string $detailAlias псевдоним на детайл
     * @param string $detailName  име на детайл-клас
     *
     * @return bool
     */
    public function hasDetail($detailAlias, $detailName = null)
    {
        if (isset($detailAlias)) {
            if (!isset($this->details[$detailAlias])) {
                
                return false;
            }
            
            if (isset($detailName)) {
                
                return $detailName == $this->details[$detailAlias];
            }
            
            return true;
        } elseif (isset($detailName)) {
            foreach ($this->details as $alias => $name) {
                if ($name == $detailName) {
                    
                    return true;
                }
            }
            
            return false;
        }
        
        return !empty($this->detail);
    }
    
    
    /**
     * Връща линк към сингъла на документа
     *
     * @param int    $id        - id на записа
     * @param string $fieldName - Името на полето, което ще се използва за линк
     * @param bool   $absolute
     * @param array  $attr
     *
     * @return core_Et - Линк към сингъла
     */
    public static function getLinkToSingle_($id, $fieldName = null, $absolute = false, $attr = array())
    {
        // Инстанция на класа
        $me = cls::get(get_called_class());
        
        // Ако е подадено името на полето
        if ($fieldName) {
            $rec = self::fetchRec($id);

            // Вземаме вербалното име
            $name = $me->getVerbal($rec, $fieldName);
        } else {
            
            // Генерираме име
            $name = tr($me->singleTitle) . ' #' . $id;
        }
        
        // Масива за URL, ако няма права за сингъла е празен
        $url = $me->getSingleUrlArray($id);
        
        setIfNot($attr['ef_icon'], $me->getIcon($id));

        // Ако има урл при двоен клик - да се добави като дата атрибут
        $doubleClickUrl = $me->getUrlForDblClick($id, $url);
        if(isset($doubleClickUrl)){
            $doubleClickDataUrl = toUrl($doubleClickUrl);
            $attr['data-doubleclick'] = $doubleClickDataUrl;
        }

        if ($attr['name'] ?? null) {
            $attr['title'] = $name;
            $name = $attr['name'];
            unset($attr['name']);
        }

        // Вземаме линка
        $link = ht::createLink($name, $url, null, $attr);
        
        return $link;
    }
    
    
    /**
     * Метод по подразбиране
     * Връща иконата на документа
     *
     * @param int|null $id
     *
     * @return string|null
     */
    public function getIcon_($id = null)
    {
        $res = '';
        $res = $this->singleIcon;
        if ($res && log_Browsers::isRetina()) {
            $icon2 = str_replace('/16/', '/32/', $res);
            
            if (getFullPath($icon2)) {
                $res = $icon2;
            }
        }
    }
    
    
    /**
     * Създава хиперлинк към единичния изглед
     *
     * @param int  $id    - ид на запис
     * @param bool $icon  - дали линка да е с икона
     * @param bool $short - дали линка да е само стрелкичка
     *
     * @return string|core_ET - линк към единичния изглед или името ако потребителя няма права
     */
    public static function getHyperlink($id, $icon = false, $short = false, $attr = array())
    {
        $me = cls::get(get_called_class());
        
        $title = $me->getTitleById($id);
        
        if (!Mode::is('printing') && !Mode::is('text', 'xhtml') && !Mode::is('pdf')) {
            if ($icon === true) {
                $attr['ef_icon'] = $me->getSingleIcon($id);
            } elseif ($icon) {
                $attr['ef_icon'] = $icon;
            }
            $attr['class'] = 'specialLink';
        }
        
        if (!$id) {
            
            return "<span style='color:red;'>&nbsp;- - -</span>";
        }
        
        // Правим линк към единичния изглед на обекта, ако няма права за него
        // Ако няма права не се показва като линк
        $url = $me->getSingleUrlArray($id);
        if (Mode::is('printing') || Mode::is('text', 'xhtml') || Mode::is('pdf')) {
            $url = array();
        }

        if(isset($attr['limit'])){
            $originTitle = $title;
            $title = str::limitLen($title, $attr['limit']);
            if(mb_strlen($originTitle) > $attr['limit']){
                $attr['title'] = $originTitle;
            }
        }

        if(isset($attr['ef_icon'])){
            $doubleClickUrl = $me->getUrlForDblClick($id, $url);
            if(isset($doubleClickUrl)){
                $doubleClickDataUrl = toUrl($doubleClickUrl);
                $attr['data-doubleclick'] = $doubleClickDataUrl;
            }
        }

        if ($short === true) {
            if (!Mode::is('printing') && !Mode::is('text', 'xhtml')) {
                $title = ht::createLinkRef($title, $url, null, $attr);
            }
        } else {
            $title = ht::createLink($title, $url, null, $attr);
        }
        
        return $title;
    }


    /**
     * Връща урл което да се извика при двоен клик
     *
     * @param int|stdClass $id        - ид или запис
     * @param array         $url      - основното урл на линка
     * @param bool         $forFolder - дали да е към папка
     * @return array|null             - урл или null ако нищо няма
     */
    public function getUrlForDblClick_($id, $url = null, $forFolder = false)
    {
        $dblClickEnabled = bgerp_Setup::get('ENABLE_DOUBLE_CLICK_ON_LINK');
        if($dblClickEnabled == 'no') return null;

        $resUrl = array();
        $rec = $this->fetchRec($id);
        if(!$forFolder) {
            if($this->haveRightFor('edit', $rec)) {
                $resUrl = array($this, 'edit', $rec->id ?? null);
            }
        }

        // Дефолтното урл ще е към сингъла, ако основното урл не е също за него
        if(empty($resUrl)){
            $resUrl = static::getSingleUrlArray($rec->id ?? null);
        }

        if($url){
            if(($url[1] ?? null) == ($resUrl[1] ?? null) && ($url[2] ?? null) == ($resUrl[2] ?? null)){
                if(cls::getClassName($url[0]) == cls::getClassName($resUrl[0])){
                    return null;
                }
            }
        }

        return countR($resUrl) ? $resUrl : null;
    }


    /**
     * Създава хиперлинк към единичния изглед който е стрелка след името
     *
     * @param int  $id   - ид на запис
     * @param bool $icon - дали линка да е с икона
     *
     * @return string|core_ET - линк към единичния изглед или името ако потребителя няма права
     */
    public static function getShortHyperlink($id, $icon = false)
    {
        return static::getHyperlink($id, $icon, true);
    }
    
    
    /**
     * Връща урл-то към единичния изглед на обекта, ако потребителя има
     * права за сингъла. Ако няма права връща празен масив
     *
     * @param int|stdClass $id - ид на запис
     *
     * @return array $url - масив с урл-то на единичния изглед
     */
    public static function getSingleUrlArray_($id)
    {
        if (is_object($id)) {
            $id = $id->id;
        }
        
        $me = cls::get(get_called_class());
        
        $url = array();
        
        // Ако потребителя има права за единичния изглед, подготвяме линка
        if ($me->haveRightFor('single', $id)) {
            $url = array($me, 'single', $id, 'ret_url' => true);
        }
        
        return $url;
    }
    
    
    /**
     * След промяна в детайлите на обект от този клас
     */
    protected static function on_AfterUpdateDetail(core_Master $mvc, $id, core_Manager $detailMvc)
    {
        if (isset($id)) {
            
            // Запомняне кои документи трябва да се обновят
            $mvc->updateQueue[$id] = $id;
        }
    }
    
    
    /**
     * След изпълнение на скрипта, обновява записите, които са за ъпдейт
     */
    public static function on_Shutdown($mvc)
    {
        if (countR($mvc->updateQueue)) {
            foreach ($mvc->updateQueue as $id) {
                core_Locks::obtain("{$mvc->className}_UpdateMaster_" . $id, 5, 0, 0, false);
                $mvc->updateMaster($id);
                core_Locks::release("{$mvc->className}_UpdateMaster_" . $id);
                unset($mvc->lockedUntilShutdown[$id]);
            }
        }
        
        // Записите са довършени - показването им не чака shutdown на другите модели
        foreach ($mvc->lockedUntilShutdown as $id) {
            core_Locks::release("{$mvc->className}_UpdateMaster_" . $id);
        }
        $mvc->lockedUntilShutdown = array();
    }
    
    
    /**
     * Показването на записа чака, докато мастърът го довърши на shutdown
     *
     * @param int $id
     * @param int $lockDuration - най-много толкова секунди
     */
    public function lockUntilShutdown($id, $lockDuration = 4)
    {
        core_Locks::obtain("{$this->className}_UpdateMaster_" . $id, $lockDuration, 0, 0, true);
        $this->lockedUntilShutdown[$id] = $id;
    }
    
    
    /**
     * Флъшва ъпдейтването на мастъра, да не го чака на shutdown
     * премахва го и от стека, да не се вика повторно обновяването
     * 
     * @param mixed $id
     */
    public function flushUpdateQueue($id)
    {
        $id = is_object($id) ? $id->id : $id;
        unset($this->updateQueue[$id]);
        $this->updateMaster($id);
    }

    
    /**
     * Дали мастърът чака обновяване на shutdown
     *
     * @param mixed $id
     *
     * @return bool
     */
    public function isInUpdateQueue($id)
    {
        $id = is_object($id) ? $id->id : $id;

        return isset($this->updateQueue[$id]);
    }
    
    
    /**
     * Обновява данни в мастъра
     *
     * @param int $id първичен ключ на статия
     *
     * @return int $id ид-то на обновения запис
     */
    public function updateMaster_($id)
    {
    }
    
    
    /**
     * Линк към мастъра, подходящ за показване във форма
     *
     * @param int $id - ид на записа
     *
     * @return string $masterTitle - линк заглавие
     */
    public function getFormTitleLink($id)
    {
        $masterTitle = $this->getTitleById($id);
        $len = Mode::is('screenMode', 'narrow') ? 32 : 48;
        
        $masterTitle = str::limitLen($masterTitle, $len);
        $masterTitle = str_replace('|', '&#124;', $masterTitle);
        
        $url = $this->getSingleUrlArray($id);
        
        if (countR($url)) {
            $masterTitle = ht::createLink($masterTitle, $url, null, array('ef_icon' => $this->singleIcon, 'class' => 'linkInTitle'));
        }
        
        $masterTitle = "<b style='color:#ffffcc;'>{$masterTitle}</b>";
        
        return $masterTitle;
    }


    /**
     * Премахване на подадения документ от опашката за обновяване на шътдаун
     *
     * @param int $id
     */
    public function removeFromUpdateQueueOnShutdown($id)
    {
        unset($this->updateQueue[$id]);
    }
}
