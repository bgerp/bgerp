<?php


/**
 * Клас  'type_Time' - Тип за продължителност от време
 *
 *
 * @category  ef
 * @package   type
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2012 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class type_Time extends type_Varchar
{
    /**
     * MySQL тип на полето в базата данни
     */
    public $dbFieldType = 'int';
    
    
    /**
     * Дължина на полето в mySql таблица
     */
    public $dbFieldLen = '11';
    
    
    /**
     * Стойност по подразбиране
     */
    public $defaultValue = 0;
    
    
    /**
     * Клас за <td> елемент, който показва данни от този тип
     */
    public $tdClass = 'centerCol';
    
    
    /**
     * Стойности, означаващи 0, на момента, on time
     */
    protected $zeroArr = array('na momenta', 'vednaga', 'on time', 'nezabavno', 'immediately', 'bez ogranichenie');
    
    
    /**
     * Функция за закръгляне към определени интервали от време, зависещи от прагове
     *
     * @param int   $time
     * @param array $limitsToItervals
     *
     * @return int
     */
    public static function round($time, $limitsToItervals = array(864000 => 86400, 36000 => 3600, 600 => 60))
    {
        foreach ($limitsToItervals as $limit => $interval) {
            if ($time >= $limit) {
                // Закръгляме времето
                $time = round($time / $interval) * $interval;
                break;
            }
        }
        
        return $time;
    }
    
    
    /**
     * Конвертира от вербална стойност
     */
    public function fromVerbal_($val)
    {
        $val = trim((string) $val);
        
        // Празна стойност се приема за NULL
        if ($val === '') {
            
            return;
        }
        
        if (is_numeric($val)) {
            switch ($this->params['uom'] ?? null) {
                case 'years':
                    $val = $val * 12 * core_DateTime::SECONDS_IN_MONTH;
                    break;
               case 'months':
                    $val = $val * core_DateTime::SECONDS_IN_MONTH;
                    break;
                case 'weeks':
                    $val = $val * 7 * 24 * 60 * 60;
                    break;
                case 'days':
                    $val = $val * 24 * 60 * 60;
                    break;
                case 'hours':
                    $val = $val * 60 * 60;
                    break;
                case 'minutes':
                    $val = $val * 60;
                    break;
                default:
                    break;
            }
            
            return round($val);
        }
        
        $val = strtolower(str::utf2ascii($val));
        
        // Проверка за стойности, означаващи 0, на момента, on time
        foreach ($this->zeroArr as $w) {
            if ($val == $w || $val == tr($w)) {
                
                return 0;
            }
        }

        $secundes = $minutes = $hours = $days = $weeks = $months = $years = 0;

        // Извличаме секундите от текста
        $matches = array();
        if (preg_match(str::utf2ascii('/(\d+[.|,\d]*)[ ]*(s|second|seconds|sec|секунда|сек|с|секунди)\b/'), $val, $matches)) {
            $secundes = $matches[1];
        }
        
        // Извличаме минутите от текста
        if (preg_match(str::utf2ascii('/(\d+[.|,\d]*)[ ]*(m|minute|minutes|min|минута|мин|м|минути)\b/'), $val, $matches)) {
            $minutes = $matches[1];
        }
        
        // Извличаме часовете от текста
        if (preg_match(str::utf2ascii('/(\d+[.|,\d]*)[ ]*(h|hour|hours|ч|час|часа|часове)\b/'), $val, $matches)) {
            $hours = $matches[1];
        }
        
        // Извличаме дните от текста
        if (preg_match(str::utf2ascii('/(\d+[.|,\d]*)[ ]*(d|day|days|д|ден|дни|дена)\b/'), $val, $matches)) {
            $days = $matches[1];
        }
        
        // Извличаме седмиците от текста
        if (preg_match(str::utf2ascii('/(\d+[.|,\d]*)[ ]*(w|week|weeks|сед|седм|седмица|седмици)\b/'), $val, $matches)) {
            $weeks = $matches[1];
        }
        
        // Извличаме месеците от текста
        if (preg_match(str::utf2ascii('/(\d+[.|,\d]*)[ ]*(mon|month|months|мес|месец|месеца|месеци)\b/'), $val, $matches)) {
            $months = $matches[1];
        }
        
        // Извличаме годините от текста
        if (preg_match(str::utf2ascii('/(\d+[.|,\d]*)[ ]*(y|year|years|г|год|година|години)\b/'), $val, $matches)) {
            $years = $matches[1];
        }
        
        if (preg_match('/([\d]{1,2}):([\d]{1,2}):([\d]{1,2})\b/', $val, $matches)) {
            $hours = $matches[1];
            $minutes = $matches[2];
            $secundes = $matches[3];
        } elseif (preg_match('/([\d]{1,2}):([\d]{1,2})\b/', $val, $matches)) {
            // Извличаме информация за часове и минути във формат 23:50
            $hours = $matches[1];
            $minutes = $matches[2];
        }
        
        // На колко е равна една година и един месец?
        if ($secundes || $minutes || $hours) {
            $monthDuration = 30 * 24 * 60 * 60;
            $yearDuration = 365 * 24 * 60 * 60;
        } else {
            $monthDuration = core_DateTime::SECONDS_IN_MONTH;
            $yearDuration = $monthDuration * 12;
        }
        
        if (strlen($secundes) || strlen($minutes) || strlen($hours) || strlen($days) || strlen($weeks) || strlen($months) || strlen($years)) {
            $duration = $secundes + 60 * $minutes + 60 * 60 * $hours + 24 * 60 * 60 * $days + 7 * 24 * 60 * 60 * $weeks + $months * $monthDuration + $years * $yearDuration;
            
            return $duration;
        }
        $this->error = 'Непознат формат за продължителност';
    }
    
    
    /**
     * Рендира HTML инпут поле
     */
    public function renderInput_($name, $value = '', &$attr = array())
    {
        if (is_numeric($value)) {
            $value = $this->toVerbal_($value);
        }
        
        if (!$this->suggestions) {
            $this->suggestions = array();
            
            $this->suggestions[''] = '';
            
            if (!empty($this->params['suggestions'])) {
                $suggestions = explode('|', $this->params['suggestions']);
                
                foreach ($suggestions as $opt) {
                    $this->suggestions[$opt] = $opt;
                }
                
                if ($value) {
                    $this->suggestions[$value] = $value;
                }
            } else {
                $this->suggestions += array(
                    'на момента' => 'на момента',
                    '5 мин.' => '5 мин.',
                    '10 мин.' => '10 мин.',
                    '15 мин.' => '15 мин.',
                    '30 мин.' => '30 мин.',
                    '45 мин.' => '45 мин.',
                    '45 мин.' => '45 мин.',
                    '1 час' => '1 час',
                    '2 часа' => '2 часа',
                    '8 часа' => '8 часа',
                    '1 ден' => '1 ден',
                    '2 дена' => '2 дена',
                    '3 дена' => '3 дена',
                    '7 дена' => '7 дена');
            }
        }
        
        $this->params['size'] = 13;
        $attr['class'] = ($attr['class'] ?? '') . ' timeDuration';
        
        $uom = $this->params['uom'] ?? null;
        unset($this->params['uom']);
        $this->fromVerbalSuggestions($value);
        $this->params['uom'] = $uom;
        
        return parent::renderInput_($name, $value, $attr);
    }
    
    
    /**
     * Форматира числото в удобна за четене форма
     */
    public function toVerbal_($value)
    {
        if (!isset($value) || !is_numeric($value)) {
            
            return;
        }

        $res = null;

        $colorizeMinus = null;
        if (($value < 0) && ($this->params['colorizeMinus'] ?? null)) {
            $colorizeMinus = $this->params['colorizeMinus'];
        }

        $v = abs($value);
        $restDays = ($v % core_DateTime::SECONDS_IN_MONTH);

        $days = $months = $years = $weeks = $hours = $minutes = $secundes = '';

        if (($restDays % (24 * 60 * 60)) == 0) {
            $days = $restDays / (24 * 60 * 60);
            $months = floor($v / core_DateTime::SECONDS_IN_MONTH);
            $years = floor($months / 12);
            $months = $months - $years * 12;
        } else {
            $weeks = floor($v / (7 * 24 * 60 * 60));
            $days = floor(($v - $weeks * (7 * 24 * 60 * 60)) / (24 * 60 * 60));
            $hours = floor(($v - $weeks * (7 * 24 * 60 * 60) - $days * (24 * 60 * 60)) / (60 * 60));
            $minutes = floor(($v - $weeks * (7 * 24 * 60 * 60) - $days * (24 * 60 * 60) - $hours * 60 * 60) / 60);
            $secundes = floor(($v - $weeks * (7 * 24 * 60 * 60) - $days * (24 * 60 * 60) - $hours * 60 * 60 - $minutes * 60));
        }
        
        if (isset($this->params['noSmart'])) {
            $uom = !empty($this->params['uom']) ? $this->params['uom'] : 'sec';
            $decimals = !empty($this->params['decimals']) ? $this->params['decimals'] : 0;

            switch ($uom) {
                case 'years':
                    $v = $v / (12 * core_DateTime::SECONDS_IN_MONTH);
                    $suffix = tr('год.');
                    break;
                case 'months':
                    $v = $v / core_DateTime::SECONDS_IN_MONTH;
                    $suffix = tr('мес.');
                    break;
                case 'weeks':
                    $v = $v / (7 * 24 * 60 * 60);
                    $suffix = tr('седм.');
                    break;
                case 'days':
                    $vMod = $v % (24 * 60 * 60);
                    $days = round(($v - $vMod) / (24 * 60 * 60));
                    $hoursLeft = ($vMod) ? round($vMod / 3600) : 0;

                    $res = round($days, $decimals) . " " . (($days == 1) ? tr('ден') : tr('дни'));
                    if($hoursLeft){
                        $res .= " " . tr('и') . " {$hoursLeft} " . tr('ч.');
                    }

                    return $res;
                case 'hours':
                    $vMod = $v % 3600;
                    $hours = round(($v - $vMod) / 3600);
                    $minutesLeft = ($vMod) ? round($vMod / 60) : 0;

                    $hoursLeft = round($hours, $decimals);
                    if($minutesLeft){
                        $minutesLeft = str_pad($minutesLeft, 2, '0', STR_PAD_LEFT);;
                        $res = "{$hoursLeft}:{$minutesLeft} " . tr('ч.');
                    } else {
                        $res = $hoursLeft . " " . (($hours == 1) ? tr('час') : tr('часа'));
                    }

                    return $res;
                case 'minutes':
                    $v = $v / 60;
                    $suffix = tr('мин.');
                    break;
                default:

                    $suffix = tr('сек.');
                    break;
            }
            
            return round($v, $decimals) . ' ' . $suffix;
        }
        
        if ($format = ($this->params['format'] ?? null)) {
            $repl = array();
            $repl['y'] = "{$years}";
            $repl['n'] = "{$months}";
            $repl['w'] = "{$weeks}";
            $repl['d'] = "{$days}";
            $repl['h'] = "{$hours}";
            $repl['H'] = sprintf('%02d', $hours);
            $repl['m'] = "{$minutes}";
            $repl['M'] = sprintf('%02d', $minutes);
            $repl['s'] = "{$secundes}";
            $repl['S'] = sprintf('%02d', $secundes);
            
            $res = str_replace(array_keys($repl), $repl, $format);
            
            return $res;
        }
        
        
        if ($v == 0) {
            // Ако времето е нула връщаме тази стойност от опциите
            // отговаряща на 0 време
            $suggestions = explode('|', $this->params['suggestions'] ?? '');
            foreach ($suggestions as $string) {
                if (in_array(strtolower(str::utf2ascii($string)), $this->zeroArr)) {
                    
                    return tr($string);
                }
            }
        }
        
        if ($years > 0) {
            $res .= "{$years} " . tr('год.');
        }
        
        if ($months > 0) {
            if ($years > 0) {
                $res .= ' ' . tr('и') . ' ';
            }
            $res .= "{$months} " . tr('мес.');
        }
        
        if ($weeks > 0) {
            if ($days == 0) {
                $res .= "{$weeks} " . tr('седм.');
            } else {
                $days += $weeks * 7;
            }
        }
        
        if ($days > 0) {
            if ($days == 1) {
                $res .= '1 ' . tr('ден');
            } elseif ($days == 2) {
                $res .= '2 '  . tr('дни');
            } else {
                $res .= "{$days} " . tr('дни');
            }
        }
        
        if ($hours > 0) {
            if ($minutes > 0) {
                $res .= $res ? ', ' : '';
            } else {
                $res .= $res ? ' ' . tr('и') . ' ' : '';
            }
            $res .= ($hours == 1) ? '1 ' . tr('час') : "{$hours} " . tr('часа');
        }
        
        if ($minutes > 0) {
            $res .= $res ? ' ' . tr('и') . ' ' : '';
            
            $res .= "{$minutes} " . tr('мин.');
        }
        
        if ($secundes > 0) {
            $res .= $res ? ' ' . tr('и') . ' ' : '';
            
            $res .= "{$secundes} " . tr('сек.');
        }

        if (isset($colorizeMinus)) {
            $res = "<span class='{$colorizeMinus}'>{$res}</span>";
        }

        return isset($res) ? $res : $value;
    }
}
