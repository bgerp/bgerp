<?php


/**
 * Клас 'page_Print' - Шаблон за страница за печат
 *
 *
 * @category  ef
 * @package   page
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2012 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class page_Print extends page_Html
{
    /**
     * @todo Чака за документация...
     */
    public function __construct()
    {
        $conf = core_Packs::getConfig('core');
        
        parent::__construct();
        
        $this->append("\n<meta name=\"robots\" content=\"noindex,nofollow\">", 'HEAD');
        
        $this->replace('UTF-8', 'ENCODING');
        
        $this->push('css/common.css', 'CSS');
        $this->push('css/Application.css', 'CSS');
        $this->push('css/internalTheme.css', 'CSS');

        if (Mode::get('runPrinting') !== false) {
            
            // Печатът се стартира и при възстановяване от кеша на браузъра (bfcache),
            // за да излиза диалогът при всяко показване на страницата
            $printJs = '
                var bgerpPrintStarted = false;
                
                function bgerpRunPrinting()
                {
                    if (bgerpPrintStarted) {
                        return;
                    }
                    
                    bgerpPrintStarted = true;
                    
                    setTimeout(function(){
                        window.print();
                        bgerpPrintStarted = false;
                    }, 200);
                }
                
                if (document.readyState === "complete") {
                    bgerpRunPrinting();
                } else {
                    $(window).on("load", function(){
                        bgerpRunPrinting();
                    });
                }
                
                $(window).on("pageshow", function(e){
                    if (e.originalEvent && e.originalEvent.persisted) {
                        bgerpRunPrinting();
                    }
                });
            ';
            
            jquery_Jquery::run($this, $printJs);
        }

        $this->append('
         * {
             background-color: none !important;
           }
	       	#statuses, .toast-container{
			   display: none !important;
			}
         ', 'STYLES');
        
        // Зададените полета на листа спират адреса, титлата и датата, които браузърът добавя при печат
        if (Mode::get('runPrinting') !== false) {
            $this->append("\n@page { @top-left { content: ''; } @bottom-left { content: ''; } }", 'STYLES');
        }
        
        jquery_Jquery::enable($this);
        $this->push('js/efCommon.js', 'JS');
        
        $this->appendOnce("\n<link  rel=\"shortcut icon\" href=\"" . getBoot(true, true, true) . '/favicon.ico"' . ' type="image/x-icon">', 'HEAD');
        
        // Титлата на документ става име на файла: името на приложението (домейнът) и хендлърът, напр. BAGS_BG_INV1234
        $printTitle = Mode::get('printTitle');
        if ($printTitle) {
            $printTitle = trim(preg_replace('/[^\pL\d]+/u', '_', $conf->EF_APP_TITLE . '_' . $printTitle), '_');
            $this->replace(core_Type::escape(mb_strtoupper($printTitle)), 'PAGE_TITLE');
        } else {
            $this->prepend($conf->EF_APP_TITLE, 'PAGE_TITLE');
        }
        
        $this->replace(new ET("<div class='printing[#PRINT_CLASS#]'>[#PAGE_CONTENT#]</div>"), 'PAGE_CONTENT');
    }


    /**
     * Само за печат на обекти и списъци от браузъра. Етикетите, файловете
     * и конверторите към PDF имат собствено оформление.
     */
    public function prepare()
    {
        $printObjects = Request::get('Printing') || Request::get('Print') ||
            strtolower(Request::get('Act') ?? '') === 'printsinglesfromlist';
        if ($printObjects && !Mode::is('pdf') && haveRole('powerUser') &&
            core_page_Wrapper::getInternalTheme() === 'core_page_InternalV2') {
            // Прегледът на хартия запазва шрифта и оформлението, но винаги е светъл.
            cls::get('core_page_InternalV2')->applyTheme($this, false);
            $this->replace(' v2-content', 'PRINT_CLASS');

            // След измерването за печат побираме списъка или документа в прозореца, без да смаляваме формата.
            jquery_Jquery::run($this, '
                var preview = document.querySelector(".printing.v2-content");
                var sheet = preview && preview.querySelector(":scope > .listBlock, .document");
                if (sheet && window.ResizeObserver) {
                    new ResizeObserver(function(entries) {
                        var width = entries[0].contentRect.width;
                        if (width && sheet.offsetWidth) {
                            preview.style.setProperty("--print-scale", Math.min(1, width / sheet.offsetWidth));
                        }
                    }).observe(preview);
                }
            ');
        }
    }
}
