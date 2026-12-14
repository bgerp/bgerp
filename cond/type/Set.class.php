<?php


/**
 * Тип за параметър 'Множество'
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
 * @title     Множество
 */
class cond_type_Set extends cond_type_abstract_Proto
{
    /**
     * Знак вместо запетаята в ключа на опция (U+201A - изглежда като запетая)
     */
    const KEY_COMMA = "\u{201A}";


    /**
     * Как се индексира стойността за филтриране (@see cat_products_ParamIndex)
     */
    protected $indexKind = 'key';


    /**
     * Новите параметри от този тип по подразбиране са филтрируеми
     */
    protected $filterableByDefault = true;


    /**
     * Добавя полетата на драйвера към Fieldset
     *
     * @param core_Fieldset $fieldset
     */
    public function addFields(core_Fieldset &$fieldset)
    {
        $fieldset->FLD('options', 'text', 'caption=Конкретизиране->Опции,before=default,mandatory');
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
        $options = static::text2options($rec->options);

        $valueArr = type_Set::toArray($value);
        foreach ($valueArr as $val){
            if (!array_key_exists($val, $options)) {
                $options[$val] = $val;
            }
        }

        // Без низа set(...) - запетайките в имената на опциите не бива да ги делят
        $Type = cls::get('type_Set', array('suggestions' => $options));
        
        return $Type;
    }


    /**
     * Опциите на параметъра; запетаята в ключа се заменя, защото дели избраните стойности
     *
     * @param string $text
     *
     * @return array
     */
    public static function text2options($text)
    {
        $res = array();
        foreach (parent::text2options($text) as $k => $v) {
            $res[str_replace(',', self::KEY_COMMA, $k)] = $v;
        }

        return $res;
    }


    /**
     * Всяка избрана опция е отделен ключ в индекса
     */
    protected function getIndexKeys($value)
    {
        return array_values(type_Set::toArray($value));
    }
}
