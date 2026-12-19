<?php


/**
 * Показва стартираните процеси
 *
 *
 * @category  vendors
 * @package   fconv
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2012 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fconv_Processes extends core_Manager
{
    /**
     * Заглавие на модула
     */
    public $title = 'Стартирани процеси';
    
    
    public $loadList = 'fconv_Wrapper, plg_Created';
    
    
    /**
     * Дължина на манипулатора за processId
     */
    const FCONV_HANDLER_LEN = 8;
    
    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD(
            'processId',
            'varchar(' . static::FCONV_HANDLER_LEN . ')',
            array('notNull' => true, 'caption' => 'Манипулатор')
        );
        
        $this->FLD('script', 'blob(70000)', 'caption=Скрипт,tdClass=td-clamp');
        
        $this->FLD('timeOut', 'int', array('notNull' => true, 'caption' => 'Продължителност'));
        
        $this->FLD('callBack', 'varchar(128)', array('caption' => 'Функция'));
        
        // $this->dbEngine = 'InnoDB';
    }
    
    
    /**
     * Добавя запис в модела с подадените данни, които после ще послужат за callBack
     *
     * @param string $processId
     * @param string $script
     * @param float  $time
     * @param string $timeoutCallback
     */
    public static function add($processId, $script, $time = 2, $timeoutCallback = '')
    {
        $rec = new stdClass();
        $rec->processId = $processId;
        $rec->script = $script;
        $rec->timeOut = $time;
        $rec->callBack = $timeoutCallback;
        
        self::save($rec);
    }
    
    
    /**
     * Извиква подадената callBack функция
     *
     * @param string $pid
     * @param string $func
     *
     * @return bool
     */
    public static function runCallbackFunc($pid, $func)
    {
        $rec = self::fetch(array("#processId = '[#1#]'", $pid));
        
        if (!is_object($rec)) {
            exit(1);
        }
        
        $script = unserialize($rec->script);
        $funcArr = explode('::', $func);
        $object = cls::get($funcArr[0]);
        $method = $funcArr[1];
        $result = call_user_func_array(array($object, $method), array($script));
        
        if ($result) {
            if (core_Os::deleteDir($script->tempDir)) {
                fconv_Processes::delete(array("#processId = '[#1#]'", $pid));
                
                return true;
            }
        }
    }
    
    
    /**
     * Връща уникален идентификатор на процеса
     *
     * @return string - Уникален `processId`
     */
    public static function getProcessId()
    {
        // Шаблона
        $pattern = str_repeat('*', static::FCONV_HANDLER_LEN);
        
        // Опитваме се да генерираме уникално id
        do {
            $processId = str::getRand($pattern);
        } while (static::fetch(array("#processId = '[#1#]'", $processId)));
        
        return $processId;
    }
    
    
    /**
     * Екшън за http callback от ОС скрипт
     * Получава управлението от шел скрипта и взема резултата от зададената функция.
     * Ако е TRUE тогава изтрива записите от таблицата за текущото конвертиране и
     * съответната директория.
     */
    public function act_CallBack()
    {
        Request::setProtected('pid, func');
        
        $pid = Request::get('pid');
        $func = Request::get('func');
        
        expect($pid && $func);
        
        return self::runCallbackFunc($pid, $func);
    }
    
    
    /**
     * Подготовка на филтър формата
     *
     * @param fconv_Processes $mvc
     * @param StdClass        $res
     * @param StdClass        $data
     */
    protected static function on_AfterPrepareListFilter($mvc, $res, $data)
    {
        // Сортиране на записите по num
        $data->query->orderBy('createdOn', 'DESC');
    }
    
    
    /**
     * Изтриване на старите записи
     */
    function cron_DeleteOldProcesses()
    {
        $before = dt::subtractSecs(86400);
        
        // Папката на процеса си отива със записа, а не след общия срок на временните файлове
        $tempPath = realpath(fconv_Setup::get('TEMP_PATH'));
        $query = $this->getQuery();
        $query->where(array("#createdOn <= '[#1#]'", $before));
        $query->show('script');
        while ($tempPath && ($rec = $query->fetch())) {
            $script = @unserialize($rec->script ?? '');
            $tempDir = is_object($script) ? rtrim((string) ($script->tempDir ?? ''), '/\\') : '';
            if ($tempDir === '') {
                continue;
            }
            foreach (array($tempDir, $tempDir . '.magick') as $dir) {
                $realDir = realpath($dir);
                if ($realDir && strpos($realDir, $tempPath . DIRECTORY_SEPARATOR) === 0) {
                    core_Os::deleteDir($realDir);
                }
            }
        }
        
        $delCnt = $this->delete(array("#createdOn <= '[#1#]'", $before));
        
        $this->logNotice('Изтрити записи - ' . $delCnt);
    }
}
