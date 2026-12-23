<?php


/**
 * Модел за "Зони"
 *
 *
 * @category  bgerp
 * @package   rack
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class rack_Zones extends core_Master
{
    /**
     * Заглавие
     */
    public $title = 'Зони';


    /**
     * Единично заглавие
     */
    public $singleTitle = 'Зона';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'rack_Wrapper,plg_Sorting,plg_Created,plg_State2,plg_RowTools2,plg_RefreshRows,plg_Printing,plg_SaveAndNew';


    /**
     * Кой може да добавя?
     */
    public $canAdd = 'ceo,rackMaster';


    /**
     * Кой може да редактира?
     */
    public $canEdit = 'ceo,rackMaster';


    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'ceo,rack';


    /**
     * Кой може да го изтрие?
     */
    public $canDelete = 'ceo,rackMaster';


    /**
     * Кой може да генерира нагласяния?
     */
    public $canOrderpickup = 'ceo,rack';


    /**
     * Кой може да прави диагностична проверка на зона?
     */
    public $canCheckzone = 'ceo,rackMaster';


    /**
     * Кой може аварийно да освобождава количества без движение от зона?
     */
    public $canReleaseorphaned = 'ceo,rackMaster';


    /**
     * Работен кеш
     */
    protected static $movementCache = array();


    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ceo,rackSee';


    /**
     * Полета в листовия изглед
     */
    public $listFields = 'num=Зона,containerId,defaultUserId,readiness,folderId=Папка,lineId=Линия,isUsed=Използвана,pendingHtml=@';


    /**
     * Кои полета от листовия изглед да се скриват ако няма записи в тях
     *
     * @var string
     */
    public $hideListFieldsIfEmpty = 'pendingHtml,folderId,lineId';


    /**
     * Детайла, на модела
     */
    public $details = 'rack_ZoneDetails';


    /**
     * Кой може да селектира документа
     */
    public $canSelectdocument = 'ceo,rackZoneSelect';


    /**
     * Кой може ръчно да премахва документ от зона
     */
    public $canManualclearzone = 'ceo,rackZoneSelect';


    /**
     * Кой може да променя състоянието
     */
    public $canChangestate = 'ceo,rackMaster';


    /**
     * Кой може да премахва докумнета от зоната
     */
    public $canRemovedocument = 'ceo,rack';


    /**
     * Файл с шаблон за единичен изглед на статия
     */
    public $singleLayoutFile = 'rack/tpl/SingleLayoutZone.shtml';


    /**
     * Хипервръзка на даденото поле и поставяне на икона за индивидуален изглед пред него
     */
    public $rowToolsSingleField = 'num';


    /**
     * На колко време да се рефрешва лист изгледа
     */
    public $refreshRowsTime = 7000;


    /**
     * Хешът за обновяване не зависи от съдържанието - plg_RefreshRows го сверява преди рендирането
     */
    public $refreshRowsHashWithoutContent = true;


    /**
     * Шаблон за реда в листовия изглед
     */
    public $tableRowTpl = "[#ROW#][#ADD_ROWS#]\n";


    /**
     * Кои линии да се обновят на шътдаун
     */
    protected $syncLinesOnShutdown = array();


    /**
     * Работен кеш
     */
    protected static $cache = array();


    /**
     * Работен кеш
     */
    protected static $cachedRacksByGroup = array();


    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('num', 'int(max=99999)', 'caption=Номер,mandatory,focus');
        $this->FLD('color', 'color_Type', 'caption=Цвят,remember');
        $this->FLD('description', 'text(rows=2)', 'caption=Описание');
        $this->FLD('storeId', 'key(mvc=store_Stores,select=name,allowEmpty)', 'caption=Склад,mandatory,remember,input=hidden');
        $this->FLD('containerId', 'key(mvc=doc_Containers)', 'caption=Документ,input=none');
        $this->FLD('defaultUserId', 'key(mvc=core_Users,select=nick)', 'caption=Изпълнител,input=none');
        $this->FLD('readiness', 'percent', 'caption=Готовност,input=none');
        $this->FLD('groupId', 'key(mvc=rack_ZoneGroups,select=name,allowEmpty)', 'caption=Група,placeholder=Без групиране,remember');
        $this->FLD('isUsed', 'enum(no=Не,yes=Да)', 'caption=Използваба,input=none,notNull,value=yes');

        $this->setDbUnique('num,storeId');
        $this->setDbIndex('storeId');
        $this->setDbIndex('containerId');
        $this->setDbIndex('groupId');
    }


    /**
     * След като е готово вербалното представяне
     */
    public static function on_AfterGetVerbal($mvc, &$num, $rec, $part)
    {
        if ($part == 'num') {
            $num = "Z-{$rec->num}";
        } elseif($part == 'readiness'){
            if(empty($rec->readiness)){
                $num = core_Type::getByName('percent')->toVerbal(0);
            }
        }
    }
    
    
    /**
     * Маха .00 / ,00 от вербализиран процент (100.00% -> 100%)
     */
    public static function smartPercentVerbal($verbal)
    {
        if (!isset($verbal) || $verbal === '') return $verbal;

        // 100.00% / 100,00% / 100.00 % / 100,00 %
        $verbal = preg_replace('/(\d+)([.,]00)(\s*%)/u', '$1$3', $verbal);

        return $verbal;
    }


    /**
     * Изпълнява се преди преобразуването към вербални стойности на полетата на записа
     */
    protected static function on_BeforeRecToVerbal($mvc, $row, $rec, $fields = array())
    {
        $isTerminal = Request::get('terminal', 'int');
        if($isTerminal){
            Mode::push('noToolbar', true);
        }
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        $isTerminal = Request::get('terminal', 'int');
        if($isTerminal && Mode::is('noToolbar')){
            Mode::pop('noToolbar');
        }
        $row->storeId = store_Stores::getHyperlink($rec->storeId, true);
        if (isset($rec->containerId)) {
            $Document = doc_Containers::getDocument($rec->containerId);
            if($isTerminal){
                $singleUrl = $Document->getSingleUrlArray();
                $row->containerId = ht::createLink("#{$Document->abbr}{$Document->that}", $singleUrl);
            } else {
                if(!Mode::is('printing')) {
                    $row->containerId = $Document->getLink(0);
                } else {
                    $row->containerId = $Document->getHandle();
                }
            }

            if(!Mode::is('printing')){
                $row->containerId = "<span class='document-handler state-{$Document->fetchField('state')}'>{$row->containerId}</span>";
            }
        }

        if($isTerminal) {
            $row->ROW_ATTR['class'] = ($row->ROW_ATTR['class'] ?? '') . " rack-zone-head";
        }

        if (isset($rec->containerId)) {
            $document = doc_Containers::getDocument($rec->containerId);
            $documentRec = $document->fetch();
            if($isTerminal) {
                $row->folderId = doc_Folders::getTitleById($documentRec->folderId);
            } else {
                $row->folderId = doc_Folders::getFolderTitle($documentRec->folderId);
            }

            if (isset($documentRec->{$document->lineFieldName})) {
                $lineAttr = array();
                if($isTerminal) {
                    $lineAttr = array('ef_icon' => false);
                }
                $lineState = trans_Lines::fetchField($documentRec->{$document->lineFieldName}, 'state');
                $row->lineId = trans_Lines::getLink($documentRec->{$document->lineFieldName}, 0, $lineAttr);
                $row->lineId = "<span class='document-handler state-{$lineState}'>{$row->lineId}</span>";
            }
        }

        $readiness = isset($rec->readiness) ? $row->readiness : 'none';
        $row->readiness = "<div class='block-readiness'>{$readiness}</div>";
        
        if (isset($row->readiness)) {
            $row->readiness = self::smartPercentVerbal($row->readiness);
        }

        $row->num = $mvc->getHyperlink($rec->id);
        if (isset($fields['-list'])) {
            $rec->_isSingle = false;

            if($isTerminal) {
                $additional = Request::get('additional', 'varchar');

                core_Debug::startTimer("GET_MOVEMENTS_{$rec->id}");
                $pendingHtml = rack_ZoneDetails::renderInlineDetail($rec, $mvc, $additional);
                $pendingHtml->prepend("<div id=zone_movements_{$rec->id}>");
                $pendingHtml->append("</div>");
                core_Debug::stopTimer("GET_MOVEMENTS_{$rec->id}");
                if (!empty($pendingHtml)) {
                    $row->pendingHtml = $pendingHtml;
                }
            }

            if ($mvc->haveRightFor('removedocument', $rec->id)) {
                core_RowToolbar::createIfNotExists($row->_rowTools);
                $row->_rowTools->addLink('Премахване', array($mvc, 'removeDocument', $rec->id, 'ret_url' => true), "id=remove{$rec->id},ef_icon=img/16/gray-close.png,title=Премахване на документа от зоната,warning=Наистина ли искате да премахнете документа и свързаните движения|*?");
            }

            $terminalLink = ($isTerminal) ? 'single' : 'terminal';
            $num = rack_Zones::getDisplayZone($rec->id, true, $terminalLink);             
            $row->num = ht::createElement("div", array('id' => "zone{$rec->id}"), $num, true);
        }

        if (isset($fields['-single'])) {
            $row->num = rack_Zones::getRecTitle($rec->id);
            if(empty($rec->color)){
                $row->color = $mvc->getFieldType('color')->toVerbal(rack_Setup::get('DEFAULT_ZONE_COLORS'));
            }
        }
    }


    /**
     * След подготовка на тулбара на единичен изглед.
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     *
     * @return bool|null
     */
    protected static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        if ($mvc->haveRightFor('checkzone', $data->rec)) {
            $data->toolbar->addBtn('Проверка', array($mvc, 'checkzone', $data->rec->id, 'ret_url' => true), 'ef_icon=img/16/bug.png,title=Проверка за ремонтни ситуации в зоната');
        }

        if ($mvc->haveRightFor('removedocument', $data->rec->id)) {
            $data->toolbar->addBtn('Премахване', array($mvc, 'removeDocument', $data->rec->id, 'ret_url' => true), 'ef_icon=img/16/gray-close.png,title=Премахване на документа от зоната,warning=Наистина ли искате да премахнете документа и свързаните движения|*?');
        }
    }


    /**
     * Екшън за диагностична проверка на зона
     */
    public function act_Checkzone()
    {
        $this->requireRightFor('checkzone');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('checkzone', $rec);

        $data = static::getZoneRepairDiagnostics($rec);
        $zoneTitle = static::getRecTitle($rec);

        $titleStyle = 'background:#b8b8b8;color:#111;padding:6px 8px;min-height:24px;line-height:24px;box-sizing:border-box;font-weight:bold;';
        $tpl = new core_ET("<div style='display:inline-block;max-width:100%;min-width:520px;margin-top:6px;'>");
        $tpl->append("<div style='{$titleStyle}'>Проверка на зона <b>{$zoneTitle}</b></div>");
        $tpl->append(static::renderZoneRepairDiagnostics($data));
        $tpl->append('</div>');

        return $this->renderWrapping($tpl);
    }


    /**
     * Аварийно освобождаване на количества в зона, за които липсват движения.
     */
    public function act_Releaseorphaned()
    {
        $this->requireRightFor('releaseorphaned');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('releaseorphaned', $rec);

        $containerState = !empty($rec->containerId) ? doc_Containers::fetchField($rec->containerId, 'state') : null;
        if(!in_array($containerState, array('draft', 'pending'))){
            followRetUrl(array($this, 'checkzone', $rec->id), 'Аварийно освобождаване е позволено само за неконтирани документи', 'error');
        }

        $res = static::releaseOrphanedZoneQuantities($rec);
        if($res === false){
            followRetUrl(null, 'В момента се изпълнява друго аварийно освобождаване за зоната', 'warning');
        }

        followRetUrl(array($this, 'checkzone', $rec->id), "Аварийно освободени количества|*: {$res->released}");
    }


    /**
     * Данни за ремонтните проверки на зона
     *
     * @param stdClass $rec
     * @return stdClass
     */
    private static function getZoneRepairDiagnostics($rec)
    {
        $res = (object) array(
            'rec' => $rec,
            'containerState' => null,
            'missingArchive' => 0,
            'orphanRows' => array(),
            'canRepair' => false,
        );

        if(empty($rec->containerId)){
            return $res;
        }

        $containerState = doc_Containers::fetchField($rec->containerId, 'state');
        $res->containerState = $containerState;
        $res->canRepair = in_array($containerState, array('draft', 'pending'));

        if($res->canRepair){
            $res->missingArchive = rack_Movements::countMissingInArchive($rec->containerId);
            $res->orphanRows = static::getOrphanedZoneQuantityRows($rec);
        }

        return $res;
    }


    /**
     * Рендира резултатите от ремонтните проверки
     *
     * @param stdClass $data
     * @return core_ET
     */
    private static function renderZoneRepairDiagnostics($data)
    {
        $rec = $data->rec;
        $tpl = new core_ET('');
        $titleStyle = 'background:#b8b8b8;color:#111;padding:6px 8px;min-height:24px;line-height:24px;box-sizing:border-box;font-weight:bold;';
        $tableStyle = "style='width:100%;border-collapse:collapse;margin-top:8px;'";
        $detailTableStyle = "style='width:100%;border-collapse:collapse;margin-top:6px;'";
        $thAttr = "style='padding:5px 8px;border:1px solid #c8c8c8;background:#eeeeee;white-space:nowrap;'";
        $tdAttr = "style='padding:5px 8px;border:1px solid #d4d4d4;vertical-align:middle;'";
        $problemTdAttr = "style='padding:5px 8px;border:1px solid #d8abab;vertical-align:middle;color:#551111;text-decoration:none;'";

        if(empty($rec->containerId)){
            $tpl->append("<div class='quiet'>Към зоната няма закачен документ.</div>");

            return $tpl;
        }

        if(empty($data->canRepair)){
            $tpl->append("<div class='state-closed' style='padding:6px;margin:6px 0;'>Ремонтни действия са позволени само за неконтирани документи.</div>");

            return $tpl;
        }

        $hasProblems = false;
        $tpl->append("<table class='listTable' {$tableStyle}><tr><th {$thAttr}>Проверка</th><th {$thAttr}>Резултат</th><th {$thAttr}>Действие</th></tr>");

        if(!empty($data->missingArchive)){
            $hasProblems = true;
            $btn = ht::createBtn('Възстановяване', array('rack_Movements', 'restoremissing', 'containerId' => $rec->containerId, 'ret_url' => true), "Ще бъдат възстановени липсващи движения от историята|*: {$data->missingArchive}. |Сигурни ли сте|*?", false, 'ef_icon=img/16/arrow_refresh.png,title=Възстановяване на липсващи движения от историята');
            $tpl->append("<tr><td {$tdAttr}>Липсващи движения с архив</td><td {$tdAttr}>{$data->missingArchive}</td><td {$tdAttr}>{$btn}</td></tr>");
        } else {
            $tpl->append("<tr><td {$tdAttr}>Липсващи движения с архив</td><td {$tdAttr}>Не са открити</td><td {$tdAttr}></td></tr>");
        }

        if(countR($data->orphanRows)){
            $hasProblems = true;
            $btn = ht::createBtn('Аварийно освобождаване', array('rack_Zones', 'releaseorphaned', $rec->id, 'ret_url' => true), 'Ще бъдат освободени количества от зоната, за които липсват движения. Сигурни ли сте|*?', false, 'ef_icon=img/16/red-warning.png,title=Освобождаване на количества без движение от зоната');
            $tpl->append("<tr style='background:#f1d0d0;color:#551111;text-decoration:none;'><td {$problemTdAttr}>Количество в зона без движение</td><td {$problemTdAttr}>" . countR($data->orphanRows) . " реда</td><td {$problemTdAttr}>{$btn}</td></tr>");
        } else {
            $tpl->append("<tr><td {$tdAttr}>Количество в зона без движение</td><td {$tdAttr}>Не е открито</td><td {$tdAttr}></td></tr>");
        }

        $tpl->append('</table>');

        if(countR($data->orphanRows)){
            $tpl->append("<div style='{$titleStyle}margin-top:14px;margin-bottom:6px;'>Количества без движение</div>");
            $tpl->append("<table class='listTable' {$detailTableStyle}><tr><th {$thAttr}>Артикул</th><th {$thAttr}>Партида</th><th {$thAttr}>Количество</th><th {$thAttr}>Мярка</th></tr>");
            foreach($data->orphanRows as $row){
                $product = cat_Products::getShortHyperlink($row->productId, true);
                $batch = type_Varchar::escape($row->batch);
                $quantity = core_Type::getByName('double(smartRound)')->toVerbal($row->orphanPackQuantity);
                $uom = cat_UoM::getShortName($row->packagingId);
                $tpl->append("<tr><td {$tdAttr}>{$product}</td><td {$tdAttr}>{$batch}</td><td {$tdAttr}>{$quantity}</td><td {$tdAttr}>{$uom}</td></tr>");
            }
            $tpl->append('</table>');
        }

        if(!$hasProblems){
            $tpl->append("<div class='state-active' style='padding:6px;margin-top:8px;'>Не са открити ремонтни ситуации за зоната.</div>");
        }
        
        $backBtn = ht::createBtn('Назад', static::getSingleUrlArray($rec->id), null, false, 'ef_icon=img/16/back.png,title=Назад към зоната');
        $tpl->append("<div style='margin:8px 0'>{$backBtn}</div>");        

        return $tpl;
    }


    /**
     * Намира количества в зоната, за които няма доказващо движение.
     *
     * @param stdClass $zoneRec
     * @return array
     */
    private static function getOrphanedZoneQuantityRows($zoneRec)
    {
        $res = array();

        if(empty($zoneRec->containerId)) return $res;

        $dQuery = rack_ZoneDetails::getQuery();
        $dQuery->where("#zoneId = {$zoneRec->id}");
        $dQuery->where("ROUND(COALESCE(#movementQuantity, 0), 4) != 0");
        $dQuery->show('id,productId,packagingId,batch,movementQuantity,documentQuantity');

        while($dRec = $dQuery->fetch()){
            $provedBase = static::getProvedZoneMovementBase($zoneRec, $dRec, 'rack_Movements');
            $provedBase += static::getProvedZoneMovementBase($zoneRec, $dRec, 'rack_OldMovements');

            $orphanBase = round((float)$dRec->movementQuantity - (float)$provedBase, 4);
            if($orphanBase <= 0) continue;

            $qip = static::getQuantityInPack($dRec->productId, $dRec->packagingId);

            $res[$dRec->id] = (object) array(
                'detailId' => $dRec->id,
                'productId' => $dRec->productId,
                'packagingId' => $dRec->packagingId,
                'batch' => $dRec->batch,
                'movementQuantity' => $dRec->movementQuantity,
                'provedBase' => $provedBase,
                'orphanBase' => $orphanBase,
                'orphanPackQuantity' => $orphanBase / $qip,
            );
        }

        return $res;
    }


    /**
     * Количество от движенията към реда, доказано в активни/архивни движения.
     *
     * @param stdClass $zoneRec
     * @param stdClass $detRec
     * @param string $movementClass
     * @return float
     */
    private static function getProvedZoneMovementBase($zoneRec, $detRec, $movementClass)
    {
        $query = cls::get($movementClass)->getQuery();
        $query->where("#productId = {$detRec->productId}");
        $query->in('state', array('active', 'closed'));
        $query->where(array("LOCATE('|[#1#]|', #documents)", (int)$zoneRec->containerId));

        if ($detRec->batch !== null && $detRec->batch !== '') {
            $query->where(array("#batch = '[#1#]'", $detRec->batch));
        } else {
            $query->where("#batch IS NULL OR #batch = ''");
        }

        $query->show('zones,quantityInPack');

        $res = 0;
        while($mRec = $query->fetch()){
            $zones = type_Table::toArray($mRec->zones);
            if(!is_array($zones)) continue;

            foreach($zones as $zRec){
                if((int)$zRec->zone == (int)$zoneRec->id){
                    $res += (float)$zRec->quantity * (float)$mRec->quantityInPack;
                }
            }
        }

        return round($res, 4);
    }


    /**
     * Аварийно освобождава количества от зоната, за които липсват движения.
     *
     * @param stdClass $zoneRec
     * @return stdClass|false
     */
    private static function releaseOrphanedZoneQuantities($zoneRec)
    {
        if(!core_Locks::obtain("rackReleaseOrphaned{$zoneRec->id}", 120, 0, 0)){
            return false;
        }

        $res = (object) array('released' => 0, 'rows' => 0);
        $orphanRows = static::getOrphanedZoneQuantityRows($zoneRec);

        foreach($orphanRows as $row){
            $dRec = rack_ZoneDetails::fetch($row->detailId);
            if(!$dRec) continue;

            $releaseBase = min((float)$dRec->movementQuantity, (float)$row->orphanBase);
            $dRec->movementQuantity = round((float)$dRec->movementQuantity - $releaseBase, 4);
            if(abs($dRec->movementQuantity) < 0.0001){
                $dRec->movementQuantity = 0;
            }

            rack_ZoneDetails::save($dRec, 'movementQuantity');

            $res->released += $releaseBase;
            $res->rows++;

            rack_Logs::add($zoneRec->storeId, $dRec->productId, 'revision', rack_PositionType::FLOOR, null, "Аварийно освобождаване на количество от зона " . static::getRecTitle($zoneRec, false));
        }

        cls::get('rack_Zones')->updateMaster($zoneRec);

        if(!empty($zoneRec->containerId)){
            $Document = doc_Containers::getDocument($zoneRec->containerId);
            $Document->getInstance()->logWrite("Аварийно освобождаване на количества без движение от зона", $Document->that);
        }

        core_Locks::release("rackReleaseOrphaned{$zoneRec->id}");

        return $res;
    }


    /**
     * Количество в опаковка
     *
     * @param int $productId
     * @param int $packagingId
     * @return float
     */
    private static function getQuantityInPack($productId, $packagingId)
    {
        $packRec = cat_products_Packagings::fetch(array("#productId = {$productId} AND #packagingId = {$packagingId}"));

        return is_object($packRec) ? (float)$packRec->quantity : 1;
    }


    /**
     * Връща зоните към подадения склад
     *
     * @param int|NULL $storeId - ид на склад
     * @param boolean $onlyFree - само наличното или цялото количество
     *
     * @param boolean|NULL $groupable - Дали да се групират, null за всички
     * @param boolean|NULL $groupId - конкретна група, по която да се филтрират
     *
     * @return array $options
     */
    public static function getZones($storeId = null, $onlyFree = false, $groupable = null, $groupId = null)
    {
        $options = array();
        $query = self::getQuery();
        $query->where("#state != 'closed'");
        if ($onlyFree === true) {
            $query->where('#containerId IS NULL');
        }
        if (isset($storeId)) {
            $query->where("#storeId = {$storeId}");
        }

        if (isset($groupable)) {
            expect(is_bool($groupable));
            if (isset($groupId)) {
                $query->where("#groupId = {$groupId}");
            } else {
                $query->where("#groupId IS NULL");
            }
        }
        $query->orderBy('num', 'ASC');

        while ($rec = $query->fetch()) {
            $options[$rec->id] = self::getRecTitle($rec, false);
        }

        return $options;
    }


    /**
     * Връща разбираемо за човека заглавие, отговарящо на записа
     */
    public static function getRecTitle($rec, $escaped = true)
    {
        $rec = self::fetchRec($rec);
        $num = self::getVerbal($rec, 'num');
        $groupName = (is_null($rec->groupId)) ? tr('Без група') : rack_ZoneGroups::getVerbal($rec->groupId, 'name');
        $title = "{$num} ({$groupName})";

        if ($escaped) {
            $title = type_Varchar::escape($title);
        }

        return $title;
    }


    /**
     * Преди показване на форма за добавяне/промяна.
     *
     * @param core_Manager $mvc
     * @param stdClass $data
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;
        $rec = $form->rec;
        $storeId = store_Stores::getCurrent('id', $rec->storeId ?? null);
        $form->setDefault('storeId', $storeId);

        // Ако има работен запис към зоната не може да се сменя склада
        if (isset($rec->containerId)) {
            $form->setReadOnly('storeId');
        }

        $form->setDefault('num', $mvc->getNextNumber($rec->storeId ?? $storeId));
    }


    /**
     * След рендиране на лист таблицата
     */
    protected static function on_AfterRenderListTable($mvc, &$tpl, &$data)
    {
        if(!empty($data->isTerminal)) {
            $tpl->push('rack/css/style.css', 'CSS');
            $tpl->push('rack/js/ZoneScripts.js', 'JS');
            jquery_Jquery::run($tpl, 'zoneActions();');
        }
    }


    /**
     * След рендиране на singyla
     */
    protected static function on_AfterRenderSingle($mvc, &$tpl, $data)
    {
        if(!empty($data->isTerminal)) {
            $tpl->push('rack/css/style.css', 'CSS');
        }
    }


    /**
     * След подготовката на заглавието на формата
     */
    protected static function on_AfterPrepareEditTitle($mvc, &$res, &$data)
    {
        // По-хубаво заглавие на формата
        $rec = $data->form->rec;
        $storeId = $rec->storeId ?? store_Stores::getCurrent('id', false);
        $data->form->title = core_Detail::getEditTitle('store_Stores', $storeId, 'зона', $rec->id ?? null, tr('в склад'));
    }


    /**
     * Добавя филтър към перата
     *
     * @param acc_Items $mvc
     * @param stdClass $data
     */
    protected static function on_AfterPrepareListFilter($mvc, $data)
    {
        $data->isTerminal = Request::get('terminal', 'int');
        if($data->isTerminal){
            $mvc->currentTab = 'Зони->Терминал';
            unset($data->listFields['lineId']);
            unset($data->listFields['defaultUserId']);
            arr::placeInAssocArray($data->listFields, array('lineId' => 'Линия'), 'readiness');
        } else {
            $mvc->currentTab = 'Зони->Списък';
        }

        $storeId = store_Stores::getCurrent();
        $data->query->where("#storeId = {$storeId}");
        $data->title = 'Зони в склад|* <b style="color:green">' . store_Stores::getHyperlink($storeId, true) . '</b>';
        $data->query->orderBy('num', 'asc');

        // Добавяне на филтър по артикулите
        $data->listFilter->FLD('productId', "key2(mvc=cat_Products,storeId={$storeId},select=name,allowEmpty,selectSource=rack_Zones::getProductsInZones)", 'caption=Артикул,placeholderType=all,autoFilter,silent');
        $data->listFilter->FNC('terminal', "int", 'caption=Артикул,silent,input=hidden');
        if($data->isTerminal) {
            $data->listFilter->FLD('additional', 'enum(onlyMine=Моите,pendingAndMine=Свободни+Мои,pending=Свободни,yes=С движения,all=Всички)', 'autoFilter,silent');
        }
        $data->listFilter->FLD('grouping', "varchar", 'caption=Групиране,placeholderType=all,autoFilter,silent');
        $groupingOptions = array('' => '', 'no' => tr('Без групиране'), 'free' => tr('Свободни'), 'notfree' => tr('С документи'));

        // Добавяне на групите, както и самостоятелните зони
        $gQuery = rack_ZoneGroups::getQuery();
        while ($gRec = $gQuery->fetch()) {
            $groupingOptions[$gRec->id] = $gRec->name;
        }
        $singleZones = rack_Zones::getZones($storeId, false, false);
        foreach ($singleZones as $z1 => $zoneName) {
            $groupingOptions["s{$z1}"] = $zoneName;
        }

        $data->listFilter->setOptions('grouping', $groupingOptions);
        if($data->isTerminal) {
            $data->listFilter->setDefault('additional', 'pendingAndMine');
        }

        $data->listFilter->input(null, 'silent');
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');

        if($data->isTerminal) {
            $data->listFilter->showFields = 'productId,grouping,additional';
            $data->listFilter->input('productId,grouping,terminal,additional');
        } else {
            $data->listFilter->showFields = 'productId,grouping';
            $data->listFilter->input('productId,grouping,terminal');
        }
        $data->listFilter->view = 'horizontal';

        // Ако се филтрира по артикул
        if ($filter = $data->listFilter->rec) {
            if (isset($filter->productId)) {

                // Оставят се само тези зони където се среща артикула
                $dQuery = rack_ZoneDetails::getQuery();
                $dQuery->EXT('storeId', 'rack_Zones', 'externalName=storeId,externalKey=zoneId');
                $dQuery->where("#productId={$filter->productId} AND #storeId = {$storeId}");

                $zoneIdsWithProduct = arr::extractValuesFromArray($dQuery->fetchAll(), 'zoneId');
                if (countR($zoneIdsWithProduct)) {
                    $data->query->in('id', $zoneIdsWithProduct);
                } else {
                    $data->query->where("1=2");
                }
            }

            $grouping = $filter->grouping ?? '';
            if (!empty($grouping)) {
                switch ($grouping) {
                    case 'no':
                        $data->query->where("#groupId IS NULL");
                        break;
                    case 'notfree':
                        $data->query->where("#containerId IS NOT NULL");
                        break;
                    case 'free':
                        $data->query->where("#containerId IS NULL");
                        break;
                    default:
                        if (is_numeric($grouping)) {
                            $data->query->where("#groupId = {$grouping}");
                        } elseif (strpos($grouping, 's') === 0) {
                            $id = (int) substr($grouping, 1);
                            $data->query->where("#id = {$id}");
                        }
                        break;
                }
            }

            if ($data->isTerminal && $filter->additional != 'all') {

                // Ако е избран филтър само за зони с движения да се показват те
                $mQuery = rack_Movements::getQuery();
                $mQuery->where("#storeId = {$storeId} AND #zoneList != '' AND #state != 'closed'");
                if ($filter->additional == 'pendingAndMine') {
                    $mQuery->where("#workerId IS NULL OR #state = 'pending' OR #workerId=" . core_Users::getCurrent());
                }elseif ($filter->additional == 'pending') {
                    $mQuery->where("#workerId IS NULL OR #state = 'pending'");
                }elseif ($filter->additional == 'onlyMine') {
                    $mQuery->where("#workerId = " . core_Users::getCurrent());
                }

                $zonesWithMovements = array();
                $zoneKeylistsArr = arr::extractValuesFromArray($mQuery->fetchAll(), 'zoneList');
                foreach ($zoneKeylistsArr as $zKeylist) {
                    $zonesWithMovements += keylist::toArray($zKeylist);
                }
                if (countR($zonesWithMovements)) {
                    $data->query->in("id", $zonesWithMovements);
                } else {
                    $data->query->where("1=2");
                }
            }
        }
    }


    /**
     * Филтър по артикулите в зоните
     */
    public static function getProductsInZones($params, $limit = null, $q = '', $onlyIds = null, $includeHiddens = false)
    {
        $dQuery = rack_ZoneDetails::getQuery();
        $dQuery->EXT('storeId', 'rack_Zones', 'externalName=storeId,externalKey=zoneId');
        $dQuery->EXT('searchKeywords', 'cat_Products', 'externalName=searchKeywords,externalKey=productId');
        $dQuery->where("#storeId = {$params['storeId']}");
        $dQuery->groupBy('productId');

        if (is_array($onlyIds)) {
            if (!countR($onlyIds)) return array();

            $ids = implode(',', $onlyIds);
            expect(preg_match("/^[0-9\,]+$/", $ids), $ids, $onlyIds);

            $dQuery->where("#productId IN ({$ids})");
        } elseif (ctype_digit("{$onlyIds}")) {
            $dQuery->where("#productId = {$onlyIds}");
        }

        if ($q) {
            $strict = false;
            if ($q[0] == '"') {
                $strict = true;
            }
            $q = trim(preg_replace("/[^a-z0-9\p{L}]+/ui", ' ', $q));
            $q = mb_strtolower($q);

            if ($strict) {
                $qArr = array(str_replace(' ', '.*', $q));
            } else {
                $qArr = explode(' ', $q);
            }

            $pBegin = type_Key2::getRegexPatterForSQLBegin();
            foreach ($qArr as $w) {
                $dQuery->where(array("#searchKeywords REGEXP '(" . $pBegin . "){1}[#1#]'", $w));
            }
        }

        if ($limit) {
            $dQuery->limit($limit);
        }

        $dQuery->show('productId');

        $res = array();
        while ($rec = $dQuery->fetch()) {
            $res[$rec->productId] = cat_Products::getTitleById($rec->productId, false);
        }

        return $res;
    }


    /**
     * Избор на зона в документ
     *
     * @return void|core_ET
     */
    public function act_Selectdocument()
    {
        // Проверка на права
        $this->requireRightFor('selectdocument');
        expect($containerId = Request::get('containerId', 'int'));
        expect($document = doc_Containers::getDocument($containerId));
        $documentRec = $document->fetch();
        $this->requireRightFor('selectdocument', (object)array('containerId' => $containerId, 'storeId' => $documentRec->{$document->rackStoreFieldName}));
        $storeId = $documentRec->{$document->rackStoreFieldName};

        // Подготовка на формата
        $form = cls::get('core_Form');
        $form->title = 'Събиране на редовете на|* ' . $document->getFormTitleLink();
        $form->info = tr('Склад|*: ') . store_Stores::getHyperlink($storeId, true);
        $form->FLD('zoneId', 'key(mvc=rack_Zones,select=name,allowEmpty)', 'caption=Зона');
        $form->FLD('defaultUserId', 'user(roles=rack|ceo, rolesForAll=ceo|rackZoneSelect, rolesForTeams=ceo|rack|rackZoneSelect, allowEmpty)', 'caption=Изпълнител,placeholder=Няма');
        $zoneOptions = rack_Zones::getZones($storeId, true);
        $zoneRec = rack_Zones::fetch("#containerId = {$containerId}");

        if (!empty($zoneRec->id) && !array_key_exists($zoneRec->id, $zoneOptions)) {
            $zoneOptions[$zoneRec->id] = $this->getRecTitle($zoneRec->id);
        }
        $form->setOptions('zoneId', array('' => '') + $zoneOptions);
        if($form->cmd != 'refresh'){
            $form->setDefault('zoneId', $zoneRec->id ?? null);
            $form->setDefault('zoneId', key($zoneOptions));
            $form->setDefault('defaultUserId', $zoneRec->defaultUserId ?? null);
        }
        $form->input();

        // Изпращане на формата
        if ($form->isSubmitted()) {

            $fRec = $form->rec;
            if(isset($zoneRec->id)){
                if($fRec->zoneId != $zoneRec->id){
                    if(rack_Movements::fetch("LOCATE('|{$zoneRec->id}|', #zoneList) AND (#state = 'waiting' OR #state = 'active')")){
                        $form->setError('zoneId', "Не може да премахнете документа от зона|* <b>" . rack_Zones::getDisplayZone($zoneRec->id) . "</b>, |защото има вече запазени или започнати движения. Документът може да бъде премахнат след отказването им|*!");
                    } elseif (rack_ZoneDetails::fetchField("#zoneId = {$zoneRec->id} AND (#movementQuantity IS NOT NULL AND #movementQuantity != 0)")) {
                        $form->setError('zoneId', "Не може да премахнете документа от зона|* <b>" . rack_Zones::getDisplayZone($zoneRec->id) . "</b>, |защото има вече нагласени количества в зоната|*!");
                    } elseif(!$this->haveRightFor('removedocument', $zoneRec->id)){
                        $form->setError('zoneId', "Нямате права да премахнете документа от Зона:|*" . rack_Zones::getRecTitle($zoneRec->id, false));
                    }
                } elseif($fRec->defaultUserId == $zoneRec->defaultUserId) {
                    $form->setError('zoneId,defaultUserId', "Зоната и изпълнителя са същите");
                } elseif(rack_Movements::fetch("LOCATE('|{$zoneRec->id}|', #zoneList) AND #state = 'waiting' AND #workerId = '{$zoneRec->defaultUserId}'")){
                    $form->setError('defaultUserId', "За да смените изпълнителя, трябва първо да откажете запазените движения от предишния");
                }
            }

            if(!$form->gotErrors()){
                $msg = null;

                // Ако е сменена зоната, документа се премахва от старата и се регенерират движенията за нея и групата
                if (isset($zoneRec->id) && $zoneRec->id != $fRec->zoneId) {
                    static::updateZone($zoneRec->id, $containerId, true);
                }

                // Ако е избрана нова зона се регенерират движенията за нея и групата ѝ
                if (isset($fRec->zoneId)) {
                    if(empty($zoneRec->id)){
                        static::updateZone($fRec->zoneId, $containerId, false, $fRec->defaultUserId);
                        $document->getInstance()->logWrite('Задаване на нова зона', $document->that);
                        $msg = 'Зоната е успешно зададена|*!';
                    } elseif($zoneRec->id != $fRec->zoneId) {
                        static::updateZone($fRec->zoneId, $containerId, false, $fRec->defaultUserId);
                        $document->getInstance()->logWrite('Промяна на зона', $document->that);
                        $msg = 'Зоната е успешно променена|*!';
                    } elseif($zoneRec->defaultUserId != $fRec->defaultUserId){
                        static::updateZone($fRec->zoneId, $containerId, false, $fRec->defaultUserId);
                        $document->getInstance()->logWrite('Промяна на дефолтен работник', $document->that);
                        $msg = 'Дефолтния работник е променен успешно|*!';
                    }

                    if(haveRole('ceo,rackSee') && store_Stores::haveRightFor('select', $storeId)){

                        $redirectUrl = self::getUrlArr($fRec->zoneId);
                        if(isset($fRec->defaultUserId)){
                            $redirectUrl['additional'] = 'yes';
                        }
                    } else {
                        $redirectUrl = $document->getSingleUrlArray();
                    }

                    store_Stores::selectCurrent($storeId);
                    redirect($redirectUrl, false, $msg);
                } elseif(isset($zoneRec->id)) {
                    $document->getInstance()->logWrite('Премахване от зона', $document->that);
                    $msg = 'Документът е премахнат от зоната|*!';
                }

                followRetUrl(null, $msg);
            }
        }

        // Добавяне на бутони
        $form->toolbar->addSbBtn('Запис', 'save', 'ef_icon = img/16/move.png, title = Запис на действието');
        $form->toolbar->addBtn('Отказ', getRetUrl(), 'ef_icon = img/16/close-red.png, title=Прекратяване на действията');

        // Записваме, че потребителя е разглеждал този списък
        $document->logInfo('Избор на зона');
        $tpl = $document->getInstance()->renderWrapping($form->renderHtml());
        core_Form::preventDoubleSubmission($tpl, $form);

        return $tpl;
    }


    /**
     * Обновява и регенерира информацията за зоната
     *
     * @param int $zoneId           - ид на зона
     * @param int|null $containerId - ид на контейнер
     * @param bool $remove          - да се добави или да се премахне документът от зоната
     */
    public static function updateZone($zoneId, $containerId, $remove = false, $defaultUserId = null)
    {
        // Запис на документа към зоната
        $zoneRec = static::fetch($zoneId);
        $zoneRec->containerId = ($remove) ? null : $containerId;
        $zoneRec->defaultUserId = ($remove) ? null : $defaultUserId;
        static::save($zoneRec);

        // Синхронизиране с детайла на зоната
        rack_ZoneDetails::syncWithDoc($zoneRec->id, $zoneRec->containerId);

        if($remove){

            // Ако документа се премахва от зоната, изтриват се чакащите движения към тях
            static::deletePendingZoneMovements($zoneId, null);
            rack_Movements::logDebug("RACK DELETE PENDING '{$zoneId}' (ALL - incl. MODIFIED BY USER)");
        }

        // Обновяване на информацията в зоната
        cls::get(get_called_class())->updateMaster($zoneRec);

        // Ако групата е с групиране, се извличат всички зони от същата група
        $selectedZones = $zoneRec->id;
        if (isset($zoneRec->groupId)) {
            $selectedZones = self::getZones($zoneRec->storeId, false, true, $zoneRec->groupId);
            $selectedZones = arr::make(array_keys($selectedZones), true);
        }

        // Генериране нови движения след отразяване на промяната
        self::pickupOrder($zoneRec->storeId, $selectedZones, $defaultUserId, null, true, $zoneId);
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'selectdocument' && isset($rec)) {
            if (empty($rec->containerId) || empty($rec->storeId)) {
                $requiredRoles = 'no_one';
            } else {
                $document = doc_Containers::getDocument($rec->containerId);
                if (!rack_Zones::fetchField("#storeId = {$rec->storeId} AND #state != 'closed'")) {
                    $requiredRoles = 'no_one';
                } else {
                    $documentRec = $document->fetch("state,{$document->rackStoreFieldName}");
                    if (!$document->haveRightFor('single') || !in_array($documentRec->state, array('draft', 'pending'))) {
                        $requiredRoles = 'no_one';
                    }
                }
            }
        }

        // Ако в зоната има редове или е използвана в движение, не може да се изтрива
        if ($action == 'delete' && isset($rec)) {
            if (rack_ZoneDetails::fetch("#zoneId = {$rec->id}")) {
                $requiredRoles = 'no_one';
            } elseif($rec->isUsed == 'yes'){
                $requiredRoles = 'no_one';
            }
        }

        if ($action == 'changestate' && isset($rec)) {
            if(isset($rec->containerId) || rack_ZoneDetails::fetch("#zoneId = {$rec->id} AND (#documentQuantity IS NOT NULL OR #movementQuantity IS NOT NULL)")){
                $requiredRoles = 'no_one';
            }
        }

        if ($action == 'removedocument' && isset($rec->id)) {
            if (empty($rec->containerId)) {
                $requiredRoles = 'no_one';
            } else {
                if (rack_ZoneDetails::fetchField("#zoneId = {$rec->id} AND (#movementQuantity IS NOT NULL AND #movementQuantity != 0)")) {
                   $requiredRoles = 'no_one';
                }
            }
        }

        if($action == 'releaseorphaned' && isset($rec)){
            if(empty($rec->containerId) || !in_array(doc_Containers::fetchField($rec->containerId, 'state'), array('draft', 'pending'))){
                $requiredRoles = 'no_one';
            }
        }

        if($action == 'manualclearzone' && isset($rec->containerId)){
            if(doc_Containers::fetchField($rec->containerId, 'state') != 'active'){
                $requiredRoles = 'no_one';
            }
        }
    }


    /**
     * Изчистване на зоната към която е закачен документа
     *
     * @param int $containerId
     */
    public static function clearZone($containerId)
    {
        // Към коя зона е в момента закачен документа
        $zoneRec = self::fetch("#containerId = {$containerId}");
        if (empty($zoneRec)) return;

        // Затваря движенията към зоната
        rack_Movements::closeByZoneId($zoneRec->id);

        // Рекалкулира к-та по зони на артикула
        $productArr = array();
        $dQuery = rack_ZoneDetails::getQuery();
        $dQuery->where("#zoneId = {$zoneRec->id}");
        while ($dRec = $dQuery->fetch()) {
            rack_ZoneDetails::delete($dRec->id);
            $productArr[$dRec->productId] = $dRec->productId;

            // Да се преизчислят и партидите
            if(core_Packs::isInstalled('batch')){
                rack_ProductsByBatches::recalcQuantityOnZones($dRec->productId, $dRec->batch, $zoneRec->storeId);
            }
        }

        rack_Products::recalcQuantityOnZones($productArr, $zoneRec->storeId);

        $zoneRec->defaultUserId = null;
        $zoneRec->containerId = null;
        self::save($zoneRec);

        core_Cache::removeByType("rack_Zones_{$zoneRec->id}");
    }
    
    
    /**
     * Дали готовността е практически 100% (защита от float закръгляния)
     */
    public static function isReadinessFull($readiness, $eps = 0.00001)
    {
        if ($readiness === null || $readiness === '') return false;

        return ((float)$readiness >= (1 - $eps));
    }


    public function updateMaster_($id)
    {
        // Самата зона
        $rec = $this->fetchRec($id);

        // Всички детайли в зоната с някакво заявено количество (в БАЗОВА мярка)
        $dRecs = array();
        $dQuery = rack_ZoneDetails::getQuery();
        $dQuery->where("#zoneId = {$rec->id}");
        while ($dRec = $dQuery->fetch()) {
            if (!empty($dRec->documentQuantity)) {
                $dRecs[] = $dRec;
            }
        }

        $readiness = 0;
        $isStarted = false;
        $count = countR($dRecs);

        // Ако няма детайли или няма документ – няма какво да изчисляваме
        if ($count && isset($rec->containerId)) {
            $containerId = (int) $rec->containerId;

            /**
             * Готовността се изчислява така:
             *  - за всеки ред в зоната намираме реално изпълненото по документа количество (в БАЗОВА мярка)
             *    от движенията със state IN ('active','closed'), вързани към този документ и зона;
             *  - делим го на заявеното по документа количество за този ред;
             *  - правим средно аритметично от процентите на всички редове.
             */
            foreach ($dRecs as $dRec) {

                $docBase = (float) $dRec->documentQuantity;
                if ($docBase <= 0) {
                    // ред със странно или нулево количество – пропускаме
                    continue;
                }

                // Реално изпълненото по документа за този ред и тази зона (в БАЗОВА мярка)
                $doneBase = 0.0;

                $q = rack_Movements::getQuery();
                $q->in('state', array('active', 'closed'));
                $q->where("#productId = {$dRec->productId}");

                // Филтър по партида – както в детайла
                if ($dRec->batch !== null && $dRec->batch !== '') {
                    $q->where(array("#batch = '[#1#]'", $dRec->batch));
                } else {
                    $q->where("#batch IS NULL OR #batch = ''");
                }

                // Само движения, вързани към този документ
                $q->where(array("LOCATE('|[#1#]|', #documents)", $containerId));

                // Трябват ни зоните и quantityInPack, за да сметнем реалната база
                $q->show('zones,quantityInPack');

                while ($m = $q->fetch()) {
                    $zones = type_Table::toArray($m->zones);
                    if (!is_array($zones)) {
                        continue;
                    }

                    foreach ($zones as $z) {
                        if ((int)$z->zone === (int)$rec->id) {
                            // z->quantity е в опаковки на движението; quantityInPack -> базова мярка
                            $doneBase += (float)$z->quantity * (float)$m->quantityInPack;
                        }
                    }
                }

                if ($doneBase > 0) {
                    $isStarted = true;
                }

                // Процент за този ред, ограничен в [0;1]
                $dReadiness = $doneBase / $docBase;
                if ($dReadiness < 0)  $dReadiness = 0;
                if ($dReadiness > 1)  $dReadiness = 1;

                // Средно аритметично на % за всички редове
                $readiness += $dReadiness / $count;
            }
        }

        // Запомняме старата готовност и записваме новата
        $oldReadiness = null;
        if ($isStarted) {
            $oldReadiness = $rec->readiness;

            // нормализация и "заключване" към 1 при много близки стойности
            $readiness = min(1, max(0, (float)$readiness));
            if (self::isReadinessFull($readiness)) {
                $readiness = 1.0;
            }

            // по желание: стабилизирай записваната стойност
            $rec->readiness = round($readiness, 6);
        } else {
            // няма нито едно реално изпълнено движение – показваме "none"
            $rec->readiness = null;
        }

        $this->save($rec, 'readiness');

        // Останалото (уведомяване на документа при преминаване през 100%) оставяме както е
        if (isset($rec->containerId)) {
            $Document = doc_Containers::getDocument($rec->containerId);
            $oldFull = self::isReadinessFull($oldReadiness);
            $newFull = self::isReadinessFull($rec->readiness);

            if ($oldFull != $newFull) {

                // Ако документа в зоната е закачен към транспортна линия - тя се маркира да се обнови
                if ($Document->getInstance()->hasPlugin('trans_plg_LinesPlugin')) {
                    if ($documentLineId = $Document->fetchField($Document->lineFieldName)) {
                        $this->syncLinesOnShutdown[] = $documentLineId;
                    }
                }
            }
        }
    }


    /**
     * Рутинни действия, които трябва да се изпълнят в момента преди терминиране на скрипта
     */
    public static function on_Shutdown($mvc)
    {
        // Заопашените за обновяване линии да се обновят след терминиране на скрипта
        if (is_array($mvc->syncLinesOnShutdown)) {
            $Lines = cls::get('trans_Lines');
            foreach ($mvc->syncLinesOnShutdown as $lineId) {
                $Lines->updateMaster($lineId);
            }
        }
    }


    /**
     * Изпълнява се след подготвянето на тулбара в листовия изглед
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     * @param stdClass $data
     *
     * @return bool
     */
    protected static function on_AfterPrepareListToolbar($mvc, &$res, $data)
    {
        if(Request::get('terminal')){
            unset($data->toolbar->buttons['btnAdd']);
            $storeId = store_Stores::getCurrent();
            if ($mvc->haveRightFor('orderpickup', (object)array('storeId' => $storeId))) {
                $data->toolbar->addBtn('Генериране на движения', array($mvc, 'orderpickup', 'storeId' => $storeId, 'ret_url' => true), 'ef_icon=img/16/arrow_refresh.png,title=Бързо нагласяне');
            }
        }
    }


    /**
     * Кои са текущите движения в зоната
     *
     * @param int $zoneId
     * @param string $filter
     * @return array $res
     */
    public static function getCurrentMovementRecs($zoneId, $filter = null)
    {
        if (!isset(self::$movementCache[$zoneId])) {
            $zoneRec = rack_Zones::fetch($zoneId);

            self::$movementCache[$zoneId] = array();
            $mQuery = rack_Movements::getQuery();
            $mQuery->where("LOCATE('|{$zoneId}|', #zoneList)");

            if($filter == 'pendingAndMine'){
                $mQuery->where("#state = 'pending' OR #workerId =" . core_Users::getCurrent());
            } elseif($filter == 'onlyMine'){
                $mQuery->where("#workerId =" . core_Users::getCurrent());
            } elseif($filter == 'pending'){
                $mQuery->where("#state = 'pending'");
            } elseif($filter == 'notClosed'){
                $mQuery->where("#state != 'closed'");
            } elseif($filter == 'pendingAndWaiting'){
                $mQuery->where("#state IN ('pending', 'waiting')");
            }

            $mQuery->orderBy('id', 'DESC');

            $where = (!$zoneRec->containerId) ? "(#documents IS NULL OR #documents = '')" : "LOCATE('|{$zoneRec->containerId}|', #documents)";
            $mQuery->where("#state != 'closed' OR (#state = 'closed' && {$where})");

            while ($mRec = $mQuery->fetch()) {
                if (!empty($mRec->zones)) {
                    $clone = clone $mRec;
                    self::$movementCache[$zoneId][$mRec->id] = $clone;
                }
            }
        }

        $nonClosedRecs = array_filter(self::$movementCache[$zoneId], function ($a) { return $a->state != 'closed';});
        if (!countR($nonClosedRecs)) {
            self::$movementCache[$zoneId] = array();
        }

        return self::$movementCache[$zoneId];
    }


    /**
     * Следващия номер на зона
     *
     * @param int $storeId
     *
     * @return float number
     */
    private function getNextNumber($storeId)
    {
        $query = $this->getQuery();
        $query->orderBy('#num', 'DESC');
        $lastRec = $query->fetch("#storeId = {$storeId}");

        $num = is_object($lastRec) ? $lastRec->num : 0;
        $num++;

        return $num;
    }


    /**
     * Преди рендиране на таблицата
     */
    protected static function on_BeforeRenderListTable($mvc, &$tpl, $data)
    {
        if(!empty($data->isTerminal)){
            $data->listTableMvc->commonRowClass = 'zonesCommonRow zoneLighter';
            unset($data->listFields['isUsed']);

        }
        $data->listTableMvc->setFieldType('num', 'varchar');
    }


    /**
     * Избор на зона в документ
     */
    public function act_Orderpickup()
    {
        // Проверка на права
        $this->requireRightFor('orderpickup');
        expect($storeId = Request::get('storeId', 'int'));
        $this->requireRightFor('orderpickup', (object)array('storeId' => $storeId));

        // Регенериране на всички движения
        static::pickupAll($storeId);

        followRetUrl(null, '|Движенията са генерирани успешно|*!');
    }


    /**
     * Генериране на всички движения за склада
     *
     * @param int $storeId            - ид на склад
     * @param int|null $defaultUserId - ид на дефолтен потребител (ако има)
     * @param int|null $productIds    - ид-та на артикули (null за всички)
     * @param void
     */
    public static function pickupAll($storeId, $defaultUserId = null, $productIds = null)
    {
        if (!core_Locks::obtain("PICKED_UP{$storeId}", 21, 50, 20)) {
            wp('RACK_PICK_UP_ALL_TIMEOUT', $storeId, $defaultUserId, $productIds);
            return;
        }

        $productIdLogString = implode(',', arr::make($productIds, true));
        rack_Movements::logDebug("RACK PICKUP ALL - {$storeId} - '{$productIdLogString}'");

        // Изтриване на всички чакащи движения в склада преди да се регенерират наново
        $zQuery = rack_Zones::getQuery();
        $zQuery->where("#storeId = {$storeId}");
        $zQuery->show("id");
        $zoneIds = arr::extractValuesFromArray($zQuery->fetchAll(), 'id');
        foreach ($zoneIds as $zoneId) {
            core_Cache::removeByType("rack_Zones_{$zoneId}");
        }
        static::deletePendingZoneMovements($zoneIds, core_Users::SYSTEM_USER, $productIds);

        // Групиране по групи на зоните
        $gQuery = rack_ZoneGroups::getQuery();
        $gQuery->orderBy('order', 'ASC');

        while ($gRec = $gQuery->fetch()) {
            $groupableZones = self::getZones($storeId, false, true, $gRec->id);
            if (countR($groupableZones)) {
                $groupableZones = arr::make(array_keys($groupableZones), true);
                self::pickupOrder($storeId, $groupableZones, $defaultUserId, $productIds, false);
            }
        }

        // Всички зони, които са без групиране
        $nonGroupableZones = array_keys(self::getZones($storeId, false, false));
        foreach ($nonGroupableZones as $zoneId) {
            self::pickupOrder($storeId, $zoneId, $defaultUserId, $productIds, false);
        }

        core_Locks::release("PICKED_UP{$storeId}");
    }
    
    
    /**
     * Изтриване на чакащите движения към зоната
     *
     * @param mixed $zoneIds
     * @param int $userId
     * @param null|array $productIds
     * @return void
     */
    private static function deletePendingZoneMovements($zoneIds, $userId, $productIds = null)
    {
        $productIds = arr::make($productIds, true);

        $mQuery = rack_Movements::getQuery();
        $mQuery->where("#state = 'pending' AND #zoneList IS NOT NULL");
        if(isset($userId)){
            $mQuery->where("#createdBy = {$userId}");
        }
        if(isset($userId) && $userId == core_Users::SYSTEM_USER){
            $mQuery->where("#modifiedBy = {$userId}");
        }
        if(countR($productIds)){
            $mQuery->in('productId', $productIds);
        }

        if (isset($zoneIds)) {
            $zoneIds = arr::make($zoneIds, true);
            $mQuery->likeKeylist('zoneList', $zoneIds);
        }

        $mQuery->show('id');
        $isOriginalSystemUser = core_Users::isSystemUser();
        if(!$isOriginalSystemUser){
            core_Users::forceSystemUser();
        }

        $deleted = 0;
        $skipped = 0;
        while ($mRec = $mQuery->fetch()) {
            $lockId = "movement{$mRec->id}";
            if (!core_Locks::obtain($lockId, 120, 0, 0)) {
                $skipped++;
                continue;
            }

            rack_Movements::delete($mRec->id);
            $deleted++;

            core_Locks::release($lockId);
        }

        if(!$isOriginalSystemUser) {
            core_Users::cancelSystemUser();
        }

        $zoneStringLog = implode('|', $zoneIds);
        $productStringLog = implode('|', $productIds);
        rack_Movements::logDebug("RACK DELETE PENDING COUNT ({$deleted}) SKIPPED ({$skipped}) - '{$zoneStringLog}'- PROD -'{$productStringLog}'");
    }


    /**
     * Генерира очакваните движения за зоните в склада
     *
     * @param int         $storeId   - ид на склад
     * @param array|int   $zoneIds   - ид-та само на избраните зони или една зона
     * @param int|null    $workerId  - ид на дефолтен товарач
     * @param array|null  $productIds - ид-та на артикули
     * @param bool        $deletePendingSystemMovementsInZoneFirst - да се изтрият ли първо системните движения
     * @param int|null    $currentZoneId - от коя зона сме тръгнали
     */
    private static function pickupOrder($storeId, $zoneIds = null, $workerId = null, $productIds = null, $deletePendingSystemMovementsInZoneFirst = true, $currentZoneId = null)
    {
        // 0) При нужда - чистим чакащите системни движения за посочените зони/продукти
        if ($deletePendingSystemMovementsInZoneFirst) {
            static::deletePendingZoneMovements($zoneIds, core_Users::SYSTEM_USER, $productIds);
        }

        // 1) Очакваните количества по зони/редове от документите
        $expected = self::getExpectedProducts($storeId, $zoneIds, $productIds);

        // 2) ver3: агрегиране на нуждите в БАЗОВА мярка (без повторно конвертиране)
        //    + КРИТИЧНО: приспадаме вече "изпълненото" (active+closed) по документ за всяка зона
        $useVer3 = (rack_Setup::get('PICKUP_STRATEGY') == 'ver3');
        if ($useVer3) {
            // агрегирани нужди в base uom
            $iterProducts = array_values(rack_Ver3Base::aggregateExpectedBase($expected));

            // приспадане на вече изпълненото за конкретния документ във всяка зона (active + closed)            
            // Оптимизираната версия – 1 заявка + PHP агрегация:
            rack_Ver3Base::subtractDoneBaseForAllZoneDocsOptimized($iterProducts);
        } else {
            $iterProducts = $expected->products;
        }

        // константа за "Под"
        $floor = rack_PositionType::FLOOR;

        // 3) За всеки продукт/партида от групата зони
        foreach ($iterProducts as $pRec) {

            // Партидност (ако продуктът е партиден)
            $BatchClass = batch_Defs::getBatchDef($pRec->productId);
            $batch      = is_object($BatchClass) ? $pRec->batch : null;

            // Зоните, които подаваме към MG (за ver3: базовите агрегирани)
            $zonesForMg = $useVer3
                ? (is_array($pRec->zonesBase) ? $pRec->zonesBase : (is_array($pRec->zones) ? $pRec->zones : array()))
                : (is_array($pRec->zones) ? $pRec->zones : array());

            if (!is_array($zonesForMg) || !count($zonesForMg)) {
                continue;
            }

            // Налични палети (приспада запазените)
            $pallets = rack_Pallets::getAvailablePallets($pRec->productId, $storeId, $batch, true, true);

            // Общо нужно по зоните (в базова мярка)
            $requiredQuantityOnZones = array_sum($zonesForMg);

            // 3.1) Приоритетни стелажи (ако са активни за склада)
            if (rack_Racks::canUsePriorityRacks($storeId)) {
                $firstZoneId = key($zonesForMg);
                $groupId     = rack_Zones::fetchField($firstZoneId, 'groupId');

                if (!array_key_exists($groupId, static::$cachedRacksByGroup)) {
                    $rQuery  = rack_Racks::getQuery();
                    $rQuery->where("#storeId = {$storeId}");
                    $gid = isset($groupId) ? $groupId : '-1';
                    $rQuery->where("LOCATE('|{$gid}|', #groups)");
                    $rQuery->show('num');
                    static::$cachedRacksByGroup[$groupId] = arr::extractValuesFromArray($rQuery->fetchAll(), 'num');
                }

                // филтриране само на палети от приоритетните стелажи (ако са достатъчни)
                $rackNums = static::$cachedRacksByGroup[$groupId];
                $onlyInPriority = array();
                foreach ($pallets as $k => $palletRec) {
                    list($n,,) = rack_PositionType::toArray($palletRec->position);
                    if (in_array($n, $rackNums)) {
                        $onlyInPriority[$k] = $palletRec;
                    }
                }
                $onPriority = arr::sumValuesArray($onlyInPriority, 'quantity');
                if ($onPriority >= $requiredQuantityOnZones) {
                    $pallets = $onlyInPriority;
                }
            }

            // 3.2) Ако сумата по палетите не стига – добавяме наличното на „Под“
            $quantityOnPallets = arr::sumValuesArray($pallets, 'quantity');
            if ($quantityOnPallets < $requiredQuantityOnZones) {
                $productId            = $pRec->productId ?? null;
                $floorQuantity        = rack_Products::getFloorQuantity($productId, $batch, $storeId);
                $floorWaitingQuantity = rack_Pallets::getSumInZoneMovements($productId, $batch, null, 'waiting', $storeId);
                $floorPendingQuantity = rack_Pallets::getSumInZoneMovements($productId, $batch, null, 'pending', $storeId);
                $floorQuantity       -= $floorWaitingQuantity;
                $floorQuantity       -= $floorPendingQuantity;
                if ($floorQuantity > 0) {
                    $pallets[$floor] = (object) array('quantity' => $floorQuantity, 'position' => $floor);
                }
            }

            // За ver1 ще ни трябва масив позиция=>количество
            $palletsArr = array();
            foreach ($pallets as $obj) {
                $palletsArr[$obj->position] = $obj->quantity;
            }
            if (!count($palletsArr) && !count($pallets)) {
                continue;
            }

            // 4) Разпределение (според стратегията)
            $allocatedPallets      = array(); // за ver1/ver2
            $allocatedPalletsBase  = array(); // за ver3 (в базова мярка)

            if (rack_Setup::get('PICKUP_STRATEGY') == 'ver2') {

                // Опаковки на продукта (само product packagings + основна мярка)
                if (!array_key_exists($pRec->productId, static::$cache)) {
                    $packQuery = cat_products_Packagings::getQuery();
                    $packQuery->EXT('type', 'cat_UoM', 'externalName=type,externalKey=packagingId');
                    $packQuery->where("#productId = {$pRec->productId} AND #type = 'packaging' AND #state != 'closed'");
                    $packQuery->show('quantity,packagingId');
                    $packagings = array();
                    while ($packRec = $packQuery->fetch()) {
                        $packagings[$packRec->packagingId] = $packRec;
                    }
                    if (!countR($packagings)) {
                        $measureId = cat_Products::fetchField($pRec->productId, 'measureId');
                        $packagings[] = (object) array('packagingId' => $measureId, 'quantity' => 1);
                    }
                    static::$cache[$pRec->productId] = $packagings;
                }

                $allocatedPallets = rack_MovementGenerator2::mainP2Q(
                    $pallets,
                    $pRec->zones,
                    static::$cache[$pRec->productId],
                    null,
                    null,
                    $storeId
                );

            } elseif ($useVer3) {
                // ver3: MG3 върху агрегирани базови нужди; после обратно разцепване по опаковки
                if (!array_key_exists($pRec->productId, static::$cache)) {
                    $packQuery = cat_products_Packagings::getQuery();
                    $packQuery->EXT('type', 'cat_UoM', 'externalName=type,externalKey=packagingId');
                    $packQuery->where("#productId = {$pRec->productId} AND #type = 'packaging' AND #state != 'closed'");
                    $packQuery->show('quantity,packagingId');
                    $packagings = array();
                    while ($packRec = $packQuery->fetch()) {
                        $packagings[$packRec->packagingId] = $packRec;
                    }
                    if (!countR($packagings)) {
                        $measureId = cat_Products::fetchField($pRec->productId, 'measureId');
                        $packagings[] = (object) array('packagingId' => $measureId, 'quantity' => 1);
                    }
                    static::$cache[$pRec->productId] = $packagings;
                }
                $packagings = static::$cache[$pRec->productId];

                // 4.1) MG3 алокация по базови агрегирани нужди
                $allocatedPalletsBase = rack_MovementGenerator3::mainP2Q(
                    $pallets,
                    $zonesForMg,     // вече в базова мярка
                    $packagings,     // само продуктови опаковки + основна мярка
                    null,
                    null,
                    $storeId
                );

                // 4.2) Карта на „зона → заявени опаковки“
                $requestedMap = rack_Ver3Base::requestedByZoneBaseMap($expected, $pRec->productId, $batch);

                // 4.3) Описание на опаковките (packId => qtyInBase)
                $packsDesc = rack_Ver3Base::getPacksDescMap($pRec->productId);

                // 4.4) Разцепване на базовата алокация по опаковки
                $__byPack = rack_Ver3Base::splitAllocatedToPackaged(
                    $pRec->productId,
                    $allocatedPalletsBase,
                    $packsDesc,
                    $requestedMap
                );

            } else {
                // ver1
                $allocatedPallets = rack_MovementGenerator::mainP2Q($palletsArr, $pRec->zones);
            }

            // 5) Изграждане на движения
            if ($useVer3) {
                $movements = array();
                if (is_array($__byPack)) {
                    foreach ($__byPack as $__packId => $__allocArr) {
                        if (!is_array($__allocArr) || !count($__allocArr)) continue;

                        $mm = rack_MovementGenerator::getMovements(
                            $__allocArr,
                            $pRec->productId,
                            $__packId,
                            $batch,
                            $storeId,
                            $workerId,
                            $currentZoneId
                        );

                        if (is_array($mm) && count($mm)) {
                            $movements = array_merge($movements, $mm);
                        }
                    }
                } else {
                    // fallback – ако по някаква причина няма разделяне по опаковки
                    $fallbackPackId = cat_Products::fetchField($pRec->productId, 'measureId');
                    $movements = rack_MovementGenerator::getMovements(
                        $allocatedPalletsBase,
                        $pRec->productId,
                        $fallbackPackId,
                        $batch,
                        $storeId,
                        $workerId,
                        $currentZoneId
                    );
                }

                // запис на движенията (системен потребител)
                $isOriginalSystemUser = core_Users::isSystemUser();
                if (!$isOriginalSystemUser) core_Users::forceSystemUser();
                foreach ($movements as $movementRec) {
                    rack_Movements::save($movementRec);
                }
                if (!$isOriginalSystemUser) core_Users::cancelSystemUser();

            } else {
                // ver1 / ver2: стандартен път
                $movements = rack_MovementGenerator::getMovements(
                    $allocatedPallets,
                    $pRec->productId,
                    $pRec->packagingId,
                    $batch,
                    $storeId,
                    $workerId,
                    $currentZoneId
                );

                $isOriginalSystemUser = core_Users::isSystemUser();
                if (!$isOriginalSystemUser) core_Users::forceSystemUser();
                foreach ($movements as $movementRec) {
                    rack_Movements::save($movementRec);
                }
                if (!$isOriginalSystemUser) core_Users::cancelSystemUser();
            }
        } // край foreach $iterProducts
    }


    /**
     * Екшън за ръчно премахване на документ от зоната
     */
    public function act_manualclearzone()
    {
        $this->requireRightFor('manualclearzone');
        expect($containerId = Request::get('containerId', 'int'));
        $Document = doc_Containers::getDocument($containerId);
        $this->requireRightFor('manualclearzone', (object)array('containerId' => $containerId));

        rack_Zones::clearZone($containerId);
        $Document->getInstance()->logWrite("Ръчно премахване на контиран документ от зона", $Document->that);

        followRetUrl(null, '|Документа е премахнат успешно от зоната|*');
    }


    /**
     * Премахване на документ от зоната
     *
     * @return void
     */
    public function act_Removedocument()
    {
        // Проверка на права
        $this->requireRightFor('removedocument');
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('removedocument', $rec);
        $document = doc_Containers::getDocument($rec->containerId);

        if(rack_Movements::fetch("LOCATE('|{$rec->id}|', #zoneList) AND (#state = 'waiting' OR #state = 'active')")){
            followRetUrl(null, "|По документа има Запазени или Започнати движения! Документът може да бъде премахнат след отказването им|*!", 'error');
        }

        // Зоната се нотифицира, че документът е премахнат от нея
        static::updateZone($rec->id, $rec->containerId, true);
        $document->getInstance()->logWrite('Премахване от зона', $document->that);

        followRetUrl(null, '|Документът е премахнат от зоната');
    }


    /**
     * Връща очакваните артикули по зони с документи
     *
     * @param int $storeId
     * @param array|null $zoneIds - ид-та само на избраните зони
     * @param array|null $productIds - ид-та само на избраните артикули или null за всички
     *
     * @return stdClass $res
     */
    private static function getExpectedProducts($storeId, $zoneIds, $productIds = null)
    {
        $productIds = arr::make($productIds, true);
        $res = (object)array('products' => array());
        $res->zones = (is_numeric($zoneIds)) ? array($zoneIds => $zoneIds) : ((is_array($zoneIds)) ? $zoneIds : array());
        
        // Работим ли с новия генератор на движения ver.3?
        $useVer3 = (rack_Setup::get('PICKUP_STRATEGY') == 'ver3');

        $dQuery = rack_ZoneDetails::getQuery();
        $dQuery->EXT('storeId', 'rack_Zones', 'externalName=storeId,externalKey=zoneId');
        $dQuery->where("#documentQuantity IS NOT NULL AND #storeId = {$storeId}");
        if(countR($productIds)){
            $dQuery->in('productId', $productIds);
        }

        $zoneMovements = array();
        if (isset($zoneIds)) {
            $zoneIds = arr::make($zoneIds, true);
            $dQuery->in('zoneId', $zoneIds);

            $mQuery = rack_Movements::getQuery();

            /* ВЕР.3: търсим движения за зоните, които са променени от ПОТРЕБИТЕЛ,
             * за да отчетем върнати/запазени от човек (а не от системата).
             * Вземаме всякакво състояние ≠ 'closed', но по-надолу приспадаме
             * САМО не-активните, защото активните вече са в movementQuantity.
             */
            $mQuery->where("#state IN ('pending','waiting','active')");
            $mQuery->where("#modifiedBy != " . core_Users::SYSTEM_USER);

            $mQuery->likeKeylist('zoneList', keylist::fromArray($zoneIds));

            if (countR($productIds)) {
                $mQuery->in('productId', $productIds);
            }

            $zoneMovements = $mQuery->fetchAll();
        }

        while ($dRec = $dQuery->fetch()) {
            $notActiveQuantity = 0;
            array_walk($zoneMovements, function ($a) use ($dRec, &$notActiveQuantity) {
                if ($dRec->productId == $a->productId && $dRec->batch == $a->batch) {

                    // Активните НЕ ги приспадаме тук (вече са в movementQuantity на детайла)
                    if ($a->state == 'active') return;

                    $zones = rack_Movements::getZoneArr($a);

                    $quantityInZoneArr = array_values(array_filter($zones, function ($z) use ($dRec) {
                        return $z->zone == $dRec->zoneId;
                    }));

                    if (isset($quantityInZoneArr[0]) && is_object($quantityInZoneArr[0])) {
                        // към БАЗОВА мярка → умножаваме по quantityInPack
                        $notActiveQuantity += $quantityInZoneArr[0]->quantity * $a->quantityInPack;
                    }
                }
            });

            // Участват само тези по които се очакват още движения
            if ($useVer3) {
                // ver.3: movementQuantity ще се приспадне по-късно чрез rack_Ver3Base::subtractDoneBaseForAllZoneDocsOptimized()
                // тук приспадаме само „ръчно“ запазеното/върнатото (notActiveQuantity)
                $needed = $dRec->documentQuantity - $notActiveQuantity;
            } else {
                // ver.1/2: старото поведение – приспадаме и movementQuantity
                $needed = $dRec->documentQuantity - $dRec->movementQuantity - $notActiveQuantity;
            }

            if (empty($needed) || $needed < 0) continue;

            $key = "{$dRec->productId}|{$dRec->packagingId}|{$dRec->batch}";
            if (!array_key_exists($key, $res->products)) {
                $res->products[$key] = (object)array(
                    'productId'    => $dRec->productId,
                    'packagingId'  => $dRec->packagingId,
                    'zones'        => array(),
                    'batch'        => $dRec->batch
                );
                $res->zones[$dRec->zoneId] = $dRec->zoneId;
            }

            // тук вече използваме изчисленото $needed, а не повтаряме формулата
            $res->products[$key]->zones[$dRec->zoneId] = ($res->products[$key]->zones[$dRec->zoneId] ?? 0) + $needed;
        }

        return $res;
    }


    /**
     * Връща Урл към списъка на зоните филтрирани по зона и група
     *
     * @param mixed $zoneId - ид или запис на зона
     * @return array $url - урл-то
     */
    public static function getUrlArr($zoneId)
    {
        $zoneRec = self::fetchRec($zoneId);
        $grouping = ($zoneRec->groupId) ? $zoneRec->groupId : "s{$zoneRec->id}";
        $url = array('rack_Zones', 'list', 'terminal' => 1, 'grouping' => $grouping, "#" => "zone{$zoneRec->id}", 'ret_url' => true);

        if (isset($zoneRec->groupId)) {
            $url['grouping'] = $zoneRec->groupId;
        }

        return $url;
    }


    /**
     * Функция по подразбиране, за връщане на хеша на резултата
     *
     * @param core_Mvc $mvc
     * @param string $res
     * @param string $status
     */
    protected function on_AfterGetContentHash($mvc, &$res, &$status)
    {
        $storeId = store_Stores::getCurrent();

        // Хеша е датата на последна модификация на движенията
        $mQuery = rack_Movements::getQuery();
        $mQuery->where("#storeId = {$storeId}");
        $mQuery->orderBy('modifiedOn=DESC,id=DESC');
        $mQuery->show('modifiedOn,storeId');
        $mQuery->limit(1);
        $rec = $mQuery->fetch();

        $res = $rec ? md5("{$rec->storeId}|{$rec->modifiedOn}|{$rec->id}") : md5("{$storeId}|");

    }


    /**
     * Има ли запазени движения в зоната
     *
     * @param $containerId
     * @return bool
     */
    public static function hasRackMovements($containerId)
    {
        // Има ли нагласени количества за артикула в зоната?
        $zQuery = rack_ZoneDetails::getQuery();
        $zQuery->XPR('movementQuantityRound', 'varchar', 'ROUND(COALESCE(#movementQuantity, 0), 3)');
        $zQuery->EXT('containerId', 'rack_Zones', 'externalName=containerId,externalKey=zoneId');
        $zQuery->where("#containerId = {$containerId} AND #movementQuantityRound != 0");
        $zQuery->show('id');
        $rec = $zQuery->fetch();

        return is_object($rec);
    }


    /**
     * Линк към зоната
     *
     * @param int $zoneId               - ид на зона
     * @param bool $showGroup           - да се показва ли групата на зоната или не
     * @param false|string $makeLink    - false да не е линк, single за линк към сингъла и terminal за линк към терминала
     * @param string|null $class        - с какъв клас да е елемента
     * @return string|null   $zoneTitle - заглавие на зоната
     */
    public static function getDisplayZone($zoneId, $showGroup = false, $makeLink = 'terminal', $class = 'zoneMovement')
    {
        if(Mode::is('printing') || Mode::is('text', 'xhtml')) return null;
        $zoneTitle = ($showGroup) ? rack_Zones::getRecTitle($zoneId) : rack_Zones::getVerbal(rack_Zones::fetch($zoneId), 'num');
        $warning = $hint = null;

        // Линк към зоната
        $zoneRec = rack_Zones::fetchRec($zoneId); 
        if($makeLink !== false){
            expect(in_array($makeLink, array('single', 'terminal')));
            $url = array();
            $zRec = rack_Zones::fetchRec($zoneId);
            if(isset($zRec->containerId) && doc_Containers::fetchField($zRec->containerId, 'state') == 'active'){
                if(rack_Zones::haveRightFor('manualclearzone', (object)array('containerId' => $zRec->containerId))){
                    $url = array('rack_Zones', 'manualclearzone', 'containerId' => $zRec->containerId, 'ret_url' => true);
                    $warning = 'Документът трябва ръчно да се премахне от зоната|*!';
                }
            }

            if(!$url){
                if(rack_Zones::haveRightFor('list')){
                    $currentStoreId = store_Stores::getCurrent('id', false);
                    $grouping = ($zoneRec->groupId) ? $zoneRec->groupId : "s{$zoneRec->id}";
                    $url = ($makeLink == 'terminal') ? array('rack_Zones', 'list', 'terminal' => 1, 'grouping' => $grouping) : rack_Zones::getSingleUrlArray($zoneRec->id);
                    if($zoneRec->storeId != $currentStoreId){
                        if(store_Stores::haveRightFor('select', $zoneRec->storeId)){
                            $url = array('store_Stores', 'setCurrent', $zoneRec->storeId, 'ret_url' => $url);
                        } else {
                            $url = array();
                        }
                    }
                }
            }
            
            if (!empty($zoneRec->description)) {
                $hint = rack_Zones::getVerbal($zoneRec, 'description');
            }

            if(countR($url)){
                $backgroundColor = !empty($zoneRec->color) ? $zoneRec->color : rack_Setup::get('DEFAULT_ZONE_COLORS');
                $additionalClass = phpcolor_Adapter::checkColor($backgroundColor, 'dark') ? 'lightText' : 'darkText';
                $zoneTitle = ht::createLink($zoneTitle, $url,false, array("style"=> "color:{$additionalClass}"));
                $zoneTitle->content = str_replace('lightText', '#eceff4', $zoneTitle->content);
                $zoneTitle->content = str_replace('darkText', '#2e3440', $zoneTitle->content);
            }
        }

        // Ако има клас обвива се в него
        if(isset($class)){
            $backgroundColor = !empty($zoneRec->color) ? $zoneRec->color : rack_Setup::get('DEFAULT_ZONE_COLORS');
            $additionalClass = phpcolor_Adapter::checkColor($backgroundColor, 'dark') ? 'lightText' : 'darkText';
            $res = new core_ET("<div class='{$class} {$additionalClass}' style='background-color:{$backgroundColor};'>[#element#]</div>");
            $res->replace($zoneTitle, 'element');
            $zoneTitle = $res->getContent();
            if(isset($hint)){
                $zoneTitle = ht::createHint($zoneTitle, $hint, 'notice', true, array('iconAttr' => 'style=background-color:#fff !important;margin-left:3px;border-radius:8px;'));
            }
        }

        if($warning){
            $zoneTitle = ht::createHint($zoneTitle, $warning, 'warning');
        }

        return $zoneTitle;
    }


    /**
     * Промяне УРЛ-то за редирект след запис
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     */
    protected function on_AfterPrepareRetUrl($mvc, $data)
    {
        if(($data->action ?? null) == 'manage' && $data->form->cmd != 'save_n_new'){
            $data->retUrl = array('rack_Zones', 'list');
        }
    }


    /**
     * Форсиране на синхронизирането на зоната и документа и регенериране на движенията към нея
     *
     * @param int $containerId - ид на контейнер на документ
     * @param stdClass $zoneRec - запис на зона
     * @return void
     */
    public static function forceSync($containerId, $zoneRec)
    {
        // Синхронизиране на документа със зоната
        rack_ZoneDetails::syncWithDoc($zoneRec->id, $containerId);

        // Ще се регенерират движенията само за артикулите в тази зона
        $zdQuery = rack_ZoneDetails::getQuery();
        $zdQuery->XPR('documentQuantityRound', 'double', 'ROUND(COALESCE(#documentQuantity, 0), 2)');
        $zdQuery->XPR('movementQuantityRound', 'double', 'ROUND(COALESCE(#movementQuantity, 0), 2)');
        $zdQuery->where("#zoneId = {$zoneRec->id} AND (#documentQuantityRound != #movementQuantityRound OR #documentQuantityRound = 0)");
        $zdQuery->show('productId');

        $productIdsInZone = arr::extractValuesFromArray($zdQuery->fetchAll(), 'productId');
        rack_Movements::logDebug("RACK ZONE ({$zoneRec->id}) UPDATE '" . implode('|', $productIdsInZone) . "'");
        rack_Zones::pickupAll($zoneRec->storeId, $zoneRec->defaultUserId, $productIdsInZone);
    }
}
