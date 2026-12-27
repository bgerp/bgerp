<?php


/**
 * Чернови на файлове: отваряне, четене, промяна и запис като нов файл или нова версия.
 * Къде се пазят и на кой разговор са, знае класът от контекста (fileDrafts, виж aida_Commands::run()).
 * Методите връщат данни или error, reason и подробности.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_FileDrafts
{
    /** Кофа за записаните файлове */
    const BUCKET = 'exportFiles';


    // Номерираната версия е само за четене, дори когато номерът още е текущият.
    const VERSION_SUFFIX = '/-[0-9]+$/D';


    /** Максимален размер на файл, който може да се отвори като чернова */
    const MAX_OPEN_BYTES = 8388608;


    /** Формати с еднаква структура на работната книга */
    const OOXML_INPUTS = array('xlsx', 'xlsm', 'xltx', 'xltm');
    const ODF_INPUTS = array('ods', 'ots', 'fods');


    /** Кой клас променя черновата според командата */
    const EDITORS = array('drafts.editSpreadsheet' => 'aida_utility_SpreadsheetDraft', 'drafts.editText' => 'aida_utility_TextDraft', 'drafts.editJson' => 'aida_utility_JsonDraft');


    /**
     * Изпълнява команда за чернова
     *
     * @param string      $command
     * @param array       $args
     * @param string|null $store - класът с черновите; празно - инсталацията няма такива
     *
     * @return array
     */
    public static function run($command, $args, $store)
    {
        try {
            if (!$store || !$store::isAvailable()) return array('error' => 'File drafts are available only in a conversation.', 'reason' => 'unavailable');
            if ($command === 'drafts.open') return self::open($args, $store);
            $rec = self::fetch($args['draftId'], $store);
            if (isset($rec->error)) return (array) $rec;
            if ($command === 'drafts.read') return self::read($rec, $args);
            if ($command === 'drafts.save') return self::save($rec, $args, $store);

            return self::edit($rec, $args['operations'], $command, $store);
        } catch (fileman_exception_UnsafeFile $e) {
            throw $e;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            log_System::logErr('AIDA_DRAFTS_ERR: ' . $e->getMessage());

            return array('error' => 'The draft operation failed: ' . $e->getMessage(), 'reason' => 'failed');
        }
    }


    /** Чернова на текущия разговор, чиито данни не са опасни; или обект с error */
    protected static function fetch($draftId, $store)
    {
        $rec = $store::getDraft($draftId);
        if (!$rec) {
            return (object) array('error' => "No open draft with draftId {$draftId} in this conversation. Open one with " . aida_Commands::name('drafts.open') . '.', 'reason' => 'not_found');
        }

        // Резултатът от сканирането може да е дошъл след отварянето на черновата.
        $fh = ($rec->fileHnd ?? '') ?: ($rec->sourceFh ?? '');
        $base = (int) ($rec->baseDataId ?? 0);
        if ($fh) {
            $source = fileman_Files::fetchByFh($fh);
            if ($base && $base != ($source->dataId ?? null)) {
                fileman_FileSafety::requireAllowed((object) array('name' => $source->name ?? $rec->name ?? '', 'dataId' => $base));
            }
        }
        // След износ в CSV черновата пази и изходната книга за следващ запис в XLSX.
        $workbook = (int) ($rec->content['xlsxDataId'] ?? 0);
        if ($workbook && $workbook !== $base) {
            fileman_FileSafety::requireAllowed((object) array('name' => 'source.xlsx', 'dataId' => $workbook));
        }

        return $rec;
    }


    /**
     * Нова чернова, празна или от файл. currentFile: отворена е стара версия само за четене; beingEdited: файлът е отворен
     * в редактор; imported: workbook - записът пази останалото от книгата, values - прочетени са само стойностите
     */
    protected static function open($params, $store)
    {
        $kind = $params['kind'] ?? null;
        if (!in_array($kind, array('spreadsheet', 'text'), true)) {
            return array('error' => 'kind must be "spreadsheet" or "text".');
        }
        $fh = isset($params['fh']) && is_string($params['fh']) ? trim($params['fh']) : '';
        $name = isset($params['file_name']) && is_string($params['file_name']) ? $params['file_name'] : '';
        $sourceFh = null;
        $baseDataId = null;
        $fileRec = null;

        if ($fh !== '') {
            $fileRec = fileman_Files::fetchByFh($fh);
            if (!$fileRec || !fileman_Files::haveRightFor('single', $fileRec)) {
                return array('error' => "No accessible file with handle '{$fh}'.", 'reason' => 'not_found');
            }
            // Номерът на текущата версия е самият файл
            if (empty($fileRec->_version) && preg_match(self::VERSION_SUFFIX, $fh)) {
                $fh = (string) ($fileRec->fileHnd ?? $fh);
            }
            if (($fileRec->fileLen ?? 0) > self::MAX_OPEN_BYTES) {
                return array('error' => 'The file is too large to open as a draft.');
            }
            $loaded = self::loadFile($kind, $fileRec);
            if (isset($loaded['error'])) return $loaded;
            $content = $loaded['content'];
            $sourceFh = $fh;
            $baseDataId = $fileRec->dataId ?? null;
            if ($name === '') $name = (string) ($fileRec->name ?? '');
        } else {
            $content = $kind === 'spreadsheet' ? aida_utility_SpreadsheetDraft::blank() : aida_utility_TextDraft::blank();
        }

        $name = aida_utility_FileInfo::cleanName($name, $kind === 'spreadsheet' ? 'xlsx' : 'txt', $kind);
        if (isset($name['error'])) return $name;
        $rec = $store::create($kind, $name, $content, $sourceFh, $baseDataId);

        $result = array('draftId' => (int) ($rec->id ?? 0), 'kind' => $kind, 'name' => $name, 'loadedFrom' => $sourceFh) + self::describe($rec, $content, true);
        if ($sourceFh && preg_match(self::VERSION_SUFFIX, $sourceFh)) {
            $result['currentFile'] = self::currentHandle($fileRec, $sourceFh);
        } elseif ($sourceFh && method_exists('fileman_Files', 'isBeingEdited_') && fileman_Files::isBeingEdited($fileRec->fileHnd ?? $sourceFh)) {
            $result['beingEdited'] = true;
        }
        if ($sourceFh && $kind === 'spreadsheet') $result['imported'] = isset($content['xlsxDataId']) ? 'workbook' : 'values';

        return $result;
    }


    /** Част от черновата: таблица или номерирани редове */
    protected static function read($rec, $params)
    {
        if (($rec->kind ?? null) === 'spreadsheet') {
            $maxRows = isset($params['max_rows']) ? min(500, max(1, (int) $params['max_rows'])) : 50;
            $res = aida_utility_SpreadsheetDraft::read($rec->content ?? array(), $params['sheet'] ?? null, $params['range'] ?? null, $maxRows);
        } else {
            $from = isset($params['from_line']) ? (int) $params['from_line'] : 1;
            $to = isset($params['to_line']) ? (int) $params['to_line'] : null;
            $res = aida_utility_TextDraft::read($rec->content ?? array(), $from, $to, $to === null ? 200 : 2000, $params['from_char'] ?? null);
        }
        if (isset($res['error'])) return $res;

        return array('draftId' => (int) ($rec->id ?? 0), 'kind' => $rec->kind ?? null, 'name' => $rec->name ?? '') + $res;
    }


    /** Прилага операциите: всички или нито една */
    protected static function edit($rec, $operations, $command, $store)
    {
        $isTable = ($rec->kind ?? '') === 'spreadsheet';
        if ($isTable !== ($command === 'drafts.editSpreadsheet')) {
            return array('error' => $isTable ? 'This is a spreadsheet draft; use ' . aida_Commands::name('drafts.editSpreadsheet') . '.'
                : 'This is a text draft; use ' . aida_Commands::name('drafts.editText') . '.');
        }

        $editor = self::EDITORS[$command];
        $res = $editor::apply($rec->content ?? array(), $operations);
        if (isset($res['error'])) return $res;
        $store::store($rec, $res['draft']);

        return array('draftId' => (int) ($rec->id ?? 0), 'applied' => $res['applied']) + self::describe($rec, $res['draft'], false);
    }


    /** Записва файла: нова версия на същия, ако никой не го е променил, иначе отделно копие. conflict казва защо */
    protected static function save($rec, $params, $store)
    {
        $name = isset($params['file_name']) && is_string($params['file_name']) && trim($params['file_name']) !== '' ? $params['file_name'] : ($rec->name ?? '');
        $format = isset($params['format']) && is_string($params['format']) ? strtolower($params['format']) : null;
        $content = $rec->content ?? array();

        if (($rec->kind ?? '') === 'spreadsheet') {
            if ($format === null) {
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $format = $ext === 'csv' ? 'csv' : 'xlsx';
            }
            if (!in_array($format, array('xlsx', 'csv'), true)) {
                return array('error' => 'Spreadsheet drafts save as xlsx or csv.');
            }
            $name = aida_utility_FileInfo::cleanName($name, $format, 'spreadsheet', true);
            if (isset($name['error'])) return $name;
            if ($format === 'csv') {
                if (countR($content['sheets'] ?? array()) > 1) {
                    return array('error' => 'The draft has several sheets; csv holds one. Save as xlsx or delete the other sheets.');
                }
                $data = aida_utility_SpreadsheetDraft::toCsv($content, self::csvDelimiter());
                if (is_array($data)) return $data;
                $data = "\xEF\xBB\xBF" . $data;
            } else {
                if (!aida_utility_Xlsx::isAvailable()) {
                    return array('error' => 'xlsx output is not available on this server; save as csv instead.');
                }
                if (isset($content['xlsxDataId'])) {
                    $path = self::xlsxSource($content['xlsxFh'] ?? $rec->sourceFh ?? '', $content['xlsxDataId']);
                    $data = $path ? aida_utility_XlsxDraft::update($path, $content) : array('error' => 'The original XLSX version is missing or inaccessible. Reopen an accessible version.');
                    if (isset($data['error'])) return array('error' => aida_Commands::name('drafts.save') . ': ' . $data['error'] . ' No file written. The draft is intact.', 'written' => false);
                } else {
                    $data = aida_utility_Xlsx::render($content['sheets']);
                }
            }
        } else {
            $name = aida_utility_FileInfo::cleanName($name, 'txt', 'text');
            if (isset($name['error'])) return $name;
            $data = $content['text'] ?? '';
            if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'json') {
                json_decode($data, true);
                if (json_last_error() !== JSON_ERROR_NONE) return array('error' => 'Cannot save invalid JSON: ' . json_last_error_msg() . '. The draft is still open.');
            }
            if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'csv') {
                $data = "\xEF\xBB\xBF" . $data;
            }
        }

        $previousFh = ($rec->fileHnd ?? '') ?: ($rec->sourceFh ?? null);
        $previous = $previousFh ? fileman_Files::fetchByFh($previousFh) : null;
        $extra = array('draftId' => (int) ($rec->id ?? 0), 'format' => ($rec->kind ?? '') === 'spreadsheet' ? $format : strtolower(pathinfo($name, PATHINFO_EXTENSION)));
        if ($previousFh && !$previous && empty($params['as_new_file'])) {
            return self::copyOnly($extra, 'missing_source', 'The original file or version was not found.');
        }
        $newVersion = $previous && empty($params['as_new_file']) && mb_strtolower($previous->name ?? '') === mb_strtolower($name);
        $bucket = self::BUCKET;
        $conflict = null;

        if ($newVersion) {
            if ($format === 'xlsx' && !isset($content['xlsxDataId']) && ($rec->sourceFh ?? null) === $previousFh) {
                return self::copyOnly($extra, 'legacy_xlsx', 'This older draft contains values only. Reopen the XLSX to preserve its formulas, styles, charts and comments.');
            }
            $bucketId = (int) ($previous->bucketId ?? 0);
            if (!fileman_Files::haveRightFor('single', $previous) || !fileman_Files::haveRightFor('editfile', $previous) || !$bucketId || !fileman_Buckets::canAddFileToBucket($bucketId)) {
                return self::copyOnly($extra, 'permission', 'No permission to update this file.');
            }
            if (!empty($previous->_version) || preg_match(self::VERSION_SUFFIX, $previousFh)) {
                return array('error' => aida_Commands::name('drafts.save') . ': An older file version is read-only. No file written. The draft is intact.', 'reason' => 'conflict',
                    'conflict' => 'historical', 'currentFile' => self::currentHandle($previous, $previousFh), 'written' => false) + $extra;
            }
            $baseDataId = $rec->baseDataId ?? null;
            if (!$baseDataId || !method_exists('fileman_Files', 'saveDraftVersion')) {
                return self::copyOnly($extra, 'unknown_base', 'The original data cannot be verified.');
            }
            $fh = $previous->fileHnd ?? $previousFh;
            $dataId = fileman_Files::saveDraftVersion($fh, $data, $baseDataId, $conflict);
            if ($conflict === 'editing') {
                return self::copyOnly($extra, $conflict, 'The file is open in another editor.');
            }
            if (!$dataId && $conflict !== 'changed') {
                return array('reason' => 'busy', 'error' => aida_Commands::name('drafts.save') . ': file locked during version save. No version written. Retry with the same draft.', 'written' => false) + $extra;
            }
            if ($conflict === 'changed') {
                $newVersion = false;
                $name = 'conflict-' . $name;
                $bucket = fileman_Buckets::fetchField($bucketId, 'name');
            }
        }
        if (!$newVersion) {
            $fh = $bucket ? fileman_Files::absorbStr($data, $bucket, $name, true) : null;
            if (!$fh) return array('reason' => 'save_failed', 'error' => aida_Commands::name('drafts.save') . ': could not create the file. The draft is still open.', 'written' => false) + $extra;
            if ($conflict === 'changed') {
                $extra['conflict'] = $conflict;
            }
            $saved = fileman_Files::fetchByFh($fh);
            $dataId = $saved->dataId ?? null;
            $name = $saved->name ?? $name;
        }
        $updated = null;
        if ($format === 'xlsx' && isset($content['xlsxDataId']) && $dataId) {
            $updated = aida_utility_XlsxDraft::afterSave($content, $fh, $dataId);
        }
        $store::markSaved($rec, $fh, $name, $dataId, $updated);

        return array('fileHandle' => $fh, 'newVersion' => $newVersion) + $extra;
    }


    /** Черновата се запазва в разговора, докато потребителят реши дали иска копие. */
    private static function copyOnly($extra, $conflict, $message)
    {
        return array('error' => aida_Commands::name('drafts.save') . ": {$message} No file written. The draft is intact.", 'reason' => 'conflict',
            'conflict' => $conflict, 'written' => false) + $extra;
    }


    /**
     * Обзор на черновата; previewTruncated: има още
     *
     * @param stdClass $rec
     * @param array    $content
     * @param bool     $withPreview
     *
     * @return array
     */
    protected static function describe($rec, $content, $withPreview)
    {
        if (($rec->kind ?? null) === 'spreadsheet') {
            $res = array('sheets' => aida_utility_SpreadsheetDraft::summary($content));
            if ($withPreview) {
                $preview = aida_utility_SpreadsheetDraft::read($content, $content['sheets'][0]['name'], null, 20);
                if (!isset($preview['error']) && $res['sheets'][0]['cells']) {
                    $res['preview'] = $preview['table'];
                    if ($preview['truncated']) $res['previewTruncated'] = true;
                }
            }

            return $res;
        }

        $res = aida_utility_TextDraft::summary($content);
        if ($withPreview && $res['lines']) {
            $preview = aida_utility_TextDraft::read($content, 1, null, 40);
            $res['preview'] = $preview['text'];
            if ($preview['truncated']) $res['previewTruncated'] = true;
            if (!empty($preview['shortenedLines'])) {
                $res['shortenedLines'] = $preview['shortenedLines'];
                $res['shortenedNote'] = $preview['shortenedNote'];
            }
        }

        return $res;
    }


    /**
     * Зарежда съществуващ файл като съдържание на чернова
     *
     * @param string   $kind
     * @param stdClass $fileRec
     *
     * @return array - ['content' => ...] или ['error' => ...]
     */
    protected static function loadFile($kind, $fileRec)
    {
        $name = (string) ($fileRec->name ?? '');
        $fh = $fileRec->fileHnd ?? '';
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($kind === 'text') {
            if (in_array($ext, array_merge(self::OOXML_INPUTS, self::ODF_INPUTS, array('xls', 'xlsb', 'doc', 'docx', 'odt', 'ott', 'odp', 'otp', 'pdf', 'zip', 'png', 'jpg', 'jpeg', 'gif')), true)) {
                return array('error' => "A .{$ext} file cannot be opened as plain text. Use kind=spreadsheet for supported tables or " . aida_Commands::name('files.get') . " to read documents.");
            }
            $text = fileman_Files::getContent($fh);
            if ($text === false) return array('error' => 'The file content could not be read.');
            if (!preg_match('//u', $text) || strpos($text, "\0") !== false) return array('error' => 'The file is not UTF-8 text; open it as a spreadsheet or use ' . aida_Commands::name('files.get') . '.');

            return array('content' => aida_utility_TextDraft::fromText($text));
        }

        if (in_array($ext, self::ODF_INPUTS, true)) {
            $path = fileman_Files::fetchByFh($fh, 'path');

            return aida_utility_Ods::read($path ?: '', $ext === 'fods');
        }
        if ($ext === 'xls') return self::readLegacySpreadsheet($fileRec);
        if ($ext === 'xlsx') {
            $dataId = $fileRec->dataId ?? null;
            $path = $dataId ? (fileman_Data::fetch($dataId)->path ?? '') : '';

            return aida_utility_XlsxDraft::read($path, $dataId);
        }
        if (in_array($ext, self::OOXML_INPUTS, true)) {
            $sheets = self::readXlsx($fileRec);
            if (isset($sheets['error'])) return $sheets;

            return array('content' => aida_utility_SpreadsheetDraft::fromRows($sheets));
        }
        if (in_array($ext, array('csv', 'txt', 'tsv'), true)) {
            $csv = fileman_Files::getContent($fh);
            if ($csv === false) return array('error' => 'The file content could not be read.');
            if (!preg_match('//u', $csv)) return array('error' => 'The file is not UTF-8 text.');
            $rows = aida_utility_SpreadsheetDraft::parseCsv($csv);
            $base = pathinfo($name, PATHINFO_FILENAME);

            return array('content' => aida_utility_SpreadsheetDraft::fromRows(array(($base !== '' ? $base : 'Sheet1') => $rows)));
        }

        return array('error' => "Cannot open .{$ext} as a spreadsheet draft. Supported: XLSX, XLSM, XLTX, XLTM, ODS, OTS, FODS, CSV, TXT, TSV; XLS requires an office converter. Use " . aida_Commands::name('files.get') . " only if you need to read another document format.");
    }


    /**
     * Чете листовете на xlsx файл
     *
     * @param stdClass $fileRec
     *
     * @return array - име на лист => редове, или ['error' => ...]
     */
    protected static function readXlsx($fileRec)
    {
        $path = fileman_Files::fetchByFh($fileRec->fileHnd ?? '', 'path');
        if (!$path || !is_file($path)) return array('error' => 'The file content could not be read.');
        $reader = msoffice_Excel::getReaderClass();
        $xlsx = $reader::parse($path);
        if (!$xlsx) return array('error' => 'The xlsx file could not be parsed: ' . $reader::parseError());

        $sheets = array();
        foreach ($xlsx->sheetNames() as $index => $sheetName) {
            $rows = $xlsx->worksheet($index) === false ? false : $xlsx->rows($index);
            if (!is_array($rows)) return array('error' => "The worksheet \"{$sheetName}\" could not be read. No draft was created.");
            $sheets[$sheetName] = $rows;
        }
        if (!countR($sheets)) return array('error' => 'The xlsx file has no sheets.');

        return $sheets;
    }


    /**
     * Старият Excel формат минава през настроения bgERP офис конвертор към ODS.
     */
    protected static function readLegacySpreadsheet($fileRec)
    {
        if (!core_Packs::isInstalled('docoffice')) {
            return array('error' => 'XLS import requires an installed and configured docoffice converter. Save a copy as XLSX or ODS and open that copy.');
        }
        $conf = core_Packs::getConfig('docoffice');
        $class = $conf->OFFICE_CONVERTER_CLASS ?? null;
        if (!$class || !cls::load($class, true)) {
            return array('error' => 'No office converter is configured for XLS import. Save a copy as XLSX or ODS.');
        }
        $path = null;
        try {
            $converter = cls::getInterface('docoffice_ConverterIntf', $class);
            // Собствен тип: грешка при импорт не замества индексите за потребителския преглед.
            $params = array('asynch' => false, 'callBack' => null, 'outType' => null,
                'type' => 'aiSpreadsheetDraft', 'dataId' => $fileRec->dataId ?? null, 'createdBy' => core_Users::getCurrent('id'));
            $path = $converter->convertDoc($fileRec->fileHnd ?? '', 'ods', $params);
            if (!$path || !is_file($path)) {
                return array('error' => 'The office converter could not read this XLS file. Check the converter or supply an XLSX/ODS copy.');
            }

            return aida_utility_Ods::read($path);
        } finally {
            if ($path && is_file($path)) {
                $tempConf = core_Packs::getConfig('fconv');
                $tempRoot = realpath($tempConf->FCONV_TEMP_PATH ?? '');
                $directory = realpath(dirname($path));
                if ($tempRoot && $directory && dirname($directory) === $tempRoot) core_Os::deleteDir($directory);
            }
        }
    }


    /** При конфликт четем точно отворената версия, независимо от последния запис на черновата. */
    private static function xlsxSource($fh, $dataId)
    {
        $file = fileman_Files::fetchByFh($fh);
        if ($file && ($file->dataId ?? null) != $dataId && !preg_match(self::VERSION_SUFFIX, $fh)) {
            foreach (fileman_Versions::getList($fh) as $version => $rec) {
                if (($rec->dataId ?? null) == $dataId) {
                    $file = fileman_Files::fetchByFh($fh . '-' . $version);
                    break;
                }
            }
        }
        if (!$file || !fileman_Files::haveRightFor('single', $file)) return null;
        // При обединени записи първоначалните данни вече нямат отделен номер.
        // Само вътрешен потребител с право върху файла може да довърши такова копие.
        if (($file->dataId ?? null) != $dataId && !core_Users::isPowerUser()) return null;

        $path = fileman_Data::fetch($dataId)->path ?? '';

        return is_file($path) && is_readable($path) ? $path : null;
    }


    /** Манипулаторът на текущия файл за стара версия X-N. */
    private static function currentHandle($fileRec, $fh)
    {
        return (string) ($fileRec->_fileHnd ?? preg_replace(self::VERSION_SUFFIX, '', (string) $fh));
    }


    /**
     * Разделителят за csv от настройките на пакета csv
     *
     * @return string
     */
    protected static function csvDelimiter()
    {
        if (!class_exists('csv_Setup') || !defined('CSV_DELIMITER')) return ',';
        $delimiter = str_replace(array('&comma;', 'semicolon', 'colon', '&vert;', '&Tab;', 'comma', 'vertical'), array(',', ';', ':', '|', "\t", ',', '|'), csv_Setup::get('DELIMITER'));
        if (strlen($delimiter) > 1) {
            $delimiter = html_entity_decode($delimiter, ENT_COMPAT | ENT_HTML401, 'UTF-8');
        }

        return strlen($delimiter) === 1 ? $delimiter : ',';
    }
}
