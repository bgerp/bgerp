<?php


/**
 * Дали да се сетват стойности при всяка заявка.
 * Ако е FALSE, трябва да  се сетнат преди това в настройките
 * SET CHARACTER_SET_RESULTS=utf8, COLLATION_CONNECTION=utf8_bin, CHARACTER_SET_CLIENT=utf8, SQL_MODE = '';"
 */
defIfNot('EF_DB_SET_PARAMS', true);


/**
 * SQL енджина по подразбиране
 * Ако се промени на `InnoDB` в `index.cfg.php` трябва да се сетне `set global innodb_flush_log_at_trx_commit = 0;`,
 * защото оптимизирането на таблиците по крон става много бавно. Или да се спре този процес (`OptimizeTables`).
 */
defIfNot('CORE_SQL_DEFAULT_ENGINE', 'MYISAM');


/**
 * Задава кодировката на базата данни по подразбиране
 */
defIfNot('EF_DB_CHARSET', 'utf8mb4');


/**
 * Задава колацията на базата данни по подразбиране
 */
defIfNot('EF_DB_COLLATION', EF_DB_CHARSET == 'utf8mb4' ? 'utf8mb4_bin' : 'utf8_bin');


/**
 * Задава кодировката на клиента (PHP скрипта) за базата данни по подразбиране
 */
defIfNot('EF_DB_CHARSET_CLIENT', EF_DB_CHARSET);


/**
 * С колко максимално символа да участват в индексите полетата varchar
 */
defIfNot('EF_DB_VARCHAR_INDEX_PREFIX', EF_DB_CHARSET == 'utf8mb4' ? 100 : 255);


/**
 * Път по подразбиране за създаване на репликация
 */
defIfNot('BGERP_SQL_LOG_PATH', false);


/**
 * Бавните заявки над колко секунди да се репортват
 */
defIfNot('CORE_DB_REPORT_SLOW_QUERY_TIME', 1);



/**
 * Клас 'core_Db' - Манипулиране на MySQL-ски бази данни
 *
 *
 * @category  ef
 * @package   core
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class core_Db
{
    /**
     * Името на БД
     *
     * @var string
     */
    public $dbName;


    /**
     * Потребителя към БД
     *
     * @var string
     */
    public $dbUser;
    
    
    /**
     * Парола за БД
     *
     * @var string
     */
    public $dbPass;
    
    
    /**
     * Сървър за БД
     *
     * @var string
     */
    public $dbHost;


    /** Роля на текущата връзка: primary или replica; на репликата се допуска само четене. */
    public $dbRole = 'primary';


    /** Кой е включил репликата - за доклада при опит за запис към нея. */
    public $replicaOwner;


    /** Използвани SQL връзки в текущия хит, без потребители и пароли. */
    public static $debugConnections = array();


    /** Последователен номер за свързване на началото и края на SQL заявките. */
    private static $debugQueryId = 0;


    /**
     * Връзка за възстановяване след временно пренасочване към репликата
     */
    public $__origDbName;
    public $__origDbUser;
    public $__origDbPass;
    public $__origDbHost;


    /**
     *
     */
    public $dbCharset;


    /**
     *
     */
    public $dbCollation;


    /**
     *
     */
    public $dbCharsetClient;


    /**
     *
     */
    public $varcharIndexPrefix;


    /**
     *
     */
    public $query;

    
    /**
     * @var string
     * @access private
     */
    public $link;
    
    
    /**
     * Глобална константа за всички линкове
     */
    public static $links = array();


    /** Само за повторно свързване в текущия процес, извън обектите на мениджърите. */
    private static $linkPasswords = array();


    /**
     * Сесийните настройки на процеса (име => SET заявка): получава ги и всяка връзка, отворена след тях
     */
    protected static $sessionVariables = array();
    
    
    /**
     * Разрешен ли е SQL лога?
     */
    public static $sqlLogEnebled = true;
    
    
    /**
     * Номер на mySQL код за грешка при липсваща таблица
     */
    const MYSQLI_MISSING_TABLE = 1146;
    
    
    /**
     * Номер на mySQL код за грешка при непозната колона в таблица
     */
    const MYSQLI_UNKNOWN_COLUMN = 1054;


    /** Максимален размер в байтове на една SQL заявка в общия debug лог. */
    const DEBUG_QUERY_MAX_LEN = 16384;
    
    
    /**
     * Конструктор на класа
     */
    public function __construct()
    {
        $this->init();
    }
    
    
    /**
     * Инициализиране на обекта
     *
     * @param string $dbName
     * @param string $user
     * @param string $password
     * @param string $host
     */
    public function init($params = array())
    {
        $this->dbName = EF_DB_NAME;
        $this->dbUser = EF_DB_USER;
        $this->dbPass = EF_DB_PASS;
        $this->dbHost = EF_DB_HOST;
        $this->dbCharset = EF_DB_CHARSET;
        $this->dbCollation = EF_DB_COLLATION;
        $this->dbCharsetClient = EF_DB_CHARSET_CLIENT;
        $this->varcharIndexPrefix = EF_DB_VARCHAR_INDEX_PREFIX;
        
        $params = arr::make($params);
        
        foreach ($params as $name => $value) {
            $this->{$name} = $params[$name];
        }
    }
    
    
    /**
     * Свързване със зададената база данни
     *
     * @return resource
     */
    public function connect($forceDb = false)
    {
        if (!isset(self::$links[$this->dbHost][$this->dbUser][$this->dbName]) ||
            !($link = self::$links[$this->dbHost][$this->dbUser][$this->dbName])) {
            // PHP 8.2 се получава exception при грешка, вместо кодът да продължи до if (!$link).
            mysqli_report(MYSQLI_REPORT_OFF);
            $password = $this->dbPass ?? self::$linkPasswords[$this->dbHost][$this->dbUser][$this->dbName] ?? null;
            if (strpos($this->dbHost, ':')) {
                list($host, $port) = explode(':', $this->dbHost);
                $link = new mysqli($host, $this->dbUser, $password, '', $port);
            } else {
                $link = new mysqli($this->dbHost, $this->dbUser, $password);
            }
            
            if ($err = mysqli_connect_errno()) {
                // Грешка при свързване с MySQL сървър
                error(500, $this->dbHost, $err);
            }
            
            // Същият ключ като за връзката. Паролата не трябва да се вижда при bp($this).
            self::$links[$this->dbHost][$this->dbUser][$this->dbName] = $link;
            self::$linkPasswords[$this->dbHost][$this->dbUser][$this->dbName] = $password;
            unset($this->dbPass, $password);
            
            
            if ($forceDb) {
                $res = $link->query("SHOW DATABASES LIKE '{$this->dbName}'");
                if ($res->num_rows == 0) {
                    $res = $link->query("CREATE DATABASE `{$this->dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                }
            }
            
            if (defined('EF_DB_SET_PARAMS') && (EF_DB_SET_PARAMS !== false)) {
                if (defined('EF_SQL_MODE')) {
                    $sqlMode = EF_SQL_MODE;
                } else {
                    $sqlMode = "SQL_MODE = ''";
                }
                $link->query("SET CHARACTER_SET_RESULTS={$this->dbCharset}, COLLATION_CONNECTION={$this->dbCollation}, CHARACTER_SET_CLIENT={$this->dbCharsetClient}, {$sqlMode};");
            }
            
            // Избираме указаната база от данни на сървъра
            if (!$link->select_db("{$this->dbName}")) {
                // Грешка при избиране на база
                $dump = array('mysqlErrCode' => $link->error_list[0]['errno'], 'mysqlErrMsg' => $link->error_list[0]['error'], 'dbName' => $this->dbName, 'dbLink' => $link);
                throw new core_exception_Db('500 @Грешка при избиране на база', 'DB Грешка', $dump);
            }

            // Настройките на процеса важат и за новата връзка (напр. репликата); неподдържаната се пропуска
            foreach (self::$sessionVariables as $sql) {
                $link->query($sql);
            }
        }
        
        return $link;
    }


    /**
     * Задава сесийна настройка на текущата връзка и на всяка друга връзка на процеса - и на отворените,
     * и на отворените след това: core_Manager::forceReplica() пренасочва заявките към отделна връзка
     *
     * @param string     $name  Име на системната променлива
     * @param int|string $value Стойност
     *
     * @return bool Дали текущата връзка я е приела; неприетата не се прилага и към другите
     */
    public function setSessionVariable($name, $value)
    {
        expect(preg_match('/^[a-z_]+$/i', $name), $name);
        $sql = "SET SESSION {$name} = " . (is_numeric($value) ? $value : "'" . $this->escape($value) . "'");
        if ($this->query($sql, true) === false) {

            return false;
        }
        self::$sessionVariables[$name] = $sql;

        $current = self::$links[$this->dbHost][$this->dbUser][$this->dbName] ?? null;
        foreach (self::$links as $users) {
            foreach ($users as $dbs) {
                foreach ($dbs as $link) {
                    if (!$link || $link === $current) {
                        continue;
                    }
                    try {
                        $link->query($sql);
                    } catch (core_exception_Redirect $e) {
                        throw $e;
                    } catch (Throwable $e) {
                        // Прекъсната връзка ще получи настройката при новото свързване
                    }
                }
            }
        }

        return true;
    }
    
    
    /**
     * Затваряне на връзката към базата данни и
     * освобождаване на всички заделени ресурси.
     */
    public function disconnect()
    {
        if ($link = self::$links[$this->dbHost][$this->dbUser][$this->dbName]) {
            $link->close();
            unset(self::$links[$this->dbHost][$this->dbUser][$this->dbName]);
        }
    }
    
    
    /**
     * Изпълнение на SQL заявка.
     *
     * Не е необходимо извикването на {@link DB::connect()} преди това.
     * Ако няма осъществена връзка с базата данни, тази функция се опитва
     * първо да направи връзка и след това да изпълни SQL заявката.
     *
     * @param string $sqlQuery
     * @param bool   $silent      Ако е TRUE, функцията не прекъсва изпълнението на
     *                            скрипта и не отпечатва съобщението за грешка на MySQL.
     *                            В този случай извикващия трябва да провери стойностите на
     *                            {$link DB::errno()} и {@link DB::error()} и да реагира според тях
     * @param bool   $replication дали да се записва заявката в лог файл
     *
     * @return resource
     */
    public function query($sqlQuery, $silent = false, $replication = false, $resultMode = MYSQLI_STORE_RESULT)
    {
        if (isDebug() && ($fnd = Request::get('_bp')) && stripos(preg_replace('!\\s+!', ' ', $sqlQuery), $fnd) !== false) {
            bp($sqlQuery);
        }
        
        // Записите винаги отиват в основната база, дори някъде да е пропуснато unforceReplica()
        if ($this->dbRole === 'replica' && !self::isReadOnlySql($sqlQuery)) {
            $this->blockReplicaWrite($sqlQuery);
        }

        $queryId = ++self::$debugQueryId;
        $connection = $this->getDebugConnectionLabel();
        self::$debugConnections[$connection] = $connection;
        $timer = 'DB::query() [' . $connection . ']';
        $started = DEBUG::getExecutionTime();
        $connected = null;
        $eTime = null;
        $dbRes = false;
        DEBUG::startTimer('DB::query()');
        DEBUG::startTimer($timer);
        DEBUG::log("SQL #{$queryId} BEGIN [{$connection}] " . self::getDebugQuery($sqlQuery));

        $connectStarted = DEBUG::getExecutionTime();
        try {
            $link = $this->connect();
            $connected = DEBUG::getExecutionTime();
            $this->query = $sqlQuery;
            $dbRes = $link->query($sqlQuery, $resultMode);
        } finally {
            $finished = DEBUG::getExecutionTime();
            $connectTime = ($connected ?? $finished) - $connectStarted;
            if ($connected !== null) {
                $eTime = $finished - $connected;
            }
            DEBUG::stopTimer($timer);
            DEBUG::stopTimer('DB::query()');
            DEBUG::log(sprintf('SQL #%d END [%s] status=%s connect=%.5fs query=%s total=%.5fs',
                $queryId, $connection, $dbRes !== false ? 'ok' : 'error', $connectTime,
                $eTime === null ? 'not-started' : sprintf('%.5fs', $eTime), $finished - $started));
        }

        if (defined('MIN_TIME_FOR_DB_QUERY_LOG') && $eTime >= MIN_TIME_FOR_DB_QUERY_LOG) {
          log_Mysql::add($sqlQuery, $eTime);
        }

        $this->checkForErrors('изпълняване на заявка', $silent, $link);
        
        if ($replication && self::$sqlLogEnebled) {
            if ($link->affected_rows > 0 || stripos($sqlQuery, 'truncate') !== false) {
                core_Backup::addSqlLog($sqlQuery);
            }
        }
        
        return $dbRes;
    }


    /**
     * Връща връзката към основната база, ако е пренасочена към репликата
     *
     * @return bool Дали е имало пренасочване
     */
    public function restorePrimary()
    {
        if (!isset($this->__origDbName, $this->__origDbUser, $this->__origDbHost)) {

            return false;
        }

        $this->dbName = $this->__origDbName;
        $this->dbPass = $this->__origDbPass ?? null;
        $this->dbUser = $this->__origDbUser;
        $this->dbHost = $this->__origDbHost;
        unset($this->__origDbHost, $this->__origDbName, $this->__origDbPass, $this->__origDbUser);
        $this->dbRole = 'primary';
        $this->replicaOwner = null;

        return true;
    }


    /**
     * Дали заявката само чете и може да се изпълни на репликата
     *
     * @param string $sqlQuery
     *
     * @return bool
     */
    public static function isReadOnlySql($sqlQuery)
    {
        // Разглеждаме целия SQL, без текстовете и обикновените коментари в него.
        // Изпълнимите коментари и нееднозначните конструкции остават за основната база.
        $tokens = <<<'REGEX'
~'(?:[^'\\]++|\\.|'')*'|"(?:[^"\\]++|\\.|"")*"|`(?:[^`]++|``)*`|/\*.*?\*/|\#[^\r\n]*|--(?=[\x00-\x20])[^\r\n]*|['"`]|/\*~s
REGEX;
        $unsafe = false;
        $sql = preg_replace_callback($tokens, function ($m) use (&$unsafe) {
            $token = $m[0];
            if ($token[0] === '/' || $token[0] === '#' || $token[0] === '-') {
                if ($token === '/*' || preg_match('~^/\*(?:!|M!)~i', $token)) {
                    $unsafe = true;
                }

                return ' ';
            }
            // Обратната наклонена черта е escape символ, освен ако SQL_MODE изрично я изключва
            if (strlen($token) === 1 || (strpos($token, '\\') !== false && self::noBackslashEscapes()) ||
                preg_match('/^(?:GET_LOCK|RELEASE_LOCK|RELEASE_ALL_LOCKS)$/i', trim($token, '`"'))) {
                $unsafe = true;
            }

            return ' ? ';
        }, (string) $sqlQuery);
        if ($unsafe || $sql === null) {

            return false;
        }
        // Допускаме един краен разделител, но не и пакет от заявки.
        $sql = preg_replace('/;\s*$/', '', $sql);
        $head = ltrim($sql, " \t\n\r\0\x0B(");
        if (strpos($sql, ';') !== false) {

            return false;
        }
        if (!preg_match('/^(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|WITH|SET)\b/i', $head, $m)) {

            return false;
        }

        $kind = strtoupper($m[1]);
        // Заключващите четения, именуваните заключвания и записът във файл са за основната база
        if (preg_match('/\bFOR\s+(?:UPDATE|SHARE)\b|\bLOCK\s+IN\s+SHARE\s+MODE\b|\bINTO\s+(?:OUTFILE|DUMPFILE)\b|\b(?:GET_LOCK|RELEASE_LOCK|RELEASE_ALL_LOCKS)\s*\(/i', $sql)) {

            return false;
        }

        if ($kind == 'SET') {
            // Всяко присвояване може да зададе свой обхват, включително след запетая.
            return !preg_match('/\b(?:GLOBAL|PERSIST|PERSIST_ONLY|PASSWORD|ROLE|STATEMENT)\b/i', $sql);
        }

        return !in_array($kind, array('WITH', 'EXPLAIN')) || !preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql);
    }


    /**
     * Дали връзките може да не тълкуват обратната наклонена черта като escape символ
     *
     * @return bool
     */
    protected static function noBackslashEscapes()
    {
        // Без SET при свързване важи режимът на сървъра, който не е известен
        if (!defined('EF_DB_SET_PARAMS') || EF_DB_SET_PARAMS === false) {

            return true;
        }

        return defined('EF_SQL_MODE') && stripos(EF_SQL_MODE, 'NO_BACKSLASH_ESCAPES') !== false;
    }


    /**
     * Връща основната база преди запис, заварен на репликата, и докладва пропуска
     *
     * @param string $sqlQuery
     */
    protected function blockReplicaWrite($sqlQuery)
    {
        static $reported = false;

        $owner = $this->replicaOwner;

        // Без данни за основната база записът не бива да продължи към репликата
        expect($this->restorePrimary(), 'Запис при реплика без данни за основната база', $owner);
        DEBUG::log('Replica write redirected to primary; replica selected by ' . ($owner ?? 'unknown'));

        // Веднъж на хит - достатъчно е, за да се намери пропуснатото unforceReplica()
        if (!$reported) {
            $reported = true;
            wp('Запис при активна реплика - изпълнен е в основната база', array('replicaSelectedBy' => $owner, 'sql' => substr((string) $sqlQuery, 0, 200)));
        }
    }


    /** Сървърът (включително портът) и базата различават и бъдещи реплики. */
    public function getDebugConnectionLabel()
    {
        return $this->dbRole . ' host=' . ($this->dbHost ?? 'unknown') . ' db=' . ($this->dbName ?? 'unknown');
    }


    /** Запазва началото и края на големи заявки, без да променя изпълнявания SQL. */
    protected static function getDebugQuery($sqlQuery)
    {
        $sqlQuery = (string) ($sqlQuery ?? '');
        $length = strlen($sqlQuery);
        if ($length <= self::DEBUG_QUERY_MAX_LEN) {
            return $sqlQuery;
        }
        $marker = "\n... [SQL truncated; original {$length} bytes] ...\n";
        $tailLength = 4096;
        $headLength = self::DEBUG_QUERY_MAX_LEN - $tailLength - strlen($marker);
        $head = substr($sqlQuery, 0, $headLength);
        $tail = substr($sqlQuery, -$tailLength);
        if (preg_match('//u', $sqlQuery)) {
            $head = mb_strcut($sqlQuery, 0, $headLength, 'UTF-8');
            $tail = preg_replace('/^[\x80-\xBF]+/', '', $tail);
        }

        return $head . $marker . $tail;
    }
    
    
    /**
     * Изпълнява многоредова заявка
     */
    public function multyQuery($sqlQueries, $silent = false)
    {
        // Пакетите могат да съдържат записи и промени по схемата: изпълняват се в основната база.
        if ($this->dbRole === 'replica') {
            $this->blockReplicaWrite($sqlQueries);
        }
        $res = array();
        $link = $this->connect();
        $this->query = $sqlQueries;
        if ($link->multi_query($sqlQueries)) {
            do {
                if ($result = $link->store_result()) {
                    while ($row = $result->fetch_row()) {
                        $res = $row;
                    }
                    $result->free();
                }
                if (!$link->more_results()) {
                    break;
                }
            } while ($link->next_result());
        }
        
        $this->checkForErrors('изпълняване на заявка', $silent, $link);
        
        return $res;
    }
    
    
    /**
     * Връща броя записи, върнати от SELECT заявка.
     *
     * @param resource $handle резултат на функцията {@link DB::query()}, извикана със SELECT заявка.
     *
     * @return int
     */
    public function numRows($dbRes)
    {
        $numRows = $dbRes->num_rows;
        
        return $numRows;
    }
    
    
    /**
     * Връща броя на засегнатите редове при последната UPDATE, DELETE, INSERT или REPLACE заявка
     *
     * @return int
     */
    public function affectedRows()
    {
        $link = $this->connect();
        
        return $link->affected_rows;
    }
    
    
    /**
     * Връща id-то (Primary Key) на записа, които е бил последен вмъкнат чрез INSERT заявка.
     *
     * @param resource $handle резултат на функцията {@link DB::query()}, извикана с INSERT заявка.
     *
     * @return mixed
     */
    public function insertId($silent = null)
    {
        $link = $this->connect();
        
        $insertId = $link->insert_id;
        
        $this->checkForErrors('определяне индекса на последния вмъкнат ред', $silent, $link);
        
        return $insertId;
    }
    
    
    /**
     * Връща един запис, под формата на обект
     *
     * @param resource $handle резултат на функцията {@link DB::query()}, извикана със SELECT заявка.
     *
     * @return object
     */
    public function fetchObject($dbRes)
    {
        if ($dbRes) {
            $res = $dbRes->fetch_object();
            $this->checkForErrors('извличане от резултата');
            
            return $res;
        }
    }
    
    
    /**
     * Връща един запис, под формата на масив
     *
     * @param resource $dbRes      резултат на функцията {@link DB::query()}, извикана със SELECT заявка.
     * @param int      $resultType една от предефинираните константи MYSQLI_ASSOC или MYSQLI_NUM
     *
     * @return array В зависимост от $resultType, индексите на този масив са или цели числа (0, 1, ...) или стрингове
     */
    public function fetchArray($dbRes, $resultType = MYSQLI_ASSOC)
    {
        if ($dbRes) {
            $res = $dbRes->fetch_array($resultType);
            $this->checkForErrors('извличане от резултата');
            
            return $res;
        }
    }
    
    
    /**
     * Връща времето на последна промяна (Last Modified Time - LMT) на
     * таблица във формат UNIXTIMESTAMP
     *
     * @param string $table Таблицата, която изследваме
     */
    public function getLMT($table)
    {
        $dbRes = $this->query("SHOW TABLE STATUS LIKE \"{$table}\"");
        $lmt = 0;
        
        if ($this->numRows($dbRes) == 1) {
            $res = $dbRes->fetch_array(MYSQLI_ASSOC);
            $lmt = $res['Update_time'];
            
            $year = $month = $day = $hour = $min = $sec = 0;
            
            if (sscanf($lmt, '%4d-%2d-%2d %2d:%2d:%2d', $year, $month, $day, $hour, $min, $sec) == 6) {
                $lmt = mktime($hour, $min, $sec, $month, $day, $year);
            }
        }
        $this->freeResult($dbRes);
        
        return $lmt;
    }
    
    
    /**
     * Освобождава ресурсите, асоциирани с $handle
     *
     * @param resource $handle резултат на функцията {@link DB::query()}, извикана със SELECT заявка.
     */
    public function freeResult($dbRes)
    {
        if ($dbRes instanceof MYSQLI_RESULT) {
            $dbRes->free();
            $dbRes = null;
        }
    }
    
    
    /**
     * Има ли такава таблица текущата БД?
     *
     * @param string $tableName
     *
     * @return bool
     */
    public function tableExists($tableName)
    {
        $tableName = $this->escape($tableName);
        
        $dbRes = $this->query("SHOW TABLES LIKE '{$tableName}'", true);
        
        $res = $dbRes->num_rows > 0;
        
        $this->freeResult($dbRes);
        
        return $res;
    }
    
    
    /**
     * Има ли таблицата такова поле?
     */
    public function isFieldExists($tableName, $fieldName)
    {
        $tableName = $this->escape($tableName);
        $fieldName = $this->escape($fieldName);
        
        $dbRes = $this->query("SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = '{$this->dbName}' AND TABLE_NAME='{$tableName}' AND column_name='{$fieldName}'");
        
        $res = $dbRes->num_rows > 0;
        
        $this->freeResult($dbRes);
        
        return $res;
    }
    
    
    /**
     * Създава таблица в БД, ако тя вече не е създадена.
     */
    public function forceTable($tableName, $params = array(), &$debugLog = '')
    {
        // Установяване на параметрите по подразбиране
        setIfNot($params, array(
            'ENGINE' => CORE_SQL_DEFAULT_ENGINE,
            'CHARACTER' => $this->dbCharset,
            'COLLATION' => $this->dbCollation
        ));
        
        // Ако таблицата съществува, връщаме сигнал, че нищо не сме направили
        if ($res = $this->tableExists($tableName)) {
            $tableName = $this->escape($tableName);
            
            $dbRes = $this->query("SHOW TABLE STATUS LIKE '{$tableName}'", true);
            $tableParams = $dbRes->fetch_array(MYSQLI_ASSOC);
            expect(is_array($tableParams), $tableParams);
            foreach ($tableParams as $key => $value) {
                $key = strtoupper($key);
                if (isset($params[$key]) && strtoupper($params[$key]) != strtoupper($value)) {
                    if ($key == 'ENGINE') {
                        $dbRes = $this->query("ALTER TABLE `{$tableName}` ENGINE " . $params['ENGINE'] . ';', true, true);
                        $debugLog .= "<li class='debug-new'>Сменен DB ENGINE=" . strtoupper($params['ENGINE']) . '</li>';
                    }
                    if ($key == 'COLLATION') {
                        $dbRes = $this->query("ALTER TABLE `{$tableName}` COLLATE " . $params['COLLATION'] . ';', true, true);
                        $debugLog .= "<li class='debug-new'>Сменен COLLATE=" . strtoupper($params['COLLATION']) . '</li>';
                    }
                }
            }
            
            return false;
        }
        
        // Правим допълнителните параметри към заявката
        $params = 'ENGINE = ' . $params['ENGINE'] . ' CHARACTER SET =' . $params['CHARACTER'] . ' COLLATE ' . $params['COLLATION'] . ';';
        
        $dbRes = $this->query("CREATE TABLE `{$tableName}` (`id` INT UNSIGNED AUTO_INCREMENT, PRIMARY KEY(`id`)) {$params}", false, true);
        
        return true;
    }
    
    
    /**
     * Връща посочената MySQL променлива
     */
    public function getVariable($name)
    {
        $query = "SHOW VARIABLES LIKE '{$name}'";
        
        $dbRes = $this->query($query);
        
        if (!$dbRes) {
            
            return false;
        }
        
        // Извличаме резултата
        $res = $this->fetchObject($dbRes);
        
        return $res->Value;
    }
    
    
    /**
     * Връща следващото id за дадения модел
     */
    public function getNextId($tableName)
    {
        $query = "SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$this->dbName}' AND TABLE_NAME = '{$tableName}'";
        
        $dbRes = $this->query($query);
        
        if (!$dbRes) {
            
            return false;
        }
        
        // Извличаме резултата
        $res = $this->fetchObject($dbRes);
        
        return $res->AUTO_INCREMENT;
    }
    
    
    /**
     * Връща атрибутите на посоченото поле от таблицата
     */
    public function getFieldAttr($tableName, $fieldName)
    {
        $query = "SHOW FULL COLUMNS FROM `{$tableName}` LIKE '{$fieldName}'";
        
        $dbRes = $this->query($query);
        
        if (!$dbRes) {
            
            return false;
        }
        
        // Извличаме резултата
        $arr = $this->fetchArray($dbRes);
        $this->freeResult($dbRes);
        
        // Ако няма атрибути - връщаме сигнал, че полето не съществува
        if (!$arr) {
            
            return false;
        }
        
        $res = new stdClass();
        
        // Правим всички имена на атрибути с малки букви
        foreach ($arr as $key => $val) {
            $key = strtolower($key);
            $res->{$key} = $val;
        }
        
        // Ако имаме скоба, значи имаме $options или $size
        if ($bc = strpos($res->type, '(')) {
            
            // Отделяме това, което е между скобите
            $rest = substr($res->type, $bc);
            $rest = trim($rest, '()');
            
            // В частта до скобата имаме името на типа
            $res->type = strtoupper(substr($res->type, 0, $bc));
            
            // Ако типа е ENUM или SET то след скобите имаме options
            if ($this->isType($res->type, 'have_options')) {
                // Три места
                // in, out, esc
                $part = 'out';
                $optInd = 0;
                $len = strlen($rest);
                $res->options = [];

                for ($i = 0; $i < $len; $i++) {
                    $c = $rest[$i];
                    
                    if ($part == 'out') {
                        if ($c == "'") {
                            $part = 'in';
                        } elseif ($c == ',') {
                            $optInd++;
                        }
                    } elseif ($part == 'in') {
                        if ($c == "'") {
                            if (isset($rest[$i + 1]) && $rest[$i + 1] == "'") {
                                $i = $i + 1;
                                $res->options[$optInd] = ($res->options[$optInd] ?? '') . $c;
                            } else {
                                $res->options[$optInd] ??= '';
                                $part = 'out';
                            }
                        } else {
                            $res->options[$optInd] = ($res->options[$optInd] ?? '') . $c;
                        }
                    }
                }
            } else {
                $rest = explode(')', $rest);
                
                $res->size = trim($rest[0]);
                
                if ($rest[1] ?? null) {
                    $res->unsigned = (strpos(strtolower($rest[1]), 'unsigned') !== false);
                }
            }
        }
        
        // Правим типа с главни букви
        $res->type = strtoupper($res->type);

        // MariaDB връща празния BLOB default като SQL литерал, включително кавичките.
        if (($res->default ?? null) === "''" && in_array($res->type ?? '', array('TINYBLOB', 'BLOB', 'MEDIUMBLOB', 'LONGBLOB'), true)) {
            $link = $this->connect();
            if (stripos($link->server_info ?? '', 'MariaDB') !== false) {
                $res->default = '';
            }
        }
        
        // Конвертираме Yes/No стойността на ->null към TRUE/FALSE
        $res->notNull = (strpos(strtolower($res->null), 'no') !== false);
        
        return $res;
    }
    
    
    /**
     * Има ли типа 'unsigned' параметър?
     */
    public function isType($type, $param)
    {
        $types['can_be_unsigned'] = arr::make('TINYINT,SMALLINT,MEDIUMINT,INT,INTEGER,BIGINT,FLOAT,DOUBLE,DOUBLE PRECISION,REAL,DECIMAL');
        $types['have_options'] = arr::make('ENUM,SET');
        $types['have_len'] = arr::make('CHAR,VARCHAR,DECIMAL,VARBINARY');
        $types['have_collation'] = arr::make('TINYTEXT,TEXT,MEDIUMTEXT,LONGTEXT,CHAR,VARCHAR,ENUM');
        
        expect($types[$param], 'Wrong param for isType', $param);
        
        return in_array($type, $types[$param]);
    }
    
    
    /**
     * Създава, актуализира поле с посочените параметри
     */
    public function forceField($tableName, $field)
    {
        // всички параметри на полето, трябва да са с големи букви
        
        
        $typeInfo = '';
        if ($this->isType($field->type, 'have_options')) {
            foreach ($field->options as $opt) {
                $typeInfo .= ($typeInfo ? ',' : '') . "'" . str_replace("'", '\\' . "'", $opt) . "'";
            }
            $typeInfo = "({$typeInfo})";
        } elseif ($this->isType($field->type, 'have_len')) {
            $typeInfo = "({$field->size})";
        }
        
        $default = $notNull = $unsigned = $collation = $autoIncrement = '';
        
        if (!empty($field->collation)) {
            $collation = " COLLATE {$field->collation}";
        }

        if (!empty($field->unsigned)) {
            $unsigned = ' UNSIGNED';
        }
        
        
        if (!empty($field->notNull)) {
            $notNull = ' NOT NULL';
        }

        if (isset($field->default) && $field->default !== null) {
            $default = " DEFAULT '{$field->default}'";
        }
        
        if (strtolower($field->name) == 'id') {
            $autoIncrement = ' AUTO_INCREMENT';
            $default = '';
            $notNull = '';
        }
        
        if ($field->field) {
            
            return $this->query("ALTER TABLE `{$tableName}` CHANGE `{$field->field}` `{$field->name}` {$field->type}{$typeInfo}{$collation}{$unsigned}{$autoIncrement}{$notNull}{$default}", false, true);
        }
        
        return $this->query("ALTER TABLE `{$tableName}` ADD `{$field->name}` {$field->type}{$typeInfo}{$collation}{$unsigned}{$autoIncrement}{$notNull}{$default}", false, true);
    }
    
    
    /**
     * Създава индекс, с указаното име, като преди това премахва евентуално индекс със същото име
     */
    public function forceIndex($tableName, $fieldsList, $type = 'INDEX', $indexName = null)
    {
        $res = null;
        
        $fieldsList = arr::make($fieldsList);
        
        if (!$indexName) {
            $indexName = str::phpToMysqlName(current($fieldsList));
        }
        
        // Ако вече имаме индекс с подобно име, дропим го
        $indexes = $this->getIndexes($tableName);
        
        if ($indexes[$indexName] ?? null) {
            $this->query("ALTER TABLE `{$tableName}` DROP INDEX `{$indexName}`", false, true);
            $res = true;
        }
        
        // Ако типът е DROP - не създаваме нов индекс
        if ($type == 'DROP') {
            
            return;
        }
        
        $fields = '';
        if (countR($fieldsList)) {
            foreach ($fieldsList as $f) {
                list($name, $len) = explode('(', $f) + [1 => null];
                
                $name = str::phpToMysqlName($name);
                
                if ($len) {
                    $fields .= ($fields ? ',' : '') . "`{$name}`({$len}\n";
                } else {
                    $fields .= ($fields ? ',' : '') . "`{$name}`\n";
                }
            }
            
            // Създаване на Индекса
            $this->query("ALTER TABLE `{$tableName}` ADD {$type} `{$indexName}` (\n{$fields})", false, true);
            $res = true;
        }
        
        return $res;
    }
    
    
    /**
     * Връща полетата и типовете им в една таблица
     *
     *
     * @param string $tableName
     *
     * @return array
     */
    public function getFields($tableName)
    {
        $fields = array();
        
        $dbRes = $this->query("SHOW FIELDS FROM {$tableName}");
        
        if ($this->numRows($dbRes)) {
            while ($rec = $this->fetchObject($dbRes)) {
                $fields[str::mysqlToPhpName($rec->Field)] = $rec;
            }
        }
        
        return $fields;
    }
    
    
    /**
     * Връща масив с индексите на таблицата
     */
    public function getIndexes($tableName)
    {
        $indexes = array();
        
        $dbRes = $this->query("SHOW INDEXES FROM {$tableName}");
        
        if ($this->numRows($dbRes)) {
            while ($rec = $this->fetchObject($dbRes)) {
                $name = $rec->Key_name;
                
                if ($name == 'PRIMARY') {
                    $type = 'PRIMARY';
                } elseif ($rec->Index_type == 'FULLTEXT') {
                    $type = 'FULLTEXT';
                } elseif ($rec->Non_unique) {
                    $type = 'INDEX';
                } else {
                    $type = 'UNIQUE';
                }
                
                $indexes[$name][$type][str::mysqlToPhpName($rec->Column_name)] = $rec->Sub_part ? $rec->Sub_part : true;
            }
        }
        
        return $indexes;
    }
    
    
    /**
     * Преброява редовете в една MySQL таблица
     */
    public function countRows($table)
    {
        $dbRes = $this->query("SELECT COUNT(*) AS cnt FROM `{$table}`");
        $res = $this->fetchObject($dbRes);
        $count = $res->cnt;
        
        return $count;
    }
    
    
    /**
     * Проверява за грешки при последната MySQL операция
     *
     * Реагира по следния начин:
     * Ако имаме липсваща таблица или липсваща колона
     * връща грешката
     * на ядрото и на приложението.
     *
     *
     * @return int нула означава липса на грешка.
     */
    public function checkForErrors($action, $silent = false, $link = null)
    {
        if (!$link) {
            $link = $this->connect();
        }
        
        if (is_array($link->error_list) && countR($link->error_list) > 0) {
            if (!$link->errno) {
                $link->errno = $link->error_list[0]['errno'];
            }
            
            if (!$link->error) {
                $link->error = $link->error_list[0]['error'];
            }
        }
        
        if ($link->errno) {
            // Грешка в базата данни
            $dump = array('query' => $this->query, 'mysqlErrCode' => $link->errno, 'mysqlErrMsg' => $link->error, 'dbLink' => $link);
            throw new core_exception_Db("500 @Грешка при {$action}", 'DB Грешка', $dump);
        }
        
        return $link->errno;
    }
    
    
    /**
     * Ескейпва служебните символи в MySQl стойности
     *
     * @param string $value
     *
     * @return string
     */
    public function escape($value)
    {
        $link = $this->connect();
        
        expect(is_scalar($value) || !$value, $value);

        expect(!is_array($value), $value);

        return $link->real_escape_string((string) $value);
    }
    
    
    /**
     * Връща информация за посочената таблица
     */
    public function getTableInfo($tableName, $part = null)
    {
        $dbRes = $this->query("SELECT SQL_NO_CACHE *
                               FROM INFORMATION_SCHEMA.TABLES 
                                WHERE TABLE_SCHEMA = '" . $this->escape($this->dbName) ."' AND TABLE_NAME='{$tableName}'", true);
        
        if (!is_object($dbRes) || !$dbRes->num_rows) {
            
            return false;
        }
        
        $res = $this->fetchArray($dbRes);
        $this->freeResult($dbRes);
        
        $res = array_change_key_case($res, CASE_UPPER);
        
        if ($part) {
            $part = strtoupper($part);
            expect(array_key_exists($part, $res));
            
            $res = $res[$part];
        }
        
        return $res;
    }
    
    
    /**
     * Връща информация за таблиците в БД
     *
     * @param string $part Коя част от резултата да се върне. Ако не е посочена, връща масив с всички
     *
     * @return array|int|false
     *                         o ['Name'] - dbName
     *                         o ['Rows'] - брой редове
     *                         o ['Size'] - размер
     */
    public function getDBInfo($part = null)
    {
        $dbRes = $this->query("SELECT 
                                  `table_schema` as 'Name', 
                                   SUM(1) as `TABLES`, SUM(`TABLE_ROWS`) as 'ROWS',
        					       SUM(`DATA_LENGTH` + `INDEX_LENGTH`) as 'SIZE'
        					   FROM `information_schema`.`tables`
        					   WHERE `table_schema` = '" . $this->escape($this->dbName) ."'", true);
        
        if (!is_object($dbRes)) {
            
            return false;
        }
        
        $res = $this->fetchArray($dbRes);
        $this->freeResult($dbRes);
        
        $res = array_change_key_case($res, CASE_UPPER);
        
        if ($part) {
            $part = strtoupper($part);
            expect(array_key_exists($part, $res));
            
            $res = $res[$part];
        }
        
        return $res;
    }
}
