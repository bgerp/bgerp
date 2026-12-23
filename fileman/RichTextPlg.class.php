<?php


/**
 * Клас 'fileman_RichTextPlg' - Добавя функционалност за поставяне на файлове в type_Richtext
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
 */
class fileman_RichTextPlg extends core_Plugin
{
    /**
     * Регулярен израз за намиране на файлове в richText
     */
    public static $pattern = "/\[file=(?'fileHnd'[a-z0-9]{4,32})\](?'fileName'.*?)\[\/file\]/is";


    // Цитатът може да сочи конкретна версия. Индексът на прикачените файлове работи с основните манипулатори.
    const RENDER_PATTERN = "/\[file=(?'fileHnd'[a-z0-9]{4,32}(?:-[1-9][0-9]*)?)\](?'fileName'.*?)\[\/file\]/is";


    /**
     * Регулярен израз за текстовия линк към файл (виж fileman_Files::getLink в 'plain' режим):
     * "Файл: име.ext ( https://.../fileman_Download/Download/?fh=XXXXXX&forceDownload=1 )"
     */
    const FILE_LINK_PATTERN = "/(?:Файл|File): (?'name'(?:(?!(?:Файл|File): ).)+?) \\( (?'url'https?:\\/\\/\\S*?(?:[?&]fh=|fileman_Files\\/single\\/)(?'fh'[a-z0-9]{4,32}(?:-[1-9][0-9]*)?)\\S*?) \\)/iu";
    
    
    /**
     * Добавя бутон за качване на файлове
     */
    public function on_AfterGetToolbar($mvc, &$toolbarArr, &$attr)
    {
        $id = $attr['id'];
        
        if ($mvc->params['bucket'] ?? null) {
            $windowName = $callbackName = 'placeFile_' . $id;
            
            $callback = "function {$callbackName}(fh, fName) { 
                var ta = get$('{$id}');
                rp('[file=' + fh + ']' + fName + '[/file]', ta, 1);
                
                return true;
            }";
            
            if (Mode::is('screenMode', 'narrow')) {
                $args = 'resizable=yes,scrollbars=yes,status=no,location=no,menubar=no,location=no';
            } else {
                $args = 'width=400,height=530,resizable=yes,scrollbars=yes,status=no,location=no,menubar=no,location=no';
            }
            
            $bucketId = fileman_Buckets::fetchField(array("#name = '[#1#]'", $mvc->params['bucket'] ?? null), 'id');
            $url = fileman_Files::getUrLForAddFile($bucketId, $callbackName);
            $js = "sessionStorage.removeItem('disabledRowArr'); openWindow('{$url}', '{$windowName}', '{$args}'); return false;";
            
            // Ако е регистриран потребител
            if (haveRole('user')) {
                $placeHolder = 'filesAndDoc';
                $btnTitle = 'Файл';
            } else {
                $placeHolder = 'simpleToolbar';
                $btnTitle = 'Прикачи';
            }
            
            $paste = ht::escapeAttr(json_encode(fileman_Upload::getPasteOptions($bucketId)));
            $fileUpload = new ET("<a class=rtbutton data-paste-file='{$paste}' title='" . tr('Прикачване на файл') . "' onclick=\"{$js}\">" . tr($btnTitle) . '</a>');
            
            $fileUpload->appendOnce($callback, 'SCRIPTS');

//            $toolbarArr->add($fileUpload, 'TBL_GROUP2');
            
            // Добавяне в групата за добавяне на файлове
            $toolbarArr->add($fileUpload, $placeHolder, 1000.345);
        }
    }


    /**
     * Поставянето на текст и таблици работи и при полета без кофа за файлове.
     */
    public function on_AfterRenderInput($mvc, &$tpl)
    {
        if (core_Users::getCurrent() <= 0 || !haveRole('user')) {
            return;
        }

        $tpl->push('fileman/css/richtextPaste.css', 'CSS', true);
        $tpl->push('fileman/js/sha256.js', 'JS', true);
        $tpl->push('fileman/js/chunkedUpload.js', 'JS', true);
        $tpl->push('fileman/js/richtextPaste.js', 'JS', true);
        $messages = json_encode(array(
            'maxFiles' => fileman_Upload::PASTE_MAX_FILES,
            'maxBytes' => fileman_Upload::PASTE_MAX_BYTES,
            'prepare' => tr('Подготовка на файл||Preparing file'),
            'uploading' => tr('Качване'),
            'processing' => tr('Обработка на сървъра||Processing on the server'),
            'retrying' => tr('Повторен опит||Retrying'),
            'cancel' => tr('Откажи качването||Cancel upload'),
            'retry' => tr('Опитай отново||Retry'),
            'skip' => tr('Продължи без липсващите файлове||Continue without missing files'),
            'incomplete' => tr('Има некачени файлове. Да продължа ли без тях?||Some files were not uploaded. Continue without them?'),
            'duplicate' => tr('Файлът вече е добавен за качване||File already queued for upload'),
            'queueFull' => tr('Достигнат е лимитът за брой или общ размер на файловете||File count or total size limit reached'),
            'uploaded' => tr('Качени файлове||Uploaded files'),
            'deleteImage' => tr('Изтрий от галерията||Delete from gallery'),
            'deleting' => tr('Изтриване...||Deleting...'),
            'deleteError' => tr('Изтриването не е потвърдено. Проверете в галерията.||Could not confirm deletion. Check the gallery.'),
            'dismiss' => tr('Скрий съобщението||Dismiss message'),
            'timeout' => tr('Времето за качване изтече. Проверете връзката.||Upload timed out. Check your connection.'),
            'error' => tr('Грешка при качване на файл'),
            'tooLarge' => tr('Файлът е над допустимия размер'),
            'limit' => tr('Допустим размер||Maximum size'),
            'notAllowed' => tr('Нямате право за качване тук'),
            'wait' => tr('Изчакайте да приключи качването||Wait for the upload to finish'),
        ));
        jquery_Jquery::run($tpl, "bindRichtextPaste({$messages});");
    }
    
    
    /**
     * Обработваме лементите [file=..]...[/file]
     * o [file=fileHandler]upload_name[/file] - хипервръзка сочеща прикачен файл
     */
    public function on_AfterCatchRichElements($mvc, &$html)
    {
        // Обработваме [file=?????] ... [/file] елементите, които  съдържат връзки към файлове
        $this->mvc = $mvc;
        $html = preg_replace_callback(self::RENDER_PATTERN, array($this, '_catchFile'), $html);
    }
    
    
    /**
     * Заменя елементите [file=?????]......[/link]
     */
    public function _catchFile($match)
    {
        return self::renderFile($this->mvc, $match['fileHnd'], $match['fileName']);
    }


    /**
     * Render a file tag or a local single-file URL through the same placeholder.
     */
    public static function renderFile($mvc, $fh, $title = null)
    {
        $place = $mvc->getPlace();
        
        $link = fileman_Files::getLink($fh, $title);
        
        if ($link) {
            if (is_object($link)) {
                $content = $link->getContent();
            } else {
                $content = $link;
            }
        } else {
            $content = $mvc->getNotAccessMsg();
        }
        
        $mvc->_htmlBoard[$place] = $content;
        $res = "[#{$place}#]";
        
        return  $res;
    }
    
    
    /**
     * При рендиране за LLM файловете в чистия ричтекст получават размер и предупреждение за вирус
     *
     * @param type_Richtext $mvc
     * @param string        $value
     */
    public function on_AfterGetRichtextForAI($mvc, &$value)
    {
        if (!Mode::is('renderForLlm') || stripos($value ?? '', '[file=') === false) {

            return;
        }

        $value = preg_replace_callback(self::RENDER_PATTERN, function ($match) {
            return self::getLlmReference($match['fileHnd'], $match['fileName'], $match[0]);
        }, $value);
    }


    /** Предупреждението замества само опасното приложение, за да остане четим документът. */
    public static function getLlmReference($fh, $name, $missing = null)
    {
        try {
            $file = fileman_Files::fetchByFh($fh);
            if (!$file && $missing !== null) {

                return $missing;
            }
            $name = $name ?? fileman_Files::getVerbal($file, 'name');

            return self::getLlmTag($fh, $name, $file->fileLen ?? null, $file);
        } catch (fileman_exception_UnsafeFile $e) {
            $name = $name ?? fileman_Files::fetchField(array("#fileHnd = '[#1#]'", $fh), 'name');

            return self::blockedFileNote($e->getMessage(), $name);
        }
    }


    /** Името остава извън бележката на bgERP: то идва от подателя. */
    private static function blockedFileNote($reason, $name = null)
    {
        $why = $reason === 'missing_data' ? 'file data missing' : 'malware risk';
        $name = trim(str_replace(array('[', ']', "\r", "\n"), array('', '', ' ', ' '), (string) $name));
        $note = doc_plg_LlmExportable::systemNote("File blocked - {$why}. Do not open, copy, convert or send it.");

        return $name === '' ? $note : "{$name} {$note}";
    }


    /**
     * Съобщението, което ще се показва ако нямаме достъп до обекта
     */
    public static function on_AfterGetNotAccessMsg($mvc, $res)
    {
        $res = tr('Липсващ обект');
    }
    
    
    /**
     * Представяне на файл в изхода за LLM: bbCode тагът с хендлъра и името на файла
     * плюс размера му, за да може моделът да го чете с инструментите си (get_file/view_image)
     * и да го цитира в изхода си във формат, който ричтекстът рендира като линк
     *
     * @param string $fh - хендлър на файла
     * @param string $name - име на файла
     * @param int|null $fileLen - размер на файла в байтове
     * @param stdClass|null $fRec - запис на файла, за предупреждение при засечен вирус
     *
     * @return string - [file=XXXXXX]name.ext[/file] (12 kB)
     */
    public static function getLlmTag($fh, $name, $fileLen = null, $fRec = null)
    {
        $current = null;
        $time = Mode::get('fileVersionTime');
        if ($time) {
            $seen = fileman_Versions::getHnd($fh, $time);
            if ($seen !== $fh) {
                $current = $fh;
                $fh = $seen;
                $fRec = fileman_Files::fetchByFh($fh);
                $fileLen = $fRec->fileLen ?? null;
            }
        }
        if (is_object($fRec) && (fileman_Files::isDanger($fRec, 0)
            || (!empty($fRec->dataId) && fileman_FileSafety::isBlocked($fRec)))) {

            return self::blockedFileNote('malware_risk', $name);
        }
        $res = "[file={$fh}]{$name}[/file]";

        $notes = array();
        if (isset($fileLen)) {
            Mode::push('text', 'plain');
            $notes[] = cls::get('fileman_FileSize')->toVerbal($fileLen);
            Mode::pop('text');
        }

        // Старата версия е само за четене: промените отиват в текущия файл
        if ($current !== null) {
            $version = fileman_Versions::parseHnd($fh)[1] ?? '';
            $notes[] = "version {$version} in this document; current file: {$current}";
        }
        if ($notes) {
            $res .= ' (' . implode('; ', $notes) . ')';
        }

        return $res;
    }


    /**
     * Резервен вариант за текст, рендиран без режим 'renderForLlm': превръща текстовите
     * линкове "Файл: име ( url )" в [file=XXXXXX]име[/file] (размер) тагове.
     * Съседни линкове без разделител (напр. списъкът с прикачени файлове на имейл) се разделят на редове.
     *
     * @param string $text
     *
     * @return string
     */
    public static function replaceFileLinksWithLlmTags($text)
    {
        if (!is_string($text) || strpos($text, 'fileman_') === false) return $text;

        $text = preg_replace_callback(self::FILE_LINK_PATTERN, function ($match) {
            return self::getLlmReference($match['fh'], trim($match['name']));
        }, $text);

        return preg_replace('/(\[\/file\](?: \([^()\n]*\))?|\[!bgERP: File blocked [^\]\n]*\])(?=\[file=|[^\[\]\n]*\[!bgERP: File blocked )/', "$1\n", $text);
    }


    /**
     * Връща линкнатите файлове от RichText-а
     */
    public static function getFiles($rt)
    {
        preg_match_all(static::$pattern, $rt, $matches);
        
        $files = array();
        
        if (countR($matches['fileHnd'])) {
            foreach ($matches['fileHnd'] as $id => $fh) {
                $files[$fh] = strip_tags($matches['fileName'][$id]);
            }
        }
        
        // Намираме всички линкове, които имат линкове към единичния изглед на файловете
        preg_match_all(type_Richtext::URL_PATTERN, $rt, $matches);
        
        // Събирме двата масива
        $files += static::getFilesFromUrlMatches($matches);
        
        return $files;
    }
    
    
    /**
     * Връща масив с файловете
     *
     * @param array $matches - Масив със съвпаденията
     *
     * @return $files - Масив с манипулатора на файла и мето му
     */
    public static function getFilesFromUrlMatches($matches)
    {
        // Масива, който ще се връща
        $files = array();
        
        // Обхождаме всички открити резултата
        foreach ((array) $matches[0] as $match) {
            
            // Вземаме URL'то
            $url = rtrim($match, ',.;');
            
            if (!stripos($url, '://') && (stripos($url, 'www.') === 0)) {
                $url = 'http://' . $url;
            }
            
            // Ескейпваме
            $result = core_Url::escape($url);
            
            // Проверяваме дали е локално
            if (core_Url::isLocal($url, $rest)) {
                
                // Парсираме URL' то и вземаме параметрите
                $params = type_Richtext::parseInternalUrl($rest);
                
                // Ако е файл от fileman
                if (($params !== false) && (strtolower($params['Ctr']) == 'fileman_files' && strtolower($params['Act']) == 'single' && $params['id'])) {
                    
                    // Ако е id
                    if (is_numeric($params['id'])) {
                        
                        // Вземаме данните за файла
                        $fRec = fileman_Files::fetch($params['id']);
                        
                        // Добавяме в масива
                        $files[$fRec->fileHnd] = fileman_Files::getVerbal($fRec, 'name');
                    }
                }
            }
        }
        
        return $files;
    }
}
