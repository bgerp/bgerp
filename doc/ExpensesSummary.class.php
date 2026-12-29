<?php 

/**
 * История на използванията на разходните пера
 *
 * @category  bgerp
 * @package   doc
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class doc_ExpensesSummary extends core_Manager
{
    /**
     * Заглавие
     */
    public $title = 'История на разходните пера';
    
    
    /**
     * Кой има право да го променя?
     */
    public $canEdit = 'no_one';
    
    
    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'no_one';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'debug';
    
    
    /**
     * Кой има право да изтрива?
     */
    public $canDelete = 'no_one';
    
    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('containerId', 'key(mvc=doc_Containers)', 'caption = Контейнер');
        $this->FLD('count', 'int', 'notNull,value=0,caption=Брой');
        
        $this->setDbUnique('containerId');
    }
    
    
    /**
     * Връща броя разходи към документа
     *
     * @param int $containerId - ид на контейнера
     *
     * @return string $html - броя документи
     */
    public static function getSummary($containerId)
    {
        $html = '';
        $expenseCount = self::fetchField("#containerId = {$containerId}", 'count');

        if (isset($expenseCount)) {
            $count = cls::get('type_Int')->toVerbal($expenseCount);
            $actionVerbal = tr('разходи');
            $actionTitle = 'Показване на разходите към документа';
            $document = doc_Containers::getDocument($containerId);
            $linkArr = array();
            if (haveRole('ceo, acc, purchase, sales') && $document->haveRightFor('single')) {
                $linkArr = array($document->getInstance(), 'single', $document->that, 'Sid' => $containerId);
            }
            $link = ht::createLink("<b>{$count}</b><span>{$actionVerbal}</span>", $linkArr, false, array('title' => $actionTitle));
            
            $html .= "<li class=\"action expenseSummary\">{$link}</li>";
        }
        
        return $html;
    }
    
    
    /**
     * Подготвяме показването на разходите към документа
     *
     * @param stdClass $data
     *
     * @return void
     */
    public function prepareExpenses(&$data)
    {
        // Вземаме cid от URL' то
        $cid = Request::get('Sid', 'int');
        $masterRec = $data->masterData->rec;
        $rec = self::fetch("#containerId = {$masterRec->containerId}");
        
        $render = true;
        if ($masterRec->containerId != $cid) {
            $render = false;
        } elseif (!haveRole('ceo, acc, purchase, sales')) {
            $render = false;
        } elseif (!$rec) {
            $render = false;
        }
        
        // Ако не листваме данните за съответния контейнер
        if ($render === false) {
            $data->renderExpenses = false;
            
            return;
        }
        
        // Ако има записи вербализираме ги
        $itemRec = acc_Items::fetchItem($data->masterMvc, $masterRec->id);
        $data->rows = array();
        $data->recs = self::updateSummary($rec->containerId, $itemRec);

        if (is_array($data->recs)) {
            $count = 1;
            foreach ($data->recs as $index => $r) {
                if($r->type == 'allocated'){
                    $r->count = $count;
                    $count++;
                }

                $r->amount = deals_Helper::getSmartBaseCurrency($r->amount, $r->valior, null, true);
                $data->rows[$index] = $this->getVerbalRow($r);
            }
        }
        
        if ($itemRec->state == 'closed') {
            $data->isClosed = tr('Перото е затворено');
        }
    }
    
    
    /**
     * Вербализира записа за разхода
     *
     * @param stdClass $rec
     *
     * @return stdClass $row
     */
    private function getVerbalRow($rec)
    {
        $row = new stdClass();
        if(isset($rec->count)){
            $row->count = core_Type::getByName('int')->toVerbal($rec->count);
        }
        if (isset($rec->docId)) {
            $row->docId = cls::get($rec->docType)->getLink($rec->docId, 0);
        }
        
        if ($rec->accId) {
            $accSysId = acc_Accounts::fetchField($rec->accId, 'systemId');
            $productPosition = acc_Lists::getPosition($accSysId, 'cat_ProductAccRegIntf');
            if (isset($rec->{"item{$productPosition}Id"})) {
                $row->item2Id = acc_Items::getVerbal($rec->{"item{$productPosition}Id"}, 'titleLink');
            } else {
                $row->item2Id = tr('Не отнесени');
            }
        } else {
            $row->item2Id = tr('Не отнесени');
        }
        
        $row->ROW_ATTR['class'] = ($rec->type == 'corrected') ? 'state-closed' : 'state-active';
        
        // Вербализиране на числата
        foreach (array('quantity', 'amount') as $fld) {
            $Double = cls::get('type_Double');
            $row->{$fld} = $Double->toVerbal($rec->{$fld});
        }
        
        $row->valior = cls::get('type_Date')->toVerbal($rec->valior);
        
        if ($rec->type == 'corrected') {
            if (($rec->notDistributed ?? null) !== true) {
                unset($row->docId, $row->valior);
            }
            
            $storePosition = acc_Lists::getPosition($accSysId, 'store_AccRegIntf');
            if (isset($rec->{"item{$storePosition}Id"})) {
                $item1 = acc_Items::getVerbal($rec->{"item{$storePosition}Id"}, 'titleLink');
                $row->item2Id = "<b>{$row->item2Id}</b>";
                $row->item2Id .= tr("|* |в склад|* <b>{$item1}</b>");
            }
            
            if (($rec->notDistributed ?? null) !== true) {
                $row->item2Id = tr('за') . " {$row->item2Id}";
            }
            
            $row->item2Id = "<div class='small'>{$row->item2Id}<div>";
        }
        
        return $row;
    }
    
    
    /**
     * Рендиране на разходите
     *
     * @param stdClass $data
     *
     * @return void|core_ET
     */
    public function renderExpenses($data)
    {
        if (($data->renderExpenses ?? null) === false) {
            
            return;
        }
        
        $tpl = new core_ET('');
        $FieldSet = new core_FieldSet();
        $FieldSet->FLD('quantity', 'double');
        $FieldSet->FLD('amount', 'double(minDecimals=2)');
        
        $table = cls::get('core_TableView', array('mvc' => $FieldSet));
        $total = 0;
        
        // Подравняване на числата
        plg_AlignDecimals2::alignDecimals($FieldSet, $data->recs, $data->rows);
        
        // Ако има отрицателни числа се оцветяват в червено
        if (is_array($data->recs)) {
            foreach ($data->recs as $index => $rec) {
                if ($rec->type == 'allocated') {
                    $total += $rec->amount;
                }
                
                foreach (array('quantity', 'amount') as $fld) {
                    if ($rec->type == 'corrected') {
                        $data->rows[$index]->{$fld} = "<small>{$data->rows[$index]->{$fld}}</small>";
                    }
                    
                    if ($rec->{$fld} < 0) {
                        $data->rows[$index]->{$fld} = "<span class='red'>{$data->rows[$index]->{$fld}}</span>";
                    }
                }
            }
        }
        
        $currencyCode = acc_Periods::getBaseCurrencyCode();
        
        // Рендиране на таблицата
        $tableHtml = $table->get($data->rows, "count=№,valior=Вальор,item2Id=Артикул,docId=Документ,quantity=Количество,amount=Сума|* <small>({$currencyCode}</small>)");
        
        if (countR($data->rows)) {
            $total = core_Type::getByName('double(decimals=2)')->toVerbal($total);
            $afterRow = "<tr style='background-color:#eee'><td colspan=5 style='text-align:right'><b>" . tr('Общо') . "</b></td><td style='text-align:right'><b>{$total}</b></td></tr>";
            $tableHtml->append($afterRow, 'ROW_AFTER');
        }
        
        if (isset($data->isClosed)) {
            $nTpl = new core_ET("<div class='red' style='margin-bottom:5px'>{$data->isClosed}</div>");
            $tableHtml->prepend($nTpl);
        }
        
        $tpl->append($tableHtml);
        
        return $tpl;
    }
    
    
    /**
     * Обновява кеша на направените разходи към документа
     *
     * @param int   $containerId - ид на контейнера
     * @param mixed $itemRec     - запис или ид на перото
     * @param bool  $saveCount   - да се записвали бройката в модела
     *
     * @return array
     */
    public static function updateSummary($containerId, $itemRec, $saveCount = false)
    {
        $itemRec = acc_Items::fetchRec($itemRec);

        // Кой запис отговаря на контейнера
        $rec = self::fetch("#containerId = {$containerId}");
        if (!$rec) {
            $rec = (object) array('containerId' => $containerId);
            self::save($rec);
        }

        $res = $recs = $allocated = array();

        // Извличаме от журнала направените записи за разхода
        $entries = acc_Journal::getEntries($itemRec);
        $accId = acc_Accounts::getRecBySystemId('60201')->id;

        $sysIds = array('701', '703', '321', '60201');
        foreach ($sysIds as &$sysId) {
            $sysId = acc_Accounts::fetchField("#systemId = {$sysId}");
        }

        if (is_array($entries)) {
            foreach ($entries as $ent) {
                $add = false;

                // Редът, който само вади разпределения разход от средната цена, не е нов разход
                if ($ent->debitAccId == $accId && $ent->creditAccId == $accId && $ent->debitItem1 == $ent->creditItem1 && $ent->debitItem2 == $ent->creditItem2) {
                    continue;
                }

                if ($ent->debitItem1 == $itemRec->id && $ent->debitAccId == $accId) {
                    $add = true;
                    $arr = &$recs;
                    $type = 'allocated';
                    $side = 'debit';
                } elseif ($ent->creditItem1 == $itemRec->id && $ent->creditAccId == $accId) {
                    $add = true;
                    $arr = &$allocated;
                    $side = 'credit';
                    $type = 'corrected';
                    if (!in_array($ent->debitAccId, $sysIds)) {
                        continue;
                    }
                }

                // Извличане на нужните записи
                if ($add === true) {
                    $index = $ent->docType . '|' . $ent->docId . '|' . $ent->{"{$side}AccId"} . '|' . $ent->{"{$side}Item1"} . '|' . $ent->{"{$side}Item2"} . '|' . $ent->{"{$side}Item3"};
                    $r = (object) array('docType' => $ent->docType,
                        'docId' => $ent->docId,
                        'accId' => $ent->{'debitAccId'},
                        'item1Id' => $ent->{'debitItem1'},
                        'item2Id' => $ent->{'debitItem2'},
                        'item3Id' => $ent->{'debitItem3'},
                        'index' => $index,
                        'valior' => $ent->valior,
                        'quantity' => ($type == 'corrected') ? $ent->{'creditQuantity'} : $ent->{'debitQuantity'},
                        'type' => $type,
                        'amount' => $ent->amount,);

                    if (is_null($r->amount)) {
                        $r->amount = 0;
                    }

                    $arr[] = $r;
                }
            }
        }

        arr::sortObjects($recs, 'valior', 'ASC');

        $rec->count =0;
        $notDistributed = $allocated;

        foreach ($recs as $rec1) {
            $index = $rec1->index;
            $res[] = $rec1;

            // Отделяне на тези записи, които съдържат текущия маркер, запазвайки ключовете
            $foundArr = array_filter($allocated, function ($e) use ($index) {
                return $e->index == $index;
            });

            // Ако има и коригиращи записи, добавят се след тях
            if (count($foundArr)) {
                $foundClone = array();
                // Преразпределяне на сумата спрямо тази, която е разпределена (не искаме усреднената сума)
                foreach ($foundArr as $key => $f1) {
                    $f2 = clone $f1;
                    if (empty($f1->quantity) && !empty($f1->amount)) {
                        // Редът е с точна сума - количеството е делът ѝ от разхода
                        $f2->quantity = !empty($rec1->amount) ? $rec1->quantity * $f1->amount / $rec1->amount : 0;
                    } else {
                        $f2->amount = ($rec1->quantity) ? $rec1->amount * $f1->quantity / $rec1->quantity : $rec1->amount * $f1->quantity;
                    }
                    $foundClone[] = $f2;

                    // Премахване на разпределения запис от $notDistributed
                    unset($notDistributed[$key]);
                }

                $res = array_merge($res, $foundClone);
            }
        }

        // Ако има останали неразпределени добавят се най-отдолу
        if (countR($notDistributed)) {
            $res[] = (object) array('type' => 'allocated');
            foreach ($notDistributed as &$nRec) {
                $nRec->notDistributed = true;
            }
            $res = array_merge($res, $notDistributed);
        }

        $rec->count = 0;
        array_walk($recs, function($r) use (&$rec) {
            if($r->type == 'allocated'){
                $rec->count += ($r->quantity < 0) ? -1 : 1;
            }
        });

        if ($saveCount === true) {

            // Кеширане на данните и бройката за контейнера
            self::save($rec, 'count');
        }

      //  bp($res);
        return $res;
    }
    
    
    /**
     * Изпълнява се след създаване на нов запис
     */
    public static function on_AfterCreate($mvc, $rec)
    {
        $document = doc_Containers::getDocument($rec->containerId);
        $document->invoke('AfterForceCostObject', array($document->fetch()));
    }
}
