<?php


/**
 * Помощен клас за конвертиране на суми и цени, изпозлван в бизнес документите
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
abstract class deals_Helper
{
    /**
     * Масив за мапване на стойностите от мениджърите
     */
    private static $map = array(
        'priceFld' => 'packPrice',
        'quantityFld' => 'packQuantity',
        'amountFld' => 'amount',
        'rateFld' => 'currencyRate',
        'productId' => 'productId',
        'chargeVat' => 'chargeVat',
        'valior' => 'valior',
        'currencyId' => 'currencyId',
        'discAmountFld' => 'discAmount',
        'discount' => 'discount',
        'autoDiscount' => 'autoDiscount',
        'alwaysHideVat' => false, // TRUE всичко трябва да е без ДДС
    );
    
    
    /**
     * Готови групи за getCombinedThreads() [threadId => [threadId => threadId]]
     */
    private static $combinedThreads = array();


    /**
     * Константа за умно конвертиране
     */
    const SMART_PRICE_CONVERT = '0.015';
    
    
    /**
     * Умно закръгляне на цена
     *
     * @param float $price     - цена, която ще се закръгля
     * @param int   $minDigits - минимален брой значещи цифри
     *
     * @return float $price  - закръглената цена
     */
    public static function roundPrice($price, $minDigits = 7)
    {
        $p = 0;
        if ($price) {
            $p = round(log10(abs($price)));
        }
        
        // Плаваща прецизност
        $precision = max(2, $minDigits - $p);
        
        // Изчисляваме закръглената цена
        $price = round((float) $price, $precision);

        return $price;
    }
    
    
    /**
     * Пресмята цена с ддс и без ддс
     *
     * @param float $price - цената в основна валута без ддс
     * @param float $vat   - процента ддс
     * @param float $rate  - курса на валутата
     *
     * @return stdClass->noVat - цената без ддс
     *                         stdClass->withVat - цената с ддс
     */
    private static function calcPrice($price, $vat, $rate)
    {
        $arr = array();
        
        // Конвертиране цените във валутата
        if (!empty($rate)) {
            $arr['noVat'] = $price / $rate;
            $arr['withVat'] = ($price * (1 + $vat)) / $rate;
        } else {
            $arr['noVat'] = $price;
            $arr['withVat'] = ($price * (1 + $vat));
        }
        
        return (object) $arr;
    }
    
    
    /**
     * Помощен метод използван в бизнес документите за показване на закръглени цени на редовете
     * и за изчисляване на общата цена
     *
     * @param array    $recs      - записи от детайли на модел
     * @param stdClass $masterRec - мастър записа
     * @param array    $map       - масив с мапващи стойностите на полета от фунцкията
     *                            с полета в модела, има стойности по подрабзиране (@see static::$map)
     */
    public static function fillRecs(&$mvc, &$recs, &$masterRec, $map = array())
    {
        if (countR($recs) === 0) {
            unset($mvc->_total);

            return;
        }

        $vatExceptionId = cond_VatExceptions::getFromThreadId($masterRec->threadId);

        expect(is_object($masterRec));
        
        // Комбиниране на дефолт стойнстите с тези подадени от потребителя
        $map = array_merge(self::$map, $map);
        $haveAtleastOneDiscount = false;

        // Дали трябва винаги да не се показва ддс-то към цената
        $hasVat = ($map['alwaysHideVat']) ? false : (($masterRec->{$map['chargeVat']} == 'yes') ? true : false);
        $amountJournal = $discount = $amount = $amountVat = $amountTotal = $amountRow = 0;
        $vats = array();
        
        $vatDecimals = sales_Setup::get('SALE_INV_VAT_DISPLAY', true) == 'yes' ? 20 : 2;
        $testRound = deals_Setup::get('TEST_VAT_CALC');

        // Обработваме всеки запис
        foreach ($recs as &$rec) {
            $vat = 0;
            if ($masterRec->{$map['chargeVat']} == 'yes' || $masterRec->{$map['chargeVat']} == 'separate') {
                $vat = cat_Products::getVat($rec->{$map['productId']}, $masterRec->{$map['valior']}, $vatExceptionId);
            }

            // Калкулира се цената с и без ддс и се показва една от тях взависимост трябвали да се показва ддс-то
            $price = self::calcPrice($rec->{$map['priceFld']} ?? null, $vat, $masterRec->{$map['rateFld']});
            $rec->{$map['priceFld']} = ($hasVat) ? $price->withVat : $price->noVat;
            $noVatAmount = round($price->noVat * ($rec->{$map['quantityFld']} ?? 0), $vatDecimals);
            $discountVal = $rec->{$map['discount']} ?? null;

            if(!empty($rec->{$map['autoDiscount']})){
                if(in_array($masterRec->state, array('draft', 'pending'))){
                    $discountVal = round((1-(1-$discountVal)*(1-$rec->{$map['autoDiscount']})), 8);
                }
            }

            if($discountVal) {
                $haveAtleastOneDiscount = true;
            }

            $noVatAmountOriginal = $noVatAmount;
            if($testRound == 'yes') {
                $noVatAmount = round($noVatAmount, 2);
            }
            if ($discountVal) {
                $withoutVatAndDisc = $noVatAmountOriginal * (1 - $discountVal);
            } else {
                $withoutVatAndDisc = $noVatAmount;
            }
            
            $vatRow = round($withoutVatAndDisc * $vat, $vatDecimals);
            
            $rec->{$map['amountFld']} = $noVatAmount;
            if ($masterRec->{$map['chargeVat']} == 'yes' && !$map['alwaysHideVat']) {
                $rec->{$map['amountFld']} = round($rec->{$map['amountFld']} + round($noVatAmount * $vat, $vatDecimals), $vatDecimals);
            }
            
            if ($discountVal) {
                if (!(($masterRec->type ?? null) === 'dc_note' && ($rec->changedQuantity ?? null) !== true && ($rec->changedPrice ?? null) !== true)) {
                    $discount += $rec->{$map['amountFld']} * $discountVal;
                }
            }

            if($testRound == 'yes') {
                $discount = round($discount, 2);
            }

            // Ако документа е кредитно/дебитно известие сабираме само редовете с промяна
            if (($masterRec->type ?? null) === 'dc_note') {
                if (($rec->changedQuantity ?? null) === true || ($rec->changedPrice ?? null) === true) {
                    $amountRow += $rec->{$map['amountFld']};
                    $amount += $noVatAmount;
                    $amountVat += $vatRow;
                    
                    $amountJournal += $withoutVatAndDisc;
                    if ($masterRec->{$map['chargeVat']} == 'yes') {
                        $amountJournal += $vatRow;
                    }
                }
            } else {

                // За всички останали събираме нормално
                if($testRound == 'yes'){
                    $amountRow += round($rec->{$map['amountFld']}, 2);
                    $amount += round($noVatAmount, 2);
                } else {
                    $amountRow += $rec->{$map['amountFld']};
                    $amount += $noVatAmount;
                }

                $amountVat += $vatRow;

                if ($masterRec->{$map['chargeVat']} == 'yes') {
                    $amountJournal += $withoutVatAndDisc;
                    $amountJournal += $vatRow;
                } else {
                    if($testRound == 'yes') {
                        $amountJournal += round($withoutVatAndDisc, 2);
                    } else {
                        $amountJournal += $withoutVatAndDisc;
                    }
                }
            }

            if (!(($masterRec->type ?? null) === 'dc_note' && (($rec->changedQuantity ?? null) !== true && ($rec->changedPrice ?? null) !== true))) {
                if (!array_key_exists($vat, $vats)) {
                    $vats[$vat] = (object) array('amount' => 0, 'sum' => 0);
                }
                
                $vats[$vat]->amount += $vatRow;
                $vats[$vat]->sum += $withoutVatAndDisc;
            }
        }

        $mvc->_total = new stdClass();
        $mvc->_total->amount = round($amountRow, 2);
        $mvc->_total->vat = round($amountVat, 2);
        $mvc->_total->vats = $vats;
        $mvc->_total->haveAtleastOneDiscount = $haveAtleastOneDiscount;

        if (!$map['alwaysHideVat']) {
            $mvc->_total->discount = round($amountRow, 2) - round($amountJournal, 2);

            // Ако документа има обща отстъпка и изчислената е в рамките на 0.01 от нея подменя се за да се изравнят
            if(cls::haveInterface('price_TotalDiscountDocumentIntf', $mvc)) {
                $docDiscount = price_DiscountsPerDocuments::getDiscount4Document($mvc, $masterRec->id);
                if(!empty($docDiscount)) {
                    $discInCurrency = $docDiscount / $masterRec->{$map['rateFld']};
                    if (abs(round($discInCurrency - $mvc->_total->discount, 2)) <= 0.01) {
                        $mvc->_total->discount = $discInCurrency;
                    }
                }
            }
        } else {
            $mvc->_total->discount = round($discount, 2);
        }

        // "Просто" изчисляване на ДДС-то в документа, ако има само една ставка
        if (countR($vats) == 1 && ($mvc instanceof deals_InvoiceMaster)) {
            $vat = key($vats);
            $vats[$vat]->sum = round($vats[$vat]->sum, 2);
            $vats[$vat]->amount = !empty($vat) ? round($vats[$vat]->sum * $vat, 2) : 0;

            $mvc->_total->vat = $vats[$vat]->amount;
            $mvc->_total->vats = $vats;
        }
    }
    
    
    /**
     * Подготвя данните за съмаризиране ценовата информация на един документ
     *
     * @param array     $values       - масив с стойности на сумата на всеки ред, ддс-то и отстъпката
     * @param datetime  $date         - дата
     * @param float     $currencyRate - курс
     * @param string(3) $currencyId   - код на валута
     * @param string    $chargeVat    - ддс режима
     * @param bool      $invoice      - дали документа е фактура
     *
     * @return stdClass $arr  - Масив с нужната информация за показване:
     *                  ->value           - Стойността
     *                  ->discountValue   - Отстъпката
     *                  ->neto 		      - Нето (Стойност - отстъпка) // Показва се ако има отстъпка
     *                  ->baseAmount      - Данъчната основа // само при фактура се показва
     *                  ->vat             - % ДДС // само при фактура или ако ддс-то се начислява отделно
     *                  ->vatAmount       - Стойност на ДДС-то // само при фактура или ако ддс-то се начислява отделно
     *                  ->total           - Крайната стойност
     *                  ->sayWords        - крайната сума изписана с думи
     *
     */
    public static function prepareSummary($values, $date, $currencyRate, $currencyId, $chargeVat, $invoice = false, $lang = 'bg', $dualCurrencyData = array())
    {
        // Стойностите на сумата на всеки ред, ддс-то и отстъпката са във валутата на документа
        $arr = array();
        $values = (array) $values;
        $arr['value'] = $values['amount'] ?? null;
        $arr['currencyId'] = $currencyId;                          // Валута на документа

        $baseCurrency = acc_Periods::getBaseCurrencyCode($date);   // Основната валута
        $arr['value'] = $values['amount'] ?? null; 						   // Стойноста е сумираната от показваното на всеки ред

        if ($values['discount'] ?? null) { 								// ако има отстъпка
            $arr['discountValue'] = $values['discount'];
            $arr['discountCurrencyId'] = $currencyId; 			// Валутата на отстъпката е тази на документа

            $arr['neto'] = $arr['value'] - round($arr['discountValue'], 2); 	// Стойността - отстъпката
            $arr['netoCurrencyId'] = $currencyId; 				// Валутата на нетото е тази на документа
            core_Lg::push($lang);
            $arr['discountCaption'] = ($values['haveAtleastOneDiscount'] ?? null) ? tr('Отстъпка') : "<i class='quiet'>" . tr('Разлики от закръгляне') . "</i>";
            core_Lg::pop();
        }

        // Ако има нето, крайната сума е тази на нетото, ако няма е тази на стойността
        $arr['total'] = (isset($arr['neto'])) ? $arr['neto'] : $arr['value'];

        $coreConf = core_Packs::getConfig('core');
        $pointSign = $coreConf->EF_NUMBER_DEC_POINT;
        $countVats = countR($values['vats'] ?? null);

        if ($invoice || $chargeVat == 'separate') {
            $date = $date ?? dt::today();
            $baseCurrencyIsBgnAfterEu = ($invoice && $date >= '2026-01-01' && $baseCurrency == 'BGN');
            if($baseCurrencyIsBgnAfterEu){
                $baseCurrency = 'EUR';
            }

            if (is_array($values['vats'] ?? null)) {
                foreach ($values['vats'] as $percent => $vi) {
                    if (is_object($vi)) {
                        $index = str_replace('.', '', abs($percent));
                        $arr["vat{$index}"] = $percent * 100 . '%';
                        $arr["vat{$index}Amount"] = $vi->amount * (($invoice) ? $currencyRate : 1);
                        $arr["vat{$index}AmountCurrencyId"] = ($invoice) ? $baseCurrency : $currencyId;
                        
                        if ($invoice) {
                            $arr["vat{$index}Base"] = $arr["vat{$index}"];
                            if($countVats == 1 && isset($arr['neto'])) {
                                $arr["vat{$index}BaseAmount"] = $arr['neto'] * $currencyRate;
                            } else {
                                $arr["vat{$index}BaseAmount"] = $vi->sum * $currencyRate;
                            }

                            // Ако случайно датата е след ЕЗ но сч. период е още в лева да се оправи визуално показването
                            if($baseCurrencyIsBgnAfterEu) {
                                $arr["vat{$index}Amount"] = currency_CurrencyRates::convertAmount($arr["vat{$index}Amount"], $date, 'BGN', 'EUR');
                                $arr["vat{$index}BaseAmount"] = currency_CurrencyRates::convertAmount($arr["vat{$index}BaseAmount"], $date, 'BGN', 'EUR');
                            }

                            $arr["vat{$index}BaseCurrencyId"] = $baseCurrency;
                        }
                    }
                }
            } else {
                $arr['vat02Amount'] = 0;
                $arr['vat02AmountCurrencyId'] = ($invoice) ? $baseCurrency : $currencyId;
            }
        }
        
        if ($invoice) {
            $arr['baseAmount'] = $arr['total'] * $currencyRate; // Данъчната основа
            $arr['baseAmount'] = ($arr['baseAmount']) ? $arr['baseAmount'] : "<span class='quiet'>0" . $pointSign . '00</span>';
            $arr['baseCurrencyId'] = $baseCurrency; 			// Валутата на данъчната основа е тази на периода
        }

        if (!$invoice && $chargeVat != 'separate') { 				 // ако документа не е фактура и не е с отделно ддс
            //unset($arr['vatAmount'], $arr['vatCurrencyId']); // не се показват данни за ддс-то
        } else { // ако е фактура или е сотделно ддс
            if ($arr['total']) {
                //$arr['vat'] = round(($values['vat'] / $arr['total']) * 100); // % ддс
                $arr['total'] = $arr['total'] + $values['vat']; 	  // Крайното е стойноста + ддс-то
            }
        }
        
        $SpellNumber = cls::get('core_SpellNumber');
        if ($arr['total'] != 0) {
            $arr['sayWords'] = $SpellNumber->asCurrency($arr['total'], $lang, false, $currencyId);
            $arr['sayWords'] = str::mbUcfirst($arr['sayWords']);
        }

        if($arr['value'] != 0){
            $arr['sayWordsValue'] = $SpellNumber->asCurrency($arr['value'], $lang, false, $currencyId);
            $arr['sayWordsValue'] = str::mbUcfirst($arr['sayWordsValue']);
        }

        if(($arr['neto'] ?? null) != 0){
            $arr['sayWordsNetto'] = $SpellNumber->asCurrency($arr['neto'], $lang, false, $currencyId);
            $arr['sayWordsNetto'] = str::mbUcfirst($arr['sayWordsNetto']);
        }

        $arr['value'] = ($arr['value']) ? $arr['value'] : "<span class='quiet'>0" . $pointSign . '00</span>';
        $arr['total'] = ($arr['total']) ? $arr['total'] : "<span class='quiet'>0" . $pointSign . '00</span>';

        $Double = cls::get('type_Double');
        $Double->params['decimals'] = 2;
        
        foreach ($arr as $index => $el) {
            if (is_numeric($el)) {
                $arr[$index] = $Double->toVerbal($el);
                if(countR($dualCurrencyData)) {
                    $arr[$index] = deals_Helper::displayDualAmount($arr[$index], $el, $dualCurrencyData['date'], $currencyId, $dualCurrencyData['countryId']);
                }
            }
        }
        
        // Дефолтни стойности ако няма записи
        if ($invoice && empty($values)) {
            $arr['vat02BaseAmount'] = '0.00';
            $arr['vat02BaseCurrencyId'] = $baseCurrency;
        }

        if(haveRole('debug')) {
            $arr['currencyRateHint'] = ht::createHint('', "Валутен курс|*: {$currencyRate}", 'img/16/bug.png', false);
        }

        return (object) $arr;
    }
    
    
    /**
     * Помощна ф-я обръщаща цена от от основна валута без ддс до валута
     *
     * @param float  $price     - цена във валута
     * @param float  $vat       - ддс
     * @param float  $rate      - валутен курс
     * @param string $chargeVat - как се начислява ДДС-то
     * @param int    $round     - до колко знака да се закръгли
     *
     * @return float $price - цената във валутата
     */
    public static function getDisplayPrice($price, $vat, $rate, $chargeVat, $round = null)
    {
        // Ако няма цена, но има такъв запис се взима цената от него
        if ($chargeVat == 'yes') {
              
              // Начисляване на ДДС в/у цената
            $price *= 1 + $vat;
        }
        
        expect($rate, 'Не е подаден валутен курс');
        
        // Обръщаме във валутата, чийто курс е подаден
        if ($rate != 1) {
            $price /= $rate;
        }
        
        // Закръгляме при нужда
        if ($round) {
            $price = round($price, $round);
        } else {
            
            // Ако не е посочено закръгляне, правим машинно закръгляне
            $price = deals_Helper::roundPrice($price);
        }
        
        // Връщаме обработената цена
        return $price;
    }
    
    
    /**
     * Помощна ф-я обръщаща цена от от сума във валута в основната валута
     * това е обратната ф-я на `deals_Helper::getDisplayPrice`
     *
     * @param float  $price     - цена във валута
     * @param float  $vat       - ддс
     * @param float  $rate      - валутен курс
     * @param string $chargeVat - как се начислява ддс-то
     *
     * @return float $price - цената в основна валута без ддс
     */
    public static function getPurePrice($price, $vat, $rate, $chargeVat)
    {
        // Ако няма цена, но има такъв запис се взима цената от него
        if ($chargeVat == 'yes') {
             
             // Премахваме ДДС-то при нужда
            $price /= 1 + $vat;
        }
        
        // Обръщаме в основната валута
        $price *= $rate;
        
        // Връщаме обработената цена
        return $price;
    }
    
    
    /**
     * Връща обект с информацията за наличното в склада к-во
     *
     * @return stdClass $obj
     *                  ->formInfo - информация за формата
     *                  ->warning - предупреждението
     */
    public static function checkProductQuantityInStore($productId, $packagingId, $packQuantity, $storeId, $date, &$foundQuantity = null)
    {
        if (empty($packQuantity)) {
            $packQuantity = 1;
        }

        $stRec = store_Products::getQuantities($productId, $storeId, $date);
        $quantity = $stRec->free;
        $quantityInStock = $stRec->quantity;
        $Double = core_Type::getByName('double(smartRound)');

        $pInfo = cat_Products::getProductInfo($productId);
        $shortUom = cat_UoM::getShortName($pInfo->productRec->measureId);
        $storeName = isset($storeId) ? (" |в|* " . store_Stores::getTitleById($storeId)) : '';
        $verbalQuantity = $Double->toVerbal($quantity);
        $verbalQuantityInStock = $Double->toVerbal($quantityInStock);
        $foundQuantity = $quantity;

        $exRec = store_Products::fetch("#storeId = '{$storeId}' AND #productId = {$productId}");
        $minQuantityDate = is_object($exRec) ? $exRec->dateMin : null;
        $freeQuantityMin = is_object($exRec) ? ($exRec->quantity - $exRec->reservedQuantityMin + $exRec->expectedQuantityMin) : null;

        $date = (!empty($date)) ? $date : dt::today();
        if(isset($minQuantityDate) && $date <= $minQuantityDate){
            $displayDate = dt::verbal2mysql($minQuantityDate);
            $displayText = "Минимално разполагаемо към|*";
            $verbalQuantity = $Double->toVerbal($freeQuantityMin);

        } else {
            $displayDate = $date;
            $displayText = "Разполагаемо към|*";
        }

        if(!empty($displayDate)){
            if(strpos($displayDate, ' 00:00:00') !== false){
                $displayDate = dt::mysql2verbal($displayDate, 'd.m.Y');
            } else {
                $displayDate = dt::mysql2verbal($displayDate, 'd.m.Y H:i');
            }
        }

        $verbalQuantity = ht::styleNumber($verbalQuantity, $quantity);
        $text = "|Налично|* <b>{$storeName}</b> : {$verbalQuantityInStock} {$shortUom}<br> {$displayText} <b class='small'>{$displayDate}</b>: {$verbalQuantity} {$shortUom}";
        if (!empty($stRec->reserved)) {
            $verbalReserved = $Double->toVerbal($stRec->reserved);
            $text .= ' ' . "|*( |Запазено|* {$verbalReserved} {$shortUom} )";
        }
        
        $info = tr($text);
        $obj = (object) array('formInfo' => "<div class='formCustomInfo'>{$info}</div>");
        $quantityInPack = isset($pInfo->packagings[$packagingId]) ? $pInfo->packagings[$packagingId]->quantity : 1;

        // Показваме предупреждение ако наличното в склада е по-голямо от експедираното
        if ($packQuantity > ($quantity / $quantityInPack)) {
            $obj->warning = "Въведеното количество е по-голямо от разполагаемо|* <b>{$verbalQuantity}</b> |в склада|*";
        }

        return $obj;
    }
    
    
    /**
     * Общ изглед на подробните описания в договори и оферти.
     */
    public static function addProductDescriptionLayout($tpl)
    {
        // При кратки описания не зареждаме допълнителни стилове и скриптове.
        if (!preg_match('/\b(groupList|productImage|productPreviewHolder|stepParamTable|colorName)\b/', $tpl->content ?? '')) {
            return;
        }

        $tpl->push('cat/tpl/css/productDescription.css', 'CSS', true);
        $tpl->push('cat/tpl/js/productDescription.js', 'JS', true);
        $tpl->appendOnce("\nif (window.render_fitDealProductDescriptions) render_fitDealProductDescriptions();", 'SCRIPTS');
        jquery_Jquery::run($tpl, 'render_fitDealProductDescriptions();');
        jquery_Jquery::runAfterAjax($tpl, 'fitDealProductDescriptions');
    }


    /**
     * Добавя забележки към описанието на артикул
     */
    public static function addNotesToProductRow(&$productRow, $notes)
    {
        if (!$notes) {
            return;
        }
        
        $RichText = cls::get('type_Richtext');
        $notes = $RichText->toVerbal($notes);
        if (is_string($productRow)) {
            $productRow .= "<div class='small'>{$notes}</div>";
        } else {
            $productRow->append(new core_ET("<div class='small'>[#NOTES#]</div>"));
            $productRow->replace($notes, 'NOTES');
        }
    }



    /**
     * Текстът, с който ред от документ се показва като свързан с артикул от сделката
     * (напр. устройство и сериен номер на сервизна услуга)
     *
     * @param int $productId - ид на артикул от сделката
     *
     * @return string
     */
    public static function getRelatedProductNote($productId)
    {
        $Driver = cat_Products::getDriver($productId);
        $note = $Driver ? trim((string) $Driver->getAdditionalNotesToDocument($productId, 'plain')) : '';

        return ($note !== '') ? $note : cat_Products::getTitleById($productId, false);
    }
    
    
    /**
     * Помощна функция за показване на пдоробната информация за опаковката при нужда
     *
     * @param string $packagingRow
     * @param int    $productId
     * @param int    $packagingId
     * @param double  $quantityInPack
     * @param array|null  $cachePacks
     *
     * @return void
     */
    public static function getPackInfo(&$packagingRow, $productId, $packagingId, $quantityInPack = null, $cachePacks = null)
    {
        if(is_array($cachePacks)) {
            $packRec = $cachePacks["{$productId}|{$packagingId}"] ?? null;
        } else {
            $packRec = cat_products_Packagings::getPack($productId, $packagingId);
        }

        if (is_object($packRec)) {
            if (cat_UoM::fetchField($packagingId, 'showContents') == 'yes') {
                $quantityInPack = isset($quantityInPack) ? $quantityInPack : $packRec->quantity;
                $measureId = cat_Products::fetchField($productId, 'measureId');
                $packagingRow .= ' ' . self::getPackMeasure($measureId, $quantityInPack, $packRec);
            }
        }
    }
    
    
    /**
     * Връща описание на опаковка, заедно с количеството в нея
     */
    public static function getPackMeasure($measureId, $quantityInPack, $packRec = null)
    {
        $qP = $quantityInPack;
        $quantityInPack = cat_UoM::round($measureId, $quantityInPack);
        
        $hint = false;
        
        if (is_object($packRec)) {
            $originalQuantityInPack = $packRec->quantity;
            $difference = round(abs($qP - $originalQuantityInPack) / $originalQuantityInPack, 2);
            if ($difference > 0.1) {
                $hint = true;
            }
        }
        
        $quantityInPack = ($quantityInPack == 1) ? '' : core_Type::getByName('double(smartRound)')->toVerbal($quantityInPack) . ' ';
        if ($hint === true) {
            $quantityInPack = ht::createHint($quantityInPack, 'Има отклонение спрямо очакваното', 'warning', true, array('iconAttr' => 'width=12px,height=12px'));
        }
        
        $tpl = new core_ET("<span class='nowrap'>&nbsp;<small class='quiet'>[#quantityInPack#] [#shortUomName#]</small></span>");
        $tpl->append(cat_UoM::getShortName($measureId), 'shortUomName');
        $tpl->append($quantityInPack, 'quantityInPack');
        $tpl->removeBlocks();
        
        return $tpl;
    }
    
    
    /**
     * Извлича масив с използваните артикули-документи в бизнес документа
     *
     * @param core_Mvc $mvc        - клас на документа
     * @param int      $id         - ид на документа
     * @param string   $productFld - името на полето в което е ид-то на артикула
     *
     * @return array
     */
    public static function getUsedDocs(core_Mvc $mvc, $id, $productFld = 'productId')
    {
        $res = array();

        if(!isset($mvc->mainDetail)) return $res;

        $Detail = cls::get($mvc->mainDetail);
        $dQuery = $Detail->getQuery();
        $dQuery->where("#{$Detail->masterKey} = '{$id}'");
        $productIds = arr::extractValuesFromArray($dQuery->fetchAll(), $productFld);
        if(countR($productIds)){
            $pQuery = cat_Products::getQuery();
            $pQuery->in('id', $productIds);
            $pQuery->show('containerId');
            $res = arr::extractValuesFromArray($pQuery->fetchAll(), 'containerId');
        }

        return $res;
    }
    
    
    /**
     * Проверява имали такъв запис
     *
     * @param core_Detail $mvc
     * @param int         $masterId
     * @param int         $id
     * @param int         $productId
     * @param int         $packagingId
     * @param float       $price
     * @param NULL|float  $discount
     * @param NULL|float  $tolerance
     * @param NULL|int    $term
     * @param NULL|string $batch
     *
     * @return FALSE|stdClass
     */
    public static function fetchExistingDetail(core_Detail $mvc, $masterId, $id, $productId, $packagingId, $price, $discount, $tolerance = null, $term = null, $batch = null, $expenseItemId = null, $notes = null, $quantity = null)
    {
        $cond = "#{$mvc->masterKey} = {$masterId}";
        $vars = array('productId' => $productId, 'packagingId' => $packagingId, 'price' => $price, 'discount' => $discount);
        
        if ($mvc->getField('tolerance', false)) {
            $vars['tolerance'] = $tolerance;
        }
        if ($mvc->getField('term', false)) {
            $vars['term'] = $term;
        }
        
        if ($mvc->getField('batch', false)) {
            $vars['batch'] = $batch;
        }
        
        foreach ($vars as $key => $var) {
            if (isset($var)) {
                $cond .= " AND #{$key} = '{$var}'";
            } else {
                $cond .= " AND #{$key} IS NULL";
            }
        }
        
        if ($id) {
            $cond .= " AND #id != {$id}";
        }
        
        if ($mvc->getField('expenseItemId', false)) {
            if (isset($expenseItemId)) {
                $cond .= " AND #expenseItemId = {$expenseItemId}";
            } else {
                $cond .= ' AND #expenseItemId IS NULL';
            }
        }
        
        if (isset($quantity)) {
            $cond .= " AND #quantity = '{$quantity}'";
        }
        
        // Ако има забележки
        if (!empty($notes)) {
            
            // Сравняване на хеша на забележките с този на новата забележка
            $query = $mvc->getQuery();
            $query->XPR('hashNotes', 'varchar', 'MD5(#notes)');
            $notes = md5(gzcompress($notes));
            $cond .= " AND #hashNotes = '{$notes}'";
            $query->where($cond);
            
            return $query->fetch();
        }
        $cond .= " AND (#notes = '' OR #notes IS NULL)";
        
        return $mvc->fetch($cond);
    }
    
    
    /**
     * Сумиране на записи от бизнес документи по артикули
     *
     * @param $arrays - масив от масиви със детайли на бизнес документи
     *
     * @return array
     */
    public static function normalizeProducts($arrays, $subtractArrs = array())
    {
        $combined = array();

        foreach (array('arrays', 'subtractArrs') as $parameter) {
            $var = ${$parameter};
            
            if (is_array($var)) {
                foreach ($var as $arr) {
                    if (is_array($arr)) {
                        foreach ($arr as $p) {
                            $index = $p->productId;
                            $discount = $p->discount ?? null;
                            $price = $p->price ?? 0;
                            
                            if (!empty($p->notes)) {
                                $index .= '|' . serialize($p->notes) . '|';
                            }
                            
                            if (!isset($combined[$index])) {
                                $combined[$index] = (object) array(
                                    'productId' => $p->productId,
                                    'discount' => null,
                                    'fee' => null,
                                    'quantity' => 0,
                                    'sumAmounts' => 0,
                                    'deliveryTimeFromFee' => null,
                                    'syncFee' => false,
                                    'batches' => array(),
                                    'batchesSums' => array(),
                                );
                                
                                if (!empty($p->notes)) {
                                    $combined[$index]->notes = $p->notes;
                                }

                                if(is_array($p->batches ?? null)){
                                    $combined[$index]->batches = array();
                                    $combined[$index]->batchesSums = array();
                                }
                            }
                            
                            $d = &$combined[$index];
                            if ($discount != 1) {
                                $d->discount = max($d->discount, $discount);
                            }
                            
                            if (isset($p->fee) && $p->fee > 0) {
                                $d->fee += $p->fee;
                            }
                            
                            if (isset($p->deliveryTimeFromFee)) {
                                $d->deliveryTimeFromFee = min($d->deliveryTimeFromFee, $p->deliveryTimeFromFee);
                            }
                            
                            if (($p->syncFee ?? null) === true) {
                                $d->syncFee = true;
                            }

                            $sign = ($parameter == 'arrays') ? 1 : -1;
                            $d->quantity += $sign * $p->quantity;
                            $d->sumAmounts += $sign * ($p->quantity * $price * (1 - $discount));

                            if(is_array($p->batches ?? null)){
                                foreach ($p->batches as $batch => $batchQuantity){
                                    $d->batches[$batch] = ($d->batches[$batch] ?? 0) + $sign * $batchQuantity;
                                    $d->batchesSums[$batch] = ($d->batchesSums[$batch] ?? 0) + $sign * ($batchQuantity * $price * (1 - $discount));
                                }
                            }

                            if (empty($d->packagingId)) {
                                $d->packagingId = $p->packagingId ?? null;
                                $d->quantityInPack = $p->quantityInPack ?? null;
                            } else {
                                if (($p->quantityInPack ?? null) < $d->quantityInPack) {
                                    $d->packagingId = $p->packagingId ?? null;
                                    $d->quantityInPack = $p->quantityInPack ?? null;
                                }
                            }
                        }
                    }
                }
            }
        }

        if (countR($combined)) {
            foreach ($combined as &$det) {

                if(is_array($det->batches) && countR($det->batches)){
                    $sumBatches = $sumQuantities = 0;
                    foreach ($det->batches as $b => $q){
                        if($q <= 0) {
                            unset($det->batches[$b]);
                            unset($det->batchesSums[$b]);
                        } else {
                            $sumBatches += $det->batchesSums[$b];
                            $sumQuantities += $det->batches[$b];
                        }
                    }
                    $sumBatches = core_Math::roundNumber($sumBatches);
                    $sumQuantities = core_Math::roundNumber($sumQuantities);

                    $det->sumAmounts = max($det->sumAmounts, $sumBatches);
                    $det->quantity = max($det->quantity, $sumQuantities);
                    unset($det->batchesSums);
                }

                $delimiter = ($det->quantity * (1 - $det->discount));
                if (!empty($delimiter)) {
                    $det->price = $det->sumAmounts / $delimiter;
                    
                    if ($det->price < 0) {
                        $det->price = 0;
                    }
                } else {
                    $det->price = 0;
                }
            }
        }

        return $combined;
    }
    
    
    /**
     * Връща хинт с количеството в склада
     *
     * @param mixed $html
     * @param core_Mvc $mvc
     * @param int   $productId
     * @param int   $storeId
     * @param float $quantity
     * @param string $state
     * @param datetime $date
     * @param int $ignoreFirstDocumentPlannedInThread
     *
     * @return void
     */
    public static function getQuantityHint(&$html, $mvc, $productId, $storeId, $quantity, $state, $date = null, $ignoreFirstDocumentPlannedInThread = null)
    {
        if (!in_array($state, array('draft', 'pending'))) return;

        $pRec = cat_Products::fetch($productId, 'canStore,isPublic');

        // Ако артикулът е с моментна рецепта няма да се проверява за наличност
        if($mvc->manifactureProductsOnShipment ?? null) {
            $lastInstantBom = cat_Products::getLastActiveBom($productId, 'instant');
            if(is_object($lastInstantBom)) {
                $html = ht::createHint($html, "Артикулът е с моментна рецепта и ще бъде произведен при изписване от склада|*!", 'img/16/cog.png', false, array(), "class=doc-positive-quantity");
                return;
            }
        }

        if ($pRec->canStore != 'yes') return;

        $date = $date ?? null;
        $showStoreInMsg = isset($storeId) ? tr('в склада') : '';
        $stRec = store_Products::getQuantities($productId, $storeId, $date);

        $exRec = store_Products::fetch("#storeId = '{$storeId}' AND #productId = {$productId}");
        $minQuantityDate = is_object($exRec) ? $exRec->dateMin : null;

        // Ако има посочена нишка, чийто първи документ да се игнорира от хоризонтите,
        if(isset($ignoreFirstDocumentPlannedInThread)){
            if($firstDocument = doc_Threads::getFirstDocument($ignoreFirstDocumentPlannedInThread)){
                $skip = false;
                if($firstDocument->isInstanceOf('deals_DealMaster')){
                    $firstDocumentStoreId = $firstDocument->fetchField('shipmentStoreId');
                    if(empty($firstDocumentStoreId)){
                        $skip = true;
                    }
                }

                if(!$skip){
                    $iQuery = store_StockPlanning::getQuery();
                    $iQuery->where("#productId = {$productId} AND #sourceClassId = {$firstDocument->getInstance()->getClassId()} AND #sourceId = {$firstDocument->that} AND #storeId IS NOT NULL");
                    $iQuery->show('quantityIn,quantityOut');
                    $iRec = $iQuery->fetch();

                    // Ако първия документ в нишката е запазил, игнорират се запазените к-ва от него за документите в същия тред
                    if(is_object($iRec)){
                        if(is_object($stRec)){
                            $stRec->reserved -= $iRec->quantityOut;
                            $stRec->reserved = abs($stRec->reserved);
                            $stRec->expected -= $iRec->quantityIn;
                            $stRec->expected = abs($stRec->expected);
                            $stRec->free = $stRec->quantity - $stRec->reserved + $stRec->expected;
                        }
                    }
                }
            }
        }

        $freeQuantityOriginal = $stRec->free;
        $Double = core_Type::getByName('double(smartRound)');
        $freeQuantity = ($state == 'draft') ? $freeQuantityOriginal - $quantity : $freeQuantityOriginal;
        $freeQuantityMin = is_object($exRec) ? ($exRec->quantity - $exRec->reservedQuantityMin + $exRec->expectedQuantityMin) : null;

        $futureQuantity = $stRec->quantity - $quantity;
        $measureName = cat_UoM::getShortName(cat_Products::fetchField($productId, 'measureId'));
        $inStockVerbal = $Double->toVerbal($stRec->quantity);
        $inStockStyled = ht::styleNumber($inStockVerbal, $stRec->quantity);
        $aiHint = null;
        $class = 'doc-warning-quantity';
        $showNegativeWarning = $makeLink = true;

        if($mvc instanceof sales_SalesDetails){
            $showNegativeWarning = $pRec->isPublic == 'yes';
        }

        // Проверка дали има минимално разполагаемо
        $firstCheck = false;
        if(isset($minQuantityDate) && $date <= $minQuantityDate){
            if(($state == 'pending' && $freeQuantityMin < 0) || (($mvc instanceof sales_SalesDetails) && $state == 'draft' && $quantity > $freeQuantityMin)){
                if($showNegativeWarning){
                    if(isset($date) && $date != dt::today()){
                        $minDateVerbal = dt::mysql2verbal($minQuantityDate, 'd.m.Y');
                        $freeQuantityMinVerbal = ht::styleNumber(core_Type::getByName('double(smartRound)')->toVerbal($freeQuantityMin), $freeQuantityMin);
                        $hint = "Разполагаемо минимално налично към|* {$minDateVerbal}: {$freeQuantityMinVerbal} |{$measureName}|*";
                    } else {
                        if($stRec->quantity >= $quantity) {
                            $hint = "Наличността в склада е достатъчна за изпълнение / контиране на документа, но разполагаемата наличност е недостатъчна за изпълнението на всички чакащи документи!";
                        } else {
                            $hint = "Недостатъчна наличност|*(1): {$inStockStyled} |{$measureName}|*!<br>|Контирането на документа ще доведе до отрицателна наличност|* |{$showStoreInMsg}|*!";
                            $aiHint = 'Insufficient stock, goes negative';
                        }
                    }
                }

                $firstCheck = true;
            }
        }

        if(!$firstCheck){
            if ($futureQuantity < 0 && $freeQuantity < 0) {
                if($showNegativeWarning){
                    $hint = "Недостатъчна наличност|*(2): {$inStockStyled} |{$measureName}|*!<br>|Контирането на документа ще доведе до отрицателна наличност|* |{$showStoreInMsg}|*!";
                    $aiHint = 'Insufficient stock, goes negative';
                    if(haveRole('debug')) {
                        $hint .= "<br><i class='quiet'>(debug) количество: {$quantity}, бъдещо: {$futureQuantity}, разполагаемо {$freeQuantity} (текущо разп. {$freeQuantityOriginal}), налично {$stRec->quantity}</i>";
                    }
                    $class = 'doc-negative-quantity';
                    $makeLink = false;
                }
            } elseif ($futureQuantity < 0 && $freeQuantity >= 0) {
                if($showNegativeWarning) {
                    $freeQuantityOriginalVerbal = ht::styleNumber($Double->toVerbal($freeQuantityOriginal), $freeQuantityOriginal);
                    $hint = "Недостатъчна наличност|*: {$inStockStyled} |{$measureName}|*!<br>|Контирането на документа ще доведе до отрицателна наличност|* |{$showStoreInMsg}|*!<br>|Очаква се доставка - разполагаема наличност|*: {$freeQuantityOriginalVerbal} |{$measureName}|*";
                    $aiHint = 'Insufficient stock, goes negative; delivery expected';
                }
            } elseif ($futureQuantity >= 0 && $freeQuantity < 0) {
                if($showNegativeWarning) {
                    $freeQuantityOriginalVerbal = ht::styleNumber($Double->toVerbal($freeQuantityOriginal), $freeQuantityOriginal);
                    $hint = "Разполагаема наличност|*: {$freeQuantityOriginalVerbal} |{$measureName}|*<br>|Наличното количество|*: {$inStockStyled} |{$measureName}|* |е резервирано|*.";
                }
            }
        }
        
        if (!empty($hint)) {

            //  Показване на хоризонта при нужда
            $url = array('store_Products', 'list', 'storeId' => $storeId, 'productId' => $productId);
            if(isset($date)){
                $diff = dt::secsBetween(dt::verbal2mysql($date, false), dt::today());
                $url['horizon'] = $diff;
            }

            // Съобщението се превежда тук, за да остане линкът след него непокътнат
            $hint = new core_ET(tr($hint));

            // Линкът към наличностите е в самия хинт
            if ($makeLink === true && store_Stores::haveRightFor('select', $storeId) && store_Products::haveRightFor('list') && !Mode::isReadOnly()) {
                $link = ht::createLink(tr('Наличности в склада'), $url, false, 'ef_icon=img/16/package.png');
                $hint->append('<br>' . $link->getContent());
            }

            $html = ht::createHint($html, $hint, 'warning', false, array('isHtml' => true, 'aiHint' => $aiHint), "class={$class}");
        }

        if($pRec->isPublic == 'no') {
            if($futureQuantity > 0) {
                $html = ht::createHint($html, "Наличността в склада е по-голяма|*: {$inStockVerbal} {$measureName}", 'notice', false, array(), "class=doc-positive-quantity");
            }
        }
    }
    
    
    /**
     * Помощна ф-я обръщащи намерените к-ва и суми върнати от acc_Balances::getBlQuantities
     *  от една валута в друга подадена
     *
     * @see acc_Balances::getBlQuantities
     *
     * @param array    $array        - масив от обекти с ключ ид на перо на валута и полета amount и quantity
     * @param string   $currencyCode - към коя валута да се конвертират
     * @param DateTime $date         - дата
     *
     * @return array $res
     *               ->quantity - Количество във подадената валута
     *               ->amount   - Сума в основната валута
     */
    public static function convertJournalCurrencies($array, $currencyCode, $date)
    {
        $res = (object) array('quantity' => 0, 'amount' => 0);
        
        // Ако е масив
        if (is_array($array) && !empty($array)) {
            $currencyItemId = acc_Items::fetchItem('currency_Currencies', currency_Currencies::getIdByCode($currencyCode))->id;
            $currencyListId = acc_Lists::fetchBySystemId('currencies')->id;
            
            // За всеки обект от него
            foreach ($array as $itemId => $obj) {
                
                // Подсигуряваме се че ключа е перо от номенклатура валута
                $itemRec = acc_Items::fetch($itemId);
                $cCode = currency_Currencies::getCodeById($itemRec->objectId);
                expect(keylist::isIn($currencyListId, $itemRec->lists));
                
                // Ако ключа е търсената валута просто събираме
                if ($currencyItemId == $itemId) {
                    $quantity = $obj->quantity;
                } else {
                    if ($obj->amount) {
                        
                        // Ако има сума обръщаме сумата в количеството на основната валута чрез основния курс
                        $rate = currency_CurrencyRates::getRate($date, $currencyCode, null);
                        $quantity = $obj->amount / $rate;
                    } else {
                        // Ако не е конвертираме количеството във търсената валута
                        $quantity = currency_CurrencyRates::convertAmount($obj->quantity, $date, $cCode, $currencyCode);
                    }
                }
                
                // Ако няма сума я изчисляваме възоснова на основния курс
                if ($obj->amount) {
                    $amount = $obj->amount;
                } else {
                    $rate = currency_CurrencyRates::getRate($date, $cCode, null);
                    $amount = $rate * $quantity;
                }
                
                // Сумираме к-та и сумите към търсената валута
                $res->quantity += $quantity;
                $res->amount += $amount;
            }
        }
        
        return $res;
    }
    
    
    /**
     * Помощен метод връщащ дали не може да бъде избран документ от посочения вид
     * използва се за проверка дали при контиране/възстановяване/оттегляне дали потребителя
     * може да избере посочения обект: каса/б. сметка/склад
     *
     * @param string   $action        - действие с документа
     * @param stdClass $rec           - запис на документа
     * @param string   $ObjectManager - мениджър на обекта, който ще проверяваме можели да се избере
     * @param string   $objectIdField - поле на ид-то на обекта, който ще проверяваме можели да се избере
     *
     * @return bool - можели да се избере обекта или не
     */
    public static function canSelectObjectInDocument($action, $rec, $ObjectManager, $objectIdField)
    {
        // Ако действието е контиране/възстановяване/оттегляне
        if (($action == 'conto' || $action == 'restore' || $action == 'reject') && isset($rec)) {
            
            // Ако документа е чернова не проверяваме дали потребителя може да избере обекта
            if ($action == 'reject' && $rec->state == 'draft') {
                return true;
            }
            
            // Ако документа е бил чернова не проверяваме дали потребителя може да избере обекта
            if ($action == 'restore' && $rec->brState == 'draft') {
                return true;
            }
            
            // Ако има избран обект и потребителя не може да го избере връщаме FALSE
            if (isset($rec->{$objectIdField}) && !bgerp_plg_FLB::canUse($ObjectManager, $rec->{$objectIdField})) {
                return false;
            }
        }
        
        return true;
    }
    
    
    /**
     * Помощна ф-я връщаща подходящо представяне на клиентсктие данни и тези на моята фирма
     * в бизнес документите
     *
     * @param int $containerId       - ид на контейнер на документа
     * @param mixed $contragentClass - клас на контрагента
     * @param int   $contragentId    - ид на контрагента
     * @param int   $contragentName  - името на контрагента, ако е предварително известно
     *
     * @return array $res
     *               ['MyCompany']         - Името на моята фирма
     *               ['MyAddress']         - Адреса на моята фирма
     *               ['MyCompanyVatNo']    - ДДС номера на моята фирма
     *               ['uicId']             - Националния номер на моята фирма
     *               ['contragentName']    - Името на контрагента
     *               ['contragentAddress'] - Адреса на контрагента
     *               ['vatNo']             - ДДС номера на контрагента
     */
    public static function getDocumentHeaderInfo($containerId, $contragentClass, $contragentId, $contragentName = null)
    {
        // Ако е инсталиран пакета за многофирменост - моята фирма е тази посочена в първия документ на нишката
        $ownCompanyId = null;
        $Document = doc_Containers::getDocument($containerId);
        $docRec = $Document->fetch("activatedOn,threadId,{$Document->valiorFld}");

        if(core_Packs::isInstalled('holding')) {
            $firstDoc = doc_Threads::getFirstDocument($docRec->threadId);
            if($firstDoc->isInstanceOf('deals_DealMaster')) {
                if(isset($firstDoc->ownCompanyFieldName)) {
                    $ownCompanyId = $firstDoc->fetchField($firstDoc->ownCompanyFieldName);
                }
            }
        }

        // Данните на 'Моята фирма' към дата 00:00 на вальора
        $res = array();
        $dateFromWhichToGetName = !empty($docRec->{$Document->valiorFld}) ? $docRec->{$Document->valiorFld} : dt::now();
        $dateFromWhichToGetName = dt::mysql2verbal($dateFromWhichToGetName, 'Y-m-d 00:00:00');
        $ownCompanyData = crm_Companies::fetchOwnCompany($ownCompanyId, $dateFromWhichToGetName);

        // Името и адреса на 'Моята фирма'
        $Companies = cls::get('crm_Companies');
        $res['MyCompany'] = $ownCompanyData->companyVerb;
        $now = dt::now();

        if((!empty($ownCompanyData->validTo) && $now >= $ownCompanyData->validTo) || $now <= $ownCompanyData->validFrom) {
            $ownCompanyData2 =  crm_Companies::fetchOwnCompany($ownCompanyId);
            $warningMyCompanyArr =  static::getContragentDataCompareString($ownCompanyData, $ownCompanyData2);
            if(!empty($warningMyCompanyArr)) {
                if(core_Users::isPowerUser()) {
                    $res['MyCompany'] = ht::createHint($res['MyCompany'], 'Следните данни на моята фирма във визитката се различават от тези към вальора на документа|*: ' . implode(', ', $warningMyCompanyArr), 'warning');
                }
            }
        }

        // ДДС и националния номер на 'Моята фирма'
        $uic = $ownCompanyData->uicId ?? drdata_Vats::getUicByVatNo($ownCompanyData->vatNo);
        if ($uic != $ownCompanyData->vatNo) {
            $res['MyCompanyVatNo'] = core_Type::getByName('drdata_VatType')->toVerbal($ownCompanyData->vatNo);
        }
        $res['MyCompanyEori'] = core_Type::getByName('drdata_type_Eori')->toVerbal($ownCompanyData->eori);
        $res['uicId'] = $uic;
        
        // името, адреса и ДДС номера на контрагента
        if (isset($contragentClass, $contragentId)) {
            $ContragentClass = cls::get($contragentClass);
            $cData = $ContragentClass->getContragentData($contragentId, $dateFromWhichToGetName);
            $cName = ($cData->personVerb ?? null) ?: ($cData->companyVerb ?? null);
            $res['contragentName'] = $contragentName ?? $cName;

            $res['inlineContragentName'] = $res['contragentName'];
            $res['eori'] = core_Type::getByName('drdata_type_Eori')->toVerbal($cData->eori);
            $res['vatNo'] = core_Type::getByName('drdata_VatType')->toVerbal($cData->vatNo);

            // Аида чете документа без картона на контрагента - вижда тук, ако номерът е на друга фирма
            if (Mode::is('renderForLlm') && !empty($cData->vatNo)) {
                $vatNote = drdata_VatRegister::getLlmNote($cData->vatNo, $cName, false, $dateFromWhichToGetName);
                if ($vatNote !== '') {
                    $res['vatNo'] .= ' ' . doc_plg_LlmExportable::systemNote($vatNote);
                }
            }
            $res['contragentUicId'] = $cData->uicId;
            if (!empty($cData->uicId)) {
                $res['contragentUicCaption'] = ($ContragentClass instanceof crm_Companies) ? tr('ЕИК') : tr('ЕГН||Personal №');
            }

            if((!empty($cData->validTo) && $now >= $cData->validTo) || $now <= $cData->validFrom) {
                // Ако се извлича версия към по-стара дата - проверка дали се различават съществените данни
                $currentContragentData = $ContragentClass->getContragentData($contragentId);
                $warningMsgArr = static::getContragentDataCompareString($cData, $currentContragentData);
                if(!empty($warningMsgArr)) {
                    if(core_Users::isPowerUser()){
                        $res['contragentName'] = ht::createHint($res['contragentName'], "Следните полета във визитката се различават от тези към вальора на документа|*: " . implode(', ', $warningMsgArr), 'warning');
                    }
                }
            } elseif($res['contragentName'] != $cName){
                if(core_Users::isPowerUser()){
                    $res['contragentName'] = ht::createHint($res['contragentName'], 'Името на контрагента е променено в документа|*!', 'warning');
                }
            }
        } elseif (isset($contragentName)) {
            $res['contragentName'] = $contragentName;
        }
        
        $makeLink = (!Mode::is('pdf') && !Mode::is('text', 'xhtml') && !Mode::is('text', 'plain'));

        // Имената на 'Моята фирма' и контрагента са линкове към тях, ако потребителя има права
        if ($makeLink === true) {
            $res['MyCompany'] = ht::createLink($res['MyCompany'], crm_Companies::getSingleUrlArray($ownCompanyData->companyId));
            $res['MyCompany'] = $res['MyCompany']->getContent();
            
            if (isset($contragentClass, $contragentId)) {
                $res['contragentName'] = ht::createLink($res['contragentName'], $ContragentClass::getSingleUrlArray($contragentId));
                $res['contragentName'] = $res['contragentName']->getContent();
            }
        }

        $showCountries = true;
        if (isset($cData)) {
            $showCountries = !($ownCompanyData->countryId == $cData->countryId);
        }
        if (isset($contragentClass, $contragentId)) {
            $res['contragentAddress'] = $ContragentClass->getFullAdress($contragentId, false, $showCountries, true, $dateFromWhichToGetName)->getContent();
            $res['inlineContragentAddress'] = $ContragentClass->getFullAdress($contragentId, false, $showCountries, true, $dateFromWhichToGetName)->getContent();
            $res['inlineContragentAddress'] = str_replace('<br>', ',', $res['inlineContragentAddress']);
        }
        
        $res['MyAddress'] = $Companies->getFullAdress($ownCompanyData->companyId, true, $showCountries, true, $dateFromWhichToGetName)->getContent();

        if (isset($cData) && drdata_Countries::isEu($cData->countryId) && empty($cData->eori)) {
            unset($res['MyCompanyEori']);
        }

        return $res;
    }


    /**
     * Помощна ф-я връщаща разликата между контрагентските данни на един и същ контрагент
     *
     * @param stdClass $cData1
     * @param stdClass $cData2
     * @return array $warningMsgArr
     */
    public static function getContragentDataCompareString($cData1, $cData2)
    {
        $warningMsgArr = array();
        $personVerb1 = $cData1->personVerb ?? null;
        $personVerb2 = $cData2->personVerb ?? null;
        $vatNo1 = $cData1->vatNo ?? null;
        $vatNo2 = $cData2->vatNo ?? null;
        $eori1 = $cData1->eori ?? null;
        $eori2 = $cData2->eori ?? null;
        $uicId1 = $cData1->uicId ?? null;
        $uicId2 = $cData2->uicId ?? null;
        $cName1 = $personVerb1 ?: ($cData1->companyVerb ?? null);
        $cName2 = $personVerb2 ?: ($cData2->companyVerb ?? null);
        if ($cName1 != $cName2) {
            $warningMsgArr[] = tr('Име') . (!empty($cName2) ? " [{$cName2}]" : "");
        }
        if ($vatNo1 != $vatNo2) {
            $warningMsgArr[] = tr('ДДС№') . (!empty($vatNo2) ? " [{$vatNo2}]" : "");
        }
        if ($eori1 != $eori2) {
            $warningMsgArr[] = tr('ЕОРИ') . " [{$eori2}]";
        }
        if ($uicId1 != $uicId2) {
            $warningMsgArr[] = $personVerb1 ? tr('ЕГН') : (tr('Нац. №') . (!empty($uicId2) ? " [{$uicId2}]" : ''));
        }

        return $warningMsgArr;
    }


    /**
     * Помощна ф-я проверяваща дали подаденото к-во може да се зададе за опаковката
     *
     * @param int    $packagingId  - ид на мярка/опаковка
     * @param float  $packQuantity - к-во опаковка
     * @param string $warning      - предупреждение, ако има
     * @param string $type         - само за опаковки или мерки, или null за всички
     *
     * @return bool - дали к-то е допустимо или не
     */
    public static function checkQuantity($packagingId, $packQuantity, &$warning = null, $type = null)
    {
        $decLenght = strlen(substr(strrchr($packQuantity, '.'), 1));
        $uomRec = cat_UoM::fetch($packagingId, 'round,type');
        
        // Ако е указано да се проверява само за опаковка или мярка, и записа не е такъв, не се прави проверка
        if (isset($type) && $uomRec->type != $type) {
            return true;
        }
        
        if (isset($uomRec->round) && $decLenght > $uomRec->round) {
            if ($uomRec->round == 0) {
                $warning = 'Количеството трябва да е цяло число';
            } else {
                $round = cls::get('type_Int')->toVerbal($uomRec->round);
                $warning = "Количеството трябва да е с точност до|* <b>{$round}</b> |цифри след десетичния знак|*";
            }
            
            return false;
        }
        
        return true;
    }
    
    
    /**
     * Помощна ф-я проверяваща дали цената не е много малка
     *
     * @param float|NULL  $price     - цена
     * @param float       $quantity  - количество
     * @param bool        $autoPrice - дали е автоматично изчислена
     * @param string|NULL $msg       - съобщение за грешка ако има
     *
     * @return bool - дали цената е под допустимото
     */
    public static function isPriceAllowed($price, $quantity, $autoPrice = false, &$msg = null)
    {
        if (!$price) {
            return true;
        }
        if ($quantity == 0) {
            return true;
        }
        
        $amount = $price * $quantity;
        
        $round = round($amount, 2);
        $res = ((double) $round >= 0.01);
        
        if ($res === false) {
            if ($autoPrice === true) {
                $msg = 'Сумата на реда не може да бъде под|* <b>0.01</b>! |Моля увеличете количеството, защото цената по политика е много ниска|*';
            } else {
                $msg = 'Сумата на реда не може да бъде под|* <b>0.01</b>! |Моля променете количеството и/или цената|*';
            }
        }
        
        return $res;
    }
    
    
    /**
     * Връща динамично изчисления толеранс
     *
     * @param int   $tolerance
     * @param int   $productId
     * @param float $quantity
     *
     * @return mixed
     */
    public static function getToleranceRow($tolerance, $productId, $quantity)
    {
        $hint = false;
        
        if (!isset($tolerance)) {
            $tolerance = cat_Products::getTolerance($productId, $quantity);
            if ($tolerance) {
                $hint = true;
            }
        }
        
        if (isset($tolerance)) {
            $toleranceRow = core_Type::getByName('percent(smartRound)')->toVerbal($tolerance);
            if ($hint === true) {
                $toleranceRow = ht::createHint($toleranceRow, 'Толерансът е изчислен автоматично на база количеството и параметрите на артикула');
            }
            
            return $toleranceRow;
        }
    }
    
    
    /**
     * Проверка дали к-то е под МКП-то на артикула
     *
     * @param core_Form $form
     * @param int       $productId
     * @param float     $quantity
     * @param float     $quantityInPack
     * @param string    $quantityField
     * @param string    $action
     *
     * @return void
     */
    public static function isQuantityBellowMoq(&$form, $productId, $quantity, $quantityInPack, $quantityField = 'packQuantity', $action = 'sell')
    {
        $moq = $form->rec->_moq ?? null;
        
        if (!$moq) {
            $moq = cat_Products::getMoq($productId, $action);
        }
        
        if (isset($moq, $quantity) && $quantity < $moq) {
            $moq /= $quantityInPack;
            $verbal = core_Type::getByName('double(smartRound)')->toVerbal($moq);
            if (haveRole('powerUser')) {
                $form->setWarning($quantityField, "Минималното количество за поръчка в избраната мярка/опаковка e|*: <b>{$verbal}</b>");
            } else {
                $form->setError($quantityField, "Минималното количество за поръчка в избраната мярка/опаковка e|*: <b>{$verbal}</b>");
            }
        }
    }
    
    
    /**
     * Превръща HTML-а в условие от артикулите (линкове, курсив, удебеляване) в richtext
     *
     * @param string $cond
     *
     * @return string
     */
    public static function conditionHtmlToRichtext($cond)
    {
        // Защитените richtext блокове се пазят както са
        $parts = preg_split('/(\[html\].*?\[\/html\]|\[code(?:=[a-z0-9]{1,32})?\].*?\[\/code\]|`[^`\r\n]+`)/isu', $cond ?? '', -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => &$part) {
            if ($i % 2) continue;

            $part = preg_replace_callback('/<a\s[^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/isu', function ($m) {
                $url = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
                $text = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES, 'UTF-8'));

                return ($text === '' || $text == $url) ? $url : "[link={$url}]{$text}[/link]";
            }, $part);
            $part = preg_replace(array('/<(\/?)i>/i', '/<(\/?)(b|strong)>/i'), array('[$1i]', '[$1b]'), $part);
        }
        unset($part);

        return implode('', $parts);
    }


    /**
     * Помощна ф-я за показване на всички условия идващи от артикулите на един детайл
     *
     * @param core_Detail $Detail
     * @param int         $masterId
     * @param core_Master $Master
     * @param string|NULL $lg
     *
     * @return array $res
     */
    public static function getConditionsFromProducts($Detail, $Master, $masterId, $lg)
    {
        $res = array();
        
        // Намиране на детайлите
        $Detail = cls::get($Detail);
        $dQuery = $Detail->getQuery();
        $dQuery->where("#{$Detail->masterKey} = {$masterId}");
        $dQuery->show('productId,quantity');
        $type = ($Master instanceof purchase_Purchases) ? 'purchase' : (($Master instanceof deals_QuotationMaster) ? 'quotation' : 'sale');
        $allProducts = $productConditions = array();
        
        if (!empty($lg)) {
            core_Lg::push($lg);
        }
        
        while ($dRec = $dQuery->fetch()) {
            
            // Опит за намиране на условията
            try{
                $conditions = cat_Products::getConditions($dRec->productId, $type, $lg);
            } catch(core_exception_Expect $e){
                $conditions = array();
            }

            $allProducts[$dRec->productId] = $dRec->productId;
            if (is_array($conditions)) {
                foreach ($conditions as $t) {
                    
                    // Нормализиране на условието
                    $key = md5(strtolower(str::utf2ascii(trim($t))));
                    $value = preg_replace('!\s+!', ' ', str::mbUcfirst($t));
                    $res[$key] = $value;

                    $productConditions[$key] = isset($productConditions[$key]) && is_array($productConditions[$key])
                        ? $productConditions[$key]
                        : array();
                    
                    // Запомня се кои артикули подават същото условие
                    if (!array_key_exists($dRec->productId, $productConditions[$key])) {
                        $code = cat_Products::fetchField($dRec->productId, 'code');
                        $code = (!empty($code)) ? $code : "Art{$dRec->productId}";
                        $productConditions[$key][$dRec->productId] = $code;
                    }
                }
            }
        }
        
        foreach ($res as $key => &$val) {
            if (is_array($productConditions[$key]) && countR($productConditions[$key]) != countR($allProducts)) {
                $valSuffix = new core_ET(tr('За|* [#Articles#]'));
                $valSuffix->replace(implode(', ', $productConditions[$key]), 'Articles');
                $valSuffix = ' <i>(' . $valSuffix->getContent() . ')</i>';
                
                $bold = false;
                foreach (array('strong', 'b') as $tag) {
                    if (preg_match("/<{$tag}>(.*)<\/{$tag}>/", $val, $m)) {
                        $bold = $tag;
                        break;
                    }
                }
                
                if ($bold !== false) {
                    $valSuffix = "<{$bold}>{$valSuffix}</{$bold}>";
                }
                $val .= $valSuffix;
            }
        }
        
        if (!empty($lg)) {
            core_Lg::pop();
        }
        
        return $res;
    }
    
    
    /**
     * Помощна ф-я връщаща дефолтното количество за артикула в бизнес документ
     *
     * @param int $productId
     * @param int $packagingId
     *
     * @return float|NULL $defQuantity
     */
    public static function getDefaultPackQuantity($productId, $packagingId)
    {
        $defQuantity = cat_Products::getMoq($productId);
        $defQuantity = !empty($defQuantity) ? $defQuantity : cat_UoM::fetchField($packagingId, 'defQuantity');
        
        return ($defQuantity) ? $defQuantity : null;
    }
    
    
    /**
     * Замразява отстъпката на ред при активиране: discount става осреднената с автоматичната,
     * а ръчната (0 при липса) се пази в inputDiscount, който е и белегът за замразен ред
     *
     * @param stdClass $dRec
     * @param int      $precision
     *
     * @return bool дали редът е променен
     */
    public static function freezeDetailDiscount($dRec, $precision)
    {
        if (empty($dRec->discount) && empty($dRec->autoDiscount)) {

            return false;
        }

        // Вече замразен ред (напр. ревъртнат без размразяване) не натрупва автоматичната повторно
        $manual = isset($dRec->inputDiscount) ? $dRec->inputDiscount : ($dRec->discount ?? null);
        $dRec->inputDiscount = !empty($manual) ? $manual : 0;
        if (isset($dRec->autoDiscount)) {
            $dRec->discount = !empty($manual) ? round((1 - (1 - $manual) * (1 - $dRec->autoDiscount)), $precision) : $dRec->autoDiscount;
        } else {
            $dRec->discount = $manual;
        }

        return true;
    }


    /**
     * Размразява редовете след ревъртване на контировката: discount отново е само ръчната отстъпка
     *
     * @param core_Master $masterMvc
     * @param int         $masterId
     */
    public static function restoreInputDiscounts($masterMvc, $masterId)
    {
        $Detail = cls::get($masterMvc->mainDetail);
        $query = $Detail->getQuery();
        $query->where(array("#{$Detail->masterKey} = [#1#]", $masterId));
        $query->where('#inputDiscount IS NOT NULL');

        $saveRecs = array();
        while ($dRec = $query->fetch()) {
            $dRec->discount = !empty($dRec->inputDiscount) ? $dRec->inputDiscount : null;
            $dRec->inputDiscount = null;
            $saveRecs[] = $dRec;
        }

        if (countR($saveRecs)) {
            $Detail->saveArray($saveRecs, 'id,discount,inputDiscount');
            $masterMvc->updateMaster($masterId);
        }
    }


    /**
     * Помощна ф-я за рекалкулиране на курса на бизнес документ
     *
     * @param mixed  $masterMvc
     * @param int    $masterId
     * @param float  $newRate
     * @param string $priceFld
     * @param string $rateFld
     */
    public static function recalcRate($masterMvc, $masterId, $newRate, $priceFld = 'price', $rateFld = 'currencyRate')
    {
        $rec = $masterMvc->fetchRec($masterId);

        if ($masterMvc instanceof deals_InvoiceMaster) {
            $rateFld = 'rate';
        }

        $updateMaster = false;
        if ($masterMvc instanceof acc_ValueCorrections) {
            $rec->amount = round(($rec->amount / $rec->rate) * $newRate, 6);
            foreach ($rec->productsData as &$pData){
                $pData->allocated = round(($pData->allocated / $rec->rate) * $newRate, 6);
            }
            $rec->rate = $newRate;
        } elseif($masterMvc instanceof deals_PaymentDocument) {
            if(round($rec->amountDeal,2) == round($rec->amount, 2)) {
                $rec->rate = $newRate;
            }
        } elseif(isset($masterMvc->mainDetail)) {

            $Detail = cls::get($masterMvc->mainDetail);
            $dQuery = $Detail->getQuery();
            $dQuery->where("#{$Detail->masterKey} = {$rec->id}");

            Mode::push("stopMasterUpdate{$rec->id}", true);
            while ($dRec = $dQuery->fetch()) {
                if($rec->{$rateFld}){
                    $dRec->{$priceFld} = ($dRec->{$priceFld} / $rec->{$rateFld}) * $newRate;
                } else {
                    $dRec->{$priceFld} = $dRec->{$priceFld} * $newRate;
                    wp($dRec, $rec, $rateFld);
                }

                if ($masterMvc instanceof deals_InvoiceMaster) {
                    $dRec->packPrice = $dRec->{$priceFld} * $dRec->quantityInPack;
                    $dRec->amount = $dRec->packPrice * $dRec->quantity;
                }

                $Detail->save($dRec);
            }
            Mode::pop("stopMasterUpdate{$rec->id}");

            $updateMaster = true;
            $oldRate = $rec->{$rateFld};
            $rec->{$rateFld} = $newRate;
            if ($masterMvc instanceof deals_InvoiceMaster) {
                //$rec->displayRate = $newRate;
                if ($rec->dpOperation == 'accrued' || isset($rec->changeAmount)) {
                    // Изчисляване на стойността на ддс-то
                    $periodRec = acc_Periods::fetchByDate();
                    $vat = $periodRec->vatRate ?? null;
                    if(isset($rec->dpVatGroupId)){
                        $vat = acc_VatGroups::fetchField($rec->dpVatGroupId, 'vat');
                    }
                    if ($rec->vatRate != 'yes' && $rec->vatRate != 'separate') {
                        $vat = 0;
                    }

                    if(isset($rec->dpAmount)){
                        $rec->dealValue = ($rec->dpAmount / $oldRate) * $rec->displayRate;
                        $diff = ($rec->dpAmount / $oldRate) * $newRate;
                        $rec->dpAmount = $diff;
                    } else {
                        $diff = $rec->changeAmount * $rec->displayRate;
                        $rec->dealValue = $diff;
                    }

                    $rec->vatAmount = $diff * $vat;
                    $updateMaster = false;
                } elseif($rec->dpOperation == 'deducted' && isset($rec->dpAmount)){
                    $diff = ($rec->dpAmount / $oldRate) * $newRate;
                    $rec->dpAmount = $diff;
                }
            }
        }
        $rec->_recalcRate = true;
        Mode::push('dontUpdateKeywords', true);
        $masterMvc->save($rec);

        $logMsg = 'Промяна на курс';
        if ($updateMaster) {
            $masterMvc->updateMaster_($rec);
        }
        Mode::pop('dontUpdateKeywords');
        if ($rec->state == 'active') {

            $deletedRec = null;
            acc_Journal::deleteTransaction($masterMvc->getClassId(), $rec->id, $deletedRec);

            $popReconto = $popRecontoDate = false;
            try{
                if(is_object($deletedRec)){
                    Mode::push('recontoWithCreatedOnDate', $deletedRec->createdOn);
                    $popRecontoDate = true;
                }
                Mode::push('recontoTransaction', true);
                $popReconto = true;
                acc_Journal::saveTransaction($masterMvc->getClassId(), $rec->id, false);
                Mode::pop('recontoTransaction');
                $popReconto = false;
                if($popRecontoDate){
                    Mode::pop('recontoWithCreatedOnDate');
                    $popRecontoDate = false;
                }
                $logMsg = 'Реконтиране след промяна на курса';
            } catch(acc_journal_RejectRedirect  $e) {
                if(is_object($deletedRec)) {
                    acc_Journal::restoreDeleted($masterMvc->getClassId(), $rec->id, $deletedRec, $deletedRec->_details);
                }
                if($popReconto){
                    Mode::pop('recontoTransaction');
                }
                if($popRecontoDate){
                    Mode::pop('recontoWithCreatedOnDate');
                }
                wp($e);
                $logMsg = 'Грешка при опит за реконтиране';
            }
        }

        $masterMvc->logWrite($logMsg, $rec->id);
    }
    
    
    /**
     * Помощна ф-я за намиране на транспортното тегло/обем
     */
    private static function getMeasureRow($productId, $packagingId, $quantity, $type, &$value, $masterState)
    {
        expect(in_array($type, array('volume', 'weight', 'netWeight', 'tareWeight')));
        $hint = $warning = false;
        
        // Ако артикула не е складируем не му се изчислява транспортно тегло
        $isStorable = cat_products::fetchField($productId, 'canStore');
        if ($isStorable != 'yes') {
            return;
        }
        if(in_array($masterState, array('draft', 'pending'))) {
            $liveValue = null;
            if ($type == 'weight') {
                $liveValue = cat_Products::getTransportWeight($productId, $quantity);
            } elseif($type == 'netWeight') {
                $netWeight = cat_Products::convertToUom($productId, 'kg');

                if(isset($netWeight)) {
                    $liveValue = $netWeight * $quantity;
                }
            } elseif($type == 'volume') {
                $liveValue = cat_Products::getTransportVolume($productId, $quantity);
            }

            // Ако няма тегло взима се 'live'
            if (!isset($value)) {
                $value = $liveValue;

                if (isset($value)) {
                    $hint = true;
                }
            } elseif ($liveValue) {

                $percentChange = abs(round((1 - $value / $liveValue) * 100, 3));
                if ($percentChange >= 25) {
                    $warning = true;
                }
            }
        }

        // Ако няма тегло не се прави нищо
        if (!isset($value)) return;
        
        $valueType = ($type == 'volume') ? 'cat_type_Volume' : 'cat_type_Weight(decimals=2)';
        // Обемът е в m³: 6 знака пазят и обеми под литър
        $value = round($value, ($type == 'volume') ? 6 : 3);
       
        // Вербализиране на теглото
        $valueRow = core_Type::getByName($valueType)->toVerbal($value);
        if(!Mode::isReadOnly() && $hint === true) {
            $hintType = ($type == 'weight') ? 'Транспортното тегло e прогнозно' : (($type == 'volume') ? 'Транспортният обем е прогнозен' : (($type == 'netWeight') ? 'Нето теглото е прогнозно' : 'Тарата е прогнозна'));
            $valueRow = "<span class='blueText'>{$valueRow}</span>";
            $valueRow = ht::createHint($valueRow, "{$hintType} на база количеството", 'notice', false);
        }

        // Показване на предупреждение
        if ($warning === true) {
            $liveValueVerbal = core_Type::getByName($valueType)->toVerbal($liveValue);
            $valueRow = ht::createHint($valueRow, "Има разлика от над|* 25|% с очакваното|* {$liveValueVerbal}", 'warning', false);
        }

        return $valueRow;
    }
    
    
    /**
     * Връща реда за транспортният обем на артикула
     *
     * @param int        $productId   - артикул
     * @param int        $packagingId - ид на опаковка
     * @param int        $quantity    - общо количество
     * @param string     $masterState - общо количество
     * @param float|NULL $weight      - обем на артикула (ако няма се взима 'live')
     *
     * @return core_ET|NULL - шаблона за показване
     */
    public static function getVolumeRow($productId, $packagingId, $quantity, $masterState, &$volume = null)
    {
        $res = self::getMeasureRow($productId, $packagingId, $quantity, 'volume', $volume, $masterState);

        return $res;
    }



    /**
     * Показва реда за логистичната информация за артикула
     *
     * @param $productId
     * @param $packagingId
     * @param $quantity
     * @param string $masterState
     * @param null|int $transUnitId
     * @param null|double $transUnitQuantity
     * @return null|array
     */
    public static function getTransUnitRow($productId, $packagingId, $quantity, $masterState, $transUnitId = null, $transUnitQuantity = null)
    {
        if(isset($transUnitId) && isset($transUnitQuantity)){

            return trans_TransportUnits::display($transUnitId, $transUnitQuantity);
        }

        if(in_array($masterState, array('draft', 'pending'))){
            $bestArr = trans_TransportUnits::getBestUnit($productId, $quantity, $packagingId);
            if(isset($bestArr)){
                $row = trans_TransportUnits::display($bestArr['unitId'], $bestArr['quantity']);
                $row = "<span class='blueText'>{$row}</span>";

                return ht::createHint($row, 'Логистичните единици са изчислени динамично', 'notice', false);

            }
        }

        return null;
    }


    /**
     * Връща реда за транспортното тегло на артикула
     *
     * @param int        $productId   - артикул
     * @param int        $packagingId - ид на опаковка
     * @param int        $quantity    - общо количество
     * @param string     $masterState - общо количество
     * @param float|NULL $weight      - тегло на артикула (ако няма се взима 'live')
     *
     * @return core_ET|NULL - шаблона за показване
     */
    public static function getWeightRow($productId, $packagingId, $quantity, $masterState, &$weight = null)
    {
        $res = self::getMeasureRow($productId, $packagingId, $quantity, 'weight', $weight, $masterState);

        return $res;
    }


    /**
     * Връща нето теглото на реда
     *
     * @param int        $productId   - артикул
     * @param int        $packagingId - ид на опаковка
     * @param int        $quantity    - общо количество
     * @param string     $masterState - общо количество
     * @param float|NULL $netWeight   - тегло на артикула (ако няма се взима 'live')
     *
     * @return core_ET|NULL - шаблона за показване
     */
    public static function getNetWeightRow($productId, $packagingId, $quantity, $masterState, &$netWeight = null)
    {
        $res = self::getMeasureRow($productId, $packagingId, $quantity, 'netWeight', $netWeight, $masterState);

        return $res;
    }


    /**
     * Връща масив с фактурите в треда (тредовете)
     *
     * @param mixed         $threadId        - ид на нишка или масив от ид-та на нишки
     * @param datetime|NULL $valior          - ф-рите до дата, или NULL за всички
     * @param bool          $showInvoices    - да се показват само обикновените ф-ри
     * @param bool          $showDebitNotes  - да се показват и ДИ
     * @param bool          $showCreditNotes - да се показват и КИ
     *
     * @return array $invoices         - масив с ф-ри или броя намерени фактури
     */
    public static function getInvoicesInThread($threadId, $valior = null, $showInvoices = true, $showDebitNotes = true, $showCreditNotes = true)
    {
        $invoices = array();
        $threads = is_array($threadId) ? $threadId : array($threadId => $threadId);
        
        foreach (array('sales_Invoices', 'purchase_Invoices') as $class) {
            $Cls = cls::get($class);
            $iQuery = $Cls->getQuery();
            $iQuery->in('threadId', $threads);
            $iQuery->where("#state = 'active'");
            $iQuery->orderBy('date,number,type,dealValue', 'ASC');
            $iQuery->show('number,containerId,contragentClassId');
            
            if (isset($valior)) {
                $iQuery->where("#date <= '{$valior}'");
            }
            
            $whereArr = array();
            if ($showInvoices === true) {
                $whereArr[] = "#type = 'invoice'";
            }
            
            if ($showDebitNotes === true) {
                $whereArr[] = "#type = 'dc_note' && #dealValue > 0";
            }
            
            if ($showCreditNotes === true) {
                $whereArr[] = "#type = 'dc_note' && #dealValue <= 0";
            }
            
            if (countR($whereArr)) {
                $iQuery->where(implode(' || ', $whereArr));
            }
            
            while ($iRec = $iQuery->fetch()) {
                $invoices[$iRec->containerId] = $Cls->getVerbal($iRec, 'number');
            }
        }
        
        return $invoices;
    }


    /**
     * Връща нишките, които обединява или са обединени от дадена нишка
     *
     * @param int $threadId
     * @return array
     */
    public static function getCombinedThreads($threadId)
    {
        if (array_key_exists($threadId, self::$combinedThreads)) {
            return self::$combinedThreads[$threadId];
        }

        $firstDoc = doc_Threads::getFirstDocument($threadId);
        if(!is_object($firstDoc)) return array();
        if (!$firstDoc->isInstanceOf('deals_DealBase')) return array();

        // Ако сделката е приключена, проверява се дали не е приключена с друга сделка
        if ($firstDoc->fetchField('state') == 'closed') {
            $firstDocRec = $firstDoc->fetch('folderId,id');
            $dQuery = $firstDoc->getInstance()->getQuery();
            $dQuery->where("LOCATE('|{$firstDocRec->id}|', #closedDocuments) AND #folderId = {$firstDocRec->folderId}");

            // Ако е подменя се треда с този на обединяващата сделка, защото тя ще се използва за основа
            $_fetchedRec = $dQuery->fetch();
            if ($combinedThread = (is_object($_fetchedRec) ? $_fetchedRec->threadId : null)) {
                $firstDoc = doc_Threads::getFirstDocument($combinedThread);
                $threadId = $combinedThread;
            }
        }

        // Ако сделката е обединяваща взимат се всички нишки, които обединява
        $threads = array($threadId => $threadId);
        $closedDocs = $firstDoc->fetchField('closedDocuments');
        $closedDocs = keylist::toArray($closedDocs);
        if (is_array($closedDocs) && countR($closedDocs)) {
            foreach ($closedDocs as $docId) {
                if ($dThreadId = $firstDoc->getInstance()->fetchField($docId, 'threadId')) {
                    $threads[$dThreadId] = $dThreadId;
                }
            }
        }

        return $threads;
    }


    /**
     * Задава предварително сглобени групи за getCombinedThreads(); null изчиства кеша
     *
     * @param array|null $groups - [threadId => [threadId => threadId]]
     */
    public static function setCombinedThreads($groups)
    {
        if (is_null($groups)) {
            self::$combinedThreads = array();
        } else {
            self::$combinedThreads = $groups + self::$combinedThreads;
        }
    }


    /**
     * Помощен метод връщащ разпределението на плащанията по фактури
     *
     * Основни правила (важни за FX/евро):
     *  - Към allocationOfPayments подаваме:
     *      pay->available = сума във валутата на платежния документ (pay currency)
     *      pay->currencyId = код на валутата на платежния документ
     *      pay->rate = (payCurrency -> BASE) към датата на плащането
     *
     *  - BASE валутата за датата се взима от: acc_Periods::getBaseCurrencyCode($date)
     *
     *  - При превалутиране (и изобщо когато има и amount и amountDeal):
     *      Курсът за платежния документ се взима ПРИОРИТЕТНО от отношението на сумите в документа,
     *      а не от таблицата с курсове (защото може да има договорен/закръглен курс, такси, и т.н.).
     *
     *  - ВАЖНО за currency_CurrencyRates::getRate():
     *      При теб getRate($date, $from, $to) връща курс FROM -> TO.
     *
     * @param int            $threadId
     * @param datetime|NULL  $valior
     * @param boolean        $onlyExactPayments
     * @param boolean        $applyNotesToTheInvoice
     *
     * @return array
     */
    public static function getInvoicePayments($threadId, $valior = null, $onlyExactPayments = true, $applyNotesToTheInvoice = true)
    {
        $threads = static::getCombinedThreads($threadId);
        if (!countR($threads)) {
            return array();
        }

        $invoicesArr = self::getInvoicesInThread($threads, $valior, true, true, true);
        if (!countR($invoicesArr)) {
            return array();
        }

        core_Debug::startTimer('CALC_INVOICE_PAYMENTS');

        // Класовете на документите в нишките, за да не се търси в липсващите
        $docClasses = $containerClasses = array();
        $cQuery = doc_Containers::getQuery();
        $cQuery->in('threadId', $threads);
        $cQuery->show('id,docClass');

        // Таблицата е MyISAM - без HIGH_PRIORITY чака зад чужди записи
        $cQuery->highPriority = true;
        $cQuery->selectOnReplica();
        while ($cRec = $cQuery->fetch()) {
            $docClasses[$cRec->docClass] = $cRec->docClass;
            $containerClasses[$cRec->id] = $cRec->docClass;
        }

        // Фактурите се извличат с по една заявка на клас
        $invoiceRecs = $invoiceCidsByClass = array();
        foreach (array_keys($invoicesArr) as $containerId) {
            $invoiceCidsByClass[$containerClasses[$containerId] ?? 0][$containerId] = $containerId;
        }
        foreach ($invoiceCidsByClass as $classId => $cIds) {
            if (empty($classId)) continue;

            $iQuery = cls::get($classId)->getQuery();
            $iQuery->in('containerId', $cIds);
            $iQuery->selectOnReplica();
            while ($iRec = $iQuery->fetch()) {
                $invoiceRecs[$iRec->containerId] = $iRec;
            }
        }

        // Платежните документи в нишките
        $payDocs = $payContainerIds = array();
        foreach (array(
                     'cash_Pko',
                     'cash_Rko',
                     'bank_IncomeDocuments',
                     'bank_SpendingDocuments',
                     'findeals_CreditDocuments',
                     'findeals_DebitDocuments'
                 ) as $Pay) {

            $Pdoc = cls::get($Pay);
            if (!isset($docClasses[$Pdoc->getClassId()])) continue;

            // Полетата нужни и за getPaymentData, за да не се презарежда записът
            $showFields = array('id', 'containerId', 'threadId', 'amountDeal', 'amount', 'isReverse', 'activatedOn', 'valior');
            foreach (array('currencyId', 'dealCurrencyId', 'operationSysId', 'earlyPaymentUntil', 'earlyPaymentPercent') as $fld) {
                if ($Pdoc->getField($fld, false)) {
                    $showFields[] = $fld;
                }
            }

            $pQuery = $Pdoc->getQuery();
            $pQuery->in('threadId', $threads);
            $pQuery->where("#state = 'active'");
            $pQuery->show(implode(',', $showFields));

            // Изричен ред, за да е еднакъв и при общото зареждане (getInvoicePaymentsBulk)
            $pQuery->orderBy('threadId,id', 'ASC');

            if (isset($valior)) {
                $pQuery->where("#valior <= '{$valior}'");
            }

            $pQuery->selectOnReplica();
            while ($pRec = $pQuery->fetch()) {
                $payDocs[] = array($Pay, $Pdoc, $pRec);
                $payContainerIds[$pRec->containerId] = $pRec->containerId;
            }
        }

        // Насочванията към фактури на всички плащания с една заявка (както в deals_InvoicesToDocuments::getInvoiceArr)
        $invArrByPayment = array();
        if (countR($payContainerIds)) {
            $itdQuery = deals_InvoicesToDocuments::getQuery();
            $itdQuery->in('documentContainerId', $payContainerIds);
            $itdQuery->orderBy('id', 'ASC');
            $itdQuery->selectOnReplica();
            while ($itdRec = $itdQuery->fetch()) {
                $invArrByPayment[$itdRec->documentContainerId][$itdRec->id] = $itdRec;
            }
        }

        // Сделките с плащане в нишките
        $dealPayRecs = array();
        foreach (array('sales_Sales', 'purchase_Purchases') as $dealDoc) {
            $DealDoc = cls::get($dealDoc);
            if (!isset($docClasses[$DealDoc->getClassId()])) continue;

            $dQuery = $DealDoc->getQuery();
            $dQuery->in('threadId', $threads);
            $dQuery->where("#state IN ('active', 'closed')");
            $dQuery->where(array("#contoActions LIKE '%pay%'"));
            $dQuery->show('containerId,amountDeal,currencyRate,currencyId,valior');
            $dQuery->orderBy('threadId,id', 'ASC');

            if (isset($valior)) {
                $dQuery->where("#valior <= '{$valior}'");
            }

            while ($dRec = $dQuery->fetch()) {
                $dealPayRecs[] = $dRec;
            }
        }

        $newInvoiceArr = self::calcInvoicePayments(array_keys($invoicesArr), $invoiceRecs, $payDocs, $invArrByPayment, $dealPayRecs, $onlyExactPayments, $applyNotesToTheInvoice);

        core_Debug::stopTimer('CALC_INVOICE_PAYMENTS');

        return $newInvoiceArr;
    }


    /**
     * Разпределението на плащанията по фактури за много нишки с общи заявки
     *
     * За всяка нишка резултатът е като от getInvoicePayments() със същите параметри
     *
     * @param array          $threadIds
     * @param datetime|NULL  $valior
     * @param boolean        $onlyExactPayments
     * @param boolean        $applyNotesToTheInvoice
     *
     * @return array [threadId => разпределение като от getInvoicePayments()]
     */
    public static function getInvoicePaymentsBulk($threadIds, $valior = null, $onlyExactPayments = true, $applyNotesToTheInvoice = true)
    {
        $groups = $groupOfThread = array();
        foreach ($threadIds as $threadId) {
            $threads = static::getCombinedThreads($threadId);
            if (!countR($threads)) continue;

            ksort($threads);
            $key = implode('|', $threads);
            $groups[$key] = $threads;
            $groupOfThread[$threadId] = $key;
        }

        // Цяла група влиза в една партида, за да е подредена като при getInvoicePayments()
        $results = $batch = $batchThreads = array();
        foreach ($groups as $key => $threads) {
            if (countR($batch) && countR($batchThreads + $threads) > 1000) {
                $results += self::getInvoicePaymentsForGroups($batch, $batchThreads, $valior, $onlyExactPayments, $applyNotesToTheInvoice);
                $batch = $batchThreads = array();
            }
            $batch[$key] = $threads;
            $batchThreads += $threads;
        }
        if (countR($batch)) {
            $results += self::getInvoicePaymentsForGroups($batch, $batchThreads, $valior, $onlyExactPayments, $applyNotesToTheInvoice);
        }

        $res = array();
        foreach ($threadIds as $threadId) {
            $res[$threadId] = isset($groupOfThread[$threadId]) ? $results[$groupOfThread[$threadId]] : array();
        }

        return $res;
    }


    /**
     * Зарежда с общи заявки данните на няколко групи нишки и разпределя плащанията по групи
     *
     * @param array          $groups - [ключ => [threadId => threadId]]
     * @param array          $threads - всички нишки на групите
     * @param datetime|NULL  $valior
     * @param boolean        $onlyExactPayments
     * @param boolean        $applyNotesToTheInvoice
     *
     * @return array [ключ => разпределение като от getInvoicePayments()]
     */
    private static function getInvoicePaymentsForGroups($groups, $threads, $valior, $onlyExactPayments, $applyNotesToTheInvoice)
    {
        core_Debug::startTimer('CALC_INVOICE_PAYMENTS');

        $groupsOfThread = array();
        foreach ($groups as $key => $gThreads) {
            foreach ($gThreads as $threadId) {
                $groupsOfThread[$threadId][$key] = $key;
            }
        }

        // Фактурите с условията и реда на getInvoicesInThread(), заедно с целите записи
        $invoiceIds = $invoiceRecs = array();
        foreach (array('sales_Invoices', 'purchase_Invoices') as $class) {
            $iQuery = cls::get($class)->getQuery();
            $iQuery->in('threadId', $threads);
            $iQuery->where("#state = 'active'");
            $iQuery->orderBy('date,number,type,dealValue', 'ASC');

            // Само полетата за calcInvoicePayments() - без ключовите думи и останалите колони
            $iQuery->show('containerId,threadId,date,dueDate,dealValue,discountAmount,vatAmount,rate,currencyId,type,originId');
            if (isset($valior)) {
                $iQuery->where("#date <= '{$valior}'");
            }
            $iQuery->where("#type = 'invoice' || #type = 'dc_note' && #dealValue > 0 || #type = 'dc_note' && #dealValue <= 0");

            while ($iRec = $iQuery->fetch()) {
                foreach ($groupsOfThread[$iRec->threadId] ?? array() as $key) {
                    $invoiceIds[$key][$iRec->containerId] = $iRec->containerId;
                }
                $invoiceRecs[$iRec->containerId] = $iRec;
            }
        }

        // Плащанията трябват само за групите с фактури
        $activeThreads = array();
        foreach (array_keys($invoiceIds) as $key) {
            $activeThreads += $groups[$key];
        }

        $payDocs = $payContainerIds = $invArrByPayment = $dealPayRecs = array();
        if (countR($activeThreads)) {
            foreach (array(
                         'cash_Pko',
                         'cash_Rko',
                         'bank_IncomeDocuments',
                         'bank_SpendingDocuments',
                         'findeals_CreditDocuments',
                         'findeals_DebitDocuments'
                     ) as $Pay) {

                $Pdoc = cls::get($Pay);

                // Полетата нужни и за getPaymentData, за да не се презарежда записът
                $showFields = array('id', 'containerId', 'threadId', 'amountDeal', 'amount', 'isReverse', 'activatedOn', 'valior');
                foreach (array('currencyId', 'dealCurrencyId', 'operationSysId', 'earlyPaymentUntil', 'earlyPaymentPercent') as $fld) {
                    if ($Pdoc->getField($fld, false)) {
                        $showFields[] = $fld;
                    }
                }

                $pQuery = $Pdoc->getQuery();
                $pQuery->in('threadId', $activeThreads);
                $pQuery->where("#state = 'active'");
                $pQuery->show(implode(',', $showFields));
                $pQuery->orderBy('threadId,id', 'ASC');
                if (isset($valior)) {
                    $pQuery->where("#valior <= '{$valior}'");
                }

                $pQuery->selectOnReplica();
                while ($pRec = $pQuery->fetch()) {
                    foreach ($groupsOfThread[$pRec->threadId] ?? array() as $key) {
                        $payDocs[$key][] = array($Pay, $Pdoc, $pRec);
                    }
                    $payContainerIds[$pRec->containerId] = $pRec->containerId;
                }
            }

            foreach (array_chunk($payContainerIds, 1000) as $chunk) {
                $itdQuery = deals_InvoicesToDocuments::getQuery();
                $itdQuery->in('documentContainerId', $chunk);
                $itdQuery->orderBy('id', 'ASC');
                $itdQuery->selectOnReplica();
                while ($itdRec = $itdQuery->fetch()) {
                    $invArrByPayment[$itdRec->documentContainerId][$itdRec->id] = $itdRec;
                }
            }

            foreach (array('sales_Sales', 'purchase_Purchases') as $dealDoc) {
                $dQuery = cls::get($dealDoc)->getQuery();
                $dQuery->in('threadId', $activeThreads);
                $dQuery->where("#state IN ('active', 'closed')");
                $dQuery->where(array("#contoActions LIKE '%pay%'"));
                $dQuery->show('threadId,containerId,amountDeal,currencyRate,currencyId,valior');
                $dQuery->orderBy('threadId,id', 'ASC');
                if (isset($valior)) {
                    $dQuery->where("#valior <= '{$valior}'");
                }

                while ($dRec = $dQuery->fetch()) {
                    foreach ($groupsOfThread[$dRec->threadId] ?? array() as $key) {
                        $dealPayRecs[$key][] = $dRec;
                    }
                }
            }
        }

        $res = array();
        foreach (array_keys($groups) as $key) {
            if (empty($invoiceIds[$key])) {
                $res[$key] = array();
                continue;
            }

            $res[$key] = self::calcInvoicePayments(array_keys($invoiceIds[$key]), $invoiceRecs, $payDocs[$key] ?? array(), $invArrByPayment, $dealPayRecs[$key] ?? array(), $onlyExactPayments, $applyNotesToTheInvoice);
        }

        core_Debug::stopTimer('CALC_INVOICE_PAYMENTS');

        return $res;
    }


    /**
     * Разпределя плащанията по фактурите на една група нишки от вече заредените данни
     *
     * @param array $invoiceIds - контейнерите на фактурите в реда на getInvoicesInThread()
     * @param array $invoiceRecs - [containerId => запис на фактурата]
     * @param array $payDocs - [[клас, мениджър, запис на плащането]]
     * @param array $invArrByPayment - насочванията към фактури [containerId на плащането => [id => запис]]
     * @param array $dealPayRecs - сделките с плащане
     * @param bool $onlyExactPayments
     * @param bool $applyNotesToTheInvoice
     *
     * @return array
     */
    private static function calcInvoicePayments($invoiceIds, $invoiceRecs, $payDocs, $invArrByPayment, $dealPayRecs, $onlyExactPayments, $applyNotesToTheInvoice)
    {
        $newInvoiceArr = array();
        $invoiceMeta = array();
        $payArr = array();

        // --------
        // Helpers
        // --------
        $getBaseCode = function ($date) {
            return acc_Periods::getBaseCurrencyCode($date);
        };

        // Конвертира amount от fromCur към payCur (ако iRow->amount не е в payCur)
        $convertToPayCur = function ($valiorDate, $amount, $fromCurCode, $payCurCode, $ratePayToBase) use ($getBaseCode) {
            $a = (float) $amount;

            if (!$fromCurCode || !$payCurCode || strcasecmp($fromCurCode, $payCurCode) === 0) {
                return $a;
            }

            $baseCode = $getBaseCode($valiorDate);

            // getRate(date, from, to) => FROM -> TO
            $fromToBase = currency_CurrencyRates::getRate($valiorDate, $fromCurCode, $baseCode);
            if (!$fromToBase || (float) $fromToBase == 0) {
                $fromToBase = 1;
            }

            $amountBase = $a * (float) $fromToBase;

            // BASE -> payCur
            $payToBase = (float) $ratePayToBase ?: 1;

            return $amountBase / $payToBase;
        };

        // --------------------------------
        // 1) Подготовка на фактурите
        // --------------------------------
        foreach ($invoiceIds as $containerId) {
            $iRec = $invoiceRecs[$containerId] ?? doc_Containers::getDocument($containerId)->fetch();

            $dueDate = !empty($iRec->dueDate) ? $iRec->dueDate : $iRec->date;

            // amount във валутата на документа
            $amount = round((($iRec->dealValue - $iRec->discountAmount) + $iRec->vatAmount) / $iRec->rate, 2);

            $newInvoiceArr[$containerId] = (object) array(
                'containerId' => $containerId,
                'amount'      => $amount,
                'payout'      => 0,
                'payments'    => array(),
                'dueDate'     => $dueDate,
                'rate'        => $iRec->rate,
                'date'        => $iRec->date,
                'currencyId'  => $iRec->currencyId
            );

            $invoiceMeta[$containerId] = (object) array(
                'containerId' => $containerId,
                'type'        => isset($iRec->type) ? $iRec->type : null,
                'originId'    => isset($iRec->originId) ? $iRec->originId : null,
                'date'        => $iRec->date,
                'dueDate'     => $dueDate,
                'rate'        => $iRec->rate,
                'currencyId'  => $iRec->currencyId
            );
        }

        foreach ($payDocs as $payDoc) {
            list($Pay, $Pdoc, $pRec) = $payDoc;
            $sign = ($pRec->isReverse == 'yes') ? -1 : 1;
            $pData = $Pdoc->getPaymentData($pRec);

            $baseCode = acc_Periods::getBaseCurrencyCode($pRec->valior);

            // Валутата на платежния документ (pay currency)
            $payCurrencyId = ($pData->currencyId ?? null)
                ? $pData->currencyId
                : (($pData->paymentCurrencyId ?? null)
                    ? $pData->paymentCurrencyId
                    : ($pData->dealCurrencyId ?? null));

            $dealCurrencyId = $pData->dealCurrencyId ?? $payCurrencyId;

            $payCurCode  = $payCurrencyId ? currency_Currencies::getCodeById($payCurrencyId) : $baseCode;
            $dealCurCode = $dealCurrencyId ? currency_Currencies::getCodeById($dealCurrencyId) : $baseCode;

            $type = null;
            $payAmount = 0.0;     // сума в payCur
            $ratePayToBase = 1.0; // payCur -> BASE

            $amountDoc  = (float) $pRec->amount;      // при cash/bank: payCur; при intercept: BASE
            $amountDeal = (float) $pRec->amountDeal;  // при cash/bank: dealCur; при intercept: payCur

            if (in_array($Pay, array('findeals_CreditDocuments', 'findeals_DebitDocuments'))) {
                // INTERCEPT
                $type = 'intercept';

                if (empty($payCurCode)) {
                    $payCurCode = $dealCurCode;
                }
                if (empty($payCurCode)) {
                    $payCurCode = $baseCode;
                }

                $payAmount = $sign * round($amountDeal, 2); // в payCur

                // payCur -> BASE = BASEamount / payCurAmount
                if ($amountDeal != 0 && $amountDoc != 0) {
                    $ratePayToBase = round($amountDoc / $amountDeal, 6);
                } else {
                    if (strcasecmp($payCurCode, $baseCode) === 0) {
                        $ratePayToBase = 1;
                    } else {
                        $r = currency_CurrencyRates::getRate($pRec->valior, $payCurCode, $baseCode);
                        $ratePayToBase = (!$r || (float) $r == 0) ? 1 : (float) $r;
                    }
                }
            } else {
                // CASH / BANK
                $type = ($Pay == 'cash_Pko' || $Pay == 'cash_Rko') ? 'cash' : 'bank';

                if (empty($payCurCode)) {
                    $payCurCode = $baseCode;
                }

                $payAmount = $sign * round($amountDoc, 2); // в payCur

                if ($amountDoc != 0 && $amountDeal != 0) {
                    $ratePayToDeal = (float) $amountDeal / (float) $amountDoc; // payCur -> dealCur

                    if (strcasecmp($dealCurCode, $baseCode) === 0) {
                        $ratePayToBase = round($ratePayToDeal, 6);
                    } else {
                        $dealToBase = currency_CurrencyRates::getRate($pRec->valior, $dealCurCode, $baseCode);
                        if (!$dealToBase || (float) $dealToBase == 0) {
                            $dealToBase = 1;
                        }

                        $ratePayToBase = round($ratePayToDeal * (float) $dealToBase, 6);
                    }
                } else {
                    if (strcasecmp($payCurCode, $baseCode) === 0) {
                        $ratePayToBase = 1;
                    } else {
                        $r = currency_CurrencyRates::getRate($pRec->valior, $payCurCode, $baseCode);
                        $ratePayToBase = (!$r || (float) $r == 0) ? 1 : (float) $r;
                    }
                }
            }

            if (!$ratePayToBase || (float) $ratePayToBase == 0) {
                $ratePayToBase = 1;
            }
            if (strcasecmp($payCurCode, $baseCode) === 0) {
                $ratePayToBase = 1;
            }

            // Насочвания към документи?
            $invArr = $invArrByPayment[$pRec->containerId] ?? array();

            if (countR($invArr)) {
                $remainingPayCur = $payAmount;

                foreach ($invArr as $iRow) {
                    $toInvKey = isset($newInvoiceArr[$iRow->containerId]) ? $iRow->containerId : null;
                    if (!$toInvKey) {
                        continue;
                    }

                    $rowCurCode = null;
                    if (isset($iRow->currencyId) && $iRow->currencyId) {
                        $rowCurCode = is_numeric($iRow->currencyId)
                            ? currency_Currencies::getCodeById($iRow->currencyId)
                            : $iRow->currencyId;
                    }

                    $rowAmountPayCur = $convertToPayCur($pRec->valior, $iRow->amount, $rowCurCode, $payCurCode, $ratePayToBase);
                    $rowAmountPayCur = $sign * round($rowAmountPayCur, 2);

                    $payArr["{$pRec->containerId}|{$iRow->containerId}"] = (object) array(
                        'containerId'  => $pRec->containerId,
                        'amount'       => $rowAmountPayCur,
                        'available'    => $rowAmountPayCur,
                        'to'           => $toInvKey,
                        'paymentType'  => $type,
                        'isReverse'    => ($pRec->isReverse == 'yes'),
                        'rate'         => $ratePayToBase,
                        'currencyId'   => $payCurCode,
                        'date'         => $pRec->valior,
                        'isExactLink'  => true
                    );

                    $remainingPayCur -= $rowAmountPayCur;
                }

                $remainingPayCur = round($remainingPayCur, 2);

                if (!empty($remainingPayCur)) {
                    $payArr["{$pRec->containerId}|"] = (object) array(
                        'containerId'  => $pRec->containerId,
                        'amount'       => $remainingPayCur,
                        'available'    => $remainingPayCur,
                        'to'           => null,
                        'paymentType'  => $type,
                        'isReverse'    => ($pRec->isReverse == 'yes'),
                        'rate'         => $ratePayToBase,
                        'currencyId'   => $payCurCode,
                        'date'         => $pRec->valior,
                        'isExactLink'  => false
                    );
                }
            } else {
                $payArr[$pRec->containerId] = (object) array(
                    'containerId'  => $pRec->containerId,
                    'amount'       => $payAmount,
                    'available'    => $payAmount,
                    'to'           => null,
                    'paymentType'  => $type,
                    'isReverse'    => ($pRec->isReverse == 'yes'),
                    'rate'         => $ratePayToBase,
                    'currencyId'   => $payCurCode,
                    'date'         => $pRec->valior,
                    'isExactLink'  => false
                );
            }
        }

        // --------------------------------
        // 3) Сделки с плащане да участват и те
        // --------------------------------
        foreach ($dealPayRecs as $dRec) {
            $amount = round($dRec->amountDeal / $dRec->currencyRate, 6);

            $payArr[$dRec->containerId] = (object) array(
                'containerId'  => $dRec->containerId,
                'amount'       => $amount,
                'available'    => $amount,
                'to'           => null,
                'paymentType'  => 'cash',
                'isReverse'    => false,
                'rate'         => $dRec->currencyRate,
                'currencyId'   => $dRec->currencyId,
                'date'         => $dRec->valior,
                'isExactLink'  => false
            );
        }

        if ($onlyExactPayments) {
            $payArr = array_filter($payArr, function ($a) {
                return !empty($a->to);
            });
        }

        self::allocationOfPayments($newInvoiceArr, $payArr);

        if ($applyNotesToTheInvoice) {
            $newInvoiceArr = self::mergeNotePaymentsToOriginInvoices($newInvoiceArr, $invoiceMeta);
        }

        return $newInvoiceArr;
    }




    /**
     * Ъпдейтва начина на плащане на фактурите в нишката
     *
     * @param int $threadId - ид на крака
     *
     * @return void
     */
    public static function updateAutoPaymentTypeInThread($threadId)
    {
        // Разпределените начини на плащане
        core_Cache::remove('threadInvoices1', "t{$threadId}");
        $invoicePayments = deals_Helper::getInvoicePayments($threadId);
        core_Cache::set('threadInvoices1', "t{$threadId}", $invoicePayments, 1440);
        
        // Всички ф-ри в нишката
        $invoices = self::getInvoicesInThread($threadId);
        if (!countR($invoices)) {
            return;
        }
        
        foreach ($invoices as $containerId => $hnd) {
            $Doc = doc_Containers::getDocument($containerId);
            $rec = $Doc->fetch();
            $rec->autoPaymentType = $Doc->getAutoPaymentType();
            
            $Doc->getInstance()->save_($rec, 'autoPaymentType');
            doc_DocumentCache::cacheInvalidation($rec->containerId);
        }
    }
    
    
    /**
     * Помощен метод дали в даден тред на сделка да се показва бутона за фактура
     *
     * @param int $threadId
     *
     * @return bool
     */
    public static function showInvoiceBtn($threadId)
    {
        expect($firstDoc = doc_Threads::getFirstDocument($threadId));
        if (!$firstDoc->isInstanceOf('deals_DealMaster')) {
            return false;
        }
        
        $contragentClassId = $firstDoc->fetchField('contragentClassId');
        if ($contragentClassId == crm_Persons::getClassId()) {
            return true;
        }
        
        $makeInvoice = $firstDoc->fetchField('makeInvoice');
        $res = !($makeInvoice == 'no');
        
        return $res;
    }
    
    
    /**
     * Дефолтното име на платежната операция
     *
     * @param string $operationSysId
     *
     * @return string
     */
    public static function getPaymentOperationText($operationSysId)
    {
        $payments = cls::get('sales_Sales')->allowedPaymentOperations + cls::get('purchase_Purchases')->allowedPaymentOperations;
        
        return array_key_exists($operationSysId, $payments) ? $payments[$operationSysId]['title'] : '';
    }


    /**
     * Разпределяне на плащанията така, че платеното по фактура
     * да е в НЕЙНАТА валута. Вътрешно алокираме в BASE към датата на фактурата.
     *
     * Очаквания за входните обекти:
     *  $inv->amount      : сума на фактурата в НЕЙНАТА валута
     *  $inv->rate        : (invoiceCurrency -> BASE) за датата на фактурата
     *  $inv->date        : дата на фактурата (Y-m-d)
     *  $inv->currencyId  : валутата на фактурата (BGN/EUR/...)
     *  $inv->payout      : текущо платено (ще бъде пресметнато наново)
     *  $inv->payments    : масив с типове плащания (ще допълваме)
     *  $inv->used        : следи кои платежни документи са използвани (ще допълваме)
     *
     *  $pay->available   : налична сума в ВАЛУТАТА на плащането
     *  $pay->rate        : (paymentCurrency -> BASE) за датата на плащането
     *  $pay->currencyId  : валутата на плащането
     *  $pay->date        : дата на плащането (Y-m-d)
     *  $pay->to          : NULL или containerId на фактура (насочено плащане)
     *  $pay->paymentType : 'cash' | 'bank' | 'intercept'
     *  $pay->isReverse   : булево (за обратни операции)
     *
     * ВАЖНО:
     *  - „BASE“ е базовата валута ЗА КОНКРЕТНАТА ДАТА (на плащането или фактурата).
     *  - Нормализираме суми между различни базови периоди през deals_Helper::getSmartBaseCurrency().
     *  - Оставяме надплащане (без CAP). `payout` винаги е в валутата на фактурата.
     */
    public static function allocationOfPayments(&$invArr, &$payArr)
    {
        // CUR <-> BASE към "собствената" дата на сумата
        $curToBase = function ($amount, $rate) {
            $r = ($rate !== null && $rate != 0) ? (float) $rate : 1;

            return (float) $amount * $r;
        };

        $baseToCur = function ($amountBase, $rate) {
            $r = ($rate !== null && $rate != 0) ? (float) $rate : 1;

            return (float) $amountBase / $r;
        };

        // 0) Подготовка на фактурите: работим в BASE към датата на фактурата
        foreach ($invArr as $id => $inv) {
            $inv->amountBaseAtInvDate = $curToBase((float) $inv->amount, (float) ($inv->rate ?: 1));
            $inv->payoutBaseAtInvDate = 0;
            $inv->payout = 0;

            if (!isset($inv->payments) || !is_array($inv->payments)) {
                $inv->payments = array();
            }
            if (!isset($inv->used) || !is_array($inv->used)) {
                $inv->used = array();
            }

            $inv->orderKey = isset($inv->number) ? $inv->number : (isset($inv->date) ? $inv->date : $inv->containerId);
        }

        // 1) Подготовка на плащанията: наличност в BASE към датата на плащането
        foreach ($payArr as $k => $pay) {
            $pay->availableBaseAtPayDate = $curToBase((float) $pay->available, (float) ($pay->rate ?: 1));
            $pay->orderKey = isset($pay->number) ? $pay->number : (isset($pay->date) ? $pay->date : $k);

            if (!isset($pay->isExactLink)) {
                $pay->isExactLink = false;
            }
        }

        // Утилити: достъпно от това плащане за конкретна фактура, в BASE@invDate
        $payBaseAtInvDate = function ($pay, $inv) {
            return deals_Helper::getSmartBaseCurrency(
                $pay->availableBaseAtPayDate, // BASE@payDate
                $pay->date,
                $inv->date,
                false
            );
        };

        // След консумация X BASE@invDate намаляваме остатъка в BASE@payDate
        $consumeFromPay = function (&$pay, $invDate, $consumeBaseAtInvDate) {
            if ($consumeBaseAtInvDate == 0) {
                return;
            }

            $equivAtPayDate = deals_Helper::getSmartBaseCurrency($consumeBaseAtInvDate, $invDate, $pay->date, false);
            $pay->availableBaseAtPayDate -= $equivAtPayDate;
        };

        // Поредност на фактурите
        $invForward = $invArr;
        uasort($invForward, function ($a, $b) {
            return ($a->orderKey == $b->orderKey) ? 0 : (($a->orderKey < $b->orderKey) ? -1 : 1);
        });
        $invBackward = array_reverse($invForward, true);

        // 2) Насочени плащания
        // Ако isExactLink = true, това е точната сума за тази фактура
        foreach ($payArr as $i => $pay) {
            if (!empty($pay->to) && isset($invArr[$pay->to])) {
                $inv = $invArr[$pay->to];

                // FIX: ако плащане и фактура са в една валута и на една дата,
                // pay->rate = 1, а inv->rate != 1
                if (isset($pay->currencyId, $inv->currencyId, $pay->date, $inv->date)) {
                    if (strcasecmp($pay->currencyId, $inv->currencyId) === 0
                        && $pay->date == $inv->date
                        && (float) ($pay->rate ?: 1) == 1
                        && (float) ($inv->rate ?: 1) != 1) {
                        $pay->availableBaseAtPayDate = (float) $pay->available * (float) $inv->rate;
                    }
                }

                if (!empty($pay->isExactLink)) {
                    $exactForThisInv = $payBaseAtInvDate($pay, $inv);

                    if ($exactForThisInv != 0) {
                        $inv->payoutBaseAtInvDate += $exactForThisInv;
                        $consumeFromPay($pay, $inv->date, $exactForThisInv);

                        $inv->used[$i] = $pay;
                        self::pushPaymentType($inv->payments, $pay);
                    }
                } else {
                    $needBase = $inv->amountBaseAtInvDate - $inv->payoutBaseAtInvDate;
                    if ($needBase > 0) {
                        $availForThisInv = $payBaseAtInvDate($pay, $inv);
                        if ($availForThisInv > 0) {
                            $take = ($needBase < $availForThisInv) ? $needBase : $availForThisInv;

                            $inv->payoutBaseAtInvDate += $take;
                            $consumeFromPay($pay, $inv->date, $take);

                            $inv->used[$i] = $pay;
                            self::pushPaymentType($inv->payments, $pay);
                        }
                    }
                }
            }
        }

        // 3) Ненасочени (попълваме дупки отпред)
        foreach ($payArr as $k => $pay) {
            if ($pay->availableBaseAtPayDate > 0) {
                foreach ($invForward as $inv) {
                    $needBase = $inv->amountBaseAtInvDate - $inv->payoutBaseAtInvDate;
                    if ($needBase <= 0) {
                        continue;
                    }

                    $availForThisInv = $payBaseAtInvDate($pay, $inv);
                    if ($availForThisInv <= 0) {
                        continue;
                    }

                    $take = ($needBase < $availForThisInv) ? $needBase : $availForThisInv;

                    $inv->payoutBaseAtInvDate += $take;
                    $consumeFromPay($pay, $inv->date, $take);

                    $inv->used[$k] = $pay;
                    self::pushPaymentType($inv->payments, $pay);

                    if ($pay->availableBaseAtPayDate <= 0) {
                        break;
                    }
                }
            } elseif ($pay->availableBaseAtPayDate < 0) {
                // 4) Отрицателни (връщане): отзад напред, само от надплатени
                foreach ($invBackward as $inv) {
                    $overBase = $inv->payoutBaseAtInvDate - $inv->amountBaseAtInvDate;
                    if ($overBase <= 0) {
                        continue;
                    }

                    $canTakeBack = -$payBaseAtInvDate($pay, $inv);
                    if ($canTakeBack <= 0) {
                        continue;
                    }

                    $give = ($overBase < $canTakeBack) ? $overBase : $canTakeBack;

                    $inv->payoutBaseAtInvDate -= $give;
                    $consumeFromPay($pay, $inv->date, -$give);

                    $inv->used[$k] = $pay;
                    self::pushPaymentType($inv->payments, $pay);

                    if ($pay->availableBaseAtPayDate >= 0) {
                        break;
                    }
                }
            }
        }

        // 5) Остатъци по платежни документи
        foreach ($payArr as $payKey => $pay) {
            if ($pay->availableBaseAtPayDate == 0) {
                continue;
            }

            foreach ($invBackward as $inv) {
                if (!isset($inv->used) || !is_array($inv->used)) {
                    $inv->used = array();
                }

                $restForThisInvBase = deals_Helper::getSmartBaseCurrency(
                    $pay->availableBaseAtPayDate, // BASE@payDate
                    $pay->date,
                    $inv->date,
                    false
                );

                if ($restForThisInvBase == 0) {
                    continue;
                }

                $inv->payoutBaseAtInvDate += $restForThisInvBase;
                $pay->availableBaseAtPayDate = 0;

                // ако вече е използван същият документ за тази фактура,
                // не добавяме втори път в used, но НЕ губим остатъка
                $alreadyUsed = false;
                foreach ($inv->used as $uPay) {
                    if (is_object($uPay) && isset($uPay->containerId) && $uPay->containerId == $pay->containerId) {
                        $alreadyUsed = true;
                        break;
                    }
                }

                if (!$alreadyUsed) {
                    $inv->used[$payKey] = $pay;
                    self::pushPaymentType($inv->payments, $pay);
                }

                break;
            }
        }

        // 6) (по избор) изглаждане надплатени -> недоплатени
        // Ако по фактурата има exact linked плащане, не прехвърляме надплащане към друга
        $cInvArr = $invForward;
        foreach ($invForward as $inv) {
            $overBase = $inv->payoutBaseAtInvDate - $inv->amountBaseAtInvDate;
            if ($overBase <= 0 || !is_array($inv->used) || !count($inv->used)) {
                continue;
            }

            $hasExactLinkedPay = false;
            foreach ($inv->used as $uPay) {
                if (is_object($uPay) && !empty($uPay->isExactLink)) {
                    $hasExactLinkedPay = true;
                    break;
                }
            }

            if ($hasExactLinkedPay) {
                continue;
            }

            $lastPay = end($inv->used);

            foreach ($cInvArr as $cInv) {
                $underBase = $cInv->amountBaseAtInvDate - $cInv->payoutBaseAtInvDate;
                if ($underBase <= 0) {
                    continue;
                }

                $transfer = ($overBase < $underBase) ? $overBase : $underBase;

                $inv->payoutBaseAtInvDate  -= $transfer;
                $cInv->payoutBaseAtInvDate += $transfer;

                if (is_array($cInv->used) && !in_array($lastPay, $cInv->used, true)) {
                    $cInv->used[$lastPay->containerId] = $lastPay;
                    self::pushPaymentType($cInv->payments, $lastPay);
                }

                $overBase -= $transfer;
                if ($overBase <= 0) {
                    break;
                }
            }
        }

        // 7) Финал: payout във валутата на фактурата + чистене на временните полета
        foreach ($invArr as $id => $inv) {
            $inv->payout = round($baseToCur($inv->payoutBaseAtInvDate, (float) ($inv->rate ?: 1)), 2);
            unset($inv->amountBaseAtInvDate, $inv->payoutBaseAtInvDate, $inv->orderKey);
        }

        foreach ($payArr as $k => $pay) {
            unset($pay->availableBaseAtPayDate, $pay->orderKey);
        }
    }


    /**
     * Слива кредитни/дебитни известия (`dc_note`) към оригиналните им фактури
     * СЛЕД като вече е изчислено разпределението на плащанията по отделните документи.
     *
     * Идеята е да не се смесват предварително документи в различни валути/базови периоди,
     * а всеки документ първо да се обработи самостоятелно от allocationOfPayments().
     * След това, ако е поискано `applyNotesToTheInvoice = true`, сумите на note-овете
     * се прехвърлят към origin фактурата в нейната валута и към нейната дата.
     *
     * Какво прави:
     *  - Оставя всички обикновени фактури в резултата;
     *  - За всеки `dc_note` търси `originId`;
     *  - Ако origin фактурата присъства в резултата:
     *      * конвертира `amount` на note-а към контекста на origin фактурата;
     *      * конвертира `payout` на note-а към контекста на origin фактурата;
     *      * прибавя/изважда тези стойности към origin фактурата;
     *      * обединява `payments` и `used`;
     *      * актуализира `dueDate` с най-ранната дата;
     *  - Ако note-ът няма валиден origin или origin фактурата не участва в масива,
     *    note-ът се оставя като отделен запис.
     *
     * Важно:
     *  - Конвертирането се прави през BASE валутата и през съответните дати,
     *    чрез convertInvoiceAmountToOtherInvoiceContext();
     *  - Това позволява коректно сливане и когато origin фактурата е например в BGN,
     *    а note-ът е в EUR след смяна на базовата валута;
     *  - Функцията не променя самата логика на алокацията, а само финалното представяне
     *    на резултата при `applyNotesToTheInvoice = true`.
     *
     * @param array $invoiceArr
     *      Масив с вече изчислените документи от getInvoicePayments()/allocationOfPayments(),
     *      индексиран по containerId.
     *
     * @param array $invoiceMeta
     *      Метаданни за документите, индексирани по containerId.
     *      Очаква се за всеки запис да има поне:
     *      - type
     *      - originId
     *      - date
     *      - dueDate
     *      - rate
     *      - currencyId
     *
     * @return array
     *      Нов масив от документи, в който note-овете са слети към origin фактурите,
     *      когато това е възможно; в останалите случаи се запазват като отделни записи.
     */
    protected static function mergeNotePaymentsToOriginInvoices($invoiceArr, $invoiceMeta)
    {
        $result = array();

        // Първо добавяме всички НЕ-note документи
        foreach ($invoiceArr as $containerId => $inv) {
            $meta = isset($invoiceMeta[$containerId]) ? $invoiceMeta[$containerId] : null;

            if ($meta && $meta->type == 'dc_note') {
                continue;
            }

            $result[$containerId] = $inv;
        }

        // После сливаме note-овете към origin фактурата
        foreach ($invoiceArr as $containerId => $inv) {
            $meta = isset($invoiceMeta[$containerId]) ? $invoiceMeta[$containerId] : null;

            if (!$meta || $meta->type != 'dc_note') {
                continue;
            }

            $originId = !empty($meta->originId) ? $meta->originId : null;

            // Ако няма origin или той не участва - оставяме note-а отделно
            if (!$originId || !isset($result[$originId])) {
                $result[$containerId] = $inv;
                continue;
            }

            $originInv = $result[$originId];

            $amountInOriginCur = self::convertInvoiceAmountToOtherInvoiceContext(
                (float) $inv->amount,
                $inv->date,
                $inv->rate,
                $originInv->date,
                $originInv->rate
            );

            $payoutInOriginCur = self::convertInvoiceAmountToOtherInvoiceContext(
                (float) $inv->payout,
                $inv->date,
                $inv->rate,
                $originInv->date,
                $originInv->rate
            );

            $originInv->amount = round((float) $originInv->amount + $amountInOriginCur, 2);
            $originInv->payout = round((float) $originInv->payout + $payoutInOriginCur, 2);

            if (!empty($inv->dueDate)) {
                $originInv->dueDate = min($originInv->dueDate, $inv->dueDate);
            }

            if (!isset($originInv->payments) || !is_array($originInv->payments)) {
                $originInv->payments = array();
            }
            if (!isset($originInv->used) || !is_array($originInv->used)) {
                $originInv->used = array();
            }

            if (isset($inv->payments) && is_array($inv->payments)) {
                foreach ($inv->payments as $pKey => $pVal) {
                    $originInv->payments[$pKey] = $pVal;
                }
            }

            if (isset($inv->used) && is_array($inv->used)) {
                foreach ($inv->used as $uKey => $uPay) {
                    $mergeKey = $uKey;
                    if (isset($originInv->used[$mergeKey])) {
                        $mergeKey = $uKey . '|note:' . $containerId;
                    }
                    $originInv->used[$mergeKey] = $uPay;
                }
            }

            $result[$originId] = $originInv;
        }

        return $result;
    }


    /**
     * Конвертира сума от контекста на един документ към контекста на друг документ.
     *
     * Под "контекст" се има предвид:
     *  - валутата на изходния документ;
     *  - курсът на изходния документ към BASE за неговата дата;
     *  - датата на изходния документ;
     *  - валутата/курсът на целевия документ към BASE за неговата дата.
     *
     * Алгоритъм:
     *  1. Сумата се превръща в BASE към датата на изходния документ:
     *         amountBaseAtFromDate = amount * fromRate
     *  2. BASE сумата се нормализира към датата на целевия документ чрез
     *     deals_Helper::getSmartBaseCurrency().
     *  3. Нормализираната BASE сума се превръща във валутата на целевия документ,
     *     като се дели на неговия курс към BASE.
     *
     * Така функцията позволява коректно сравняване/сливане на суми между документи:
     *  - в различни валути;
     *  - на различни дати;
     *  - в различни базови валутни периоди.
     *
     * Типичен пример:
     *  - фактура в BGN преди 01.01.2026;
     *  - кредитно известие в EUR след 01.01.2026;
     *  - сумата от КИ трябва да се прехвърли към контекста на origin фактурата.
     *
     * @param float|double $amount
     *      Сумата в валутата на изходния документ.
     *
     * @param string $fromDate
     *      Дата на изходния документ.
     *
     * @param float|double $fromRate
     *      Курс на валутата на изходния документ към BASE за неговата дата.
     *
     * @param string $toDate
     *      Дата на целевия документ.
     *
     * @param float|double $toRate
     *      Курс на валутата на целевия документ към BASE за неговата дата.
     *
     * @return float
     *      Сумата, конвертирана във валутата и към датата на целевия документ.
     */
    protected static function convertInvoiceAmountToOtherInvoiceContext($amount, $fromDate, $fromRate, $toDate, $toRate)
    {
        $amount = (float) $amount;
        if ($amount == 0) {
            return 0;
        }

        $fromRate = (float) ($fromRate ?: 1);
        $toRate   = (float) ($toRate ?: 1);

        $amountBaseAtFromDate = $amount * $fromRate;
        $amountBaseAtToDate = deals_Helper::getSmartBaseCurrency(
            $amountBaseAtFromDate,
            $fromDate,
            $toDate,
            false
        );

        return $amountBaseAtToDate / $toRate;
    }


    /**
     * Помощна ф-я за добавяне на платежния метод
     */
    private static function pushPaymentType(&$payments, $pay)
    {
        if ($pay->paymentType == 'cash' && $pay->isReverse !== true) {
            $payments['cash'] = 'cash';
        } elseif ($pay->paymentType == 'intercept' && $pay->isReverse !== true) {
            $payments['intercept'] = 'intercept';
        } elseif ($pay->paymentType == 'bank' && $pay->isReverse !== true) {
            $payments['bank'] = 'bank';
        }
    }


    /**
     * Дефолтния режим на ДДС за папката
     *
     * @param core_Mvc $mvc - документ
     * @param stdClasss $rec - запис
     * @param string|null $chargeVatConditionSysId - сис ид на търговско условие
     *
     * @return string
     */
    public static function getDefaultChargeVat($mvc, $rec, $chargeVatConditionSysId = null)
    {
        if(!$mvc->isOwnCompanyVatRegistered($rec)) return 'no';

        // Ако не може да се намери се търси от папката
        $coverId = doc_Folders::fetchCoverId($rec->folderId);
        $Class = cls::get(doc_Folders::fetchCoverClassName($rec->folderId));

        $defaultChargeVat = null;
        if (cls::haveInterface('crm_ContragentAccRegIntf', $Class)) {
            $defaultChargeVat = ($Class->shouldChargeVat($coverId, $mvc)) ? 'separate' : 'no';
        }

        if($mvc instanceof sales_Quotations) {
            if($Class instanceof crm_Persons) {
                if(!in_array($defaultChargeVat, array('no', 'exempt'))) return 'yes';
            }
        }

        if(isset($chargeVatConditionSysId)){
            $clientValue = cond_Parameters::getParameter($Class, $coverId, $chargeVatConditionSysId);
            if(!empty($clientValue)) return $clientValue;
        }

        if (!empty($defaultChargeVat)) return $defaultChargeVat;
        
        return 'separate';
    }
    
    
    /**
     * Предупреждение ако избраната валута се различава от очакваната
     *
     * @param string $defaultVat
     * @param string $selectedVatType
     *
     * @return string
     */
    public static function getVatWarning($defaultVat, $selectedVatType)
    {
        $Type = core_Type::getByName('enum(separate=Отделен ред за ДДС, yes=Включено ДДС в цените, exempt=Освободено от ДДС, no=Без начисляване на ДДС)');
        $showWarning = (in_array($defaultVat, array('yes', 'separate')) && in_array($selectedVatType, array('exempt', 'no'))) || in_array($defaultVat, array('no', 'exempt')) && in_array($selectedVatType, array('yes', 'separate'));
        if ($showWarning) {

            return "Избран е режим за|* <b>|{$Type->toVerbal($selectedVatType)}|*</b>, |при очакван|* <b>|{$Type->toVerbal($defaultVat)}|*</b>!";
        }
    }
    
    
    /**
     * Предупреждения за множеството артикули с отрицателни количества в склада
     *
     * @param array  $arr
     * @param int    $storeId
     * @param string $productFld
     * @param string $quantityFld
     *
     * @return NULL|string
     */
    public static function getWarningForNegativeQuantitiesInStore($arr, $storeId, $state, $productFld = 'productId', $quantityFld = 'quantity')
    {
        $warning = null;
        $productsWithNegativeQuantity = array();
        if (!is_array($arr) || !countR($arr)) return;

        foreach ($arr as $obj) {
            $canStore = cat_Products::fetchField($obj->{$productFld}, 'canStore');
            if ($canStore != 'yes') continue;

            $available = self::getAvailableQuantityAfter($obj->{$productFld}, $storeId, $obj->{$quantityFld});
            if ($available < 0) {
                $productsWithNegativeQuantity[] = cat_Products::getTitleById($obj->{$productFld}, false);
            }
        }

        if (countR($productsWithNegativeQuantity)) {
            $warning = 'Контирането на документа ще доведе до отрицателни количества по|*: ' . implode(', ', $productsWithNegativeQuantity) . ', |в склад|* ' . store_Stores::getTitleById($storeId);
        }
        
        return $warning;
    }
    
    
    /**
     * Наличното к-во което ще остане в склада
     *
     * @param int   $productId
     * @param int   $storeId
     * @param float $quantity
     *
     * @return float
     */
    public static function getAvailableQuantityAfter($productId, $storeId, $quantity)
    {
        $stRec = store_Products::fetch("#productId = '{$productId}' AND #storeId = {$storeId}", 'quantity');

        return ($stRec->quantity ?? 0) - $quantity;
    }


    /**
     * Връща вербално представяне на съставителя на документа
     *
     * @param string $username
     * @param int $createdBy
     * @param int $activatedBy
     * @param string $state
     * @param int|null $issuerId
     * @return core_ET|mixed|string
     */
    public static function getIssuerRow($username, $createdBy, $activatedBy, $state, &$issuerId = null)
    {
        if($username) {

            return core_Type::getByName('varchar')->toVerbal($username);
        }

        if(isset($issuerId)) {
            $fixedIssuerName = core_Type::getByName('varchar')->toVerbal(core_Users::fetchField($issuerId, 'names'));

            return transliterate(tr($fixedIssuerName));
        }

        $issuerName = deals_Helper::getIssuer($createdBy, $activatedBy, $issuerId);
        $issuerName = transliterate(tr($issuerName));

        if(!Mode::isReadOnly() && in_array($state, array('pending', 'draft'))) {
            if(empty($issuerName)) {
                $hint = "За съставител ще се запише потребителя, контирал документа!";
            } else {
                $hint = "Ще бъде записан след активиране";
                $issuerName = "<span class='blueText'>{$issuerName}</span>";
            }

            $issuerName = ht::createHint($issuerName, $hint);
        }

        return $issuerName;
    }


    /**
     * Кой потребител да се показва, като съставителя на документа
     *
     * @param int      $createdBy   - ид на създателя
     * @param int      $activatedBy - ид на активаторът
     * @param int|null $userId      - ид на избрания потребител от двата
     *
     * @return null|string $names  - имената на съставителя, или null ако няма
     */
    public static function getIssuer($createdBy, $activatedBy, &$userId = null)
    {
        $userId = deals_Setup::get('ISSUER_USER', false, $createdBy);
        
        if (empty($userId)) {
            $selected = deals_Setup::get('ISSUER', false, $createdBy);
            $userId = ($selected == 'activatedBy') ? $activatedBy : $createdBy;
            $userId = (!core_Users::isContractor($userId)) ? $userId : $activatedBy;
        }
        
        $names = null;
        if (isset($userId)) {
            $names = core_Users::fetchField($userId, 'names');
        }
        
        return $names;
    }
    
    
    /**
     * Проверки за свойствата на документите
     *
     * @param array $productArr
     * @param mixed $haveMetas
     * @param mixed $haveNotMetas
     *
     * @return array
     */
    public static function checkProductForErrors($productArr, $haveMetas, $haveNotMetas = null)
    {
        $errorNotActive = $errorMetas = array();
        $productArr = arr::make($productArr, true);
        
        if (countR($productArr)) {
            $haveMetas = arr::make($haveMetas, true);
            $haveNotMetas = arr::make($haveNotMetas, true);
            
            $pQuery = cat_Products::getQuery();
            $pQuery->in('id', $productArr);
            $pQuery->show(implode(',', $haveMetas + $haveNotMetas) . ',state,isPublic,name,nameEn');
            while ($pRec = $pQuery->fetch()) {
                $error = false;
                foreach ($haveMetas as $meta) {
                    if ($pRec->{$meta} != 'yes') {
                        $error = true;
                        break;
                    }
                }
                
                foreach ($haveNotMetas as $meta1) {
                    if ($pRec->{$meta1} != 'no') {
                        $error = true;
                        break;
                    }
                }
                
                if ($error) {
                    $errorMetas[$pRec->id] = cat_Products::getRecTitle($pRec, false);
                } elseif ($pRec->state != 'active') {
                    $errorNotActive[$pRec->id] = cat_Products::getRecTitle($pRec, false);
                }
            }
        }
        
        return array('notActive' => $errorNotActive, 'metasError' => $errorMetas);
    }
    
    
    /**
     * Помощна ф-я за умно конвертиране на цена и к-во
     *
     * Функцията намира d1, d2 и d3 - абсолютните разлики между:
     * round(Количество * Цена, 2) и
     * 1. round(Количество, 3) * round(Цена, 2)
     * 2. round(Количество /1000, 3) * round(Цена *1000, 2)
     * 3. round(Количество * 1000, 3) * round(Цена/1000, 2)
     * Алгоритъм:
     * 1. Ако d1 е по-малко от дадена константа (0.015) продължава към 4.
     * 2. Ако d2 е най-малкото измежду d1, d2 и d3 и има мярка с 1000 пъти по-голямо съдържание, връща: цена = цена*1000, количество = количество/1000 и по-голямата мярка
     * 3. Ако d3 е най-малкото измежду d1, d2 и d3 и има мярка с 1000 пъти по-малко съдържание, връща: цена = цена/1000, количество = количество*1000 и по-голямата мярка
     * 4. Връща непроменени количество, опаковка и цена
     *
     * @param int   $packQuantity
     * @param int   $packagingId
     * @param float $price
     *
     * @return void
     */
    public static function getSmartDisplay(&$packQuantity, &$packagingId, &$price)
    {
        $packagingRec = cat_UoM::fetchRec($packagingId, 'type');
        if ($packagingRec->type != 'uom') {
            return;
        }
        
        $similarUoms = cat_UoM::getSameTypeMeasures($packagingRec->id);
        unset($similarUoms['']);
        foreach (array_keys($similarUoms) as $uomId) {
            $similarUoms[$uomId] = cat_UoM::fetchField($uomId, 'baseUnitRatio');
        }
        
        if (countR($similarUoms) == 1) {
            return;
        }
        
        $start = round($packQuantity * $price, 2);
        $d1 = abs($start - round($packQuantity, 3) * round($price, 2));
        $d2 = abs($start - round($packQuantity / 1000, 3) * round($price * 1000, 2));
        $d3 = abs($start - round($packQuantity * 1000, 3) * round($price / 1000, 2));
        
        
        if ($d1 < self::SMART_PRICE_CONVERT) {
            return;
        }
        
        if ($d2 < $d1 && $d2 < $d3) {
            foreach ($similarUoms as $uomId => $ratio) {
                if (($ratio / 1000 >= 1) && $uomId != $packagingRec->id) {
                    $price *= 1000;
                    $packQuantity /= 1000;
                    $packagingId = $uomId;
                    
                    return;
                }
            }
        }
        
        if ($d3 < $d1 && $d3 < $d2) {
            foreach ($similarUoms as $uomId => $ratio) {
                if (($ratio * 1000 >= 1) && $uomId != $packagingRec->id) {
                    $price /= 1000;
                    $packQuantity *= 1000;
                    $packagingId = $uomId;
                    
                    return;
                }
            }
        }
    }

    /**
     * Проверка дали артикулите отговарят на свойствата
     *
     * @param $productArr
     * @param $haveMetas
     * @param null $haveNotMetas
     * @param null $metaError
     * @return string|void
     */
    public static function getContoRedirectError($productArr, $haveMetas, $haveNotMetas = null, $metaError = null)
    {
        $productCheck = deals_Helper::checkProductForErrors($productArr, $haveMetas, $haveNotMetas);
        if ($productCheck['notActive']) {
            return 'Артикулите|*: ' . implode(', ', $productCheck['notActive']) . ' |са затворени|*!';
        }
        
        if ($productCheck['metasError']) {
            return 'Артикулите|*: ' . implode(', ', $productCheck['metasError']) . " |{$metaError}|*!";
        }
    }


    /**
     * Проверка дали цената е под очакваната за клиента
     *
     * @param $productId
     * @param $price
     * @param $discount
     * @param $quantity
     * @param $quantityInPack
     * @param $contragentClassId
     * @param $contragentId
     * @param $valior
     * @param null $listId
     * @param bool $useQuotationPrice
     * @param $mvc
     * @param $threadId
     * @param double $rate
     * @param string $currencyId
     * @param null|stdClass $transportFeeRec
     *
     * @return stdClass|null
     */
    public static function checkPriceWithContragentPrice($productId, $price, $discount, $quantity, $quantityInPack, $contragentClassId, $contragentId, $valior, $listId, $useQuotationPrice, $mvc, $threadId, $rate, $currencyId, $transportFeeRec = null)
    {
        static $useBomVal;
        $price = $price * (1 - $discount);
        $minListId = sales_Setup::get('MIN_PRICE_POLICY');
        $isPublic = cat_Products::fetchField($productId, 'isPublic');
        $foundMinPrice = null;
        if ($minListId && $isPublic == 'yes') {
            $foundMinPrice = cls::get('price_ListToCustomers')->getPriceInfo($contragentClassId, $contragentId, $productId, null, $quantity, $valior, 1, 'no', $minListId, $useQuotationPrice);
        }

        $foundPrice = null;
        if($mvc instanceof store_ShipmentOrderDetails){
            if($firstDocument = doc_Threads::getFirstDocument($threadId)){
                if($firstDocument->isInstanceOf('sales_Sales')){
                    $sQuery = sales_SalesDetails::getQuery();
                    $sQuery->EXT('valior', 'sales_Sales', 'externalName=valior,externalKey=saleId');
                    $sQuery->where("#saleId = {$firstDocument->that} AND #productId = {$productId}");
                    $sQuery->orderBy('price', 'ASC');
                    $sQuery->limit(1);
                    $sRec = $sQuery->fetch();
                    if(is_object($sRec)){
                        $foundPrice = (object)array('price' => deals_Helper::getSmartBaseCurrency($sRec->price, $sRec->valior, $valior), 'discount' => $sRec->discount);
                    }
                }
            }
        }

        if(empty($useBomVal)){
            $useBomVal = cat_Setup::get('USE_BOM_PRICE_OF_NON_STANDART_GP');
        }

        if(empty($foundPrice)){
            Mode::push('calcCompareBomPrice', $useBomVal);
            $foundPrice = cls::get('price_ListToCustomers')->getPriceInfo($contragentClassId, $contragentId, $productId, null, $quantity, $valior, 1, 'no', $listId, $useQuotationPrice);
            Mode::pop('calcCompareBomPrice');
        }

        foreach (array($foundMinPrice, $foundPrice) as $i => $var){
            if(is_object($var)){

                // От записаната цена се маха тази на скрития транспорт, за да се сравни правилно с очакваната
                $msgSuffix = '';
                if(is_object($transportFeeRec) && $transportFeeRec->fee > 0){
                    $var->price += $transportFeeRec->fee / $quantity;
                    $var->price = round($var->price, 6);
                    $msgSuffix .= ", |вкл. транспорт|*";
                }

                $toleranceDiff = 0;
                if (isset($var->listId)) {
                    $toleranceDiff = price_Lists::fetchField($var->listId, 'discountComparedShowAbove');
                }
                $toleranceDiff = !empty($toleranceDiff) ? $toleranceDiff * 100 : 1;
                $foundPrice = $var->price * (1 - ($var->discount ?? 0));
                
                $price1Round = round($price, 5);
                $price2Round = round($foundPrice, 5);
                
                if ($price2Round) {
                    $percent = core_Math::diffInPercent($price1Round, $price2Round);
                    $diff = abs(core_Math::diffInPercent($price1Round, $price2Round));
                    $price2Round /= $rate;

                    if ($diff > $toleranceDiff) {
                        $obj = array();

                        $startMsg = !empty($discount) ? 'Цената (с приспадната отстъпка)' : 'Цената';
                        if($i == 0 && $percent >= 0){
                            $primeVerbal = core_Type::getByName('double(smartRound)')->toVerbal($price2Round * $quantityInPack);
                            $obj['hint'] = "{$startMsg} е под минималната за клиента";
                            $obj['hint'] .= "|*: {$primeVerbal} {$currencyId} |без ДДС|*{$msgSuffix}";
                            $obj['hintType'] = 'error';
                            $obj['aiHint'] = "Price below client minimum: {$primeVerbal} {$currencyId} excl. VAT" . ($msgSuffix ? ', incl. transport' : '');
                            
                            return $obj;
                        } 
                        
                        if($i == 1){
                            $primeVerbal = core_Type::getByName('double(smartRound)')->toVerbal($price2Round * $quantityInPack);
                            $obj['hint'] = ($percent < 0) ? "{$startMsg} е над очакваната за клиента" : "{$startMsg} е под очакваната за клиента";
                            $obj['hint'] .= "|*: {$primeVerbal} {$currencyId} |без ДДС|*{$msgSuffix}";
                            $obj['hintType'] = ($percent < 0) ? 'notice' : 'warning';
                            $obj['aiHint'] = ($percent < 0) ? null : "Price below client expected: {$primeVerbal} {$currencyId} excl. VAT" . ($msgSuffix ? ', incl. transport' : '');
                        
                            return $obj;
                        }
                    }
                }
            }
        }
        
        return null;
    }
    
    
    /**
     * Има ли в документа артикули с продажба цена под минималната за клиента
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     * @param null|string $msg
     *
     * @return bool
     */
    public static function hasProductsBellowMinPrice($mvc, $rec, &$msg = null)
    {
        $minPolicyId = sales_Setup::get('MIN_PRICE_POLICY');

        $products = array();
        if (isset($mvc->mainDetail) && !empty($minPolicyId)) {
            $rec = $mvc->fetchRec($rec);
            $Detail = cls::get($mvc->mainDetail);
            
            $dQuery = $Detail::getQuery();
            $dQuery->where("#{$Detail->masterKey} = {$rec->id}");
            $priceDate = ($rec->state == 'draft') ? null : $rec->valior;

            $useQuotationPrice = false;
            if($mvc instanceof sales_Sales){
                $useQuotationPrice = isset($rec->originId);
            } elseif($mvc instanceof store_ShipmentOrders || $mvc instanceof sales_Services){
                if($firstDocument = doc_Threads::getFirstDocument($rec->threadId)){
                    if($firstDocument->isInstanceOf('sales_Sales')){
                        $firstDocumentOrigin = $firstDocument->fetchField('originId');
                        $useQuotationPrice = isset($firstDocumentOrigin);
                    }
                }
            }

            while ($dRec = $dQuery->fetch()) {
                $discount = isset($dRec->discount) ? $dRec->discount : ($dRec->autoDiscount ?? null);
                $transportFeeRec = sales_TransportValues::get($mvc, $rec->id, $dRec->id);
                if($checkedObject = deals_Helper::checkPriceWithContragentPrice($dRec->productId, $dRec->price, $discount, $dRec->quantity, $dRec->quantityInPack, $rec->contragentClassId, $rec->contragentId, $priceDate, $rec->priceListId ?? null, $useQuotationPrice, $mvc, $rec->threadId, $rec->currencyRate, $rec->currencyId, $transportFeeRec)){
                    if($checkedObject['hintType'] == 'error'){
                        $products[$dRec->productId] = cat_Products::getTitleById($dRec->productId);
                    }
                }
            }

            if(countR($products)){
                $msg = "Следните артикули са с продажни цени под минималната|*: " . implode(', ', $products);
                return true;
            }
        }
        
        return false;
    }


    /**
     * Канонизиране на нац. номер/ЕИК
     *
     * @param string $number
     * @param int $countryId
     * @return string
     */
    public static function canonizeUicNumber($number, $countryId)
    {
        $canonize = preg_replace('/[^a-z\d]/i', '', $number);

        return strtoupper($canonize);
    }


    /**
     * Може ли да се правят още доставки в нишката
     *
     * @param $threadId                - ид на нишка
     * @param null $ignoreContainerId  - игнориране на документ
     * @param bool $ignoreDrafts       - игнориране на черновите документи
     * @return bool                    - има ли финална експедиция или не
     */
    public static function canHaveMoreDeliveries($threadId, $ignoreContainerId = null, $ignoreDrafts = false)
    {
        $firstDocument = doc_Threads::getFirstDocument($threadId);

        return $firstDocument && !self::getSingleDeliveryBlockers($firstDocument, $ignoreContainerId, $ignoreDrafts);
    }


    /**
     * Контейнери, които изчерпват еднократната доставка. При включване на условието
     * една вече въведена доставка е допустима. Директното получаване също е доставка.
     */
    public static function getSingleDeliveryBlockers($firstDocument, $ignoreContainerId = null, $ignoreDrafts = false, $enabling = false)
    {
        $deal = $firstDocument->fetch('id,threadId,oneTimeDelivery,contoActions', false);
        $singleDelivery = ($deal->oneTimeDelivery ?? null) === 'yes';
        // При редакция проверяваме само прехода от „Не“ към „Да“.
        if ($enabling ? $singleDelivery : !$singleDelivery) return array();

        $deliveries = array();
        $actions = type_Set::toArray($deal->contoActions ?? null);
        if (isset($actions['ship']) && $firstDocument->hasStorableProducts()) {
            $deliveries[] = (object) array('docId' => $deal->id, 'docClass' => $firstDocument->getInstance()->getClassId());
        }

        $query = doc_Containers::getQuery();
        $query->in('docClass', array(store_Receipts::getClassId(), store_ShipmentOrders::getClassId()));
        $query->where(array("#threadId = [#1#] AND #state != 'rejected'", (int) $deal->threadId));
        if ($ignoreContainerId) $query->where(array('#id != [#1#]', (int) $ignoreContainerId));
        if ($ignoreDrafts) $query->where("#state != 'draft'");
        $query->show('id,docId,docClass');
        $query->orderBy('id');
        $query->limit(5);
        while ($rec = $query->fetch()) {
            $deliveries[] = $rec;
        }

        return count($deliveries) > ($enabling ? 1 : 0) ? $deliveries : array();
    }


    /**
     * Сделката, чиято еднократна доставка ограничава документа: СР - покупката, ЕН - продажбата
     *
     * @param int         $threadId      - ид на нишката
     * @param string|null $deliveryClass - store_Receipts или store_ShipmentOrders; null - всеки
     * @return core_ObjectReference|null - сделката или null, ако не се ограничава
     */
    public static function getSingleDeliveryDeal($threadId, $deliveryClass = null)
    {
        $deal = $threadId ? doc_Threads::getFirstDocument($threadId) : null;
        if (!$deal) return null;

        $isSale = $deal->isInstanceOf('sales_Sales');
        if (!$isSale && !$deal->isInstanceOf('purchase_Purchases')) return null;

        // Обратните документи (ЕН към покупка, СР към продажба) не се ограничават
        if (isset($deliveryClass) && $isSale !== ($deliveryClass == 'store_ShipmentOrders')) return null;

        return $deal;
    }


    /**
     * Причина, поради която по сделката не може още доставка (или включване на еднократната)
     *
     * @param int         $threadId          - ид на нишката на сделката
     * @param int|null    $ignoreContainerId - контейнер, който не се брои
     * @param bool        $enabling          - проверка при включване на еднократната доставка
     * @param string|null $deliveryClass     - store_Receipts или store_ShipmentOrders; null - всеки
     * @return string|null                   - текст на причината или null, ако няма ограничение
     */
    public static function getSingleDeliveryError($threadId, $ignoreContainerId = null, $enabling = false, $deliveryClass = null)
    {
        $deal = self::getSingleDeliveryDeal($threadId, $deliveryClass);
        if (!$deal) return null;
        $isSale = $deal->isInstanceOf('sales_Sales');

        $blockers = self::getSingleDeliveryBlockers($deal, $ignoreContainerId, false, $enabling);
        if (!$blockers) return null;

        $handles = array();
        foreach ($blockers as $container) {
            if (empty($container->docId)) continue;
            $Doc = doc_Containers::getDocument($container);
            if ($Doc->haveRightFor('single')) {
                $handles[] = '#' . $Doc->getHandle();
            }
        }

        if ($isSale) {
            $message = $enabling ? tr('По продажба [#1#] вече има няколко експедиции. Еднократна експедиция не може да се включи.')
                                 : tr('По продажба [#1#] е избрана еднократна експедиция.');
            $docsMessage = tr('Документи по експедицията: [#1#].');
            $hint = tr('За отделни експедиционни нареждания изберете "Не" в "Промяна → Доставка → Еднократно" на продажбата.');
        } else {
            $message = $enabling ? tr('По покупка [#1#] вече има няколко доставки. Еднократно получаване не може да се включи.')
                                 : tr('По покупка [#1#] е избрано еднократно получаване.');
            $docsMessage = tr('Документи по получаването: [#1#].');
            $hint = tr('За отделни разписки изберете "Не" в "Промяна → Доставка → Еднократно" на покупката.');
        }

        $text = new ET($message, '#' . $deal->getHandle());
        if (countR($handles)) {
            $text->append(' ' . new ET($docsMessage, implode(', ', $handles)));
        }
        if (!$enabling) {
            $text->append(' ' . $hint);
        }

        return $text->getContent();
    }


    /**
     * Сумира артикулите с техните количества в модела
     *
     * @param mixed $detail           - детайл
     * @param int $masterId           - ид на мастъра
     * @param boolean $onlyStorable   - дали да са само складируеми
     * @param string $productFldName  - име на полето с ид-то на артикула
     * @param string $quantityFldName - име на полето с к-то на артикула
     *
     * @return array $products
     */
    public static function sumProductsByQuantity($detail, $masterId, $onlyStorable = false, $productFldName = 'productId', $quantityFldName = 'quantity')
    {
        $Detail = cls::get($detail);
        $dQuery = $Detail->getQuery();
        $dQuery->where("#{$Detail->masterKey} = {$masterId}");
        $dQuery->EXT('canStore', 'cat_Products', "externalName=canStore,externalKey={$productFldName}");
        if($Detail instanceof store_InternalDocumentDetail){
            $dQuery->XPR('totalQuantity', 'double', "SUM(#packQuantity * #quantityInPack)");
        } else {
            $dQuery->XPR('totalQuantity', 'double', "SUM(#{$quantityFldName})");
        }

        if($onlyStorable){
            $dQuery->where("#canStore = 'yes'");
        }
        $dQuery->groupBy($productFldName);
        $dQuery->show("{$productFldName},totalQuantity");
        $products = array();
        while($dRec = $dQuery->fetch()){
            $products[$dRec->{$productFldName}] = $dRec->totalQuantity;
        }

        return $products;
    }


    /**
     * Какъв е вашия реф от първия документ към нишката
     *
     * @param int $threadId
     * @return null|string
     */
    public static function getYourReffInThread($threadId)
    {
        $firstDocument = doc_Threads::getFirstDocument($threadId);
        if($firstDocument->isInstanceOf('deals_DealMaster')){
            $show = $firstDocument->isInstanceOf('sales_Sales') ? sales_Setup::get('SHOW_REFF_IN_SALE_THREAD') : purchase_Setup::get('SHOW_REFF_IN_PURCHASE_THREAD');
            if($show == 'yes') {
                $reff = $firstDocument->fetchField('reff');
                if(!empty($reff)) return $reff;
            }
        }

        return null;
    }


    /**
     * Помощна функция връщаща използваните файлове в един документ
     *
     * @param mixed $mvc                  - модел
     * @param stdClass|int $rec           - запис
     * @param array $masterRichtextFields - масив с полета от мастъра, където да се търсят файлове
     * @param array $detailRichtextFields - масив с полета от детайла, където да се търсят файлове
     * @return array $fhArr               - намерените файлове с ключ хендлъра им и стойност името
     */
    public static function getLinkedFilesInDocument($mvc, $rec, $masterRichtextFields = array(), $detailRichtextFields = array())
    {
        $fhArr = $showFields = array();
        $Class = cls::get($mvc);
        $rec = $Class->fetchRec($rec);

        // Ако има зададени мастър полета в които да се търсят файлове, извличат се
        $masterRichtextFields = arr::make($masterRichtextFields);
        foreach ($masterRichtextFields as $masterRichTextField){
            if(!empty($rec->{$masterRichTextField})){
                $fhArr += fileman_RichTextPlg::getFiles($rec->{$masterRichTextField});
            }
        }

        // Ако има детайл и има зададени полета от детайла, от които да се извличат файлове
        if(isset($mvc->mainDetail)){
            $detailRichtextFields = arr::make($detailRichtextFields);
            $Detail = cls::get($mvc->mainDetail);
            $dQuery = $Detail->getQuery();
            $dQuery->where("#{$Detail->masterKey} = {$rec->id}");
            if(countR($detailRichtextFields)){
                $showFields = $detailRichtextFields;
            }
            if(isset($Detail->productFld)){
                $showFields[] = $Detail->productFld;
            }
            if(countR($showFields)){
                $dQuery->show(implode(',', $showFields));

                // Извличане на файлове от детайла
                while($dRec = $dQuery->fetch()){

                    // Ако има артикул извличат се файловете от него
                    if(isset($Detail->productFld)) {
                        if($Driver = cat_Products::getDriver($dRec->{$Detail->productFld})){
                            $fhArr += $Driver->getLinkedFiles($dRec->{$Detail->productFld});
                        }
                    }

                    foreach ($detailRichtextFields as $detField){
                        if(!empty($dRec->{$detField})){
                            $fhArr += fileman_RichTextPlg::getFiles($dRec->{$detField});
                        }
                    }
                }
            }
        }

        // Връщане на намерените файлове, ако има такива
        return $fhArr;
    }


    /**
     * Помощна ф-я намираща максималния срок за доставка от детайлите
     *
     * @param core_Mvc $masterMvc           - модел на мастъра
     * @param mixed $masterId               - ид/запис на мастъра
     * @param core_Mvc $Detail              - детайла
     * @param core_Query $dQuery            - заявка към детайлите
     * @param int|null $defaultDeliveryTime - дефолтно време за доставка
     * @param string $productFieldName      - името на полето с ид-то на артикула
     * @param string $termFieldName         - името на полето със записания срок
     * @param string $quantityFld           - името на полето с к-то
     * @param string $storeFieldName        - името на полето за склада
     *
     * @return int|null $maxDeliveryTime - максималния срок за доставка от детайлите
     */
    public static function calcMaxDeliveryTime($masterMvc, $masterId, $Detail, core_Query $dQuery, $defaultDeliveryTime = null, $productFieldName = 'productId', $termFieldName = 'term', $quantityFld = 'quantity', $storeFieldName = null)
    {
        $deliveryTimes = array();
        $masterRec = $masterMvc->fetchRec($masterId);

        // Обиколка на детайлите
        while ($dRec = $dQuery->fetch()) {
            $term = null;

            // Ако има ръчно въведен срок - него
            if(isset($dRec->{$termFieldName})){
                $term = $dRec->{$termFieldName};
            } else {

                // Ако няма се търси производствения срок на артикула за нужното к-во
                if($productDeliveryTime = cat_Products::getDeliveryTime($dRec->{$productFieldName}, $dRec->{$quantityFld})){
                    $term = $productDeliveryTime;

                    // Ако има изчислена доставка и за нея има срок на доставка добавя се
                    $transportValues = sales_TransportValues::get($masterMvc, $dRec->{$Detail->masterKey}, $dRec->id);
                    if ($deliveryTime = ($transportValues->deliveryTime ?? null)) {
                        $term += $deliveryTime;
                    } elseif($defaultDeliveryTime){

                        // Ако няма за реда, но има дефолтна изчислява се тя
                        $term += $defaultDeliveryTime;
                    }
                }
            }

            if (isset($term)) {
                $deliveryTimes[] = $term;
            }
        }


        $maxDeliveryTime = null;
        if(countR($deliveryTimes)){

            // Взима се най-големия срок за доставка от детайлите
            $maxDeliveryTime = max($deliveryTimes);

            // Към тях се добавя нужното време за подготовка от склада (ако има)
            $storeId = isset($storeFieldName) ? $masterRec->{$storeFieldName} : null;
            $defaultShipmentTime = store_Stores::getShipmentPreparationTime($storeId);
            if(!empty($defaultShipmentTime)){
                $maxDeliveryTime += $defaultShipmentTime;
            }
        }

        return $maxDeliveryTime;
    }


    /**
     * Помощна ф-я за експорт на csv от лист изгледа на документите
     *
     * @param core_Mvc $mvc
     * @param core_FieldSet $fieldset
     * @return void
     */
    public static function getExportCsvProductFieldset($mvc, &$fieldset)
    {
        $fieldset->FLD('code', 'varchar', 'caption=Код,detailField');
        $fieldset->FLD($mvc->productFld, 'varchar', 'caption=Артикул,detailField');
        $fieldset->FLD('notes', 'text', 'caption=Забележки,detailField');
        if(core_Packs::isInstalled('batch')){
            $fieldset->FLD('batch', 'varchar', 'caption=Партида,detailField');
        }
        $fieldset->FLD('packagingId', 'varchar', 'caption=Мярка,detailField');
        $fieldset->FLD('packQuantity', 'varchar', 'caption=Количество,detailField,exportNumeric');
        if(!($mvc instanceof store_TransfersDetails)){
            $fieldset->FLD('packPrice', 'varchar', 'caption=Цена,detailField,exportNumeric');
            $fieldset->FLD('discount', 'varchar', 'caption=Отстъпка,detailField,exportNumeric');
            $fieldset->FLD('vatPercent', 'percent', 'caption=ДДС %,detailField');
            $fieldset->FLD('chargeVat', 'varchar', 'caption=ДДС режим,detailField');
        }
    }


    /**
     * Помощна ф-я разпъваща редовете с артикули от документа към данните за експорт в csv
     *
     * @param core_Master $mvc
     * @param stdClass $masterRec
     * @param array $expandedRecs
     * @return void
     */
    public static function addCsvExportProductRecs4Master($mvc, $masterRec, &$expandedRecs)
    {
        // Извличат се данните за артикулите от детайла му
        $Master = cls::get($mvc->Master);
        $csvFields = new core_FieldSet();
        $recs = cls::get('cat_Products')->getRecsForExportInDetails($Master, $masterRec, $csvFields, core_Users::getCurrent());
        $detailFields = array_combine(array_keys($csvFields->fields), array_keys($csvFields->fields));

        // Ако има артикули в детайла то дублират се мастър данните във всеки ред за всеки артикул
        if(countR($recs)){
            foreach ($recs as $dRec){
                $clone = clone $masterRec;
                foreach ($detailFields as $key){
                    $clone->{$key} = $dRec->{$key} ?? null;
                }
                if(isset($clone->packagingId)){
                    $clone->packagingId = cat_UoM::fetchField($clone->packagingId, 'name');
                }

                $expandedRecs[] = $clone;
            }
        } else {
            $expandedRecs[] = clone $masterRec;
        }
    }


    /**
     * Помощна ф-я за парсиране на цена дали е въведена за подаденото к-во
     *
     * @param $priceInput
     * @param $quantity
     * @param $error
     * @return float|int|void|null
     */
    public static function isPrice4Quantity(&$priceInput, $quantity, &$error)
    {
        $price4Quantity = null;
        if(!empty($priceInput)){

            // Ако цената започва с "=" значи ще е цена за к-то
            $isPrice4Quantity = false;
            $packPrice = $priceInput;

            if(strpos($priceInput, '/') === strlen($priceInput) - 1){
                $isPrice4Quantity = true;
                $packPrice = rtrim($packPrice, '/');
            }

            // Проверка дали цената е валидна
            $Double = core_Type::getByName('double');
            $packPrice = $Double->fromVerbal($packPrice);
            if(!empty($Double->error)){
                $error = $Double->error;
                return;
            }

            // Ако е цената ще е за к-то
            $priceInput = $packPrice;
            if($isPrice4Quantity && !empty($quantity)){
                $price4Quantity = $packPrice / $quantity;
            }
        }

        return $price4Quantity;
    }


    /**
     * Проверка на транспортните данни в записа
     *
     * @param $weight
     * @param $netWeight
     * @param $tareWeight
     * @param $weightFieldName
     * @param $netWeightFieldName
     * @param $tareWeightFieldName
     * @return array|array[]
     */
    public static function checkTransData(&$weight, &$netWeight, &$tareWeight, $weightFieldName, $netWeightFieldName, $tareWeightFieldName)
    {
        $res = array('errors' => array());

        $weightIsCalced = $netWeightIsCalced = $tareWeightIsCalced = false;
        if(!isset($weight) && isset($netWeight) && isset($tareWeight)) {
            $weight = round($netWeight + $tareWeight, 4);
            $weightIsCalced = true;
        }

        if(!isset($netWeight) && isset($weight) && isset($tareWeight)) {
            $netWeight = round($weight - $tareWeight, 4);
            $netWeightIsCalced = true;
        }
        if(!isset($tareWeight) && isset($weight) && isset($netWeight)) {
            $tareWeight = round($weight - $netWeight, 4);
            $tareWeightIsCalced = true;
        }

        if(isset($weight) && isset($netWeight) && isset($tareWeight)){
            $calcedTare = $weight - $netWeight;
            $tareDiff = abs(round($calcedTare - $tareWeight, 3));
            if($tareDiff > 0.1) {
                $res['errors'][] = array('fields' => "{$weightFieldName},{$netWeightFieldName},{$tareWeightFieldName}", 'text' => 'Разликата между бруто и нето не отговаря на тарата');
            }
        }

        if(isset($weight) && isset($netWeight)){
            if($weight < $netWeight){
                $res['errors'][] = array('fields' => "{$weightFieldName},{$netWeightFieldName}", 'text' => 'Брутото е по-малко от нетото');
            }
        }

        if(isset($tareWeight) && isset($weight)){
            if($weight < $tareWeight){
                $res['errors'][] = array('fields' => "{$weightFieldName},{$tareWeightFieldName}", 'text' => 'Тарата е по-голяма от брутото');
            }
        }

        if(countR($res['errors'])) {
            if($weightIsCalced) {
                $weight = null;
            }
            if($netWeightIsCalced) {
                $netWeight = null;
            }
            if($tareWeightIsCalced) {
                $tareWeight = null;
            }
        }

        return $res;
    }


    public static function getDiscountRow($calcedDiscount, $manualDiscount, $autoDiscount, $state)
    {
        $res = null;
        $Percent = core_Type::getByName('percent');
        $autoDiscountVerbal = $Percent->toVerbal($autoDiscount);
        if(!in_array($state, array('draft', 'pending'))){
            $calcedDiscountVerbal = $Percent->toVerbal($calcedDiscount);
            if(empty($manualDiscount) && !empty($calcedDiscount) && empty($autoDiscount)) {
                $manualDiscount = $calcedDiscount;
            }

            if(isset($manualDiscount) || isset($autoDiscountVerbal)){
                // Замразеният ред без ръчна отстъпка пази 0 в inputDiscount - показва се само хинтът
                $res = !empty($manualDiscount) ? $Percent->toVerbal($manualDiscount) : null;
                if($calcedDiscount != $manualDiscount){
                    $res = ht::createHint($res, "Осреднена отстъпка|*: {$calcedDiscountVerbal}. |Авт.|*: {$autoDiscountVerbal}", 'notice', false);
                }
            }
        } else {
            $res = $Percent->toVerbal($calcedDiscount);
            if(isset($autoDiscount)){
                $type = ($autoDiscount > 1) ? 'warning' : 'notice';
                if(isset($calcedDiscount)){
                    $middleDiscount = round((1 - (1 - $calcedDiscount) * (1 - $autoDiscount)), 8);
                    $middleDiscountVerbal = $Percent->toVerbal($middleDiscount);
                    $res = ht::createHint($res, "Осреднена отстъпка|*: {$middleDiscountVerbal}. |Авт.|*: {$autoDiscountVerbal}", $type, false);
                } else {
                    $res = ht::createHint($res, "Авт. отстъпка|*: {$autoDiscountVerbal}", $type, false);
                }
            }
        }

        return $res;
    }


    /**
     * Помощна ф-я показваща сумата в две валути
     *
     * @param mixed $amountRow    - сума за показване
     * @param double $amount      - чиста сума
     * @param date $date          - към коя дата
     * @param string $currencyId  - валута
     * @param int $countryId      - за коя държава
     * @param string $divider     - разделител
     * @param string $alwaysDecorate - дали винаги да се декорира
     * @param bool $hidden        - дали цената е заличена от doc_plg_HidePrices - тогава не смятаме и не показваме втора валута
     * @return mixed|string
     */
    public static function displayDualAmount($amountRow, $amount, $date, $currencyId, $countryId, $divider = "<br />", $alwaysDecorate = false, $hidden = false)
    {
        if($hidden) return $amountRow;
        if(!in_array($currencyId, array('BGN', 'EUR')))  return $amountRow;
        $date = isset($date) ? dt::verbal2mysql($date, false) : dt::today();

        if($date > '2026-12-31' || $date <= '2025-07-08') {
            if($alwaysDecorate) {
                $amountRow = currency_Currencies::decorate($amountRow, $currencyId, true);
            }

            return $amountRow;
        }

        $bulgariaId = drdata_Countries::getIdByName('Bulgaria');
        if($currencyId == "EUR" && $countryId != $bulgariaId) return $amountRow;

        $amountRes = currency_Currencies::decorate($amountRow, $currencyId, true);

        $rate = currency_CurrencyRates::getRate($date, 'EUR', 'BGN');
        if(empty($rate)){
            $rate = 1.95583;
        }
        
        $decimals = str::countDecimals($amountRow, false);

        $eurozoneDate = acc_Setup::getEurozoneDate();
        if($currencyId == 'BGN' && $date < $eurozoneDate) {
            $amountInEuro = round($amount, $decimals) / $rate;
            $amountInEuroRow = core_Type::getByName("double(decimals={$decimals})")->toVerbal($amountInEuro);

            return $amountRes . "{$divider}" . currency_Currencies::decorate($amountInEuroRow, 'EUR', true);
        } elseif($currencyId == 'EUR' && $date >= $eurozoneDate && $date <= '2026-08-08') {

            $amountInBgn = round($amount, $decimals) * $rate;
            $amountInBgnRow = core_Type::getByName("double(decimals={$decimals})")->toVerbal($amountInBgn);

            return $amountRes . "{$divider}" . currency_Currencies::decorate($amountInBgnRow, 'BGN', true);
        }

        if($alwaysDecorate) {
            $amountRow = currency_Currencies::decorate($amountRow, $currencyId, true);
        }

        return $amountRow;
    }


    /**
     * Помощна ф-я обръщаща сума/цена от основната валута към дадена дата в основната валута към подадена дата
     *
     * @param double $amount    - сумата в основната валута към $valior
     * @param string $valior    - към коя дата е сумата в основна валута
     * @param string|null $date - към основната валута за коя дата, null за сега
     * @param bool $autoRound   - дали да се закръгли спрямо валутата или да се остави с по-голяма точност
     * @return double           - сумата обърната в основната валута към датата
     */
    public static function getSmartBaseCurrency($amount, $valior, $date = null, $autoRound = false)
    {
        $date = $date ?? dt::today();
        $baseCurrencyCode = acc_Periods::getBaseCurrencyCode($date);
        $valiorCurrencyCode = acc_Periods::getBaseCurrencyCode($valior);
        if($baseCurrencyCode == $valiorCurrencyCode) return $amount;

        // Ако сумата е 0, не се променя за да не стане гадно число
        if(round((float) $amount, 5) == 0) return $amount;

        // Ако от левове ще става евро да се смята по централния курс
        if($baseCurrencyCode == 'EUR' && $valiorCurrencyCode == 'BGN') {
            $converted = $amount / 1.95583;

            return $autoRound ? currency_Currencies::round($converted, "EUR") : round($converted, 6);
        }

        $converted = currency_CurrencyRates::convertAmount($amount, null, $valiorCurrencyCode, $baseCurrencyCode);

        return $converted;
    }


    /**
     * Позволен ли е вальора да се избира в нишката на документа
     *
     * @param string $valior     - вальор
     * @param int $threadId      - ид на нишка
     * @param null|string $error - грешка при избрания вальор
     * @return bool
     */
    public static function isValiorAllowed($valior, $threadId, &$error = null)
    {
        if(empty($valior)) return true;
        $firstDoc = doc_Threads::getFirstDocument($threadId);
        if(!$firstDoc) return true;
        $threads = self::getCombinedThreads($threadId);

        // Ако е само една нишка се гледа перото на сделката ѝ
        if(countR($threads) == 1) {
            $itemRec = acc_Items::fetchItem($firstDoc->getClassId(), $firstDoc->that);
            $earliestUsedOn = $itemRec->earliestUsedOn ?? dt::today();
        } else {

            // Ако е обединена нишка се взема най-ранното използване на някой от обединението договори
            $tQuery = doc_Threads::getQuery();
            $tQuery->in('id', $threads);
            $tQuery->show('firstDocId');
            $firstContainerIds = arr::extractValuesFromArray($tQuery->fetchAll(), 'firstDocId');

            $iQuery = acc_Items::getQuery();
            $iQuery->where("#classId = {$firstDoc->getClassId()}");
            $iQuery->in('objectId', $firstContainerIds);
            $iQuery->XPR('min', 'datetime', 'MIN(#earliestUsedOn)');
            $iQuery->show('min');

            $earliestUsedOn = $iQuery->fetch()->min;
        }
        $earliestUsedOn = min($firstDoc->fetchField('valior'), $earliestUsedOn);

        // Проверка дали вальора е преди датата на най-ранно използване
        if(dt::mysql2verbal($valior, 'Y-m-d') < dt::mysql2verbal($earliestUsedOn, 'Y-m-d')) {
            $earliestUsedOnVerbal = dt::mysql2verbal($earliestUsedOn, 'd.m.Y');
            $error = "Вальора не може да е преди този на сделката|*: <b>{$earliestUsedOnVerbal}</b>";

            return false;
        }

        return true;
    }


    /**
     * Рекалкулира детайлите от основната валута към даден период до тази в подадения
     *
     * @param core_Mvc $masterMvc
     * @param stdClass $masterRec
     * @param string $oldValior
     * @param string $newValior
     * @param string $priceFld
     * @return void
     */
    public static function recalcDetailPriceInBaseCurrency($masterMvc, $masterRec, $oldValior, $newValior, $oldRate, $rateFld = 'currencyRate', $priceFld = 'price')
    {
        // Преизчисляват се цените от старата основна валута в новата
        $save = array();
        $Detail = cls::get($masterMvc->mainDetail);
        $dQuery = $Detail->getQuery();
        $dQuery->where("#{$Detail->masterKey} = {$masterRec->id}");
        while($dRec = $dQuery->fetch()){
            if($masterRec->_dealCurrencyId == 'BGN') {

                $dRec->{$priceFld} = deals_Helper::getSmartBaseCurrency($dRec->{$priceFld}, $oldValior, $newValior);
            } else {
                $dRec->{$priceFld} = ($dRec->{$priceFld} / $oldRate) * $masterRec->{$rateFld};
            }

            $save[$dRec->id] = $dRec;
        }

        $Detail->saveArray($save, "id,{$priceFld}");
        $masterMvc->updateMaster($masterRec->id);
    }


    /**
     * Рендира динамично ддс информацията в шаблона
     *
     * @param $tpl
     * @param $mvc
     * @param $vats
     * @param $row
     * @return void
     */
    public static function renderVatDataLayout(&$tpl, $mvc, $vats, $row)
    {
        // ДДС секцията се показва само когато реда наистина носи ддс данни
        // (фактура или отделен ред за ДДС). При "без ДДС"/"вкл. ДДС" тези полета липсват,
        // затова махаме и обвивката VAT_INFO, за да не остане самотен разделител (<hr>).
        $hasVatRows = false;
        if(is_array($vats)){
            foreach(array_keys($vats) as $vatPercent){
                $percentVal = str_replace('.', '', $vatPercent);
                if(isset($row->{"vat{$percentVal}"}) || isset($row->{"vat{$percentVal}Amount"})){
                    $hasVatRows = true;
                    break;
                }
            }
        }

        if(!$hasVatRows){
            $tpl->removeBlock('VAT_INFO');

            return;
        }

        try{
            $block = $tpl->getBlock('VAT_BLOCK');
        } catch(core_exception_Expect $e){
            return;
        }

        $vats = array_keys($vats);
        sort($vats);
        foreach ($vats as $vatPercent){
            $percentVal = str_replace('.', '', $vatPercent);
            $block = clone $tpl->getBlock('VAT_BLOCK');

            $arr = array("vat{$percentVal}" => 'vatPercent', "vat{$percentVal}Amount" => 'vatAmount', "vat{$percentVal}AmountCurrencyId" => 'vatAmountCurrencyId');
            if($mvc instanceof deals_InvoiceMaster){
                $arr["vat{$percentVal}BaseCurrencyId"] = 'vatBaseCurrencyId';
                $arr["vat{$percentVal}BaseAmount"] = 'vatBaseAmount';
            }

            foreach ($arr as $fld => $placeholder){
                $block->replace($row->{$fld} ?? null, $placeholder);
            }
            $block->removeBlocksAndPlaces();
            $tpl->append($block, 'VAT_BLOCK');
        }
    }
}
