<?php


/**
 * Четене и записване на локални файлове
 *
 *
 * @category  bgerp
 * @package   backup
 *
 * @author    Dimitar Minekov <mitko@extrapack.com>
 * @copyright 2006 - 2014 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Архивиране
 */
class backup_Start extends core_Manager
{
    /**
     * Заглавие
     */
    public $title = 'Стартира архивиране';
    
    
    /**
     * Име на семафора за стартиран процес на бекъп
     */
    private static $lockFileName;
    private static $conf;
    private static $backupFileName;
    private static $binLogFileName;
    private static $metaFileName;
    private static $storage;
    private static $confFileName;
    private static $initialized = false;
    
    
    /**
     * Дали семафорът е вдигнат от текущия процес
     */
    private static $hasLock = false;
    
    
    /**
     * Инициализиране на обекта
     */
    public function init($array = array())
    {
        self::initialize();
    }
    
    
    /**
     * Инициализация при статичните извиквания
     */
    private static function initialize()
    {
        if (self::$initialized) {
            
            return;
        }
        
        self::$lockFileName = EF_TEMP_PATH . '/backupLock' . substr(md5(EF_USERS_PASS_SALT . EF_SALT), 0, 5) . '.tmp';
        self::$conf = core_Packs::getConfig('backup');
        $now = date('Y_m_d_H_i');
        self::$backupFileName = self::$conf->BACKUP_PREFIX . '_' . EF_DB_NAME . '_' . $now . '.full.' . self::getCompressor();
        self::$metaFileName = self::$conf->BACKUP_PREFIX . '_bgERP_backup_META';
        self::$confFileName = self::$conf->BACKUP_PREFIX . '_conf.tar.gz';
        self::$storage = core_Cls::get('backup_' . self::$conf->BACKUP_STORAGE_TYPE);
        self::$initialized = true;
    }
    
    
    /**
     * Стартиране на пълното архивиране на MySQL-a
     */
    private static function full()
    {
        // Копието е със същото хранилище и префикс - би презаписало или изтрило истинския бекъп
        if (defined('DEV_SERVER') && (DEV_SERVER === true)) {
            return 'Тестова инсталация - бекъпът е спрян';
        }

        $me = cls::get('backup_Setup');
        $confErr = $me->checkConfig(true);
        if (!is_null($confErr)) {
            self::logErr($confErr);
            
            return ('Грешка в конфигурацията!');
        }
        
        if (!self::lock()) {
            self::logWarning('Full Backup не може да вземе Lock!');
            
            shutdown();
        }
        
        // Сваляме мета файла с описанията за бекъпите, преди да блокираме системата
        $metaPath = EF_TEMP_PATH . '/' . self::$metaFileName;
        if (self::$storage->getFile(self::$metaFileName, $metaPath)) {
            $metaArr = @unserialize(file_get_contents($metaPath));
        } elseif (self::$storage->isMissing(self::$metaFileName)) {
            // Първи архив
            $metaArr = array();
        } else {
            // Нов мета файл би заличил описанията на старите архиви
            self::logErr('ГРЕШКА при сваляне на метафайла! Ако това е първи архив в S3, са нужни права s3:ListBucket');
            self::unLock();
            
            shutdown();
        }
        
        if (!is_array($metaArr)) {
            self::logErr('Лоша информация в метафайла!');
            self::unLock();
            
            shutdown();
        }
        
        // Заключваме цялата система
        core_SystemLock::block('Процес на архивиране на данните', 1800); // 30 мин.
        try {
            self::dumpCompressed(array('mysqldump', '-h' . EF_DB_HOST, '--max_allowed_packet=512M',
                '--lock-tables', '--flush-logs', '--master-data=2', '-u' . self::$conf->BACKUP_MYSQL_USER_NAME,
                '-p' . self::$conf->BACKUP_MYSQL_USER_PASS, EF_DB_NAME),
                EF_TEMP_PATH . '/' . self::$backupFileName);
        } catch (Throwable $e) {
            $failure = $e;
        } finally {
            core_SystemLock::remove();
        }

        if (isset($failure)) {
            self::logErr('Грешка при FullBackup: ' . $failure->getMessage());
            self::unLock();
            
            shutdown();
        }
        
        $db = self::getDb();
        $dumpPath = EF_TEMP_PATH . '/' . self::$backupFileName;
        
        // Binlog-овете преди дъмпа се съдържат в него. Трием ги чак след качването му,
        // за да може при неуспех да продължи веригата на предишния архив
        $startBinLog = self::getStartBinLog($dumpPath);
        $binLogs = self::getBinLogs($db);
        $startKey = array_search($startBinLog, $binLogs, true);
        if (!$startBinLog || $startKey === false) {
            self::logErr('Не може да се определи началният binlog на пълния бекъп!');
            @unlink($dumpPath);
            self::unLock();
            
            shutdown();
        }
        
        // Ако има дефинирана парола криптираме файловете с данните
        if (self::$conf->BACKUP_CRYPT == 'yes') {
            self::$backupFileName = self::crypt(self::$backupFileName);
        }
        
        // Добавяме нов запис за пълния бекъп
        $metaArr['backup'][][0] = self::$backupFileName;
        $metaArr['backupInfo']['CORE_LAST_DB_VERSION'] = core_Setup::get('LAST_DB_VERSION');
        $metaArr['backupInfo']['CORE_CODE_VERSION'] = core_Setup::get('CODE_VERSION');
        $metaArr['backupInfo']['BGERP_GIT_BRANCH'] = BGERP_GIT_BRANCH;
        if(defined('BGERP_PRIVATE_GIT_BRANCH')) {
            $metaArr['backupInfo']['PRIVATE_GIT_BRANCH'] = BGERP_PRIVATE_GIT_BRANCH;
        }
        $metaArr['backupInfo']['EF_DB_NAME'] = EF_DB_NAME;
        $dbRes = $db->query("SELECT SUM(TABLE_ROWS) AS rowsDb FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = '" . EF_DB_NAME. "'");
        $tableRows = $db->fetchArray($dbRes);
        $metaArr['backupInfo']['rowsDb'] = $tableRows['rowsDb'];
        $metaArr['backupInfo']['confFileName'] = self::$confFileName;
        
        // Бинлоговете преди дъмпа не трябва да се архивират към него, дори да не успеем да ги изтрием
        $metaArr['logNames'] = array_slice($binLogs, 0, $startKey);
        file_put_contents(EF_TEMP_PATH . '/' . self::$metaFileName, serialize($metaArr));
        
        // Качваме бекъп-а. Мета файлът е след него, за да не сочи към липсващ архив
        if (!self::upload(self::$backupFileName) || !self::upload(self::$metaFileName)) {
            self::unLock();
            
            shutdown();
        }
        
        // Изтриваме бекъп-а от temp-a и metata
        unlink(EF_TEMP_PATH . '/' . self::$backupFileName);
        unlink(EF_TEMP_PATH . '/' . self::$metaFileName);
        
        try {
            $db->query("PURGE BINARY LOGS TO '" . $db->escape($startBinLog) . "'");
        } catch (core_exception_Db $e) {
            self::logWarning('Архивът е качен, но старите binlog-ове не са изтрити: ' . $e->getMessage());
        }
        
        if (!self::saveConf()) {
            self::unLock();
            
            return 'Грешка при архивиране на конфигурацията!';
        }
        
        self::logInfo('FULL Backup OK!');
        self::unLock();
        
        return 'FULL Backup OK!';
    }
    
    
    /**
     * С какво се компресират архивите: zstd, а ако го няма на сървъра - gzip
     *
     * @return string - разширението на файла: zst или gz
     */
    private static function getCompressor()
    {
        static $ext;
        
        if (!isset($ext)) {
            @exec('zstd --version 2>&1', $output, $returnVar);
            $ext = ($returnVar === 0) ? 'zst' : 'gz';
        }
        
        return $ext;
    }
    
    
    /**
     * Записва изхода на команда, компресиран според разширението на файла (zst или gz)
     * Файлът се появява под крайното си име само ако и двата процеса са успешни
     *
     * @param array  $command - команда и аргументите ѝ
     * @param string $path    - път до крайния файл
     *
     * @throws RuntimeException
     */
    private static function dumpCompressed($command, $path)
    {
        $compress = (substr($path, -4) === '.zst') ? array('zstd', '-q', '-c') : array('gzip', '-1', '-c');
        $tmp = $path . '.part';
        
        try {
            $errors = tmpfile();
            $out = fopen($tmp, 'wb');
            if (!$errors || !$out) {
                throw new RuntimeException('Не може да се създаде временен файл');
            }
            
            $dump = proc_open($command, array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => $errors), $pipes);
            if (!$dump) {
                throw new RuntimeException("Не може да се стартира {$command[0]}");
            }
            
            $zip = proc_open($compress, array(0 => $pipes[1], 1 => $out, 2 => $errors), $zipPipes);
            
            // Затваряме нашия край, за да не увисне командата, ако компресирането спре преждевременно
            fclose($pipes[1]);
            fclose($out);
            $zipStatus = $zip ? proc_close($zip) : -1;
            $dumpStatus = proc_close($dump);
            
            if ($dumpStatus !== 0 || $zipStatus !== 0) {
                rewind($errors);
                throw new RuntimeException("{$command[0]} ({$dumpStatus}), {$compress[0]} ({$zipStatus}): " . fread($errors, 2048));
            }
            
            // Празен вход дава валиден архив от десетина-двайсет байта
            if (filesize($tmp) < 32) {
                throw new RuntimeException("{$command[0]} не върна данни");
            }
            
            if (!rename($tmp, $path)) {
                throw new RuntimeException('Не може да се запише компресираният файл');
            }
        } finally {
            @unlink($tmp);
        }
    }
    
    
    /**
     * Качва файл от временната директория в сториджа
     * При неуспех логва грешка, а локалният файл остава
     *
     * @param string $fileName
     *
     * @return bool
     */
    private static function upload($fileName)
    {
        if (self::$storage->putFile(EF_TEMP_PATH . '/' . $fileName)) {
            
            return true;
        }
        
        self::logErr("ГРЕШКА при качване на {$fileName} в backup_" . self::$conf->BACKUP_STORAGE_TYPE);
        
        return false;
    }
    
    
    /**
     * Връзка към MySQL с потребителя за бекъп
     *
     * @return core_Db
     */
    private static function getDb()
    {
        return cls::get(
            'core_Db',
            array('dbUser' => self::$conf->BACKUP_MYSQL_USER_NAME,
                'dbHost' => EF_DB_HOST,
                'dbPass' => self::$conf->BACKUP_MYSQL_USER_PASS,
                'dbName' => 'information_schema')
        );
    }
    
    
    /**
     * Имената на наличните бинлогове, от най-стария към най-новия
     *
     * @param core_Db $db
     *
     * @return array
     */
    private static function getBinLogs($db)
    {
        $res = array();
        $dbRes = $db->query('SHOW MASTER LOGS');
        while ($logName = $db->fetchArray($dbRes)) {
            $res[] = $logName['Log_name'];
        }
        
        return $res;
    }
    
    
    /**
     * Името на бинлога, от който започват промените след дъмпа
     * mysqldump --master-data=2 го записва като коментар в началото на файла
     *
     * @param string $path
     *
     * @return string|null
     */
    private static function getStartBinLog($path)
    {
        $unzip = (substr($path, -4) === '.zst') ? 'zstd -dc' : 'gunzip -c';
        $head = (string) shell_exec($unzip . ' < ' . escapeshellarg($path) . ' 2>/dev/null | head -c 65536');
        
        return preg_match("/(?:MASTER|SOURCE)_LOG_FILE='([^']+)'/", $head, $matches) ? $matches[1] : null;
    }
    
    
    /**
     * Взимане на МЕТА данните
     *
     * @return array
     */
    private static function getMETA()
    {
        // 1. сваля се метафайла
        if (!self::$storage->getFile(self::$metaFileName, EF_TEMP_PATH . '/' . self::$metaFileName)) {
            // Ако го няма - пропускаме - не е минал пълен бекъп
            self::logErr('ГРЕШКА при сваляне на метафайла!');
            self::unLock();
            
            shutdown();
        } else {
            $metaArr = unserialize(file_get_contents(EF_TEMP_PATH . '/' . self::$metaFileName));
        }
        
        return $metaArr;
    }
    
    
    /**
     * Съхраняване на бинарния лог на MySQL-a
     */
    private static function binLog()
    {
        // Копието е със същото хранилище и префикс - би презаписало или изтрило истинския бекъп
        if (defined('DEV_SERVER') && (DEV_SERVER === true)) {
            return 'Тестова инсталация - бекъпът е спрян';
        }

        if (!self::lock()) {
            self::logWarning('BinLog не може да вземе Lock.');
            
            shutdown();
        }
        
        $metaArr = self::getMETA();
        
        if (!is_array($metaArr)) {
            self::logErr('Лоша информация в метафайла!');
            self::unLock();
            
            shutdown();
        }
        
        // 2. взима списъка с имената на бинлоговете
        $db = self::getDb();
        $binLogs = self::getBinLogs($db);
        
        // 3. флъшваме лог-а
        $db->query('FLUSH LOGS');
        
        $ungetedBinLogs = array_diff($binLogs, (array) ($metaArr['logNames'] ?? array()));
        
        // 4. взимаме съдържанието на binlogo-вете в temp-a, компресираме го и го качваме в сториджа
        foreach ($ungetedBinLogs as $binLogFileName) {
            $binLogArchive = self::$conf->BACKUP_PREFIX . '_' . EF_DB_NAME . '_' . $binLogFileName . '.' . self::getCompressor();
            
            try {
                self::dumpCompressed(array('mysqlbinlog', '--database=' . EF_DB_NAME, '--read-from-remote-server',
                    '-u' . self::$conf->BACKUP_MYSQL_USER_NAME, '-p' . self::$conf->BACKUP_MYSQL_USER_PASS,
                    $binLogFileName, '-h' . EF_DB_HOST),
                    EF_TEMP_PATH . '/' . $binLogArchive);
            } catch (RuntimeException $e) {
                self::logErr('ГРЕШКА при mysqlbinlog: ' . $e->getMessage());
                self::unLock();
                
                shutdown();
            }
            
            // 5. Ако има дефинирана парола криптираме файловете с данните
            if (self::$conf->BACKUP_CRYPT == 'yes') {
                $binLogArchive = self::crypt($binLogArchive);
            }
            
            // 6. добавя се инфо за бинлога
            $maxKey = max(array_keys($metaArr['backup']));
            $metaArr['backup'][$maxKey][] = $binLogArchive;
            $metaArr['logNames'][] = $binLogFileName;
            file_put_contents(EF_TEMP_PATH . '/' . self::$metaFileName, serialize($metaArr));
            
            // 7. Качва се binlog-a, а след него и мета файла
            // При неуспех бинлогът не е отбелязан в сториджа и се архивира отново при следващото пускане
            if (!self::upload($binLogArchive) || !self::upload(self::$metaFileName)) {
                self::unLock();
                
                shutdown();
            }
            
            // 8. Изтриваме бекъп-а от temp-a и metata
            unlink(EF_TEMP_PATH . '/' . $binLogArchive);
            unlink(EF_TEMP_PATH . '/' . self::$metaFileName);
        }
        
        self::logInfo('binLog Backup OK!');
        self::unLock();
        
        return 'binLog Backup OK!';
    }
    
    
    /**
     * Почистване на стария бекъп
     */
    private static function clean()
    {
        // Копието е със същото хранилище и префикс - би презаписало или изтрило истинския бекъп
        if (defined('DEV_SERVER') && (DEV_SERVER === true)) {
            return 'Тестова инсталация - бекъпът е спрян';
        }

        if (!self::lock()) {
            self::logWarning('Clean не може да вземе Lock.');
            
            shutdown();
        }
        
        // Взимаме мета данните
        $metaArr = self::getMETA();
        
        if (countR($metaArr['backup']) > self::$conf->BACKUP_CLEAN_KEEP) {
            // Има нужда от почистване
            $garbage = array_slice($metaArr['backup'], 0, countR($metaArr['backup']) - self::$conf->BACKUP_CLEAN_KEEP);
            $keeped['backup'] = array_slice($metaArr['backup'], countR($metaArr['backup']) - self::$conf->BACKUP_CLEAN_KEEP, countR($metaArr['backup']));
            $keeped['logNames'] = $metaArr['logNames'] ?? array();
            $keeped['backupInfo'] = $metaArr['backupInfo'];
            file_put_contents(EF_TEMP_PATH . '/' . self::$metaFileName, serialize($keeped));
            
            // Качваме МЕТАТ-а в сториджа. Ако не успеем, старата мета още сочи към файловете за изтриване
            if (!self::upload(self::$metaFileName)) {
                self::unLock();
                
                return;
            }
            
            // Отключваме бекъп-а, защото изтриването на файлове може да е бавна операция
            self::unLock();
        } else {
            // Нямаме работа по изтриване
            self::unLock();
            self::logInfo('Нищо за изтриване.');
            
            return;
        }
        
        // Изтриваме боклука
        $cnt = 0;
        
        foreach ($garbage as $backups) {
            foreach ($backups as $fileName) {
                self::$storage->removeFile($fileName);
                $cnt++;
            }
        }
        self::logInfo("Успешно изтрити {$cnt} файла.");
    }
    
    
    /**
     * Запазва конфигурация на bgERP
     *
     * @return bool
     */
    private static function saveConf()
    {
        // Копието е със същото хранилище и префикс - би презаписало или изтрило истинския бекъп
        if (defined('DEV_SERVER') && (DEV_SERVER === true)) {
            return false;
        }

        $traceArr = debug_backtrace();
        $maxKey = max(array_keys($traceArr));
        
        // Директорията от където се изпълнява скрипта
        $confFiles = array();
        $confFiles[] = ' ' . dirname($traceArr[$maxKey]['file']) . '/index.cfg.php';
        $confFiles[] = ' ' . EF_CONF_PATH . '/' . EF_APP_NAME . '.cfg.php';
        
        $cmd = 'tar cfvz ' . EF_TEMP_PATH . '/' . self::$confFileName;
        
        foreach ($confFiles as $file) {
            $cmd .= $file;
        }
        
        exec($cmd, $output, $returnVar);
        
        if ($returnVar !== 0) {
            self::logErr('Лоша tar и/или gzip конфигурация!');
            
            shutdown();
        }
        
        // Ако има дефинирана парола криптираме файловете с данните
        if (self::$conf->BACKUP_CRYPT == 'yes') {
            self::$confFileName = self::crypt(self::$confFileName);
        }
        
        $res = self::upload(self::$confFileName);
        
        // Съдържа пароли, а оригиналите са на сървъра - не го оставяме в temp-a
        @unlink(EF_TEMP_PATH . '/' . self::$confFileName);
        
        return $res;
    }
    
    
    /**
     * Криптира зададен файл в темп директорията
     * със зададената парола и изтрива оригинала
     *
     * @param string $fileName
     *
     * @return string - името на новия файл
     */
    private static function crypt($fileName)
    {
        $command = 'openssl enc -aes-256-cbc -in '
        . EF_TEMP_PATH . '/' . $fileName .
        ' -out ' . EF_TEMP_PATH . '/' . $fileName . '.enc' . ' -k '
        . self::$conf->BACKUP_PASS . ' 2>&1';
        
        $output = array();
        exec($command, $output, $returnVar);
        
        if ($returnVar !== 0) {
            $err = implode(',', $output);
            self::logErr("ГРЕШКА при криптиране!: {$err}");
            self::unLock();
            
            shutdown();
        } else {
            // Разкарваме некриптирания файл
            @unlink(EF_TEMP_PATH . '/' . $fileName);
        }
        
        return $fileName . '.enc';
    }
    
    
    /**
     * Запазва файлове от fileMan-a
     *
     * @return bool
     */
    private static function saveFileMan()
    {
        // Копието е със същото хранилище и префикс - би презаписало или изтрило истинския бекъп
        if (defined('DEV_SERVER') && (DEV_SERVER === true)) {
            return ;
        }

        $unArchived = fileman_Data::getUnArchived(self::$conf->BACKUP_FILEMAN_COUNT_FILES);
        $failed = array();
        
        foreach ($unArchived as $fileObj) {
            if (file_exists($fileObj->path)) {
                if (self::$storage->putFile($fileObj->path, BACKUP_FILEMAN_PATH)) {
                    fileman_Data::setArchived($fileObj->id);
                } else {
                    // Остава неархивиран, за да се опита отново при следващото пускане
                    $failed[] = $fileObj->path;
                }
            } else {
                self::logWarning("backup: несъществуващ файл във файлмен-а: {$fileObj->path}");
            }
        }
        
        // Общ запис, за да не се пълни логът, докато сториджът е недостъпен
        if ($failed) {
            self::logErr('backup не записва ' . countR($failed) . ' файла в backup_' . self::$conf->BACKUP_STORAGE_TYPE
                . ', ще се опита отново: ' . implode(', ', array_slice($failed, 0, 5)));
        }
    }
    
    
    /**
     * Вдига семафор за стартиран бекъп
     * Връща false ако семафора е вече вдигнат
     *
     * @return bool
     */
    private static function lock()
    {
        if (self::isLocked()) {
            
            return false;
        }
        
        if (!touch(self::$lockFileName)) {
            
            return false;
        }
        
        self::$hasLock = true;
        
        // finally не се изпълнява при exit и фатална грешка, затова отключваме в края на процеса
        register_shutdown_function(function () {
            if (self::$hasLock) {
                self::unLock();
            }
        });
        
        return true;
    }
    
    
    /**
     * Смъква семафора на бекъп-а
     *
     * @return bool
     */
    public static function unLock()
    {
        self::initialize();
        
        self::$hasLock = false;
        $res = false;
        
        if (file_exists(self::$lockFileName)) {
            $res = @unlink(self::$lockFileName);
        }
        
        return $res;
    }
    
    
    /**
     * Показва състоянието на семафора за бекъп
     *
     * @return bool
     */
    public static function isLocked()
    {
        self::initialize();
        
        // Ако заключването е по голямо от 120 мин отключваме backup-a
        if (file_exists(self::$lockFileName)) {
            if (time() - filemtime(self::$lockFileName) > 120 * 60) {
                self::unLock();
            }
        }
        
        return file_exists(self::$lockFileName);
    }
    
    
    /**
     * Стартиране от крон-а
     *
     * Прави пълен backup през крона
     */
    public static function cron_Full()
    {
        self::full();
    }
    
    
    /**
     * Прави binLog по крон
     */
    public static function cron_BinLog()
    {
        self::binLog();
    }
    
    
    /**
     * Изчиства старите beckup-пи чрез крон
     */
    public static function cron_Clean()
    {
        self::clean();
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function cron_FileMan()
    {
        self::saveFileMan();
    }
    
    
    /**
     * Методи за извикване през WEB
     *
     * Прави пълен backup
     */
    public function act_Full()
    {
        $this->initialize();
        
        return $this->full();
    }
    
    
    /**
     * Прави binLog през Web
     */
    public function act_BinLog()
    {
        self::initialize();
        
        return self::binLog();
    }
    
    
    /**
     * Изчиства старите beckup-пи през Web
     */
    public function act_Clean()
    {
        self::initialize();
        
        return self::clean();
    }
    
    
    /**
     * Запазва конфигурационните файлове на bgerp-a
     */
    public function act_SaveConf()
    {
        self::initialize();
        
        return self::saveConf() ? 'Конфигурацията е архивирана' : 'Грешка при архивиране на конфигурацията!';
    }
    
    
    /**
     * Връща линк към подадения обект
     * Тук нямаме обект - предефинираме я за да се излиза коректно име в лог-а на класа
     *
     * @param int $objId
     *
     * @return core_ET
     */
    public static function getLinkForObject($objId)
    {
        return new ET(get_called_class());
    }
}
