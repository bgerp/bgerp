<?php


/**
 * Клас 'cms_Page_Active' - Шаблон за публична страница
 *
 * Файлът може да се подмени с друг
 *
 *
 * @category  ef
 * @package   page
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2012 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Стандартна публична страница
 */
class core_page_Active extends page_Html
{
    public $interfaces = 'core_page_WrapperIntf';


    /**
     * Стандартни действия, при които се показва форма за въвеждане
     */
    protected static $inputFormActions = array(
        'add',
        'edit',
        'config',
        'manage',
        'save',
        'changefields',
        'clonefields',
        'editsection',
        'new',
        'modify',
        'insert',
        'createproduct',
        'replaceproduct',
        'transferinnewcontragent',
    );
    
    
    /**
     * Конструктор за страницата по подразбиране
     * Тази страница използва internal layout, header и footer за да
     * покаже една обща обвивка за съдържанието за вътрешни потребители
     */
    public function __construct()
    {
        // Конструктора на родителския клас
        parent::__construct();
        
        // Кодировка - UTF-8
        $this->replace('UTF-8', 'ENCODING');
        
        $this->push('css/common.css', 'CSS');
        $this->push('css/Application.css', 'CSS');
        $this->push('css/internalTheme.css', 'CSS');
        
        // Копие на работеща база изглежда като истинската система - отбелязва се на всяка страница
        if (defined('DEV_SERVER') && (DEV_SERVER === true)) {
            $this->append("
                html::after {content: '" . tr('Тестова инсталация||Test installation') . "'; position: fixed; bottom: 0; left: 0;
                    z-index: 100000; padding: 1px 12px 2px; border-radius: 0 6px 0 0; background: #c62828; color: #fff;
                    font: bold 11px/16px Arial, sans-serif; text-transform: uppercase; white-space: nowrap; pointer-events: none;}
                html::before {content: ''; position: fixed; top: 0; left: 0; right: 0; height: 3px; z-index: 100000; background: #c62828; pointer-events: none;}
                ", 'STYLES');
        }

        jquery_Jquery::enable($this);
        $this->push('js/efCommon.js', 'JS');
        if (core_Users::getCurrent() > 0 && core_Packs::isInstalled('fileman') && !Mode::isReadOnly()) {
            fileman_Upload::addUploadCenter($this);
        }

        $faviconUrl = getBoot(true, true, true) . '/favicon.ico';
        $addEditIndicator = false;
        $dotColor = Mode::get('faviconDotColor');
        $hasDotColor = is_string($dotColor) && preg_match('/^#[0-9a-f]{6}$/i', $dotColor);
        $action = strtolower(Request::get('Act') ?? '');
        if ($hasDotColor) {
            $addEditIndicator = true;
        } elseif (Mode::is('renderedInputForm') || in_array($action, self::$inputFormActions, true)) {
            $addEditIndicator = true;
            if (cls::load('cms_Domains', true)) {
                $faviconUrl = cms_Domains::getEditFaviconUrl($addEditIndicator);
            }
        }

        $this->appendOnce("\n<link rel=\"shortcut icon\" href=\"" . ht::escapeAttr($faviconUrl) . '" type="image/x-icon">', 'HEAD');
        if ($addEditIndicator) {
            jquery_Jquery::run($this, 'setEditFavIcon(' . json_encode($faviconUrl) . ', ' . json_encode($hasDotColor ? $dotColor : '#ff0000') . ');');
        }
    }
}
