<?php


/**
 * Клас 'core_Form' - представя една уеб-форма
 *
 * Клас за форми
 * Формите поддържат методи за:
 * - описание на полетата на формата;
 * - вход на на данните от заявката;
 * - валидиране и верифициране на данните
 * - рендиране на формата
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
class core_Form extends core_FieldSet
{
    /**
     * ET шаблон за формата
     */
    public $tpl;


    /**
     *
     */
    public $mvc;


    /**
     *
     */
    public $renderVars;


    /**
     * Отбелязан ли е чекбоксът "Игнорирай предупрежденията" (задава се от input();
     * формата с предупреждения може да се рендира и без въвеждане)
     */
    public $ignore;


    /**
     *
     */
    public $InputFields;

    
    /**
     * Заглавие на формата
     */
    public $title;
    
    
    /**
     * Стойности на полетата на формата
     */
    public $rec;
    
    
    /**
     * Общ лейаут на формата
     */
    public $layout;
    
    
    /**
     * Лейаут на инпут-полетата
     */
    public $fieldsLayout;
    
    
    /**
     * Cmd-то на бутона с който е субмитната формата
     */
    public $cmd;
    
    
    /**
     * Атрибути на елемента <FORM ... >
     */
    public $formAttr = array();


    /**
     *
     */
    public $method;


    /**
     * Информация за рендиране преди показване на полето
     */
    public $beforeFieldInfo = array();


    /**
     * Редове с дефиниции [Селектор на стила] => [Дефиниция на стила]
     */
    public $styles = array();
    
    
    /**
     * Кои полета от формата да се показват
     */
    public $showFields;
    
    
    /**
     * В каква посока да са разположени полетата?
     */
    public $view = 'vertical';
    
    
    /**
     * CSS class на формата
     */
    public $class;
    
    
    /**
     * Тулбар на формата
     *
     * @param core_Toolbar
     */
    public $toolbar;
    
    
    /**
     * Съобщение за потребителя при редниране на формата
     */
    public $info;
    
    
    /**
     * Инициализира формата с мениджърския клас и лейаута по подразбиране
     */
    public function init($params = array())
    {
        parent::init($params);
        
        if (isset($this->mvc) && countR($this->mvc->fields)) {
            foreach ($this->mvc->fields as $key => $value) {
                $this->fields[$key] = clone($this->mvc->fields[$key]);
            }
        }
        
        $this->toolbar = cls::get('core_Toolbar');
        
        $this->rec = new stdClass();
    }
    
    
    /**
     * Връща обект, чийто полета са променливите на формата,
     * а стойностите им са от заявката (Request)
     * Същите стойности се записват във вътрешното поле $form->rec
     * Ако формата не е събмитване (изпращане), връща False
     */
    public function input_($fields = null, $silent = false)
    {
        // Каква е командата на submita?
        $cmd = Request::get('Cmd');
        
        if (is_array($cmd)) {
            // За улесняване на тесването
            if (isset($cmd['default']) && $cmd['default'] == 'refresh') {
                $cmd['refresh'] = 1;
            }
            
            // Ако е изпратена от HTML бутон, то вземаме
            // командата като ключ от масив
            if (countR($cmd) > 1) {
                unset($cmd['default']);
            }
            $this->cmd = key($cmd);
        } elseif (isset($cmd)) {
            // Ако изпращането е от JS, то за команда
            // вземаме частта до разделителя
            list($this->cmd) = explode('|', $cmd);
        }
        
        // Ако има функции за викане за генериране на опции
        $optionsFunc = $this->selectFields('#optionsFunc');
        if ($optionsFunc) {
            foreach ($optionsFunc as $name => $field) {
                if ($field->type instanceof type_Varchar || $field->type instanceof type_Keylist || $field->type instanceof type_Set) {
                    $field->type->suggestions = cls::callFunctArr($field->optionsFunc, array($field->type, $field->type->suggestions));
                } else {
                    $field->type->options = cls::callFunctArr($field->optionsFunc, array($field->type, $field->type->options));
                }
            }
        }
        
        // Ако не е тихо въвеждане и нямаме тихо въвеждане,
        // връщаме въведено към момента
        if ((!$this->cmd) && !$silent) {
            return $this->rec;
        }
        
        // Отбелязан ли е чекбоксът "Игнорирай предупрежденията?"
        $this->ignore = Request::get('Ignore');
        
        $fields = $fields ? $fields : $this->showFields;
        
        if ($fields) {
            $fields = $this->selectFields('', $fields);
        } elseif ($silent) {
            $fields = $this->selectFields("#silent == 'silent'");
        } else {
            $fields = $this->selectFields("#input != 'none'");
        }
        
        if (!countR($fields)) {
            return false;
        }
        
        // При refresh пропуснатите полета запазват стойността си. Отмаркираната
        // радиогрупа обаче трябва да изчисти и вече зададена стойност.
        $emptyRadios = $this->cmd === 'refresh' ? (array) Request::get('_emptyRadio', false) : array();

        foreach ($fields as $name => $field) {

            expect($this->fields[$name], "Липсващо поле във формата '{$name}'");

            $value = Request::get($name, false);
            $clearRadio = $value === '' && in_array($name, $emptyRadios, true)
                && empty($field->mandatory) && empty($field->type->params['isReadOnly'])
                && (!empty($field->type->params['allowEmpty']) || isset($field->options['']) || isset($field->type->options['']));
            $captions = str_replace('->', '|* » |', $field->caption);
            
            // Ако $silent, не сме критични към празните стойности
            if ($silent) {
                if ($value === null) {
                    continue;
                }
                
                // Когато полето е скрито и няма стойност, гледаме да не е NULL
                if (($field->input ?? null) == 'hidden' && !$value && ($field->type->toVerbal($value) === null)) {
                    continue;
                }
            }
            
            // Запазваме вече зададената mandatory парола при служебния вход
            // "без промяна". Без стара стойност mandatory проверката остава.
            if (($field->mandatory ?? null) && $field->type instanceof type_Password &&
                empty($field->type->params['show']) && empty($field->type->params['allowEmpty']) &&
                $value === type_Password::EF_PASS_NO_CHANGE && property_exists($this->rec, $name) &&
                is_scalar($this->rec->{$name}) && (string) $this->rec->{$name} !== '') {
                continue;
            }

            if ($value === '' && ($field->mandatory ?? null) && $this->cmd != 'refresh') {
                $captions = str_replace('» |@', '', $captions);
                $this->setError($name, 'Непопълнено задължително поле' .
                    "|* <b>'|{$captions}|*'</b>!");
                
                $this->fields[$name]->input = 'input';
                
                continue;
            }
            
            $type = $field->type;
            if ($this->cmd == 'refresh') {
                $type->_isRefreshed = true;
            }
            
            // Предаваме някои свойства на полето на типа
            $options = self::getInputOptions($field, $value);
            
            // Правим проверка, дали избраната стойност е от множеството
            if (is_array($options) && !is_a($type, 'type_Key') && !is_a($type, 'type_Key2')) {
                if (is_a($type, 'type_Text') && $type->params['isReadOnly']) {
                    $valueCompare = str_replace("\n\r", '', $value);

                    $newOptions = array();
                    foreach ($options as $k => $v){
                        $k1 = str_replace("\n\r", '', $k);
                        $v1 = str_replace("\n\r", '', $v);
                        $newOptions[$k1] = $v1;
                    }
                } else {
                    $valueCompare = $value;
                    $newOptions = $options;
                }

                // Масив идва от остаряла форма, напр. дата+час на поле, което междувременно е станало само за четене
                if (is_array($valueCompare)) {
                    if ($this->cmd != 'refresh') {
                        $this->setError($name, 'Невъзможна стойност за полето' .
                            "|* <b>|{$captions}|*</b>!");
                        $this->fields[$name]->input = 'input';
                    }
                    continue;
                }

                // Не могат да се селектират неща които не са опции
                if ((!array_key_exists($valueCompare, $newOptions) && $this->cmd != 'refresh') || (isset($newOptions[$valueCompare]) && is_object($newOptions[$valueCompare]) && ($newOptions[$valueCompare]->group ?? null))) {
                    $this->setError($name, 'Невъзможна стойност за полето' .
                        "|* <b>|{$captions}|*</b>!");
                    $this->fields[$name]->input = 'input';
                    continue;
                }
                
                // Не могат да се селектират групи!
                if (isset($newOptions[$valueCompare]) && is_object($newOptions[$valueCompare]) && ($newOptions[$valueCompare]->group ?? null)) {
                    $this->setError($name, 'Група не може да бъде стойност за полето' .
                        "|* <b>|{$captions}|*</b>!");
                    $this->fields[$name]->input = 'input';
                    continue;
                }

                // Празна опция се приема според типа. Числата стават NULL
                if (array_key_exists($valueCompare, $newOptions) && empty($newOptions[$valueCompare]) && empty($valueCompare)) {
                    $value = $type->fromVerbal($value);
                }
            } else {
                $value = $type->fromVerbal($value);
                
                // Вдигаме грешка, ако стойността от Request
                // не може да се конвертира към вътрешния тип
                if (!empty($type->error)) {
                    $result = array('error' => $type->error);
                    
                    $this->setErrorFromResult($result, $field, $name);
                    continue;
                }
                
                if (($value === null || $value === '') && ($field->mandatory ?? null) && $this->cmd != 'refresh') {
                    $captions = str_replace('» |@', '', $captions);
                    $this->setError($name, 'Непопълнено задължително поле' .
                        "|* <b>'|{$captions}|*'</b>!");
                    
                    $this->fields[$name]->input = 'input';
                    
                    continue;
                }
                
                // Валидиране на стойността чрез типа
                $result = $type->isValid($value);
                
                // Ако имаме нова стойност след валидацията - присвояваме я.
                // По този начин стойността се 'нормализира'
                if (!empty($result['value'])) {
                    $value = $result['value'];
                }
                
                $this->setErrorFromResult($result, $field, $name);
            }

            if ($this->cmd != 'refresh' || $clearRadio || is_array($value) || strlen($value ?? '')) {
                $this->rec->{$name} = $value;
            }
        }

        if ($this->gotErrors() || $this->isSubmitted() || Request::get('ajax_mode')) {
            foreach ((array) $this->fields as &$fObj) {
                unset($fObj->type->params['forceOpen']);
            }
        }

        return $this->rec;
    }


    /**
     * Предава опциите на типа. Само за проверката добавяме и празния избор,
     * който createSmartSelect предлага при allowEmpty и setOptions без ключ ''.
     */
    private static function getInputOptions($field, $value)
    {
        $options = $field->options ?? null;
        if (countR($options)) {
            $field->type->options = $options;
        }
        if ($value === '' && is_array($options) && $options && !array_key_exists('', $options)
            && empty($field->mandatory) && !empty($field->type->params['allowEmpty'])
            && empty($field->type->params['isReadOnly'])) {
            $options[''] = '';
        }

        return $options;
    }
    
    
    /**
     * Валидиране полетата на форма с възможност за други стойности
     *
     * @param string|array $fields
     * @param bool         $silent
     * @param array        $values
     *
     * @return bool
     */
    public function validate($fields = null, $silent = false, $values = null)
    {
        $fields = $fields ? $fields : $this->showFields;
        
        if ($fields) {
            $fields = $this->selectFields('', $fields);
        } elseif ($silent) {
            $fields = $this->selectFields("#silent == 'silent'");
        } else {
            $fields = $this->selectFields("#input != 'none'");
        }
        
        // Ако има функции за викане за генериране на опции
        $optionsFunc = $this->selectFields('#optionsFunc');
        if ($optionsFunc) {
            foreach ($optionsFunc as $name => $field) {
                if ($field->type instanceof type_Varchar || $field->type instanceof type_Keylist || $field->type instanceof type_Set) {
                    $field->type->suggestions = cls::callFunctArr($field->optionsFunc, array($field->type, $field->type->suggestions));
                } else {
                    $field->type->options = cls::callFunctArr($field->optionsFunc, array($field->type, $field->type->options));
                }
            }
        }
        
        if (!countR($fields)) {
            return false;
        }
        
        foreach ($fields as $name => $field) {
            expect($this->fields[$name], "Липсващо поле във формата '{$name}'");
            
            $value = isset($values[$name]) ? $values[$name] : Request::get($name);
            
            // Ако $silent, не сме критични към празните стойности
            if ($silent) {
                if ($value === null) {
                    continue;
                }
                
                // Когато полето е скрито и няма стойност, гледаме да не е NULL
                if (($field->input ?? null) == 'hidden' && !$value && ($field->type->toVerbal($value) === null)) {
                    continue;
                }
            }
            
            $captions = str_replace('->', '|* » |', $field->caption);
            
            if ($value === '' && ($field->mandatory ?? null)) {
                $captions = str_replace('» |@', '', $captions);
                $this->setError($name, 'Непопълнено задължително поле' .
                    "|* <b>'|{$captions}|*'</b>!");
                
                $this->fields[$name]->input = 'input';
                
                continue;
            }
            
            $type = $field->type;
            
            // Предаваме някои свойства на полето на типа
            $options = self::getInputOptions($field, $value);
            
            // Правим проверка, дали избраната стойност е от множеството
            if (is_array($options) && !is_a($type, 'type_Key') && !is_a($type, 'type_Key2')) {
                if (is_a($type, 'type_Text') && $type->params['isReadOnly']) {
                    $valueCompare = str_replace("\n\r", '', $value);

                    $newOptions = array();
                    foreach ($options as $k => $v){
                        $k1 = str_replace("\n\r", '', $k);
                        $v1 = str_replace("\n\r", '', $v);
                        $newOptions[$k1] = $v1;
                    }
                } else {
                    $valueCompare = $value;
                    $newOptions = $options;
                }

                // Масив не може да е ключ на опция
                if (is_array($valueCompare)) {
                    $this->setError($name, 'Невъзможна стойност за полето' .
                        "|* <b>|{$captions}|*</b>!");
                    $this->fields[$name]->input = 'input';
                    continue;
                }

                // Не могат да се селектират неща които не са опции
                if (!isset($newOptions[$valueCompare]) || (is_object($newOptions[$valueCompare]) && $newOptions[$valueCompare]->group)) {
                    $this->setError($name, 'Невъзможна стойност за полето' .
                        "|* <b>|{$captions}|*</b>!");
                    $this->fields[$name]->input = 'input';
                    continue;
                }
                
                // Не могат да се селектират групи!
                if (is_object($newOptions[$valueCompare]) && ($newOptions[$valueCompare]->group ?? null)) {
                    $this->setError($name, 'Група не може да бъде стойност за полето' .
                        "|* <b>|{$captions}|*</b>!");
                    $this->fields[$name]->input = 'input';
                    continue;
                }
                
                // Празна опция се приема според типа. Числата стават NULL
                if ($newOptions[$valueCompare] === '' && $valueCompare === '') {
                    $value = $type->fromVerbal($value);
                }
            } else {
                $value = $type->fromVerbal($value);
                
                // Вдигаме грешка, ако стойността от Request
                // не може да се конвертира към вътрешния тип
                if (!empty($type->error)) {
                    $result = array('error' => $type->error);
                    
                    $this->setErrorFromResult($result, $field, $name);
                    
                    continue;
                }
                
                if (($value === null || $value === '') && ($field->mandatory ?? null)) {
                    $captions = str_replace('» |@', '', $captions);
                    $this->setError($name, 'Непопълнено задължително поле' .
                        "|* <b>'|{$captions}|*'</b>!");
                    
                    $this->fields[$name]->input = 'input';
                    
                    continue;
                }
                
                // Валидиране на стойността чрез типа
                $result = $type->isValid($value);
                
                // Ако имаме нова стойност след валидацията - присвояваме я.
                // По този начин стойността се 'нормализира'
                if (!empty($result['value'])) {
                    $value = $result['value'];
                }
                
                $this->setErrorFromResult($result, $field, $name);
            }
            
            $this->rec->{$name} = $value;
        }
    }
    
    
    /**
     * Задава екшън-а на формата
     */
    public function setAction($params)
    {
        if (is_array($params)) {
            $this->action = $params;
        } else {
            $this->action = func_get_args();
        }
    }
    
    
    /**
     * Ако резултата от Request::get() за дадено поле съдържа
     * грешка/предупреждение то се пренася във формата
     */
    public function setErrorFromResult($result, $field, $name)
    {
        $captions = str_replace('->', '|* » |', $field->caption);
        $haveErr = false;

        if (!empty($result['warning']) && empty($result['error'])) {
            $haveErr = true;
            $this->setWarning($name, 'Възможен проблем с полето|' .
                "* <b>'|" . $captions .
                "|*'</b>!<br><small>" . '|' .
                $result['warning'] . '|*</small>');
        }
        
        if (!empty($result['error'])) {
            $captions = (!empty($field->noCaption)) ? ' ' : "<b>'|" . $captions . "|*'</b>";
            $captions = str_replace('» |@', '', $captions);
            
            $haveErr = true;
            $this->setError($name, 'Некоректна стойност на полето|' .
                "* {$captions}!<br><small style='color:red'>" . '|' .
                $result['error'] .
                (!empty($result['warning']) ? ('|*<br>|' .
                        $result['warning']) : '') . '|*</small>');
        }
        
        if ($haveErr && (($field->input ?? null) == 'hidden')) {
            $field->input = 'input';
        }
    }
    
    
    /**
     * Рендира общия план на формата
     */
    public function renderLayout_()
    {
        ht::setUniqId($this->formAttr);
        
        if (empty($this->layout)) {
            if (($this->view ?? null) == 'horizontal') {
                $this->layout = new ET(
                    "<form <!--ET_BEGIN CLASS-->class = '[#CLASS#]'<!--ET_END CLASS--> [#FORM_ATTR#] " .
                    "<!--ET_BEGIN ON_SUBMIT-->onSubmit=\"[#ON_SUBMIT#]\"<!--ET_END ON_SUBMIT-->>\n" .
                    "\n<div  class='clearfix21 horizontal' style='margin-top:5px;'>" .
                    '<!--ET_BEGIN FORM_ERROR-->[#FORM_ERROR#]<!--ET_END FORM_ERROR-->' .
                    '<!--ET_BEGIN FORM_INFO--><div class="formInfo">[#FORM_INFO#]</div><!--ET_END FORM_INFO-->' .
                    '<!--ET_BEGIN FORM_HIDDEN-->[#FORM_HIDDEN#]<!--ET_END FORM_HIDDEN-->' .
                    "\n" .
                    "<!--ET_BEGIN FORM_FIELDS--><div class='formFields'>[#FORM_FIELDS#]</div><!--ET_END FORM_FIELDS-->\n" .
                    "<!--ET_BEGIN FORM_TOOLBAR--><div class='formToolbar'>[#FORM_TOOLBAR#]</div><!--ET_END FORM_TOOLBAR-->\n" .
                    "</div></form>\n" .
                    "\n"
                );
            } else {
                $this->layout = new ET(
                    "<form <!--ET_BEGIN CLASS-->class = '[#CLASS#]'<!--ET_END CLASS--> [#FORM_ATTR#] " .
                    "<!--ET_BEGIN ON_SUBMIT-->onSubmit=\"[#ON_SUBMIT#]\"<!--ET_END ON_SUBMIT-->>\n" .
                    '[#BEFORE_MAIN_TABLE#]' .
                    "\n<div  class='clearfix21 vertical' style='margin-top:5px;'>" .
                    "\n<table class=\"formTable\">\n" .
                    "\n<!--ET_BEGIN FORM_TITLE--><tr><td class=\"formTitle\">[#FORM_TITLE#]</td></tr><!--ET_END FORM_TITLE-->" .
                    "\n<tr><td class=\"formSection\">" .
                    "<!--ET_BEGIN FORM_ERROR-->\n[#FORM_ERROR#]<!--ET_END FORM_ERROR-->" .
                    "<!--ET_BEGIN FORM_INFO-->\n<div class=\"formInfo\">[#FORM_INFO#]</div><!--ET_END FORM_INFO-->" .
                    "<!--ET_BEGIN FORM_FIELDS-->\n<div class=\"formFields\">[#FORM_FIELDS#]</div><!--ET_END FORM_FIELDS-->" .
                    "<!--ET_BEGIN FORM_HIDDEN-->\n[#FORM_HIDDEN#]<!--ET_END FORM_HIDDEN-->" .
                    "\n<!--ET_BEGIN FORM_BOTTOM--><div class=\"formBottom [#FORM_BOTTOM_CLASS#]\">[#FORM_BOTTOM#]</div><!--ET_END FORM_BOTTOM--></td></tr>" .
                    "<!--ET_BEGIN FORM_TOOLBAR-->\n<tr><td style='padding:0px;'><div class=\"formToolbar\">" .
                    "\n<!--ET_BEGIN FORM_FOOTER--><div class=\"formFooter\">[#FORM_FOOTER#]</div><!--ET_END FORM_FOOTER-->".
                    '[#FORM_TOOLBAR#]</div></td></tr><!--ET_END FORM_TOOLBAR--></table>' .
                    '[#AFTER_MAIN_TABLE#]' .
                    "\n</div>" .
                    "\n</form>\n"
                );

                jquery_Jquery::run($this->layout, 'setFormElementsWidth();');
                jquery_Jquery::runAfterAjax($this->layout, 'setFormElementsWidth');
                jquery_Jquery::runAfterAjax($this->layout, 'markSelectedChecboxes');
                jquery_Jquery::run($this->layout, 'render_markSelectedChecboxes();');
                jquery_Jquery::run($this->layout, 'markElementsForRefresh();');
                jquery_Jquery::run($this->layout, '$(window).resize(function(){setFormElementsWidth();});');
            }
            
            // Ако има зададен клас за формата, добавяме го
            if (isset($this->class)) {
                $this->layout->append($this->class, 'CLASS');
            }
        }
        
        if (countR($this->styles ?? null)) {
            foreach ($this->styles as $selector => $style) {
                $this->layout->appendOnce("\n#" . $this->formAttr['id'] . " {$selector} {{$style}}", 'STYLES');
            }
        }
        
        return $this->layout;
    }
    
    
    /**
     * Рендира титлата на формата
     */
    public function renderTitle_()
    {
        if (empty($this->title)) {
            return;
        }
        
        return new ET('[#1#]', tr($this->title));
    }
    
    
    /**
     * Рендира грешките
     */
    public function renderError_()
    {
        if (countR($this->errors ?? null)) {
            $tpl = new ET("
                <!--ET_BEGIN ERRORS_TITLE--><div class=\"formError\">\n" .
                "<b>[#ERRORS_TITLE#]:</b><ul>[#ERROR_ROWS#]</ul>\n" .
                '</div><!--ET_END ERRORS_TITLE-->' .
                "<!--ET_BEGIN WARNINGS_TITLE--><div class=\"formWarning\">\n" .
                "<b>[#WARNINGS_TITLE#]:</b><ul>[#WARNING_ROWS#]</ul>\n" .
                "<div style='border-top:solid 1px blue;padding-top:5px;'>[#IGNORE#]</div>\n" .
                "</div><!--ET_END WARNINGS_TITLE-->\n");
            
            $cntErr = 0;
            $cntWrn = 0;
            $v2 = core_page_Wrapper::isInternalV2();
            
            foreach ($this->errors as $field => $errRec) {
                if ($errRec->msg === false) {
                    continue;
                }
                
                if (empty($errRec->msg)) {
                    $fieldCaption = tr($this->fields[$field]->caption ?? core_Type::escape((string) $field));
                    $errRec->msg = "Има проблем с полето|* <b>{$fieldCaption}</b>";
                }
                
                if (empty($errRec->ignorable)) {
                    // При скрито или съставно поле съобщението може да остане в общия списък.
                    $for = $v2 && isset($this->fields[$field]) ? ' data-error-for="' . ht::escapeAttr((string) $field) . '"' : '';
                    $tpl->append('<li' . $for . '>' . tr($errRec->msg) . '</li>', 'ERROR_ROWS');
                    $cntErr++;
                } else {
                    $tpl->append('<li>' . tr($errRec->msg) . '</li>', 'WARNING_ROWS');
                    $cntWrn++;
                }
            }
            
            if ($cntErr) {
                $tpl->append(tr($cntErr > 1 ? 'Грешки' : 'Грешка'), 'ERRORS_TITLE');
            }
            
            if ($cntWrn) {
                if ($cntWrn > 1) {
                    $label = tr('Игнорирай предупрежденията');
                    $title = tr('Предупреждения');
                } else {
                    $label = tr('Игнорирай предупреждението');
                    $title = tr('Предупреждение');
                }
                $tpl->append($title, 'WARNINGS_TITLE');
                $tpl->append(
                    "<input type='checkbox' class='checkbox' name='Ignore' id='Ignore'" .
                    "value='1'" . ($this->ignore ? " checked='checked'" : '') .
                    "><label for='Ignore'>{$label}</label>",
                    'IGNORE'
                );
            }
            
            return $tpl;
        }
    }
    
    
    /**
     * Рендира информацията
     */
    public function renderInfo_()
    {
        if (empty($this->info)) {
            return;
        }
        
        // Обръщаме инфото в шаблон и го експейваме
        return new core_ET('[#1#]', $this->info);
    }
    
    
    /**
     * Използва се при подреждането на полетата
     */
    public function cmpFormOrder($a, $b)
    {
        if ($a->formOrder == $b->formOrder) {
            return 0;
        }
        
        return ($a->formOrder > $b->formOrder) ? + 1 : -1;
    }
    
    
    /**
     * Рендира полетата на формата
     * Те се задават чрез обект от клас FieldSet
     */
    public function renderFields_()
    {
        $fieldsLayout = null;
        // Полетата
        if (!empty($this->showFields)) {
            $fields = $this->selectFields("#input != 'hidden'", $this->showFields);
        } else {
            $fields = $this->selectFields("#input == 'input' || (#kind == 'FLD' && #input != 'none' && #input != 'hidden')");
        }

        $isHorizontal = (($this->view ?? null) == 'horizontal');
        if (countR($fields)) {
            if (!empty($this->defOrder)) {
                $this->orderField();
                $newFields = array();
                foreach ($this->fields as $name => $field) {
                    if (isset($fields[$name])) {
                        $newFields[$name] = $fields[$name];
                    }
                }
                $fields = $newFields;
            }
            
            $i = 1;
            
            foreach ($fields as $name => $field) {
                expect(is_object($fields[$name]), $fields, $name);
                $fields[$name]->formOrder = (float) !empty($field->formOrder) ? $field->formOrder : $i++;
            }
            
            uasort($fields, array($this, 'cmpFormOrder'));
            
            $vars = $this->prepareVars($this->renderVars);
            
            if (Mode::is('staticFormView')) {
                foreach ($fields as $name => $field) {
                    if (!isset($vars[$name])) {
                        unset($fields[$name]);
                    }
                    
                    $captionArr = explode('->', $field->caption);
                    if (countR($captionArr) == 2) {
                        $field->caption = $captionArr[1];
                    }
                }
            }
            
            // Скрива полетата, които имат само една опция и атрибут `hideIfOne`
            foreach ($fields as $name => $field) {
                if (!empty($field->hideIfOne)) {
                    if ($field->type instanceof type_Key) {
                        $field->type->prepareOptions();
                    }
                    
                    $options = $field->options ?? null;
                    
                    if (($field->type instanceof type_Key2) && (!isset($options) || empty($options))) {
                        $options = $field->type->getOptions();
                    }
                    
                    if ((isset($options) && countR($options) == 1)) {
                        unset($fields[$name]);
                    } elseif (isset($field->type->options) && countR($field->type->options) == 1) {
                        unset($fields[$name]);
                    }
                }
            }
            
            $fieldsLayout = $this->renderFieldsLayout($fields, $vars);
            $haveErrors = $this->gotErrors();
            $firstError = false;
            $inlineTargets = array_column($fields, 'inlineTo');

            // Създаваме input - елементите
            foreach ($fields as $name => $field) {
                expect($field->kind, $name, 'Липсващо поле');
                
                if (Mode::is('staticFormView')) {
                    $value = $field->type->toVerbal($vars[$name]);
                    $attr = array('class' => 'formFieldValue');
                    $value = ht::createelement('div', $attr, $value);
                    $fieldsLayout->replace($value, $name);
                }
                
                if (strtolower($field->autocomplete ?? '') == 'off') {
                    $this->formAttr['autocomplete'] = 'off';
                }
                
                $options = $field->options ?? null;
                
                $attr = !empty($field->attr) ? $field->attr : array();
                if (isset($field->elementId)) {
                    $attr['id'] = $field->elementId;
                }
                
                if (!empty($field->hint)) {
                    $attr['title'] = tr($field->hint);
                }
                
                if (!empty($field->class)) {
                    $attr['class'] ??= '';
                    $attr['class'] = trim($attr['class']) . " {$field->class}";
                }
                
                if (!empty($field->height)) {
                    $attr['style'] ??= '';
                    $attr['style'] .= "height:{$field->height};";
                }
                
                $isGet = ($this->getMethod() === 'GET');
                if ($isGet) {
                    if (!empty($field->autoFilter) || !empty($field->refreshForm)) {

                        // Радио групата е div без .form - формата се търси нагоре
                        $attr['onchange'] = "$(this).closest('form').get(0).submit();";
                    }
                } else {
                    $attr['onchange'] ??= '';
                    if (!empty($field->removeAndRefreshForm)) {
                        $rFields = str_replace('|', "', '", trim($field->removeAndRefreshForm, '|'));
                        $attr['onchange'] .= "refreshForm($(this).closest('form').get(0), ['{$rFields}']);";
                    } elseif (!empty($field->refreshForm)) {
                        $attr['onchange'] .= "refreshForm($(this).closest('form').get(0));";
                    }
                }
                
                if (!empty($field->placeholder)) {
                    $attr['placeholder'] = tr($field->placeholder);
                } elseif (($field->placeholderType ?? null) === 'all') {
                    // При общата празна стойност поведението се задава семантично, а видимият текст остава преводим
                    if ($isHorizontal && $isGet && !empty($field->caption)) {
                        $captions = str_replace('->', '|* » |', $field->caption);
                        $attr['placeholder'] = tr($captions) . ' (' . mb_strtolower(tr('Всички')) . ')';
                    } else {
                        $attr['placeholder'] = tr('Всички');
                    }
                } elseif (($this->view ?? null) == 'horizontal') {
                    $captions = str_replace('->', '|* » |', $field->caption);
                    $attr['placeholder'] = tr($captions);
                }
                
                $type = clone($field->type);
                if($haveErrors){
                    $type->formWithErrors = true;
                }

                $attr['class'] ??= '';
                $attr['errorClass'] ??= '';
                if ($this->gotErrors($name)) {
                    if (!empty($this->errors[$name]->ignorable)) {
                        $attr['class'] .= ' inputWarning';
                        $attr['errorClass'] .= ' inputWarning';
                        
                        if (isset($field->displayInBottom)) {
                            $fieldsLayout->replace('bottomWarningClass', 'FORM_BOTTOM_CLASS');
                        }
                    } else {
                        $attr['class'] .= ' inputError';
                        $attr['errorClass'] .= ' inputError';
                        
                        if (isset($field->displayInBottom)) {
                            $fieldsLayout->replace('bottomErrorClass', 'FORM_BOTTOM_CLASS');
                        }
                    }
                    
                    if (empty($firstError)) {
                        ht::setUniqId($attr);
                        $idForFocus = $attr['id'];
                        $firstError = true;
                    }
                    
                    $type->error = true;
                }
                
                
                // Стойността на полето
                $value = $vars[$name];
                
                // Ако нямаме стойност и има грешка за полето,
                // вземаме стойността от Request-а
                if ($this->gotErrors($field->name)) {
                    $value = $attr['value'] = Request::get($field->name);
                }
                
                if (!isset($value) && !empty($field->value) && !empty($field->notNull)) {
                    $value = $attr['value'] = $field->value;
                }
                
                // Ако полето има свойството да поема фокуса
                // фокусираме на него
                if (empty($firstError)) {
                    if (!empty($field->focus)) {
                        // 'focus=force' - полето поема фокуса и на мобилно устройство.
                        // Ползва се за полета, в които се сканира с хардуерен скенер и
                        // без фокус в тях сканирането не попада никъде.
                        if ($field->focus === 'force') {
                            $attr['data-focus'] = 'forceFocus';
                        }
                        
                        ht::setUniqId($attr);
                        $idForFocus = $attr['id'];
                    } elseif (empty($field->type->params['isReadOnly']) && (countR($field->type->options ?? null) != 1) && empty($idFirstFocus) &&
                            (empty($value) || ($field->type instanceof type_Richtext) || ($field->type instanceof type_Key) || ($field->type instanceof type_Enum)) &&
                            !($field->type instanceof type_Date) &&
                            !($field->type instanceof type_DateTime)) {
                        ht::setUniqId($attr);
                        $idFirstFocus = $attr['id'];
                    }
                }
                
                // Задължителните полета, които имат една опция - тя да е избрана по подразбиране
                if (countR($options) == 2 && !empty($type->params['mandatory']) && empty($value) && ($options[key($options)] ?? null) === '') {
                    list($o1, $o2) = array_keys($options);
                    if (!empty($o2)) {
                        $value = $o2;
                    } elseif (!empty($o1)) {
                        $value = $o1;
                    }
                }
                
                if (!empty($field->inputmode)) {
                    $attr['inputmode'] = $field->inputmode;
                }
                
                // Рендиране на select или input полето
                $optionsCount = countR($options);
                $type->params['isHorizontal'] = $isHorizontal;
                if (!empty($field->mandatory) && ($optionsCount || $type instanceof type_Enum || $type instanceof type_Key)) {
                    $attr['#mandatory'] = true;
                }
                if ($type instanceof type_Key2) {
                    // И вертикалните филтри са GET. При общ ред пазим размера и на двете полета.
                    $attr['#keepWidth'] = $isGet || !empty($field->width) || !empty($field->inlineTo)
                        || in_array($name, $inlineTargets, true);
                }
                if(!empty($type->params['allowEmpty'])){
                    $attr['_isAllowEmpty'] = true;
                }

                if (isset($field->removeAndRefreshForm) || isset($field->refreshForm)) {
                    $attr['_isRefresh'] = true;
                }

                if (($optionsCount > 0 && !is_a($type, 'type_Key') && !is_a($type, 'type_Key2') && !is_a($type, 'type_Enum')) || !empty($type->params['isReadOnly'])) {
                    unset($attr['value']);
                    $input = new ET();
                    $this->invoke('BeforeCreateSmartSelect', array($input, $type, $options, $name, $value, &$attr));
                    
                    // Групиране по частта преди посочения разделител
                    if ($div = ($field->groupByDiv ?? null)) {
                        $options = ht::groupOptions($options, $div);
                    }
                    
                    if (is_a($type, 'type_Enum') && !empty($type->params['isReadOnly'])) {
                        foreach ($options as &$title) {
                            $title = tr($title);
                        }
                    }

                    $maxRadio = $type->params['maxRadio'] ?? null;
                    if (empty($attr['_isRefresh'])) {
                        if (!strlen($maxRadio ?? '') && $maxRadio !== 0 && $maxRadio !== '0' && empty($type->params['isHorizontal'])){
                            if(arr::isOptionsTotalLenBellowAllowed($options)){
                                $maxRadio = 4;
                                $type->params['select2MinItems'] = 10000;
                                $type->params['columns'] = (countR($options) > 3) ? 4 : 3;
                            }
                        }
                    }

                    $input = ht::createSmartSelect(
                        $options,
                        $name,
                        $value,
                        $attr,
                        $maxRadio,
                        $type->params['maxColumns'] ?? null,
                        $type->params['columns'] ?? null
                    );
                    $this->invoke('AfterCreateSmartSelect', array($input, $type, $options, $name, $value, &$attr));
                } else {
                    $input = $type->renderInput($name, $value, $attr);
                }

                $fieldsLayout->replace($input, $name);
            }
            
            if (Mode::is('staticFormView')) {
                $fieldsLayout->prepend("<div class='staticFormView'>");
                $fieldsLayout->append('</div>');
            } else {
                if (!empty($idForFocus)) {
                    // При AJAX рефреш на формата фокусът се форсира. Иначе полето
                    // с 'focus' остава нефокусирано, защото старата форма е заместена
                    // и фокусът пада върху BODY (не може да се сканира без клик).
                    $force = ($this->cmd == 'refresh' && Request::get('ajax_mode')) ? ', true' : '';
                    jquery_Jquery::run($fieldsLayout, "focusOnce('#{$idForFocus}'{$force});", true);
                } elseif (!empty($idFirstFocus)) {
                    jquery_Jquery::run($fieldsLayout, "focusOnce('#{$idFirstFocus}');", true);
                }
            }
        }

        return $fieldsLayout;
    }
    
    
    /**
     * Подготвя шаблона за инпут-полетата
     */
    public function renderFieldsLayout($fields1, $vars)
    {
        $v2 = core_page_Wrapper::isInternalV2();
        $requiredClass = $v2 ? " class='form-required-label'" : '';

        // Подреждане на полетата на формата
        $fields = $res = array();
        $i = 0;

        foreach ($fields1 as $name => $field) {
            if (!empty($field->displayInToolbar)) {
                continue;
            }
            
            $captionArr = explode('->', $field->caption);
            list($group, $caption) = $captionArr + ['', ''];
            if (!$caption) {
                $group = 'autoGroup' . $i++;
            } else {
                $group = tr($group);
            }

            // Групираме и по междинния кепшън, а полетата без такъв остават самостоятелни
            if (countR($captionArr) >= 3 && strlen($captionArr[1])) {
                $middleGroup = 'caption:' . tr($captionArr[1]);
            } else {
                $middleGroup = 'field:' . $name;
            }
            $res[$group][$middleGroup][$name] = $field;
        }
        
        foreach ($res as $middleGroups) {
            foreach ($middleGroups as $fArr) {
                foreach ($fArr as $name => $field) {
                    $fields[$name] = $field;
                }
            }
        }
        
        if ($this->fieldsLayout) {
            return new ET($this->fieldsLayout);
        }

        if (($this->view ?? null) == 'horizontal') {
            $tpl = new ET('[#FIELDS#]');

            $firstRowFields = $secondRowFields = array();
            array_walk($fields, function($a) use (&$firstRowFields, &$secondRowFields) {
                $row = $a->row ?? 1;
                if ($row == 2) {
                    $secondRowFields[] = $a;
                } else {
                    $firstRowFields[] = $a;
                }
            });


            foreach ($firstRowFields as $field) {
                $fld = new ET("<div class='hFormField' >[#{$field->name}#][#UNIT#]</div>");
                $fld->replace(($field->unit ?? null) ? ('&nbsp;' . tr($field->unit)) : '', 'UNIT');
                $tpl->append($fld, 'FIELDS');
            }
            if(countR($secondRowFields)){
                if(!Mode::is('screenMode', 'narrow')){
                    $tpl->append("<br>", 'FIELDS');
                }
                foreach ($secondRowFields as $field) {
                    $fld = new ET("<div class='hFormField' >[#{$field->name}#][#UNIT#]</div>");
                    $fld->replace(($field->unit ?? null) ? ('&nbsp;' . tr($field->unit)) : '', 'UNIT');
                    $tpl->append($fld, 'FIELDS');
                }
            }

        } else {
            $lastCaptionArr = array();
            
            $tpl = new ET('<table class="vFormField">[#FIELDS#]</table>');
            
            $fsId = 0;
            $fsArr = array();
            $fsRow = '';
            $exHeaderRow = '';

            $plusUrl = sbf('img/16/toggle1.png', '');
            $plusImg = ht::createElement('img', array('src' => $plusUrl, 'class' => 'btns-icon plus'));
            $otherGroupCaption = tr('Други');
            foreach ($fields as $name => $field) {
                if (!empty($field->rowStyle)) {
                    $rowStyle = ' style="' . $field->rowStyle . '"';
                } else {
                    $rowStyle = '';
                }
                $emptyRow = false;
                expect($field->kind, $name, 'Липсващо поле');
                
                $headerRow = $rowCaption = $space = '';
                
                $captionArr = explode('->', $field->caption);// ltrim($field->caption, '@')
                $captionArrCount = countR($captionArr);
                
                if ($captionArrCount >= 3) {
                    $headerRow .= '<div class="formGroup" >' . tr($captionArr[0]);
                    $rowCaption = tr($captionArr[1]);
                    $caption = tr($captionArr[2]);

                    // Еднаквият междинен кепшън се показва веднъж за общата му секция
                    $currentCaptionArr = array(tr($captionArr[0]), $rowCaption);
                    if ($lastCaptionArr === $currentCaptionArr) {
                        $rowCaption = '';
                    }
                    $lastCaptionArr = $currentCaptionArr;
                } elseif ($captionArrCount == 2) {
                    $headerRow .= '<div class="formGroup" >' . tr($captionArr[0]);
                    $caption = tr($captionArr[1]);
                    $lastCaptionArr = array();
                } else {
                    $caption = tr($captionArr[0]);
                    $lastCaptionArr = array();
                }

                $emptyRow = $exHeaderRow && empty($headerRow);
                $exHeaderRow = $headerRow;

                // Обработка на заглавния ред
                if ($headerRow) {
                    $captionParts = explode('||', $captionArr[0]);
                    [$group, $en] = [$captionParts[0], $captionParts[1] ?? ''];

                    if (($fsArr[$fsId] ?? null) == $group) {
                        $fsRow = " [#FS_ROW{$fsId}#]";
                        $fsHead = '';
                        $headerRow = '';
                    } else {
                        $fsId++;
                        $fsArr[$fsId] = $group;
                        $fsRow = " [#FS_ROW{$fsId}#]";
                        $fsRow1 = " [#FS1_ROW{$fsId}#]";
                        $fsHead = " [#FS_HEAD{$fsId}#]";
                        $headerRow .= "[#FS_IMAGE{$fsId}#]</div>";
                    }
                } elseif ($emptyRow > 0) {
                    $fsRow = '';
                    $fsHead = '';
                }
                
                // Обработка на кепшъна
                if (!empty($field->mandatory) && $caption != '@') {
                    $caption = "<b{$requiredClass}>{$caption}</b>";
                }
                
                $caption = core_ET::escape($caption);
                $fUnit = tr($field->unit ?? null);
                $fUnit = core_ET::escape($fUnit);
                
                $originalCaption = $caption;
                $caption = ltrim($caption, '@');
                if (isset($field->hint)) {
                    $icon = Mode::is('screenMode', 'narrow') ? 'notice' : 'noicon';
                    $icon = ($originalCaption != '@') ? $icon : 'notice';
                    $caption = ht::createHint($caption, $field->hint, $icon);
                }
                if (!empty($field->captionInfo)) {
                    $info = ht::createHint('', $field->captionInfo, 'notice', false, array('isHtml' => true, 'iconAttr' => array('alt' => tr('Информация'))));
                    $caption = "<span class='nowrap'>{$info}{$caption}</span>";
                }

                // Ако полето може да се скрива и няма стойност ()
                $toggable = ' ';
                if(!empty($field->toggable)){
                    $toggable .= "toggable ";
                }

                if (Mode::is('screenMode', 'narrow')) {
                    if ($emptyRow) {
                        $tpl->append("\n<tr><td><div class='formGroup'>{$otherGroupCaption}</div></td></tr>", 'FIELDS');
                    }
                    
                    if ($headerRow) {
                        $tpl->append(new ET("\n<tr{$fsHead}><td>{$headerRow}</td></tr>"), 'FIELDS');
                    }
                    
                    $unit = $fUnit ? (', ' . $fUnit) : '';
                    
                    $fld = new ET("\n<tr class='filed-{$name}{$toggable}{$fsRow}'{$rowStyle}><td class='formCell[#{$field->name}_INLINETO_CLASS#] wideNowrap'  style='padding-top:5px;'><small>{$caption}{$unit}</small><br>[#{$field->name}#]</td></tr>");
                } else {
                    if ($emptyRow) {
                        $tpl->append(new ET("\n<tr class='{$fsRow}'><td colspan=2><div class='formGroup'>{$otherGroupCaption}</div></td></tr>"), 'FIELDS');
                    }
                    
                    if ($headerRow) {
                        $tpl->append(new ET("\n<tr{$fsHead}><td colspan=2>{$headerRow}</td></tr>"), 'FIELDS');
                    }
                    
                    $unit = $fUnit ? ('&nbsp;' . $fUnit) : '';
                    if($originalCaption == '@'){
                       $mandatoryClass = (!empty($field->mandatory)) ? 'mandatoryNoCaptionField' : '';
                       $tdHtml = "<td class='formFieldCaption'>{$caption}</td><td class='formElement[#{$field->name}_INLINETO_CLASS#] noCaptionElement {$mandatoryClass}'>[#{$field->name}#]{$unit}</td>";
                    } else {
                       $tdHtml = "<td class='formFieldCaption'>{$caption}:</td><td class='formElement[#{$field->name}_INLINETO_CLASS#]'>[#{$field->name}#]{$unit}</td>";
                    }
                    $fld = new ET("\n<tr class='filed-{$name}{$toggable}{$fsRow}'{$rowStyle}>{$tdHtml}</tr>");
                }

                // Ако ще се показва нещо преди рендирането на полето - да се покаже
                if(isset($this->beforeFieldInfo[$name])){
                    $prependTpl = new core_ET("<tr><td colspan='2'>[#BEFORE_INFO#]</td></tr>");
                    $prependTpl->replace($this->beforeFieldInfo[$name], 'BEFORE_INFO');
                    $fld->prepend($prependTpl->getContent());
                }

                // Добавяме rowCaption
                if (!empty($rowCaption)) {
                    $mandatoryClass = (!empty($field->mandatory)) ? 'mandatoryMiddleCaption' : '';
                    if (Mode::is('screenMode', 'narrow')) {
                        $fld->prepend(new ET("\n<tr class='filed-{$name} {$fsRow1}'{$rowStyle}><td colspan=2 class='{$mandatoryClass}'><div class='formMiddleCaption'>{$rowCaption}</div></td></tr>"));
                    } else {
                        $fld->prepend(new ET("\n<tr class='filed-{$name} {$fsRow1}'{$rowStyle}><td colspan=2 class='{$mandatoryClass}'><div class='formMiddleCaption'>{$rowCaption}</div></td></tr>"));
                    }
                }
                
                if (!empty($field->inlineTo)) {
                    $fld = new ET(" {$caption} [#{$field->name}#]{$unit}");
                    $tpl->prepend($fld, $field->inlineTo);
                    $tpl->prepend(' inlineTo', $field->inlineTo . '_INLINETO_CLASS');
                } elseif (!empty($field->displayInBottom)) {
                    if (!empty($field->noCaption)) {
                        $fld = new ET("[#{$field->name}#]{$unit}");
                    } else {
                        $fld = new ET(" {$caption} [#{$field->name}#]{$unit}");
                    }
                    
                    $tpl->append($fld, 'FORM_BOTTOM');
                } else {
                    $tpl->append($fld, 'FIELDS');
                }
            }
            
            $usedGroups = self::getUsedGroups($this, $fields, $vars, $vars, 'input');
            $groupScope = $v2 ? ", this.closest('form')" : '';
            
            // Заменяме състоянието на секциите
            foreach ($fsArr as $id => $group) {
                if (!($usedGroups[$group] ?? null) && !Mode::is('javascript', 'no')) {
                    $tpl->replace(" fs{$id}  hiddenFormRow", "FS_ROW{$id}");
                    $tpl->replace(" fs{$id}  hiddenFormRow", "FS1_ROW{$id}");
                    $tpl->replace(" class='fs-toggle{$id}' style='cursor: pointer;' onclick=\"toggleFormGroup({$id}{$groupScope});\"", "FS_HEAD{$id}");
                    $tpl->replace(" {$plusImg}", "FS_IMAGE{$id}");
                }
            }
        }

        return $tpl;
    }
    
    
    /**
     * Подготвя масива със стойностите на полетата
     */
    public function prepareVars($params)
    {
        $vars = arr::make($params);
        $rec = arr::make($this->rec);
        
        if (countR($this->fields)) {
            foreach ($this->fields as $name => $field) {
                if (!array_key_exists($field->name, $vars)) {
                    $vars[$field->name] = isset($rec[$field->name]) ? $rec[$field->name] : null;
                }
            }
        }
        
        // Защита на id - параметъра
        if (!empty($vars['id'])) {
            $mvc = $this->getMvc();
            $vars['id'] = $mvc->protectId($vars['id']);
        }
        
        return $vars;
    }
    
    
    /**
     * Връща MVC класа, асоцииран към формата
     */
    public function getMvc()
    {
        if (!($mvc = $this->mvc)) {
            $ctr = $this->action['Ctr'] ?? null;
            if (!$ctr) {
                expect($ctr = $this->action[0]);
            }
            
            $mvc = cls::get($ctr);
        }
        
        return $mvc;
    }
    
    
    /**
     * Рендира hidden полетата на формата
     */
    public function renderHidden_()
    {
        $vars = $this->prepareVars($this->renderVars ?? null);

        // Определяме скритите полета
        $hiddens = array();

        if (countR($this->fields ?? null)) {
            foreach ($this->fields as $field) {
                if (($field->input ?? null) === 'hidden') {
                    $hiddens[$field->name] = $field->type->toHidden($vars[$field->name]);
                }
            }
            core_Request::addUrlHash($hiddens);
        }

        // Вкарваме скритите полета
        $tpl = ht::createHidden($hiddens);
        
        return $tpl;
    }
    
    
    /**
     * Връща метода на заявката на формата
     */
    public function getMethod()
    {
        return !empty($this->method) ? strtoupper($this->method) : 'POST';
    }
    
    
    /**
     * Рендира метода на формата
     */
    public function renderAttr_()
    {
        $this->formAttr['method'] = $this->getMethod();
        $this->formAttr['action'] = !empty($this->action) ? toUrl($this->action) : null;
        
        $attrStr = '';

        foreach ($this->formAttr as $attr => $content) {
            if ($content === true) {
                $content = $attr;
            }
             
            if (is_scalar($content) && trim($content)) {
                $content = ht::escapeAttr($content);
                $attrStr .= ' ' . $attr . '="' . $content . '"';
            }
        }
        
        return $attrStr;
    }
    
    
    /**
     * Рендира лентата с инструменти под формата
     */
    public function renderToolbar_()
    {
        expect(is_a($this->toolbar, 'core_Toolbar'), 'Очаква се core_Toolbar');
        if (defined('TEST_MODE') && TEST_MODE) {
            $this->toolbar->addSbBtn('Refresh', 'refresh');
        }
        
        return $this->toolbar->renderHtml();
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function smartSet($name, $val)
    {
        if ($val) {
            $this->{$name} = $val;
        }
    }
    
    
    /**
     * Рендира формата като статичен html
     */
    public function renderStaticHtml($fields = null, $vars = null)
    {
        Mode::push('staticFormView', true);
        $html = $this->renderHtml_($fields, $vars);
        Mode::pop();
        
        return $html;
    }
    
    
    /**
     * Рендира формата
     */
    public function renderHtml_($fields = null, $vars = null)
    {
        $canBeInputForm =
            strtolower($this->view ?? '') != 'horizontal' &&
            strtolower($this->class ?? '') != 'simpleform' &&
            !Mode::is('staticFormView');

        $this->formAttr['id'] = $this->formAttr['id'] ?? str::getRand();
        $this->smartSet('showFields', arr::make($fields, true));
        $this->smartSet('renderVars', arr::make($vars, true));
        
        // Вземаме общия лейаут
        $tpl = $this->layout ? new ET($this->layout) : $this->renderLayout();
        
        $views = array(
            'TITLE',
            'ERROR',
            'INFO',
            'FIELDS',
            'HIDDEN',
            'TOOLBAR',
            'ATTR',
        );
        
        foreach ($views as $view) {
            $method = 'render' . $view;
            $tpl->append($this->$method(), "FORM_{$view}");
        }

        // Проверяваме действителния HTML, защото специален лейаут може да не
        // използва FORM_ATTR и тогава браузърът приема формата за GET.
        if ($canBeInputForm && preg_match('/<form\b[^>]*\bmethod\s*=\s*["\']?post\b/i', $tpl->content)) {
            // Маркерът се пренася от ET само ако формата действително попадне
            // в крайното съдържание на страницата.
            $tpl->push(true, 'POST_INPUT_FORM_FAVICON');
        }

        jquery_Jquery::run($tpl, 'render_alignFormFilterButtons();');
        jquery_Jquery::runAfterAjax($tpl, 'alignFormFilterButtons');
        
        if ($this->cmd == 'refresh' && Request::get('ajax_mode')) {
            $this->ajaxOutput($tpl);
        }

        core_Form::preventDoubleSubmission($tpl, $this);

        return $tpl;
    }
    
    
    /**
     * Отпечатва съдържанието на шаблона като JSОN масив за ajax
     */
    public function ajaxOutput($tpl)
    {
        $res = new stdClass();
        $res->css = array_keys(array_flip($tpl->getArray('CSS')));
        foreach ($res->css as $key => $file) {
            $res->css[$key] = page_Html::getFileForAppend($file, false);
        }

        $res->js = array_keys(array_flip($tpl->getArray('JS')));
        
        foreach ($res->js as $key => $file) {
            $res->js[$key] = page_Html::getFileForAppend($file, false);
        }
        // SCRIPTS са преди JQRUN, както в page_Html - старите jQuery пускат ready-кода веднага при опресняване
        $ajaxPage = new ET("[#1#]<!--ET_BEGIN SCRIPTS-->\n<script type=\"text/javascript\">[#SCRIPTS#]\n</script><!--ET_END SCRIPTS-->" .
        "<!--ET_BEGIN JQRUN-->\n<script type=\"text/javascript\">[#JQRUN#]\n[#ON_LOAD#]</script><!--ET_END JQRUN-->", $tpl);
        $res->html = str_replace('</form>', '', $ajaxPage->getContent()) . '</form>';
        $res->html = substr($res->html, strpos($res->html, '<form'));
        $fields = $this->selectFields("#silent == 'silent'");

        $sf = array();
        foreach ($fields as $name => $field) {
            $sf[$name] = $this->rec->{$name} ?? null;
        }
        
        $getArr = Request::getParams('_GET');
        unset($getArr['virtual_url']);
        unset($getArr['App']);
        unset($getArr['Ctr']);
        unset($getArr['Act']);
        
        if (!empty($getArr)) {
            $sf += $getArr;
        }
        
        $res->url = toUrl($sf);
        
        core_App::outputJson($res);
    }
    
    
    /**
     * Добавя стойност/и на атрибут за INPUT елемент. Ако не е посочен елемент, то е за всички
     */
    public function addAttr($name, $attr)
    {
        if (is_string($attr)) {
            $attr = array(
                'style' => $attr
            );
        }
        
        if ($name == '*') {
            foreach ($this->fields as $field) {
                if ($field->input == 'input') {
                    $this->fields[$field->name]->attr = arr::union($field->attr, $attr);
                }
            }
        } else {
            $name = arr::make($name, true);
            
            foreach ($name as $n) {
                $this->fields[$n]->attr = arr::union($this->fields[$n]->attr ?? [], $attr);
            }
        }
    }
    
    
    /**
     * Създава (ако е необходимо) скрити полета във формата и им присвоява стойности
     */
    public function setHidden($fields, $val = null)
    {
        $fields = arr::make($fields);
        
        foreach ($fields as $n => $v) {
            if (is_int($n)) {
                $name = $v;
                $value = $val;
            } else {
                $name = $n;
                $value = $v;
            }
            
            if (!empty($this->fields[$name])) {
                // Ако имаме такова поле, само му задаваме дефолт стойност
                $this->fields[$name]->input = 'hidden';
            } else {
                // Ако нямаме -> създаваме скрито поле
                $this->FNC($name, 'varchar(65000)', array(
                    'input' => 'hidden'
                ));
            }
            
            $this->setDefault($name, $value);
        }
    }
    
    
    /**
     * Задава кои полета, ще се показват във формата
     */
    public function setDefaults($defaults)
    {
        $arr = arr::make($defaults);
        
        if (countR($arr)) {
            foreach ($arr as $name => $value) {
                if (empty($this->rec->{$name})) {
                    $this->rec->{$name} = $value;
                }
            }
        }
    }
    
    
    /**
     * Задава стойности по подразбиране
     */
    public function setDefault($var, $value)
    {
        expect($var, '$var не може да бъде празно');
        if (!isset($this->rec->{$var})) {
            $this->rec->{$var} = $value;
        }
    }
    
    
    /**
     * Вдига флаг за грешка на посоченото поле
     */
    public function setError($field, $msg, $ignorable = false, $oncePerField = true)
    {
        if (haveRole('no_one')) {
            $ignorable = true;
        }
        
        // Премахваме дублиращи се съобщения
        if (is_array($this->errors ?? null) && $oncePerField) {
            foreach ($this->errors as $errRec) {
                if (($errRec->msg == $msg) && ($ignorable == $errRec->ignorable)) {
                    $msg = false;
                }
            }
        }
        
        // Добавяме еднократно грешката и маркираме всички полета
        $arr = arr::make($field);
        foreach ($arr as $f) {
            $errRec = new stdClass();
            $errRec->msg = $msg;
            $errRec->ignorable = $ignorable;
            
            if (!(!empty($this->errors[$f]) && $oncePerField) || (!empty($this->errors[$f]->ignorable) && !$ignorable)) {
                $this->errors[$f] = $errRec;
                $msg = false;
            }
        }

        if ($this->gotErrors()) {
            Mode::set('haveErrInAct', true);
        }
    }
    
    
    /**
     * Вдига флаг за предупреждение на посоченото поле
     */
    public function setWarning($field, $msg, $oncePerField = true)
    {
        $this->setError($field, $msg, 'ignorable', $oncePerField);
    }
    
    
    /**
     * Връща истина, ако формата е изпратена без грешки
     */
    public function isSubmitted()
    {
        $status = !empty($this->cmd) && $this->cmd != 'refresh' && !$this->gotErrors();
        
        if ($status) {
            $requestMethod = $_SERVER['REQUEST_METHOD'] ?? null;
            expect($this->getMethod() != 'POST' || $requestMethod != 'GET', $this->getMethod(), $requestMethod);
        }
        
        return $status;
    }
    
    
    /**
     * Връща истина, ако има грешки, или предупреждения,
     * без в Request да им ignore_warnings
     */
    public function gotErrors($field = null)
    {
        if (countR($this->errors ?? null)) {
            if ($field) {
                $fieldArr = arr::make($field);
                
                foreach ($fieldArr as $f) {
                    if (!empty($this->errors[$f])) {
                        if (empty($this->errors[$f]->ignorable) || empty($this->ignore)) {
                            return true;
                        }
                    }
                }
            } else {
                foreach ($this->errors as $field => $errRec) {
                    if (empty($errRec->ignorable) || empty($this->ignore)) {
                        return true;
                    }
                }
            }
        }
        
        return false;
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function setReadOnly($names, $value = null)
    {
        $fArr = arr::make($names);
        
        foreach($fArr as $name) {
            expect($field = $this->fields[$name], $name);
            
            if (!isset($value)) {
                if (!property_exists($this->rec, $name)) {
                    $value = Request::get($name);
                } else {
                    $value = $this->rec->{$name};
                }
                $value = !isset($value) ? '' : $value;
            }
            
            unset($field->type->params['allowEmpty']);
            $field->type->params['isReadOnly'] = true;

            Mode::push('text', 'plain');
            if (isset($field->type->options[$value])) {
                $verbal = $field->type->options[$value];
            } else {
                $verbal = $field->type->toVerbal($value);
            }
            Mode::pop();
            
            $this->setOptions($name, array(
                "{$value}" => $verbal
            ));
        }
    }
    
    
    /**
     * Кои групи да се показват
     */
    public static function getUsedGroups($fieldset, $fields, $rec1, $row, $mode = 'single')
    {
        $res = array();
        $group = '';
        
        if (is_array($rec1)) {
            $rec = (object) $rec1;
        } else {
            $rec = $rec1;
        }
        
        if (is_array($fields)) {
            foreach ($fields as $name => $caption1) {
                if (is_object($caption1)) {
                    $caption = $caption1->caption ? $caption1->caption : $name;
                } else {
                    $caption = $caption1;
                }
                if (!isset($fieldset->fields[$name])) {
                    continue;
                }
                if (($fieldset->fields[$name]->{$mode} ?? null) == 'none') {
                    continue;
                }
                if ($mode == 'single' && !isset($row->{$name})) {
                    continue;
                }

                // Затваряме секцията, само, ако в нея няма грешки или предупреждения
                if (!isset($fieldset->errors[$name])) {
                    if (($fieldset->fields[$name]->autohide ?? null) == 'any') {
                        continue;
                    }
                    if (($fieldset->fields[$name]->autohide ?? null) == 'autohide' || ($fieldset->fields[$name]->autohide ?? null) == $mode) {
                        if (empty($rec->{$name}) || (($rec->{$name} ?? null) == 'no') || (($rec->{$name} ?? null) == 'none')) {
                            continue;
                        }
                        $type = $fieldset->fields[$name]->type;
                        if (isset($type->options) && is_array($type->options) && key($type->options) == ($rec->{$name} ?? null)) {
                            continue;
                        }
                    }
                }
                
                if (strpos($caption, '->')) {
                    list($group, $caption) = explode('->', $caption);
                }
                
                $res[$group] = true;
                if (strpos($group, '||')) {
                    list($bg, $en) = explode('||', $group);
                    $res[$bg] = true;
                    $res[$bg] = true;
                }
            }
        }
        
        return $res;
    }
    
    
    /**
     * Спиране на двойния субмит при инпут на форма
     *
     * @param core_ET   $tpl  - шаблон
     * @param core_Form $form - форма
     *
     * @return void
     */
    public static function preventDoubleSubmission(core_ET &$tpl, $form)
    {
        $form->formAttr['id'] = $form->formAttr['id'] ?? str::getRand();

        $formId = $form->formAttr['id'];

        jquery_Jquery::run($tpl, "preventDoubleSubmission('{$formId}');", true);
    }


    /**
     * Какво да се рендира преди рендирането на полето във формата
     *
     * @param string $field        - кое поле
     * @param core_ET|string $info - стринг или шаблон, който да се рендира
     * @return void
     */
    public function setInfoBeforeField($field, $info)
    {
        $this->beforeFieldInfo[$field] = new core_ET($info);
    }
}
