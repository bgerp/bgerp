<?php


/**
 * Базов драйвер за справки показващи стандартни таблични данни
 *
 *
 * @category  bgerp
 * @package   frame2
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
abstract class frame2_driver_TableData extends frame2_driver_Proto
{
    /**
     * Брой записи на страница
     *
     * @var int
     */
    protected $listItemsPerPage = 30;


    /**
     * Максимален допустим брой записи на страница
     *
     * @var int
     */
    protected $maxListItemsPerPage = 100;


    /**
     * Полета от таблицата за скриване, ако са празни
     *
     * @var int
     */
    protected $filterEmptyListFields;
    
    
    /**
     * Кои полета от таблицата в справката да се сумират в обобщаващия ред
     *
     * @var int
     */
    protected $summaryListFields;


    /**
     * С колко знака да се закръглят полетата в обобщаващия ред, ако не са с 2 (напр. 'quantity=3')
     *
     * @var string
     */
    protected $summaryDecimals;
    
   
    /**
     * Как да се казва обобщаващия ред. За да се покаже трябва да е зададено $summaryListFields
     *
     * @var int
     */
    protected $summaryRowCaption = 'ОБЩО';


    /**
     * Дали в обобщаващия ред да се показва в скоби и броят на всички редове
     *
     * @var bool
     */
    protected $summaryRowShowCount = false;
    
    
    /**
     * Кои полета от листовия изглед да може да се сортират
     *
     * @var int
     */
    protected $sortableListFields;


    /**
     * Кои полета от таблицата са цени/суми - заличават се, ако потребителят няма права да ги вижда
     *
     * @var string
     */
    protected $priceListFields;


    /**
     * Кеш дали потребителят вижда цените в справката
     */
    private $canSeePriceFieldsCache = array();
    
    
    /**
     * Полета за хеширане на таговете
     *
     * @see uiext_Labels
     *
     * @var string
     */
    protected $hashField;
    
    
    /**
     * Коя комбинация от полета от $data->recs да се следи, ако има промяна в последната версия
     *
     * @var string
     */
    protected $newFieldsToCheck;
    
    
    /**
     * По-кое поле да се групират листовите данни
     */
    protected $groupByField;

    /**
     * По-кое поле да се групират данните след групиране, вътре в групата
     */
    protected $subGroupFieldOrder;
    
    
    /**
     * Какъв да е класа на групирания ред
     */
    protected $groupByFieldClass = null;
    
    
    /**
     * Дали групиращото поле да е на отделен ред или не
     */
    protected $groupedFieldOnNewRow = true;
    
    
    /**
     * Активиране на таб с графика
     */
    protected $enableChartTab = false;


    /**
     * До колко ид-та се изброяват в показател от диагностиката
     */
    const MAX_SHOWN_STAT_IDS = 10;


    /**
     * Имената на показателите от диагностиката, в реда на обработката
     */
    protected static $statCaptions = array();


    /**
     * Общите показатели на диагностиката, които справките не повтарят в $statCaptions
     */
    protected static $commonStatCaptions = array(
        'memory' => 'Пикова памет (MB)',
        'total' => 'Общо',
    );
    
    
    /**
     * Дали таб графика да е дефолтен
     */
    protected $chartTabDefault = false;
    
    
    /**
     * Дефолтен етикет на таба за графиката
     */
    protected $chartTabCaption = 'Графика';


    /**
     * Кои полета са за избор на период
     */
    protected $periodFields;


    /**
     * Връща заглавието на отчета
     *
     * @param stdClass $rec - запис
     * @param bool $isPlain - дали заглавието да е чисто (без окрасяване)
     *
     * @return string|NULL - заглавието или NULL, ако няма
     */
    public function getTitle($rec, $isPlain = false)
    {
        if(empty($rec->title)){
            $title = core_Classes::fetchField("#id = {$this->getClassId()}", 'title');
            $title = explode(' » ', $title);
            $title = (countR($title) == 2) ? $title[1] : $title[0];
        } else {
            $title = $rec->title;
        }

        $range = $this->getPeriodRange($rec);

        if(countR($range)){
            if($isPlain){
                $title .= " [#period#]";
            } else {
                $title = new core_ET($title);
                if(!empty($range['to']) || !empty($range['from'])){
                    $string = dt::getSmartPeriod($range['from'], $range['to']);
                    $title->replace("({$string})", 'period');
                }

                $title = $title->getContent();
            }
        }

        return $title;
    }


    /**
     * Връща периода на справката - ако има такъв
     *
     * @param stdClass $rec
     * @return array
     *          ['from'] - начало на период
     *          ['to']   - край на период
     */
    protected function getPeriodRange($rec)
    {
        if (empty($this->periodFields)) return array();

        $periods = arr::make($this->periodFields, true);
        $periods = array_values($periods);

        if (countR($periods) < 2) return array();

        $oldestAvailableDate = plg_SelectPeriod::getOldestAvailableDate();

        $fromFld = $periods[0];
        $toFld = $periods[1];
        $fromDate = !empty($rec->{$fromFld}) ? $rec->{$fromFld} : ($oldestAvailableDate ?: null);
        $toDate = $rec->{$toFld} ?? null;

        return array('from' => $fromDate, 'to' => $toDate);
    }


    /**
     * Подготвя данните на справката от нулата, които се записват в модела
     *
     * @param stdClass $rec - запис на справката
     *
     * @return stdClass|NULL $data - подготвените данни
     */
    public function prepareData($rec)
    {
        $data = new stdClass();
        $data->recs = $this->prepareRecs($rec, $data);
        $data->groupByField = $data->groupByField ?? $this->groupByField;
        $data->subGroupFieldOrder = $data->subGroupFieldOrder ?? $this->subGroupFieldOrder;
        $data->groupedFieldOnNewRow = $data->groupedFieldOnNewRow ?? $this->groupedFieldOnNewRow;
        $data->summaryListFields = $data->summaryListFields ?? $this->summaryListFields;
        $data->summaryRowCaption = $data->summaryRowCaption ?? $this->summaryRowCaption;
        
        return $data;
    }
    
    
    /**
     * Рендиране на данните на справката
     *
     * @param stdClass $rec - запис на справката
     *
     * @return core_ET - рендирания шаблон
     */
    public function renderData($rec)
    {
        $tpl = new core_ET('[#TABS#][#PAGER_TOP#][#TABLE_BEFORE#][#TABLE#][#TABLE_AFTER#][#PAGER_BOTTOM#]');
        
        $data = (is_object($rec->data ?? null)) ? $rec->data : new stdClass();
        setIfNot($data->chartTabCaption, $this->chartTabCaption);
        $data->recs = is_array($data->recs ?? null) ? $data->recs : array();
        $data->groupByField = $data->groupByField ?? $this->groupByField;
        $data->subGroupFieldOrder = $data->subGroupFieldOrder ?? $this->subGroupFieldOrder;
        $data->groupedFieldOnNewRow = $data->groupedFieldOnNewRow ?? $this->groupedFieldOnNewRow;
        $data->summaryListFields = $data->summaryListFields ?? $this->summaryListFields;
        $data->summaryRowCaption = $data->summaryRowCaption ?? $this->summaryRowCaption;
        $data->summaryRowShowCount = $data->summaryRowShowCount ?? $this->summaryRowShowCount;
        $data->listFields = $this->getListFields($rec);
        $data->rows = array();
        
        if (!countR($data->recs)) {
            $this->enableChartTab = false;
            $this->chartTabDefault = false;
        }

        if($this->enableChartTab === true){
            $tabs = cls::get('core_Tabs', array('htmlClass' => 'alphabet', 'urlParam' => "frameTab"));
           
            $url = getCurrentUrl();
            $url[$tabs->getUrlParam()] = "table{$rec->containerId}";
            $tabs->TAB("table{$rec->containerId}", 'Таблица', toUrl($url));
            
            $url[$tabs->getUrlParam()] = "chart{$rec->containerId}";
            $tabs->TAB("chart{$rec->containerId}", $data->chartTabCaption, toUrl($url));
            
            $selectedTab = $tabs->getSelected();
            $defaultTab = ($this->chartTabDefault === true) ?"chart{$rec->containerId}":$tabs->getFirstTab();
            $data->selectedTab = ($selectedTab) ? $selectedTab : $defaultTab ;
            
            // Ако има избран детайл от горния таб рендираме го
            if($data->selectedTab == "chart{$rec->containerId}"){
                $dTpl = $this->renderChart($rec, $data);
                $tabCaption = $data->chartTabCaption;
            } else {
                $dTpl = $this->renderTable($rec, $data);
            }
            
            if(!(Mode::is('text', 'xhtml') || Mode::is('printing') || Mode::is('pdf'))){
                $tabHtml = $tabs->renderHtml('', $data->selectedTab);
                $tpl->replace($tabHtml, 'TABS');
            } elseif(isset($tabCaption)){
                $tpl->replace("<div>{$tabCaption}</div>", 'TABS');
            }
        } else {
            $dTpl = $this->renderTable($rec, $data);
        }
        
        $tpl->append($dTpl);
        $tpl->removeBlocks();
        $tpl->removePlaces();
        
        return $tpl;
    }
    
    
    /**
     * Рендиране на графиката
     *
     * @param stdCLass $rec
     * @param stdCLass $data
     * @return core_ET $tpl
     */
    protected function renderChart($rec, &$data)
    {
        $tpl = new core_ET("");
        
        return $tpl;
    }
    
    
    /**
     * Подготвя сумиращия ред
     * 
     * @param stdClass $data
     * @param array $fieldsToSumArr
     * 
     * @return void|stdClass $summaryRow
     */
    protected function getSummaryListRow($data, $fieldsToSumArr)
    {
        $summaryRow = new stdClass();
        if(!countR($data->recs) || !countR($fieldsToSumArr)) {
            
            return;
        }

        foreach ($fieldsToSumArr as $fld) {
            $summaryRow->{$fld} = 0;
        }
        
        // Сумират се закръглените стойности, за да съвпада сборът с показаните редове
        array_walk($data->recs, function ($a) use (&$summaryRow, $fieldsToSumArr){
            foreach ($fieldsToSumArr as $fld){
                if(isset($a->{$fld}) && is_numeric($a->{$fld})){
                    $summaryRow->{$fld} = ($summaryRow->{$fld} ?? 0) + round($a->{$fld}, $data->summaryDecimals[$fld] ?? 2);
                }
            }
        });
          
        // Добавяне на сумиращия ред
        $firstKey = key($data->listFields);
        $summaryRow->{$firstKey} = tr($data->summaryRowCaption);

        // Броят е на всички записи, не само на тези от текущата страница
        if (!empty($data->summaryRowShowCount)) {
            $summaryRow->{$firstKey} .= ' (' . core_Type::getByName('int')->toVerbal(countR($data->recs)) . ')';
        }
        $summaryRow->_isSummary = true;
        $summaryRow->ROW_ATTR['class'] = 'reportTableDataTotal';
        
        return $summaryRow;
    }


    /**
     * С колко знака се закръглят и показват полетата в сумиращия ред
     *
     * @param stdClass $rec
     * @param array $fieldsToSumArr
     *
     * @return array $res - [поле => брой знаци]
     */
    protected function getSummaryDecimals($rec, $fieldsToSumArr)
    {
        $res = array();
        if (!countR($fieldsToSumArr)) {

            return $res;
        }

        // Знаците трябва да са колкото на показаните редове, за да съвпада сборът с тях
        $decimalsArr = arr::make($this->summaryDecimals, true);
        $fieldset = $this->getTableFieldSet($rec);
        foreach ($fieldsToSumArr as $fld) {
            if (isset($decimalsArr[$fld])) {
                $res[$fld] = (int) $decimalsArr[$fld];
            } else {
                $res[$fld] = ($fieldset->getFieldType($fld, false) instanceof type_Int) ? 0 : 2;
            }
        }

        return $res;
    }


    /**
     * Сортира полетата на записите в указаната стойност
     * 
     * @param array $recs
     * @param null|string $sortFld
     * @param null|string $sortDirection
     * 
     * @return void
     */
    private function sortRecsByDirection(&$recs, $sortFld = null, $sortDirection = null)
    {
        if(!isset($sortFld) || !isset($sortDirection) || $sortDirection == 'none') return;

        $direction = $sortDirection == 'up' ? 'asc' : 'desc';

        try {
            arr::sortObjects($recs, $sortFld, $direction);
        } catch(core_exception_Expect $e){
            if(haveRole('debug')){
                core_Statuses::newStatus("Липсва поле за сортиране: {$sortFld}", 'warning');
            } else {
                reportException($e);
                core_Statuses::newStatus("Проблем при сортиране", 'warning');
            }
        }
    }
    
    
    /**
     * рендиране на таблицата
     * 
     * @param stdClass $rec
     * @param stdClass $data
     * @return core_ET $tpl
     */
    protected function renderTable($rec, &$data)
    {
        core_Debug::startTimer('RENDER_REPORT_TABLE');
        core_Debug::log('Редове за рендиране: ' . countR($data->recs ?? null));
        $tpl = new core_ET('');
        $customTpl = $this->getReportLayoutTpl($rec);

        // Подготовка на пейджъра
        $itemsPerPage = null;
        if (!(Mode::is('text', 'xhtml') || Mode::is('printing') || Mode::is('text', 'plain') || Mode::is('pdf') || isset($customTpl))) {
            setIfNot($itemsPerPage, $rec->listItemsPerPage ?? null, $this->listItemsPerPage);
            $data->Pager = cls::get('core_Pager', array('itemsPerPage' => $itemsPerPage));
            $data->Pager->setPageVar('frame2_Reports', $rec->id);
        }
        
        // Вербализиране само на нужните записи
        if (is_array($data->recs)) {
            
            // Добавяне на обобщаващия ред, ако е указано да се показва
            $summaryFields = arr::make($data->summaryListFields);
            $fieldsToSumArr = array_intersect($summaryFields, array_keys($data->listFields));
            $data->summaryDecimals = $this->getSummaryDecimals($rec, $fieldsToSumArr);
            $summaryRow = $this->getSummaryListRow($data, $fieldsToSumArr);
            
            // Ако е указано сортиране, сортират се записите, ако има сумарен ред той не участва в сортирането
            $sortDirection = Request::get("Sort{$rec->containerId}");
            $sortDirectionArr = !empty($sortDirection) ? explode('|', $sortDirection) : array();
            $sortFld = $sortDirectionArr[0] ?? null;
            $sortDirection = $sortDirectionArr[1] ?? null;

            // По заличените полета не се сортира, за да не се издава подредбата им
            $hiddenPriceFields = $this->getHiddenPriceFields($rec);
            if (isset($sortFld) && array_key_exists($sortFld, $hiddenPriceFields)) {
                $sortFld = null;
            }

            // Ако има поле за групиране, предварително се групират записите
            if (!empty($data->groupByField)) {
                $data->recs = $this->orderByGroupField($data->recs, $data->groupByField, $sortFld, $sortDirection,$data->subGroupFieldOrder);
            } else {
                $this->sortRecsByDirection($data->recs, $sortFld, $sortDirection);
            }
            
            // Добавяне на сумарния ред, ако има такъв към записите, за да участва в страницирането
            if(is_object($summaryRow)){
                $data->recs = array('_total' => $summaryRow) + $data->recs;
            }
            
            if (isset($data->Pager)) {
                $data->Pager->itemsCount = countR($data->recs);
            }
            
            foreach ($data->recs as $index => $dRec) {
                if (isset($data->Pager) && !$data->Pager->isOnPage()) continue;
                $isSummary = (($dRec->_isSummary ?? false) === true);
                $data->rows[$index] = !$isSummary ? $this->detailRecToVerbal($rec, $dRec) : $dRec;
                
                // Ако реда е обобщаващ вербализира се отделно, целите числа остават без десетични
                if($isSummary && countR($fieldsToSumArr)){
                    foreach ($fieldsToSumArr as $sumFld){
                        $SumType = core_Type::getByName("double(decimals={$data->summaryDecimals[$sumFld]})");
                        $data->rows[$index]->{$sumFld} = $SumType->toVerbal($dRec->{$sumFld});
                        $data->rows[$index]->{$sumFld} = ht::styleNumber($data->rows[$index]->{$sumFld}, $dRec->{$sumFld});
                    }
                }

                foreach ($hiddenPriceFields as $priceFld) {
                    if (isset($data->rows[$index]->{$priceFld}) && $data->rows[$index]->{$priceFld} !== '') {
                        $data->rows[$index]->{$priceFld} = doc_plg_HidePrices::getBuriedElement(Mode::is('text', 'plain'));
                    }
                }
            }
        }

        // Показване на тагове
        $fld = $this->getTableFieldSet($rec);
        if (core_Packs::isInstalled('uiext')) {
            if($this->showUiextRowLabelsIfExist($rec)){
                uiext_Labels::showLabels($this, 'frame2_Reports', $rec->id, $data->recs, $data->rows, $data->listFields, $this->hashField, 'Таг', $tpl, $fld);
            }
        }
        
        $filterFields = arr::make($this->filterEmptyListFields, true);
        $filterFields['_tagField'] = '_tagField';

        // Ако има поле за групиране
        if (isset($data->groupByField)) {
            $totalRow = $data->rows['_total'] ?? null;
            unset($data->rows['_total']);
            $found = false;
            
            // Групиране само ако има поне една стойност за групиране
            $groupByField = $data->groupByField;
            
            if (is_array($data->recs)) {
                array_walk($data->recs, function ($r) use ($groupByField, &$found) {
                    if (isset($r->{$groupByField})) {
                        $found = true;
                    }
                });
            }
            
            if ($found === true) {
                $this->groupRows($data->recs, $data->rows, $data->listFields, $data->groupByField, $data);
                $filterFields[$data->groupByField] = $data->groupByField;
            }
           
            if(is_object($totalRow)){
                $data->rows = array('_total' => $totalRow) + $data->rows;
            }
        }

        // Рендиране на кустом изгледа
        $customLayout = $this->renderCustomLayout($rec, $data);
        if($customLayout instanceof core_ET) {
            core_Debug::stopTimer('RENDER_REPORT_TABLE');

            return $customLayout;
        }

        // Филтриране на празните колони и рендиране на таблицата
        $table = cls::get('core_TableView', array('mvc' => $fld));
        $table->tableClass = 'listTable frame2Table ' . cls::getClassName($this);
        $data->listFields = core_TableView::filterEmptyColumns($data->rows, $data->listFields, implode(',', $filterFields));
        $tpl->append($table->get($data->rows, $data->listFields), 'TABLE');

        // Рендиране на пейджъра
        if (isset($data->Pager)) {
            $tpl->replace($data->Pager->getHtml(), 'PAGER_TOP');
            $tpl->replace($data->Pager->getHtml(), 'PAGER_BOTTOM');
        }

        core_Debug::stopTimer('RENDER_REPORT_TABLE');

        return $tpl;
    }


    /**
     * Записва показател за изпълнението на справката: брой, време и до MAX_SHOWN_STAT_IDS ид-та
     *
     * @author Ivelin Dimov <ivelin_pdimov@abv.bg>
     *
     * @param stdClass $data    - данните на справката
     * @param string   $key     - ключ на показателя от $statCaptions
     * @param float    $seconds - измереното време
     * @param int      $count   - броят
     * @param array    $ids     - ид-та, до които се отнася (напр. артикули)
     *
     * @return void
     */
    protected static function addReportStat(&$data, $key, $seconds, $count, $ids = array())
    {
        $seconds = round($seconds, 3);
        $msg = tr(static::$statCaptions[$key] ?? self::$commonStatCaptions[$key] ?? $key) . ": {$count}";
        if ($seconds > 0) {
            $msg .= " / {$seconds} " . tr('сек.');
        }

        // Изброяват се само първите, иначе при десетки хиляди се подува логът
        $shown = array_slice(array_values($ids), 0, static::MAX_SHOWN_STAT_IDS);
        if (countR($shown)) {
            $rest = countR($ids) - countR($shown);
            $msg .= ' (' . implode(', ', $shown) . ($rest > 0 ? ' ... +' . $rest : '') . ')';
        }

        static::setReportStat($data, $key, $msg);
    }


    /**
     * Добавя готов ред към диагностиката на справката
     *
     * Драйверът решава какво и как да пише - тук се пази само редът
     *
     * @param stdClass $data - данните на справката
     * @param string   $key  - ключ на реда
     * @param string   $msg  - готовият текст, може и с хтмл
     *
     * @return void
     */
    protected static function setReportStat(&$data, $key, $msg)
    {
        if (!is_object($data) || empty($msg)) return;

        if (!is_array($data->reportStatRows ?? null)) {
            $data->reportStatRows = array();
        }

        $data->reportStatRows[$key] = $msg;
    }


    /**
     * Добавя паметта и общото време и записва диагностиката като един ред в лога на справката
     *
     * @param stdClass|null $data      - данните на справката
     * @param float         $startedOn - началото на подготовката (microtime)
     * @param int           $count     - броят, показван при общото време
     *
     * @return void
     */
    protected function logReportStats(&$data, $startedOn, $count = 0)
    {
        static::addReportStat($data, 'memory', 0, round(memory_get_peak_usage(true) / 1048576));
        static::addReportStat($data, 'total', microtime(true) - $startedOn, $count);

        // Един ред, за да не изтласква предишните обновявания от 20-те реда на лога
        $statsMsg = $this->getReportStatsMsg($data, ', ');
        if (!empty($statsMsg)) {
            $this->logWhilePreparing($statsMsg);
        }
    }


    /**
     * Диагностиката на справката, събрана в един ред
     *
     * @param stdClass $data - данните на справката
     * @param string   $glue - разделител между редовете
     *
     * @return string|null
     */
    protected function getReportStatsMsg($data, $glue = ' &nbsp;|&nbsp; ')
    {
        $rows = (is_object($data) && is_array($data->reportStatRows ?? null)) ? $data->reportStatRows : array();

        return countR($rows) ? implode($glue, $rows) : null;
    }


    /**
     * Групиране и сортиране на резултатите по поле
     * 
     * @param array $recs
     * @param string $groupField
     * @param string|null $sortFld
     * @param string|null $sortDirection
     * @param string|null $subGroupFieldOrder
     * 
     * @return array $newRecs
     */
    private function orderByGroupField($recs, $groupField, $sortFld = null, $sortDirection = null, $subGroupFieldOrder = null)
    {
        core_Debug::startTimer('ORDER_BY_GROUP_FIELD');
        $newRecs = array();

        if ($recs) {
            $timeLimit = countR($recs) * 0.05;
            
            if ($timeLimit >= 30) {
                core_App::setTimeLimit($timeLimit);
            }
        }

        // Записите се разпределят по групи с едно обхождане - при обхождане на всички записи
        // за всеки запис времето расте квадратично и при няколко хиляди реда справката спира
        $groupedRecs = array();
        foreach ($recs as $i => $r) {
            $groupValue = $r->{$groupField} ?? null;
            if ($groupValue === null) {
                $groupValue = '';
            } elseif (!is_int($groupValue) && !is_string($groupValue)) {
                $groupValue = is_scalar($groupValue) ? (string) $groupValue : serialize($groupValue);
            }

            $groupedRecs[$groupValue][$i] = $r;
        }

        foreach ($groupedRecs as $groupedArr) {
            $this->sortRecsByDirection($groupedArr, $sortFld, $sortDirection);

            // Сортира се вътре във всяка група по втори показател $subGroupFieldOrder ако не е null
            if ($groupField && $subGroupFieldOrder){
                arr::sortObjects($groupedArr, $subGroupFieldOrder, 'asc');
            }

            $newRecs += $groupedArr;
        }

        core_Debug::stopTimer('ORDER_BY_GROUP_FIELD');

        return $newRecs;
    }
    
    
    /**
     * След рендиране на единичния изглед
     *
     * @param frame2_driver_Proto $Driver
     * @param embed_Manager       $Embedder
     * @param core_ET             $tpl
     * @param stdClass            $data
     */
    protected static function on_AfterRenderSingle(frame2_driver_Proto $Driver, embed_Manager $Embedder, &$tpl, $data)
    {
        uiext_Labels::enable($tpl);
    }
    
    
    /**
     * Групира записите по поле
     *
     * @param array $recs
     * @param array $rows
     * @param array $listFields
     */
    protected function groupRows($recs, &$rows, $listFields, $field, $data)
    {
        if (!countR($rows)) {
            
            return;
        }
        $columns = countR($listFields);
        
        $groups = array();
        foreach ($rows as $index => $row) {
            $groupId = $recs[$index]->{$field} ?? null;
            $groups[$groupId] = $row->{$field} ?? '';
        }
        
        $newRows = $rowAttr = array();
        $rowAttr['class'] = ' group-by-field-row';
        if(isset($this->groupByFieldClass)){
            $rowAttr['class'] .= " {$this->groupByFieldClass}";
        }
        foreach ($groups as $groupId => $groupVerbal) {
            if ($data->groupedFieldOnNewRow === true) {
                $groupVerbal = ($groupVerbal instanceof core_ET) ? $groupVerbal->getContent() : $groupVerbal;
                $groupVerbal = $this->getGroupedTr($columns, $groupId, $groupVerbal, $data);
                
                $newRows['|' . $groupId] = ht::createElement('tr', $rowAttr, $groupVerbal);
                $newRows['|' . $groupId]->removeBlocks();
                $newRows['|' . $groupId]->removePlaces();
            }
            
            $firstRow = true;
            
            // За всички записи
            foreach ($rows as $index => $row1) {
                $r = $recs[$index];
                if (($r->{$field} ?? null) == $groupId) {
                    if ($data->groupedFieldOnNewRow === true || ($data->groupedFieldOnNewRow === false && $firstRow !== true)) {
                        unset($rows[$index]->{$field});
                    }
                    
                    if (is_object($rows[$index])) {
                        $newRows[$index] = clone $rows[$index];
                        
                        // Веднъж групирано, премахваме записа от старите записи
                        unset($rows[$index]);
                    }
                    
                    $firstRow = false;
                }
            }
        }
        
        $rows = $newRows;
    }
    
    
    /**
     * Подготовка на реда за групиране
     *
     * @param int      $columnsCount - брой колони
     * @param string   $groupValue   - невербалното име на групата
     * @param mixed   $groupVerbal  - вербалното име на групата
     * @param stdClass $data         - датата
     *
     * @return string - съдържанието на групиращия ред
     */
    protected function getGroupedTr($columnsCount, $groupValue, $groupVerbal, &$data)
    {
        $groupVerbal = "<td style='padding-top:9px;padding-left:5px;' colspan='{$columnsCount}'><b>" . $groupVerbal . '</b></td>';
        
        return $groupVerbal;
    }
    
    
    /**
     * Връща полетата за експортиране във csv
     *
     * @param stdClass $rec
     *
     * @return core_FieldSet $fld
     */
    public function getCsvExportFieldset($rec)
    {
        $fld = $this->getTableFieldSet($rec, true);
        
        return $fld;
    }
    
    
    /**
     * Добавя бутони за сортиране на поле от таблицата
     * 
     * @param string $sortUrlParam
     * @param string $fieldName
     * @param string $fieldCaption
     * @param core_Type $type
     * @return string $fieldCaption
     */
    private function addSortingBtnsToField($sortUrlParam, $fieldName, $fieldCaption, $type)
    {
        $direction = Request::get($sortUrlParam);
        $directionArr = (!empty($direction)) ? explode('|', $direction) : null;

        // Подготовка на бутоните за сортиране
        $isNumeric = ($type instanceof type_Int) || ($type instanceof type_Double) || ($type instanceof type_Date);
        if ($isNumeric) {
            $sort = "{$fieldName}|down";
        } else {
            $sort = "{$fieldName}|up";
        }

        $img = 'img/icon_sort.gif';
        if(is_array($directionArr)){
            if($directionArr[0] == $fieldName){
                $img = ($directionArr[1] == 'up') ? 'img/icon_sort_up.gif' : (($directionArr[1] == 'down') ? 'img/icon_sort_down.gif' : $img);
                if($isNumeric){
                    $sort = ($directionArr[1] == 'up') ? "{$fieldName}|none" : (($directionArr[1] == 'down') ? "{$fieldName}|up" : "{$fieldName}|down");
                } else {
                    $sort = ($directionArr[1] == 'up') ? "{$fieldName}|down" : (($directionArr[1] == 'down') ? "{$fieldName}|none" : "{$fieldName}|up");
                }
            }
        }
        
        $currUrl = getCurrentUrl();
        $currUrl[$sortUrlParam] = $sort;
        $href = ht::escapeAttr(toUrl($currUrl));
        
        // Добавя се на кепшъна бутони за сортиране
        $captionArr = explode('->', $fieldCaption);
        $startCapttion = (countR($captionArr) == 2) ? "{$captionArr[0]}->" : "";
        $midCapttion = (countR($captionArr) == 2) ? $captionArr[1] : $captionArr[0];
        
        $fieldCaption = "{$startCapttion}|*<div class='rowtools'><div class='l'>|{$midCapttion}|*</div><a class='r' href='{$href}' ><img  src=" . sbf($img) .
        " width='16' height='16' alt='sort' class='sortBtn'></a></div>";
        
        return $fieldCaption;
    }
    
    
    /**
     * Взима полетата, които ще се показват в листовия изглед на данните
     *
     * @param stdClass $rec    - запис на справката
     * @param bool     $export - таблицата за експорт ли е
     *
     * @return array $da$listFieldsta - полетата за листовия изглед
     */
    protected function getListFields($rec, $export = false)
    {
        $listFields = array();
        $sortUrlParam = "Sort{$rec->containerId}";
        $listFieldsToSort = arr::make($this->sortableListFields, true);
        $listFieldsToSort = array_diff_key($listFieldsToSort, $this->getHiddenPriceFields($rec));
        
        $fieldset = $this->getTableFieldSet($rec, $export);
        $fields = $fieldset->selectFields();
        
        foreach ($fields as $name => $fld) {
            // Ако полето ще се сортира, добавя се функционалност за сортиране
            if(array_key_exists($name, $listFieldsToSort)) {
                $fld->caption = $this->addSortingBtnsToField($sortUrlParam, $name, $fld->caption, $fld->type);
            }
            $listFields[$name] = $fld->caption;
        }
        
        return $listFields;
    }
    
    
    /**
     * Връща редовете на CSV файл-а
     *
     * @param stdClass       $rec         - запис
     * @param core_BaseClass $ExportClass - клас за експорт (@see export_ExportTypeIntf)
     *
     * @return array $recs                - записите за експорт
     */
    public function getExportRecs($rec, $ExportClass)
    {
        expect(cls::haveInterface('export_ExportTypeIntf', $ExportClass));
        $recsToExport = $this->getRecsForExport($rec, $ExportClass);
        
        $recs = array();
        $hiddenPriceFields = $this->getHiddenPriceFields($rec);
        if (is_array($recsToExport)) {
            foreach ($recsToExport as $dRec) {
                $exportRec = $this->getExportRec($rec, $dRec, $ExportClass);
                if (countR($hiddenPriceFields) && is_object($exportRec)) {
                    $exportRec = clone $exportRec;
                    foreach ($hiddenPriceFields as $priceFld) {
                        unset($exportRec->{$priceFld});
                    }
                }
                $recs[] = $exportRec;
            }
        }
        
        return $recs;
    }


    /**
     * Може ли текущият потребител да вижда цените/сумите в справката
     *
     * @param stdClass $rec - запис на справката
     *
     * @return bool
     */
    public function canSeePriceFields($rec)
    {
        // Кешира се, защото някои справки проверяват и при вербализирането на всеки ред
        $key = ($rec->id ?? '') . '|' . core_Users::getCurrent('id', false);
        if (!array_key_exists($key, $this->canSeePriceFieldsCache)) {
            $this->canSeePriceFieldsCache[$key] = doc_plg_HidePrices::canSeePriceFields('frame2_Reports', $rec);
        }

        return $this->canSeePriceFieldsCache[$key];
    }


    /**
     * Ценовите полета от таблицата, които да се заличат за текущия потребител
     *
     * @param stdClass $rec - запис на справката
     *
     * @return array
     */
    protected function getHiddenPriceFields($rec)
    {
        $priceFields = arr::make($this->priceListFields, true);
        if (!countR($priceFields) || $this->canSeePriceFields($rec)) {

            return array();
        }

        return $priceFields;
    }
    
    
    /**
     * Връща редовете, които ще се експортират от справката
     *
     * @param stdClass       $rec         - запис
     * @param core_BaseClass $ExportClass - клас за експорт (@see export_ExportTypeIntf)
     *
     * @return array                      - записите за експорт
     */
    protected function getRecsForExport($rec, $ExportClass)
    {
        return $rec->data->recs;
    }
    
    
    /**
     * Подготовка на реда за експорт във CSV
     *
     * @param stdClass       $rec
     * @param stdClass       $dRec
     * @param core_BaseClass $ExportClass - клас за експорт (@see export_ExportTypeIntf)
     *
     * @return stdClass
     */
    public function getExportRec_($rec, $dRec, $ExportClass)
    {
        return $dRec;
    }
    
    
    /**
     * Кои полета да се следят при обновяване, за да се бие нотификация
     *
     * @param stdClass       $rec
     *
     * @return string
     */
    public function getNewFieldsToCheckOnRefresh($rec)
    {
        return $this->newFieldsToCheck;
    }
    
    
    /**
     * Да се изпраща ли нова нотификация на споделените потребители, при опресняване на отчета
     *
     * @param stdClass $rec
     *
     * @return bool $res
     */
    public function canSendNotificationOnRefresh($rec)
    {
        // Намира се последните две версии
        $query = frame2_ReportVersions::getQuery();
        $query->where("#reportId = {$rec->id}");
        $query->orderBy('id', 'DESC');
        $query->limit(2);
        
        // Маха се последната
        $all = $query->fetchAll();
        unset($all[key($all)]);
        
        // Ако няма предпоследна, бие се нотификация
        if (!countR($all)) {
            
            return true;
        }
        
        // Комбинацията при промяна на кои полета ще се следи
        $newFieldsToCheck = $this->getNewFieldsToCheckOnRefresh($rec);
        if (empty($newFieldsToCheck)) {
            
            return false;
        }
        
        $oldRec = $all[key($all)]->oldRec;
        $newValuesToCheck = $oldValuesToCheck = array();
        
        // Извличане на стойностите за следене от текущата версия
        if (is_array($rec->data->recs ?? null)) {
            $newValuesToCheck = static::extractFieldsFromArr($rec->data->recs, $newFieldsToCheck);
        }
        
        // Извличане на стойностите за следене от предишната версия (при грешка в нея данните са текст)
        if (is_array($oldRec->data->recs ?? null)) {
            $oldValuesToCheck = static::extractFieldsFromArr($oldRec->data->recs, $newFieldsToCheck);
        }
       
        // Ако има промяна в следената комбинация от полета, да се бие нотификация
        $diff = array_diff_key($newValuesToCheck, $oldValuesToCheck);
        $res = (is_array($diff) && countR($diff));
        
        return $res;
    }
    
    
    /**
     * Помощна ф-я за извличане на желаните полета от масив
     * 
     * @param mixed $arr
     * @param mixed $fieldsToCheck
     * 
     * @return array $result
     */
    protected static function extractFieldsFromArr($arr, $fieldsToCheck)
    {
        $fieldsToCheckArr = arr::make($fieldsToCheck, true);
        $result = array_values(array_map(function ($obj) use ($fieldsToCheckArr) {
            $value = array();
            foreach ($fieldsToCheckArr as $fld){
                $value[] = is_object($obj) ? ($obj->{$fld} ?? '') : ($obj[$fld] ?? '');
            }
            return implode('|', $value);
        }, $arr));
        
        $result = array_combine($result, $result);
        
        return is_array($result) ? $result : array();
    }
    
    
    /**
     * След полетата за добавяне
     *
     * @param frame2_driver_Proto $Driver   - драйвер
     * @param embed_Manager       $Embedder - ембедър
     * @param core_Fieldset       $fieldset - форма
     */
    protected static function on_AfterAddFields(frame2_driver_Proto $Driver, embed_Manager $Embedder, core_Fieldset &$fieldset)
    {
        $fieldset->FLD('listItemsPerPage', "int(min=10,max={$Driver->maxListItemsPerPage})", "caption=Други настройки->Елементи на страница,after=changeFields,autohide,placeholder={$Driver->listItemsPerPage}");
    }
    
    
    /**
     * След подготовка на тулбара на единичен изглед.
     *
     * @param frame2_driver_Proto $Driver   - драйвер
     * @param embed_Manager       $Embedder - ембедър
     * @param core_ET             $tpl      - шаблон
     * @param stdClass            $data     - данни
     */
    protected static function on_BeforeRenderSingleToolbar(frame2_driver_Proto $Driver, embed_Manager $Embedder, &$tpl, &$data)
    {
        if ($Driver->enableChartTab === false) return;
        
        // Ако е избран таба с графиката да се предава в урл-то на бутона за принтиране
        $frameTab = Request::get('frameTab');
        if ($frameTab == "chart{$data->rec->containerId}"){
            $printId = plg_Printing::getPrintBtnId($Embedder, $data->rec->id);
            if ($data->toolbar->haveButton($printId)){
                $data->toolbar->setUrlParam($printId, 'frameTab', $frameTab);
            }
        }
    }


    /**
     * Да се показват ли разширените тагове на редовете на справката
     *
     * @param stdClass $rec
     * @return bool
     */
    protected function showUiextRowLabelsIfExist($rec)
    {
        return true;
    }


    /**
     * Връща хеш полетата за таговете от редовете
     *
     * @param stdClass $rec
     * @return string
     */
    public function getUiextLabelHashFields($rec)
    {
        return $this->hashField;
    }


    /**
     * Връща шаблона за отчета
     *
     * @param stdClass $rec
     * @return core_ET|null
     */
    protected function getReportLayoutTpl($rec)
    {
        return null;
    }


    /**
     * Рендиране на частен изглед на таблицата
     *
     * @param stdClass $rec
     * @param stdClass$data
     * @return core_ET|null
     */
    protected function renderCustomLayout($rec, $data)
    {
        $tpl = $this->getReportLayoutTpl($rec);
        if(!($tpl instanceof core_ET)) return null;

        if (isset($data->row)) {
            $tpl->placeObject($data->row);
        }

        foreach ($data->rows as $row){
            if($row instanceof core_ET){
                try{
                    $block = clone $tpl->getBlock('DETAIL_GROUP_ROW');
                    $groupContent = strip_tags($row->getContent());
                    $block->append($groupContent, 'DETAIL_GROUP_ROW');
                } catch(core_exception_Expect $e){
                    continue;
                }
            } else {
                $block = clone $tpl->getBlock('DETAIL_ROW');
                $block->placeObject($row);
            }

            $block->removeBlocksAndPlaces();
            $tpl->append($block, 'DETAIL_BLOCK');
        }

        return $tpl;
    }


    /**
     * Кои записи ще се показват в таблицата
     *
     * @param stdClass $rec
     * @param stdClass $data
     *
     * @return array
     */
    abstract protected function prepareRecs($rec, &$data = null);
    
    
    /**
     * Вербализиране на редовете, които ще се показват на текущата страница в отчета
     *
     * @param stdClass $rec  - записа
     * @param stdClass $dRec - чистия запис
     *
     * @return stdClass $row - вербалния запис
     */
    abstract protected function detailRecToVerbal($rec, &$dRec);
    
    
    /**
     * Връща фийлдсета на таблицата, която ще се рендира
     *
     * @param stdClass $rec    - записа
     * @param bool     $export - таблицата за експорт ли е
     *
     * @return core_FieldSet - полетата
     */
    abstract protected function getTableFieldSet($rec, $export = false);
}
