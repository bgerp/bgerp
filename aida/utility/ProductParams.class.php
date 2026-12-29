<?php


/**
 * Параметрите на артикул (cat_products_Params), на производствените му операции и пробно смятане на формула,
 * с правата на текущия потребител, и записът им със стойности, разбрани от типа на параметъра като във формата.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ProductParams
{
    /** Над толкова параметри за добавяне списъкът се дава само при търсене */
    const ADDABLE_LIST_LIMIT = 40;


    /** Най-много параметри в един пакетен запис */
    const MAX_BATCH_PARAMS = 50;


    /** Времето за пакетен запис, когато не е зададено отвън */
    const BATCH_SECONDS = 180;


    /**
     * Параметрите на артикула и тези, които могат да му се добавят; с calc - само смятане на формула
     *
     * @param array $params docHandle, search, calc (expression или paramId, values)
     *
     * @return array
     */
    public static function get($params)
    {
        if (!empty($params['calc'])) {
            return self::calc(array('docHandle' => $params['docHandle'] ?? null) + (array) $params['calc']);
        }

        $resolved = aida_utility_Handles::getDocument($params['docHandle'] ?? null);
        if (!isset($resolved->error) && ($resolved->mvc instanceof planning_Tasks || $resolved->mvc instanceof planning_Jobs)) {
            return self::getTaskParams($resolved, !empty($params['onlyDifferences']));
        }

        $product = self::productFromResolved($resolved);
        if (isset($product['error'])) {
            return $product;
        }

        $classId = cat_Products::getClassId();
        $search = trim((string) ($params['search'] ?? ''));

        // При търсене се връщат само параметрите за добавяне - собствените са вече прочетени
        $rows = array();
        $query = cat_products_Params::getQuery();
        $query->where(array("#classId = [#1#] AND #productId = [#2#]", $classId, $product['id']));
        while ($search === '' && ($rec = $query->fetch())) {
            $pRec = cat_Params::fetch($rec->paramId, 'id,name,suffix,group,driverClass,roles,showInPublicDocuments,showInTasks');
            if (!is_object($pRec)) {
                continue;
            }
            $row = array(
                'paramId' => (int) $rec->paramId,
                'name' => $pRec->name,
                'suffix' => $pRec->suffix ?: null,
                'type' => self::typeName($pRec),
                'value' => self::inputValue($pRec, $rec->paramValue),
                'valueText' => self::verbalValue($pRec, $classId, $product['id'], $rec->paramValue),
                'canEdit' => (bool) cat_products_Params::haveRightFor('edit', $rec),
            );
            $row += self::describeDefinition($pRec, $rec, $row['valueText']);
            $rows[] = $row;
        }

        $addable = array();
        $addableCount = 0;
        if (cat_products_Params::haveRightFor('add', (object) array('classId' => $classId, 'productId' => $product['id']))) {
            foreach (cat_products_Params::getRemainingOptions($classId, $product['id']) as $paramId => $title) {
                if (!is_scalar($title)) {
                    continue;
                }
                $pRec = cat_Params::fetch($paramId, 'name,suffix,group,driverClass');
                if (!is_object($pRec)) {
                    continue;
                }
                $addableCount++;

                // Търси се в записаното име, мярка, група и тип и в превода им на текущия език и на английски
                $typeName = (string) self::typeName($pRec);
                $typeTitle = self::typeTitle($typeName);
                $haystack = aida_utility_Text::plain($title) . ' ' . $pRec->name . ' ' . ($pRec->suffix ?? '') . ' ' . ($pRec->group ?? '')
                    . ' ' . $typeName . ' ' . $typeTitle;
                if ($search !== '') {
                    core_Lg::push('en');
                    try {
                        $haystack .= ' ' . tr($pRec->name) . ' ' . tr($pRec->suffix ?? '') . ($typeTitle !== '' ? ' ' . tr($typeTitle) : '');
                    } finally {
                        core_Lg::pop();
                    }
                }
                if ($search !== '' && mb_stripos($haystack, $search) === false) {
                    continue;
                }
                $addable[] = array('paramId' => (int) $paramId, 'name' => $pRec->name, 'suffix' => $pRec->suffix ?: null,
                    'group' => $pRec->group ?: null, 'type' => self::typeName($pRec));
            }
        }

        $result = array('docHandle' => $product['docHandle'], 'params' => $rows, 'canAdd' => $addableCount > 0, 'addable' => $addable);
        if ($search !== '') {
            unset($result['params']);
        }

        // Дългият списък се изброява само при търсене - иначе е повечето от контекста
        if ($search === '' && $addableCount > self::ADDABLE_LIST_LIMIT) {
            $result['addable'] = array();
            $result['addableCount'] = $addableCount;
        } elseif ($search !== '') {
            $result['addableCount'] = count($addable);
        }

        foreach ($result['addable'] as $i => $row) $result['addable'][$i] += self::describeSelect($row['paramId'], $row['type']);

        $driver = self::customDriver($product);
        if (isset($driver)) {
            $result['driver'] = $driver;
        }

        return $result;
    }


    /**
     * Смята израз или формулата на параметър върху параметрите на артикула, без запис
     *
     * @param array $params docHandle, expression или paramId, по избор values (paramId => стойност)
     *
     * @return array
     */
    protected static function calc($params)
    {
        $product = self::resolveProduct($params['docHandle'] ?? null);
        if (isset($product['error'])) {
            return $product;
        }
        $productId = $product['id'];

        $values = cat_Products::getParams($productId);
        $values = is_array($values) ? $values : array();

        // Пробните стойности заместват записаните, включително формули
        $overrides = $params['values'] ?? array();
        if (!is_array($overrides) && !is_object($overrides)) {
            return aida_Commands::error('invalid_params', 'values must be an object of paramId => value.', array('reason' => 'invalid_values'));
        }
        foreach ((array) $overrides as $paramId => $value) {
            if (!ctype_digit((string) $paramId) || !is_scalar($value) || !is_object(cat_Params::fetch((int) $paramId, 'id'))) {
                return aida_Commands::error('invalid_params', "values: '{$paramId}' is not a parameter id with a scalar value.", array('reason' => 'invalid_values'));
            }
            $values[(int) $paramId] = (string) $value;
        }

        $round = null;
        $formulaParamId = (int) ($params['paramId'] ?? 0);
        $expr = $params['expression'] ?? null;
        if ($formulaParamId) {
            if (!cat_Params::haveDriver($formulaParamId, 'cond_type_Formula')) {
                return aida_Commands::error('invalid_params', 'paramId must be a formula parameter.', array('reason' => 'not_a_formula'));
            }
            // Стойността е собствена, пробна или наследена от групите
            $expr = $values[$formulaParamId] ?? null;
            if (!is_string($expr) || trim($expr) === '') {
                return aida_Commands::error('invalid_params', "{$product['docHandle']} has no formula for this parameter.", array('reason' => 'missing_param'));
            }
            $round = cat_Params::fetch($formulaParamId)->round ?? null;
            $round = is_numeric($round) ? (int) $round : null;
        }
        if (!is_string($expr) || trim($expr) === '') {
            return aida_Commands::error('invalid_params', 'Pass expression or the paramId of a formula parameter.', array('reason' => 'invalid_expression'));
        }

        $refused = self::checkFormulaReads($expr);
        if ($refused) {
            return $refused;
        }

        $values = cond_type_Formula::tryToCalcAllFormulas($values);
        $idToName = array();
        $map = cat_Params::getFormulaParamMap($values, $idToName);

        // Същото заместване като в cat_BomDetails::calcExpr, за да се види какво се смята
        $decimals = array();
        if (preg_match_all('/(\d+),(\d+)/', $expr, $m)) {
            foreach ($m[0] as $i => $found) {
                $decimals[$found] = "{$m[1][$i]}.{$m[2][$i]}";
            }
        }
        $substituted = strtr(preg_replace('/(\d+)+\,(\d+)+/', '$1.$2', $expr), $map);

        $refs = array();
        preg_match_all('/#(\d+)#/', $expr, $m);
        foreach (array_unique($m[1]) as $refId) {
            $refs[] = self::describeReference((int) $refId, $values, $map);
        }

        $lookups = self::describeLookups($substituted);
        if (isset($lookups['error'])) {
            return $lookups;
        }

        $result = cat_BomDetails::calcExpr($expr, $map);
        $result = is_bool($result) ? (int) $result : $result;
        $res = array('docHandle' => $product['docHandle'], 'expression' => self::compact($expr));
        if ($result === cat_BomDetails::CALC_ERROR || !is_numeric($result)) {
            $res['success'] = false;
            if (substr_count($expr, '(') != substr_count($expr, ')')) {
                $res['parentheses'] = array(substr_count($expr, '('), substr_count($expr, ')'));
            }

            // bgERP заменя defIfNot/getProductParam/select с регулярен израз и не понася влагане
            $fnc = '(?:defIfNot|getProductParam|select)';
            if (preg_match("/{$fnc}\\s*\\([^()]*[a-z_]\\w*\\s*\\(/i", $expr) || preg_match("/[a-z_]\\w*\\s*\\([^()]*{$fnc}\\s*\\(/i", $expr)) {
                $res['nestedCall'] = true;
            }
        } else {
            $res['success'] = true;
            $res['result'] = isset($round) ? round($result, $round) : $result + 0;
            if (isset($round)) {
                $res['roundedTo'] = (int) $round;
            }
        }
        $res['substituted'] = self::compact($substituted);
        if ($decimals) {
            $res['decimalCommas'] = $decimals;
        }
        $res['references'] = $refs;
        if ($lookups) {
            $res['productLookups'] = $lookups;
        }
        if (empty($res['success']) && preg_match('/#\d+#|\$[^\s()*\/+\-=<>!&|,]+/u', $substituted)) {
            $res['unresolved'] = true;
        }

        return $res;
    }


    /**
     * Как се задава и къде се показва параметърът; изборът от артикул и списък с опции
     */
    protected static function describeDefinition($pRec, $rec, $valueText)
    {
        $res = array();
        $type = self::typeName($pRec);

        // При шаблон: какво се попълва в артикулите, създадени от него
        if (!empty($rec->type) && $rec->type !== 'optional') {
            $res['entry'] = $rec->type;
        }
        $showIn = array();
        if (($pRec->showInPublicDocuments ?? null) === 'yes') {
            $showIn[] = 'public_documents';
        }
        if (($pRec->showInTasks ?? null) === 'yes') {
            $showIn[] = 'tasks';
        }
        $res['showIn'] = $showIn;

        $value = $rec->paramValue ?? null;
        if ($type === 'cond_type_Formula' && $valueText === cat_BomDetails::CALC_ERROR) {
            $res['calcError'] = true;
        }
        if (in_array($type, array('cond_type_Product', 'cond_type_Component'), true) && ctype_digit((string) $value) && cat_Products::fetch((int) $value, 'id')) {
            $res['valueHandle'] = '#' . cat_Products::getHandle((int) $value);
        }
        if (in_array($type, array('cond_type_Enum', 'cond_type_Set'), true)) {
            $options = array();
            $fullRec = cat_Params::fetch($rec->paramId);
            foreach ((array) $type::text2options($fullRec->options ?? '') as $key => $title) {
                if ((string) $key === '' || !is_scalar($title)) continue;
                $title = aida_utility_Text::plain($title);
                $options[] = ((string) $key === $title) ? (string) $key : "{$key}={$title}";
            }
            $res['options'] = array_slice($options, 0, 40);
        }

        return $res + self::describeSelect($rec->paramId, $type);
    }


    /**
     * Моделът и полето, от които се избира стойността (напр. taric_Codes.code), ако параметърът е такъв
     */
    protected static function describeSelect($paramId, $type)
    {
        $fields = array('cond_type_Varchar' => array('selectClass', 'selectKey'), 'cond_type_Key' => array('class', 'select'));
        if (!isset($fields[$type])) return array();

        list($classField, $keyField) = $fields[$type];
        $rec = cat_Params::fetch($paramId);
        $class = $rec->{$classField} ?? null;
        $key = $rec->{$keyField} ?? null;

        return ($class && $key) ? array('selectFrom' => "{$class}.{$key}") : array();
    }


    /**
     * select() чете поле на произволен запис: допуска се само за записи, които потребителят може да отвори
     */
    protected static function checkFormulaReads($expr)
    {
        if (!preg_match_all('/(?<![a-z0-9_])select\(\s*[\'"]?([a-z0-9_]+)[\'"]?\s*,\s*[\'"]?\s*([^,)\'"]*)/i', $expr, $m, PREG_SET_ORDER)) {
            return null;
        }
        foreach ($m as $call) {
            $class = $call[1];
            $id = trim($call[2]);
            if (!ctype_digit($id) || !cls::load($class, true) || !is_subclass_of($class, 'core_Mvc')) {
                return aida_Commands::error('invalid_params', "select({$class}, {$id}) needs a model class and a numeric record id.", array('reason' => 'invalid_expression'));
            }
            $Mvc = cls::get($class);
            $rec = $Mvc->fetch((int) $id);
            if (!is_object($rec) || !$Mvc->haveRightFor('single', $rec)) {
                return aida_Commands::error('forbidden', "You cannot read record {$id} of {$class}, so select() is not calculated.", array('reason' => 'no_rights'));
            }
        }

        return null;
    }


    /**
     * Какво е получил #id# от артикула
     */
    protected static function describeReference($paramId, $values, $map)
    {
        $pRec = cat_Params::fetch($paramId, 'name,suffix,driverClass');
        $ref = array('paramId' => $paramId, 'name' => is_object($pRec) ? $pRec->name : null);
        if (!empty($pRec->suffix)) {
            $ref['suffix'] = $pRec->suffix;
        }
        if (array_key_exists("#{$paramId}#", $map)) {
            $ref['value'] = $map["#{$paramId}#"];
            if (is_object($pRec) && self::typeName($pRec) === 'cond_type_Product' && cat_Products::fetch((int) $ref['value'], 'id')) {
                $ref['valueHandle'] = '#' . cat_Products::getHandle((int) $ref['value']);
            }
        } elseif (!is_object($pRec)) {
            $ref['status'] = 'unknown_param';
        } elseif (!array_key_exists($paramId, $values)) {
            $ref['status'] = 'missing_on_product';
        } elseif ($values[$paramId] === cat_BomDetails::CALC_ERROR) {
            $ref['status'] = 'formula_error';
        } else {
            $ref['status'] = 'not_numeric';
            $ref['rawValue'] = mb_substr((string) $values[$paramId], 0, 100);
        }

        return $ref;
    }


    /**
     * Стойностите, които getProductParam() взима от избраните артикули
     */
    protected static function describeLookups($substituted)
    {
        $lookups = array();
        if (!preg_match_all('/getProductParam\(\s*([^,()]*?)\s*,\s*([^,()]*?)\s*(?:,\s*([^,()]*?)\s*)?\)/i', $substituted, $m, PREG_SET_ORDER)) {
            return $lookups;
        }
        foreach ($m as $call) {
            $key = $call[0];
            if (isset($lookups[$key])) continue;
            $productArg = $call[1];
            $paramArg = $call[2];
            $default = $call[3] ?? '';
            $lookup = array('call' => $key);
            $exists = ctype_digit($productArg) ? cat_Products::fetch((int) $productArg, 'id') : null;
            if (!is_object($exists)) {
                $lookup['status'] = 'no_product_selected';
            } elseif (!cat_Products::haveRightFor('single', (int) $productArg)) {

                return aida_Commands::error('forbidden', "The expression reads parameters of a product you cannot open ({$productArg}).", array('reason' => 'no_rights'));
            } else {
                $lookup['product'] = '#' . cat_Products::getHandle((int) $productArg);
                $paramRec = ctype_digit($paramArg) ? cat_Params::fetch((int) $paramArg, 'name') : null;
                $lookup['param'] = is_object($paramRec) ? $paramRec->name : null;
                $value = cat_Products::getParams((int) $productArg, $paramArg);
                $lookup['value'] = is_scalar($value) ? $value : null;
            }
            if (strpos($paramArg, '.') !== false) {
                $lookup['decimalComma'] = true;
            }
            $lookup['used'] = (isset($lookup['value']) && is_numeric($lookup['value'])) ? $lookup['value']
                : (strlen($default) ? $default : null);
            $lookups[$key] = $lookup;
        }

        return array_values($lookups);
    }


    /**
     * Параметрите на операция или на всички операции към задание спрямо текущите на артикула
     *
     * @param stdClass $resolved        - резултат от resolveMasterDocByHandle за #Opr или #Job
     * @param bool     $onlyDifferences - само копията, различни от артикула
     *
     * @return array
     */
    protected static function getTaskParams($resolved, $onlyDifferences)
    {
        $Tasks = cls::get('planning_Tasks');
        $isSingle = ($resolved->mvc instanceof planning_Tasks);
        if ($isSingle) {
            $taskRecs = array($Tasks->fetch($resolved->masterId));
            $jobRec = planning_Jobs::fetch(array("#containerId = [#1#]", (int) ($taskRecs[0]->originId ?? 0)));
        } else {
            $jobRec = planning_Jobs::fetch($resolved->masterId);
            $taskRecs = array();
            if (is_object($jobRec)) {
                $query = $Tasks->getQuery();
                $query->where(array("#originId = [#1#] AND #state != 'rejected'", (int) $jobRec->containerId));
                $query->orderBy('id', 'ASC');
                $taskRecs = $query->fetchAll();
            }
        }
        if (!is_object($jobRec) || empty($jobRec->productId)) {
            return aida_Commands::error('not_found', 'The operation has no production job.', array('reason' => 'missing_job'));
        }

        $taskClassId = $Tasks->getClassId();
        $productClassId = cat_Products::getClassId();
        $productId = (int) $jobRec->productId;
        $productValues = (array) cat_Products::getParams($productId);
        $paramCache = $productTexts = $stepParams = $stepValues = $centerParams = array();
        $operations = $checked = array();
        $hidden = $withDifferences = $withNotOnProduct = 0;

        foreach ($taskRecs as $tRec) {
            if (!is_object($tRec)) {
                continue;
            }
            if (!$isSingle && !$Tasks->haveRightFor('single', $tRec)) {
                $hidden++;
                continue;
            }

            // Собственият запис на операцията има предимство пред артикула, както в списъка на ПО
            $own = array();
            $pQuery = cat_products_Params::getQuery();
            $pQuery->where(array("#classId = [#1#] AND #productId = [#2#]", $taskClassId, $tRec->id));
            $pQuery->show('paramId,paramValue');
            while ($pRec = $pQuery->fetch()) {
                $own[$pRec->paramId] = $pRec->paramValue;
            }

            // Планиращите параметри на етапа и на центъра, дори операцията да няма свое копие
            $stepId = (int) $tRec->productId;
            if (!array_key_exists($stepId, $stepParams)) {
                $Driver = cat_Products::getDriver($stepId);
                $pData = is_object($Driver) ? $Driver->getProductionData($stepId) : array();
                $stepParams[$stepId] = keylist::toArray($pData['planningParams'] ?? array());
                $stepValues[$stepId] = (array) cat_Products::getParams($stepId);
            }
            $folderId = (int) ($tRec->folderId ?? 0);
            if (!array_key_exists($folderId, $centerParams)) {
                $centerParams[$folderId] = keylist::toArray(planning_Centers::fetchField(array("#folderId = [#1#]", $folderId), 'planningParams'));
            }
            $paramIds = array_unique(array_merge(array_keys($own), array_values($stepParams[$stepId]), array_values($centerParams[$folderId])));

            $rows = $followsProduct = $missing = array();
            $differs = $hasNotOnProduct = false;
            foreach ($paramIds as $paramId) {
                if (!array_key_exists($paramId, $paramCache)) {
                    $paramCache[$paramId] = cat_Params::fetch($paramId, 'id,name,suffix,driverClass');
                }
                $pRec = $paramCache[$paramId];
                if (!is_object($pRec)) {
                    continue;
                }
                $inProduct = array_key_exists($paramId, $productValues) && is_scalar($productValues[$paramId]);
                if ($inProduct && !array_key_exists($paramId, $productTexts)) {
                    $productTexts[$paramId] = self::verbalValue($pRec, $productClassId, $productId, $productValues[$paramId]);
                }

                if (!array_key_exists($paramId, $own)) {
                    if (!$inProduct) {
                        // Операцията може да пази само параметрите на етапа - тези на центъра са колони в списъка
                        if (in_array($paramId, $stepParams[$stepId])) {
                            $missing[] = $pRec->name;
                        }
                    } elseif ($isSingle) {
                        $rows[] = array('paramId' => (int) $paramId, 'name' => $pRec->name, 'suffix' => $pRec->suffix ?: null,
                            'source' => 'product', 'valueText' => $productTexts[$paramId]);
                    } else {
                        $followsProduct[] = $pRec->name;
                    }
                    continue;
                }

                // Липсата в артикула не е непременно разлика: стойността може да е изчистена от артикула
                // или да е от рецептата или въведена само в операцията, затова е отделен признак
                $isFormula = (self::typeName($pRec) === 'cond_type_Formula');
                $notOnProduct = !$isFormula && !$inProduct && (string) $own[$paramId] !== ''
                    && (string) ($stepValues[$stepId][$paramId] ?? '') !== (string) $own[$paramId];
                $ownText = self::verbalValue($pRec, $taskClassId, $tRec->id, $own[$paramId]);
                // Записът може да е в друг формат от стойността на драйвера, затова се сравнява и видимото
                $rowDiffers = !$isFormula && $inProduct && (string) $own[$paramId] !== (string) $productValues[$paramId]
                    && (string) $ownText !== (string) $productTexts[$paramId];
                $differs = $differs || $rowDiffers;
                $hasNotOnProduct = $hasNotOnProduct || $notOnProduct;
                if ($onlyDifferences && !$rowDiffers && !$notOnProduct) {
                    continue;
                }
                $row = array('paramId' => (int) $paramId, 'name' => $pRec->name, 'suffix' => $pRec->suffix ?: null,
                    'source' => 'operation', 'value' => self::inputValue($pRec, $own[$paramId]),
                    'valueText' => $ownText);
                if ($isFormula) {
                    $row['formula'] = true;
                }
                $row['productValueText'] = $inProduct ? $productTexts[$paramId] : null;
                $row['differsFromProduct'] = $rowDiffers;
                if ($notOnProduct) {
                    $row['notOnProduct'] = true;
                }
                $rows[] = $row;
            }

            if ($differs) {
                $withDifferences++;
            }
            if ($hasNotOnProduct) {
                $withNotOnProduct++;
            }
            $checked[] = '#' . $Tasks->getHandle($tRec->id) . ' ' . $tRec->state;
            if ($onlyDifferences && !$differs && !$hasNotOnProduct) {
                continue;
            }
            $operation = array('docHandle' => '#' . $Tasks->getHandle($tRec->id), 'step' => cat_Products::getTitleById($stepId, false),
                'state' => $tRec->state, 'params' => $rows);
            if (!$onlyDifferences && countR($followsProduct)) {
                $operation['followsProduct'] = array_values(array_unique($followsProduct));
            }

            // Празните планиращи параметри се повтарят във всяка операция - само при една
            if ($isSingle && !$onlyDifferences) {
                $operation['missing'] = array_values(array_unique($missing));
            }
            $operations[] = $operation;
        }

        $result = array('job' => '#' . cls::get('planning_Jobs')->getHandle($jobRec->id), 'product' => '#' . cls::get('cat_Products')->getHandle($productId),
            'operations' => $operations, 'operationsWithDifferences' => $withDifferences, 'operationsWithNotOnProduct' => $withNotOnProduct);
        // Без разлика операциите не се изброяват - списъкът спестява четенето на заданието
        if ($onlyDifferences && !$isSingle) {
            $result['checkedOperations'] = $checked;
        }
        if ($hidden) {
            $result['hiddenOperations'] = $hidden;
        }

        return $result;
    }


    /**
     * Класът на нестандартния драйвер на артикула или null
     */
    protected static function customDriver($product)
    {
        $driverId = (int) $product['mvc']->fetchField($product['id'], 'innerClass');
        if ($driverId && $driverId != cls::get('cat_GeneralProductDriver')->getClassId()) {

            return core_Classes::getName($driverId);
        }

        return null;
    }


    /**
     * Артикулът по хендъл, достъпен за изпълняващия потребител
     */
    public static function resolveProduct($docHandle)
    {
        return self::productFromResolved(aida_utility_Handles::getDocument($docHandle));
    }


    /**
     * Артикулът от вече разрешен хендъл
     */
    protected static function productFromResolved($resolved)
    {
        if (isset($resolved->error)) {
            $reason = $resolved->reason ?? 'missing_document';

            return aida_Commands::error($reason === 'no_access' ? 'forbidden' : 'not_found', $resolved->error, array('reason' => $reason));
        }
        if (!($resolved->mvc instanceof cat_Products)) {
            return aida_Commands::error('invalid_params', 'docHandle must be a product (#Art...).', array('reason' => 'not_a_product'));
        }
        $state = $resolved->mvc->fetchField($resolved->masterId, 'state');

        return array(
            'id' => (int) $resolved->masterId,
            'mvc' => $resolved->mvc,
            'state' => $state,
            'docHandle' => '#' . $resolved->mvc->getHandle($resolved->masterId),
        );
    }


    /** Заглавието на типа на параметъра (@title на драйвера), напр. "Формула" */
    protected static function typeTitle($typeName)
    {
        static $titles = array();
        if ($typeName === '') return '';
        if (!array_key_exists($typeName, $titles)) {
            $titles[$typeName] = cls::load($typeName, true) ? (string) cls::getTitle($typeName) : '';
        }

        return $titles[$typeName];
    }


    public static function typeName($pRec)
    {
        return !empty($pRec->driverClass) ? core_Classes::getName($pRec->driverClass) : null;
    }


    /**
     * Файловете в параметър от вид „Файлове“ (пазят се като id-та) или null при друга стойност
     *
     * @return array|null хендъл => име
     */
    protected static function storedFiles($pRec, $value)
    {
        if (self::typeName($pRec) !== 'cond_type_Files' || !keylist::isKeylist($value)) {
            return null;
        }
        $files = array();
        foreach (keylist::toArray($value) as $id) {
            $fRec = fileman_Files::fetch((int) $id, 'id,fileHnd,name');
            if (is_object($fRec)) {
                $files[$fRec->fileHnd] = $fRec->name;
            }
        }

        return $files;
    }


    /**
     * Записаната стойност във вида, в който се подава за запис: файловете са с хендъли, а не с id-та
     */
    protected static function inputValue($pRec, $value)
    {
        $files = self::storedFiles($pRec, $value);

        return isset($files) ? implode(',', array_keys($files)) : $value;
    }


    /**
     * Четимата стойност; формулата в plain режим, където грешката се връща като текст, а не като подсказка
     */
    protected static function verbalValue($pRec, $classId, $productId, $value)
    {
        $files = self::storedFiles($pRec, $value);
        if (isset($files)) {
            $names = array();
            foreach ($files as $fh => $name) {
                $names[] = "[file={$fh}]" . str_replace(array('[', ']'), '', (string) $name) . '[/file]';
            }

            return implode(', ', $names);
        }
        $isFormula = (self::typeName($pRec) === 'cond_type_Formula');
        if ($isFormula) {
            Mode::push('text', 'plain');
        }
        try {
            return aida_utility_Text::plain(cat_Params::toVerbal($pRec->id, $classId, $productId, $value));
        } finally {
            if ($isFormula) {
                Mode::pop('text');
            }
        }
    }


    /** Формулата на един ред за отговора на инструмента */
    protected static function compact($expr)
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $expr));
    }


    /**
     * Добавя параметър към артикул или сменя стойността му
     *
     * @param array $params docHandle, paramId или paramName, value
     * @param bool  $exact  - стойността е копирана от друг артикул и не се нормализира
     *
     * @return array
     */
    public static function set($params, $exact = false)
    {
        $product = self::resolveProduct($params['docHandle'] ?? null);
        if (isset($product['error'])) {
            return self::refuse($product['error']['reason'], $product['error']['message']);
        }
        $classId = cat_Products::getClassId();
        $productId = $product['id'];

        $value = $params['value'] ?? null;
        if (!is_string($value) || trim($value) === '') {
            return self::refuse('invalid_value', 'value must be a non-empty string; for a file parameter pass the file handle.');
        }
        $value = trim($value);

        $pRec = self::resolveParam($params);
        if (isset($pRec['error'])) {
            return $pRec;
        }
        $pRec = $pRec['rec'];
        if (in_array($pRec->sysId ?? '', array('weight', 'weightKg'), true)) {
            return self::refuse('unsupported', 'Weight parameters are checked against the packagings; set them in the UI form.');
        }

        $paramId = (int) ($pRec->id ?? 0);
        $paramName = $pRec->name ?? '';
        $lock = 'aida_productparam_' . md5($classId . '|' . $productId . '|' . $paramId);
        if (!core_Locks::obtain($lock, 60, 2, 1)) {
            return self::refuse('busy', 'This parameter is being changed. Read ' . aida_Commands::name('products.getParams') . ' before retrying.');
        }
        try {
            // Четенето и изборът add/edit са под същото заключване като записа.
            $existing = cat_products_Params::fetch(array("#classId = [#1#] AND #productId = [#2#] AND #paramId = [#3#]", $classId, $productId, $paramId), '*', false);
            $previousValue = $existing->paramValue ?? null;
            $rec = $existing ?: (object) array('classId' => $classId, 'productId' => $productId, 'paramId' => $paramId);
            $action = $existing ? 'edit' : 'add';
            if (!cat_products_Params::haveRightFor($action, $rec)) {
                $roles = cat_products_Params::getRequiredRoles($action, $rec);

                $why = ($roles && $roles !== 'no_one') ? " Required roles: {$roles}." : ' It is not allowed for this product or its state.';

                return self::refuse('no_rights', "You do not have rights to {$action} the parameter '{$paramName}' of {$product['docHandle']}.{$why}")
                    + (self::customDriver($product) !== null ? array('customDriver' => true) : array());
            }
            if (!$existing) {
                $options = cat_products_Params::getRemainingOptions($classId, $productId);
                if (!array_key_exists($paramId, $options)) {
                    return self::refuse('param_not_available', "The parameter '{$paramName}' cannot be added to {$product['docHandle']}.");
                }
            }

            $Type = cat_Params::getTypeInstance($paramId, $classId, $productId, $previousValue);
            if (!is_object($Type)) {
                return self::refuse('unsupported', 'The type of this parameter cannot be loaded.');
            }
            if (!$exact) {
                $value = self::normalizeProse($pRec, $Type, $value, $previousValue);
            }
            $parsed = self::parseValue($Type, $value, $exact);
            if (isset($parsed['error'])) {
                return $parsed;
            }
            $newValue = $parsed['value'];

            $receipt = array('docHandle' => $product['docHandle'], 'paramId' => $paramId, 'name' => $paramName);
            if (isset($parsed['warning'])) {
                $receipt['warning'] = $parsed['warning'];
            }
            if ($existing && (string) $previousValue === (string) $newValue) {
                return array('success' => true, 'changed' => false, 'value' => self::inputValue($pRec, $newValue)) + $receipt;
            }

            try {
                $rec->paramValue = $newValue;
                if (!$existing && ($product['state'] ?? null) === 'template') {
                    $rec->type = 'optional';
                }
                cat_products_Params::save($rec);
                log_Data::flush();
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);

                return array('success' => false, 'outcomeUnknown' => true, 'error' => 'The write failed; read ' . aida_Commands::name('products.getParams') . ' before any retry.') + $receipt;
            }

            $res = array('success' => true, 'changed' => true, 'created' => !$existing, 'value' => self::inputValue($pRec, $newValue),
                'previousValue' => self::inputValue($pRec, $previousValue)) + $receipt;

            // Формулата се проверява веднага със смятането в артикула
            if (self::typeName($pRec) === 'cond_type_Formula') {
                $res['valueText'] = self::verbalValue($pRec, $classId, $productId, $newValue);
                $res['calcError'] = ($res['valueText'] === cat_BomDetails::CALC_ERROR);
            }

            return $res;
        } finally {
            core_Locks::release($lock);
        }
    }


    /**
     * Записва няколко параметъра на един артикул по реда им; формулите се смятат след всички записи
     *
     * @param array $params docHandle и rows - списък от {paramId или paramName, value}, или fromHandle -
     *                      артикул, чиито собствени параметри се копират точно
     *
     * @param float|null $stopAt - след този момент не се започва нов ред
     *
     * @return array
     */
    public static function setMany($params, $stopAt = null)
    {
        $product = self::resolveProduct($params['docHandle'] ?? null);
        if (isset($product['error'])) {
            return self::refuse($product['error']['reason'], $product['error']['message']);
        }
        $exact = !empty($params['fromHandle']);
        if ($exact) {
            $rows = self::sourceRows($params['fromHandle'], $product);
            if (isset($rows['error'])) {
                return $rows;
            }
        } else {
            $rows = $params['rows'] ?? null;
            if (!is_array($rows) || !count($rows) || array_values($rows) !== $rows) {
                return self::refuse('invalid_params', 'rows must be a non-empty list of {paramId or paramName, value}.');
            }
            if (count($rows) > self::MAX_BATCH_PARAMS) {
                return self::refuse('invalid_params', 'At most ' . self::MAX_BATCH_PARAMS . ' rows per call; send the rest in another call.');
            }
        }

        $stopAt = $stopAt ?? microtime(true) + self::BATCH_SECONDS;
        $results = $formulas = array();
        $rowSeconds = 0;
        foreach ($rows as $i => $row) {
            if (microtime(true) + $rowSeconds >= $stopAt) {
                $results[$i] = array('row' => $i, 'status' => 'not_saved', 'reason' => 'time_budget',
                    'message' => 'Not started: batch time budget reached. Send only the rows not saved; saved rows remain.');
                continue;
            }
            if (!is_array($row)) {
                $res = self::refuse('invalid_params', 'Each row is an object with paramId or paramName and value.');
            } else {
                $value = $row['value'] ?? null;
                if (is_int($value) || is_float($value)) {
                    $value = (string) $value;
                }
                $started = microtime(true);
                $res = self::set(array('docHandle' => $product['docHandle'], 'paramId' => $row['paramId'] ?? null,
                    'paramName' => $row['paramName'] ?? null, 'value' => $value), $exact);
                $rowSeconds = max($rowSeconds, microtime(true) - $started);
            }
            if (!empty($res['success'])) {
                $status = empty($res['changed']) ? 'unchanged' : 'saved';
            } else {
                $status = !empty($res['outcomeUnknown']) ? 'uncertain' : 'not_saved';
            }
            unset($res['docHandle'], $res['success'], $res['outcomeUnknown']);

            // Отказът не назовава параметъра, а при копиране редът не е подаден от модела
            $ref = is_array($row) ? array_filter(array('paramId' => $row['paramId'] ?? null, 'paramName' => $row['paramName'] ?? null)) : array();
            $results[$i] = array('row' => $i, 'status' => $status) + $res + $ref;
            if (in_array($status, array('saved', 'unchanged'), true)) {
                $pRec = cat_Params::fetch((int) $res['paramId']);
                if (is_object($pRec) && self::typeName($pRec) === 'cond_type_Formula') {
                    $formulas[$i] = $pRec;
                }
            }
        }

        // Формула може да сочи параметър от по-късен ред
        $classId = cat_Products::getClassId();
        foreach ($formulas as $i => $pRec) {
            $pRow = cat_products_Params::fetch(array("#classId = [#1#] AND #productId = [#2#] AND #paramId = [#3#]", $classId, $product['id'], $pRec->id), '*', false);
            if (!is_object($pRow)) continue;
            $results[$i]['valueText'] = self::verbalValue($pRec, $classId, $product['id'], $pRow->paramValue);
            $results[$i]['calcError'] = ($results[$i]['valueText'] === cat_BomDetails::CALC_ERROR);
        }
        $counts = array_count_values(array_column($results, 'status'));
        $complete = (($counts['saved'] ?? 0) + ($counts['unchanged'] ?? 0)) === count($results);

        return array('docHandle' => $product['docHandle'], 'complete' => $complete, 'counts' => $counts, 'rows' => array_values($results));
    }


    /**
     * Собствените параметри на артикула-източник като редове за запис, с записаните стойности
     *
     * @param string $fromHandle
     * @param array  $product    - артикулът, в който се копира
     *
     * @return array
     */
    protected static function sourceRows($fromHandle, $product)
    {
        $source = self::resolveProduct($fromHandle);
        if (isset($source['error'])) {
            return self::refuse($source['error']['reason'], $source['error']['message']);
        }
        if ($source['id'] === $product['id']) {
            return self::refuse('invalid_params', 'fromHandle must be another product.');
        }
        $query = cat_products_Params::getQuery();
        $query->where(array("#classId = [#1#] AND #productId = [#2#]", cat_Products::getClassId(), $source['id']));
        $query->orderBy('id', 'ASC');
        $rows = array();
        while ($rec = $query->fetch()) {
            $pRec = cat_Params::fetch($rec->paramId, 'id,driverClass');
            $value = is_object($pRec) ? self::inputValue($pRec, $rec->paramValue) : $rec->paramValue;
            $rows[] = array('paramId' => (int) $rec->paramId, 'value' => (string) $value);
        }
        if (!count($rows)) {
            return self::refuse('invalid_params', "{$source['docHandle']} has no parameters of its own to copy.");
        }

        return $rows;
    }


    /**
     * Параметърът по paramId или по име/sysId
     */
    protected static function resolveParam($params)
    {
        if (!empty($params['paramId'])) {
            $rec = cat_Params::fetch((int) $params['paramId']);
        } elseif (!empty($params['paramName']) && is_string($params['paramName'])) {
            $name = trim($params['paramName']);
            $query = cat_Params::getQuery();
            $query->where(array("(#name = '[#1#]' OR #sysId = '[#1#]') AND #state != 'rejected'", $name));
            $found = $query->fetchAll();
            if (count($found) > 1) {
                $list = array();
                foreach ($found as $f) {
                    $list[] = $f->id . ' ' . $f->name;
                }

                return self::refuse('ambiguous_param', 'Several parameters match; pass paramId: ' . implode('; ', $list));
            }
            $rec = $found ? reset($found) : null;
        } else {
            return self::refuse('invalid_param', 'Pass paramId or paramName.');
        }
        if (!is_object($rec) || $rec->state === 'rejected') {
            return self::refuse('unknown_param', 'No such parameter. Use ' . aida_Commands::name('products.getParams') . ' to see the parameter names.');
        }

        return array('rec' => $rec);
    }


    /**
     * Нормализира описателен текст, но пази точни стойности, парсируем текст и оригинали.
     */
    public static function normalizeProse($pRec, $Type, $value, $original = null)
    {
        if ($value !== $original && self::isProseParameter($pRec, $Type)) {
            return aida_utility_GeneratedText::normalize($value, aida_utility_GeneratedText::getPreserved($original));
        }

        return $value;
    }


    /** The parameter driver declares whether its string value is prose or exact data. */
    public static function isProseParameter($pRec, $Type)
    {
        $driver = self::typeName($pRec);
        $prose = ($driver === 'cond_type_Text' && empty($pRec->parser))
            || ($driver === 'cond_type_Varchar' && ($pRec->translate ?? null) === 'yes');

        return $prose && is_object($Type)
            && in_array(get_class($Type), array('type_Varchar', 'type_Text', 'type_Richtext'), true) && empty($Type->options);
    }


    /**
     * Стойността през типа на параметъра; файловете трябва да са достъпни за потребителя
     *
     * @param core_Type $Type
     * @param string    $value
     * @param bool      $exact - записана стойност, а не въведена от човек: числото е само id
     *
     * @return array value или отказ
     */
    public static function parseValue($Type, $value, $exact = false)
    {
        if ($Type instanceof fileman_FileType || $Type instanceof fileman_type_Files) {
            foreach (preg_split('/[\s,;|]+/', $value, -1, PREG_SPLIT_NO_EMPTY) as $fh) {
                $file = fileman_Files::fetchByFh($fh);
                if (!$file || !fileman_Files::haveRightFor('single', $file)) {
                    return self::refuse('file_not_found', "File '{$fh}' not found or not accessible; pass the file handle from a [file=...] marker.");
                }
            }
        }
        if ($Type instanceof type_Key2 && !$exact) {
            $id = aida_utility_References::findRecord($Type, $value);
            $choice = is_array($id) ? self::refuse('invalid_value', $id['error']) : array('value' => $id);
        } else {
            $choice = self::resolveChoice($Type, $value);
        }
        if (isset($choice['error'])) {
            return $choice;
        }
        $value = $choice['value'];

        $Type->error = null;
        $parsed = $Type->fromVerbal($value);
        if (!empty($Type->error)) {
            return self::refuse('invalid_value', 'Invalid value: ' . aida_utility_Text::plain(tr($Type->error)));
        }
        $valid = $Type->isValid($parsed);
        if (is_array($valid) && !empty($valid['error'])) {
            return self::refuse('invalid_value', 'Invalid value: ' . aida_utility_Text::plain(tr($valid['error'])));
        }
        if ($parsed === null || $parsed === '' || $parsed === false) {
            return self::refuse('invalid_value', 'The value is not valid for this parameter type.');
        }

        $res = array('value' => $parsed);
        if (is_array($valid) && !empty($valid['warning'])) {
            $res['warning'] = aida_utility_Text::plain(tr($valid['warning']));
        }

        return $res;
    }


    /**
     * Изборът от списък (type_Key) се въвежда с id на опцията, а не с името ѝ: приема се id или точно
     * име (без значение от регистъра) и иначе се връщат опциите, вместо „Несъществуващ обект“.
     * При type_Enum грешната стойност също връща опциите, вместо само „Недопустима стойност“
     */
    protected static function resolveChoice($Type, $value)
    {
        if ($Type instanceof type_Enum) {
            $typeOptions = (array) ($Type->options ?? array());
        } elseif ($Type instanceof type_Key && method_exists($Type, 'prepareOptions')) {
            $typeOptions = (array) $Type->prepareOptions();
        } else {
            return array('value' => $value);
        }
        $options = array();
        foreach ($typeOptions as $id => $title) {
            if ($id !== '' && is_scalar($title) && trim((string) $title) !== '') {
                $options[$id] = aida_utility_Text::plain(tr($title));
            }
        }
        if (!count($options) || isset($options[$value])) {
            return array('value' => $value);
        }
        $found = array_keys(array_filter($options, function ($title) use ($value) {
            return mb_strtolower($title) === mb_strtolower($value);
        }));
        if (count($found) === 1) {
            return array('value' => (string) $found[0]);
        }

        $list = array();
        foreach (array_slice($options, 0, 40, true) as $id => $title) {
            $list[] = ((string) $id === $title) ? $title : "{$id}: {$title}";
        }

        return self::refuse('invalid_value', ($found ? 'Several options have this name' : 'No such option') . '. Pass ' . ($Type instanceof type_Enum ? 'one of the options exactly' : 'the id of one of the options') . ': '
            . implode('; ', $list) . (count($options) > 40 ? '; ... (' . count($options) . ' options)' : ''));
    }


    /**
     * Отказ: нищо не е записано
     */
    public static function refuse($reason, $message)
    {
        return array('success' => false, 'error' => $message, 'reason' => $reason);
    }
}
