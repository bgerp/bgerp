<?php


/**
 * Paged archive inspection and selective extraction through the native adapter
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Archive
{
    const MAX_FILES = 100;

    /** Total size extracted by one call: a client's print files in one shared archive can be close to 1 GB each. */
    const MAX_BYTES = 2147483648;


    /** Largest extracted member and where members go when the installation sets nothing else */
    const LIMITS = array('maxMemberBytes' => self::MAX_BYTES, 'bucket' => 'exportFiles');


    /**
     * @param array $params
     * @param bool  $extract
     * @param array $limits maxMemberBytes and bucket, see LIMITS
     *
     * @return array the file with files and contentStatus, or error and reason
     */
    public static function run($params, $extract = false, $limits = array())
    {
        $limits += self::LIMITS;
        $fh = trim((string) ($params['fh'] ?? ''));
        $rec = $fh !== '' ? fileman_Files::fetchByFh($fh) : null;
        if (!$rec || !fileman_Files::haveRightFor('single', $rec)) {
            return array('error' => 'File not found or access denied.', 'reason' => 'not_found');
        }
        $metadata = aida_utility_FileInfo::describe($rec);
        if ($metadata['kind'] !== 'archive') return array('error' => 'This file is not a supported archive.', 'reason' => 'not_supported');
        if (!cls::load('archive_Adapter', true)) return array('error' => 'Archive support is not available on this installation.', 'reason' => 'not_available');
        $ids = $params['entryIds'] ?? array();
        if ($extract) {
            if (!is_array($ids) || !$ids || count($ids) > self::MAX_FILES) {
                return array('error' => 'Pass 1 to 100 entryIds returned by ' . aida_Commands::name('files.listArchive') . '.');
            }
            foreach ($ids as $id) {
                if (!is_int($id) || $id < 0) return array('error' => 'entryIds must be non-negative integers from ' . aida_Commands::name('files.listArchive') . '.');
            }
            $ids = array_values(array_unique($ids));
        }
        $archive = null;
        $result = $metadata + array('contentStatus' => $extract ? 'extracted' : 'listed', 'files' => array());
        try {
            $archive = cls::get('archive_Adapter', array('fileHnd' => $fh));
            if (isset($params['password'])) $archive->setPassword($params['password']);
            $entries = (array) $archive->getEntries();
            if (!$extract) {
                $offset = max(0, (int) ($params['offset'] ?? 0));
                $limit = max(1, min(self::MAX_FILES, (int) ($params['limit'] ?? self::MAX_FILES)));
                $result['totalEntries'] = count($entries);
                $result['offset'] = $offset;
                foreach (array_slice($entries, $offset, $limit, true) as $id => $entry) {
                    $result['files'][] = self::describeEntry($id, $entry);
                }
                $next = $offset + count($result['files']);
                $result['nextOffset'] = $next < count($entries) ? $next : null;
                $result['archiveTruncated'] = $result['nextOffset'] !== null;
                $result['contentMessage'] = 'Entries listed only; no member has been extracted or read. Use ' . aida_Commands::name('files.extractArchive') . ' with selected entryIds.';
            } else {
                // The adapter selects by path; duplicate paths cannot safely identify one entry.
                $paths = array();
                foreach ($entries as $entry) {
                    $path = mb_strtolower(str_replace('\\', '/', (string) $entry->getPath()));
                    $paths[$path] = ($paths[$path] ?? 0) + 1;
                }
                $bytes = 0;
                foreach ($ids as $id) {
                    if (!isset($entries[$id])) {
                        $result['contentStatus'] = 'partial';
                        $result['files'][] = array('entryId' => $id, 'error' => 'Entry does not exist.');
                        continue;
                    }
                    $entry = $entries[$id];
                    $file = self::describeEntry($id, $entry);
                    $size = $file['sizeBytes'];
                    $path = $file['path'];
                    $attributes = (string) $entry->getAttributes();
                    if ($file['directory']) {
                        $file['error'] = 'Select individual files, not directories.';
                    } elseif ($path === '' || preg_match('~(^[/\-]|(^|/)\.{1,2}(/|$)|[:\x00-\x1F*?])~', $path)
                        || strpos($attributes, 'L') !== false || preg_match('/(^|\s)l[rwx-]/', $attributes)) {
                        $file['error'] = 'Unsafe archive member path or link; not extracted.';
                    } elseif (($paths[mb_strtolower($path)] ?? 0) > 1) {
                        $file['error'] = 'Ambiguous duplicate archive path; not extracted.';
                    } elseif ($size < 0 || $size >= (int) archive_Setup::get('MAX_LEN')
                        || $size > $limits['maxMemberBytes'] || $bytes + $size > self::MAX_BYTES) {
                        $file['error'] = 'Archive extraction size limit exceeded; not extracted.';
                    } else {
                        $bytes += $size;
                        try {
                            if ($size === 0) {
                                $member = fileman_Files::absorbStr('', $limits['bucket'], basename($path));
                            } else {
                                $extracted = $archive->getFile($id);
                                $extractedRec = fileman_Files::fetchByFh($extracted);
                                expect($extractedRec && (int) ($extractedRec->fileLen ?? -1) === $size, 'Extracted member size differs from its declared size.');
                                $member = fileman_Files::copy($extracted, $limits['bucket']);
                            }
                            expect($member, 'Archive member could not be stored.');
                            $memberRec = fileman_Files::fetchByFh($member);
                            $file += aida_utility_FileInfo::describe($memberRec);
                            $file['marker'] = fileman_RichTextPlg::getLlmTag($member, str_replace(array('[', ']'), '', $memberRec->name), $file['sizeBytes'], $memberRec);
                        } catch (core_exception_Redirect $e) {
                            throw $e;
                        } catch (Throwable $e) {
                            reportException($e);
                            $file['error'] = self::failure(aida_Commands::name('files.extractArchive'), $e, $params);
                        }
                    }
                    if (isset($file['error'])) $result['contentStatus'] = 'partial';
                    $result['files'][] = $file;
                }
                if (!array_filter($result['files'], function ($file) { return isset($file['fileHandle']); })) {
                    $result['contentStatus'] = 'error';
                }
                $result['contentMessage'] = 'Only selected entries were processed. Member contents have not been read; use ' . aida_Commands::name('files.get') . ' or ' . aida_Commands::name('files.view') . ' with their fileHandle values.';
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
            $result['contentStatus'] = 'error';
            $result['contentMessage'] = self::failure('Open archive', $e, $params);
        } finally {
            if ($archive) {
                try {
                    $archive->deleteTempPath();
                } catch (core_exception_Redirect $e) {
                    throw $e;
                } catch (Throwable $e) {
                    reportException($e);
                }
            }
        }

        return $result;
    }


    private static function failure($stage, $exception, $params)
    {
        $message = $exception->getMessage();
        if (isset($params['password']) && $params['password'] !== '') $message = str_replace($params['password'], '[redacted]', $message);

        return $stage . ' failed (' . $exception->getCode() . '): ' . mb_substr($message, 0, 400);
    }


    protected static function describeEntry($id, $entry)
    {
        return array('entryId' => (int) $id, 'path' => str_replace('\\', '/', (string) $entry->getPath()),
            'sizeBytes' => (int) $entry->getSize(), 'directory' => (bool) $entry->isDirectory(),
            'encrypted' => ($entry->encrypted ?? '') === '+');
    }
}
