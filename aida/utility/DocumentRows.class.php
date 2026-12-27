<?php


/**
 * Редовете на документ: видовете им, съществуващите и родните форми за добавяне и редакция, с правата на текущия потребител.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DocumentRows extends aida_utility_DocumentEdit
{
    /**
     * Параметър на варианта на ред "Създаване": нов нестандартен артикул с реда си (@see cat_plg_CreateProductFromDocument)
     */
    const CREATE_PRODUCT_PARAM = 'aiCreateProduct';


    /**
     * Знаци от версията на ред при редакция на няколко реда: моделът ги преписва за всеки ред
     */
    const ROW_VERSION_LENGTH = 12;


    /**
     * Симулира edit-формата на ДЕТАЙЛ (тънка обвивка над simulateManagedForm).
     *
     * masterKey полето е silent (core_Detail), а core_Manager::prepareEditForm_
     * прави input(null,'silent') ПРЕДИ core_Detail::prepareEditForm_ да очаква
     * $form->rec->{masterKey}. Затова инжектираме masterKey като контекст -
     * точно както thread/folder при документите. Евентуален silent дискриминатор
     * (напр. 'type') се подава в $params и също минава през Request.
     *
     * @param core_Detail $Detail
     * @param int         $masterId
     * @param array       $params
     *
     * @return array ['form' => core_Form] | ['error' => ..., 'reason' => ...]
     */
    public static function simulateDetailForm($Detail, $masterId, $params = array(), $Master = null)
    {
        $contextInject = self::detailMasterFields($Detail, $masterId, $Master);
        $modesToPush = array(self::AI_TOOL_DOC_FORM_MODE => true);

        return self::simulateManagedForm($Detail, $contextInject, $params, $modesToPush);
    }


    /**
     * Детайлите, към които могат да се добавят редове или чиито редове могат да се редактират
     *
     * @param string     $docHandle хендлър на документ, напр. #Sal123
     * @param array|null $rowsQuery виж collectDocDetailTypes()
     *
     * @return array [detailClass => title, masterKey, isMainDetail, variants, canAdd, rows, nextRowsAfterId] или грешка
     */
    public static function getDocDetailTypes($docHandle, $rowsQuery = null)
    {
        $resolved = aida_utility_Handles::getDocument($docHandle);
        if (isset($resolved->error)) {
            return array('error' => $resolved->error, 'reason' => $resolved->reason);
        }

        // Правата на редовете на Заявка са като на чернова (@see aida_utility_PendingEdit)
        return aida_utility_PendingEdit::run($resolved->mvc, $resolved->masterId, function () use ($resolved, $rowsQuery) {

            return self::collectDocDetailTypes($resolved->mvc, $resolved->masterId, $rowsQuery);
        }, array('error' => aida_utility_PendingEdit::BUSY_TEXT, 'reason' => 'busy'));
    }


    /**
     * Детайлите, към които изпълняващият потребител може да добавя редове
     *
     * @param core_Master $mvc
     * @param int         $masterId
     * @param array|null  $rowsQuery ['detailType' => ?string, 'afterId' => int]; null - без редовете
     *
     * @return array
     */
    protected static function collectDocDetailTypes($mvc, $masterId, $rowsQuery = null)
    {
        $mainDetail = !empty($mvc->mainDetail) ? trim((string) $mvc->mainDetail) : null;
        $detailClasses = array();

        // Основният детайл е първи, защото най-често това е редът, който трябва да се добави.
        if (!empty($mainDetail)) {
            $detailClasses[$mainDetail] = $mainDetail;
        }

        // Ключът е псевдонимът на детайла (Packagings=cat_products_Packagings), класът е стойността
        foreach (arr::make($mvc->details ?? array(), true) as $detailClass) {
            $detailClass = trim((string) $detailClass);
            if (strlen($detailClass)) {
                $detailClasses[$detailClass] = $detailClass;
            }
        }

        $res = array();
        foreach ($detailClasses as $detailClass) {
            if (!cls::load($detailClass, true)) {
                continue;
            }

            $Detail = cls::get($detailClass);
            if (!is_object($Detail) || empty($Detail->masterKey)) {
                continue;
            }
            if (!is_string($Detail->masterKey) || !strlen($Detail->masterKey)) {
                continue;
            }
            if (!self::isDetailForMaster($Detail, $masterId, $mvc)) {
                continue;
            }

            $variants = self::getDetailCreateVariants($Detail, $masterId);
            $allowedVariants = array();
            foreach ($variants as $variantKey => $variant) {
                $addRec = self::getDetailVariantAddRec($Detail, $masterId, $variant['params'], $mvc);
                if ($Detail->haveRightFor('add', $addRec)) {
                    $allowedVariants[$variantKey] = $variant;
                }
            }

            // Бутонът "Създаване": артикулът и редът му в една форма
            if (self::canCreateProductInDetail($Detail, $masterId)) {
                $createTitle = aida_utility_Text::clean(tr('Създаване на нов нестандартен артикул'));
                $createVariants = array('createProduct' => array(
                    'title'  => $createTitle,
                    'params' => array(self::CREATE_PRODUCT_PARAM => 'yes'),
                ));

                // Офертите имат "Създаване" и в опционалните: първият вариант е подразбиращият се на формата
                foreach (array_slice($allowedVariants, 1, null, true) as $variantKey => $variant) {
                    if (empty($variant['params'])) continue;
                    $createVariants["createProduct_{$variantKey}"] = array(
                        'title'  => $createTitle . ': ' . $variant['title'],
                        'params' => $variant['params'] + array(self::CREATE_PRODUCT_PARAM => 'yes'),
                    );
                }
                $allowedVariants += $createVariants;
            }

            // Без добавяне редовете може да са само за редакция (напр. на кредитно известие)
            $canAdd = countR($allowedVariants) > 0;
            if (!$canAdd && (!is_array($rowsQuery) || !self::hasEditableDetailRow($Detail, $masterId, $mvc))) {
                continue;
            }

            $title = $Detail->singleTitle ?? ($Detail->title ?? $detailClass);
            $res[$detailClass] = array(
                'title'        => aida_utility_Text::clean(tr($title)),
                'masterKey'    => $Detail->masterKey,
                'isMainDetail' => ($mainDetail === $detailClass),
                'variants'     => $allowedVariants,
            );
            if (!$canAdd) {
                $res[$detailClass]['canAdd'] = false;
            }
            if (is_array($rowsQuery) && (empty($rowsQuery['detailType']) || $rowsQuery['detailType'] === $detailClass)) {
                $res[$detailClass] += self::listDetailRows($Detail, $masterId, $mvc, (int) ($rowsQuery['afterId'] ?? 0));
            }
        }

        return $res;
    }


    /**
     * Дали поне един ред на детайла може да се редактира от текущия потребител
     *
     * @param core_Detail $Detail
     * @param int         $masterId
     * @param core_Master $Master
     *
     * @return bool
     */
    protected static function hasEditableDetailRow($Detail, $masterId, $Master)
    {
        $query = $Detail->getQuery();
        foreach (self::detailMasterFields($Detail, $masterId, $Master) as $field => $value) {
            $query->where(array("#{$field} = [#1#]", $value));
        }
        $query->limit(1);
        $dRec = $query->fetch();

        return is_object($dRec) && $Detail->haveRightFor('edit', $dRec);
    }


    /**
     * Съществуващите редове на детайла с id-тата им за редакция и изтриване
     *
     * @param core_Detail $Detail
     * @param int         $masterId
     * @param core_Master $Master
     * @param int         $afterId  продължение след този ред
     *
     * @return array
     */
    protected static function listDetailRows($Detail, $masterId, $Master, $afterId = 0)
    {
        $limit = 100;
        $query = $Detail->getQuery();
        foreach (self::detailMasterFields($Detail, $masterId, $Master) as $field => $value) {
            $query->where(array("#{$field} = [#1#]", $value));
        }
        if ($afterId > 0) {
            $query->where(array("#id > [#1#]", $afterId));
        }
        $query->orderBy('id', 'ASC');
        $query->limit($limit + 1);

        $rows = array();
        $Products = cls::get('cat_Products');
        $qtyField = $Detail->getField('packQuantity', false) ? 'packQuantity' : 'quantity';
        while ($dRec = $query->fetch()) {
            $row = array('id' => (int) $dRec->id);
            if (!empty($dRec->productId)) {
                $row['product'] = '#' . $Products->getHandle($dRec->productId);
            }
            if (isset($dRec->{$qtyField})) {
                $row['quantity'] = (float) $dRec->{$qtyField};
            }
            $rows[] = $row;
        }

        $res = array('rows' => array_slice($rows, 0, $limit));
        if (countR($rows) > $limit) {
            $res['nextRowsAfterId'] = $rows[$limit - 1]['id'];
        }

        return $res;
    }


    /**
     * Връща нормализираните варианти за добавяне на детайл.
     *
     * Детайл класът вече има стандартен getCreateVariants($masterId) в базовия
     * клас. Той трябва винаги да върне поне един вариант. Тук само нормализираме
     * структурата: title + params за всеки variant.
     *
     * @param core_Detail $Detail
     * @param int         $masterId
     *
     * @return array [variantKey => ['title' => string, 'params' => array]]
     */
    protected static function getDetailCreateVariants($Detail, $masterId)
    {
        $defaultTitle = !empty($Detail->singleTitle)
            ? tr($Detail->singleTitle)
            : tr('Add row');

        try {
            $variants = $Detail->getCreateVariants($masterId);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $variants = array();
        }

        if (!is_array($variants) || !countR($variants)) {
            $variants = array(
                'default' => array(
                    'title'  => $defaultTitle,
                    'params' => array(),
                ),
            );
        }

        $res = array();
        foreach ($variants as $vKey => $variant) {
            $vKey = strlen((string) $vKey) ? (string) $vKey : 'default';

            if (!is_array($variant)) {
                $variant = array('title' => $variant, 'params' => array());
            }

            $title = isset($variant['title']) && strlen((string) $variant['title'])
                ? $variant['title']
                : $defaultTitle;

            $params = isset($variant['params']) ? $variant['params'] : array();
            if (!is_array($params)) {
                $params = arr::make($params, true);
            }

            $res[$vKey] = array(
                'title'  => aida_utility_Text::clean(tr($title)),
                'params' => $params,
            );
        }

        return $res;
    }


    /**
     * Допълва params с липсващите параметри на варианта, който те посочват.
     * При прогрес с няколко разрешени варианта формата изисква избор на вид преди подготовката.
     *
     * @param array $variants [variantKey => ['title' => string, 'params' => array]]
     * @param array $params
     * @param string|null $detailType
     *
     * @return array ['params' => array] или ['error' => string, 'reason' => string]
     */
    protected static function completeVariantParams($variants, $params, $detailType = null)
    {
        $matches = array();
        $touched = false;
        foreach ((array) $variants as $vKey => $variant) {
            $vParams = (array) ($variant['params'] ?? array());
            $common = array_intersect_key($vParams, $params);
            if (!countR($common)) continue;

            $touched = true;
            $fits = true;
            foreach ($common as $name => $value) {
                if ((string) $params[$name] !== (string) $value) {
                    $fits = false;
                    break;
                }
            }
            if ($fits) {
                $matches[$vKey] = $vParams;
            }
        }

        if (!$touched) {
            if ($detailType === 'planning_ProductionTaskDetails' && countR($variants) > 1) {
                $hint = self::missingVariantHint($variants, $params);
                if ($hint !== '') return self::schemaErr($hint, 'variant_required');
            }
            // Единственият вариант е единственият бутон за добавяне: видът му се подразбира
            $only = (countR($variants) == 1) ? (array) (reset($variants)['params'] ?? array()) : array();

            return array('params' => $params + $only);
        }
        if (countR($matches) > 1) {
            $narrowed = self::narrowVariantMatches($matches, $params);
            if (countR($narrowed) == 1) {
                $matches = $narrowed;
            }
        }
        if (countR($matches) == 1) {
            return array('params' => $params + reset($matches));
        }

        $list = array();
        foreach ((array) $variants as $vKey => $variant) {
            $list[] = "{$vKey}: " . json_encode((array) ($variant['params'] ?? array()));
        }
        $reason = countR($matches) ? 'ambiguous_variant' : 'variant_mismatch';
        $error = (countR($matches) ? 'The params fit several variants' : 'The params fit no variant')
            . '; pass all params of one variant: ' . implode('; ', $list);

        return array('error' => $error, 'reason' => $reason);
    }


    /**
     * Стеснява няколко съвпаднали варианта до най-точния
     *
     * Вариантите на "Създаване" се избират само с aiCreateProduct; после печели вариантът,
     * чиито параметри са подадени изцяло и съвпадат в най-много полета.
     *
     * @param array $matches [variantKey => params]
     * @param array $params
     *
     * @return array
     */
    protected static function narrowVariantMatches($matches, $params)
    {
        $createProduct = (($params[self::CREATE_PRODUCT_PARAM] ?? null) === 'yes');
        $matches = array_filter($matches, function ($vParams) use ($createProduct) {
            return isset($vParams[self::CREATE_PRODUCT_PARAM]) === $createProduct;
        });

        $complete = array_filter($matches, function ($vParams) use ($params) {
            return !countR(array_diff_key($vParams, $params));
        });
        if (countR($complete)) {
            $matches = $complete;
        }

        $best = array();
        $max = 0;
        foreach ($matches as $vKey => $vParams) {
            $common = countR(array_intersect_key($vParams, $params));
            if ($common > $max) {
                $best = array();
                $max = $common;
            }
            if ($common == $max) {
                $best[$vKey] = $vParams;
            }
        }

        return $best;
    }


    /**
     * Указание кой вариант да се избере, когато формата не се подготвя, а params не посочват нито един
     *
     * Вариантите са отделните бутони за добавяне (напр. Прогрес/Влагане/Отпадък): без параметрите на
     * някой от тях формата няма вид на реда и native кодът ѝ може да се провали без ясна причина.
     *
     * @param array $variants [variantKey => ['title' => string, 'params' => array]]
     * @param array $params   както са подадени, преди допълването с варианта
     *
     * @return string празно, когато вариант е посочен или няма няколко за избор
     */
    protected static function missingVariantHint($variants, $params)
    {
        $list = array();
        foreach ((array) $variants as $vKey => $variant) {
            $vParams = (array) ($variant['params'] ?? array());
            if (!countR($vParams)) continue;
            if (countR(array_intersect_key($vParams, (array) $params))) return '';
            $title = trim((string) ($variant['title'] ?? ''));
            $list[] = "{$vKey}" . ($title !== '' ? " ({$title})" : '') . ': ' . json_encode($vParams, JSON_UNESCAPED_UNICODE);
        }
        if (countR($list) < 2) return '';

        return 'This detail is added in one of several variants and none was chosen. Pass all params of one variant: ' . implode('; ', $list);
    }


    /**
     * Дали потребителят вижда бутона "Създаване" (нов нестандартен артикул) в детайла
     *
     * @param core_Detail $Detail
     * @param int         $masterId
     *
     * @return bool
     */
    protected static function canCreateProductInDetail($Detail, $masterId)
    {
        if (!$Detail->hasPlugin('cat_plg_CreateProductFromDocument')) {
            return false;
        }

        try {
            return (bool) $Detail->haveRightFor('createproduct', (object) array($Detail->masterKey => $masterId));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return false;
        }
    }


    /**
     * Подготовка на формата на бутона "Създаване" вместо стандартната на детайла
     *
     * @param int $masterId
     *
     * @return callable
     */
    protected static function createProductPrepareCb($masterId)
    {
        return function ($mvc, $data) use ($masterId) {
            // Формата изчислява цената преди да има productId, както при бутона „Създаване“.
            Request::push(array('Act' => 'CreateProduct'));
            $masterRec = $mvc->Master->fetch($masterId);
            expect(is_object($masterRec));
            $data->form = cat_plg_CreateProductFromDocument::prepareCreateProductForm($mvc, $masterRec)->form;
        };
    }


    /**
     * Създава add-rec за проверка на права върху конкретен variant.
     *
     * @param core_Detail $Detail
     * @param int         $masterId
     * @param array       $variantParams
     *
     * @return stdClass
     */
    protected static function getDetailVariantAddRec($Detail, $masterId, $variantParams = array(), $Master = null)
    {
        $addRec = (object) self::detailMasterFields($Detail, $masterId, $Master);
        foreach ((array) $variantParams as $pName => $pVal) {
            $addRec->{$pName} = $pVal;
        }

        return $addRec;
    }


    /**
     * Полетата, които вързват ред на детайла към мастъра
     *
     * Детайл на различни видове документи (обща отстъпка, отговорно пазене) пази и класа на документа.
     *
     * @param core_Detail      $Detail
     * @param int              $masterId
     * @param core_Master|null $Master
     *
     * @return array
     */
    protected static function detailMasterFields($Detail, $masterId, $Master = null)
    {
        $fields = array($Detail->masterKey => $masterId);
        if (is_object($Master) && $Detail->masterKey == 'documentId' && isset($Detail->fields['documentClassId'])) {
            $fields['documentClassId'] = $Master->getClassId();
        }

        return $fields;
    }


    /**
     * Проверява действителния мастър, включително при общите документни детайли.
     * Декларираните в $details изгледи могат да показват и редове на друг модел.
     *
     * @param core_Detail $Detail
     * @param int         $masterId
     * @param core_Master $Master
     *
     * @return bool
     */
    protected static function isDetailForMaster($Detail, $masterId, $Master)
    {
        if (!($Detail instanceof core_Detail)) {
            return false;
        }
        $rec = (object) self::detailMasterFields($Detail, $masterId, $Master);
        $actualMaster = $Detail->getMasterMvc($rec);

        return is_object($actualMaster) && cls::getClassName($actualMaster) === cls::getClassName($Master);
    }


    /**
     * Построява схема на полетата за добавяне на ДЕТАЙЛ ред към документ.
     *
     * Преизползва същата инфраструктура като buildDocCreateSchema
     * (simulateForm/buildFieldsSchema/describeField), понеже core_Detail
     * наследява core_Manager. Разликата е само в контекста: вместо thread/folder
     * се инжектира masterKey => masterId (виж simulateDetailForm).
     *
     * @param string $docHandle   хендлър на мастър документа (напр. #Sal1200)
     * @param string $detailType  PHP клас на детайла
     * @param array  $params      попълнени стойности; ВКЛ. евентуален silent
     *                            дискриминатор (напр. 'type' => 'service'), който
     *                            определя кой "вариант" на детайла се добавя
     *
     * @return array
     */
    public static function getDocDetailCreateSchema($docHandle, $detailType, $params = array())
    {
        $resolved = aida_utility_Handles::getDocument($docHandle);
        if (isset($resolved->error)) {
            return self::schemaErr($resolved->error, $resolved->reason ?? 'invalid_master');
        }

        // Формата и правата на ред на Заявка са като на чернова (@see aida_utility_PendingEdit)
        return aida_utility_PendingEdit::run($resolved->mvc, $resolved->masterId, function () use ($docHandle, $detailType, $params) {

            return self::prepareDocDetailCreateSchema($docHandle, $detailType, $params);
        }, self::schemaErr(aida_utility_PendingEdit::BUSY_TEXT, 'busy'));
    }


    /**
     * getDocDetailCreateSchema() след отварянето на Заявката
     */
    protected static function prepareDocDetailCreateSchema($docHandle, $detailType, $params = array())
    {
        $docHandle  = trim((string) $docHandle);
        $detailType = trim((string) $detailType);
        $params     = (array) $params;

        if (!strlen($detailType)) {
            return self::schemaErr('Missing parameter "detailType"', 'no_detail_type');
        }

        // 1) Резолвинг + права върху мастъра.
        $resolved = aida_utility_Handles::getDocument($docHandle);
        if (isset($resolved->error)) {
            return self::schemaErr($resolved->error, $resolved->reason ?? 'invalid_master');
        }
        $masterId  = $resolved->masterId;
        $masterMvc = $resolved->mvc;

        // 2) Детайлът трябва да е сред достъпните за този документ (новия туул).
        $allowed = self::getDocDetailTypes($docHandle);
        if (isset($allowed['error'])) {
            return self::schemaErr($allowed['error'], $allowed['reason'] ?? 'detail_lookup_failed');
        }
        if (!isset($allowed[$detailType])) {
            return self::schemaErr("Detail '{$detailType}' cannot be added to this document: in its current state the executing user has no add action for it. " . aida_Commands::name('documents.getRowTypes') . ' lists what can be added', 'detail_not_allowed');
        }
        $variants = $allowed[$detailType]['variants'] ?? array();
        $variantRes = self::completeVariantParams($variants, $params, $detailType);
        $masterHandle = (strpos($docHandle, '#') === 0) ? $docHandle : ('#' . $docHandle);
        $errorContext = array('detailType' => $detailType, 'singleTitle' => $allowed[$detailType]['title'],
            'masterHandle' => $masterHandle, 'masterType' => $masterMvc->className, 'canCreate' => false);
        if (isset($variantRes['error'])) {
            return $variantRes['reason'] === 'variant_required' ? $errorContext + $variantRes : $variantRes;
        }
        $params = $variantRes['params'];
        $createProduct = (($params[self::CREATE_PRODUCT_PARAM] ?? null) === 'yes');
        unset($params[self::CREATE_PRODUCT_PARAM]);

        // 3) Зареждане и валидиране на детайл класа.
        if (!cls::load($detailType, true)) {
            return self::schemaErr("Unknown detail class: {$detailType}", 'invalid_detail_type');
        }
        $Detail = cls::get($detailType);
        if (!($Detail instanceof core_Detail) || empty($Detail->masterKey)) {
            return self::schemaErr("Class {$detailType} is not a detail (missing masterKey)", 'not_a_detail');
        }
        if (!is_string($Detail->masterKey) || !strlen($Detail->masterKey)) {
            return self::schemaErr("Class {$detailType} has a composite masterKey - unsupported", 'unsupported_master_key');
        }

        // Същата нормализация на keylist параметри като в createDocDetail().
        $params = self::normalizeKeylistParams($Detail, $params);

        // 4) Симулиране на формата за добавяне на детайл (с евентуалния дискриминатор).
        if ($createProduct) {
            $sim = self::simulateManagedForm($Detail, self::detailMasterFields($Detail, $masterId), $params,
                array(self::AI_TOOL_DOC_FORM_MODE => true), self::createProductPrepareCb($masterId));
        } else {
            $sim = self::simulateDetailForm($Detail, $masterId, $params, $masterMvc);
        }
        if (isset($sim['error'])) {
            $variantHint = self::missingVariantHint($variants, $params);
            return $errorContext + array(
                // Без избран вариант грешката на формата не казва какво липсва
                'error'        => $variantHint !== '' ? "{$variantHint}. Without one the form failed: {$sim['error']}" : $sim['error'],
                'reason'       => $variantHint !== '' ? 'variant_required' : ($sim['reason'] ?? 'unknown'),
            );
        }
        $form = $sim['form'];

        // 5) Права за добавяне (form->rec вече има masterKey попълнен).
        $reason = null;
        if ($createProduct) {
            $canCreate = self::canCreateProductInDetail($Detail, $masterId);
            $reason = $canCreate ? null : 'no_add_rights';
        } else {
            $canCreate = self::schemaCanCreate($Detail, $form->rec, $reason);
        }

        // 6) prepareEditTitle - детайлът иска masterMvc/masterId; държим евентуалните
        //    Mode-флагове активни докато материализираме опциите (както при документа).
        $modeStackDepth = countR(core_Mode::$stack);
        try {
            try {
                Mode::push(self::AI_TOOL_DOC_FORM_MODE, true);
                $titleData = new stdClass();
                $titleData->form      = $form;
                $titleData->action    = 'manage';
                $titleData->singleTitle = $Detail->singleTitle ?? null; // както в core_Detail::prepareEditForm_()
                $titleData->masterMvc = $masterMvc;
                $titleData->masterId  = $masterId;
                $titleData->masterKey = $Detail->masterKey;
                $Detail->prepareEditTitle($titleData);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // Заглавието/флаговете не са критични - продължаваме без стеснение.
            }

            // 7) Схема на видимите полета (masterKey е hidden -> сам отпада).
            // Токените за опциите трябва да пресъздават същата форма за нов артикул
            $tokenParams = $createProduct ? $params + array(self::CREATE_PRODUCT_PARAM => 'yes') : $params;
            $fieldsSchema = self::buildFieldsSchema($Detail, $form, $detailType, $masterHandle, $tokenParams);

        } finally {
            while (countR(core_Mode::$stack) > $modeStackDepth) Mode::pop();
        }

        $hasRefreshTriggers = false;
        foreach ($fieldsSchema['fields'] as $f) {
            if (!empty($f['refreshesSchema'])) {
                $hasRefreshTriggers = true;
                break;
            }
        }

        $result = array(
            'detailType'         => $detailType,
            'singleTitle'        => tr($Detail->singleTitle),
            'action'             => 'manage',
            'masterHandle'       => $masterHandle,
            'masterType'         => $masterMvc->className,
            'canCreate'          => $canCreate,
            'hasRefreshTriggers' => $hasRefreshTriggers,
            'providedParams'     => array_keys($params),
            'fields'             => $fieldsSchema['fields'],
        );
        if ($createProduct) {
            $result['variant'] = 'createProduct';
            $result['note'] = 'One form makes the new product and its row: pass these fields with ' . self::CREATE_PRODUCT_PARAM . '="yes" to ' . aida_Commands::name('documents.addRow') . '.';
        }
        $parameterErrors = self::collectNonWritableProvidedParams($form, $params, $Detail);
        if ($parameterErrors) $result['parameterErrors'] = $parameterErrors;

        if (!$canCreate) {
            $result['reason'] = $reason;
            if ($reasonDetail = self::schemaNoRightsDetail($Detail, $form->rec, $reason)) {
                $result['reasonDetail'] = $reasonDetail;
            }
        }

        return $result;
    }


    /**
     * Ред от документ по хендъл, клас на детайла и id: детайлът е деклариран в мастъра и
     * редът е негов. Правата върху реда се проверяват от викащия.
     *
     * @param string $docHandle
     * @param string $detailType
     * @param int    $detailId
     *
     * @return object {resolved, Detail, rec, detailType, detailId, masterHandle} | {error}
     */
    protected static function resolveDocDetailRow($docHandle, $detailType, $detailId)
    {
        $docHandle  = trim((string) $docHandle);
        $detailType = trim((string) $detailType);
        $detailId   = (int) $detailId;

        // 1) Резолвинг на мастър документа
        $resolved = aida_utility_Handles::getDocument($docHandle);
        if (isset($resolved->error)) {
            return (object) array('error' => $resolved->error, 'reason' => $resolved->reason ?? 'invalid_master');
        }
        $masterId     = $resolved->masterId;
        $masterHandle = (strpos($docHandle, '#') === 0) ? $docHandle : ('#' . $docHandle);

        // 2) Зареждане и валидиране на детайл класа
        if (!cls::load($detailType, true)) {
            return (object) array('error' => "unknown detail class: {$detailType}.", 'reason' => 'invalid_detail_type');
        }
        $Detail = cls::get($detailType);
        if (!($Detail instanceof core_Detail) || empty($Detail->masterKey) || !is_string($Detail->masterKey)) {
            return (object) array('error' => "class {$detailType} is not a detail or is missing masterKey.", 'reason' => 'not_a_detail');
        }

        // 3) Детайл класът трябва да е деклариран в $details на мастъра.
        //    Не ползваме getDocDetailTypes() — тя филтрира по права за ДОБАВЯНЕ,
        //    което би изключило детайли на активирани/затворени документи.
        $masterMvc    = $resolved->mvc;
        $declaredDetails = array();
        if (!empty($masterMvc->mainDetail)) {
            $declaredDetails[trim($masterMvc->mainDetail)] = true;
        }
        foreach (arr::make($masterMvc->details ?? array(), true) as $cls) {
            $declaredDetails[trim((string) $cls)] = true;
        }
        if (!isset($declaredDetails[$detailType]) || !self::isDetailForMaster($Detail, $masterId, $masterMvc)) {
            return (object) array('error' => "detail '{$detailType}' is not linked to document {$masterHandle}.", 'reason' => 'detail_not_linked');
        }

        // 4) Ред с този id трябва да съществува
        $rec = $Detail->fetch($detailId, '*', false);
        if (empty($rec)) {
            return (object) array('error' => "no row with id {$detailId} in {$detailType}.", 'reason' => 'missing_row');
        }

        // 5) Редът трябва да принадлежи точно на мастъра (защита срещу подмяна на id)
        $masterKey = $Detail->masterKey;
        $classMismatch = isset($Detail->fields['documentClassId']) && $masterKey == 'documentId'
            && (int) ($rec->documentClassId ?? 0) !== (int) $masterMvc->getClassId();
        if ((int) $rec->{$masterKey} !== (int) $masterId || $classMismatch) {
            return (object) array('error' => "row {$detailId} does not belong to document {$masterHandle}.", 'reason' => 'missing_row');
        }

        return (object) array('resolved' => $resolved, 'Detail' => $Detail, 'rec' => $rec, 'detailType' => $detailType,
            'detailId' => $detailId, 'masterHandle' => $masterHandle);
    }


    /** Положителен идентификатор на ред без загуба на цифри при преобразуването или 0 при грешка. */
    protected static function deletionRowId($value)
    {
        if (is_string($value)) {
            $digits = ltrim(trim($value), '0');
            $id = (int) $digits;

            return $id > 0 && (string) $id === $digits ? $id : 0;
        }
        if (!is_int($value) && !is_float($value)) return 0;
        $id = (int) $value;

        return $id > 0 && $id == $value ? $id : 0;
    }


    /**
     * Схема на формата за редакция на ред от документ: записаните стойности и expectedVersion,
     * в същия формат като getDocDetailCreateSchema()
     *
     * @param string $docHandle
     * @param string $detailType
     * @param int    $detailId
     * @param array  $params     променените стойности (за refresh-пасове)
     * @param array|null $fields  само тези полета от формата; null - всички
     *
     * @return array
     */
    public static function getDocDetailEditSchema($docHandle, $detailType, $detailId, $params = array(), $fields = null)
    {
        $row = self::resolveDocDetailRow($docHandle, $detailType, $detailId);
        if (isset($row->error)) {
            return self::schemaErr($row->error, $row->reason ?? 'invalid_row');
        }
        $resolved = $row->resolved;

        // Ред на Заявка се редактира като в чернова (@see aida_utility_PendingEdit)
        return aida_utility_PendingEdit::run($resolved->mvc, $resolved->masterId, function () use ($row, $params, $fields) {
            $Detail = $row->Detail;
            $replace = aida_utility_ReplaceProducts::describe($Detail, $row->rec);
            if (!$Detail->haveRightFor('edit', $row->rec)) {
                if ($replace) {
                    return array('detailType' => $row->detailType, 'detailId' => $row->detailId, 'masterHandle' => $row->masterHandle,
                        'canEdit' => false, 'expectedVersion' => self::editVersion($row->rec), 'replace' => $replace);
                }

                return self::schemaErr("You do not have rights to edit row {$row->detailId} of {$row->masterHandle}.", 'no_rights');
            }
            $params = self::normalizeKeylistParams($Detail, (array) $params);
            $sim = self::simulateDocForm($Detail, self::detailEditContext($row), $params);
            if (isset($sim['error'])) {
                return array('detailType' => $row->detailType, 'detailId' => $row->detailId, 'canEdit' => false,
                    'error' => $sim['error'], 'reason' => $sim['reason'] ?? 'unknown');
            }
            $form = $sim['form'];
            $parameterErrors = self::collectNonEditableParams($form, $params, $Detail);
            $unknownFields = '';
            if ($fields !== null) {
                if (!is_array($fields) || !$fields) return self::schemaErr('fields must be a non-empty list of field names.', 'invalid_params');
                $unknownFields = self::dropMissingFields($fields, self::getFormInputFields($form));
                if (isset($unknownFields['error'])) return $unknownFields;
                $form = clone $form;
                $form->showFields = array_combine($fields, $fields);
            }
            $fieldsSchema = self::buildTitledFieldsSchema($Detail, $form, $row->detailType, $row->masterHandle, $params);
            if ($fields !== null) $fieldsSchema['fields'] = array_intersect_key($fieldsSchema['fields'], array_flip($fields));

            $result = array(
                'detailType'         => $row->detailType,
                'detailId'           => $row->detailId,
                'masterHandle'       => $row->masterHandle,
                'singleTitle'        => tr($Detail->singleTitle ?? ''),
                'action'             => 'edit',
                'canEdit'            => true,
                'expectedVersion'    => self::editVersion($row->rec),
                'hasRefreshTriggers' => $fieldsSchema['hasRefreshTriggers'],
                'providedParams'     => array_keys($params),
                'fields'             => $fieldsSchema['fields'],
            );
            if ($parameterErrors) {
                $result['parameterErrors'] = $parameterErrors;
            }
            if (!empty($unknownFields)) {
                $result['unknownFields'] = $unknownFields;
            }
            if ($replace) {
                $result['replace'] = $replace;
            }

            return $result;
        }, self::schemaErr(aida_utility_PendingEdit::BUSY_TEXT, 'busy'));
    }


    /**
     * Формата за редакция на ред (detailId) или на няколко реда наведнъж (detailIds и fields)
     *
     * @param array $args docHandle, detailType, detailId, detailIds, params, fields
     *
     * @return array
     */
    public static function getRowEditForm($args)
    {
        $fields = $args['fields'] ?? null;
        $params = $args['params'] ?? array();
        if (empty($args['detailIds'])) return self::getDocDetailEditSchema($args['docHandle'], $args['detailType'], $args['detailId'] ?? 0, $params, $fields);

        if (!empty($args['detailId']) || $params || count($args['detailIds']) > 100) {
            return self::schemaErr('Pass either detailId or a list of up to 100 detailIds with fields, without params.', 'invalid_params');
        }

        return self::getDocDetailEditSchemas($args['docHandle'], $args['detailType'], $args['detailIds'], $fields);
    }


    /**
     * Схемите за редакция на няколко реда наведнъж: поисканите полета и версията на всеки ред
     *
     * @param string $docHandle
     * @param string $detailType
     * @param array  $detailIds
     * @param array  $fields     имената на полетата
     *
     * @return array
     */
    public static function getDocDetailEditSchemas($docHandle, $detailType, $detailIds, $fields)
    {
        if (!is_array($fields) || !$fields) {
            return self::schemaErr('detailIds needs fields: the names of the fields to change.', 'invalid_params');
        }
        $ids = array_unique(array_map(array(get_called_class(), 'deletionRowId'), $detailIds));
        if (!$ids || in_array(0, $ids, true)) {
            return self::schemaErr('detailIds must be a list of positive integers.', 'invalid_params');
        }
        $first = self::resolveDocDetailRow($docHandle, $detailType, reset($ids));
        if (isset($first->error)) {
            return self::schemaErr($first->error, $first->reason ?? 'invalid_row');
        }

        return aida_utility_PendingEdit::run($first->resolved->mvc, $first->resolved->masterId, function () use ($first, $docHandle, $detailType, $ids, $fields) {
            $rows = array();
            foreach ($ids as $id) {
                $schema = self::getDocDetailEditSchema($docHandle, $detailType, $id, array(), $fields);
                $row = array('detailId' => $id);
                if (isset($schema['expectedVersion'])) {
                    $row['expectedVersion'] = substr($schema['expectedVersion'], 0, self::ROW_VERSION_LENGTH);
                }
                $rows[] = $row + array_intersect_key($schema, array_flip(array('canEdit', 'error', 'reason', 'unknownFields', 'fields')));
            }

            return array('detailType' => $first->detailType, 'masterHandle' => $first->masterHandle, 'action' => 'edit', 'rows' => $rows);
        }, self::schemaErr(aida_utility_PendingEdit::BUSY_TEXT, 'busy'));
    }


    /**
     * Контекст на формата за редакция на ред: зарежда се по id, мастърът идва от записа
     *
     * @param object $row от resolveDocDetailRow()
     *
     * @return stdClass
     */
    protected static function detailEditContext($row)
    {
        return (object) array('recId' => (int) $row->detailId, 'formMode' => 'edit', 'submitCmd' => 'save');
    }
}
