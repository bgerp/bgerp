<?php


/**
 * Клас 'plg_ProtoWrapper' - Прототип на wrapper за модулите на bgERP
 * Показва няколко таба, свързани с различни пакети
 *
 *
 * @category  ef
 * @package   plg
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class plg_ProtoWrapper extends core_Plugin
{
    /**
     * Наименованието на групата
     */
    public $title;
    
    
    /**
     * Страница от менюто
     */
    public $pageMenu;
    
    
    public $tabs = array();
    
    
    /**
     * Добавяне на таб. Изпълянва се в ->description()
     */
    public function TAB($url, $name, $roles = 'user')
    {
        if (is_string($url)) {
            $url = array('Ctr' => $url);
        } elseif (is_array($url)) {
            if ($url[0] ?? null) {
                $url['Ctr'] = $url[0];
            }
            if ($url[1] ?? null) {
                $url['Act'] = $url[1];
            }
            if ($url[2] ?? null) {
                $url['id'] = $url[2];
            }
        } else {
            expect(empty($url), $url);
        }
        
        $rec = new stdClass();
        
        $rec->url = $url;
        $rec->roles = $roles;
        $this->tabs[$name] = $rec;
    }
    
    
    /**
     * Връща заглавието на HTML страницата
     */
    public function getHtmlPageTitle($invoker, $data)
    {
        // Генерираме титлата на страницата
        // Нито мениджърите, нито опаковките са длъжни да имат $title, а от PHP 8.2
        // достъпът до недекларирано свойство вдига warning
        if (isset($data->pageTitle)) {
            $title = $data->pageTitle;
        } else {
            $title = tr($invoker->title ?? '');

            if (!empty($this->title)) {
                $wrapperTitle = tr($this->title);
                $title = strlen($title) ? ($title . ' « ' . $wrapperTitle) : $wrapperTitle;
            }
        }
        
        return $title;
    }
    
    
    /**
     * Извиква се след рендирането на 'опаковката' на мениджъра
     */
    public function on_AfterRenderWrapping($invoker, &$tpl, $blankTpl, $data = null)
    {
        // Ако не искаме да се рендира да не се рендира
        if(Mode::is('noWrapper')) return;
        
        $tpl = new ET($tpl);
        
        $this->invoke('beforeDescription');
        $this->description();
        $this->invoke('afterDescription');
        
        if ($this->pageMenu && !Mode::get('pageMenu')) {
            Mode::set('pageMenu', $this->pageMenu);
        }
        
        // Добавяме титлата на страницата
        $tpl->prepend($this->getHtmlPageTitle($invoker, $data) . ' « ', 'PAGE_TITLE');
    
        // Проверяваме дали текущия таб не е изрично зададен
        $currentTab = null;
        if ($isCurrentTabSet = $invoker->currentTab) {
            if(is_object($invoker->currentTab)) {
                $class = cls::getClassName($invoker->currentTab);
                foreach($this->tabs as $tabName => $obj) { 
                    if($obj->url['Ctr'] == $class) {
                        $currentTab = $tabName;
                        break;
                    }
                }
            } else {
                $currentTab = $invoker->currentTab;
            }
        }
        
        $ctr = cls::getClassName(Request::get('Ctr'));
        $act = Request::get('Act');
        $id = Request::get('id');
        
        // Масимално добрата оценка за подходящ таб
        $maxScore = 0;
        
        foreach ($this->tabs as $name => $rec) {
            if (!$isCurrentTabSet) {
                // Ако текущия таб не е изрично зададен, опитваме да го определим евристично
                $score = 0;
                if (($rec->url['Ctr'] ?? null) == $ctr && !empty($ctr)) {
                    $score = 1;
                    if (strtolower($rec->url['Act'] ?? '') == strtolower($act ?? '') && !empty($act)) {
                        $score = 2;
                        if (($rec->url['id'] ?? null) == $id && !empty($id)) {
                            $score = 3;
                        }
                    }
                }
                
                if ($score > $maxScore) {
                    $currentTab = $name;
                    $maxScore = $score;
                }
            }
            
            // Контрол да достъпа до табовете
            if ($rec->haveRight = haveRole($rec->roles)) {
                if (isset($rec->url['Act'])) {
                    $act = strtolower($rec->url['Act']);
                }
                $rec->haveRight = self::haveRightForTab($rec->url, $act);
            }
        }
        
        // Създаваме рендер на табове
        if ($this->htmlClass ?? null) {
            $tabs = cls::get('core_Tabs', array('htmlClass' => $this->htmlClass));
        } else {
            $tabs = cls::get('core_Tabs');
        }
        
        $subTabs = array();
        
        $tabs->htmlId = 'packWrapper';
        if(Mode::is('externalWrapper')){
            $tabs->htmlIdClass = 'ef-drag-scroll';
        }

        $hint = '';
        $hintBtn = '';
        $usedNames = array();

        foreach ($this->tabs as $name => $rec) {
            
            // Дали ще правим един или два таб контрола?
            $nameParts = explode('->', $name);
            $mainName = $nameParts[0];
            $subName = $nameParts[1] ?? null;
            
            // Добавяме към главния таб
            if (!($usedNames[$mainName] ?? null)) {
                if ($rec->haveRight) {
                    $tabs->TAB($mainName, $mainName, $rec->url);
                    if ($name == $currentTab && (!$subName)) {
                        $this->invoke('afterSetCurrentTab', array($mainName, $rec->url, &$hint, &$hintBtn, $tpl));
                    }
                } elseif ($name == $currentTab) {
                    $tabs->TAB($mainName, $mainName, array());
                }
                $usedNames[$mainName] = true;
            }
            
            // Добавяме към подчинения таб, ако има нужда
            if ($subName) {
                if (!($subTabs[$mainName] ?? null)) {
                    $subTabs[$mainName] = cls::get('core_Tabs', array('htmlClass' => 'alphabet', 'htmlId' => 'wrapper2'));
                }
                if ($rec->haveRight) {
                    $subTabs[$mainName]->TAB($subName, $subName, $rec->url);
                    if ($name == $currentTab) {
                        $this->invoke('afterSetCurrentTab', array($mainName, $rec->url, &$hint, &$hintBtn, $tpl));
                    }
                } elseif ($name == $currentTab) {
                    $subTabs[$mainName]->TAB($subName, $subName, array());
                }
            }
        }
        
        $currentTabParts = explode('->', (string) $currentTab);
        $currentMainTab = $currentTabParts[0];
        $currentSubTab = $currentTabParts[1] ?? null;

        if ($subTabs[$currentMainTab] ?? null) {
            $tpl = $subTabs[$currentMainTab]->renderHtml($tpl, $currentSubTab, $hint, $hintBtn);
            $tpl = $tabs->renderHtml($tpl, $currentMainTab);
        } else {
            $tpl = $tabs->renderHtml($tpl, $currentMainTab, $hint, $hintBtn);
        }
    }
    
    
    /**
     * Дали текущият потребител може да отвори таба, ако той води към списък
     */
    protected static function haveRightForTab($url, $act)
    {
        try {
            if (($act == 'list' || $act == 'default' || empty($act)) && ($url['Ctr'] ?? null)) {
                $tabCtr = cls::get($url['Ctr']);
                if ($tabCtr instanceof core_Manager) {

                    return $tabCtr->haveRightFor('list');
                }
            }
        } catch (core_Exception_Expect $expect) {
            // Не се добавя нищо
        }

        return true;
    }


    /**
     * Връща табовете с адрес, до които текущият потребител има достъп
     *
     * @return array - име на таба => URL масив
     */
    public function getAccessibleTabs()
    {
        $this->invoke('beforeDescription');
        $this->description();
        $this->invoke('afterDescription');

        $res = array();
        foreach ($this->tabs as $name => $rec) {
            if (empty($rec->url['Ctr']) || !haveRole($rec->roles)) continue;

            if (self::haveRightForTab($rec->url, strtolower($rec->url['Act'] ?? ''))) {
                $res[$name] = $rec->url;
            }
        }

        return $res;
    }


    /**
     * Заменя първия срещант wrapper на mvc клас с нов
     */
    public static function changeWrapper($mvc, $newWrapper)
    {
        if(is_array($mvc->_plugins)){
            foreach ($mvc->_plugins as $key => $plg) {
                if (is_a($plg, 'plg_ProtoWrapper')) {
                    $mvc->_plugins[$key] = cls::get($newWrapper);
                }
            }
        }
    }
}
