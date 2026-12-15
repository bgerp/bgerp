<?php


/**
 * Клас 'expert_Dataset'
 *
 * Клас за експертни данни
 *
 *
 * @category  vendors
 * @package   expert
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class expert_Dataset extends core_BaseClass
{
    /**
     * Стойности на променливите
     */
    public $vars = array();
    
    
    /**
     * Достоверности на променливите
     */
    public $trusts = array();
    
    
    /**
     * Масив със всички праила за сетване на променливи
     */
    public $rules = array();
    
    
    /**
     * Задава стойност на променлива
     */
    public function addRule($name, $expr, $cond = null, $priority = null)
    {
        // Нормализация на параметрите
        $name = trim((string) $name);
        $cond = trim((string) $cond);
        $expr = trim((string) $expr);
        $name = ltrim($name, '$');
        
        // Избягване на дублирани правила
        if (isset($this->rules[$name]) && is_array($this->rules[$name])) {
            foreach ($this->rules[$name] as $id => $r) {
                if ($r->name == $name && $r->expr == $expr && $r->cond == $cond) {
                    if (($r->priority ?? null) < $priority) {
                        unset($this->rules[$name][$id]);
                    } else {
                        // Не записваме това правило, защото има същото
                        return;
                    }
                }
            }
        }
        
        $id = substr(md5($name . $expr . $cond . $priority), 0, 8);
        
        $rule = (object) array('name' => $name, 'expr' => $expr, 'cond' => $cond, 'state' => 'pending', 'order' => countR($this->rules[$name] ?? array()) + 1, 'priority' => $priority);
        
        $rule->exprVars = $this->extractVars($expr);
        
        $rule->condVars = $this->extractVars($cond);
        
        // Не може правило за дадена променлива да зависи от нея
        expect(empty($rule->condVars[$rule->name]) && empty($rule->exprVars[$rule->name]));
        
        
        if (isset($this->rules[$name][$id])) {
            $this->log[] = "<br>Warning: Дублиране на правило \${$name} = {$expr} ({$cond}";
        }
        
        $this->rules[$name][$id] = $rule;
    }
    
    
    /**
     * Мегически метод, който се извиква, ако обекта се използва като функция
     */
    public function __invoke($name, $expr, $cond = null, $priority = null)
    {
        static $files = array();
        
        $stack = debug_backtrace();
        $file = $stack[0]['file'] ?? null;
        $lineNum = $stack[0]['line'] ?? null;
        
        // Правило от eval()-нат код няма файл, от който да се прочете редът
        if ($file && !isset($files[$file])) {
            $files[$file] = is_file($file) ? explode("\n", file_get_contents($file)) : array();
        }
        
        $line = ($file && $lineNum && isset($files[$file][$lineNum - 1])) ?
            trim($files[$file][$lineNum - 1]) : '';
        
        if (strpos($line, ', "')) {
            $this->log[] = "<br>Warning: Възможен проблем с двойни кавички в правилото <b>{$line}</b>";
        }
        
        $this->addRule($name, $expr, $cond, $priority);
    }
    
    
    /**
     * Връща масив с ключове и стойности - всички променливи, които се срещат в израза
     * Променливире започват с '$' и имат само латински букви.
     */
    private function extractVars($expr)
    {
        $res = array();
        $matches = array();
        
        $ptr = '/\$([a-z][a-z0-9_]{0,})/i';
        
        preg_match_all($ptr, $expr, $matches);
        
        foreach ($matches[1] as $name) {
            $res[$name] = $name;
        }
        
        return $res;
    }
    
    
    /**
     * Задава стойност на посочената променлива
     */
    private function setVar($var, $value, $trust = 0.6, $log = '')
    {
        if (!strpos($var, '[]')) {

            // Празният стринг се пази като NULL - в PHP 8 аритметиката с '' е фатална,
            // а NULL се държи като празната стойност в PHP 7
            if ($value === '') {
                $value = null;
            }

            $this->vars[$var] = $value;
            $this->trusts[$var] = $trust;
        } else {
            expect(substr($var, -2) == '[]');
            $array = substr($var, 0, strlen($var) - 2);
            if (is_string($this->vars[$array] ?? null)) {
                $this->vars[$array] = array($this->vars[$array]);
            }
            $this->vars[$array][] = $value;
        }
        
        $logValue = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
        $this->log[] = "<li style='color:green;'>{$var} = {$logValue}; " . round($trust * 100) . "% {$log}</li>";
    }
    
    
    /**
     * Връща стойността на дадена променлива
     */
    private function getVar($var)
    {
        return $this->vars[$var];
    }
    
    
    /**
     * Опитва се да приложи правилото към данните
     * Трябва в резултат да получи:
     * $rule->value = стойност на правилото
     * $rule->trust = достоверност
     * $rule->state = fail, pending, used
     */
    private function prepareRule(&$rule)
    {
        if ($rule->state != 'pending') {
            
            return;
        }
        
        if (!empty($this->trusts[$rule->name])) {
            $rule->state = 'block';
            $rule->reason = 'Използвано е друго правило';
            
            return;
        }

        $trust = $maxTrust = max($rule->priority < 0 ? pow(3, floatval($rule->priority) / 20) : 0.1, 1 + floatval($rule->expr != '' && $rule->expr != '0' && $rule->expr != '""') - $rule->order / 100000 + floatval($rule->priority));
        $div = 3;
        
        $vars = $rule->exprVars + $rule->condVars;
        
        $maxTrust += countR($vars);
        $div += countR($vars);
        
        foreach ($vars as $n) {
            
            // Ако нямаме достоверност за стойността и нямаме правило за нея - правилото е блокирано
            if (!(($this->trusts[$n] ?? 0) > 0)) {
                if (!isset($this->rules[$n])) {
                    $rule->state = 'block';
                    $rule->reason = "Липсват правила за {$n}";
                    
                    return;
                }
                $havePending = false;
                foreach ($this->rules[$n] as $id => $rN) {
                    if ($rN->state == 'pending' || (!empty($rN->trust) && isset($rN->value))) {
                        $havePending = true;
                        break;
                    }
                }
                if (!$havePending) {
                    $rule->state = 'block';
                    $rule->reason = "Правилата за {$n} са изчерпани";
                    
                    return;
                }
            }
            
            $trust += (1 + ($this->trusts[$n] ?? 0)) / 2;
            if (empty($this->trusts[$n])) {
                $trust = 0;
                $rule->trustReason = "Няма достоверност за {$n}";
                break;
            }
        }
        
        $rule->trust = $trust / $div;
        $rule->maxTrust = $maxTrust / $div;
        
        if ($rule->trust > 1) {
            $rule->trust = 1 + log(2 + $rule->trust);
        }
        
        if ($rule->maxTrust > 1) {
            $rule->maxTrust = 2 + log(2 + $rule->trust);
        }
        
        if ($rule->trust > 0 && !isset($rule->value)) {
            $rule->condVal = empty($rule->cond) ? true : $this->calc($rule->cond, $rule->condVars);
            if (!$rule->condVal) {
                $rule->state = 'fail';
                
                return;
            }
            $rule->value = $this->calc($rule->expr, $rule->exprVars);
        }
    }
    
    
    /**
     * Изчислява израза, което замества посочените променливи с техните свойства
     */
    public function calc($expr, $vars)
    {
        if (countR($vars)) {
            foreach ($vars as $name) {
                $replace['$' . $name] = "\$this->vars['{$name}']";
            }
            
            $expr = strtr($expr, $replace);
        }
        
        //$code = "return {$expr};";
        $code = 'return ' . $expr. ';';
        
        if (!@eval('return TRUE;' . $code)) {
            // Некоректен израз
            expect(false, $code);
        }
        
        try {
            $res = eval($code);
        } catch (DivisionByZeroError $e) {
            // До PHP 8 делението на нула връщаше INF с E_WARNING, а не false.
            // Запазваме старото поведение за съществуващите експертни правила.
            $res = INF;
        } catch (Error $e) {
            // Показваме кой израз е проблемен (напр. липсващ '$' пред променлива).
            // Грешката може да е и в извикана от израза ф-я - оттам е и мястото ѝ
            expect(false, $code, $e->getMessage(), $e->getFile() . ':' . $e->getLine(), $this->vars);
        }
        
        return $res;
    }
    
    
    /**
     * Стартира процес на изчисляване, според зададените правила
     */
    public function run($rec = null, $state = null)
    {
        // Записваме променливите от $rec
        if (is_object($rec) || is_array($rec)) {
            foreach ((array) $rec as $name => $value) {
                if ($value === null || !is_scalar($value)) {
                    continue;
                }

                // Празният вход е "няма отговор" - не блокира правилото за променливата, ако има такова
                if ($value === '' && isset($this->rules[$name])) {
                    continue;
                }

                $this->setVar($name, $value, 1, 'INPUT');
            }
        }
        
        do {
            // Изчисляваме всички правила. Опитваме се да намерим $value, $trust, $maxTrust
            foreach ($this->rules as $name => &$rArr) {
                foreach ($rArr as $id => $r) {
                    $this->prepareRule($r);
                }
            }
            
            $bestRule = null;
            $rated = array();
            
            // Намираме от всички правила, това, което има достоверност >0 и се изчислява
            // приоритет = достоверност - брой "чакъщи" правила с по-висок или равен ранг
            foreach ($this->rules as $name => &$rArr) {
                
                // Прескачаме променливите, които имат стойност
                if (!empty($this->trusts[$name])) {
                    continue;
                }
                
                foreach ($rArr as $id => $r) {
                    
                    // Пропускаме правилата, които не са чакащи и които не са достоверни
                    if ($r->state != 'pending' || !($r->trust > 0)) {
                        continue;
                    }
                    
                    // Колко са правилата, които са чакащи и имат по-голям maxTrust от текущия
                    $l = 0;
                    foreach ($rArr as $rI) {
                        if (($rI->maxTrust ?? 0) > $r->trust && $rI->state == 'pending' && !($rI->trust > 0)) {
                            $l++;
                        }
                    }
                    
                    // общия рейтинг на текущото правило
                    if ($l == 0) {
                        $r->rate = 9 + $r->trust + ($r->priority > 0 ? $r->priority : 0);
                    } else {
                        $r->rate = 9 + $r->trust - $l + $r->priority;
                    }
                    
                    if (!isset($bestRule) || $bestRule->rate < $r->rate) {
                        $bestRule = $r;
                        $rated[] = $r;
                    }
                }
            }
            
            if ($bestRule) {
                $this->setVar($bestRule->name, $bestRule->value, $bestRule->trust, "[{$bestRule->expr}]" . ($bestRule->cond ?  " ({$bestRule->cond})":''));
                $bestRule->state = 'used';
            }
        } while ($bestRule);
        
        return $this->vars;
    }
}
