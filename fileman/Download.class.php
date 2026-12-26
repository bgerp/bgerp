<?php


/**
 * @todo Чака за документация...
 */
defIfNot('EF_DOWNLOAD_ROOT', '_dl_');


/**
 * @todo Чака за документация...
 */
defIfNot('EF_DOWNLOAD_DIR', EF_INDEX_PATH . '/' . EF_SBF . '/' . EF_APP_NAME . '/' . EF_DOWNLOAD_ROOT);


/**
 * @todo Чака за документация...
 */
defIfNot('EF_DOWNLOAD_PREFIX_PTR', '$*****');


/**
 * Клас 'fileman_Download' -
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
class fileman_Download extends core_Manager
{
    /**
     * @todo Чака за документация...
     */
    public $pathLen = 6;
    
    
    /**
     * Заглавие на модула
     */
    public $title = 'Сваляния';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'admin, debug';
    
    
    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        // Файлов манипулатор - уникален 8 символно/цифров низ, започващ с буква.
        // Генериран случайно, поради което е труден за налучкване
        $this->FLD('fileName', 'varchar(255)', 'notNull,caption=Име');
        
        $this->FLD(
            
            'prefix',
            
            'varchar(' . strlen(EF_DOWNLOAD_PREFIX_PTR) . ')',
            array('notNull' => true, 'caption' => 'Префикс')
        
        );
        
        // Име на файла
        $this->FLD(
            'fileId',
            'varchar(32)',
            array('notNull' => true, 'caption' => 'Файл')
        );
        
        // Крайно време за сваляне
        $this->FLD(
            'expireOn',
            'datetime',
            array('caption' => 'Активен до')
        );
        
        // Плъгини за контрол на записа и модифицирането
        $this->load('plg_Created,Files=fileman_Files,fileman_Wrapper,Buckets=fileman_Buckets');
        
        // Индекси
        $this->setDbUnique('prefix');
    }
    
    
    /**
     * Връща URL за сваляне на файла с валидност publicTime часа
     *
     * @param string $src      - Манипулатор на файл, път до файл или URL
     * @param int    $lifeTime - Колко време да се пази линка (в часове)
     * @param string $type     -  - Типа на сорса - handler, url, path
     * @param boolean $isAbsolute
     *
     * @return bool|string - Линк към файла
     */
    public static function getDownloadUrl($src, $lifeTime = 1, $type = 'handler', $isAbsolute = true)
    {
        // Очакваме типа да е един от дадените
        expect(in_array($type, array('url', 'path', 'handler')));
        
        // Ако е подаден празен стринг
        if (!trim($src)) {
            
            return false;
        }

        $res = null;
        $mvc = cls::get(get_called_class());
        if ($mvc->invoke('BeforeGetDownloadUrl', array(&$res, $src, $lifeTime, $type, $isAbsolute)) === false) {
            return $res;
        }
        
        $fRec = $data = null;
        // Ако типа е URL
        if ($type == 'url') {
            
            // Връщаме сорса
            return $src;
        } elseif ($type == 'handler') {
            // Ако е манипулато на файл
            
            // Намираме записа на файла
            $fRec = fileman_Files::fetchByFh($src);
            
            if (empty($fRec->id) || ($fRec->state ?? '') !== 'active' || fileman_FileSafety::isBlocked($fRec)) {
                
                return false;
            }
            
            // Името на файла
            $name = $fRec->name ?? '';
            
            // id' то на файла; старата версия има свой линк
            $fileId = self::getFileIdentity($fRec);
            
            // Същите данни, дори ако междувременно манипулаторът е променен.
            $data = fileman_Data::fetch((int) ($fRec->dataId ?? 0));
            $originalPath = $data ? fileman_Data::getGoodFilePath($data, false) : null;
        } else {
            // Ако е път до файл
            
            // Ако не е подаден целия път до файла
            if (!is_file($src)) {
                
                // Пътя до файла
                $originalPath = getFullPath($src);
            } else {
                
                // Целия път до файла
                $originalPath = $src;
            }
            
            // Ако не е файл
            if (!is_file($originalPath)) {
                
                return false;
            }
            
            // Времето на последна модификация на файла
            $fileTime = filemtime($originalPath);
            
            // id' то на файла - md5 на пътя и времето
            $fileId = md5($originalPath . $fileTime);
            
            // Името на файла
            $name = basename($originalPath);
        }
        
        $now = time();
        $time = dt::timestamp2Mysql($now + $lifeTime * 3600);
        $query = static::getQuery();
        $query->where(array("#fileId = '[#1#]'", $fileId));
        $query->where(array("#expireOn > '[#1#]'", dt::timestamp2Mysql($now)));
        $query->orderBy('id', 'ASC');
        while ($dRec = $query->fetch()) {
            if (!self::matchesSource($dRec, $fRec, $name)) {
                continue;
            }

            if (!self::ensurePublicCopy($dRec, $originalPath, $name, $fRec, $data)) {
                return false;
            }

            if (($dRec->expireOn ?? '') < $time) {
                $dRec->expireOn = $time;
                static::save($dRec, 'expireOn');
            }

            return static::getSbfDownloadUrl($dRec, $isAbsolute);
        }

        if ($name === '' || !$originalPath || !is_file($originalPath) || !is_readable($originalPath)) {
            return false;
        }

        // Обект
        $rec = new stdClass();
        
        // Генерираме името на директорията - префикс
        // Докато не се генерира уникално име в модела
        do {
            $rec->prefix = str::getRand(EF_DOWNLOAD_PREFIX_PTR);
        } while (file_exists(EF_DOWNLOAD_DIR . '/' . $rec->prefix) || is_link(EF_DOWNLOAD_DIR . '/' . $rec->prefix)
            || static::fetch(array("#prefix = '[#1#]'", $rec->prefix)));
        
        // Задаваме името на файла за сваляне - същото, каквото файла има в момента
        $rec->fileName = $name;
        
        // Проверяваме или създаваме директорията
        core_Os::requireDir(EF_DOWNLOAD_DIR . '/' . $rec->prefix);

        // Създаваме хард-линк или копираме
        self::copyFile($originalPath, $rec->prefix, $rec->fileName);

        // Задаваме id-то на файла
        $rec->fileId = $fileId;
        
        // Задаваме времето, в което изтича възможността за сваляне
        $rec->expireOn = $time;
        
        // Записваме информацията за свалянето, за да можем по-късно по Cron да
        // премахнем линка за сваляне
        static::save($rec);

        // Сигналът може да е дошъл по време на копирането, преди адресът да е бил записан.
        if (isset($fRec) && fileman_FileSafety::isBlocked($fRec)) {
            static::revokePublicFile($fileId);

            return false;
        }
        
        // Връщаме линка за сваляне
        return static::getSbfDownloadUrl($rec, $isAbsolute);
    }


    private static function getFileIdentity($file)
    {
        return (string) ($file->id ?? '') . (!empty($file->_version) ? 'v' . $file->_version : '');
    }


    /**
     * При източник по път fileId вече включва пътя и времето на промяна.
     */
    private static function matchesSource($rec, $file, $name)
    {
        if ($name === '' || ($rec->fileName ?? '') !== ($name . (self::needsArchive($name) ? '.zip' : ''))) {
            return false;
        }
        if (!$file) {
            return true;
        }

        if ((string) ($rec->fileId ?? '') !== self::getFileIdentity($file)) {
            return false;
        }

        // Затворената версия има собствен fileId. При редакция saveData() отменя текущата публикация.
        $published = $rec->createdOn ?? '';
        if (!empty($file->_version) || (!empty($file->modifiedOn) && $file->modifiedOn <= $published)) {
            return true;
        }

        // По-късна промяна може да е само по метаданните. Изискваме потвърждение от историята.
        $versions = fileman_Versions::getList($file->fileHnd ?? '');
        $version = fileman_Versions::getSeen($versions, $published);
        $edited = $version->editedOn ?? $version->from ?? '';

        return $version && empty($version->to) && $edited && $edited <= $published
            && (int) ($version->dataId ?? 0) === (int) ($file->dataId ?? 0);
    }


    /**
     * Възстановява само избраната публикация. При отказ не издаваме друг адрес.
     */
    private static function ensurePublicCopy($rec, $originalPath, $name, $file, $data)
    {
        $path = self::getPublicCopyPath($rec);
        if ($path !== null && (file_exists($path) || is_link($path))) {
            return !is_link($path) && is_file($path) ? $path : false;
        }
        if (!$originalPath || !is_file($originalPath) || !is_readable($originalPath)) {
            return false;
        }
        if ($file && (filesize($originalPath) !== (int) ($data->fileLen ?? -1)
            || md5_file($originalPath) !== ($data->md5 ?? ''))) {
            return false;
        }

        $prefix = $rec->prefix ?? '';
        core_Os::requireDir(EF_DOWNLOAD_DIR . '/' . $prefix);
        $path = self::getPublicCopyPath($rec);
        self::copyFile($originalPath, $prefix, $name);

        // Публикацията може да е изтекла или отменена по време на копирането.
        $current = static::fetch(array("#prefix = '[#1#]'", $prefix), '*', false);
        if (!$current || ($current->id ?? null) != ($rec->id ?? null)
            || ($current->fileId ?? null) !== ($rec->fileId ?? null) || ($current->fileName ?? '') !== $name
            || ($current->expireOn ?? '') <= dt::timestamp2Mysql(time())
            || ($file && fileman_FileSafety::isBlocked($file))) {
            if ($path && is_file($path)) {
                @unlink($path);
            }

            return false;
        }

        return $path;
    }


    /**
     * Помощна функция за копиране на файловете
     * Ако файлът не съществува в `white-list` тогава ще се архивира и ще се сервира архива
     *
     * @param string$originalPath
     * @param string $downloadPath
     *
     * @return bool
     */
    protected static function copyFile($originalPath, $prefix, &$fileName, $aExt = 'zip')
    {
        // Адресът може вече да е изпратен. Показваме само готовото копие.
        $dir = EF_DOWNLOAD_DIR . '/' . $prefix;
        $tmp = $dir . '/.' . bin2hex(random_bytes(12)) . '.tmp';
        try {
            if (self::needsArchive($fileName)) {
                self::archiveFile($originalPath, $fileName, $tmp);
                $fileName .= '.' . $aExt;
            } elseif (!@copy($originalPath, $tmp)) {
                error('@Не може да бъде копиран файла', $originalPath, $tmp);
            }
            $path = $dir . '/' . $fileName;
            expect(!is_link($path) && (is_file($path) || @rename($tmp, $path)), 'Неуспешно публикуване на файла');
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }


    /**
     * Правилото за архивиране е еднакво за публичните копия и за директните сваляния.
     */
    private static function needsArchive($fileName)
    {
        include_once(getFullPath('fileman/data/white-list-extensions.inc.php'));

        return !in_array(fileman::getExt($fileName), WHITE_LIST_EXTENSIONS, true);
    }


    /**
     * В архива файлът трябва да е с потребителското си име.
     */
    private static function archiveFile($originalPath, $fileName, $target)
    {
        $dir = fileman::getTempPath();
        try {
            $source = $dir . '/' . $fileName;
            expect(@copy($originalPath, $source), 'Неуспешно копиране за архивиране');
            archive_Adapter::compressFile($source, $target);
        } finally {
            core_Os::deleteDir($dir);
        }
    }


    /**
     * Директна заявка до липсващ адрес в _dl_. Не удължава срока на връзката.
     */
    public static function openPublicDownload($relativePath)
    {
        list($prefix, $name) = explode('/', $relativePath ?? '', 2) + array(1 => '');
        $name = rawurldecode($name);
        if (!preg_match('/^[a-zA-Z0-9]+$/D', $prefix) || strlen($prefix) !== strlen(EF_DOWNLOAD_PREFIX_PTR)
            || $name === '' || preg_match('~[[:cntrl:]/\\\\]~', $name)) {
            return false;
        }

        $rec = static::fetch(array("#prefix = '[#1#]'", $prefix), '*', false);
        // За публикация от произволен път разполагаме само с хеш, без изходен файл.
        if (!$rec || ($rec->prefix ?? '') !== $prefix || ($rec->fileName ?? '') !== $name
            || ($rec->expireOn ?? '') <= dt::timestamp2Mysql(time())
            || !preg_match('/^([1-9][0-9]*)(?:v([1-9][0-9]*))?$/D', $rec->fileId ?? '', $match)) {
            return false;
        }

        $file = fileman_Files::fetch((int) $match[1], '*', false);
        if ($file && isset($match[2])) {
            $file = fileman_Versions::getFileRec($file->fileHnd ?? '', (int) $match[2]);
        }
        if (!$file || ($file->state ?? '') !== 'active' || !self::matchesSource($rec, $file, $file->name ?? '')) {
            return false;
        }

        return self::openDownloadStream($file, $rec);
    }


    /**
     * След проверка на достъпа отваряме точно разрешените данни, без публично копие.
     */
    public static function openDownload($file, $allowRisk = false)
    {
        return self::openDownloadStream($file, null, $allowRisk);
    }


    /** Поддържани типове и при обичайно сваляне, и при възпроизвеждане. */
    private const MEDIA_TYPES = array(
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'ogv' => 'video/ogg',
        'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'oga' => 'audio/ogg', 'ogg' => 'audio/ogg', 'aac' => 'audio/aac',
    );


    /** Само изрично поддържаните аудио и видео формати могат да се подадат вградено. */
    public static function getPlaybackMime($name)
    {
        $extraTypes = array(
            'm4v' => 'video/mp4', 'mov' => 'video/quicktime', 'm4a' => 'audio/mp4', 'flac' => 'audio/flac',
        );

        $ext = fileman::getExt($name);

        return self::MEDIA_TYPES[$ext] ?? $extraTypes[$ext] ?? null;
    }


    /** Проверяваме правата за конкретната версия и при всяко превъртане на записа. */
    public static function openPlayback($fh, $kind)
    {
        expect404(is_string($fh) && substr($fh, 0, 1) !== '#' && in_array($kind, array('audio', 'video'), true));
        $source = fileman_RichtextMedia::resolve($fh);
        expect404($source);
        $mime = self::getPlaybackMime($source[1]->name);
        expect404($mime && strpos($mime, $kind . '/') === 0);

        return self::openDownloadStream($source[1], null, false, $mime);
    }


    public function act_Play()
    {
        expect404(in_array($_SERVER['REQUEST_METHOD'] ?? '', array('GET', 'HEAD'), true));

        return self::sendDownload(self::openPlayback(Request::get('fh', 'varchar'), Request::get('kind', 'varchar')));
    }


    /**
     * Рисков файл може да се свали за проверка само директно, без публично копие.
     */
    private static function openDownloadStream($file, $publication, $allowRisk = false, $playbackMime = null)
    {
        if ($allowRisk) {
            expect404($allowRisk === true && $publication === null && haveRole('admin, debug'));
        }

        $fh = $file->fileHnd ?? '';
        $name = $file->name ?? '';
        $dataId = (int) ($file->dataId ?? 0);
        expect404($fh && $dataId > 0 && ($file->state ?? '') != 'rejected' && ($allowRisk || !fileman_FileSafety::isBlocked($file)));
        expect404($name !== '' && $name !== '.' && $name !== '..' && !preg_match('~[[:cntrl:]/\\\\]~', $name));

        $mvc = cls::get(get_called_class());
        $url = null;
        // Плъгин може да забрани стандартното сваляне или да изисква собствен защитен адрес.
        expect404($mvc->invoke('BeforeGetDownloadUrl', array(&$url, $fh, 1, 'handler', true)) !== false);

        $archive = self::needsArchive($name);
        expect404(!$playbackMime || !$archive);
        $downloadName = $archive ? $name . '.zip' : $name;
        $fallback = preg_replace('/[^a-zA-Z0-9._ -]/', '_', $downloadName);
        // Запазваме типовете за изображения, звук и видео от fileman/tpl/htaccessDL.txt.
        $ext = fileman::getExt($downloadName);
        $mediaTypes = array(
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
            'flv' => 'video/x-flv',
        );
        $headers = array(
            'Content-Type' => $playbackMime ?? self::MEDIA_TYPES[$ext] ?? $mediaTypes[$ext] ?? 'application/octet-stream',
            'Content-Disposition' => ($playbackMime ? 'inline' : 'attachment') . '; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName),
            'Cache-Control' => 'private, no-store',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        );
        expect404($mvc->invoke('BeforeServeFile', array($file, &$headers)) !== false);

        // Манипулаторът може вече да сочи друга версия.
        $data = fileman_Data::fetch($dataId);
        expect404($data);
        $path = fileman_Data::getGoodFilePath($data, false);
        expect404(is_file($path) && is_readable($path) && filesize($path) === (int) ($data->fileLen ?? -1));
        if ($publication) {
            $path = self::ensurePublicCopy($publication, $path, $name, $file, $data);
            expect404($path);
        }
        if ($archive && !$publication) {
            $dir = fileman::getTempPath();
            try {
                $zip = $dir . '/download.zip';
                self::archiveFile($path, $name, $zip);
                $stream = @fopen($zip, 'rb');
            } finally {
                core_Os::deleteDir($dir);
            }
        } else {
            $stream = @fopen($path, 'rb');
        }
        expect404($stream);
        $stat = fstat($stream);
        expect404(isset($stat['size']));
        $size = $stat['size'];
        $headers['Content-Length'] = $size;
        $status = 200;
        $offset = 0;
        // Генерираният при всяка заявка ZIP може да има различни байтове.
        $headers['Accept-Ranges'] = $archive ? 'none' : 'bytes';
        if (!$archive) {
            // ETag следва данните, дори когато редакцията вече е в историята.
            $etag = '"' . hash('sha256', $dataId . ':' . ($data->md5 ?? '') . ':' . $size) . '"';
            $headers['ETag'] = $etag;
            $range = trim($_SERVER['HTTP_RANGE'] ?? '');
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && strncasecmp($range, 'bytes=', 6) === 0
                && strpos($range, ',') === false && trim($_SERVER['HTTP_IF_RANGE'] ?? $etag) === $etag) {
                $bounds = mejs_Stream::getByteRange($range, $size);
                if ($bounds === false) {
                    $status = 416;
                    $headers['Content-Range'] = 'bytes */' . $size;
                    $headers['Content-Length'] = 0;
                    unset($headers['Content-Disposition']);
                } else {
                    list($offset, $end) = $bounds;
                    $status = 206;
                    $headers['Content-Range'] = "bytes {$offset}-{$end}/{$size}";
                    $headers['Content-Length'] = $end - $offset + 1;
                }
            }
        }
        fileman::logRead('Сваляне', $file->id ?? null);

        return array('stream' => $stream, 'headers' => $headers, 'status' => $status, 'offset' => $offset);
    }


    /**
     * Изпращаме файла без буфериране на цялото съдържание и без HTML след него.
     */
    public static function sendDownload($download)
    {
        if (!defined('BGERP_MYSQL_SESSION') || BGERP_MYSQL_SESSION !== true) {
            core_Session::pause();
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (function_exists('apache_setenv')) {
            apache_setenv('no-gzip', '1');
        }
        http_response_code($download['status']);
        foreach ($download['headers'] as $name => $value) {
            header($name . ': ' . $value);
        }
        // При пренебрегнат Range Apache може сам да раздели малкия отговор.
        if ($download['status'] === 200 && !empty($_SERVER['HTTP_RANGE'])) {
            flush();
        }
        $length = $download['headers']['Content-Length'];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD' && $length > 0) {
            $output = fopen('php://output', 'wb');
            stream_copy_to_stream($download['stream'], $output, $length, $download['offset']);
            fclose($output);
        }
        fclose($download['stream']);

        ob_start(function () { return ''; });
        core_Cls::shutdown();
        core_App::exitScript();
    }

    
    /**
     * @todo Чака за документация...
     */
    public function act_Download()
    {
        // Ако файла се сваля от vt - за да не се подават вирусни файлове
        if (log_Browsers::checkUserAgent('virustotalcloud')) {
            
            return new Redirect(array('Index'));
        }
        
        // Манипулатора на файла
        $fh = Request::get('fh');
        
        // Очакваме да има подаден манипулатор
        expect($fh, 'Липсва манупулатора на файла');
        
        // Ескейпваме манупулатора
        $fh = $this->db->escape($fh);
        
        // Вземаме записа на манипулатора
        $fRec = $this->Files->fetchByFh($fh);
        
        // Очакваме да има такъв запис
        expect($fRec, 'Няма такъв запис.');
        expect404(fileman_Versions::canReadVersion($fRec));
        $download = null;
        $link = null;
        if (fileman_FileSafety::isBlocked($fRec)) {
            $download = self::openDownload($fRec, true);
        } elseif (core_Users::isPowerUser()) {
            $link = $this->getDownloadUrl($fh, 1);
            expect404($link);
        } else {
            $download = self::openDownload($fRec);
        }
        
        // Изричното сваляне влиза в последните файлове на потребителя, вградените картинки в писмата - не
        if (Request::get('forceDownload')) {
            fileman_Log::updateLogInfo($fRec, 'preview');
        } else {
            fileman::updateLastUse($fRec);
        }
        
        if ($download) {
            return self::sendDownload($download);
        }

        // Ако искам да форсираме свалянето
//        if (Request::get('forceDownload')) {
//
//            // Големина на файла
//            $fileLen = fileman_Data::fetchField($fRec->dataId, 'fileLen');
//
//            // 1024*1024
//            $chunksize = 1048576;
//
//            // Големината на файловете, над която ще се игнорира forceDownload
//            $chunksizeOb = 30 * $chunksize;
//
//            // Ако файла е по - малък от $chunksizeOb
//            if ($fileLen < $chunksizeOb) {
//
//                // Задаваме хедърите
//                header('Content-Description: File Transfer');
//                header('Content-Type: application/octet-stream');
//                header('Content-Disposition: attachment; filename='.basename($link));
//                header('Content-Transfer-Encoding: binary');
//                header('Expires: 0');
//                header('Cache-Control: must-revalidate');
//                header('Content-Length: ' . $fileLen);
//                header("Connection: close");
//
        ////                header('Pragma: public'); //TODO Нужен е когато се използва SSL връзка в браузъри на IE <= 8 версия
        ////                header("Pragma: "); // TODO ако има проблеми с някои версии на IE
        ////                header("Cache-Control: "); // TODO ако има проблеми с някои версии на IE
//
//                // Ако е файла по - малък от 1 MB
//                if ($fileLen < $chunksize) {
//
//                    // Предизвикваме сваляне на файла
//                    readfile($link);
//                } else {
//
//                    // Стартираме нов буфер
//                    ob_start();
//
//                    // Вземаме манипулатора на файла
//                    $handle = fopen($link, 'rb');
//                    $buffer = '';
//
//                    // Докато стигнем края на файла
//                    while (!feof($handle)) {
//
//                        // Вземаме част от файла
//                        $buffer = fread($handle, $chunksize);
//
//                        // Показваме го на екрана
//                        echo $buffer;
//
//                        // Изчистваме буфера
//                        ob_flush();
//                        flush();
//                    }
//
//                    // Затваряме файла
//                    fclose($handle);
//
//                    // Спираме буфера, който сме стартирали
//                    ob_end_clean();
//                }
//
//                // Прекратяваме изпълнението на скрипта
//                shutdown();
//            }
//        }

        fileman::logRead('Сваляне', $fRec->id);

        if (Request::get('forceDownload')) {
            redirect($link);
        } else {
            
            // Редиректваме към линка
            return new Redirect($link);
        }
    }


    /**
     * @todo Чака за документация...
     */
    public function act_Serve()
    {
        // Ако файла се сваля от vt - за да не се подават вирусни файлове
        if (log_Browsers::checkUserAgent('virustotalcloud')) {

            return new Redirect(array('Index'));
        }

        // Манипулатора на файла
        $fh = Request::get('fh');

        // Очакваме да има подаден манипулатор
        expect($fh, 'Липсва манупулатора на файла');

        // Ескейпваме манупулатора
        $fh = $this->db->escape($fh);

        // Вземаме записа на манипулатора
        $fRec = $this->Files->fetchByFh($fh);

        // Очакваме да има такъв запис
        expect($fRec, 'Няма такъв запис.');
        expect404(fileman_Versions::canReadVersion($fRec) && !fileman_FileSafety::isBlocked($fRec));

        fileman::updateLastUse($fRec);

        if (ob_get_level()) {
            ob_end_clean();
        }

        $headers = array(
            'Content-Type' => fileman::getType($fRec->name ?? ''),
            'Content-Length' => $fRec->fileLen ?? 0,
            'Content-Disposition' => 'inline; filename="' . addslashes($fRec->name ?? '') . '"',
            'Cache-Control' => 'public, max-age=3600',
            'Pragma' => 'public',
        );
        if (fileman_Versions::getList($fRec->_fileHnd ?? $fh)) {
            $headers['Cache-Control'] = 'private, no-store';
            $headers['Pragma'] = 'no-cache';
        }
        $this->invoke('BeforeServeFile', array($fRec, &$headers));
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }

        $path = fileman::extract($fRec->fileHnd ?? null);
        readfile($path);
        fileman::deleteTempPath($path);

        fileman::logRead('Сваляне', $fRec->id ?? null);

        shutdown();
    }


    /**
     * Изтрива линковете, които не се използват и файловете им
     */
    public function clearOldLinks()
    {
        $now = dt::timestamp2Mysql(time());
        $query = self::getQuery();
        $query->where("#expireOn < '{$now}'");
        
        $htmlRes = '<hr />';
        
        $count = $query->count();
        
        if (!$count) {
            $htmlRes .= "\n<li style='color:green'> Няма записи за изтриване.</li>";
        } else {
            $htmlRes .= "\n<li'> {$count} записа за изтриване.</li>";
        }
        
        while ($rec = $query->fetch()) {
            $htmlRes .= '<hr />';
            
            $dir = static::getDownloadDir($rec);
            
            if (self::delete("#id = '{$rec->id}'")) {
                $htmlRes .= "\n<li> Deleted record #: {$rec->id}</li>";
                
                if (core_Os::deleteDir($dir)) {
                    $htmlRes .= "\n<li> Deleted dir: {$rec->prefix}</li>";
                } else {
                    $htmlRes .= "\n<li style='color:red'> Can' t delete dir: {$rec->prefix}</li>";
                }
            } else {
                $htmlRes .= "\n<li style='color:red'> Can' t delete record #: {$rec->id}</li>";
            }
        }
        
        return $htmlRes;
    }
    
    
    /**
     * Стартиране на процеса за изтриване на ненужните файлове
     */
    public function act_ClearOldLinks()
    {
        $clear = $this->clearOldLinks();
        
        return $clear;
    }
    
    
    /**
     * Стартиране на процеса за изтриване на ненужните файлове по крон
     */
    public function cron_ClearOldLinks()
    {
        $clear = $this->clearOldLinks();
        
        return $clear;
    }
    
    
    /**
     * Извиква се след SetUp-а на таблицата за модела
     */
    public static function on_AfterSetupMVC($mvc, &$res)
    {
        $res .= core_Os::createDirectories(EF_DOWNLOAD_DIR);
        
        if (CORE_OVERWRITE_HTAACCESS) {
            $filesToCopy = array(
                core_App::getFullPath('fileman/tpl/htaccessDL.txt') => EF_DOWNLOAD_DIR . '/.htaccess',
            );
            
            foreach ($filesToCopy as $src => $dest) {
                if (file_exists($dest) && is_readable($dest)) {
                    if (md5_file($dest) == md5_file($src)) {
                        $res .= "<li>От преди съществуващ файл: <b>{$dest}</b></li>";
                        continue;
                    }
                }
                
                if (copy($src, $dest)) {
                    $res .= "<li class=\"debug-new\">Копиран е файла: <b>{$src}</b> => <b>{$dest}</b></li>";
                } else {
                    $res .= "<li class=\"debug-error\">Не може да бъде копиран файла: <b>{$src}</b> => <b>{$dest}</b></li>";
                }
            }
        }
        
        // Нагласяне на Крон
        $rec = new stdClass();
        $rec->systemId = 'ClearOldLinks';
        $rec->description = 'Изчистване на старите линкове за сваляне';
        $rec->controller = $mvc->className;
        $rec->action = 'ClearOldLinks';
        $rec->period = 100;
        $rec->offset = mt_rand(0, 60);
        $rec->isRandOffset = true;
        $rec->delay = 0;
        $res .= core_Cron::addOnce($rec);
    }
    
    
    /**
     * Връща SBF линк за сваляне на файла
     *
     * @param object $rec      - Записа за файла
     * @param bool   $absolute - Дали линка да е абсолютен или не
     *
     * @return string $link - Текстов линк за сваляне
     */
    public static function getSbfDownloadUrl($rec, $absolute = false)
    {
        // Линка на файла
        $link = sbf(EF_DOWNLOAD_ROOT . '/' . $rec->prefix . '/' . $rec->fileName, '', $absolute);
        
        return $link;
    }
    
    
    /**
     * Връща директорията, в който е записан файла
     *
     * @param fileman_Download $rec - Записа, за който търсим директорията
     */
    public static function getDownloadDir($rec)
    {
        // Очакваме да е обект
        expect(is_object($rec), 'Не сте подали запис');
        
        // Директорията на файла
        $dir = EF_DOWNLOAD_DIR . '/' . $rec->prefix;
        
        return $dir;
    }


    /**
     * Отменя публичните копия на файл, без да премахва оригинала или други файлове.
     *
     * @param int|string $fileId Идентификатор от fileman_Files или MD5 за източник по път
     * @param bool $withVersions Отменя и адресите на номерираните версии на същия файл
     * @return int Брой премахнати записи за публични адреси
     */
    public static function revokePublicFile($fileId, $withVersions = false)
    {
        expect(is_int($fileId) || is_string($fileId), 'Невалиден идентификатор на файл');
        $fileId = (string) $fileId;
        expect(preg_match('/^(?:[1-9][0-9]*(?:v[1-9][0-9]*)?|[a-f0-9]{32})$/D', $fileId), 'Невалиден идентификатор на файл');
        $query = static::getQuery();
        $query->where(array("#fileId = '[#1#]'", $fileId));
        if ($withVersions) {
            expect(preg_match('/^[1-9][0-9]*$/D', $fileId));
            $query->orWhere(array("#fileId LIKE '[#1#]'", $fileId . 'v%'));
        }
        $query->show('id,prefix,fileName');
        $count = 0;
        while ($rec = $query->fetch()) {
            $path = self::getPublicCopyPath($rec);
            if ($path !== null && is_dir($dir = dirname($path))) {
                if (file_exists($path) || is_link($path)) {
                    expect((is_file($path) || is_link($path)) && @unlink($path), 'Неуспешно премахване на публичния файл');
                }
                $entries = scandir($dir);
                expect($entries !== false, 'Недостъпна директория за сваляне');
                if (count($entries) === 2) {
                    expect(@rmdir($dir), 'Неуспешно премахване на директорията за сваляне');
                }
            }
            $id = (int) ($rec->id ?? 0);
            expect($id > 0, 'Невалиден запис за сваляне');
            $count += static::delete(array("#id = '[#1#]'", $id));
        }

        return $count;
    }


    /**
     * Отменя и старите копия, публикувани от друг временен път към същото съдържание.
     *
     * @param string $sourcePath Каноничен изходен файл извън публичната директория
     * @return int Брой премахнати записи за публични адреси
     */
    public static function revokePublicContent($sourcePath)
    {
        expect(is_string($sourcePath) && is_file($sourcePath), 'Невалиден изходен файл');
        $sourcePath = realpath($sourcePath);
        $root = realpath(EF_DOWNLOAD_DIR);
        expect($sourcePath !== false && ($root === false || strpos($sourcePath . '/', $root . '/') !== 0), 'Невалиден изходен файл');
        $size = filesize($sourcePath);
        $hash = md5_file($sourcePath);
        expect($size !== false && $hash !== false, 'Недостъпен изходен файл');
        $query = static::getQuery();
        $query->show('fileId,prefix,fileName');
        $matches = array();
        while ($rec = $query->fetch()) {
            $path = self::getPublicCopyPath($rec);
            if ($path === null || (!file_exists($path) && !is_link($path))) continue;
            expect(!is_link($path) && is_file($path), 'Невалиден публичен файл');
            $copySize = filesize($path);
            expect($copySize !== false, 'Недостъпен публичен файл');
            if ($copySize !== $size) continue;
            $copyHash = md5_file($path);
            expect($copyHash !== false, 'Недостъпен публичен файл');
            if ($copyHash === $hash) $matches[$rec->fileId ?? ''] = $rec->fileId ?? '';
        }
        $count = 0;
        foreach ($matches as $fileId) $count += static::revokePublicFile($fileId);

        return $count;
    }


    /**
     * Проверява пътя само в директорията с генерирани публични копия.
     *
     * @param stdClass $rec
     * @return string|null null при липсваща публична директория
     */
    private static function getPublicCopyPath($rec)
    {
        $prefix = $rec->prefix ?? '';
        $name = $rec->fileName ?? '';
        expect(is_string($prefix) && preg_match('/^[a-zA-Z0-9]+$/D', $prefix)
            && strlen($prefix) === strlen(EF_DOWNLOAD_PREFIX_PTR), 'Невалиден адрес за сваляне');
        expect(is_string($name) && $name !== '' && $name !== '.' && $name !== '..'
            && strpbrk($name, "/\\\0") === false, 'Невалидно име на публичен файл');
        $root = realpath(EF_DOWNLOAD_DIR);
        if ($root === false) {
            expect(!file_exists(EF_DOWNLOAD_DIR) && !is_link(EF_DOWNLOAD_DIR), 'Недостъпна директория за сваляне');

            return null;
        }
        expect(is_dir($root), 'Невалидна директория за сваляне');
        $dir = $root . '/' . $prefix;
        expect(!is_link($dir), 'Невалидна директория за сваляне');
        if (file_exists($dir)) expect(is_dir($dir) && realpath($dir) === $dir, 'Невалидна директория за сваляне');

        return $dir . '/' . $name;
    }
    
    
    /**
     * Изтрива подадени файл от sbf директорията и от модела
     *
     * @param fileman_Files $fileId - id' то на записа, който ще изтриваме
     */
    public static function deleteFileFromSbf($fileId)
    {
        // Очакваме да има
        expect($fileId);
        
        // Ако има такъм запис
        if ($rec = static::fetch("#fileId = '{$fileId}'")) {
            
            // Директорията, в която се намира
            $dir = static::getDownloadDir($rec);
            
            // Изтриваме директорията
            core_Os::deleteDir($dir);
            
            // Изтриваме записа от модела
            $deleted = static::delete("#fileId = '{$fileId}'");
        }
    }
}
