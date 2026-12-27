<?php


/**
 * Клас  'type_Key' - Ключ към ред от MVC модел
 *
 *
 * @category  ef
 * @package   type
 *
 * @author    Milen Georgiev <milen@download.bg> и Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 *
 *
 *
 * source=Class:Method($params - Параметрите на типа,
 *                     $limit = 0 - колко резултата да върнем,
 *                     $q = '' - пълнотекстова заявка,
 *                     $sectionWith = array() - id-та, само сред които се прави търсенето,
 *                     $includeHiddens = дали да се показват и скритите опции?)
 *
 * Тази функция трябва да връща масив в възможни опции
 */
class type_Key2 extends type_Int
{
    /**
     * Клас за <td> елемент, който показва данни от този тип
     */
    public $tdClass = '';
    
    
    /**
     * Хендлър на класа
     *
     * @var string
     */
    public $handler;
    
    
    /**
     * Параметър определящ максималната широчина на полето
     */
    public $maxFieldSize = 0;


    /**
     * Инициализиране на типа
     */
    public function init($params = array())
    {
        setIfNot($params['params']['savePrevSearch'], 'yes');
        parent::init($params);
    }

    
    /**
     * Конвертира стойността от вербална към (int) - ключ към core_Interfaces
     */
    public function toVerbal_($value)
    {
        if ($value === null || $value === '') {
            
            return;
        }
        
        $resArr = $this->getOptions(1, '', $value);
        
        $res = null;
        
        if (countR($resArr)) {
            $res = reset($resArr);
            $res = is_object($res) ? $res->title : $res;
            
            $res = core_Type::escape($res);
        }
        
        return $res;
    }
    
    
    /**
     * Връща вътрешното представяне на вербалната стойност
     */
    public function fromVerbal_($value)
    {
        if (is_array($value)) {
            $this->error = 'Некоректна стойност';

            return false;
        }
        if (empty($value)) {
            
            return;
        }
        
        // Вербалната стойност може да бъде:
        // 1. Число - тогава се третира като ключ към модела
        // 2. Стринг, съдържащ число в скоби най-накрая. Тогава чизслото най-накрая се третира като ид
        // 3. Друг стринг - тогава той точно трябва да отговаря на title в модела
        
        if ($this->isKeyValue($value)) {
            $key = $value;
        } else {
            $key = self::getKeyFromTitle($value);
        }
        
        if ($key) {
            $resArr = $this->getOptions(1, '', $key, true);
        } else {
            $resArr = $this->getOptions(1, "\"{$value}", true);
        }
        
        if (countR($resArr) == 1) {
            
            return key($resArr);
        } elseif (countR($resArr) > 1) {
            $this->error = 'Нееднозначно определяне';
        } else {
            $this->error = 'Несъществуващ обект';
        }
        
        return false;
    }
    
    
    /**
     * Връща опците, съответсващи на избраните параметри
     * Параметърът forceReplica ограничава четенето от репликата до извличането на опциите.
     */
    public function getOptions($limit = null, $search = '', $ids = null, $includeHiddens = false)
    {
        $sLen = mb_strlen($search);
        $handler = null;

        // Ако не се търси по нищо, показваме резултата от предишното търсене
        if ($this->params['savePrevSearch'] == 'yes') {
            $params = $this->params;
            ksort($params);
            $handler = md5(serialize($params) . '|' . $includeHiddens . '|' . $limit . '|' . core_Users::getCurrent());

            if (($limit != 1) && (!$ids)) {
                if (!$sLen) {
                    $resArr = core_Cache::get('key2getOptions', $handler);
                    if ($resArr) {

                        $this->params['forceAjax'] = true;

                        return $resArr;
                    }
                }
            }
        }

        $haveSelectSourceArr = $this->params['selectSourceArr'] ?? null;
        if (!($this->params['selectSourceArr'] ?? null)) {
            if ($this->params['selectSource'] ?? null) {
                $this->params['selectSourceArr'] = explode('::', $this->params['selectSource']);
            } else {
                $this->params['selectSourceArr'] = array($this->params['mvc'], 'getSelectArr');
            }
        }

        $debugKey = 'KEY2_SELECTSOURCE_';
        if (is_array($this->params['selectSourceArr'])) {
            $debugKey .= implode('::', $this->params['selectSourceArr']);
        } else {
            $debugKey .= $this->params['selectSourceArr'];
        }

        core_Debug::startTimer($debugKey);

        if (!($this->params['titleFld'] ?? null)) {
            $mvc = cls::get($this->params['mvc']);
            if ($mvc->getField('name', false)) {
                $this->params['titleFld'] = 'name';
            }
            if ($mvc->getField('title', false)) {
                $this->params['titleFld'] = 'title';
            }
        }

        $this->params['titleFld'] = $this->params['titleFld'] ?? $this->params['select'] ?? null;

        if (!$haveSelectSourceArr) {
            expect($this->params['titleFld'], $this);
        }

        $getOptions = function () use ($limit, $search, $ids, $includeHiddens) {

            return call_user_func($this->params['selectSourceArr'], $this->params, $limit, $search, $ids, $includeHiddens);
        };

        $resArr = !empty($this->params['forceReplica'])
            ? cls::get($this->params['mvc'])->callOnReplica($getOptions)
            : $getOptions();

        // При търсене, записваме резултата в кеша
        if (!empty($handler)) {
            if ($sLen > 1 && $limit != 1) {
                if ($resArr) {
                    core_Cache::set('key2getOptions', $handler, $resArr, 10, array($this->params['mvc']));
                } else {
                    // Ако няма съвпадение, изчиства кеша
                    core_Cache::remove('key2getOptions', $handler);
                }
            }

            // Ако се търси само една буква, изчистваме кешираните записи
            if ($sLen == 1) {
                core_Cache::remove('key2getOptions', $handler);
            }
        }

        core_Debug::stopTimer($debugKey);

        return $resArr;
    }
    
    
    /**
     * Опитва се да извлече ключа от текста
     *
     * @param string $title
     *
     * return integer|NULL
     */
    protected static function getKeyFromTitle($title)
    {
        $len = mb_strlen($title);
        
        $lastCloseBracketPos = mb_strrpos($title, ')');
        
        if (!$lastCloseBracketPos) {
            
            return $title;
        }
        
        if ($len != ($lastCloseBracketPos + 1)) {
            
            return $title;
        }
        
        $lastOpenBracketPos = mb_strrpos($title, ' (');
        
        if (!$lastOpenBracketPos) {
            
            return $title;
        }
        
        $lastOpenBracketPos += 2;
        
        $key = mb_substr($title, $lastOpenBracketPos, $lastCloseBracketPos - $lastOpenBracketPos);
        
        return $key;
    }
    
    
    /**
     * При forceAjax знаем само текущия избор. Пазим зададените размери и автоматичния w100.
     */
    public function setFieldWidth(&$attr, $size = null, $options = null)
    {
        $originalClass = $attr['class'] ?? '';
        parent::setFieldWidth($attr, $size, $options);

        if (empty($this->params['forceAjax']) || !empty($this->params['isHorizontal']) || !empty($attr['#keepWidth'])) {
            return;
        }

        // При изричен клас родителят не добавя клас за ширина.
        if (($attr['class'] ?? '') === $originalClass || $size || !empty($this->params['size']) || !empty($this->params[0])
            || !empty($this->params['width']) || !empty($attr['width']) || preg_match('/(?:^|;)\s*width\s*:/i', $attr['style'] ?? '')) {
            return;
        }

        $attr['class'] = preg_replace('/\bw(25|50)$/', 'w75', $attr['class']) . ' key2AutoWidth';
    }


    /**
     * Рендира HTML поле за въвеждане на данни чрез форма
     */
    public function renderInput_($name, $value = '', &$attr = array())
    {
        // Варианти за генериране на селекта
        // 1. Ако има Select2 - винаги използваме неговото рендиане
        // 2. Ако опциите са под MaxSuggestions - показваме обикновен селект
        // 2. Комбобокс с id вградени в титлата, ако нямаме селект 2
        
        // Отказан масив от URL-а (name[]=...) се показва като празно поле
        if (is_array($value)) {
            $value = '';
        }
        
        if (defined('TEST_MODE') && TEST_MODE) {
            $this->params['maxSuggestions'] = 100000;
        }
        
        if (!($this->params['maxSuggestions'] ?? null)) {
            $maxSuggestions = $this->params['maxSuggestions'] = core_Setup::get('TYPE_KEY_MAX_SUGGESTIONS', true);
        } else {
            $maxSuggestions = $this->params['maxSuggestions'];
        }
        
        $options = array();
        if (defined('TEST_MODE') && TEST_MODE) {
            $this->params['forceAjax'] = false;
        }
        
        if (!core_Packs::isInstalled('select2')) {
            $this->params['forceAjax'] = false;
        }
        
        if (!($this->params['forceAjax'] ?? null)) {
            $options = $this->getOptions($maxSuggestions);
            // Кешираното търсене може да включи AJAX, но вече имаме опции за измерване.
            if (!empty($this->params['forceAjax'])) {
                $attr['#keepWidth'] = true;
            }
        }
        if ($this->isKeyValue($value)) {
            $currentOpt = $this->getOptions(1, '', $value, true);
            $key = reset($currentOpt);
            if ($key !== false) {
                $key = is_object($key) ? $key->title : $key;
                if (!isset($options[$key])) {
                    $options = arr::combine($currentOpt, $options);
                }
            }
        }
        
        $optionsCnt = countR($options);
        
        if ($this->params['allowEmpty'] ?? null) {
            $placeHolder = array('' => (object) array('title' => ($attr['placeholder'] ?? null) ?: ' ', 'attr' =>
                array('style' => 'color:#777;')));
            $options = arr::combine($placeHolder, $options);
        } elseif (($attr['placeholder'] ?? null) && $optionsCnt != 1) {
            $placeHolder = array('' => (object) array('title' => $attr['placeholder'], 'attr' =>
                array('style' => 'color:#777;', 'disabled' => 'disabled')));
            $options = arr::combine($placeHolder, $options);
        }
        
        $this->setFieldWidth($attr, null, $options);
        
        if (core_Packs::isInstalled('select2') && !Mode::is('javascript', 'no')) {
            
            // Показваме Select2
            ht::setUniqId($attr);
            $tpl = ht::createSelect($name, $options, $value, $attr);

            $matchOnlyStartsWith = ($this->params['find'] ?? null) == 'everywhere' ? false : true;

            $ajaxUrl = '';
            $handler = $this->getHandler();
            if (($this->params['forceAjax'] ?? null) || ($optionsCnt >= $maxSuggestions - 1)) {
                $ajaxUrl = toUrl(array($this, 'getOptions', 'hnd' => $handler, 'maxSugg' => $maxSuggestions, 'ajax_mode' => 1, 'matchOnlyStartsWith' => $matchOnlyStartsWith), 'absolute-force');
            }
            
            $allowClear = false;
            if (($this->params['allowEmpty'] ?? null) || isset($options[''])) {
                $allowClear = true;
            }

            $minimumResultsForSearch = isset($this->params['minimumResultsForSearch']) ? $this->params['minimumResultsForSearch'] : null;

            // Добавяме необходимите файлове и стартирам select2
            select2_Adapter::appendAndRun($tpl, $attr['id'] ?? null, $attr['placeholder'] ?? null, $allowClear, null, $ajaxUrl, false, $this->params['forceOpen'] ?? null, $minimumResultsForSearch, $matchOnlyStartsWith);
        } elseif ((defined('TEST_MODE') && TEST_MODE) === false && ($this->params['forceAjax'] || ($optionsCnt >= $maxSuggestions && !Mode::is('javascript', 'no')))) {
            // Показваме Combobox
            
            $this->params['inputType'] = 'combo';
            $handler = $this->getHandler();
            
            foreach ($options as $key => $title) {
                if (is_object($title)) {
                    continue;
                }
                $title = $title . ' (' . $key . ')';
                $comboOpt[$title] = $title;
                if ($key == $value) {
                    $value = $title;
                }
            }
            
            $attr['ajaxAutoRefreshOptions'] = '{Ctr:"type_Key2"' .
                ", Act:\"GetOptions\", hnd:\"{$handler}\", maxSugg:\"{$maxSuggestions}\", ajax_mode:1}";
            
            
            $tpl = ht::createCombo($name, $value, $attr, $comboOpt);
        } else {
            // Показваме обикновен Select
            $tpl = ht::createSelect($name, $options, $value, $attr);
        }
        
        return $tpl;
    }
    
    
    /**
     * Дали стойността е ключ, а не заглавие (наследниците с текстов ключ го пренаписват)
     *
     * @param mixed $value
     * @return bool
     */
    protected function isKeyValue($value)
    {
        return ctype_digit("{$value}");
    }


    private function getHandler()
    {
        $hnd = core_Crypt::encodeVar($this->params, core_Crypt::EF_CRYPT_CODE . 'Key2');
        
        return $hnd;
    }
    
    
    /**
     * Връща списък е елементи <option> при ajax заявка
     */
    public function act_GetOptions()
    {
        // Приключваме, ако няма заявка за търсене
        $hnd = Request::get('hnd');
        
        $hnd = core_Crypt::decodeVar($hnd, core_Crypt::EF_CRYPT_CODE . 'Key2');
        if (!$hnd) {
            $res = array(
                'error' => 'Липсва данни за елемента за избор'
            );
        } else {
            $res = array();
            
            $this->params = $hnd;
            
            $q = trim(Request::get('q', 'varchar'));
            
            $select = new ET('<option value="">&nbsp;</option>');
            
            $options = $this->getOptions($this->params['maxSuggestions'], $q);
            
            if (is_array($options)) {
                foreach ($options as $key => $title) {
                    $isGroup = false;

                    $titleClass = null;
                    $class = null;
                    if (is_object($title)) {
                        $isGroup = !empty($title->group);

                        if (isset($title->attr['class'])) {
                            $titleClass = $title->attr['class'];
                            $class = $title->attr['class'];
                        }

                        $title = $title->title;
                    }
                    if (($this->params['inputType'] ?? null) == 'combo') {
                        $key = $title . ' (' . $key . ')';
                        $attr = array('value' => $key);
                        if (isset($class)) {
                            $attr['class'] = $class;
                        }

                        $select->append(ht::createElement('option', $attr, $key));
                    } else {
                        $obj = (object) array('id' => $key, 'text' => $title);

                        if ($isGroup) {
                            $obj->group = true;
                            $obj->gElement = new stdClass();
                            $obj->gElement->className = 'group';
                            $obj->gElement->group = true;
                            $obj->id = null;
                        }

                        if (isset($titleClass)) {
                            if (empty($obj->gElement)) {
                                $obj->gElement = new stdClass();
                                $obj->gElement->className = $titleClass;
                            } else {
                                $obj->gElement->className .= ' ' . $titleClass;
                            }
                        }
                        $res[] = $obj;
                    }
                }
            }
            if (($this->params['inputType'] ?? null) == 'combo') {
                $res = array('content' => $select->getContent());
            }
        }

        core_App::outputJson($res);
    }
    
    
    /**
     * Връща шаблон за прескачане на най-често използваните символи в преди думите
     *
     * @param bool $addEmpty
     *
     * @return string
     */
    public static function getRegexPatterForSQLBegin($addEmpty = true)
    {
        $key = 'sqlBeginQuery' . '_' . $addEmpty;
        
        $rStr = core_Cache::get('key2', $key);
        
        if ($rStr) {
            
            return $rStr;
        }
        
        $rOrdStr = '31|33|34|35|37|38|39|40|41|42|43|44|45|46|47|58|59|64|91|93|95|96|124';
        
        $rOrdStrSlashCntArr = array('95' => 2);
        
        $rArr = explode('|', $rOrdStr);
        
        $rStr = '';
        foreach ($rArr as $ord) {
            if ($ord > 127) {
                continue;
            }
            $slashCnt = 3;
            if (isset($rOrdStrSlashCntArr[$ord])) {
                $slashCnt = $rOrdStrSlashCntArr[$ord];
            }
            
            $rStr .= str_repeat('\\', $slashCnt) . chr($ord) . '|';
        }
        
        $rStr .= '\\\\\\‘|\\\\\\’|\\\\\\“|\\\\\\”|';
        
        if ($addEmpty) {
            $rStr .= ' ';
        } else {
            $rStr = rtrim($rStr, '|');
        }
        
        core_Cache::set('key2', $key, $rStr, 100000);
        
        return $rStr;
    }
}
