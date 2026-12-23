<?php


/**
 * Клас 'type_CustomKey2' - Ajax избор (като type_Key2) по текстов ключ на модел
 *
 * Записва се стойността на полето `key` от модела, а не id. Стойност, която я няма в модела
 * (напр. стара), се приема с предупреждение, освен ако е текущата (`currentValue`).
 *
 * Опциите идват от `selectSource`, от метода на модела getSelectArrByKey() или по подразбиране
 * от полетата `key` и `titleFld` (@see self::getSelectArrByKey)
 *
 * <code>
 *     $this->FLD('field', 'customKey2(mvc=OtherModel,key=code,titleFld=title)');
 * </code>
 *
 *
 * @category  ef
 * @package   type
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class type_CustomKey2 extends type_Key2
{
    /**
     * MySQL тип на полето в базата данни
     */
    public $dbFieldType = 'varchar';


    /**
     * Дължина на полето в базата данни
     */
    public $dbFieldLen = 255;


    /**
     * Атрибутите на MySQL полето - текст, а не число като при type_Key2
     */
    public function getMysqlAttr()
    {
        $this->dbFieldType = 'varchar';

        return $this->_baseGetMysqlAttr();
    }


    /**
     * Инициализиране на типа
     */
    public function init($params = array())
    {
        parent::init($params);

        // Източникът на опциите връща стойността на ключа, а не id
        if (empty($this->params['selectSourceArr']) && empty($this->params['selectSource']) && !empty($this->params['mvc'])) {
            $mvc = $this->params['mvc'];
            $this->params['selectSourceArr'] = cls::existsMethod($mvc, 'getSelectArrByKey') ? array($mvc, 'getSelectArrByKey') : array(get_class($this), 'getSelectArrByKey');
        }

        // Изборът винаги търси по ajax - моделът може да е голям, а опциите да зависят от търсенето
        if (!isset($this->params['forceAjax'])) {
            $this->params['forceAjax'] = 'forceAjax';
        }
    }


    /**
     * Опциите идват от търсенето и при рендиране не се знае колко са дълги - полето е широко, ако не е зададено друго
     */
    public function setFieldWidth(&$attr, $size = null, $options = null)
    {
        if (!preg_match('/(w25|w50|w75|w100)/', ($attr['class'] ?? ''))) {
            $attr['class'] = trim(($attr['class'] ?? '') . ' w100');
        }

        parent::setFieldWidth($attr, $size, $options);
    }


    /**
     * Всяка непразна стойност е ключ - ключът е текст
     */
    protected function isKeyValue($value)
    {
        return is_scalar($value) && trim((string) $value) !== '';
    }


    /**
     * Опциите, а липсващият в модела ключ се показва както е записан
     */
    public function getOptions($limit = null, $search = '', $ids = null, $includeHiddens = false)
    {
        $res = parent::getOptions($limit, $search, $ids, $includeHiddens);
        if ($this->isKeyValue($ids) && !isset($res[$ids])) {
            $res = arr::combine(array($ids => $ids), (array) $res);
        }

        return $res;
    }


    /**
     * Вербалната стойност е ключът (от ajax избора) или "заглавие (ключ)" (от комбобокса)
     */
    public function fromVerbal_($value)
    {
        if (is_array($value)) {
            $this->error = 'Некоректна стойност';

            return false;
        }

        $value = trim((string) $value);
        if ($value === '') {

            return;
        }

        // Текущата стойност остава както е, дори да прилича на "заглавие (ключ)"
        if ($value === (string) ($this->params['currentValue'] ?? '') || $this->isInModel($value)) {

            return $value;
        }

        // Комбобоксът праща "заглавие (ключ)"
        $key = trim((string) self::getKeyFromTitle($value));

        return ($key !== '' && $this->isInModel($key)) ? $key : $value;
    }


    /**
     * Стойност, която я няма в модела - предупреждение, освен ако е текущата
     * Моделът може да добави своя проверка с checkSelectedKey($key, $params)
     */
    public function isValid($value)
    {
        $res = parent::isValid($value);
        if (empty($res['error']) && $this->isKeyValue($value)) {
            if (!$this->isInModel($value) && (string) $value !== (string) ($this->params['currentValue'] ?? '')) {
                $res['warning'] = 'Стойността я няма в списъка за избор';
            }

            $mvc = $this->params['mvc'] ?? null;
            if (!empty($mvc) && cls::existsMethod($mvc, 'checkSelectedKey')) {
                $check = call_user_func(array($mvc, 'checkSelectedKey'), (string) $value, $this->params);
                if (is_array($check)) {
                    $res = array_merge($res, array_intersect_key($check, array('error' => true, 'warning' => true)));
                }
            }
        }

        return $res;
    }


    /**
     * Дали ключът го има в модела
     *
     * @param string $key
     * @return bool
     */
    public function isInModel($key)
    {
        $options = parent::getOptions(1, '', $key, true);

        return is_array($options) && array_key_exists($key, $options);
    }


    /**
     * Опциите по подразбиране: стойността на ключа => ключ и заглавие
     *
     * @param array $params - параметрите на типа
     * @param int|null $limit - брой резултати
     * @param string $q - търсене
     * @param mixed $onlyKeys - само тези ключове
     * @param bool $includeHiddens
     * @return array
     */
    public static function getSelectArrByKey($params, $limit = null, $q = '', $onlyKeys = null, $includeHiddens = false)
    {
        $Mvc = cls::get($params['mvc']);
        $keyFld = $params['key'];
        $titleFld = !empty($params['titleFld']) ? $params['titleFld'] : $keyFld;
        foreach (array($keyFld, $titleFld) as $fld) {
            $field = $Mvc->getField($fld, false);
            expect($field && ($field->kind ?? null) == 'FLD', 'Полето не е физическо', $fld);
        }

        $query = $Mvc->getQuery();
        $query->where("#{$keyFld} IS NOT NULL AND #{$keyFld} != ''");
        if (isset($onlyKeys)) {
            $onlyKeys = is_array($onlyKeys) ? $onlyKeys : array($onlyKeys);
            if (!countR($onlyKeys)) {

                return array();
            }
            $query->in($keyFld, $onlyKeys);
        }

        $q = trim(preg_replace('/[^a-z0-9\p{L}]+/ui', ' ', (string) $q));
        if ($q !== '') {
            $query->XPR('searchFieldXpr', 'text', "LOWER(CONCAT(#{$keyFld}, ' ', #{$titleFld}))");
            foreach (explode(' ', mb_strtolower($q)) as $word) {
                $query->where(array("#searchFieldXpr LIKE '%[#1#]%'", $word));
            }
        }

        if (!$includeHiddens && $Mvc->getField('state', false)) {
            $query->where("#state != 'rejected' AND #state != 'closed'");
        }
        $query->orderBy($keyFld);
        if ($limit) {
            $query->limit($limit);
        }
        $query->show("{$keyFld},{$titleFld}");

        $res = array();
        while ($rec = $query->fetch()) {
            $key = (string) $rec->{$keyFld};
            $title = (string) $Mvc->getVerbal($rec, $titleFld);
            $res[$key] = ($titleFld == $keyFld || $title === $key) ? $key : "{$key} - {$title}";
        }

        return $res;
    }
}
