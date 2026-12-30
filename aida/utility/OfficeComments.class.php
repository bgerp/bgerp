<?php


/**
 * Коментари от записаната версия на документ на Word или книга на Excel.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_OfficeComments
{
    const MAX_XML_BYTES = 16777216;
    const MAX_COMMENTS = 10000;
    const WORD14 = 'http://schemas.microsoft.com/office/word/2010/wordml';

    protected $zip;
    private $bytes = 0;
    private $parts = 0;
    private $count = 0;
    private $content = '';
    private $stage = 'open';


    /** Дали пакетът за четене на коментарите е активен в момента, без кеша */
    public static function isActive()
    {
        return (bool) core_Packs::fetch("#name = 'eurooffice' AND #state = 'active'", 'id', false);
    }


    /** И неномерираният файл има еднозначна ревизия. Номерът на версията може да остане същият при запис. */
    public static function revision($file)
    {
        return aida_utility_ShortCode::format(hash('sha256', ($file->fileHnd ?? '') . '/' . ($file->dataId ?? '')));
    }


    /** Четем по вече проверения dataId, без повторно отваряне на текущата версия по хендлър. */
    public static function read($fileRec)
    {
        $result = array('contentFormat' => 'comments', 'content' => null);
        $ext = strtolower(fileman_Files::getExt($fileRec->name ?? '') ?? '');
        $word = in_array($ext, array('docx', 'docm', 'dotx', 'dotm'), true);
        if (!$word && !in_array($ext, array('xlsx', 'xlsm', 'xltx', 'xltm'), true)) {
            return $result + array('contentStatus' => 'unsupported', 'contentMessage' => 'Embedded comments require a Word or Excel Open XML file. Supply a DOCX or XLSX copy.');
        }
        if (!class_exists('ZipArchive') || !class_exists('DOMDocument')) {
            return $result + array('contentStatus' => 'unavailable', 'contentMessage' => 'Reading Office comments requires the PHP ZIP and DOM extensions.');
        }
        $dataId = (int) ($fileRec->dataId ?? 0);
        $path = $dataId ? (fileman_Data::fetch($dataId)->path ?? '') : '';
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return $result + array('contentStatus' => 'unavailable', 'contentMessage' => 'The saved file version is unavailable for reading comments.');
        }

        $result = self::readPackage($path, $word);
        if (isset($result['commentCount']) && in_array($ext, array('docx', 'xlsx'), true) && strpos($fileRec->fileHnd ?? '', '-') === false) {
            $result['commentRevision'] = self::revision($fileRec);
        }

        return $result;
    }


    protected static function readPackage($path, $word)
    {
        $result = array('contentFormat' => 'comments', 'content' => null);
        $reader = new self();
        $reader->zip = new ZipArchive();
        $opened = $reader->zip->open($path);
        if ($opened !== true) {
            return $result + array('contentStatus' => 'error', 'stage' => 'open', 'errorCode' => $opened,
                'contentMessage' => 'Cannot open the Office package for comments. Supply a valid, unencrypted copy.');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $main = $reader->mainPart();
            if ($word) {
                $reader->word($main);
            } else {
                $reader->excel($main);
            }
        } catch (UnexpectedValueException $e) {
            return $result + array('contentStatus' => 'error', 'stage' => $reader->stage, 'contentMessage' => $e->getMessage());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $reader->zip->close();
        }

        $result['commentCount'] = $reader->count;
        if (!$reader->count) {
            return $result + array('contentStatus' => 'empty', 'contentMessage' => 'No embedded comments or notes in this saved file version.');
        }
        $result['content'] = $reader->content;
        $result['contentStatus'] = 'ready';

        return $result;
    }


    protected function mainPart()
    {
        $main = $this->links('', array('officeDocument'))['officeDocument'] ?? array();
        if (count($main) !== 1) throw new UnexpectedValueException('Missing or ambiguous Office document relationship.');

        return reset($main);
    }


    /** Ползваме само свързани части вътре в архива. Не разопаковаме файлове на диска. */
    protected function xml($path, $root)
    {
        $this->stage = $root;
        $info = $this->zip->statName($path);
        if (!$info) throw new UnexpectedValueException("Missing linked Office XML part ($root).");
        $size = $info['size'] ?? 0;
        $this->bytes += $size;
        if (++$this->parts > 1024 || $size > self::MAX_XML_BYTES || $this->bytes > 4 * self::MAX_XML_BYTES) {
            throw new UnexpectedValueException('Office comment reading exceeds 1024 XML parts, 16 MB per part or 64 MB in total.');
        }
        $xml = $this->zip->getFromName($path, self::MAX_XML_BYTES + 1);
        $doc = new DOMDocument();
        if (!$xml || strlen($xml) !== $size || stripos($xml, '<!DOCTYPE') !== false
            || !$doc->loadXML($xml, LIBXML_NONET) || !empty($doc->doctype)
            || ($doc->documentElement->localName ?? '') !== $root || ($root !== 'xml' && empty($doc->documentElement->namespaceURI))) {
            throw new UnexpectedValueException("Invalid or unsupported Office XML ($root).");
        }

        return $doc->documentElement ?? null;
    }


    protected static function relsPath($part)
    {
        return (strpos($part, '/') === false ? '' : dirname($part) . '/') . '_rels/' . basename($part) . '.rels';
    }


    /** Връзките се разрешават спрямо документа или листа, а не спрямо папката _rels. */
    protected function links($part, $types)
    {
        $dir = strpos($part, '/') === false ? '' : dirname($part) . '/';
        $rels = self::relsPath($part);
        if ($this->zip->locateName($rels) === false) return array();

        $links = array();
        $root = $this->xml($rels, 'Relationships');
        foreach ($root->getElementsByTagNameNS('*', 'Relationship') as $rel) {
            $type = basename($rel->getAttribute('Type'));
            if (!in_array($type, $types, true)) continue;
            $target = $rel->getAttribute('Target');
            $id = $rel->getAttribute('Id');
            if ($target === '' || $id === '' || !in_array($rel->getAttribute('TargetMode'), array('', 'Internal'), true)
                || strpbrk($target, ":\\?#") !== false) {
                throw new UnexpectedValueException("External or invalid Office relationship ($type).");
            }
            $path = array();
            foreach (explode('/', ($target[0] === '/' ? '' : $dir) . $target) as $segment) {
                if ($segment === '' || $segment === '.') continue;
                if ($segment === '..') {
                    if (!$path) throw new UnexpectedValueException("Invalid Office relationship path ($type).");
                    array_pop($path);
                } else {
                    $path[] = $segment;
                }
            }
            $links[$type][$id] = implode('/', $path);
        }

        return $links;
    }


    /** Един JSON запис на ред, за да запазим точно текста, новите редове и стойности като "0". */
    private function append($record)
    {
        // Някои редактори записват нулева дата при неизвестен момент на коментара.
        if (preg_match('/^0+-00-00/', $record['date'] ?? '')) unset($record['date']);
        $record = array_filter($record, function ($value, $key) {
            return $key === 'text' || ($value !== '' && $value !== null);
        }, ARRAY_FILTER_USE_BOTH);
        $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($line === false || ++$this->count > self::MAX_COMMENTS || strlen($this->content) + strlen($line) > self::MAX_XML_BYTES) {
            throw new UnexpectedValueException('Cannot return the complete set of comments. Limit is 10000 entries or 16 MB of text.');
        }
        $this->content .= ($this->content === '' ? '' : "\n") . $line;
    }


    private function excel($part)
    {
        $book = $this->xml($part, 'workbook');
        $rels = $this->links($part, array('worksheet', 'chartsheet', 'person'));
        $people = array();
        foreach ($rels['person'] ?? array() as $path) {
            $persons = $this->xml($path, 'personList');
            foreach ($persons->getElementsByTagNameNS('*', 'person') as $person) {
                $people[$person->getAttribute('id')] = $person->getAttribute('displayName');
            }
        }
        $sheets = $book->getElementsByTagNameNS('*', 'sheet');
        if (empty($sheets->length)) throw new UnexpectedValueException('Missing Excel workbook sheets.');
        foreach ($sheets as $sheet) {
            $rid = $sheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
            if ($rid === '') $rid = $sheet->getAttributeNS('http://purl.oclc.org/ooxml/officeDocument/relationships', 'id');
            $path = $rels['worksheet'][$rid] ?? $rels['chartsheet'][$rid] ?? '';
            if ($path === '' || $this->zip->locateName($path) === false) {
                throw new UnexpectedValueException('Cannot locate a linked Excel sheet for comment reading.');
            }
            $name = $sheet->getAttribute('name');
            $links = $this->links($path, array('threadedComment', 'comments'));
            $threads = $threadCells = array();
            foreach ($links['threadedComment'] ?? array() as $file) {
                $root = $this->xml($file, 'ThreadedComments');
                $entries = $root->getElementsByTagNameNS('*', 'threadedComment');
                foreach ($entries as $item) {
                    $ref = $item->getAttribute('ref');
                    $threads[$item->getAttribute('id')] = $ref;
                    if ($ref !== '') $threadCells[$ref] = true;
                }
                foreach ($entries as $item) {
                    $parent = $item->getAttribute('parentId');
                    $ref = $item->getAttribute('ref');
                    $this->append(array('kind' => $parent === '' ? 'comment' : 'reply', 'sheet' => $name,
                        'cell' => $ref !== '' ? $ref : ($threads[$parent] ?? ''), 'id' => $item->getAttribute('id'),
                        'replyTo' => $parent, 'author' => $people[$item->getAttribute('personId')] ?? '',
                        'date' => $item->getAttribute('dT'), 'resolved' => self::resolved($item),
                        'text' => $item->getElementsByTagNameNS('*', 'text')->item(0)->textContent ?? ''));
                }
            }
            foreach ($links['comments'] ?? array() as $file) {
                $root = $this->xml($file, 'comments');
                $authors = array();
                foreach ($root->getElementsByTagNameNS('*', 'author') as $author) {
                    $authors[] = $author->textContent ?? '';
                }
                foreach ($root->getElementsByTagNameNS('*', 'comment') as $note) {
                    $ref = $note->getAttribute('ref');
                    $author = $authors[$note->getAttribute('authorId')] ?? '';
                    $text = '';
                    foreach ($note->getElementsByTagNameNS('*', 't') as $run) $text .= $run->textContent ?? '';
                    // Excel записва и копие на разговора за съвместимост със стари редактори.
                    if (isset($threadCells[$ref]) && (strpos($author, 'tc=') === 0 || strpos($text, '[Threaded comment]') === 0)) continue;
                    $this->append(array('kind' => 'note', 'sheet' => $name, 'cell' => $ref, 'author' => $author, 'text' => $text));
                }
            }
        }
    }


    /** В Word отговорът сочи последния абзац на родителския коментар. */
    private function word($part)
    {
        $rels = $this->links($part, array('comments', 'commentsExtended'));
        $body = $this->xml($part, 'document');
        if (empty($rels['comments'])) return;

        $positions = array();
        self::wordText($body, $positions);
        unset($body);
        $extended = array();
        foreach ($rels['commentsExtended'] ?? array() as $path) {
            $root = $this->xml($path, 'commentsEx');
            $ns = $root->namespaceURI ?? '';
            foreach ($root->getElementsByTagNameNS($ns, 'commentEx') as $item) {
                $extended[$item->getAttributeNS($ns, 'paraId')] = array(
                    'parent' => $item->getAttributeNS($ns, 'paraIdParent'), 'resolved' => self::resolved($item, $ns));
            }
        }
        foreach ($rels['comments'] as $path) {
            $root = $this->xml($path, 'comments');
            $ns = $root->namespaceURI ?? '';
            $comments = $root->getElementsByTagNameNS($ns, 'comment');
            $ids = $info = array();
            foreach ($comments as $comment) {
                $id = $comment->getAttributeNS($ns, 'id');
                $paras = $comment->getElementsByTagNameNS($ns, 'p');
                $last = $paras->item(($paras->length ?? 0) - 1);
                $paraId = $last ? $last->getAttributeNS(self::WORD14, 'paraId') : '';
                if ($paraId === '') continue;
                $ids[$paraId] = $id;
                $info[$id] = $extended[$paraId] ?? array();
            }
            foreach ($comments as $comment) {
                $id = $comment->getAttributeNS($ns, 'id');
                $parent = $ids[$info[$id]['parent'] ?? ''] ?? '';
                $position = ($positions[$id] ?? array()) + ($positions[$parent] ?? array());
                $this->append(array('kind' => $parent === '' ? 'comment' : 'reply', 'id' => $id,
                    'replyTo' => $parent, 'author' => $comment->getAttributeNS($ns, 'author'),
                    'date' => $comment->getAttributeNS($ns, 'date'), 'resolved' => $info[$id]['resolved'] ?? null,
                    'text' => self::wordText($comment)) + $position);
            }
        }
    }


    private static function resolved($item, $ns = null)
    {
        $done = $item->getAttributeNS($ns, 'done');

        return $done === '' ? null : in_array($done, array('1', 'true', 'on'), true);
    }


    /** Диапазоните може да се застъпват или да обхващат няколко абзаца. */
    private static function wordText($root, &$positions = null)
    {
        $xpath = new DOMXPath($root->ownerDocument ?? null);
        $xpath->registerNamespace('w', $root->namespaceURI ?? '');
        $query = './/w:p | .//w:t | .//w:br | .//w:cr | .//w:tab';
        if (isset($positions)) $query .= ' | .//w:commentRangeStart | .//w:commentRangeEnd | .//w:commentReference';
        $text = '';
        $paragraph = 0;
        $starts = array();
        foreach ($xpath->query($query, $root) as $node) {
            $tag = $node->localName ?? '';
            if ($tag === 'p') {
                if (++$paragraph > 1) $text .= "\n";
            } elseif ($tag === 't') {
                $text .= $node->textContent ?? '';
            } elseif (in_array($tag, array('tab', 'br', 'cr'), true)) {
                $text .= $tag === 'tab' ? "\t" : "\n";
            } else {
                $id = $node->getAttributeNS($root->namespaceURI ?? '', 'id');
                if ($tag === 'commentRangeStart') {
                    $starts[$id] = strlen($text);
                    $positions[$id] = array('paragraph' => max(1, $paragraph));
                } elseif ($tag === 'commentRangeEnd' && isset($starts[$id])) {
                    $length = strlen($text) - $starts[$id];
                    $quote = mb_strcut($text, $starts[$id], min(1024, $length), 'UTF-8');
                    $positions[$id]['quote'] = $quote;
                    if ($length > strlen($quote)) $positions[$id]['quoteTruncated'] = true;
                    unset($starts[$id]);
                } elseif (!isset($positions[$id])) {
                    $positions[$id] = array('paragraph' => max(1, $paragraph));
                }
                if (count($positions) > self::MAX_COMMENTS) throw new UnexpectedValueException('Word exceeds 10000 comment locations.');
            }
        }

        return $text;
    }
}
