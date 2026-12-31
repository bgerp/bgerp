<?php


/**
 * Клас 'aida_Servers' - сървърът, който обслужва Аида в инсталация без smart, и връзката с него
 *
 * Връзката се отваря винаги оттук. Без въведен токън навън не се изпраща нищо. Първият запис е основният сървър, а
 * вторият - резервният: на него минават новите разговори, докато основният не отговаря.
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta EOOD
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


    /** Втора връзка, със собствен адрес и токън */
    public $canAddbackup = 'admin';


    /**
     * Номерата на сесиите и съобщенията от резервния сървър започват тук оттук нататък: двата сървъра броят
     * независимо и без това еднакъв номер би смесил два разговора
     */
    const BACKUP_BASE = 1000000000;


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


    /** Резервният сървър; null - няма */
    public static function getBackup()
    {
        $query = self::getQuery();
        $query->orderBy('id', 'ASC');
        $query->limit(2);
        $query->fetch();

        return $query->fetch() ?: null;
    }


    /** Сървърът, на който е сесията; null - основният */
    public static function getIdBySession($sessionId)
    {
        return self::isBackupNumber($sessionId) ? (self::getBackup()->id ?? null) : null;
    }


    /** Сървърът за нов разговор: резервният само докато за основния се знае, че не отговаря. null - основният */
    public static function getIdForNew()
    {
        $main = self::getDefault();
        if (!$main || $main->state !== 'approved' || !$main->lastError) return null;
        $backup = self::getBackup();

        return $backup && !$backup->lastError ? self::getOtherId(null) : null;
    }


    /** Другият свързан сървър; без него - същият */
    public static function getOtherId($serverId)
    {
        $other = $serverId ? self::getDefault() : self::getBackup();
        if (!$other || $other->state !== 'approved' || !strlen($other->token ?? '')) return $serverId;

        return $serverId ? null : (int) $other->id;
    }


    /** Дали номерът на сесия или съобщение е от резервния сървър */
    public static function isBackupNumber($number)
    {
        return (int) $number > self::BACKUP_BASE;
    }


    /** Номер от сървъра -> номерът му тук */
    public static function toLocalNumber($serverId, $number)
    {
        return (int) $number + ($serverId ? self::BACKUP_BASE : 0);
    }


    /** Номерът тук -> номерът при сървъра */
    public static function toServerNumber($number)
    {
        return (int) $number - (self::isBackupNumber($number) ? self::BACKUP_BASE : 0);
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
            if (isset($res['result'])) {
                core_Permanent::set('aidaCapabilities' . $rec->id, self::getCapabilitiesHash(), 100000);
                core_Permanent::set('aidaCanListen' . $rec->id, empty($res['result']['canListen']) ? 'no' : 'yes', 100000);
            }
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
        if (($code === null || $code === 'not_serving') && $rec->id == (self::getDefault()->id ?? null)) {
            core_Permanent::set('aidaSeatSync' . $rec->id, empty($res['result']['seatSync']) ? 'no' : 'yes', 100000);
            if (!empty($res['result']['seatSync'])) aida_plg_Seats::synchronize($rec);
        }
        if ($code === null && $rec->installationRef && isset($res['result']['usage']) && !cls::load('ai_Setup', true)) {
            aida_Usage::remember($rec, $res['result']['usage']);
        }

        return $code === null;
    }


    /**
     * Разпознава ли сървърът реч
     *
     * @param int|null $serverId null - основният сървър
     *
     * @return bool
     */
    public static function canListen($serverId = null)
    {
        $id = $serverId ?: (self::getDefault()->id ?? null);

        return $id && core_Permanent::get('aidaCanListen' . $id) === 'yes';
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
     * @param int|null $serverId null - основният сървър
     * @param int      $timeout  секундите, които чакаме отговор
     *
     * @return array виж aida_ServerLink::call()
     */
    public static function call($operation, $params, $serverId = null, $timeout = aida_ServerLink::TIMEOUT)
    {
        $rec = $serverId ? self::fetch((int) $serverId, '*', false) : self::getDefault();
        if (!$rec || !strlen($rec->token ?? '')) return array('error' => array('code' => 'auth_failed', 'retryable' => false));
        // Копието не бива да се представя за инсталацията
        if (!empty($rec->envFingerprint) && $rec->envFingerprint !== self::getFingerprint()) return array('error' => array('code' => 'copied', 'retryable' => false));
        $res = aida_ServerLink::call($rec->address, $rec->token, $operation, $params, $timeout);
        $code = $res['error']['code'] ?? null;
        if ($code === 'suspended' || in_array($code, self::NEEDS_TOKEN, true)) {
            self::check($rec);
        } elseif (!empty($res['error']['notSent']) ? $rec->lastError !== $code : $code === null && $rec->lastError) {
            // Докато за основния сървър се знае, че не отговаря, новите разговори не го чакат
            if ($code) self::logWarning('Проблем с връзката на Аида: ' . $code, $rec->id);
            self::save((object) array('id' => $rec->id, 'lastError' => $code), 'lastError');
        }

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
        $key = 'aidaTokenWarning' . $rec->id;
        if (core_Permanent::get($key) === dt::today()) return;
        core_Permanent::set($key, dt::today(), 2880);
        $msg = '|Връзката на Аида със|* ' . $rec->name . ' |спира на|* ' . dt::mysql2verbal($rec->tokenExpiresOn, 'd.m.Y') . '. |Нужен е нов токън';
        foreach (core_Users::getByRole('admin') as $userId) bgerp_Notifications::add($msg, array('aida_Servers', 'list'), $userId, 'warning');
    }


    /** Каквото сървърът научава за инсталацията: адрес, номер, фирма и какво може да поиска от нея */
    protected static function describeInstallation()
    {
        $company = crm_Companies::fetchOwnCompany();

        return array('usage' => !cls::load('ai_Setup', true), 'address' => rtrim(core_App::getBoot(true), '/'), 'serialNo' => (string) core_Setup::getBGERPUniqId(), 'company' => (string) ($company->company ?? ''),
            'capabilities' => array('commands' => aida_CommandRuns::getAvailable(), 'packs' => array_values(core_Packs::getUsedPacksNamesArr()), 'language' => core_Lg::getCurrent(), 'currency' => acc_Periods::getBaseCurrencyCode()));
    }


    /** Само действащи връзки на тази инсталация, без копия с чужд отпечатък. */
    public static function usageServers()
    {
        $servers = array();
        $query = self::getQuery();
        $query->where("#state = 'approved' AND #installationRef > 0");
        $query->orderBy('id', 'ASC');
        while ($rec = $query->fetch()) {
            if (!empty($rec->token) && ($rec->envFingerprint ?? null) === self::getFingerprint()) $servers[$rec->id] = $rec;
        }

        return $servers;
    }


    /** Отпечатъкът на командите и пакетите, които сървърът знае */
    protected static function getCapabilitiesHash()
    {
        return md5(json_encode(array(aida_CommandRuns::getAvailable(), array_values(core_Packs::getUsedPacksNamesArr()))));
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
        if ($action === 'addbackup' && $roles !== 'no_one' && (!strlen(self::getDefault()->token ?? '') || self::getBackup())) $roles = 'no_one';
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
        if (($main = self::getDefault()) && $rec->id != $main->id) $row->name .= ' (' . tr('резервен') . ')';
        if (!empty($rec->lastError)) {
            $row->lastError = core_Type::escape(self::getErrorText($rec->lastError));
            // Спряното обслужване не отменя одобрението на връзката.
            if (isset($row->state) && ($rec->state ?? null) === 'approved' && $rec->lastError === 'not_serving') {
                $row->state = tr('Спряно обслужване');
            }
        }
        $links = array();
        foreach (array('connect' => strlen($rec->token ?? '') ? 'Нов токън' : 'Въвеждане на токън', 'check' => 'Проверка', 'moved' => 'Инсталацията е преместена', 'disconnect' => 'Прекъсване') as $action => $caption) {
            if ($mvc->haveRightFor($action, $rec)) $links[] = ht::createLink(tr($caption), array($mvc, $action, $rec->id), $action === 'disconnect' ? 'Токънът ще бъде изтрит. Да се прекъсне ли връзката?' : false);
        }
        $row->tools = implode(' | ', $links);
    }


    protected static function on_AfterPrepareListToolbar($mvc, &$data)
    {
        if ($mvc->haveRightFor('addbackup')) $data->toolbar->addBtn('Резервен сървър', array($mvc, 'connect'), 'ef_icon=img/16/add.png,title=Поема новите разговори|*, |докато основният сървър не отговаря');
    }


    /** Въвеждане на токъна; връзката се проверява веднага. Без номер на запис се добавя резервният сървър */
    public function act_Connect()
    {
        $id = Request::get('id', 'int');
        $this->requireRightFor($id ? 'connect' : 'addbackup');
        $rec = (object) array('id' => null, 'address' => null);
        if ($id) {
            expect($rec = self::fetch($id));
            $this->requireRightFor('connect', $rec);
        }

        $form = $this->getForm();
        $form->title = $id ? 'Свързване на Аида' : 'Резервен сървър на Аида';
        $form->setDefault('id', $rec->id);
        $form->setDefault('address', $rec->address);
        $form->input();
        if ($form->isSubmitted()) {
            $address = rtrim(trim($form->rec->address), '/');
            if (!aida_ServerLink::isAllowed($address)) $form->setError('address', self::ERRORS['bad_address']);
            if (self::fetch(array("#address = '[#1#]' AND #id != [#2#]", $address, (int) $rec->id), 'id', false)) $form->setError('address', 'Вече има сървър с този адрес');
            if (!$form->gotErrors()) {
                // Нов токън е и решението за копирана инсталация, затова отпечатъкът започва отначало
                $given = trim($form->rec->token);
                $isCode = strpos($given, self::CODE_PREFIX) === 0;
                $new = (object) array('id' => $rec->id, 'address' => $address, 'name' => parse_url($address, PHP_URL_HOST), 'token' => $isCode ? '' : $given,
                    'state' => 'pending', 'lastError' => null, 'envFingerprint' => null, 'installationRef' => null, 'tokenExpiresOn' => null, 'statusMinutes' => null);
                self::save($new);
                $this->logWrite('Въвеждане на токън за връзката на Аида', $new->id);
                if ($isCode && ($error = self::activate($new, $given))) return new Redirect(array($this, 'list'), self::getErrorText($error), 'error');

                return $this->checkAndRedirect($new->id);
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
        $mainId = self::getDefault()->id ?? null;
        $query = self::getQuery();
        while ($rec = $query->fetch()) {
            // Кодът от конфигурацията е за основния сървър
            $code = $rec->id == $mainId ? trim((string) aida_Setup::get('ACTIVATION_CODE')) : '';
            if (!strlen($rec->token ?? '') && $code !== '' && !in_array($rec->lastError, self::NEEDS_TOKEN, true)) {
                if (self::activate($rec, $code)) continue;
                $rec = self::fetch($rec->id, '*', false);
            }
            self::warnExpiring($rec);
            // Без токън, с отказан токън и при копие решава администраторът
            if (!strlen($rec->token ?? '') || in_array($rec->lastError, self::NEEDS_TOKEN, true) || $rec->lastError === 'copied') continue;
            // Нов пакет или собствен инструмент се съобщава веднага
            $isKnown = core_Permanent::get('aidaCapabilities' . $rec->id) === self::getCapabilitiesHash();
            if ($isKnown && $rec->state === 'approved' && !$rec->lastError && $rec->lastCheckOn && dt::addSecs(60 * ($rec->statusMinutes ?: 60), $rec->lastCheckOn) > dt::now()) continue;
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
