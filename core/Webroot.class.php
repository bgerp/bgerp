<?php


/**
 * Път до директория, където ще се съхраняват записите от камерите
 */
defIfNot('WEBROOT_FILES_PATH', EF_UPLOADS_PATH . '/wrfiles');


/**
 * Клас 'core_Webroot' - Виртуални статични файлове в коренната директория на уеб-сървъра
 *
 *
 * @category  bgerp
 * @package   core
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class core_Webroot
{
    /**
     * Регистрира статичен файл в корена на посочения домейн
     * При възстановяване съдържанието може да се подаде като Closure и се
     * чете само при липсващ файл. Файлът и заглавките се проверяват отделно.
     *
     * @return bool|null При възстановяване - дали е създаден файл или заглавки
     */
    public static function register($contents, $headers, $filename, $domain = null, $onlyMissing = false)
    {
        $path = self::getPath($filename, $domain);

        if ($onlyMissing) {
            $created = false;
            if (!is_file($path)) {
                $created = self::createMissingFile($path, $contents instanceof Closure ? $contents() : $contents);
            }
            if (is_file($path . '.headers')) {

                return $created;
            }
        } else {
            file_put_contents($path, $contents);
        }
        
        if (strpos($headers, 'Pragma:') === false) {
            $headers .= "\nPragma: public";
        }
        
        if (strpos($headers, 'Cache-Control:') === false) {
            $headers .= "\nCache-Control: max-age=10800";
        }
        
        if (strpos($headers, 'Expires:') === false) {
            $headers .= "\nExpires: {{time_10800}}";
        }
        
        if (strpos($headers, 'Content-Type:') === false) {
            $headers .= "\nContent-Type: " . fileman_Mimes::getMimeByExt(fileman_Files::getExt($filename));
        }
        
        if (strpos($headers, 'Content-Length:') === false) {
            $headers .= "\nContent-Length: " . filesize($path);
        }
        
        if ($onlyMissing) {

            return self::createMissingFile($path . '.headers', $headers) || $created;
        }

        file_put_contents($path . '.headers', $headers);
    }


    /**
     * Друга заявка може вече да е публикувала файла, докато сме го генерирали.
     */
    private static function createMissingFile($path, $contents)
    {
        expect(is_string($contents) && $contents !== '', 'Липсва съдържание за възстановяване', $path);
        $file = @fopen($path, 'xb');
        if (!$file) {
            expect(is_file($path), 'Не може да се създаде файл', $path);

            return false;
        }

        $complete = false;
        try {
            $complete = fwrite($file, $contents) === strlen($contents);
            expect($complete, 'Непълен запис на файл', $path);
        } finally {
            fclose($file);
            if (!$complete) {
                @unlink($path);
            }
        }

        return true;
    }
    
    
    /**
     * Регистрира статичен файл в корена на посочения домейн
     * Този файл ще се сервира при търсене в корена на посочения домейн
     */
    public static function remove($filename, $domain = null)
    {
        $path = self::getPath($filename, $domain);
        
        if (file_exists($path)) {
            @unlink($path);
        }
        
        $path = $path . '.headers';
        if (file_exists($path)) {
            @unlink($path);
        }
    }
    
    
    /**
     * Проверява дали посоченият файл съществува
     */
    public static function isExists($filename, $domain = null)
    {
        $path = self::getPath($filename, $domain);
        
        if (file_exists($path)) {
            
            return true;
        }
        
        return false;
    }
    
    
    /**
     * Сервира посочения файл за посочения домей (ако не е посочен - текущия)
     */
    public static function serve($filename, $domain = null)
    {
        if(defined('BGERP_MYSQL_SESSION') && BGERP_MYSQL_SESSION === true) {
            core_Session::$mute = true;
        }

        $path = self::getPath($filename, $domain);
        
        if (file_exists($path)) {
            // Показваме хедърите
            $headers = @file_get_contents($path . '.headers');
            if ($headers) {
                $headers = preg_replace_callback('/\{\{(.*?)\}\}/', array(get_called_class(), 'replaceHeaderPattern'), $headers);
                
                $hArr = explode("\n", $headers);
                foreach ($hArr as $h) {
                    if (strlen($h) > 0) {
                        header($h);
                    }
                }
            }
            
            // Сервираме файла
            readfile($path);
            
            // Прекъсваме изпълнението
            shutdown();
        } else {
            error('404 @Липсващ файл', $filename, $_GET, $_POST, $domain);
        }
    }
    
    
    /**
     * Помощна функция за заместване на шаблоните в хедърите
     * 
     * @param array $match
     * 
     * @return string
     */
    protected static function replaceHeaderPattern($match)
    {
        $res = '';
        try {
            list($f, $v) = explode('_', $match[1]);
            if ($f == 'time') {
                $res = gmdate('D, d M Y H:i:s \G\M\T', time() + $v);
            } else {
                expect(false, $match);
            }
        } catch (core_exception_Expect $e) {
            reportException($e);
        }
        
        return $res;
    }
    

    /**
     * Връща съдържанието на посочения файл
     */
    public static function getContents($filename, $domain = null)
    {
        $path = self::getPath($filename, $domain);
        
        $res = file_get_contents($path);

        return $res;
    }
    

    /**
     * Връща път до посочения файл в UPLOADS
     */
    private static function getPath($filename, $domain)
    {
        $filename = strtolower($filename);

        core_Os::requireDir(WEBROOT_FILES_PATH);
        
        expect(is_writable(WEBROOT_FILES_PATH));
        
        if (is_numeric($domain)) {
            $dRec = cms_Domains::fetch($domain);
            if ($dRec) {
                $domain = cms_Domains::getReal($dRec->domain);
            } else {
                $domain = '';
            }
        }
        
        if (!$domain) {
            $domain = cms_Domains::getReal(cms_Domains::getPublicDomain('domain'));
        }
        
        $domain = trim(strtolower(preg_replace('/[^a-z0-9]+/', '_', $domain)), '_');
        
        $path = rtrim(WEBROOT_FILES_PATH, '/') . '/' . $domain . '_' . $filename;

        return $path;
    }
}
