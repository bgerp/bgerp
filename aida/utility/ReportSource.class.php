<?php


/**
 * Read field declarations without evaluating PHP or running report calculations.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @package aida
 * @license GPL 3
 */
class aida_utility_ReportSource
{
    /**
     * Include inherited hooks and explicitly called parent implementations.
     */
    public static function inspect($class)
    {
        $result = array('inputs' => array(), 'columns' => array(), 'settings' => array());
        $reflection = new ReflectionClass($class);
        $methods = array();
        foreach (array('addFields', 'getTableFieldSet', 'getCsvExportFieldset') as $name) {
            if ($reflection->hasMethod($name)) {
                self::addMethod($reflection->getMethod($name), $methods);
            }
        }
        for ($parent = $reflection; $parent; $parent = $parent->getParentClass()) {
            foreach (array('on_AfterAddFields', 'on_AfterPrepareEditForm', 'on_AfterInputEditForm', 'on_AfterGetExportRec', 'on_AfterGetCsvExportFieldset') as $name) {
                if ($parent->hasMethod($name)) {
                    self::addMethod($parent->getMethod($name), $methods);
                }
            }
            if ($parent->getName() === 'frame2_driver_Proto') break;
        }
        foreach ($methods as $method) {
            $name = strtolower($method->getName());
            $kind = strpos($name, 'export') !== false || $name === 'gettablefieldset' ? 'columns' : 'inputs';
            foreach (self::calls($method) as $call) {
                $call['source'] = $method->getDeclaringClass()->getName() . '::' . $method->getName();
                $result[$kind][] = $call;
            }
        }
        $defaults = $reflection->getDefaultProperties();
        foreach (array('summaryListFields', 'groupByField', 'subGroupFieldOrder', 'sortableListFields', 'filterEmptyListFields', 'periodFields', 'listItemsPerPage', 'maxListItemsPerPage', 'enableChartTab', 'paramNames') as $key) {
            if (isset($defaults[$key]) && $defaults[$key] !== '' && $defaults[$key] !== false) {
                $result['settings'][$key] = $defaults[$key];
            }
        }

        return $result;
    }


    private static function addMethod(ReflectionMethod $method, &$methods)
    {
        $key = $method->getDeclaringClass()->getName() . '::' . $method->getName();
        if (isset($methods[$key]) || $method->isAbstract() || !$method->getFileName()) return;
        $methods[$key] = $method;
        $source = self::methodSource($method);
        $parent = $method->getDeclaringClass()->getParentClass();
        if ($parent && preg_match_all('/parent\s*::\s*(\w+)\s*\(/', $source, $matches)) {
            foreach ($matches[1] as $name) {
                if ($parent->hasMethod($name)) self::addMethod($parent->getMethod($name), $methods);
            }
        }
    }


    /**
     * Keep fields that can be editable in at least one form configuration.
     */
    public static function inputFields($calls)
    {
        $fields = $modes = array();
        foreach ($calls as $call) {
            $operation = $call['operation'] ?? '';
            if (!in_array($operation, array('fld', 'fnc'), true)) continue;
            $args = $call['args'] ?? array();
            $name = $args[0] ?? '';
            $mode = self::inputMode($args[3] ?? '') ?? self::inputMode($args[2] ?? '')
                ?? ($operation === 'fld' ? 'input' : 'none');
            if (!isset($fields[$name])) $fields[$name] = $call;
            $modes[$name][$mode] = true;
        }
        foreach ($calls as $call) {
            $operation = $call['operation'] ?? '';
            if (!in_array($operation, array('setfield', 'setreadonly', 'sethidden'), true)) continue;
            $args = $call['args'] ?? array();
            $mode = $operation === 'setfield' ? self::inputMode($args[1] ?? '')
                : ($operation === 'setreadonly' ? 'readonly' : 'hidden');
            if ($mode === null) continue;
            foreach (explode(',', $args[0] ?? '') as $name) {
                $name = trim($name);
                if (!isset($fields[$name])) continue;
                if (empty($call['condition'])) $modes[$name] = array();
                $modes[$name][$mode] = true;
            }
        }
        $result = array();
        foreach ($fields as $name => $call) {
            if (empty($modes[$name]['input'])) continue;
            $call['conditionalInput'] = !empty($call['condition']) || count($modes[$name]) > 1;
            $result[] = $call;
        }

        return $result;
    }


    private static function inputMode($params)
    {
        // Handle literal parameter strings and literal array entries without evaluating PHP.
        if (preg_match('/[\'\"]input[\'\"]\s*=>\s*[\'\"]([a-zA-Z]+)[\'\"]/', $params, $match)) {
            return strtolower($match[1]);
        }
        if (preg_match('/(?:^|[,\"\'])\s*input\s*(?:=\s*([a-zA-Z]+))?\s*(?=,|[\"\']|$)/', $params, $match)) {
            return strtolower($match[1] ?? 'input');
        }

        return null;
    }


    private static function methodSource(ReflectionMethod $method)
    {
        $lines = file($method->getFileName());
        return implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
    }


    public static function calls(ReflectionMethod $method)
    {
        $tokens = array();
        foreach (token_get_all("<?php\n" . self::methodSource($method)) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], array(T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) continue;
                $tokens[] = array('id' => $token[0], 'text' => $token[1]);
            } else {
                $tokens[] = array('id' => 0, 'text' => $token);
            }
        }
        $calls = array();
        self::walk($tokens, 0, count($tokens), array(), $calls);

        return $calls;
    }


    private static function walk($tokens, $start, $end, $conditions, &$calls)
    {
        for ($i = $start; $i < $end; $i++) {
            $id = $tokens[$i]['id'];
            if (in_array($id, array(T_IF, T_ELSEIF, T_FOREACH, T_FOR, T_WHILE), true)
                && ($tokens[$i + 1]['text'] ?? '') === '(') {
                $close = self::close($tokens, $i + 1);
                $condition = self::expression(array_slice($tokens, $i + 2, $close - $i - 2));
                if ($id !== T_IF && $id !== T_ELSEIF) $condition = $tokens[$i]['text'] . ' (' . $condition . ')';
                $bodyStart = $close + 1;
                $bodyEnd = self::statementEnd($tokens, $bodyStart, $end);
                self::walk($tokens, $bodyStart, $bodyEnd, array_merge($conditions, array($condition)), $calls);
                $i = $bodyEnd - 1;
                // Keep the negative branch explicit, including chained elseif branches.
                $negative = array('!(' . $condition . ')');
                while (($tokens[$i + 1]['id'] ?? 0) === T_ELSE || ($tokens[$i + 1]['id'] ?? 0) === T_ELSEIF) {
                    $next = $i + 1;
                    $branch = $negative;
                    if ($tokens[$next]['id'] === T_ELSEIF) {
                        $close = self::close($tokens, $next + 1);
                        $test = self::expression(array_slice($tokens, $next + 2, $close - $next - 2));
                        $branch[] = $test;
                        $negative[] = '!(' . $test . ')';
                        $bodyStart = $close + 1;
                    } else {
                        $bodyStart = $next + 1;
                    }
                    $bodyEnd = self::statementEnd($tokens, $bodyStart, $end);
                    self::walk($tokens, $bodyStart, $bodyEnd, array_merge($conditions, $branch), $calls);
                    $i = $bodyEnd - 1;
                }
                continue;
            }
            if ($tokens[$i]['text'] !== '->' || ($tokens[$i + 2]['text'] ?? '') !== '(') continue;
            $operation = strtolower($tokens[$i + 1]['text']);
            if (!in_array($operation, array('fld', 'fnc', 'setfield', 'setfieldtype', 'setdefault', 'setoptions', 'setsuggestions', 'setreadonly', 'sethidden'), true)) continue;
            $close = self::close($tokens, $i + 2);
            $args = self::arguments(array_slice($tokens, $i + 3, $close - $i - 3));
            if ($args) {
                $calls[] = array('operation' => $operation, 'args' => $args, 'condition' => implode(' && ', $conditions));
            }
            $i = $close;
        }
    }


    private static function statementEnd($tokens, $start, $end)
    {
        if (($tokens[$start]['text'] ?? '') === '{') return self::close($tokens, $start) + 1;
        for ($i = $start; $i < $end; $i++) {
            if ($tokens[$i]['text'] === ';') return $i + 1;
            if (in_array($tokens[$i]['text'], array('(', '[', '{'), true)) $i = self::close($tokens, $i);
        }

        return $end;
    }


    private static function close($tokens, $start)
    {
        $stack = array();
        $pairs = array('(' => ')', '[' => ']', '{' => '}');
        for ($i = $start, $count = count($tokens); $i < $count; $i++) {
            $text = $tokens[$i]['text'];
            // Interpolated braces are tokens too; balance them without evaluating strings.
            if (isset($pairs[$text]) || in_array($tokens[$i]['id'], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true)) {
                $stack[] = $pairs[$text] ?? '}';
            } elseif ($stack && $text === end($stack)) {
                array_pop($stack);
                if (!$stack) return $i;
            }
        }

        return count($tokens) - 1;
    }


    private static function arguments($tokens)
    {
        $args = array();
        $start = 0;
        for ($i = 0, $count = count($tokens); $i < $count; $i++) {
            if (in_array($tokens[$i]['text'], array('(', '[', '{'), true)) {
                $i = self::close($tokens, $i);
            } elseif ($tokens[$i]['text'] === ',') {
                $args[] = self::expression(array_slice($tokens, $start, $i - $start));
                $start = $i + 1;
            }
        }
        if ($start < count($tokens)) $args[] = self::expression(array_slice($tokens, $start));

        return $args;
    }


    private static function expression($tokens)
    {
        if (count($tokens) === 1 && $tokens[0]['id'] === T_CONSTANT_ENCAPSED_STRING) {
            $text = $tokens[0]['text'];
            $body = substr($text, 1, -1);
            return $text[0] === "'" ? str_replace(array("\\'", "\\\\"), array("'", "\\"), $body) : stripcslashes($body);
        }

        return trim(implode(' ', array_column($tokens, 'text')));
    }
}
