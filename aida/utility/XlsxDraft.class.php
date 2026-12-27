<?php


/**
 * Редакция на XLSX върху копие на отворената версия. Запазва частите извън редакцията.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_XlsxDraft extends aida_utility_Xlsx
{
    const MAX_XML_BYTES = 16777216;
    const BOOK = 'xl/workbook.xml';
    const RELS = 'xl/_rels/workbook.xml.rels';
    const TYPES = '[Content_Types].xml';

    private $zip;
    private $epoch1904;
    private $styles;
    private $styleIds = array();


    /** Четем само реалните клетки. Дори формула без кеширан резултат заема място. */
    public static function read($path, $dataId)
    {
        if (!self::isAvailable() || !class_exists('DOMDocument')) {
            return array('error' => 'XLSX editing requires the PHP ZIP and XML extensions.');
        }
        $zip = new ZipArchive();
        if (!$dataId || !is_file($path) || $zip->open($path) !== true) {
            return array('error' => 'The original XLSX version could not be opened.');
        }
        $epoch1904 = null;
        try {
            // SimpleXLSX разопакова цялата книга в паметта.
            $bytes = 0;
            for ($i = 0; $i < ($zip->numFiles ?? 0); $i++) {
                $part = $zip->statIndex($i);
                $size = $part['size'] ?? 0;
                $bytes += $size;
                if ($size > self::MAX_XML_BYTES || $bytes > 4 * self::MAX_XML_BYTES) {
                    return array('error' => 'The uncompressed XLSX exceeds 16 MB per part or 64 MB in total.');
                }
                $name = $part['name'] ?? '';
                if (preg_match('~^(_xmlsignatures/|xl/vbaProject\.bin$)~i', $name)) {
                    return array('error' => 'Use a spreadsheet editor for a signed or macro-enabled workbook.');
                }
                if (!preg_match('~\.(xml|rels)$~i', $name)) continue;
                $xml = (string) $zip->getFromIndex($i, self::MAX_XML_BYTES + 1);
                if (stripos($xml, '<!DOCTYPE') !== false) {
                    return array('error' => 'XLSX parts with document type declarations are unsupported.');
                }
                if ($name === self::BOOK && strpos($xml, 'date1904') !== false) {
                    $book = new DOMDocument();
                    if (!$book->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                        return array('error' => 'Cannot read the XLSX workbook part.');
                    }
                    $epoch1904 = self::epoch1904($book);
                    unset($book);
                }
                unset($xml);
            }
        } finally {
            $zip->close();
        }

        $reader = msoffice_Excel::getReaderClass();
        $xlsx = $reader::parse($path);
        if (!$xlsx) return array('error' => 'The XLSX workbook could not be parsed: ' . $reader::parseError());
        $names = $xlsx->sheetNames();
        if (!countR($names) || countR($names) > aida_utility_SpreadsheetDraft::MAX_SHEETS) {
            return array('error' => 'The XLSX must contain between 1 and ' . aida_utility_SpreadsheetDraft::MAX_SHEETS . ' sheets.');
        }
        // Версиите на SimpleXLSX се различават в поддръжката на date1904, особено при "true".
        $dateStyles = array();
        if ($epoch1904 !== null) {
            foreach ($xlsx->cellFormats ?? array() as $index => $format) {
                if (self::isDateFormat((int) ($format['numFmtId'] ?? 0), $format['format'] ?? '')) $dateStyles[$index] = true;
            }
        }
        $draft = array('sheets' => array(), 'xlsxDataId' => $dataId);
        $cells = 0;
        foreach ($names as $index => $name) {
            $ws = $xlsx->worksheet($index);
            if ($ws === false || !isset($ws->sheetData)) return array('error' => "Cannot read worksheet \"{$name}\". No draft was created.");
            $sheet = aida_utility_SpreadsheetDraft::blank($name)['sheets'][0];
            $sheet['xlsxChanges'] = array();
            $sheet['protected'] = isset($ws->sheetProtection) && in_array((string) $ws->sheetProtection['sheet'], array('1', 'true'), true);
            $data = $ws->sheetData;
            $masters = self::sharedMasters($data);
            foreach ($data->row ?? array() as $row) {
                foreach ($row->c ?? array() as $cell) {
                    $ref = (string) $cell['r'];
                    $pos = aida_utility_SpreadsheetDraft::parseCell($ref);
                    if (!$pos || $pos[1] !== (int) $row['r']) return array('error' => "Invalid cell address in worksheet \"{$name}\".");
                    list($col, $r) = $pos;
                    if (isset($cell->f)) {
                        $formula = (string) $cell->f;
                        $type = (string) $cell->f['t'];
                        $master = $type === 'shared' ? ($masters[(string) $cell->f['si']] ?? null) : null;
                        // Общата формула се показва и пише за всяка клетка поотделно; при запис групата става обикновени формули
                        if ($master) {
                            $formula = self::shiftFormula($master[0], $r - $master[2], $col - $master[1]);
                        }
                        $value = $formula !== '' ? '=' . $formula : '[shared formula]';
                        if (!$master && !in_array($type, array('', 'normal'), true)) {
                            $range = aida_utility_SpreadsheetDraft::parseRange((string) $cell->f['ref']);
                            if ($range) $sheet['formulaRanges'][] = $range;
                            $sheet['formulaCells'][$r][$col] = true;
                        }
                    } else {
                        // Празна клетка само със стил: читателят би я дал като 0, а датата - като 1970-01-01
                        if (!isset($cell->v) && !isset($cell->is)) continue;
                        if ($dateStyles && isset($dateStyles[(int) ($cell['s'] ?? $row['s'] ?? 0)])
                            && in_array((string) $cell['t'], array('', 'n'), true) && is_numeric((string) $cell->v)) {
                            $value = gmdate('Y-m-d H:i:s', $epoch1904 + (int) round((float) $cell->v * 86400));
                        } else {
                            $value = $xlsx->value($cell);
                        }
                        if ($value === null || $value === '') continue;
                        if (is_string($value) && $value[0] === '=') $value = "'" . $value;
                    }
                    if (++$cells > aida_utility_SpreadsheetDraft::MAX_CELLS) return array('error' => 'The XLSX exceeds the filled cell limit of ' . aida_utility_SpreadsheetDraft::MAX_CELLS . '.');
                    $sheet['rows'][$r][$col] = $value;
                }
            }
            if (isset($ws->mergeCells)) {
                foreach ($ws->mergeCells->mergeCell as $merge) {
                    $area = aida_utility_SpreadsheetDraft::parseRange((string) $merge['ref']);
                    if ($area) $sheet['merges'][] = $area;
                }
            }
            $sheet['originalMerges'] = countR($sheet['merges']);
            $draft['sheets'][] = $sheet;
        }

        return array('content' => $draft);
    }


    /**
     * Главните клетки на общите формули: si => [формула, колона, ред]
     *
     * @param SimpleXMLElement $data
     * @return array
     */
    private static function sharedMasters($data)
    {
        $masters = array();
        foreach ($data->row ?? array() as $row) {
            foreach ($row->c ?? array() as $cell) {
                if (!isset($cell->f) || (string) $cell->f['t'] !== 'shared' || (string) $cell->f === '') continue;
                $pos = aida_utility_SpreadsheetDraft::parseCell((string) $cell['r']);
                if ($pos) $masters[(string) $cell->f['si']] = array((string) $cell->f, $pos[0], $pos[1]);
            }
        }

        return $masters;
    }


    /**
     * Относителните адреси на формулата, отместени като при копиране на клетката; абсолютните ($) остават
     *
     * @param string $formula без "="
     * @param int    $dRow
     * @param int    $dCol
     * @return string
     */
    public static function shiftFormula($formula, $dRow, $dCol)
    {
        // Текстовете, имената на листове в кавички и структурните препратки не се пипат
        $parts = preg_split('/("(?:[^"]|"")*"|\'(?:[^\']|\'\')*\'|\[[^\]]*\])/', $formula, -1, PREG_SPLIT_DELIM_CAPTURE);
        $shiftCol = function ($abs, $letters) use ($dCol) {
            if ($abs !== '') return $abs . $letters;
            $idx = (int) aida_utility_SpreadsheetDraft::colToIndex($letters) + $dCol;

            return ($idx < 1 || $idx > aida_utility_SpreadsheetDraft::MAX_COLS) ? null : aida_utility_SpreadsheetDraft::indexToCol($idx);
        };
        $shiftRow = function ($abs, $num) use ($dRow) {
            if ($abs !== '') return $abs . $num;
            $num = (int) $num + $dRow;

            return ($num < 1 || $num > 1048576) ? null : (string) $num;
        };
        $pattern = '/(?<![A-Z0-9_.$])(?:(\$?)([A-Z]{1,3})(\$?)([0-9]+)|(\$?)([A-Z]{1,3}):(\$?)([A-Z]{1,3})|(\$?)([0-9]+):(\$?)([0-9]+))(?![A-Z0-9_(.!])/i';
        foreach ($parts as $i => $part) {
            if ($i % 2) continue;
            $parts[$i] = preg_replace_callback($pattern, function ($m) use ($shiftCol, $shiftRow) {
                if (($m[4] ?? '') !== '') {
                    // Имена извън границите на листа (например vat0) не са адреси.
                    if ($m[4] < 1 || $m[4] > aida_utility_SpreadsheetDraft::MAX_ROWS || aida_utility_SpreadsheetDraft::colToIndex($m[2]) === null) return $m[0];
                    $col = $shiftCol($m[1], $m[2]);
                    $row = $shiftRow($m[3], $m[4]);

                    return ($col === null || $row === null) ? '#REF!' : $col . $row;
                }
                if (($m[8] ?? '') !== '') {
                    $from = $shiftCol($m[5], $m[6]);
                    $to = $shiftCol($m[7], $m[8]);

                    return ($from === null || $to === null) ? '#REF!' : $from . ':' . $to;
                }
                $from = $shiftRow($m[9], $m[10]);
                $to = $shiftRow($m[11], $m[12]);

                return ($from === null || $to === null) ? '#REF!' : $from . ':' . $to;
            }, $part);
        }

        return implode('', $parts);
    }


    /**
     * Общите формули, в които има променена клетка, стават обикновени формули във всяка своя клетка
     *
     * @param DOMDocument $ws
     * @param array       $changes ред => колона => true
     */
    private static function unshareTouched($ws, $changes)
    {
        $xpath = new DOMXPath($ws);
        $xpath->registerNamespace('x', self::NS_MAIN);
        $groups = $masters = $touched = array();
        foreach ($xpath->query('/x:worksheet/x:sheetData/x:row/x:c/x:f[@t="shared"]') as $f) {
            $pos = aida_utility_SpreadsheetDraft::parseCell($f->parentNode->getAttribute('r'));
            if (!$pos) continue;
            $si = $f->getAttribute('si');
            $groups[$si][] = array($f, $pos[0], $pos[1]);
            if ($f->textContent !== '') $masters[$si] = array($f->textContent, $pos[0], $pos[1]);
            if (isset($changes[$pos[1]][$pos[0]])) $touched[$si] = true;
        }
        foreach ($touched as $si => $unused) {
            if (!isset($masters[$si])) throw new RuntimeException('A shared formula has no master cell. Use a spreadsheet editor.');
            foreach ($groups[$si] as $member) {
                list($f, $col, $row) = $member;
                $text = self::shiftFormula($masters[$si][0], $row - $masters[$si][2], $col - $masters[$si][1]);
                foreach (array('t', 'ref', 'si') as $attr) {
                    $f->removeAttribute($attr);
                }
                $f->textContent = $text;
            }
        }
    }


    /** При пореден запис fileman може да обедини промените в една версия. */
    public static function afterSave($draft, $fh, $dataId)
    {
        $draft['xlsxDataId'] = $dataId;
        $draft['xlsxFh'] = $fh;
        foreach ($draft['sheets'] as &$sheet) {
            $sheet['xlsxChanges'] = $sheet['styles'] = $sheet['widths'] = array();
            $sheet['originalMerges'] = countR($sheet['merges']);
            unset($sheet['freezeChanged']);
        }
        unset($sheet);

        return $draft;
    }


    /** Работим върху отделно копие, включително при запис като нов файл. */
    public static function update($path, $draft)
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        if (!$tmp) return array('error' => 'Cannot create the temporary XLSX copy.');
        $book = new self();
        $book->zip = new ZipArchive();
        $errors = libxml_use_internal_errors(true);
        try {
            if (!copy($path, $tmp) || $book->zip->open($tmp) !== true) return array('error' => 'Cannot open the XLSX copy.');
            try {
                $book->patch($draft['sheets']);
            } finally {
                $closed = $book->zip->close();
            }
            $data = $closed ? file_get_contents($tmp) : false;

            return $data ?: array('error' => 'Cannot finish writing the XLSX copy.');
        } catch (DOMException $e) {
            return array('error' => 'Cannot edit the XLSX XML structure (DOM error ' . $e->getCode() . ').');
        } catch (RuntimeException $e) {
            return array('error' => $e->getMessage());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
            unlink($tmp);
        }
    }


    private function part($path, $root)
    {
        $xml = $this->zip->getFromName($path, self::MAX_XML_BYTES + 1);
        $doc = new DOMDocument();
        if (!$xml || strlen($xml) > self::MAX_XML_BYTES || !$doc->loadXML($xml, LIBXML_NONET) || !empty($doc->doctype)
            || ($doc->documentElement->localName ?? '') !== $root) {
            throw new RuntimeException("Cannot read the XLSX {$root} part.");
        }
        if (!in_array($path, array(self::RELS, self::TYPES), true) && ($doc->documentElement->namespaceURI ?? '') !== self::NS_MAIN) {
            throw new RuntimeException("Unsupported namespace in the XLSX {$root} part.");
        }

        return $doc;
    }


    private function put($path, $doc)
    {
        $xml = $doc->saveXML();
        if (!$xml || !$this->zip->addFromString($path, $xml)) throw new RuntimeException('Cannot write the updated XLSX part.');
    }


    /** Името и номерът на листа не определят името на XML файла му. */
    private function patch($sheets)
    {
        $book = $this->part(self::BOOK, 'workbook');
        $this->epoch1904 = self::epoch1904($book);
        $rels = $this->part(self::RELS, 'Relationships');
        $paths = array();
        $chain = null;
        foreach ($rels->getElementsByTagName('Relationship') as $rel) {
            if ($rel->getAttribute('TargetMode') === 'External') continue;
            $target = $rel->getAttribute('Target');
            $path = substr($target, 0, 1) === '/' ? substr($target, 1) : 'xl/' . $target;
            if ($rel->getAttribute('Type') === self::NS_REL . '/worksheet') $paths[$rel->getAttribute('Id')] = $path;
            if ($rel->getAttribute('Type') === self::NS_REL . '/calcChain') $chain = $rel;
        }
        $original = $book->getElementsByTagNameNS(self::NS_MAIN, 'sheet');
        $recalc = false;
        foreach ($sheets as $sheet) {
            if (!isset($sheet['xlsxChanges']) || $sheet['xlsxChanges']) {
                $recalc = true;
                break;
            }
        }

        $types = null;
        foreach ($sheets as $i => $sheet) {
            if (!isset($sheet['xlsxChanges'])) {
                $types = $types ?? $this->part(self::TYPES, 'Types');
                $this->addSheet($book, $rels, $types, $sheet);
                continue;
            }
            $entry = $original->item($i);
            $path = $entry ? ($paths[$entry->getAttributeNS(self::NS_REL, 'id')] ?? '') : '';
            if (!$path || $entry->getAttribute('name') !== $sheet['name'] || !preg_match('~^xl/worksheets/[^/]+\.xml$~D', $path)) {
                throw new RuntimeException('The XLSX worksheet mapping could not be verified. Reopen the original.');
            }
            $ws = $this->part($path, 'worksheet');
            $dirty = false;
            if ($recalc) {
                // Зависимостите могат да са и на друг лист.
                $xpath = new DOMXPath($ws);
                $xpath->registerNamespace('x', self::NS_MAIN);
                foreach ($xpath->query('/x:worksheet/x:sheetData/x:row/x:c[x:f]/x:v') as $cached) {
                    $cached->parentNode->removeChild($cached);
                    $dirty = true;
                }
            }
            if ($sheet['xlsxChanges'] || $sheet['styles']) {
                self::unshareTouched($ws, $sheet['xlsxChanges']);
                $this->editCells($ws, $sheet);
                $dirty = true;
            }
            if ($this->layout($ws, $sheet) || $dirty) $this->put($path, $ws);
        }
        if ($recalc) {
            $calc = $book->getElementsByTagNameNS(self::NS_MAIN, 'calcPr')->item(0);
            if (!$calc) $calc = self::insert($book->documentElement, 'calcPr', 'oleSize customWorkbookViews pivotCaches smartTagPr smartTagTypes webPublishing fileRecoveryPr webPublishObjects extLst');
            $calc->setAttribute('fullCalcOnLoad', '1');
            $calc->setAttribute('forceFullCalc', '1');
            $this->put(self::BOOK, $book);
            if ($chain) {
                $types = $types ?? $this->part(self::TYPES, 'Types');
                $chainPath = $chain->getAttribute('Target');
                if (!in_array($chainPath, array('calcChain.xml', '/xl/calcChain.xml'), true)) throw new RuntimeException('Unsupported XLSX calculation chain location.');
                $chain->parentNode->removeChild($chain);
                foreach ($types->getElementsByTagName('Override') as $override) {
                    if ($override->getAttribute('PartName') === '/xl/calcChain.xml') $override->parentNode->removeChild($override);
                }
                if (!$this->zip->deleteName('xl/calcChain.xml')) throw new RuntimeException('Cannot reset the XLSX calculation chain.');
            }
        }
        if ($types) {
            $this->put(self::TYPES, $types);
            $this->put(self::RELS, $rels);
        }
        if ($this->styles) $this->put('xl/styles.xml', $this->styles);
    }


    /** Вмъкването спазва реда на елементите в OOXML. */
    private static function insert($parent, $tag, $before = '')
    {
        $node = $parent->ownerDocument->createElementNS(self::NS_MAIN, $tag);
        if ($before !== '') {
            $tags = explode(' ', $before);
            foreach ($parent->childNodes as $child) {
                if (in_array($child->localName ?? '', $tags, true)) return $parent->insertBefore($node, $child);
            }
        }

        return $parent->appendChild($node);
    }


    /** Добавяме липсващите редове или клетки по адрес, без да местим съществуващите. */
    private static function positions($parent, $keys, $row = null)
    {
        $nodes = array();
        $tag = $row === null ? 'row' : 'c';
        foreach ($parent->childNodes as $node) {
            if (($node->localName ?? '') !== $tag || ($node->namespaceURI ?? '') !== self::NS_MAIN) continue;
            $ref = $node->getAttribute('r');
            $key = $row === null ? (int) $ref : (aida_utility_SpreadsheetDraft::parseCell($ref)[0] ?? 0);
            if (!$key || isset($nodes[$key])) throw new RuntimeException('Invalid or duplicate XLSX row or cell address.');
            $nodes[$key] = $node;
        }
        $order = $nodes + $keys;
        krsort($order);
        $before = $parent->getElementsByTagNameNS(self::NS_MAIN, 'extLst')->item(0);
        if ($before && !$before->parentNode->isSameNode($parent)) $before = null;
        foreach ($order as $key => $unused) {
            if (!isset($nodes[$key])) {
                $node = $parent->ownerDocument->createElementNS(self::NS_MAIN, $tag);
                $node->setAttribute('r', $row === null ? (string) $key : aida_utility_SpreadsheetDraft::indexToCol($key) . $row);
                $nodes[$key] = $parent->insertBefore($node, $before);
            }
            $before = $nodes[$key];
        }

        return $nodes;
    }


    private function editCells($ws, $sheet)
    {
        $data = $ws->getElementsByTagNameNS(self::NS_MAIN, 'sheetData')->item(0);
        if (!$data) throw new RuntimeException('Missing XLSX worksheet data.');
        $changes = $sheet['xlsxChanges'];
        $keys = $changes + $sheet['styles'];
        $rows = self::positions($data, $keys);
        $dimension = $ws->getElementsByTagNameNS(self::NS_MAIN, 'dimension')->item(0);
        $bounds = $dimension ? aida_utility_SpreadsheetDraft::parseRange($dimension->getAttribute('ref')) : null;
        foreach ($keys as $r => $unused) {
            $cols = ($changes[$r] ?? array()) + ($sheet['styles'][$r] ?? array());
            if (!$cols) continue;
            $cells = self::positions($rows[$r], $cols, $r);
            $rows[$r]->removeAttribute('spans');
            foreach ($cols as $c => $unusedCol) {
                $cell = $cells[$c];
                if (isset($sheet['styles'][$r][$c])) {
                    $base = (int) ($cell->hasAttribute('s') ? $cell->getAttribute('s') : $rows[$r]->getAttribute('s'));
                    $cell->setAttribute('s', (string) $this->styleId($base, $sheet['styles'][$r][$c]));
                }
                if (isset($changes[$r][$c])) {
                    $value = $sheet['rows'][$r][$c] ?? null;
                    $style = (int) ($cell->hasAttribute('s') ? $cell->getAttribute('s') : $rows[$r]->getAttribute('s'));
                    self::setCell($cell, $this->dateValue($value, $style));
                }
                if ($bounds) $bounds = array(min($bounds[0], $c), min($bounds[1], $r), max($bounds[2], $c), max($bounds[3], $r));
            }
        }
        if ($bounds) $dimension->setAttribute('ref', self::rangeRef($bounds));
    }


    /** При календар 1904 ден нула е 1 януари 1904 г. За стандартния календар връщаме null. */
    private static function epoch1904($book)
    {
        $props = $book->getElementsByTagNameNS(self::NS_MAIN, 'workbookPr')->item(0);

        return $props && in_array(trim($props->getAttribute('date1904')), array('1', 'true'), true)
            ? gmmktime(0, 0, 0, 1, 1, 1904) : null;
    }


    /**
     * Дата като текст (2026-12-10 или 2026-12-10 14:30) в клетка с формат на дата става сериен номер на Excel
     *
     * @param mixed $value
     * @param int   $style индекс в cellXfs
     * @return mixed
     */
    private function dateValue($value, $style)
    {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?$/D', $value, $m)) return $value;
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || !$this->isDateStyle($style)) return $value;
        $epoch = $this->epoch1904 ?? gmmktime(0, 0, 0, 12, 30, 1899);
        $days = (gmmktime(0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]) - $epoch) / 86400;
        $secs = isset($m[4]) ? (int) $m[4] * 3600 + (int) $m[5] * 60 + (int) ($m[6] ?? 0) : 0;
        if ($days < ($this->epoch1904 === null ? 1 : 0) || $secs >= 86400) return $value;

        return $secs ? $days + $secs / 86400 : (int) $days;
    }


    /** Дали стилът на клетката показва дата: вградените формати 14-22, 45-47 или собствен с d/m/y/h */
    private function isDateStyle($style)
    {
        $this->styles = $this->styles ?? $this->part('xl/styles.xml', 'styleSheet');
        $xfs = $this->styles->getElementsByTagNameNS(self::NS_MAIN, 'cellXfs')->item(0);
        $xf = null;
        $i = 0;
        foreach ($xfs ? $xfs->childNodes : array() as $node) {
            if (($node->localName ?? '') !== 'xf') continue;
            if ($i++ === $style) {
                $xf = $node;
                break;
            }
        }
        if (!$xf) return false;
        $id = (int) $xf->getAttribute('numFmtId');
        $code = '';
        foreach ($this->styles->getElementsByTagNameNS(self::NS_MAIN, 'numFmt') as $fmt) {
            if ((int) $fmt->getAttribute('numFmtId') !== $id) continue;
            $code = $fmt->getAttribute('formatCode');
            break;
        }

        return self::isDateFormat($id, $code);
    }


    /** Разпознаваме формата за дата по един и същ начин при четене и запис. */
    private static function isDateFormat($id, $code)
    {
        if (($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47)) return true;
        // Без текста в кавички, екранираните знаци и [цвят]/[$-локал]
        $code = preg_replace('/"[^"]*"|\\\\.|\[[^\]]*\]/', '', $code);

        return (bool) preg_match('/[dmyhs]/i', $code);
    }


    private static function setCell($cell, $value)
    {
        foreach (array('is', 'v', 'f') as $tag) {
            $node = $cell->getElementsByTagNameNS(self::NS_MAIN, $tag)->item(0);
            if ($node) $cell->removeChild($node);
        }
        $cell->removeAttribute('t');
        list($type, $text) = self::cellValue($value);
        if ($type === null) return;
        if ($type === 'b' || $type === 'inlineStr') $cell->setAttribute('t', $type);
        if ($type === 'inlineStr') {
            $node = self::insert(self::insert($cell, 'is', 'extLst'), 't');
            $node->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
        } else {
            $node = self::insert($cell, $type === 'formula' ? 'f' : 'v', 'extLst');
        }
        $node->appendChild($cell->ownerDocument->createTextNode(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text)));
    }


    private static function rangeRef($area)
    {
        return aida_utility_SpreadsheetDraft::indexToCol($area[0]) . $area[1] . ':' . aida_utility_SpreadsheetDraft::indexToCol($area[2]) . $area[3];
    }


    /** Запазваме съществуващите настройки на изгледа и обединените области. */
    private function layout($ws, $sheet)
    {
        $dirty = false;
        $root = $ws->documentElement;
        $merges = array_slice($sheet['merges'], $sheet['originalMerges'] ?? 0);
        if ($merges) {
            $group = $ws->getElementsByTagNameNS(self::NS_MAIN, 'mergeCells')->item(0);
            if (!$group) $group = self::insert($root, 'mergeCells', 'phoneticPr conditionalFormatting dataValidations hyperlinks printOptions pageMargins pageSetup headerFooter rowBreaks colBreaks customProperties cellWatches ignoredErrors smartTags drawing legacyDrawing legacyDrawingHF picture oleObjects controls webPublishItems tableParts extLst');
            foreach ($merges as $area) self::insert($group, 'mergeCell')->setAttribute('ref', self::rangeRef($area));
            $group->setAttribute('count', (string) $group->getElementsByTagNameNS(self::NS_MAIN, 'mergeCell')->length);
            $dirty = true;
        }
        if ($sheet['widths']) {
            $group = $ws->getElementsByTagNameNS(self::NS_MAIN, 'cols')->item(0);
            if (!$group) $group = self::insert($root, 'cols', 'sheetData');
            $widths = $sheet['widths'];
            ksort($widths);
            reset($widths);
            $cols = array();
            // При промяна в средата на група съседите запазват стила и ширината си.
            foreach ($group->getElementsByTagNameNS(self::NS_MAIN, 'col') as $col) {
                $min = (int) $col->getAttribute('min');
                $max = (int) $col->getAttribute('max');
                while (($c = key($widths)) !== null && $c <= $max) {
                    next($widths);
                    if ($c < $min) continue;
                    if ($c > $min) {
                        $cols[$min] = $col->cloneNode(true);
                        $cols[$min]->setAttribute('min', (string) $min);
                        $cols[$min]->setAttribute('max', (string) ($c - 1));
                    }
                    $cols[$c] = $col->cloneNode(true);
                    $min = $c + 1;
                }
                if ($min <= $max) {
                    $cols[$min] = $col->cloneNode(true);
                    $cols[$min]->setAttribute('min', (string) $min);
                }
            }
            foreach ($widths as $c => $width) {
                $col = $cols[$c] ?? $ws->createElementNS(self::NS_MAIN, 'col');
                $col->setAttribute('min', (string) $c);
                $col->setAttribute('max', (string) $c);
                $col->setAttribute('width', aida_utility_SpreadsheetDraft::floatToString($width));
                $col->setAttribute('customWidth', '1');
                $cols[$c] = $col;
            }
            ksort($cols);
            while ($group->firstChild) $group->removeChild($group->firstChild);
            foreach ($cols as $col) $group->appendChild($col);
            $dirty = true;
        }
        if (!empty($sheet['freezeChanged'])) {
            $views = $ws->getElementsByTagNameNS(self::NS_MAIN, 'sheetViews')->item(0);
            if (!$views) $views = self::insert($root, 'sheetViews', 'sheetFormatPr cols sheetData');
            $view = $views->getElementsByTagNameNS(self::NS_MAIN, 'sheetView')->item(0);
            if (!$view) {
                $view = self::insert($views, 'sheetView');
                $view->setAttribute('workbookViewId', '0');
            }
            foreach (array('pane', 'selection') as $tag) {
                while ($node = $view->getElementsByTagNameNS(self::NS_MAIN, $tag)->item(0)) $view->removeChild($node);
            }
            list($rows, $cols) = $sheet['freeze'];
            if ($rows || $cols) {
                $pane = self::insert($view, 'pane', 'pivotSelection extLst');
                if ($rows) $pane->setAttribute('ySplit', (string) $rows);
                if ($cols) $pane->setAttribute('xSplit', (string) $cols);
                $pane->setAttribute('state', 'frozen');
                $pane->setAttribute('activePane', $rows && $cols ? 'bottomRight' : ($rows ? 'bottomLeft' : 'topRight'));
                $pane->setAttribute('topLeftCell', aida_utility_SpreadsheetDraft::indexToCol($cols + 1) . ($rows + 1));
            }
            $dirty = true;
        }

        return $dirty;
    }


    /** Новият стил наследява оригиналния xf, включително рамки, защита и числов формат. */
    private function styleId($base, $changes)
    {
        ksort($changes);
        $key = $base . ':' . json_encode($changes);
        if (isset($this->styleIds[$key])) return $this->styleIds[$key];
        $this->styles = $this->styles ?? $this->part('xl/styles.xml', 'styleSheet');
        $xfs = $this->styles->getElementsByTagNameNS(self::NS_MAIN, 'cellXfs')->item(0);
        $xf = self::cloneStyle($xfs, 'xf', $base);
        if (isset($changes['bold']) || isset($changes['italic'])) {
            $fonts = $this->styles->getElementsByTagNameNS(self::NS_MAIN, 'fonts')->item(0);
            $font = self::cloneStyle($fonts, 'font', (int) $xf->getAttribute('fontId'));
            foreach (array('bold' => 'b', 'italic' => 'i') as $flag => $tag) {
                if (!isset($changes[$flag])) continue;
                $node = $font->getElementsByTagNameNS(self::NS_MAIN, $tag)->item(0);
                if (!$node) $node = self::insert($font, $tag);
                $node->setAttribute('val', $changes[$flag] ? '1' : '0');
            }
            $xf->setAttribute('fontId', (string) self::appendStyle($fonts, $font));
            $xf->setAttribute('applyFont', '1');
        }
        if (isset($changes['fill'])) {
            $fills = $this->styles->getElementsByTagNameNS(self::NS_MAIN, 'fills')->item(0);
            $fill = $this->styles->createElementNS(self::NS_MAIN, 'fill');
            $pattern = self::insert($fill, 'patternFill');
            $pattern->setAttribute('patternType', 'solid');
            self::insert($pattern, 'fgColor')->setAttribute('rgb', 'FF' . $changes['fill']);
            self::insert($pattern, 'bgColor')->setAttribute('indexed', '64');
            $xf->setAttribute('fillId', (string) self::appendStyle($fills, $fill));
            $xf->setAttribute('applyFill', '1');
        }
        if (isset($changes['number_format'])) {
            $formats = $this->styles->getElementsByTagNameNS(self::NS_MAIN, 'numFmts')->item(0);
            if (!$formats) $formats = self::insert($this->styles->documentElement, 'numFmts', 'fonts fills borders cellStyleXfs cellXfs');
            $id = 164;
            foreach ($formats->getElementsByTagNameNS(self::NS_MAIN, 'numFmt') as $fmt) {
                $id = max($id, (int) $fmt->getAttribute('numFmtId') + 1);
            }
            $fmt = $this->styles->createElementNS(self::NS_MAIN, 'numFmt');
            $fmt->setAttribute('numFmtId', (string) $id);
            $fmt->setAttribute('formatCode', $changes['number_format']);
            self::appendStyle($formats, $fmt);
            $xf->setAttribute('numFmtId', (string) $id);
            $xf->setAttribute('applyNumberFormat', '1');
        }
        if (isset($changes['align']) || isset($changes['wrap'])) {
            $align = $xf->getElementsByTagNameNS(self::NS_MAIN, 'alignment')->item(0);
            if (!$align) $align = self::insert($xf, 'alignment', 'protection extLst');
            if (isset($changes['align'])) $align->setAttribute('horizontal', $changes['align']);
            if (isset($changes['wrap'])) $align->setAttribute('wrapText', $changes['wrap'] ? '1' : '0');
            $xf->setAttribute('applyAlignment', '1');
        }

        return $this->styleIds[$key] = self::appendStyle($xfs, $xf);
    }


    private static function cloneStyle($group, $tag, $index)
    {
        $node = $group ? $group->getElementsByTagNameNS(self::NS_MAIN, $tag)->item($index) : null;
        if (!$node) throw new RuntimeException("Cannot find XLSX style {$tag} #{$index}.");

        return $node->cloneNode(true);
    }


    private static function appendStyle($group, $node)
    {
        if (!$group) throw new RuntimeException('Missing XLSX style group.');
        $index = $group->getElementsByTagNameNS(self::NS_MAIN, $node->localName)->length;
        $group->appendChild($node);
        $group->setAttribute('count', (string) ($index + 1));

        return $index;
    }


    /** Новият лист получава свободни идентификатори и използва общата таблица на стиловете. */
    private function addSheet($book, $rels, $types, $sheet)
    {
        $protection = $book->getElementsByTagNameNS(self::NS_MAIN, 'workbookProtection')->item(0);
        if ($protection && in_array($protection->getAttribute('lockStructure'), array('1', 'true'), true)) {
            throw new RuntimeException('Workbook structure is protected. Remove the added sheet from the draft.');
        }
        $group = $book->getElementsByTagNameNS(self::NS_MAIN, 'sheets')->item(0);
        $num = 1;
        foreach ($group->getElementsByTagNameNS(self::NS_MAIN, 'sheet') as $entry) {
            $num = max($num, (int) $entry->getAttribute('sheetId') + 1);
        }
        $used = array();
        foreach ($rels->getElementsByTagName('Relationship') as $rel) $used[$rel->getAttribute('Id')] = true;
        while (isset($used['rId' . $num]) || $this->zip->locateName("xl/worksheets/sheet{$num}.xml") !== false) $num++;
        $target = "worksheets/sheet{$num}.xml";
        $entry = self::insert($group, 'sheet');
        $entry->setAttribute('sheetId', (string) $num);
        $entry->setAttribute('name', $sheet['name']);
        $entry->setAttributeNS(self::NS_REL, 'r:id', 'rId' . $num);
        $rel = $rels->createElementNS($rels->documentElement->namespaceURI, 'Relationship');
        $rel->setAttribute('Id', 'rId' . $num);
        $rel->setAttribute('Type', self::NS_REL . '/worksheet');
        $rel->setAttribute('Target', $target);
        $rels->documentElement->appendChild($rel);
        $type = $types->createElementNS($types->documentElement->namespaceURI, 'Override');
        $type->setAttribute('PartName', '/xl/' . $target);
        $type->setAttribute('ContentType', 'application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml');
        $types->documentElement->appendChild($type);
        $ws = new DOMDocument();
        $styles = $sheet['styles'];
        $sheet['styles'] = array();
        if (!$ws->loadXML(self::renderSheet($sheet, new aida_utility_XlsxStyles(), false), LIBXML_NONET)) throw new RuntimeException('Cannot create the XLSX worksheet.');
        if ($styles) $this->editCells($ws, array('xlsxChanges' => array(), 'styles' => $styles));
        $this->put('xl/' . $target, $ws);
    }
}
