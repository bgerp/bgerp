<?php


/**
 * Вход за поддръжка преди bootstrap. Работи без класове на приложението, сесия и база.
 * Зарежда се само при изрично поискана поддръжка.
 */
class core_SetupRecovery
{
    const LIFETIME = 10800;


    /**
     * Директорията е извън работното дърво на Git и е различна за всеки вход.
     * Пътят никога не се взема от HTTP заявката.
     */
    public static function directory()
    {
        $git = EF_APP_PATH . '/.git';
        $index = realpath(EF_INDEX_PATH);
        if (!$index || !is_dir($git) || is_link($git)) return false;
        $app = defined('EF_APP_NAME') ? EF_APP_NAME : basename($index);

        return $git . '/bgerp-maintenance-' . substr(hash('sha256', $index . "\0" . $app), 0, 20);
    }


    public static function read($name)
    {
        $dir = self::directory();
        if (!$dir || is_link($dir) || !is_file($dir . '/' . $name)) return null;
        $data = json_decode((string) @file_get_contents($dir . '/' . $name), true);
        if (!is_array($data)) throw new RuntimeException('Нечетливи данни за възстановяване.');

        return $data;
    }


    public static function write($name, $value)
    {
        $dir = self::directory();
        if (!$dir || is_link($dir) || (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir))) {
            throw new RuntimeException('Недостъпна директория за възстановяване.');
        }
        $json = json_encode($value, JSON_UNESCAPED_SLASHES);
        $temp = $dir . '/new-' . bin2hex(random_bytes(12));
        if (!$json || @file_put_contents($temp, $json, LOCK_EX) !== strlen($json)
            || !@chmod($temp, 0600) || !@rename($temp, $dir . '/' . $name)) {
            @unlink($temp);
            throw new RuntimeException('Неуспешен запис на данните за възстановяване.');
        }
    }


    public static function settings()
    {
        $config = self::read('access.json');
        if (empty($config['id'])) return null;
        if (empty($config['disabled']) && defined('EF_SALT') && function_exists('setupIntermediateKey')
            && !hash_equals($config['digest'], hash('sha256', setupIntermediateKey()))) {
            throw new RuntimeException('Ключът е сменен. Потвърдете го от Пакети.');
        }

        return $config;
    }


    /**
     * Само след оторизация в приложението или помощника и под общата ключалка.
     * Спирането на постоянния ключ не спира записа на версии и административния вход.
     */
    public static function prepare($cmd = null)
    {
        if (!defined('EF_APP_NAME_FIXED') || !EF_APP_NAME_FIXED || !defined('EF_SALT') || !EF_SALT
            || !function_exists('setupIntermediateKey') || !self::directory()) return null;
        $old = self::read('access.json');
        $disabled = $cmd === 'disable' || ($cmd === null && !empty($old['disabled']));
        $digest = $disabled ? null : hash('sha256', setupIntermediateKey());
        $git = defined('BGERP_GIT_PATH') ? BGERP_GIT_PATH : (DIRECTORY_SEPARATOR === '\\' ? 'C:/Program Files (x86)/Git/bin/git.exe' : 'git');
        $config = array(
            'id' => !empty($old['id']) && ($old['digest'] ?? null) === $digest && $cmd !== 'disable'
                ? $old['id'] : bin2hex(random_bytes(16)),
            'digest' => $digest, 'disabled' => $disabled,
            'proxies' => defined('BGERP_TRUSTED_PROXIES') ? BGERP_TRUSTED_PROXIES : '',
            'lock' => EF_SETUP_LOG_PATH . '.lock', 'git' => trim(trim($git), "'\""),
        );
        if ($config !== $old) self::write('access.json', $config);

        return $config;
    }


    public static function startAdminSession()
    {
        $lock = @fopen(EF_SETUP_LOG_PATH . '.lock', 'ce');
        if (!$lock) return false;
        try {
            $config = flock($lock, LOCK_EX | LOCK_NB) ? self::prepare() : self::settings();

            return self::startSession($config);
        } finally {
            fclose($lock);
        }
    }


    // Преди bootstrap използваме само изрично доверените от инсталацията проксита.
    private static function https($proxies)
    {
        $peer = $_SERVER['REMOTE_ADDR'] ?? '';
        if ($peer && in_array($peer, array_map('trim', explode(',', $proxies)), true)) {
            return strtolower(trim($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        }

        return in_array(strtolower($_SERVER['HTTPS'] ?? ''), array('on', '1', 'true', 'https'), true)
            || ($_SERVER['REQUEST_SCHEME'] ?? '') === 'https';
    }


    private static function local()
    {
        return in_array($_SERVER['REMOTE_ADDR'] ?? '', array('127.0.0.1', '::1'), true)
            && preg_match('~^(?:127\.0\.0\.1|\[::1\]|(?:[a-z0-9-]+\.)*localhost)(?::[0-9]+)?$~iD', $_SERVER['HTTP_HOST'] ?? '');
    }


    private static function cookieName($config)
    {
        $secure = self::https($config['proxies']);
        if (!$secure && !self::local()) return false;

        return ($secure ? '__Host-' : '') . 'bgSetup-' . substr(hash('sha256', self::directory()), 0, 12);
    }


    private static function cookie($config, $value, $expires)
    {
        return setcookie(self::cookieName($config), $value, array(
            'expires' => $expires, 'path' => '/', 'secure' => self::https($config['proxies']),
            'httponly' => true, 'samesite' => 'Strict',
        ));
    }


    // В браузъра попада само случаен временен пропуск, никога междинният ключ.
    public static function startSession($config)
    {
        if (!$config || !self::cookieName($config) || headers_sent()) return false;
        $dir = self::directory();
        foreach ((array) glob($dir . '/session-*.json') as $path) {
            if (@filemtime($path) < time() - self::LIFETIME) @unlink($path);
        }
        $token = bin2hex(random_bytes(32));
        $expires = time() + self::LIFETIME;
        self::write('session-' . hash('sha256', $token) . '.json', array('expires' => $expires, 'id' => $config['id']));

        return self::cookie($config, $token, $expires);
    }


    public static function sessionCsrf($config)
    {
        if (!$config || !($name = self::cookieName($config))) return false;
        $token = $_COOKIE[$name] ?? null;
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) return false;
        $session = self::read('session-' . hash('sha256', $token) . '.json');
        if (!$session || ($session['expires'] ?? 0) <= time() || ($session['id'] ?? '') !== $config['id']) return false;

        return hash('sha256', 'csrf:' . $token);
    }


    public static function verifyPost($csrf)
    {
        $submitted = $_POST['setupCsrf'] ?? null;
        if (!$csrf || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !is_string($submitted) || !hash_equals($csrf, $submitted)) {
            self::page('Невалидно потвърждение', '<a href="?Step=BackReset">Вход за поддръжка</a>', 403);
        }
    }


    private static function page($title, $html, $status = 200)
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        echo '<!doctype html><html lang="bg"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>bgERP · ' . $title . '</title><style>body{background:#f2f5f9;color:#23344b;font:16px/1.5 system-ui;margin:6vh 16px}'
            . 'main{max-width:620px;margin:auto;padding:24px;background:white;border:1px solid #dae2ec;border-radius:14px;overflow-wrap:anywhere}'
            . 'b,a{color:#155eb5}h1{font-size:23px;margin:6px 0 16px}input{box-sizing:border-box;width:100%;padding:10px;font:16px monospace}'
            . 'button,a{display:inline-block;margin:12px 10px 0 0}button{border:0;border-radius:7px;background:#155eb5;color:white;font:inherit;'
            . 'padding:9px 16px;cursor:pointer}.danger{background:#a42024}li{margin:8px 0}form{margin:0}</style>'
            . '<main><b>bgERP</b><h1>' . $title . '</h1>' . $html . '</main></html>';
        exit;
    }


    /**
     * Единствено от core_Packs след проверка за администратор и сесийно потвърждение.
     */
    public static function manage()
    {
        $proxies = defined('BGERP_TRUSTED_PROXIES') ? BGERP_TRUSTED_PROXIES : '';
        if ((!self::https($proxies) && !self::local()) || !defined('EF_SALT') || !EF_SALT
            || !EF_APP_NAME_FIXED || !self::directory()) {
            self::page('Ключ за поддръжка', 'Необходими са HTTPS, зададено приложение, системна сол и локално Git хранилище.', 403);
        }
        $url = htmlspecialchars(rtrim(core_App::getBoot(false), '/') . '/?Step=BackReset', ENT_QUOTES, 'UTF-8');
        $field = 'setupKeyApproval_' . core_Users::getCurrent();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $csrf = bin2hex(random_bytes(24));
            core_Session::set($field, $csrf);
            $disabled = !empty(self::read('access.json')['disabled']);
            self::page('Ключ за поддръжка', '<p>Клоновете и комитите се запазват автоматично при обновяване. В продължение на 3 часа можете да върнете кода през <code>' . $url . '</code> от същия браузър.</p>'
                . '<p>След това или на друго устройство ключът дава достъп и без вход в bgERP. Съхранявайте го като администраторска парола.</p>'
                . ($disabled ? '<p>Достъпът с ключ е спрян. С показването му го разрешавате отново.</p>' : '')
                . '<form method="post"><input type="hidden" name="setupCsrf" value="' . $csrf . '">'
                . '<button name="cmdKey" value="show">Покажи ключа</button>'
                . (!$disabled ? '<button class="danger" name="cmdKey" value="disable">Спри достъпа с ключ</button>' : '')
                . '</form>');
        }
        self::verifyPost(core_Session::get($field));
        core_Session::set($field, null);
        $cmd = $_POST['cmdKey'] ?? '';
        $lock = @fopen(EF_SETUP_LOG_PATH . '.lock', 'ce');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            self::page('Заета ключалка', 'Изчакайте текущото обновяване и опитайте отново.', 409);
        }
        try {
            if (!in_array($cmd, array('show', 'disable'), true)) self::page('Невалидно действие', '', 400);
            self::prepare($cmd);
            $message = $cmd === 'disable' ? 'Достъпът с ключ за поддръжка е спрян.' : 'Показване на ключа за поддръжка.';
        } catch (RuntimeException $e) {
            self::page('Ключ за поддръжка', 'Проверете правата за запис в локалното хранилище.', 503);
        } finally {
            fclose($lock);
        }
        core_Packs::logWrite($message);
        log_Data::flush();
        self::page('Ключ за поддръжка', $cmd === 'show'
            ? '<input readonly aria-label="Ключ" value="' . setupIntermediateKey() . '"><p>Запазете ключа в защитено хранилище. При загуба можете да го видите отново от Пакети.</p>'
                . '<a href="' . $url . '">Вход за поддръжка</a>'
            : $message);
    }


    /**
     * Отделен път за възстановяване. Входът с ключ не преминава през логовете на bootstrap.
     */
    public static function dispatch()
    {
        if (function_exists('ini_set')) ini_set('display_errors', '0');
        try {
            $config = self::settings();
            if (!$config) self::page('Поддръжката още не е използвана', 'Влезте като администратор и отворете обновяването от Пакети.', 404);
            if (!self::cookieName($config)) self::page('Необходим е HTTPS', '', 403);
            $csrf = self::sessionCsrf($config);
            if (!$csrf) {
                if (!empty($config['disabled']) || empty($config['digest'])) {
                    self::page('Достъпът с ключ е спрян', 'Влезте като администратор и отворете обновяването от Пакети.', 403);
                }
                if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                    $key = $_POST['maintenanceKey'] ?? null;
                    if (!is_string($key) || !hash_equals($config['digest'], hash('sha256', trim($key)))) {
                        self::page('Невалиден или изтекъл достъп', '<a href="?Step=BackReset">Нов опит</a>', 403);
                    }
                    if (!self::startSession($config)) self::page('Не може да се запише бисквитката', '', 503);
                    header('Cache-Control: no-store');
                    header('Location: ?Step=BackReset', true, 303);
                    exit;
                }
                self::page('Вход за поддръжка', '<form method="post" action="?Step=BackReset"><label>Ключ на инсталацията'
                    . '<input name="maintenanceKey" type="password" maxlength="64" required autocomplete="off"></label>'
                    . '<button>Вход за 3 часа</button></form>');
            }
            $post = $_SERVER['REQUEST_METHOD'] === 'POST';
            if ($post) {
                self::verifyPost($csrf);
                if (($_POST['operation'] ?? '') === 'logout') {
                    $name = self::cookieName($config);
                    @unlink(self::directory() . '/session-' . hash('sha256', $_COOKIE[$name]) . '.json');
                    self::cookie($config, '', time() - 3600);
                    self::page('Излязохте от поддръжката', '<a href="?Step=BackReset">Вход</a>');
                }
            }
            require_once __DIR__ . '/SetupRollback.class.php';
            $point = self::read('point.json');
            $html = '<form method="post" action="?Step=BackReset"><input type="hidden" name="setupCsrf" value="' . $csrf . '">';
            if ($post && ($_POST['operation'] ?? '') === 'rollback') {
                $result = core_SetupRollback::restore($config, $_POST['point'] ?? null);
                $html .= '<p>' . htmlspecialchars($result, ENT_QUOTES, 'UTF-8') . '</p>';
                // За друга стъпка назад трябва нов преглед и изрично потвърждение.
                if (!empty(self::read('point.json')['repos'])) {
                    $html .= '<p><a href="?Step=BackReset">Преглед на версиите за връщане</a></p>';
                }
            } elseif (!empty($point['repos'])) {
                $html .= '<p>Версии преди обновяването от ' . gmdate('d.m.Y H:i', $point['time']) . ' UTC</p><ul>';
                foreach ($point['repos'] as $path => $repo) {
                    $label = basename($path) . ' · ' . $repo['before']['branch'] . ' · ' . substr($repo['before']['head'], 0, 12);
                    $html .= '<li>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</li>';
                }
                $html .= '</ul>' . (!empty($point['older']) ? '<p>Има и по-стари обновявания. Всяко се връща отделно.</p>' : '')
                    . '<p><strong>Връщат се само файловете на кода.</strong> Промените по базата остават.'
                    . (!empty($point['initialized']) ? ' Инициализацията вече е стартирала. Проверете съвместимостта на базата.' : '') . '</p>'
                    . '<input type="hidden" name="point" value="' . $point['id'] . '">'
                    . '<button class="danger" name="operation" value="rollback">Върни изброените версии</button>';
            } elseif (!$post) {
                $html .= '<p>Няма запазена версия за връщане.</p>';
            }
            $html .= '<a href="?setupAccess=1&amp;step=2&amp;bgerp=1">Обновяване</a>'
                . '<button name="operation" value="logout">Изход</button></form>';
            self::page('Поддръжка на системата', $html);
        } catch (Throwable $e) {
            /* redirect-catch: terminal - independent recovery page exits before boot */
            self::page('Възстановяването не завърши', 'Проверете състоянието на локалните хранилища и достъпа до тях.', 503);
        }
    }
}
