<?php


/**
 * Редакция на вградените коментари върху временно копие на проверената версия
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_OfficeCommentWriter extends aida_utility_OfficeComments
{
    /** Най-големият файл за редакция */
    const MAX_FILE_BYTES = 8388608;

    const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    const WORD = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    const WORD15 = 'http://schemas.microsoft.com/office/word/2012/wordml';
    const EXCEL = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    const THREADED = 'http://schemas.microsoft.com/office/spreadsheetml/2018/threadedcomments';
    const EXCEL_REL = 'http://schemas.microsoft.com/office/2017/10/relationships/';
    const VML = 'urn:schemas-microsoft-com:vml';
    const VML_X = 'urn:schemas-microsoft-com:office:excel';
    const WORD_TYPE = 'application/vnd.openxmlformats-officedocument.wordprocessingml.';

    private $changed = array();
    private $author;
    private $date;
    private $convertedNote = false;


    /**
     * Записва един коментар или отговор като нова версия на файла
     *
     * @param array $params fh, commentRevision, text и replyTo, sheet, cell, quote, paragraph
     *
     * @return array written, commentId, author, convertedNote, replyTo, fileHandle или error, stage, reason и conflict
     */
    public static function add($params)
    {
        $stage = 'setup';
        // Етапът казва докъде е стигнала проверката; при отказ нищо не е записано
        $fail = function ($message) use (&$stage) {
            $reasons = array('setup' => 'not_available', 'access' => 'no_access', 'revision' => 'stale_document', 'save' => 'busy');

            return array('error' => $message, 'stage' => $stage) + (isset($reasons[$stage]) ? array('reason' => $reasons[$stage]) : array());
        };
        if (!self::isActive()
            || !method_exists('fileman_Files', 'saveDraftVersion') || !class_exists('ZipArchive') || !class_exists('DOMDocument')) {
            return $fail('Embedded comment editing is unavailable. It requires Euro-Office, file version support, PHP ZIP and DOM.');
        }

        $stage = 'validation';
        $fh = $params['fh'] ?? null;
        if (!is_string($fh) || !preg_match('/^[a-zA-Z0-9]+$/D', $fh)) {
            return $fail('Use the current file handle. Numbered versions are read-only.');
        }
        foreach (array('sheet', 'cell', 'quote', 'replyTo') as $key) {
            if (isset($params[$key]) && (!is_string($params[$key]) || $params[$key] === '')) return $fail("Use a nonempty string or null for {$key}.");
        }
        $text = aida_utility_GeneratedText::normalize($params['text'] ?? null);
        if (!is_string($text) || trim($text) === '' || mb_strlen($text) > 2000
            || !preg_match('/^[\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+$/uD', $text)) {
            return $fail('Use 1 to 2000 valid XML text characters for the comment.');
        }
        $params['text'] = str_replace(array("\r\n", "\r"), "\n", $text);

        $stage = 'access';
        if (core_Users::getCurrent() <= 0 || !core_Users::isPowerUser() || !($file = aida_utility_FileInfo::fetchReadable($fh))) {
            return $fail('File not found or inaccessible to Aida.');
        }
        if ($fh !== ($file->fileHnd ?? '') || !empty($file->_version) || ($file->state ?? '') === 'rejected' || empty($file->dataId)
            || !fileman_Files::haveRightFor('single', $file) || !fileman_Files::haveRightFor('download', $file)
            || !fileman_Files::haveRightFor('editfile', $file) || empty($file->bucketId) || !fileman_Buckets::canAddFileToBucket($file->bucketId ?? null)) {
            return $fail('No permission to edit this file.');
        }
        $ext = strtolower(fileman_Files::getExt($file->name ?? '') ?? '');
        if (!in_array($ext, array('docx', 'xlsx'), true)) return $fail('Only saved DOCX and XLSX files support comment editing.');
        $stage = 'revision';
        if (!aida_utility_ShortCode::matches(self::revision($file), $params['commentRevision'] ?? null)) {
            return $fail('Missing or changed commentRevision. Read the current file with format=comments and verify the target again.');
        }
        if (fileman_Files::isBeingEdited($fh)) return $fail('An editor is open. Wait for it to close and read the saved file again.');

        $stage = 'prepare';
        $dataId = (int) ($file->dataId ?? 0);
        $path = fileman_Data::fetch($dataId)->path ?? '';
        if (!is_file($path) || !is_readable($path)) return $fail('The saved file data is unavailable.');
        $author = 'Aida (' . (core_Users::getCurrent('names') ?: core_Users::getNick(core_Users::getCurrent())) . ')';
        try {
            $edit = self::update($path, $ext, $params, $author);
        } catch (UnexpectedValueException $e) {
            return $fail($e->getMessage());
        }

        $stage = 'save';
        if (!self::isActive()) return $fail('Euro-Office is no longer active.');
        $conflict = null;
        $saved = fileman_Files::saveDraftVersion($fh, $edit['bytes'], $dataId, $conflict);
        if (!$saved) {
            $why = array('editing' => 'An editor opened.', 'changed' => 'The file changed.');
            return $fail(($why[$conflict] ?? 'File locked.') . ' Read the current file again before editing.') + array('conflict' => $conflict ?: 'locked');
        }

        return array('written' => true, 'commentId' => $edit['id'], 'author' => $author,
            'convertedNote' => $edit['convertedNote'], 'replyTo' => $edit['replyTo'], 'fileHandle' => $fh);
    }


    /** Връщаме байтовете само след повторно прочитане на коментара от затворения архив. */
    public static function update($path, $ext, $params, $author)
    {
        if (filesize($path) > self::MAX_FILE_BYTES) throw new UnexpectedValueException('The file exceeds the 8 MB editing limit.');
        $word = $ext === 'docx';
        $before = self::readPackage($path, $word);
        if (!isset($before['commentCount'])) throw new UnexpectedValueException($before['contentMessage'] ?? 'Cannot read the existing comments.');

        $tmp = tempnam(sys_get_temp_dir(), 'comment');
        if (!$tmp) throw new UnexpectedValueException('Cannot create a temporary Office copy.');
        $writer = new self();
        $writer->author = $author;
        $writer->date = gmdate('Y-m-d\TH:i:s\Z');
        $writer->zip = new ZipArchive();
        $previous = libxml_use_internal_errors(true);
        try {
            if (!copy($path, $tmp) || $writer->zip->open($tmp) !== true) throw new UnexpectedValueException('Cannot open a temporary Office copy.');
            try {
                $writer->checkPackage();
                $main = $writer->mainPart();
                list($id, $parent) = $word ? $writer->addWord($main, $params) : $writer->addExcel($main, $params);
                foreach ($writer->changed as $part => $root) {
                    $doc = $root->ownerDocument ?? null;
                    $xml = $doc ? $doc->saveXML() : false;
                    if (!$xml || strlen($xml) > self::MAX_XML_BYTES || !$writer->zip->addFromString($part, $xml)) {
                        throw new UnexpectedValueException('Failed to write the updated Office XML within the 16 MB limit.');
                    }
                }
            } finally {
                $closed = $writer->zip->close();
            }
            if (!$closed) throw new UnexpectedValueException('Failed to finalize the updated Office package.');
            $after = self::readPackage($tmp, $word);
            if (($after['commentCount'] ?? 0) !== $before['commentCount'] + 1) {
                throw new UnexpectedValueException($after['contentMessage'] ?? 'The updated comment count could not be verified.');
            }
            foreach (explode("\n", $after['content']) as $line) {
                $row = json_decode($line, true);
                if (($row['id'] ?? null) !== $id || ($row['replyTo'] ?? null) !== $parent || ($row['text'] ?? null) !== $params['text']) continue;
                if ($word && $parent === null && mb_strcut($params['quote'], 0, 1024, 'UTF-8') !== ($row['quote'] ?? null)) continue;
                if (!$word && (($row['sheet'] ?? null) !== $params['sheet']
                    || aida_utility_Cells::parseCell($row['cell'] ?? '') !== aida_utility_Cells::parseCell($params['cell']))) continue;
                $bytes = file_get_contents($tmp);
                if ($bytes === false) break;

                return array('bytes' => $bytes, 'id' => $id, 'replyTo' => $parent, 'convertedNote' => $writer->convertedNote);
            }
            throw new UnexpectedValueException('Cannot verify the saved comment and its target.');
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            unlink($tmp);
        }
    }


    private function checkPackage()
    {
        $names = array();
        for ($i = 0; $i < ($this->zip->numFiles ?? 0); $i++) {
            $name = strtolower((string) $this->zip->getNameIndex($i));
            if (isset($names[$name]) || preg_match('~^_xmlsignatures/|/vbaproject\.bin$~', $name)) {
                throw new UnexpectedValueException('Signed, macro-enabled or ambiguous Office packages cannot be edited.');
            }
            $names[$name] = true;
        }
    }


    /** DOM създава текстовите възли отделно, за да запази и буквалните & и <. */
    private static function node($parent, $ns, $tag, $attrs = array(), $text = null)
    {
        $doc = $parent->ownerDocument ?? $parent;
        $node = $ns ? $doc->createElementNS($ns, $tag) : $doc->createElement($tag);
        $last = $parent->lastChild ?? null;
        while ($last && !($last instanceof DOMElement)) $last = $last->previousSibling ?? null;
        if (($last->localName ?? '') === 'extLst') $parent->insertBefore($node, $last);
        else $parent->appendChild($node);
        foreach ($attrs as $key => $value) {
            if (strpos($key, ':') !== false) $node->setAttributeNS($ns, $key, $value);
            else $node->setAttribute($key, $value);
        }
        if ($text !== null) $node->appendChild($doc->createTextNode($text));

        return $node;
    }


    /** Съществуващата част се намира по връзката, включително при нестандартно име. */
    private function part($owner, $paths, $type, $path, $contentType, $ns, $tag, &$rid = null)
    {
        $local = substr(strrchr(':' . $tag, ':'), 1);
        if ($paths) {
            if (count($paths) !== 1) throw new UnexpectedValueException("Ambiguous Office part ($local).");
            $rid = key($paths);
            $path = reset($paths);
            $root = $this->xml($path, $local);
            if ($ns && ($root->namespaceURI ?? '') !== $ns) throw new UnexpectedValueException("Unsupported Office namespace ($local).");

            return $this->changed[$path] = $root;
        }

        $i = 1;
        if (strpos($path, '#') !== false) {
            while ($this->zip->locateName(str_replace('#', $i, $path)) !== false) $i++;
            $path = str_replace('#', $i, $path);
        }
        if ($this->zip->locateName($path) !== false) throw new UnexpectedValueException("Unlinked Office part ($local).");
        $relsPath = self::relsPath($owner);
        $rels = $this->changed[$relsPath] ?? null;
        if (!$rels) {
            $rels = $this->zip->locateName($relsPath) !== false ? $this->xml($relsPath, 'Relationships')
                : self::node(new DOMDocument('1.0', 'UTF-8'), 'http://schemas.openxmlformats.org/package/2006/relationships', 'Relationships');
            $this->changed[$relsPath] = $rels;
        }
        $rid = 'rId' . bin2hex(random_bytes(6));
        self::node($rels, $rels->namespaceURI ?? '', 'Relationship', array('Id' => $rid, 'Type' => $type, 'Target' => '/' . $path));
        $types = $this->changed['[Content_Types].xml'] ?? $this->xml('[Content_Types].xml', 'Types');
        $this->changed['[Content_Types].xml'] = $types;
        self::node($types, $types->namespaceURI ?? '', 'Override', array('PartName' => '/' . $path, 'ContentType' => $contentType));

        return $this->changed[$path] = self::node(new DOMDocument('1.0', 'UTF-8'), $ns, $tag);
    }


    private function addWord($main, $params)
    {
        $parent = $params['replyTo'] ?? null;
        if (isset($params['sheet']) || isset($params['cell']) || ($parent !== null && (isset($params['quote']) || isset($params['paragraph'])))) {
            throw new UnexpectedValueException('For Word use either quote and optional paragraph, or replyTo alone.');
        }
        $rels = $this->links($main, array('comments', 'commentsExtended', 'settings'));
        foreach ($rels['settings'] ?? array() as $path) {
            $settings = $this->xml($path, 'settings');
            foreach ($settings->getElementsByTagNameNS('*', 'documentProtection') as $protection) {
                // Без w:enforcement ограниченията не са включени. Euro-Office записва и празен w:documentProtection.
                if (($protection->namespaceURI ?? '') === self::WORD && !$protection->hasAttributeNS(self::WORD, 'enforcement')
                    && !$protection->hasAttribute('enforcement')) continue;
                if (!in_array($protection->getAttributeNS(self::WORD, 'enforcement'), array('0', 'false', 'off'), true)) {
                    throw new UnexpectedValueException('Protected Word document. Use the editor.');
                }
            }
        }
        $body = $this->xml($main, 'document');
        if (($body->namespaceURI ?? '') !== self::WORD) throw new UnexpectedValueException('Unsupported Word document namespace.');
        $this->changed[$main] = $body;
        $comments = $this->part($main, $rels['comments'] ?? array(), self::REL . '/comments',
            'word/comments.xml', self::WORD_TYPE . 'comments+xml', self::WORD, 'w:comments');
        $next = 0;
        $target = null;
        foreach ($comments->getElementsByTagNameNS(self::WORD, 'comment') as $comment) {
            $key = $comment->getAttributeNS(self::WORD, 'id');
            $next = max($next, (int) $key + 1);
            if ($parent === $key) {
                if ($target) throw new UnexpectedValueException('Duplicate Word comment id.');
                $target = $comment;
            }
        }
        $id = (string) $next;
        if ($parent !== null && !$target) throw new UnexpectedValueException('Word replyTo was not found. Read the current comments again.');
        $this->anchorWord($body, $params, $id);
        $new = self::node($comments, self::WORD, 'w:comment', array('w:id' => $id, 'w:author' => $this->author, 'w:date' => $this->date, 'w:initials' => 'AI'));
        foreach (explode("\n", $params['text']) as $line) {
            $p = self::node($new, self::WORD, 'w:p');
            $run = self::node($p, self::WORD, 'w:r');
            self::wordRunText($run, $line);
        }
        if ($parent !== null || !empty($rels['commentsExtended'])) {
            $mc = 'http://schemas.openxmlformats.org/markup-compatibility/2006';
            $ignore = $comments->getAttributeNS($mc, 'Ignorable');
            if (!in_array('w14', preg_split('/\s+/', $ignore), true)) {
                $comments->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:w14', self::WORD14);
                $comments->setAttributeNS($mc, 'mc:Ignorable', trim($ignore . ' w14'));
            }
            $extra = $this->part($main, $rels['commentsExtended'] ?? array(), 'http://schemas.microsoft.com/office/2011/relationships/commentsExtended',
                'word/commentsExtended.xml', self::WORD_TYPE . 'commentsExtended+xml', self::WORD15, 'w15:commentsEx');
            $attrs = array('w15:paraId' => self::paraId($new), 'w15:done' => '0');
            if ($target) {
                $parentId = self::paraId($target);
                $found = false;
                foreach ($extra->getElementsByTagNameNS(self::WORD15, 'commentEx') as $item) {
                    if ($item->getAttributeNS(self::WORD15, 'paraId') !== $parentId) continue;
                    if ($item->getAttributeNS(self::WORD15, 'paraIdParent') !== '') throw new UnexpectedValueException('Use the top-level Word comment id for replyTo.');
                    $found = true;
                }
                if (!$found) self::node($extra, self::WORD15, 'w15:commentEx', array('w15:paraId' => $parentId));
                $attrs['w15:paraIdParent'] = $parentId;
            }
            self::node($extra, self::WORD15, 'w15:commentEx', $attrs);
        }

        return array($id, $parent);
    }


    private static function paraId($comment)
    {
        $paragraphs = $comment->getElementsByTagNameNS(self::WORD, 'p');
        $last = $paragraphs->item(($paragraphs->length ?? 0) - 1);
        if (!$last) throw new UnexpectedValueException('Cannot attach a Word reply without a parent paragraph.');
        $id = $last->getAttributeNS(self::WORD14, 'paraId');
        if ($id === '') {
            $id = sprintf('%08X', random_int(1, 0x7fffffff));
            $last->setAttributeNS(self::WORD14, 'w14:paraId', $id);
        }

        return $id;
    }


    private static function wordRunText($run, $text)
    {
        $t = self::node($run, self::WORD, 'w:t', array(), $text);
        $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
    }


    /** Отговорът споделя маркировката на родителя. Новият коментар изисква точно едно съвпадение. */
    private function anchorWord($body, $params, $id)
    {
        $parent = $params['replyTo'] ?? null;
        if ($parent !== null) {
            $markers = array();
            foreach (array('commentRangeStart', 'commentRangeEnd', 'commentReference') as $tag) {
                foreach ($body->getElementsByTagNameNS(self::WORD, $tag) as $marker) {
                    if ($marker->getAttributeNS(self::WORD, 'id') !== $parent) continue;
                    if (isset($markers[$tag])) throw new UnexpectedValueException('Ambiguous parent comment location.');
                    $markers[$tag] = $marker;
                }
            }
            if (!isset($markers['commentReference'])) throw new UnexpectedValueException('Missing parent comment location in the Word document.');
            foreach ($markers as $tag => $marker) {
                $container = $marker->parentNode ?? null;
                if ($tag === 'commentReference') {
                    $p = $container->parentNode ?? null;
                    if (!$p || ($container->localName ?? '') !== 'r') throw new UnexpectedValueException('Unsupported Word comment reference.');
                    $next = $container->nextSibling ?? null;
                    $run = self::node($p, self::WORD, 'w:r');
                    self::node($run, self::WORD, 'w:commentReference', array('w:id' => $id));
                    if ($next) $p->insertBefore($run, $next);
                    continue;
                }
                $copy = $marker->cloneNode(false);
                $copy->setAttributeNS(self::WORD, 'w:id', $id);
                $container->insertBefore($copy, $tag === 'commentRangeEnd' ? $marker : ($marker->nextSibling ?? null));
            }

            return;
        }

        $quote = $params['quote'] ?? '';
        $number = $params['paragraph'] ?? null;
        if (trim($quote) === '' || ($number !== null && (!is_int($number) || $number < 1))) {
            throw new UnexpectedValueException('Supply an exact nonempty Word quote and optionally a positive paragraph number.');
        }
        $xpath = new DOMXPath($body->ownerDocument ?? null);
        $xpath->registerNamespace('w', self::WORD);
        $match = null;
        $index = 0;
        foreach ($xpath->query('.//w:p', $body) as $p) {
            $index++;
            if ($number !== null && $index !== $number) continue;
            $text = '';
            $pieces = array();
            foreach ($xpath->query('.//w:t | .//w:br | .//w:cr | .//w:tab', $p) as $piece) {
                $tag = $piece->localName ?? '';
                $part = $tag === 't' ? ($piece->textContent ?? '') : ($tag === 'tab' ? "\t" : "\n");
                if ($part === '') continue;
                $pieces[] = array($piece, strlen($text), strlen($text) + strlen($part));
                $text .= $part;
            }
            $pos = strpos($text, $quote);
            if ($pos === false) continue;
            if ($match || strpos($text, $quote, $pos + 1) !== false) throw new UnexpectedValueException('Ambiguous Word quote. Supply more text or the paragraph number.');
            $match = array($p, $pieces, $pos);
        }
        if (!$match) throw new UnexpectedValueException('Word quote not found in one paragraph. Check exact spelling and paragraph.');
        list($p, $pieces, $pos) = $match;
        $end = $pos + strlen($quote);
        $first = $last = null;
        foreach ($pieces as list($piece, $from, $to)) {
            if ($pos < $to && $end > $from && ($piece->parentNode->parentNode ?? null) !== $p) {
                throw new UnexpectedValueException('Choose plain text outside fields, tracked revisions or links for the Word quote.');
            }
            if ($pos >= $from && $pos < $to) $first = array($piece, $pos - $from);
            if ($end > $from && $end <= $to) $last = array($piece, $end - $from);
        }
        if (!$first || !$last) throw new UnexpectedValueException('Cannot locate the selected Word text.');
        // Първо краят, за да остане началото валидно и в един и същ текстов възел.
        $after = self::splitWordRun($p, $last);
        $endNode = self::node($p, self::WORD, 'w:commentRangeEnd', array('w:id' => $id));
        $p->insertBefore($endNode, $after);
        $ref = self::node($p, self::WORD, 'w:r');
        self::node($ref, self::WORD, 'w:commentReference', array('w:id' => $id));
        $p->insertBefore($ref, $after);
        $before = self::splitWordRun($p, $first);
        $p->insertBefore(self::node($p, self::WORD, 'w:commentRangeStart', array('w:id' => $id)), $before);
    }


    /** Разделяме само граничните фрагменти и пренасяме техните стилове в двете половини. */
    private static function splitWordRun($p, $boundary)
    {
        list($t, $offset) = $boundary;
        $run = $t->parentNode ?? null;
        if (($t->localName ?? '') !== 't' || ($run->localName ?? '') !== 'r' || ($run->parentNode ?? null) !== $p) {
            throw new UnexpectedValueException('Choose plain text outside fields, tracked revisions or links for the Word quote.');
        }
        $text = $t->textContent ?? '';
        $previous = $t->previousSibling ?? null;
        if (!$offset && (!$previous || ($previous->localName ?? '') === 'rPr')) return $run;
        if ($offset === strlen($text) && !isset($t->nextSibling)) return $run->nextSibling ?? null;
        $right = $run->cloneNode(false);
        $props = $run->getElementsByTagNameNS(self::WORD, 'rPr')->item(0);
        if ($props) $right->appendChild($props->cloneNode(true));
        $next = $t->nextSibling ?? null;
        if (!$offset) {
            $right->appendChild($t);
        } elseif ($offset < strlen($text)) {
            $t->textContent = substr($text, 0, $offset);
            $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            self::wordRunText($right, substr($text, $offset));
        }
        while ($next) {
            $move = $next;
            $next = $next->nextSibling ?? null;
            $right->appendChild($move);
        }
        $p->insertBefore($right, $run->nextSibling ?? null);

        return $right;
    }


    private function addExcel($main, $params)
    {
        $sheet = $params['sheet'] ?? '';
        $pos = aida_utility_Cells::parseCell($params['cell'] ?? '');
        if ($sheet === '' || !$pos || isset($params['quote']) || isset($params['paragraph'])) {
            throw new UnexpectedValueException('Supply the exact Excel sheet and one valid cell, without Word parameters.');
        }
        $cell = aida_utility_Cells::indexToCol($pos[0]) . $pos[1];
        $book = $this->xml($main, 'workbook');
        $rels = $this->links($main, array('worksheet', 'person'));
        $path = null;
        foreach ($book->getElementsByTagNameNS(self::EXCEL, 'sheet') as $entry) {
            if ($entry->getAttribute('name') === $sheet) $path = $rels['worksheet'][$entry->getAttributeNS(self::REL, 'id')] ?? null;
        }
        if (!$path) throw new UnexpectedValueException('No matching editable Excel worksheet. Check the exact sheet name.');
        $ws = $this->xml($path, 'worksheet');
        if ($ws->getElementsByTagNameNS(self::EXCEL, 'sheetProtection')->item(0)) throw new UnexpectedValueException('Protected Excel sheet. Use the editor.');
        $links = $this->links($path, array('threadedComment', 'comments', 'vmlDrawing'));
        $threads = $this->part($path, $links['threadedComment'] ?? array(), self::EXCEL_REL . 'threadedComment',
            'xl/threadedComments/threadedComment#.xml', 'application/vnd.ms-excel.threadedcomments+xml', self::THREADED, 'ThreadedComments');
        $people = $this->part($main, $rels['person'] ?? array(), self::EXCEL_REL . 'person',
            'xl/persons/person.xml', 'application/vnd.ms-excel.person+xml', self::THREADED, 'personList');
        $notes = $this->part($path, $links['comments'] ?? array(), self::REL . '/comments',
            'xl/comments#.xml', 'application/vnd.openxmlformats-officedocument.spreadsheetml.comments+xml', self::EXCEL, 'comments');
        $authors = $notes->getElementsByTagNameNS(self::EXCEL, 'authors')->item(0) ?: self::node($notes, self::EXCEL, 'authors');
        $list = $notes->getElementsByTagNameNS(self::EXCEL, 'commentList')->item(0) ?: self::node($notes, self::EXCEL, 'commentList');
        $note = null;
        foreach ($list->getElementsByTagNameNS(self::EXCEL, 'comment') as $item) {
            if ($item->getAttribute('ref') === $cell) $note = $item;
        }
        $root = null;
        foreach ($threads->getElementsByTagNameNS(self::THREADED, 'threadedComment') as $item) {
            if ($item->getAttribute('ref') === $cell && !$item->hasAttribute('parentId')) {
                if ($root !== null) throw new UnexpectedValueException('Multiple Excel threads on this cell.');
                $root = $item->getAttribute('id');
            }
        }
        $parent = $params['replyTo'] ?? null;
        if ($parent === null && ($root !== null || $note)) throw new UnexpectedValueException('This cell already has a comment or note. Read it and use replyTo.');
        if ($parent === 'note' && $note && $root === null) {
            $author = $authors->getElementsByTagNameNS(self::EXCEL, 'author')->item((int) $note->getAttribute('authorId'));
            $original = '';
            foreach ($note->getElementsByTagNameNS(self::EXCEL, 't') as $run) $original .= $run->textContent ?? '';
            $parent = self::excelEntry($threads, $people, $cell, $author->textContent ?? '', $original);
            $this->convertedNote = true;
        } elseif ($parent !== $root) {
            throw new UnexpectedValueException('Excel replyTo must match the top-level comment on this sheet and cell, or "note" for a classic note.');
        }
        $id = self::excelEntry($threads, $people, $cell, $this->author, $params['text'], $parent, $this->date);

        // Старите редактори показват разговора чрез текстово копие и VML маркер на клетката.
        $names = array();
        foreach ($people->getElementsByTagNameNS(self::THREADED, 'person') as $person) {
            $names[$person->getAttribute('id')] = $person->getAttribute('displayName');
        }
        $threadId = $parent ?? $id;
        $lines = array('[Threaded comment]');
        foreach ($threads->getElementsByTagNameNS(self::THREADED, 'threadedComment') as $item) {
            if ($item->getAttribute('id') !== $threadId && $item->getAttribute('parentId') !== $threadId) continue;
            $name = $names[$item->getAttribute('personId')] ?? '';
            $lines[] = $name . ': ' . ($item->getElementsByTagNameNS(self::THREADED, 'text')->item(0)->textContent ?? '');
        }
        $fallback = implode("\n\n", $lines);
        if (mb_strlen($fallback) > 32767) throw new UnexpectedValueException('The Excel thread exceeds the compatibility note limit.');
        $authorId = self::indexAuthor($authors, 'tc=' . $threadId);
        if (!$note) $note = self::node($list, self::EXCEL, 'comment', array('ref' => $cell));
        $note->setAttribute('authorId', (string) $authorId);
        $old = $note->getElementsByTagNameNS(self::EXCEL, 'text')->item(0);
        $text = self::node($note, self::EXCEL, 'text');
        if ($old) $note->replaceChild($text, $old);
        self::node($text, self::EXCEL, 't', array(), $fallback);
        $this->excelMarker($ws, $path, $links['vmlDrawing'] ?? array(), $pos);

        return array($id, $parent);
    }


    private static function indexAuthor($authors, $name)
    {
        $index = 0;
        foreach ($authors->getElementsByTagNameNS(self::EXCEL, 'author') as $author) {
            if (($author->textContent ?? '') === $name) return $index;
            $index++;
        }
        self::node($authors, self::EXCEL, 'author', array(), $name);

        return $index;
    }


    private static function guid()
    {
        $h = strtoupper(bin2hex(random_bytes(16)));

        return sprintf('{%s-%s-4%s-%X%s-%s}', substr($h, 0, 8), substr($h, 8, 4), substr($h, 13, 3),
            random_int(8, 11), substr($h, 17, 3), substr($h, 20));
    }


    private static function excelEntry($threads, $people, $cell, $author, $text, $parent = null, $date = null)
    {
        $personId = null;
        foreach ($people->getElementsByTagNameNS(self::THREADED, 'person') as $person) {
            if ($person->getAttribute('displayName') === $author && !$person->hasAttribute('userId')) {
                $personId = $person->getAttribute('id');
                break;
            }
        }
        if (!$personId) {
            $personId = self::guid();
            self::node($people, self::THREADED, 'person', array('id' => $personId, 'displayName' => $author));
        }
        $attrs = array('ref' => $cell, 'id' => self::guid(), 'personId' => $personId);
        if ($parent !== null) $attrs['parentId'] = $parent;
        if ($date !== null) $attrs['dT'] = $date;
        $item = self::node($threads, self::THREADED, 'threadedComment', $attrs);
        self::node($item, self::THREADED, 'text', array(), $text);

        return $attrs['id'];
    }


    /** Запазваме съществуващите маркери и останалите обекти в чертежа на листа. */
    private function excelMarker($ws, $path, $paths, $pos)
    {
        $legacy = $ws->getElementsByTagNameNS(self::EXCEL, 'legacyDrawing')->item(0);
        if ($legacy) {
            $rid = $legacy->getAttributeNS(self::REL, 'id');
            if (empty($paths[$rid])) throw new UnexpectedValueException('Missing Excel note drawing.');
            $paths = array($rid => $paths[$rid]);
        } else {
            $paths = array();
        }
        $drawing = $this->part($path, $paths, self::REL . '/vmlDrawing', 'xl/drawings/vmlDrawing#.vml',
            'application/vnd.openxmlformats-officedocument.vmlDrawing', null, 'xml', $rid);
        if (!$legacy) {
            $this->changed[$path] = $ws;
            $legacy = self::node($ws, self::EXCEL, 'legacyDrawing');
            $legacy->setAttributeNS(self::REL, 'r:id', $rid);
            foreach ($ws->childNodes ?? array() as $item) {
                if (in_array($item->localName ?? '', array('legacyDrawingHF', 'picture', 'oleObjects', 'controls', 'webPublishItems', 'tableParts', 'extLst'), true)) {
                    $ws->insertBefore($legacy, $item);
                    break;
                }
            }
        }
        $col = $pos[0] - 1;
        $row = $pos[1] - 1;
        foreach ($drawing->getElementsByTagNameNS(self::VML_X, 'ClientData') as $data) {
            if ($data->getAttribute('ObjectType') === 'Note'
                && ($data->getElementsByTagNameNS(self::VML_X, 'Row')->item(0)->textContent ?? '') === (string) $row
                && ($data->getElementsByTagNameNS(self::VML_X, 'Column')->item(0)->textContent ?? '') === (string) $col) {
                unset($this->changed[$paths[$rid]]);

                return;
            }
        }
        $shapeType = null;
        foreach ($drawing->getElementsByTagNameNS(self::VML, 'shapetype') as $type) {
            if ($type->getAttribute('id') === '_x0000_t202') $shapeType = $type;
        }
        if (!$shapeType) {
            $shapeType = self::node($drawing, self::VML, 'v:shapetype', array('id' => '_x0000_t202', 'coordsize' => '21600,21600', 'path' => 'm,l,21600r21600,l21600,xe'));
            $shapeType->setAttributeNS('urn:schemas-microsoft-com:office:office', 'o:spt', '202');
        }
        $shapeId = 1025;
        foreach ($drawing->getElementsByTagNameNS(self::VML, 'shape') as $shape) {
            if (preg_match('/^_x0000_s(\d+)$/D', $shape->getAttribute('id'), $parts)) $shapeId = max($shapeId, 1 + (int) $parts[1]);
        }
        $shape = self::node($drawing, self::VML, 'v:shape', array('id' => '_x0000_s' . $shapeId,
            'type' => '#_x0000_t202', 'style' => 'position:absolute;width:144pt;height:78pt;visibility:hidden', 'fillcolor' => '#ffffe1'));
        $data = self::node($shape, self::VML_X, 'x:ClientData', array('ObjectType' => 'Note'));
        self::node($data, self::VML_X, 'x:MoveWithCells');
        self::node($data, self::VML_X, 'x:SizeWithCells');
        self::node($data, self::VML_X, 'x:Row', array(), (string) $row);
        self::node($data, self::VML_X, 'x:Column', array(), (string) $col);
    }
}
