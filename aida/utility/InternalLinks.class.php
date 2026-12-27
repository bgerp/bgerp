<?php


/**
 * Връзки към самата система (bags.bg/doc_Threads/list/?folderId=..., .../doc_Containers/list/?threadId=...,
 * .../fileman_Files/PreviewFile/fh, .../mvc/single/id): служителите ги поставят във въпросите, а Аида
 * ги намира в документите. Не се теглят през мрежата - превръщат се в проверените идентификатори,
 * които инструментите приемат (хендъл, threadId, #F хендъл, файлов маркер), с проверка на правата
 * на текущия потребител. Документ, нишка и папка описва наследникът (describeContext()): описанието им
 * е на разговора. Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
abstract class aida_utility_InternalLinks
{
    /**
     * Най-много толкова връзки от едно съобщение се описват
     */
    const MAX_LINKS = 10;


    /**
     * Най-много толкова връзки от текста на един документ (инструкциите изброяват много сметки и папки)
     */
    const MAX_DOC_LINKS = 30;


    /**
     * Параметрите на списъците, които не са филтри
     */
    const NOT_FILTERS = array('Ctr', 'Act', 'App', 'id', '#', 'Cmd', 'ret_url', 'folderId', 'threadId', 'docId', 'Rejected', 'Selected');


    /**
     * Описанието на връзките към системата в текст - по ред на един; '' без такива
     *
     * @param string $text
     * @param int    $max   Най-много толкова връзки
     *
     * @return string
     */
    public static function describeText($text, $max = self::MAX_LINKS)
    {
        $lines = array();
        // Лимитът брои само връзките към системата: чуждите преди тях не изместват нашите
        foreach (self::findUrls($text) as $url) {
            if (count($lines) >= $max) break;
            $res = self::describe($url);
            if ($res) {
                $lines[] = 'Link ' . $url . ' - ' . $res['text'];
            }
        }

        return implode("\n", $lines);
    }


    /**
     * Описанието на документ, нишка или папка за модела; '' - липсва или потребителят няма достъп
     *
     * @param array $context  containerId, threadId, folderId
     *
     * @return string
     */
    abstract protected static function describeContext($context);


    /**
     * Името на команда за текста
     */
    protected static function name($command)
    {
        return aida_Commands::name($command);
    }


    /**
     * Абсолютните http(s) адреси в текст, без повторения и без препинателния знак след тях
     *
     * @param string $text
     *
     * @return array
     */
    public static function findUrls($text)
    {
        if (!preg_match_all('~https?://[^\s<>"\'\[\]]+~iu', (string) $text, $matches)) {

            return array();
        }
        $urls = array();
        foreach ($matches[0] as $url) {
            $url = rtrim($url, '.,;:!?)');
            $urls[$url] = $url;
        }

        return array_values($urls);
    }


    /**
     * Описанието на една връзка към системата
     *
     * @param string $url
     *
     * @return array|null  kind (document, thread, folder, file, record, list, none) и text;
     *                     null - адресът не е към системата или не е вътрешен екран (напр. страница на сайта)
     */
    public static function describe($url)
    {
        $rest = self::getRest($url);
        if ($rest === null) {

            return null;
        }
        try {
            // Кратката връзка към документ: L/S/<containerId>
            if (preg_match('~^/?L/S/(\d+)~i', $rest, $m)) {

                return self::document((int) $m[1]);
            }
            // "Вижте цялата нишка" в писмата: L/T/<containerId>; числото не е id на нишката
            if (preg_match('~^/?L/T/(\d+)~i', $rest, $m)) {

                return self::emailThread((int) $m[1]);
            }
            // Само пътища на мениджъри (pkg_Class); страниците на сайта (A/p/..., B/R/...) не се описват.
            // Проверката е преди разбора, защото той сваля защитата на id-то
            $ctr = (string) strtok(ltrim($rest, '/'), '/?#');
            if (strpos($ctr, '_') === false || !cls::load($ctr, true) || !cls::isSubclass($ctr, 'core_Manager')) {

                return null;
            }
            $params = type_Richtext::parseInternalUrl($rest);
            if (!is_array($params)) {

                return null;
            }

            return self::describeParams($ctr, $params);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);

            return array('kind' => 'none', 'text' => 'a link to this bgERP system that could not be resolved.');
        }
    }


    /**
     * Дали адресът е към системата; връща пътя след хоста (с параметрите), иначе null
     *
     * @param string $url
     *
     * @return string|null
     */
    public static function getRest($url)
    {
        $parts = @parse_url(trim((string) $url));
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, array('http', 'https'), true) || empty($parts['host']) || !self::isOwnHost($parts['host'])) {

            return null;
        }
        $path = (string) ($parts['path'] ?? '/');
        // Без фиксирано име на приложението пътят започва с него
        if (!defined('EF_APP_NAME_FIXED') || EF_APP_NAME_FIXED !== true) {
            $app = defined('EF_APP_NAME') ? EF_APP_NAME : '';
            if ($app !== '' && stripos($path, '/' . $app . '/') === 0) {
                $path = substr($path, strlen($app) + 1);
            }
        }

        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '') . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }


    /**
     * Дали хостът е на системата: на адреса ѝ или на домейн от CMS-а. Сравнява се целият хост (без
     * www. и порт), за да не мине чужд домейн, който само започва с нашия
     *
     * @param string $host
     *
     * @return bool
     */
    public static function isOwnHost($host)
    {
        $host = self::normalizeHost($host);

        return $host !== '' && isset(self::getOwnHosts()[$host]);
    }


    /**
     * Хостовете на системата: адресът ѝ и домейните на сайта
     *
     * @return array  хост => хост
     */
    protected static function getOwnHosts()
    {
        // Веднъж за процеса: документ с много чужди връзки иначе чете домейните за всяка
        static $hosts = null;
        if ($hosts !== null) {

            return $hosts;
        }
        $hosts = array();
        $candidates = array();
        foreach (array('BGERP_ABSOLUTE_HTTP_HOST', 'FORCE_BGERP_ABSOLUTE_HTTP_HOST') as $const) {
            if (defined($const)) {
                $candidates[] = constant($const);
            }
        }
        $candidates[] = $_SERVER['HTTP_HOST'] ?? '';
        try {
            $candidates[] = parse_url((string) getBoot(true), PHP_URL_HOST);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Без адрес на системата остават домейните на сайта
        }
        if (class_exists('cms_Domains') && cls::load('cms_Domains', true)) {
            try {
                $query = cms_Domains::getQuery();
                $query->show('domain');
                while ($rec = $query->fetch()) {
                    $candidates[] = $rec->domain ?? '';
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);
            }
        }
        foreach ($candidates as $candidate) {
            $host = self::normalizeHost((string) $candidate);
            if ($host !== '') {
                $hosts[$host] = $host;
            }
        }

        return $hosts;
    }


    /**
     * Хостът с малки букви, без порт и www.
     */
    protected static function normalizeHost($host)
    {
        $host = strtolower(trim((string) $host, " \t\n\r/[]"));
        $host = preg_replace('/:\d+$/', '', $host);

        return (string) preg_replace('/^www\./', '', $host);
    }


    /**
     * Описанието по разбраните параметри на вътрешната връзка
     *
     * @param string $ctr     Контролерът, както е в пътя
     * @param array  $params  От type_Richtext::parseInternalUrl()
     *
     * @return array
     */
    protected static function describeParams($ctr, $params)
    {
        $mvc = cls::get($ctr);
        $class = strtolower($mvc->className);
        $act = strtolower((string) ($params['Act'] ?? 'default'));
        $id = $params['id'] ?? null;

        // Нишка, по избор с документ в нея
        if (in_array($class, array('doc_containers', 'colab_threads'), true) && !empty($params['threadId'])) {
            $containerId = null;
            if (!empty($params['docId'])) {
                $doc = doc_Containers::getDocumentByHandle((string) $params['docId']);
                $dRec = $doc ? $doc->fetch() : null;
                $containerId = is_object($dRec) ? (int) ($dRec->containerId ?? 0) : null;
            }
            $text = static::describeContext(array_filter(array('containerId' => $containerId, 'threadId' => (int) $params['threadId'])));

            return self::result($containerId ? 'document' : 'thread', $text);
        }

        // Списъкът с нишките на папка, с филтрите му
        if ($class === 'doc_threads' && in_array($act, array('list', 'default'), true) && !empty($params['folderId'])) {
            $text = static::describeContext(array('folderId' => (int) $params['folderId']));
            if ($text !== '' && ($filters = self::describeFilters($params)) !== '') {
                $text .= ' The link is this folder\'s list filtered by: ' . $filters . '. Apply the same filters with ' . static::name('documents.search') . ' (folderHandle) or ' . static::name('folders.getThreads') . '.';
            }

            return self::result('folder', $text);
        }

        // Файл: преглед, сваляне или единичен изглед
        if ($class === 'fileman_files' || $class === 'fileman_download') {
            $fRec = null;
            if (!empty($params['fh'])) {
                $fRec = fileman_Files::fetchByFh((string) $params['fh']);
            } elseif ($class === 'fileman_files' && is_numeric($id)) {
                $fRec = fileman_Files::fetch((int) $id);
            }
            if (!$fRec || !fileman_Files::haveRightFor('single', $fRec)) {

                return self::result('file', '');
            }

            return self::result('file', 'the file [file=' . $fRec->fileHnd . ']' . self::plain($fRec->name) . '[/file]; read it with ' . static::name('files.get') . '.');
        }

        // Единичен изглед; id с грешна защита (false) е липсващ обект
        if ($act === 'single') {
            $rec = (is_numeric($id) && (int) $id > 0) ? $mvc->fetch((int) $id, '*', false) : null;
            if (!$rec || !$mvc->haveRightFor('single', $rec)) {

                return self::result('record', '');
            }
            $tab = self::linkTab($params);
            if (!empty($rec->containerId) && cls::haveInterface('doc_DocumentIntf', $mvc)) {
                $res = self::document((int) $rec->containerId);
                if ($tab !== null && ($res['text'] ?? '') !== '') {
                    $res['text'] .= " The link opens its detail tab {$tab}: read it with " . static::name('documents.get') . " tab={$tab}.";
                }

                return $res;
            }
            $title = self::plain(tr($mvc->singleTitle ?? $mvc->title ?? '')) . ' ' . (int) $rec->id . ': "' . self::plain($mvc->getTitleById($rec->id)) . '"';
            $text = $title . ' (a record of ' . $mvc->className . ', not a document: read it with ' . static::name('records.get') . ', type ' . $mvc->className . ', id ' . (int) $rec->id
                . ($tab !== null ? ', tab ' . $tab . ' - the detail tab the link opens' : '') . ').';
            // Корица на папка (банкова сметка, фирма, склад): с #F хендъла се стига до документите и салдата ѝ
            if (!empty($rec->folderId) && cls::haveInterface('doc_FolderIntf', $mvc)) {
                $folder = static::describeContext(array('folderId' => (int) $rec->folderId));
                if ($folder !== '') {
                    $text .= ' Its folder: ' . $folder;
                }
            }

            return self::result('record', $text);
        }

        // Друг екран на мениджъра - обикновено списък с филтри
        $text = 'the ' . $act . ' screen of ' . self::plain(tr($mvc->title ?? $mvc->singleTitle ?? '')) . ' (' . $mvc->className . ')';
        if (($filters = self::describeFilters($params)) !== '') {
            $text .= ' with the filters ' . $filters;
        }

        return self::result('list', $text . '; it is not a single object - use the search tools for its content.');
    }


    /**
     * Документ по контейнера му
     */
    protected static function document($containerId)
    {
        return self::result('document', $containerId > 0 ? static::describeContext(array('containerId' => $containerId)) : '');
    }


    /**
     * Нишката от имейли на документ по контейнера му
     */
    protected static function emailThread($containerId)
    {
        $rec = $containerId > 0 ? doc_Containers::fetch($containerId, 'threadId', false) : null;
        $threadId = is_object($rec) ? (int) ($rec->threadId ?? 0) : 0;
        $text = $threadId ? static::describeContext(array('containerId' => $containerId, 'threadId' => $threadId)) : '';
        if (trim((string) $text) !== '') {
            $text = 'The email thread of a document; the number in the link is not a thread ID. ' . $text;
        }

        return self::result('thread', $text);
    }


    /**
     * Табът на детайл, отворен от линка (Tab или TabTop на единичния изглед); null - няма
     */
    protected static function linkTab($params)
    {
        foreach ($params as $name => $value) {
            if ($name !== 'Tab' && strpos((string) $name, 'TabTop') !== 0) continue;
            if (is_string($value) && preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $value)) return $value;
        }

        return null;
    }


    /**
     * Резултатът; празен текст значи липсващ обект или обект без достъп - без заглавие
     */
    protected static function result($kind, $text)
    {
        $text = trim((string) $text);
        if ($text === '') {

            return array('kind' => 'none', 'text' => 'a link to this bgERP system; the object does not exist or the user has no access to it.');
        }

        return array('kind' => $kind, 'text' => $text);
    }


    /**
     * Филтрите на списък като текст: търсене, вид документ, драйвер и останалите непразни параметри
     *
     * @param array $params
     *
     * @return string
     */
    protected static function describeFilters($params)
    {
        $parts = array();
        foreach ($params as $key => $value) {
            if (in_array($key, self::NOT_FILTERS, true) || is_array($value) || trim((string) $value) === '') continue;
            $value = trim((string) $value);
            if (in_array($key, array('documentClassId', 'driverClassId'), true) && ctype_digit($value)) {
                $name = core_Classes::getName((int) $value);
                if ($name && cls::load($name, true)) {
                    $label = $key === 'documentClassId' ? 'document type' : 'product driver';
                    $parts[] = $label . ' ' . $name . ' ("' . self::plain(cls::getTitle($name)) . '")';
                    continue;
                }
            }
            $parts[] = $key . ' = "' . self::plain($value) . '"';
        }

        return implode(', ', $parts);
    }


    /**
     * Текст без HTML, на един ред
     */
    protected static function plain($text)
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8')));
    }
}
