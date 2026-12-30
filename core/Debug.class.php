<?php


include_once(__DIR__ . '/Os.class.php');
include_once(__DIR__ . '/DateTime.class.php');
include_once(__DIR__ . '/ProtoSetup.class.php');

//include_once(__DIR__ . '/Setup.class.php');
//include_once(__DIR__ . '/SystemLock.class.php');



/**
 * Дали знака '@' преди функция да предизвиква подтискане на грешките в нея?
 */
defIfNot('CORE_ENABLE_SUPRESS_ERRORS', true);

// Кои грешки да се показват?
if (defined('BGERP_GIT_BRANCH') && (BGERP_GIT_BRANCH == 'dev' || BGERP_GIT_BRANCH == 'test')) {
    defIfNot('CORE_ERROR_REPORTING_LEVEL', E_ERROR | E_PARSE | E_CORE_ERROR | E_STRICT | E_COMPILE_ERROR | E_WARNING | E_NOTICE);
} else {
    defIfNot('CORE_ERROR_REPORTING_LEVEL', E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR);
    defIfNot('CORE_ERROR_LOGGING_LEVEL', E_ERROR | E_PARSE | E_CORE_ERROR | E_STRICT | E_COMPILE_ERROR | E_WARNING);
}


/**
 * Кои грешки да се логват
 */
defIfNot('CORE_ERROR_LOGGING_LEVEL', CORE_ERROR_REPORTING_LEVEL);


/**
 * Колко секунди да е валидно cookie за дебъг режим?
 */
defIfNot('DEBUG_COOKIE_LIFETIME', 3600 * 24 * 7); // Седмица


/**
 * Период (в секунди), в който повторение на същата грешка не се рапортува на отдалечения сървър
 */
defIfNot('CORE_REMOTE_REPORT_DEDUP_PERIOD', 300);


/**
 * Максимален брой рапорти за грешки към отдалечения сървър за един час
 */
defIfNot('CORE_REMOTE_REPORT_MAX_PER_HOUR', 30);


/**
 * Клас 'core_Debug' ['Debug'] - Функции за дебъг и настройка на приложения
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
class core_Debug
{

    public static $stopLoggingDebug = false;

    /** Request-scoped values used only to clean copies made for diagnostics. */
    private static $requestSecrets;
    private static $diagnosticReplacements = array();

    public static $startMicroTime;
    
    
    public static $lastMicroTime;
    
    /**
     * Колко време е работил хита
     */
    public static $debugTime = array();
    
    
    public static $timers = array();
    
    
    /**
     * Дали дебъгера да записва
     * Това е един начин, да се изключат логовете на дебъгера
     */
    public static $isLogging = true;
    
    
    /**
     * Дали се рапортуват грешки на отдалечен компютър
     */
    public static $isErrorReporting = true;


    /**
     * Максимално време в секунди за изпращане на рапорт до отдалечения сървър.
     * Ограничава цялата операция - вкл. резолването на името и свързването
     */
    const REMOTE_ERROR_REPORT_TIMEOUT = 5;


    /**
     * Ако отдалеченият сървър не е отговорил, спираме рапортуването до края на хита.
     * Иначе всяка следваща грешка в същия хит го бави с още толкова време
     */
    protected static $isRemoteReportingBroken = false;

    
    /**
     * Кеш - дали се намираме в DEBUG режим
     */
    public static $isDebug;
    

    /**
     * При дъмп - колко нива преглеждаме
     */
    public static $dumpOpenLevels = 3;
    
    
    /**
     * При дъмп - колко нива са отворени
     */
    public static $dumpViewLevels = 5;
    
    
    /**
     * Функция - флаг, че обектите от този клас са Singleton
     */
    public function _Singleton()
    {
    }
    
    
    /**
     * Път до файл в който да се записва дебъг лога
     */
    public static $filePath;
    
    
    /**
     * Колко на брой ивенти максимално да се запишат
     */
    public static $maxEventCnt;
    
    
    private static function isAuthorizationField($key)
    {
        return preg_match('/^(?:REDIRECT_)*(?:(?:HTTP_)?(?:PROXY_)?AUTHORIZATION|PHP_AUTH_(?:PW|DIGEST))$/iD', str_replace('-', '_', $key));
    }

    private static function rememberRequestSecret($value)
    {
        if (is_string($value) && $value !== '') {
            self::$requestSecrets[$value] = '[redacted]';
            // Avoid replacing unrelated text just because a password is a single letter or digit.
            if (strlen($value) >= 8) self::$diagnosticReplacements[$value] = '[redacted]';
        }
    }

    /** Capture the incoming credentials before a controller consumes its Authorization header. */
    private static function collectRequestSecrets()
    {
        self::$requestSecrets = array();
        foreach ($_COOKIE ?? array() as $name => $value) {
            if (preg_match('/^(?:__Host-)?bgSetup-/', $name)) self::rememberRequestSecret($value);
        }
        foreach ($_SERVER as $key => $value) {
            if (!is_string($value)) continue;
            if (self::isAuthorizationField($key)) {
                self::rememberRequestSecret($value);
                if (preg_match('/^(?:Bearer|Basic)\s+(\S+)$/iD', $value, $match)) {
                    self::rememberRequestSecret($match[1]);
                }
            }
            // Look at individual query pairs: PHP's parsed GET keeps only the last duplicate.
            if (!preg_match('/(?:URI|URL|QUERY_STRING|REFERER|THE_REQUEST|PATH_INFO)$/iD', $key)) continue;
            preg_match_all('/(?:^|[?&;])([^?&;=#\s]+)=([^?&;#\s]*)/', $value, $pairs, PREG_SET_ORDER);
            foreach ($pairs as $pair) {
                if (!preg_match('/^(?:ticket|SetupKey)(?:\[|$)/i', urldecode($pair[1]))) continue;
                self::$diagnosticReplacements[$pair[1] . '=' . $pair[2]] = $pair[1] . '=[redacted]';
                self::rememberRequestSecret($pair[2]);
                self::rememberRequestSecret(urldecode($pair[2]));
            }
            if (preg_match_all('~(/ticket/)([^/?#\s]+)~i', $value, $paths, PREG_SET_ORDER)) {
                foreach ($paths as list($path, $prefix, $ticket)) {
                    self::$diagnosticReplacements[$path] = $prefix . '[redacted]';
                    self::rememberRequestSecret($ticket);
                    self::rememberRequestSecret(urldecode($ticket));
                }
            }
        }
        foreach (array($_GET ?? array(), $_POST ?? array()) as $params) {
            foreach ($params as $key => $value) {
                if (in_array(strtolower((string) $key), array('ticket', 'setupkey', 'maintenancekey', 'setupcsrf'), true)) {
                    if (is_array($value)) {
                        array_walk_recursive($value, array(__CLASS__, 'rememberRequestSecret'));
                    } else {
                        self::rememberRequestSecret($value);
                    }
                }
            }
        }
    }

    /** Sanitize request snapshots and error details before formatting, logging or reporting them. */
    public static function redactAuthorizationHeaders($value)
    {
        if (self::$requestSecrets === null) self::collectRequestSecrets();
        if (!self::$requestSecrets && !self::$diagnosticReplacements) return $value;
        $budget = 20000;
        return self::redactDiagnosticValue($value, 0, $budget, self::$diagnosticReplacements);
    }

    /** Полетата се пропускат и при директен дъмп с Reflection, включително статичният кеш. */
    public static function isDbPasswordField($key)
    {
        return in_array(strtolower((string) $key), array('dbpass', '__origdbpass', 'linkpasswords', 'ef_db_pass', 'search_db_pass'), true);
    }

    /** Позицията на паролата зависи от метода и от процедурния или обектния запис. */
    private static function redactTraceArguments($frame, $args)
    {
        static $positions = array(
            'mysqli::__construct' => 2, 'mysqli::connect' => 2, 'mysqli::real_connect' => 2, 'mysqli::change_user' => 1,
            'mysqli_connect' => 2, 'mysqli_real_connect' => 3, 'mysqli_change_user' => 2,
        );
        if (!is_string($frame['function'] ?? null) || !is_string($frame['class'] ?? '')) return $args;
        $call = strtolower((isset($frame['class']) ? $frame['class'] . '::' : '') . $frame['function']);
        // PHP 7.4 предава и локалните променливи на мястото на грешката.
        if ($call === 'core_debug::errorhandler') return array_slice($args, 0, 4);

        $index = $positions[$call] ?? null;
        if ($index !== null && isset($args[$index])) {
            // Аргумент в стека може да е референция към жива променлива.
            return array_replace($args, array($index => '[redacted]'));
        }

        return $args;
    }

    /** Конфигурацията се зарежда след init(). Грешка при свързване е възможна и без входни токъни. */
    private static function redactErrorData($value, $dump = false)
    {
        if (self::$requestSecrets === null) self::collectRequestSecrets();
        $replacements = self::$diagnosticReplacements;
        foreach (array('EF_DB_PASS', 'SEARCH_DB_PASS') as $name) {
            if (defined($name) && strlen((string) constant($name)) >= 8) {
                $replacements[constant($name)] = '[redacted]';
            }
        }
        $budget = 20000;

        return self::redactDiagnosticValue($value, 0, $budget, $replacements, $dump);
    }

    /** Ограничено копие за диагностиката, без промяна на входните обекти. */
    private static function redactDiagnosticValue($value, $depth, &$budget, $replacements, $dump = false)
    {
        if (is_string($value)) {
            if (isset(self::$requestSecrets[$value])) return '[redacted]';
            if ($value !== '' && ((defined('EF_DB_PASS') && $value === EF_DB_PASS) || (defined('SEARCH_DB_PASS') && $value === SEARCH_DB_PASS))) {
                return '[redacted]';
            }
            return strtr($value, $replacements);
        }
        if (!is_array($value) && !is_object($value)) return $value;
        if ($depth >= 16) return '[depth limit]';
        if (is_object($value) && get_class($value) !== 'stdClass') {
            if (!$dump || self::$requestSecrets || self::$diagnosticReplacements) return get_class($value);
            $value = (object) (array('__class' => get_class($value)) + get_object_vars($value));
        }
        $clean = array();
        foreach ((array) $value as $key => $part) {
            if (--$budget < 0) break;
            if (self::isDbPasswordField($key) || self::isAuthorizationField((string) $key) || strcasecmp((string) $key, 'ticket') === 0) {
                $clean[$key] = '[redacted]';
            } else {
                if ($key === 'args' && is_array($part)) {
                    $part = self::redactTraceArguments((array) $value, $part);
                }
                // Preserve structural keys such as a stack frame's "function" even for a short incoming credential.
                $safeKey = is_string($key) && strlen($key) >= 32 ? strtr($key, $replacements) : $key;
                $clean[$safeKey] = self::redactDiagnosticValue($part, $depth + 1, $budget, $replacements, $dump);
            }
        }
        return is_object($value) ? (object) $clean : $clean;
    }

    /**
     * Инициализираме таймерите
     */
    public static function init()
    {
        if (!self::$startMicroTime) {
            if (self::$requestSecrets === null) self::collectRequestSecrets();
            list($usec, $sec) = explode(' ', microtime());
            self::$startMicroTime = (float) $usec + (float) $sec;
            self::$lastMicroTime = 0;
            self::$debugTime[] = (object) array('start' => 0, 'name' => 'Начало ' . date('Y-m-d H:i:s', time()));
        }
    }
    
    
    /**
     * Пускаме хронометъра за посоченото име
     */
    public static function startTimer($name)
    {
        // Функцията работи само в режим DEBUG
        if (!isDebug() && !defined('DEBUG_FATAL_ERRORS_FILE')) {
            
            return;
        }
        
        self::init();
        
        if (!isset(self::$timers[$name])) {
            self::$timers[$name] = new stdClass();
        }
        
        self::$timers[$name]->start = core_DateTime::getMicrotime();
    }
    
    
    /**
     * Спираме хронометъра за посоченото име
     */
    public static function stopTimer($name)
    {
        // Функцията работи само в режим DEBUG
        if (!isDebug() && !defined('DEBUG_FATAL_ERRORS_FILE')) {
            
            return;
        }
        
        self::init();
        
        if ((self::$timers[$name] ?? null) && self::$timers[$name]->start) {
            $workingTime = core_DateTime::getMicrotime() - self::$timers[$name]->start;
            if(!isset(self::$timers[$name]->workingTime)) {
                self::$timers[$name]->workingTime = 0;
            }
            self::$timers[$name]->workingTime += $workingTime;
            self::$timers[$name]->start = null;
        }
    }
    
    
    /**
     * Лог записи за текущия хит
     */
    public static function log($name)
    {
        if ((!isDebug() && !defined('DEBUG_FATAL_ERRORS_FILE')) || !core_Debug::$isLogging) {
            
            return ;
        }
        
        if (self::$maxEventCnt === 0) {
            
            return;
        }
        
        if (self::$maxEventCnt > 0) {
            self::$maxEventCnt--;
        }
        
        self::init();
        
        $rec = new stdClass();
        $rec->start = core_DateTime::getMicrotime() - self::$startMicroTime;
        $rec->name = self::redactAuthorizationHeaders($name);
        
        if (self::$filePath) {
            file_put_contents(self::$filePath, "{$rec->start}: {$rec->name}\n", FILE_APPEND);
        } else {
            self::$debugTime[] = $rec;
        }
    }
    
    
    /**
     * Задава запис на дебъг информацията във файл
     */
    public static function setFile($filePath, $maxEventCnt = null)
    {
        file_put_contents($filePath, '');
        self::$filePath = $filePath;
        self::$maxEventCnt = $maxEventCnt;
    }
    
    
    /**
     * Колко време е записано на това име?
     */
    public static function getExecutionTime()
    {
        self::init();
        
        return number_format((core_DateTime::getMicrotime() - self::$startMicroTime), 5, '.', '');
    }
    
    
    /**
     * Връща watch point лога
     */
    private static function getWpLog()
    {
        self::init();
        
        $html = '';
        
        if (countR(self::$debugTime)) {
            self::log('Край ' . core_DateTime::now());
            
            $html .= "\n<div class='debug_block' style=''>" .
            "\n<div style='background-color:#FFFF33; padding:5px; color:black;'>Debug log</div><ul><li style='padding:15px 0px 15px 0px;'>";
            
            $html .= core_Html::mixedToHtml(self::redactAuthorizationHeaders($_COOKIE)) . '</li>';
            
            foreach (self::$debugTime as $rec) {
                $rec->name = core_ET::escape($rec->name);
                $html .= "\n<li style='word-wrap:break-word;word-break:break-word;hyphens: auto;word-break: break-all;padding:15px 0px 15px 0px;border-top:solid 1px #cc3;'>" .  number_format(($rec->start), 5) . ': ' . @htmlentities($rec->name, ENT_QUOTES, 'UTF-8');
            }
            
            $html .= "\n</ul></div>";
        }
        
        return $html;
    }
    
    
    /**
     * Връща измерванията на таймерите
     *
     * @params null|array $timers
     *
     * @return string
     */
    public static function getTimers($timers = null)
    {
        $html = '';
        
        if (!isset($timers)) {
            $timers = self::$timers;
        }
        
        // $display = Mode::is('screenMode', 'wide') ? 'table' : 'block';

        $display =  'table';

        if (countR($timers)) {
            $html .= "\n<div style='padding:5px; margin:10px; border:solid 1px #777; background-color:#FFFF99; display:{$display};color:black;'>" .
            "\n<div style='background-color:#FFFF33; padding:5px;color:black;'>Timers info</div><ol>";
            
            arsort($timers);
            
            foreach ($timers as $name => $t) {
                $t = number_format($t->workingTime ?? 0, 5);
                if ($t > '0.00000') {
                    $name = self::redactAuthorizationHeaders($name);
                    $html .= "\n<li> '" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "' => " . $t . ' sec.';
                }
            }
            
            $html .= "\n</ol></div>";
        }
        
        return $html;
    }


    /**
     * Поомощна функция за вземане на времето на изпълнение
     *
     * @param sting $name
     *
     * @return null|double
     */
    public static function getWorkingTime($name)
    {
        $time = core_Debug::$timers[$name] ?? null;

        if ($time) {

            return $time->workingTime ?? null;
        }
    }
    
    
    /**
     * Връща лога за текущия хит
     */
    public static function getLog()
    {
        $html = self::getWpLog() . self::getTimers();
        
        return $html;
    }
    
    
    /**
     * Показва страница с дебъг информация
     */
    public static function getInfoPage($html, $stack, $type = 'Прекъсване')
    {
        // Ако сме в работен, а не тестов режим, не показваме прекъсването
        if (!isDebug()) {
            list(, $breakFile, $breakLine) = self::analyzeStack($stack);
            error_log("Breakpoint on line {$breakLine} in {$breakFile}");

            return;
        }
        
        $errHtml = self::getErrorHtml($html, $stack, $type);

        $errHtml .= core_Debug::getLog();
        
        core_Os::requireDir(EF_TEMP_PATH);
        
        // Поставяме обвивка - html документ
        $page = core_Html::wrapMixedToHtml($errHtml, true);
        
        // Записваме за всеки случай и като файл
        file_put_contents(EF_TEMP_PATH . '/err.log.html', $page . "\n\n");
        
        return  $page;
    }
    
    
    public static function getTraceAsHtml($trace)
    {
        $trace = self::prepareTrace(self::redactErrorData($trace));
        
        $result = '';

        $i = 0;
        foreach ($trace as $row) {
            if ($i++ % 2) {
                $bgk = '#ffd';
            } else {
                $bgk = '#e8e8ff';
            }
            $result .= "\n<tr style='background-color:{$bgk}'>";
            foreach ($row as $cell) {
                $result .= '<td>' . $cell . '</td>';
            }
            $result .= '</tr>';
        }
        
        $result = '<div><table border="0" style="border-collapse: collapse;" cellpadding="5">'. $result . '</table></div>';
        
        return $result;
    }
    
    
    /**
     * Подготвя за показване данни от подаден масив от данни отговарящи на работен стек
     */
    private static function prepareTrace($trace)
    {
        $rtn = array();
        
        foreach ($trace as $count => $frame) {
            $file = 'unknown';
            $frame = (array) $frame;
            // Лимитът на диагностиката може да е достигнат по средата на последния запис.
            if (!isset($frame['function'])) continue;
            if (!empty($frame['file']) && isset($frame['line'])) {
                $line = self::getEditLink($frame['file'], $frame['line'], $frame['line']);
                $file = self::getEditLink($frame['file']);
                $file = $file . ' : ' . $line;
                if ($rUrl = self::getGithubSourceUrl($frame['file'], $frame['line'])) {
                    $githubLink = sprintf('<a target="_blank" class="octocat" href="%s" title="Отвори в GitHub"><img valign="middle" src=%s /></a>&nbsp;', $rUrl, '//bgerp.com/sbf/bgerp/img/16/github.png');
                }
            } else {
                $githubLink = '';
            }
            $args = '';
            if (isset($frame['args'])) {
                $args = array();
                foreach ($frame['args'] as $arg) {
                    $args[] = self::formatValue($arg);
                }
                
                //@todo временно да не се появява: Object of class __PHP_Incomplete_Class could not be converted to string
                if (is_array($args)) {
                    $args = join(', ', $args);
                }
            }
            
            $rtn[] = array(
                $file,
                $githubLink,
                sprintf(
                    '%s(%s)',
                    isset($frame['class'], $frame['type']) ?
                        $frame['class'].$frame['type'].$frame['function'] :
                        $frame['function'],
                     $args
                ),
            );
        }
        
        return $rtn;
    }
    
    
    /**
     * URL на сорс-код файл в централизирано репозитори
     *
     * @param string $file
     * @param int    $line
     *
     * @return string|bool FALSE при проблем, иначе пълно URL
     */
    private static function getGithubSourceUrl($file, $line)
    {
        $selfPath = str_replace('\\', '/', dirname(dirname(__FILE__)));
        
        $file = str_replace(array('\\', $selfPath), array('/', ''), $file);
        
        if (defined('BGERP_GIT_BRANCH')) {
            $branch = BGERP_GIT_BRANCH;
        } else {
            $branch = 'dev';
        }
        
        $url = "https://github.com/bgerp/bgerp/blob/{$branch}{$file}#L{$line}";
        
        return $url;
    }
    
    
    private static function formatValue($v)
    {
        $result = '';
        
        $v = ht::fixObject($v);
        
        if (is_string($v)) {
            $result = "'" . htmlentities($v, ENT_COMPAT | ENT_IGNORE, 'UTF-8') . "'";
        } elseif (is_array($v) && !is_object($v)) {
            $result = self::arrayToString($v);
        } elseif (is_null($v)) {
            $result = 'NULL';
        } elseif (is_bool($v)) {
            $result = ($v) ? 'TRUE' : 'FALSE';
        } elseif (is_object($v)) {
            if (get_class($v) == 'stdClass') {
                $result = ht::createElement('span', array('title' => mb_strcut(self::arrayToString($v), 0, 500)), get_class($v), false, false);
            } else {
                $result = get_class($v);
            }
        } elseif (is_resource($v)) {
            $result = get_resource_type($v);
        } else {
            $result = $v;
        }
        
        return $result;
    }
    
    private static function arrayToString($arr)
    {
        $nArr = array();
        
        if (is_object($arr)) {
            $arrNew = (array) $arr;
            foreach ($arrNew as $key => $part) {
                if (isset($part)) {
                    if (is_scalar($part)) {
                        if ($part === false) {
                            $part = 'FALSE';
                        } elseif ($part === true) {
                            $part = 'TRUE';
                        } elseif (is_string($part) && empty($part)) {
                            $part = "'" . $part . "'";
                        }
                        $nArr[] = "{$key}={$part}";
                    } else {
                        if (is_object($part)) {
                            $nArr[] = "{$key}=" . get_class($part);
                        } else {
                            $nArr[] = "{$key}=" . gettype($part);
                        }
                    }
                }
            }
        } else {
            foreach ($arr as $i => $v) {
                $nArr[$i] = self::formatValue($v);
            }
        }
        
        return '[' . implode(', ', $nArr) . ']';
    }
    
    
    /**
     * Връща кода от php файла, около посочената линия
     * Прави базово форматиране
     *
     * @param string $file Името на файла, съдържащ PHP код
     * @param int    $line Линията, около която търсим
     */
    public static function getCodeAround($file, $line, $range = 4)
    {
        if (strpos($file, "eval()'d") !== false) {
            
            return;
        }
        
        $code = '';
        
        if (!$file) {
            
            return $code;
        }
        
        $source = @file_get_contents($file);
        if (!$source) {
            
            return $code;
        }
        
        $lines = explode("\n", $source);
        
        $from = max($line - $range - 1, 0);
        $to = min($line + $range, countR($lines));
        $padding = strlen($to);
        for ($i = $from; $i < $to; $i++) {
            $l = str_pad($i + 1, $padding, ' ', STR_PAD_LEFT);
            $style = '';
            if ($i + 1 == $line) {
                $style = " class='debugErrLine' style='background-color:#ff9;'";
            }
            $l = "<span{$style}><span style='border-right:solid 1px #999;padding-right:5px;'>{$l}</span> ".
                str_replace(array('&', '<'), array('&amp', '&lt;'), rtrim($lines[$i])) . "</span>\n";
            $code .= $l;
        }
        
        return $code;
    }
    
    
    /**
     * Анализира стека и премахва тази, част от него, която е създадена след прекъсването
     *
     * @param array $stack
     *
     * @return array [$stack, $breakFile, $breakLine]
     */
    public static function analyzeStack($stack)
    {
        // Вътрешни функции, чрез които може да се генерира прекъсване
        $intFunc = array(
            'bp:debug',
            'errorhandler:core_debug',
            'bp:',
            'wp:',
            'trigger:core_error',
            'error:',
            'expect:',
            'expect404:'
        );
        
        $breakpointPos = $breakFile = $breakLine = null;
        
        foreach ($stack as $i => $f) {
            $f = (array) $f;
            if (isset($f['function']) && in_array(strtolower($f['function'] . ':' . ($f['class'] ?? '')), $intFunc)) {
                $breakpointPos = $i;
            }
        }
        
        if (isset($breakpointPos)) {
            $stack[$breakpointPos] = (array) $stack[$breakpointPos];
            $breakLine = $stack[$breakpointPos]['line'] ?? null;
            $breakFile = $stack[$breakpointPos]['file'] ?? null;
            $stack = array_slice($stack, $breakpointPos + 1);
        }
        
        return array($stack, $breakFile, $breakLine);
    }
    
    
    /**
     * Рендира стека
     */
    private static function renderStack($stack)
    {
        $result = '';
        
        foreach ($stack as $f) {
            $hash = md5($f['file']. ':' . $f['line']);
            $result .= "<hr><br><div id=\"{$hash}\">";
            $result .= core_Html::mixedToHtml($f);
            $result .= '</div>';
        }
        
        return $result;
    }
    
    
    /**
     * Подготвя HTML страница с дебъг информация за съответното състояние
     */
    public static function getDebugPage($state)
    {
        require_once(EF_APP_PATH . '/core/NT.class.php');
        require_once(EF_APP_PATH . '/core/ET.class.php');
        require_once(EF_APP_PATH . '/core/Sbf.class.php');
        require_once(EF_APP_PATH . '/core/Html.class.php');
        
        $data['tabContent'] = $data['tabNav'] = '';
        
        // Дъмп
        if (!empty($state['dump'])) {
            $data['tabNav'] .= ' <li><a href="#">Дъмп</a></li>';
            $data['tabContent'] .= '<div class="simpleTabsContent">' . core_Html::arrayToHtml($state['dump'], self::$dumpOpenLevels, self::$dumpViewLevels) . '</div>';
        }
        
        // Подготовка на стека
        if (isset($state['stack'])) {
            list($stack, $breakFile, $breakLine) = self::analyzeStack($state['stack']);
            $data['tabNav'] .= ' <li><a href="#">Стек</a></li>';
            $data['tabContent'] .= '<div class="simpleTabsContent">' . self::getTraceAsHtml($stack) . '</div>';
        }
        
        // Подготовка на кода
        if (!isset($breakFile) && isset($state['breakFile'])) {
            $breakFile = $state['breakFile'];
        }
        if (!isset($breakLine) && isset($state['breakLine'])) {
            $breakLine = $state['breakLine'];
        }
        
        if (isset($breakFile, $breakLine)) {
            $data['code'] = self::getCodeAround($breakFile, $breakLine);
        }
        
        // Контекст
        if (isset($state['contex'])) {
            $data['tabNav'] .= ' <li><a href="#">Контекст</a></li>';
            $data['tabContent'] .= '<div class="simpleTabsContent">' . core_Html::mixedToHtml($state['contex']) . '</div>';
        }
        
        // Лог
        if ($wpLog = self::getwpLog()) {
            $data['tabNav'] .= ' <li><a href="#">Лог</a></li>';
            $data['tabContent'] .= '<div class="simpleTabsContent">' . $wpLog . '</div>';
        }
        
        // Времена
        if ($timers = self::getTimers()) {
            $data['tabNav'] .= ' <li><a href="#">Времена</a></li>';
            $data['tabContent'] .= '<div class="simpleTabsContent">' . $timers . '</div>';
        }
        
        $data['httpStatusCode'] = $state['httpStatusCode'];
        $data['httpStatusMsg'] = $state['httpStatusMsg'];
        $data['background'] = $state['background'];
        
        if (isset($state['errTitle']) && $state['errTitle'][0] == '@') {
            $state['errTitle'] = substr($state['errTitle'], 1);
        }
        
        if (isset($state['errTitle'])) {
            $data['errTitle'] = $state['errTitle'];
        }
        
        $lineHtml = self::getEditLink($breakFile, $breakLine, $breakLine);
        $fileHtml = self::getEditLink($breakFile);
        
        if (!($state['headerCls'] ?? null)) {
            $data['headerCls'] = 'errorMsg';
        } else {
            $data['headerCls'] = $state['headerCls'] ?? null;
        }
        
        if (isset($state['header'])) {
            $data['header'] = $state['header'];
        } else {
            if (!is_object($state['errType'])) {
                $data['header'] = $state['errType'];
            } else {
                $data['header'] = 'stdClass';
            }

            if ($breakLine && !strpos($fileHtml, "eval()'d code")) {
                $data['header'] .= " на линия <i>{$lineHtml}</i>";
            }
            if ($breakFile) {
                $data['header'] .= " в <i>{$fileHtml}</i>";
            }
        }
        
        if (!empty($state['update'])) {
            $data['update'] = ht::createLink('Обновяване на системата', (array) $state['update']);
        }
        
        // Показваме линковете за работа със сигнала
        if ($state['_debugFileName'] ?? null) {
            $bName = basename($state['_debugFileName'], '.debug');
            
            if ($bName) {
                $data['errTitle'] .= "<span class = 'errTitleLink'>";
                
                $canList = true; //log_Debug::haveRightFor('list');
                $canReport = true; //log_Debug::haveRightFor('report');
                
                if ($canList || $canReport) {
                    $data['errTitle'] .= ' - ';
                }
                
                if ($canList) {
                    $data['errTitle'] .= ht::createLink('разглеждане', array('log_Debug', 'default', 'debugFile' => $bName));
                    
                    $dUrl = log_Debug::getDownalodUrl($bName);
                    if ($dUrl) {
                        $data['errTitle'] .= '|' . ht::createLink('сваляне', $dUrl);
                    }
                }
                
                if ($canReport) {
                    if ($canList) {
                        $data['errTitle'] .= '|';
                    }
                    
                    try {
                        $data['errTitle'] .= log_Debug::getReportLink($bName, 'сигнал', false);
                    } catch (core_exception_Redirect $e) {
                        throw $e;
                    } catch (Throwable $e) {
                    }
                }
                
                $data['errTitle'] .= '</span>';
            }
        }
        
        $tpl = new core_NT(getFileContent('core/tpl/Debug.shtml'));
        
        $res = $tpl->render($data);
        
        return $res;
    }
    
    
    /**
     * Рендира страница за грешка
     */
    private static function getErrorPage(&$state)
    {
        $tpl = new core_NT(getFileContent('core/tpl/Error.shtml'));
        if (isset($state['errTitle']) && $state['errTitle'][0] == '@') {
            $state['errTitle'] = $state['httpStatusMsgBg'];
        }
        
        if (!empty($state['update'])) {
            $state['update'] = ht::createLink('Инициализиране', $state['update'], null, 'ef_icon=img/16/refresh-img.png');
        }
        
        $state['back'] = ht::createLink('Назад', 'javascript:onclick=history.back(-1)', null, 'ef_icon=img/16/back-img.png');
        
        $state['forward'] = ht::createLink('Към сайта', array('Index'), null, 'ef_icon=img/16/next-img.png');

        $state['date'] = dt::now();
        $state['uri'] = str::limitLen(self::redactAuthorizationHeaders($_SERVER['REQUEST_URI']), 255);
        
        if ((EF_DEBUG || log_Debug::haveRightFor('report')) && !empty($state['_debugFileName'])) {
            $bName = basename($state['_debugFileName'], '.debug');
            $state['signal'] = log_Debug::getReportLink($bName, 'Сигнал', 'img/16/headset.png', 'signalLink');
        }

        $page = $tpl->render($state);
        
        return $page;
    }
    
    
    /**
     * Показва съобщението за грешка и евентуално дебъг информация
     *
     * @param $errType   string Тип на грешката ('E_STRICT', 'E_WARNING', 'Несъответствие', 'Изключение', 'Грешка', ...)
     * @param $errMsg    string Съобщение за грешка. Ако започва с число - то се приема за httpStatusCode
     * @param $errDetail string Детайла информация за грешката. Показва се само в дебъг режим
     * @param $dump      array  Масив с данни, които да се покажат в дебъг режим
     * @param $stack     array  Стека на изпълнение на програмата
     * @param $contex    array  Данни, които показват текущото състояние на машината
     * @param $breakFile string Файл, където е възникнало прекъсването
     * @param $breakLine int    Линия на която е възникнало прекъсването
     */
    public static function prepareErrorState($errType, $errTitle, $errDetail, $dump, $stack, $contex, $breakFile, $breakLine, $update = null)
    {
        // Добавяме времето и паметта от настройките и от хита към контекста
        if (is_array($contex)) {
            $contex['MEMORY_LIMIT_VERBAL'] = ini_get('memory_limit');
            $contex['MEMORY_LIMIT'] = core_Os::getBytesFromMemoryLimit($contex['MEMORY_LIMIT_VERBAL']);
            
            $realUsage = true;
            
            $contex['PEAK_MEMORY_USAGE'] = memory_get_peak_usage($realUsage);
            
            if (is_numeric($contex['MEMORY_LIMIT'])) {
                $contex['PEAK_MEMORY_USAGE_PERCENT'] = number_format(($contex['PEAK_MEMORY_USAGE'] / $contex['MEMORY_LIMIT']) * 100, 2) . '%';
            }
            
            $contex['MEMORY_USAGE'] = memory_get_usage($realUsage);
            if (is_numeric($contex['MEMORY_LIMIT'])) {
                $contex['MEMORY_USAGE_PERCENT'] = number_format(($contex['MEMORY_USAGE'] / $contex['MEMORY_LIMIT']) * 100, 2) . '%';
            }
            
            $contex['MAX_EXECUTION_TIME'] = ini_get('max_execution_time');
            
            if (self::$startMicroTime) {
                $contex['DEBUG_LAST_TIMER'] = core_DateTime::getMicrotime() - self::$startMicroTime;
                if ($contex['MAX_EXECUTION_TIME']) {
                    $contex['EXECUTION_TIME_PERCENT'] = number_format(($contex['DEBUG_LAST_TIMER'] / $contex['MAX_EXECUTION_TIME']) * 100, 2) . '%';
                }
            }
            
            $contex['OS_INFO'] = php_uname();
            $contex['PHP_VERSION'] = phpversion();
            
            if (class_exists('core_Db')) {
                try {
                  //  $contex['SQL_VERSION'] = cls::get('core_Db')->connect()->server_info;
                } catch (ErrorException $e) {
                    // Не се прави нищо
                }
            }
            
            $contex['EF_APP_NAME'] = defined('EF_APP_NAME') ? EF_APP_NAME : 'undefined';
            
            // Пътища, които се използват
            $contex['EF_ROOT_PATH'] = defined('EF_ROOT_PATH') ? EF_ROOT_PATH : 'undefined';
            $contex['EF_INDEX_PATH'] = defined('EF_INDEX_PATH') ? EF_INDEX_PATH : 'undefined';
            $contex['EF_SBF_PATH'] = defined('EF_SBF_PATH') ? EF_SBF_PATH : 'undefined';
            $contex['EF_TEMP_PATH'] = defined('EF_TEMP_PATH') ? EF_TEMP_PATH : 'undefined';
            $contex['EF_CONF_PATH'] = defined('EF_CONF_PATH') ? EF_CONF_PATH : 'undefined';
            $contex['EF_UPLOADS_PATH'] = defined('EF_UPLOADS_PATH') ? EF_UPLOADS_PATH : 'undefined';
            $contex['FILEMAN_UPLOADS_PATH'] = defined('FILEMAN_UPLOADS_PATH') ? FILEMAN_UPLOADS_PATH : 'undefined';
            $contex['EF_DOWNLOAD_DIR'] = defined('EF_DOWNLOAD_DIR') ? EF_DOWNLOAD_DIR : 'undefined';
            $contex['FILEMAN_TEMP_PATH'] = defined('FILEMAN_TEMP_PATH') ? FILEMAN_TEMP_PATH : 'undefined';
            $contex['THUMB_IMG_PATH'] = defined('THUMB_IMG_PATH') ? THUMB_IMG_PATH : 'undefined';
            
            $contex['EF_TIMEZONE'] = defined('EF_TIMEZONE') ? EF_TIMEZONE : 'undefined';
            
            $contex['BGERP_GIT_BRANCH'] = defined('BGERP_GIT_BRANCH') ? BGERP_GIT_BRANCH : 'undefined';
            
            $contex['EF_PRIVATE_PATH'] = defined('EF_PRIVATE_PATH') ? EF_PRIVATE_PATH : 'undefined';
            
            $contex['PRIVATE_GIT_BRANCH'] = defined('PRIVATE_GIT_BRANCH') ? PRIVATE_GIT_BRANCH : 'undefined';
            
            $contex['BGERP_LAST_STABLE_VERSION'] = core_Setup::CURRENT_VERSION;
            
            if (defined('DEBUG_FATAL_ERRORS_PATH')) {
                $contex['DEBUG_FATAL_ERRORS_PATH'] = defined('DEBUG_FATAL_ERRORS_PATH') ? DEBUG_FATAL_ERRORS_PATH : 'undefined';
            }
            
            try {
                $uId = core_Setup::get('BGERP_UNIQ_ID');
                $contex['CORE_BGERP_UNIQ_ID']  = $uId ? $uId : 'undefined';
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Exception $e) {
                
            } catch (Throwable $t) {
                
            }
        }
        
        $state = array('errType' => $errType,
            'errTitle' => $errTitle,
            'errDetail' => $errDetail,
            'dump' => $dump,
            'stack' => $stack,
            'contex' => $contex,
            'breakFile' => $breakFile,
            'breakLine' => $breakLine,
            'update' => $update,
        
        );
        
        // Изваждаме от титлата httpStatusCode, ако е наличен
        if ($state['httpStatusCode'] = (int) $errTitle) {
            $pos = strpos($errTitle, (string)$state['httpStatusCode']);
            $pos += strlen($state['httpStatusCode']);
            $state['errTitle'] = trim(substr($errTitle, $pos));
        } else {
            $state['httpStatusCode'] = 500;
        }
        
        list($state['httpStatusMsg'], $state['httpStatusMsgBg'], $state['background']) = self::getHttpStatusMsg($state['httpStatusCode']);

 

        foreach ($state as $key => $value) {
            $state[$key] = self::redactErrorData($value, $key === 'dump');
        }
        return $state;
    }
    
    
    /**
     * Показва състоянието за грешка или/и го записва в локална тем директория или на отдалечен сървър
     */
    public static function renderErrorState($state, $supressShowing = false)
    {
        $errCode = $state['errCode'] ?? 520;
        
        $debugFileName = logHitState($errCode, $state);
        
        if ($debugFileName) {
            $state['_debugFileName'] = $debugFileName;
        }

        // Преди конфигурацията стандартните страници за грешка зависят от незаредени модели.
        if (!defined('EF_DB_NAME') || !defined('EF_SALT')) {
            self::logErrorStateToPhpLog($state);

            if (!$supressShowing && !headers_sent()) {
                $status = ($state['httpStatusCode'] ?? 500) . ' ' . ($state['httpStatusMsg'] ?? 'Internal Server Error');
                header(($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1') . ' ' . $status);
                header('Content-Type: text/plain; charset=UTF-8');
                header('X-Robots-Tag: noindex, nofollow');
                echo $status;
            }

            return;
        }
        
        $debugPage = '';
        if (isDebug() || defined('EF_DEBUG_LOG_PATH') || defined('EF_REMOTE_ERROR_REPORT_URL')) {
            $debugPage = core_Debug::getDebugPage($state);
        }
        
        // В CLI няма HTTP отговор - грешката отива и в STDERR, за да е видима в лога на процеса
        if (!$supressShowing && PHP_SAPI === 'cli' && defined('STDERR')) {
            fwrite(STDERR, ($state['errType'] ?? 'PHP ERROR') . ': ' . ltrim($state['errTitle'] ?? '', '@')
                . ' in ' . ($state['breakFile'] ?? '') . ':' . ($state['breakLine'] ?? '') . "\n");
        }

        // Ако не трябва да подтиснем показването на глешката и хедърите все още не са изпратени, показваме
        if (!$supressShowing && !headers_sent()) {
            header(($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1') . ' ' . $state['httpStatusCode'] . ' ' . $state['httpStatusMsg']);
            header('Content-Type: text/html; charset=UTF-8');
            header('X-Robots-Tag: noindex, nofollow');
            
            echo isDebug() ? $debugPage : self::getErrorPage($state);
        }
        
        // Премахваме линковете, които не трябва да се показват
        $debugPage = preg_replace('/\<span class = \'errTitleLink\'>.*\<\/span>/', '', $debugPage);
        
        // Определяме заглавието на грешката в лога
        $ctr = $_GET['Ctr'] ?? 'Index';
        $act = $_GET['Act'] ?? 'default';
        $title = (defined('EF_DB_NAME') ? EF_DB_NAME : 'unknown') . '_' . $ctr . '_' . $act . '_' . $state['httpStatusCode'];
        $title = preg_replace('/[^A-Za-z0-9_?!]/', '_', $title);
        
        // Ако е необходимо записваме дебъг информацията
        if (defined('EF_DEBUG_LOG_PATH')) {
            core_Os::forceDir(EF_DEBUG_LOG_PATH);
            @file_put_contents(EF_DEBUG_LOG_PATH . "/{$title}.html", $debugPage);
        }
        
        // Логваме на отдалечен сървър
        if (defined('EF_REMOTE_ERROR_REPORT_URL') && self::$isErrorReporting) {
            $errTitle = ltrim($state['errTitle'] ?? '', '@');
            $httpStatusCode = (int) ($state['httpStatusCode'] ?? 500);

            // Клиентските грешки (4xx), генерирани най-често от ботове, не се рапортуват,
            // а останалите - при спазване на локална дедупликация и лимит на честотата
            if (self::mustReportRemotely($state) && self::passRemoteReportLimit("{$ctr}|{$act}|{$errTitle}|{$httpStatusCode}")) {
                $data = array('data' => gzcompress($debugPage),
                    'domain' => $_SERVER['SERVER_NAME'] ?? '',
                    'errCtr' => $ctr,
                    'errAct' => $act,
                    'dbName' => defined('EF_DB_NAME') ? EF_DB_NAME : 'unknown',
                    'title' => $errTitle,
                    'httpCode' => $httpStatusCode,
                );

                // Ако отдалеченият сървър не е достъпен, грешката се записва в PHP лога
                if (self::$isRemoteReportingBroken || !self::sendRemoteErrorReport(EF_REMOTE_ERROR_REPORT_URL, $data)) {
                    self::logErrorStateToPhpLog($state);
                }
            }
        }
    }


    /**
     * Запазва първоначалната грешка, когато стандартният рапорт не е възможен
     */
    protected static function logErrorStateToPhpLog($state)
    {
        error_log('[' . ($_SERVER['SERVER_NAME'] ?? 'unknown') . '] '
            . ($state['errType'] ?? 'PHP ERROR') . ': ' . ($state['errTitle'] ?? '')
            . ' in ' . ($state['breakFile'] ?? '') . ':' . ($state['breakLine'] ?? ''));
    }


    /**
     * Изпраща рапорта за грешката на отдалечения сървър
     *
     * Гарантира се, че цялата операция няма да отнеме повече от REMOTE_ERROR_REPORT_TIMEOUT
     * секунди и че при недостъпен сървър няма да се генерира PHP грешка. Ако сървърът не е
     * отговорил, следващите рапорти в същия хит се пропускат
     *
     * @param string $url
     * @param array  $data
     *
     * @return bool - дали рапортът е изпратен успешно
     */
    protected static function sendRemoteErrorReport($url, $data)
    {
        $timeout = self::REMOTE_ERROR_REPORT_TIMEOUT;
        $content = http_build_query($data);
        $httpStatus = 0;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);

            curl_setopt_array($ch, array(
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $content,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => array('Content-Type: application/x-www-form-urlencoded', 'Expect:'),

                // Общо време за цялата операция - вкл. резолването на името,
                // свързването и четенето на отговора
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => $timeout,

                // Таймаутите да не се реализират чрез сигнали
                CURLOPT_NOSIGNAL => true,

                // Без пренасочвания - всяко от тях е нова заявка с нов таймаут
                CURLOPT_FOLLOWLOCATION => false,

                // Не дава грешки при selfsigned сертификат
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
            ));

            $result = @curl_exec($ch);
            $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        } else {
            // use key 'http' even if you send the request to https://...
            $options = array(
                'http' => array(
                    'header' => "Content-type: application/x-www-form-urlencoded\r\nConnection: close\r\n",
                    'method' => 'POST',
                    'content' => $content,
                    'timeout' => $timeout,
                    'ignore_errors' => true,

                    // Без пренасочвания - всяко от тях е нова заявка с нов таймаут
                    'max_redirects' => 1,
                ),
                'ssl' => array(
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true,
                ),
            );

            // Подтискаме грешката - иначе тя влиза в обработчика на грешките и
            // измества страницата на оригиналната грешка
            $result = @file_get_contents($url, false, stream_context_create($options));
            foreach ($http_response_header ?? array() as $responseHeader) {
                if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/i', $responseHeader, $matches)) {
                    $httpStatus = (int) $matches[1];
                }
            }
        }

        // При проблем спираме опитите до края на хита
        $success = $result !== false && $httpStatus >= 200 && $httpStatus < 300;
        self::$isRemoteReportingBroken = !$success;

        return $success;
    }


    /**
     * Определя дали грешката трябва да се рапортува на отдалечения сървър
     *
     * Клиентските грешки (4xx) най-често са предизвикани от ботове, сканиращи за
     * несъществуващи адреси, и не индикират проблем в системата. Рапортуват се
     * само ако хитът идва от логнат потребител или от вътрешен линк в истински браузър
     *
     * @param array $state
     *
     * @return bool
     */
    protected static function mustReportRemotely($state)
    {
        $httpStatusCode = (int) ($state['httpStatusCode'] ?? 500);

        // Всичко, което не е клиентска грешка, се рапортува
        if ($httpStatusCode < 400 || $httpStatusCode >= 500) {

            return true;
        }

        // Счупен вътрешен линк - референтът е от домейна на системата. Ботовете често
        // пращат Referer към самия сайт, затова се изисква и валидна brid бисквитка
        $refHost = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_HOST);
        if ($refHost && strcasecmp($refHost, $_SERVER['SERVER_NAME'] ?? '') === 0 && self::isHitFromBrowser()) {

            return true;
        }

        // Хит от логнат потребител - не е бот
        try {
            if (core_Users::getCurrent('id', false)) {

                return true;
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Exception $e) {
        } catch (Throwable $t) {
        }

        return false;
    }


    /**
     * Дали хитът идва от истински браузър - с валидна brid бисквитка, която не е за бот
     *
     * @return bool
     */
    protected static function isHitFromBrowser()
    {
        try {
            $brid = log_Browsers::getBrid(false);

            return !empty($brid) && !log_Browsers::isBotBrid($brid, false);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Exception $e) {
        } catch (Throwable $t) {
        }

        return false;
    }


    /**
     * Локална дедупликация и ограничаване на честотата на отдалечените рапорти
     *
     * Същата грешка (по подпис) не се рапортува повторно в рамките на
     * CORE_REMOTE_REPORT_DEDUP_PERIOD секунди, а общият брой рапорти се
     * ограничава до CORE_REMOTE_REPORT_MAX_PER_HOUR на час. Състоянието се пази
     * във файл в темп директорията - при грешка базата може да е недостъпна
     *
     * @param string $signature - подпис на грешката
     *
     * @return bool - дали рапортът може да се изпрати
     */
    protected static function passRemoteReportLimit($signature)
    {
        // Без темп директория не ограничаваме - по-добре да рапортуваме
        if (!defined('EF_TEMP_PATH')) {

            return true;
        }

        try {
            $now = time();
            $file = EF_TEMP_PATH . '/remoteErrorReports.json';

            $data = null;
            $content = @file_get_contents($file);
            if ($content !== false) {
                $data = @json_decode($content, true);
            }
            if (!is_array($data) || !is_array($data['sig'] ?? null)) {
                $data = array('hour' => 0, 'cnt' => 0, 'sig' => array());
            }

            // При нов часови прозорец нулираме брояча
            $hour = (int) floor($now / 3600);
            if ($data['hour'] != $hour) {
                $data['hour'] = $hour;
                $data['cnt'] = 0;
            }

            // Премахваме изтеклите подписи
            foreach ($data['sig'] as $s => $ts) {
                if ($ts < $now - CORE_REMOTE_REPORT_DEDUP_PERIOD) {
                    unset($data['sig'][$s]);
                }
            }

            $sig = md5($signature);

            // Същата грешка е рапортувана скоро или лимитът за часа е достигнат
            if (isset($data['sig'][$sig]) || $data['cnt'] >= CORE_REMOTE_REPORT_MAX_PER_HOUR) {

                return false;
            }

            $data['sig'][$sig] = $now;
            $data['cnt']++;

            @file_put_contents($file, json_encode($data), LOCK_EX);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Exception $e) {
        } catch (Throwable $t) {
        }

        return true;
    }


    /**
     * Прихваща състоянията на грешка и завършването на програмата (в т.ч. и аварийно)
     */
    public static function setErrorWaching()
    {
        // От тук нататък спираме показването на грешки
        ini_set('display_errors', '0');
        
        // рапортуваме само тези, които са зададени в конфиг. константа
        set_error_handler(array('core_Debug', 'errorHandler'));
        
        register_shutdown_function(array('core_Debug', 'shutdownHandler'));
    }
    
    
    /**
     * Функция - обработвач на състоянията на грешки
     */
    public static function errorHandler($errno, $errstr, $breakFile, $breakLine)
    {
        // Ако грешката нито ще я показваме нито ще я логваме - връщаме управлението
        if (!($errno & CORE_ERROR_REPORTING_LEVEL) && !($errno & CORE_ERROR_LOGGING_LEVEL)) {
            
            return;
        }
        
        // Когато сме в режим на маскиране на грешките (@) да не показваме съобщение
        // PHP 7.x: @op → error_reporting() == 0 inside handler
        // PHP 8.0+: @op → error_reporting() returns configured level; use bitwise check
        if (CORE_ENABLE_SUPRESS_ERRORS && (error_reporting() == 0 || !($errno & error_reporting()))) {

            return;
        }

        // В работния процес на сетъпа die би прекъснал и останалите пакети.
        // Само грешките, които иначе спират изпълнението, стигат до catch на пакета.
        if (!empty($GLOBALS['setupFlag']) && ($errno & CORE_ERROR_REPORTING_LEVEL)) {
            throw new ErrorException($errstr, 0, $errno, $breakFile, $breakLine);
        }
        
        // Подготвяме състоянието, отговарящо на грешката
        $errType = self::getErrorLevel($errno);
        $errcontext ='';
        $state = self::prepareErrorState($errType, '500 @' . $errstr, $errstr, null, debug_backtrace(), $errcontext, $breakFile, $breakLine);
        
        // Ако грешката само ще я логваме, но няма да я показваме - поддтискаме показването
        if (!($errno & CORE_ERROR_REPORTING_LEVEL) && ($errno & CORE_ERROR_LOGGING_LEVEL)) {
            // Само логваме показването на грешката
            self::renderErrorState($state, true);
        } else {
            self::renderErrorState($state);
            die;
        }
    }
    
    
    /**
     * Кратка диагностика за HTML журнала на сетъпа, без аргументите от стека и пълния път.
     */
    public static function formatSetupError(Throwable $e)
    {
        $type = get_class($e) === 'ErrorException' ? self::getErrorLevel($e->getSeverity()) : get_class($e);
        $path = str_replace('\\', '/', $e->getFile());
        $source = basename(dirname($path)) . '/' . basename($path) . ':' . $e->getLine();
        $message = self::redactErrorData($type . ': ' . $e->getMessage() . ' (' . $source . ')');

        return htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }


    /**
     * Извиква се преди спиране на програмата. Ако има грешка - показва я.
     */
    public static function shutdownHandler()
    {
        if ($error = error_get_last()) {
            if (!($error['type'] & CORE_ERROR_REPORTING_LEVEL)) {
                
                return;
            }
            
            $errType = self::getErrorLevel($error['type']);
            
            $state = self::prepareErrorState($errType, '500 @' . $error['message'], $error['message'], null, null, $_SERVER, $error['file'], $error['line']);
            self::renderErrorState($state);
            die;
        }
    }
    
    
    /**
     * Връща новото на грешката
     */
    private static function getErrorLevel($errorCode)
    {
        switch ($errorCode) {
                case E_ERROR:
                    $name = 'E_ERROR';
                    break;
                case E_WARNING:
                    $name = 'E_WARNING';
                    break;
                case E_PARSE:
                    $name = 'E_PARSE ERROR';
                    break;
                case E_NOTICE:
                    $name = 'E_NOTICE';
                    break;
                case E_CORE_ERROR:
                    $name = 'E_CORE_WARNING';
                    break;
                case E_CORE_WARNING:
                    $name = 'E_CORE_WARNING';
                    break;
                case E_COMPILE_ERROR:
                    $name = 'E_COMPILE_ERROR';
                    break;
                case E_USER_ERROR:
                    $name = 'E_USER_ERROR';
                    break;
                case E_USER_WARNING:
                    $name = 'E_USER_WARNING';
                    break;
                case E_STRICT:
                    $name = 'E_STRICT';
                    break;
                case E_USER_NOTICE:
                    $name = 'E_USER_NOTICE';
                    break;
                case E_RECOVERABLE_ERROR:
                    $name = 'E_RECOVERABLE_ERROR';
                    break;
                case E_DEPRECATED:
                    $name = 'E_DEPRECATED';
                    break;
                case E_USER_DEPRECATED:
                    $name = 'E_USER_DEPRECATED';
                    break;
                default:
                    $name = "ERROR №{$errorCode}";
        }
        
        return $name;
    }
    
    
    /**
     * Връща вербалния http статус на ексепшъна
     */
    private static function getHttpStatusMsg($httpStatusCode)
    {
        switch ($httpStatusCode) {
            case 400:
                $httpStatusMsg = 'Bad Request';
                $httpStatusMsgBg = 'Грешна заявка';
                $background = '#c00';
                break;
            case 401:
                $httpStatusMsg = 'Unauthorized';
                $httpStatusMsgBg = 'Недостатъчни права';
                $background = '#c60';
                break;
            case 403:
                $httpStatusMsg = 'Forbidden';
                $httpStatusMsgBg = 'Забранен достъп';
                $background = '#c06';
                break;
            case 404:
                $httpStatusMsg = 'Not Found';
                $httpStatusMsgBg = 'Липсваща страница';
                $background = '#c33';
                break;
            default:
                $httpStatusMsg = 'Internal Server Error';
                $httpStatusMsgBg = 'Грешка в сървъра';
                $background = '#d22';
                break;
        }
        
        return array($httpStatusMsg, $httpStatusMsgBg, $background);
    }
    
    
    /**
     * Връща, ако може линк за редактиране на файла
     */
    public static function getEditLink($file, $line = null, $title = null)
    {
        if (strpos($file, "eval()'d code")) {
            if (!$title) {
                $title = $file;
            }
            list($file, $line) = explode('(', $file);
            $line = (int) $line;
        }
        
        if (!$title) {
            if (!$line) {
                //$line = 1;
                $title = $file;
            } else {
                $title = $file . ':' . $line;
            }
        }
        
        if (defined('EF_DEBUG_EDIT_URL')) {
            
            if(defined('EF_DEBUG_EDIT_REPLACE')) {
                $r = EF_DEBUG_EDIT_REPLACE;
                $file = str_replace($r[0], $r[1], $file);
            }

            $fromTo = array('FILE' => $file);

            if ($line) {
                $fromTo['LINE'] = urlencode($line);
            }

            $tpl = new core_NT(EF_DEBUG_EDIT_URL);
            $editUrl = $tpl->render($fromTo);
        }

        if (!empty($editUrl)) {
            $title = "<a href='{$editUrl}'>{$title}</a>";
        }
        
        return $title;
    }
    
    
    /**
     * Дали се намираме в DEBUG режим
     * Намираме се в DEBUG режим, ако е изпълнено едно от следните неща:
     * - Константата EF_DEBUG === TRUE
     * - Текущото ни IP се съдържа в списъка от IP-та, който се намира в константата EF_DEBUG
     * - Има куки със стойност = 1, чието име е хеш на конкатинираното ни IP, EF_SALT и 'DEBUG'
     */
    public static function isDebug()
    {
        // Връщаме кеширания резултат ако има такъв
        if (is_bool(self::$isDebug)) {
            
            return self::$isDebug;
        }
        
        // IP на потребителя
        $realIpAdd = $_SERVER['REMOTE_ADDR'];
        
        // Ако не е дефинирана константата или, ако e IP-то ни е от масива
        if (defined('EF_DEBUG') && (EF_DEBUG === true || strpos('' . EF_DEBUG, $realIpAdd) !== false)) {
            self::$isDebug = true;
            
            return true;
        }
        
        $cookieName = self::getDebugCookie();
        
        if ($_COOKIE[$cookieName] ?? null) {
            self::$isDebug = true;
            
            return true;
        }
        
        // Не се намираме в DEBUG режим
        self::$isDebug = false;
        
        return false;
    }
    
    
    /**
     * Връща масив с два елемента - име на куки и стойност на куки, които са флаг за дебъг режим
     * Те за висят от IP адреса на потребителя и от EF_SALT
     */
    public static function getDebugCookie()
    {
        $cookie = 'n' . md5(EF_SALT . $_SERVER['REMOTE_ADDR'] . 'DEBUG2');
        
        return $cookie;
    }
    
    
    /**
     * Задава куки за дебъг режим
     */
    public static function setDebugCookie()
    {
        setcookie(self::getDebugCookie(), time(), time() + DEBUG_COOKIE_LIFETIME, '/');
        
        self::$isDebug = true;
    }
}
