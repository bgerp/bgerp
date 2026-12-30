<?php


/**
 * Клас 'core_RowToolbar' - Dropdown toolbar за листовия изглед
 *
 *
 * @category  ef
 * @package   core
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2016 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class core_RowToolbar extends core_BaseClass
{
    /**
     * Масив с връзките
     */
    public $links = array();


    /**
     * Колко бутона да се показват без контекстно меню
     */
    private $showWithoutToolbar = 1;


    /**
     * При свиване в браузъра запазваме цялото заглавие за преглед.
     */
    public static function getSingleFieldTitle($value, $fields)
    {
        $title = strip_tags($value ?? '');

        return empty($fields['-fullSingleField']) ? str::limitLen($title, 70) : $title;
    }


    /**
     * Добавя бутон, който прехвърля към хипервръзка
     *
     * @param string       $title
     * @param mixed        $url
     * @param string|array $params
     * @param array        $moreParams
     */
    public function addLink($title, $url, $params = array(), $moreParams = array())
    {
        $btn = new stdClass();
        $btn->url = $url;
        $btn->title = $title;
        $this->add($btn, $params, $moreParams);
    }
    
    
    /**
     * Добавя бутон, който задейства js функция
     */
    public function addFnLink($title, $function, $params = array(), $moreParams = array())
    {
        $btn = new stdClass();
        $btn->type = 'function';
        $btn->title = $title;
        $btn->fn = $function;
        $btn->url = array();

        $this->add($btn, $params, $moreParams);
    }
    
    
    /**
     * Добавя описание на бутон във вътрешния масив
     */
    public function add(&$btn, &$params, &$moreParams)
    {
        $params = arr::combine($params, $moreParams);
        $btn->title = $btn->title ?? '';
        
        if (isset($params['warning'])) {
            $btn->warning = $params['warning'];
            unset($params['warning']);
        }
        
        if (isset($params['error'])) {
            $btn->error = $params['error'];
            unset($params['error']);
        }
        
        if (isset($params['order'])) {
            $btn->order = $params['order'];
            unset($params['order']);
        } elseif (!empty($btn->error)) {
            $btn->order = 40;
        } elseif (!empty($btn->warning)) {
            $btn->order = 30;
        } elseif (!empty($btn->newWindow)) {
            $btn->order = 20;
        } else {
            $btn->order = 10;
        }
        
        $btn->order += countR($this->links) / 10000;
        
        $btn->attr = $params;
        
        $id = !empty($params['id']) ? $params['id'] : $btn->title;
        
        $this->links[$id] = $btn;
    }
    
    
    /**
     * Преименува заглавието на бутона
     *
     * @param string $id   - ид на бутона
     * @param string $name - новото му име
     *
     * @return void
     */
    public function renameLink($id, $name)
    {
        expect(isset($this->links[$id]));
        $this->links[$id]->title = $name;
    }
    
    
    /**
     * Премахва посочения бутон/бутони в полето $ids
     * Запазва бутоните посочени в $remains
     */
    public function removeBtn($ids, $remains = null)
    {
        $ids = arr::make($ids, true);
        $remains = arr::make($remains, true);
        $cnt = 0;
        foreach ($this->links as $id => $btn) {
            if ((($ids['*'] ?? null) || ($ids[$id] ?? null)) && !($remains[$id] ?? null)) {
                unset($this->links[$id]);
                $cnt++;
            }
        }

        return $cnt;
    }
    
    
    /**
     * Добавя атрибут 'warning' на избраните бутони
     *
     * @param mixed  $ids   - масив с ид-та на бутони
     * @param string $error - съобщение за грешка
     */
    public function setWarning($ids, $warning)
    {
        $ids = arr::make($ids, true);
        expect(countR($ids));
        
        $buttons = (isset($ids['*'])) ? $this->links : $ids;
        foreach ($buttons as $id => $btn) {
            expect(isset($this->links[$id]));
            $this->links[$id]->warning = $warning;
        }
    }
    
    
    /**
     * Добавя атрибут 'error' на избраните бутони
     *
     * @param mixed  $ids   - масив с ид-та на бутони
     * @param string $error - съобщение за грешка
     */
    public function setError($ids, $error)
    {
        $ids = arr::make($ids, true);
        expect(countR($ids));
        
        $buttons = (isset($ids['*'])) ? $this->links : $ids;
        foreach ($buttons as $id => $btn) {
            expect(isset($this->links[$id]));
            $this->links[$id]->error = $error;
        }
    }
    
    
    /**
     * Връща броя на бутоните на тулбара
     */
    public function count()
    {
        return count($this->links);
    }
    
    
    /**
     * Връща html - съдържанието на лентата с инструменти
     *
     * @param int $showWithoutToolbar - при колко линка минимум да не се показва дропдауна
     *
     * @return core_ET $layout - рендирания тулбар
     */
    public function renderHtml_($showWithoutToolbar = null)
    {
        if (!countR($this->links) > 0) {
            
            return;
        }
        
        if (Mode::is('printing') || Mode::is('text', 'xhtml') || Mode::is('text', 'plain')) {
            
            return;
        }

        $attr = array();

        setIfNot($showWithoutToolbar, $this->showWithoutToolbar);
        if (countR($this->links) <= $showWithoutToolbar) {
            $layout = new core_ET('<span>[#ROW_TOOLS#]</span>');
            foreach ($this->links as $linkObj) {
                $attr = (array) ($linkObj->attr ?? array());
                setIfNot($attr['hint'], $linkObj->title ?? '');
                $btnTitle = '';
                $url = $linkObj->url ?? array();

                if (isset($linkObj->fn)) {
                    $attr['onclick'] = $linkObj->fn;
                    $attr['onMouseOver'] = "document.body.style.cursor = 'pointer';";
                    $attr['onMouseLeave'] = "document.body.style.cursor = '';";

                    if (isset($attr['ef_icon'])) {
                        if(empty($attr['alwaysShowCaption'])){
                            $btnTitle = '';
                        } else {
                            $btnTitle = $attr['alwaysShowCaption'];
                            unset($attr['alwaysShowCaption']);
                        }
                    }
                }
                $btn = ht::createLink($btnTitle, $url, tr(($linkObj->error ?? null) ?: ($linkObj->warning ?? null)), $attr);

                $layout->append($btn, 'ROW_TOOLS');
            }
        } else {
            $dropDownIcon = sbf(ht::getThemeIcon('img/16/rowtools-btn.png'), '');
            $layout = new ET("\n" .
                            "<!--ET_BEGIN ROW_LINKS--><div class='modal-toolbar rowtoolsGroup'>[#ROW_LINKS#]</div>" .
                            "<img class='more-btn toolbar-btn button' src='{$dropDownIcon}' alt=''><!--ET_END ROW_LINKS-->[#ALWAYS_SHOW#]");
            
            // Сортираме бутоните
            arr::sortObjects($this->links);

            foreach ($this->links as $id => $linkObj) {
                $attr = (array) ($linkObj->attr ?? array());
                $url = $linkObj->url ?? array();
                ht::setUniqId($attr);
                
                $btnTitle = tr($linkObj->title ?? '');
                if (empty($attr['alwaysShow'])) {
                    $placeholder = 'ROW_LINKS';
                } else {
                    $placeholder = 'ALWAYS_SHOW';
                    if (isset($attr['ef_icon'])) {
                        if(empty($attr['alwaysShowCaption'])){
                            $btnTitle = '';
                        } else {
                            $btnTitle = $attr['alwaysShowCaption'];
                            unset($attr['alwaysShowCaption']);
                        }
                    }
                }

                if (isset($linkObj->fn)) {
                    $attr['onclick'] = $linkObj->fn;
                    $attr['onMouseOver'] = "document.body.style.cursor = 'pointer';";
                    $attr['onMouseLeave'] = "document.body.style.cursor = '';";
                }

                $link = ht::createLink($btnTitle, $url, ($linkObj->error ?? null) ?: ($linkObj->warning ?? null), $attr);
                $layout->append($link, $placeholder);
            }
            
            $layout->push('context/'. context_Setup::get('VERSION') . '/contextMenu.css', 'CSS');
            $layout->push('context/'. context_Setup::get('VERSION') . '/contextMenu.js', 'JS');
            
            jquery_Jquery::run($layout, 'prepareContextMenu();', true);
            jquery_Jquery::runAfterAjax($layout, 'prepareContextMenu');
        }
        
        return $layout;
    }
    
    
    /**
     * Проверява дали даден бутон го има в тулбара
     *
     * @param int $id - ид на бутон
     *
     * @return bool TRUE/FALSE - имали го бутона или не
     */
    public function haveButton($id)
    {
        return isset($this->links[$id]);
    }
    
    
    /**
     * Подменя урл-то на бутон, ако съществува
     *
     * @param int   $id     - ид на бутон
     * @param array $newUrl - нов бутон
     */
    public function replaceBtnUrl($id, $newUrl)
    {
        if ($this->haveButton($id)) {
            if (is_array($this->links[$id]->url ?? null)) {
                expect(is_array($newUrl));
                $this->links[$id]->url = $newUrl;
            }
        }
    }


    /**
     * Задава колко бутона да се показват без тулбар
     *
     * @param int $num
     * @return void
     */
    public function setShowWithoutToolbar($num)
    {
        $this->showWithoutToolbar = $num;
    }
}
