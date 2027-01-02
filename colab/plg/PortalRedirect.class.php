<?php


/**
 * Отваряне на връзки от вътрешната система в партньорския портал
 *
 * Партньорът стига до същия ресурс само ако го вижда в портала; иначе остава обичайният отказ.
 * Обратната посока (служител с връзка от портала) е в самите екрани на портала.
 *
 * @category  bgerp
 * @package   colab
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2027 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class colab_plg_PortalRedirect extends core_Plugin
{
    /**
     * Екраните, към които се закача
     */
    const CLASSES = 'bgerp_Portal,doc_Folders,doc_Threads,doc_Containers,doc_Search,crm_Profiles,ai_Dialogs,barcode_Search';


    /**
     * Преди изпълняването на екшън
     */
    public static function on_BeforeAction($mvc, &$res, $action)
    {
        if (Request::get('ajax_mode') || !core_Users::haveRole('partner') || core_Users::isPowerUser()) return;

        $action = strtolower((string) $action);
        $url = self::getUrl($mvc->className, ($action && $action != 'default') ? $action : 'list');
        if ($url) {
            $res = new Redirect($url);

            return false;
        }
    }


    /**
     * Адресът в портала, отговарящ на отворения вътрешен екран
     *
     * @param string $class
     * @param string $action
     *
     * @return array|null - null, ако няма такъв или партньорът няма достъп до него
     */
    protected static function getUrl($class, $action)
    {
        switch ("{$class}/{$action}") {
            case 'bgerp_Portal/list':

                return array('bgerp_Portal', 'Show');

            case 'doc_Folders/list':

                return colab_Folders::haveRightFor('list') ? array('colab_Folders', 'list') : null;

            case 'doc_Threads/list':
                if ($folderId = Request::get('folderId', 'int')) {
                    if (!colab_Threads::haveRightFor('list', (object) array('folderId' => $folderId))) return null;

                    return self::addParams(array('colab_Threads', 'list', 'folderId' => $folderId), 'search');
                }

                // Известията за харесване водят към списъка, но само с нишката
                return self::getThreadUrl() ?: self::getUrl('doc_Folders', 'list');

            case 'doc_Containers/list':

                return self::getThreadUrl();

            case 'doc_Search/list':
                if (!colab_Search::haveRightFor('list')) return null;

                return self::addParams(array('colab_Search', 'list'), 'search,docClass,state,fromDate,toDate');

            case 'barcode_Search/list':
                // Бързият линк „Баркод“ на приложението е общ със служителите
                return colab_Search::haveRightFor('list') ? self::addParams(array('colab_Search', 'list'), 'search') : null;

            case 'crm_Profiles/list':

                return array('cms_Profiles', 'single');

            case 'crm_Profiles/single':
                // В портала се вижда само собственият профил
                $profileId = crm_Profiles::getProfileId(core_Users::getCurrent());

                return ($profileId && $profileId == Request::get('id', 'int')) ? array('cms_Profiles', 'single') : null;

            case 'ai_Dialogs/list':
            case 'ai_Dialogs/ask':

                return self::canUseAida('list') ? array('ai_PartnerDialogs', 'list') : null;

            case 'ai_Dialogs/single':
                $id = Request::get('id', 'int');

                return ($id && self::canUseAida('single', $id)) ? array('ai_PartnerDialogs', 'single', $id) : null;
        }

        return null;
    }


    /**
     * Адресът на поисканата нишка, ако партньорът я вижда
     */
    private static function getThreadUrl()
    {
        $threadId = Request::get('threadId', 'int');
        $threadRec = $threadId ? doc_Threads::fetch($threadId) : null;
        if (!$threadRec || !colab_Threads::haveRightFor('single', $threadRec)) return null;

        $url = array('colab_Threads', 'single', 'threadId' => $threadId);
        // Без docId остава котвата от самата връзка - браузърът я пренася
        if ($docId = Request::get('docId', 'varchar')) {
            $url['#'] = $docId;
        }

        return $url;
    }


    /**
     * Пренася попълнените параметри от заявката
     */
    private static function addParams($url, $names)
    {
        foreach (arr::make($names) as $name) {
            $value = Request::get($name);
            if (is_scalar($value) && strlen((string) $value)) {
                $url[$name] = $value;
            }
        }

        return $url;
    }


    /**
     * Разговорите с Аида в портала може да липсват в инсталацията
     */
    private static function canUseAida($action, $id = null)
    {
        return cls::load('ai_PartnerDialogs', true) && ai_PartnerDialogs::haveRightFor($action, $id);
    }
}
