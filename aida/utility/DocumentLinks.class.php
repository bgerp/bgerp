<?php


/**
 * Връзките на документ (doc_Linked), които текущият потребител може да види.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DocumentLinks
{
    const PAGE_SIZE = 50;
    const SCAN_LIMIT = 200;
    const PREVIEW_SIZE = 20;
    const PREVIEW_CHARS = 2000;
    // An empty list was read as "no attachments" although the text has [file] markers (session 12598).
    protected static function getPreviewTitle()
    {
        return 'Links made with ' . aida_Commands::name('documents.link') . ' (files in the document text are not listed here):';
    }


    public static function read($params)
    {
        $params = (array) $params;
        $afterId = $params['afterId'] ?? 0;
        if (!is_int($afterId) || $afterId < 0) return self::error('invalid_cursor', 'afterId must be a non-negative integer returned by this tool.');
        if (core_Users::getCurrent() <= 0 || !doc_Linked::haveRightFor('viewlist')) return self::error('no_access', 'The user may not view document links.');
        $source = self::resolveDocument($params['docHandle'] ?? null);
        if (isset($source['error'])) return $source;

        try {
            return self::collect($source, $afterId, self::PAGE_SIZE);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);

            return self::error('read_failed', 'The link list could not be read. Its contents are unknown; retry reading later.');
        }
    }


    /** Called after the body cache, and by the native LLM export hook. */
    public static function section($mvc, $id)
    {
        try {
            if (core_Users::getCurrent() <= 0 || !doc_Linked::haveRightFor('viewlist')) return '';
            $rec = $mvc->fetch($id, '*', false);
            if (empty($rec->containerId) || !$mvc->haveRightFor('single', $rec)) return '';
            $source = array('containerId' => (int) ($rec->containerId ?? 0), 'docHandle' => '#' . $mvc->getHandle($id));
            $result = self::collect($source, 0, self::PREVIEW_SIZE, self::PREVIEW_CHARS - 400);
            $lines = array();
            foreach ($result['links'] as $link) $lines[] = self::line($link);
            $text = self::getPreviewTitle() . "\n" . implode("\n", $lines);
            if ($result['nextAfterId'] !== null) {
                $text .= "\nMore links: " . aida_Commands::name('documents.getLinks') . ' ' . json_encode(array('docHandle' => $source['docHandle'], 'afterId' => $result['nextAfterId']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } elseif (!$lines) {
                $text .= 'none';
            }

            return $text . "\n\n";
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);

            return self::getPreviewTitle() . " unavailable; the list could not be checked. Use " . aida_Commands::name('documents.getLinks') . " to retry.\n\n";
        }
    }


    protected static function resolveDocument($handle)
    {
        if (!is_string($handle) || trim($handle) === '') return self::error('invalid_handle', 'A document handle is required.');
        $resolved = aida_utility_Handles::getDocument($handle);
        if (($resolved->reason ?? null) === 'timeout') {
            return self::error('timeout', $resolved->error ?? '')
                + array_intersect_key((array) $resolved, array('reason' => true, 'dbErrorCode' => true));
        }
        if (!empty($resolved->error)) return self::error('no_access', 'Document not found or not accessible.');
        $mvc = $resolved->mvc ?? null;
        $id = $resolved->masterId ?? null;
        $rec = $mvc ? $mvc->fetch($id, '*', false) : null;
        if (empty($rec->containerId) || !$mvc->haveRightFor('single', $rec)) return self::error('no_access', 'Document not found or not accessible.');

        return array('mvc' => $mvc, 'id' => $id, 'containerId' => (int) ($rec->containerId ?? 0), 'docHandle' => '#' . $mvc->getHandle($id));
    }


    /** The scan budget bounds work even when most linked objects are inaccessible. */
    protected static function collect($source, $afterId, $limit, $charBudget = null)
    {
        $query = doc_Linked::getQuery();
        $query->where("#state = 'active'");
        $query->where(array("((#outType = 'doc' AND #outVal = '[#1#]') OR (#inType = 'doc' AND #inVal = '[#1#]'))", $source['containerId']));
        $query->where(array('#id > [#1#]', $afterId));
        $query->orderBy('id', 'ASC');
        $query->limit(self::SCAN_LIMIT + 1);
        $links = array();
        $cursor = $afterId;
        $scanned = $chars = 0;
        $more = false;
        while ($rec = $query->fetch()) {
            if ($scanned >= self::SCAN_LIMIT || count($links) >= $limit) {
                $more = true;
                break;
            }
            $item = self::item($rec, $source['containerId']);
            $length = $item ? mb_strlen(self::line($item), 'UTF-8') + 1 : 0;
            if ($item && $charBudget !== null && $chars + $length > $charBudget) {
                $more = true;
                break;
            }
            $scanned++;
            $cursor = (int) ($rec->id ?? $cursor);
            if ($item) {
                $links[] = $item;
                $chars += $length;
            }
        }

        return array('docHandle' => $source['docHandle'], 'links' => $links, 'nextAfterId' => $more ? $cursor : null);
    }


    protected static function item($rec, $containerId)
    {
        $outgoing = ($rec->outType ?? null) === 'doc' && (int) ($rec->outVal ?? 0) === $containerId;
        $type = $outgoing ? ($rec->inType ?? null) : ($rec->outType ?? null);
        $id = (int) ($outgoing ? ($rec->inVal ?? 0) : ($rec->outVal ?? 0));
        if (!$id || ($type === 'doc' && $id === $containerId)) return null;
        $item = array('linkId' => (int) ($rec->id ?? 0), 'direction' => $outgoing ? 'outgoing' : 'incoming',
            'type' => $type, 'comment' => $rec->comment ?? '');
        if ($type === 'doc') {
            try {
                $doc = doc_Containers::getDocument($id);
            } catch (core_exception_Expect $e) {
                return null;
            }
            if (!$doc || !$doc->haveRightFor('single')) return null;
            $target = $doc->fetch();
            if (!$target) return null;
            $item['docHandle'] = '#' . $doc->getHandle();
            $item['title'] = self::label($doc->getTitleById());
            $item['documentState'] = $target->state ?? null;
        } elseif ($type === 'file') {
            $file = fileman_Files::fetch($id, '*', false);
            if (!$file || !fileman_Files::haveRightFor('single', $file)) return null;
            $item['fh'] = $file->fileHnd ?? '';
            $item['fileName'] = $file->name ?? '';
            $name = self::label($item['fileName']);
            $item['fileTag'] = method_exists('fileman_RichTextPlg', 'getLlmTag')
                ? fileman_RichTextPlg::getLlmTag($item['fh'], $name, $file->fileLen ?? null, $file)
                : '[file=' . $item['fh'] . ']' . $name . '[/file]';
        } else {
            return null;
        }

        return $item;
    }


    protected static function line($item)
    {
        $target = $item['type'] === 'file' ? $item['fileTag'] : $item['docHandle'] . ' — ' . $item['title'] . ' (' . self::label($item['documentState'] ?? '') . ')';
        $comment = self::label($item['comment']);

        return '- ' . ($item['direction'] === 'outgoing' ? 'Outgoing' : 'Incoming') . ': ' . $target . ($comment === '' ? '' : ' — ' . $comment);
    }


    /** Keep metadata on one line, without introducing Markdown or file markers. */
    protected static function label($text)
    {
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8');
        $text = preg_replace('/[\p{C}\s]+/u', ' ', $text) ?? '';
        $text = strtr(trim($text), array('[' => '(', ']' => ')', '`' => "'", '*' => '', '_' => ' ', '|' => '/', '<' => '(', '>' => ')', '\\' => '/'));

        return mb_strlen($text, 'UTF-8') > 255 ? mb_substr($text, 0, 254, 'UTF-8') . '…' : $text;
    }


    protected static function error($code, $message)
    {
        return array('success' => false, 'created' => false, 'errorCode' => $code, 'error' => $message);
    }
}
