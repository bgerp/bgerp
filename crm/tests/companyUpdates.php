<?php
// Standalone regression for the checkout, review and mail decisions. No network or database.
require dirname(__DIR__) . '/CompanyRegistry.class.php';
require dirname(__DIR__) . '/CompanyUpdates.class.php';
require dirname(__DIR__) . '/CompanyUpdateTools.class.php';
require dirname(__DIR__, 2) . '/email/Rfc822Addr.class.php';

class core_Manager {
    public static $rows = array();
    public static function save(&$row, $fields = null, $mode = null) {
        if (empty($row->id)) { $row->id = count(self::$rows) + 1; $row->state = 'pending'; }
        self::$rows[$row->id] = clone $row;
        return $row->id;
    }
    public static function fetch($id) {
        if (is_array($id)) {
            foreach (self::$rows as $row) if ($row->sourceKey === $id[1]) return clone $row;
            return null;
        }
        return isset(self::$rows[$id]) ? clone self::$rows[$id] : null;
    }
    public static function haveRightFor($action, $rec, $user = null) { return true; }
    public static function getQuery() { return new FakeQuery(self::$rows); }
}
class FakeQuery {
    private $rows, $companyId;
    public function __construct($rows) { $this->rows = $rows; }
    public function where($cond) { $this->companyId = $cond[1]; }
    public function show($fields) {}
    public function fetch() {
        while ($row = array_shift($this->rows)) {
            if ($row->companyId == $this->companyId && $row->source === 'registry' && $row->state === 'declined') return clone $row;
        }
        return null;
    }
}
class crm_Setup {
    const BGERP_OWN_COMPANY_ID = 1;
    public static function get($key) { return 'yes'; }
}
class core_Users { public static function isPowerUser() { return true; } public static function getCurrent() { return 7; } }
class cls { public static function get($class) { if ($class === 'ai_toolbox_QuickDocs') return new FakeMailer(); return (object) array('db' => new FakeDb(), 'dbTableName' => 'requests'); } }
class ai_Agents { public static function getToolContext() { return array('sessionId' => 1); } }
class llm_Sessions { public static function fetch($id) { return (object) array('id' => $id, 'scheduledTaskId' => 1, 'parentSessionId' => null); } }
class ai_ScheduledTasks { public static function authorizeTool(...$args) {} }
class email_Outgoings { public static function getHandle($id) { return 'Eml' . $id; } }
class doc_Containers {
    public $that = 41;
    public static function getDocumentByHandle($handle) { return new self(); }
    public function isInstanceOf($type) { return $type === 'email_Outgoings'; }
}
class FakeMailer {
    public static $drafts = 0, $sends = 0, $uncertain = false;
    public function useTool($name, $params) {
        verify($params['to'] === array('client@example.test') && $params['cc'] === array(), 'Only the address from CRM receives a confirmation');
        if ($name === 'create_email') {
            self::$drafts++;
            return array('created' => true, 'docHandle' => '#Eml41');
        }
        self::$sends++;
        return self::$uncertain ? array('sent' => false, 'outcomeUnknown' => true) : array('sent' => true);
    }
}
class FakeDb { public function tableExists($table) { return true; } }
class core_Locks { public static function obtain(...$args) { return true; } public static function release($id) {} }
class core_Packs { public static function isInstalled($pack) { return false; } }
class email_Incomings {
    public static $mail;
    public static function getHandle($id) { return 'Inc' . $id; }
    public static function fetch($id) { return self::$mail; }
    public static function haveRightFor(...$args) { return true; }
}
class crm_Companies {
    public static $company, $writes = 0;
    public static function fetch($id) { return clone self::$company; }
    public static function save($row, $fields) { self::$company = clone $row; self::$writes++; }
    public static function logWrite(...$args) {}
}
class crm_Persons {
    public static $businessEmail;
    private $person;
    public static function getQuery() {
        $query = new self();
        if (self::$businessEmail) $query->person = (object) array('buzEmail' => self::$businessEmail);
        return $query;
    }
    public function where($expr) {}
    public function show($fields) {}
    public function fetch() { $person = $this->person; $this->person = null; return $person; }
}
class dt { public static function now() { return '2026-11-29 10:00:00'; } public static function today() { return '2026-11-29'; } }
class core_Cache { public static function get(...$args) { return false; } public static function set(...$args) {} }
class drdata_VatRegister { public static function isActual() { return false; } }
class drdata_Countries { public static function getIdByName($name) { return 1; } }
class drdata_Vats {
    public static function isBulstat($id) { return true; }
    public static $brra;
    public static function getFromBrra($id, $timeout) { return self::$brra ?: (object) array('name' => 'Example AD', 'address' => 'New street 4'); }
}
class type_Emails { public static function toArray($v) { return array($v); } }
class bgerp_Notifications { public static function add(...$args) {} }

function verify($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}
$original = (object) array('id' => 12, 'folderId' => 24, 'state' => 'active', 'inCharge' => 9, 'country' => 1, 'uicId' => '123456786',
    'vatId' => 'BG123456786', 'name' => 'Example OOD', 'address' => 'Old street 2', 'pCode' => '5000', 'place' => 'VT',
    'email' => 'client@example.test', 'validFrom' => '2025-01-01');
$headers = array('from' => array('Client <Client@example.test>'), 'reply-to' => array('elsewhere@example.test'));
$mail = (object) array('accId' => 2, 'fromEml' => 'Client@example.test', 'headers' => $headers);
verify(crm_CompanyRegistry::contactAddress($original, $mail) === $original->email, 'Return the address on file');
$mail->accId = 1;
verify(crm_CompanyRegistry::contactAddress($original, $mail) === $original->email, 'The receiving mailbox does not affect contact matching');
foreach (array(array(), array('external@example.test'), array('Client@example.test, second@example.test'),
    array('Client@example.test', 'second@example.test'), array('"Client@example.test" <external@example.test>')) as $from) {
    $mail->headers['from'] = $from;
    verify(crm_CompanyRegistry::contactAddress($original, $mail) === null, 'A missing, ambiguous or mismatched From must not match a contact');
}
crm_Persons::$businessEmail = 'buyer@example.test';
$mail->fromEml = 'Buyer@example.test';
$mail->headers['from'] = array($mail->fromEml);
verify(crm_CompanyRegistry::contactAddress($original, $mail) === crm_Persons::$businessEmail, 'Business email of an existing company contact');
crm_Persons::$businessEmail = null;
verify(crm_CompanyRegistry::same('address', 'улица Първа 3', 'ул. Първа 3'), 'Address formatting');
verify(!crm_CompanyRegistry::same('name', 'Пример ООД', 'Пример АД'), 'Legal form change');
verify(crm_CompanyRegistry::same('address', 'р-н Красно село, ж.к. Хиподрума, бул. Цар Борис ІІІ, № 7А, ет. 8, офис 10', 'р-н Красно Село, ж.к. Хиподрума, бул. Цар Борис Iii 7A, ет. 8, ап, офис 10'), 'Number sign, look-alike letters and an empty apartment label');
verify(!crm_CompanyRegistry::same('address', 'бул. Цар Борис III 7А, ет. 8', 'бул. Цар Борис III 7А, ет. 9'), 'A different floor is a change');
verify(!crm_CompanyRegistry::same('address', 'ул. Първа 3, ап. 5', 'ул. Първа 3, ап. 6'), 'A different apartment is a change');
verify(!crm_CompanyRegistry::same('address', 'ул. Първа 3', 'ул. Първа 13'), 'A different street number is a change');
verify(!crm_CompanyRegistry::changes($original, array('pCode' => '', 'email' => 'new@example.test')), 'Blank and sensitive fields excluded');

crm_Companies::$company = clone $original;
email_Incomings::$mail = (object) array('id' => 31, 'folderId' => 24, 'accId' => 1, 'state' => 'active', 'headers' => $headers, 'fromEml' => 'Client@example.test');
$input = array('address' => 'New street 4');
$first = crm_CompanyUpdates::fromMail(12, 31, $input, null, '');
verify($first['state'] === 'applied' && crm_Companies::$company->name === $original->name && crm_Companies::$company->pCode === '5000', 'Only requested verified field applied');
$again = crm_CompanyUpdates::fromMail(12, 31, $input, null, '');
verify($first['requestId'] === $again['requestId'] && crm_Companies::$writes === 1, 'Replayed mail is idempotent');
$tools = new crm_CompanyUpdateTools();
$params = array('requestId' => $first['requestId'], 'body' => 'Your registered address has been updated.');
verify(!empty($tools->useTool('confirm_company_update', $params)['sent']), 'Confirmed reply');
verify(!empty($tools->useTool('confirm_company_update', $params)['alreadySent']), 'Duplicate confirmation suppressed');
verify(FakeMailer::$drafts === 1 && FakeMailer::$sends === 1, 'One draft and one send');
crm_Companies::$company = clone $original;
email_Incomings::$mail->id = 35;
$pendingReply = crm_CompanyUpdates::fromMail(12, 35, $input, null, '');
FakeMailer::$uncertain = true;
$params['requestId'] = $pendingReply['requestId'];
verify(!empty($tools->useTool('confirm_company_update', $params)['outcomeUnknown']), 'Delivery outcome unknown');
verify(!empty($tools->useTool('confirm_company_update', $params)['outcomeUnknown']) && FakeMailer::$sends === 2, 'An uncertain send needs reconciliation');
crm_Companies::$company = clone $original;
$r = crm_CompanyUpdates::fromMail(12, 32, $input, '2026-01-01', '');
verify($r['state'] === 'pending', 'Unverified historical date');
$r = crm_CompanyUpdates::fromMail(12, 33, $input, null, 'Different invoice email requested');
verify($r['state'] === 'pending', 'Sensitive mixed request goes to review');
$r = crm_CompanyUpdates::fromMail(12, 36, array('address' => 'Different from the registry'), null, '');
verify($r['state'] === 'pending' && crm_Companies::$company->address === $original->address, 'A familiar From cannot authorize an uncorroborated change');
email_Incomings::$mail->fromEml = 'unknown@example.test';
email_Incomings::$mail->headers['from'] = array(email_Incomings::$mail->fromEml);
$r = crm_CompanyUpdates::fromMail(12, 34, $input, null, '');
verify($r['state'] === 'pending' && !$r['contactEmail'], 'Unknown sender never auto-applies');
verify(isset($tools->useTool('confirm_company_update', $params)['error']) && FakeMailer::$sends === 2, 'An unknown contact gets no confirmation');
$apply = new ReflectionMethod('crm_CompanyUpdates', 'apply');
$apply->setAccessible(true);
crm_Companies::$company->address = 'Another edit';
verify($apply->invoke(null, core_Manager::fetch($r['requestId']), true) === 'conflict', 'Stale approval preserves staff edit');
// Отказ от регистъра важи по поле, независимо от последващи редакции на визитката
$registryRows = function () { return array_values(array_filter(core_Manager::$rows, function ($row) { return $row->source === 'registry'; })); };
drdata_Vats::$brra = (object) array('name' => 'ПРОИЗВОДСТВЕНА ПОТРЕБИТЕЛНА ОБСЛУЖВАЩА КООПЕРАЦИЯ "ИЗГРЕВ-93-Ганчо Ламбев"', 'address' => 'ул. Първа 3');
$coop = clone $original;
$coop->id = 50;
$coop->name = 'ППОК "Изгрев-93-Ганчо Ламбев"';
crm_Companies::$company = clone $coop;
crm_CompanyUpdates::callback_checkCompany(50);
$proposals = $registryRows();
verify(count($proposals) === 1 && isset($proposals[0]->proposal['name'], $proposals[0]->proposal['address']), 'Registry proposes name and address');
core_Manager::$rows[$proposals[0]->id]->state = 'declined';
crm_Companies::$company->address = 'ул. Първа 3';
crm_CompanyUpdates::callback_checkCompany(50);
verify(count($registryRows()) === 1, 'A declined name is not proposed again after an unrelated edit');
crm_Companies::$company->place = 'Somewhere else';
crm_CompanyUpdates::callback_checkCompany(50);
verify(count($registryRows()) === 1, 'Nor after any other edit of the company');
drdata_Vats::$brra->name = 'ППОК "Изгрев-94"';
crm_CompanyUpdates::callback_checkCompany(50);
$proposals = $registryRows();
verify(count($proposals) === 2 && $proposals[1]->proposal === array('name' => 'ППОК "Изгрев-94"'), 'A new registry value is proposed again');
drdata_Vats::$brra->name = 'ППОК "Изгрев-95"';
crm_Companies::$company->registryCheck = 'no';
crm_CompanyUpdates::callback_checkCompany(50);
verify(count($registryRows()) === 2, 'Companies opted out of the registry check get no proposals');
drdata_Vats::$brra = null;

echo "OK: CRM registry, sender, review, dates, replay, stale proposals and confirmation delivery\n";
