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
        $cutoff = time() - core_Os::TEMP_WORK_MAX_AGE;
        $before = dt::timestamp2Mysql($cutoff);

        // Only expire metadata here. The filesystem sweep rechecks every entry before removal.
        $tempPath = fconv_Setup::get('TEMP_PATH');
        $query = $this->getQuery();
        $query->where(array("#createdOn <= '[#1#]'", $before));
        $query->show('id,processId');
        $expired = array();
        while ($rec = $query->fetch()) {
            if (preg_match('/^[a-zA-Z0-9]+$/D', $rec->processId) &&
                core_Os::conversionIsActive($tempPath . '/' . $rec->processId, $cutoff)) {
                continue;
            }
            $expired[] = (int) $rec->id;
        }

        $delCnt = 0;
        foreach (array_chunk($expired, 500) as $ids) {
            $delCnt += $this->delete('#id IN (' . implode(',', $ids) . ')');
        }

        $this->logNotice('Изтрити записи - ' . $delCnt);
    }
}
