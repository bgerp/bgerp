<?php


/**
 * Плъгин за протоколите за ВОП във входящите фактури - полета, генериране и печат
 *
 * В $loadList трябва да е преди doc_plg_TplManager и plg_Search - куките му се викат след техните:
 * добавя ключовите си думи след plg_Search и определя броя копия при печат след шаблона
 *
 * @category  bgerp
 * @package   purchase
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @see       purchase_VopGenerator
 */
class purchase_plg_Vop extends core_Plugin
{
    /**
     * Полетата, които се въвеждат във формата
     */
    const INPUT_FIELDS = 'vopDate,vopIssueReason,vopVatReason';


    /**
     * След дефиниране на полетата на модела
     */
    public static function on_AfterDescription(core_Mvc $mvc)
    {
        // Във формата секцията е над споделянето. Полетата от една група се редят едно след друго,
        // затова мястото се задава на всички, включително на скритите
        $before = $mvc->getField('sharedUsers', false) ? ',before=sharedUsers' : '';

        // Показват се само при доставчик от ЕС извън нашата държава
        $mvc->FLD('vopIssue', 'enum(yes=Да,no=Не)', 'caption=Протокол за ВОП->Издаване,input=none' . $before);
        $mvc->FLD('vopNumber', 'int', 'caption=Протокол за ВОП->Номер,input=none' . $before);
        $mvc->FLD('vopDate', 'date', 'caption=Протокол за ВОП->Дата,input=none,notChangeableIfHidden,hint=Ако е празна|*&comma; |при генерирането се взима датата на първата складова разписка' . $before);
        $mvc->FLD('vopIssueReason', 'varchar(255)', 'caption=Протокол за ВОП->Основание за издаване,input=none,notChangeableIfHidden,placeholder=Автоматично' . $before);
        $mvc->FLD('vopVatReason', 'varchar(255)', 'caption=Протокол за ВОП->Основание за ДДС,input=none,notChangeableIfHidden,placeholder=Автоматично' . $before);

        $mvc->setDbUnique('vopNumber');
        $mvc->setDbIndex('vopDate');

        setPartIfNot($mvc, 'canGeneratevop', 'acc, ceo');
        setPartIfNot($mvc, 'canPrintvop', 'ceo, purchase, acc');
        setPartIfNot($mvc, 'canResetvop', 'debug');

        $append = array(
            'changableFields' => self::INPUT_FIELDS,
            'fieldsNotToClone' => purchase_VopGenerator::FIELDS,
            'filterDateField' => 'vopDate',
            // Известието не наследява протокола на оригиналната фактура
            'fieldsNotToCopyInNote' => purchase_VopGenerator::FIELDS,
        );
        foreach ($append as $property => $fields) {
            $mvc->{$property} = implode(',', array_keys(arr::make($mvc->{$property} ?? null, true) + arr::make($fields, true)));
        }
    }


    /**
     * След подготовка на редовете в списъка - при филтър "ВОП" и "С издаден ВОП" се показват номерът и датата на протокола
     */
    public static function on_AfterPrepareListRows($mvc, &$data)
    {
        $filterRec = is_object($data->listFilter ?? null) ? ($data->listFilter->rec ?? null) : null;
        if (!is_object($filterRec) || !in_array($filterRec->invType ?? null, array('vop', 'withVop')) || !is_array($data->listFields ?? null)) {

            return;
        }

        $Date = $mvc->getFieldType('vopDate');
        foreach ((array) ($data->rows ?? null) as $id => $row) {
            $rec = $data->recs[$id] ?? null;
            if (is_object($rec) && is_object($row)) {
                $row->vopNumber = !empty($rec->vopNumber) ? self::padNumber($rec->vopNumber) : '';
                $row->vopDate = !empty($rec->vopDate) ? $Date->toVerbal($rec->vopDate) : '';
            }
        }
        arr::placeInAssocArray($data->listFields, array('vopNumber' => 'ВОП->Номер', 'vopDate' => 'ВОП->Дата'), null, 'date');
    }


    /**
     * Показва полетата за ВОП във формата, ако към фактурата се издава протокол
     *
     * @param core_Form $form
     *
     * @return void
     */
    protected static function showFields($form)
    {
        $rec = $form->rec;
        $scopeRec = clone $rec;
        if (empty($scopeRec->contragentCountryId) && !empty($rec->folderId)) {
            $cData = doc_Folders::getContragentData($rec->folderId);
            $scopeRec->contragentCountryId = $cData->countryId ?? null;
        }

        if (purchase_VopGenerator::isInScope($scopeRec)) {
            foreach (arr::make(self::INPUT_FIELDS) as $field) {
                $form->setField($field, 'input');
            }

            // Празните основания се попълват от настройките при генерирането на протокола
            $issueReason = purchase_Setup::get('VOP_ISSUE_REASON');
            $form->setSuggestions('vopIssueReason', array('' => '', $issueReason => $issueReason));
            $goodsReason = purchase_Setup::get('VOP_VAT_REASON_GOODS');
            $servicesReason = purchase_Setup::get('VOP_VAT_REASON_SERVICES');
            $form->setSuggestions('vopVatReason', array('' => '', $goodsReason => $goodsReason, $servicesReason => $servicesReason));
        }
    }


    /**
     * При редакция обхватът на ВОП се определя по данните от записаната фактура
     */
    public static function on_AfterPrepareEditForm($mvc, &$data)
    {
        if (!empty($data->form->rec->id)) {
            self::showFields($data->form);
        }
    }


    /**
     * При нова фактура режимът на ДДС вече е попълнен от покупката, преди въвеждане на полетата
     */
    public static function on_AfterPrepareNewInvoiceForm($mvc, $form)
    {
        self::showFields($form);
    }


    /**
     * След изпращане на формата - датата на издаден протокол се променя само в рамките на месеца му
     */
    public static function on_AfterInputEditForm($mvc, &$form)
    {
        $rec = &$form->rec;

        // При клониране ид-то е на оригинала, а новата фактура още няма протокол
        if (!$form->isSubmitted() || empty($rec->id) || !empty($form->_cloneForm)) {

            return;
        }

        $exRec = $mvc->fetch($rec->id, 'vopNumber,vopDate');
        if (is_object($exRec) && !empty($exRec->vopNumber)) {
            if (empty($rec->vopDate) || substr($rec->vopDate, 0, 7) != substr($exRec->vopDate ?? '', 0, 7)) {
                $form->setError('vopDate', 'Датата на издаден протокол за ВОП може да се променя само в рамките на същия месец|*!');
            }
        }
    }


    /**
     * Преди запис - преизчислява дали към фактурата се издава протокол според държавата и ДДС-то ѝ
     */
    public static function on_BeforeSave($mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        // Само при запис на целия документ - частичните записи не носят държавата
        if (!empty($fields) || !property_exists($rec, 'contragentCountryId') || !property_exists($rec, 'vatRate')) {

            return;
        }

        if (purchase_VopGenerator::isInScope($rec)) {
            $rec->vopIssue = 'yes';

            return;
        }

        // Извън обхвата полетата остават празни, освен ако вече има издаден протокол
        $exNumber = $rec->vopNumber ?? null;
        if (!property_exists($rec, 'vopNumber') && !empty($rec->id)) {
            $exNumber = $mvc->fetchField((int) $rec->id, 'vopNumber');
        }
        if (empty($exNumber)) {
            foreach (arr::make(purchase_VopGenerator::FIELDS) as $field) {
                $rec->{$field} = null;
            }
        }
    }


    /**
     * Добавя номера на протокола към ключовите думи - и с водещите нули, както се печата
     */
    public static function on_AfterGetSearchKeywords($mvc, &$res, $rec)
    {
        if (!empty($rec->vopNumber)) {
            $res .= ' ' . $rec->vopNumber . ' ' . self::padNumber($rec->vopNumber);
        }
    }


    /**
     * Протоколът за ВОП се печата в едно копие, независимо от настройката на шаблона на фактурата
     */
    public static function on_AfterGetCopiesOnPrint($mvc, &$res, $id)
    {
        if (Mode::is('vopPrint')) {
            $res = 1;
        }
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    public static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (!empty($rec->vopNumber)) {
            $row->vopNumber = self::padNumber($rec->vopNumber);
        }

        // Предупреждение, ако датата на издадения протокол се разминава със складовия документ
        if (isset($fields['-single']) && !Mode::isReadOnly() && !empty($rec->vopNumber) && !empty($rec->vopDate) && ($rec->state ?? null) == 'active') {
            $fromDocument = false;
            $docDate = purchase_VopGenerator::getDefaultDate($rec, $fromDocument);
            if ($fromDocument && $docDate != $rec->vopDate) {
                $docDateVerbal = $mvc->getFieldType('vopDate')->toVerbal($docDate);
                $row->vopDate = ht::createHint($row->vopDate ?? '', "Датата на складовия документ по сделката е|*: {$docDateVerbal}", 'warning', false);
            }
        }

        // Ред "Протокол за ВОП" в единичния изглед: номер и дата, а докато няма номер - n/a
        if (isset($fields['-single'])) {
            $info = null;
            if (!empty($rec->vopNumber)) {
                $info = new core_ET('№ <b>[#number#]</b> / [#date#]');
                $info->replace($row->vopNumber, 'number');
            } elseif (purchase_VopGenerator::isInScope($rec)) {
                $info = new core_ET("<span class='red'>n/a</span><!--ET_BEGIN date--> / [#date#]<!--ET_END date-->");
            }

            if (is_object($info)) {
                if (!empty($rec->vopDate)) {
                    $info->replace($row->vopDate ?? '', 'date');
                }
                $row->vopInfo = $info;
            }
        }
    }


    /**
     * Номерът на протокола с водещи нули
     *
     * @param int $number
     *
     * @return string
     */
    public static function padNumber($number)
    {
        return str_pad($number ?? '', 10, '0', STR_PAD_LEFT);
    }


    /**
     * След изчисляването на необходимите роли за действието
     */
    public static function on_AfterGetRequiredRoles($mvc, &$res, $action, $rec = null, $userId = null)
    {
        if (in_array($action, array('generatevop', 'resetvop')) && !purchase_VopGenerator::isNumberingSet()) {
            $res = 'no_one';
        }

        if ($action == 'generatevop' && isset($rec)) {
            if (($rec->state ?? null) != 'active' || !empty($rec->vopNumber) || !purchase_VopGenerator::isInScope($rec)) {
                $res = 'no_one';
            }
        }

        if ($action == 'printvop' && isset($rec)) {
            if (($rec->state ?? null) != 'active' || empty($rec->vopNumber)) {
                $res = 'no_one';
            }
        }
    }


    /**
     * След подготовка на тулбара на единичния изглед
     */
    public static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        $rec = $data->rec;

        if ($mvc->haveRightFor('generatevop', $rec)) {
            $data->toolbar->addBtn('ВОП', array($mvc, 'generatevop', 'id' => $rec->id, 'ret_url' => true), 'ef_icon=img/16/page_add.png,title=Генериране на протокол за вътреобщностно придобиване,row=2');
        }

        if ($mvc->haveRightFor('printvop', $rec)) {
            $data->toolbar->addBtn('Печат ВОП', array($mvc, 'printvop', $rec->id, 'Printing' => 'yes'), 'ef_icon=img/16/print_go.png,title=Разпечатване на протокола за вътреобщностно придобиване,target=_blank');
        }
    }


    /**
     * След подготовка на тулбара на списъчния изглед
     */
    public static function on_AfterPrepareListToolbar($mvc, &$res, $data)
    {
        if ($mvc->haveRightFor('generatevop')) {
            $data->toolbar->addBtn('ВОП', array($mvc, 'generatevop', 'ret_url' => true), 'ef_icon=img/16/page_add.png,title=Генериране на протоколите за вътреобщностно придобиване за избран месец,row=2');
        }

        if ($mvc->haveRightFor('printvop')) {
            $data->toolbar->addBtn('Печат на ВОП', array($mvc, 'printvops', 'ret_url' => true), 'ef_icon=img/16/print_go.png,title=Разпечатване на всички протоколи за вътреобщностно придобиване за избран месец');
        }

        if ($mvc->haveRightFor('resetvop')) {
            $data->toolbar->addBtn('Нулиране на ВОП', array($mvc, 'resetvop', 'ret_url' => true), 'ef_icon=img/16/bug.png,title=Изтриване на номерата и датите на всички протоколи за ВОП и генерирането им отначало,warning=Наистина ли желаете да изтриете номерата и датите на всички протоколи за ВОП и да ги генерирате отначало?');
        }
    }


    /**
     * Екшъните за генериране, печат и нулиране на протоколите
     */
    public static function on_BeforeAction($mvc, &$res, $action)
    {
        $actions = array('generatevop' => 'actGenerate', 'printvop' => 'actPrint', 'printvops' => 'actPrintAll', 'resetvop' => 'actReset');
        $action = strtolower($action);
        if (!isset($actions[$action])) {

            return;
        }

        // След false останалите плъгини не се викат, а plg_Printing е след този - режимът за печат се включва тук
        if (Request::get('Printing')) {
            Mode::set('wrapper', 'page_Print');
            Mode::set('printing');
        }

        $res = self::{$actions[$action]}($mvc);

        return false;
    }


    /**
     * Опции за избор на месец - текущият и предходните, но не преди месеца на началната дата за ВОП
     *
     * @param int $count
     *
     * @return array
     */
    protected static function getMonthOptions($count = 24)
    {
        $startDate = purchase_Setup::get('VOP_START_DATE');
        $startMonth = !empty($startDate) ? substr(dt::verbal2mysql($startDate, false), 0, 7) : null;

        $options = array();
        $first = dt::mysql2verbal(dt::today(), 'Y-m-01');
        for ($i = 0; $i < $count; $i++) {
            $date = dt::addMonths(-1 * $i, $first, false);
            $month = substr($date, 0, 7);

            // Текущият месец остава винаги, за да не е празен изборът
            if ($i && isset($startMonth) && $month < $startMonth) {
                break;
            }
            $options[$month] = dt::mysql2verbal($date, 'm.Y');
        }

        return $options;
    }


    /**
     * Добавя към формата избор на месец - по подразбиране предходният
     *
     * @param core_Form $form
     *
     * @return void
     */
    protected static function addMonthField($form)
    {
        $form->FLD('month', 'varchar(7)', 'caption=Месец,mandatory,silent');
        $options = self::getMonthOptions();
        $form->setOptions('month', $options);

        // Месецът може да дойде от линк (напр. от експорт), иначе е предходният
        $keys = array_keys($options);
        $default = $keys[1] ?? $keys[0];
        $month = Request::get('month', 'varchar');
        if (!empty($month) && !isset($options[$month])) {
            // Невъзможният месец се заменя и в заявката - иначе формата пак го чете и дава грешка
            Request::push(array('month' => $default));
            if (preg_match('/^\d{4}-\d{2}$/', $month)) {
                $monthVerbal = dt::mysql2verbal("{$month}-01", 'm.Y');
                core_Statuses::newStatus("|Протоколи за ВОП за|* {$monthVerbal} |не се генерират - месецът е преди началната дата в настройките на покупките|*!", 'warning');
            }
        }
        $form->input('month', 'silent');
        $form->setDefault('month', $default);
    }


    /**
     * Генериране на протоколи за ВОП - за избран месец или за една фактура
     */
    protected static function actGenerate($mvc)
    {
        $mvc->requireRightFor('generatevop');
        $id = Request::get('id', 'int');
        $retUrl = getRetUrl();
        if (empty($retUrl)) {
            $retUrl = array($mvc, 'list');
        }

        $form = cls::get('core_Form');
        if (!empty($id)) {
            expect($rec = $mvc->fetch($id));
            $mvc->requireRightFor('generatevop', $rec);
            $form->title = 'Генериране на протокол за ВОП към|* ' . $mvc->getHyperlink($rec->id, true);
        } else {
            $form->title = 'Генериране на протоколи за ВОП';
            self::addMonthField($form);
        }
        $form->input();

        $noInvoicesMsg = 'Няма фактури, за които да се генерират протоколи за ВОП|*!';
        $noDeliveryMsg = 'Към фактурата няма контирана доставка. Контирайте складовия документ или въведете датата на протокола ръчно|*!';
        $from = $to = $res = null;
        if (!empty($id)) {
            // За една фактура няма какво да се въвежда - пречката се съобщава и се връща обратно
            $res = purchase_VopGenerator::prepare(null, null, $id);
            if (!empty($res->error) || !countR($res->recs)) {
                $msg = !empty($res->error) ? $res->error : (countR($res->noDelivery) ? $noDeliveryMsg : $noInvoicesMsg);
                followRetUrl($retUrl, '|' . $msg, 'error');
            }
        } elseif ($form->isSubmitted()) {
            expect(preg_match('/^\d{4}-\d{2}$/', $form->rec->month ?? ''));
            $from = "{$form->rec->month}-01";
            $to = dt::getLastDayOfMonth($from);

            $res = purchase_VopGenerator::prepare($from, $to);

            $error = null;
            if (!empty($res->error)) {
                $error = $res->error;
            } elseif (!countR($res->recs)) {
                $error = "{$noInvoicesMsg} |Вече издадени протоколи за периода|*: " . self::getIssuedList($mvc, $from, $to);
            }

            $warnings = array();

            // Фактури от месеца без доставка - не получават протокол сега
            if (countR($res->noDelivery)) {
                $list = self::getLinksList($mvc, $res->noDelivery);
                $warnings[] = "Фактури с дата през месеца без доставка|*: {$list}. |Проверете дали доставката не е пропусната. Ако е през следващ месец, протоколът ще се генерира тогава|*!";
            }

            // Известия без документ за връщане - взимат собствената си дата
            if (countR($res->noDoc)) {
                $list = self::getLinksList($mvc, $res->noDoc);
                $warnings[] = "Известия без документ за връщане|*: {$list}. |Протоколите им ще се запишат с датата на известието|*!";
            }

            // Формата пази по едно съобщение на поле - грешката и предупрежденията се обединяват
            if (isset($error)) {
                $form->setError('month', implode('|*<br>|', array_merge(array($error), $warnings)));
            } elseif (countR($warnings)) {
                $form->setWarning('month', implode('|*<br>|', $warnings));
            }
        }

        // Има преглед само ако изборът е приет без грешки
        $preview = !empty($id) || $form->isSubmitted();

        if ($preview && $form->cmd == 'generate') {
            $res = purchase_VopGenerator::generate($from, $to, $id);
            if (!empty($res->error) || !countR($res->recs)) {
                followRetUrl($retUrl, '|' . (!empty($res->error) ? $res->error : $noInvoicesMsg), 'error');
            }

            $count = countR($res->recs);
            $mvc->logWrite('Генериране на протоколи за ВОП');
            followRetUrl($retUrl, "|Генерирани протоколи за ВОП|*: {$count}, |от|* №" . self::padNumber($res->firstNumber) . ' |до|* №' . self::padNumber($res->lastNumber) . '!');
        }

        if ($preview) {
            $issued = isset($from) ? self::getIssuedList($mvc, $from, $to) : null;
            $form->info = self::renderPreview($mvc, $res, $issued);
            if (empty($id)) {
                $form->setReadOnly('month');
            }
            $form->toolbar->addSbBtn('Генериране', 'generate', 'ef_icon = img/16/star_2.png, title = Записване на номерата и датите на протоколите');
        } else {
            $form->toolbar->addSbBtn('Напред', 'preview', 'class=btn-next fright, ef_icon=img/16/arrow_right.png, title = Преглед на протоколите, които ще се генерират');
        }
        $form->toolbar->addBtn('Отказ', $retUrl, 'ef_icon = img/16/close-red.png, title=Прекратяване на действията');

        return $mvc->renderWrapping($form->renderHtml());
    }


    /**
     * Брой и номера на издадените протоколи за периода - номерата са връзки към фактурите
     *
     * @param core_Mvc $mvc
     * @param string   $from
     * @param string   $to
     * @param int      $limit
     *
     * @return string
     */
    protected static function getIssuedList($mvc, $from, $to, $limit = 30)
    {
        $issued = purchase_VopGenerator::getIssued($from, $to);
        $count = countR($issued);
        $res = "<b>{$count}</b>";
        if (!$count) {

            return $res;
        }

        $links = array();
        foreach (array_slice($issued, 0, $limit, true) as $invoiceId => $number) {
            $number = self::padNumber($number);
            if ($mvc->haveRightFor('single', $invoiceId)) {
                $link = ht::createLink($number, array($mvc, 'single', $invoiceId));
                $number = ($link instanceof core_ET) ? $link->getContent() : $link;
            }
            $links[] = $number;
        }
        $more = $count - countR($links);

        return $res . ' - ' . implode(', ', $links) . ($more > 0 ? " ... (+{$more})" : '');
    }


    /**
     * Списък с връзки към първите няколко фактури
     *
     * @param core_Mvc $mvc
     * @param array    $ids
     * @param int      $limit
     *
     * @return string
     */
    protected static function getLinksList($mvc, $ids, $limit = 10)
    {
        $links = array();
        foreach (array_slice($ids, 0, $limit) as $invoiceId) {
            $link = $mvc->getLink($invoiceId, 0);
            $links[] = ($link instanceof core_ET) ? $link->getContent() : $link;
        }
        $more = countR($ids) - countR($links);

        return implode(', ', $links) . ($more > 0 ? " ... (+{$more})" : '');
    }


    /**
     * Показва какво ще се генерира
     *
     * @param core_Mvc $mvc
     * @param stdClass $res    - резултатът от purchase_VopGenerator::prepare()
     * @param string|null $issued - вече издадените протоколи за периода, готови за показване
     *
     * @return core_ET
     */
    protected static function renderPreview($mvc, $res, $issued = null)
    {
        $html = '';
        $count = countR($res->recs);
        if ($count) {
            $firstNumber = self::padNumber($res->firstNumber);
            $lastNumber = self::padNumber($res->lastNumber);
            $html = "<div class='formNotice'>" . tr("|Ще се генерират|* <b>{$count}</b> |протокола|*, |от|* №<b>{$firstNumber}</b> |до|* №<b>{$lastNumber}</b>") . '</div>';

            // Типовете подравняват колоните в стандартната таблица
            $fieldset = cls::get('core_FieldSet');
            $fieldset->FLD('rowNumber', 'int');
            $fieldset->FLD('vopNumber', 'varchar', 'tdClass=centered');
            $fieldset->FLD('vopDate', 'date');
            $fieldset->FLD('date', 'date');
            $fieldset->FLD('amount', 'double(decimals=2)');

            $Date = core_Type::getByName('date');
            $Varchar = core_Type::getByName('varchar');
            $Double = core_Type::getByName('double(decimals=2)');
            $rows = array();
            $rowNumber = 0;
            foreach ($res->recs as $rec) {
                $vopDate = $Date->toVerbal($rec->vopDate);
                if (isset($res->noDoc[$rec->id])) {
                    $vopDate .= " <span class='red'>*</span>";
                }

                $rate = !empty($rec->displayRate) ? $rec->displayRate : ($rec->rate ?? null);
                $amount = ($rec->dealValue ?? 0) - ($rec->discountAmount ?? 0);
                $amount = !empty($rate) ? $amount / $rate : $amount;

                $rows[$rec->id] = (object) array(
                    'rowNumber' => ++$rowNumber,
                    'vopNumber' => '<b>' . self::padNumber($rec->vopNumber) . '</b>',
                    'vopDate' => $vopDate,
                    'document' => $mvc->getLink($rec->id, 0),
                    'date' => $Date->toVerbal($rec->date ?? null),
                    'contragent' => $Varchar->toVerbal($rec->contragentName ?? ''),
                    'country' => !empty($rec->contragentCountryId) ? $mvc->getVerbal($rec, 'contragentCountryId') : '',
                    'amount' => $Double->toVerbal($amount) . " <span class='cCode'>" . $Varchar->toVerbal($rec->currencyId ?? '') . '</span>',
                );
            }

            $table = cls::get('core_TableView', array('mvc' => $fieldset));
            $tableTpl = $table->get($rows, 'rowNumber=№,vopNumber=Протокол->Номер,vopDate=Протокол->Дата,document=Документ->Номер,date=Документ->Дата,contragent=Доставчик->Име,country=Доставчик->Държава,amount=Без ДДС');
            $html .= "<div style='margin:10px 0;'>" . (($tableTpl instanceof core_ET) ? $tableTpl->getContent() : $tableTpl) . '</div>';

            if (countR($res->noDoc)) {
                $html .= "<div class='formNotice'><span class='red'>*</span> " . tr('Няма документ за връщане - датата е на известието') . '</div>';
            }
        }

        if (isset($issued)) {
            $html .= "<div class='formNotice'>" . tr("|Вече издадени протоколи за периода|*: {$issued}") . '</div>';
        }

        if (!empty($res->earlier)) {
            $html .= "<div class='formNotice'>" . tr("|Фактури без протокол с по-ранна дата|*: <b>{$res->earlier}</b>") . '</div>';
        }

        return new core_ET('[#1#]', $html);
    }


    /**
     * Дебъг: изтрива номерата и датите на всички протоколи за ВОП и ги генерира отначало
     */
    protected static function actReset($mvc)
    {
        $mvc->requireRightFor('resetvop');
        expect(haveRole('debug'));
        core_App::setTimeLimit(600);

        $res = purchase_VopGenerator::reset();
        $mvc->logWrite('Нулиране на протоколите за ВОП');
        if (!empty($res->error)) {
            followRetUrl(array($mvc, 'list'), '|' . $res->error, 'error');
        }

        $count = countR($res->recs);
        $msg = "|Протоколите за ВОП са генерирани отначало|*: {$count}";
        if ($count) {
            $msg .= ', |от|* №' . self::padNumber($res->firstNumber) . ' |до|* №' . self::padNumber($res->lastNumber);
        }
        followRetUrl(array($mvc, 'list'), $msg . '|*!');
    }


    /**
     * Рендира протокола за ВОП към фактурата
     *
     * @param core_Mvc $mvc
     * @param stdClass $invoiceRec
     *
     * @return core_ET
     */
    protected static function renderVop($mvc, $invoiceRec)
    {
        $invoiceRec = clone $invoiceRec;
        $modeDepth = 0;

        // sudo слага свой режим в стека - влиза се първо в него и се излиза последно
        $sudoUser = core_Users::sudo($invoiceRec->createdBy);

        try {
            Mode::push('text', 'xhtml');
            $modeDepth++;
            Mode::push('inlineDocument', true);
            $modeDepth++;
            Mode::push('vopPrint', true);
            $modeDepth++;

            // Да се рендира като с отделно ДДС
            $invoiceRec->vatRate = 'separate';

            // QR кодът на разпечатката да отваря протокола, а не фактурата (виж on_BeforeGetDocumentBody)
            if (Request::get('Printing')) {
                Mode::push('doclogActionData', array('vopPrint' => true) + (array) Mode::get('doclogActionData'));
                $modeDepth++;
            }

            Mode::push('preventChangeTemplateOnPrint', true);
            $modeDepth++;
            $data = $mvc->prepareDocument($invoiceRec, (object) array('rec' => $invoiceRec));
            Mode::pop('preventChangeTemplateOnPrint');
            $modeDepth--;

            $data->singleLayout = getTplFromFile('purchase/tpl/VatProtocol.shtml');

            Mode::push("singleLayout-{$mvc->className}{$invoiceRec->id}", getTplFromFile('purchase/tpl/VatProtocol.shtml'));
            $modeDepth++;
            $tpl = $mvc->renderDocument($invoiceRec->id, $data);
        } finally {
            while ($modeDepth-- > 0) {
                Mode::pop();
            }
            core_Users::exitSudo($sudoUser);
        }

        return $tpl;
    }


    /**
     * Външният изглед по QR кода от разпечатан протокол показва протокола, а не фактурата
     *
     * @param core_Mvc      $mvc
     * @param core_ET|null  $res
     * @param int           $id
     * @param string        $mode
     * @param stdClass|null $options - данните на екшъна за печат (bgerp_L::getDocOptions)
     */
    public static function on_BeforeGetDocumentBody($mvc, &$res, $id, $mode = 'html', $options = null)
    {
        if (empty($options->vopPrint) || $mode != 'xhtml') {

            return;
        }

        $res = self::renderVop($mvc, $mvc->fetchRec($id));

        return false;
    }


    /**
     * Печат на протокола за ВОП към една фактура
     */
    protected static function actPrint($mvc)
    {
        $mvc->requireRightFor('printvop');
        expect($id = Request::get('id', 'int'));
        expect($rec = $mvc->fetch($id));
        $mvc->requireRightFor('printvop', $rec);
        $mvc->requireRightFor('single', $rec);

        return self::renderVop($mvc, $rec);
    }


    /**
     * Печат на всички протоколи за ВОП за избран месец
     */
    protected static function actPrintAll($mvc)
    {
        $mvc->requireRightFor('printvop');
        $month = Request::get('month', 'varchar');

        if (empty($month)) {
            $form = cls::get('core_Form');
            $form->title = 'Печат на протоколите за ВОП';
            self::addMonthField($form);
            $form->input();

            $form->toolbar->addSbBtn('Печат', 'save', 'ef_icon = img/16/print_go.png, title = Разпечатване на протоколите за месеца');
            $form->toolbar->addBtn('Отказ', getRetUrl(), 'ef_icon = img/16/close-red.png, title=Прекратяване на действията');

            return $mvc->renderWrapping($form->renderHtml());
        }

        expect(preg_match('/^\d{4}-\d{2}$/', $month));

        // Изпратената форма носи месеца, но не и режима за печат - отваря се наново в него
        if (!Request::get('Printing')) {
            redirect(array($mvc, 'printvops', 'month' => $month, 'Printing' => 'yes'));
        }

        $from = "{$month}-01";
        $to = dt::getLastDayOfMonth($from);
        core_App::setTimeLimit(600);

        $query = $mvc->getQuery();
        $query->where("#state = 'active' AND #vopNumber IS NOT NULL");
        $query->where(array("#vopDate >= '[#1#]' AND #vopDate <= '[#2#]'", $from, $to));
        $query->orderBy('vopNumber', 'ASC');

        $tpl = new core_ET('');
        $count = 0;
        while ($rec = $query->fetch()) {
            if (!$mvc->haveRightFor('single', $rec)) {
                continue;
            }

            if ($count) {
                $tpl->append('<hr class="printing-page-break">');
            }
            $tpl->append(self::renderVop($mvc, $rec));
            $count++;
        }

        if (!$count) {
            followRetUrl(array($mvc, 'list'), '|Няма издадени протоколи за ВОП за избрания месец|*!', 'warning');
        }

        return $tpl;
    }
}
