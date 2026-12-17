<?php


/**
 * Числови резултати за преглед на XLSX без записан резултат от формулата.
 *
 * @category  vendors
 * @package   fileman
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class fileman_preview_XlsxFormula
{
    const MAX_CELLS = 100000;
    const MAX_DEPTH = 48;
    const CELL = '(\$?)([A-Z]{1,3})(\$?)([1-9][0-9]{0,6})';
    const SHEET = "(?:(?:'((?:[^']|'')+)'|([\\p{L}\\p{N}_.]+))!)?";

    private $names = array();
    private $readSheet;
    private $sheets = array();
    private $cellsLeft = self::MAX_CELLS;
    private $stepsLeft = 250000;


    public function __construct($names, $readSheet)
    {
        foreach ($names as $i => $name) {
            $this->names[mb_strtolower($name ?? '')] = $i;
        }
        $this->readSheet = $readSheet;
    }


    /** A failed calculation must not hide the rest of the sheet or turn into zero. */
    public function result($sheet, $row, $col)
    {
        if ($this->stepsLeft <= 0 || ($this->sheets[$sheet] ?? null) === false) {
            return null;
        }
        try {
            $number = $this->value($sheet, $row, $col, 0);

            if ($number === null) {
                return null;
            }

            return $number == 0 ? '0' : str_replace(',', '.', sprintf('%.15G', $number));
        } catch (RuntimeException | LengthException $e) {
            return null;
        }
    }


    /** Only visible sheets requested by a formula are read. Keep text out of numeric ranges. */
    private function load($sheet)
    {
        if (count($this->sheets) >= 8 || $this->cellsLeft <= 0) {
            throw new LengthException();
        }
        $this->sheets[$sheet] = false;
        $values = $shared = array();
        foreach (($this->readSheet)($sheet) as list($r, $c, $cell)) {
            if (--$this->cellsLeft < 0) {
                throw new LengthException();
            }
            $formula = $cell->getElementsByTagName('f')->item(0);
            $type = $cell->getAttribute('t');
            $raw = $cell->getElementsByTagName('v')->item(0)->textContent ?? '';
            $expr = $formula->textContent ?? '';
            $dr = $dc = 0;
            if ($formula && $formula->getAttribute('t') === 'shared') {
                $id = $formula->getAttribute('si');
                if ($id === '') {
                    $expr = '';
                } elseif ($expr !== '') {
                    $shared[$id] = array($expr, $r, $c);
                } elseif (isset($shared[$id])) {
                    list($expr, $baseRow, $baseCol) = $shared[$id];
                    $dr = $r - $baseRow;
                    $dc = $c - $baseCol;
                }
            } elseif ($formula && !in_array($formula->getAttribute('t'), array('', 'normal'), true)) {
                $expr = '';
            }
            if (($type === '' || $type === 'n') && $raw !== '') {
                $values[$r][$c] = is_numeric($raw) && is_finite((float) $raw) ? (float) $raw : false;
            } elseif ($formula && $raw === '' && $expr !== '' && strlen($expr) <= 1024) {
                $values[$r][$c] = array($expr, $dr, $dc);
            } elseif ($type === 'e' || ($formula && $raw === '')) {
                $values[$r][$c] = false;
            }
        }
        $this->sheets[$sheet] = $values;
    }


    /** Null is blank or text. False is an error, including a circular reference. */
    private function value($sheet, $row, $col, $depth)
    {
        if (--$this->stepsLeft < 0 || $depth > self::MAX_DEPTH) {
            throw new LengthException();
        }
        if (!isset($this->sheets[$sheet])) {
            $this->load($sheet);
        }
        $value = $this->sheets[$sheet][$row][$col] ?? null;
        if ($this->sheets[$sheet] === false || $value === false) {
            throw new RuntimeException();
        }
        if (is_array($value)) {
            $this->sheets[$sheet][$row][$col] = false;
            list($text, $dr, $dc) = $value;
            $value = $this->expression($text, array($sheet, $dr, $dc), $depth + 1);
            if ($text !== '' || !is_finite($value)) {
                throw new RuntimeException();
            }
            $this->sheets[$sheet][$row][$col] = $value;
        }

        return $value;
    }


    /** Apply shared formula offsets only to the relative parts of an A1 reference. */
    private function address($match, $offset, $origin)
    {
        $col = fileman_preview_SheetData::columnIndex($match[$offset + 1]);
        $col += $match[$offset] === '' ? $origin[2] : 0;
        $row = (int) $match[$offset + 3] + ($match[$offset + 2] === '' ? $origin[1] : 0) - 1;
        if ($row < 0 || $row >= 1048576 || $col < 0 || $col >= 16384) {
            throw new RuntimeException();
        }

        return array($row, $col);
    }


    private function sheet($match, $origin)
    {
        $name = $match[1] !== '' ? str_replace("''", "'", $match[1]) : $match[2];
        if ($name === '') {
            return $origin[0];
        }
        $sheet = $this->names[mb_strtolower($name)] ?? null;
        if ($sheet === null) {
            throw new RuntimeException();
        }

        return $sheet;
    }


    /** Only numeric literals, references and the explicit operators and functions below. */
    private function expression(&$text, $origin, $depth, $minPriority = 0)
    {
        if (--$this->stepsLeft < 0 || $depth > self::MAX_DEPTH) {
            throw new LengthException();
        }
        $text = ltrim($text);
        $first = $text[0] ?? '';
        if ($first === '+' || $first === '-') {
            $text = substr($text, 1);
            $n = ($first === '-' ? -1 : 1) * $this->expression($text, $origin, $depth + 1, 3);
        } elseif ($first === '(') {
            $text = substr($text, 1);
            $n = $this->expression($text, $origin, $depth + 1);
            if (($text[0] ?? '') !== ')') {
                throw new RuntimeException();
            }
            $text = substr($text, 1);
        } elseif (preg_match('/^IF\s*\(/i', $text, $m)) {
            $text = substr($text, strlen($m[0]));
            $n = $this->conditional($text, $origin, $depth + 1);
        } elseif (preg_match('/^(SUM|MIN|MAX|COUNT|AVERAGE|ROUND)\s*\(/i', $text, $m)) {
            $text = substr($text, strlen($m[0]));
            $n = $this->aggregate(strtoupper($m[1]), $text, $origin, $depth + 1);
        } elseif (preg_match('/^' . self::SHEET . self::CELL . '/iu', $text, $m)) {
            list($row, $col) = $this->address($m, 3, $origin);
            $n = $this->value($this->sheet($m, $origin), $row, $col, $depth);
            if ($n === null) {
                throw new RuntimeException();
            }
            $text = substr($text, strlen($m[0]));
        } elseif (preg_match('/^(?:\d+\.?\d*|\.\d+)(?:E[+-]?\d+)?/i', $text, $m)) {
            $n = (float) $m[0];
            $text = substr($text, strlen($m[0]));
        } else {
            throw new RuntimeException();
        }

        $priority = array('+' => 1, '-' => 1, '*' => 2, '/' => 2, '%' => 3);
        while (true) {
            $text = ltrim($text);
            $op = $text[0] ?? '';
            if (!is_finite($n)) {
                throw new RuntimeException();
            }
            if (($priority[$op] ?? 0) <= $minPriority) {
                return $n;
            }
            $text = substr($text, 1);
            if ($op === '%') {
                $n /= 100;
                continue;
            }
            $right = $this->expression($text, $origin, $depth + 1, $priority[$op]);
            switch ($op) {
                case '+': $n += $right; break;
                case '-': $n -= $right; break;
                case '*': $n *= $right; break;
                case '/':
                    if (!$right) throw new RuntimeException();
                    $n /= $right;
                    break;
            }
        }
    }


    /** A division in the unused branch of IF must never be evaluated. */
    private function conditional(&$text, $origin, $depth)
    {
        $test = $this->expression($text, $origin, $depth);
        if (preg_match('/^(<>|<=|>=|[=<>])/', $text, $m)) {
            $text = substr($text, strlen($m[0]));
            $right = $this->expression($text, $origin, $depth);
            switch ($m[0]) {
                case '=':  $test = $test == $right; break;
                case '<>': $test = $test != $right; break;
                case '<':  $test = $test < $right; break;
                case '>':  $test = $test > $right; break;
                case '<=': $test = $test <= $right; break;
                case '>=': $test = $test >= $right; break;
            }
        }

        // Find the two arguments, respecting nested functions and quoted sheet names.
        preg_match_all('/\'(?:[^\']|\'\')*\'|"(?:[^"]|"")*"|[(),]/', $text, $tokens, PREG_OFFSET_CAPTURE);
        $level = 0;
        $commas = array();
        foreach ($tokens[0] as list($token, $pos)) {
            if ($token === '(') $level++;
            if ($token === ',' && !$level) $commas[] = $pos;
            if ($token === ')') $level--;
            if ($level >= 0) continue;
            if (count($commas) !== 2 || $commas[0] !== 0 || $commas[1] === 1 || $commas[1] === $pos - 1) break;
            $branch = $test ? substr($text, 1, $commas[1] - 1) : substr($text, $commas[1] + 1, $pos - $commas[1] - 1);
            $text = substr($text, $pos + 1);
            $value = $this->expression($branch, $origin, $depth);
            if ($branch === '') return $value;
            break;
        }

        throw new RuntimeException();
    }


    private function aggregate($name, &$text, $origin, $depth)
    {
        $args = array();
        do {
            $text = ltrim($text);
            if ($name !== 'ROUND' && preg_match('/^' . self::SHEET . self::CELL . '\s*:\s*' . self::CELL . '/iu', $text, $m)) {
                $sheet = $this->sheet($m, $origin);
                list($r1, $c1) = $this->address($m, 3, $origin);
                list($r2, $c2) = $this->address($m, 7, $origin);
                if ($r2 < $r1 || $c2 < $c1 || ($r2 - $r1 + 1) * ($c2 - $c1 + 1) > $this->stepsLeft) {
                    throw new LengthException();
                }
                for ($r = $r1; $r <= $r2; $r++) {
                    for ($c = $c1; $c <= $c2; $c++) {
                        $n = $this->value($sheet, $r, $c, $depth);
                        if ($n !== null) $args[] = $n;
                    }
                }
                $text = ltrim(substr($text, strlen($m[0])));
            } else {
                $args[] = $this->expression($text, $origin, $depth);
            }
            $separator = $text[0] ?? '';
            $text = substr($text, 1);
        } while ($separator === ',');
        if ($separator !== ')') {
            throw new RuntimeException();
        }
        switch ($name) {
            case 'SUM': return array_sum($args);
            case 'COUNT': return count($args);
            case 'MIN': return $args ? min($args) : 0;
            case 'MAX': return $args ? max($args) : 0;
            case 'AVERAGE':
                if ($args) return array_sum($args) / count($args);
                break;
            case 'ROUND':
                if (count($args) === 2 && abs($args[1]) <= 15) return round($args[0], (int) $args[1]);
        }

        throw new RuntimeException();
    }
}
