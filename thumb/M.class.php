<?php


/**
 * Клас 'thumb_M' - Контролер за умалени изображения
 *
 *
 * @category  vendors
 * @package   thumb
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 *
 */
class thumb_M extends core_Mvc
{
    const WARM_UP_SECONDS = 2;

    /** Пазим само параметрите, без оригиналите и GD ресурсите. */
    private $pendingThumbnails = array();


    /**
     * Масив с файлове за оптимизиране от външни програми
     *
     * $path => $type
     */
    public $forOptimization = array();
    
    
    /**
     * Имидж, който е бил зареден през екшъна
     */
    protected $thumb;


    public function queueThumbnail($path, $arguments)
    {
        $this->pendingThumbnails[$path] = $arguments;
    }
    
    
    public function act_R()
    {
        $id = Request::get('t');
        
        // Премахва фиктивното файлово разширение
        list($id, $ext) = explode('.', $id ?? '') + array('', '');
        
        // Повреден или чужд линк
        $arguments = core_Crypt::decodeVar($id, thumb_Img::getCryptKey());
        expect404($arguments);
        
        $thumb = new thumb_Img($arguments);
        $url = $thumb->getPreviewUrlOverride();
        if ($url !== null) {
            return new Redirect($url);
        }

        // Отложеният адрес може да е останал в кеширан HTML и след фоновия запис.
        if (!empty($arguments['redirectToStatic'])) {
            self::addTypeHeader($ext);
            $path = $thumb->getThumbPath();

            return new Redirect(is_file($path) ? $thumb->getUrl('forced') : $this->generateThumbnail($thumb, $path));
        }

        $this->thumb = $thumb;
        
        if (file_exists($file = $this->thumb->getThumbPath())) {
            $ext = fileman_Files::getExt($file);
            self::addTypeHeader($ext);
            header('Content-Length: ' . filesize($file));
            readfile($file);
            
            shutdown();
        } else {
            self::addTypeHeader($ext);
            
            return new Redirect($this->thumb->getUrl('forced'));
        }
    }


    /**
     * Браузърът може да поиска същата снимка, докато я подготвяме след отговора.
     */
    private function generateThumbnail($thumb, $path, $background = false)
    {
        $lock = 'thumb_' . md5($path);
        $acquired = core_Locks::obtain($lock, 30, 0, 0);
        if (!$acquired) {
            if ($background) {
                return;
            }

            // При неуспешна фонова задача запазваме генерирането при поискване.
            $until = microtime(true) + 1;
            while (!is_file($path) && microtime(true) < $until) {
                usleep(20000);
                clearstatcache(true, $path);
            }
        }

        try {
            clearstatcache(true, $path);

            return $thumb->getUrl('forced');
        } finally {
            if ($acquired) {
                core_Locks::release($lock);
            }
        }
    }


    private function warmUpThumbnails()
    {
        $until = microtime(true) + self::WARM_UP_SECONDS;
        $limit = (int) ini_get('max_execution_time');
        if ($limit > 0) {
            $until = min($until, microtime(true) + $limit - core_Debug::getExecutionTime() - 2);
        }

        foreach ($this->pendingThumbnails as $path => $arguments) {
            if (microtime(true) >= $until) {
                break;
            }

            try {
                $thumb = new thumb_Img($arguments);
                if (!$thumb->canWarmUp() || $thumb->getThumbPath() !== $path) {
                    continue;
                }
                $this->generateThumbnail($thumb, $path, true);
            } catch (Throwable $e) {
                // Грешка в едно превю не бива да спира останалите shutdown обработчици.
                log_System::add('thumb_M', 'Грешка при фоново умаляване: ' . get_class($e), null, 'warning');
            }
        }
        $this->pendingThumbnails = array();
    }
    
    
    /**
     * Добавя хедър за mime тип, в зависимост от разширението на графичния файл
     */
    public static function addTypeHeader($ext)
    {
        $typeByExt = array('jpg' => 'jpeg', 'jpeg' => 'jpeg', 'gif' => 'gif', 'bmp' => 'bmp', 'png' => 'png', 'webp' => 'webp');
        $type = $typeByExt[strtolower($ext ?? '')] ?? null;
        if ($type) {
            header("Content-Type: image/{$type}");
        }
    }
    
    
    /**
     * Изпълнява се на затваряне
     */
    public static function on_Shutdown($mvc)
    {
        if (isset($mvc->thumb)) {
            $mvc->thumb->getUrl('forced');
        }

        if ($mvc->pendingThumbnails) {
            $mvc->warmUpThumbnails();
        }
        
        if (countR($mvc->forOptimization)) {
            $optmizators = arr::make(thumb_Setup::get('OPTIMIZATORS'), true);
            
            foreach ($mvc->forOptimization as $path => $type) {
                foreach ($optmizators as $o) {
                    list($program, $t) = explode('/', $o);
                    $program = trim($program);
                    $t = trim($t);
                    if ($t == $type) {
                        $mvc->execCmd($program, $path);
                    }
                }
            }
        }
    }
    
    
    /**
     *  Изпълнява команда за оптимизиране на графичен файл
     */
    private function execCmd($optimizer, $path)
    {
        $out = array();
        $status = 0;
        $oPath = $path;
        $path = escapeshellarg($path);
        $cmd = constant(strtoupper($optimizer) . '_CMD');
        $cmd = str_replace('[#path#]', $path, $cmd);
        
        static $hashArr = array();
        $cmdHash = md5($cmd);
        if (!empty($hashArr[$cmdHash])) {
            return ;
        }
        $hashArr[$cmdHash] = $cmd;
        
        if (core_Locks::obtain($cmd, 1, 3, 1)) {
            exec($cmd, $out, $status);
            if ($status > 0) {
                $err = implode(' | ', $out);
                log_System::add('thumb_Img', 'Грешка: ' . $cmd  . ' ' . $err, null, 'warning');
                
                wp($this, is_file($oPath), is_readable($oPath), $cmd, $out, $status);
            } else {
                log_System::add('thumb_Img', 'Оптимизирано: ' . $cmd, null, 'debug');
            }
            
            core_Locks::release($cmd);
        } else {
            log_System::add('thumb_Img', 'Прескочено оптимизиране, защото е било заключено: ' . $cmd, null, 'debug');
        }
    }
    
    
    /**
     * Изтриване на кешираните изображения
     */
    public function act_Clear()
    {
        $deleted = core_Os::deleteOldFiles(thumb_Setup::get('IMG_PATH'), 1);
        
        return followRetUrl(null, "Изтрити са|* {$deleted} |файла.");
    }
}
