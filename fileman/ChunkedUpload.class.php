<?php


/**
 * Приемане на двоични части без multipart parser-а на PHP
 *
 * @category  vendors
 * @package   fileman
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class fileman_ChunkedUpload
{
    /** Максимален брой файлове в едно PWA споделяне */
    const MAX_FILES = 20;

    // Само за възстановими качвания. Общото почистване засяга и отделните части.
    const IDLE_SECONDS = 7200;
    const MAX_SECONDS = 43200;
    const RETRY_SECONDS = 600;
    const DIALOG_SCOPE = 'dialog|';
    const PASTE_SCOPE = 'paste|';


    public static function getContentType()
    {
        return strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    }


    public static function readJson()
    {
        expect(self::getContentType() === 'application/json', 'Очакват се JSON метаданни');
        $raw = file_get_contents('php://input', false, null, 0, 65537);
        expect(is_string($raw) && strlen($raw) <= 65536, 'Твърде много метаданни');
        $data = json_decode($raw, true);
        expect(is_array($data), 'Невалидни метаданни');

        return $data;
    }


    /** При отказ от кофата причината остава в $errors за показване на потребителя. */
    public static function validateFiles($files, $bucketId, &$errors = array())
    {
        expect(is_array($files) && count($files) > 0 && count($files) <= self::MAX_FILES,
            'Невалиден брой файлове');
        $result = array();
        foreach ($files as $file) {
            expect(is_array($file), 'Невалидни метаданни');
            $name = $file['name'] ?? null;
            $size = $file['size'] ?? null;
            $sha256 = $file['sha256'] ?? null;
            expect(is_string($name) && trim($name) !== '' && strlen($name) <= 1024 && strpos($name, "\0") === false,
                'Невалидно име на файл');
            expect(is_int($size) && $size >= 0, 'Невалиден размер');
            expect(is_string($sha256) && preg_match('/^[a-f0-9]{64}$/D', $sha256), 'Невалиден SHA-256');
            $errors = array();
            expect(fileman_Buckets::isValid($errors, $bucketId, $name, null, $size),
                implode('; ', $errors));
            $result[] = array('name' => $name, 'size' => $size, 'sha256' => $sha256);
        }

        return $result;
    }


    public static function begin($files, $context, $scope, $beforeCreate = null)
    {
        $id = bin2hex(random_bytes(16));
        $chunkSize = (int) fileman_Setup::get('CHUNK_SIZE');
        expect($chunkSize > 0, 'Невалиден размер на част');
        $meta = array('files' => $files, 'context' => $context, 'scope' => $scope,
            'owner' => self::getOwner(), 'expires' => time() + 3600, 'chunkSize' => $chunkSize);
        $owner = self::managedOwner($scope);
        $path = self::getPath($id, $owner);
        if ($owner) {
            expect(count($files) === 1);
            $meta['expires'] = time() + self::IDLE_SECONDS;
            $meta['deadline'] = time() + self::MAX_SECONDS;
            $meta['received'] = 0;
            expect(core_Locks::obtain('uploadQueue|' . $owner, 30, 5, 5), 'Заета опашка');
        }
        try {
            if ($owner) {
                $clientId = $context['clientId'] ?? null;
                if (isset($clientId)) expect(is_string($clientId) && preg_match('/^[a-f0-9]{32}$/D', $clientId));
                $unfinished = $best = 0;
                foreach (self::sessions($scope, $owner, $clientId) as $otherId => $other) {
                    $file = $other['files'][0];
                    $same = $file['sha256'] === $files[0]['sha256'] && $file['size'] === $files[0]['size'];
                    // Повторен init на същата задача след изгубен отговор.
                    if (isset($clientId) && ($other['context']['clientId'] ?? null) === $clientId) {
                        expect($same && $file['name'] === $files[0]['name'], 'Файлът е променен');

                        return self::status($scope, $otherId);
                    }
                    if (isset($other['result'])) continue;
                    if (empty($other['stopped'])) $unfinished++;
                    // При нов избор името може да е различно. Ползваме най-напредналото качване.
                    if ($same && $other['chunkSize'] === $chunkSize && ($other['received'] ?? 0) > $best) {
                        $source = $otherId;
                        $best = $other['received'];
                    }
                }
                expect($unfinished < self::MAX_FILES, 'Твърде много незавършени качвания');
            }
            // Повторен init за същия файл не заема втори път квота за поставяне.
            if ($beforeCreate) call_user_func($beforeCreate);
            expect(mkdir($path, 0700, true), 'Неуспешно създаване на временна директория');
            $consume = isset($source) && self::reuseParts($source, $path, $meta);
            self::saveMeta($path, $meta);
        } finally {
            if ($owner) core_Locks::release('uploadQueue|' . $owner);
        }
        $cleanup = $owner ? array($id, $owner) : $id;
        expect(core_CallOnTime::setCall(__CLASS__, 'Cleanup', $cleanup, dt::addSecs($meta['expires'] - time() + 60)),
            'Неуспешно планиране на почистването');

        if (!empty($meta['received'])) {
            // След „Качи отново“ временните части остават само при новата задача.
            if ($consume) self::status($scope, $source, 'discard');

            return self::status($scope, $id) + array('exists' => false);
        }

        $state = array('ok' => true, 'uploadId' => $id, 'chunkSize' => $chunkSize,
            'exists' => false, 'nextChunkIndex' => 0, 'expires' => $meta['expires']);
        if ($limit = self::matchLimit($meta)) $state['matchParts'] = $limit;

        return $state;
    }


    private static function managedOwner($scope)
    {
        if (strpos($scope, self::DIALOG_SCOPE) !== 0 && strpos($scope, self::PASTE_SCOPE) !== 0) return null;
        expect(core_Users::getCurrent() > 0);

        return self::getOwner();
    }


    private static function getPath($id, $owner)
    {
        expect(is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id), 'Невалидно uploadId');
        expect($owner === null || preg_match('/^[a-f0-9]{64}$/D', $owner));

        return rtrim(fileman::getTempDir(), '/') . '/raw-' . ($owner ? $owner . '/' : '') . $id;
    }


    private static function readMeta($path, $scope, $owner)
    {
        if (!is_file($path . '/meta.json')) return null;
        $meta = json_decode(@file_get_contents($path . '/meta.json'), true);
        if (($meta['scope'] ?? '') !== $scope || ($meta['owner'] ?? '') !== $owner ||
            ($meta['expires'] ?? 0) < time()) return null;

        return $meta;
    }


    /** Само неизтеклите задачи за този браузър, потребител и предназначение. */
    private static function sessions($scope, $owner, $clientId = null)
    {
        $dir = rtrim(fileman::getTempDir(), '/') . '/raw-' . $owner;
        foreach (glob($dir . '/*/meta.json') ?: array() as $file) {
            $meta = self::readMeta(dirname($file), $scope, $owner);
            // Закъснял init на вече прикачена задача не трябва да запише второ изображение.
            if ($meta && (empty($meta['acknowledged']) || (isset($clientId) && ($meta['context']['clientId'] ?? null) === $clientId))) {
                yield basename(dirname($file)) => $meta;
            }
        }
    }


    /** При загубена локална опашка търсим само в директорията на този потребител и браузър. */
    public static function pending($scope)
    {
        expect($owner = self::managedOwner($scope));
        $jobs = array();
        foreach (self::sessions($scope, $owner) as $id => $meta) {
            if (empty($meta['stopped'])) {
                $jobs[] = $meta['files'][0] + array('uploadId' => $id,
                    'clientId' => $meta['context']['clientId'] ?? null, 'expires' => $meta['expires'],
                    'complete' => isset($meta['result']));
            }
        }

        return $jobs;
    }


    /**
     * Двете задачи имат различни номера, имена и независимо прекратяване.
     * receive() заменя цяла част чрез rename, така че твърдата връзка запазва
     * приетите байтове дори при повторен запис или изтриване на старата част.
     * Връща true само ако можем да освободим спряната задача.
     */
    private static function reuseParts($id, $path, &$meta)
    {
        $source = self::getPath($id, $meta['owner']);
        $lockId = 'rawUpload|' . $id;
        if (!core_Locks::obtain($lockId, 120, 1, 1)) return false;
        try {
            // Между избора и заключването задачата може вече да е приключила.
            $old = self::readMeta($source, $meta['scope'], $meta['owner']);
            if (!$old || isset($old['result']) || !empty($old['acknowledged'])) return false;
            $size = $meta['files'][0]['size'];
            $chunkSize = $meta['chunkSize'];
            foreach (glob($source . '/part.0.*') ?: array() as $part) {
                $name = basename($part);
                if (!preg_match('/^part\.0\.(0|[1-9][0-9]{0,8})$/D', $name, $match) || is_link($part)) continue;
                $length = min($chunkSize, $size - (int) $match[1] * $chunkSize);
                if ($length <= 0 || !is_file($part) || filesize($part) !== $length) continue;

                $dest = $path . '/' . $name;
                if ((function_exists('link') && @link($part, $dest)) || @copy($part, $dest)) {
                    $meta['received'] += $length;
                    $index = (int) $match[1];
                    if (isset($old['partHashes'][$index])) $meta['partHashes'][$index] = $old['partHashes'][$index];
                } elseif (is_file($dest)) {
                    unlink($dest);
                }
            }
            if (!$meta['received']) return false;
            $meta['reusedFrom'] = $id;

            return !empty($old['stopped']) && $meta['received'] >= $old['received'];
        } finally {
            core_Locks::release($lockId);
        }
    }


    /** От друга страница разрешаваме само отказ от собствена задача в този браузър. */
    public static function discardOwned($id)
    {
        expect(core_Users::getCurrent() > 0);
        $owner = self::getOwner();
        $path = self::getPath($id, $owner);
        if (!is_file($path . '/meta.json')) return array('ok' => false, 'expired' => true);
        $meta = json_decode(@file_get_contents($path . '/meta.json'), true);
        if (!$meta) return array('ok' => false, 'expired' => true);
        expect($meta['owner'] === $owner && self::managedOwner($meta['scope']) === $owner);

        return self::status($meta['scope'], $id, 'discard');
    }


    /** Отмяната запазва разписка без файл, включително при повторение след загубен отговор. */
    public static function undo($id, $token)
    {
        if (core_Users::getCurrent() <= 0 || !is_string($id) || !preg_match('/^[a-f0-9]{32}$/D', $id) ||
            !is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) return false;
        $owner = self::getOwner();
        $path = self::getPath($id, $owner);
        $lockId = 'rawUpload|' . $id;
        if (!core_Locks::obtain($lockId, 120, 10, 10)) return false;
        try {
            if (!is_file($path . '/meta.json')) return false;
            $meta = json_decode(@file_get_contents($path . '/meta.json'), true);
            if (($meta['owner'] ?? '') !== $owner || ($meta['expires'] ?? 0) < time() ||
                self::managedOwner($meta['scope'] ?? '') !== $owner) return false;
            $digest = hash_hmac('sha256', $token, Mode::getPermanentKey());
            if (isset($meta['undone'])) return hash_equals($meta['undone'], $digest);

            $result = $meta['result'] ?? array();
            if (empty($result['fh']) || empty($result['undo']['token']) ||
                !hash_equals($result['undo']['token'], $token)) return false;
            if (!self::isUndone($meta) &&
                !fileman_UploadUndo::remove($result['fh'], $meta['context']['bucketId'], $result['undo'])) return false;

            $meta['acknowledged'] = true;
            $meta['undone'] = $digest;
            unset($meta['result']);
            self::saveMeta($path, $meta);

            return true;
        } finally {
            core_Locks::release($lockId);
        }
    }


    /** При прекъсване между изтриването и записа на meta.json не връщаме висящ манипулатор. */
    private static function isUndone($meta)
    {
        return isset($meta['undone']) || (isset($meta['result']['undo']) &&
            !fileman_Files::fetch(array("#fileHnd = '[#1#]'", $meta['result']['fh']), 'id', false));
    }


    /** Справката не удължава срока. Отказът никога не изтрива вече добавен файл. */
    public static function status($scope, $id, $action = 'status')
    {
        expect($owner = self::managedOwner($scope));
        $path = self::getPath($id, $owner);
        $lockId = 'rawUpload|' . $id;
        expect(core_Locks::obtain($lockId, 120, 10, 10), 'Заето качване');
        try {
            $meta = self::readMeta($path, $scope, $owner);
            if (!$meta) return array('ok' => false, 'expired' => true);
            if (self::isUndone($meta)) return array('ok' => false, 'undone' => true);
            // „Прекъсни“ оставя кратка възможност за „Качи отново“ без активна задача.
            if ($action === 'stop') {
                if (!empty($meta['stopped'])) return array('ok' => true);
                if (!isset($meta['result']) && !empty($meta['received'])) {
                    $meta['stopped'] = true;
                    $meta['expires'] = min($meta['expires'], time() + self::RETRY_SECONDS);
                    self::saveMeta($path, $meta);
                    core_CallOnTime::setCall(__CLASS__, 'Cleanup', array($id, $owner), dt::addSecs(self::RETRY_SECONDS + 1));

                    return array('ok' => true);
                }
                $action = 'discard';
            }
            if ($action === 'discard' && !isset($meta['result'])) {
                expect(core_Os::deleteDir($path));

                return array('ok' => true);
            }
            if (!empty($meta['stopped'])) return array('ok' => false, 'expired' => true);
            if ($action === 'ack' || $action === 'discard') {
                expect(isset($meta['result']));
                $meta['acknowledged'] = true;
                self::saveMeta($path, $meta);

                return array('ok' => true);
            }
            expect($action === 'status');
            $state = self::uploadState($id, $meta);
            if (isset($meta['result'])) return $state;

            $size = $meta['files'][0]['size'];
            $count = max(1, (int) ceil($size / $meta['chunkSize']));
            $missing = array();
            $received = 0;
            for ($i = 0; $i < $count; $i++) {
                $part = $path . '/part.0.' . $i;
                if (isset($meta['sources'][$i])) {
                    $received += min($meta['chunkSize'], $size - $i * $meta['chunkSize']);
                } elseif (is_file($part)) {
                    $received += filesize($part);
                } elseif ($missing && $missing[count($missing) - 1][1] === $i - 1) {
                    $missing[count($missing) - 1][1] = $i;
                } else {
                    $missing[] = array($i, $i);
                }
            }
            if ($received !== $meta['received']) {
                $meta['received'] = $received;
                self::saveMeta($path, $meta);
            }
            // Сглобяването може да е прекъснало след последната част, преди записа на резултата.
            if (!$missing) $missing[] = array($count - 1, $count - 1);

            return $state + array('received' => $received, 'missing' => $missing, 'nextChunkIndex' => $missing[0][0]);
        } finally {
            core_Locks::release($lockId);
        }
    }


    /**
     * Повторение на последната заявка връща запазения резултат без ново добавяне.
     * Без $abort неуспешна част може да се повтори. С $abort грешка прекратява
     * незавършеното качване под lock-а, след което $abort освобождава ресурсите му.
     */
    public static function receive($scope, $finish, $abort = null)
    {
        expect(self::getContentType() === 'application/octet-stream', 'Очакват се двоични данни');
        $id = $_SERVER['HTTP_X_UPLOAD_ID'] ?? '';
        $fileIndex = $_SERVER['HTTP_X_FILE_INDEX'] ?? '0';
        $chunkIndex = $_SERVER['HTTP_X_CHUNK_INDEX'] ?? '';
        expect(preg_match('/^(0|[1-9][0-9]{0,8})$/D', $fileIndex) &&
            preg_match('/^(0|[1-9][0-9]{0,8})$/D', $chunkIndex), 'Невалиден номер на част');
        $fileIndex = (int) $fileIndex;
        $chunkIndex = (int) $chunkIndex;
        $owner = self::managedOwner($scope);
        $path = self::getPath($id, $owner);
        $lockId = 'rawUpload|' . $id;
        expect(core_Locks::obtain($lockId, 120, 10, 10), 'Заето качване');
        $abortOnError = false;
        try {
            $meta = self::readMeta($path, $scope, $owner ?? self::getOwner());
            expect($meta && empty($meta['stopped']), 'Изтекло или чуждо качване');
            if (self::isUndone($meta)) return array('ok' => false, 'undone' => true);
            $abortOnError = $abort && !isset($meta['result']);
            $file = $meta['files'][$fileIndex] ?? null;
            expect(is_array($file), 'Невалиден номер на файл');
            $chunkSize = $meta['chunkSize'];
            $totalChunks = max(1, (int) ceil($file['size'] / $chunkSize));
            expect($chunkIndex < $totalChunks, 'Невалиден номер на част');
            if (isset($meta['result'])) {
                return $meta['result'];
            }

            $expectedSize = min($chunkSize, $file['size'] - $chunkIndex * $chunkSize);
            $part = sprintf('%s/part.%d.%d', $path, $fileIndex, $chunkIndex);
            $input = fopen('php://input', 'rb');
            expect(is_resource($input), 'Неуспешно четене на част');
            $output = fopen($part . '.tmp', 'wb');
            try {
                expect(is_resource($output), 'Неуспешен запис на част');
                $written = stream_copy_to_stream($input, $output, $expectedSize + 1);
                expect($written === $expectedSize, 'Несъответствие в размера на частта');
            } finally {
                fclose($input);
                if (is_resource($output)) fclose($output);
                if (($written ?? null) !== $expectedSize) @unlink($part . '.tmp');
            }
            $newPart = !is_file($part) && !isset($meta['sources'][$chunkIndex]);
            expect(rename($part . '.tmp', $part), 'Неуспешен запис на част');

            // При големи файлове не обхождаме всички части при всяка заявка.
            if (isset($meta['deadline'])) {
                $match = self::matchLimit($meta);
                unset($meta['sources'][$chunkIndex]);
                if ($match) $meta['partHashes'][$chunkIndex] = hash_file('sha256', $part);
                if ($newPart) {
                    $meta['received'] += $expectedSize;
                    $meta['expires'] = min($meta['deadline'], time() + self::IDLE_SECONDS);
                }
                if ($newPart || $match) self::saveMeta($path, $meta);
                if ($meta['received'] < $file['size']) {
                    return array('ok' => true, 'uploadId' => $id, 'received' => $meta['received'], 'expires' => $meta['expires']);
                }
            }

            return self::finishParts($path, $meta, $id, $finish, $abortOnError);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            if ($abortOnError) {
                // Без meta следващите части се отказват, затова ресурсите вече могат да се освободят
                @unlink($path . '/meta.json');
                core_Os::deleteDir($path);
                call_user_func($abort, $meta['context'] ?? null);
            }

            throw $e;
        } finally {
            core_Locks::release($lockId);
        }
    }


    private static function matchLimit($meta)
    {
        if (empty($meta['context']['clientId']) || !isset($meta['deadline']) || !empty($meta['noMatch'])) return 0;

        return fileman_ChunkHashes::eligible($meta['files'][0]['size'], $meta['chunkSize']) ? 32 : 0;
    }


    /** Търсим само в неизтекли качвания на същия потребител, браузър и предназначение. */
    private static function matchTemporary($path, &$meta, &$wanted, $lengths)
    {
        foreach (self::sessions($meta['scope'], $meta['owner']) as $id => $other) {
            if (isset($other['result']) || empty($other['partHashes']) || $other['chunkSize'] !== $meta['chunkSize']) continue;
            $dir = self::getPath($id, $meta['owner']);
            foreach ($other['partHashes'] as $i => $hash) {
                if (!isset($wanted[$hash])) continue;
                $src = $dir . '/part.0.' . $i;
                if (is_link($src) || !is_file($src) || @filesize($src) !== $lengths[$hash]) continue;
                foreach ($wanted[$hash] as $index) {
                    $dest = $path . '/part.0.' . $index;
                    // Възможен е паралелен запис в източника. Проверяваме собственото копие.
                    $tmp = $dest . '.reuse.' . bin2hex(random_bytes(6));
                    if ((function_exists('link') && @link($src, $tmp)) || @copy($src, $tmp)) {
                        if (@hash_file('sha256', $tmp) === $hash && @rename($tmp, $dest)) {
                            $meta['partHashes'][$index] = $hash;
                            $meta['received'] += $lengths[$hash];
                            unset($wanted[$hash][$index]);
                            continue;
                        }
                    }
                    if (is_file($tmp)) @unlink($tmp);
                }
                if (!$wanted[$hash]) unset($wanted[$hash]);
                if (!$wanted) return;
            }
        }
    }


    /** Предложенията на клиента не се записват като доказан хеш на получена част. */
    public static function matchParts($scope, $id, $parts, $finish)
    {
        expect($owner = self::managedOwner($scope));
        $path = self::getPath($id, $owner);
        $lockId = 'rawUpload|' . $id;
        expect(core_Locks::obtain($lockId, 120, 10, 10), 'Заето качване');
        try {
            $meta = self::readMeta($path, $scope, $owner);
            if (!$meta || !empty($meta['stopped'])) return array('ok' => false, 'expired' => true);
            if (self::isUndone($meta)) return array('ok' => false, 'undone' => true);
            if (isset($meta['result'])) return self::uploadState($id, $meta);
            expect(is_array($parts) && $parts && count($parts) <= self::matchLimit($meta));

            $size = $meta['files'][0]['size'];
            $chunkSize = $meta['chunkSize'];
            $count = (int) ceil($size / $chunkSize);
            $indices = $wanted = $lengths = array();
            foreach ($parts as $pair) {
                expect(is_array($pair) && count($pair) === 2 && isset($pair[0], $pair[1]));
                list($index, $hash) = $pair;
                expect(is_int($index) && $index >= 0 && $index < $count && !isset($indices[$index]));
                expect(is_string($hash) && preg_match('/^[a-f0-9]{64}$/D', $hash));
                $indices[$index] = $index;
                if (isset($meta['sources'][$index]) || is_file($path . '/part.0.' . $index)) continue;
                $length = min($chunkSize, $size - $index * $chunkSize);
                expect(!isset($lengths[$hash]) || $lengths[$hash] === $length);
                $lengths[$hash] = $length;
                $wanted[$hash][$index] = $index;
            }
            $before = $meta['received'];
            if ($wanted) self::matchTemporary($path, $meta, $wanted, $lengths);
            $stored = fileman_ChunkHashes::findParts(array_intersect_key($lengths, $wanted), $chunkSize);
            // Ограничаваме и броя на източниците за повторна проверка при сглобяване.
            $used = array_fill_keys(array_column($meta['sources'] ?? array(), 0), true);
            foreach ($wanted as $hash => $positions) {
                foreach ($positions as $index) {
                    if (isset($stored[$hash]) && (isset($used[$stored[$hash][0]]) || count($used) < 32)) {
                        $used[$stored[$hash][0]] = true;
                        // Няма временен дисков дубликат на данните от хранилището.
                        $meta['sources'][$index] = $stored[$hash];
                        $meta['received'] += $lengths[$hash];
                    } else {
                        unset($indices[$index]);
                    }
                }
            }
            if ($meta['received'] > $before) {
                $meta['expires'] = min($meta['deadline'], time() + self::IDLE_SECONDS);
                self::saveMeta($path, $meta);
            }
            if ($meta['received'] >= $size) {
                return self::finishParts($path, $meta, $id, $finish);
            }

            return array('ok' => true, 'matched' => array_values($indices), 'received' => $meta['received']);
        } finally {
            core_Locks::release($lockId);
        }
    }


    /** При отпаднал достъп или променени данни искаме само непредадените байтове. */
    private static function retryParts($path, $meta)
    {
        $size = $meta['files'][0]['size'];
        foreach (array_keys($meta['sources']) as $index) {
            $meta['received'] -= min($meta['chunkSize'], $size - $index * $meta['chunkSize']);
        }
        unset($meta['sources']);
        $meta['noMatch'] = true;
        self::saveMeta($path, $meta);

        return array('ok' => true, 'retryParts' => true);
    }


    private static function finishParts($path, $meta, $id, $finish, &$abortOnError = false)
    {
        $chunkSize = $meta['chunkSize'];
        $received = 0;
        $complete = true;
        foreach ($meta['files'] as $index => $item) {
            $count = max(1, (int) ceil($item['size'] / $chunkSize));
            for ($i = 0; $i < $count; $i++) {
                $partPath = sprintf('%s/part.%d.%d', $path, $index, $i);
                if (isset($meta['sources'][$i])) {
                    $received += min($chunkSize, $item['size'] - $i * $chunkSize);
                } elseif (!is_file($partPath)) {
                    $complete = false;
                } else {
                    $received += filesize($partPath);
                }
            }
        }
        if (!$complete) {
            return array('ok' => true, 'uploadId' => $id, 'received' => $received);
        }

        $sources = array();
        foreach ($meta['sources'] ?? array() as list($dataId)) {
            if (isset($sources[$dataId])) continue;
            $source = fileman_DataHashes::readableSource($dataId);
            if (!$source) return self::retryParts($path, $meta);
            $sources[$dataId] = $source->path;
        }
        $files = array();
        foreach ($meta['files'] as $index => $item) {
            $assembled = $path . '/assembled.' . $index;
            $retry = false;
            $output = fopen($assembled, 'wb');
            expect(is_resource($output), 'Неуспешен запис на файл');
            try {
                $count = max(1, (int) ceil($item['size'] / $chunkSize));
                for ($i = 0; $i < $count; $i++) {
                    if (isset($meta['sources'][$i])) {
                        list($dataId, $partNo) = $meta['sources'][$i];
                        $input = @fopen($sources[$dataId], 'rb');
                        $length = min($chunkSize, $item['size'] - $i * $chunkSize);
                        try {
                            if (!$input || @stream_copy_to_stream($input, $output, $length, $partNo * $chunkSize) !== $length) {
                                $retry = true;
                                break;
                            }
                        } finally {
                            if ($input) fclose($input);
                        }
                        continue;
                    }
                    $input = fopen(sprintf('%s/part.%d.%d', $path, $index, $i), 'rb');
                    expect(is_resource($input), 'Липсва част от файла');
                    try {
                        expect(stream_copy_to_stream($input, $output) !== false, 'Неуспешно сглобяване');
                    } finally {
                        fclose($input);
                    }
                }
            } finally {
                fclose($output);
            }
            clearstatcache(true, $assembled);
            if ($retry || filesize($assembled) !== $item['size'] || hash_file('sha256', $assembled) !== $item['sha256']) {
                if (!empty($meta['sources'])) {
                    @unlink($assembled);

                    return self::retryParts($path, $meta);
                }
                // При несъответствие не знаем коя част е повредена. Не отчитаме фалшив напредък.
                if (isset($meta['deadline'])) {
                    foreach (glob($path . '/part.*') as $filePath) @unlink($filePath);
                    @unlink($assembled);
                    $meta['received'] = 0;
                    unset($meta['partHashes']);
                    self::saveMeta($path, $meta);
                }
                expect(false, 'Несъответствие в SHA-256 или размера на файла');
            }
            self::addFile($files, $item, $assembled);
        }
        $result = call_user_func($finish, $files, $meta['context']);

        // Завършеното качване остава за повторение, а ресурсите му - заети
        $abortOnError = false;
        return self::saveResult($path, $meta, $id, $result);
    }


    private static function addFile(&$files, $item, $filePath)
    {
        $files['name'][] = $item['name'];
        $files['type'][] = '';
        $files['tmp_name'][] = $filePath;
        $files['error'][] = UPLOAD_ERR_OK;
        $files['size'][] = $item['size'];
    }


    private static function uploadState($id, $meta)
    {
        $state = array('ok' => true, 'uploadId' => $id, 'expires' => $meta['expires'],
            'fileHash' => $meta['files'][0]['sha256'], 'chunkSize' => $meta['chunkSize']);
        if (isset($meta['reusedFrom'])) $state['reusedFrom'] = $meta['reusedFrom'];
        if (!isset($meta['result']) && ($limit = self::matchLimit($meta))) $state['matchParts'] = $limit;
        if (isset($meta['result'])) {
            return $state + $meta['result'] + array('acknowledged' => !empty($meta['acknowledged']));
        }

        return $state;
    }


    /** Повторният init и закъсняла част не могат да добавят втори файл или снимка. */
    public static function completeExisting($scope, $id, $filePath, $finish)
    {
        expect($owner = self::managedOwner($scope));
        $path = self::getPath($id, $owner);
        $lockId = 'rawUpload|' . $id;
        expect(core_Locks::obtain($lockId, 120, 10, 10), 'Заето качване');
        try {
            $meta = self::readMeta($path, $scope, $owner);
            expect($meta && empty($meta['stopped']) && !self::isUndone($meta));
            if (isset($meta['result'])) return self::uploadState($id, $meta);

            $files = array();
            self::addFile($files, $meta['files'][0], $filePath);
            try {
                $result = call_user_func($finish, $files, $meta['context']);
            } catch (core_exception_Expect $e) {
                // Отказана снимка не трябва да оставя празна задача в опашката.
                if (empty($meta['received'])) core_Os::deleteDir($path);
                throw $e;
            }

            self::saveResult($path, $meta, $id, $result);

            return self::uploadState($id, $meta);
        } finally {
            core_Locks::release($lockId);
        }
    }


    private static function saveResult($path, &$meta, $id, $result)
    {
        unset($meta['sources'], $meta['partHashes']);
        $meta['result'] = $result;
        $meta['result']['uploadId'] = $id;
        if (isset($meta['deadline'])) $meta['expires'] = time() + self::IDLE_SECONDS;
        self::saveMeta($path, $meta);
        foreach (glob($path . '/part.*') as $filePath) @unlink($filePath);
        foreach (glob($path . '/assembled.*') as $filePath) @unlink($filePath);

        return $meta['result'];
    }


    /** Изоставените части не чакат общото почистване на временните файлове. */
    public function callback_Cleanup($data)
    {
        list($id, $owner) = is_array($data) ? $data : array($data, null);
        $path = self::getPath($id, $owner);
        if (!is_dir($path)) return;
        $lockId = 'rawUpload|' . $id;
        if (!core_Locks::obtain($lockId, 120, 10, 10)) {
            core_CallOnTime::setCall(__CLASS__, 'Cleanup', $data, dt::addSecs(120));

            return;
        }
        try {
            $meta = is_file($path . '/meta.json') ? json_decode(file_get_contents($path . '/meta.json'), true) : array();
            if (($meta['expires'] ?? 0) >= time()) {
                core_CallOnTime::setCall(__CLASS__, 'Cleanup', $data, dt::addSecs($meta['expires'] - time() + 60));
            } else {
                core_Os::deleteDir($path);
            }
        } finally {
            core_Locks::release($lockId);
        }
    }


    public static function getOwner()
    {
        return hash('sha256', EF_APP_NAME . '|' . (int) core_Users::getCurrent() . '|' . log_Browsers::getBrid());
    }


    private static function saveMeta($path, $meta)
    {
        $json = json_encode($meta);
        expect($json !== false && file_put_contents($path . '/meta.tmp', $json) === strlen($json) &&
            rename($path . '/meta.tmp', $path . '/meta.json'), 'Неуспешно запазване на качването');
    }
}
