<?php


/**
 * Плъгин за експортиране на данни
 *
 * @category  bgerp
 * @package   bgerp
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class bgerp_plg_Export extends core_Plugin
{
    /**
     * След дефиниране на полетата на модела
     *
     * @param core_Mvc $mvc
     */
    public static function on_AfterDescription(core_Mvc $mvc)
    {
        /**
         * @todo Чака за документация...
         */
        setPartIfNot($mvc, 'canExport', 'ceo, admin');
    }
    
    
    /**
     * Извиква се след подготовката на toolbar-а за табличния изглед
     */
    public static function on_AfterPrepareListToolbar(core_Mvc $mvc, &$data)
    {
        if ($mvc->haveRightFor('export') && self::getExportDrivers($mvc)) {
            $url = getCurrentUrl();
            $url['export'] = true;

            $data->toolbar->addBtn('Експорт', $url, 'ef_icon=img/16/export.png, row=2');
        }
    }
    
    
    /**
     * Записите за експорт - маркираните или тези от листа, от който е натиснат бутона
     *
     * @param core_Mvc $mvc
     * @return array
     */
    public static function getExportRecs(core_Mvc $mvc)
    {
        $cu = core_Users::getCurrent();
        $recs = core_Cache::get($mvc->className, "exportRecs{$cu}");
        if (is_array($recs)) {

            return $recs;
        }

        $listUrl = core_Cache::get($mvc->className, "exportList{$cu}");
        if (!is_array($listUrl)) {

            return array();
        }

        // Заявката на листа се сглобява наново с неговите параметри, без обобщението и страницирането
        $backupVars = Request::$vars;
        Request::$vars = array('exportList' => $listUrl);
        try {
            $mvc->requireRightFor('list');
            $data = new stdClass();
            $data->action = 'list';
            $data->ListId = Request::get('id', 'int');
            $data->query = $mvc->getQuery();
            $data->query->onReplica = !empty($mvc->listOnReplica);
            $mvc->prepareListFields($data);
            $mvc->prepareListFilter($data);
            $query = clone $data->query;
        } finally {
            Request::$vars = $backupVars;
        }

        // Blob и функционалните полета се зареждат само ако са за експорт - иначе при много записи паметта свършва.
        // Функционално поле без зависимости би заредило отново всички полета.
        // Ако обработката на записите има нужда от такова поле, то се добавя с show() в AfterPrepareExportQuery.
        if (!countR($query->show)) {
            $exportable = arr::make($mvc->exportableCsvFields ?? null, true);
            $show = array();
            foreach ($query->selectFields('!#dbAutoselectExcluded') as $name => $field) {
                $isHeavy = (($field->type ?? null) instanceof type_Blob) || (($field->kind ?? null) == 'FNC');
                if ($isHeavy && !isset($exportable[$name])) {
                    continue;
                }
                $show[] = $name;
            }
            $query->show(implode(',', $show));
        }

        $mvc->invoke('AfterPrepareExportQuery', array($query));
        $recs = $query->fetchAll();
        $mvc->invoke('AfterPrepareExportRecs', array(&$recs));

        return $recs;
    }
    
    
    /**
     * Функция връщаща опции с всички драйвери които могат да се прикачват
     * към мениджъра
     *
     * @return array $options - масив с възможни драйвъри
     */
    public static function getExportDrivers(core_Mvc $mvc)
    {
        $options = array();
        $drivers = core_Classes::getOptionsByInterface('bgerp_ExportIntf');

        foreach ($drivers as $id => $driver) {
            $Driver = cls::get($id);
            
            if ($Driver->isApplicable($mvc)) {
                $options[$id] = $Driver->title;
            }
        }
        
        return $options;
    }
    
    
    /**
     * Преди всеки екшън на мениджъра-домакин
     */
    public static function on_BeforeAction(core_Mvc $mvc, &$tpl, $action)
    {
        // Бутонът в листа само запомня параметрите му - записите се извличат, когато драйверът ги поиска
        if (in_array(strtolower($action ?? ''), array('list', 'default')) && Request::get('export', 'int')) {
            $mvc->requireRightFor('list');
            $mvc->requireRightFor('export');

            $listUrl = getCurrentUrl();
            $cu = core_Users::getCurrent();
            core_Cache::remove($mvc->className, "exportRecs{$cu}");
            core_Cache::remove($mvc->className, "exportList{$cu}");
            core_Cache::set($mvc->className, "exportList{$cu}", $listUrl, 20);

            unset($listUrl['export']);
            redirect(array($mvc, 'export', 'ret_url' => $listUrl));
        }

        if ($action == 'export') {
            if ($selected = Request::get('Selected')) {
                $selectedArr = type_Set::toArray($selected);
                foreach ($selectedArr as &$selId) {
                    $selId = (int) $selId;
                    expect(is_int($selId));
                }
                $recs = array();
                if (!empty($selectedArr)) {
                    $selected = implode(',', $selectedArr);
                    $query = $mvc->getQuery();
                    $query->in('id', $selected);

                    $recs = $query->fetchAll();
                }

                core_App::setTimeLimit(countR($recs) / 10);
                
                $cu = core_Users::getCurrent();
                core_Cache::set($mvc->className, "exportRecs{$cu}", $recs, 20);
            }
            
            // Проверка за права
            $mvc->requireRightFor('export');
            
            // Трябва да има инсталиран поне един драйвър за експорт
            $options = self::getExportDrivers($mvc);
            
            // Подготвяме формата
            $form = cls::get('core_Form');
            $form->method = 'GET';
            $form->title = "Експортиране на " . mb_strtolower($mvc->title);
            $form->FNC('driver', 'class(interface=bgerp_ExportIntf,allowEmpty,select=title)', 'input,caption=Формат,mandatory,silent', array('attr' => array('onchange' => "var f = $(this).closest('form').get(0); addCmdRefresh(f); f.submit();")));
            
            // Ако има опции за избор на драйвър слагаме ги, иначе правим полето readOnly
            if (countR($options)) {
                $form->setOptions('driver', array('' => '') + $options);
                if (countR($options) == 1) {
                    $form->setDefault('driver', key($options));
                }
            } else {
                $form->setReadOnly('driver');
            }
            
            // Инпутваме тихите полета
            $form->input(null, 'silent');
            
            // Ако е избран драйвър, той добавя полета към формата
            $Driver = null;
            if (!empty($form->rec->driver)) {
                $Driver = cls::get($form->rec->driver);
                $Driver->mvc = $mvc;
                $Driver->prepareExportForm($form);
            }
            
            // Инпут на формата
            $form->input();
            
            // Драйвера проверява формата
            if ($Driver) {
                $Driver->checkExportForm($form);
            }
            
            // Ако формата е събмитната
            if ($form->isSubmitted()) {
                $Driver = cls::get($form->rec->driver, array('mvc' => clone $mvc));
                $content = $Driver->export($form->rec);
                
                if (!$content) {
                    $tpl = new Redirect(array($mvc, 'list'), 'Няма налични данни за експорт|*!', 'warning');
                    
                    return false;
                }

                if(($Driver->exportIsFh ?? null) === true){
                    $fh = $content;
                } else {
                    $name = $Driver->getExportedFileName();
                    $fh = fileman::absorbStr($content, 'exportCsv', $name);
                }

                // Към кое урл да се редиректне след експорта
                $url = $mvc->getUrlAfterExport($Driver, $form->rec, $fh);

                // Редирект към лист изгледа,  ако не е зададено друго урл за редирект
                $tpl = new Redirect($url, '|Файлът е експортиран успешно|*!');
                
                return false;
            }
            
            $form->toolbar->addSbBtn('Експорт', 'default', array('class' => 'btn-next'), 'ef_icon = img/16/export.png');
            $retUrl = getRetUrl();
            if(!countR($retUrl)){
                $retUrl = array($mvc, 'list');
            }
            $form->toolbar->addBtn('Отказ', $retUrl, 'ef_icon = img/16/close-red.png');
            
            $form = $form->renderHtml();
            
            $tpl = $mvc->renderWrapping($form);
            
            return false;
        }
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if ($action == 'export') {
            
            // Ако няма налични драйвери за експорт за този мениджър не можем да експортираме
            if (!self::getExportDrivers($mvc) && !$mvc->hasPlugin('plg_ExportCsv')) {
                $requiredRoles = 'no_one';
            }
        }
    }


    /**
     * Дефолтно урл след редирект за експорта
     *
     * @param $mvc
     * @param $res
     * @param $filter
     * @param $fh
     * @return void
     */
    public static function on_AfterGetUrlAfterExport($mvc, &$res, $Driver, $filter, $fh)
    {
        if(!$res){
            $res = array('fileman_Files', 'single', $fh);
        }
    }
}
