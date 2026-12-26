<?php


/**
 * Връзките на документ (doc_Linked): четене на видимите за текущия потребител и създаване с неговите права.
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


    /** Създава връзка от документ към документ или файл; активна връзка се връща без промяна. */
    public static function create($params)
    {
        $params = (array) $params;
        $hasDoc = isset($params['targetDocHandle']);
        $hasFile = isset($params['fh']);
        if ($hasDoc === $hasFile) return self::error('invalid_target', 'Pass exactly one of targetDocHandle or fh.');
        if (isset($params['comment']) && !is_string($params['comment'])) return self::error('invalid_comment', 'comment must be a string.');
        if (core_Users::getCurrent() <= 0 || !doc_Linked::haveRightFor('addlink')) return self::error('no_access', 'The user may not create document links.');

        $source = self::resolveDocument($params['docHandle'] ?? null);
        if (isset($source['error'])) return $source;
        if ($hasDoc) {
            $target = self::resolveDocument($params['targetDocHandle']);
            if (isset($target['error'])) return $target;
            $type = 'doc';
            $targetId = $target['containerId'];
            if ($source['containerId'] === $targetId) return self::error('self_link', 'A document cannot be linked to itself.');
            $receipt = array('docHandle' => $source['docHandle'], 'targetDocHandle' => $target['docHandle']);
        } else {
            if (!is_string($params['fh']) || trim($params['fh']) === '') return self::error('invalid_target', 'fh must be a file handle.');
            $file = fileman_Files::fetchByFh(trim($params['fh']));
            if (!$file || !fileman_Files::haveRightFor('single', $file)) return self::error('no_access', 'File not found or not accessible.');
            $type = 'file';
            $targetId = (int) ($file->id ?? 0);
            $receipt = array('docHandle' => $source['docHandle'], 'fh' => $file->fileHnd ?? '', 'fileName' => $file->name ?? '');
        }
        if (!$targetId) return self::error('invalid_target', 'The target has no stored identifier.');

        $linked = cls::get('doc_Linked');
        $commentType = $linked->getFieldType('comment');
        $comment = trim($params['comment'] ?? '');
        $validation = $commentType->isValid($comment);
        if (!empty($validation['error'])) return self::error('invalid_comment', 'Invalid comment: ' . tr($validation['error']));
        $comment = $commentType->fromVerbal($comment);
        if (!empty($commentType->error)) return self::error('invalid_comment', 'Invalid comment: ' . tr($commentType->error));

        $condition = array("#outType = 'doc' AND #outVal = '[#1#]' AND #inType = '[#2#]' AND #inVal = '[#3#]'", $source['containerId'], $type, $targetId);
        $lock = 'aida_doclink_' . md5(serialize(array($source['containerId'], $type, $targetId)));
        if (!core_Locks::obtain($lock, 60, 2, 1)) return self::error('busy', 'This link is being changed. Read its current state before retrying.');
        try {
            $existing = doc_Linked::fetch($condition, '*', false);
            if ($existing) return self::receipt($existing, $receipt, false, $comment);

            $form = cls::get('core_Form');
            $form->FNC('comment', 'varchar', 'input');
            $form->FNC('linkContainerId', 'int', 'input');
            $form->FNC('linkFileId', 'varchar', 'input');
            $form->rec = (object) array('comment' => $comment);
            if ($type === 'doc') {
                $form->rec->linkContainerId = $targetId;
            } else {
                $form->rec->linkFileId = $receipt['fh'];
            }
            $failure = null;
            $submitted = false;
            try {
                $result = $linked->onSubmitFormForAct($form, $type === 'doc' ? 'linkDoc' : 'linkFile', 'doc',
                    $source['containerId'], null, array($source['mvc'], 'single', $source['id']));
                $submitted = $result instanceof core_Redirect;
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                $failure = $e;
                reportException($e);
            }
            try {
                $saved = doc_Linked::fetch($condition, '*', false);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);
                $saved = null;
                $failure = $failure ?: $e;
            }
            if ($saved) {
                $result = self::receipt($saved, $receipt, $submitted, $comment);
                if ($failure) {
                    // The native method does not expose its new record after a failing hook.
                    $result['created'] = null;
                    $result['outcomeUnknown'] = true;
                    $result['warning'] = 'The link exists, but whether this call created it and completed all hooks is unconfirmed. Do not create it again.';
                }
                return $result;
            }
            if (!$failure && $form->gotErrors()) return self::error('validation_failed', 'The native link form rejected the operation. No link was found.');

            return array('success' => false, 'created' => $submitted ? true : null, 'outcomeUnknown' => true,
                'error' => 'The write could not be verified. Read ' . aida_Commands::name('documents.getLinks') . ' before any retry.') + $receipt;
        } finally {
            core_Locks::release($lock);
        }
    }


    protected static function receipt($rec, $endpoints, $created, $comment)
    {
        $result = array('success' => ($rec->state ?? null) === 'active', 'created' => $created,
            'linkId' => (int) ($rec->id ?? 0), 'comment' => $rec->comment ?? '') + $endpoints;
        if (!$result['success']) {
            $result['created'] = false;
            $result['errorCode'] = 'link_rejected';
            $result['error'] = 'This link is withdrawn. Restore it through the UI; links are not restored here.';
        } elseif (!$created && ($rec->comment ?? '') !== ($comment ?? '')) {
            $result['commentPreserved'] = true;
        }

        return $result;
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
