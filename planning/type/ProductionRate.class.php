<?php


/**
 * Клас  'planning_type_ProductionRate' - Тип за задаване на производствени норми
 *
 *
 * @category  bgerp
 * @package   planning
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class planning_type_ProductionRate extends type_Varchar
{

    /**
     * Каква е дефолтната опция, която да не се записва
     */
    private static $defaultOption = 'secsPer1';


    /**
     * Разрешените опции
     */
    private static $allowedRates = array('secsPer1'   => '|сек. за|* |[#measureId#]|*',
                                         'secsPer10'   => '|сек. за|* 10 |[#measureId#]|*',
                                         'secsPer100'   => '|сек. за|* 100 |[#measureId#]|*',
                                         'secsPer1000'   => '|сек. за|* 1000 |[#measureId#]|*',
                                         'minPer1'    => '|минути за|* |[#measureId#]|*',
                                         'minPer10'   => '|минути за|* 10 |[#measureId#]|*',
                                         'minPer100'  => '|минути за|* 100 |[#measureId#]|*',
                                         'minPer1000' => '|минути за|* 1000 |[#measureId#]|*',
                                         'per1Hour'   => '|[#measureId#]|* |за|* 1 |час|*',
                                         'per1Min'    => '|[#measureId#]|* |за|* 1 |минута|*',
                                         'per8Hour'   => '|[#measureId#]|* |за|* 8 |часа|*',
                                         'hoursPer1'   => '|часове за|* |[#measureId#]|*',);


    /**
     * Коя е дефолтната мярка, ако не е зададена друга
     */
    private static $defaultMeasureId = 'pcs';


    /**
     * Преобразува въведената норма и мярка към стойността за запис.
     */
    public function fromVerbal($value)
    {
        $this->error = '';
        $valueArr = $value;
        if (is_array($value)) {
            if (!is_string($value['cR'] ?? null) || trim($value['cR']) === '') {
                $this->error = 'Посочете мерна единица за производствената норма';

                return false;
            }
            if (!is_scalar($value['cL'] ?? null)) {
                $this->error = 'Невалидно число';

                return false;
            }
        } else {
            if (empty($value)) return;

            $valueArr = array('cL' => $value, 'cR' => static::$defaultOption);
        }

        // Валидиране на цифровата част
        if(!empty($valueArr['cL'])){
            $Type = core_Type::getByName('double(decimals=1)');
            if(in_array($valueArr['cR'], array('secsPer1', 'secsPer10', 'secsPer100', 'secsPer1000'))){
                $Type = core_Type::getByName('double');
            }
            $valueArr['cL'] = $Type->fromVerbal($valueArr['cL']);

            if(empty($valueArr['cL'])){
                $this->error = 'Невалидно число';

                return false;
            } elseif(in_array($valueArr['cR'], array('per1Hour', 'per1Min', 'per8Hour'))){
                $error = null;
                deals_Helper::checkQuantity($this->params['measureId'], $valueArr['cL'], $error);
                if(!empty($error)){
                    $this->error = $error;

                    return false;
                }
            }

            if(strpos($valueArr['cR'], 'min') !== false){
                $valueArr['cL'] = round($valueArr['cL'], 1) * 60;
            }
        }

        // Обръщане на завписа в нормален вид
        if(empty($valueArr['cL'])) {

            // Ако не е въведена числова част, ще се нулира
            $value = null;
        } else {

            // Ако мярката е секунда за брой, тя няма да се записва
            $value = "{$valueArr['cL']}|{$valueArr['cR']}";
            if($valueArr['cR'] == static::$defaultOption){
                $value = $valueArr['cL'];
            }
        }

        return $value;
    }


    /**
     * Показва датата във вербален формат
     *
     * @param string $value
     * @param string|array
     */
    public function toVerbal($value)
    {
        $options = $this->getRateOptions($value);
        $paredValues = $this->parseValue($value);
        $leftVal = core_Type::getByName('int')->toVerbal($paredValues['left']);
        if(!Mode::is('text', 'plain')){
            $leftVal = ht::styleIfNegative($leftVal, $paredValues['left']);
        }

        return "{$leftVal} {$options[$paredValues['right']]}";
    }


    /**
     * Какви са позволените мерки
     *
     * @param string|array|null $value - стойност, чиято мярка се добавя към разрешените
     * @return array $options
     */
    public function getRateOptions($value)
    {
        $measureId = null;
        setIfNot($measureId, $this->params['measureId'] ?? null, cat_UoM::fetchBySysId(static::$defaultMeasureId)->id);
        $measureName = cat_UoM::getVerbal($measureId, 'name');

        // Кои са разрешените опции (от константите + избраната вече в посочената стойност)
        $parsedValues = $this->parseValue($value);
        $allowedMeasures = $this->getEnabledRates();
        $allowedMeasures[$parsedValues['right']] = $parsedValues['right'];
        $allowedOptions = array_intersect_key(static::$allowedRates, $allowedMeasures);

        $options = array();
        foreach ($allowedOptions as $aRate => $aCaption){
            $num = in_array($aRate, array('secsPer1', 'minPer1', 'hoursPer1')) ? 1 : 2;
            $pluralOrSingularMeasureName = str::getPlural($num, $measureName, true);
            $aCaption = str_replace('[#measureId#]', $pluralOrSingularMeasureName, $aCaption);
            $options[$aRate] = tr($aCaption);
        }

        return $options;
    }


    /**
     * Мерките на нормата, разрешени в настройките на производството
     *
     * @return array
     */
    public function getEnabledRates()
    {
        return array('secsPer1' => 'secsPer1') + type_Set::toArray(planning_Setup::get('PRODUCTION_RATE_DEFAULT_MEASURE'));
    }


    /**
     * Проверка на мярката на нормата
     *
     * Неразрешената в настройките мярка е предупреждение, а не грешка - старите норми с нея да могат да се запишат
     */
    public function isValid($value)
    {
        $res = parent::isValid($value);
        if ($value === null || $value === '' || !empty($res['error'])) {

            return $res;
        }

        $res = is_array($res) ? $res : array();
        $rate = $this->parseValue($value)['right'];
        if (!array_key_exists($rate, static::$allowedRates)) {
            $res['error'] = 'Непозната мярка на нормата|*!';
        } elseif (!array_key_exists($rate, $this->getEnabledRates())) {
            $res['warning'] = 'Мярката на нормата не е разрешена в настройките на производството|*!';
        }

        return $res;
    }


    /**
     * Парсиране на стойността
     *
     * @param $value
     * @return array
     */
    private function parseValue($value)
    {
        $leftVal = null;
        $rightVal = static::$defaultOption;
        if ($value) {
            if(is_array($value)){
                $leftVal = $value['cL'] ?? null;
                $rightVal = $value['cR'] ?? static::$defaultOption;
            } else {
                $valueParts = explode('|', $value, 2);
                $leftVal = $valueParts[0] ?? null;
                $rightVal = $valueParts[1] ?? static::$defaultOption;
                setIfNot($rightVal, static::$defaultOption);
            }
        }

        if(!strlen((string) $leftVal)){
            $leftVal = null;
        }

        if(strpos((string) $rightVal, 'min') !== false){
            if(isset($leftVal)){
                $leftVal /= 60;
            }
        }

        return array('left' => $leftVal, 'right' => $rightVal);
    }


    /**
     * Генерира полето за задаване на нормата
     */
    public function renderInput($name, $value = '', &$attr = array())
    {
        // Разбиване на стойноста и извличане на лявата и дясната част
        $parsedValue = $this->parseValue($value);
        $Int = core_Type::getByName('int');

        // Рендиране на числовата част
        $attr['value'] = $parsedValue['left'];
        $inputLeft = $Int->renderInput($name . '[cL]', null, $attr);

        // Рендиране на опциите за нормата
        $rateOptions = $this->getRateOptions($value);
        $inputRight = ' &nbsp;' . ht::createSmartSelect($rateOptions, $name . '[cR]', $parsedValue['right']);

        // Добавяне на дясната част към лявата на полето
        $inputLeft->append($inputRight);

        // Връщане на готовото поле
        return $inputLeft;
    }


    /**
     * Връща нормата за 1-ца спрямо избраната норма и направеното к-во
     *
     * @param $value
     * @param $quantity
     * @return int $secs
     */
    public static function getInSecsByQuantity($value, $quantity)
    {
        $me = cls::get(get_called_class());
        $parseValue = $me->parseValue($value);
        $secs = null;

        switch($parseValue['right']){
            case 'secsPer1':
                $secs = round($parseValue['left'] * $quantity);
                break;
            case 'secsPer10':
                $secs = round(($parseValue['left'] / 10) * $quantity);
                break;
            case 'secsPer100':
                $secs = round(($parseValue['left'] / 100) * $quantity);
                break;
            case 'secsPer1000':
                $secs = round(($parseValue['left'] / 1000) * $quantity);
                break;
            case 'minPer1':
                $secs = round(60 * $parseValue['left'] * $quantity);
                break;
            case 'hoursPer1':
                $secs = round(60 * 60 * $parseValue['left'] * $quantity);
                break;
            case 'minPer10':
                $secs = round((60 * $parseValue['left'] / 10) * $quantity);
                break;
            case 'minPer100':
                $secs = (60 * $parseValue['left'] / 100);
                $secs *= $quantity;
                $secs = round($secs);
                break;
            case 'minPer1000':
                $secs = (60 * $parseValue['left'] / 1000);
                $secs *= $quantity;
                $secs = round($secs);
                break;
            case 'per1Hour':
                $perSec = 3600 / $parseValue['left'];
                $secs = round($perSec * $quantity);
                break;
            case 'per1Min':
                $perSec = 60 / $parseValue['left'];
                $secs = round($perSec * $quantity);
                break;
            case 'per8Hour':
                $perSec = 3600 * 8 / $parseValue['left'];
                $secs = round($perSec * $quantity);
                break;
        }

        return $secs;
    }
}
