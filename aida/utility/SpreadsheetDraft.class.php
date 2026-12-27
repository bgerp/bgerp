<?php


/**
 * Чернова на таблица (работна книга)
 *
 * Чиста логика без база данни: черновата е масив с листове, всеки лист пази клетките си
 * като rows[ред][колона] = стойност (1-базирани индекси), стилове по клетка, ширини на
 * колони, слети области и замразени редове/колони. Операциите се прилагат атомарно върху
 * копие - при грешка в която и да е от тях черновата остава непроменена.
 *
 * Стойности: число, низ, булева или формула (низ с водещо "="). Низ с водещ апостроф се
 * записва като текст без апострофа (както в Excel).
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
class aida_utility_SpreadsheetDraft extends aida_utility_Cells
{
    /**
     * Максимален брой попълнени клетки в цялата чернова
     */
    const MAX_CELLS = 50000;


    /**
     * Максимален брой листове
     */
    const MAX_SHEETS = 20;


    /**
     * Максимална дължина на име на лист (ограничение на Excel)
     */
    const MAX_SHEET_NAME = 31;


    /**
     * Поддържаните операции
     */
    const OPERATIONS = array('add_sheet', 'rename_sheet', 'delete_sheet', 'set_cells', 'set_cell', 'append_rows',
        'insert_rows', 'delete_rows', 'sort', 'clear', 'format', 'column_width', 'merge', 'freeze');


    /**
     * Нова празна чернова с един лист
     *
     * @param string $sheetName
     *
     * @return array
     */
    public static function blank($sheetName = 'Sheet1')
    {
        return array('sheets' => array(self::newSheet($sheetName)));
    }


    /**
     * Чернова от прочетени редове (например от xlsx или csv файл)
     *
     * @param array $sheets - име на лист => редове (0-базирани масиви от масиви)
     * @param bool  $detectNumbers - false, когато форматът вече задава типовете на клетките
     *
     * @return array
     */
    public static function fromRows($sheets, $detectNumbers = true)
    {
        $draft = array('sheets' => array());
        foreach ($sheets as $name => $rows) {
            $sheet = self::newSheet(self::sanitizeSheetName((string) $name, $draft));
            foreach ((array) $rows as $r => $row) {
                foreach ((array) $row as $c => $value) {
                    if ($detectNumbers) $value = self::detectNumber($value);
                    if ($value === null || $value === '') continue;
                    // Прочетените стойности са резултати, не формули
                    if (is_string($value) && $value[0] === '=') $value = "'" . $value;
                    $sheet['rows'][$r + 1][$c + 1] = $value;
                }
            }
            $draft['sheets'][] = $sheet;
        }
        if (!countR($draft['sheets'])) {
            $draft['sheets'][] = self::newSheet('Sheet1');
        }

        return $draft;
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
        $work = $draft;

        // Операция без sheet след add_sheet/rename_sheet в пакета отива в този лист
        $lastSheet = null;
        foreach (array_values($operations) as $i => $op) {
            $no = $i + 1;
            if (!is_array($op) || empty($op['op']) || !is_string($op['op'])) {
                return array('error' => "Operation {$no}: each operation needs an \"op\" string.");
            }
            if (!in_array($op['op'], self::OPERATIONS, true)) {
                return array('error' => "Operation {$no}: unknown op \"{$op['op']}\". Supported: " . implode(', ', self::OPERATIONS) . '.');
            }
            if (($op['sheet'] ?? null) === null && $lastSheet !== null) {
                $op['sheet'] = $lastSheet;
            }
            $method = 'op' . str_replace(' ', '', ucwords(str_replace('_', ' ', $op['op'])));
            $error = isset($work['xlsxDataId']) ? self::checkXlsxOperation($work, $op) : null;
            if ($error === null) $error = self::$method($work, $op);
            if ($error !== null) {
                return array('error' => "Operation {$no} ({$op['op']}): {$error} Nothing was changed.");
            }
            if ($op['op'] === 'add_sheet') {
                $lastSheet = trim($op['name']);
            } elseif ($op['op'] === 'rename_sheet') {
                $lastSheet = trim($op['new_name']);
            } elseif ($op['op'] === 'delete_sheet' && is_string(self::findSheet($work, $lastSheet))) {
                $lastSheet = null;
            }
        }
        $cells = self::countCells($work);
        if ($cells > self::MAX_CELLS) {
            return array('error' => 'The draft would have ' . $cells . ' filled cells; the limit is ' . self::MAX_CELLS . '. Nothing was changed.');
        }

        return array('draft' => $work, 'applied' => countR($operations));
    }


    /**
     * Кратко описание на листовете: име, използвани редове и колони, брой клетки
     *
     * @param array $draft
     *
     * @return array
     */
    public static function summary($draft)
    {
        $res = array();
        foreach ($draft['sheets'] as $sheet) {
            list($rows, $cols) = self::dimension($sheet);
            $cells = 0;
            foreach ($sheet['rows'] as $row) {
                $cells += countR($row);
            }
            $res[] = array('name' => $sheet['name'], 'rows' => $rows, 'cols' => $cols, 'cells' => $cells);
        }

        return $res;
    }


    /**
     * Чете област от лист като Markdown таблица с буквите на колоните и номерата на редовете
     *
     * @param array       $draft
     * @param string|null $sheetName - null при единствен лист
     * @param string|null $range     - "A1:D20"; null = от A1 до последната използвана клетка
     * @param int         $maxRows   - най-много редове в отговора
     *
     * @return array - ['sheet', 'range', 'table', 'truncated', 'nextRange'] или ['error' => ...]
     */
    public static function read($draft, $sheetName = null, $range = null, $maxRows = 50)
    {
        $idx = self::findSheet($draft, $sheetName);
        if (is_string($idx)) return array('error' => $idx);
        $sheet = $draft['sheets'][$idx];
        list($lastRow, $lastCol) = self::dimension($sheet);

        if ($range !== null && $range !== '') {
            $area = self::parseRange($range);
            if (!$area) return array('error' => 'range must look like "A1:D20" or "B3".');
        } else {
            $area = array(1, 1, max(1, $lastCol), max(1, $lastRow));
        }
        list($c1, $r1, $c2, $r2) = $area;
        $maxRows = max(1, (int) $maxRows);
        $truncated = ($r2 - $r1 + 1) > $maxRows;
        $shownR2 = $truncated ? $r1 + $maxRows - 1 : $r2;

        $header = array('');
        for ($c = $c1; $c <= $c2; $c++) {
            $header[] = self::indexToCol($c);
        }
        $lines = array('| ' . implode(' | ', $header) . ' |', '|' . str_repeat('---|', countR($header)));
        for ($r = $r1; $r <= $shownR2; $r++) {
            $cells = array((string) $r);
            for ($c = $c1; $c <= $c2; $c++) {
                $cells[] = self::cellToText($sheet['rows'][$r][$c] ?? null);
            }
            $lines[] = '| ' . implode(' | ', $cells) . ' |';
        }

        $res = array(
            'sheet'     => $sheet['name'],
            'range'     => self::indexToCol($c1) . $r1 . ':' . self::indexToCol($c2) . $shownR2,
            'usedRange' => $lastRow ? 'A1:' . self::indexToCol($lastCol) . $lastRow : null,
            'table'     => implode("\n", $lines),
            'truncated' => $truncated,
        );
        if ($truncated) {
            $res['nextRange'] = self::indexToCol($c1) . ($shownR2 + 1) . ':' . self::indexToCol($c2) . $r2;
        }

        return $res;
    }


    /**
     * CSV представяне на един лист (по подразбиране първия). Формулите се изписват като текст.
     *
     * @param array       $draft
     * @param string      $delimiter
     * @param string|null $sheetName
     *
     * @return string|array - CSV низ или ['error' => ...]
     */
    public static function toCsv($draft, $delimiter = ',', $sheetName = null)
    {
        $idx = $sheetName === null ? 0 : self::findSheet($draft, $sheetName);
        if (is_string($idx)) return array('error' => $idx);
        $sheet = $draft['sheets'][$idx];
        list($lastRow, $lastCol) = self::dimension($sheet);

        $lines = array();
        for ($r = 1; $r <= $lastRow; $r++) {
            $cells = array();
            for ($c = 1; $c <= $lastCol; $c++) {
                $cells[] = self::csvValue($sheet['rows'][$r][$c] ?? null, $delimiter);
            }
            $lines[] = implode($delimiter, $cells);
        }

        return implode("\n", $lines) . ($lastRow ? "\n" : '');
    }


    /**
     * Парсира CSV съдържание в редове; разделителят се разпознава от първия ред
     *
     * @param string      $csv
     * @param string|null $delimiter
     *
     * @return array - 0-базирани редове
     */
    public static function parseCsv($csv, $delimiter = null)
    {
        $csv = (string) $csv;
        if (substr($csv, 0, 3) === "\xEF\xBB\xBF") {
            $csv = substr($csv, 3);
        }
        $csv = str_replace(array("\r\n", "\r"), "\n", $csv);
        if ($delimiter === null) {
            $firstLine = strtok($csv, "\n");
            $delimiter = ',';
            $best = -1;
            foreach (array(',', ';', "\t", '|') as $candidate) {
                $cnt = substr_count((string) $firstLine, $candidate);
                if ($cnt > $best) {
                    $best = $cnt;
                    $delimiter = $candidate;
                }
            }
        }

        $rows = array();
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $csv);
        rewind($handle);
        while (($data = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
            if (countR($data) === 1 && ($data[0] === null || trim((string) $data[0]) === '')) continue;
            $rows[] = $data;
        }
        fclose($handle);

        return $rows;
    }


    /**
     * Броят на попълнените клетки в черновата
     *
     * @param array $draft
     *
     * @return int
     */
    public static function countCells($draft)
    {
        $cells = 0;
        foreach ($draft['sheets'] as $sheet) {
            foreach ($sheet['rows'] as $row) {
                $cells += countR($row);
            }
        }

        return $cells;
    }


    /**
     * Последният използван ред и колона на лист
     *
     * @param array $sheet
     *
     * @return array - [rows, cols]
     */
    public static function dimension($sheet)
    {
        $lastRow = $lastCol = 0;
        foreach ($sheet['rows'] as $r => $row) {
            if (!countR($row)) continue;
            $lastRow = max($lastRow, $r);
            $lastCol = max($lastCol, max(array_keys($row)));
        }

        return array($lastRow, $lastCol);
    }


    /**
     * Област ("A1:C5" или "B3") към нормализирани [c1, r1, c2, r2]
     *
     * @param string $range
     *
     * @return array|null
     */
    public static function parseRange($range)
    {
        if (!is_string($range)) return null;
        $parts = explode(':', trim($range));
        if (countR($parts) > 2) return null;
        $from = self::parseCell($parts[0]);
        $to = isset($parts[1]) ? self::parseCell($parts[1]) : $from;
        if (!$from || !$to) return null;

        return array(min($from[0], $to[0]), min($from[1], $to[1]), max($from[0], $to[0]), max($from[1], $to[1]));
    }


    /**
     * Текстово представяне на стойност на клетка за четене от модела
     *
     * @param mixed $value
     *
     * @return string
     */
    public static function cellToText($value)
    {
        if ($value === null) return '';
        if (is_bool($value)) return $value ? 'TRUE' : 'FALSE';
        if (is_float($value)) return self::floatToString($value);

        return str_replace(array("\r\n", "\n", '|'), array(' ', ' ', '\\|'), self::literalText($value));
    }


    /**
     * Текстът на низова стойност: маха апострофа пред литерален текст, започващ с "="
     *
     * @param mixed $value
     *
     * @return string
     */
    public static function literalText($value)
    {
        $value = (string) $value;

        return substr($value, 0, 2) === "'=" ? substr($value, 1) : $value;
    }


    /**
     * Дали низова стойност е формула
     *
     * @param mixed $value
     *
     * @return bool
     */
    public static function isFormula($value)
    {
        return is_string($value) && strlen($value) > 1 && $value[0] === '=';
    }


    /**
     * Число към низ независимо от локала
     *
     * @param float $value
     *
     * @return string
     */
    public static function floatToString($value)
    {
        if (is_nan($value) || is_infinite($value)) return (string) $value;
        $str = str_replace(',', '.', sprintf('%.15G', $value));

        return strpos($str, 'E') === false && strpos($str, '.') !== false ? rtrim(rtrim($str, '0'), '.') : $str;
    }


    /**
     * Нормализира стойност, подадена от модела: null/празно => null, числа, булеви и низове.
     * Връща низ с грешка, ако типът не е допустим.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    protected static function normalizeValue($value)
    {
        if ($value === null || $value === '') return null;
        if (is_int($value) || is_float($value) || is_bool($value)) return $value;
        if (!is_string($value)) return array('error' => 'cell values must be numbers, strings, booleans or null.');
        if (!preg_match('//u', $value)) return array('error' => 'cell values must be valid UTF-8 text.');
        if ($value[0] === "'") {
            $rest = substr($value, 1);
            if ($rest === '') return null;

            // Текст, започващ с "=", пази апострофа, за да не се запише като формула
            return $rest[0] === '=' ? $value : $rest;
        }

        return $value;
    }


    /**
     * Прочетен текст (например от csv) към число, когато изглежда като такова
     *
     * @param mixed $value
     *
     * @return mixed
     */
    protected static function detectNumber($value)
    {
        if (!is_string($value)) return $value;
        $trimmed = trim($value);
        if (preg_match('/^-?(0|[1-9]\d{0,14})$/', $trimmed)) return (int) $trimmed;
        if (preg_match('/^-?(0|[1-9]\d{0,14})\.\d{1,10}$/', $trimmed)) return (float) $trimmed;

        return $value;
    }


    /**
     * Стойност за CSV клетка с ограждане при нужда
     *
     * @param mixed  $value
     * @param string $delimiter
     *
     * @return string
     */
    protected static function csvValue($value, $delimiter)
    {
        $text = is_float($value) ? self::floatToString($value) : (is_bool($value) ? ($value ? 'TRUE' : 'FALSE') : self::literalText($value));
        if ($text !== '' && (strpbrk($text, "\"\r\n" . $delimiter) !== false || $text[0] === ' ' || substr($text, -1) === ' ')) {
            $text = '"' . str_replace('"', '""', $text) . '"';
        }

        return $text;
    }


    /**
     * Нов празен лист
     *
     * @param string $name
     *
     * @return array
     */
    protected static function newSheet($name)
    {
        return array('name' => $name, 'rows' => array(), 'styles' => array(), 'widths' => array(), 'merges' => array(), 'freeze' => array(0, 0));
    }


    /**
     * Прави името на лист допустимо за Excel и уникално в черновата
     *
     * @param string $name
     * @param array  $draft
     *
     * @return string
     */
    protected static function sanitizeSheetName($name, $draft)
    {
        $name = trim(preg_replace('/[\[\]:*?\/\\\\]/', ' ', $name));
        $name = mb_substr($name, 0, self::MAX_SHEET_NAME);
        if ($name === '') $name = 'Sheet' . (countR($draft['sheets']) + 1);
        $base = $name;
        $n = 1;
        while (!is_string(self::findSheet($draft, $name))) {
            $n++;
            $suffix = " ({$n})";
            $name = mb_substr($base, 0, self::MAX_SHEET_NAME - mb_strlen($suffix)) . $suffix;
        }

        return $name;
    }


    /**
     * Проверка на име на лист, подадено от модела
     *
     * @param mixed $name
     * @param array $draft
     *
     * @return string|null - грешка или null
     */
    protected static function validateSheetName($name, $draft)
    {
        if (!is_string($name) || trim($name) === '') return 'the sheet name must be a non-empty string.';
        if (mb_strlen($name) > self::MAX_SHEET_NAME) return 'the sheet name must be at most ' . self::MAX_SHEET_NAME . ' characters.';
        if (preg_match('/[\[\]:*?\/\\\\]/', $name)) return 'the sheet name must not contain [ ] : * ? / or \\.';
        if (!is_string(self::findSheet($draft, $name))) return "a sheet named \"{$name}\" already exists.";

        return null;
    }


    /**
     * Индекс на лист по име (без регистър). При липсващо име и единствен лист връща него.
     *
     * @param array       $draft
     * @param string|null $name
     *
     * @return int|string - индекс или текст на грешка
     */
    protected static function findSheet($draft, $name)
    {
        if ($name === null || $name === '') {
            if (countR($draft['sheets']) === 1) return 0;

            return 'sheet is required: the draft has ' . countR($draft['sheets']) . ' sheets (' . implode(', ', array_column($draft['sheets'], 'name')) . ').';
        }
        if (!is_string($name)) return 'sheet must be a string.';
        foreach ($draft['sheets'] as $i => $sheet) {
            if (mb_strtolower($sheet['name']) === mb_strtolower($name)) return $i;
        }

        return "no sheet named \"{$name}\"; sheets: " . implode(', ', array_column($draft['sheets'], 'name')) . '.';
    }


    /**
     * Записва блок от редове от дадена клетка нататък
     *
     * @param array $sheet
     * @param int   $col
     * @param int   $row
     * @param array $rows
     *
     * @return string|null - грешка или null
     */
    protected static function writeBlock(&$sheet, $col, $row, $rows)
    {
        if (!is_array($rows) || !countR($rows)) return 'rows must be a non-empty array of arrays.';
        foreach (array_values($rows) as $r => $line) {
            if (!is_array($line)) return 'each element of rows must be an array of cell values.';
            foreach (array_values($line) as $c => $value) {
                $value = self::normalizeValue($value);
                if (is_array($value)) return $value['error'];
                $targetRow = $row + $r;
                $targetCol = $col + $c;
                if ($targetRow > self::MAX_ROWS || $targetCol > self::MAX_COLS) return 'the block exceeds the sheet limits.';
                $error = self::setValue($sheet, $targetRow, $targetCol, $value);
                if ($error !== null) return $error;
            }
        }
        self::compact($sheet);

        return null;
    }


    /** Преместване на адреси изисква промени и в диаграмите, коментарите и зависимите формули. */
    private static function checkXlsxOperation($draft, $op)
    {
        if ($op['op'] === 'add_sheet') return null;
        $target = in_array($op['op'], array('rename_sheet', 'delete_sheet'), true) ? 'name' : 'sheet';
        $idx = self::findSheet($draft, $op[$target] ?? null);
        if (is_string($idx)) return $idx;
        $sheet = $draft['sheets'][$idx];
        if (!isset($sheet['xlsxChanges'])) return null;
        if (!empty($sheet['protected'])) return 'the worksheet is protected. Use a spreadsheet editor.';
        if (in_array($op['op'], array('rename_sheet', 'delete_sheet', 'insert_rows', 'delete_rows', 'sort'), true)) {
            return 'moving existing XLSX references is unsupported. Use a spreadsheet editor for structural changes.';
        }

        return null;
    }


    /** Внесените XLSX клетки се презаписват само при действителна промяна. */
    private static function setValue(&$sheet, $row, $col, $value)
    {
        if (isset($sheet['xlsxChanges'])) {
            if (($sheet['rows'][$row][$col] ?? null) === $value) return null;
            if (!empty($sheet['formulaCells'][$row][$col]) || self::coveringRange($sheet['formulaRanges'] ?? array(), $row, $col)) {
                return self::indexToCol($col) . $row . ' belongs to a shared or array formula. Edit this range in a spreadsheet editor.';
            }
            $merge = self::coveringRange($sheet['merges'], $row, $col);
            if ($merge && ($merge[0] !== $col || $merge[1] !== $row)) {
                return 'write to the top-left cell of the merged area, ' . self::indexToCol($merge[0]) . $merge[1] . '.';
            }
            $sheet['xlsxChanges'][$row][$col] = true;
        }
        if ($value === null) {
            unset($sheet['rows'][$row][$col]);
        } else {
            $sheet['rows'][$row][$col] = $value;
        }

        return null;
    }


    private static function coveringRange($ranges, $row, $col)
    {
        foreach ($ranges as $area) {
            if ($area[0] <= $col && $col <= $area[2] && $area[1] <= $row && $row <= $area[3]) return $area;
        }

        return null;
    }


    /**
     * Премахва празните редове от структурата
     *
     * @param array $sheet
     */
    protected static function compact(&$sheet)
    {
        foreach ($sheet['rows'] as $r => $row) {
            if (!countR($row)) unset($sheet['rows'][$r]);
        }
    }


    /**
     * Измества редовете, стиловете и слетите области от даден ред надолу (или нагоре при отрицателна стъпка)
     *
     * @param array $sheet
     * @param int   $fromRow
     * @param int   $delta
     */
    protected static function shiftRows(&$sheet, $fromRow, $delta)
    {
        foreach (array('rows', 'styles') as $key) {
            $shifted = array();
            foreach ($sheet[$key] as $r => $row) {
                $shifted[$r >= $fromRow ? $r + $delta : $r] = $row;
            }
            ksort($shifted);
            $sheet[$key] = $shifted;
        }
        foreach ($sheet['merges'] as $i => $area) {
            if ($area[1] >= $fromRow) {
                $sheet['merges'][$i] = array($area[0], $area[1] + $delta, $area[2], $area[3] + $delta);
            }
        }
    }


    protected static function opAddSheet(&$draft, $op)
    {
        if (countR($draft['sheets']) >= self::MAX_SHEETS) return 'the draft already has the maximum of ' . self::MAX_SHEETS . ' sheets.';
        if ($error = self::validateSheetName($op['name'] ?? null, $draft)) return $error;
        $draft['sheets'][] = self::newSheet(trim($op['name']));

        return null;
    }


    protected static function opRenameSheet(&$draft, $op)
    {
        $idx = self::findSheet($draft, $op['name'] ?? null);
        if (is_string($idx)) return $idx;
        if ($error = self::validateSheetName($op['new_name'] ?? null, $draft)) return $error;
        $draft['sheets'][$idx]['name'] = trim($op['new_name']);

        return null;
    }


    protected static function opDeleteSheet(&$draft, $op)
    {
        $idx = self::findSheet($draft, $op['name'] ?? null);
        if (is_string($idx)) return $idx;
        if (countR($draft['sheets']) === 1) return 'the last sheet cannot be deleted.';
        array_splice($draft['sheets'], $idx, 1);

        return null;
    }


    protected static function opSetCells(&$draft, $op)
    {
        $idx = self::findSheet($draft, $op['sheet'] ?? null);
        if (is_string($idx)) return $idx;
        $at = self::parseCell($op['at'] ?? 'A1');
        if (!$at) return 'at must be a cell address like "A1".';

        return self::writeBlock($draft['sheets'][$idx], $at[0], $at[1], $op['rows'] ?? null);
    }


    protected static function opSetCell(&$draft, $op)
    {
        $idx = self::findSheet($draft, $op['sheet'] ?? null);
        if (is_string($idx)) return $idx;
        $cell = self::parseCell($op['cell'] ?? null);
        if (!$cell) return 'cell must be a cell address like "B3".';
        if (!array_key_exists('value', $op)) return 'value is required (use null to clear the cell).';

        return self::writeBlock($draft['sheets'][$idx], $cell[0], $cell[1], array(array($op['value'])));
    }


    protected static function opAppendRows(&$draft, $op)
    {
        $idx = self::findSheet($draft, $op['sheet'] ?? null);
        if (is_string($idx)) return $idx;
        list($lastRow) = self::dimension($draft['sheets'][$idx]);

        return self::writeBlock($draft['sheets'][$idx], 1, $lastRow + 1, $op['rows'] ?? null);
    }


    protected static function opInsertRows(&$draft, $op)
    {
        $idx = self::findSheet($draft, $op['sheet'] ?? null);
        if (is_string($idx)) return $idx;
        $row = (int) ($op['row'] ?? 0);
        $count = isset($op['count']) ? (int) $op['count'] : 1;
        if ($row < 1 || $row > self::MAX_ROWS) return 'row must be a positive row number.';
        if ($count < 1 || $count > 10000) return 'count must be between 1 and 10000.';
        self::shiftRows($draft['sheets'][$idx], $row, $count);

        return null;
    }


    protected static function opDeleteRows(&$draft, $op)
    {
        $idx = self::findSheet($draft, $op['sheet'] ?? null);
        if (is_string($idx)) return $idx;
        $row = (int) ($op['row'] ?? 0);
        $count = isset($op['count']) ? (int) $op['count'] : 1;
        if ($row < 1 || $row > self::MAX_ROWS) return 'row must be a positive row number.';
        if ($count < 1 || $count > 10000) return 'count must be between 1 and 10000.';
        $sheet = &$draft['sheets'][$idx];
        for ($r = $row; $r < $row + $count; $r++) {
            unset($sheet['rows'][$r], $sheet['styles'][$r]);
        }
        foreach ($sheet['merges'] as $i => $area) {
            if ($area[1] < $row + $count && $area[3] >= $row) unset($sheet['merges'][$i]);
        }
        $sheet['merges'] = array_values($sheet['merges']);
        self::shiftRows($sheet, $row + $count, -$count);

        return null;
    }


    /**
     * Подрежда редовете на областта по една колона като Excel: стойностите и стиловете в
     * областта се местят с реда, клетките извън нея остават, празните ключове са най-отдолу
     */
    protected static function opSort(&$draft, $op)
    {
        $idx = self::findSheet($draft, $op['sheet'] ?? null);
        if (is_string($idx)) return $idx;
        $area = self::parseRange($op['range'] ?? null);
        if (!$area) return 'range must look like "A2:F40": the rows to sort, without the header.';
        $by = self::colToIndex(strtoupper(trim((string) ($op['by'] ?? ''))));
        if (!$by || $by < $area[0] || $by > $area[2]) return 'by must be a column letter inside the range, e.g. "A".';
        if (isset($op['descending']) && !is_bool($op['descending'])) return 'descending must be true or false.';
        $sheet = &$draft['sheets'][$idx];
        foreach ($sheet['merges'] as $merged) {
            if ($merged[0] <= $area[2] && $area[0] <= $merged[2] && $merged[1] <= $area[3] && $area[1] <= $merged[3]) {
                return 'the range overlaps a merged area.';
            }
        }

        // Редовете след последния попълнен са празни и остават на мястото си
        $rowNumbers = array_keys($sheet['rows'] + $sheet['styles']);
        $lastRow = min($area[3], $rowNumbers ? max($rowNumbers) : 0);
        // И празните редове заемат памет при стабилното подреждане
        if ($lastRow - $area[1] + 1 > self::MAX_CELLS) {
            return 'sorting is limited to ' . self::MAX_CELLS . ' rows through the last used row; choose a smaller range.';
        }
        $lines = array();
        for ($r = $area[1]; $r <= $lastRow; $r++) {
            $line = array('key' => $sheet['rows'][$r][$by] ?? null, 'pos' => $r, 'rows' => array(), 'styles' => array());
            foreach (array('rows', 'styles') as $key) {
                foreach ($sheet[$key][$r] ?? array() as $c => $value) {
                    if ($c < $area[0] || $c > $area[2]) continue;
                    if ($key === 'rows' && self::isFormula($value)) return 'the range has formulas; their references would not follow the moved rows.';
                    $line[$key][$c] = $value;
                    unset($sheet[$key][$r][$c]);
                }
            }
            $lines[] = $line;
        }

        // Позицията прави подреждането стабилно и на PHP 7.4
        $sign = empty($op['descending']) ? 1 : -1;
        usort($lines, function ($a, $b) use ($sign) {
            return self::compareSortKeys($a['key'], $b['key'], $sign) ?: $a['pos'] - $b['pos'];
        });
        foreach ($lines as $i => $line) {
            foreach (array('rows', 'styles') as $key) {
                foreach ($line[$key] as $c => $value) $sheet[$key][$area[1] + $i][$c] = $value;
            }
        }
        foreach ($sheet['styles'] as $r => $styles) {
            if (!countR($styles)) unset($sheet['styles'][$r]);
        }
        self::compact($sheet);

        return null;
    }


    /**
     * Числата (и числовият текст) преди текста, текстът естествено и без регистър, празните винаги накрая
     *
     * @param mixed $a
     * @param mixed $b
     * @param int   $sign - 1 възходящо, -1 низходящо
     *
     * @return int
     */
    protected static function compareSortKeys($a, $b, $sign)
    {
        if ($a === null || $b === null) return ($a === null) - ($b === null);
        $aNumber = is_int($a) || is_float($a) || (is_string($a) && is_numeric($a));
        $bNumber = is_int($b) || is_float($b) || (is_string($b) && is_numeric($b));
        if ($aNumber !== $bNumber) return $aNumber ? -$sign : $sign;
        if ($aNumber) return $sign * ((float) $a <=> (float) $b);

        return $sign * strnatcmp(mb_strtolower(self::cellToText($a)), mb_strtolower(self::cellToText($b)));
    }


    protected static function opClear(&$draft, $op)
    {
        $idx = self::findSheet($draft, $op['sheet'] ?? null);
        if (is_string($idx)) return $idx;
        $area = self::parseRange($op['range'] ?? null);
        if (!$area) return 'range must look like "A1:D20".';
        $sheet = &$draft['sheets'][$idx];
        foreach ($sheet['rows'] + $sheet['styles'] as $r => $row) {
            if ($r < $area[1] || $r > $area[3]) continue;
            foreach (($sheet['rows'][$r] ?? array()) + ($sheet['styles'][$r] ?? array()) as $c => $unused) {
                if ($c < $area[0] || $c > $area[2]) continue;
                $error = self::setValue($sheet, $r, $c, null);
                if ($error !== null) return $error;
                unset($sheet['styles'][$r][$c]);
            }
        }
        self::compact($sheet);

        return null;
    }


    protected static function opFormat(&$draft, $op)
    {
        $idx = self::findSheet($draft, $op['sheet'] ?? null);
        if (is_string($idx)) return $idx;
        $area = self::parseRange($op['range'] ?? null);
        if (!$area) return 'range must look like "A1:D1".';
        if (($area[2] - $area[0] + 1) * ($area[3] - $area[1] + 1) > self::MAX_CELLS) return 'the formatted range is too large.';

        $style = array();
        foreach (array('bold', 'italic', 'wrap') as $flag) {
            if (isset($op[$flag])) {
                if (!is_bool($op[$flag])) return "{$flag} must be true or false.";
                $style[$flag] = $op[$flag];
            }
        }
        if (isset($op['fill'])) {
            if (!is_string($op['fill']) || !preg_match('/^#?[0-9A-Fa-f]{6}$/', $op['fill'])) return 'fill must be a hex color like "#EEEEEE".';
            $style['fill'] = strtoupper(ltrim($op['fill'], '#'));
        }
        if (isset($op['number_format'])) {
            if (!is_string($op['number_format']) || trim($op['number_format']) === '' || strlen($op['number_format']) > 60) return 'number_format must be an Excel format code such as "#,##0.00" or "dd.mm.yyyy".';
            $style['number_format'] = trim($op['number_format']);
        }
        if (isset($op['align'])) {
            if (!in_array($op['align'], array('left', 'center', 'right'), true)) return 'align must be left, center or right.';
            $style['align'] = $op['align'];
        }
        if (!countR($style)) return 'nothing to apply: give bold, italic, fill, number_format, align or wrap.';

        $sheet = &$draft['sheets'][$idx];
        for ($r = $area[1]; $r <= $area[3]; $r++) {
            for ($c = $area[0]; $c <= $area[2]; $c++) {
                $sheet['styles'][$r][$c] = $style + ($sheet['styles'][$r][$c] ?? array());
            }
        }

        return null;
    }


    protected static function opColumnWidth(&$draft, $op)
    {
        $idx = self::findSheet($draft, $op['sheet'] ?? null);
        if (is_string($idx)) return $idx;
        $columns = strtoupper(trim((string) ($op['columns'] ?? '')));
        $parts = explode(':', $columns);
        $from = self::colToIndex($parts[0]);
        $to = isset($parts[1]) ? self::colToIndex($parts[1]) : $from;
        if (!$from || !$to || countR($parts) > 2) return 'columns must be a column or a span of columns like "A" or "B:D".';
        $width = $op['width'] ?? null;
        if (!is_numeric($width) || $width < 1 || $width > 255) return 'width must be a number of characters between 1 and 255.';
        for ($c = min($from, $to); $c <= max($from, $to); $c++) {
            $draft['sheets'][$idx]['widths'][$c] = round((float) $width, 2);
        }

        return null;
    }


    protected static function opMerge(&$draft, $op)
    {
        $idx = self::findSheet($draft, $op['sheet'] ?? null);
        if (is_string($idx)) return $idx;
        $area = self::parseRange($op['range'] ?? null);
        if (!$area) return 'range must look like "A10:C10".';
        if ($area[0] === $area[2] && $area[1] === $area[3]) return 'range must cover more than one cell.';
        foreach ($draft['sheets'][$idx]['merges'] as $existing) {
            if ($existing === $area) return null;
            if ($existing[0] <= $area[2] && $area[0] <= $existing[2] && $existing[1] <= $area[3] && $area[1] <= $existing[3]) {
                return 'the range overlaps an existing merged area.';
            }
        }
        if (isset($draft['sheets'][$idx]['xlsxChanges'])) {
            foreach ($draft['sheets'][$idx]['rows'] as $r => $row) {
                if ($r < $area[1] || $r > $area[3]) continue;
                foreach ($row as $c => $value) {
                    if ($c >= $area[0] && $c <= $area[2] && ($c !== $area[0] || $r !== $area[1])) {
                        return 'merging would hide ' . self::indexToCol($c) . $r . '. Choose an empty range.';
                    }
                }
            }
        }
        $draft['sheets'][$idx]['merges'][] = $area;

        return null;
    }


    protected static function opFreeze(&$draft, $op)
    {
        $idx = self::findSheet($draft, $op['sheet'] ?? null);
        if (is_string($idx)) return $idx;
        $rows = (int) ($op['top_rows'] ?? 0);
        $cols = (int) ($op['left_columns'] ?? 0);
        if ($rows < 0 || $cols < 0 || $rows > 100 || $cols > 100) return 'top_rows and left_columns must be between 0 and 100.';
        $draft['sheets'][$idx]['freeze'] = array($rows, $cols);
        if (isset($draft['sheets'][$idx]['xlsxChanges'])) $draft['sheets'][$idx]['freezeChanged'] = true;

        return null;
    }
}
