<?php


/**
 * Клас 'fileman_Get' -
 *
 *
 * @category  vendors
 * @package   fileman
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @todo:     Да се документира този клас
 */
class fileman_Get extends core_Manager
{
    /**
     * @todo Чака за документация...
     */
    public $maxActive = 6;
    
    
    /**
     * Заглавие на модула
     */
    public $title = 'Вземания от URL';
    
    
    public $canAdd = 'every_one';
    
    
    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        // Обща информация за заявката
        $this->FLD('fileHnd', 'varchar(8)', 'caption=Манипулатор');
        $this->FLD('url', 'varchar(256,valid=fileman_Get->isValidUrl)', 'caption=URL,mandatory,');
        $this->FLD('maxTrays', 'int', 'caption=Макс. опити');
        $this->FLD('priority', 'enum(low,medium,high)', 'caption=Приоритет');
        
        // Информация от хедър-а
        $this->FLD('contentType', 'varchar', 'caption=Тип');
        $this->FLD('contentLength', 'int', 'caption=Размер');
        $this->FLD('eTag', 'varchar(32)', 'caption=Етаг');
        $this->FLD('lastModified', 'varchar', 'caption=Последна промяна');
        $this->FLD('fileName', 'varchar', 'caption=Име');
        
        // Локални параметри
        $this->FLD('tempFile', 'varchar', 'caption=Временен файл');
        $this->FLD('pid', 'varchar(32)', 'caption=ID на процеса');
        $this->FLD('dataId', 'int', 'caption=ID на данните');
        $this->FLD('currentSize', 'int', 'caption=Последен размер');
        $this->FLD('state', 'enum(draft,active,copy,break,finished,error)', 'caption=Състояние,notNull');
        $this->FLD('trays', 'int', 'caption=Опити');
        $this->FLD('errorInfo', 'int', 'caption=Грешка');
        
        $this->load('Files=fileman_Files,expert_Plugin,fileman_Wrapper,fileman_DialogWrapper');
    }
    
    
    /**
     * Връща линк към подадения обект
     *
     * @param int $objId
     *
     * @return core_ET
     */
    public static function getLinkForObject($objId)
    {
        return ht::createLink(get_called_class(), array());
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public static function on_ValidateFormDownloadFromUrl(&$form)
    {
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function renderLayoutOfFormDownloadFromUrl_()
    {
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public static function on_DownloadFormValidate(&$form)
    {
        $rec = $form->rec;
        cls::load('core_URL');
        $pArr = URL::parseUrl($rec->url);
        
        if (!$pArr['tld']) {
            setIfNot($pArr['error'], 'Липсва разширение на домейна');
        }
        
        $rec->domain = $pArr['domain'];
        
        // Позволени протоколи
        $allowedProtocols = array('http', 'https', 'ftp', 'ftps');
        
        if (!in_array($pArr['scheme'], $allowedProtocols)) {
            setIfNot($pArr['error'], 'Неподдържан протокол:|* <b>' . $pArr['scheme'] . '</b>');
        }
        
        if ($pArr['error']) {
            $form->setError('url', $pArr['error']);
        } else {
            $Curl = cls::get('curl_Curl');
            
            $headersArr = $Curl->getHeadersArr($rec->url);
            
            $lastHeader = $headersArr[countR($headersArr) - 1];
            
            if ($lastHeader['Response Code'] == '200') {
                if (str::findOn($lastHeader['Content-Type'], 'text/html') &&
                    !Request::get('ignore_warnings')) {
                    $form->setWarning('url', 'На посоченото URL има само web-съдържание');
                } else {
                    $form->rec = $rec;
                    
                    return;
                }
            } elseif ($lastHeader['Response Code'][0] == '4') {
                $form->setError('url', 'Грешка в пътя за сваляне:|* <br><small>' . $pArr['path'] . '</small>');
            } elseif (countR($headersArr) == 1) {
                $form->setError('url', 'Невъзможно свързване с:|* <b>' . $pArr['host'] . '</b>');
            }
            
            $form->rec = $rec;
            
            return;
        }
    }
    
    
    /**
     * Функция, за вземане на файла от подаденото URL
     *
     * @param stdClass $rec - bucketId,callback,url
     * @param core_ET  $add
     * @param array    $err
     *
     * @return NULL|string
     */
    public static function getFile($rec, &$add = null, &$err = array())
    {
        $fh = null;
        if (!empty($rec->bucketId) && !empty($rec->url) && self::supportsShares()
            && ($service = ai_utility_FileShare::getService($rec->url))) {
            $bucket = fileman_Buckets::fetch($rec->bucketId);
            $result = ai_utility_FileShare::download($rec->url, (int) $bucket->maxSize,
                function ($name, $body, $path) use ($rec, &$err) {
                    return self::saveFile($rec->bucketId, $rec->name ?? $name, $body, $path, $err);
                });
            $fh = $result['fileHandle'] ?? null;
            if (!$fh && !$err) {
                if (!empty($result['files']) && !empty($rec->callback)) {
                    $add = self::renderShareFiles($rec, $result);

                    return null;
                }
                $err[] = self::shareError($service, $result);
            }
        } else {
            $fh = self::downloadDirect($rec, $err);
        }

        if (!empty($err)) {
            $add = new ET("<div class='fm-url-error' role='alert'><ul>[#ERR#]</ul></div>");
            foreach ((array) $err as $e) {
                $add->append('<li>' . tr($e) . '</li>', 'ERR');
                fileman_Files::logWarning('Грешка при добавяне на файла от URL: ' . $e);
            }
        } elseif ($fh) {
            $rec->url = '';
            $fRec = fileman_Files::fetchByFh($fh);
            $add = cls::get('fileman_Buckets')->getInfoAfterAddingFile($fh);
            if (!empty($rec->callback)) {
                $add->append(ht::createElement('span', array('hidden' => 'hidden', 'class' => 'fileman-url-result',
                    'data-file-callback' => $rec->callback, 'data-file-handle' => $fh, 'data-file-name' => $fRec->name), ''));
            }
            fileman_Files::logWrite('Добавен файл от линк', $fRec->id);
        }

        return $fh;
    }


    /** Инсталациите без smart и с по-стара версия на пакета запазват обикновеното сваляне. */
    private static function supportsShares()
    {
        return core_Packs::isInstalled('ai') && cls::load('ai_utility_FileShare', true)
            && method_exists('ai_utility_FileShare', 'download');
    }


    /** Услугата дава отделни файлове без общ архив. Изборът минава през същата защитена форма. */
    private static function renderShareFiles($rec, $result)
    {
        $tpl = new ET("<div class='fm-share-files'><strong>[#1#]</strong>[#FILES#]</div>",
            tr('Изберете файл за прикачване||Choose a file to attach'));
        foreach ($result['files'] as $file) {
            $url = array('fileman_Get', 'Dialog', 'callback' => $rec->callback, 'bucketId' => $rec->bucketId,
                'validUntil' => $rec->validUntil, 'url' => $file['url'], 'Cmd' => 'download');
            $name = type_Varchar::escape($file['name'] ?: tr('Файл'));
            $size = cls::get('fileman_FileSize')->toVerbal($file['sizeBytes']);
            $tpl->append(ht::createLink("<span>{$name}</span><small>{$size}</small>", $url), 'FILES');
        }
        if (!empty($result['filesTotal'])) {
            $tpl->append(tr('Показани са първите||Showing the first') . ' ' . count($result['files']) . ' '
                . tr('от||of') . ' ' . (int) $result['filesTotal'], 'FILES');
        }

        return $tpl;
    }


    /** Показваме само известни причини, без временни адреси и текст от външни сървъри. */
    private static function shareError($service, $result)
    {
        $reason = $result['reason'] ?? '';
        $httpCode = $result['httpCode'] ?? 0;
        if ($reason === 'download_limit_exceeded') {
            $size = cls::get('fileman_FileSize')->toVerbal($result['maxDownloadBytes']);

            return "|*{$service} – |Файлът надвишава допустимия размер от|* {$size}.";
        }
        $messages = array(
            'transfer_unavailable' => 'Връзката е изтекла или файлът вече не е достъпен.',
            'password_protected' => 'Файлът е защитен с парола. Изтеглете го през браузъра и го качете ръчно.',
            'email_verification_required' => 'Услугата изисква потвърждение по имейл. Изтеглете файла през браузъра.',
            'folder_not_supported' => 'Посочете връзка към отделен файл от папката.',
            'several_files' => 'Посочете връзка към отделен файл от трансфера.',
            'download_not_allowed' => 'Собственикът не разрешава сваляне на файла.',
            'rate_limited' => 'Достигнат е лимитът за сваляне на услугата. Опитайте по-късно.',
            'virus_check_pending' => 'Проверката за вируси още не е приключила. Опитайте по-късно.',
            'virus_detected' => 'Услугата е открила вирус във файла.',
            'not_a_file' => 'Не е получен файл. Проверете дали връзката позволява сваляне без вход.',
        );
        if (!$reason && in_array($httpCode, array(404, 410))) $reason = 'transfer_unavailable';
        if ($httpCode == 429) $reason = 'rate_limited';

        return "|*{$service} – |" . ($messages[$reason] ?? 'Файлът не може да бъде свален. Проверете връзката за споделяне.');
    }


    /** При голям файл само началото е в паметта. Валидираме и записваме целия файл от диска. */
    private static function saveFile($bucketId, $name, $body, $path, &$err)
    {
        $buckets = cls::get('fileman_Buckets');
        if (!$buckets->isValid($err, $bucketId, $name, $path, $path === null ? strlen($body) : null)) {
            return null;
        }
        $bucket = fileman_Buckets::fetchField($bucketId, 'name');

        return $path === null ? fileman_Files::absorbStr($body, $bucket, $name) : fileman_Files::absorb($path, $bucket, $name);
    }


    private static function downloadDirect($rec, &$err)
    {
        // Определяне на името на файла
        // 1. От URL-to , ако има след интервал нещо друго
        // 2. От Хедърите
        // 3. От URL-то ако в него има стринг, приличащ на име на файл
        
        $opts = array('http' =>
            array(
                'method' => 'GET',
                'header' => array(
                    "User-Agent: Mozilla/5.0 (Windows NT 5.1; rv:14.0) Gecko/20100101 Firefox/14.0.1\r\n" .
                    "Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*\/*;q=0.8\r\n" .
                    "Accept-Language: bg,en-us;q=0.7,en;q=0.3\r\n" .
                    "DNT: 1\r\n" .
                    "Connection: close\r\n"
                ),
            ),
            'ssl' => array(
                'verify_peer' => false,
                'verify_peer_name' => false,
            )
        );

        $context = stream_context_create($opts);
        
        // Вземаме данните от посоченото URL
        $url = $rec->url ?? '';
        $data = false;
        if (trim($url) !== '') {
            $data = @file_get_contents($url, false, $context);

            if (!$data) {
                $data = @file_get_contents($url);
            }
        }
        
        $headers = array();
        $ext = null;
        $ct = null;
        $fileName = null;
        
        if ($data === false) {
            $err[] = 'Грешка при свалянето на файла.';
        } else {
            foreach ((array) ($http_response_header ?? array()) as $l) {
                $hArr = explode(':', $l, 2);
                if (isset($hArr[1])) {
                    $h = $headers[strtolower(trim($hArr[0]))] = trim($hArr[1]);
                    $hArr = explode(';', $h);
                    foreach ($hArr as $part) {
                        if (strpos($part, '=')) {
                            $pair = explode('=', $part, 2);
                            $headers[trim(strtolower($pair[0]))] = trim($pair[1], "\"\' \t");
                        }
                    }
                }
            }
            
            // Вземаме миме-типа от хедърите
            if (isset($headers['content-type'])) {
                $ct = $headers['content-type'];
                $ct = explode(';', $ct);
                $ct = $ct[0];
                if (strtolower($ct) != 'application/octet-stream') {
                    $exts = fileman_Mimes::getExtByMime($ct);
                    if (countR($exts)) {
                        foreach ($exts as $e) {
                            if (stripos($rec->url, '.' . $e)) {
                                $ext = $e;
                                break;
                            }
                        }
                        
                        // Вземаме нещо, което прилича на екстеншън от URL-то
                        if (!$ext) {
                            $ext = fileman_Files::getExt($rec->url, 4);
                        }
                        
                        // Вземаме дефолтния екстеншън от МИМЕ-типа
                        if (!$ext) {
                            $ext = $exts[0];
                        }
                    }
                }
            }
            
            $fileName = $rec->name ?? ($headers['filename'] ?? null);
            
            if (!$fileName && $ext) {
                $fPattern = "/[^\\?\\/*:;{}\\\\]+\\.{$ext}/i";
                
                preg_match($fPattern, $rec->url, $matches);
                
                $fileName = isset($matches[0]) ? decodeUrl($matches[0]) : null;
            }
            
            $location = $headers['location'] ?? $rec->url;
            
            // Ако URL-то завършва с нещо като име на файл, го вземаме
            if (!$fileName) {
                $fPattern = "/[=\/]([a-z0-9_\-]{0,40}\.([a-z]{2,4}))$/i";
                preg_match($fPattern, $location, $matches);
                if (isset($matches[1], $matches[2]) && !in_array(strtolower($matches[2]), array('php', 'asp', 'jsp'))) {
                    $fileName = $matches[1];
                }
            }
            
            if (!$fileName) {
                $urlArr = parse_url($rec->url);
                $fileName = isset($urlArr['host']) ? str_replace('.', '_', $urlArr['host']) : null;
            }
            
            if (!$fileName) {
                $fileName = str::getRand('********') . '_' . time();
            }
            
            if ($ct && $fileName) {
                $fileName = fileman_Mimes::addCorrectFileExt($fileName, $ct);
            }
            
            if (!empty($rec->bucketId)) {
                return self::saveFile($rec->bucketId, $fileName, $data, null, $err);
            }
        }
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function act_Dialog()
    {
        Request::setProtected('callback, bucketId, validUntil');

        set_time_limit(300);
        
        $form = cls::get('core_Form', array('name' => 'Download', 'method' => 'GET'));
        $form->FNC('bucketId', 'int', 'input=none,silent');
        $form->FNC('callback', 'varchar', 'input=none,silent');
        $form->FNC('validUntil', 'varchar', 'input=none,silent');
        $form->FNC('url', 'url(1200)', 'caption=URL,mandatory');
        $rec = $form->input('bucketId,callback,validUntil,url', true);

        if ($errMsg = fileman_Upload::checkLinkValidity($rec->validUntil ?? null)) {
            $form->setError('url', $errMsg);
        }

        if ($form->isSubmitted() && (empty($rec->bucketId) || !self::haveRightFor('add')
            || !fileman_Buckets::canAddFileToBucket($rec->bucketId))) {
            $form->setError('url', 'Нямате права за добавяне на файл.');
        }

        if ($form->isSubmitted()) {
            if (!defined('BGERP_GIT_BRANCH') || (BGERP_GIT_BRANCH != 'dev')) {
                // 'error' се попълва само при невалидно URL, а 'tld' - само при разпознат
                // домейн @see core_Url::parseUrl()
                $pArr = core_Url::parseUrl($form->rec->url);
                $scheme = $pArr['scheme'] ?? '';

                if (!empty($pArr['error'])) {
                    $form->setError('url', $pArr['error']);
                }
                
                if (empty($pArr['tld'])) {
                    $form->setError('url', 'Не е зададено коректно разширение на домейна');
                }
                
                if (!in_array($scheme, array('http', 'https', 'ftp', 'ftps'))) {
                    $form->setError('url', 'Неподдържан протокол:|* <b>' . $scheme . '</b>');
                }
                
                if (core_Url::isPrivate($form->rec->url)) {
                    $form->setError('url', 'Не може да се използва частна мрежа');
                }
            }
        }
        
        $add = null;
        if ($form->isSubmitted()) {
            $this->getFile($rec, $add);
        }
        
        $form->addAttr('url', array('style' => 'width:100%;'));
        
        $form->layout = new ET("
            <form style='margin:0px;' [#FORM_ATTR#] <!--ET_BEGIN ON_SUBMIT-->onSubmit=\"[#ON_SUBMIT#]\"<!--ET_END ON_SUBMIT-->>\n 
            <!--ET_BEGIN FORM_ERROR--><div class=\"formError\">[#FORM_ERROR#]</div><!--ET_END FORM_ERROR-->
            <!--ET_BEGIN FORM_WARNING--><div class=\"formWarning\">[#FORM_WARNING#]</div><!--ET_END FORM_WARNING-->

            [#SHARE_HINT#]
            <!--ET_BEGIN FORM_FIELDS--><div class=\"formFields\">[#FORM_FIELDS#]</div><!--ET_END FORM_FIELDS-->
            <p>[#FORM_TOOLBAR#]</p>
            <input name='Protected' type='hidden' value='[#Protected#]'/>
            </form>
        ");

        if (self::supportsShares()) {
            $services = implode(', ', array_unique(ai_utility_FileShare::HOSTS));
            $form->layout->replace(new ET("<p class='fm-share-hint'>[#1#] [#2#]</p>",
                tr('Директен линк към файл или публична връзка от||Direct file link or public link from'), $services), 'SHARE_HINT');
        } else {
            $form->layout->replace(tr('Линк към файла за вземане'), 'SHARE_HINT');
        }
        
        if ($add) {
            $form->layout->prepend($add);
        }
        
        $form->layout->replace(Request::get('Protected'), 'Protected');
        
        $form->toolbar = cls::get('core_Toolbar');
        $form->toolbar->addSbBtn('Вземи файла от това URL') ;
        
        $html = $form->renderHtml('url', $rec);
        
        
        $html = $this->renderDialog($html);
        
        return $html;
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function renderDialog_($tpl)
    {
        return $tpl;
    }
    
    
    /**
     * Изважда предполагаемото име на файл от хедъри-те,
     * които получава cUrl, с допустими редирект-и
     */
    public function extractFileName($headersArr, $url)
    {
        // Ако сървърът ни дава име на файл - вземаме него
        foreach ($headersArr as $h) {
            if ($h['Response Code'] == '200' && $h['Content-Disposition']) {
                $filename = str::cut($h['Content-Disposition'], 'filename=');
                
                if ($filename) {
                    $filename = str_replace('"', '', $filename);
                    break;
                }
            }
        }
        
        // Ако не сме намерили име на файл или той няма разширение
        // Определяме разширението на файла от Content-Type
        if (!strpos($filename, '.')) {
            $lastHeader = $headersArr[countR($headersArr)];
            $cType = $lastHeader['Content-Type'] ?? '';
            
            $Mime2ext = cls::get('fileman_Mime2ext');
            $ext = $Mime2ext->fetchField(array("#mime = '[#1#]'", $cType), 'ext');
            
            // Ако имаме име на файл, което само няма никакво разширение
            // добавяме така намереното разширение
            if ($filename && $ext) {
                $filename .= '.' . $ext;
            }
        }
        
        // Ако дотук сме намерили име на файл - връщаме го
        if ($filename) {
            
            return $filename;
        }
        
        // Търсим последователно в URL-тата име на файл
        // Даваме повече точки на този, който:
        // 1. има разширение, което съответства на намерения Content-Type
        // 2. има разширение, което не е в списъка на уеб-скриптовете
        //
        
        
        $urlArr = URL::parseUrl($url) ;
        $filename = basename($urlArr['path']);
        $bestScore = $this->getFilenameScore($filename, $ext);
        
        $i = 1;
        
        foreach ($headersArr as $h) {
            if ($h['Location']) {
                $urlArr = URL::parseUrl($h['Location']);
                $tempName = basename($urlArr['path']);
                $i++;
                $newScore = $this->getFilenameScore($filename, $ext) + $i++;
                
                if ($newScore > $bestScore) {
                    $filename = $tempName;
                    $bestScore = $newScore;
                }
            }
        }
        
        // Ако сме намерили име на файл от локацията
        if ($filename) {
            
            return $filename;
        }
        
        return $filename;
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function getFilenameScore($filename, $ext)
    {
        $scriptExt = array('html', 'htm', 'php', 'php2', 'php3', 'php4',
            'php5', 'phtml', 'pwml', 'inc', 'asp', 'aspx',
            'ascx', 'jsp', 'cfm', 'cfc', 'pl', 'cgi');
        
        $score = 0;
        
        $extPart = mb_substr($filename, mb_strrpos($filename, '.'));
        
        if (strtolower($extPart) == strtolower($ext)) {
            $score = 100;
        }
        
        if ($extPart && !in_array(strtolower($extPart), $scriptExt)) {
            $score = 10;
        }
    }
}
