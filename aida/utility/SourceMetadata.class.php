<?php


/**
 * Записаните заглавни части на входящ имейл или метаданните на файл и документите с него, без съдържанието му.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_SourceMetadata
{
    const DEFAULT_LENGTH = 4000;
    const MAX_LENGTH = 12000;

    /** Най-много документи с файла в отговора */
    const MAX_DOCUMENTS = 30;

    /** До толкова връзки се проверяват: лого от подпис може да е в хиляди писма */
    const DOCUMENTS_SCAN = 200;

    public static function read($params)
    {
        $docHandle = $params['docHandle'] ?? '';
        $fh = $params['fh'] ?? '';
        if (!is_string($docHandle) || !is_string($fh)) {
            return aida_Commands::error('invalid_params', 'docHandle and fh must be strings.');
        }
        $docHandle = trim($docHandle);
        $fh = trim($fh);
        if (($docHandle === '') === ($fh === '')) {
            return aida_Commands::error('invalid_params', 'Pass exactly one of docHandle or fh.');
        }

        $offset = $params['offset'] ?? 0;
        $maxLength = $params['maxContentLength'] ?? self::DEFAULT_LENGTH;
        if (!is_int($offset) || $offset < 0 || !is_int($maxLength) || $maxLength < 1 || $maxLength > self::MAX_LENGTH) {
            return aida_Commands::error('invalid_params', 'offset must be a non-negative integer; maxContentLength must be an integer from 1 to 12000.');
        }

        $keys = $params['keys'] ?? array();
        if (!is_array($keys) || count($keys) > 20) {
            return aida_Commands::error('invalid_params', 'keys must be a list of at most 20 field names.');
        }
        $selected = array();
        foreach ($keys as $key) {
            if (!is_string($key) || trim($key) === '' || mb_strlen($key) > 128) {
                return aida_Commands::error('invalid_params', 'Each key must be a non-empty field name of at most 128 characters.');
            }
            $selected[mb_strtolower(trim($key))] = true;
        }

        if ($docHandle !== '') {
            try {
                $document = doc_Containers::getDocumentByHandle($docHandle);
            } catch (core_exception_Expect $e) {
                $document = null;
            }
            if (!$document) return aida_Commands::error('not_found', 'No document found with this handle.');
            if (!$document->haveRightFor('single', core_Users::getCurrent())) {
                return aida_Commands::error('forbidden', 'The user does not have access to the document.');
            }
            $mvc = $document->getInstance();
            if (!($mvc instanceof email_Incomings)) {
                return array('source' => $docHandle, 'kind' => 'document', 'status' => 'unsupported',
                    'message' => 'This document has no separate email headers.');
            }
            $rec = $mvc->fetch($document->that, '*', false);
            $headers = $rec->headers ?? null;
            if (!is_array($headers) || !$headers) {
                return array('source' => $docHandle, 'kind' => 'email_headers', 'status' => 'unavailable',
                    'message' => 'No saved email headers are available.');
            }
            list($content, $availableKeys) = self::emailHeaders($headers, $selected);
            return self::result($docHandle, 'email_headers', $content, $availableKeys, $selected, $offset, $maxLength);
        }

        $fileRec = fileman_Files::fetchByFh($fh);
        if (!$fileRec) return aida_Commands::error('not_found', 'No file found with this file handle.');
        if (!fileman_Files::haveRightFor('single', $fileRec)) {
            return aida_Commands::error('forbidden', 'The user does not have access to the file.');
        }

        $res = self::fileMetadata($fh, $fileRec, $selected, $offset, $maxLength);

        // Следващите порции са само за метаданните
        return $offset ? $res : $res + self::fileDocuments($fileRec->dataId ?? null);
    }

    protected static function fileMetadata($fh, $fileRec, $selected, $offset, $maxLength)
    {
        $metadata = fileman_Indexes::getInfoContentByFh($fh, 'metadata');
        if ($metadata === false) {
            $lockId = fileman_webdrv_Generic::getLockId('metadata', $fileRec->dataId);
            $processing = core_Locks::isLocked($lockId);
            return array('source' => $fh, 'kind' => 'file_metadata', 'status' => $processing ? 'processing' : 'unavailable',
                'message' => $processing ? 'Metadata extraction is running; retry later.' : 'No saved Tika metadata is available.');
        }
        if (is_object($metadata) && !empty($metadata->errorProc)) {
            return array('source' => $fh, 'kind' => 'file_metadata', 'status' => 'error',
                'message' => 'Metadata extraction failed.');
        }
        if (!is_string($metadata) || trim($metadata) === '') {
            return array('source' => $fh, 'kind' => 'file_metadata', 'status' => 'empty',
                'message' => 'Metadata extraction produced no fields.');
        }
        list($content, $availableKeys) = self::tikaMetadata($metadata, $selected);
        return self::result($fh, 'file_metadata', $content, $availableKeys, $selected, $offset, $maxLength);
    }

    /**
     * Видимите за потребителя документи със същото съдържание, последните първи (като fileman_Files::getDocumentsWithFile).
     * Секретните папки ги изключва самата заявка (aida_SecretFolders::restrictQuery).
     */
    protected static function fileDocuments($dataId)
    {
        $documents = $seen = array();
        $more = false;
        if ($dataId) {
            $query = doc_Files::getQuery();
            $query->where(array("#dataId = '[#1#]'", $dataId));
            $query->orderBy('id', 'DESC');
            $query->limit(self::DOCUMENTS_SCAN + 1);
            $scanned = 0;
            while ($rec = $query->fetch()) {
                if (++$scanned > self::DOCUMENTS_SCAN) {
                    $more = true;
                    break;
                }
                $containerId = $rec->containerId ?? null;
                if (!$containerId || isset($seen[$containerId])) continue;
                $seen[$containerId] = true;
                try {
                    $document = doc_Containers::getDocument($containerId);
                    if (!$document || !$document->haveRightFor('single')) continue;
                    if (count($documents) >= self::MAX_DOCUMENTS) {
                        $more = true;
                        break;
                    }
                    $docRec = $document->fetch();
                    $documents[] = array(
                        'docHandle' => '#' . $document->getHandle(),
                        'title' => (string) ($document->getDocumentRow()->title ?? ''),
                        'folder' => doc_Folders::getHandle($docRec->folderId ?? null),
                        'createdOn' => $docRec->createdOn ?? null,
                        'state' => $docRec->state ?? null,
                    );
                } catch (core_exception_Expect $e) {
                    continue;
                }
            }
        }

        return array('documents' => $documents, 'documentsTruncated' => $more);
    }

    protected static function emailHeaders($headers, $selected)
    {
        $lines = $available = array();
        foreach ($headers as $name => $values) {
            if (!is_string($name) || $name === '') continue;
            $available[$name] = true;
            if ($selected && !isset($selected[mb_strtolower($name)])) continue;
            foreach ((array) $values as $value) {
                if (!is_scalar($value)) continue;
                $lines[] = $name . ': ' . (string) $value;
            }
        }
        return array(implode("\n", $lines), array_keys($available));
    }

    protected static function tikaMetadata($metadata, $selected)
    {
        $lines = $available = array();
        foreach (preg_split('/\r\n|\r|\n/', $metadata) as $line) {
            if ($line === '') continue;
            $separator = strpos($line, ': ');
            if ($separator !== false) {
                $name = substr($line, 0, $separator);
                $available[$name] = true;
                if ($selected && !isset($selected[mb_strtolower($name)])) continue;
            } elseif ($selected) {
                continue;
            }
            $lines[] = $line;
        }
        return array(implode("\n", $lines), array_keys($available));
    }

    protected static function result($source, $kind, $content, $availableKeys, $selected, $offset, $maxLength)
    {
        $content = i18n_Charset::convertToUtf8($content);
        $chunk = aida_utility_TextParts::slice($content, $offset, $maxLength);
        return array(
            'source' => $source,
            'kind' => $kind,
            'status' => $selected && $content === '' ? 'no_match' : 'ready',
            'availableKeys' => array_slice($availableKeys, 0, 100),
            'keyCount' => count($availableKeys),
            'keysTruncated' => count($availableKeys) > 100,
            'content' => $chunk['text'],
            'contentTruncated' => $chunk['truncated'],
            'totalLength' => $chunk['totalLength'],
            'nextOffset' => $chunk['truncated'] ? $chunk['to'] : null,
        );
    }
}
