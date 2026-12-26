<?php


/**
 * Build a separate ZIP or 7z from accessible files. Publish only after 7-Zip verifies it
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ArchiveWriter
{
    /** Кофа за готовия архив */
    const BUCKET = 'exportFiles';


    /**
     * @param array $params
     *
     * @return array fileHandle or error
     */
    public static function run($params)
    {
        $dir = fileman_Files::getTempPath();
        try {
            $files = $params['files'] ?? array();
            $remove = $params['remove'] ?? array();
            if (!is_array($files) || !is_array($remove) || count($files) + count($remove) > aida_utility_Archive::MAX_FILES) {
                throw new InvalidArgumentException('Supply up to 100 file additions and removals in a call.');
            }
            $source = isset($params['fh']) ? self::file($params['fh']) : null;
            $name = $params['file_name'] ?? ($source ? pathinfo($source->name, PATHINFO_FILENAME) . '_edited.' . pathinfo($source->name, PATHINFO_EXTENSION) : 'archive.zip');
            if (!is_string($name)) throw new InvalidArgumentException('file_name must be a ZIP or 7z file name.');
            $format = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($format, array('zip', '7z'), true)) throw new InvalidArgumentException('Choose a .zip or .7z output file name.');
            $name = aida_utility_FileInfo::cleanName($name, $format, 'archive', true);
            if (is_array($name)) return $name;
            $password = $params['password'] ?? '';
            $newPassword = $params['new_password'] ?? null;
            foreach (array($password, $newPassword) as $p) {
                if ($p !== null && (!is_string($p) || strpbrk($p, "\0\r\n") !== false)) {
                    throw new InvalidArgumentException('Passwords must be single-line text.');
                }
            }
            if ($newPassword === '') throw new InvalidArgumentException('new_password must be nonempty. Omit it to preserve protection.');
            if (!$source && !$files) throw new InvalidArgumentException('A new archive needs at least one source file.');

            $entries = array();
            $oldFormat = $oldPath = null;
            if ($source) {
                $oldFormat = strtolower(pathinfo($source->name, PATHINFO_EXTENSION));
                if (!in_array($oldFormat, array('zip', '7z'), true)) throw new InvalidArgumentException('Only ZIP and 7z archives can be edited.');
                if (!$files && !$remove && $newPassword === null && $format === $oldFormat) throw new InvalidArgumentException('Supply files, remove paths or new_password.');
                $oldPath = fileman_Files::fetchByFh($source->fileHnd, 'path');
                $entries = self::entries($oldPath, $oldFormat, $password);
                $encrypted = in_array(true, array_column($entries, 'encrypted'), true);
                if ($encrypted && $password === '') throw new InvalidArgumentException('Supply password to edit the encrypted source archive.');
                if (array_sum(array_column($entries, 'size')) > aida_utility_Archive::MAX_BYTES) throw new InvalidArgumentException('Source archive exceeds the expanded size limit.');
                if ($encrypted) self::command('verify source password', array_merge(array('t', '-t' . $oldFormat), self::auth($password), array('--', $oldPath)), null, $password);
            }
            foreach ($remove as $index => $path) {
                $path = self::memberPath($path);
                $remove[$index] = $path;
                if (!isset($entries[$path])) throw new InvalidArgumentException("Cannot remove missing member: {$path}");
                if ($entries[$path]['directory']) throw new InvalidArgumentException('Remove individual files by exact path.');
                unset($entries[$path]);
            }
            $additions = array();
            foreach ($files as $item) {
                $rec = self::file($item['fh'] ?? null);
                $path = self::memberPath($item['path'] ?? $rec->name);
                if (isset($entries[$path])) throw new InvalidArgumentException("Duplicate member: {$path}. To replace it, also list it in remove.");
                $input = fileman_Files::fetchByFh($rec->fileHnd, 'path');
                if (!$input || !is_file($input)) throw new InvalidArgumentException("Cannot read the added file for {$path}.");
                $entries[$path] = array('directory' => false, 'size' => filesize($input));
                $additions[$path] = $input;
            }
            self::checkMemberPaths($entries);
            $members = $dir . '/members';
            if (!mkdir($members, 0700)) throw new RuntimeException('Cannot create the staging directory.');
            $output = $dir . '/result.' . $format;
            $outPassword = $newPassword ?? $password;
            // Ordinary edits keep untouched compressed entries and their metadata. Rekeying must rewrite every member.
            $update = $source && $format === $oldFormat && $newPassword === null;
            if ($update) {
                if (!copy($oldPath, $output)) throw new RuntimeException('Cannot copy the source archive.');
                if ($remove) self::command('remove', array_merge(array('d', '-t' . $format), self::auth($password), array('--', $output), $remove), $members, $password);
            }
            self::stageMembers($entries, $additions, $members, $update, $oldPath, $oldFormat, $password);
            if (!$update || $additions) {
                $args = array('a', '-t' . $format, '-mx=3');
                if ($outPassword !== '') $args[] = $format === '7z' ? '-mhe=on' : '-mem=AES256';
                self::command('compress', array_merge($args, self::auth($outPassword), array('--', $output, '.')), $members, $outPassword);
            }
            self::command('verify', array_merge(array('t', '-t' . $format), self::auth($outPassword), array('--', $output)), $members, $outPassword);
            self::verifyMembers($output, $format, $outPassword, $entries, $newPassword !== null);
            $fh = fileman_Files::absorb($output, self::BUCKET, $name);
            if (!$fh) throw new RuntimeException('The file was not created.');

            return array('fileHandle' => $fh);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return array('error' => aida_Commands::name('files.writeArchive') . ': ' . mb_substr($e->getMessage(), 0, 900)) + ($e instanceof InvalidArgumentException ? array() : array('reason' => 'failed'));
        } finally {
            $work = realpath($dir);
            if ($work && dirname($work) === realpath(fileman_Files::getTempDir())) core_Os::deleteDirectory($work);
        }
    }


    private static function checkMemberPaths($entries)
    {
        $total = 0;
        $paths = array();
        foreach ($entries as $path => $entry) {
            // Account for implicit directories as well on case-insensitive file systems.
            $prefix = '';
            foreach (explode('/', (string) $path) as $part) {
                $prefix .= ($prefix === '' ? '' : '/') . $part;
                $key = mb_strtolower($prefix, 'UTF-8');
                $directory = $prefix !== (string) $path || $entry['directory'];
                if (isset($paths[$key]) && $paths[$key] !== array($prefix, $directory)) {
                    throw new InvalidArgumentException("Conflicting member paths: {$prefix}.");
                }
                $paths[$key] = array($prefix, $directory);
            }
            $total += $entry['size'];
            if ($total > aida_utility_Archive::MAX_BYTES) throw new InvalidArgumentException('Archive exceeds the expanded size limit.');
        }
    }


    private static function stageMembers($entries, $additions, $members, $update, $oldPath, $oldFormat, $password)
    {
        foreach ($entries as $path => $entry) {
            if ($update && !isset($additions[$path])) continue;
            $target = $members . '/' . $path;
            $parent = $entry['directory'] ? $target : dirname($target);
            if (!is_dir($parent) && !mkdir($parent, 0700, true)) throw new RuntimeException("Cannot stage directory for {$path}.");
            if ($entry['directory']) continue;
            if (isset($additions[$path])) {
                if (!copy($additions[$path], $target)) throw new RuntimeException("Cannot stage added file {$path}.");
            } else {
                // 7-Zip writes only the selected bytes to stdout; it never creates paths from an untrusted archive.
                self::command('read member ' . $path, array_merge(array('x', '-so', '-t' . $oldFormat), self::auth($password),
                    array('--', $oldPath, (string) $path)), $members, $password, $target, $entry['size']);
                clearstatcache(true, $target);
                if (filesize($target) !== $entry['size']) throw new RuntimeException("Incomplete source member: {$path}.");
            }
        }
    }


    private static function verifyMembers($output, $format, $outPassword, $entries, $checkEncryption)
    {
        $actual = self::entries($output, $format, $outPassword);
        foreach ($entries as $path => $entry) {
            if (!isset($actual[$path]) || $actual[$path]['size'] !== $entry['size'] || $actual[$path]['directory'] !== $entry['directory']) {
                throw new RuntimeException("Verification failed for member: {$path}.");
            }
            if ($checkEncryption && $entry['size'] && !$actual[$path]['encrypted']) throw new RuntimeException("Unencrypted output member: {$path}.");
            unset($actual[$path]);
        }
        foreach ($actual as $path => $entry) {
            if (!$entry['directory']) throw new RuntimeException("Unexpected file in output: {$path}.");
        }
    }


    private static function file($fh)
    {
        $rec = is_string($fh) && $fh !== '' ? fileman_Files::fetchByFh($fh) : null;
        if (!$rec || !fileman_Files::haveRightFor('single', $rec)) throw new InvalidArgumentException('Source file not found or access denied.');

        return $rec;
    }


    /** Accept portable relative paths that identify one regular file or directory. */
    private static function memberPath($path)
    {
        if (!is_string($path) || $path === '' || !preg_match('//u', $path) || strlen($path) > 1024) throw new InvalidArgumentException('Invalid member path.');
        $path = str_replace('\\', '/', $path);
        foreach (explode('/', $path) as $component) {
            if ($component === '' || preg_match('/[\x00-\x1f\x7f:*?"<>|]|[. ]$|^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\.|$)/i', $component)) {
                throw new InvalidArgumentException('Unsupported archive member path: ' . mb_substr($path, 0, 150));
            }
        }

        return $path;
    }


    private static function entries($path, $format, $password)
    {
        $listing = self::command('list', array_merge(array('l', '-slt', '-ba', '-t' . $format), self::auth($password), array('--', $path)), null, $password);
        $entries = array();
        foreach (preg_split('/(?:\r?\n){2,}/', rtrim($listing, "\r\n"), -1, PREG_SPLIT_NO_EMPTY) as $block) {
            $fields = array();
            foreach (preg_split('/\r?\n/', $block) as $line) {
                $parts = explode(' = ', $line, 2);
                if (count($parts) !== 2 || isset($fields[$parts[0]])) throw new RuntimeException('Ambiguous 7-Zip member listing.');
                $fields[$parts[0]] = $parts[1];
            }
            $name = self::memberPath($fields['Path'] ?? null);
            if (isset($entries[$name]) || !ctype_digit($fields['Size'] ?? '')) throw new RuntimeException("Duplicate member or invalid size: {$name}.");
            $attributes = $fields['Attributes'] ?? '';
            if (!empty($fields['Symbolic Link']) || !empty($fields['Hard Link']) || preg_match('/L|(?:^|\s)[lbcps][rwx-]{9}/', $attributes)) {
                throw new RuntimeException("Cannot repack special member: {$name}.");
            }
            $entries[$name] = array('directory' => ($fields['Folder'] ?? '') === '+' || substr($attributes, 0, 1) === 'D',
                'encrypted' => ($fields['Encrypted'] ?? '') === '+', 'size' => (int) $fields['Size']);
        }

        return $entries;
    }


    private static function auth($password)
    {
        return $password === '' ? array() : array('-p' . $password);
    }


    private static function command($stage, $args, $cwd, $password, $output = null, $limit = aida_utility_Process::MAX_OUTPUT_BYTES)
    {
        $exe = trim((string) archive_Setup::get_ARCHIVE_7Z_PATH(), '"');
        $command = array_merge(array($exe, $args[0], '-y', '-spd', '-ssc', '-sccUTF-8'), array_slice($args, 1));
        // Use the unlogged argv runner: tracing an archive command would reveal its password.
        $res = aida_utility_Process::runProcess($command, 120, '7-Zip', null, $cwd, $output, $limit);
        if (isset($res['error'])) throw new RuntimeException($stage . ' (' . $res['code'] . '): ' . $res['error']);
        if ($res['exitCode'] !== 0) {
            $detail = trim($res['stderr']) ?: trim($res['stdout']);
            if ($password !== '') $detail = str_replace($password, '[redacted]', $detail);
            throw new RuntimeException($stage . ': 7-Zip exit ' . $res['exitCode'] . '. ' . mb_substr($detail, -500));
        }

        return $res['stdout'];
    }
}
