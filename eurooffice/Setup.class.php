<?php


/**
 * Адрес на сървъра на Euro-Office, както го вижда браузърът
 */
defIfNot('EUROOFFICE_URL', '');


/**
 * Адрес на bgERP, през който сървърът на Euro-Office тегли файла и вика обратно
 */
defIfNot('EUROOFFICE_BGERP_URL', '');


/**
 * Тайна за подписа (JWT) между bgERP и Euro-Office
 */
defIfNot('EUROOFFICE_SECRET', '');


/**
 * Разширения, които се отварят в редактора
 */
defIfNot('EUROOFFICE_EXTENSIONS', 'docx,xlsx,pptx,odt,ods,odp');


/** Мащаб на редактора на десктоп в проценти. */
defIfNot('EUROOFFICE_EDITOR_SCALE', 125);


/** Файлов манипулатор на бланката за нови документи на Word. */
defIfNot('EUROOFFICE_WORD_TEMPLATE', '');


/**
 * Редактиране на офис файлове в браузъра чрез Euro-Office Docs
 *
 * @category  vendors
 * @package   eurooffice
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class eurooffice_Setup extends core_ProtoSetup
{
    /** Версия на пакета. */
    public $version = '0.1';


    /** Описание на модула. */
    public $info = 'Редактиране на офис файлове в браузъра с Euro-Office Docs';


    /** Мениджъри за инсталиране. */
    public $managers = array(
        'eurooffice_Sessions',
    );


    public $cronSettings = array(
        array('systemId' => 'EuroofficeExpireSessions', 'description' => 'Проверка на отворените сесии на Euro-Office',
            'controller' => 'eurooffice_Sessions', 'action' => 'ExpireSessions', 'period' => 1, 'timeLimit' => 40),
    );


    /** Настройки на пакета. */
    public $configDescription = array(
        'EUROOFFICE_URL' => array('url', 'caption=Сървър на Euro-Office->Адрес на Euro-Office,placeholder=напр. https://office.example.com'),
        'EUROOFFICE_BGERP_URL' => array('url', 'caption=Сървър на Euro-Office->Адрес на bgERP,placeholder=Адресът от който е отворен bgERP'),
        'EUROOFFICE_SECRET' => array('password(show)', 'caption=Сървър на Euro-Office->Тайна (JWT)'),
        'EUROOFFICE_EXTENSIONS' => array('varchar', 'caption=Файлове->Разширения'),
        'EUROOFFICE_EDITOR_SCALE' => array('enum(100=100%,125=125%,150=150%,175=175%,200=200%)',
            'caption=Euro-Office->Мащаб на редактора (десктоп),customizeBy=powerUser'),
        'EUROOFFICE_WORD_TEMPLATE' => array('fileman_FileType(bucket=euroofficeWordTemplates,allowedExtensions=docx,focus=none)',
            'caption=Euro-Office->Бланка за Word (DOCX),customizeBy=powerUser'),
    );


    /**
     * Образът на сървъра
     */
    const DOCKER_IMAGE = 'ghcr.io/euro-office/documentserver:latest';


    /**
     * Инсталиране на пакета
     */
    public function install()
    {
        $html = parent::install();
        $html .= fileman_Buckets::createBucket('euroofficeWordTemplates', 'Бланки за Word', 'docx', '100MB', 'user', 'powerUser');
        $html .= core_Plugins::installPlugin('Редактиране с Euro-Office', 'eurooffice_Plugin', 'fileman_Files', 'private');
        $html .= core_Plugins::installPlugin('Изход от Euro-Office', 'eurooffice_Access', 'core_Users', 'private');
        self::forceSecret();

        return $html;
    }


    /** Профилът и настройките трябва да се отварят и преди първия init с новата кофа. */
    public function manageConfigDescriptionForm(&$configForm)
    {
        if (isset($configForm->fields['EUROOFFICE_WORD_TEMPLATE']) && !fileman_Buckets::fetchByName('euroofficeWordTemplates')) {
            $configForm->setField('EUROOFFICE_WORD_TEMPLATE', 'input=none');
        }
    }


    /**
     * Проверка на настройките: в списъка на пакетите - без заявки към сървъра
     *
     * @param bool $fullCheck - и със заявки към сървъра
     *
     * @return string|null
     */
    public function checkConfig($fullCheck = false)
    {
        if (!$fullCheck) {

            return self::get('URL') ? null : 'Не е зададен адресът на сървъра на Euro-Office';
        }

        $titles = array();
        foreach ($this->getMissingDependencies() as $item) {
            $titles[] = $item['title'];
        }

        return countR($titles) ? implode('|*; |', $titles) : null;
    }


    /**
     * Липсващото за редактора: сървърът, достъпът в двете посоки и общата тайна
     *
     * @return array
     */
    public function getMissingDependencies()
    {
        $url = rtrim((string) self::get('URL'), '/');
        $res = array();

        // С еднакви адреси разрешените пътища в командата биха сочили към Euro-Office вместо към bgERP
        if ($url !== '' && strcasecmp($url, rtrim((string) self::get('BGERP_URL'), '/')) === 0) {
            $res['address'] = array(
                'title' => 'Адресът на bgERP е същият като на Euro-Office',
                'info' => tr('В „Адрес на Euro-Office“ въведете адреса на сървъра за документи, а в „Адрес на bgERP“ - адреса, на който се отваря bgERP. Ако сървърът стига до bgERP на същия адрес като браузъра, оставете второто поле празно.'),
                'fields' => 'EUROOFFICE_URL,EUROOFFICE_BGERP_URL',
            );

            return $res;
        }

        if ($url !== '' && core_Request::isHttps() && stripos($url, 'https://') !== 0 && !preg_match('#^http://(localhost|127\.0\.0\.1)(:|/|$)#i', $url)) {
            $res['https'] = array(
                'title' => 'Сървърът на Euro-Office трябва да е по HTTPS',
                'info' => tr('bgERP работи по HTTPS и браузърът няма да зареди редактора от адрес по HTTP. Сложете сървъра зад обратно прокси с HTTPS и въведете новия адрес.'),
                'commands' => self::getProxyCommands(),
                'fields' => 'EUROOFFICE_URL',
            );
        }

        if ($url === '') {
            $res['server'] = self::getServerItem('Сървър на Euro-Office Docs', tr('Въведете адреса, на който браузърите отварят сървъра, и натиснете „Продължи“.'));

            return $res;
        }

        if (trim((string) self::request($url . '/healthcheck')) !== 'true') {
            $res['server'] = self::getServerItem('Сървърът на Euro-Office не отговаря', tr('bgERP не получи отговор от') . ' <b>' . core_Type::escape($url . '/healthcheck') . '</b>. ' . tr('Проверете дали сървърът работи и дали адресът е верен.'));
            $res['server']['commands'] .= "\n\n# " . tr('Ако сървърът вече е пуснат: състоянието му и последните редове от дневника') .
                "\nsudo docker ps --filter name=euro-office\nsudo docker logs --tail 50 euro-office";

            return $res;
        }

        // Грешка 6 - сървърът е пуснат с друга тайна
        $answer = json_decode((string) self::request($url . '/command', array('c' => 'version')), true);
        $error = $answer['error'] ?? null;
        if ($error !== 0 && $error !== 6) {
            $res['server'] = self::getServerItem('Сървърът на Euro-Office не отговаря на проверката', tr('Адресът отговаря, но не като сървър на Euro-Office. Проверете дали адресът сочи към него.'));

            return $res;
        }

        if ($error === 6) {
            $res['secret'] = array(
                'title' => 'Тайната на сървъра на Euro-Office не съвпада',
                'info' => tr('Сървърът отговаря, но не приема подписа на bgERP. Пуснете контейнера наново с тайната от настройките или въведете тайната, с която е пуснат сървърът.'),
                'commands' => "sudo docker rm -f euro-office\n" . self::getDockerRun(),
                'fields' => 'EUROOFFICE_SECRET',
            );

            return $res;
        }

        // Сървърът тегли проба от адреса за обратно извикване, както тегли файловете
        $probeUrl = self::getRequestPath('callback');
        $probe = array('async' => false, 'filetype' => 'txt', 'outputtype' => 'txt', 'key' => 'check-' . bin2hex(random_bytes(8)), 'title' => 'check.txt', 'url' => $probeUrl);
        $answer = json_decode((string) self::request($url . '/converter', $probe), true);
        if (empty($answer['endConvert'])) {
            $res['reach'] = array(
                'title' => 'Сървърът на Euro-Office не стига до bgERP',
                'info' => tr('Сървърът не можа да изтегли проба от') . ' <b>' . core_Type::escape($probeUrl) . '</b>. ' . tr('Проверете „Адрес на bgERP“. Разрешените адреси се задават при създаването на контейнера: след смяна на адреса натиснете „Продължи“ и пуснете контейнера наново с показаната команда.'),
                'commands' => '# ' . tr('Проверка от машината на сървъра - трябва да върне 200') . "\nsudo docker exec euro-office curl -s -o /dev/null -w \"%{http_code}\\n\" '{$probeUrl}'\n\n# " .
                    tr('Пускане наново с текущия адрес на bgERP; преди това затворете отворените документи') . "\nsudo docker rm -f euro-office\n" . self::getDockerRun(),
                'fields' => 'EUROOFFICE_BGERP_URL',
            );
        }

        return $res;
    }


    /**
     * Тайната за подписа; генерира се, ако липсва
     *
     * @return string
     */
    public static function forceSecret()
    {
        $secret = (string) self::get('SECRET');
        if ($secret === '') {
            $secret = bin2hex(random_bytes(16));
            core_Packs::setConfig('eurooffice', array('EUROOFFICE_SECRET' => $secret));
        }

        return $secret;
    }


    /**
     * Указанията за инсталиране на сървъра
     *
     * @param string $title
     * @param string $info - преведен текст за края на указанията
     *
     * @return array
     */
    protected static function getServerItem($title, $info)
    {
        $text = tr('Euro-Office Docs е отделен сървър, в който се отварят файловете. Инсталирайте го на машина с Linux и Docker: около 4 GB RAM, 2 процесора и 10 GB свободен диск. Тя трябва да стига до bgERP, а bgERP - до нея. Тайната в командата е генерирана от bgERP и е записана в настройките на пакета.');
        $text .= ' ' . tr('Първо въведете адресите по-долу и натиснете „Продължи“, след това изпълнете командите. Командата разрешава само изтеглянето на файлове и обратните заявки към адреса на bgERP.');
        $commands = '# 1. ' . tr('Docker, ако липсва (Ubuntu)') . "\nsudo apt update && sudo apt install -y docker.io\n\n" .
            '# 2. ' . tr('Сървърът (изтегля около 5 GB)') . "\n" . self::getDockerRun() . "\n\n" .
            '# 3. ' . tr('Проверка - до минута след пускането трябва да върне true') . "\ncurl http://localhost:8088/healthcheck";

        if (core_Request::isHttps()) {
            $text .= ' ' . tr('bgERP работи по HTTPS, затова и сървърът трябва да е по HTTPS: сложете го зад обратно прокси (пример за nginx в т. 4).');
            $commands .= "\n\n" . self::getProxyCommands('4. ');
        }

        return array('title' => $title, 'info' => $text . ' ' . $info, 'commands' => $commands, 'fields' => 'EUROOFFICE_URL,EUROOFFICE_BGERP_URL');
    }


    /** toUrl добавя наклонена черта преди параметрите ticket и key на реалните заявки. */
    protected static function getRequestPath($action)
    {
        return rtrim(eurooffice_Sessions::toServerUrl(toUrl(array('eurooffice_Sessions', $action), 'absolute')), '/') . '/';
    }


    /** Командата за пускане на сървъра с тайната от настройките. */
    protected static function getDockerRun()
    {
        // Командата е за Linux: кавички като в sh, не според ОС на bgERP
        $secret = self::forceSecret();
        $secret = preg_match('/^[\\w.-]+$/', $secret) ? $secret : "'" . str_replace("'", "'\\''", $secret) . "'";

        $paths = array(self::getRequestPath('source'), self::getRequestPath('callback'));
        // Подписът удостоверява заявката, но сам по себе си не разрешава нов адрес.
        $config = json_encode(array('externalRequest' => array(
            'directIfIn' => array('allowList' => $paths, 'jwtToken' => false),
            'action' => array('allow' => false, 'blockPrivateIP' => true),
        )), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $host = parse_url($paths[0], PHP_URL_HOST) === 'host.docker.internal' ? '--add-host host.docker.internal:host-gateway ' : '';

        return "sudo docker run -d --name euro-office --restart unless-stopped -p 8088:80 \\\n" .
            '  -e JWT_ENABLED=true -e JWT_SECRET=' . $secret . " \\\n" .
            "  " . $host . "-e ALLOW_PRIVATE_IP_ADDRESS=true \\\n" .
            "  -e NODE_CONFIG='" . str_replace("'", "'\\''", $config) . "' \\\n" .
            '  ' . self::DOCKER_IMAGE;
    }


    /**
     * Пример за обратно прокси с HTTPS
     *
     * @param string $num - номер на стъпката
     *
     * @return string
     */
    protected static function getProxyCommands($num = '')
    {
        return '# ' . $num . tr('nginx с HTTPS пред сървъра (сертификат напр. с certbot); Upgrade/Connection са за живата връзка на редактора') . "\n" .
            "server {\n" .
            "    listen 443 ssl;\n" .
            "    server_name office.example.com;\n" .
            "    ssl_certificate     /etc/letsencrypt/live/office.example.com/fullchain.pem;\n" .
            "    ssl_certificate_key /etc/letsencrypt/live/office.example.com/privkey.pem;\n" .
            "    client_max_body_size 100m;\n" .
            "    location / {\n" .
            "        proxy_pass http://127.0.0.1:8088;\n" .
            "        proxy_http_version 1.1;\n" .
            "        proxy_set_header Upgrade \$http_upgrade;\n" .
            "        proxy_set_header Connection \"upgrade\";\n" .
            "        proxy_set_header Host \$host;\n" .
            "        proxy_set_header X-Forwarded-Host \$host;\n" .
            "        proxy_set_header X-Forwarded-Proto \$scheme;\n" .
            "    }\n" .
            '}';
    }


    /**
     * Прекратява редактирането само за изброените участници
     */
    public static function disconnect($key, $actors)
    {
        $url = rtrim((string) self::get('URL'), '/');
        if (!$url || !$key || !$actors || !self::get('SECRET')) {

            return false;
        }
        $body = array('c' => 'drop', 'key' => $key, 'users' => array_values($actors));
        $answer = json_decode((string) self::request($url . '/command', $body, 5), true);

        return ($answer['error'] ?? null) === 0;
    }


    /**
     * Заявка към сървъра; с данни - подписан POST
     *
     * @param string     $url
     * @param array|null $body
     *
     * @return string|null - отговорът или null при грешка
     */
    protected static function request($url, $body = null, $timeout = 30)
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        if ($body !== null) {
            $body['token'] = eurooffice_Jwt::encode($body, self::forceSecret());
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES));
            curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json', 'Accept: application/json'));
        }
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ($res !== false && $code == 200) ? $res : null;
    }
}
