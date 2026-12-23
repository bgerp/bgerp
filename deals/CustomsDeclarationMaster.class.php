<?php


/**
 * Абстрактен клас за митническите декларации (внос и износ)
 *
 * Декларацията се създава от документ източник (deals_CustomsDeclarationSourceIntf) и взима от него каквото може,
 * а митническите данни (MRN, кодове, стойности, вземания) се дописват ръчно
 *
 *
 * @category  bgerp
 * @package   deals
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
abstract class deals_CustomsDeclarationMaster extends core_Master
{
    /**
     * Интерфейси, поддържани от този мениджър
     */
    public $interfaces = 'doc_DocumentIntf';


    /**
     * Дали да се добави документа като линк към оридижина си
     */
    public $addLinkedDocumentToOriginId = true;


    /**
     * Дали в листовия изглед да се показва бутона за добавяне
     */
    public $listAddBtn = false;


    /**
     * Поле за филтриране по дата
     */
    public $filterDateField = 'date,createdOn,modifiedOn';


    /**
     * Поле за вальор (@see deals_plg_SaveValiorOnActivation)
     */
    public $valiorFld = 'date';


    /**
     * Да не се показва в бутона "Нов..." - създава се само от фактура
     */
    public $newBtnGroup = false;


    /**
     * Файл с шаблон за единичен изглед
     */
    public $singleLayoutFile = 'deals/tpl/SingleLayoutCustomsDeclaration.shtml';


    /**
     * Кои полета ще виждаме в листовия изглед
     */
    public $listFields = 'date=Дата,title=Документ,mrn=MRN,originId=Фактура,partnerName=Контрагент,currencyId=Валута,customsValue=Митническа стойност,folderId=Папка,state=Състояние,createdOn=Създаване->На,createdBy=Създаване->От';


    /**
     * Полета от които се генерират ключови думи за търсене (@see plg_Search)
     */
    public $searchFields = 'mrn,lrn,customsOffice,partnerName,partnerVatNo,representativeName,representativeVatNo,documents,notes';


    /**
     * Ключови думи от артикулите в кои детайли да се търсят в модела
     */
    public $addProductKeywordsFromDetails;


    /**
     * Полета, които да не се клонират
     */
    public $fieldsNotToClone = 'mrn,lrn,fileHnd,weight,netWeight';


    /**
     * Посока на декларацията: import или export
     */
    public $direction;



    /**
     * Полета на детайла, чиито суми се пазят в мастъра
     */
    protected $totalFields = 'customsValue';


    /**
     * Как се казва контрагентът в декларацията
     */
    protected $partnerCaption;


    /**
     * Предложения за митническия режим
     */
    protected $procedureSuggestions = '';


    /**
     * Полетата на модела
     *
     * @param core_Mvc $mvc
     */
    protected static function setDeclarationFields($mvc)
    {
        $mvc->FLD('mrn', 'varchar(18)', 'caption=Декларация->MRN,mandatory');
        $mvc->FLD('date', 'date', 'caption=Декларация->Дата');
        $mvc->FLD('lrn', 'varchar(22)', 'caption=Декларация->LRN');
        $mvc->FLD('customsOffice', 'varchar(8)', 'caption=Декларация->Митн. учреждение');
        $mvc->FLD('procedure', 'varchar(4)', 'caption=Декларация->Режим,hint=Код от кл. 37 - 4 цифри без интервал (напр. 4000)');
        $mvc->FLD('fileHnd', 'fileman_FileType(bucket=Documents)', 'caption=Декларация->Файл');

        $mvc->FLD('partnerName', 'varchar', 'caption=Контрагент->Име,mandatory');
        $mvc->FLD('partnerCountryId', 'key(mvc=drdata_Countries,select=commonName,selectBg=commonNameBg,allowEmpty)', 'caption=Контрагент->Държава,mandatory');
        $mvc->FLD('partnerVatNo', 'varchar(32)', 'caption=Контрагент->ДДС/EORI №');
        $mvc->FLD('partnerAddress', 'varchar(255)', 'caption=Контрагент->Адрес');

        $mvc->FLD('representationType', 'enum(none=Без представител,direct=Пряко,indirect=Косвено)', 'caption=Представител->Представителство,notNull,value=none');
        $mvc->FLD('representativeName', 'varchar', 'caption=Представител->Име');
        $mvc->FLD('representativeVatNo', 'varchar(32)', 'caption=Представител->ТИН/EORI');

        $mvc->FLD('dispatchCountryId', 'key(mvc=drdata_Countries,select=commonName,selectBg=commonNameBg,allowEmpty)', 'caption=Доставка->Държава на изпращане');
        $mvc->FLD('destinationCountryId', 'key(mvc=drdata_Countries,select=commonName,selectBg=commonNameBg,allowEmpty)', 'caption=Доставка->Държава на получаване');
        $mvc->FLD('deliveryTermId', 'key(mvc=cond_DeliveryTerms,select=codeName,allowEmpty)', 'caption=Доставка->Условие');
        $mvc->FLD('deliveryPlace', 'varchar(64)', 'caption=Доставка->Място');
        $mvc->FLD('transportMode', 'enum(,1=Морски,2=Железопътен,3=Автомобилен,4=Въздушен,5=Пощенски,7=Неподвижни съоръжения,8=Вътрешни водни пътища,9=Собствен ход)', 'caption=Доставка->Вид транспорт');
        $mvc->FLD('packagesCount', 'int(min=0)', 'caption=Доставка->Колети');
        $mvc->FLD('weight', 'cat_type_Weight', 'caption=Доставка->Бруто тегло,input=none');
        $mvc->FLD('netWeight', 'cat_type_Weight', 'caption=Доставка->Нето тегло,input=none');

        $mvc->FLD('currencyId', 'customKey(mvc=currency_Currencies,key=code,select=code,allowEmpty,maxRadio=0)', 'caption=Фактура->Валута');
        $mvc->FLD('invoiceAmount', 'double(decimals=2)', 'caption=Фактура->Обща стойност,input=none');
        $mvc->FNC('invoiceAmountInCurrency', 'double(decimals=2)', 'caption=Фактура->Обща стойност,input');
        $mvc->FLD('rate', 'double(decimals=6)', 'caption=Фактура->Курс на митницата');
        $mvc->FLD('transactionNature', 'varchar(2)', 'caption=Фактура->Вид сделка,hint=Код от кл. 24 - 2 цифри без интервал (напр. 11)');

        $mvc->FLD('documents', 'text(rows=2)', 'caption=Допълнително->Представени документи');
        $mvc->FLD('notes', 'richtext(rows=3,bucket=Notes)', 'caption=Допълнително->Бележки');

        $mvc->FLD('customsValue', 'double(decimals=2)', 'caption=Митническа стойност,input=none');

        $mvc->setDbIndex('mrn');
    }


    /**
     * Проверка дали нов документ може да бъде добавен в посочената нишка
     */
    public static function canAddToThread($threadId)
    {
        $originId = Request::get('originId', 'int');

        return isset($originId);
    }


    /**
     * Проверка дали нов документ може да бъде добавен в посочената папка като начало на нишка
     *
     * @param int $folderId - ид на папката
     */
    public static function canAddToFolder($folderId)
    {
        return false;
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'add' && isset($rec)) {
            // Към един документ може да има само една неоттеглена декларация
            if (empty($rec->originId) || !$mvc->canBeCreatedFrom($rec->originId) || $mvc->fetchNotRejected('originId', $rec->originId)) {
                $requiredRoles = 'no_one';
            }
        }

        // Контирането проверява редовете чак при самото контиране (@see purchase_transaction_CustomsDeclaration)
        if ($action == 'activate' && !empty($rec->id)) {
            if (!$mvc->areDetailsComplete($rec->id)) {
                $requiredRoles = 'no_one';
            }
        }
    }


    /**
     * Може ли декларацията да се създаде от документа - източник с подходяща посока
     *
     * @param int $containerId - контейнер на документа
     * @return bool
     */
    public function canBeCreatedFrom($containerId)
    {
        $data = $this->getSourceData($containerId);

        return isset($data) && ($data['direction'] ?? null) == $this->direction;
    }


    /**
     * Данните за мастъра от документа източник
     *
     * @param int $containerId - контейнер на документа
     * @return array|null
     */
    protected function getSourceData($containerId)
    {
        $Source = doc_Containers::getDocument($containerId);
        if (!$Source->haveInterface('deals_CustomsDeclarationSourceIntf')) {

            return null;
        }

        return $Source->getCustomsDeclarationData($Source->that);
    }


    /**
     * Курсът на декларацията - фактурните суми се пазят в основна валута, а се показват във валутата
     *
     * @param stdClass $rec - запис на декларацията
     * @return float
     */
    public static function getAmountRate($rec)
    {
        return !empty($rec->rate) ? $rec->rate : 1;
    }


    /**
     * Датата на митническия курс: предпоследната сряда на предходния месец (чл. 146 от Регламент 2015/2447)
     *
     * @param string|null $date - дата на декларацията, без нея - днес
     * @return string
     */
    public static function getCustomsRateDate($date = null)
    {
        $monthStart = date('Y-m-01', strtotime(empty($date) ? dt::today() : $date));
        $lastDay = strtotime("{$monthStart} -1 day");

        // Последната сряда на предходния месец, а после седмица назад
        $daysBack = ((int) date('w', $lastDay) - 3 + 7) % 7;

        return date('Y-m-d', strtotime('-' . ($daysBack + 7) . ' days', $lastDay));
    }


    /**
     * Митническият курс на валутата към основната валута на декларацията
     *
     * Основната валута е по датата на декларацията, а не на курса - иначе при смяна на валутата (BGN -> EUR) курсът е към старата
     *
     * @param string|null $date - дата на декларацията
     * @param string $currencyCode - код на валутата
     * @return float|null
     */
    public static function getCustomsRate($date, $currencyCode)
    {
        // getRate() взима курса от предходния ден, а митницата - обявения в самата сряда
        $rateDate = dt::addDays(1, self::getCustomsRateDate($date), false);

        $rate = currency_CurrencyRates::getRate($rateDate, $currencyCode, acc_Periods::getBaseCurrencyCode($date));

        // Митницата закръгля курса до 4 знака
        return isset($rate) ? round($rate, 4) : null;
    }


    /**
     * Валутата на документа източник
     *
     * @param int|null $originId - контейнер на източника
     * @return string|null
     */
    protected function getSourceCurrencyId($originId)
    {
        if (empty($originId)) {

            return null;
        }
        $data = $this->getSourceData($originId);

        return $data['currencyId'] ?? null;
    }


    /**
     * Попълнени ли са задължителните данни на всички редове
     *
     * @param int $id - ид на декларацията
     * @return bool
     */
    public function areDetailsComplete($id)
    {
        if (empty($id)) {

            return false;
        }

        $Detail = cls::get($this->mainDetail);
        $dQuery = $Detail->getQuery();
        $dQuery->where(array("#{$Detail->masterKey} = [#1#]", $id));
        $mandatoryFields = $Detail->mandatoryOnActivation ?? array();
        $dQuery->show(implode(',', array_merge(array('productId', 'tariffCode', 'originCountryId', 'customsValue'), $mandatoryFields)));

        $count = 0;
        while ($dRec = $dQuery->fetch()) {
            $tariffCode = !empty($dRec->tariffCode) ? $dRec->tariffCode : (!empty($dRec->productId) ? cat_Products::getParams($dRec->productId, 'customsTariffNumber') : null);
            if (empty($tariffCode) || !isset($dRec->customsValue)) {

                return false;
            }

            $originCountryId = !empty($dRec->originCountryId) ? $dRec->originCountryId : (!empty($dRec->productId) ? cat_Products::getParams($dRec->productId, 'originCountry') : null);
            if (empty($originCountryId)) {

                return false;
            }

            foreach ($mandatoryFields as $fld) {
                if (!isset($dRec->{$fld})) {

                    return false;
                }
            }
            $count++;
        }

        return $count > 0;
    }


    /**
     * Извиква се след подготовката на формата
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;
        $rec = &$form->rec;

        $baseCurrencyCode = acc_Periods::getBaseCurrencyCode($rec->date ?? null);
        $form->setField('customsValue', "unit={$baseCurrencyCode}");
        $form->setSuggestions('procedure', $mvc->procedureSuggestions);

        // Автоматичната ширина по дължината на името е тясна за шаблона (@see core_Type)
        $form->setField('template', 'class=w75');

        // Валутата е тази на фактурата
        $sourceCurrencyId = $mvc->getSourceCurrencyId($rec->originId ?? null);
        if (isset($sourceCurrencyId)) {
            $form->setReadOnly('currencyId', $sourceCurrencyId);
        }
        if (!empty($rec->currencyId) || isset($sourceCurrencyId)) {
            // Курсът зависи от датата, затова празен се смята при запис (@see on_AfterInputEditForm)
            $form->setField('rate', 'placeholder=Митническият курс за датата');
        }

        // Фактурната стойност е в основна валута, а се въвежда във валутата (@see on_AfterInputEditForm)
        if (!empty($rec->id) && isset($rec->invoiceAmount)) {
            $rec->invoiceAmountInCurrency = round($rec->invoiceAmount / self::getAmountRate($rec), 2);
        }

        if (!empty($rec->id) || empty($rec->originId)) {

            return;
        }

        foreach ($mvc->getDefaultsFromSource($rec->originId) as $fld => $value) {
            $form->setDefault($fld, $value);
        }
    }


    /**
     * Данните, които се взимат от документа източник
     *
     * @param int $originId - контейнер на източника
     * @return array
     */
    protected function getDefaultsFromSource($originId)
    {
        $res = $this->getSourceData($originId);
        if (!isset($res)) {

            return array();
        }
        unset($res['direction']);

        // Фактурната стойност е само на стоките
        $Source = doc_Containers::getDocument($originId);
        $goods = $Source->getCustomsDeclarationGoods($Source->that);
        $res['invoiceAmountInCurrency'] = countR($goods) ? round(array_sum(array_column($goods, 'invoiceAmount')), 2) : null;

        $ownCountryId = crm_Companies::fetchOwnCompany()->countryId ?? null;
        if ($this->direction == 'import') {
            $res['dispatchCountryId'] = $res['partnerCountryId'];
            $res['destinationCountryId'] = $ownCountryId;
        } else {
            $res['dispatchCountryId'] = $ownCountryId;
            $res['destinationCountryId'] = $res['partnerCountryId'];
        }

        return $res;
    }


    /**
     * Извиква се след въвеждането на данните от Request във формата ($form->rec)
     */
    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) {

            return;
        }

        $rec = $form->rec;
        $rec->mrn = strtoupper(trim($rec->mrn ?? ''));
        if (!preg_match('/^[0-9]{2}[A-Z]{2}[A-Z0-9]{14}$/', $rec->mrn)) {
            $form->setError('mrn', 'MRN трябва да е от 18 знака - година, код на държава и 14 букви или цифри|*!');
        } elseif ($exRec = $mvc->fetchNotRejected('mrn', $rec->mrn, $rec->id ?? null)) {
            // При чернова потребителят трябва да продължи с нея или да я оттегли
            if ($exRec->state == 'draft') {
                $form->setError('mrn', '|Вече има чернова на декларация с този MRN|*: #' . $mvc->getHandle($exRec->id) . ' - |продължете с нея или я оттеглете|*!');
            } else {
                $form->setError('mrn', '|Вече има декларация с този MRN|*: #' . $mvc->getHandle($exRec->id) . '!');
            }
        }

        if ($rec->representationType != 'none' && empty($rec->representativeName)) {
            $form->setError('representativeName', 'Липсва името на представителя|*!');
        }

        $sourceCurrencyId = $mvc->getSourceCurrencyId($rec->originId ?? null);
        if (isset($sourceCurrencyId)) {
            $rec->currencyId = $sourceCurrencyId;
        }

        // При смяна на датата митническият курс на старата дата се сменя с този на новата
        $oldRec = !empty($rec->id) ? $mvc->fetch($rec->id) : null;
        if (!empty($oldRec->rate) && !empty($rec->currencyId) && ($oldRec->date ?? null) != ($rec->date ?? null)) {
            if ($rec->rate == self::getCustomsRate($oldRec->date ?? null, $rec->currencyId)) {
                $rec->rate = null;
            }
        }

        // Без въведен курс се взима митническият
        if (empty($rec->rate) && !empty($rec->currencyId)) {
            $rec->rate = self::getCustomsRate($rec->date ?? null, $rec->currencyId);
        }

        // Фактурната стойност се въвежда във валутата, а се пази в основна
        $rec->invoiceAmount = isset($rec->invoiceAmountInCurrency) ? $rec->invoiceAmountInCurrency * self::getAmountRate($rec) : null;
        if (!empty($oldRec)) {
            $rec->_oldRate = self::getAmountRate($oldRec);
        }
    }


    /**
     * Неоттеглена декларация със същия MRN или към същия източник
     *
     * @param string $field - mrn или originId
     * @param mixed $value
     * @param int|null $exceptId - без тази декларация
     * @return stdClass|false
     */
    public function fetchNotRejected($field, $value, $exceptId = null)
    {
        expect(in_array($field, array('mrn', 'originId')));

        $query = $this->getQuery();
        $query->where(array("#{$field} = '[#1#]' AND #state != 'rejected'", $value));
        if (!empty($exceptId)) {
            $query->where(array('#id != [#1#]', $exceptId));
        }

        return $query->fetch();
    }


    /**
     * Преди възстановяване - MRN или източникът може да са заети от по-нова декларация
     */
    protected static function on_BeforeRestore($mvc, &$res, $id)
    {
        $rec = $mvc->fetchRec($id);
        if (!empty($rec->mrn) && ($exRec = $mvc->fetchNotRejected('mrn', $rec->mrn, $rec->id))) {
            core_Statuses::newStatus('|Не може да се възстанови, защото има декларация със същия MRN|*: #' . $mvc->getHandle($exRec->id) . '!', 'error');

            return false;
        }

        if (!empty($rec->originId) && ($exRec = $mvc->fetchNotRejected('originId', $rec->originId, $rec->id))) {
            core_Statuses::newStatus('|Не може да се възстанови, защото към документа има друга декларация|*: #' . $mvc->getHandle($exRec->id) . '!', 'error');

            return false;
        }
    }


    /**
     * След запис - MRN се пренася във фактурата-източник
     */
    protected static function on_AfterSave($mvc, &$id, $rec, $saveFields = null)
    {
        $mvc->syncSourceMrn($rec->id);

        // При смяна на курса сумите във валутата остават същите, а сметнатата митническа стойност се смята наново
        $oldRate = $rec->_oldRate ?? null;
        unset($rec->_oldRate);
        if (!empty($oldRate) && $oldRate != self::getAmountRate($rec)) {
            $Detail = cls::get($mvc->mainDetail);
            $amountFields = arr::make($Detail->amountFields);
            $dQuery = $Detail->getQuery();
            $dQuery->where(array("#{$Detail->masterKey} = [#1#]", $rec->id));
            while ($dRec = $dQuery->fetch()) {
                $isCalculated = isset($dRec->customsValue) && $dRec->customsValue == $Detail->calcCustomsValue($dRec);
                $isStatisticalSame = isset($dRec->statisticalValue) && $dRec->statisticalValue == ($dRec->customsValue ?? null);
                foreach (arr::make($Detail->currencyAmountFields) as $fld) {
                    if (isset($dRec->{$fld})) {
                        $dRec->{$fld} = $dRec->{$fld} / $oldRate * self::getAmountRate($rec);
                    }
                }
                if ($isCalculated) {
                    $dRec->customsValue = $Detail->calcCustomsValue($dRec);
                    if ($isStatisticalSame) {
                        $dRec->statisticalValue = $dRec->customsValue;
                    }
                }
                $Detail->recalcAmounts($dRec);
                $Detail->save_($dRec, implode(',', $amountFields));
            }
            $mvc->updateMaster($rec->id);
        }
    }


    /**
     * След оттегляне - MRN се изчиства от фактурата
     */
    protected static function on_AfterReject($mvc, &$res, $id)
    {
        $mvc->syncSourceMrn($id);
    }


    /**
     * След възстановяване - MRN отново е във фактурата
     */
    protected static function on_AfterRestore($mvc, &$res, $id)
    {
        $mvc->syncSourceMrn($id);
    }


    /**
     * Записва MRN на декларацията във фактурата-източник, а при оттеглена - го изчиства
     *
     * @param int|stdClass $id - декларация
     * @return void
     */
    protected function syncSourceMrn($id)
    {
        $rec = $this->fetchRec($id);
        if (empty($rec->originId)) {

            return;
        }

        $Source = doc_Containers::getDocument($rec->originId);
        $SourceMvc = $Source->getInstance();
        if (!isset($SourceMvc->fields['customsDeclarationMrn'])) {

            return;
        }

        $mrn = ($rec->state == 'rejected') ? null : $rec->mrn;
        $sourceRec = $Source->fetch('id,customsDeclarationMrn,containerId');
        if (($sourceRec->customsDeclarationMrn ?? null) == $mrn) {

            return;
        }

        $sourceRec->customsDeclarationMrn = $mrn;
        $SourceMvc->save_($sourceRec, 'customsDeclarationMrn');
        plg_Search::forceUpdateKeywords($SourceMvc, $sourceRec->id, true);
        doc_DocumentCache::cacheInvalidation($sourceRec->containerId);
    }


    /**
     * Изпълнява се след създаване на нов запис - прехвърля редовете от фактурата
     */
    protected static function on_AfterCreate($mvc, $rec)
    {
        $mvc->importFromSource($rec);
    }


    /**
     * Заменя редовете с тези от фактурата-източник
     *
     * @param stdClass $rec - запис на декларацията
     * @return void
     */
    public function importFromSource($rec)
    {
        if (empty($rec->originId)) {

            return;
        }

        $Source = doc_Containers::getDocument($rec->originId);
        if (!$Source->haveInterface('deals_CustomsDeclarationSourceIntf')) {

            return;
        }

        $Detail = cls::get($this->mainDetail);
        $Detail->delete(array("#{$Detail->masterKey} = [#1#]", $rec->id));
        $goods = $Source->getCustomsDeclarationGoods($Source->that);
        $servicesAmount = 0;
        if (countR($goods)) {
            // Като стоките - по курса на митницата, а без него - по курса на фактурата
            $services = $Source->getCustomsDeclarationServicesAmount($Source->that);
            $servicesAmount = !empty($rec->rate) ? round($services->invoiceAmount * $rec->rate, 2) : $services->baseAmount;
        }
        $additions = self::allocateServicesAmount($goods, $servicesAmount);

        $products = array();
        if (countR($goods)) {
            $pQuery = cat_Products::getQuery();
            $pQuery->in('id', array_column($goods, 'productId'));
            $pQuery->show('id,name,code,isPublic,nameEn,state,measureId');
            $products = $pQuery->fetchAll();
        }

        foreach ($goods as $i => $goodsRec) {
            $pRec = $products[$goodsRec->productId];

            // Фактурната стойност в основна валута - по курса на митницата (или на фактурата)
            $baseAmount = !empty($rec->rate) ? $goodsRec->invoiceAmount * $rec->rate : ($goodsRec->baseAmount ?? 0);
            $dRec = (object) array(
                $Detail->masterKey => $rec->id,
                'productId' => $goodsRec->productId,
                'description' => cat_Products::getTitleById($pRec, false),
                'quantity' => $goodsRec->quantity,
                'measureId' => $pRec->measureId,
                'invoiceAmount' => $baseAmount,
                'additions' => $additions[$i] ?? null,
            );
            $dRec->customsValue = $Detail->calcCustomsValue($dRec);
            $Detail->prepareImportedRec($dRec, $rec);
            $Detail->save($dRec);
        }

        if (countR($additions)) {
            $amountVerbal = core_Type::getByName('double(decimals=2)')->toVerbal($servicesAmount) . ' ' . acc_Periods::getBaseCurrencyCode($rec->date);
            core_Statuses::newStatus('|Стойността на услугите от фактурата е разпределена пропорционално в "Добавки" на редовете|*: ' . $amountVerbal);
        }
        $this->updateMaster($rec->id);
    }


    /**
     * Разпределя стойността на услугите в добавките на редовете, пропорционално на фактурната им стойност
     *
     * @param array $goods - стоките (@see deals_CustomsDeclarationSourceIntf::getCustomsDeclarationGoods)
     * @param float $amount - стойността на услугите
     * @return array - добавката по индекса на реда
     */
    protected static function allocateServicesAmount($goods, $amount)
    {
        $res = array();
        if (!countR($goods) || empty($amount)) {

            return $res;
        }

        $lastIndex = max(array_keys($goods));
        $total = array_sum(array_column($goods, 'invoiceAmount'));

        // При нулева фактурна стойност всичко отива на последния ред
        if (!empty($total)) {
            $allocated = 0;
            foreach ($goods as $i => $goodsRec) {
                if ($i == $lastIndex) {
                    break;
                }
                $res[$i] = round($amount * ($goodsRec->invoiceAmount ?? 0) / $total, 2);
                $allocated += $res[$i];
            }
            $res[$lastIndex] = round($amount - $allocated, 2);
        } else {
            $res[$lastIndex] = $amount;
        }

        return $res;
    }


    /**
     * След активиране се записват текущите код по КН и произход на артикулите
     */
    protected static function on_AfterActivation($mvc, &$rec)
    {
        $rec = $mvc->fetchRec($rec);
        $Detail = cls::get($mvc->mainDetail);
        $dQuery = $Detail->getQuery();
        $dQuery->where(array("#{$Detail->masterKey} = [#1#] AND #productId IS NOT NULL", $rec->id));
        $dQuery->where("#tariffCode IS NULL OR #tariffCode = '' OR #originCountryId IS NULL");
        $dQuery->show('id,productId,tariffCode,originCountryId');

        $saveRecs = array();
        while ($dRec = $dQuery->fetch()) {
            if (empty($dRec->tariffCode)) {
                $dRec->tariffCode = cat_Products::getParams($dRec->productId, 'customsTariffNumber');
            }
            if (empty($dRec->originCountryId)) {
                $dRec->originCountryId = cat_Products::getParams($dRec->productId, 'originCountry');
            }
            $saveRecs[] = $dRec;
        }

        $Detail->saveArray($saveRecs, 'id,tariffCode,originCountryId');

        // Теглата на редовете се записват, а сумата им - в мастъра (@see store_plg_TransportDataDetail)
        $transInfo = $Detail->getTransportInfo($rec->id, true);
        $rec->weight = $transInfo->weight;
        $rec->netWeight = $transInfo->netWeight;
        $mvc->save_($rec, 'weight,netWeight');
    }


    /**
     * Обновява сумите в мастъра от редовете
     *
     * @param int $id - ид на декларацията
     * @return int
     */
    public function updateMaster_($id)
    {
        $rec = $this->fetchRec($id);
        $Detail = cls::get($this->mainDetail);
        $fields = arr::make($this->totalFields, true);

        $totals = array_fill_keys($fields, null);
        $dQuery = $Detail->getQuery();
        $dQuery->where(array("#{$Detail->masterKey} = [#1#]", $rec->id));
        while ($dRec = $dQuery->fetch()) {
            foreach ($fields as $fld) {
                if (isset($dRec->{$fld})) {
                    $totals[$fld] = ($totals[$fld] ?? 0) + $dRec->{$fld};
                }
            }
        }

        foreach ($totals as $fld => $value) {
            $rec->{$fld} = isset($value) ? round($value, 2) : null;
        }

        return $this->save($rec, implode(',', $fields));
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        // Фактурната стойност се показва във валутата
        if (isset($rec->invoiceAmount)) {
            $row->invoiceAmount = $mvc->getFieldType('invoiceAmount')->toVerbal($rec->invoiceAmount / self::getAmountRate($rec));
        }

        if (isset($fields['-list'])) {
            $row->title = $mvc->getLink($rec->id, 0);

            // Сумите в списъка са в основна валута, както в митническата декларация
            foreach (arr::make($mvc->totalFields) as $fld) {
                if (isset($rec->{$fld})) {
                    $row->{$fld} = ht::styleNumber($mvc->getFieldType($fld)->toVerbal($rec->{$fld}), $rec->{$fld});
                }
            }
            if (!empty($rec->originId)) {
                $row->originId = doc_Containers::getDocument($rec->originId)->getLink(0);
            }
        }

        if (isset($fields['-single'])) {
            if (isset($rec->rate)) {
                $row->rate = core_Type::getByName('double(smartRound)')->toVerbal($rec->rate);
            }

            // Сумите в мастъра - в основна валута, както в митническата декларация, с 0 ако няма въведени
            $currencyCode = acc_Periods::getBaseCurrencyCode($rec->date);
            foreach (arr::make($mvc->totalFields) as $fld) {
                $amount = $rec->{$fld} ?? 0;
                $amountVerbal = ht::styleNumber($mvc->getFieldType($fld)->toVerbal($amount), $amount);
                $row->{$fld} = $amountVerbal;
                $row->{"{$fld}CurrencyId"} = $currencyCode;
            }
            if (isset($row->totalAmount)) {
                $row->totalAmountCurrencyId = $currencyCode;
            }
            $row->partnerCaption = tr($mvc->partnerCaption);
            if (!empty($rec->originId)) {
                $row->originId = doc_Containers::getDocument($rec->originId)->getLink(0);
            }

            // Общите тегла - сумата от редовете, както в складовите документи
            // Плейсхолдърите са с други имена, защото колоните на детайла също са weight/netWeight
            $transInfo = cls::get($mvc->mainDetail)->getTransportInfo($rec->id);
            foreach (array('weight' => 'totalWeight', 'netWeight' => 'totalNetWeight') as $fld => $placeholder) {
                $value = $rec->{$fld} ?? $transInfo->{$fld};
                $row->{$placeholder} = isset($value) ? trans_plg_LinesPlugin::getTotalMeasureVerbal($fld, $mvc->getFieldType($fld), $value) : null;
            }

            $ownCompanyData = crm_Companies::fetchOwnCompany(null, $rec->date);
            $row->MyCompany = $ownCompanyData->companyVerb;
            $row->MyVatNo = $ownCompanyData->vatNo;
            $row->MyEori = $ownCompanyData->eori;
        }
    }


    /**
     * Зареждане на шаблона за единичния изглед в doc_TplManager
     */
    public function loadSetupData()
    {
        $tplArr = array();
        $tplArr[] = array('name' => $this->singleTitle, 'content' => $this->singleLayoutFile, 'lang' => 'bg');

        return doc_TplManager::addOnce($this, $tplArr);
    }


    /**
     * Интерфейсен метод на doc_DocumentInterface
     */
    public function getDocumentRow_($id)
    {
        $rec = $this->fetch($id);
        $row = new stdClass();

        $row->title = $this->singleTitle . ' ' . $rec->mrn;
        $row->authorId = $rec->createdBy;
        $row->author = $this->getVerbal($rec, 'createdBy');
        $row->recTitle = $row->title;
        $row->state = $rec->state;

        return $row;
    }
}
