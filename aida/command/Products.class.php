<?php


/**
 * Команди за артикулите: търсене в каталога, данни и параметри на артикул, продуктови групи. Връща данни.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Products
{
    /**
     * Размерите на опаковка в cm и полетата им: пазят метри, имената следват родната форма
     */
    const PACK_SIZE_FIELDS = array('lengthCm' => 'sizeWidth', 'widthCm' => 'sizeHeight', 'heightCm' => 'sizeDepth');


    /** Свойствата на артикула, които решават в кои документи и редове може да участва */
    const PROPERTIES = array('canSell', 'canBuy', 'canStore', 'canConvert', 'fixedAsset', 'canManifacture');


    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $int = array('type' => 'integer');
        $number = array('type' => 'number');
        $bool = array('type' => 'boolean');
        $list = array('type' => 'array');

        return array(
            'products.search' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('name' => $text, 'groupId' => $int, 'state' => $text, 'properties' => $list,
                        'generic' => $bool, 'standard' => $bool, 'packaging' => $text, 'lengthCm' => $number, 'widthCm' => $number, 'heightCm' => $number,
                        'paramSearch' => array('type' => 'object'), 'limit' => $int, 'start' => $int, 'force' => $bool),
                ),
            ),
            'products.get' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('code' => $text, 'productId' => $int, 'productIds' => $list, 'codes' => $list, 'packaging' => $text,
                        'priceList' => $text, 'explainPrice' => $bool, 'customer' => $text, 'quantity' => $number, 'priceDate' => $text,
                        'horizon' => $text, 'batches' => $bool),
                ),
            ),
            'products.getParams' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'onlyDifferences' => $bool, 'search' => $text, 'calc' => array('type' => 'object')),
                    'required'   => array('docHandle'),
                ),
            ),
            'products.setParams' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'paramId' => $int, 'paramName' => $text, 'value' => $text, 'fromHandle' => $text, 'rows' => $list),
                    'required'   => array('docHandle'),
                ),
            ),
            'products.getGroups' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array('type' => 'object', 'properties' => array()),
            ),
        );
    }


    /**
     * Изпълнява команда с проверени аргументи
     *
     * @param string $command
     * @param array  $args
     * @param array  $context - userId: кой пита, той е и текущият потребител; stopAt: краят на времето за запис
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        if ($command === 'products.get') return aida_utility_ProductInfo::get($args);
        if ($command === 'products.getParams') return aida_utility_ProductParams::get($args);

        if ($command === 'products.setParams') return self::setParams($args, $context);

        return $command === 'products.getGroups' ? self::getGroups() : self::search($args);
    }


    /**
     * Записва един параметър, няколко (rows) или копира параметрите на друг артикул (fromHandle)
     *
     * @param array $params
     * @param array $context - stopAt: след този момент не се започва нов ред
     *
     * @return array
     */
    protected static function setParams($params, $context)
    {
        $copy = !empty($params['fromHandle']);
        if (!isset($params['rows']) && !$copy) return aida_Commands::fromRefusal(aida_utility_ProductParams::set($params));
        if (isset($params['value']) || !empty($params['paramId']) || !empty($params['paramName']) || (isset($params['rows']) && $copy)) {
            return aida_Commands::error('invalid_params', 'Pass one of rows, fromHandle or paramId/paramName with value.', array('reason' => 'invalid_params'));
        }

        return aida_Commands::fromRefusal(aida_utility_ProductParams::setMany($params, $context['stopAt'] ?? null));
    }


    /**
     * Всички продуктови групи с броячите от каталога
     *
     * @return array groups
     */
    protected static function getGroups()
    {
        if (!cat_Groups::haveRightFor('list')) {
            return aida_Commands::error('forbidden', 'No access to product groups');
        }

        $query = cat_Groups::getQuery();
        $query->show('id,name,parentId,productCnt');
        $query->orderBy('name', 'ASC');
        $query->orderBy('id', 'ASC');
        $query->selectOnReplica();
        $groups = array();
        while ($rec = $query->fetch()) {
            $groups[] = array(
                'groupId' => (int) $rec->id,
                'name' => $rec->name,
                'parentId' => $rec->parentId ? (int) $rec->parentId : null,
                'productCount' => (int) $rec->productCnt,
            );
        }

        return array('groups' => $groups);
    }


    /**
     * Търсене по име, група, опаковка и параметри, с ограничени страници
     *
     * @param array $params
     *
     * @return array products и nextStart; tooBroad => true, когато думите са твърде общи и търсенето не е пускано
     */
    protected static function search($params)
    {
        if (!cat_Products::haveRightFor('list')) {
            return aida_Commands::error('forbidden', 'No access to products');
        }

        $state = aida_utility_Query::normalizeState($params['state'] ?? null,
            cls::get('cat_Products')->getFieldType('state')->options ?? array());
        if (isset($state['error'])) return aida_Commands::error('invalid_params', $state['error']);
        $name = trim($params['name'] ?? '');
        $groupId = $params['groupId'] ?? null;
        if ($groupId !== null && ($groupId < 1 || !cat_Groups::fetch($groupId))) {
            return aida_Commands::error('invalid_params', 'Invalid product group ID');
        }
        $limit = max(1, min(100, $params['limit'] ?? 50));
        $start = max(0, $params['start'] ?? 0);

        $properties = $params['properties'] ?? array();
        if (array_diff($properties, self::PROPERTIES)) {
            return aida_Commands::error('invalid_params', 'properties must be a list of: ' . implode(', ', self::PROPERTIES));
        }
        $generic = $params['generic'] ?? null;
        $standard = $params['standard'] ?? null;

        $packaging = trim($params['packaging'] ?? '');
        $packFilters = array();
        if ($packaging !== '') {
            $unit = cat_UoM::fetchBySinonim($packaging);
            if (!$unit) {
                return aida_Commands::error('invalid_params', 'Unknown packaging name or synonym: ' . $packaging);
            }
            if (($unit->type ?? null) !== 'packaging') {
                return aida_Commands::error('invalid_params', "{$packaging} is a unit of measure, not a packaging: packaging filters only by packagings");
            }
            $packFilters['packagingId'] = (int) ($unit->id ?? 0);
        }
        foreach (self::PACK_SIZE_FIELDS as $param => $field) {
            $value = $params[$param] ?? null;
            if ($value === null) continue;
            if (!is_finite($value) || $value <= 0) {
                return aida_Commands::error('invalid_params', "{$param} must be a positive finite number in cm");
            }
            $metres = cat_UoM::convertValue($value, 'cm', 'm');
            if (!$metres || !is_finite($metres)) return aida_Commands::error('invalid_params', "{$param} is outside the supported range");
            $packFilters[$field] = $metres;
        }

        $paramSearch = self::prepareParamSearch($params['paramSearch'] ?? null);
        if (isset($paramSearch['error'])) return $paramSearch;
        if (isset($paramSearch) && !isset($paramSearch['exclude']) && !countR($paramSearch['found'])) {

            return array('products' => array(), 'nextStart' => null, 'paramCoverage' => $paramSearch['info']);
        }

        $query = cat_Products::getQuery();
        aida_utility_Query::filterState($query, $state['state']);
        // Имената на полетата са от позволения списък по-горе
        foreach (array_unique($properties) as $property) {
            $query->where("#{$property} = 'yes'");
        }
        if ($generic !== null) $query->where($generic ? "#generic = 'yes'" : "#generic != 'yes'");
        if ($standard !== null) $query->where($standard ? "#isPublic = 'yes'" : "#isPublic = 'no'");
        if (isset($paramSearch['exclude'])) {
            if (countR($paramSearch['exclude'])) {
                $query->notIn('id', $paramSearch['exclude']);
            }
        } elseif (isset($paramSearch)) {
            $query->in('id', array_keys($paramSearch['found']));
        }
        $packQuery = null;
        if ($packFilters) {
            $packQuery = cat_products_Packagings::getQuery();
            foreach ($packFilters as $field => $value) {
                $packQuery->where(array("#{$field} = '[#1#]'", $value));
            }
            $packQuery->show('productId');
            // Подзаявката филтрира преди страницирането и не дублира артикули с няколко опаковки.
            $packFilterQuery = clone $packQuery;
            $packFilterQuery->where('#productId = ' . $query->expr2mysql('#id'));
            $query->where('EXISTS (' . $packFilterQuery->buildQuery() . ')');
        }
        if ($name !== '') {
            // Само LOCATE сканира цялата таблица (над минута в продукцията): пълнотекстовият индекс на
            // ключовите думи стеснява кандидатите, а LOCATE пази буквалното съвпадение в името
            $before = countR($query->where);
            aida_utility_Query::applySearch(plg_Search::normalizeText($name), $query);
            // Къси и чести думи (стоп думите на инсталацията, напр. kraft) индексът не покрива
            $indexed = array_filter(array_slice((array) $query->where, $before), function ($condition) {
                return is_string($condition) && strpos($condition, 'MATCH(') !== false;
            });
            if (!$indexed && $groupId === null && !$packFilters && !isset($paramSearch) && empty($params['force'])) {
                // Точен код (напр. S15) се намира по индекса на кода, без сканиране
                if (!cat_Products::fetch(array("#code = '[#1#]'", $name), 'id')) {

                    return array('tooBroad' => true);
                }
                $query->where(array("#code = '[#1#]'", $name));
            }
            // LOCATE третира % и _ буквално, а заявката ескейпва подадения подниз. Кодът е и в индекса.
            $query->where(array("(LOCATE('[#1#]', #name) > 0 OR LOCATE('[#1#]', #code) > 0)", $name));
        }
        if ($groupId !== null) {
            plg_ExpandInput::applyExtendedInputSearch('cat_Products', $query, $groupId);
        }
        // Общият брой и броят по стойност на първата страница - без страниране на ръка
        if (isset($paramSearch) && $start == 0) {
            $tQuery = clone $query;
            $tQuery->show('id');
            $ids = arr::extractValuesFromArray($tQuery->fetchAll(), 'id');
            $paramSearch['info']['total'] = countR($ids);
            $paramSearch['info']['valueCounts'] = self::countParamValues($paramSearch, $ids);
        }

        $query->orderBy('name', 'ASC');
        $query->orderBy('id', 'ASC');
        $query->startFrom($start);
        $query->limit($limit + 1);

        $query->selectOnReplica();

        $products = array();
        $scanned = 0;
        $nextStart = null;
        while ($rec = $query->fetch()) {
            if ($scanned == $limit) {
                $nextStart = $start + $scanned;
                break;
            }
            $scanned++;
            if (!cat_Products::haveRightFor('single', $rec)) continue;
            $product = array('productId' => (int) $rec->id, 'handle' => '#' . cat_Products::getHandle($rec), 'name' => $rec->name);
            if (!empty($rec->code)) $product['code'] = $rec->code;
            if ($state['state'] !== null) $product['state'] = $rec->state ?? null;
            if (($rec->generic ?? null) == 'yes') $product['generic'] = true;
            if ($standard === null && ($rec->isPublic ?? null) == 'yes') $product['standard'] = true;
            if (isset($paramSearch)) $product['matchedParams'] = $paramSearch['found'][$rec->id] ?? array();
            if ($packQuery) {
                $product['measure'] = isset($rec->measureId) ? cat_UoM::getVerbal($rec->measureId, 'shortName') : null;
                $product['matchingPackagings'] = array();
            }
            $products[] = $product;
        }

        if ($packQuery && $products) {
            // Четем само опаковките на достъпните артикули от текущата страница.
            $packQuery->in('productId', array_column($products, 'productId'));
            $packQuery->show('productId,packagingId,quantity,sizeWidth,sizeHeight,sizeDepth,state');
            $packQuery->orderBy('productId,packagingId,id', 'ASC');
            $packQuery->selectOnReplica();
            $packagings = array();
            while ($packRec = $packQuery->fetch()) {
                $pack = array(
                    'packaging' => cat_UoM::getVerbal($packRec->packagingId ?? null, 'name'),
                    'quantity' => isset($packRec->quantity) ? (float) $packRec->quantity : null,
                    'state' => $packRec->state ?? null,
                );
                foreach (self::PACK_SIZE_FIELDS as $param => $field) {
                    $pack[$param] = isset($packRec->{$field}) ? round(cat_UoM::convertValue($packRec->{$field}, 'm', 'cm'), 9) : null;
                }
                $packagings[$packRec->productId ?? 0][] = $pack;
            }
            foreach ($products as &$product) {
                $product['matchingPackagings'] = $packagings[$product['productId']] ?? array();
            }
            unset($product);
        }

        $res = array('products' => $products, 'nextStart' => $nextStart);
        if (isset($paramSearch)) $res['paramCoverage'] = $paramSearch['info'];

        return $res;
    }


    /**
     * Брой артикули по намерена стойност (с името на параметъра, ако са няколко), до 50 най-чести
     *
     * @param array $paramSearch - @see prepareParamSearch
     * @param array $ids         - артикулите, минали всички филтри
     *
     * @return array - стойност => брой
     */
    protected static function countParamValues($paramSearch, $ids)
    {
        $titles = $paramSearch['info']['params'] ?? array();
        $counts = array();
        foreach ($ids as $id) {
            foreach ($paramSearch['found'][$id] ?? array() as $paramId => $value) {
                $key = (countR($titles) > 1) ? (($titles[$paramId]['en'] ?? $paramId) . ': ' . $value) : $value;
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }
        arsort($counts);

        return array_slice($counts, 0, 50, true);
    }


    /**
     * Филтърът по стойност на параметри - артикулите се търсят в индекса на параметрите. Ползва го и експортът на артикули
     *
     * @param array|object|null $search - paramIds, value, match, valueTo, productHandles
     *
     * @return array|null - null без филтър, грешка или ['found' => ид на артикул => [ид на параметър => стойност], 'info' => ...]
     */
    public static function prepareParamSearch($search)
    {
        $search = is_object($search) ? (array) $search : $search;
        if ($search === null || $search === array()) {

            return null;
        }
        if (!is_array($search)) {

            return aida_Commands::error('invalid_params', 'paramSearch must be an object with paramIds and value');
        }
        $unknown = array_diff(array_keys($search), array('paramIds', 'value', 'match', 'valueTo', 'productHandles'));
        if (countR($unknown)) {

            return aida_Commands::error('invalid_params', 'Not fields of paramSearch: ' . implode(', ', $unknown) . '. Use paramIds, value, match, valueTo, productHandles.');
        }
        $paramIds = $search['paramIds'] ?? null;
        if (!is_array($paramIds) || !countR($paramIds) || countR($paramIds) > 50) {

            return aida_Commands::error('invalid_params', 'paramSearch.paramIds must be an array of 1-50 parameter IDs');
        }
        $match = $search['match'] ?? 'contains';
        if (!in_array($match, array('contains', 'exact', 'gt', 'gte', 'lt', 'lte', 'between', 'any', 'none'), true)) {

            return aida_Commands::error('invalid_params', 'paramSearch.match must be contains, exact, gt, gte, lt, lte, between, any or none');
        }

        if (!cls::load('cat_products_ParamIndex', true) || !method_exists('cat_products_ParamIndex', 'searchProducts')) {
            return aida_Commands::error('unavailable', 'This bgERP version does not support paramSearch. The requested filter could not be applied.', array('reason' => 'unsupported_core'));
        }
        $hasSearchCondition = method_exists('cat_products_ParamIndex', 'getSearchCondition');
        if (!$hasSearchCondition && !in_array($match, array('contains', 'exact'), true)) {
            return aida_Commands::error('unavailable', "This bgERP version supports only contains and exact in paramSearch; it cannot apply {$match}.", array('reason' => 'unsupported_core'));
        }

        // Find filled parameters first, then exclude those products for a negative match.
        $none = ($match == 'none');
        if ($none) {
            $match = 'any';
        }
        $value = trim((string) ($search['value'] ?? ''));
        $valueTo = trim((string) ($search['valueTo'] ?? ''));
        $valid = $hasSearchCondition ? cat_products_ParamIndex::getSearchCondition($value, $match, $valueTo) : $value !== '';
        if (!$valid) {
            $expected = in_array($match, array('contains', 'exact'), true) ? 'a non-empty value' : (($match == 'between') ? 'numbers or dates in value and valueTo' : 'a number or a date in value');

            return aida_Commands::error('invalid_params', "paramSearch.{$match} needs {$expected}");
        }

        $titles = array();
        foreach ($paramIds as $paramId) {
            if (!is_int($paramId) && !(is_string($paramId) && ctype_digit($paramId))) {

                return aida_Commands::error('invalid_params', 'Invalid parameter ID: ' . (is_scalar($paramId) ? $paramId : gettype($paramId)));
            }
            $pRec = cat_Params::fetch((int) $paramId);
            if (!is_object($pRec) || ($pRec->state ?? null) == 'rejected') {

                return aida_Commands::error('invalid_params', "Unknown parameter ID {$paramId}");
            }
            if (!empty($pRec->roles) && !haveRole($pRec->roles)) {

                return aida_Commands::error('forbidden', "No access to parameter ID {$paramId}");
            }
            // Името с групата и мярката на двата езика - Аида отговаря на езика на потребителя
            foreach (array('bg', 'en') as $lg) {
                core_Lg::push($lg);
                try {
                    $titles[(int) $pRec->id][$lg] = cat_Params::fetch($pRec->id, '*', false)->typeExt ?? $pRec->name;
                } finally {
                    core_Lg::pop();
                }
            }
        }

        // Подадените артикули се проверяват изцяло, иначе се търси само в индекса
        $productIds = null;
        $handles = $search['productHandles'] ?? null;
        if ($handles !== null && $handles !== array()) {
            if (!is_array($handles) || countR($handles) > 200) {

                return aida_Commands::error('invalid_params', 'paramSearch.productHandles must be an array of up to 200 product handles (#Art...)');
            }
            $productIds = array();
            foreach ($handles as $handle) {
                if (!is_string($handle) || !preg_match('/^#?art(\d+)$/i', trim($handle), $m) || (int) $m[1] < 1) {

                    return aida_Commands::error('invalid_params', 'Invalid product handle: ' . (is_scalar($handle) ? $handle : gettype($handle)));
                }
                $productIds[(int) $m[1]] = (int) $m[1];
            }

            // Стойностите се четат само за артикулите, които потребителят може да отвори
            $denied = 0;
            foreach ($productIds as $productId) {
                $pRec = cat_Products::fetch($productId);
                if (!$pRec || !cat_Products::haveRightFor('single', $pRec)) {
                    unset($productIds[$productId]);
                    $denied++;
                }
            }
            $productIds = array_values($productIds);
            if (!countR($productIds)) {

                return array('found' => array(), 'info' => array('params' => $titles, 'unavailableProducts' => $denied));
            }
        }

        $found = $hasSearchCondition
            ? cat_products_ParamIndex::searchProducts(array_keys($titles), $value, $match, $productIds, $valueTo)
            : cat_products_ParamIndex::searchProducts(array_keys($titles), $value, $match, $productIds);
        $info = array('params' => $titles);
        if (!empty($denied)) {
            $info['unavailableProducts'] = $denied;
        }
        if (isset($productIds)) {
            $info['checked'] = 'Every given product was checked: unindexed parameters and products without a current index by their stored values, the rest in the index (a closed product keeps its last indexed values).';
        } else {
            if (countR($found['notIndexed'])) {
                $info['notSearched'] = array_values(array_intersect_key($titles, array_flip($found['notIndexed'])));
            }
            if (!empty($found['pending'])) {
                $info['pendingProducts'] = $found['pending'];
            }
            if (isset($info['notSearched']) || isset($info['pendingProducts'])) {
                $info['note'] = 'notSearched parameters are not in the parameter index and pendingProducts await re-indexing; to cover them for known products, repeat with paramSearch.productHandles.';
            }
        }

        if ($none) {
            $info['match'] = 'none: products without any of these parameters';

            // Подадените артикули са проверени изцяло - остават тези без стойност
            if (isset($productIds)) {

                return array('found' => array_fill_keys(array_diff($productIds, array_keys($found['products'])), array()), 'info' => $info);
            }

            // Неиндексиран параметър би върнал и артикулите, които го имат
            if (isset($info['notSearched'])) {

                return aida_Commands::error('invalid_params', 'paramSearch.none needs parameters in the parameter index; notSearched: ' . json_encode($info['notSearched'], JSON_UNESCAPED_UNICODE) . '. Repeat with paramSearch.productHandles.');
            }

            return array('found' => array(), 'exclude' => array_keys($found['products']), 'info' => $info);
        }

        return array('found' => $found['products'], 'info' => $info);
    }
}
