<?php


/**
 * Листовият изглед на модел за AI: минава през истинския конвейер list на класа (права, филтър,
 * скриване на цени при рендера) и връща редовете като таблица (header, rows), а агрегатите - върху цялата селекция.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ListView
{
    const DEFAULT_PER_PAGE = 20;

    const MAX_PER_PAGE = 50;

    const MAX_COLUMNS = 15;

    const MAX_CELL_LENGTH = 150;

    const MAX_ENUM_OPTIONS = 30;

    // Опциите на ключово поле във филтъра се изброяват, ако моделът му има най-много толкова записа
    const MAX_KEY_OPTIONS = 50;

    const MAX_GROUP_ROWS = 200;

    // Най-много толкова групи при разгъване на списъчни полета (и на един ред, и общо)
    const MAX_LIST_GROUPS = 5000;

    // Видове полета, чиято стойност е ид (или списък от ид-та) на друг модел
    const REFERENCE_KINDS = array('key', 'user', 'keylist', 'users');

    // Най-много толкова свързани записа може да намери like по препратка
    const MAX_LIKE_REFERENCES = 1000;

    /**
     * Ред по ред се обхождат най-много толкова записа (агрегати върху ценови полета)
     */
    const ROW_SCAN_LIMIT = 5000;

    const ROW_SCAN_CHUNK = 500;

    const WHERE_OPS = array('eq', 'ne', 'lt', 'lte', 'gt', 'gte', 'between', 'in', 'like', 'startsWith', 'empty', 'notEmpty', 'has');

    const AGGREGATE_OPS = array('count', 'sum', 'avg', 'min', 'max');

    const HIDDEN_CELL = '(hidden)';

    /**
     * Настройки за свързване, които не са данни на листа
     */
    const PRIVATE_FIELDS = array('cams_Cameras' => array('params'));

    /** search със списък: най-много думи и редове на дума */
    const MAX_SEARCH_TERMS = 30;
    const MAX_SEARCH_TERM_ROWS = 200;


    /**
     * Таван на заявката в секунди; без него - DEFAULT_SECONDS
     *
     * @var int|null
     */
    public static $maxSeconds = null;

    const DEFAULT_SECONDS = 5;

    // Таван в секунди за търсенето на крайната дата на страницата (виж limitByDate())
    const DATE_LIMIT_SECONDS = 1;

    /**
     * Функцията за филтъра „през Аида“ на инсталацията
     *
     * @var callable|null
     */
    public static $throughAida = null;


    /**
     * Подготвя листа за команда или подава селекцията на експорта без рендиране на редовете.
     */
    public static function withSelection($params, ?callable $callback = null)
    {
        aida_utility_Query::markListStage('resolve');
        $params = is_array($params) ? $params : array();
        $type = is_string($params['type'] ?? null) ? trim($params['type']) : '';
        if ($type === '' || !cls::load($type, true)) {

            return array('error' => "Unknown type '{$type}'.", 'hint' => 'type');
        }
        $type = cls::getClassName($type);
        $mvc = cls::get($type);

        if (aida_utility_Query::$listTrace !== null) aida_utility_Query::$listTrace->type = get_class($mvc);
        aida_utility_Query::markListStage('access');
        $block = aida_utility_TypeCatalog::getListBlock($type);
        if ($block === 'portal') {
            return array('error' => 'Threads and containers have no list view here.', 'hint' => 'threads');
        }
        if ($block === 'large') {

            return array('error' => "{$type} is too large for a list view.", 'reason' => 'large', 'hint' => 'large', 'hintType' => $type);
        }
        if (($block !== null && $block !== 'big') || !$mvc->haveRightFor('list')) {
            $adminOnly = ($block === 'not_in_menu') ? aida_utility_TypeCatalog::getAdminOnlyError($type) : null;
            if ($adminOnly !== null) {

                return array('error' => $adminOnly, 'reason' => 'admin_only');
            }

            return array('error' => "{$type} has no list view for the executing user.", 'reason' => 'no_rights', 'hint' => 'canList');
        }

        aida_utility_Query::markListStage('validate');
        $opts = self::normalize($mvc, $params);
        if (isset($opts['error'])) {
            if (empty($params['describe'])) return $opts;
            // Не подготвяме неограничен филтър за голям лист или преди проверката за експорт.
            if ($block === 'big' || $callback !== null) {
                $opts['error'] = str_replace('Call with describe=true for the fields.', 'The fields are in fields.', $opts['error']);
                $opts['fields'] = self::describeFields($mvc);

                return $opts;
            }
        } elseif ($block === 'big' && !self::pinsIndexedKey($mvc, $opts)) {
            $keys = self::indexedKeyFields($mvc);
            $error = "{$type} has over a million rows: " . ($keys
                ? 'list it narrowed to one value of an indexed key with filter or where eq: ' . implode(', ', $keys)
                : 'it has no indexed key to narrow the list by');

            return array('error' => $error . '.', 'reason' => 'large') + (empty($mvc->fields['containerId']) ? array() : array('hint' => 'big', 'hintType' => $type));
        }

        $backupVars = Request::$vars;
        $modeDepth = count(Mode::$stack);
        $hadSimplePaging = property_exists($mvc, 'simplePaging') || isset($mvc->simplePaging);
        $simplePaging = $mvc->simplePaging ?? null;
        Mode::push('textDateFormat', 'Y-m-d');
        // Като при отварянето на запис: клетките във вида за модела (хендлъри, бележки вместо хинтове)
        Mode::push('renderForLlm', true);
        try {
            return self::withStatementTimeout($mvc->db, function () use ($mvc, $opts, $callback) {
                if (isset($opts['error'])) {
                    // При ранна грешка подготвяме само формата, без невалидните параметри и без редове.
                    $data = self::prepareListData($mvc, array(), array());

                    return self::withDescription($mvc, $data->listFilter ?? null, $opts);
                }
                $selection = self::prepareSelection($mvc, $opts, $form);
                if (isset($selection['error'])) {
                    if ($callback === null && $opts['describe'] && !isset($selection['filter'])) {
                        return self::withDescription($mvc, $form, $selection);
                    }

                    return $selection;
                }
                if ($callback !== null) return $callback($mvc, $selection['data'], $opts);

                return self::execute($mvc, $selection['data'], $opts);
            });
        } catch (aida_exception_Timeout $e) {

            return array('error' => 'The query exceeded the time limit. Narrow it with where or filter on an indexed field: ' . implode(', ', self::getIndexedFields($mvc)) . '.', 'reason' => 'timeout');
        } finally {
            while (count(Mode::$stack) > $modeDepth) Mode::pop();
            Request::$vars = $backupVars;
            if ($hadSimplePaging) {
                $mvc->simplePaging = $simplePaging;
            } else {
                unset($mvc->simplePaging);
            }
        }
    }


    /**
     * При грешка използваме вече подготвената форма, без да изпълняваме филтъра втори път.
     */
    protected static function prepareSelection($mvc, $opts, &$form = null)
    {
        if (!empty($opts['searchAny'])) {

            return self::prepareAnySearch($mvc, $opts, $form);
        }
        $data = self::prepareFilteredData($mvc, $opts, $form);
        if (isset($data['error'])) {

            return $data;
        }

        if (isset($data['unknownFilter'])) {
            if (!$data['knownFilter']) {

                return array('error' => 'This type has no list filter, so ' . implode(' and ', $data['unknownFilter']) . ' cannot be used. List it without them and narrow with where.');
            }

            // Валидните полета веднага: иначе моделът губи едно извикване за describe
            return array('error' => 'Unknown filter fields: ' . implode(', ', $data['unknownFilter']) . '. This type\'s filter fields are: '
                . implode(', ', $data['knownFilter']) . '; describe=true shows their options.');
        }
        $data = $data['data'];

        if (self::isSlowSearch($mvc, $data)) {
            $slow = array('error' => 'The search keywords are too short or too common: this search would scan the whole table. '
                . 'Use a longer distinctive keyword, or drop search and narrow with filter or where.', 'reason' => 'slow');

            // Полетата и филтърът не зависят от търсенето - иначе моделът няма с какво да стесни
            return $opts['describe'] ? $slow + self::describeSelection($mvc, $data, $opts) : $slow;
        }

        $where = self::applyWhere($mvc, $data->query, $opts['where']);
        if (isset($where['error'])) {

            return $where;
        }
        if (!empty($opts['throughAida'])) {
            if (!self::$throughAida) return array('error' => 'throughAida is not available in this system.');
            call_user_func(self::$throughAida, $data->query, 'containerId', $opts['throughAida']);
        }
        self::releaseDateIndex($mvc, $data->query);
        if (countR($opts['sort'])) {
            $data->query->orderBy = array();
            foreach ($opts['sort'] as $i => $sort) {
                $path = self::refPath($mvc, $sort['field']);
                if ($path) {
                    $data->query->XPR("aiSort{$i}", 'varchar', self::refExpression($path));
                    $data->query->orderBy("aiSort{$i}", $sort['dir']);
                    continue;
                }
                $data->query->orderBy(self::comparableSortField($mvc, $data, $sort['field']), $sort['dir']);
            }
            // При равни стойности редът и страниците иначе се менят от заявка на заявка
            if (!in_array('id', array_column($opts['sort'], 'field'), true)) {
                $data->query->orderBy('id', 'ASC');
            }
        }

        return array('data' => $data);
    }


    /**
     * Полето за сортиране на сума на сделка: сумите преди еврозоната са в старата базова валута,
     * затова се сравняват превърнати в новата, иначе 240 000 BGN излиза пред 205 725 EUR
     *
     * @param core_Mvc $mvc
     * @param stdClass $data
     * @param string   $field
     *
     * @return string
     */
    protected static function comparableSortField($mvc, $data, $field)
    {
        if (!($mvc instanceof deals_DealMaster) || strpos($field, 'amount') !== 0
            || ($mvc->fields[$field]->kind ?? null) !== 'FLD' || ($mvc->fields['valior']->kind ?? null) !== 'FLD'
            || !core_Packs::isInstalled('acc')) {

            return $field;
        }
        $date = (string) acc_Setup::getEurozoneDate();
        if ($date === '') {

            return $field;
        }
        $old = acc_Periods::getBaseCurrencyCode(dt::addDays(-1, $date, false));
        $new = acc_Periods::getBaseCurrencyCode($date);
        if ($old === $new) {

            return $field;
        }
        $rate = (float) currency_CurrencyRates::convertAmount(1, $date, $new, $old);
        if ($rate <= 0) {

            return $field;
        }
        $name = 'aiComparable' . ucfirst($field);
        $data->query->XPR($name, 'double', "IF(#valior < '" . $mvc->db->escape($date) . "', #{$field} / " . sprintf('%.10F', $rate) . ", #{$field})");
        $data->aiSortNote = "Sorted by {$field} in {$new}: amounts dated before {$date} are stored in {$old} and were divided by {$rate} for the order only; the shown values are unchanged.";

        return $name;
    }


    /**
     * Дали търсенето по думи би обходило цялата таблица (plg_Search: само къси/чести думи в голяма таблица)
     *
     * Някои модели (planning_Tasks, email_Incomings) вдигат isSlowQuery безусловно, само за да се броят
     * редовете на порции (core_QueryCnts): без търсене това не е отказ, пази лимитът за време на заявката.
     */
    protected static function isSlowSearch($mvc, $data)
    {
        if (empty($data->query->isSlowQuery)) return false;
        $field = $mvc->searchInputField ?? 'search';
        $rec = is_object($data->listFilter ?? null) ? ($data->listFilter->rec ?? null) : null;

        return is_object($rec) && trim((string) ($rec->{$field} ?? '')) !== '';
    }


    /**
     * Еднакви полета и опции при успех и грешка, без отказаният филтър да изглежда приложен.
     */
    private static function withDescription($mvc, $form, $result)
    {
        $result['fields'] = self::describeFields($mvc);
        $result['filter'] = self::describeFilter($form);
        if (isset($result['error'])) {
            // Сменяме само крайната подсказка, а не цитирана част от подадената стойност.
            $hints = array(
                ' Call with describe=true for the fields.' => '',
                '; describe=true shows their options.' => '.',
                ' Check the allowed values with describe:true.' => '',
                'pass its id from describe=true.' => 'pass its id from the filter options.',
                'see describe=true.' => 'see the filter options.',
            );
            foreach ($hints as $hint => $replacement) {
                if (substr($result['error'], -strlen($hint)) === $hint) {
                    $result['error'] = substr($result['error'], 0, -strlen($hint)) . $replacement;
                    break;
                }
            }
        }

        return $result;
    }


    /** Selection metadata shared by list reads and file exports. */
    public static function describeSelection($mvc, $data, $opts)
    {
        $res = array('type' => $mvc->className, 'title' => tr($mvc->title ?? $mvc->className));

        if ($opts['describe']) {
            $res = self::withDescription($mvc, $data->listFilter ?? null, $res);
        }
        $applied = self::appliedFilter($data->listFilter ?? null, $data->aiUserFilterLabels ?? array());
        if ($opts['rejected'] ?? false) {
            $applied .= ($applied !== '' ? '; ' : '') . 'rejected=true (withdrawn only)';
        }
        if ($applied !== '') {
            $res['appliedFilter'] = $applied;
        }
        if (!empty($data->aiSortNote)) {
            $res['sortNote'] = $data->aiSortNote;
        }
        if (!empty($data->aiSearchNote)) {
            $res['searchNote'] = $data->aiSearchNote;
        }

        return $res;
    }


    protected static function execute($mvc, $data, $opts)
    {
        aida_utility_Query::markListStage('describe');
        $res = self::describeSelection($mvc, $data, $opts);

        if (countR($opts['aggregate'])) {
            aida_utility_Query::markListStage('aggregate');
            // Условията преди извличане (напр. без оттеглените) важат и за тоталите, както за редовете
            $aggData = clone $data;
            $aggData->query = clone $data->query;
            $aggRes = null;
            $mvc->invoke('BeforePrepareListRecs', array(&$aggRes, $aggData));
            $agg = self::aggregate($mvc, $aggData->query, $opts);
            if (isset($agg['error'])) {

                return $agg + array_intersect_key($res, array('fields' => true, 'filter' => true));
            }
            $res['aggregate'] = $agg;
        }

        if ($opts['rows']) {
            aida_utility_Query::markListStage('fetch');
            $res = array_merge($res, self::fetchPage($mvc, $data, $opts));
        }

        aida_utility_Query::markListStage('format');
        return $res;
    }


    /**
     * Подготвя полетата и филтъра на листа с подадените стойности, както при изпращане от UI
     *
     * @return array ['data' => stdClass] | ['unknownFilter' => [...]] | ['error' => ...]
     */
    protected static function prepareFilteredData($mvc, $opts, &$form = null)
    {
        $vars = $opts['filter'];
        $userLabels = array();
        if ($opts['search'] !== null) {
            $vars['search'] = $opts['search'];
        }
        // Търсене в лист без поле за търсене във филтъра: по ключовите думи или текстовите полета на модела
        $ownSearch = null;

        if (countR($vars)) {
            // Подразбиращите се стойности на формата, върху тях подадените - като изпращане на филтъра
            $initial = self::prepareListData($mvc, array(), $opts['columns']);
            $form = $initial->listFilter ?? null;
            $known = is_object($form) ? array_keys(self::getFilterFields($form)) : array();
            $unknown = array_diff(array_keys($vars), $known);
            // Полето за търсене на формата може да е с друго име (searchInputField)
            $searchField = $mvc->searchInputField ?? 'search';
            if (in_array('search', $unknown, true) && $searchField !== 'search' && in_array($searchField, $known, true) && !isset($vars[$searchField])) {
                $vars[$searchField] = $vars['search'];
                unset($vars['search']);
                $unknown = array_diff($unknown, array('search'));
            }
            if (in_array('search', $unknown, true) && is_scalar($vars['search']) && trim((string) $vars['search']) !== '') {
                $ownSearch = trim((string) $vars['search']);
                unset($vars['search']);
                $unknown = array_diff($unknown, array('search'));
            }
            if (!is_object($form) && countR($vars)) {

                return array('error' => "{$mvc->className} has no list filter; use where instead.");
            }
            if (countR($unknown)) {

                return array('unknownFilter' => array_values($unknown), 'knownFilter' => $known);
            }
        }

        if (countR($vars)) {
            foreach ($vars as $name => $value) {
                $label = null;
                $users = self::usersFilterValue($form->fields[$name] ?? null, $value, $label);
                if (is_array($users) && isset($users['error'])) {

                    return array('error' => "filter {$name}: " . $users['error']);
                }
                $key = self::keyFilterValue($form->fields[$name] ?? null, $users);
                if (is_array($key) && isset($key['error'])) {

                    return array('error' => "filter {$name}: " . $key['error']);
                }
                $vars[$name] = $key;
                if ($label !== null) {
                    $userLabels[$name][$users] = $label;
                }
            }
            $vars = array_merge(aida_utility_FormValues::collectFormValuesForResubmit($form), $vars);
            $vars['Cmd'] = array('default' => 1);
        }

        // Кошът на листа - plg_Rejected и doc_DocumentPlg го четат от заявката при извличането на редовете
        if ($opts['rejected']) {
            $vars['Rejected'] = 1;
        }

        $data = self::prepareListData($mvc, $vars, $opts['columns']);
        $form = $data->listFilter ?? null;
        $data->aiUserFilterLabels = $userLabels;
        if ($ownSearch !== null) {
            $note = self::applyOwnSearch($mvc, $data->query, $ownSearch);
            if (is_array($note)) {

                return $note;
            }
            $data->aiSearchNote = $note;
        }

        // Отказан филтър би променил и редовете, и сумите.
        $dropped = self::droppedFilter($form, $opts['filter']);
        if ($dropped !== null) {

            return $dropped;
        }

        return array('data' => $data);
    }


    /**
     * search със списък: всяка дума се търси с пълния филтър, после листът е обединението на намерените редове
     *
     * @return array ['data' => stdClass] | ['error' => ...]
     */
    protected static function prepareAnySearch($mvc, $opts, &$form = null)
    {
        $ids = $missing = array();
        foreach ($opts['searchAny'] as $term) {
            $one = self::prepareSelection($mvc, array('searchAny' => array(), 'search' => $term) + $opts, $form);
            if (isset($one['error'])) {
                $one['error'] = "search '{$term}': " . $one['error'];

                return $one;
            }
            $termData = clone $one['data'];
            $termData->query = clone $one['data']->query;
            $res = null;
            $mvc->invoke('BeforePrepareListRecs', array(&$res, $termData));
            $termData->query->show('id');
            $termData->query->limit(self::MAX_SEARCH_TERM_ROWS + 1);
            $found = 0;
            while ($rec = $termData->query->fetch()) {
                $ids[(int) $rec->id] = (int) $rec->id;
                $found++;
            }
            if ($found > self::MAX_SEARCH_TERM_ROWS) {

                return array('error' => "search '{$term}' matches over " . self::MAX_SEARCH_TERM_ROWS . ' rows: use a more distinctive keyword for it.');
            }
            if (!$found) $missing[] = $term;
        }

        $selection = self::prepareSelection($mvc, array('searchAny' => array(), 'search' => null) + $opts, $form);
        if (isset($selection['error'])) return $selection;
        $data = $selection['data'];
        if ($ids) {
            $data->query->in('id', array_values($ids));
        } else {
            $data->query->where('1=2');
        }
        $data->aiSearchNote = 'Rows matching any of the ' . countR($opts['searchAny']) . ' search keywords'
            . ($missing ? '; no match for: ' . implode('; ', $missing) : '') . '.';

        return $selection;
    }


    /**
     * search в лист без поле за търсене: ключовите думи (plg_Search), иначе всяка дума в някое текстово поле
     *
     * @return string|array бележката за отговора или ['error' => ...]
     */
    protected static function applyOwnSearch($mvc, $query, $search)
    {
        if (isset($mvc->fields['searchKeywords']) && cls::load('plg_Search', true)) {
            plg_Search::applySearch($search, $query);

            return 'This list filter has no search field: search matched the keywords of the records.';
        }
        $fields = array();
        foreach ($mvc->fields as $name => $field) {
            if (($field->kind ?? null) !== 'FLD' || !empty($field->crypt) || self::isSensitive($name, $field, $mvc)) continue;
            $Type = $field->type ?? null;
            if ($Type instanceof type_Varchar || $Type instanceof type_Text || $Type instanceof type_Richtext) {
                $fields[] = $name;
            }
        }
        if (!$fields) {

            return array('error' => "{$mvc->className} has no search in its list filter and no text fields to search; narrow with where.");
        }
        $conds = array();
        foreach ($fields as $name) {
            $conds[] = "#{$name} LIKE '%[#1#]%'";
        }
        foreach (preg_split('/\s+/u', $search) as $word) {
            if ($word === '') continue;
            $query->where(array('(' . implode(' OR ', $conds) . ')', $word));
        }

        $shown = array_slice($fields, 0, 4);
        $more = countR($fields) > countR($shown) ? ' and ' . (countR($fields) - countR($shown)) . ' more text fields' : '';

        return 'This list filter has no search field: each search word matched one of ' . implode(', ', $shown) . $more . '.';
    }


    /**
     * Грешка за първия отхвърлен или изпуснат филтър, иначе null
     *
     * @param core_Form|null $form
     * @param array          $requested подадените стойности на филтъра
     * @return array|null ['error' => ..., 'hint' => ...]
     */
    protected static function droppedFilter($form, $requested)
    {
        if (!is_object($form)) {

            return null;
        }
        $rec = $form->rec ?? null;
        foreach ((array) $requested as $name => $value) {
            if ($value === null || $value === '' || $value === array()) continue;
            $accepted = is_object($rec) ? ($rec->{$name} ?? null) : null;
            // setDefault() след input() може да попълни отново поле с грешка. Предупрежденията не са отказ.
            $error = $form->errors[$name] ?? null;
            if ($accepted !== null && $accepted !== '' && (!$error || !empty($error->ignorable))) continue;

            $Type = $form->fields[$name]->type ?? null;
            $mvc = is_object($Type) ? ($Type->params['mvc'] ?? null) : null;
            $shown = is_scalar($value) ? "'" . mb_substr((string) $value, 0, self::MAX_CELL_LENGTH) . "'" : 'the value';
            $error = "filter {$name}: {$shown} was not accepted by the list form.";

            return $mvc ? array('error' => $error, 'hint' => 'lookup', 'hintType' => $mvc) : array('error' => $error . ' Check the allowed values with describe:true.');
        }

        return null;
    }


    /**
     * Ник-ове в поле за потребители на филтъра -> keylist (за един потребител - ид); ключовете на опциите (all_users) остават
     *
     * @param string|null $label описание на комбинирания избор за appliedFilter
     *
     * @return mixed стойността за Request или ['error' => ...]
     */
    protected static function usersFilterValue($field, $value, &$label = null)
    {
        $Type = is_object($field) ? ($field->type ?? null) : null;

        // Поле за един потребител (напр. търговец): формата приема ид, ник-ът би бил пренебрегнат
        // Ник-овете може да съдържат "_", затова само ключ "екип_потребител" минава без преобразуване
        if ($Type instanceof type_User && is_string($value) && trim($value) !== '' && !ctype_digit(trim($value)) && !preg_match('/^\d+_\d+$/', trim($value))) {
            $Type->prepareOptions();
            if (isset($Type->options[$value])) {

                return $value;
            }
            $id = aida_utility_UserNicks::resolveFilter($value, 'user');

            return is_array($id) ? array('error' => "'{$value}' is not a user nick. Use " . aida_Commands::name('users.search') . ' to find the nick.') : $id;
        }
        if ($Type instanceof type_Users && is_array($value)) {
            $keys = array_keys(self::fieldOptions($field));

            return array('error' => 'give option keys or nicks separated by commas as one string, not a list' . (countR($keys) ? ' (options: ' . implode(', ', array_map(array(get_called_class(), 'optionKeyText'), $keys)) . ')' : '') . '.');
        }
        if (!($Type instanceof type_Users) || !is_string($value) || keylist::isKeylist($value)) {

            return $value;
        }
        $Type->prepareOptions();
        if (isset($Type->options[$value]) || preg_match('/^\d+_\d+$/', $value)) {

            return $value;
        }
        $ids = array();
        $labels = array();
        $allUsers = false;
        foreach (array_filter(array_map('trim', explode(',', $value)), 'strlen') as $nick) {

            // Няколко екипа (и ник-ове) наведнъж: членовете на всяка опция се събират; ключът може да е в кавички, както го показва describe
            $nick = trim($nick, '"\'');
            if (isset($Type->options[$nick]) && is_object($Type->options[$nick]) && !empty($Type->options[$nick]->keylist)) {
                // „Всички“ включва и редовете без потребител. Останалите стойности също трябва да са валидни.
                if ($nick === 'all_users') {
                    $allUsers = true;
                    continue;
                }
                foreach (keylist::toArray($Type->options[$nick]->keylist) as $id) {
                    $ids[$id] = $id;
                }
                $labels[$nick] = $Type->options[$nick]->title ?? $nick;
                continue;
            }
            $id = aida_utility_UserNicks::resolveFilter($nick, 'users');
            if (is_array($id)) {
                $keys = array_keys(self::fieldOptions($field));
                // Изборът "всички" се дава по роли: без него листът показва само видимото за потребителя
                if ($nick === 'all_users') {

                    return array('error' => "this user's roles do not allow 'all_users' here"
                        . (countR($keys) ? '; the allowed choices are: ' . implode(', ', array_map(array(get_called_class(), 'optionKeyText'), $keys)) : '; only their own records can be chosen')
                        . '. Records of other users stay hidden: do not retry, and say that a "none found" covers only what this user may see.');
                }

                return array('error' => "'{$nick}' is neither a user nick nor an option" . (countR($keys) ? ' (' . implode(', ', array_map(array(get_called_class(), 'optionKeyText'), $keys)) . ')' : '') . '.');
            }
            $ids[$id] = $id;
            $labels['@' . $id] = '@' . ltrim($nick, '@');
        }

        if (!$allUsers && $labels && strpos($value, ',') !== false) {
            $label = implode(', ', $labels);
        }

        return $allUsers ? 'all_users' : keylist::fromArray($ids);
    }


    /**
     * prepareListFields и prepareListFilter с изолиран Request
     */
    protected static function prepareListData($mvc, $vars, $columns)
    {
        Request::$vars = array();
        foreach ($vars as $name => $value) {
            Request::push(array($name => $value));
        }

        $data = new stdClass();
        $data->action = 'list';
        aida_utility_Query::markListStage('scope');
        $data->query = $mvc->getQuery();
        aida_utility_Query::markListStage('filter');
        $mvc->prepareListFields($data);
        $data->listFields = arr::make($data->listFields ?? array(), true);
        foreach ($columns as $name) {
            if (!isset($data->listFields[$name])) {
                $data->listFields[$name] = $mvc->fields[$name]->caption ?? $name;
            }
        }
        $mvc->prepareListFilter($data);

        return $data;
    }


    /**
     * Една страница от листа: пагиниране без брояч, редове през рендера; с fullText и пълният текст на всеки ред
     */
    protected static function fetchPage($mvc, $data, $opts)
    {
        $perPage = $opts['perPage'];
        $mvc->prepareListPager($data);
        if (empty($data->pager)) {
            $data->pager = cls::get('core_Pager');
        }
        $data->pager->itemsPerPage = $perPage;
        $data->pager->page = $opts['page'] + 1;
        // Иначе непълната последна страница се слива с предходната и редовете ѝ остават недостижими
        $data->pager->exactPaging = true;

        // Без SQL_CALC_FOUND_ROWS и без COUNT(*) на цялата селекция (6 s при 200 хил. реда): hasMore идва от допълнителните редове.
        // При useCacheForPager pager-ът брои, но до SEARCH_LIMIT
        $mvc->simplePaging = true;
        $data->pager->skipItemsCount = true;
        self::limitByDate($mvc, $data->query, ($opts['page'] + 2) * $perPage);
        $mvc->prepareListRecs($data);

        // Страница след последната: pager-ът, ако брои, я сменя с последната; без брояч идва празна
        $recs = (array) ($data->recs ?? array());
        $uncounted = ($data->pager->itemsCount ?? null) === PHP_INT_MAX;
        if ((int) $data->pager->page !== $opts['page'] + 1 || ($uncounted && $opts['page'] > 0 && !countR($recs))) {

            return array('page' => $opts['page'], 'hasMore' => false, 'header' => array(), 'rows' => array(), 'count' => 0, 'note' => 'This page is past the last one.');
        }

        $hasMore = countR($recs) > $perPage;
        $data->recs = array_slice($recs, 0, $perPage, true);

        aida_utility_Query::markListStage('render');
        $mvc->prepareListRows($data);
        self::verbalizeIconCells($mvc, $data);
        // Заглавията отпреди рендера (сортирането им добавя връзки), колоните - след него
        $captions = arr::make($data->listFields ?? array(), true);
        self::renderTable($mvc, $data);

        $isDocument = cls::haveInterface('doc_DocumentIntf', $mvc);
        $listFields = arr::make($data->listFields ?? array(), true);
        // Записите вече имат водещ id; при документите водещ е docHandle.
        if (!$isDocument) unset($listFields['id']);
        $columns = self::listColumns($listFields, $captions, $opts['columns'] ?? array());
        // Папките винаги са с хендъла си, за да служат за контекст на инструментите; другите ключове - при refs
        $refColumns = array();
        foreach (array_keys($columns) as $i => $name) {
            $target = aida_utility_References::getTarget($mvc->getFieldType($name, false));
            if (is_array($target) && ($opts['refs'] || $target['kind'] === 'folder')) {
                $refColumns[$i + 1] = array('name' => $name, 'target' => $target);
                $columns[$name] = aida_utility_References::caption($target, $columns[$name]);
            }
        }
        $body = $texts = array();
        foreach ($data->recs as $id => $rec) {
            $cells = array($isDocument ? '#' . $mvc->getHandle($id) : (string) $id);
            $cells = array_merge($cells, self::rowCells($data->rows[$id] ?? null, $columns));
            $fullCells = !empty($opts['fullText']) ? self::rowCells($data->rows[$id] ?? null, $columns, PHP_INT_MAX) : array();
            foreach ($refColumns as $i => $ref) {
                $refCell = aida_utility_References::cell($ref['target'], $rec->{$ref['name']} ?? null, $cells[$i]);
                if ($fullCells) {
                    // Късите клетки вече са готови; дългите се съпоставят без съкращаване, със същите препратки.
                    $fullCells[$i - 1] = $fullCells[$i - 1] === $cells[$i] ? $refCell
                        : aida_utility_References::cell($ref['target'], $rec->{$ref['name']} ?? null, $fullCells[$i - 1]);
                }
                $cells[$i] = $refCell;
            }
            if (!$isDocument) {
                $cells[] = implode(' ', aida_utility_RecordAccess::getActions($mvc, $rec));
            }
            // Видимите клетки с препратките след скриването от рендера, преди съкращаване
            if (!empty($opts['fullText'])) $texts[] = $cells[0] . ' ' . str_replace('\\|', '|', implode(' ', $fullCells));
            $body[] = $cells;
        }

        return array(
            'page'    => $opts['page'],
            'hasMore' => $hasMore,
            'header'  => self::listHeader($columns, $isDocument),
            'rows'    => $body,
            'count'   => countR($body),
        ) + (empty($opts['fullText']) ? array() : array('texts' => $texts));
    }


    /**
     * Колоните на таблица от listFields: без служебните (_rowTools), с четими заглавия
     *
     * @param array|string $listFields
     * @param array        $captions   заглавията отпреди рендера
     * @param array        $keep       поисканите колони - остават, а над лимита отпадат колоните по подразбиране
     *
     * @return array име => заглавие
     */
    public static function listColumns($listFields, $captions = array(), $keep = array())
    {
        $columns = array();
        foreach (arr::make($listFields, true) as $name => $caption) {
            if (!is_string($name) || $name === '' || $name[0] === '_') continue;
            $title = self::captionText($captions[$name] ?? $caption);
            $columns[$name] = ($title === '') ? $name : $title;
        }

        $keep = array_intersect_key($columns, array_flip((array) $keep));
        $free = self::MAX_COLUMNS - countR($keep);
        foreach ($columns as $name => $title) {
            if (isset($keep[$name])) continue;
            if ($free > 0) {
                $free--;
            } else {
                unset($columns[$name]);
            }
        }

        return array_slice($columns, 0, self::MAX_COLUMNS, true);
    }


    /**
     * Заглавия на листа. Еднаквите надписи след превода и препратките получават и името на полето.
     *
     * @param array $columns име на поле => видим надпис
     * @param bool  $isDocument
     *
     * @return array
     */
    protected static function listHeader($columns, $isDocument)
    {
        $header = array_merge(array($isDocument ? 'docHandle' : 'id'), array_values($columns));
        if (!$isDocument) $header[] = 'actions';
        $counts = array_count_values($header);
        foreach (array_keys($columns) as $i => $name) {
            $title = $header[$i + 1];
            if ($counts[$title] === 1) continue;
            do {
                $title .= " [{$name}]";
            } while (isset($counts[$title]));
            $header[$i + 1] = $title;
        }

        return $header;
    }


    /**
     * Изборите, показани само с иконка (напр. крушката на plg_State2), получават текста си
     */
    protected static function verbalizeIconCells($mvc, $data)
    {
        foreach ((array) ($data->rows ?? array()) as $id => $row) {
            $rec = $data->recs[$id] ?? null;
            if (!is_object($row) || !is_object($rec)) continue;
            foreach (array_keys(arr::make($data->listFields ?? array(), true)) as $name) {
                if (!isset($row->{$name}) || !isset($rec->{$name}) || $rec->{$name} === '') continue;
                if (!($mvc->getFieldType($name, false) instanceof type_Enum) || self::cellText($row->{$name}) !== '') continue;
                $row->{$name} = $mvc->getVerbal($rec, $name);
            }
        }
    }


    /**
     * Клетките на вербален ред по колоните
     */
    public static function rowCells($row, $columns, $maxLength = self::MAX_CELL_LENGTH)
    {
        $cells = array();
        foreach (array_keys($columns) as $name) {
            $cells[] = self::cellText(is_object($row) ? ($row->{$name} ?? '') : '', $maxLength);
        }

        return $cells;
    }


    /**
     * Рендерът на таблицата като в renderList_(): хуковете му скриват стойностите в редовете
     */
    protected static function renderTable($mvc, $data)
    {
        setPartIfNot($data, 'listTableMvc', clone $mvc);
        $data->hideListFieldsIfEmpty = arr::make($mvc->hideListFieldsIfEmpty ?? null, true);
        $mvc->renderListTable($data);
    }


    /**
     * Агрегати върху цялата селекция: SQL, а при ценови полета, които потребителят не вижда
     * навсякъде - ред по ред през рендера
     */
    protected static function aggregate($mvc, $query, $opts)
    {
        $query->orderBy = array();
        $query->limit = null;
        $query->start = null;

        $hiddenPrices = false;
        foreach ($opts['aggregate'] as $agg) {
            if ($agg['field'] !== null && self::isHiddenPriceField($mvc, $agg['field'])) {
                $hiddenPrices = true;
            }
        }

        // Условие върху израз отива в HAVING, а при агрегат то филтрира групите, не редовете
        $probe = clone $query;
        $byRow = $hiddenPrices || !empty($probe->getWhereAndHaving()->h);
        foreach ($opts['groupBy'] as $group) {
            if (self::isHiddenPriceField($mvc, $group['field'])) {

                return array('error' => "Cannot group by {$group['field']}: its values are hidden for the executing user.");
            }
        }

        $groups = $byRow ? self::aggregateByRow($mvc, clone $query, $opts, $hiddenPrices) : self::aggregateSql($mvc, clone $query, $opts);
        if (isset($groups['error'])) {

            return $groups;
        }

        $res = array();
        if (countR($opts['groupBy'])) {
            $res['groups'] = self::groupsTable($mvc, $groups['groups'], $opts);
            $res['groupCount'] = countR($groups['groups']);
            if (!empty($groups['totalGroups'])) {
                $res['groupCount'] = $groups['totalGroups'];
                $res['groupsShown'] = countR($groups['groups']);
                $res['groupsNote'] = 'Only the ' . countR($groups['groups']) . " largest groups by the first aggregate of {$groups['totalGroups']} are shown. For the rest narrow the selection, e.g. with gte/lt ranges on the grouped field.";
            }
            if (isset($opts['groupBy'][1]) && $opts['groupBy'][0] === $opts['groupBy'][1] && self::isListGroup($mvc, $opts['groupBy'][0])) {
                $res['groupsNote'] = trim(($res['groupsNote'] ?? '') . ' Grouping twice by the same list field gives ordered pairs, including each member with itself. A-B and B-A cover the same rows. Do not add them together. Group by the field once for totals per member.');
            }
        } else {
            $res = self::formatValues(reset($groups['groups']) ?: array(), $opts['aggregate']);
        }
        if ($hiddenPrices) {
            $res['hiddenRows'] = $groups['hiddenRows'];
        }
        foreach ($opts['aggregate'] as $agg) {
            if ($agg['field'] !== null && in_array($agg['field'], self::getPriceFields($mvc), true) && core_Packs::isInstalled('acc')) {
                $res += self::baseCurrencyInfo($mvc, $query);
                break;
            }
        }

        return $res;
    }


    /**
     * Основната валута на сумите: тази на периода на вальора, която може да се сменя (напр. BGN -> EUR)
     */
    protected static function baseCurrencyInfo($mvc, $query)
    {
        if (($mvc->fields['valior']->kind ?? null) !== 'FLD') {

            return array('baseCurrency' => acc_Periods::getBaseCurrencyCode());
        }
        $range = clone $query;
        $range->XPR('aiMinValior', 'varchar', 'MIN(#valior)');
        $range->XPR('aiMaxValior', 'varchar', 'MAX(#valior)');
        $range->show('aiMinValior,aiMaxValior');
        $rec = self::withStatementTimeout($mvc->db, function () use ($range) {

            return $range->fetch();
        });
        if (!is_object($rec) || empty($rec->aiMinValior)) {

            return array('baseCurrency' => acc_Periods::getBaseCurrencyCode());
        }
        $codes = array_unique(array(acc_Periods::getBaseCurrencyCode($rec->aiMinValior), acc_Periods::getBaseCurrencyCode($rec->aiMaxValior)));
        if (countR($codes) === 1) {

            return array('baseCurrency' => reset($codes));
        }

        return array('baseCurrency' => implode(', ', $codes),
            'currencyNote' => 'The base currency changed within the selection and amounts are summed as stored; group by valior (year or month) to separate them.');
    }


    /**
     * Агрегати и групиране в базата (на репликата)
     */
    protected static function aggregateSql($mvc, $query, $opts)
    {
        $plainQuery = clone $query;
        $show = array();
        foreach ($opts['groupBy'] as $i => $group) {
            $query->XPR("aiGrp{$i}", 'varchar', self::groupExpression($mvc, $group));
            $query->groupBy("aiGrp{$i}");
            $show[] = "aiGrp{$i}";
        }
        // Един и същ списък се пази с различен запис или ред на ключовете: групите му се сливат след заявката
        $listGroups = false;
        foreach ($opts['groupBy'] as $group) {
            if (self::isListGroup($mvc, $group)) $listGroups = true;
        }
        foreach ($opts['aggregate'] as $i => $agg) {
            $expr = ($agg['op'] === 'count') ? 'COUNT(*)' : strtoupper($agg['op']) . "(#{$agg['field']})";
            $query->XPR("aiAgg{$i}", 'double', $expr);
            $show[] = "aiAgg{$i}";
            if ($listGroups && $agg['op'] === 'avg') {
                // Средното на слети групи се смята от сбора и броя им
                $query->XPR("aiSum{$i}", 'double', "SUM(#{$agg['field']})");
                $query->XPR("aiCnt{$i}", 'double', "COUNT(#{$agg['field']})");
                $show[] = "aiSum{$i}";
                $show[] = "aiCnt{$i}";
            }
        }
        $query->show(implode(',', $show));
        $topQuery = clone $query;
        if ($listGroups) {
            // Членовете се сумират от всички комбинации, затова не се режат най-големите
            $query->limit(self::ROW_SCAN_LIMIT + 1);
        } elseif (countR($opts['groupBy'])) {
            $query->limit(self::MAX_GROUP_ROWS + 1);
        }

        $rows = self::fetchOnReplica($mvc, $query);
        $totalGroups = null;
        if ($listGroups && countR($rows) > self::ROW_SCAN_LIMIT) {

            return array('error' => 'Over ' . self::ROW_SCAN_LIMIT . ' combinations of list values. Narrow the selection.');
        }
        if (!$listGroups && countR($rows) > self::MAX_GROUP_ROWS) {

            // Над лимита - най-големите групи по първия агрегат и общият брой на групите
            $topQuery->orderBy('aiAgg0', 'DESC');
            $topQuery->limit(self::MAX_GROUP_ROWS);
            $rows = self::fetchOnReplica($mvc, $topQuery);
            $totalGroups = self::countGroups($mvc, $plainQuery, $opts);
        }

        $groups = array();
        foreach ($rows as $rec) {
            $raw = array();
            foreach (array_keys($opts['groupBy']) as $i) {
                $raw[$i] = $rec->{"aiGrp{$i}"} ?? null;
            }
            $values = $parts = array();
            foreach ($opts['aggregate'] as $i => $agg) {
                $values[$i] = $rec->{"aiAgg{$i}"} ?? null;
                $parts[$i] = array($rec->{"aiSum{$i}"} ?? null, $rec->{"aiCnt{$i}"} ?? null);
            }
            $keys = self::groupKeys($mvc, $opts['groupBy'], $raw);
            if (isset($keys['error'])) {

                return $keys;
            }
            foreach ($keys as $key) {
                $hash = json_encode($key);
                if (isset($groups[$hash])) {
                    self::mergeGroup($groups[$hash], $values, $parts, $opts['aggregate']);
                } else {
                    $groups[$hash] = array('key' => $key, 'values' => $values, 'parts' => $parts);
                }
            }
            if (countR($groups) > self::MAX_LIST_GROUPS) {

                return self::tooManyListGroups();
            }
        }
        if (!countR($opts['groupBy']) && !countR($groups)) {
            $groups['[]'] = array('key' => array(), 'values' => array());
        }
        $groups = array_map(function ($g) { return $g['values'] + array('_key' => $g['key']); }, $groups);
        if ($listGroups) {
            list($groups, $totalGroups) = self::topGroups($groups);
        }

        return array('groups' => $groups, 'totalGroups' => $totalGroups);
    }


    /**
     * Записите от заявката, изпълнена на репликата
     */
    protected static function fetchOnReplica($mvc, $query)
    {
        $mvc->callOnReplica(function () use ($mvc, $query) {

            return self::withStatementTimeout($mvc->db, function () use ($query) {

                return $query->select();
            });
        });
        $rows = array();
        while ($rec = $query->fetch()) {
            $rows[] = $rec;
        }

        return $rows;
    }


    /**
     * Броят на всички групи; празната стойност е отделна група, както при GROUP BY
     */
    protected static function countGroups($mvc, $query, $opts)
    {
        $parts = array();
        foreach ($opts['groupBy'] as $group) {
            $parts[] = 'IFNULL(' . self::groupExpression($mvc, $group) . ", '~aiNull~')";
        }
        $query->XPR('aiGroupCount', 'int', 'COUNT(DISTINCT ' . implode(', ', $parts) . ')');
        $query->show('aiGroupCount');
        $rows = self::fetchOnReplica($mvc, $query);

        return (int) ($rows[0]->aiGroupCount ?? 0);
    }


    /**
     * Агрегати ред по ред: стойност участва само ако е оцеляла в реда след рендера
     *
     * @param bool $render - рендер само при скрити ценови полета
     */
    protected static function aggregateByRow($mvc, $query, $opts, $render = true)
    {
        // Брои се до лимита: точният брой над него не е нужен, а пълното броене обхожда цялата таблица
        $total = self::withStatementTimeout($mvc->db, function () use ($query) {

            return (clone $query)->count(null, self::ROW_SCAN_LIMIT + 1);
        });
        if ($total > self::ROW_SCAN_LIMIT) {

            return array('error' => 'The totals of ' . ($render ? 'hidden price fields' : 'this filter') . ' are checked row by row; the selection has over ' . self::ROW_SCAN_LIMIT . ' rows, the limit. Narrow the selection'
                . ($render ? '.' : ', or replace a filter on a calculated value (e.g. the list\'s from/to) with where on a stored field such as createdOn: that is counted in the database without this limit.'));
        }

        $fields = array();
        foreach ($opts['aggregate'] as $agg) {
            if ($agg['field'] !== null) {
                $fields[$agg['field']] = $mvc->fields[$agg['field']]->caption ?? $agg['field'];
            }
        }

        // Полетата на свързани записи се четат с подзаявка към реда
        foreach ($opts['groupBy'] as $i => $group) {
            $path = self::refPath($mvc, $group['field']);
            if ($path) {
                $query->XPR("aiPath{$i}", 'varchar', self::refExpression($path));
            }
        }

        $groups = array();
        $hiddenRows = 0;
        $query->orderBy('id', 'ASC');
        for ($start = 0; $start < $total; $start += self::ROW_SCAN_CHUNK) {
            $chunkQuery = clone $query;
            $chunkQuery->limit(self::ROW_SCAN_CHUNK);
            $chunkQuery->startFrom($start);
            $recs = array();
            while ($rec = $chunkQuery->fetch()) {
                $recs[$rec->id] = $rec;
            }
            if (!countR($recs)) break;

            $chunk = new stdClass();
            $chunk->rows = array();
            if ($render) {
                $chunk->action = 'list';
                $chunk->listFields = $fields;
                $chunk->recs = $recs;
                // Скриването на цените е в рендера; без него стойностите не се броят
                $mvc->prepareListRows($chunk);
                self::renderTable($mvc, $chunk);
            }

            foreach ($recs as $id => $rec) {
                $row = $chunk->rows[$id] ?? new stdClass();
                $hiddenFields = array();
                foreach (array_keys($fields) as $name) {
                    if (self::isHiddenCell($row->{$name} ?? null)) {
                        $hiddenFields[$name] = true;
                    }
                }
                if (countR($hiddenFields)) {
                    $hiddenRows++;
                }

                $raw = array();
                foreach ($opts['groupBy'] as $i => $group) {
                    $raw[$i] = self::refPath($mvc, $group['field']) ? ($rec->{"aiPath{$i}"} ?? null) : ($rec->{$group['field']} ?? null);
                }
                $keys = self::groupKeys($mvc, $opts['groupBy'], $raw);
                if (isset($keys['error'])) {

                    return $keys;
                }
                foreach ($keys as $key) {
                    $hash = json_encode($key);
                    if (!isset($groups[$hash])) {
                        if (countR($groups) >= self::MAX_LIST_GROUPS) {

                            return self::tooManyListGroups();
                        }
                        $groups[$hash] = array('_key' => $key, '_n' => array());
                    }
                    foreach ($opts['aggregate'] as $i => $agg) {
                        $value = $agg['field'] === null ? 1 : ($rec->{$agg['field']} ?? null);
                        self::accumulate($groups[$hash], $i, $agg, isset($hiddenFields[$agg['field']]) ? null : $value);
                    }
                }
            }
        }
        if (!countR($opts['groupBy']) && !countR($groups)) {
            $groups['[]'] = array('_key' => array());
        }
        foreach ($groups as &$group) {
            foreach ($opts['aggregate'] as $i => $agg) {
                if ($agg['op'] === 'avg') {
                    $group[$i] = !empty($group['_n'][$i]) ? $group[$i] / $group['_n'][$i] : null;
                }
            }
            unset($group['_n']);
        }
        unset($group);
        list($groups, $totalGroups) = self::topGroups($groups);

        return array('groups' => $groups, 'totalGroups' => $totalGroups, 'hiddenRows' => $hiddenRows);
    }


    /**
     * Добавя стойност към агрегата на група; count брои и скритите редове
     */
    protected static function accumulate(&$group, $i, $agg, $value)
    {
        if ($agg['op'] === 'count') {
            $group[$i] = ($group[$i] ?? 0) + 1;

            return;
        }
        if ($value === null || $value === '') return;

        $current = $group[$i] ?? null;
        switch ($agg['op']) {
            case 'sum':
            case 'avg':
                $group[$i] = ($current ?? 0) + (float) $value;
                $group['_n'][$i] = ($group['_n'][$i] ?? 0) + 1;
                break;
            case 'min':
                $group[$i] = ($current === null || $value < $current) ? $value : $current;
                break;
            case 'max':
                $group[$i] = ($current === null || $value > $current) ? $value : $current;
                break;
        }
    }


    /**
     * SQL израз за групиране
     */
    protected static function groupExpression($mvc, $group)
    {
        $formats = array('day' => '%Y-%m-%d', 'month' => '%Y-%m', 'year' => '%Y');
        $path = self::refPath($mvc, $group['field']);
        $expr = $path ? self::refExpression($path) : "#{$group['field']}";
        if ($group['by'] !== null) {

            return "DATE_FORMAT({$expr}, '{$formats[$group['by']]}')";
        }

        return $expr;
    }


    /**
     * Стойността на групата - като groupExpression(); при списък от ключове - масив от членовете му
     */
    protected static function groupValue($mvc, $group, $value)
    {
        $lengths = array('day' => 10, 'month' => 7, 'year' => 4);
        if (($group['by'] ?? null) !== null) {

            return is_string($value) ? substr($value, 0, $lengths[$group['by']]) : $value;
        }
        // NULL и празният низ са една празна група
        if ($value === '') {

            return null;
        }
        if (is_string($value) && self::isListGroup($mvc, $group)) {
            $ids = array_values(keylist::toArray($value));

            return countR($ids) ? $ids : null;
        }

        return $value;
    }


    /**
     * Ключовете на групите на един ред: всеки член на списък от ключове е отделна група
     *
     * @param core_Mvc $mvc
     * @param array    $groupBy
     * @param array    $values - стойностите на реда по поредния номер на групирането
     * @return array
     */
    protected static function groupKeys($mvc, $groupBy, $values)
    {
        $members = array();
        $total = 1;
        foreach ($groupBy as $i => $group) {
            $value = self::groupValue($mvc, $group, $values[$i] ?? null);
            $members[$i] = is_array($value) ? $value : array($value);
            $total *= countR($members[$i]);
        }
        if ($total > self::MAX_LIST_GROUPS) {

            return self::tooManyListGroups();
        }

        $keys = array(array());
        foreach ($groupBy as $i => $group) {
            $next = array();
            foreach ($keys as $key) {
                foreach ($members[$i] as $member) {
                    $next[] = array_merge($key, array($member));
                }
            }
            $keys = $next;
        }

        return $keys;
    }


    /**
     * Грешка при твърде много групи от разгънати списъчни полета
     */
    protected static function tooManyListGroups()
    {
        return array('error' => 'Over ' . self::MAX_LIST_GROUPS . ' groups from the values of list fields. Group by one list field, or narrow the selection.');
    }


    /**
     * Най-големите групи по първия агрегат и общият им брой, ако са над лимита
     *
     * @param array $groups
     * @return array - [групи, общ брой или null]
     */
    protected static function topGroups($groups)
    {
        if (countR($groups) <= self::MAX_GROUP_ROWS) {

            return array($groups, null);
        }
        $total = countR($groups);
        uasort($groups, function ($a, $b) {
            // Като ORDER BY DESC: NULL е накрая, а ISO датите се сравняват без преобразуване в число.
            if (!isset($a[0]) || !isset($b[0])) {
                return isset($b[0]) <=> isset($a[0]);
            }

            return $b[0] <=> $a[0];
        });

        return array(array_slice($groups, 0, self::MAX_GROUP_ROWS, true), $total);
    }


    /** Дали се групира по поле със списък от ключове (keylist, потребители) */
    protected static function isListGroup($mvc, $group)
    {
        return ($group['by'] ?? null) === null
            && in_array(self::fieldKind(self::typeOf($mvc, $group['field'])), array('keylist', 'users'), true);
    }


    /**
     * Добавя към група агрегатите на друг ред от заявката със същия ключ
     *
     * @param array $group  - ['values' => по агрегат, 'parts' => [сбор, брой] за avg]
     * @param array $values
     * @param array $parts
     * @param array $aggregates
     */
    protected static function mergeGroup(&$group, $values, $parts, $aggregates)
    {
        foreach ($aggregates as $i => $agg) {
            $old = $group['values'][$i] ?? null;
            $new = $values[$i] ?? null;
            if ($agg['op'] === 'avg') {
                $sum = (float) ($group['parts'][$i][0] ?? 0) + (float) ($parts[$i][0] ?? 0);
                $cnt = (float) ($group['parts'][$i][1] ?? 0) + (float) ($parts[$i][1] ?? 0);
                $group['parts'][$i] = array($sum, $cnt);
                $group['values'][$i] = $cnt > 0 ? $sum / $cnt : null;
            } elseif ($new === null) {
                continue;
            } elseif ($old === null) {
                $group['values'][$i] = $new;
            } elseif ($agg['op'] === 'min') {
                $group['values'][$i] = min($old, $new);
            } elseif ($agg['op'] === 'max') {
                $group['values'][$i] = max($old, $new);
            } else {
                $group['values'][$i] = $old + $new;
            }
        }
    }


    /**
     * Групите като таблица (header, rows) с вербални стойности на ключовете
     */
    protected static function groupsTable($mvc, $groups, $opts)
    {
        $header = array();
        foreach ($opts['groupBy'] as $group) {
            $refMvc = ($group['by'] === null) ? self::referenceMvc(self::typeOf($mvc, $group['field'])) : null;
            $header[] = $group['field'] . ($group['by'] ? " ({$group['by']})" : '') . ($refMvc ? " [{$refMvc}]" : '');
        }
        foreach ($opts['aggregate'] as $agg) {
            $header[] = self::aggregateLabel($agg);
        }
        $body = array();
        foreach ($groups as $group) {
            $cells = array();
            foreach ($opts['groupBy'] as $i => $def) {
                $cells[] = self::groupLabel($mvc, $def, $group['_key'][$i] ?? null);
            }
            foreach (self::formatValues($group, $opts['aggregate']) as $value) {
                $cells[] = ($value === null) ? '' : (string) $value;
            }
            $body[] = $cells;
        }

        return array('header' => $header, 'rows' => $body);
    }


    /**
     * Стойностите на агрегатите с етикетите им
     */
    protected static function formatValues($group, $aggregates)
    {
        $res = array();
        foreach ($aggregates as $i => $agg) {
            $value = $group[$i] ?? (($agg['op'] === 'count') ? 0 : null);
            if ($value !== null && is_numeric($value)) {
                // Процентните полета се връщат в проценти, както се подават в where
                $value = ($agg['op'] === 'count') ? (int) $value : round((float) $value * (empty($agg['percent']) ? 1 : 100), 4);
            }
            $res[self::aggregateLabel($agg)] = $value;
        }

        return $res;
    }


    /**
     * Етикет на агрегат: count или sum(field)
     */
    protected static function aggregateLabel($agg)
    {
        return ($agg['field'] === null) ? $agg['op'] : "{$agg['op']}({$agg['field']})";
    }


    /**
     * Вербален етикет на стойност на група
     */
    protected static function groupLabel($mvc, $group, $value)
    {
        if ($value === null || $value === '') {

            return '(empty)';
        }
        if ($group['by'] !== null) {

            return (string) $value;
        }
        $Type = self::typeOf($mvc, $group['field']);
        if (in_array(self::fieldKind($Type), array('user', 'users'), true)) {

            return self::nicks($value);
        }

        // Заглавието и ид-то, за да се ползва групата в следваща заявка
        $refMvc = self::referenceMvc($Type);
        if ($refMvc && is_numeric($value)) {

            return self::cellText(cls::get($refMvc)->getTitleById((int) $value, false)) . " ({$value})";
        }

        return self::cellText($Type->toVerbal($value));
    }


    /**
     * Моделът, към който сочи поле с ключ или списък от ключове
     *
     * @param core_Type $Type
     * @return string|null
     */
    protected static function referenceMvc($Type)
    {
        if (!in_array(self::fieldKind($Type), array('key', 'keylist'), true)) {

            return null;
        }
        // Ключ по друго поле не е ид: остава обичайната вербализация
        $keyField = (string) ($Type->params['key'] ?? 'id');
        $refMvc = (string) ($Type->params['mvc'] ?? '');
        if ($keyField !== 'id') {

            return null;
        }

        return ($refMvc !== '' && cls::load($refMvc, true)) ? $refMvc : null;
    }


    /**
     * Ник-овете на потребител или списък от потребители
     */
    protected static function nicks($value)
    {
        $ids = keylist::isKeylist($value) ? keylist::toArray($value) : array($value);
        $nicks = array();
        foreach ($ids as $id) {
            $nicks[] = (string) core_Users::fetchField((int) $id, 'nick');
        }

        return implode(', ', array_filter($nicks, 'strlen'));
    }


    /**
     * Прилага условията where - само стесняват селекцията
     */
    protected static function applyWhere($mvc, $query, $where)
    {
        foreach ($where as $cond) {
            $field = $cond['field'];
            $path = self::refPath($mvc, $field);
            if ($path) {
                if (isset($path['error'])) {

                    return $path;
                }
                $error = self::applyRefWhere($query, $path, $cond);
                if ($error) {

                    return $error;
                }
                continue;
            }
            $kind = self::fieldKind($mvc->getFieldType($field));
            $isKeylist = in_array($kind, array('keylist', 'users'), true);
            if ($isKeylist && in_array($cond['op'], array('eq', 'in'), true)) {

                return array('error' => "where {$field}: operator '{$cond['op']}' is invalid for a list field. Use 'has' to match any of the supplied values.");
            }
            // like по препратка търси в заглавията на свързаните записи, не в ид-тата
            $isRefLike = ($cond['op'] === 'like') && in_array($kind, self::REFERENCE_KINDS, true);
            // Префикс (код на държава в ДДС номер, начало на код) - само за текст, без превод на стойността
            if ($cond['op'] === 'startsWith') {
                $prefix = (string) (is_array($cond['value'] ?? null) ? reset($cond['value']) : ($cond['value'] ?? ''));
                if ($kind !== 'text') {

                    return array('error' => "where {$field}: startsWith is only for text fields; the field is {$kind}.");
                }
                if (trim($prefix) === '') {

                    return array('error' => "where {$field}: startsWith needs a text.");
                }
                $query->where(array("#{$field} LIKE '[#1#]%'", str_replace(array('\\', '%', '_'), array('\\\\', '\%', '\_'), $prefix)));
                continue;
            }
            $values = array();
            foreach ((array) ($cond['value'] ?? array()) as $value) {
                $converted = $isRefLike ? $value : self::convertValue($mvc, $field, $kind, $value);
                if (is_array($converted) && isset($converted['error'])) {

                    return $converted;
                }
                $values[] = $converted;
            }
            $v = $values[0] ?? null;
            $isDatetime = ($kind === 'datetime');

            switch ($cond['op']) {
                case 'eq':
                    if ($isDatetime && strlen((string) $v) === 10) {
                        $query->between($field, "{$v} 00:00:00", "{$v} 23:59:59");
                    } else {
                        $query->where(array("#{$field} = '[#1#]'", $v));
                    }
                    break;
                case 'ne':
                    $query->where(array("#{$field} != '[#1#]' OR #{$field} IS NULL", $v));
                    break;
                case 'lt':
                    $query->where(array("#{$field} < '[#1#]'", $isDatetime ? self::dayBound($v, false) : $v));
                    break;
                case 'lte':
                    $query->where(array("#{$field} <= '[#1#]'", $isDatetime ? self::dayBound($v, true) : $v));
                    break;
                case 'gt':
                    $query->where(array("#{$field} > '[#1#]'", $isDatetime ? self::dayBound($v, true) : $v));
                    break;
                case 'gte':
                    $query->where(array("#{$field} >= '[#1#]'", $isDatetime ? self::dayBound($v, false) : $v));
                    break;
                case 'between':
                    if (countR($values) !== 2) {

                        return array('error' => "where {$field}: between needs [from, to].");
                    }
                    $query->between($field, $isDatetime ? self::dayBound($values[0], false) : $values[0], $isDatetime ? self::dayBound($values[1], true) : $values[1]);
                    break;
                case 'in':
                    if (!countR($values)) {

                        return array('error' => "where {$field}: in needs a non-empty list.");
                    }
                    $query->in($field, $values);
                    break;
                case 'like':
                    if ($isRefLike) {
                        $ids = self::referenceIdsByTitle($mvc, $field, (string) $v);
                        if (isset($ids['error'])) {

                            return $ids;
                        }
                        if (!countR($ids)) {
                            $query->where('1 = 0');
                        } elseif ($isKeylist) {
                            $query->likeKeylist($field, keylist::fromArray($ids));
                        } else {
                            $query->in($field, $ids);
                        }
                        break;
                    }
                    $query->where(array("#{$field} LIKE '%[#1#]%'", str_replace(array('%', '_'), array('\%', '\_'), (string) $v)));
                    break;
                case 'empty':
                    $query->where(in_array($kind, array('number', 'percent', 'date', 'datetime'), true) ? "#{$field} IS NULL" : "#{$field} IS NULL OR #{$field} = ''");
                    break;
                case 'notEmpty':
                    $query->where(in_array($kind, array('number', 'percent', 'date', 'datetime'), true) ? "#{$field} IS NOT NULL" : "#{$field} IS NOT NULL AND #{$field} != ''");
                    break;
                case 'has':
                    if (!$isKeylist) {

                        return array('error' => "where {$field}: has is only for list fields (keylist).");
                    }
                    if (!$values) {

                        return array('error' => "where {$field}: operator 'has' requires at least one value.");
                    }
                    $query->likeKeylist($field, keylist::fromArray(array_combine($values, $values)));
                    break;
            }
        }

        return array();
    }


    /**
     * Условие върху поле на свързан запис: ид-тата на отговарящите записи се търсят с подзаявка.
     * При ne и empty отговарят и редовете без препратка - празната препратка няма стойност.
     *
     * @return array|null грешка
     */
    protected static function applyRefWhere($query, $path, $cond)
    {
        $target = $path['mvc'];
        $sub = $target->getQuery();
        $error = self::applyWhere($target, $sub, array(array('field' => $path['field']) + $cond));
        if (isset($error['error'])) {

            return array('error' => str_replace("where {$path['field']}", "where {$cond['field']}", $error['error']));
        }
        $clause = $sub->getWhereAndHaving(true);
        if (trim((string) $clause->h) !== '' || countR($sub->tables ?? array()) > 0) {

            return array('error' => "where {$cond['field']}: this condition cannot be checked on the linked records.");
        }
        $table = $target->dbTableName;
        $inner = "SELECT `{$table}`.`id` FROM `{$table}`" . (trim((string) $clause->w) !== '' ? " WHERE {$clause->w}" : '');
        $ref = $path['ref'];
        if (in_array($cond['op'], array('ne', 'empty'), true)) {
            $query->where("#{$ref} IS NULL OR #{$ref} IN ({$inner})");
        } else {
            $query->where("#{$ref} IN ({$inner})");
        }

        return null;
    }


    /**
     * Стойност от модела към записаната: ник -> id, заглавие на опция -> ключ
     */
    protected static function convertValue($mvc, $field, $kind, $value)
    {
        if (!is_scalar($value)) {

            return array('error' => "where {$field}: values must be scalars.");
        }
        if (in_array($kind, array('user', 'users'), true) && !is_numeric($value)) {
            $id = aida_utility_UserNicks::resolveFilter((string) $value, "where {$field}");

            return is_array($id) ? $id : (int) $id;
        }
        if (in_array($kind, array('key', 'keylist', 'enum'), true)) {
            $Type = $mvc->getFieldType($field);
            if ($kind === 'enum') {
                $options = (array) ($Type->options ?? array());
                if (array_key_exists((string) $value, $options)) {

                    return (string) $value;
                }
                foreach ($options as $key => $caption) {
                    if (is_scalar($caption) && mb_strtolower(trim((string) $caption)) === mb_strtolower(trim((string) $value))) {

                        return (string) $key;
                    }
                }

                return array('error' => "where {$field}: '{$value}' is not an option; options: " . implode(', ', array_keys($options)) . '.');
            }
            if ($kind === 'key' && !is_numeric($value)) {
                $id = aida_utility_References::toId(aida_utility_References::getHandleTarget($Type), $value);
                if ($id !== null) {

                    return is_array($id) ? array('error' => "where {$field}: " . $id['error']) : $id;
                }
                // Ключът е число: текст в key2 не съвпада с нищо и празният резултат би изглеждал като отговор
                if ($Type instanceof type_Key2) {

                    return array('error' => "where {$field}: '{$value}' is not an id; pass the id or the handle shown in the list.");
                }
            }
            if (!is_numeric($value) && ($Type instanceof type_Key)) {
                $id = $Type->fromVerbal($value);
                if (!$id) {

                    return array('error' => "where {$field}: no option '{$value}'; pass its id or exact title.");
                }

                return $id;
            }
            // keylist пази само ид-та: текстът би стигнал до keylist::fromArray и би хвърлил изключение
            if ($kind === 'keylist' && !is_numeric($value)) {
                $id = aida_utility_References::toId(aida_utility_References::getHandleTarget($Type), $value);
                if ($id !== null) {

                    return is_array($id) ? array('error' => "where {$field}: " . $id['error']) : $id;
                }

                return array('error' => "where {$field}: '{$value}' is not an id; pass the id, the handle or use like with the title.");
            }
        }
        if (in_array($kind, array('date', 'datetime'), true) && !preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', (string) $value)) {

            return array('error' => "where {$field}: dates are YYYY-MM-DD.");
        }
        if (in_array($kind, array('number', 'percent'), true) && !is_numeric($value)) {

            return array('error' => "where {$field}: '{$value}' is not a number.");
        }
        // Процентът се пази като дроб, а моделът го вижда и го подава както в редовете: 50 за 50%
        if ($kind === 'percent') {

            return (float) $value / 100;
        }

        return $value;
    }


    /**
     * Начало или край на деня за дата без час
     */
    protected static function dayBound($value, $end)
    {
        $value = (string) $value;

        return (strlen($value) === 10) ? $value . ($end ? ' 23:59:59' : ' 00:00:00') : $value;
    }


    /**
     * Ид-тата на свързаните записи, чието заглавие съдържа текста
     *
     * @return array ид-та ИЛИ {error}
     */
    protected static function referenceIdsByTitle($mvc, $field, $text)
    {
        $Type = $mvc->getFieldType($field);
        $refClass = $Type->params['mvc'] ?? null;
        if (!$refClass || !cls::load($refClass, true)) {

            return array('error' => "where {$field}: like is not supported for this field; use eq with an id.");
        }
        $Ref = cls::get($refClass);
        $titleFld = $Type->params['titleFld'] ?? $Type->params['select'] ?? null;
        if (!$titleFld) {
            $titleFld = $Ref->getField('title', false) ? 'title' : 'name';
        }
        $Fld = $Ref->getField($titleFld, false);
        if (!is_object($Fld) || !in_array($Fld->kind ?? null, array('FLD', 'XPR'), true)) {

            return array('error' => "where {$field}: like is not supported for this field; use eq with an id or exact title.");
        }

        $text = trim($text);
        if ($text === '') {

            return array('error' => "where {$field}: like needs a text.");
        }
        $refQuery = $Ref->getQuery();
        $refQuery->where(array("#{$titleFld} LIKE '%[#1#]%'", str_replace(array('%', '_'), array('\%', '\_'), $text)));
        $refQuery->show('id');
        $refQuery->limit(self::MAX_LIKE_REFERENCES + 1);
        $ids = array();
        while ($rec = $refQuery->fetch()) {
            $ids[$rec->id] = $rec->id;
        }
        if (countR($ids) > self::MAX_LIKE_REFERENCES) {

            return array('error' => "where {$field}: more than " . self::MAX_LIKE_REFERENCES . " records match '{$text}'; use a longer text.");
        }

        return $ids;
    }


    /**
     * Проверява и нормализира параметрите
     */
    protected static function normalize($mvc, $params)
    {
        $opts = array(
            'describe' => !empty($params['describe']),
            'refs'     => !empty($params['refs']),
            'fullText' => !empty($params['fullText']),
            'rows'     => !(array_key_exists('rows', $params) && $params['rows'] === false),
            'page'     => max(0, (int) ($params['page'] ?? 0)),
            'perPage'  => min(self::MAX_PER_PAGE, max(1, (int) ($params['perPage'] ?? self::DEFAULT_PER_PAGE))),
            'search'   => (is_string($params['search'] ?? null) && trim($params['search']) !== '') ? trim($params['search']) : null,
            'searchAny'=> array(),
            'filter'   => array(),
            'columns'  => array(),
            'where'    => array(),
            'sort'     => array(),
            'aggregate'=> array(),
            'groupBy'  => array(),
            'throughAida' => null,
            'rejected' => false,
        );
        // Няколко имена наведнъж: редовете, които съвпадат с което и да е от тях
        if (is_array($params['search'] ?? null)) {
            $terms = array();
            foreach ($params['search'] as $term) {
                if (!is_string($term)) {

                    return array('error' => 'search: give one keyword string or a list of keyword strings.');
                }
                $term = trim($term);
                if ($term !== '' && !isset($terms[mb_strtolower($term)])) $terms[mb_strtolower($term)] = $term;
            }
            if (countR($terms) > self::MAX_SEARCH_TERMS) {

                return array('error' => 'search: at most ' . self::MAX_SEARCH_TERMS . ' keywords at once.');
            }
            $terms = array_values($terms);
            if (countR($terms) === 1) {
                $opts['search'] = $terms[0];
            } elseif (countR($terms) > 1) {
                $opts['searchAny'] = $terms;
            }
        }

        // Кошът е и на документите (doc_DocumentPlg), и на записите с plg_Rejected
        $hasBin = ($mvc->hasPlugin('doc_DocumentPlg') || $mvc->hasPlugin('plg_Rejected')) && empty($mvc->showRejectedRows);
        if (!empty($params['rejected'])) {
            if (!$hasBin) {

                return array('error' => 'rejected works only for types with a trash of withdrawn records.');
            }
            $opts['rejected'] = true;
        }

        if (isset($params['throughAida'])) {
            if (!in_array($params['throughAida'], array('created', 'modified', 'any'), true)) {

                return array('error' => 'throughAida must be created, modified or any.');
            }
            if (empty($mvc->fields['containerId'])) {

                return array('error' => 'throughAida works only for document types.');
            }
            $opts['throughAida'] = $params['throughAida'];
        }

        if (isset($params['filter'])) {
            if (!is_array($params['filter'])) {

                return array('error' => 'filter must be an object of filter field values.');
            }
            foreach ($params['filter'] as $name => $value) {
                if (!is_string($name) || $name === 'Cmd' || (!is_scalar($value) && !is_array($value))) {

                    return array('error' => 'filter must be an object of filter field values.');
                }
            }
            $opts['filter'] = $params['filter'];
        }

        if (countR($params['columns'] ?? null) > self::MAX_COLUMNS) {

            return array('error' => 'columns: at most ' . self::MAX_COLUMNS . ' fields');
        }
        foreach ((array) ($params['columns'] ?? array()) as $name) {
            $error = self::checkField($mvc, $name, 'columns', true);
            if ($error) {

                return array('error' => $error);
            }
            $opts['columns'][] = $name;
        }

        foreach ((array) ($params['where'] ?? array()) as $cond) {
            $field = is_array($cond) ? ($cond['field'] ?? null) : null;
            $op = is_array($cond) ? ($cond['op'] ?? null) : null;
            $error = self::checkField($mvc, $field, 'where');
            if ($error) {

                return array('error' => $error);
            }
            if (!in_array($op, self::WHERE_OPS, true)) {

                return array('error' => "where {$field}: op must be one of " . implode(', ', self::WHERE_OPS) . '.');
            }
            if (self::isHiddenPriceField($mvc, $field)) {

                return array('error' => "where {$field}: its values are hidden for the executing user.");
            }
            if (!in_array($op, array('empty', 'notEmpty'), true) && !array_key_exists('value', $cond)) {

                return array('error' => "where {$field}: value is required for {$op}.");
            }
            // Оттеглените са само в коша: без rejected условието тихо връща нула
            if ($hasBin && $field === 'state' && !$opts['rejected'] && in_array('rejected', (array) ($cond['value'] ?? null), true) && in_array($op, array('eq', 'in'), true)) {

                return array('error' => 'where state: withdrawn records are not in the normal list; pass rejected=true instead.');
            }
            $opts['where'][] = array('field' => $field, 'op' => $op, 'value' => $cond['value'] ?? null);
        }

        foreach ((array) ($params['sort'] ?? array()) as $sort) {
            $field = is_array($sort) ? ($sort['field'] ?? null) : null;
            $error = self::checkField($mvc, $field, 'sort');
            if ($error) {

                return array('error' => $error);
            }
            if (self::isHiddenPriceField($mvc, $field)) {

                return array('error' => "sort {$field}: its values are hidden for the executing user.");
            }
            $dir = strtolower((string) ($sort['dir'] ?? 'asc'));
            $opts['sort'][] = array('field' => $field, 'dir' => ($dir === 'desc') ? 'DESC' : 'ASC');
        }

        foreach ((array) ($params['aggregate'] ?? array()) as $agg) {
            $op = is_array($agg) ? ($agg['op'] ?? null) : null;
            $field = is_array($agg) ? ($agg['field'] ?? null) : null;
            if (!in_array($op, self::AGGREGATE_OPS, true)) {

                return array('error' => 'aggregate op must be one of ' . implode(', ', self::AGGREGATE_OPS) . '.');
            }
            if ($op === 'count') {
                $field = null;
            } else {
                $error = self::checkField($mvc, $field, 'aggregate');
                if ($error) {

                    return array('error' => $error);
                }
                $kind = self::fieldKind($mvc->getFieldType($field));
                $allowed = in_array($op, array('sum', 'avg'), true) ? array('number', 'percent') : array('number', 'percent', 'date', 'datetime');
                if (!in_array($kind, $allowed, true)) {

                    return array('error' => "aggregate {$op}({$field}): the field is {$kind}, not a number.");
                }
            }
            $opts['aggregate'][] = array('op' => $op, 'field' => $field, 'percent' => $op !== 'count' && $kind === 'percent');
        }

        foreach ((array) ($params['groupBy'] ?? array()) as $group) {
            $field = is_array($group) ? ($group['field'] ?? null) : null;
            $by = is_array($group) ? ($group['by'] ?? null) : null;
            $error = self::checkField($mvc, $field, 'groupBy');
            if ($error) {

                return array('error' => $error);
            }
            $kind = self::fieldKind(self::typeOf($mvc, $field));
            if ($by !== null && (!in_array($by, array('day', 'month', 'year'), true) || !in_array($kind, array('date', 'datetime'), true))) {

                return array('error' => "groupBy {$field}: by is day, month or year, only for dates.");
            }
            if ($by === null && $kind === 'datetime') {
                $by = 'day';
            }
            $opts['groupBy'][] = array('field' => $field, 'by' => $by);
        }
        if (countR($opts['groupBy']) > 2) {

            return array('error' => 'groupBy takes at most two fields.');
        }
        if (countR($opts['groupBy']) && !countR($opts['aggregate'])) {
            $opts['aggregate'][] = array('op' => 'count', 'field' => null);
        }

        return $opts;
    }


    /**
     * Поле на свързан запис - "препратка.поле", едно ниво: напр. deliveryPlaceId.countryId
     *
     * Препратката е ключ по ид към модел; полето е записано в базата, не е чувствително,
     * не е скрита цена и не е списък. Празната препратка дава празна стойност - редът остава.
     *
     * @return array|null ['ref', 'mvc', 'field'] или ['error']; null, ако името не е път
     */
    protected static function refPath($mvc, $name, $param = 'where')
    {
        if (!is_string($name) || strpos($name, '.') === false) {

            return null;
        }
        $parts = explode('.', $name);
        if (countR($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {

            return array('error' => "{$param}: '{$name}' - give one link and one field, e.g. deliveryPlaceId.countryId.");
        }
        list($ref, $field) = $parts;
        $error = self::checkField($mvc, $ref, $param);
        if ($error) {

            return array('error' => $error);
        }
        $refMvc = (self::fieldKind($mvc->getFieldType($ref)) === 'key') ? self::referenceMvc($mvc->getFieldType($ref)) : null;
        if (!$refMvc) {

            return array('error' => "{$param}: '{$ref}' is not a link to one record, so '{$name}' cannot be used.");
        }
        $target = cls::get($refMvc);
        if (empty($target->dbTableName)) {

            return array('error' => "{$param}: the records of '{$ref}' are not stored in the database.");
        }
        $error = self::checkField($target, $field, $param);
        if ($error) {

            return array('error' => str_replace("'{$field}'", "'{$field}' in {$refMvc}", $error));
        }
        if (in_array(self::fieldKind($target->getFieldType($field)), array('keylist', 'users'), true)) {

            return array('error' => "{$param}: '{$name}' is a list field; only single-value fields of a linked record can be used.");
        }
        if (self::isHiddenPriceField($target, $field)) {

            return array('error' => "{$param}: '{$name}' - its values are hidden for the executing user.");
        }

        return array('ref' => $ref, 'mvc' => $target, 'field' => $field);
    }


    /**
     * Типът на поле от списъка или на поле на свързан запис
     */
    protected static function typeOf($mvc, $field)
    {
        $path = self::refPath($mvc, $field);
        if (is_array($path) && !isset($path['error'])) {

            return $path['mvc']->getFieldType($path['field']);
        }

        return $mvc->getFieldType($field);
    }


    /**
     * SQL израз за полето на свързания запис; при празна препратка - NULL
     */
    protected static function refExpression($path)
    {
        $table = $path['mvc']->dbTableName;
        $column = str::phpToMysqlName($path['field']);

        // Псевдоним: при препратка към същия модел #ref трябва да е от външния ред
        return "(SELECT `aiRefT`.`{$column}` FROM `{$table}` AS `aiRefT` WHERE `aiRefT`.`id` = #{$path['ref']})";
    }


    /**
     * Полето съществува, не е чувствително и (без $allowFnc) е в базата
     *
     * @return string|null грешка
     */
    protected static function checkField($mvc, $name, $param, $allowFnc = false)
    {
        if (is_string($name) && strpos($name, '.') !== false) {
            if (!in_array($param, array('where', 'groupBy', 'sort'), true)) {

                return "{$param}: a field of a linked record ('{$name}') works only in where, groupBy and sort.";
            }
            $path = self::refPath($mvc, $name, $param);

            return $path['error'] ?? null;
        }
        if (!is_string($name) || $name === '' || !isset($mvc->fields[$name])) {

            return "{$param}: unknown field '" . (is_scalar($name) ? $name : '') . "'. Call with describe=true for the fields.";
        }
        $field = $mvc->fields[$name];
        if (self::isSensitive($name, $field, $mvc)) {

            return "{$param}: field '{$name}' is not available.";
        }
        if (!$allowFnc && ($field->kind ?? 'FLD') === 'FNC') {

            return "{$param}: '{$name}' is calculated and cannot be used here.";
        }

        return null;
    }


    /**
     * Полета, които не се показват на модела: пароли, криптирани, служебни двоични данни
     */
    public static function isSensitive($name, $field, $mvc = null)
    {
        foreach (self::PRIVATE_FIELDS as $class => $fields) {
            if (is_object($mvc) && (($mvc->className ?? null) === $class || is_a($mvc, $class)) && in_array($name, $fields, true)) {

                return true;
            }
        }
        if ($name === 'searchKeywords' || !empty($field->crypt)) {

            return true;
        }
        $Type = $field->type ?? null;

        // type_Richtext и type_Table наследяват type_Blob, но са данни за потребителя
        $isBinary = ($Type instanceof type_Blob) && !($Type instanceof type_Richtext) && !($Type instanceof type_Table);

        return ($Type instanceof type_Password) || $isBinary || ($Type instanceof type_Varbinary)
            || (class_exists('type_Vector', false) && ($Type instanceof type_Vector));
    }


    /**
     * Вид на полето за модела
     */
    protected static function fieldKind($Type)
    {
        // Подкласовете преди базовите: type_Key, type_Key2 и type_User наследяват type_Int
        $map = array(
            'type_Datetime' => 'datetime',
            'type_Date'     => 'date',
            'type_Percent'  => 'percent',
            'type_User'     => 'user',
            'type_Users'    => 'users',
            'type_Key'      => 'key',
            'type_Key2'     => 'key',
            'type_Keylist'  => 'keylist',
            'type_Enum'     => 'enum',
            'type_Set'      => 'set',
            'type_Time'     => 'number',
            'type_Double'   => 'number',
            'type_Int'      => 'number',
        );
        foreach ($map as $class => $kind) {
            if ($Type instanceof $class) {
                // Създал, Възложено на, Споделяне и др. сочат потребителите - стойностите им са ник-ове
                if (in_array($kind, array('key', 'keylist'), true) && strtolower((string) ($Type->params['mvc'] ?? '')) === 'core_users') {

                    return ($kind === 'key') ? 'user' : 'users';
                }

                return $kind;
            }
        }

        return 'text';
    }


    /**
     * Ценово поле, чиито стойности потребителят не вижда навсякъде в класа
     */
    protected static function isHiddenPriceField($mvc, $field)
    {
        $path = self::refPath($mvc, $field);
        if (is_array($path) && !isset($path['error'])) {

            return self::isHiddenPriceField($path['mvc'], $path['field']);
        }
        if (!in_array($field, self::getPriceFields($mvc), true)) {

            return false;
        }

        return !doc_plg_HidePrices::canSeePriceFields($mvc, null);
    }


    /**
     * Ценовите полета на класа, ако е закачен doc_plg_HidePrices
     */
    protected static function getPriceFields($mvc)
    {
        if (!$mvc->hasPlugin('doc_plg_HidePrices')) {

            return array();
        }

        return array_values(arr::make($mvc->priceFields ?? null, true));
    }


    /**
     * Полетата на модела за describe: име, вид, заглавие и опциите на изброимите
     */
    protected static function describeFields($mvc)
    {
        $res = array();
        $priceFields = self::getPriceFields($mvc);
        foreach ((array) $mvc->fields as $name => $field) {
            if (self::isSensitive($name, $field, $mvc)) continue;
            $Type = $field->type ?? null;
            $kind = self::fieldKind($Type);
            $line = "{$name}: {$kind}" . ($kind === 'percent' ? ' (in percent: 50 = 50%)' : '');
            $caption = self::captionText($field->caption ?? '');
            if ($caption !== '' && $caption !== $name) {
                $line .= " — {$caption}";
            }
            if (($field->kind ?? 'FLD') === 'FNC') {
                $line .= ' (calculated: column only)';
            }
            if (in_array($name, $priceFields, true)) {
                $line .= ' (price)';
            }
            if ($kind === 'enum') {
                $line .= self::optionsText(self::fieldOptions($field));
            }
            $res[] = $line;
        }

        return $res;
    }


    /**
     * Полетата на формата-филтър на класа
     */
    protected static function getFilterFields($form)
    {
        if (!is_object($form)) {

            return array();
        }
        $showFields = arr::make($form->showFields ?? null, true);

        return array_intersect_key((array) $form->fields, $showFields);
    }


    /**
     * Описание само на полетата от собствения филтър на листа
     */
    protected static function describeFilter($form)
    {
        $res = array();
        foreach (self::getFilterFields($form) as $name => $field) {
            // Като core_Form::renderFields(): от showFields отпадат само скритите полета
            if (($field->input ?? null) === 'hidden') continue;
            $kind = self::fieldKind($field->type ?? null);
            $line = "{$name}: {$kind}";
            $caption = self::captionText($field->caption ?? '');
            if ($caption !== '' && $caption !== $name) {
                $line .= " — {$caption}";
            }
            $keyOptions = self::keyOptions($field->type ?? null, $field->options ?? null);
            if ($keyOptions) {
                // keyOptions() вече ограничава броя: показват се всички, без "..."
                $line .= self::optionsText($keyOptions, self::MAX_KEY_OPTIONS + 1);
                if (!empty($field->type->params['allowEmpty'])) {
                    $line .= ' ("" = no filter)';
                }
            } else {
                $line .= self::optionsText(self::fieldOptions($field));
            }
            $res[] = $line;
        }

        return $res;
    }


    /**
     * Опциите на обикновено ключово поле, чийто модел е малък (напр. домейните на онлайн магазина)
     *
     * @return array [ид => заглавие]; празен при голям модел, потребители или друг тип
     */
    protected static function keyOptions($Type, $fieldOptions = null)
    {
        $class = is_object($Type) ? ($Type->params['mvc'] ?? null) : null;
        // Потребителите се подават с ник; наследниците на type_Key имат свои опции
        if (!$class || get_class($Type) !== 'type_Key' || strtolower($class) === 'core_users' || !cls::load($class, true)) {

            return array();
        }

        // Опциите, зададени от формата (напр. „Наша фирма“), важат и при голяма таблица
        if (is_array($fieldOptions) && countR($fieldOptions) && countR($fieldOptions) <= self::MAX_KEY_OPTIONS + 1) {
            $options = $fieldOptions;
        } else {
            $query = cls::get($class)->getQuery();
            $query->show('id');
            $query->limit(self::MAX_KEY_OPTIONS + 1);
            if (countR($query->fetchAll()) > self::MAX_KEY_OPTIONS) {

                return array();
            }
            $Type->prepareOptions();
            $options = $Type->options;
        }
        $res = array();
        foreach ((array) $options as $key => $title) {
            if ($key === '' || is_object($title)) continue;
            $res[$key] = self::cellText($title);
        }

        return $res;
    }


    /**
     * Преобразува еднозначно заглавие на опция в ключ. Ид и празна стойност се подават директно.
     *
     * @return mixed стойността за Request или ['error' => ...]
     */
    protected static function keyFilterValue($field, $value)
    {
        $Type = is_object($field) ? ($field->type ?? null) : null;
        // Филтър със списък (напр. центрове): формата приема само |1|2|, иначе изпуска стойността без грешка
        if ($Type instanceof type_Keylist && !($Type instanceof type_Users) && !($Type instanceof type_UserList)) {

            return self::keylistFilterValue($field, $value);
        }
        if (!is_string($value) || trim($value) === '' || is_numeric(trim($value))) {

            return $value;
        }
        $target = aida_utility_References::getHandleTarget($Type);
        $id = aida_utility_References::toId($target, $value);
        if ($id !== null) {

            return $id;
        }
        // key2 търси заглавието приблизително и взема първото съвпадение - папката или документът се подават точно
        if ($Type instanceof type_Key2 && $target !== null) {

            return array('error' => "'{$value}' is not a handle; pass the handle (#F… for a folder) or the id.");
        }
        if ($Type instanceof type_Key2) {

            return aida_utility_References::findRecord($Type, trim($value));
        }
        $key = self::optionKey($Type, is_object($field) ? ($field->options ?? null) : null, $value);

        return ($key === null) ? $value : $key;
    }


    /**
     * Ключът на опцията с точно това заглавие; null, ако типът няма опции
     *
     * @return string|array|null
     */
    protected static function optionKey($Type, $fieldOptions, $value)
    {
        $options = self::keyOptions($Type, $fieldOptions);
        if (!$options) {

            return null;
        }
        $needle = mb_strtolower(trim($value));
        $matches = array();
        foreach ($options as $key => $title) {
            if (mb_strtolower($title) === $needle) {
                $matches[] = (string) $key;
            }
        }
        if (countR($matches) === 1) {

            return $matches[0];
        }
        if ($matches) {

            return array('error' => "'{$value}' is ambiguous (matching ids: " . implode(', ', $matches) . '). Ask which id to use.');
        }

        return array('error' => "'{$value}' is not an option; pass its id from describe=true.");
    }


    /**
     * Ид-та, хендъли или заглавия на опции (списък или със запетаи) -> keylist за филтъра
     *
     * @return string|array keylist или ['error' => ...]
     */
    protected static function keylistFilterValue($field, $value)
    {
        if ($value === '' || $value === array()) {

            return '';
        }
        if (is_string($value) && keylist::isKeylist($value)) {
            // isKeylist допуска и низове без валидни ключове, които формата би пропуснала.
            if (!preg_match('/^\|(?:-?[0-9]+\|)+$/D', $value)) {

                return array('error' => 'invalid keylist, expected numeric ids such as |1|2|.');
            }

            return $value;
        }
        $parts = is_string($value) ? explode(',', $value) : $value;
        if (!is_array($parts)) $parts = array($parts);
        $ids = array();
        foreach ($parts as $part) {
            if (!is_int($part) && !is_string($part)) {

                return array('error' => 'each item must be an integer id, a handle or an exact option title.');
            }
            $part = trim((string) $part);
            if ($part === '') continue;
            // Всяка част: ид, хендъл (#F…) или точно заглавие на опция
            $id = $part;
            if (!ctype_digit($part)) {
                $Type = is_object($field) ? ($field->type ?? null) : null;
                $id = aida_utility_References::toId(aida_utility_References::getHandleTarget($Type), $part);
                if ($id === null) {
                    $id = self::optionKey($Type, is_object($field) ? ($field->options ?? null) : null, $part);
                }
                // Филтрите със списък често имат само предложения (напр. центровете)
                if ($id === null && is_array($Type->suggestions ?? null)) {
                    $found = array_keys(array_filter($Type->suggestions, function ($title) use ($part) {
                        return is_scalar($title) && mb_strtolower(trim((string) $title)) === mb_strtolower($part);
                    }));
                    $id = (countR($found) === 1) ? (string) $found[0] : (countR($found) > 1 ? array('error' => "'{$part}' is ambiguous (ids: " . implode(', ', $found) . ').') : null);
                }
            }
            if (is_array($id)) return $id;
            if (!is_scalar($id) || !ctype_digit((string) $id)) {

                return array('error' => "'{$part}' is not an id, a handle or an option; see describe=true.");
            }
            $ids[(int) $id] = (int) $id;
        }

        return $ids ? keylist::fromArray($ids) : array('error' => 'the list contains no ids, handles or option titles.');
    }


    /**
     * Стойностите на филтъра, с които е изпълнен листът - и подразбиращите се, напр. период
     */
    protected static function appliedFilter($form, $userLabels = array())
    {
        if (!is_object($form) || !is_object($form->rec ?? null)) {

            return '';
        }
        $parts = array();
        foreach (arr::make($form->showFields ?? null, true) as $name) {
            $value = $form->rec->{$name} ?? null;
            $field = $form->fields[$name] ?? null;
            // Формата показва и поле с input=none, щом е в showFields (напр. състоянието на операциите): то филтрира
            if ($value === null || $value === '' || !is_object($field) || ($field->input ?? null) === 'hidden') continue;

            // Имената са валидни само ако формата е приложила точно този списък с потребители.
            if (is_string($value) && isset($userLabels[$name][$value])) {
                $parts[] = $name . '=' . self::cellText($userLabels[$name][$value]);
                continue;
            }
            $options = self::fieldOptions($field);
            if (is_scalar($value) && isset($options[$value])) {
                $verbal = self::cellText($options[$value]);
            } else {
                $verbal = is_object($field->type ?? null) ? self::cellText($field->type->toVerbal($value)) : '';
            }
            $raw = is_scalar($value) ? (string) $value : json_encode($value);

            // Дълъг keylist (напр. всички потребители) се заменя с думата му, за да не пълни контекста
            if ($verbal !== '' && (($field->type ?? null) instanceof type_Keylist || strlen($raw) > 100)) {
                $parts[] = $name . '=' . $verbal;
            } else {
                $parts[] = $name . '=' . $raw . (($verbal !== '' && $verbal !== $raw) ? " ({$verbal})" : '');
            }
        }

        return implode('; ', $parts);
    }


    /**
     * Опциите на поле от формата: изброимите и зададените с setOptions (напр. периодът)
     */
    protected static function fieldOptions($field)
    {
        $Type = $field->type ?? null;
        if ($Type instanceof type_Users) {
            // Общите избори (всички, екипи); отделните потребители се подават с ник
            $Type->prepareOptions();
            $res = array();
            foreach ((array) $Type->options as $key => $opt) {
                if (!is_object($opt) || !empty($opt->group) || preg_match('/^\d+_\d+$/', (string) $key)) continue;
                $res[$key] = $opt->title ?? $key;
            }

            return $res;
        }
        if (!is_object($Type) || ($Type instanceof type_Key) || ($Type instanceof type_Keylist)) {

            return array();
        }
        $options = $Type->options ?? null;
        if (!is_array($options) || !countR($options)) {
            $options = $Type->suggestions ?? null;
        }
        $res = array();
        foreach ((array) $options as $key => $caption) {
            if (is_object($caption)) {
                if (!empty($caption->group)) continue;
                $caption = $caption->title ?? '';
            }
            $res[$key] = is_string($caption) ? tr($caption) : $caption;
        }

        return $res;
    }


    /**
     * Ключ на опция за описанието: в кавички, когато съдържа интервал ("13 team"), иначе се чете като 13
     */
    protected static function optionKeyText($key)
    {
        $key = (string) $key;

        return strpos($key, ' ') === false ? $key : '"' . $key . '"';
    }


    /**
     * Опциите на изброимо поле: key=Заглавие, ...
     */
    protected static function optionsText($options, $limit = self::MAX_ENUM_OPTIONS)
    {
        $parts = array();
        foreach ($options as $key => $caption) {
            if ($key === '' || is_object($caption)) continue;
            $parts[] = self::optionKeyText($key) . '=' . self::cellText($caption);
            if (countR($parts) >= $limit) {
                $parts[] = '...';
                break;
            }
        }

        return countR($parts) ? ' [' . implode(', ', $parts) . ']' : '';
    }


    /**
     * Подредба по дата и още поле (номер, id) кара базата да чете и подрежда всички записи. Тук първо индексът дава
     * датата на последния нужен ред, а после се подреждат само записите до нея. Редовете и редът им са същите.
     *
     * @param core_Mvc   $mvc
     * @param core_Query $query
     * @param int        $count  Толкова реда от началото стигат за страницата и проверката за следваща
     */
    protected static function limitByDate($mvc, $query, $count)
    {
        $orders = array_values((array) ($query->orderBy ?? array()));
        $field = ltrim($orders[0]->field ?? '', '#');
        // Само първото поле: индексът му сам дава реда
        if (countR($orders) < 2 || ($mvc->fields[$field]->kind ?? null) !== 'FLD' || !($mvc->getFieldType($field, false) instanceof type_Date)) return;
        $index = null;
        foreach ((array) ($mvc->dbIndexes ?? array()) as $name => $def) {
            if (($def->type ?? null) !== 'FULLTEXT' && trim((string) (arr::make($def->fields ?? '')[0] ?? '')) === $field) $index = $name;
        }
        // Търсенето по думи и тесният филтър имат по-добър индекс, а броячът на странициращия иска всички редове
        if ($index === null || !empty($query->useCacheForPager) || !empty($query->groupBy) || !empty($query->unions)
            || preg_match('/\b(MATCH|LOCATE)\s*\(/i', implode(' ', array_filter((array) ($query->where ?? array()), 'is_string')))
            || self::isNarrowed($mvc, $query)) return;

        // Филтърът по период налага само индекса по създаване: базата да избира и от този на подредбата
        if (!empty($query->indexes[$mvc->dbTableName])) $query->useIndex($index);
        $isDesc = strtoupper(trim($orders[0]->direction ?? '')) === 'DESC';
        $last = clone $query;
        $last->orderBy = array();
        $last->orderBy($field, $isDesc ? 'DESC' : 'ASC');
        $last->show($field);
        $last->startFrom($count);
        $last->limit(1);
        try {
            $rec = self::withStatementTimeout($mvc->db, function () use ($last) {
                return $last->fetch();
            }, self::DATE_LIMIT_SECONDS);
        } catch (aida_exception_Timeout $e) {
            // Малко съвпадения, пръснати в целия период: остава обичайната подредба
            return;
        }
        $date = $rec->{$field} ?? null;
        if ($date === null || $date === '') return;
        // Празната дата е първа при възходящ ред
        $query->where(array($isDesc ? "#{$field} >= '[#1#]'" : "(#{$field} <= '[#1#]' OR #{$field} IS NULL)", $date));
    }


    /**
     * Без насочването към индекса по дата на създаване (acc_plg_DocumentSummary), когато условие сочи конкретни записи:
     * иначе базата обхожда целия период и пренебрегва по-тесния индекс (по папка, сума и др.)
     */
    protected static function releaseDateIndex($mvc, $query)
    {
        $table = $mvc->dbTableName ?? null;
        if (!$table || empty($query->indexes[$table])) {

            return;
        }
        if (!self::isNarrowed($mvc, $query)) return;
        foreach ((array) ($mvc->dbIndexes ?? array()) as $name => $index) {
            if (trim((string) (arr::make($index->fields ?? '')[0] ?? '')) === 'createdOn') unset($query->indexes[$table][$name]);
        }
    }


    /** Има ли условие по индексирано поле, което сочи конкретни записи (папка, контрагент, сума), а не цял период */
    protected static function isNarrowed($mvc, $query)
    {
        $narrow = array('id' => true);
        foreach ((array) ($mvc->dbIndexes ?? array()) as $index) {
            $first = trim((string) (arr::make($index->fields ?? '')[0] ?? ''));
            if ($first === 'createdOn') continue;
            $Type = ($first !== '' && isset($mvc->fields[$first])) ? $mvc->getFieldType($first, false) : null;
            $mvcName = is_object($Type) ? strtolower((string) ($Type->params['mvc'] ?? '')) : '';
            if (self::fieldKind($Type) === 'number' || aida_utility_References::getHandleTarget($Type) !== null || $mvcName === 'doc_threads') {
                $narrow[$first] = true;
            }
        }
        foreach ((array) ($query->where ?? array()) as $cond) {
            // Стеснява само самостоятелно = или IN; условие с OR - не
            if (is_string($cond) && preg_match('/^#(\w+)\s*(=|IN\s*\()/i', trim($cond), $m) && isset($narrow[$m[1]]) && !preg_match('/\sOR\s/i', $cond)) {
                return true;
            }
        }

        return false;
    }


    /**
     * Индексираните ключови полета (първа колона на индекс) - с тях се стеснява голяма таблица
     */
    protected static function indexedKeyFields($mvc)
    {
        return array_values(array_filter(self::getIndexedFields($mvc), function ($field) use ($mvc) {
            return $field !== 'id' && self::fieldKind($mvc->getFieldType($field)) === 'key';
        }));
    }


    /**
     * Голямата таблица се листва само стеснена до една стойност на индексиран ключ (сензор, папка, артикул): тогава
     * базата чете само неговите редове. Множество стойности или поле без индекс сканират цялата таблица
     */
    protected static function pinsIndexedKey($mvc, $opts)
    {
        $keys = self::indexedKeyFields($mvc);
        $pinned = function ($value) { return is_scalar($value) && trim((string) $value) !== ''; };
        foreach ($opts['where'] as $cond) {
            if ($cond['op'] === 'eq' && in_array($cond['field'], $keys, true) && $pinned($cond['value'])) return true;
        }
        foreach ($opts['filter'] as $name => $value) {
            if (in_array($name, $keys, true) && $pinned($value)) return true;
        }

        return false;
    }


    /**
     * Индексираните полета на модела - за съвет при бавна заявка
     */
    protected static function getIndexedFields($mvc)
    {
        $fields = array('id');
        foreach ((array) ($mvc->dbIndexes ?? array()) as $index) {
            $first = trim((string) (arr::make($index->fields ?? '')[0] ?? ''));
            if ($first !== '' && isset($mvc->fields[$first])) {
                $fields[] = $first;
            }
        }

        return array_values(array_unique($fields));
    }


    /**
     * Заглавие на колона без групата на формата и маркерите за превод
     */
    public static function captionText($caption)
    {
        $parts = array();
        foreach (explode('->', ltrim((string) $caption, '@')) as $part) {
            $parts[] = self::cellText(tr($part));
        }

        return implode(' › ', array_filter($parts, 'strlen'));
    }


    /**
     * Клетка от вербалния ред като кратък текст за Markdown
     */
    public static function cellText($value, $maxLength = self::MAX_CELL_LENGTH)
    {
        if ($value instanceof core_ET) {
            $value = $value->getContent();
        }
        if (!is_scalar($value)) {

            return '';
        }
        $value = (string) $value;
        if (self::isHiddenCell($value)) {

            return self::HIDDEN_CELL;
        }
        $value = preg_replace('/<br\s*\/?>|<\/(div|p|li|tr)>/i', ' / ', $value);
        $value = str_replace("\xC2\xA0", ' ', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $value = preg_replace('/\[#[^#\]]+#\]/u', '', $value);
        $value = trim(preg_replace(array('/\s+/u', '/( \/ )+/', '/^ ?\/ | \/ ?$/'), array(' ', ' / ', ''), $value));
        if (mb_strlen($value) > $maxLength) {
            $value = mb_substr($value, 0, $maxLength - 1) . '…';
        }

        return str_replace('|', '\|', $value);
    }


    /**
     * Скрита от рендера клетка (doc_plg_HidePrices)
     */
    protected static function isHiddenCell($value)
    {
        if ($value instanceof core_ET) {
            $value = $value->getContent();
        }

        return is_string($value) && strpos($value, 'confidential-field') !== false;
    }


    /**
     * Изпълнява заявките с таван на времето за сесията на връзката; без $seconds таванът е $maxSeconds
     *
     * @throws aida_exception_Timeout
     */
    public static function withStatementTimeout($db, $callback, $seconds = null)
    {
        return aida_utility_Query::withTimeLimit($db, $callback, $seconds ?? self::$maxSeconds ?? self::DEFAULT_SECONDS, $seconds === null);
    }


    /**
     * Код на прекъсването от SQL лимита, 0 при разпознаване само по текста, null при друга грешка
     */
    public static function getTimeoutCode($e)
    {
        return aida_utility_Handles::getTimeoutCode($e);
    }
}
