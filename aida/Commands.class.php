<?php


/**
 * Местните команди на Аида: договорът и изпълнението им.
 * Командата `users.get` е в `aida_command_Users`: частта преди точката е името на класа.
 * Всеки клас има getCommands() и run($command, $args, $context). Договорът е: version, write (променя ли данни),
 * params (JSON Schema) и по желание packs (нужните пакети) и secretFolders (false - чете и без границата за
 * секретни папки). Резултатът е масив с прости данни, който се записва в JSON.
 * Класовете в aida/ минават в bgerp, затова не ползват ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_Commands
{
    /** Групите команди, чиито текстове са с дати във вида 2026-12-31 */
    const ISO_DATES = array('documents', 'files', 'threads', 'media');


    /** Началото на командите за собствените инструменти на инсталацията (виж aida_OwnTools) */
    const OWN = 'own.';


    /**
     * Колко минути се помни резултатът на записваща команда с ключ
     */
    const REPEAT_MINUTES = 10080;


    /**
     * Как да се наричат командите в текстовете: команда => име. Празно - със собственото си име
     */
    public static $names = array();


    /**
     * Функция за стъпките на дългите команди в дебъг лога; празно - не се пишат
     */
    public static $trace = null;


    /**
     * Функция с файловете, посочени в разговора (виж aida_SecretFolders::getSessionHandles()); празно - извън разговор
     */
    public static $sessionFiles = null;


    /**
     * Името на команда за текст, който я препоръчва
     *
     * @param string $command
     *
     * @return string
     */
    public static function name($command)
    {
        return self::$names[$command] ?? $command;
    }


    /**
     * Договорът на командата или null, ако я няма
     *
     * @param string $command
     *
     * @return array|null
     */
    public static function get($command)
    {
        $class = self::getClass($command);
        $contract = $class ? (cls::get($class)->getCommands()[$command] ?? null) : null;
        // Без изрично write командата се брои за записваща
        if ($contract) $contract['write'] = ($contract['write'] ?? true) !== false;

        return $contract;
    }


    /**
     * Проверява версията, пакетите и аргументите и изпълнява командата. Правата проверява самата тя
     *
     * @param string $command
     * @param int    $version
     * @param array  $args
     * @param array  $context - userId: кой пита, той е и текущият потребител; addedRoles: ролите, които Аида му
     *                          добавя само за четене; types: какво добавя към каталога на типовете; throughAida: функция за филтъра „през Аида“;
     *                          reactivationChecks: класът с проверките за реактивация (getLastChecks, record).
     *                          fileDrafts: класът, който пази черновите на файлове за текущия разговор (виж aida_utility_FileDrafts).
     *                          memories: класът с паметта (remember); memorySource: откъде е новата бележка; noteSources: функциите с бележките към обект (виж aida_utility_ObjectNotes::collect()).
     *                          scheduledTasks: класовете със задачите по разписание и с изпълненията им.
     *                          dialogs: класовете с разговорите, ходовете, бележките и отчетите.
     *                          sessions: класът със сесиите на модела, за източник на статус извън разговор.
     *                          visuals: класовете с групите и с визуалните материали.
     *                          presentations: класът с регистъра на презентациите.
     *                          isDrawing: функция, която познава рисунките по хендлъра им.
     *                          rowImports: класът с разписките за няколко реда наведнъж; stopAt: краят на времето за пакетен запис; identity: кой потребител е Аида и кои колеги може да са автори.
     *                          archiveLimits: функция с границите за разархивиране (виж aida_utility_Archive::LIMITS).
     *                          isolated, continuation, worker: как се изпълнява действие с документ (виж aida_DocumentStateRunner).
     *                          Попълва се в самата инсталация, не идва от сървъра
     *                          partner: обхватът на разговор с партньор (виж aida_PartnerAccess::run()).
     *                          requestKey: ключът на заявката при запис - повторената заявка връща готовия резултат
     *
     * @return array данните или array('error' => array('code', 'message', ...))
     */
    public static function run($command, $version, $args, $context)
    {
        $contract = self::get($command);
        if (!$contract) return self::error('unavailable', "Unknown command: {$command}");
        if ((int) $version !== (int) $contract['version']) return self::error('unsupported_version', "Unsupported version of {$command}: {$version}");
        foreach (arr::make($contract['packs'] ?? '', true) as $pack) {
            if (!core_Packs::isInstalled($pack)) return self::error('unavailable', "Package not installed: {$pack}");
        }
        $invalid = self::getInvalidParams($contract['params'], $args);
        if ($invalid) return self::error('invalid_params', implode(' ', $invalid), array('invalidParams' => array_keys($invalid)));
        // Част от проверките в ядрото са само за текущия потребител
        if ((int) ($context['userId'] ?? 0) !== (int) core_Users::getCurrent()) return self::error('forbidden', 'The asking user is not the current one.');
        // Партньорът работи само в обхвата на разговора си; без него няма достъп до нищо
        if (!empty($context['partner']) || aida_PartnerAccess::isPartner()) return aida_PartnerAccess::run($command, $args, $context);

        if ($contract['write'] && !empty($context['requestKey'])) return self::runOnce($command, $contract, $args, $context);

        return self::execute($command, $contract, $args, $context);
    }


    /**
     * Записваща команда с ключ: повторението не записва втори път. Прекъснато изпълнение остава с неизвестен край
     */
    protected static function runOnce($command, $contract, $args, $context)
    {
        $key = 'aida_Commands|' . (int) $context['userId'] . '|' . $context['requestKey'];
        $hash = md5(json_encode(array($command, $contract['version'], $args)));
        if (!core_Locks::obtain($key, 600, 1, 1)) return self::error('conflict', 'This request is still running.', array('retryable' => true));
        try {
            $saved = core_Permanent::get($key);
            if (is_array($saved)) {
                if ($saved['hash'] !== $hash) return self::error('conflict', 'This request key was used for another request.');

                return $saved['result'] ?? self::error('internal', 'The request was interrupted and may have been saved. Read the current state before any new write.', array('writeOutcome' => 'unknown'));
            }
            core_Permanent::set($key, array('hash' => $hash), self::REPEAT_MINUTES);
            $result = self::execute($command, $contract, $args, $context);
            core_Permanent::set($key, array('hash' => $hash, 'result' => $result), self::REPEAT_MINUTES);

            return $result;
        } finally {
            core_Locks::release($key);
        }
    }


    /**
     * Самото изпълнение; границата за секретни папки се маха само по договор
     */
    protected static function execute($command, $contract, $args, $context)
    {
        $skipBoundary = ($contract['secretFolders'] ?? true) === false;
        if ($skipBoundary) Mode::push('aiSecretFolderCheck', true);
        // Датите в документите са еднозначни, какъвто и формат да е избран в инсталацията
        $withIsoDates = in_array(strtok($command, '.'), self::ISO_DATES, true);
        if ($withIsoDates) Mode::push('textDateFormat', 'Y-m-d');
        try {
            return cls::get(self::getClass($command))->run($command, $args, $context);
        } finally {
            if ($withIsoDates) Mode::pop('textDateFormat', true);
            if ($skipBoundary) Mode::pop('aiSecretFolderCheck');
        }
    }


    /**
     * Грешка във вида от протокола
     *
     * @return array
     */
    public static function error($code, $message, $extra = array())
    {
        return array('error' => array('code' => $code, 'message' => $message) + $extra);
    }


    /**
     * Отказ или неизвестен край на запис (error, reason или errorCode и данни) във вида от протокола; друг резултат остава същият
     *
     * @param array $res
     *
     * @return array
     */
    public static function fromRefusal($res)
    {
        if (!isset($res['error'])) return $res;
        // Помощен клас с errorCode може да има и reason сред данните си
        $isCoded = isset($res['errorCode']);
        $reason = $res['errorCode'] ?? $res['reason'] ?? null;
        $codes = array('no_rights' => 'forbidden', 'no_access' => 'forbidden', 'missing_document' => 'not_found', 'unknown_param' => 'not_found',
            'file_not_found' => 'not_found', 'busy' => 'conflict', 'stale_document' => 'conflict', 'stale_row' => 'conflict', 'missing_row' => 'not_found', 'unknown_row' => 'not_found', 'not_available' => 'unavailable', 'timeout' => 'unavailable', 'no_add_rights' => 'forbidden', 'save_failed' => 'internal',
            'not_offered' => 'conflict', 'blocked' => 'conflict', 'awaiting_approval' => 'conflict', 'not_reached' => 'failed', 'action_error' => 'failed', 'action_failed' => 'internal',
            'inspection_failed' => 'failed', 'not_executed' => 'unavailable',
            'rejected' => 'conflict', 'link_rejected' => 'conflict', 'invoice_draft' => 'conflict', 'no_invoices' => 'conflict', 'fixed_at_creation' => 'conflict',
            'nothing_to_allocate' => 'conflict', 'fully_allocated' => 'conflict', 'on_delivery' => 'conflict', 'unsupported' => 'unavailable',
            'not_draft' => 'conflict', 'not_cited' => 'conflict', 'form_failed' => 'failed', 'check_failed' => 'failed', 'not_shared' => 'failed', 'failed' => 'failed',
            'not_supported' => 'unavailable', 'not_active' => 'conflict', 'unknown_courier' => 'not_found', 'courier_inactive' => 'unavailable', 'no_courier' => 'conflict', 'no_account' => 'forbidden',
            'courier_not_chosen' => 'conflict', 'form_warning' => 'conflict', 'no_price' => 'failed', 'exists' => 'conflict', 'pending_check' => 'conflict', 'exception' => 'failed', 'redirect' => 'failed',
            'not_found' => 'not_found', 'conflict' => 'conflict', 'unavailable' => 'unavailable', 'invalid_folder' => 'not_found', 'not_unique' => 'conflict', 'not_saved' => 'failed', 'needs_current' => 'conflict',
            'not_accessible' => 'forbidden', 'stale_cursor' => 'conflict', 'limit' => 'conflict', 'group_not_found' => 'not_found', 'operation_failed' => 'failed',
            'unknown_document' => 'not_found', 'not_registered' => 'not_found', 'unknown_file' => 'not_found', 'unknown_repository' => 'not_found', 'folder_unavailable' => 'not_found',
            'access_denied' => 'forbidden', 'not_allowed' => 'conflict', 'needs_choice' => 'conflict', 'nothing_to_generate' => 'conflict', 'no_open_job' => 'conflict', 'generator_failed' => 'failed',
            'missing_indicator' => 'not_found', 'missing_record' => 'not_found', 'unsupported_port' => 'unavailable', 'unverified' => 'failed', 'not_button' => 'conflict', 'stale_button' => 'conflict', 'audit_failed' => 'internal',
            'not_processed' => 'failed', 'converter_unavailable' => 'unavailable', 'conversion_failed' => 'failed', 'unknown_user' => 'not_found', 'not_authorized' => 'forbidden');
        $unknown = !empty($res['outcomeUnknown']);
        $extra = $reason === null ? array() : array('reason' => $reason);
        if ($unknown) $extra['writeOutcome'] = 'unknown';
        $data = array_diff_key($res, array('error' => true, $isCoded ? 'errorCode' : 'reason' => true, 'success' => true, 'outcomeUnknown' => true));
        if ($data) $extra['data'] = $data;

        return self::error($unknown ? 'internal' : ($codes[$reason] ?? 'invalid_params'), $res['error'], $extra);
    }


    /** Отказът на защитата около командата (виж aida_Protection) е с текст в error, а на командата - с обект */
    public static function fromProtection($res)
    {
        if (!is_array($res) || !isset($res['error']) || is_array($res['error'])) return $res;

        return self::error(($res['reason'] ?? null) === 'timeout' ? 'timeout' : 'forbidden', $res['error'], array_diff_key($res, array('error' => 1)));
    }


    /**
     * Класът на командата или null
     */
    protected static function getClass($command)
    {
        if (is_string($command) && strpos($command, self::OWN) === 0) return 'aida_command_Own';
        if (!is_string($command) || !preg_match('/^([a-z][a-zA-Z0-9]*)\.[a-z][a-zA-Z0-9]*$/D', $command, $m)) return null;
        $class = 'aida_command_' . ucfirst($m[1]);

        return cls::load($class, true) ? $class : null;
    }


    /**
     * Липсващите, непознатите и грешните по вид аргументи: име => обяснение. null на незадължителен е като пропуснат
     */
    protected static function getInvalidParams($schema, $args)
    {
        $checks = array('string' => array('is_string', 'text'), 'integer' => array('is_int', 'an integer'), 'boolean' => array('is_bool', 'true or false'),
            'array' => array('is_array', 'an array'), 'object' => array('is_array', 'an object'), 'number' => array(null, 'a finite number'));
        $required = $schema['required'] ?? array();
        $invalid = array();
        foreach ($required as $name) {
            if (!isset($args[$name])) $invalid[$name] = "{$name} is required.";
        }
        foreach ($args as $name => $value) {
            if (isset($invalid[$name]) || ($value === null && isset($schema['properties'][$name]))) continue;
            $check = $checks[$schema['properties'][$name]['type'] ?? ''] ?? null;
            if (!$check) {
                $invalid[$name] = "Unknown parameter: {$name}.";
            } elseif (!($check[0] ? $check[0]($value) : (is_int($value) || is_float($value)))) {
                $invalid[$name] = "{$name} must be {$check[1]}.";
            }
        }

        return $invalid;
    }
}
