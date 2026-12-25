<?php


/**
 * Команди за файловете: съдържание, търсене в текста и записани метаданни. Връщат данни; указанията за модела са в smart.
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
            'files.search' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('search' => $list, 'folderHandle' => $text, 'scope' => $text, 'limit' => $int, 'start' => $int, 'force' => array('type' => 'boolean')),
                    'required'   => array('search'),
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
