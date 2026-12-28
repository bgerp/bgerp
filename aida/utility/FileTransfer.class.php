<?php


/**
 * Пренася файлове между инсталацията и сървъра на Аида
 *
 * Файлът тръгва само по команда и с правата на питащия. Частите минават по връзката на въпроса, а прекъснатият
 * пренос продължава оттам, докъдето е стигнал. Съдържанието се познава по SHA-256 и не се праща втори път.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_FileTransfer
{
    /** Най-големият файл в байтове */
    const MAX_SIZE = 104857600;


    /** Размерът на една част; в заявката тя е с една трета по-голяма */
    const CHUNK = 1048576;


    /** Колко секунди преноси една команда: след нея и другите команди на въпроса стигат до ред */
    const SECONDS = 40;


    /** Паузите в секунди преди нов опит при прекъсната връзка */
    const RETRY = array(1, 2, 4);


    /** Папката във временната директория за недовършените файлове от сървъра */
    const DIR = 'aidaFiles';


    /** Дни, в които недовършеният файл се пази */
    const KEEP_DAYS = 1;


    /**
     * Праща файл на инсталацията към сървъра
     *
     * @param array    $args fh и extensions - позволените разширения
     * @param callable $call операция към сървъра (име, параметри) => result или error
     *
     * @return array file (хендлър, име, размер, sha256), received - колко байта има сървърът; или грешка
     */
    public static function send($args, $call)
    {
        $rec = aida_utility_FileInfo::fetchReadable(trim($args['fh']));
        if (!$rec) return aida_Commands::error('not_found', 'File not found or access denied.');
        fileman_FileSafety::requireAllowed($rec);
        $name = (string) $rec->name;
        $extensions = array_filter((array) ($args['extensions'] ?? array()), 'is_string');
        if ($extensions && !in_array(strtolower(fileman_Files::getExt($name)), $extensions, true)) {
            return aida_Commands::error('invalid_params', "File '{$name}' is not of a supported type. Expected: " . implode(', ', $extensions) . '.', array('reason' => 'unsupported_format'));
        }
        $path = empty($rec->dataId) ? null : fileman_Data::fetchField($rec->dataId, 'path');
        if (!$path || !is_readable($path)) return aida_Commands::error('failed', "The content of file '{$name}' is not available.", array('reason' => 'file_unavailable'));
        $size = (int) filesize($path);
        if (!$size) return aida_Commands::error('failed', "File '{$name}' is empty.", array('reason' => 'file_unavailable'));
        if ($size > self::MAX_SIZE) {
            return aida_Commands::error('failed', "File '{$name}' is " . self::mb($size) . '. Files up to ' . self::mb(self::MAX_SIZE) . ' can be processed.', array('reason' => 'file_too_large'));
        }

        $sha256 = hash_file('sha256', $path);
        $file = array('fileHandle' => $rec->fileHnd, 'name' => $name, 'size' => $size, 'sha256' => $sha256);
        $stopAt = microtime(true) + self::SECONDS;
        $res = self::ask($call, 'files.put', array('sha256' => $sha256, 'size' => $size));
        if (isset($res['error'])) return $res;
        $handle = fopen($path, 'rb');
        try {
            while (($received = (int) $res['received']) < $size && microtime(true) < $stopAt) {
                fseek($handle, $received);
                $data = (string) fread($handle, self::CHUNK);
                if ($data === '') return aida_Commands::error('failed', "File '{$name}' could not be read.", array('reason' => 'file_unavailable'));
                $res = self::ask($call, 'files.put', array('sha256' => $sha256, 'size' => $size, 'offset' => $received, 'data' => base64_encode($data)));
                if (isset($res['error'])) return $res;
            }
        } finally {
            fclose($handle);
        }

        return array('file' => $file, 'received' => (int) $res['received']);
    }


    /**
     * Взема готов файл от сървъра и го записва при файловете от разговорите
     *
     * @param array    $args name, sha256 и size
     * @param callable $call виж send()
     *
     * @return array fileHandle или, докато не е пристигнал целият, received; или грешка
     */
    public static function receive($args, $call)
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $args['sha256']) || $args['size'] < 1 || $args['size'] > self::MAX_SIZE) {
            return aida_Commands::error('invalid_params', 'Expected sha256 and size up to ' . self::mb(self::MAX_SIZE) . '.');
        }
        $ext = strtolower(pathinfo($args['name'], PATHINFO_EXTENSION));
        $name = $ext === '' ? array('error' => 'The file name has no extension.') : aida_utility_FileInfo::cleanName($args['name'], $ext, 'file');
        if (is_array($name)) return aida_Commands::error('invalid_params', $name['error']);

        $dir = EF_TEMP_PATH . '/' . self::DIR;
        core_Os::requireDir($dir);
        core_Os::deleteOldFiles($dir, self::KEEP_DAYS * 86400);
        // Всеки потребител довършва само своя файл
        $path = $dir . '/' . core_Users::getCurrent() . '_' . $args['sha256'];
        $handle = fopen($path, 'c+b');
        try {
            if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) return aida_Commands::error('unavailable', 'The same file is being received now.');
            $stopAt = microtime(true) + self::SECONDS;
            fseek($handle, 0, SEEK_END);
            while (($received = ftell($handle)) < $args['size']) {
                if (microtime(true) >= $stopAt) return array('received' => $received);
                $res = self::ask($call, 'files.get', array('sha256' => $args['sha256'], 'offset' => $received));
                if (isset($res['error'])) return $res;
                $data = base64_decode((string) ($res['data'] ?? ''), true);
                if ($data === false || $data === '' || fwrite($handle, $data) !== strlen($data)) return aida_Commands::error('failed', 'The file could not be written.');
            }
            fflush($handle);
            if (!hash_equals($args['sha256'], self::hash($handle))) {
                ftruncate($handle, 0);

                return aida_Commands::error('failed', 'The file was damaged on the way and was not saved.');
            }
        } finally {
            if ($handle) fclose($handle);
        }
        try {
            $fh = fileman::absorb($path, 'aiDialogs', $name);
        } finally {
            @unlink($path);
        }

        return $fh ? array('fileHandle' => $fh) : aida_Commands::error('failed', 'The file could not be saved.');
    }


    /** SHA-256 на отворен файл: заключеният под Windows не се чете по име */
    public static function hash($handle)
    {
        rewind($handle);
        $context = hash_init('sha256');
        hash_update_stream($context, $handle);

        return hash_final($context);
    }


    /** Операция към сървъра; временните откази се опитват пак */
    protected static function ask($call, $operation, $params)
    {
        foreach (array_merge(self::RETRY, array(null)) as $pause) {
            $res = call_user_func($call, $operation, $params);
            if (is_array($res['result'] ?? null)) return $res['result'];
            if (empty($res['error']['retryable']) || $pause === null) break;
            sleep($pause);
        }
        $code = (string) ($res['error']['code'] ?? 'bad_response');
        $messages = array('file_too_large' => 'The file is larger than the server accepts.', 'no_space' => 'The server has no space for more files now.', 'conflict' => 'The question has already finished.');

        return aida_Commands::error('unavailable', $messages[$code] ?? "The file could not be transferred ({$code}).", array('reason' => $code));
    }


    protected static function mb($size)
    {
        return round($size / 1048576, 1) . ' MB';
    }
}
