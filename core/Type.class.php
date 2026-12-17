<?php


/**
 * Клас 'core_Type' - Прототип на класовете за типове
 *
 *
 * @category  ef
 * @package   core
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class core_Type extends core_BaseClass
{
    /**
     * Параметрите на типа
     *
     * @var array
     */
    public $params;


    /**
     *
     */
    public $viewrows;


    /**
     *
     */
    public $maxFieldSize;


    /**
     * Опциите на типа
     *
     * @var array
     */
     public $options;
    
    
    /**
     * Предложенията с опции на типа
     *
     * @var array
     */
    public $suggestions;
    
    
    public $tdClass = '';
    
    
    public $error = '';
    
    
    /**
     * Конструктор. Дава възможност за инициализация
     */
    public function __construct($params = array())
    {
        if (is_array($params) && countR($params)) {
            $this->params = $params;
        }
    }
    
    
    /**
     * Премахваме HTML елементите при визуализацията на всички типове,
     * които не предефинират тази функция
     */
    public function toVerbal_($value)
    {
        if ($value === null) {
            
            return;
        }

        if (!Mode::is('text-export', 'csv')) {
            $value = self::escape($value);

            if (!empty($this->params['truncate']) && mb_strlen($value) > $this->params['truncate']) {
                $value = mb_substr($value, 0, $this->params['truncate']);
                $value .= '...';
            }

            if (!empty($this->params['wordwrap']) && strlen($value)) {
                $value = wordwrap($value, $this->params['wordwrap'], "<br />\n");
            }
        }
        
        return $value;
    }
    
    
    /**
     * Ескейпване на HTML таговете
     */
    public static function escape($value)
    {
        $value = $value ?? '';
        $value = str_replace(array('&', '<', '&amp;lt;', '&amp;amp;'), array('&amp;', '&lt;', '&lt;', '&amp;'), $value);
        
        return $value;
    }
    
    
    /**
     * Връща стойността по подразбиране за съответния тип
     */
    public function defVal()
    {
        return isset($this->defaultValue) ? $this->defaultValue : null;
    }
    
    
    /**
     * Връща атрибутите на елемента TD необходими при таблично
     * представяне на стойността
     */
    public function getTdClass()
    {
        return $this->tdClass;
    }
    
    
    /**
     * Добавяне атрибута към стринга
     *
     * @param string $class
     */
    public function appendTdClass($class)
    {
        $this->tdClass .= ($this->tdClass) ? ' ' . $class : $class;
    }
    
    
    /**
     * Този метод трябва да конвертира от вербално към вътрешно
     * представяне дадената стойност
     *
     * @param mixed $verbalValue
     *
     * @return mixed
     */
    public function fromVerbal_($verbalValue)
    {
        return $verbalValue;
    }
    
    
    /**
     * Този метод трябва генерира xHTML код, който да представлява
     * полето за въвеждане на конкретния формат информация
     *
     * @param string     $name
     * @param string     $value
     * @param array|NULL $attr
     *
     * @return core_ET
     */
    public function renderInput_($name, $value = '', &$attr = array())
    {
        $value = $this->toVerbal($value);
        
        return ht::createTextInput($name, $value, $attr);
    }
    
    
    /**
     * Връща размера на полето в базата данни
     */
    public function getDbFieldSize()
    {
        $size = $this->params['size'] ?? $this->params[0] ?? $this->dbFieldLen ?? null;
        
        return $size;
    }
    
    
    protected function _baseGetMysqlAttr()
    {
        $res = new stdClass();
        
        $res->size = $this->getDbFieldSize();
        
        $res->type = strtoupper($this->dbFieldType);
        
        // Ключовете на опциите на типа, са опциите в MySQL
        if (countR($this->options)) {
            foreach ($this->options as $key => $val) {
                $res->options[] = $key;
            }
        }
        
        if ($this->params['unsigned'] ?? null) {
            $res->unsigned = true;
        }

        if ($this->params['collate'] ?? null) {
            $res->collation = $this->params['collate'];
        } elseif ($this->params['ci'] ?? null) {
            $res->collation = 'ci';
        } elseif ($this->collation ?? null) {
            $res->collation = $this->collation;
        }
        
        setIfNot($res->indexPrefix, $this->params['indexPrefix'] ?? null);
        
        return $res;
    }
    
    
    /**
     * Връща атрибутите на MySQL полето
     */
    public function getMysqlAttr()
    {
        return $this->_baseGetMysqlAttr();
    }
    
    
    /**
     * Връща MySQL-ската стойност на стойността, така обезопасена,
     * че да може да участва в заявки
     */
    public function toMysql($value, $db, $notNull, $defValue)
    {
        if ($value === null) {
            if (!$notNull) {
                $mysqlVal = 'NULL';
            } else {
                if ($defValue === null) {
                    $mysqlVal = "''";
                } else {
                    $mysqlVal = "'" . $db->escape($defValue) . "'";
                }
            }
        } else {
            $mysqlVal = "'" . $db->escape($value) . "'";
        }
        
        return $mysqlVal;
    }
    
    
    /**
     * Въртрешно PHP представяне на произволна стойност, сериализирана в MySQL поле.
     *
     * @param string $value
     *
     * @return mixed stdClass, array, string, ...
     */
    public function fromMysql($value)
    {
        return $value;
    }
    
    
    /**
     * Обръща стойността в хидън
     *
     * @param string $value
     *
     * @return mixed stdClass, array, string, ...
     */
    public function toHidden($value)
    {
        return $value;
    }
    
    
    /**
     * Проверява зададената стойност дали е допустима за този тип.
     * Стойността е във вътрешен формат (MySQL)
     * Връща масив с ключове 'warning', 'error' и 'value'.
     * Ако стойността е съмнителна 'warning' съдържа предупреждение
     * Ако стойността е невалидна 'error' съдържа съобщение за грешка
     * Ако стойността е валидна или съмнителна във 'value' може да се
     * съдържа 'нормализирана' стойност
     */
    public function isValid($value)
    {
        if ($value !== null) {
            $res = array();
            
            // Проверка за максимална дължина
            $size = $this->getDbFieldSize();
            
            if ($size && mb_strlen($value) > $size) {
                $res['error'] = "Текстът е над допустимите|* {$size} |символа";
            }
            
            // Използваме валидираща функция, ако е зададена
            if (isset($this->params['valid'])) {
                cls::callFunctArr($this->params['valid'], array($value, &$res));
            }
            
            // Проверяваме дали отговаря на регулярен израз, ако е зададен
            if (empty($res['error']) && isset($this->params['regexp'])) {
                if (!preg_match($this->params['regexp'], $value)) {
                    $res['error'] = 'Неправилен формат на данните';
                }
            }
            
            // Проверяваме дали не е под минималната стойност, ако е зададена
            if (empty($res['error']) && isset($this->params['min'])) {
                if ($value < $this->params['min']) {
                    $res['error'] = 'Под допустимото' . "|* - '" .
                    $this->toVerbal($this->params['min']) . "'";
                }
            }
            
            // Проверяваме дали е над недостижимия минимум, ако е зададен
            if (empty($res['error']) && isset($this->params['Min'])) {
                if ($value <= $this->params['Min']) {
                    $res['error'] = 'Не е над' . "|* - '" .
                    $this->toVerbal($this->params['Min']) . "'";
                }
            }
            
            // Проверяваме дали не е над максималната стойност, ако е зададена
            if (empty($res['error']) && isset($this->params['max'])) {
                if ($value > $this->params['max']) {
                    $res['error'] = 'Над допустимото' . "|* - '" .
                    $this->toVerbal($this->params['max']) . "'";
                }
            }
            
            // Проверяваме дали е под недостижимия максимум, ако е зададен
            if (empty($res['error']) && isset($this->params['Max'])) {
                if ($value >= $this->params['Max']) {
                    $res['error'] = 'Не е под' . "|* - '" .
                    $this->toVerbal($this->params['Max']) . "'";
                }
            }
            
            if (empty($res['error']) && isset($this->params['warningMax'])) {
                if ($value > $this->params['warningMax']) {
                    $res['warning'] = 'Стойността е над' . "|* - '" .
                    $this->toVerbal($this->params['warningMax']) . "'";
                }
            }
            
            if (empty($res['error']) && isset($this->params['warningMin'])) {
                if ($value < $this->params['warningMin']) {
                    $res['warning'] = 'Стойността е под' . "|* - '" .
                        $this->toVerbal($this->params['warningMin']) . "'";
                }
            }
            
            if (!empty($res['error'])) {
                $this->error = $res['error'];
            }
            
            return $res;
        }
    }
    
    
    /**
     * Създава input поле или комбо-бокс
     */
    public function createInput($name, $value, $attr)
    {
        $this->setFieldWidth($attr);
 
        if (isset($this->params['inputmode'])) { 
           
            $attr['inputmode'] = $this->params['inputmode'];
        }
        
        setIfNot($attr['type'], 'text');
        if (countR($this->suggestions)) {
            $suggestions = $this->suggestions;
            
            // При много предложения в комбото са само първите, а останалите се търсят по ajax
            if (!Mode::is('javascript', 'no')) {
                $suggestions = $this->prepareAjaxSuggestions($suggestions, $attr);
            }
            $tpl = ht::createCombo($name, $value, $attr, $suggestions);
        } else {
            $tpl = ht::createTextInput($name, $value, $attr);
        }
        
        return $tpl;
    }
    
    
    /**
     * Ако предложенията са над критичния брой, кешира всички за търсене по ajax и връща само първите
     *
     * @param array $suggestions
     * @param array $attr
     *
     * @return array
     */
    protected function prepareAjaxSuggestions($suggestions, &$attr)
    {
        $maxSuggestions = $this->params['maxSuggestions'] ?? core_Packs::getConfig('core')->TYPE_KEY_MAX_SUGGESTIONS;
        if (countR($suggestions) <= $maxSuggestions) {
            
            return $suggestions;
        }
        
        $cacheSugg = array();
        foreach ($suggestions as $key => $v) {
            if (is_object($v) && !empty($v->group)) continue;
            
            $title = is_object($v) ? (($v instanceof core_ET) ? $v->getContent() : ($v->title ?? '')) : $v;
            $optAttr = (is_object($v) && is_array($v->attr ?? null)) ? $v->attr : array();
            $cacheSugg[$key] = array('title' => $title, 'attr' => $optAttr, 'norm' => plg_Search::normalizeText($title));
        }
        
        $handler = md5(serialize($cacheSugg) . '|' . core_Lg::getCurrent() . '|' . core_Users::getCurrent());
        core_Cache::set('ComboSuggestions', $handler, $cacheSugg, 60);
        $attr['ajaxAutoRefreshOptions'] = '{Ctr:"core_Type"' .
            ", Act:\"ajax_GetSuggestions\", hnd:\"{$handler}\", maxSugg:\"{$maxSuggestions}\", ajax_mode:1}";
        
        return array_slice($suggestions, 0, $maxSuggestions, true);
    }
    
    
    /**
     * Връща <option> елементите на кешираните предложения, съдържащи търсения текст
     */
    public function act_ajax_GetSuggestions()
    {
        $hnd = Request::get('hnd', 'varchar');
        $maxSuggestions = Request::get('maxSugg', 'int') ?: core_Packs::getConfig('core')->TYPE_KEY_MAX_SUGGESTIONS;
        $words = array_filter(explode(' ', trim(plg_Search::normalizeText(Request::get('q', 'varchar')))), 'strlen');
        
        $suggestions = $hnd ? core_Cache::get('ComboSuggestions', $hnd) : null;
        if (!is_array($suggestions)) {
            core_App::outputJson(array('error' => tr('Предложенията са изтекли. Презаредете формата|*!')));
        }
        
        $html = '<option value="">&nbsp;</option>';
        $cnt = 0;
        foreach ($suggestions as $key => $sugg) {
            if ($key === '') continue;
            
            foreach ($words as $w) {
                if (strpos($sugg['norm'], $w) === false) continue 2;
            }
            
            $optAttr = $sugg['attr'] ?? array();
            if (!isset($optAttr['value'])) {
                $optAttr['value'] = $key;
            }
            $html .= "\n" . ht::createElement('option', $optAttr, $sugg['title'])->getContent();
            if (++$cnt >= $maxSuggestions) break;
        }
        
        core_App::outputJson(array('content' => $html));
    }
    
    
    /**
     * Подреждане на предложенията по вътрешните им стойности и добавяне на $value
     * Приема се, че предложенията са зададени с вербални стойности
     */
    public function fromVerbalSuggestions($value)
    {
        if (is_array($this->suggestions) && countR($this->suggestions)) {
            Mode::push('text', 'plain');
            
            if (isset($this->suggestions[''])) {
                $emptySuggestions = $this->suggestions[''];
                unset($this->suggestions['']);
            }
            
            
            if ($this->error) {
                $opt[$this->fromVerbal($value)] = $value;
            } else {
                $opt[$value] = $this->toVerbal($value);
            }
            foreach ($this->suggestions as $s) {
                $opt[$this->fromVerbal($s)] = $s;
            }
            ksort($opt);
            $this->suggestions = array();
            
            if (isset($emptySuggestions)) {
                $this->suggestions[''] = $emptySuggestions;
            }
            
            foreach ($opt as $o => $s) {
                $v = $this->toVerbal_($o);
                if (!isset($v)) {
                    continue;
                }
                $this->suggestions[$v] = $v;
            }
            Mode::pop('text');
        }
    }
    
    
    /**
     * Метод-фабрика за създаване на обекти-форматъри. Освен името на класа-тип
     * '$name' може да съдържа в скоби и параметри на форматъра, като size,syntax,max,min
     */
    public static function getByName($name)
    {
        if (is_object($name) && cls::isSubclass($name, 'core_Type')) {
            
            return $name;
        }
        
        $leftBracketPos = strpos($name, '(');
        
        if ($leftBracketPos > 0) {
            $typeName = substr($name, 0, $leftBracketPos);
        } else {
            $typeName = $name;
        }
        
        // Ако няма долна черта в името на типа -
        // значи е базов тип и се намира в папката 'type'
        if (!strpos($typeName, '_')) {
            $typeName = 'type_' . ucfirst($typeName);
        }
        
        $p = array();
        $typeName = trim($typeName);
        
        // Ескейп на \( \) \, \" \=
        $fromArr = array('\\\\', '\\(', '\\)', '\\,', '\\"', '\\=', "\\'");
        $fromArr2 = array('\\', '(', ')', ',', '"', '=', "'");
        $toArr = array('&aaa;', '&bbb;', '&ccc;', '&ddd;', '&eee;', '&fff;', '&ggg;');
        
        $name = str_replace($fromArr, $toArr, $name);
        
        if ($leftBracketPos > 0) {
            $rightBracketPos = strrpos($name, ')');
            
            if ($rightBracketPos > $leftBracketPos) {
                $params = substr(
                    $name,
                    $leftBracketPos + 1,
                    $rightBracketPos - $leftBracketPos - 1
                );
                $params = explode(',', $params);
                
                foreach ($params as $index => $value) {
                    $value = trim($value);
                    
                    if (strpos($value, '=') > 0) {
                        list($key, $val) = explode('=', $value);
                        $val = str_replace($toArr, $fromArr2, $val);
                        $p[trim($key)] = trim($val);
                    } else {
                        $value = str_replace($toArr, $fromArr2, $value);
                        if (countR($p) == 0 && is_numeric($value) && ($typeName != 'type_Enum')) {
                            $p[] = $value;
                        } else {
                            $p[$value] = $value;
                        }
                    }
                }
            } else {
                error('Грешка в описанието на типа', $name);
            }
        }
        
        if ($typeName == 'type_Enum') {
            
            return cls::get($typeName, array(
                'options' => $p
            ));
        } elseif ($typeName == 'type_Set') {
            
            return cls::get($typeName, array(
                'suggestions' => $p
            ));
        }
        
        return cls::get($typeName, array(
            'params' => $p
        ));
    }
    
    
    /**
     * Преобразува различни променливи в стринг
     *
     * @param mixed $o - Масив, обект, стринг, боолеан и др.
     *
     * @return string $r - Параметъра преобразуван в стринг
     */
    public static function mixedToString($o)
    {
        static $i = 0;
        
        $i++;
        
        if ($i > 4) {
            $i--;
            
            return '...';
        }
        
        $r = gettype($o);
        
        if (is_object($o)) {
            $r = get_class($o);
            $o = get_object_vars($o);
        }
        
        if (is_array($o)) {
            if ($r != 'array') {
                $openBracket = '{';
                $closeBracket = '}';
            } else {
                $openBracket = '[';
                $closeBracket = ']';
            }
            $r = "({$r}) {$openBracket}";
            
            if (countR($o)) {
                
                // Променлива, с която отбелязваме, че обикаляме за първи път масива
                $firstTime = true;
                
                // Обхождаме масива
                foreach ($o as $name => $value) {
                    
                    // Ако сме за първи път
                    if ($firstTime) {
                        
                        // Променяме стойността
                        $firstTime = false;
                    } else {
                        
                        // Добавяме в началото
                        $r .= ', ';
                    }
                    
                    $r .= "|{$name}| : " . static::mixedToString($value);
                }
            }
            $r .= "{$closeBracket}";
        } elseif (is_string($o)) {
            $r = "({$r}) " . $o;
        } elseif (is_bool($o)) {
            $r = "({$r}) " . ($o ? 'TRUE' : 'FALSE');
        } else {
            $r = "({$r}) " . $o;
        }
        $i--;
        
        return $r;
    }
    
    
    /**
     * Определя и задава широчината на полето
     */
    public function setFieldWidth(&$attr, $size = null, $options = null)
    {
        if ($options === null) {
            $options = $this->options ?? null;
        }
        
        if (!$size && empty($this->maxFieldSize) && is_array($options)) {
            $this->maxFieldSize = 1;
            $i = 1;
            foreach ($options as $opt) {
                if (is_object($opt)) {
                    $title = $opt->title;
                } else {
                    $title = $opt;
                }
                list($title, ) = explode('||', $title);
                
                $this->maxFieldSize = max($this->maxFieldSize, mb_strlen($title));
                if ($i++ > 100) {
                    break;
                }
            }
            $this->maxFieldSize = max($this->maxFieldSize, mb_strlen($attr['placeholder'] ?? ''));
        }
        
        // Определяме размера на най-дългия възможен стринг, като най-дългата опция
        if (!$size && ($this->maxFieldSize ?? null) > 0) {
            $size = $this->maxFieldSize;
        }
        
        if (!$size && ($this->params['size'] ?? null)) {
            $size = $this->params['size'];
        }
        
        if (!$size && ($this->params[0] ?? null)) {
            $size = $this->params[0];
        }
        
        if (is_array($this->options ?? null)) {
            $size *= 1.1;
        }
        
        if (!preg_match('/(w25|w50|w75|w100)/', ($attr['class'] ?? ''))) {
            if ($size > 0 && $size <= 13) {
                $wClass = 'w25';
            } elseif ($size > 0 && $size <= 35) {
                $wClass = 'w50';
            } elseif ($size > 0 && $size <= 55) {
                $wClass = 'w75';
            } else {
                $wClass = 'w100';
            }
            $attr['class'] ??= '';
            $attr['class'] .= (!empty($attr['class']) ? ' ' : '') . $wClass;
        }
    }
}
