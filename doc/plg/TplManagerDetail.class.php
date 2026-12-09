<?php


/**
 * Клас 'doc_plg_TplManagerDetail' - помощен плъгин прикачащ се от doc_plg_TplManager към
 * всички детайли на модела.
 * Той скрива определени полета от списъчния изглед на детайла, които са определени от шаблона
 *
 * За да скрива ненужните полета от формата на детайла, плъгина трябва да е прикачен от кода
 *
 * @category  bgerp
 * @package   doc
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class doc_plg_TplManagerDetail extends core_Plugin
{
    /**
     * Изпълнява се преди преобразуването към вербални стойности на полетата на записа
     */
    public static function on_BeforeRecToVerbal($mvc, &$row, &$rec)
    {
        if (!empty($rec->id) && $rec->{$mvc->masterKey}) {
            $Master = $mvc instanceof core_Detail ? $mvc->getMasterMvc($rec) : $mvc->Master;
            $template = $Master->getTemplate($rec->{$mvc->masterKey});
            $rec->tplLang = $Master->pushTemplateLg($template);
        }
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид
     */
    public static function on_AfterRecToVerbal($mvc, &$row, &$rec)
    {
        if ($rec->tplLang) {
            core_Lg::pop();
        }
    }
    
    
    /**
     * Извиква се след подготовката на колоните ($data->listFields)
     */
    public static function on_AfterPrepareListFields(core_Mvc $mvc, &$data)
    {
        $hidden = self::getHiddenFields($mvc, $data->masterData->rec->template ?? null, $data->listFields);
        foreach ($hidden as $k) {
            unset($data->listFields[$k]);
        }
    }


    /**
     * Кои от колоните на детайла са скрити от шаблона на мастъра
     *
     * @param core_Mvc $Detail     - детайл
     * @param int|null $templateId - шаблон на мастъра
     * @param array    $listFields - колоните на детайла
     *
     * @return array - имената на скритите колони
     */
    public static function getHiddenFields($Detail, $templateId, $listFields)
    {
        $res = array();
        $toggleFields = isset($templateId) ? doc_TplManager::fetchField($templateId, 'toggleFields') : null;

        if (countR($toggleFields) && ($toggleFields[$Detail->className] ?? null) !== null) {

            // Полетата които трябва да се показват
            $fields = arr::make($toggleFields[$Detail->className]);
            
            // Всички полета, които могат да се скриват/показват
            $toggleFields = arr::make($Detail->toggleFields ?? null);
            $intersect = array_keys(array_intersect_key(arr::make($listFields, true), $toggleFields));
            
            foreach ($intersect as $k) {
                
                // За всяко от опционалните полета: ако не е избран да се показва, се скрива
                if (!in_array($k, $fields)) {
                    $res[] = $k;
                }
            }
        }

        return $res;
    }
    
    
    /**
     * Извиква се преди рендирането на 'опаковката'
     */
    public function on_BeforeRenderListToolbar(core_Mvc $mvc, &$res, $data)
    {
        // Маха се пушнатия език, за да може да се рендира тулбара нормално
        core_Lg::pop();
    }
    
    
    /**
     * Извиква се преди рендирането на 'опаковката'
     */
    public function on_AfterRenderListToolbar(core_Mvc $mvc, &$res, $data)
    {
        // След рендиране на тулбара отново се пушва езика на шаблона
        $lang = doc_TplManager::fetchField($data->masterData->rec->template, 'lang');
        core_Lg::push($lang);
    }
    
    
    /**
     * Преди подготовка на записите
     */
    public function on_BeforePrepareListRows($mvc, &$res, $data)
    {
        // Ако има скриптов клас за шаблона, подаваме му данните
        if ($Script = doc_TplManager::getTplScriptClass($data->masterData->rec->template, $data->masterData->rec->createdOn)) {
            $Script->beforePrepareDetailListRows($mvc, $data);
        }
    }
    
    
    /**
     * След подготовка на записите
     */
    public static function on_AfterPrepareListRows($mvc, &$data)
    {
        // Ако има скриптов клас за шаблона, подаваме му данните
        if ($Script = doc_TplManager::getTplScriptClass($data->masterData->rec->template, $data->masterData->rec->createdOn)) {
            $Script->modifyDetailData($mvc, $data);
        }
    }


    /**
     * Точно преди рендирането на лист таблицата (но след всичките on_BeforeRenderListTable)
     *
     * @param $mvc
     * @param $res
     * @param $data
     * @return void
     */
    public static function on_rightBeforeRenderListTable($mvc, $res, &$data)
    {
        if ($Script = doc_TplManager::getTplScriptClass($data->masterData->rec->template, $data->masterData->rec->createdOn)) {
            $Script->rightBeforeRenderListTable($mvc, $data);
        }
    }


    /**
     * Преди рендиране на детайла
     */
    public static function on_BeforeRenderListTable($mvc, &$tpl, $data)
    {
        if ($Script = doc_TplManager::getTplScriptClass($data->masterData->rec->template, $data->masterData->rec->createdOn)) {
            $Script->beforeRenderListTable($mvc, $tpl, $data);
        }
    }


    /**
     * Преди рендиране на детайла
     */
    public static function on_AfterRenderListTable($mvc, &$tpl, $data)
    {
        if ($Script = doc_TplManager::getTplScriptClass($data->masterData->rec->template, $data->masterData->rec->createdOn)) {
            $Script->afterRenderListTable($mvc, $tpl, $data);
        }
    }


    /**
     * След рендиране на детайла
     */
    public static function on_AfterRenderDetail($mvc, &$tpl, $data)
    {
        if ($Script = doc_TplManager::getTplScriptClass($data->masterData->rec->template, $data->masterData->rec->createdOn)) {
            $Script->modifyDetailTpl($mvc, $tpl, $data);
        }
    }
}
