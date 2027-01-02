<?php


/**
 * Търсене, оферта и стандартни артикули за партньор. Вика се само от aida_PartnerAccess, който вече е проверил
 * папката, документите и параметрите.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2027 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_PartnerDocuments
{
    /** Условията на офертата са тези на клиента: партньорът задава само артикулите с количествата, номера си и мястото за доставка */
    const QUOTATION_FIELDS = array('products' => 'field', 'reff' => 'field', 'deliveryAdress' => 'field');


    /** Полетата на запитването извън изделието; данните за контакт са от профила на партньора */
    const INQUIRY_FIELDS = array('innerClass' => 'field', 'title' => 'field', 'quantity1' => 'field', 'quantity2' => 'field', 'quantity3' => 'field',
        'inqDescription' => 'field', 'deliveryAdress' => 'field');


    /** name е задължително за изделията без собствено име */
    const PRODUCT_FIELDS = array('innerClass' => 'field', 'name' => 'field');


    const MAX_ROWS = 20;
    const MAX_RESULTS = 20;


    /** Отказ, при който остава запитването. Причината е само в журнала */
    const NO_PRICE = 'The system cannot issue a price for this product. Create an inquiry (marketing_Inquiries2) with the same data and say that a colleague will take it over.';


    /**
     * Полетата, които партньорът може да подава
     *
     * @param string $type
     * @param array  $params
     *
     * @return array поле => field или file
     */
    public static function getFields($type, $params)
    {
        if ($type === 'sales_Quotations') return self::QUOTATION_FIELDS;
        $res = $type === 'cat_Products' ? self::PRODUCT_FIELDS : self::INQUIRY_FIELDS;
        $driver = $params['innerClass'] ?? null;
        if (!is_scalar($driver) || !cls::load($driver, true)) return $res;
        $Driver = cls::get($driver);
        // Наследник може да е предефинирал интерфейсите си
        if (!($Driver instanceof cat_ProductDriver) && !cls::haveInterface('cat_ProductDriverIntf', $Driver)) return $res;

        // Както във формата за запитване в портала: полетата на изделието без вътрешните
        $form = cls::get($type)->getForm();
        $form->rec->innerClass = $Driver->getClassId();
        $own = $form->fields;
        $Driver->addFields($form);
        if ($type === 'marketing_Inquiries2') $Driver->addInquiryFields(null, $form);
        foreach (array_diff_key($form->fields, $own) as $name => $field) {
            if (!empty($field->notChangeableByContractor) || in_array($field->input ?? '', array('none', 'hidden'), true)) continue;
            $res[$name] = strpos(get_class($field->type), 'fileman_') === 0 ? 'file' : 'field';
        }

        return $res;
    }


    /**
     * Артикулите, офертите и запитванията от папката, които партньорът вижда в портала, от последните
     *
     * @param array    $args
     * @param stdClass $scope
     * @param array    $colleagues партньорите, чиито чернови се виждат
     *
     * @return array
     */
    public static function search($args, $scope, $colleagues)
    {
        $type = trim((string) ($args['type'] ?? ''));
        if ($type !== '' && !in_array($type, aida_PartnerAccess::TYPES, true)) {
            return aida_Commands::error('invalid_params', 'type must be one of ' . implode(', ', aida_PartnerAccess::TYPES) . '.');
        }
        $created = aida_utility_Query::normalizeDates($args, 'createdFrom', 'createdTo');
        if (isset($created['error'])) return aida_Commands::error('invalid_params', $created['error']);

        $classIds = array();
        foreach ($type === '' ? aida_PartnerAccess::TYPES : array($type) as $class) $classIds[] = cls::get($class)->getClassId();
        $query = doc_Containers::getQuery();
        $query->where(array("#folderId = '[#1#]' AND #visibleForPartners = 'yes' AND #state != 'rejected'", $scope->folderId));
        $query->where("#state != 'draft' OR #createdBy IN (" . implode(',', array_map('intval', $colleagues)) . ')');
        aida_utility_Query::whereFieldIn($query, 'docClass', $classIds);
        if (!core_Users::haveRole('powerPartner', $scope->userId)) {
            $threads = array();
            $tQuery = cls::get('colab_Threads')->getQuery(array('folderId' => $scope->folderId));
            $tQuery->show('id');
            while ($tRec = $tQuery->fetch()) $threads[] = (int) $tRec->id;
            if (!$threads) return array('documents' => array(), 'page' => 0, 'nextPage' => null);
            aida_utility_Query::whereFieldIn($query, 'threadId', $threads);
        } else {
            $query->EXT('threadVisible', 'doc_Threads', 'externalName=visibleForPartners,externalKey=threadId');
            $query->where("#threadVisible = 'yes'");
        }
        if ($created['createdFrom'] !== null) $query->where(array("#createdOn >= '[#1#] 00:00:00'", $created['createdFrom']));
        if ($created['createdTo'] !== null) $query->where(array("#createdOn <= '[#1#] 23:59:59'", $created['createdTo']));
        $search = trim((string) ($args['search'] ?? ''));
        if ($search !== '') aida_utility_Query::applySearch($search, $query);

        $page = max(0, $args['page'] ?? 0);
        $perPage = max(1, min(self::MAX_RESULTS, ($args['itemsPerPage'] ?? 0) ?: 10));
        $query->orderBy('#createdOn=DESC,#id=DESC');
        $query->startFrom($page * $perPage);
        $query->limit($perPage + 1);
        $recs = $query->fetchAll();
        $rows = array();
        foreach (array_slice($recs, 0, $perPage) as $rec) {
            $doc = doc_Containers::getDocument($rec->id);
            $rows[] = array('docHandle' => '#' . $doc->getHandle(), 'type' => $doc->getInstance()->className,
                'title' => aida_utility_Text::clean((string) ($doc->getDocumentRow()->title ?? '')), 'state' => $rec->state, 'createdOn' => $rec->createdOn);
        }

        return array('documents' => $rows, 'page' => $page, 'nextPage' => count($recs) > $perPage ? $page + 1 : null);
    }


    /**
     * Артикулите и количествата за нова оферта. Грешките се събират, преди да е създадено каквото и да е
     *
     * @param array    $products   productHandle, quantities
     * @param callable $getProduct хендъл => запис на артикул, който партньорът може да поръча, или null
     *
     * @return array rows: {product, quantity}; errors
     */
    protected static function getRows($products, $getProduct)
    {
        $rows = $errors = array();
        foreach (is_array($products) ? array_values($products) : array() as $i => $item) {
            $item = (array) $item;
            $handle = is_string($item['productHandle'] ?? null) ? trim($item['productHandle']) : '';
            $extra = array_diff(array_keys($item), array('productHandle', 'quantities'));
            $product = $extra || $handle === '' ? null : $getProduct($handle);
            $quantities = (array) ($item['quantities'] ?? array());
            if ($extra) {
                $errors[] = 'Not available here: ' . implode(', ', $extra) . '. A product has productHandle and quantities.';
            } elseif (!$product) {
                $errors[] = 'products[' . $i . ']: ' . aida_PartnerAccess::NO_DOCUMENT;
            } elseif (($product->canSell ?? null) !== 'yes' || ($product->state ?? null) !== 'active') {
                $errors[] = $handle . ' is not available for sale.';
            } elseif (!$quantities || array_filter($quantities, function ($quantity) { return !is_numeric($quantity) || $quantity <= 0; })) {
                $errors[] = $handle . ': quantities must be positive numbers.';
            } else {
                $quantities = array_unique(array_map('floatval', $quantities));
                sort($quantities);
                $moq = (float) cat_Products::getMoq($product->id);
                if ($moq && $quantities[0] < $moq) $errors[] = "{$handle}: the minimum order quantity is {$moq}.";
                foreach ($quantities as $quantity) $rows["{$product->id}|{$quantity}"] = (object) array('product' => $product, 'quantity' => $quantity);
            }
        }
        if (!$rows && !$errors) $errors[] = 'products must have at least one item with productHandle and quantities.';
        if (count($rows) > self::MAX_ROWS) $errors[] = 'A quotation has up to ' . self::MAX_ROWS . ' products and quantities.';

        return array('rows' => array_values($rows), 'errors' => $errors);
    }


    /**
     * Нова оферта с условията на клиента, от името на Аида и с инициатор партньора: създава я, добавя количествата и я издава
     *
     * @param array    $params
     * @param stdClass $scope
     * @param int      $aidaId
     * @param callable $getProduct виж getRows()
     *
     * @return array
     */
    public static function createQuotation($params, $scope, $aidaId, $getProduct)
    {
        $address = trim((string) ($params['deliveryAdress'] ?? ''));
        if ($address !== '' && !drdata_Address::parsePlace($address)) {
            return aida_Commands::error('invalid_params', 'deliveryAdress needs a country and a postal code. Nothing was created.', array('invalidParams' => array('deliveryAdress')));
        }
        $found = self::getRows($params['products'] ?? null, $getProduct);
        if ($found['errors']) return aida_Commands::error('invalid_params', implode(' ', $found['errors']) . ' Nothing was created.', array('invalidParams' => array('products')));

        $fields = array('requestedBy' => $scope->userId, 'reff' => mb_substr(trim((string) ($params['reff'] ?? '')), 0, 255) ?: null, 'deliveryAdress' => $address ?: null);
        // Офертата за изделие по поръчка е в нишката на артикула
        foreach ($found['rows'] as $row) {
            if (($row->product->isPublic ?? null) === 'yes') continue;
            $fields['originId'] = $row->product->containerId;
            break;
        }
        $Cover = doc_Folders::getCover($scope->folderId);
        $id = self::asAida($aidaId, function () use ($Cover, $fields) {
            $id = sales_Quotations::createNewDraft($Cover->getInstance()->getClassId(), $Cover->that, null, $fields);
            if ($id) sales_Quotations::logWrite('Създаване от Аида за партньор', $id);

            return $id;
        });
        $rec = $id ? sales_Quotations::fetch($id, '*', false) : null;
        if (!$rec) return aida_Commands::error('failed', 'The quotation was not created.');
        foreach ($found['rows'] as $row) sales_Quotations::addRow($rec->id, $row->product->id, $row->quantity);

        $error = self::activateQuotation($rec, $aidaId);
        if ($error) return $error;

        return array('document' => array('type' => 'sales_Quotations', 'id' => (int) $id, 'docHandle' => '#' . sales_Quotations::getHandle($id)));
    }


    /**
     * Издава офертата. Без цена на някой ред не се издава
     *
     * @return array|null грешката
     */
    protected static function activateQuotation($rec, $aidaId)
    {
        $query = sales_QuotationsDetails::getQuery();
        $query->where(array("#quotationId = '[#1#]'", $rec->id));
        $noPrice = aida_Commands::error('conflict', self::NO_PRICE, array('reason' => 'no_price'));
        foreach ($query->fetchAll() as $row) {
            $reason = self::getPriceProblem($row, $rec);
            if ($reason === null) continue;
            sales_Quotations::logWarning('Аида за партньори: без оферта, ' . $reason . ', артикул ' . $row->productId, $rec->id);

            return $noPrice;
        }

        $done = self::asAida($aidaId, function () use ($rec) {
            $newRec = (object) array('id' => $rec->id, 'state' => 'active');
            if (cls::get('sales_Quotations')->invoke('BeforeActivation', array($newRec)) === false) return false;
            $newRec->_isActivated = true;
            sales_Quotations::save($newRec, 'state,modifiedOn,modifiedBy,activatedOn,date');
            sales_Quotations::logWrite('Активиране от Аида за партньор', $rec->id);

            return true;
        });
        if (!$done) {
            sales_Quotations::logWarning('Аида за партньори: активирането е отказано', $rec->id);

            return $noPrice;
        }
        doc_Threads::doUpdateThread($rec->threadId);

        return null;
    }


    /**
     * Защо редът няма цена за партньор; null - има
     *
     * @return string|null
     */
    protected static function getPriceProblem($row, $rec)
    {
        $product = cat_Products::fetch($row->productId);
        if (!$product) return 'няма артикул';
        if (($product->isPublic ?? null) === 'no') {
            // Без рецепта или собствено изчисление системата връща записаната себестойност
            $Driver = cat_Products::getDriver($product->id);
            if (!$Driver || !$Driver->canAutoCalcPrimeCost($product->id)) return 'няма рецепта или изчисление';
            $listId = $rec->priceListId ?: price_ListToCustomers::getListForCustomer($rec->contragentClassId, $rec->contragentId, $rec->date);
            $deltas = price_ListToCustomers::getMinAndMaxDelta($rec->contragentClassId, $rec->contragentId, $listId);
            if (!$deltas->minDelta && !$deltas->maxDelta) return 'няма избрани надценки';
        }
        $check = clone $row;
        if (!isset($check->price)) sales_QuotationsDetails::calcLivePrice($check, $rec, true);

        return is_numeric($check->price ?? null) && $check->price > 0 ? null : 'няма цена';
    }


    /**
     * Активен продаваем стандартен артикул по хендъл или null
     */
    public static function getStandardProduct($handle)
    {
        $doc = aida_utility_Handles::findDocument(trim((string) $handle));
        $rec = is_object($doc) && $doc->getInstance() instanceof cat_Products ? cat_Products::fetch($doc->that) : null;

        return $rec && $rec->isPublic === 'yes' && $rec->state === 'active' && $rec->canSell === 'yes' ? $rec : null;
    }


    /**
     * Стандартните артикули, за които клиентът има цена. Самата цена се дава с оферта
     */
    public static function findProducts($args, $scope)
    {
        $name = trim((string) ($args['name'] ?? ''));
        if (mb_strlen($name) < 2) return aida_Commands::error('invalid_params', 'name must have at least 2 characters.');
        $limit = max(1, min(self::MAX_RESULTS, ($args['limit'] ?? 0) ?: 10));
        $Cover = doc_Folders::getCover($scope->folderId);
        $classId = $Cover->getInstance()->getClassId();
        $query = cat_Products::getQuery();
        $query->where("#isPublic = 'yes' AND #state = 'active' AND #canSell = 'yes'");
        aida_utility_Query::applySearch($name, $query);
        $query->orderBy('#id=DESC');
        // Част от намерените може да са без цена
        $query->limit($limit * 3);
        $res = array();
        while (count($res) < $limit && ($rec = $query->fetch())) {
            $price = cls::get('price_ListToCustomers')->getPriceInfo($classId, $Cover->that, $rec->id, null, 1, null, 1, 'no', null, false);
            if (empty($price->price) || $price->price <= 0) continue;
            $res[] = array('productHandle' => '#' . cat_Products::getHandle($rec->id), 'name' => aida_utility_Text::clean(cat_Products::getTitleById($rec->id)),
                'measure' => cat_UoM::getShortName($rec->measureId), 'minQuantity' => cat_Products::getMoq($rec->id) ?: null);
        }

        return array('products' => $res);
    }


    /** Документите са от Аида, както и останалите ѝ. Ролите на партньора не се променят */
    protected static function asAida($aidaId, $callback)
    {
        if ($aidaId <= 0) throw new RuntimeException('Aida is missing or inactive.');
        $sudo = core_Users::sudo($aidaId);
        try {
            return $callback();
        } finally {
            core_Users::exitSudo($sudo);
        }
    }
}
