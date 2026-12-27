<?php
// Изолиран HTTP fixture; никога не зарежда конфигурацията или базата на инсталацията.
if (PHP_SAPI !== 'cli-server' || !getenv('RAW_UPLOAD_TEST_DIR')) {
    http_response_code(404);
    exit;
}
error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
    throw new ErrorException($message, 0, $level, $file, $line);
});
define('EF_APP_NAME', 'raw-upload-test');
require __DIR__ . '/hash-index.php';
function reportException($e) { throw $e; }
function expect($condition, $message = '') { if (!$condition) throw new RuntimeException($message); }
class fileman { public static function getTempDir() { return getenv('RAW_UPLOAD_TEST_DIR'); } }
class fileman_Setup { public static function get($key) { return 4; } }
class core_CallOnTime { public static function setCall($class, $method, $id, $date) { return 1; } }
class dt { public static function addSecs($seconds) { return time() + $seconds; } }
class core_Users { public static function getCurrent() { return (int) ($_SERVER['HTTP_X_TEST_USER'] ?? 1); } }
class log_Browsers { public static function getBrid() { return $_SERVER['HTTP_X_TEST_BRID'] ?? 'test-browser'; } }
class core_Locks {
    public static function obtain($id, $ttl, $wait, $tries) { return true; }
    public static function release($id) {}
}
class core_Os {
    public static function deleteDir($dir) { array_map('unlink', glob($dir . '/*')); return rmdir($dir); }
}
class fileman_Buckets {
    public static function isValid(&$errors, $bucket, $name, $path, $size) {
        $errors = array('Test bucket rejects size or extension');
        return $size <= 100 && substr($name, -4) === '.txt';
    }
}
class fileman_DataHashes {
    static function readableSource($id) {
        if ($id != 8 || core_Users::getCurrent() !== 1 || !empty($_SERVER['HTTP_X_TEST_REVOKED'])) return null;
        return (object) array('size'=>14, 'path'=>fileman::getTempDir() . '/original.txt');
    }
}
require dirname(__DIR__, 2) . '/ChunkedUpload.class.php';
header('Content-Type: application/json');
try {
    $scope = $_SERVER['HTTP_X_TEST_SCOPE'] ?? 'test';
    $finish = function ($files) {
        $counter = fileman::getTempDir() . '/finished';
        $count = is_file($counter) ? (int) file_get_contents($counter) : 0;
        file_put_contents($counter, (string) ++$count);
        return array('ok' => true, 'finished' => $count,
            'contents' => array_map('file_get_contents', $files['tmp_name']), 'names' => $files['name']);
    };
    if (fileman_ChunkedUpload::getContentType() === 'application/json') {
        $data = fileman_ChunkedUpload::readJson();
        if (($data['action'] ?? '') === 'discardOwned') {
            $result = fileman_ChunkedUpload::discardOwned($data['uploadId']);
        } elseif (($data['action'] ?? '') === 'parts') {
            $path = fileman::getTempDir() . '/original.txt';
            if (!is_file($path)) file_put_contents($path, '11112222333344');
            fileman_ChunkHashes::indexFile((object) array('id'=>8, 'fileLen'=>14), $path, 4);
            $result = fileman_ChunkedUpload::matchParts($scope, $data['uploadId'], $data['parts'], $finish);
        } elseif (($data['action'] ?? '') === 'pending') {
            $result = array('ok' => true, 'jobs' => fileman_ChunkedUpload::pending($scope));
        } elseif (isset($data['action'])) {
            $result = fileman_ChunkedUpload::status($scope, $data['uploadId'], $data['action']);
        } else {
            $files = fileman_ChunkedUpload::validateFiles($data['files'] ?? null, 1);
            $result = fileman_ChunkedUpload::begin($files, array('clientId' => $data['clientId'] ?? null), $scope);
            if ($scope === 'dialog|91' && core_Users::getCurrent() === 1 && $files[0]['sha256'] === hash('sha256', 'existing')) {
                $path = fileman::getTempDir() . '/existing.txt';
                if (!is_file($path)) file_put_contents($path, 'existing');
                $result = fileman_ChunkedUpload::completeExisting($scope, $result['uploadId'], $path, function ($files) {
                    expect(file_get_contents($files['tmp_name'][0]) === 'existing' && $files['size'][0] === 8);
                    return array('ok'=>true, 'fh'=>bin2hex(random_bytes(6)), 'fileName'=>$files['name'][0]);
                });
            }
        }
    } else {
        // X-Test-Abort включва прекратяването, което PWA използва за анонимната квота
        $abort = empty($_SERVER['HTTP_X_TEST_ABORT']) ? null : function ($context) {
            $counter = fileman::getTempDir() . '/aborted';
            file_put_contents($counter, (string) ((is_file($counter) ? (int) file_get_contents($counter) : 0) + 1));
        };
        $result = fileman_ChunkedUpload::receive($scope, $finish, $abort);
    }
    echo json_encode($result);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()));
}
