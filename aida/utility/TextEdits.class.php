<?php


/**
 * Точкови поправки на текст; местата им се търсят в един и същ изходен текст.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_TextEdits
{
    const MAX_BYTES = 2097152;
    const MAX_OPERATIONS = 100;


    public static function apply($text, $operations)
    {
        if (!is_string($text) || !is_array($operations) || !$operations
            || array_keys($operations) !== range(0, count($operations) - 1)
            || count($operations) > self::MAX_OPERATIONS) {
            return array('error' => 'Provide a non-empty list of at most 100 text operations.');
        }
        $edits = array();
        foreach ($operations as $i => $operation) {
            if (!is_array($operation) || array_diff(array_keys($operation), array('op', 'target', 'text'))
                || !in_array($operation['op'] ?? null, array('replace', 'prepend', 'append'), true)
                || !is_string($operation['text'] ?? null)) {
                return array('error' => 'Operation ' . ($i + 1) . ': provide op, text and optional target only.');
            }
            $range = self::targetRange($text, $operation['target'] ?? null);
            if (isset($range['error'])) {
                $range['error'] = 'Operation ' . ($i + 1) . ': ' . $range['error'];
                return $range;
            }
            list($start, $end) = $range;
            if ($operation['op'] === 'prepend') $end = $start;
            if ($operation['op'] === 'append') $start = $end;
            $edits[] = array('start' => $start, 'end' => $end, 'text' => self::matchLineEndings($operation['text'], $text), 'index' => $i);
        }

        // Boundary insertions are unambiguous; insertions inside a replacement are not.
        foreach ($edits as $i => $a) {
            foreach (array_slice($edits, $i + 1) as $b) {
                $overlap = max($a['start'], $b['start']) < min($a['end'], $b['end']);
                if ($overlap || ($a['start'] === $a['end'] && $b['start'] < $a['start'] && $a['start'] < $b['end'])
                    || ($b['start'] === $b['end'] && $a['start'] < $b['start'] && $b['start'] < $a['end'])) {
                    return array('error' => 'Operations ' . ($a['index'] + 1) . ' and ' . ($b['index'] + 1) . ' overlap. Nothing was changed.');
                }
            }
        }
        usort($edits, function ($a, $b) {
            // Insertions at the same position retain request order, before any replacement.
            return ($a['start'] <=> $b['start']) ?: (($a['end'] <=> $b['end']) ?: ($a['index'] <=> $b['index']));
        });
        $result = '';
        $offset = 0;
        foreach ($edits as $edit) {
            $result .= substr($text, $offset, $edit['start'] - $offset) . $edit['text'];
            $offset = $edit['end'];
            if (strlen($result) > self::MAX_BYTES) return array('error' => 'The edited text exceeds 2 MiB.');
        }
        $result .= substr($text, $offset);
        if (strlen($result) > self::MAX_BYTES) return array('error' => 'The edited text exceeds 2 MiB.');

        return array('text' => $result, 'applied' => count($edits));
    }


    protected static function targetRange($text, $target)
    {
        if ($target === null) return array(0, strlen($text));
        if (!is_array($target) || !$target) return array('error' => 'target must select text, line, or from/to.');
        if (array_keys($target) === array('text')) {
            $needle = $target['text'];
            if (!is_string($needle) || $needle === '') return array('error' => 'target.text must be a non-empty exact fragment.');
            $start = strpos($text, $needle);
            // A match cutting a CRLF in two would leave a stray CR or LF
            $end = $start === false ? 0 : $start + strlen($needle);
            $cut = $start !== false && ((($text[$start] === "\n") && $start > 0 && $text[$start - 1] === "\r") || ($text[$end - 1] === "\r" && ($text[$end] ?? '') === "\n"));
            if (($start === false || $cut) && ($range = self::findAnyLineEnding($text, $needle))) return $range;
            if ($start === false) return array('error' => 'target.text was not found. Read the current raw field or numbered lines.');
            // Include overlapping matches, e.g. "aa" in "aaa".
            if (strpos($text, $needle, $start + 1) !== false) {
                return array('error' => 'target.text is ambiguous. Use a longer unique fragment or numbered lines.');
            }

            return array($start, $start + strlen($needle));
        }
        if (array_keys($target) === array('line')) {
            $from = $to = $target['line'];
        } elseif (count($target) === 2 && array_key_exists('from', $target) && array_key_exists('to', $target)) {
            $from = $target['from'];
            $to = $target['to'];
        } else {
            return array('error' => 'Choose exactly one target: text, line, or from/to.');
        }
        $lines = self::lines($text);
        if (!is_int($from) || !is_int($to) || $from < 1 || $to < $from || $to > count($lines)) {
            return array('error' => 'Line numbers must be integers between 1 and ' . count($lines) . ', with to >= from.');
        }

        return array($lines[$from - 1][1], $lines[$to - 1][1] + strlen($lines[$to - 1][0]));
    }


    /**
     * The same fragment with other line endings: models write \n, saved forms hold \r\n.
     * Returns a range, an ambiguity error or null when there is no such fragment.
     */
    protected static function findAnyLineEnding($text, $needle)
    {
        $parts = preg_split('/\r\n|\n|\r/', $needle);
        if (count($parts) < 2) return null;
        // An LF inside CRLF is not a separate line ending
        $pattern = '/' . implode('(?>\r\n|(?<!\r)\n|\r)', array_map(function ($part) { return preg_quote($part, '/'); }, $parts)) . '/';
        if (!preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE)) return null;
        list($found, $start) = $match[0];
        if (preg_match($pattern, $text, $match, 0, $start + 1)) {
            return array('error' => 'target.text is ambiguous. Use a longer unique fragment or numbered lines.');
        }

        return array($start, $start + strlen($found));
    }


    /** New text takes the line endings of the field; a field with mixed endings leaves it as given. */
    protected static function matchLineEndings($new, $text)
    {
        if (!preg_match_all('/\r\n|\n|\r/', $text, $found)) return $new;
        $endings = array_unique($found[0]);

        return count($endings) === 1 ? preg_replace('/\r\n|\n|\r/', reset($endings), $new) : $new;
    }


    /** Keep CRLF, LF and CR byte positions; the final empty line is addressable. */
    protected static function lines($text)
    {
        return preg_split('/\r\n|\n|\r/', $text, -1, PREG_SPLIT_OFFSET_CAPTURE);
    }


    public static function readLines($text, $from = 1, $to = null)
    {
        $lines = self::lines($text);
        $total = count($lines);
        if (!is_int($from) || $from < 1 || $from > $total || ($to !== null && (!is_int($to) || $to < $from))) {
            return array('error' => 'Invalid textRange; this field has ' . $total . ' lines.');
        }
        $end = min($to ?? $total, $total, $from + 199);
        $result = array();
        for ($n = $from; $n <= $end; $n++) $result[] = $n . '| ' . $lines[$n - 1][0];
        $res = array('from' => $from, 'to' => $end, 'totalLines' => $total, 'text' => implode("\n", $result));
        if ($end < $total) $res['nextFrom'] = $end + 1;

        return $res;
    }
}
