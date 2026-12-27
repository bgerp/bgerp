<?php


/**
 * Клас 'aida_utility_QuotationDeal'
 * Продажба/покупка от изходяща/входяща оферта, както бутона „Продажба“/„Покупка“ на офертата
 *
 *
 * @category  bgerp
 * @package   aida
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_utility_QuotationDeal extends aida_utility_FormSimulation
{
    /**
     * Грешките от формата за избор на редове, на английски като останалите грешки
     */
    const ROW_ERRORS = array(
        'Не са зададени количества' => 'No row is selected.',
        'Невалидно к-во'            => 'Invalid quantity.',
        'Неразпознат ред'           => 'Unknown quotation row.',
    );


    /**
     * Офертата, ако потребителят има бутона за сделка от нея
     *
     * @param string $quotationHandle
     *
     * @return array ['mvc', 'rec', 'handle', 'dealClass'] | ['error', 'reason']
     */
    protected static function resolveQuotation($quotationHandle)
    {
        $resolved = aida_utility_Handles::getDocument($quotationHandle);
        if (isset($resolved->error)) {

            return array('error' => $resolved->error, 'reason' => $resolved->reason ?? null);
        }

        $mvc = $resolved->mvc;
        $handle = '#' . $resolved->doc->getHandle();
        if (!($mvc instanceof deals_QuotationMaster) || !$mvc->getDealClass()) {

            return array('error' => "{$handle} is not a sales or supplier quotation.", 'reason' => 'unsupported');
        }

        $rec = $mvc->fetch($resolved->masterId, '*', false);
        if (($rec->state ?? null) != 'active') {

            return array('error' => "{$handle} is not active: a deal is created only from an active quotation.", 'reason' => 'not_active');
        }

        // Същата проверка като бутона: права за сделката, редове и контрагент като папката
        if (!$mvc->haveRightFor('dealfromquotation', $rec)) {

            return array('error' => "The button for a deal from {$handle} is not available to you: a missing right to create the deal, a quotation without rows, or a counterparty that differs from its folder.", 'reason' => 'no_rights');
        }

        return array('mvc' => $mvc, 'rec' => $rec, 'handle' => $handle, 'dealClass' => cls::get($mvc->getDealClass()));
    }


    /**
     * Дали създаването е сделка от оферта: източникът е оферта, а типът - нейната сделка
     *
     * @param string $type
     * @param string $sourceHandle
     * @param array|null $lookupError Прекъснатото търсене не позволява избор на друго действие
     *
     * @return bool
     */
    public static function isDealFromQuotation($type, $sourceHandle, &$lookupError = null)
    {
        $lookupError = null;
        // Офертата дава само сделка, затова другите типове не четат източника
        if (!is_a((string) $type, 'deals_DealMaster', true)) {

            return false;
        }

        $resolved = aida_utility_Handles::getDocument($sourceHandle);
        if (($resolved->reason ?? null) === 'timeout') {
            $lookupError = (array) $resolved + array('stage' => 'source');

            return false;
        }
        if (isset($resolved->error) || !($resolved->mvc instanceof deals_QuotationMaster)) {

            return false;
        }

        return strcasecmp((string) $resolved->mvc->getDealClass(), (string) $type) === 0;
    }


    /**
     * Сделката, която потребителят може да създаде от офертата, както бутона ѝ
     *
     * @param string $sourceHandle
     *
     * @return core_Master|null класът на сделката; null - не е оферта или бутонът не е достъпен
     */
    public static function getCreatableDeal($sourceHandle)
    {
        $source = self::resolveQuotation($sourceHandle);

        return isset($source['error']) ? null : $source['dealClass'];
    }


    /**
     * Групите редове на офертата, както формата за избор ги показва
     *
     * @param deals_QuotationMaster $mvc
     * @param stdClass              $rec
     *
     * @return array [key => група]
     */
    protected static function getGroups($mvc, $rec)
    {
        $Products = cls::get('cat_Products');
        $Detail = cls::get($mvc->mainDetail);
        $rate = !empty($rec->currencyRate) ? $rec->currencyRate : 1;
        $groups = array();
        foreach ($mvc->filterProducts($rec->id) as $key => $product) {
            list($productId, $optional) = explode('|', $key) + array('', '');
            $choices = array();
            foreach (array_keys($product->options) as $optKey) {

                // Опционалните редове са с ключ "#ид : стойност", задължителните - с ид-то на реда
                $rowId = (int) trim(str_replace('#', '', explode(':', (string) $optKey)[0]));
                $choices[] = self::getChoice($Detail, $rowId, $rate);
            }

            $group = array(
                'key'           => $key,
                'product'       => $product->title,
                'productHandle' => '#' . $Products->getHandle($productId),
                'optional'      => $optional == 'yes',
                'choices'       => $choices,
            );
            if ($optional == 'yes') {
                $group['anyQuantity'] = true;
            } elseif (countR($choices) > 1) {
                $group['mustChoose'] = true;
            }
            $groups[$key] = $group;
        }

        return $groups;
    }


    /**
     * Тиражът от офертата с поименувани стойности: цена за опаковка без ДДС във валутата на офертата
     *
     * @param core_Detail $Detail
     * @param int         $rowId
     * @param float       $rate   - курс на офертата
     *
     * @return array
     */
    protected static function getChoice($Detail, $rowId, $rate)
    {
        $dRec = $Detail->fetch($rowId);
        $inPack = !empty($dRec->quantityInPack) ? $dRec->quantityInPack : 1;
        $choice = array(
            'rowId'    => $rowId,
            'quantity' => round(($dRec->quantity ?? 0) / $inPack, 4),
            'price'    => round(($dRec->price ?? 0) * $inPack / $rate, 6),
        );
        if (!empty($dRec->discount)) {
            $choice['discountPercent'] = round($dRec->discount * 100, 2);
        }
        if (!empty($dRec->tolerance)) {
            $choice['tolerancePercent'] = round($dRec->tolerance * 100, 2);
        }
        if (!empty($dRec->term)) {
            $choice['termDays'] = round($dRec->term / 86400, 1);
        }

        return $choice;
    }


    /**
     * Стойностите на формата за избор от избраните редове
     *
     * @param array $groups
     * @param mixed $rows
     * @param array $errors
     *
     * @return array [поле => стойност]
     */
    protected static function rowsToFormValues($groups, $rows, &$errors)
    {
        $byKey = array();
        foreach ((array) $rows as $row) {
            $key = is_array($row) ? ($row['key'] ?? null) : null;
            if (!is_string($key) || !isset($groups[$key])) {
                $errors[] = 'Unknown group key: ' . (is_string($key) ? $key : json_encode($row)) . '. Use the keys from the inspection.';
                continue;
            }

            // Формата дава един избор на група: вторият ред не бива да заменя тихо първия
            if (isset($byKey[$key])) {
                $errors[] = "{$key}: give one row per group; it takes one of its runs or one quantity.";
                continue;
            }
            $byKey[$key] = $row;
        }

        $values = array();
        foreach ($groups as $key => $group) {
            $row = $byKey[$key] ?? null;
            $rowIds = array_column($group['choices'], 'rowId');
            $rowId = isset($row['rowId']) ? (int) $row['rowId'] : null;
            $quantity = $row['quantity'] ?? null;

            if (isset($rowId) && isset($quantity)) {
                $errors[] = "{$key}: give rowId or quantity, not both.";
            } elseif (isset($rowId)) {
                if (!in_array($rowId, $rowIds, true)) {
                    $errors[] = "{$key}: rowId {$rowId} is not among its choices.";
                } else {
                    $values[$key] = $group['optional'] ? "#{$rowId}" : (string) $rowId;
                }
            } elseif (isset($quantity)) {
                if (!is_numeric($quantity) || $quantity < 0) {
                    $errors[] = "{$key}: quantity must be a number, 0 to leave it out.";
                } elseif (!$group['optional'] && $quantity != 0) {
                    $errors[] = "{$key}: an offered (not optional) product takes one of its runs by rowId; only optional products take any quantity.";
                } else {
                    $values[$key] = ($quantity == 0) ? '0' : (string) $quantity;
                }
            } elseif (!empty($group['mustChoose'])) {
                $errors[] = "{$key}: choose one of its runs by rowId, or quantity 0 to leave it out.";
            } elseif (!$group['optional']) {

                // Както формата: единственото оферирано количество е избрано по подразбиране
                $values[$key] = (string) $rowIds[0];
            } else {
                $values[$key] = '';
            }
        }

        return $values;
    }


    /**
     * Редовете на сделката с цената за опаковка и скрития транспорт им
     *
     * @param core_Master $DealClass
     * @param stdClass    $dealRec
     *
     * @return array
     */
    protected static function getDealRows($DealClass, $dealRec)
    {
        $Detail = cls::get($DealClass->mainDetail);
        $Products = cls::get('cat_Products');
        $rate = !empty($dealRec->currencyRate) ? $dealRec->currencyRate : 1;
        $rows = array();
        $query = $Detail->getQuery();
        $query->where("#{$Detail->masterKey} = {$dealRec->id}");
        $query->orderBy('id', 'ASC');
        while ($dRec = $query->fetch()) {

            // В редовете цената е за основна мярка и в основна валута
            $inPack = !empty($dRec->quantityInPack) ? $dRec->quantityInPack : 1;
            $row = array(
                'detailId'      => (int) $dRec->id,
                'productHandle' => '#' . $Products->getHandle($dRec->productId),
                'quantity'      => round($dRec->quantity / $inPack, 4),
                'packaging'     => cat_UoM::getShortName($dRec->packagingId),
                'price'         => round($dRec->price * $inPack / $rate, 6),
            );
            if (!empty($dRec->discount)) {
                $row['discountPercent'] = round($dRec->discount * 100, 2);
            }
            if ($DealClass instanceof sales_Sales) {
                $tRec = sales_TransportValues::get($DealClass, $dealRec->id, $dRec->id);
                if (!empty($tRec->fee)) {
                    $row['hiddenTransport'] = round($tRec->fee / $rate, 2);
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }


    /**
     * Какво ще прехвърли сделката: редовете, а при тиражи и опционални редове - групите за избор
     *
     * @param array $args
     *
     * @return array fromQuotation, sourceHandle, documentType, mode (select|direct), currency и groups или rows с existingDrafts
     */
    public static function getForm($args)
    {
        $source = self::resolveSource($args);
        if (isset($source['error'])) {

            return $source;
        }

        $mvc = $source['mvc'];
        $rec = $source['rec'];
        $res = array(
            'fromQuotation' => $source['handle'],
            'sourceHandle'  => $source['handle'],
            'documentType'  => $source['dealClass']->className,
            'mode'          => $source['selectRows'] ? 'select' : 'direct',
            'currency'      => $rec->currencyId ?? null,
        );
        if ($source['selectRows']) {

            return $res + array('groups' => array_values(self::getGroups($mvc, $rec)));
        }

        // Цените като при избора: за опаковка, без ДДС, във валутата на офертата, с отстъпката
        $Detail = cls::get($mvc->mainDetail);
        $rate = !empty($rec->currencyRate) ? $rec->currencyRate : 1;
        $items = array();
        foreach ((array) $mvc->getItems($rec->id) as $item) {
            $choice = self::getChoice($Detail, $item->id, $rate);
            unset($choice['rowId']);
            $items[] = array('productHandle' => '#' . cls::get('cat_Products')->getHandle($item->productId),
                'packaging' => cat_UoM::getShortName($item->packagingId)) + $choice;
        }

        return $res + array('rows' => $items, 'existingDrafts' => $source['drafts']);
    }


    /**
     * Създава сделка от офертата или прибавя редовете ѝ към нейна чернова
     *
     * @param array $args     params: rows, intoDealHandle
     * @param array $identity
     *
     * @return array fromQuotation, document, created, state, rowsAdded, currency и rows (или rowsError) | отказ.
     *               Прекъснат запис: outcomeUnknown, а с document - сделката съществува
     */
    public static function create($args, $identity = array())
    {
        $source = self::resolveSource($args);
        if (isset($source['error'])) {

            return $source;
        }

        $mvc = $source['mvc'];
        $rec = $source['rec'];
        $DealClass = $source['dealClass'];
        $from = array('fromQuotation' => $source['handle']);
        $rows = $args['params']['rows'] ?? null;
        $intoDeal = $args['params']['intoDealHandle'] ?? null;

        // Подбор на редовете като формата на бутона
        if ($source['selectRows']) {
            if (isset($intoDeal)) {

                return $from + array('error' => 'params.intoDealHandle is available only when the quotation has no runs or optional rows to choose (mode direct).', 'reason' => 'invalid_params');
            }
            $groups = self::getGroups($mvc, $rec);
            $errors = array();
            $values = self::rowsToFormValues($groups, $rows, $errors);
            if (!$errors) {
                $formErrors = array();
                $dRecs = $mvc->getSelectedDealRows($rec, $values, $formErrors);
                foreach ($formErrors as $field => $msg) {
                    $errors[] = $field . ': ' . (self::ROW_ERRORS[$msg] ?? $msg);
                }
            }
            if ($errors) {

                return $from + array('error' => implode(' ', $errors), 'reason' => 'invalid_rows', 'groups' => array_values($groups));
            }
        } else {
            if (!empty($rows)) {

                return $from + array('error' => 'This quotation transfers all its rows as they are (mode direct): omit params.rows.', 'reason' => 'invalid_params');
            }
            $dRecs = $mvc->getItems($rec->id);
        }

        $dealId = null;
        if (isset($intoDeal)) {
            $key = '#' . ltrim(trim((string) $intoDeal), '#');
            $match = null;
            foreach (array_keys($source['drafts']) as $draftHandle) {
                if (strcasecmp($draftHandle, $key) === 0) {
                    $match = $draftHandle;
                }
            }
            if (!$match) {

                return $from + array('error' => "{$key} is not among existingDrafts of this quotation.", 'reason' => 'invalid_params', 'existingDrafts' => $source['drafts']);
            }
            $dealId = $DealClass->fetchField(array("#containerId = [#1#]", doc_Containers::getDocumentByHandle($match)->fetchField('containerId')), 'id');
        }

        $intoExisting = !empty($dealId);
        $authorId = null;
        if (!$intoExisting) {
            try {
                $authorId = aida_utility_DocumentAuthor::resolve($DealClass, $args['author'] ?? null, null, $identity);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Exception $e) {

                return $from + array('error' => $e->getMessage(), 'reason' => 'invalid_author');
            }
        }

        $document = $refusal = null;
        try {
            // Сделката се записва от бутона, затова авторът ѝ се подава през Mode
            $modeStackDepth = count(Mode::$stack);
            Mode::push(aida_utility_DocumentAuthor::MODE, $authorId ? array('class' => $DealClass->className, 'userId' => $authorId) : null);
            try {
                $mvc->transferToDeal($rec, $dRecs, $dealId);
            } finally {
                // Native hooks могат да оставят свои push() при прекъсване.
                while (count(Mode::$stack) > $modeStackDepth) {
                    Mode::pop();
                }
                if (!empty($dealId)) {
                    $document = array('type' => get_class($DealClass), 'id' => (int) $dealId, 'docHandle' => '#' . $DealClass->getHandle($dealId));
                }
            }
            aida_utility_RowEdit::flushMasterUpdate($DealClass, $dealId);
            $dealRec = $DealClass->fetch($dealId, '*', false);
            if (!empty($dealRec->threadId)) {
                doc_Threads::doUpdateThread($dealRec->threadId);
            }
            log_Data::flush();
        } catch (core_exception_Redirect $e) {
            $refusal = aida_utility_CurrentContext::interrupt($e, true);
        } catch (Throwable $e) {
            $refusal = array('error' => 'Error creating the deal: ' . self::debugExceptionMsg($e, 'quotationDeal'), 'reason' => 'exception');
        }

        if ($refusal) {
            if ($document) {

                return $from + $refusal + array('outcomeUnknown' => true, 'document' => $document, 'created' => !$intoExisting);
            }

            // Нула: записът е опитан, но ид-то не е известно и сделка може да съществува
            return $from + $refusal + ($dealId === 0 ? array('outcomeUnknown' => true) : array());
        }

        $res = $from + array(
            'document'  => $document,
            'created'   => !$intoExisting,
            'state'     => $dealRec->state ?? null,
            'rowsAdded' => countR($dRecs),
        );

        // Записаните редове са отговорът; грешка при четенето им не отменя създаването
        try {
            $res['currency'] = $dealRec->currencyId ?? null;
            $res['rows'] = self::getDealRows($DealClass, $dealRec);
        } catch (core_exception_Redirect $e) {
            // redirect-catch: terminal - Сделката вече съществува, прекъснато е само прочитането.
            $res['rowsError'] = aida_utility_CurrentContext::interrupt($e, true)['error'];
        } catch (Throwable $e) {
            $res['rowsError'] = self::debugExceptionMsg($e, 'quotationDeal/rows');
        }

        return $res;
    }


    /**
     * Офертата с това, от което зависят формата и записът
     *
     * @param array $args
     *
     * @return array resolveQuotation() + selectRows и drafts [хендъл => заглавие] | отказ с fromQuotation
     */
    protected static function resolveSource($args)
    {
        $extra = array_diff(array_keys($args['params'] ?? array()), array('rows', 'intoDealHandle'));
        if ($extra) {

            return array('error' => 'A deal from a quotation takes its terms from the quotation: params takes only rows and intoDealHandle, not ' . implode(', ', $extra)
                . '. Change the deal afterwards with ' . aida_Commands::name('documents.edit') . '.', 'reason' => 'invalid_params', 'fromQuotation' => $args['sourceHandle']);
        }

        $source = self::resolveQuotation($args['sourceHandle']);
        if (isset($source['error'])) {

            return $source + array('fromQuotation' => $args['sourceHandle']);
        }

        $rec = $source['rec'];
        $DealClass = $source['dealClass'];
        $source['selectRows'] = $source['mvc']->isDealRowSelectionNeeded($rec->id);

        // Съществуващи чернови се предлагат само без формата за избор, както при бутона
        $source['drafts'] = array();
        if (!$source['selectRows'] && !core_Users::isContractor()) {
            foreach ($DealClass->getDraftsForQuotation($rec->contragentClassId, $rec->contragentId, $rec->currencyId, $rec->id) as $dId => $title) {
                $source['drafts']['#' . $DealClass->getHandle($dId)] = $title;
            }
        }

        return $source;
    }
}
