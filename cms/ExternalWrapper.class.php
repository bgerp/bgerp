<?php


/**
 * Клас 'cms_ExternalWrapper'
 *
 * Обвивка за външни потребители
 *
 *
 * @category  bgerp
 * @package   cms
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2016 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class cms_ExternalWrapper extends plg_ProtoWrapper
{
    /**
     * HTML клас за табовете на обвивката
     */
    protected $htmlClass = 'foldertabs';
    
    
    /**
     * Описание на табовете
     */
    public function description()
    {
        $orderedTabs = array();

        // Извличане на наличните блокове
        $tabBlocks = core_Classes::getOptionsByInterface('colab_BlockIntf');

        foreach ($tabBlocks as $className){
            $Intf = cls::getInterface('colab_BlockIntf', $className);
            if($Intf->displayTab()){
                $orderedTabs[$Intf->getTabOrder()] = $Intf;
            }
        }
        ksort($orderedTabs);

        // Показването им в таба
        foreach ($orderedTabs as $tabIntf){
            $tabUrl = $tabIntf->getBlockTabUrl();
            $name = $tabIntf->getBlockTabName();
            $this->TAB($tabUrl, $name, 'partner');
            $this->tabs[$name]->block = $tabIntf;
        }
    }
    
    
    /** Формата се подготвя преди да се зададе partnerPortalV2 при рендирането на табовете. */
    public static function isPartnerPortalV2($mvc)
    {
        return $mvc->hasPlugin(__CLASS__)
            && !Mode::isReadOnly() && !Mode::is('text', 'plain') && !Mode::is('exporting') && !Mode::is('renderForLlm')
            && (!Mode::get('wrapper') || Mode::is('wrapper', 'cms_page_External'))
            && haveRole('partner') && core_Users::isContractor()
            && core_page_Wrapper::getInternalTheme() === 'core_page_InternalV2';
    }


    /**
     * Извиква се след рендирането на 'опаковката' на мениджъра
     */
    public function on_AfterRenderWrapping($invoker, &$tpl, $blankTpl, $data = null)
    {
        static $i;
        $i++;
        if ($i > 1) {
            
            return;
        }
        
        $v2 = self::isPartnerPortalV2($invoker);

        // Рендиране на обвивката от бащата; в новата тема менюто е ляв панел вместо табове
        Mode::push('externalWrapper', true);
        if ($v2) {
            $this->renderPanelWrapping($invoker, $tpl, $data);
        } else {
            parent::on_AfterRenderWrapping($invoker, $tpl, $blankTpl, $data);
        }
        
        // Обграждаме обвивката със div
        if ($tpl instanceof core_ET) {
            // Същият партньор може да разглежда и публичния сайт без тези табове.
            Mode::set('partnerPortal');
            if ($v2) {
                Mode::set('partnerPortalV2');
                $tpl->prepend("<div id='main-container' class='v2-content'>");
            } else {
                $tpl->prepend("<div class = 'contractorExtHolder'>");
            }
            $tpl->append('</div>');
        }
        Mode::pop('externalWrapper');
    }


    /** Съдържанието с левия панел; заглавието на страницата е като в plg_ProtoWrapper */
    protected function renderPanelWrapping($invoker, &$tpl, $data)
    {
        if (Mode::is('noWrapper')) return;

        $this->invoke('beforeDescription');
        $this->description();
        $this->invoke('afterDescription');

        $tpl = new ET($tpl);
        $tpl->prepend($this->getHtmlPageTitle($invoker, $data) . ' « ', 'PAGE_TITLE');
        $tpl->prepend("<div class='partner-main clearfix21' id='packWrapper'>");
        $tpl->append('</div>');
        $tpl->prepend($this->renderPanel($invoker));
        $tpl->append(' partner-app', 'BODY_CLASS_NAME');
        $tpl->push('cms/css/partnerPanel.css', 'CSS');
        $tpl->push('cms/js/partnerPanel.js', 'JS');
        jquery_Jquery::run($tpl, 'partnerPanelInit();', true);
    }


    /**
     * Левият панел (основните места и секциите на блоковете, напр. разговорите с Аида) и горната лента
     */
    protected function renderPanel($invoker)
    {
        $ctr = cls::getClassName(Request::get('Ctr'));
        $items = array();
        $current = null;
        foreach ($this->tabs as $name => $rec) {
            if (!haveRole($rec->roles)) continue;
            $item = !empty($rec->block) ? $rec->block->getPanelItem() : array('title' => $name, 'url' => $rec->url);
            if (empty($item['url'])) continue;
            $classes = $item['classes'] ?? array($item['url'][0] ?? ($item['url']['Ctr'] ?? null));
            if ($item['active'] ?? in_array($ctr, $classes)) $current = $name;
            $items[$name] = $item;
        }
        // Документ, отворен направо, а не през нишката му
        if (!$current && cls::haveInterface('doc_DocumentIntf', $invoker)) {
            foreach ($items as $name => $item) {
                if (!empty($item['forDocuments'])) $current = $name;
            }
        }

        $order = array_flip(array_keys($items));
        uksort($items, function ($a, $b) use ($items, $order) {
            return array($items[$a]['order'] ?? 100, $order[$a]) <=> array($items[$b]['order'] ?? 100, $order[$b]);
        });
        $main = $sections = $bell = $user = $site = '';
        foreach ($items as $name => $item) {
            $place = $item['place'] ?? null;
            if ($place == 'bell') {
                $bell = self::renderBell($item, $name === $current);
                continue;
            }
            $attr = array('class' => 'partner-link' . ($name === $current ? ' selected' : ''));
            if (!empty($item['icon'])) $attr['ef_icon'] = $item['icon'];
            if ($name === $current) $attr['aria-current'] = 'page';
            // Към профила води никът, както в горната лента на сайта
            $title = $place == 'user' ? (core_Users::getVerbal(core_Users::getCurrent('id'), 'nick') ?: core_Users::getCurrent('nick')) : tr($item['title']);
            $text = "<span class='partner-linkText'>{$title}</span>";
            if ($place == 'user') {
                unset($attr['ef_icon']);
                $attr['class'] .= ' partner-profile';
                $attr['title'] = tr($item['title']);
                $attr['aria-label'] = $attr['title'] . ': ' . strip_tags($title);
                $text = avatar_Plugin::getImg(core_Users::getCurrent(), null, 32) . $text;
            }
            $link = ht::createLink($text . ($item['count'] ?? ''), $item['url'], false, $attr);
            if ($place == 'user') {
                $user .= $link;
            } elseif (!empty($item['section'])) {
                $sections .= "<div class='partner-sectionTitle' role='heading' aria-level='2'>" . tr($item['section']) . "</div>{$link}<div class='partner-list'>" . ($item['list'] ?? '') . '</div>';
            } else {
                $main .= $link;
            }
        }

        if (fileman_Camera::haveRightFor('list')) {
            $camera = tr('Камера||Camera');
            $user = ht::createLink("<span class='partner-linkText'>{$camera}</span>", array('fileman_Camera', 'ret_url' => true), false, array('class' => 'partner-link partner-camera touchOnly', 'ef_icon' => 'img/16/camera.png', 'title' => $camera, 'aria-label' => $camera)) . $bell . $user;
        } else {
            $user = $bell . $user;
        }
        $home = cms_Content::getHomeMenuRec();
        if ($home && cms_Content::haveRightFor('show', $home)) {
            $title = tr('Към сайта||Go to site');
            $site = ht::createLink("<span class='partner-linkText'>{$title}</span>", core_App::getBoot(false, false, true) . '/', false, array('class' => 'partner-link partner-siteLink', 'ef_icon' => 'img/16/world_link.png', 'title' => $title, 'aria-label' => $title));
        }
        $logout = tr('Изход||Log out');
        $logout = ht::createLink("<span class='partner-linkText'>{$logout}</span>", array('core_Users', 'logout'), false, array('class' => 'partner-link partner-logout', 'ef_icon' => 'img/16/logout.png', 'title' => $logout, 'aria-label' => $logout));

        $name = type_Varchar::escape(cms_Domains::getSiteIdentity()->name);
        $close = ht::escapeAttr(tr('Затваряне на менюто||Close menu'));

        return new ET("<div class='partner-topbar'><button type='button' class='partner-burger' aria-controls='partnerPanel' aria-expanded='false' aria-label='"
            . ht::escapeAttr(tr('Меню||Menu')) . "'><span></span></button><span class='partner-site'>{$name}</span><div class='partner-user'>[#6#][#1#][#2#][#3#]</div></div>
            <div class='partner-backdrop'></div>
            <aside id='partnerPanel' class='partner-panel'>
                <div class='partner-brand'><span class='partner-site'>{$name}</span><button type='button' class='partner-close' aria-label='{$close}' title='{$close}'>&times;</button></div>
                <nav class='partner-nav' aria-label='" . ht::escapeAttr(tr('Портал||Portal')) . "'>[#4#]</nav>
                <div class='partner-sections'>[#5#]</div>
            </aside>", $user, core_page_InternalV2::getThemeToggle(), $logout, $main, $sections, $site);
    }


    /** Камбанката с броя, както в горната лента за колегите. Броячът в #nCntLink се подменя периодично от efae. */
    protected static function renderBell($item, $isCurrent)
    {
        $count = (int) bgerp_Notifications::getOpenCnt();
        $attr = array('id' => 'nCntLink', 'class' => $count ? 'haveNtf' : 'noNtf', 'title' => tr($item['title']));
        if ($isCurrent) $attr['aria-current'] = 'page';

        return "<div class='v2-notify'>" . ht::createLink((string) $count, $item['url'], false, $attr) . '</div>';
    }
}
