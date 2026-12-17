<?php


/**
 * Клас 'doc_RichTextPlg' - Добавя функционалност за поставяне handle на документи в type_Richtext
 *
 *
 * @category  bgerp
 * @package   doc
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class doc_RichTextPlg extends core_Plugin
{
    /**
     * Шаблон за намиране на линкове към документи
     * # (от 1 до 3 букви)(от 1 до 10 цифри). Без да се прави разлика за малки и големи букви.
     * Шаблона трябва да не започва и/или да не завършва с буква и/или цифра
     *
     * @param begin    - Символа преди шаблона
     * @param dsSign    - Символа за документа
     * @param dsName  - Името на шаблона, с # отпред
     * @param name     - Името на шаблона, без # отпред
     * @param abbr     - Абревиатурата на шаблона
     * @param id       - id' то на шаблона
     */
    public static $pattern = "/(?'begin'[^a-z0-9а-я]|^){1}(?'dsName'(?'dsSign'\#)(?'name'(?'abbr'[a-z]{1,3})(?'id'[0-9]{1,10}))(?'endDs'(\!)?)){1}/iu";

    public static $patternWiki = "/\\[(\\[|&#91;)#([a-z]{1,3})([0-9]{1,10})\\|([^\]]+)\\]\\]/ui";

    public static $identPattern = "/(?'name'(?'abbr'[a-z]{1,3})(?'id'[0-9]{1,10})(?'endDs'(\!)?))/i";


    public static $identEnd = '!';


    /**
     * Шаблон за намиране на линкове към папки от вида #F<id>
     * `(?-i:F)` гарантира само главно F, въпреки /i
     *
     * @param begin    - Символа преди шаблона
     * @param dsSign   - Символа за документа (#)
     * @param id       - id' то на папката
     */
    public static $folderPattern = "/(?'begin'[^a-z0-9а-я]|^){1}(?'dsName'(?'dsSign'\#)(?-i:F)(?'id'[0-9]{1,10})){1}/iu";


    /**
     * Обработваме елементите линковете, които сочат към докъментната система
     */
    public function on_AfterCatchRichElements($mvc, &$html)
    {
        $this->mvc = $mvc;

        if (($mvc->params['hndToLink'] ?? null) != 'no') {

            // Папки от вида #F<id>
            $html = preg_replace_callback(self::$folderPattern, array($this, '_catchFolder'), $html);

            //Ако намери съвпадение на регулярния израз изпълнява функцията
            $html = preg_replace_callback(self::$patternWiki, array($this, '_catchWiki'), $html);
            $html = preg_replace_callback(self::$pattern, array($this, '_catchFile'), $html);
        }

        if (($mvc->params['nickToLink'] ?? null) != 'no') {
            // Прихваща всички никове в ричтекста
            $html = preg_replace_callback(rtac_Plugin::$pattern, array($this, '_catchNick'), $html);
        }
    }


    /**
     * Обработваме елементите линковете, които сочат към документната система
     */
    public function on_BeforeCatchRichElements($rt, &$html)
    {
        $html = self::truncateText($html, $rt);
    }


    /**
     * Прихваща връщането на чист ричтекст (напр. при експорт за ИИ).
     *
     * При експорт за ИИ ричтекста се връща както си е - с таговете и хендлърите,
     * без да се обръща в HTML. В този режим маркираме хендлърите на документи и
     * папки, до които потребителят няма достъп, за да не се опитва ИИ да ги
     * намира/обработва.
     *
     * @param type_Richtext $mvc
     * @param string        $value
     */
    public function on_AfterGetRichtextForAI($mvc, &$value)
    {
        if (!strlen($value)) {

            return;
        }

        if (($mvc->params['hndToLink'] ?? null) != 'no') {

            // Папки от вида #F<id> - първо, за да не ги хване doc шаблона
            $value = preg_replace_callback(self::$folderPattern, array($this, '_markNoAccessFolder'), $value);

            // Документи от вида #<abbr><id>
            $value = preg_replace_callback(self::$pattern, array($this, '_markNoAccessFile'), $value);
        }
    }


    /**
     * Маркира хендлър на документ, до който потребителят няма достъп
     *
     * Не прави линк - само добавя текст "(няма достъп)" след хендлъра, за да
     * сигнализира на ИИ, че не може да достъпи документа.
     *
     * @param array $match
     *
     * @return string
     */
    public function _markNoAccessFile($match)
    {
        // Ако не отговаря на реален документ - оставяме както си е
        if (!$doc = doc_Containers::getDocumentByHandle($match)) {

            return $match[0];
        }

        // Проверка за достъп до единичен изглед
        // core_master::getSingleUrlArray връща празен масив ако потребителя няма достъп
        $singleUrl = $doc->getSingleUrlArray();
        if (is_array($singleUrl) && !countR($singleUrl)) {

            // Няма достъп - добавяме маркер за ИИ
            return $match[0] . ' (' . tr('няма достъп до документа') . ')';
        }

        return $match[0];
    }


    /**
     * Маркира хендлър на папка, до която потребителят няма достъп
     *
     * Не прави линк - само добавя текст "(няма достъп)" след хендлъра, за да
     * сигнализира на ИИ, че не може да достъпи папката.
     *
     * @param array $match
     *
     * @return string
     */
    public function _markNoAccessFolder($match)
    {
        $folderId = $match['id'];

        // Ако няма такава папка - оставяме както си е
        if (!doc_Folders::fetch($folderId)) {

            return $match[0];
        }

        // Проверка за достъп
        if (!doc_Folders::haveRightFor('single', $folderId)) {

            // Няма достъп - добавяме маркер за ИИ
            return $match[0] . ' (' . tr('няма достъп до папката') . ')';
        }

        return $match[0];
    }


    /**
     * Съкращава дългите стрингове, като добавя линк за показване на още
     *
     * @param string $html
     *
     * @return string
     */
    protected static function truncateText($html, $rt)
    {
        // Във външната част и при принтиране да не сработва
        if (Mode::is('printing') || Mode::is('text', 'xhtml')) {

            return $html;
        }

        $hideLen = $rt->params['hideTextAfterLength'] ?? null;

        if (!$hideLen) {
            $conf = core_Packs::getConfig('doc');
            $hideLen = $conf->DOC_HIDE_TEXT_AFTER_LENGTH;
        }

        if (mb_strlen($html) <= $hideLen || strpos($html, '[/hide]') !== false) {

            return $html;
        }

        $cHtml = mb_strcut($html, $hideLen);

        // Да не се прекъсва цитата и други елементи по средата по средата
        foreach (array('bQuote', 'bQuestion', 'bWarn', 'bInfo', 'bTip', 'bOk', 'bError', 'code') as $eName) {
            $cHtmlBegin = mb_strcut($html, 0, $hideLen);
            $bQuoteOpen = mb_strrpos($cHtmlBegin, "[{$eName}");
            if ($bQuoteOpen !== false) {
                $bQuoteClose = mb_strrpos($cHtmlBegin, "[/{$eName}");
                if ($bQuoteOpen > $bQuoteClose) {

                    $hideLen = $bQuoteOpen;

                    $cHtml = mb_strcut($html, $hideLen);
                }
            }
        }

        $cHtmlArr = explode("\n", $cHtml, 2);

        // Ако в остатъка няма нов ред - няма къде да се скрие текста
        if (empty($cHtmlArr[1])) {

            return $html;
        }

        $bHtml = mb_strcut($html, 0, $hideLen);

        $cHtmlArr[1] = '[hide=' . tr('Вижте още') . ']' . $cHtmlArr[1] . '[/hide]';
        $cHtml = implode("\n", $cHtmlArr);

        $html = $bHtml . $cHtml;

        return $html;
    }


    /**
     * Заменяме линковете от система с абсолютни URL' та
     *
     * @param array $match - Масив с откритите резултати
     *
     * @return string $res - Ресурса, който ще се замества
     */
    public function _catchFile($match)
    {
        if (!$doc = doc_Containers::getDocumentByHandle($match)) {

            return $match[0];
        }

        // Проверяваме дали имаме достъп до някакъв еденичен изглед
        // core_master::getSingleUrlArray връща празен масив ако потребителя няма достъп
        $singleUrl = $doc->getSingleUrlArray();
        if (is_array($singleUrl) && !countR($singleUrl)) {

            // Ако масива е празен значи няма достъп потребителя да преглежда документа
            return $match[0];
        }

        // Абревиатурарата
        $abbr = ($doc->abbr) ? $doc->abbr : $match['abbr'];

        // Име на файла
        $docName = $match['dsSign'] . $abbr . $match['id'] . $match['endDs'];

        // Подаваме името на файла на документа, ако иска да го промени
        $doc->invoke('AfterGetDocNameInRichtext', array(&$docName, $match['id']));

        $mvc = $doc->instance;
        $docRec = $doc->rec();

        //Създаваме линк към документа
        $link = bgerp_L::getDocLink($docRec->containerId, doc_DocumentPlg::getMidPlace());

        //Уникален стринг
        $place = $this->mvc->getPlace();

        //Ако сме в текстов режим
        if (Mode::is('text', 'plain')) {
            //Добавяме линк към системата
            $this->mvc->_htmlBoard[$place] = "{$docName} ( {$link} )";
        } else {
            $attr = array();

            // Икона на линка
            $attr['ef_icon'] = $doc->getIcon($doc->that);

            // Атрибути на линка
            $attr['class'] = 'docLink';

//            $attr['rel'] = 'nofollow';

            // Ако изпращаме или принтираме документа
            if (Mode::is('text', 'xhtml') || Mode::is('printing')) {

                // Линка да се отваря на нова страница
                $attr['target'] = '_blank';
            } else {
                // Ако линка е в iframe да се отваря в родителския(главния) прозорец
                $attr['target'] = '_parent';
            }

            $href = ht::createLink($docName, $link, null, $attr);

            //Добавяме href атрибута в уникалния стинг, който ще се замести по - късно
            $this->mvc->_htmlBoard[$place] = $href->getContent();
        }

        //Стойността, която ще заместим в регулярния израз
        //Добавяме символите отркити от регулярниярния израз, за да не се развали текста
        $res = $match['begin'] . "[#{$place}#]";

        return  $res;
    }


    /**
     * Заменя хендлърите на папки #F<id> с линк към нишките на папката
     *
     * Аналог на _catchFile, но за папки. Очаква URL от вида:
     * doc_Threads/list/?folderId=<id>
     *
     * @param array $match - Масив с откритите резултати
     *
     * @return string $res - Ресурса, който ще се замества
     */
    public function _catchFolder($match)
    {
        $folderId = $match['id'];

        // Ако няма такава папка - оставяме текста както си е
        if (!$folderRec = doc_Folders::fetch($folderId)) {

            return $match[0];
        }

        // Проверка за права до нишките на папката
        if (!doc_Folders::haveRightFor('single', $folderId)) {

            return $match[0];
        }

        // Текст на хендлъра (по аналогия с документите - #F<id>)
        $folderName = $match['dsSign'] . 'F' . $folderId;

        // URL към списъка с нишки на папката -> doc_Threads/list/?folderId=...
        $url = array('doc_Threads', 'list', 'folderId' => $folderId);

        //Уникален стринг
        $place = $this->mvc->getPlace();

        //Ако сме в текстов режим
        if (Mode::is('text', 'plain')) {
            $link = toUrl($url, 'absolute');

            //Добавяме линк към системата
            $this->mvc->_htmlBoard[$place] = "{$folderName} ( {$link} )";
        } else {
            $attr = array();

            $iconStyle = 'background-image:url(' . doc_Folders::getIconImg($folderRec, true) . ');';

            // Икона на линка
            $attr['style'] = $iconStyle;

            // Атрибути на линка
            $attr['class'] = 'linkWithIcon';

            // Заглавието на папката за hover
            $attr['title'] = doc_Folders::getTitleById($folderId);

            // Ако изпращаме или принтираме документа
            if (Mode::is('text', 'xhtml') || Mode::is('printing')) {

                // Линка да се отваря на нова страница
                $attr['target'] = '_blank';
            } else {
                // Ако линка е в iframe да се отваря в родителския(главния) прозорец
                $attr['target'] = '_parent';
            }

            $href = ht::createLink($folderName, $url, null, $attr);

            //Добавяме href атрибута в уникалния стинг, който ще се замести по - късно
            $this->mvc->_htmlBoard[$place] = $href->getContent();
        }

        //Стойността, която ще заместим в регулярния израз
        //Добавяме символите отркити от регулярниярния израз, за да не се развали текста
        $res = $match['begin'] . "[#{$place}#]";

        return  $res;
    }


    /**
     * Заменяме линковете от система с абсолютни URL' та
     *
     * @param array $match - Масив с откритите резултати
     *
     * @return string $res - Ресурса, който ще се замества
     */
    public function _catchWiki($match)
    {
        $abbr = $match[2];
        $docId = $match[3];
        $docName = $match[4];

        if (!$doc = doc_Containers::getDocumentByHandle($abbr . $docId)) {

            return $match[0];
        }

        // Проверяваме дали имаме достъп до някакъв единичен изглед
        // core_master::getSingleUrlArray връща празен масив ако потребителя няма достъп
        $singleUrl = $doc->getSingleUrlArray();
        if (is_array($singleUrl) && !countR($singleUrl)) {

            // Ако масива е празен значи няма достъп потребителя да преглежда документа
            return $match[0];
        }

        // Подаваме името на файла на документа, ако иска да го промени
        $doc->invoke('AfterGetDocNameInRichtext', array(&$docName, $docId));

        $mvc = $doc->instance;
        $docRec = $doc->rec();

        //Създаваме линк към документа
        $link = bgerp_L::getDocLink($docRec->containerId, doc_DocumentPlg::getMidPlace());

        //Уникален стринг
        $place = $this->mvc->getPlace();

        //Ако сме в текстов режим
        if (Mode::is('text', 'plain')) {
            //Добавяме линк към системата
            $this->mvc->_htmlBoard[$place] = "{$docName} ( {$link} )";
        } else {
            $attr = array();

            // Икона на линка
            $attr['ef_icon'] = $doc->getIcon($doc->that);

            // Атрибути на линка
            $attr['class'] = 'docLink';

//            $attr['rel'] = 'nofollow';

            // Ако изпращаме или принтираме документа
            if (Mode::is('text', 'xhtml') || Mode::is('printing')) {

                // Линка да се отваря на нова страница
                $attr['target'] = '_blank';
            } else {
                // Ако линка е в iframe да се отваря в родителския(главния) прозорец
                $attr['target'] = '_parent';
            }

            if(!(Mode::is('text', 'xhtml') || Mode::is('printing') || Mode::is('pdf'))) {
                $editUrl = toUrl(array($mvc, 'Edit', $docId));
                $attr['ondblclick'] = "window.location = '{$editUrl}';";
            }
            $attr['onclick'] = "window.location = '{$link}';";
            $href = ht::createLink($docName, '#', null, $attr);

            //Добавяме href атрибута в уникалния стинг, който ще се замести по - късно
            $this->mvc->_htmlBoard[$place] = $href->getContent();
        }

        //Стойността, която ще заместим в регулярния израз
        //Добавяме символите отркити от регулярниярния израз, за да не се развали текста
        $res = "[#{$place}#]";

        return  $res;
    }

    /**
     * Парсира манипулатора
     *
     * @param string $handle
     *
     * @return array|NULL
     */
    public static function parseHandle($handle)
    {
        preg_match(self::$pattern, $handle, $matches);

        if (!$matches) {

            return ;
        }

        $resArr = array();
        $resArr['abbr'] = $matches['abbr'];
        $resArr['id'] = $matches['id'];

        return $resArr;
    }


    /**
     * Намира всички цитирания на хендъли на документи в текст
     *
     * @param string $rt - Стринг, в който ще търсим.
     *
     * @return array $docs - Масив с ключове - разпознатите хендъли и стойности - масиви от вида
     *               array(
     *               'name' => хендъл, също като ключа
     *               'mvc'  => мениджър на документа с този хендъл
     *               'rec'  => запис за документа с този хендъл
     *               )
     */
    public static function getAttachedDocs($rt)
    {
        $docs = array();

        //Ако сме открили нещо
        if (preg_match_all(self::$pattern, $rt, $matches, PREG_SET_ORDER)) {

            //Обхождаме всички намерени думи
            foreach ($matches as $match) {
                if (!$doc = doc_Containers::getDocumentByHandle($match)) {
                    continue;
                }

                // Проверяваме дали имаме достъп до някакъв еденичен изглед
                // core_master::getSingleUrlArray връща празен масив ако потребителя няма достъп
                $singleUrl = $doc->getSingleUrlArray();
                if (is_array($singleUrl) && !countR($singleUrl)) {

                    // Ако масива е празен значи няма достъп потребителя да преглежда документа
                    continue;
                }


                //Името на документа
                $name = $doc->getHandle();
                $mvc = $doc->getInstance();
                $rec = $doc->rec();

                $docs[$name] = compact('name', 'mvc', 'rec');
            }
        }

        return $docs;
    }


    /**
     * От името на файла намира класа и id' то на документа
     *
     * @param string $fileName - името на файла
     *
     * @return array|NULL - Информация за масива. $info['className'] - Името на класа. $info['id'] - id' то на документа
     */
    public static function getFileInfo($fileName)
    {
        // Ако не е подадено нищо
        if (!trim($fileName)) {

            return ;
        }

        // Регулярен израз за определяне на всички думи, които могат да са линкове към наши документи
        $matches = array();
        preg_match(self::$identPattern, $fileName, $matches);
        
        if (empty($matches['abbr'])) {
            
            return ;
        }

        // Преобразуваме абревиатурата от намерения стринг в главни букви
        $abbr = strtoupper($matches['abbr']);

        // Вземаме всички класове и техните абревиатури от документната система
        $abbrArr = doc_Containers::getAbbr();

        // Името на класа
        $className = $abbrArr[$abbr] ?? null;

        //id' то на класа
        $id = $matches['id'] ?? null;

        $rec = null;
        $handleInfo = array();

        // Вземаме записа от модела
        if ($id && $className) {

            // Името на класа
            $handleInfo['className'] = $className;

            // id' то на класа
            $handleInfo['id'] = $id;

            $handleInfo['endDs'] = $matches['endDs'] ?? null;

            $rec = $className::fetchByHandle($handleInfo);
        }

        // Провяряваме дали имаме права и дали има такъв запис
        if ($rec) {

            // Проверяваме дали имаме достъп до някакъв еденичен изглед
            // core_master::getSingleUrlArray връща празен масив ако потребителя няма достъп
            $singleUrl = $className::getSingleUrlArray($rec);
            if (is_array($singleUrl) && countR($singleUrl)) {

                return $handleInfo;
            }
        }
    }


    /**
     * Прихваща извикването на AfterCatchBQuote в type_RichText
     * Добавя дата и автор на цитата
     *
     * @param type_RichText $mvc
     * @param string        $quote
     * @param string        $hnd
     */
    public function on_AfterCatchBQuote($mvc, &$quote, $hnd)
    {
        if (!trim($hnd)) {

            return ;
        }

        // Вземаме информация за файла
        $fileInfo = static::getFileInfo($hnd);

        if (!$fileInfo) {

            return ;
        }

        // Вземаме инстанция на класа
        $class = cls::get($fileInfo['className']);

        $rec = $class->fetchByHandle($fileInfo);
        if (empty($rec)) {
            
            return ;
        }

        // Вземаме записа от контейнера на съответния документ
        $cRec = $class->getContainer($rec->id);

        if (!$cRec) {

            return ;
        }

        // Добавяме датата
        $date = dt::mysql2verbal($cRec->createdOn ?? '', dt::getDefaultDateFormat() . ' H:i', null, false);

        $author = '';

        // Ако има създател
        $userId = (int) ($cRec->createdBy ?? 0);
        if ($userId > 0) {
            $personId = (int) crm_Profiles::getPersonByUser($userId);
            $personName = $personId ? crm_Persons::fetchField($personId, 'name') : null;

            if ($personName && !Mode::is('forSearch')) {
                $lg = core_Lg::getCurrent();
                $name = core_UserTranslates::getUserTranslatedStr(crm_Persons::getClassId(), $personId, $lg, 'name', $personName);
                if ($name === null) {
                    $userName = core_Users::fetchField($userId, 'names');
                    $name = core_UserTranslates::getUserTranslatedStr(core_Users::getClassId(), $userId, $lg, 'names', $userName ?? '');
                }
                $author = cls::get('type_Varchar')->toVerbal($name ?? core_Lg::transliterate($personName));
            } else {
                $author = core_Users::getVerbal($userId, 'names');
            }
        } else {

            // Ако няма създател или е системата

            // Ако има клас и id на документ
            if ($class && $fileInfo['id']) {

                // Вземаме данните за документа
                $dRow = $class->getDocumentRow($fileInfo['id']);

                // Добавяме автора
                $author = $dRow->author ?? '';

                // Добавяме имейла, ако има такъв
                $authorEmail = $dRow->authorEmail ?? null;

                if ($authorEmail) {
                    $emailInst = cls::get('type_Email');

                    // Вземаме вербалния имейл
                    $author = $emailInst->toVerbal($authorEmail);
                }
            }
        }

        // Определяме данните за цитата
        $authorInfo = '';
        $isPlain = Mode::is('text', 'plain');
        if ($date) {
            $authorInfo = $date . ' ';
        }
        if ($author) {
            $authorInfo .= $isPlain ? $author : "&lt;{$author}&gt;";
        }

        // Ако има данни ги добавяме към цитата
        if ($authorInfo) {
            if (!$isPlain) {
                $authorInfo = "<span class='quote-title'>{$authorInfo}</span>";
            }
            $quote = $authorInfo . $quote;
        }
    }


    /**
     * Връща всички документи които са цитирани във всички richtext полета
     * на даден мениджър
     *
     * @param core_Mvc $mvc - мениджър
     * @param stdClass $rec - запис, за който проверяваме
     *
     * @return array - Масив с ключове - разпознатите хендъли и стойности - масиви от вида
     *               array(
     *               'name' => хендъл, също като ключа
     *               'mvc'  => мениджър на документа с този хендъл
     *               'rec'  => запис за документа с този хендъл
     *               )
     */
    public static function getDocsInRichtextFields(core_Mvc $mvc, $rec)
    {
        $all = '';

        if ($rec) {
            if (is_object($rec)) {
                $rec = $mvc->fetch($rec->id);
            } else {
                $rec = $mvc->fetchRec($rec);
            }

            $fields = $mvc->selectFields();

            foreach ($fields as $name => $fld) {
                if ($fld->type instanceof type_Richtext) {
                    if (($fld->type->params['hndToLink'] ?? null) == 'no') {
                        continue;
                    }
                    $all .= $rec->{$name};
                }
            }
        }

        // Намират се всички цитирания на документи в поле richtext
        return static::getAttachedDocs($all);
    }


    /**
     * Добавя бутон за качване на документ
     *
     * @param core_Mvc              $mvc
     * @param core_ObjectCollection $toolbarArr
     * @param array                 $attr
     */
    public function on_AfterGetToolbar($mvc, &$toolbarArr, &$attr)
    {
        // Ако има права за добавяне
        if (doc_Containers::haveRightFor('adddoc')) {

            // id
            $id = $attr['id'] ?? null;

            // Име на функцията и на прозореца
            $windowName = $callbackName = 'placeDoc_' . $id;

            // Ако е мобилен/тесем режим
            if (Mode::is('screenMode', 'narrow')) {

                // Парамтери към отварянето на прозореца
                $args = 'resizable=yes,scrollbars=yes,status=no,location=no,menubar=no,location=no';
            } else {
                $args = 'width=600,height=600,resizable=yes,scrollbars=yes,status=no,location=no,menubar=no,location=no';
            }

            // URL за добавяне на документи
            $url = doc_Containers::getUrLForAddDoc($callbackName);

            // JS фунцкията, която отваря прозореца
            $js = "openWindow('{$url}', '{$windowName}', '{$args}'); return false;";

            // Бутон за отвяряне на прозореца
            $documentUpload = new ET("<a class=rtbutton title='" . tr('Добавяне на документ/и от системата') . "' onclick=\"{$js}\">" . tr('Документ') . '</a>');


            // JS функцията
            $callback = "function {$callbackName}(docHnd) {
                var ta = get$('{$id}');
                rp(docHnd, ta, 1);
                
                return true;
            }";

            // Добавяме скрипта
            $documentUpload->appendOnce($callback, 'SCRIPTS');

            // Добавяне в групата за добавяне на документ
            $toolbarArr->add($documentUpload, 'filesAndDoc', 1000.020);
        }
    }


    /**
     * Прихваща никовете и създава линкове към сингъла на профилите
     *
     * @param array $match
     */
    public function _catchNick($match)
    {
        // Да не сработва в текстов режим
        if (Mode::is('text', 'plain') || Mode::is('text', 'xhtml')) {

            return $match[0];
        }

        // Вземаме id на записа от ника
        $nick = $match['nick'];
        $nick = strtolower($nick);
        $id = core_Users::fetchField(array("LOWER (#nick) = '[#1#]'", $nick));

        if (!$id) {

            return $match[0];
        }

        // Добавяме в борда
        $place = $this->mvc->getPlace();

        // За ника използваме и префикса от стринга
        $nick = $match['pre'] . type_Nick::normalize($match['nick']);

        $this->mvc->_htmlBoard[$place] = crm_Profiles::createLink($id, $nick);

        return "[#{$place}#]";
    }
}
