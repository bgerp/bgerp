<?php 

/**
 * Помощен клас за парсиране на
 *
 *
 * @category  bgerp
 * @package   email
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @see       https://github.com/bgerp/bgerp/issues/115
 */
class email_Mime extends core_BaseClass
{
    /**
     * Текстоватана имейл-а
     */
    public $textPart;


    /**
     * id на частта с първи HTML
     */
    protected $firstHtmlIndex;


    /**
     * id на частта с първи текст
     */
    protected $firstTextIndex;

    
    /**
     * Текстовата част на имйела, без да се взема в предвид HTML частта
     */
    public $justTextPart;
    
    
    /**
     * Рейтинг на текстовата част
     */
    public $bestTextRate = 0;
    
    
    /**
     * Индекса на най-подходящата текстова част
     */
    public $bestTextIndex;
    
    
    /**
     * Събджект на писмото
     */
    public $subject;
    
    
    /**
     * Имейлът от хедъра 'To'
     */
    public $toEmail;
    
    
    /**
     * Името на изпращача от хедъра 'From'
     */
    public $fromName;
    
    
    /**
     * Имейла на изпращача от хедъра 'From'
     */
    public $fromEmail;
    
    
    /**
     * Времето на изпращане на имейла
     */
    public $sendingTime;
    
    
    /**
     * Езика на имейл-а
     */
    public $lg;
    
    
    /**
     * IP адреса на изпращача
     */
    public $senderIp;
    
    
    /**
     * Масив с id => [данни за файл] - прикачени файлове
     * ->name
     * ->data
     * ->type
     * ->param
     */
    public $files = array();
    
    
    /**
     * id във fileman на файла с HTML частта на писмото
     */
    public $htmlFile;
    
    
    /**
     * Масив със съобщения за грешки по време на парсирането
     */
    public $errors = array();
    
    
    /**
     * Връща събджекта на писмото
     *
     * @param boolean $cleanMB - премахва емотиконуте в събджекта
     *
     * @returbn string
     */
    public function getSubject($cleanMB = false)
    {
        if (!isset($this->subject)) {
            $this->subject = $this->getHeader('Subject');
            $this->subject = str_replace(array("\n\t", "\n"), array('', ''), $this->subject);
        }

        $subject = $this->subject;

        if ($cleanMB) {
            $subject = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '_', $subject);
        }

        return $subject;
    }
    
    
    /**
     * Извлича адрес към когото е насочено писмото
     */
    public function getToEmail()
    {
        if (!isset($this->toEmail)) {
            $toHeader = $this->getHeader('To');
            $toParser = new email_Rfc822Addr();
            $parseTo = array();
            $toParser->ParseAddressList($toHeader, $parseTo);
            $toEmlArr = type_Email::extractEmails($parseTo[0]['address'] ?? '');
            $this->toEmail = $toEmlArr[0] ?? null;
        }
        
        return $this->toEmail;
    }
    
    
    /**
     * Връща името на изпращача
     */
    public function getFromName()
    {
        if (!isset($this->fromName)) {
            $this->parseFromEmail();
        }
        
        return $this->fromName;
    }
    
    
    /**
     * Връща името на изпращача
     */
    public function getFromEmail()
    {
        if (!isset($this->fromEmail)) {
            $this->parseFromEmail();
        }
        
        return $this->fromEmail;
    }
    
    
    /**
     * Извлича масив с два елемента: Името на изпращача и имейла му
     */
    private function parseFromEmail()
    {
        $fromHeader = $this->getHeader('From');
        $fromParser = new email_Rfc822Addr();
        $parseFrom = array();
        $fromParser->ParseAddressList($fromHeader, $parseFrom);

        $fromEmlStr = $fromName = '';
        foreach ((array)$parseFrom as $p) {
            if (!$fromEmlStr && !empty($p['address']) && type_Email::isValidEmail($p['address'])) {
                $fromEmlStr .= $p['address'] . ',';
            }

            $p['name'] = trim($p['name'] ?? '');
            $fromName .= $fromName ? ' ' : '';
            $fromName .= $p['name'] ? $p['name'] : '';
        }
        $fromEmlStr = trim($fromEmlStr, ',');

        $this->fromName = $fromName;
        $fromEmlArr = array();
        if (trim($fromEmlStr)) {
            $fromEmlArr = type_Email::extractEmails($fromEmlStr);
        }

        foreach ($fromEmlArr as &$fEmail) {
            $fEmail = type_Email::removeBadPart($fEmail);
        }

        if (empty($fromEmlArr)) {
            $fromEmlArr = type_Email::extractEmails($this->getHeader('Return-Path'));
            foreach ($fromEmlArr as &$email) {
                $email = type_Email::removeBadPart($email);
            }
        }

        // Писмо без адрес и в From, и в Return-Path
        $this->fromEmail = $fromEmlArr[0] ?? null;
    }
    
    
    /**
     * Определяне на датата на писмото, когато е изпратено
     */
    public function getSendingTime()
    {
        if (!isset($this->sendingTime)) {
            // Определяме датата на писмото
            $d = date_parse($this->getHeader('Date'));
            
            if (countR($d)) {
                $time = mktime($d['hour'], $d['minute'], $d['second'], $d['month'], $d['day'], $d['year']);

                if ($d['is_localtime']) {

                    // Фикс за времето
                    $zTime = $d['zone'] ?? null;

                    // Ако зоната е зададена като идентификатор (напр. "Europe/Sofia") - няма 'zone', а 'tz_id'
                    if (!isset($zTime)) {
                        $zTime = 0;
                        if (!empty($d['tz_id'])) {
                            try {
                                $tz = new DateTimeZone($d['tz_id']);
                                $zTime = $tz->getOffset(new DateTime('@' . $time));
                            } catch (Exception $e) {
                                $zTime = 0;
                            }
                        }
                        if (PHP_VERSION_ID < 70200) {
                            $zTime = -$zTime / 60;
                        }
                    }

                    // Ако е PHP под 7.2 - третираме като минути
                    if (PHP_VERSION_ID < 70200) {
                        $zTime *= 60;
                    } else {
                        $zTime *= -1;
                    }

                    $time = $time + $zTime + (date('O') / 100 * 60 * 60);
                }
                
                $this->sendingTime = dt::timestamp2Mysql($time);

                // Ако е в бъдеще - репортваме и записваме текущото време
                $now = dt::verbal2mysql();
                if ($now < $this->sendingTime) {
                    wp($d, $this->sendingTime, $time);
                    $this->sendingTime = $now;
                }
            }
        }
        
        return $this->sendingTime;
    }
    
    
    /**
     * Връща езика на който предполага, че е написан имейла
     */
    public function getLg()
    {
        if (!isset($this->lg)) {
            $defLg = '';
            $defLgArr = array();
            $hasCyrillic = preg_match('/\p{Cyrillic}/ui', (string) $this->textPart);
            
            if (defined('EF_DEFAULT_LANGUAGE')) {
                $defLg = EF_DEFAULT_LANGUAGE;
                
                // Без кирилица в текста предимството на кирилски език би надделяло над истинския (напр. италиански)
                if ($hasCyrillic || !in_array($defLg, array('bg', 'ru', 'md', 'sr'))) {
                    $defLgArr[$defLg] = 5;
                }
            }
            
            if ($defLg != 'en' && !$hasCyrillic) {
                $defLgArr['en'] = 3;
            }

            // Към приоритетите добавяме и стрингове от началото
            $priorityLen = 512;
            if (mb_strlen($this->textPart) > ($priorityLen * 1.5)) {
                $tPart = mb_substr($this->textPart, 0, $priorityLen);
                $dLang = i18n_Language::detect($tPart);
                if ($dLang) {
                    $defLgArr[$dLang] = ($defLgArr[$dLang] ?? 0) + 3;
                }
            }

            $this->lg = i18n_Language::detect($this->textPart, $defLgArr);
        }
        
        return $this->lg;
    }
    
    
    /**
     * Дали сървърът от който е изпратен имейла е публичен?
     */
    public function isFromPublicMailServer()
    {
        if (!isset($this->isFromPublicMailServer)) {
            $this->isFromPublicMailServer = drdata_Domains::isPublic($this->getFromEmail());
        }
        
        return $this->isFromPublicMailServer;
    }
    
    
    /**
     * Прави опит да намери IP адреса на изпращача
     */
    public function getSenderIp()
    {
        if (!isset($this->senderIp)) {
            $ip = trim($this->getHeader('X-Originating-IP', 1, -1), '[]');
            
            if (empty($ip) || (!type_Ip::isPublic($ip))) {
                $ip = trim($this->getHeader('X-Sender-IP', 1, -1), '[]');
            }
            
            if (empty($ip) || !type_Ip::isPublic($ip)) {
                $regExp = '/Received:.*\[((?:\d+\.){3}\d+)\]/';
                preg_match_all($regExp, $this->getHeadersStr(), $matches);
                
                if ($ipCnt = countR($matches[1])) {
                    for ($i = $ipCnt - 1; $i >= 0; $i--) {
                        if (type_Ip::isPublic($matches[1][$i])) {
                            if (strpos($matches[0][$i], '.google.com')) {
                                continue;
                            }
                            $ip = $matches[1][$i];
                            break;
                        }
                    }
                }
            }
            
            if (empty($ip) || !type_Ip::isPublic($ip)) {
                $regExp = '/Received:.*?((?:\d+\.){3}\d+)/';
                preg_match_all($regExp, $this->getHeadersStr(), $matches);
                
                if ($ipCnt = countR($matches[1])) {
                    for ($i = $ipCnt - 1; $i >= 0; $i--) {
                        if (strpos($matches[0][$i], '.google.com')) {
                            continue;
                        }
                        if (type_Ip::isPublic($matches[1][$i])) {
                            $ip = $matches[1][$i];
                            break;
                        }
                    }
                }
            }
            
            $this->senderIp = $ip;
        }
        
        return $this->senderIp;
    }
    
    
    /**
     * Изчислява коя е вероятната държава от където e изпратен имейл-а
     */
    public function getCountry()
    {
        $from = (string) $this->getFromEmail();
        $lg = $this->getLg();
        $ip = $this->getSenderIp();

        // Вземаме топ-левъл-домейна на имейл-а на изпращача - с точката, както е в drdata_Countries
        $tld = strtolower(substr($from, (int) strrpos($from, '.')));

        $countries = array();

        // Двубуквен код на държава, според домейна, на изпращача на имейл-а
        // .io, .co и подобните се ползват като общи домейни, не говорят за държава
        if (strlen($tld) == 3 && !in_array($tld, array('.ai', '.cc', '.co', '.io', '.me', '.tv'))) {
            if ($ccByEmail = strtolower((string) drdata_Countries::fetchField(array("#domain = '[#1#]'", $tld), 'letterCode2'))) {
                switch ($ccByEmail) {
                    case 'us':
                        $rate = 10;
                        break;
                    case 'gb':
                    case 'de':
                    case 'ru':
                        $rate = 20;
                        break;
                    default:
                    $rate = 40;
                }
                $countries[$ccByEmail] = ($countries[$ccByEmail] ?? 0) + $rate;
            }
        }

        // Двубуквен код на държава според $ip-то на изпращача; '??' - IP-то го няма в таблицата
        if ($ip) {
            $ccByIp = strtolower((string) drdata_ipToCountry::get($ip));
            if ($ccByIp && $ccByIp != '??') {
                switch ($ccByIp) {
                    case 'us':
                        $rate = 30;
                        break;
                    case 'gb':
                    case 'de':
                    case 'ru':
                        $rate = 40;
                        break;
                    default:
                    $rate = 60;
                }

                // При публична поща IP-то е на сървъра на доставчика, а не на подателя - езикът тежи повече
                if ($this->isFromPublicMailServer()) {
                    $rate = $rate / 3;
                }

                $countries[$ccByIp] = ($countries[$ccByIp] ?? 0) + $rate;
            }
        }

        // Според държавата където е локиран маил-сървъра на изпращача

        // Държавата на намерения език; кодовете, които не съвпадат с държавата (sv е Салвадор, sl - Сиера Леоне)
        if ($lg) {
            $lgCountries = array('cs' => 'cz', 'da' => 'dk', 'el' => 'gr', 'et' => 'ee', 'ja' => 'jp',
                'sl' => 'si', 'sq' => 'al', 'sr' => 'rs', 'sv' => 'se', 'zh' => 'cn');
            $ccByLg = $lgCountries[$lg] ?? $lg;
            $countries[$ccByLg] = ($countries[$ccByLg] ?? 0) + 30;
        }
        
        // Намираме страната с най-много събрани точки
        if (countR($countries)) {
            $firstCountry = strtoupper(arr::getMaxValueKey($countries));
            $countryId = drdata_Countries::fetchField("#letterCode2 = '{$firstCountry}'", 'id');
            
            return $countryId;
        }
    }
    
    
    /**
     * Изходния код на писмото
     */
    public function getData()
    {
        return $this->data;
    }
    
    
    /**
     * Връща манипулатора на eml файл, отговарящ на писмото
     */
    public function getEmlFile()
    {
        // Записваме текста на писмото, като [hash].eml файл
        $emlFileName = md5($this->getHeadersStr()) . '.eml';
        
        $fmId = $this->addFileToFileman($this->data, $emlFileName);
        
        return $fmId;
    }
    
    
    /**
     * Връща прикачените файлове
     *
     * @return array - Масив с всички прикачени файлове
     */
    public function getFiles()
    {
        $list = '';
        foreach ($this->files as  $fRec) {
            $list .= ($list ? '' : '|') . ($fRec->fmId ?? '') . '|';
        }
        
        return $list;
    }
    
    
    /**
     * Връща id на файла, в който е записана html часта
     */
    public function getHtmlFile()
    {
        return $this->htmlFile;
    }
    
    
    /**
     * Връща съдържанието на HTML часта, ако такава има
     */
    public function getHtml()
    {
        $html = null;
        if ($this->firstHtmlIndex) {
            $p = $this->parts[$this->firstHtmlIndex];
            
            $html = self::toUtf8($p->data, $p->charset, true);
        }
        
        return $html;
    }


    /**
     * Връща съдържанието на текстовата часта, ако такава има
     */
    public function getText()
    {
        $text = null;
        if ($this->firstTextIndex) {
            $p = $this->parts[$this->firstTextIndex];

            $text = self::toUtf8($p->data, $p->charset, true);
        }

        return $text;
    }

    /**
     * Връща текстовата част
     * Приоритетно в първата `html` част
     * Ако няма в първата текстова част
     * Ако няма - от textPart, която е най-добрата текстова част
     * Ако няма - justTextPart
     *
     * @return null|string
     */
    public function getTextPart()
    {
        $text = $this->getHtml();
        if (!$text) {
            $text = $this->getText();
        } else {
            $text = html2text_Converter::toRichText($text);
        }

        if (!$text) {
            $text = $this->textPart;
        }

        if (!$text) {
            $text = $this->justTextPart;
        }

        return $text;
    }
    
    
    /**
     * Записва във fileman всички файлове, които са извлечени при парсирането
     */
    public function saveFiles_()
    {
        foreach ($this->files as $id => &$fRec) {
            if (empty($fRec->fmId)) {
                $fRec->fmId = $this->addFileToFileman($fRec->data, $fRec->name);
            }
        }
        
        // Минаваме по всички текстови и HTML части да ги запишем като прикачени файлове
        // Пропускаме само тази PLAIN TEXT част, която е използване
        foreach ($this->parts as $index => $p) {
            if ($p->type == 'TEXT') {
                if (($index == $this->bestTextIndex) || empty($p->data)) {
                    continue;
                }
                
                // В HTML часта заместваме cid:... с линкве към файловете
                if ($p->subType == 'HTML') {
                    $p->data = $this->placeInlineFiles($p->data);
                }
                
                $fileName = $this->getFileName($index);
                
                $p->fileId = $this->addFile($p->data, $fileName, 'part', $p->subType);
                
                $FRecText = $this->files[$p->fileId];
                
                $FRecText->fmId = $this->addFileToFileman($FRecText->data, $FRecText->name);
                
                if ($index == $this->firstHtmlIndex) {
                    $this->htmlFile = $FRecText->fmId;
                }
            }
        }
    }
    
    
    /**
     * Добавя файл в списъка на прикачените файлове
     */
    public function addFile($data, $name, $type = null, $param = null)
    {
        $rec = (object) array(
            'name' => $name,
            'data' => $data,
            'type' => $type,
            'param' => $param);
        $id = countR($this->files) + 1;
        $this->files[$id] = $rec;
        
        return $id;
    }
    
    
    /**
     * Вкарва прикрепените файлове във Fileman
     *
     * @return int - манипулатора на файла
     */
    public function addFileToFileman($data, $name)
    {
        $fh = fileman::absorbStr($data, 'Email', $name);
        
        $id = fileman::fetchByFh($fh, 'id');
        
        return $id;
    }
    
    
    /**
     * Замества cid' овете в html частта с линкове от системата
     */
    public function placeInlineFiles($html)
    {
        if (countR($this->files)) {
            foreach ($this->files as $fRec) {
                if ($fRec->type != 'inline') {
                    continue;
                }
                
                $cid = $fRec->param;
                
                $patterns = array("cid:{$cid}" => '', "\"cid:{$cid}\"" => '"', "'cid:{$cid}'" => "'");
                
                $Download = cls::get('fileman_Download');
                
                foreach ($patterns as $ptr => $q) {
                    if (stripos($html, $ptr) !== false) {
                        $fh = fileman_Files::fetchField($fRec->fmId, 'fileHnd');
                        $fileUrl = toUrl(array('fileman_Download', 'Download', 'fh' => $fh));
                        $html = str_ireplace($ptr, "{$q}{$fileUrl}{$q}", $html);
                    }
                }
            }
        }
        
        return $html;
    }
    
    
    /***********************************************************************************
     *                                                                                 *
     *  ФУНКЦИИ  ЗА РАБОТА С ХЕДЪРИ                                                    *
     *                                                                                 *
     ***********************************************************************************/
    
    /**
     * Връща масив с парсирани хедъри на миме-съобщение
     */
    public static function parseHeaders($headersStr)
    {
        $headersArr = array();
        $index = null;
        $headers = str_replace("\n\r", "\n", $headersStr ?? '');
        $headers = str_replace("\r\n", "\n", $headers);
        $headers = str_replace("\r", "\n", $headers);
        $headers = trim($headers);     //
        $headers = explode("\n", $headers);
        
        // парсира масив с хедъри на имейл
        foreach ($headers as $h) {
            if (substr($h, 0, 1) != "\t" && substr($h, 0, 1) != ' ') {
                $pos = strpos($h, ':');
                if ($pos === false || $pos === 0) {
                    $index = null;
                    continue;
                }
                $index = strtolower(substr($h, 0, $pos));
                $headersArr[$index][] = trim(substr($h, $pos + 1));
            } elseif (isset($index)) {
                $current = countR($headersArr[$index]) - 1;
                $headersArr[$index][$current] .= "\n" . $h;
            }
        }
        
        return $headersArr;
    }
    
    
    /**
     * Връща хедърната част на писмото като текст
     */
    public function getHeadersStr($partIndex = 1)
    {
        return $this->parts[$partIndex]->headersStr;
    }
    
    
    /**
     * Връща указания хедър.
     * Ако се очаква повече от един хедър с това име, то:
     *
     * - ако $id е положително -се записа с индекс $id
     *
     * - ако $id e отрицателно - връща се хедър-а с номер $id, като броенето започва отзад на пред.
     * при $id == -1 се връща последния срещнат хедър с указаното име
     *
     * - ако $id == 0 се връща първият срещнат хедър с това име. Тази стойност за $id се приема по
     * подразбиране и може да не се цитира, ако се очаква с посоченото име да има само един хедър
     *
     * - ако $id == '*'конкатенация между всички записи за дадения хедър
     * разделени с интервал
     */
    public function getHeader($name, $part = 1, $headerIndex = 0, $decode = true)
    {
        // Писмо без разпознати части или хедъри
        $headersArr = array();
        if (is_object($part)) {
            $headersArr = $part->headersArr ?? array();
        } else {
            
            //Ако искаме всички части
            if ($part == '*') {
                foreach (($this->parts ?? array()) as $tPart) {
                    foreach (($tPart->headersArr ?? array()) as $key => $type) {
                        foreach ($type as $id => $val) {
                            
                            //Масив с всички хедъри
                            $headersArr[$key][$id] = $val;
                        }
                    }
                }
            } else {
                
                //Ако искаме точно определена част
                $headersArr = $this->parts[$part]->headersArr ?? array();
            }
        }
        
        return static::getHeadersFromArr($headersArr, $name, $headerIndex, $decode, $this->parts[1]->charset ?? null);
    }
    
    
    /**
     * Връща даден хедът от масив
     *
     * @param array  $headersArr  - Масив с хедърите
     * @param string $name        - Името на хедъра
     * @param mixed  $headerIndex - Число или * - Указва, кои да се извлекат
     * @param bool   $decode      - Дали да се декодира хедъра
     *
     * @retun string $res - Съдържанието на хедъра
     */
    public static function getHeadersFromArr($headersArr, $name, $headerIndex = 0, $decode = true, $charset = null)
    {
        $name = strtolower($name);
        $res = null;
        
        if ($headerIndex == '*') {
            if (!empty($headersArr[$name]) && is_array($headersArr[$name])) {
                $res = implode(' ', $headersArr[$name]);
            }
        } else {
            if ($headerIndex < 0) {
                $headerIndex = countR($headersArr[$name] ?? []) + $headerIndex;
            }

            expect(is_int($headerIndex));

            $res = ($headersArr[$name] ?? [])[$headerIndex] ?? null;
        }

        if ($decode) {
            $res = static::decodeHeader($res, $charset);
        }
        
        return $res;
    }
    
    
    /**
     * Екстрактва информационните части на всеки хедър
     */
    public function extractHeader(&$part, $headerName, $autoAttributes = array())
    {
        $header = $this->getHeader($headerName, $part);
        
        $hParts = explode(';', $header);
        $res = array();

        foreach ($hParts as $p) {
            if (!trim($p)) {
                continue;
            }
            $p2 = explode('=', $p, 2);
            
            if (countR($p2) == 1) {
                $res[] = $p;
            } else {
                $key = strtolower(trim($p2[0]));
                $value = trim($p2[1], "\"' ");
                $res[$key] = $value;
                
                if (in_array($key, $autoAttributes)) {
                    $part->{$key} = $value;
                }
            }
        }
        
        return $res;
    }


    /**
     * Рекурсивна функция, която съединява съседни стрингове с еднакви енкодинзи
     *
     * @param $imapDecodeArr
     *
     * @return array
     */
    protected static function fixDocedeArr($imapDecodeArr)
    {
        if (!$imapDecodeArr) {

            return $imapDecodeArr;
        }

        $aCnt = countR($imapDecodeArr);

        if ($aCnt <= 1) {

            return $imapDecodeArr;
        }

        $imapDecodeArr = array_values($imapDecodeArr);

        foreach ($imapDecodeArr as $id => $header) {
            if(isset($imapDecodeArr[$id-1]) && $imapDecodeArr[$id-1]->charset == $header->charset) {
                $imapDecodeArr[$id-1]->text .= $header->text;
                unset($imapDecodeArr[$id]);
            }
        }

        if (countR($imapDecodeArr) == $aCnt) {

            return $imapDecodeArr;
        }

        return self::fixDocedeArr($imapDecodeArr);
    }

    
    /**
     * Действителната кодировка, когато обявената в писмото е сигурно грешна; иначе - обявената
     *
     * @param string      $text
     * @param string|null $charset
     *
     * @return string|null
     */
    public static function getRealCharset($text, $charset)
    {
        $canonical = i18n_Charset::getCanonical($charset);
        // В многобайтовите азиатски кодировки кратък текст може случайно да е и валиден UTF-8
        if (!$canonical || i18n_Charset::is7Bit($text) || !preg_match('/^(US-ASCII|ISO-8859-|CP125|KOI8|CP866|MIK|MAC)/', $canonical)) {

            return $charset;
        }
        if (preg_match('//u', $text)) {

            return 'UTF-8';
        }

        // Като в браузърите: 0x80-0x9F в ISO-8859-1 са невидими, а в CP1252 са „€“, „–“, „’“
        return ($canonical == 'ISO-8859-1' && preg_match('/[\x80-\x9F]/', $text)) ? 'CP1252' : $charset;
    }


    /**
     * Текст от писмото в UTF-8. Правилният UTF-8 остава непроменен и под чужд етикет
     *
     * @param string      $text
     * @param string|null $charset Обявената кодировка
     * @param bool        $isHtml
     *
     * @return string
     */
    public static function toUtf8($text, $charset = null, $isHtml = false)
    {
        $text = $text ?? '';
        $realCharset = self::getRealCharset($text, $charset);
        if ($realCharset !== 'UTF-8' || $realCharset === $charset) {

            return i18n_Charset::convertToUtf8($text, $realCharset, $isHtml);
        }

        // Двойно кодираната кирилица също е валиден UTF-8, но трябва да се поправи
        $detected = i18n_Charset::detect($text, array(), $isHtml);
        if (in_array($detected, array('ISO-8859-1|CP1251', 'CP819|866', 'CP1251_REP_UTF8', 'CP1252_REP_UTF8', 'ISO-8859-1_REP_UTF8'), true)) {
            $text = i18n_Charset::iconv($text, $detected, 'UTF-8//IGNORE');
        }

        return $text;
    }


    /**
     * Декодира стойност на MIME хедър; липсваща стойност се обработва като празен низ.
     *
     * @param string|null $val     Стойност на хедъра
     * @param string|null $charset Кодировка при липса на такава в хедъра
     *
     * @return string
     */
    public static function decodeHeader($val, $charset = null)
    {
        $val = $val ?? '';
        // Ако стойността на хедъра е 7-битова, той може да е кодиран
        if (i18n_Charset::is7Bit($val) || (strpos($val, '=?') !== false)) {
            $imapDecodeArr = @imap_mime_header_decode($val);
            $decoded = '';

            if (is_array($imapDecodeArr) && countR($imapDecodeArr) > 0) {
                $imapDecodeArr = self::fixDocedeArr($imapDecodeArr);
                foreach ($imapDecodeArr as $header) {
                    if(isset($header->charset) && $header->charset != '' && $header->charset != 'default') {
                        $decoded .= @iconv(self::getRealCharset($header->text, $header->charset), 'utf-8', $header->text);
                    } else {
                        $decoded .= self::toUtf8($header->text, $charset);
                    }
                }
            } else {
                $decoded = self::toUtf8($val, $charset);
            }
        } else {
            $decoded = self::toUtf8($val, $charset);
        }

        return $decoded;
    }
    
    
    /**
     * Парсира цяло MIME съобщение
     */
    public function parseAll($data, $index = 1)
    {
        // Ако не е записано, зачистваме цялото съдържание на писмото
        if (empty($this->data)) {
            $this->data = $data;
        }
        
        $bestPos = strlen($data);
        $nl = null;

        foreach (array("\r\n", "\r", "\n") as $c) {
            $headerDelim = $c . $c;
            $pos = strpos($data, $headerDelim);
            if ($pos > 0 && $pos < $bestPos) {
                $bestPos = $pos;
                $nl = $c;
            }
        }

        $headerStr = '';
        $headerDelim = "\n\r";
        if ($nl != $headerDelim) {
            $headerStrArr = explode($headerDelim, $data, 2);
            if (countR($headerStrArr) > 1) {
                $headerStr = trim($headerStrArr[0]);
                $data = trim($headerStrArr[1]);
            }
        }

        if (!$headerStr) {

            // Отделяме хедърите
            $headerStr = mb_strcut($data, 0, $bestPos);

            // Отделяме данните
            $data = mb_strcut($data,$bestPos);
        }

        $p = &$this->parts[$index];
        
        if (!is_object($p)) {
            $p = new stdClass();
        }
        
        // Записваме хедъри-те на тази част като стринг
        $p->headersStr = $headerStr;
        
        // Записваме хедъри-те на тази част като масив (за по-лесно търсене)
        // Масивът е двумерен, защото един хедър може (макар и рядко)
        // да се среща няколко пъти
        $p->headersArr = $this->parseHeaders($headerStr);
        
        // Парсираме хедър-а 'Content-Type'
        $ctParts = $this->extractHeader($p, 'Content-Type', array('boundary', 'charset', 'name'));
        
        list($p->type, $p->subType) = explode('/', strtoupper($ctParts[0] ?? ''), 2) + ['', ''];
        
        $p->type = trim($p->type);
        $p->subType = trim($p->subType);
        
        $knownTypes = array('MULTIPART', 'TEXT', 'MESSAGE', 'APPLICATION', 'AUDIO', 'IMAGE', 'VIDEO', 'MODEL', 'X-UNKNOWN');
        
        // Ако типа не е от познатите типове, търсим ги като стринг в хедър-а 'Content-Type'
        // Ако някой познат тип се среща в хедър-а, то приемаме, че той е търсения тип
        if (!in_array($p->type, $knownTypes)) {
            $ct = $this->getHeader('Content-Type', $p);
            
            foreach ($knownTypes as $t) {
                if (stripos($ct, $t)) {
                    $p->type = $t;
                    break;
                }
            }
        }
        
        // Ако по никакъв начин не сме успели да определим типа, приемаме че е 'TEXT'
        if (empty($p->type)) {
            if (empty($p->name)) {
                $p->type = 'TEXT';
            } else {
                $p->type = 'X-UNKNOWN';
            }
        }
        
        $knownSubTypes = array('PLAIN', 'HTML');
        
        // Ако под-типа не е от познатите под-типове, търсим ги като стринг в хедър-а 'Content-Type'
        // Ако някой познат под-тип се среща в хедър-а, то приемаме, че той е търсения под-тип
        if (!in_array($p->subType, $knownSubTypes)) {
            $ct = $this->getHeader('Content-Type', $p);
            
            foreach ($knownSubTypes as $t) {
                if (stripos($ct, $t)) {
                    $p->subType = $t;
                    break;
                }
            }
        }
        
        $p->charset = i18n_Charset::getCanonical($p->charset ?? null);
        
        // Парсираме хедър-а 'Content-Transfer-Encoding'
        $cte = $this->extractHeader($p, 'Content-Transfer-Encoding');
        
        if (!empty($cte[0])) {
            $p->encoding = i18n_Encoding::getCanonical($cte[0]);
        }
        
        // Парсираме хедър-а 'Content-Disposition'
        $cd = $this->extractHeader($p, 'Content-Disposition', array('filename'));
        
        // Парсираме хедър-а 'Content-ID'
        $cid = $this->getHeader('Content-ID', $p);
        
        if (!empty($cd[0])) {
            $p->attachment = $cd[0];
        } else {
            
            // Ако е изпуснат Content-Disposition, но има Content-ID, отбелязваме файла, като inline
            if ($cid) {
                $p->attachment = 'inline';
            }
        }
        
        // Ако частта е съставна, рекурсивно изваждаме частите и
        if (($p->type == 'MULTIPART') && $p->boundary) {
            $data = explode('--' . $p->boundary, $data);
            
            $cntParts = countR($data);
            
            if ($cntParts == 2) {
                $this->errors[] = "Само едно  boundary в MULTIPART частта ({$cntParts})";
                
                if (strlen($data[0]) > strlen($data[1])) {
                    unset($data[1]);
                } else {
                    unset($data[0]);
                }
            }
            
            if ($cntParts == 1) {
                $this->errors[] = "Няма нито едно boundary в MULTIPART частта ({$cntParts})";
            }
            
            if ($cntParts >= 3) {
                if (strlen($data[0]) > 255) {
                    $this->errors[] = 'Твърде много текст преди първата MULTIPART част';
                } else {
                    unset($data[0]);
                }
                
                if (strlen($data[$cntParts - 1]) > 255) {
                    $this->errors[] = 'Твърде много текст след последната MULTIPART част';
                } else {
                    unset($data[$cntParts - 1]);
                }
            }
            
            for ($i = 0; $i < $cntParts; $i++) {
                if (!empty($data[$i])) {
                    $this->parseAll(ltrim($data[$i], $nl), $index . '.' . $i);
                }
            }
            
            // Ако частта не е съставна, декодираме, конвертираме към UTF-8 и
            // евентуално записваме прикачения файл
        } else {
            $data2 = false;
            
            // Декодиране
            switch ($p->encoding ?? null) {
                case 'BASE64':
                    $data2 = imap_base64($data);
                    break;
                case 'QUOTED-PRINTABLE':
                    $data2 = imap_qprint($data);
                    break;
                case '8BIT':
                case '7BIT':
                default:
            }
            if ($data2 !== false) {
                $data = $data2;
            }
            
            // Ако часта e текстова и не е атачмънт, то по подразбиране, този текст е PLAIN
            if (($p->attachment ?? null) != 'attachment' && ($p->type ?? null) == 'TEXT' && !trim($p->subType ?? '')) {
                $p->subType = 'PLAIN';
            }
            
            // Конвертиране към UTF-8
            if (($p->type ?? null) == 'TEXT' && (($p->subType ?? null) == 'PLAIN' || ($p->subType ?? null) == 'HTML') && (($p->attachment ?? null) != 'attachment')) {
                $text = self::toUtf8($data, $p->charset ?? null, ($p->subType ?? null) == 'HTML');
                
                // Текстовата част, без да се гледа HTML частта
                if ($p->subType == 'PLAIN') {
                    $this->justTextPart = $text;
                }
                
                // Ако часта е HTML - конвертираме я до текст
                if ($p->subType == 'HTML') {
                    $text = html2text_Converter::toRichText($text);
                }
                
                $textRate = $this->getTextRate($text);
                
                // Отдаваме предпочитания на плейн-частта, ако идва от bgERP
                if ($p->subType == 'PLAIN') {
                    if ($this->getHeader('X-Bgerp-Hash')) {
                        $textRate = $textRate * 4;
                    } else {
                        $textRate = $textRate * 0.8;
                    }
                    
                    // Ако обаче, текст частта съдържа значително количество HTML елементи,
                    // ние не я предпочитаме
                    $k = (mb_strlen(strip_tags($text)) + 1) / (mb_strlen($text) + 1);
                    $textRate = $textRate * $k * $k;
                }
                
                // Ако нямаме никакъв текст или картинки в тази текстова част, не записваме данните
                if (($textRate < 1) && (stripos($data, '<img ') === false)) {
                    
                    return;
                }
                
                if ($p->subType == 'HTML') {
                    $p->data = $data;
                } else {
                    $p->data = $text;
                }
                
                // Ако е прикачен файл, намаляме рейтинга
                if ($p->attachment ?? null) {
                    $textRate = $textRate * 0.5;
                }
                
                if ($textRate > (1.05 * $this->bestTextRate)) {
                    // Записваме данните
                    $this->textPart = $text;
                    
                    // Премахваме излишните празни линии
                    $this->textPart = type_Richtext::removeEmptyLines($this->textPart, 2);
                    
                    if ($p->subType != 'HTML') {
                        $this->bestTextIndex = $index;
                    }
                    
                    $this->bestTextRate = $textRate;
//                    $this->charset = i18n_Charset::getCanonical($p->charset);
//                    $this->detectedCharset = i18n_Charset::detect($data, $p->charset, $p->subType == 'HTML');
                }
                
                if ($p->subType == 'HTML' && (!$this->firstHtmlIndex) && ($textRate > 1 || (stripos($data, '<img ') === false))) {
                    $this->firstHtmlIndex = $index;
                }

                if (($p->subType == 'PLAIN') && (!$this->firstTextIndex) && ($textRate > 1)) {
                    $this->firstTextIndex = $index;
                }
            } else {
                
                // Ако частта представлява атачнат файл, определяме името му и разширението му
                $fileName = $this->getFileName($index, $data);
                
                $cid = trim($cid, '<>');
                
                $p->filemanId = $this->addFile($data, $fileName, 'inline', $cid);
            }
        }
    }
    
    
    /**
     * Връща рейтинга на текст
     * Колкото е по-голям рейтинга, толкова текста е по-съдържателен
     */
    public static function getTextRate($text)
    {
        $textRate = 0;
        $text = str_replace('&nbsp;', ' ', $text);
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        
        if (trim($text, " \n\r\t" . chr(194) . chr(160))) {
            ++$textRate;
            $notWords = preg_replace('/(\pL{2,})/iu', '', $text);
            $textRate += mb_strlen($text) - mb_strlen($notWords);
        }
        
        return $textRate;
    }
    
    
    /**
     * Връща най-доброто име за прикачен файл съответстващ на прикачената част
     */
    private function getFileName($partIndex, $data = null)
    {
        $p = $this->parts[$partIndex];
        
        $fileName = $p->filename ?? $p->name ?? null;
        
        // Ако липсва файл, името му е производно на хеша на съдържанието му
        if (!$fileName) {
            $partIndexName = str_replace('.', '-', $partIndex);
            $fileName = $partIndexName . '_' . substr(md5($data ?? $p->data ?? ''), 0, 6);
        }
        
        // Ако липсва файлово разширение се опитваме да го определим от 'Content-Type'
        if (!fileman_Files::getExt($fileName)) {
            $ctParts = $this->extractHeader($partIndex, 'Content-Type');
            $mimeT = strtolower($ctParts[0] ?? '');
            $fileName = fileman_mimes::addCorrectFileExt($fileName, $mimeT);
        }
        
        return $fileName;
    }
    
    
    //---------------------------------------------------------------------------------------------------------------------------------------
    
    
    /**
     * Взема хедърите от манипулатора на eml файл
     *
     * @param fileman_Files $emlFileHnd   - Манипулатора на eml файла
     * @param bool          $parseHeaders - Дали да се парсират в масив откритите хедъри
     *
     * @return array $headersArr - Масив с хедърите
     *               string $headersArr['string'] - Стринг с хедърите
     *               array $headersArr['array'] - Масив с парсираните хедърите /Ако е зададено/
     */
    public function getHeadersFromEmlFile($emlFileHnd, $parseHeaders = false)
    {
        // Ако хедърите не са били извлечени
        if (!($headersStr = $this->getHeadersStr())) {
            
            // Вземаме съдържанието на eml файла
            $emlFileContent = fileman_Files::getContent($emlFileHnd);
            
            // Парсираме съдържанието
            $this->parseAll($emlFileContent);
            
            // Стринг с хедърите
            $headersStr = $this->getHeadersStr();
        }
        
        // Добавяме в масива
        $headersArr['string'] = $headersStr;
        
        // Ако е зададено да се парсират хедърите
        if ($parseHeaders) {
            
            // Добавяме в масива парсираните хедъри
            $headersArr['array'] = $this->parseHeaders($headersStr);
        }
        
        return $headersArr;
    }
    
    
    /**
     * Връща текстовата част на EML файла /Без да взема в предвид HTML частта/
     *
     * @return string - Текстова част на имейла
     */
    public function getJustTextPart()
    {
        return $this->justTextPart;
    }
    
    
    /**
     * Екстрактва имейлите и връща само имейл частта на масива
     *
     * @param string $str  - Стринг с имейлите
     * @param bool   $uniq - Дали да е уникален имейла
     *
     * @return string $res - Резултата
     */
    public static function getAllEmailsFromStr($str, $uniq = false)
    {
        $res = '';
        // Инстанция на класа
        $toParser = new email_Rfc822Addr();
        
        // Масив в който ще парсираме
        $parseToArr = array();
        
        // Парсираме
        $toParser->ParseAddressList($str, $parseToArr);
        
        // Обхождаме масива
        foreach ((array) $parseToArr as $key => $dummy) {
            
            // Извличаме само имейлите
            $emlArr = type_Email::extractEmails($parseToArr[$key]['address'] ?? '');
            
            // Преобразуваме в стринг
            $implode = implode(', ', $emlArr);
            
            if (!strlen($implode)) {
                continue;
            }
            
            // Добавяме към полето
            $res .= ($res) ? ', '. $implode : $implode;
        }
        
        // Ако имейла трябва да е уникален
        if ($uniq) {
            
            // Разделяме стринга в масив
            $resExplode = explode(', ', $res);
            
            // Махаме повтарящите се записи
            $uniqArr = array_unique($resExplode);
            
            // Обръщаме в стринг
            $res = implode(', ', $uniqArr);
        }
        
        return $res;
    }
    
    
    /**
     * Преобразува списък от имейли, както се срещат в хедърите, във врбална стойност
     */
    public static function emailListToVerbal($list)
    {
        $res = '';
        if (countR($list)) {
            foreach ($list as $item) {
                $address = $item['address'] ?? null;
                
                if ($address) {
                    if (!empty($item['isExternal'])) {
                        $inst = cls::get('type_Email');
                        $address = $inst->toVerbal($address);
                    } else {
                        $address = type_Email::escape($address);
                        
                        if (!empty($item['isWrong'])) {
                            $address = "<span style='border-bottom: 1px solid red;'>" . $address . '</span>';
                        }
                    }
                    
                    $res .= '<span>' . $address;
                    if (!empty($item['name'])) {
                        $res .= ' (' . $item['name'] . ')';
                    }
                    $res .= '</span>, ';
                }
            }
            $res = rtrim($res, ', ');
        }
        
        return $res;
    }
    
    
    /**
     * Връща вербално представяне на хедърите на съобщението
     *
     * @param bool $decode
     * @param bool $escape
     *
     * @return string
     */
    public function getHeadersVerbal($decode = true, $escape = true)
    {
        $headers = $this->getHeadersStr();
        $headers = $this->parseHeaders($headers);
        $res = '';
        if (is_array($headers)) {
            $me = cls::get(get_called_class());
            foreach ($headers as $h => $c) {
                if ($h == 'subject') {
                    $s = true;
                }
                
                $a = implode('; ', $c);
                $h = str_replace(' ', '-', ucwords(str_replace('-', ' ', $h)));
                
                if ($decode) {
                    $a = $me->decodeHeader($a);
                }
                
                if ($escape) {
                    $a = type_Varchar::escape($a);
                }
                
                $res .= "<div><b>{$h}</b>: {$a}</div>";
            }
        }
        
        return $res;
    }
}
