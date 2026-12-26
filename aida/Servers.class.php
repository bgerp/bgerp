<?php


/**
 * Клас 'aida_Servers' - сървърът, който обслужва Аида в инсталация без smart, и връзката с него
 *
 * Връзката се отваря винаги оттук. Без въведен токън навън не се изпраща нищо.
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_Servers extends core_Manager
{
    /**
     * Заглавие
     */
    public $title = 'Връзка на Аида';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Сървър на Аида';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, plg_Modified, plg_CryptStore, ai_Wrapper';


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'name=Сървър,address,state,tokenExpiresOn,lastCheckOn,lastError,tools=Действия';


    /**
     * Колони, които се скриват, докато са празни
     */
    public $hideListFieldsIfEmpty = 'tokenExpiresOn,lastCheckOn,lastError';


    /**
     * Права
     */
    public $canList = 'admin';
    public $canSingle = 'no_one';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'no_one';


    /** Въвеждане на токън, проверка, прекъсване и потвърждаване, че инсталацията е преместена */
    public $canConnect = 'admin';
    public $canCheck = 'admin';
    public $canDisconnect = 'admin';
    public $canMoved = 'admin';


    /** Отказите, след които връзката чака нов токън */
    const NEEDS_TOKEN = array('auth_failed', 'token_expired', 'revoked');


    /** Началото на кода за активиране: въвежда се на мястото на токъна */
    const CODE_PREFIX = 'aidaact_';


    /** Колко дни преди изтичането на токъна се предупреждава */
    const WARN_DAYS = 14;


    /** Без въведен токън */
    const NOT_CONNECTED = 'Аида още не е свързана. Записаните разговори могат да се четат.';


    /** Обясненията на отказите за администратора */
    const ERRORS = array(
        'auth_failed' => 'Сървърът не познава този токън',
        'token_expired' => 'Срокът на токъна е изтекъл',
        'revoked' => 'Връзката е отнета от сървъра',
        'suspended' => 'Връзката е спряна от сървъра',
        'not_serving' => 'Сървърът не обслужва други инсталации',
        'ip_not_allowed' => 'Токънът не е разрешен за нашия IP адрес',
        'https_required' => 'Сървърът иска защитена връзка (HTTPS)',
        'unsupported_version' => 'Сървърът работи с друга версия. Обновете bgERP',
        'bad_address' => 'Адресът трябва да започва с https://',
        'certificate' => 'Сертификатът на сървъра не може да бъде проверен',
        'unreachable' => 'Няма връзка със сървъра',
        'bad_response' => 'На този адрес не отговаря сървър на Аида',
        'copied' => 'Адресът, базата или машината са сменени. Ако инсталацията е преместена, потвърдете го. Ако е копие, въведете отделен токън',
    );


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('name', 'varchar(128)', 'caption=Сървър,input=none');
        $this->FLD('address', 'varchar(255)', 'caption=Адрес,mandatory');
        $this->FLD('token', 'password(255,autocomplete=off)', 'caption=Токън или код,mandatory,crypt,column=none,single=none');
        $this->FLD('state', 'enum(pending=Чака токън,approved=Свързана,suspended=Спряна)', 'caption=Състояние,notNull,value=pending,input=none');
        $this->FLD('tokenExpiresOn', 'datetime(format=smartTime)', 'caption=Токънът е до,input=none');
        $this->FLD('installationRef', 'int', 'caption=Номер на инсталацията при сървъра,input=none,column=none');
        $this->FLD('statusMinutes', 'int', 'caption=Проверка през,unit=мин.,input=none,column=none');
        $this->FLD('lastCheckOn', 'datetime(format=smartTime)', 'caption=Последна проверка,input=none');
        $this->FLD('lastError', 'varchar(32)', 'caption=Проблем,input=none');
        $this->FLD('envFingerprint', 'varchar(64)', 'caption=Отпечатък на средата,input=none,column=none');

        $this->setDbUnique('address');
    }


    /** Сървърът на тази инсталация; null - няма запис */
    public static function getDefault()
    {
        $query = self::getQuery();
        $query->orderBy('id', 'ASC');
        $query->limit(1);

        return $query->fetch() ?: null;
    }


    /**
     * По какво се познава, че инсталацията е копирана или преместена
     *
     * В Docker името на машината се сменя при всяко създаване на контейнера и не участва
     */
    protected static function getFingerprint()
    {
        $parts = array(defined('BGERP_ABSOLUTE_HTTP_HOST') ? BGERP_ABSOLUTE_HTTP_HOST : '', EF_DB_HOST, EF_DB_NAME, isDocker() ? '' : php_uname('n'));

        return hash('sha256', implode('|', $parts));
    }


    /**
     * Проверява връзката и записва състоянието ѝ
     *
     * @param stdClass $rec
     *
     * @return bool дали сървърът отговаря
     */
    public static function check($rec)
    {
        if (!strlen($rec->token ?? '')) return false;

        if (!empty($rec->envFingerprint) && $rec->envFingerprint !== self::getFingerprint()) {
            // Копието не изпраща нищо, докато администраторът не реши
            $res = array('error' => array('code' => 'copied'));
        } else {
            $res = aida_ServerLink::call($rec->address, $rec->token, 'status', self::describeInstallation());
            $rec->lastCheckOn = dt::now();
        }

        $code = $res['error']['code'] ?? null;
        if ($code === null) {
            $rec->state = 'approved';
            $rec->lastError = null;
            $rec->envFingerprint = self::getFingerprint();
            $rec->installationRef = (int) ($res['result']['installationRef'] ?? 0) ?: null;
            $rec->statusMinutes = min(1440, max(10, (int) ($res['result']['statusMinutes'] ?? 60)));
            $expiresOn = $res['result']['tokenExpiresOn'] ?? null;
            $rec->tokenExpiresOn = is_string($expiresOn) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $expiresOn) ? $expiresOn : null;
        } else {
            // При прекъсната връзка състоянието остава: сървърът не е казал нищо друго
            if (in_array($code, self::NEEDS_TOKEN, true)) $rec->state = 'pending';
            if (in_array($code, array('suspended', 'copied'), true)) $rec->state = 'suspended';
            if ($rec->lastError !== $code) self::logWarning('Проблем с връзката на Аида: ' . $code, $rec->id);
            $rec->lastError = $code;
        }
        // Записва се копие: plg_CryptStore криптира токъна в самия запис
        self::save(clone $rec, 'state,lastError,envFingerprint,installationRef,statusMinutes,tokenExpiresOn,lastCheckOn');

        return $code === null;
    }


    /** Защо Аида не може да отговаря; null - свързана е */
    public static function getProblem()
    {
        // Със smart Аида работи в същия процес и таблицата я няма
        $rec = core_Packs::isInstalled('aida') ? self::getDefault() : null;
        if (!$rec || !strlen($rec->token ?? '')) return self::NOT_CONNECTED;
        if ($rec->state === 'approved') return null;

        return $rec->lastError ? 'Аида не е свързана: ' . mb_strtolower(mb_substr(self::getErrorText($rec->lastError), 0, 1)) . mb_substr(self::getErrorText($rec->lastError), 1) . '.' : self::NOT_CONNECTED;
    }


    /**
     * Заявка към сървъра за работа на Аида. Отказът на самата връзка се записва и администраторът го вижда
     *
     * @return array виж aida_ServerLink::call()
     */
    public static function call($operation, $params)
    {
        $rec = self::getDefault();
        if (!$rec || !strlen($rec->token ?? '')) return array('error' => array('code' => 'auth_failed', 'retryable' => false));
        // Копието не бива да се представя за инсталацията
        if (!empty($rec->envFingerprint) && $rec->envFingerprint !== self::getFingerprint()) return array('error' => array('code' => 'copied', 'retryable' => false));
        $res = aida_ServerLink::call($rec->address, $rec->token, $operation, $params);
        $code = $res['error']['code'] ?? null;
        if ($code === 'suspended' || in_array($code, self::NEEDS_TOKEN, true)) self::check($rec);

        return $res;
    }


    /**
     * Сменя кода за активиране с токен. Кодът е еднократен, а при прекъсната връзка може да се опита пак
     *
     * @return string|null кодът на отказа
     */
    protected static function activate($rec, $code)
    {
        $res = aida_ServerLink::call($rec->address, $code, 'installation.activate', array());
        $token = $res['result']['token'] ?? null;
        if (is_string($token) && $token !== '') {
            self::save((object) array('id' => $rec->id, 'token' => $token, 'state' => 'pending', 'lastError' => null, 'envFingerprint' => null), 'token,state,lastError,envFingerprint');
            self::logWrite('Активиране на връзката на Аида с код', $rec->id);

            return null;
        }
        $error = $res['error']['code'] ?? 'bad_response';
        self::save((object) array('id' => $rec->id, 'lastError' => $error, 'lastCheckOn' => dt::now()), 'lastError,lastCheckOn');

        return $error;
    }


    /** Изтичащият токън се сменя от администратор: предупреждава се от две седмици по-рано, веднъж дневно */
    protected static function warnExpiring($rec)
    {
        if (!$rec->tokenExpiresOn || $rec->tokenExpiresOn > dt::addDays(self::WARN_DAYS) || $rec->tokenExpiresOn <= dt::now()) return;
        if (core_Permanent::get('aidaTokenWarning') === dt::today()) return;
        core_Permanent::set('aidaTokenWarning', dt::today(), 2880);
        $msg = '|Връзката на Аида спира на|* ' . dt::mysql2verbal($rec->tokenExpiresOn, 'd.m.Y') . '. |Нужен е нов токън';
        foreach (core_Users::getByRole('admin') as $userId) bgerp_Notifications::add($msg, array('aida_Servers', 'list'), $userId, 'warning');
    }


    /** Каквото сървърът научава за инсталацията: адрес, номер, фирма и какво може да поиска от нея */
    protected static function describeInstallation()
    {
        $company = crm_Companies::fetchOwnCompany();
        $commands = array();
        foreach (glob(__DIR__ . '/command/*.class.php') as $file) {
            $class = 'aida_command_' . basename($file, '.class.php');
            if (!cls::load($class, true)) continue;
            foreach (cls::get($class)->getCommands() as $name => $contract) $commands[$name] = (int) ($contract['version'] ?? 1);
        }
        ksort($commands);

        return array('address' => rtrim(core_App::getBoot(true), '/'), 'serialNo' => (string) core_Setup::getBGERPUniqId(), 'company' => (string) ($company->company ?? ''),
            'capabilities' => array('commands' => $commands, 'language' => core_Lg::getCurrent(), 'currency' => acc_Periods::getBaseCurrencyCode()));
    }


    /** Обяснението на проблема с връзката */
    public static function getErrorText($code)
    {
        return tr(self::ERRORS[$code] ?? 'Сървърът отказа заявката');
    }


    /**
     * Какви роли са нужни за действието
     */
    protected static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null)
    {
        // Със smart Аида работи в същия процес и таблицата я няма
        if (!core_Packs::isInstalled('aida')) $roles = 'no_one';
        if (!$rec) return;
        $hasToken = strlen($rec->token ?? '') > 0;
        $isCopied = ($rec->lastError ?? null) === 'copied';
        if ($action === 'disconnect' && !$hasToken) $roles = 'no_one';
        if ($action === 'check' && (!$hasToken || $isCopied)) $roles = 'no_one';
        if ($action === 'moved' && !$isCopied) $roles = 'no_one';
    }


    /**
     * След преобразуване на записа във вербален вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec)
    {
        if ($rec->lastError) $row->lastError = core_Type::escape(self::getErrorText($rec->lastError));
        $links = array();
        foreach (array('connect' => strlen($rec->token ?? '') ? 'Нов токън' : 'Въвеждане на токън', 'check' => 'Проверка', 'moved' => 'Инсталацията е преместена', 'disconnect' => 'Прекъсване') as $action => $caption) {
            if ($mvc->haveRightFor($action, $rec)) $links[] = ht::createLink(tr($caption), array($mvc, $action, $rec->id), $action === 'disconnect' ? 'Токънът ще бъде изтрит. Да се прекъсне ли връзката?' : false);
        }
        $row->tools = implode(' | ', $links);
    }


    /** Въвеждане на токъна; връзката се проверява веднага */
    public function act_Connect()
    {
        $this->requireRightFor('connect');
        expect($rec = self::fetch(Request::get('id', 'int')));
        $this->requireRightFor('connect', $rec);

        $form = $this->getForm();
        $form->title = 'Свързване на Аида';
        $form->setDefault('id', $rec->id);
        $form->setDefault('address', $rec->address);
        $form->input();
        if ($form->isSubmitted()) {
            $address = rtrim(trim($form->rec->address), '/');
            if (!aida_ServerLink::isAllowed($address)) $form->setError('address', self::ERRORS['bad_address']);
            if (self::fetch(array("#address = '[#1#]' AND #id != [#2#]", $address, $rec->id), 'id', false)) $form->setError('address', 'Вече има сървър с този адрес');
            if (!$form->gotErrors()) {
                // Нов токън е и решението за копирана инсталация, затова отпечатъкът започва отначало
                $given = trim($form->rec->token);
                $isCode = strpos($given, self::CODE_PREFIX) === 0;
                $new = (object) array('id' => $rec->id, 'address' => $address, 'name' => parse_url($address, PHP_URL_HOST), 'token' => $isCode ? '' : $given,
                    'state' => 'pending', 'lastError' => null, 'envFingerprint' => null, 'installationRef' => null, 'tokenExpiresOn' => null, 'statusMinutes' => null);
                self::save($new);
                $this->logWrite('Въвеждане на токън за връзката на Аида', $rec->id);
                if ($isCode && ($error = self::activate($new, $given))) return new Redirect(array($this, 'list'), self::getErrorText($error), 'error');

                return $this->checkAndRedirect($rec->id);
            }
        }
        $form->toolbar->addSbBtn('Свързване', 'save', 'ef_icon=img/16/disk.png');
        $form->toolbar->addBtn('Отказ', array($this, 'list'), 'ef_icon=img/16/close-red.png');

        return $this->renderWrapping($form->renderHtml());
    }


    /** Проверка на връзката веднага */
    public function act_Check()
    {
        $this->requireRightFor('check');
        expect($rec = self::fetch(Request::get('id', 'int')));
        $this->requireRightFor('check', $rec);

        return $this->checkAndRedirect($rec->id);
    }


    /** Администраторът потвърждава, че това е същата инсталация на ново място */
    public function act_Moved()
    {
        $this->requireRightFor('moved');
        expect($rec = self::fetch(Request::get('id', 'int')));
        $this->requireRightFor('moved', $rec);
        $rec->envFingerprint = null;
        self::save($rec, 'envFingerprint');
        $this->logWrite('Потвърдено преместване на инсталацията', $rec->id);

        return $this->checkAndRedirect($rec->id);
    }


    /** Прекъсване: токънът се изтрива и навън не се изпраща нищо */
    public function act_Disconnect()
    {
        $this->requireRightFor('disconnect');
        expect($rec = self::fetch(Request::get('id', 'int')));
        $this->requireRightFor('disconnect', $rec);
        // type_Password не записва null
        $rec->token = '';
        foreach (array('lastError', 'envFingerprint', 'installationRef', 'tokenExpiresOn', 'statusMinutes') as $name) $rec->{$name} = null;
        $rec->state = 'pending';
        self::save($rec);
        $this->logWrite('Прекъсване на връзката на Аида', $rec->id);

        return new Redirect(array($this, 'list'), '|Връзката е прекъсната');
    }


    protected function checkAndRedirect($id)
    {
        $rec = self::fetch($id, '*', false);
        if (self::check($rec)) return new Redirect(array($this, 'list'), '|Аида е свързана със сървъра');

        return new Redirect(array($this, 'list'), self::getErrorText($rec->lastError), 'error');
    }


    /** Редовната проверка; спряна или прекъсната връзка се проверява при всяко пускане */
    public function cron_Check()
    {
        $query = self::getQuery();
        while ($rec = $query->fetch()) {
            $code = trim((string) aida_Setup::get('ACTIVATION_CODE'));
            if (!strlen($rec->token ?? '') && $code !== '' && !in_array($rec->lastError, self::NEEDS_TOKEN, true)) {
                if (self::activate($rec, $code)) continue;
                $rec = self::fetch($rec->id, '*', false);
            }
            self::warnExpiring($rec);
            // Без токън, с отказан токън и при копие решава администраторът
            if (!strlen($rec->token ?? '') || in_array($rec->lastError, self::NEEDS_TOKEN, true) || $rec->lastError === 'copied') continue;
            if ($rec->state === 'approved' && !$rec->lastError && $rec->lastCheckOn && dt::addSecs(60 * ($rec->statusMinutes ?: 60), $rec->lastCheckOn) > dt::now()) continue;
            self::check($rec);
        }
    }


    /** Сървърът по подразбиране се записва само веднъж; после важи записът */
    public function loadSetupData()
    {
        if (self::getDefault()) return '';
        $address = rtrim(aida_Setup::get('DEFAULT_SERVER'), '/');
        $rec = (object) array('name' => parse_url($address, PHP_URL_HOST), 'address' => $address, 'state' => 'pending');
        self::save($rec);

        return "<li class='debug-new'>Добавен е сървърът на Аида, който чака токън</li>";
    }
}
