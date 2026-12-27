<?php


/**
 * Чернова на текстов файл
 *
 * Чиста логика без база данни: съдържанието е низ с редове, разделени с "\n".
 * Операциите се прилагат атомарно върху копие - при грешка нищо не се променя.
 *
 * @category  bgerp
 * @package   aida
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_utility_TextDraft
{
    /**
     * Максимален размер на текста в байтове
     */
    const MAX_BYTES = 2097152;


    /**
     * Поддържаните операции
     */
    const OPERATIONS = array('set_content', 'append', 'prepend', 'insert_at_line', 'replace', 'replace_lines', 'delete_lines');


    /**
     * Над толкова байта редът се показва съкратен при четене
     */
    const MAX_SHOWN_LINE = 2000;


    /**
     * Маркерът на съкратените при четене места
     */
    const HIDDEN_MARK = '/\[(\d+ base64 chars|\d+ more chars) hidden\]/';


    /**
     * Нова празна чернова
     *
     * @return array
     */
    public static function blank()
    {
        return array('text' => '');
    }


    /**
     * Чернова от съществуващ текст (край на редовете се нормализира към "\n")
     *
     * @param string $text
     *
     * @return array
     */
    public static function fromText($text)
    {
        $text = (string) $text;
        if (substr($text, 0, 3) === "\xEF\xBB\xBF") {
            $text = substr($text, 3);
        }

        return array('text' => str_replace(array("\r\n", "\r"), "\n", $text));
    }


    /**
     * Прилага списък от операции. Или всички успяват, или нищо не се променя.
     *
     * @param array $draft
     * @param array $operations
     *
     * @return array - ['draft' => ..., 'applied' => n] или ['error' => ...]
     */
    public static function apply($draft, $operations)
    {
        if (!is_array($operations) || !countR($operations)) {
            return array('error' => 'operations must be a non-empty array of operation objects.');
        }
        $text = $draft['text'];
        foreach (array_values($operations) as $i => $op) {
            $no = $i + 1;
            if (!is_array($op) || empty($op['op']) || !is_string($op['op'])) {
                return array('error' => "Operation {$no}: each operation needs an \"op\" string.");
            }
            if (!in_array($op['op'], self::OPERATIONS, true)) {
                return array('error' => "Operation {$no}: unknown op \"{$op['op']}\". Supported: " . implode(', ', self::OPERATIONS) . '.');
            }
            $method = 'op' . str_replace(' ', '', ucwords(str_replace('_', ' ', $op['op'])));
            $error = self::$method($text, $op);
            if ($error !== null) {
                return array('error' => "Operation {$no} ({$op['op']}): {$error} Nothing was changed.");
            }
        }
        if (strlen($text) > self::MAX_BYTES) {
            return array('error' => 'The text would be ' . strlen($text) . ' bytes; the limit is ' . self::MAX_BYTES . '. Nothing was changed.');
        }

        return array('draft' => array('text' => $text), 'applied' => countR($operations));
    }


    /**
     * Кратко описание: брой редове и байтове
     *
     * @param array $draft
     *
     * @return array
     */
    public static function summary($draft)
    {
        return array('lines' => self::lineCount($draft['text']), 'bytes' => strlen($draft['text']));
    }


    /**
     * Чете редове с номера
     *
     * @param array    $draft
     * @param int      $from     - първи ред (1-базиран)
     * @param int|null $to       - последен ред; null = до края
     * @param int      $maxLines - най-много редове в отговора
     * @param int|null $fromChar - начален знак в един ред след скриване на base64 (1-базиран)
     *
     * @return array - редове и странициране; при един ред fromChar/nextFromChar; или ['error' => ...]
     */
    public static function read($draft, $from = 1, $to = null, $maxLines = 200, $fromChar = null)
    {
        $lines = self::lines($draft['text']);
        $total = countR($lines);
        $from = max(1, (int) $from);
        if ($fromChar !== null) {
            if ((!is_int($fromChar) && !(is_string($fromChar) && ctype_digit($fromChar))) || (int) $fromChar < 1) {
                return array('error' => 'from_char must be a positive integer.');
            }
            if ($to !== null && (int) $to !== $from) {
                return array('error' => 'from_char reads one line: omit to_line or set it equal to from_line.');
            }
            if ($from > $total) return array('error' => 'from_line is outside the text.');
            $to = $from;
        }
        $fromChar = $fromChar === null ? 1 : (int) $fromChar;
        $to = $to === null ? $total : (int) $to;
        if ($to < $from) return array('error' => 'to_line must not be smaller than from_line.');
        $to = min($to, $total);
        $maxLines = max(1, (int) $maxLines);
        $truncated = $to - $from + 1 > $maxLines;
        if ($truncated) $to = $from + $maxLines - 1;

        $out = $shortened = array();
        $nextFromChar = null;
        for ($n = $from; $n <= $to; $n++) {
            $line = self::shortenLine($lines[$n - 1], $fromChar, $nextFromChar);
            if ($line === null) return array('error' => 'from_char is outside the displayed line.');
            if ($line !== $lines[$n - 1]) $shortened[] = $n;
            $out[] = str_pad((string) $n, 4, ' ', STR_PAD_LEFT) . '| ' . $line;
        }
        $res = array('from' => $from, 'to' => $total ? $to : 0, 'totalLines' => $total, 'text' => implode("\n", $out), 'truncated' => $truncated);
        if ($from === $to) {
            $res['fromChar'] = $fromChar;
            if (isset($nextFromChar)) $res['nextFromChar'] = $nextFromChar;
        }
        if ($truncated) $res['nextFrom'] = $to + 1;
        if ($shortened) {
            $res['shortenedLines'] = $shortened;
            $res['shortenedNote'] = 'Partial lines; embedded data stays hidden. Read a shortened line with from_line=N, from_char=1, then follow nextFromChar on that line. Offsets count characters after base64 is hidden. Use replace on a short unique fragment; do not replace_lines or delete_lines unless discarding the whole line is intended.';
        }

        return $res;
    }


    /**
     * Съкращава вградените base64 данни и много дългите редове за показване
     *
     * @param string $line
     * @param int    $fromChar - начален знак след скриване на base64
     * @param int|null $nextFromChar - следващ знак при непълен прочит
     *
     * @return string|null - частта от реда или null при невалидно отместване
     */
    protected static function shortenLine($line, $fromChar = 1, &$nextFromChar = null)
    {
        $nextFromChar = null;
        if (strlen($line) <= 200 && $fromChar === 1) return $line;

        // Картинките от офис файловете идват като data: адреси с мегабайти base64
        $line = preg_replace_callback('/(data:[\w.+\/-]+;base64,)([A-Za-z0-9+\/=]{200,})/', function ($m) {
            return $m[1] . '[' . strlen($m[2]) . ' base64 chars hidden]';
        }, $line);
        if ($fromChar > 1) {
            if ($fromChar > mb_strlen($line, 'UTF-8')) return null;
            $line = mb_substr($line, $fromChar - 1, null, 'UTF-8');
        }
        if (strlen($line) > self::MAX_SHOWN_LINE) {
            $shown = mb_strcut($line, 0, self::MAX_SHOWN_LINE, 'UTF-8');
            $nextFromChar = $fromChar + mb_strlen($shown, 'UTF-8');
            $line = $shown . ' [' . (strlen($line) - strlen($shown)) . ' more chars hidden]';
        }

        return $line;
    }


    /**
     * Редовете на текста (празен текст = 0 реда)
     *
     * @param string $text
     *
     * @return array
     */
    public static function lines($text)
    {
        if ($text === '') return array();
        $lines = explode("\n", $text);
        if (end($lines) === '') array_pop($lines);

        return $lines;
    }


    /**
     * Брой редове
     *
     * @param string $text
     *
     * @return int
     */
    public static function lineCount($text)
    {
        return countR(self::lines($text));
    }


    /**
     * Проверка на текстов параметър на операция
     *
     * @param array  $op
     * @param string $key
     * @param bool   $allowEmpty
     *
     * @return string|array - текстът или ['error' => ...]
     */
    protected static function textParam($op, $key, $allowEmpty = false)
    {
        if (!isset($op[$key]) || !is_string($op[$key])) return array('error' => "{$key} must be a string.");
        if (!$allowEmpty && $op[$key] === '') return array('error' => "{$key} must not be empty.");
        if (!preg_match('//u', $op[$key])) return array('error' => "{$key} must be valid UTF-8 text.");
        if (preg_match(self::HIDDEN_MARK, $op[$key])) {
            return array('error' => "{$key} contains a \"[... hidden]\" marker from " . aida_Commands::name('drafts.read') . ", which would replace the real data; edit a shorter fragment that does not include it.");
        }

        return str_replace(array("\r\n", "\r"), "\n", $op[$key]);
    }


    /**
     * Сглобява редове обратно в текст, с краен нов ред, ако има редове
     *
     * @param array $lines
     *
     * @return string
     */
    protected static function join($lines)
    {
        return countR($lines) ? implode("\n", $lines) . "\n" : '';
    }


    /**
     * Валидира диапазон от редове
     *
     * @param array $op
     * @param int   $total
     *
     * @return array|string - [from, to] или грешка
     */
    protected static function lineRange($op, $total)
    {
        $from = (int) ($op['from'] ?? 0);
        $to = isset($op['to']) ? (int) $op['to'] : $from;
        if ($from < 1 || $to < $from) return 'from and to must be positive line numbers with to >= from.';
        if ($to > $total) return "the text has only {$total} lines.";

        return array($from, $to);
    }


    protected static function opSetContent(&$text, $op)
    {
        $new = self::textParam($op, 'text', true);
        if (is_array($new)) return $new['error'];
        $text = $new;

        return null;
    }


    protected static function opAppend(&$text, $op)
    {
        $new = self::textParam($op, 'text');
        if (is_array($new)) return $new['error'];
        if ($text !== '' && substr($text, -1) !== "\n") $text .= "\n";
        $text .= $new;

        return null;
    }


    protected static function opPrepend(&$text, $op)
    {
        $new = self::textParam($op, 'text');
        if (is_array($new)) return $new['error'];
        if ($text !== '' && substr($new, -1) !== "\n") $new .= "\n";
        $text = $new . $text;

        return null;
    }


    protected static function opInsertAtLine(&$text, $op)
    {
        $new = self::textParam($op, 'text');
        if (is_array($new)) return $new['error'];
        $lines = self::lines($text);
        $line = (int) ($op['line'] ?? 0);
        if ($line < 1 || $line > countR($lines) + 1) return 'line must be between 1 and ' . (countR($lines) + 1) . ' (the line before which to insert).';
        array_splice($lines, $line - 1, 0, self::lines(rtrim($new, "\n") . "\n"));
        $text = self::join($lines);

        return null;
    }


    protected static function opReplace(&$text, $op)
    {
        $old = self::textParam($op, 'old');
        if (is_array($old)) return $old['error'];
        $new = self::textParam($op, 'new', true);
        if (is_array($new)) return $new['error'];
        $all = !empty($op['all']);
        $count = substr_count($text, $old);
        if ($count === 0) return 'old was not found in the text.';
        if ($count > 1 && !$all) return "old occurs {$count} times; make it unique or set all=true.";
        $text = str_replace($old, $new, $text);

        return null;
    }


    protected static function opReplaceLines(&$text, $op)
    {
        $new = self::textParam($op, 'text', true);
        if (is_array($new)) return $new['error'];
        $lines = self::lines($text);
        $range = self::lineRange($op, countR($lines));
        if (is_string($range)) return $range;
        array_splice($lines, $range[0] - 1, $range[1] - $range[0] + 1, $new === '' ? array() : self::lines(rtrim($new, "\n") . "\n"));
        $text = self::join($lines);

        return null;
    }


    protected static function opDeleteLines(&$text, $op)
    {
        $lines = self::lines($text);
        $range = self::lineRange($op, countR($lines));
        if (is_string($range)) return $range;
        array_splice($lines, $range[0] - 1, $range[1] - $range[0] + 1);
        $text = self::join($lines);

        return null;
    }
}
