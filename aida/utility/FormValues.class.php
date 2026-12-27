<?php


/**
 * Стойностите на подготвена форма във вида, в който ги праща браузърът, и опциите на полетата ѝ.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_FormValues extends core_BaseClass
{
    /**
     * Над толкова реда в модела key/keylist поле без зададени опции не се материализира
     * (напр. keylist към fileman_Files - милиони файлове), а се търси със заявка
     */
    const LARGE_REFERENCE_ROWS = 5000;


    /**
     * Над толкова опции етикетите не се превеждат допълнително на bg и en
     */
    const MAX_LABEL_LANGUAGE_OPTIONS = 300;


    /**
     * Кеш в процеса: модел и условие => дали е над LARGE_REFERENCE_ROWS
     *
     * @var array
     */
    protected static $largeReferences = array();


    /**
     * Събира стойностите от подготвена форма (вкл. материализираните дефолти) в
     * Request-формат [име => стойност], готови за бутане при save pass.
     *
     * Различава се от pushFormSubmitValues по това, че НЕ push-ва директно, а
     * връща масив - ползва се за двупасовата схема в simulateDocCreateForm, при
     * която първо се подготвят дефолтите, после се правят save с пълния набор.
     *
     * @param core_Form    $form
     *
     * @return array [fieldName => requestValue]
     */
    public static function collectFormValuesForResubmit($form)
    {
        $values = array();

        if (!empty($form->showFields)) {
            // Браузърът праща скритите полета и извън showFields (core_Form::renderHidden),
            // а при refresh bgERP не презарежда записа: без тях формата за промяна остава без нишка
            $fields = (array) $form->selectFields('', $form->showFields) + (array) $form->selectFields("#input == 'hidden'");
        } else {
            $fields = $form->selectFields("#input != 'none'");
        }

        foreach ((array) $fields as $name => $field) {
            if (isset($form->rec) && property_exists($form->rec, $name) && $form->rec->{$name} !== null && $form->rec->{$name} !== '') {
                $value = self::browserChoiceValue($field, self::fieldValueToRequestValue($field, $form->rec->{$name}));
                if ($value !== '') {
                    $values[$name] = $value;
                }
            }
        }

        return $values;
    }


    /**
     * Стойността, която селектът изпраща: дефолт извън опциите (напр. преименуван обект
     * от предишен документ) не се показва, браузърът праща първата опция.
     */
    protected static function browserChoiceValue($field, $value)
    {
        $type = $field->type ?? null;
        if (self::isSingleUserType($type) && !empty($type->params['allowEmpty']) && is_scalar($value) && (string) $value !== ''
            && empty($type->params['isReadOnly']) && empty($field->readOnly)
            && !in_array($field->input ?? null, array('none', 'hidden', 'readonly', 'disabled'), true)) {
            // Например отговорникът на папката може да не е сред закупчиците.
            $id = self::providedOptionValue($field, $value);

            return isset(self::getFullOptionsForValidation($field)[$id]) ? $id : '';
        }

        $options = $field->options ?? null;
        if (!is_array($options) || !countR($options) || !is_scalar($value) || (string) $value === ''
            || $type instanceof type_Key || $type instanceof type_Key2 || self::isMultipleOptionField($field)
            || array_key_exists((string) $value, $options)) {
            return $value;
        }

        return (string) key($options);
    }


    /**
     * Конвертира стойност от $form->rec към стойност, която реалният HTML input
     * би върнал в Request при submit.
     *
     * Duration inputs take numbers in the field's configured unit; records store seconds.
     *
     * @param object $field
     * @param mixed  $value
     *
     * @return mixed
     */
    protected static function fieldValueToRequestValue($field, $value)
    {
        if ($value === null) {
            return '';
        }

        if (isset($field->type) && ($field->type instanceof type_Users)) {
            return self::usersOptionKey($field, $value);
        }

        // Native percent values are fractions; form inputs use percentage points.
        if (isset($field->type) && ($field->type instanceof type_Percent) && is_numeric($value)) {
            return ($value + 0) * 100;
        }

        // В rec е keylist от id-та на лица, а входът на формата са операторските им кодове
        if (isset($field->type) && ($field->type instanceof planning_type_Operators) && is_string($value) && keylist::isKeylist($value)) {
            return (string) planning_Hr::keylistToParsableString($value);
        }

        // В rec е keylist от id-та на файлове, а входът на формата са хендъли
        if (isset($field->type) && ($field->type instanceof fileman_type_Files) && is_string($value) && keylist::isKeylist($value)) {
            try {
                return self::fileHandleList($field->type->toHidden($value));
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                return $value;
            }
        }

        // Keylist входът (вкл. userList) приема само масив; низ |1|2| при повторно подаване се губи
        if (isset($field->type) && ($field->type instanceof type_Keylist) && is_string($value) && keylist::isKeylist($value)) {
            $ids = keylist::toArray($value);

            return countR($ids) ? array_combine($ids, $ids) : array();
        }

        if (isset($field->type) && ($field->type instanceof type_Time) && is_numeric($value)) {
            // A select must submit the original option key, including verbal duration keys.
            foreach (array_keys((array) ($field->options ?? array())) as $key) {
                $seconds = (clone $field->type)->fromVerbal($key);
                if (is_numeric($seconds) && $seconds == $value) return $key;
            }

            return $value / $field->type->fromVerbal(1);
        }

        return $value;
    }


    /**
     * Хендълите от подадена стойност на поле за файлове: масив, "fh1,fh2" или [file=fh]име[/file]
     *
     * @param mixed $value
     *
     * @return array
     */
    protected static function fileHandleList($value)
    {
        $items = is_array($value) ? array_values($value) : preg_split('/\s*,\s*/', trim((string) $value));
        $res = array();
        foreach ($items as $item) {
            $item = trim((string) $item);
            if (preg_match('/^\[file=([^\]]+)\]/', $item, $m)) {
                $item = $m[1];
            }
            if ($item !== '') {
                $res[$item] = $item;
            }
        }

        return array_values($res);
    }


    /**
     * Поле за файлове: fileman_type_Files (keylist към fileman_Files) или fileman_FileType
     * (един файл). Стойността е файлов хендъл, а не опция от списък
     *
     * @param object $field
     *
     * @return string|null  'files', 'file' или null
     */
    protected static function fileFieldKind($field)
    {
        $type = is_object($field) ? ($field->type ?? null) : null;
        if ($type instanceof fileman_type_Files) {

            return 'files';
        }

        return ($type instanceof fileman_FileType) ? 'file' : null;
    }


    /**
     * Convert stored Users values to an exact allowed select key, never a closest team.
     * Keep unknown values invalid so form/option validation can explain the error.
     */
    protected static function usersOptionKey($field, $value)
    {
        if ($value === null || $value === '') {
            return $value;
        }
        if (!is_scalar($value)) {
            // The native Users converter accepts scalar keys only.
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        $options = self::extractFieldOptions($field);
        if (isset($options[$value])) {
            return (string) $value;
        }
        $stored = is_numeric($value) ? '|' . $value . '|' : (string) $value;
        foreach ((array) $options as $key => $option) {
            if (is_object($option) && empty($option->group) && ($option->keylist ?? null) === $stored) {
                return (string) $key;
            }
        }

        return (string) $value;
    }


    /**
     * Единичен избор на потребител, без смесения избор на потребител или роля.
     */
    protected static function isSingleUserType($type)
    {
        return $type instanceof type_User && !($type instanceof type_UserOrRole);
    }


    /**
     * Дали поле приема няколко стойности от options.
     *
     * @param object $field
     *
     * @return bool
     */
    protected static function isMultipleOptionField($field)
    {
        if (!is_object($field) || !is_object($field->type ?? null)) {
            return false;
        }

        return (($field->type instanceof type_Keylist) && !($field->type instanceof type_Users))
            || ($field->type instanceof type_UserList)
            || ($field->type instanceof type_Set);
    }


    /**
     * Извлича опции на поле (enum/key/keylist/set), без да хвърля.
     */
    protected static function extractFieldOptions($field, $silent = false, $ignoreFieldOptions = false)
    {
        if (!$ignoreFieldOptions && !empty($field->options) && is_array($field->options ?? null)) {
            return $field->options;
        }

        $type = $field->type;

        // Файловете и големите модели не се зареждат целите (виж isLargeReferenceField())
        if (self::fileFieldKind($field) || self::isLargeReferenceField($field)) {

            return null;
        }

        if ($ignoreFieldOptions && is_object($type)) {
            try {
                $type->options = null;
                $type->suggestions = null;
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
            }
        }

        try {
            // type_Users stores a keylist but renders a SINGLE role-filtered select.
            // Inherited getSuggestions() would expose the unrelated full user list.
            if ($type instanceof type_Users) {
                $type->prepareOptions();
                return $type->options ?? array();
            }
            if ($type instanceof type_Enum) {
                return method_exists($type, 'prepareOptions') ? $type->prepareOptions() : ($type->options ?? null);
            }
            if ($type instanceof type_Key2) {
                // не материализираме целия набор за key2 тук
                return null;
            }
            if ($type instanceof type_Key) {
                return method_exists($type, 'prepareOptions') ? $type->prepareOptions() : ($type->options ?? null);
            }
            if ($type instanceof type_Keylist) {
                return $type->getSuggestions();
            }
            if ($type instanceof type_Set) {
                return $type->suggestions ?? null;
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return null;
        }

        return null;
    }


    /**
     * Подадена стойност на изборно поле, приведена към ключовете на опциите: етикет на опция
     * и ник на потребител се заменят с ключа им. Ползва се и при записа, и при валидацията.
     *
     * @param object $field
     * @param mixed  $value
     *
     * @return mixed
     */
    protected static function providedOptionValue($field, $value)
    {
        $fType = $field->type ?? null;
        if ($fType instanceof type_UserList) {
            return self::userListNicksToIds($fType, $value);
        }
        // При обикновен key числото е id - не зареждаме опциите за него; големите таблици - никога
        if (self::isUnmaterializedKeyField($field) || self::isLargeReferenceField($field)) {
            return $value;
        }
        if (($fType instanceof type_Enum) || ($fType instanceof type_Set)
            || (($fType instanceof type_Key) && (($fType instanceof type_CustomKey) || !is_numeric($value)))) {
            $value = self::optionLabelsToKeys($field, $value, $fType instanceof type_Set);
            if (self::isSingleUserType($fType) && is_string($value) && preg_match('/^\d+_\d+$/D', $value)
                && isset(self::extractFieldOptions($field)[$value])) {
                return self::userIdFromKey($value);
            }
        }

        return $value;
    }


    /**
     * Стойност на изборно поле, подадена с етикета на опция вместо с ключа ѝ, се заменя
     * с ключа, когато етикетът съвпада точно с една опция. Така опции с ключове 0, 1, 2...,
     * които в JSON схемата излизат като списък без ключове, се приемат и по текст.
     *
     * @param object $field
     * @param mixed  $value
     * @param bool   $multiple стойност на type_Set - ключове, разделени със запетая
     *
     * @return mixed
     */
    protected static function optionLabelsToKeys($field, $value, $multiple = false)
    {
        // JSON списък: type_Set::fromVerbal() взима ключовете на масива, т.е. позициите 0, 1...
        if ($multiple && is_array($value) && countR($value) && array_values($value) === $value
            && countR(array_filter($value, 'is_scalar')) === countR($value)) {
            $value = implode(',', $value);
        }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return $value;
        }
        $parts = array_map('trim', $multiple ? explode(',', (string) $value) : array((string) $value));
        $options = null;
        $labels = null;
        $changed = false;
        foreach ($parts as $i => $part) {
            if ($part === '') {
                continue;
            }
            if ($options === null) {
                $options = self::extractFieldOptions($field);
                if (!is_array($options)) {
                    return $value;
                }
            }
            if (array_key_exists($part, $options)) {
                continue;
            }
            if ($labels === null) {
                $labels = self::optionLabelIndex($options);
            }
            $label = self::optionLabelKey($part);
            $keys = $labels[$label] ?? array();
            if (!$keys && $label !== '' && $field->type instanceof type_Key && !empty($field->type->params['selectBg'])) {
                $keys = self::localizedKeyMatches($field->type, $options, $label);
            }
            if (countR($keys) === 1) {
                $parts[$i] = (string) reset($keys);
                $changed = true;
            }
        }

        return $changed ? implode(',', array_filter($parts, 'strlen')) : $value;
    }


    /**
     * Нормализиран етикет => ключове на опциите с този етикет (преведен и в двата езика на "бг||en")
     *
     * @param array $options
     *
     * @return array
     */
    protected static function optionLabelIndex($options)
    {
        $index = array();
        // Моделът вижда етикетите на езика на схемата, който може да не е текущият
        $languages = array(null);
        if (countR($options) <= self::MAX_LABEL_LANGUAGE_OPTIONS && class_exists('core_Lg', false)) {
            $languages = array_unique(array(null, 'bg', 'en'));
        }
        foreach ($languages as $lg) {
            if ($lg !== null) {
                core_Lg::push($lg);
            }
            try {
                self::addOptionLabels($index, $options);
            } finally {
                if ($lg !== null) {
                    core_Lg::pop();
                }
            }
        }

        return $index;
    }


    /**
     * Добавя към индекса етикетите на опциите на текущия език
     */
    protected static function addOptionLabels(&$index, $options)
    {
        foreach ($options as $key => $title) {
            if ($key === '' || $key === ' ') {
                continue;
            }
            if (is_object($title)) {
                if (!empty($title->group)) {
                    continue;
                }
                $title = $title->title ?? '';
            }
            $title = (string) $title;
            $variants = array_merge(array(strip_tags((string) tr($title)), str_replace('|', '', $title)), explode('||', $title));
            foreach ($variants as $variant) {
                $variant = self::optionLabelKey(str_replace('|', '', $variant));
                if ($variant !== '') {
                    $index[$variant][(string) $key] = $key;
                }
            }
        }

    }


    /**
     * Сравнимата форма на етикет: без регистър и излишни интервали
     */
    protected static function optionLabelKey($label)
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $label)));
    }


    /**
     * Вече заредените опции на key съдържат заглавия само на един език.
     * При пропуснато име проверява двете полета за заглавие само сред избираемите ключове.
     *
     * @param type_Key $type
     * @param array    $options
     * @param string   $label - нормализирано заглавие
     * @return array
     */
    protected static function localizedKeyMatches($type, $options, $label)
    {
        $select = $type->params['select'] ?? null;
        $selectBg = $type->params['selectBg'];
        if (!$select || empty($type->params['mvc']) || ($type->params['key'] ?? 'id') !== 'id') {

            return array();
        }
        $mvc = cls::get($type->params['mvc']);
        if (!$mvc->getField($select, false) || !$mvc->getField($selectBg, false)) {

            return array();
        }
        $ids = array();
        foreach ($options as $id => $title) {
            if (ctype_digit((string) $id) && !(is_object($title) && !empty($title->group))) {
                $ids[] = $id;
            }
        }
        if (!$ids) {

            return array();
        }
        $query = $mvc->getQuery();
        $query->in('id', $ids);
        $query->show("id,{$select},{$selectBg}");
        $keys = array();
        while ($rec = $query->fetch()) {
            if (self::optionLabelKey($rec->{$select} ?? '') === $label || self::optionLabelKey($rec->{$selectBg} ?? '') === $label) {
                $keys[] = $rec->id;
                if (count($keys) === 2) {
                    break;
                }
            }
        }

        return $keys;
    }


    /**
     * Ник вместо user id в type_UserList (напр. sharedUsers): ник от позволените потребители
     * става id; числата и непознатите стойности остават за валидацията
     *
     * @param type_UserList $fType
     * @param mixed         $value
     *
     * @return mixed
     */
    protected static function userListNicksToIds($fType, $value)
    {
        $list = is_array($value) ? $value : (is_string($value) ? preg_split('/[\s,|]+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY) : null);
        if (!is_array($list)) {
            return $value;
        }
        $nicks = null;
        foreach ($list as $i => $item) {
            if (!is_string($item) || ctype_digit(trim($item)) || trim($item) === '') {
                continue;
            }
            if ($nicks === null) {
                $nicks = array();
                foreach ((array) self::userListUserOptions($fType) as $userId => $nick) {
                    $nicks[self::optionLabelKey(ltrim($nick, '@'))][$userId] = $userId;
                }
            }
            $ids = $nicks[self::optionLabelKey(ltrim($item, '@'))] ?? array();
            if (countR($ids) === 1) {
                $list[$i] = reset($ids);
            }
        }

        // type_Keylist::fromVerbal_() приема само масив - низ "|11|" се губи без грешка
        // Ключът е самото id: в списък [1] единицата иначе се чете като отметка на позиция 0
        $list = array_values(array_filter($list, 'is_scalar'));

        return countR($list) ? array_combine($list, $list) : array();
    }


    /**
     * Позволените потребители на type_UserList като userId => ник, без групите.
     *
     * @param type_UserList $fType
     *
     * @return array|null NULL, ако suggestions не могат да се подготвят
     */
    protected static function userListUserOptions($fType)
    {
        try {
            $fType->prepareSuggestions();
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return null;
        }

        $res = array();
        foreach ((array) ($fType->suggestions ?? array()) as $key => $val) {
            if (is_object($val)) {
                continue;
            }
            $userId = self::userIdFromKey($key);
            if ($userId) {
                $res[$userId] = (string) $val;
            }
        }

        return $res;
    }


    /**
     * Извлича чист userId от композитен ключ на userlist (roleId_userId) или
     * от гол userId. Последната част след '_' е userId.
     *
     * @param string|int $key
     *
     * @return int|null
     */
    protected static function userIdFromKey($key)
    {
        $key = (string) $key;
        if (strpos($key, '_') !== false) {
            $parts = explode('_', $key);
            $last = end($parts);
        } else {
            $last = $key;
        }

        return ctype_digit((string) $last) ? (int) $last : null;
    }


    /**
     * Връща пълния списък options за поле, ако може да се извлече безопасно.
     * NULL означава "нямаме пълен набор" и не трябва да валидираме.
     *
     * @param object $field
     *
     * @return array|null
     */
    protected static function getFullOptionsForValidation($field)
    {
        if (!is_object($field) || !is_object($field->type ?? null)) {
            return null;
        }

        $fType = $field->type;

        // type_Key2 е lazy. Без explicit търсене нямаме пълен набор, затова не
        // валидираме тук срещу sample.
        if ($fType instanceof type_Key2) {
            return null;
        }

        // Ключовете на suggestions са екип_потребител, а инструментите подават голи user id
        if ($fType instanceof type_UserList) {
            return self::userListUserOptions($fType);
        }
        if (self::isSingleUserType($fType)) {
            return self::searchOptionsForField($field, '', PHP_INT_MAX);
        }

        $isOptionField = ($fType instanceof type_Key)
            || ($fType instanceof type_Keylist)
            || ($fType instanceof type_UserList)
            || ($fType instanceof type_Enum)
            || ($fType instanceof type_Set)
            || (!empty($field->options) && is_array($field->options ?? null));

        if (!$isOptionField) {
            return null;
        }

        $ignoreFieldOptions = self::shouldRefreshOptionsForModeFilteredRef($fType);
        $options = (!$ignoreFieldOptions && !empty($field->options) && is_array($field->options ?? null))
            ? $field->options
            : self::extractFieldOptions($field, false, $ignoreFieldOptions);

        return is_array($options) ? $options : null;
    }


    /**
     * Дали опциите на reference поле трябва да се презаредят заради активни
     * Mode филтри от вида <Class>_selectIds / <Class>_notSelectIds.
     *
     * @param core_Type $fType
     *
     * @return bool
     */
    protected static function shouldRefreshOptionsForModeFilteredRef($fType)
    {
        if (!is_object($fType)) {
            return false;
        }

        $refMvc = $fType->params['mvc'] ?? null;
        if (!$refMvc) {
            return false;
        }

        try {
            $refInst = cls::get($refMvc);
            $className = $refInst->className ?? $refMvc;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $className = $refMvc;
        }

        return isset($className)
            && (Mode::get("{$className}_selectIds") !== null || Mode::get("{$className}_notSelectIds") !== null);
    }


    /**
     * Търси в опциите на референтно поле (за searchFieldOptions).
     */
    protected static function searchOptionsForField($field, $query, $limit)
    {
        $fType = $field->type;

        // type_UserList и type_User - търсим сред потребителите по ник/име, връщаме чисти
        // userId => ник (без композитни ключове екип_потребител, дедупликирани).
        if (($fType instanceof type_UserList) || ($fType instanceof type_User)) {
            $singleUser = self::isSingleUserType($fType);
            $formOptions = $singleUser && is_array($field->options ?? null) ? $field->options : null;
            try {
                if ($fType instanceof type_User) {
                    if ($formOptions === null && (!$singleUser || empty($fType->options) || isset($fType->params['filter']))) {
                        $fType->prepareOptions();
                    }
                } elseif (method_exists($fType, 'prepareSuggestions')) {
                    $fType->prepareSuggestions();
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                if ($singleUser) {
                    return array();
                }
            }

            $listProp = ($fType instanceof type_User) ? 'options' : 'suggestions';
            $suggestions = $formOptions ?? $fType->{$listProp} ?? array();
            $q = trim(mb_strtolower((string) $query));
            $res = array();
            $teamMatches = false;
            foreach ((array) $suggestions as $key => $val) {
                if (is_object($val) && !empty($val->group)) {
                    $teamName = mb_strtolower(strip_tags((string) tr($val->title ?? '')));
                    $teamMatches = strlen($q) && mb_strpos($teamName, $q) !== false;
                    continue; // прескачаме групите
                }
                $userId = self::userIdFromKey($key);
                if (!$userId || isset($res[$userId]) || ($singleUser && !empty($val->attr['disabled']))) {
                    continue;
                }
                $nick = is_object($val) ? ($val->title ?? '') : $val;
                $nick = strip_tags((string) $nick);
                if (!strlen($nick)) {
                    continue;
                }
                if (!strlen($q) || $teamMatches || mb_strpos(mb_strtolower($nick), $q) !== false) {
                    $res[$userId] = $nick;
                    if (countR($res) >= $limit) {
                        break;
                    }
                }
            }

            return $res;
        }

        // key2 - истинско lazy search през getOptions($limit, $query)
        if ($fType instanceof type_Key2) {
            try {
                $opts = $fType->getOptions($limit, $query);
                return self::flattenOptions($opts);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                return array();
            }
        }

        if (self::fileFieldKind($field)) {

            return array();
        }
        $ignoreFieldOptions = self::shouldRefreshOptionsForModeFilteredRef($fType);
        if (($ignoreFieldOptions || empty($field->options)) && self::isLargeReferenceField($field)) {

            return self::queryReferenceOptions($field, $query, $limit);
        }

        // key/keylist - филтър по substring върху материализираните опции
        $options = (!$ignoreFieldOptions && !empty($field->options) && is_array($field->options ?? null))
            ? $field->options
            : self::extractFieldOptions($field, false, $ignoreFieldOptions);

        $query = trim(mb_strtolower($query));
        if (!strlen($query)) {
            return self::flattenOptions($options, $limit);
        }

        // Заглавията се показват преведени или транслитерирани: сравняваме и с оригинала, без регистър и азбука
        $normQuery = plg_Search::normalizeText($query);
        $flat = self::flattenOptions($options);
        $res = array();
        foreach ($flat as $k => $v) {
            $orig = $options[$k] ?? '';
            $orig = strip_tags((string) (is_object($orig) ? ($orig->title ?? '') : $orig));
            $matches = mb_strpos(mb_strtolower($v), $query) !== false;
            if (!$matches && strlen($normQuery)) {
                $matches = strpos(plg_Search::normalizeText($v), $normQuery) !== false
                    || strpos(plg_Search::normalizeText($orig), $normQuery) !== false;
            }
            if ($matches) {
                $res[$k] = $v;
                if (countR($res) >= $limit) {
                    break;
                }
            }
        }

        if (!countR($res) && strlen($normQuery)) {
            $res = self::searchOptionsInDefaultLang($field, $normQuery, $flat, $limit);
        }

        return $res;
    }


    /**
     * Опции на голямо key/keylist поле със заявка: по id при число, иначе по текст в
     * полето select; без текст - последните записи
     *
     * @param object $field
     * @param string $search
     * @param int    $limit
     *
     * @return array  id => заглавие
     */
    protected static function queryReferenceOptions($field, $search, $limit)
    {
        $type = $field->type;
        $res = array();
        try {
            $mvc = cls::get($type->params['mvc']);
            $query = $mvc->getQuery();
            $where = trim((string) ($type->params['where'] ?? ''));
            if ($where !== '') {
                $query->where($where);
            }
            $select = $type->params['select'] ?? null;
            $selectField = null;
            if ($select && ($fld = $mvc->getField($select, false)) && in_array($fld->kind ?? null, array('FLD', 'EXT', 'XPR'), true)) {
                $selectField = $select;
            }
            $search = trim((string) $search);
            if ($search !== '') {
                if (ctype_digit($search)) {
                    $query->where(array('#id = [#1#]', $search));
                } elseif ($selectField) {
                    $query->like($selectField, $search);
                } else {

                    return $res;
                }
            }
            $query->show('id' . ($selectField ? ",{$selectField}" : ''));
            $query->orderBy('id', 'DESC');
            $query->limit(max(1, (int) $limit));
            while ($rec = $query->fetch()) {
                $res[$rec->id] = $selectField ? strip_tags((string) ($rec->{$selectField} ?? '')) : strip_tags((string) $mvc->getTitleById($rec->id, false));
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {

            return array();
        }

        return $res;
    }


    /**
     * Търси опциите по заглавията им на основния език, а връща показаните (преведени) заглавия
     */
    protected static function searchOptionsInDefaultLang($field, $normQuery, $flat, $limit)
    {
        $lg = core_Lg::getDefaultLang();
        if (!$lg || $lg == core_Lg::getCurrent()) {

            return array();
        }

        $copy = clone $field;
        $copy->type = clone $field->type;
        core_Lg::push($lg);
        try {
            $origFlat = self::flattenOptions(self::extractFieldOptions($copy, false, true));
        } finally {
            core_Lg::pop();
        }

        $res = array();
        foreach ((array) $origFlat as $k => $title) {
            if (isset($flat[$k]) && strpos(plg_Search::normalizeText($title), $normQuery) !== false) {
                $res[$k] = $flat[$k];
                if (countR($res) >= $limit) {
                    break;
                }
            }
        }

        return $res;
    }


    /**
     * Изравнява опции до прост key=>стринг; маха групи и празни.
     * $limit bounds translated results; $total counts all selectable options.
     */
    protected static function flattenOptions($options, $limit = null, &$total = null)
    {
        $res = array();
        $total = 0;
        if (!is_array($options)) {
            return $res;
        }
        foreach ($options as $k => $v) {
            if ($k === '' || $k === ' ') {
                continue;
            }
            if (is_object($v) && !empty($v->group)) {
                continue;
            }
            $total++;
            // Count the remaining choices without translating titles that will not be returned.
            if ($limit === null || count($res) < $limit) {
                $title = is_object($v) ? ($v->title ?? '') : ($v ?? '');
                $label = strip_tags((string) tr($title));
                $attr = is_object($v) ? ($v->attr ?? array()) : array();
                $color = is_array($attr) ? ($attr['data-color'] ?? null) : null;
                if (is_string($color) && preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/iD', $color)) {
                    // select2/js/adapter.js uses this sentinel for a rainbow swatch.
                    if ($color === '#fd0203') {
                        $label = '[multicolor] ' . $label;
                    } else {
                        $color = strtolower($color);
                        if (strlen($color) === 4) {
                            $color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3];
                        }
                        $label = '[' . $color . '] ' . $label;
                    }
                }
                $res[$k] = $label;
            }
        }

        return $res;
    }


    /**
     * Дали полето е key към модел без материализиран списък опции (напр. originId,
     * key(mvc=doc_Containers)). prepareOptions() на такъв тип зарежда цялата таблица -
     * милиони редове при контейнерите - затова стойността се проверява поотделно.
     *
     * @param object $field
     *
     * @return bool
     */
    protected static function isUnmaterializedKeyField($field)
    {
        if (!is_object($field) || !is_object($field->type ?? null)) {
            return false;
        }
        $type = $field->type;

        return ($type instanceof type_Key) && !($type instanceof type_Key2) && !self::isSingleUserType($type)
            && empty($type->params['group'])
            && !(is_array($field->options ?? null) && countR($field->options))
            && !(is_array($type->options ?? null) && countR($type->options));
    }


    /**
     * Key/keylist поле към голям модел без опции, зададени от формата: пълният списък
     * е цялата таблица, затова опциите се търсят със заявка (виж queryReferenceOptions())
     *
     * @param object $field
     *
     * @return bool
     */
    protected static function isLargeReferenceField($field)
    {
        $type = is_object($field) ? ($field->type ?? null) : null;
        if (!is_object($type) || $type instanceof type_Key2 || $type instanceof type_UserList || $type instanceof type_Users || self::isSingleUserType($type)
            || self::fileFieldKind($field) || !(($type instanceof type_Key) || ($type instanceof type_Keylist))
            || !empty($type->params['group']) || empty($type->params['mvc'])) {

            return false;
        }
        foreach (array($field->options ?? null, $type->options ?? null, $type->suggestions ?? null) as $preset) {
            if (is_array($preset) && countR($preset)) {

                return false;
            }
        }
        $where = trim((string) ($type->params['where'] ?? ''));
        $key = $type->params['mvc'] . '|' . $where;
        if (!array_key_exists($key, self::$largeReferences)) {
            self::$largeReferences[$key] = false;
            try {
                $query = cls::get($type->params['mvc'])->getQuery();
                if ($where !== '') {
                    $query->where($where);
                }
                $query->show('id');
                $query->limit(self::LARGE_REFERENCE_ROWS + 1);
                $count = 0;
                while ($query->fetch()) {
                    $count++;
                }
                self::$largeReferences[$key] = $count > self::LARGE_REFERENCE_ROWS;
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // Непроверим модел остава с досегашното поведение
            }
        }

        return self::$largeReferences[$key];
    }
}
