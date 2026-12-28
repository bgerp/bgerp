<?php


/**
 * Команди за файловете: съдържание, търсене в текста и записани метаданни. Връщат данни.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Files
{
    /** Колко знака се връщат без изрично искане */
    const DEFAULT_LENGTH = 10000;


    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $int = array('type' => 'integer');
        $list = array('type' => 'array');

        return array(
            'files.get' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('fh' => $text, 'format' => $text, 'maxContentLength' => $int, 'offset' => $int, 'match' => $text),
                    'required'   => array('fh'),
                ),
            ),
            // Праща файла на сървъра; големият - с няколко команди (виж aida_utility_FileTransfer)
            'files.send' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('fh' => $text, 'extensions' => $list),
                    'required'   => array('fh'),
                ),
            ),
            // Взема готов файл от сървъра
            'files.receive' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('name' => $text, 'sha256' => $text, 'size' => $int),
                    'required'   => array('name', 'sha256', 'size'),
                ),
            ),
            'files.search' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('search' => $list, 'folderHandle' => $text, 'scope' => $text, 'limit' => $int, 'start' => $int, 'force' => array('type' => 'boolean'),
                        'fileTypes' => $list, 'minSizeMb' => array('type' => 'number'), 'maxSizeMb' => array('type' => 'number')),
                ),
            ),
            // Точно едно от docHandle и fh
            'files.getSourceMetadata' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'fh' => $text, 'keys' => $list, 'offset' => $int, 'maxContentLength' => $int),
                ),
            ),
            'files.listArchive' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('fh' => $text, 'offset' => $int, 'limit' => $int, 'password' => $text),
                    'required'   => array('fh'),
                ),
            ),
            'files.extractArchive' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('fh' => $text, 'entryIds' => $list, 'password' => $text),
                    'required'   => array('fh', 'entryIds'),
                ),
            ),
            // Без fh - нов архив. files: fh и path; променя се копие, а не самият архив
            'files.writeArchive' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('fh' => $text, 'file_name' => $text, 'files' => $list, 'remove' => $list, 'password' => $text, 'new_password' => $text),
                ),
            ),
            'files.getVersionNotes' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array('type' => 'object', 'properties' => array('fh' => $text), 'required' => array('fh')),
            ),
            'files.addVersionNote' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('versionHandle' => $text, 'revision' => $text, 'text' => $text),
                    'required'   => array('versionHandle', 'revision', 'text'),
                ),
            ),
            'files.addOfficeComment' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'eurooffice',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('fh' => $text, 'commentRevision' => $text, 'text' => $text, 'replyTo' => $text, 'sheet' => $text,
                        'cell' => $text, 'quote' => $text, 'paragraph' => $int),
                    'required'   => array('fh', 'commentRevision', 'text'),
                ),
            ),
            // Който има линка, вижда файла до изтичането му
            'files.createViewLink' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'proofview',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('fh' => $text, 'displayName' => $text, 'validForSeconds' => $int),
                    'required'   => array('fh'),
                ),
            ),
            'files.readForm' => array(
                'version' => 1,
                'write'   => false,
                'packs'   => 'pdfform',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('fh' => $text, 'page' => $int),
                    'required'   => array('fh'),
                ),
            ),
            // Нов файл в друг формат, с програмите на тази инсталация
            'files.convert' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('fh' => $text, 'format' => $text, 'file_name' => $text, 'page' => $int, 'colorMode' => $text, 'embedProfile' => array('type' => 'boolean')),
                    'required'   => array('fh', 'format'),
                ),
            ),
            'files.htmlToPdf' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'doc',
                'params'  => array('type' => 'object', 'properties' => array('html_content' => $text, 'file_name' => $text), 'required' => array('html_content')),
            ),
            'files.htmlToWord' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'docoffice',
                'params'  => array('type' => 'object', 'properties' => array('html_content' => $text, 'file_name' => $text), 'required' => array('html_content')),
            ),
            // Попълва нов файл. fields: име => стойност; items: какво да се напише на страниците (виж pdfform_Api::fill())
            'files.fillForm' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'pdfform',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('fh' => $text, 'fields' => array('type' => 'object'), 'items' => $list, 'flatten' => array('type' => 'boolean'), 'file_name' => $text),
                    'required'   => array('fh'),
                ),
            ),
        );
    }


    /**
     * Изпълнява команда с проверени аргументи
     *
     * @param string $command
     * @param array  $args
     * @param array  $context
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        $res = $this->work($command, $args, $context);
        if ($res !== null) return $res;

        Mode::push('textDateFormat', 'Y-m-d');
        try {
            switch ($command) {
                case 'files.search':

                    return aida_utility_FileSearch::search($args);
                case 'files.getSourceMetadata':

                    return aida_utility_SourceMetadata::read($args);
                default:

                    return $this->getFile($args);
            }
        } catch (core_exception_Expect $e) {
            wp('AIDA_FILES_ERR', $e);
            log_System::logErr('AIDA_FILES_ERR:' . $e->getMessage());

            return aida_Commands::error('failed', 'A problem occurred while retrieving the information');
        } finally {
            Mode::pop('textDateFormat');
        }
    }


    /**
     * Архиви, бележки към версиите, коментари в Office, линкове за разглеждане и формуляри; null - друга команда
     *
     * @return array|null
     */
    protected function work($command, $args, $context)
    {
        if (in_array($command, array('files.send', 'files.receive'), true)) {
            // Без сървър няма накъде да се пренася
            if (empty($context['transfer'])) return aida_Commands::error('unavailable', 'Files are transferred only to a remote server.');

            return $command === 'files.send' ? aida_utility_FileTransfer::send($args, $context['transfer']) : aida_utility_FileTransfer::receive($args, $context['transfer']);
        }
        $converter = $context['converter'] ?? 'aida_utility_FileConverter';
        $run = array(
            'files.listArchive' => function () use ($args) { return aida_utility_Archive::run($args); },
            'files.extractArchive' => function () use ($args, $context) { return aida_utility_Archive::run($args, true, isset($context['archiveLimits']) ? call_user_func($context['archiveLimits']) : array()); },
            'files.writeArchive' => function () use ($args) { return aida_utility_ArchiveWriter::run($args); },
            'files.getVersionNotes' => function () use ($args) { return aida_utility_FileVersionNotes::read($args); },
            'files.addVersionNote' => function () use ($args) { return aida_utility_FileVersionNotes::add($args); },
            'files.addOfficeComment' => function () use ($args) { return aida_utility_OfficeCommentWriter::add($args); },
            'files.createViewLink' => function () use ($args) { return self::createViewLink($args); },
            'files.convert' => function () use ($args, $converter) { return $converter::convert($args['fh'], $args['format'], $args['file_name'] ?? null, $args); },
            'files.htmlToPdf' => function () use ($args, $converter) { return $converter::htmlToPdf($args['html_content'], $args['file_name'] ?? null); },
            'files.htmlToWord' => function () use ($args, $converter) { return $converter::htmlToWord($args['html_content'], $args['file_name'] ?? null); },
            'files.readForm' => function () use ($args) { return aida_utility_PdfForms::read($args); },
            'files.fillForm' => function () use ($args) { return aida_utility_PdfForms::fill($args); },
        )[$command] ?? null;
        if (!$run) return null;

        return aida_utility_CurrentContext::run(null, function () use ($run) {
            return aida_Commands::fromRefusal($run());
        }, $this->getCommands()[$command]['write']);
    }


    /**
     * Линк с изтичащ срок за разглеждане на файла
     *
     * @return array данните на линка или error и reason
     */
    protected static function createViewLink($args)
    {
        $rec = fileman_Files::fetchByFh($args['fh']);
        if (!$rec) return array('error' => 'File not found: ' . $args['fh'], 'reason' => 'file_not_found');
        $res = proofview_Links::issue($rec, $args['validForSeconds'] ?? proofview_Links::DEFAULT_TTL, $args['displayName'] ?? null);

        return isset($res['error']) ? $res + array('reason' => 'failed') : $res;
    }


    /**
     * Описанието на файла и порция от съдържанието му
     *
     * @return array file (описанието и състоянието на съдържанието), offset, part (порцията) или excerpts (участъците около match); или грешка
     */
    protected function getFile($params)
    {
        $format = $params['format'] ?? 'markdown';
        if ($format === 'comments' && !aida_utility_OfficeComments::isActive()) {
            return aida_Commands::error('unavailable', 'This file format option is unavailable.', array('stage' => 'setup'));
        }
        $fh = trim($params['fh']);
        if ($fh === '') return aida_Commands::error('invalid_params', 'Missing parameter "fh"');
        $fileRec = fileman_Files::fetchByFh($fh);
        if (empty($fileRec) || !fileman_Files::haveRightFor('single', $fileRec)) return aida_Commands::error('not_found', 'File not found or access denied.');
        if ($format === 'comments') {
            if (!fileman_Files::haveRightFor('download', $fileRec)) {
                return aida_Commands::error('forbidden', 'Reading embedded comments requires download access to this file version.', array('stage' => 'access'));
            }
            // Текущата версия може да е поискана изрично по номер. Пазим го и за следващата порция.
            if ($fh !== ($fileRec->fileHnd ?? '')) {
                $fileRec = clone $fileRec;
                $fileRec->fileHnd = $fh;
            }
        } elseif (!in_array($format, array('markdown', 'text', 'raw', 'file'), true)) {
            return aida_Commands::error('invalid_params', 'Invalid format. Use markdown, text, raw or file.');
        }

        $match = trim($params['match'] ?? '');
        if ($match !== '' && aida_utility_TextParts::matchRegex($match, $matchError) === null) return aida_Commands::error('invalid_params', $matchError);

        return self::readFile($fileRec, $format, max(0, $params['offset'] ?? 0), !empty($params['maxContentLength']) ? max(1, $params['maxContentLength']) : self::DEFAULT_LENGTH, $match);
    }


    /**
     * Чете файл, до който достъпът вече е проверен
     */
    public static function readFile($fileRec, $format, $offset, $maxLength, $match)
    {
        $file = aida_utility_FileInfo::describe($fileRec);
        $file['size'] = str_replace('&nbsp;', ' ', core_Type::getByName('fileman_FileSize')->toVerbal($fileRec->fileLen ?? 0));
        $file['createdOn'] = !empty($fileRec->createdOn) ? dt::mysql2verbal($fileRec->createdOn, 'Y-m-d H:i:s', null, false) : '';
        $file['createdBy'] = core_Users::getNick($fileRec->createdBy ?? null);
        $file = $format === 'comments' ? array_merge($file, aida_utility_OfficeComments::read($fileRec)) : aida_utility_FileContent::read($file, $format);

        // Целият текст не се връща: само поисканото от него
        $content = $file['content'];
        $hasContent = is_string($content) && $content !== '';
        $file['content'] = $hasContent ? '' : null;

        return array('file' => $file, 'offset' => $offset,
            'part' => $hasContent && $match === '' ? aida_utility_TextParts::slice($content, $offset, $maxLength) : null,
            'excerpts' => $hasContent && $match !== '' ? aida_utility_TextParts::excerpts($content, $match, $offset, $maxLength) : null);
    }
}
