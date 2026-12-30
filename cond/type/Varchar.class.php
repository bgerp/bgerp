<?php


/**
 * Тип за параметър 'Едноредов текст'
 *
 *
 * @category  bgerp
 * @package   cond
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Едноредов текст
 */
class cond_type_Varchar extends cond_type_abstract_Proto
{
    /**
     * Как се индексира стойността за филтриране (@see cat_products_ParamIndex)
     */
    protected $indexKind = 'text';


    /**
     * Новите параметри от този тип по подразбиране са филтрируеми
     */
    protected $filterableByDefault = true;


    /**
     * Кой базов тип наследява
     */
    protected $baseType = 'type_Varchar';


    /**
     * Поле за дефолтна стойност
     */
    protected $defaultField = 'default';


    /**
     * Добавя полетата на драйвера към Fieldset
     *
     * @param core_Fieldset $fieldset
     */
    public function addFields(core_Fieldset &$fieldset)
    {
        $fieldset->FLD('lenght', 'int', 'caption=Конкретизиране->Дължина,before=order');
        $fieldset->FLD('translate', 'enum(no=Не,yes=Да)', 'caption=Конкретизиране->Превод,after=lenght');
        $fieldset->FLD('default', 'varchar(nullIfEmpty)', 'caption=Конкретизиране->Стойност по подразбиране,after=translate');

        // Избор от модел - записва се стойността на полето, а не id (@see type_CustomKey2)
        $fieldset->FLD('selectClass', 'varchar', 'caption=Избор от модел->Модел,silent,removeAndRefreshForm=selectKey|selectTitle,after=default,autohide');
        $fieldset->FLD('selectKey', 'varchar', 'caption=Избор от модел->Поле за стойност,after=selectClass,autohide');
        $fieldset->FLD('selectTitle', 'varchar', 'caption=Избор от модел->Поле за показване,after=selectKey,autohide');
    }


    /**
     * След подготовка на формата на параметъра - моделите и полетата им за избор
     */
    protected static function on_AfterPrepareEditForm(cond_type_abstract_Proto $Driver, embed_Manager $Embedder, &$data)
    {
        $form = &$data->form;
        if (!$form->getField('selectClass', false)) {

            return;
        }
        $form->setOptions('selectClass', array('' => '') + cond_type_Key::getManagerOptions());

        if (!empty($form->rec->selectClass) && cls::load($form->rec->selectClass, true)) {
            // Само физически полета - функционалните (FNC) не могат да участват в заявката
            $fieldsOptions = arr::make(array_keys(cls::get($form->rec->selectClass)->selectFields("#kind == 'FLD'")), true);
            $form->setOptions('selectKey', array('' => '') + $fieldsOptions);
            $form->setOptions('selectTitle', array('' => '') + $fieldsOptions);
        } else {
            $form->setField('selectKey', 'input=none');
            $form->setField('selectTitle', 'input=none');
        }
    }


    /**
     * След въвеждане на формата на параметъра - при модел полето за стойност е задължително
     */
    public static function on_AfterInputEditForm(cond_type_abstract_Proto $Driver, embed_Manager $Embedder, &$form)
    {
        if ($form->isSubmitted() && $form->getField('selectClass', false) && !empty($form->rec->selectClass) && empty($form->rec->selectKey)) {
            $form->setError('selectKey', 'Изберете полето за стойност|*!');
        }
    }
    
    
    /**
     * Връща инстанция на типа
     *
     * @param stdClass    $rec         - запис на параметъра
     * @param mixed       $domainClass - клас на домейна
     * @param mixed       $domainId    - ид на домейна
     * @param NULL|string $value       - стойност
     *
     * @return core_Type - готовия тип
     */
    public function getType($rec, $domainClass = null, $domainId = null, $value = null)
    {
        // При модел - ajax избор, който записва стойността на полето (@see type_CustomKey2)
        $selectClass = $rec->selectClass ?? null;
        if (!empty($selectClass) && !empty($rec->selectKey) && cls::load($selectClass, true)) {
            $params = array('mvc' => $selectClass, 'key' => $rec->selectKey, 'titleFld' => !empty($rec->selectTitle) ? $rec->selectTitle : $rec->selectKey, 'allowEmpty' => 'allowEmpty', 'currentValue' => (string) $value);
            if (isset($rec->lenght)) {
                $params['size'] = $rec->lenght;
            }

            // Моделът може да подрежда и проверява избора според записа, на който е параметърът
            // Някои драйвери подават целия запис вместо ид
            $domainId = is_object($domainId) ? ($domainId->id ?? null) : $domainId;
            if (isset($domainClass, $domainId)) {
                $params['domainClass'] = $domainClass;
                $params['domainId'] = $domainId;
            }

            return cls::get('type_CustomKey2', array('params' => $params));
        }

        return $this->getVarcharType($rec);
    }


    /**
     * Текстовият тип на параметъра (без избора от модел)
     *
     * @param stdClass $rec - запис на параметъра
     * @return core_Type
     */
    protected function getVarcharType($rec)
    {
        $Type = parent::getType($rec);
        if (isset($rec->lenght)) {
            $Type = cls::get($Type, array('params' => array('size' => $rec->lenght)));
        }

        return $Type;
    }


    /**
     * Вербално представяне на стойноста
     *
     * @param stdClass $rec
     * @param mixed    $domainClass - клас на домейна
     * @param mixed    $domainId    - ид на домейна
     * @param string   $value
     *
     * @return mixed
     */
    public function toVerbal($rec, $domainClass, $domainId, $value)
    {
        // Ако има тип, вербалното представяне според него - при избор от модел се показва записаният текст
        $Type = !empty($rec->selectClass) ? $this->getVarcharType($rec) : $this->getType($rec, $domainClass, $domainId, $value);
        if ($Type) {
            $value = trim($value);
            if($this->driverRec->translate == 'yes' || (strpos($value, '||') != false)){
                $value = tr($value);
            }

            $verbal = $Type->toVerbal($value);
            $hint = $this->getSelectHint($rec, $domainClass, $domainId, $value);
            if ($hint) {
                // Без floatingui HTML-ът е в самата стойност и би останал след strip_tags(), затова хинтът е текст
                if (!core_Packs::isInstalled('floatingui')) {
                    unset($hint['html']);
                }
                $verbal = static::createSelectHint($verbal, $hint, true);
            }

            return $verbal;
        }
        
        return false;
    }


    /**
     * Хинтът към стойност от избор от модел: пълното заглавие (върху стойността) или предупреждение, че я няма в модела
     * Аида го получава като бележка; в режим само за четене и в чист текст няма хинт
     *
     * @param stdClass $rec         - запис на параметъра
     * @param mixed    $domainClass - клас на домейна
     * @param mixed    $domainId    - ид на домейна
     * @param string   $value       - стойност
     *
     * @return array|null - array('hint' => ..., 'type' => noicon|warning, 'aiHint' => ..., 'html' => HTML вариант на хинта, ако моделът има getSelectedKeyHint($key, $params))
     */
    public function getSelectHint($rec, $domainClass, $domainId, $value)
    {
        $value = trim((string) $value);
        if (empty($rec->selectClass) || $value === '' || Mode::is('readOnly') || (Mode::is('text', 'plain') && !Mode::is('renderForLlm'))) {

            return null;
        }

        $SelectType = $this->getType($rec, $domainClass, $domainId, $value);
        if (!($SelectType instanceof type_CustomKey2)) {

            return null;
        }

        if (!$SelectType->isInModel($value)) {

            return array('hint' => 'Стойността я няма в списъка за избор|*!', 'type' => 'warning', 'aiHint' => 'Not in the selection list');
        }

        $options = $SelectType->getOptions(1, '', $value, true);
        $title = is_array($options) ? ($options[$value] ?? null) : null;
        $title = is_object($title) ? ($title->title ?? null) : $title;
        if (empty($title) || (string) $title === $value) {

            return null;
        }

        $res = array('hint' => '|*' . $title, 'type' => 'noicon', 'aiHint' => (string) $title);
        if (cls::existsMethod($rec->selectClass, 'getSelectedKeyHint') && !Mode::is('renderForLlm')) {
            $res['html'] = call_user_func(array($rec->selectClass, 'getSelectedKeyHint'), $value, $SelectType->params);
        }

        return $res;
    }


    /**
     * Стойността с хинта от getSelectHint() - HTML, ако има такъв вариант
     *
     * @param mixed $verbal      - показваната стойност
     * @param array $hint        - @see getSelectHint
     * @param bool  $appendToEnd - иконката след стойността ли е
     *
     * @return core_ET
     */
    public static function createSelectHint($verbal, $hint, $appendToEnd)
    {
        if (!empty($hint['html'])) {

            return ht::createHint($verbal, new core_ET("<span class='customsCodeHint'>[#1#]</span>", $hint['html']), $hint['type'], $appendToEnd, array('isHtml' => true, 'aiHint' => $hint['aiHint']));
        }

        return ht::createHint($verbal, $hint['hint'], $hint['type'], $appendToEnd, array('aiHint' => $hint['aiHint']));
    }


    /**
     * Свободният текст се индексира без разлика в регистъра („КотКа“ = „Котка“)
     */
    protected function getIndexKey($verbal)
    {
        return str::mbUcfirst(mb_strtolower($verbal));
    }


    /**
     * Текст, който е число, се индексира и като число, за да се търси в диапазон
     */
    public function getIndexValues($rec, $domainClass, $domainId, $value, $langs)
    {
        $res = parent::getIndexValues($rec, $domainClass, $domainId, $value, $langs);

        $num = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^-?\d+(\.\d+)?$/', $num)) {
            foreach ($res as $row) {
                $row->valueNum = (float) $num;
            }
        }

        return $res;
    }
}
