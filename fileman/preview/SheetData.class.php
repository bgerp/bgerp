<?php


/** Keep worksheet coordinates sparse, including gaps. Prefer saved cell values. */
class fileman_preview_SheetData
{
    const MAX_CELLS = 300000;
    const MAX_TEXT = 12 * 1024 * 1024;
    const MAX_XML = 48 * 1024 * 1024;

    private $rows = array();
    private $cells = 0;
    private $bytes = 0;


    public static function read($path, $ext, $index)
    {
        if (!$path || !is_readable($path)) {
            throw new RuntimeException('File unavailable');
        }
        $reader = new self();
        if ($ext === 'csv') {
            return $reader->csv($path);
        }
        if (!class_exists('ZipArchive') || !class_exists('XMLReader') || !class_exists('DOMDocument')) {
            throw new RuntimeException('ZIP/XML support is unavailable');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Cannot open spreadsheet');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            return in_array($ext, array('ods', 'ots'), true)
                ? $reader->ods($zip, $index) : $reader->xlsx($zip, $index, $ext === 'xlsx');
        } finally {
            $zip->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }


    private function put($row, $col, $value, $repeat = 1, $style = null)
    {
        if ($value === '') {
            return;
        }
        $this->cells += $repeat;
        $this->bytes += (strlen((string) $value) + strlen((string) $style)) * $repeat;
        if ($row < 0 || $row >= 1048576 || $col < 0 || $col + $repeat > 16384
            || $this->cells > self::MAX_CELLS || $this->bytes > self::MAX_TEXT) {
            throw new LengthException();
        }
        for ($i = 0; $i < $repeat; $i++) {
            $this->rows[$row][$col + $i] = $style ? array($value, $style) : $value;
        }
    }


    private function csv($path)
    {
        if (filesize($path) > self::MAX_TEXT) {
            throw new LengthException();
        }
        $text = preg_replace('/^\xEF\xBB\xBF/', '', i18n_Charset::convertToUtf8(file_get_contents($path)));
        // Detect the dialect on a sample. Read the original text to preserve non-breaking spaces.
        $prefix = mb_strcut($text, 0, 65536, 'UTF-8');
        // A quoted header followed by unquoted numbers can bias the detector towards apostrophes.
        $enclosure = preg_match('/(?:^|[\r\n,;\t|])"/', $prefix) ? '"' : null;
        list($sample, $delimiter, $quote, $header) = csv_Lib::analyze($prefix, null, $enclosure);
        fclose($sample);
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, str_replace(array("\r\n", "\r"), "\n", $text));
        rewind($stream);
        unset($text);
        $r = 0;
        try {
            while (($fields = fgetcsv($stream, 0, $delimiter ?? "\0", $quote ?? '"', '')) !== false) {
                foreach ($fields as $c => $value) {
                    $this->put($r, $c, $value ?? '');
                }
                $r++;
            }
        } finally {
            fclose($stream);
        }

        return array('names' => array('CSV'), 'rows' => $this->rows, 'header' => $header === 'columnNames');
    }


    /** Open only the selected ZIP member. Reject DTDs and never resolve entities. */
    private static function elements($zip, $part, $tags, $optional = false)
    {
        $stat = $zip->statName($part);
        if (!$stat && $optional) {
            return;
        }
        $size = $stat['size'] ?? 0;
        if ($size > self::MAX_XML) {
            throw new LengthException();
        }
        // ZipArchive may allocate the full requested length even for a small sheet.
        $xml = $stat ? $zip->getFromName($part, $size + 1) : false;
        $reader = new XMLReader();
        if (!$xml || strlen($xml) > self::MAX_XML || !$reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('Missing spreadsheet data');
        }
        libxml_clear_errors();
        try {
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    throw new RuntimeException('Unexpected DTD');
                }
                if ($reader->nodeType === XMLReader::ELEMENT && in_array($reader->localName, $tags, true)) {
                    yield $reader;
                }
            }
            if (libxml_get_last_error()) {
                throw new RuntimeException('Invalid spreadsheet XML');
            }
        } finally {
            $reader->close();
        }
    }


    private static function richText($node)
    {
        $text = '';
        foreach ($node->getElementsByTagName('t') as $run) {
            if ($run->parentNode->localName !== 'rPh') {
                $text .= $run->textContent;
            }
        }

        return $text;
    }


    private function xlsx($zip, $index, $calculate)
    {
        $names = $paths = $relations = $strings = $formats = $styles = array();
        $date1904 = false;
        foreach (self::elements($zip, 'xl/_rels/workbook.xml.rels', array('Relationship')) as $el) {
            if (substr($el->getAttribute('Type') ?? '', -10) === '/worksheet' && $el->getAttribute('TargetMode') !== 'External') {
                $path = $el->getAttribute('Target') ?? '';
                $relations[$el->getAttribute('Id') ?? ''] = substr($path, 0, 1) === '/' ? substr($path, 1) : 'xl/' . $path;
            }
        }
        foreach (self::elements($zip, 'xl/workbook.xml', array('workbookPr', 'sheet')) as $el) {
            if ($el->localName === 'workbookPr') {
                $date1904 = in_array($el->getAttribute('date1904'), array('true', '1'), true);
                continue;
            }
            $id = $el->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships')
                ?? $el->getAttribute('r:id') ?? '';
            if (isset($relations[$id]) && ($el->getAttribute('state') ?? 'visible') === 'visible') {
                $names[] = $el->getAttribute('name');
                $paths[] = $relations[$id];
            }
        }
        if (!isset($paths[$index])) {
            throw new RuntimeException('Missing worksheet');
        }

        foreach (self::elements($zip, 'xl/sharedStrings.xml', array('si'), true) as $el) {
            if (count($strings) >= self::MAX_CELLS) {
                throw new LengthException();
            }
            $strings[] = self::richText($el->expand());
        }
        foreach (self::elements($zip, 'xl/styles.xml', array('numFmt', 'cellXfs'), true) as $el) {
            if ($el->localName === 'numFmt') {
                $formats[(int) $el->getAttribute('numFmtId')] = $el->getAttribute('formatCode') ?? '';
            } else {
                $group = $el->expand();
                foreach ($group->getElementsByTagName('xf') as $xf) {
                    $id = (int) $xf->getAttribute('numFmtId');
                    $format = $formats[$id] ?? $id;
                    $styles[] = $format !== 'General' && strlen((string) $format) <= 255 ? $format : null;
                }
            }
        }

        $missing = array();
        foreach (self::xlsxCells($zip, $paths[$index]) as list($r, $c, $cell)) {
            $type = $cell->getAttribute('t');
            $value = $cell->getElementsByTagName('v')->item(0)->textContent ?? '';
            $style = null;
            if ($type === 'inlineStr') {
                $value = self::richText($cell);
            } elseif ($value === '' && $cell->getElementsByTagName('f')->length) {
                // Null denotes a formula without a cached result, distinct from zero.
                $value = null;
                if ($calculate && $this->cells < fileman_preview_XlsxFormula::MAX_CELLS) {
                    $missing[$r][$c] = $styles[(int) $cell->getAttribute('s')] ?? null;
                }
            } elseif ($type === 's') {
                $value = $value === '' ? '' : ($strings[(int) $value] ?? '');
            } elseif ($type === 'b') {
                $value = $value === '1' ? 'TRUE' : 'FALSE';
            } elseif (($type === '' || $type === 'n') && is_numeric($value)) {
                $style = $styles[(int) $cell->getAttribute('s')] ?? null;
            }
            $this->put($r, $c, $value, 1, $style);
        }

        $extra = array();
        if ($missing && $this->cells <= fileman_preview_XlsxFormula::MAX_CELLS) {
            // Only read dependencies for missing results. Bound the total XML across sheets.
            $remaining = self::MAX_TEXT;
            $calc = new fileman_preview_XlsxFormula($names, static function ($sheet) use ($zip, $paths, &$remaining) {
                $stat = $zip->statName($paths[$sheet]);
                $remaining -= $stat['size'] ?? 0;
                if ($remaining < 0) {
                    throw new LengthException();
                }

                return self::xlsxCells($zip, $paths[$sheet]);
            });
            foreach ($missing as $r => $cols) {
                foreach ($cols as $c => $style) {
                    $value = $calc->result($index, $r, $c);
                    if ($value === null) {
                        continue;
                    }
                    $this->bytes += strlen($value) + strlen((string) $style);
                    if ($this->bytes > self::MAX_TEXT) {
                        break 2;
                    }
                    $this->rows[$r][$c] = $style ? array($value, $style) : $value;
                    $extra['calculated'] = true;
                }
            }
        }

        return array('names' => $names, 'rows' => $this->rows, 'date1904' => $date1904) + $extra;
    }


    /** Zero-based column for the grid and A1 references in formulas. */
    public static function columnIndex($letters)
    {
        $col = 0;
        foreach (str_split(strtoupper($letters)) as $letter) {
            $col = $col * 26 + ord($letter) - 64;
        }

        return $col - 1;
    }


    private static function xlsxCells($zip, $path)
    {
        $r = $c = -1;
        foreach (self::elements($zip, $path, array('row', 'c')) as $el) {
            if ($el->localName === 'row') {
                $r = (int) ($el->getAttribute('r') ?? $r + 2) - 1;
                $c = -1;
                continue;
            }
            $c++;
            if (preg_match('/^([A-Z]{1,3})(\d{1,7})$/D', $el->getAttribute('r') ?? '', $match)) {
                $c = self::columnIndex($match[1]);
                $r = (int) $match[2] - 1;
            }
            if (!$el->isEmptyElement) {
                yield array($r, $c, $el->expand());
            }
        }
    }


    private function ods($zip, $index)
    {
        $names = $hidden = array();
        $r = $c = $repeat = 0;
        $selected = false;
        $tags = array('style', 'table', 'table-row', 'table-cell', 'covered-table-cell');
        foreach (self::elements($zip, 'content.xml', $tags) as $el) {
            if ($el->localName === 'style') {
                if ($el->getAttribute('style:family') === 'table') {
                    $style = $el->expand();
                    foreach ($style->getElementsByTagName('table-properties') as $props) {
                        if ($props->getAttribute('table:display') === 'false') {
                            $hidden[$style->getAttribute('style:name')] = true;
                        }
                    }
                }
                continue;
            }
            if ($el->localName === 'table') {
                $selected = false;
                if (isset($hidden[$el->getAttribute('table:style-name') ?? '']) || $el->getAttribute('table:display') === 'false') {
                    continue;
                }
                $selected = count($names) === $index;
                $names[] = $el->getAttribute('table:name') ?? '';
                continue;
            }
            if (!$selected) {
                continue;
            }
            if ($el->localName === 'table-row') {
                $r += $repeat;
                $repeat = max(1, (int) $el->getAttribute('table:number-rows-repeated'));
                $c = 0;
                continue;
            }
            $span = max(1, (int) $el->getAttribute('table:number-columns-repeated'));
            if ($el->localName === 'table-cell' && (!$el->isEmptyElement || $el->hasAttributes)) {
                $cell = $el->expand();
                $lines = array();
                foreach ($cell->childNodes as $p) {
                    if ($p->localName === 'p') {
                        $lines[] = self::odsText($p);
                    }
                }
                $value = implode("\n", $lines);
                if ($value === '') {
                    foreach (array('value', 'date-value', 'time-value', 'boolean-value', 'string-value') as $attr) {
                        if ($cell->hasAttribute('office:' . $attr)) {
                            $value = $cell->getAttribute('office:' . $attr);
                            break;
                        }
                    }
                    if ($value === '' && $cell->hasAttribute('table:formula')) {
                        $value = null;
                    }
                }
                // LibreOffice may repeat an empty cell to the very end of a sheet.
                if ($value !== '') {
                    if ($repeat > self::MAX_CELLS || $span > 16384 || $span * $repeat > self::MAX_CELLS) {
                        throw new LengthException();
                    }
                    for ($i = 0; $i < $repeat; $i++) {
                        $this->put($r + $i, $c, $value, $span);
                    }
                }
            }
            $c += $span;
        }
        if (!isset($names[$index])) {
            throw new RuntimeException('Missing worksheet');
        }

        return array('names' => $names, 'rows' => $this->rows);
    }


    /** ODF stores runs of spaces, tabs and soft breaks as elements. */
    private static function odsText($node)
    {
        $text = '';
        foreach ($node->childNodes as $item) {
            if ($item->localName === 's') {
                $text .= str_repeat(' ', min(32767, max(1, (int) $item->getAttribute('text:c'))));
            } elseif ($item->localName === 'line-break') {
                $text .= "\n";
            } elseif ($item->localName === 'tab') {
                $text .= "\t";
            } else {
                $text .= $item->hasChildNodes() ? self::odsText($item) : $item->textContent;
            }
            if (strlen($text) > self::MAX_TEXT) {
                throw new LengthException();
            }
        }

        return $text;
    }


    /** For viewers without download rights, use the existing indexed Excel text. */
    public static function fromIndex($fh, $index)
    {
        $html = fileman_Indexes::getInfoContentByFh($fh, 'html');
        if ($html === false) {
            return array('waiting' => true);
        }
        if (!is_string($html) || !$html || strlen($html) > self::MAX_XML) {
            throw new RuntimeException('No indexed data');
        }
        $doc = new DOMDocument();
        if (!@$doc->loadHTML('<meta charset="utf-8">' . $html, LIBXML_NONET)) {
            throw new RuntimeException('Invalid index');
        }
        $names = array();
        $reader = new self();
        $titles = $doc->getElementsByTagName('h1');
        foreach ($doc->getElementsByTagName('table') as $n => $table) {
            $names[] = $titles->item($n)->textContent ?? (string) ($n + 1);
            if ($n !== $index) {
                continue;
            }
            foreach ($table->getElementsByTagName('tr') as $r => $row) {
                foreach ($row->getElementsByTagName('td') as $c => $cell) {
                    $reader->put($r, $c, $cell->textContent);
                }
            }
        }
        if (!isset($names[$index])) {
            throw new RuntimeException('Missing sheet');
        }

        return array('names' => $names, 'rows' => $reader->rows, 'indexed' => true);
    }
}
