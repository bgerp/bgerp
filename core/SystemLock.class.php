<?php


/**
 * По подразбиране 120 секунди заключване на системата
 */
defIfNot('BGERP_SYSTEM_LOCK_TIME', 120);


/**
 * Клас 'core_SystemLock' - Заключване на системата по време на сетъпа
 *
 *
 * @category  ef
 * @package   core
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2017 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class core_SystemLock
{
    // Предпазна граница за един пакет без подновяване, вкл. при увиснал PHP процес.
    const SETUP_MAX_IDLE = 600;

    public static $isLocked = false;
    
    
    /**
     * Връща пътя към временния файл
     */
    public static function getPath()
    {
        $file = str_replace('/', DIRECTORY_SEPARATOR, EF_TEMP_PATH . '/' . 'systemLock_' . md5(__FILE__) . '.txt');
        
        return $file;
    }
    
    
    /**
     * Запис в стъп-лога
     */
    public static function block($msg, $time = BGERP_SYSTEM_LOCK_TIME)
    {
        $setupLockFile = self::getPath();
        $startTime = time();
        
        if (file_exists($setupLockFile) && ($str = file_get_contents($setupLockFile))) {
            $lockParts = explode("\n", $str, 3);
            $startTimeEx = $lockParts[0] ?? null;
            if ($startTimeEx > 0 && ($startTime - $startTimeEx) < $time * 1.2) {
                // $startTime = $startTimeEx;
            }
        }
        
        @file_put_contents($setupLockFile, "{$startTime}\n{$time}\n{$msg}");
        
        self::$isLocked = true;
    }
    
    
    /**
     * Изчиства файла за сетъп-лог
     */
    public static function remove()
    {
        if (self::$isLocked) {
            $setupLockFile = self::getPath();
            @unlink(realpath($setupLockFile));
            self::$isLocked = false;
        }
    }
    
    
    /**
     * Дали сетъп-лога е активен и не трябва да се изпълняват ивенти?
     */
    public static function isBlocked()
    {
        $setupLockFile = self::getPath();
        if (file_exists($setupLockFile)) {
            clearstatcache(true, $setupLockFile);
            $at = time() - filemtime($setupLockFile);

            $lockParts = explode("\n", (string) file_get_contents($setupLockFile), 3);
            $startTime = $lockParts[0] ?? null;
            $lockTime = $lockParts[1] ?? null;
            $msg = $lockParts[2] ?? null;
            
            if (!$lockTime > 0) {
                $lockTime = BGERP_SYSTEM_LOCK_TIME;
            }
            
            if ($at >= 0 && $at < $lockTime) {
                
                return true;
            } elseif ($at >= $lockTime && $at < self::SETUP_MAX_IDLE
                && (int) $lockTime === (int) BGERP_SYSTEM_LOCK_TIME && self::initializationRunning()) {
                return true;
            } elseif (abs($at) > BGERP_SYSTEM_LOCK_TIME * 30) {
                self::remove();
            }
        }
    }


    /**
     * Само след обичайния срок и само при инициализация. Останал файл след срив
     * не означава, че има процес. Читателят никога не чака и не подновява срока.
     */
    private static function initializationRunning()
    {
        if (!defined('EF_SETUP_LOG_PATH') || @file_get_contents(EF_SETUP_LOG_PATH . '.result') !== 'running') {
            return false;
        }
        $file = @fopen(EF_SETUP_LOG_PATH . '.lock', 'rb');
        if (!$file) {
            return false;
        }
        try {
            return !flock($file, LOCK_SH | LOCK_NB, $busy) && $busy === 1;
        } finally {
            fclose($file);
        }
    }
    
    
    /**
     * Дали сетъп-лога е активен и не трябва да се изпълняват ивенти?
     */
    public static function stopIfBlocked()
    {
        if (self::isBlocked()) {
            $setupLockFile = self::getPath();
            $lockParts = explode("\n", (string) file_get_contents($setupLockFile), 3);
            $startTime = $lockParts[0] ?? null;
            $lockTime = $lockParts[1] ?? null;
            $msg = $lockParts[2] ?? null;
            header('HTTP/1.1 503 Service Temporarily Unavailable');
            header('Status: 503 Service Temporarily Unavailable');
            header('Retry-After: ' . ($lockTime + 100));
            
            $refresh = '';
            if (strtoupper($_SERVER['REQUEST_METHOD']) == 'GET') {
                $refresh = '<meta http-equiv="refresh" content="1">';
            }
            
            if (is_numeric($lockTime) && is_numeric($startTime)) {
                $leftMin = round(($lockTime - (time() - $startTime)) / 60);
            } else {
                $leftMin = 0;
            }
            
            if ($leftMin == 1) {
                $after = 'минута';
                $afterEn = 'а minute';
            } elseif ($leftMin > 1) {
                $after = "{$leftMin} минути";
                $afterEn = "{$leftMin} minutes";
            } else {
                $after = 'малко';
                $afterEn = 'a while';
            }
            
            if (Mode::get('screenMode') == 'wide') {
                $style = 'left:50%;-webkit-transform: translate(-50%, -50%); transform: translate(-50%, -50%);';
            } else {
                $style = 'left:40%;-webkit-transform: translate(-35%, -50%); transform: translate(-35%, -50%);';
            }
            
            echo "<html><head>
                    <meta name='viewport' content='width=device-width'>
                    <meta charset=\"UTF-8\">
                    {$refresh}</head>
                    <body bgcolor='#000'><div style='font-family: Verdana,Geneva,sans-serif;color:white;position:fixed;top:50%;" . $style , " '>
                    <h1 style='border-bottom:solid 3px white;padding-bottom:10px;'>bgERP system maintenance</h1>
                    <h2>We'll be back in {$afterEn}...</h2>
                    <h2>Ще сме на разположение след {$after}...</h2>
                    <p>{$msg}</p>
                    </div></body>";
            flush();
            die;
        }
    }
}
