<?php


/** JSON Pointer edits on source spans preserve untouched keys, strings and number literals. */
class aida_utility_JsonDraft
{
    public static function apply($draft, $operations)
    {
        if (!is_array($operations) || !$operations || count($operations) > 100) {
            return array('error' => 'Supply 1 to 100 JSON operations.');
        }
        $text = $draft['text'];
        $blank = trim($text) === '';
        if (!$blank) {
            json_decode($text, true);
            if (json_last_error() !== JSON_ERROR_NONE) return array('error' => 'Invalid source JSON: ' . json_last_error_msg());
        }
        foreach (array_values($operations) as $index => $operation) {
            try {
                $op = $operation['op'] ?? null;
                $path = $operation['path'] ?? null;
                if (!in_array($op, array('add', 'replace', 'remove'), true)) throw new InvalidArgumentException('Unknown operation.');
                if (!is_string($path) || ($path !== '' && $path[0] !== '/') || preg_match('/~(?![01])/', $path)) {
                    throw new InvalidArgumentException('Invalid JSON Pointer. Use / to separate keys, ~1 for / and ~0 for ~.');
                }
                $value = null;
                if ($op !== 'remove') {
                    $value = $operation['value_json'] ?? null;
                    if (!is_string($value)) throw new InvalidArgumentException('value_json must contain a serialized JSON value.');
                    $value = trim($value, " \n\r\t");
                    json_decode($value, true);
                    if (json_last_error() !== JSON_ERROR_NONE) throw new InvalidArgumentException('Invalid value_json: ' . json_last_error_msg());
                }
                if ($blank && ($path !== '' || $op !== 'add')) throw new InvalidArgumentException('Initialize an empty draft with add at the root.');
                if ($path === '') {
                    if ($op === 'remove') throw new InvalidArgumentException('Removing the root would leave no JSON document.');
                    $text = $value;
                    $blank = false;
                } else {
                    $keys = explode('/', substr($path, 1));
                    $start = self::skipSpace($text, 0);
                    foreach ($keys as $level => $key) {
                        $key = str_replace(array('~1', '~0'), array('/', '~'), $key);
                        $last = $level === count($keys) - 1;
                        $start = self::member($text, $start, $key, $last ? $op : 'find', $value);
                    }
                }
                if (strlen($text) > aida_utility_TextDraft::MAX_BYTES) throw new InvalidArgumentException('Text draft size limit exceeded.');
            } catch (InvalidArgumentException $e) {
                return array('error' => 'Operation ' . ($index + 1) . ': ' . $e->getMessage() . ' Nothing was changed.');
            }
        }
        // A valid value inserted deep inside a valid document can exceed the parser depth.
        json_decode($text, true);
        if (json_last_error() !== JSON_ERROR_NONE) return array('error' => 'Result: ' . json_last_error_msg() . '. Nothing was changed.');

        return array('draft' => array('text' => $text), 'applied' => count($operations));
    }


    /** Locate one direct child, including the comma needed to insert or delete it. */
    private static function member(&$text, $start, $key, $op, $value)
    {
        $object = $text[$start] === '{';
        if (!$object && $text[$start] !== '[') throw new InvalidArgumentException('The parent is a scalar.');
        if (!$object && !preg_match('/\A(?:0|[1-9][0-9]*|-)\z/', $key)) throw new InvalidArgumentException('Invalid array index.');
        $offset = self::skipSpace($text, $start + 1);
        $index = 0;
        $comma = null;
        $match = null;
        while ($text[$offset] !== ($object ? '}' : ']')) {
            $begin = $offset;
            $name = (string) $index;
            if ($object) {
                $end = self::valueEnd($text, $begin);
                $name = json_decode(substr($text, $begin, $end - $begin));
                $offset = self::skipSpace($text, self::skipSpace($text, $end) + 1);
            }
            $end = self::valueEnd($text, $offset);
            $next = self::skipSpace($text, $end);
            if ($key === $name) {
                if ($match !== null) throw new InvalidArgumentException('Duplicate property at the requested path.');
                $match = array($offset, $end, $begin, $comma, $next);
                if (!$object) break;
            }
            $index++;
            $offset = $next;
            if ($text[$next] === ',') {
                $comma = $next;
                $offset = self::skipSpace($text, $next + 1);
            }
        }
        if ($match !== null) {
            list($beginValue, $end, $begin, $comma, $next) = $match;
            if ($op === 'find') return $beginValue;
            if ($op === 'remove') {
                if ($text[$next] === ',') $end = self::skipSpace($text, $next + 1);
                elseif ($comma !== null) $begin = $comma;
                $text = substr_replace($text, '', $begin, $end - $begin);
            } elseif (!$object && $op === 'add') {
                $text = substr_replace($text, $value . ', ', $begin, 0);
            } else {
                $text = substr_replace($text, $value, $beginValue, $end - $beginValue);
            }
        } elseif ($op === 'add' && ($object || $key === '-' || $key === (string) $index)) {
            $field = $object ? json_encode($key, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . ': ' : '';
            $text = substr_replace($text, ($index ? ', ' : '') . $field . $value, $offset, 0);
        } else {
            throw new InvalidArgumentException('No member at this path.');
        }

        return null;
    }


    private static function skipSpace($text, $offset)
    {
        return $offset + strspn($text, " \n\r\t", $offset);
    }


    /** Skip one prevalidated value without decoding its descendants. */
    private static function valueEnd($text, $offset)
    {
        if (strpos('"[{', $text[$offset]) === false) return $offset + strcspn($text, ",]} \r\n\t", $offset);
        $depth = 0;
        do {
            $char = $text[$offset++];
            if ($char === '"') {
                do {
                    $offset += strcspn($text, '"\\', $offset);
                    if ($text[$offset++] === '"') break;
                    $offset++;
                } while (true);
            } elseif ($char === '{' || $char === '[') {
                $depth++;
            } else {
                $depth--;
            }
            if ($depth) $offset += strcspn($text, '"[]{}', $offset);
        } while ($depth);

        return $offset;
    }
}
