<?php


/**
 * Какво вижда и записва Аида, когато пита партньор (външен клиент) от портала. Плановете са в smart/aida/aida-partner-plan.md.
 * Всяка команда на партньор минава само оттук: извън COMMANDS няма нищо, и бъдещите команди са затворени.
 * Обхватът идва от разговора, а не от модела или браузъра: папката, документите, създадени в него, и качените в него файлове.
 * Отказът е еднакъв за чужд и за липсващ документ, а причината остава в журнала.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2027 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_PartnerAccess
{
    /** Плъгинът, който дава правата на модела само докато работи командата */
    const PLUGIN = 'aida_plg_PartnerAccess';


    /** Документите, които партньорът чете и създава през Аида */
    const TYPES = array('cat_Products', 'sales_Quotations', 'marketing_Inquiries2');


    /** Командите и параметрите им. Друг параметър се отказва, а не се пропуска мълчаливо */
    const COMMANDS = array(
        'documents.get'              => array('docHandle', 'fresh', 'page', 'perPage'),
        'documents.search'           => array('search', 'type', 'createdFrom', 'createdTo', 'page', 'itemsPerPage'),
        'documents.getCreateForm'    => array('type', 'params'),
        'documents.findFieldOptions' => array('token', 'query', 'limit'),
        'documents.create'           => array('type', 'params', 'force'),
        'files.get'                  => array('fh', 'format', 'match', 'offset', 'maxContentLength'),
        'products.search'            => array('name', 'limit'),
    );


    /** Отказът за чужд и за липсващ документ или файл */
    const NO_DOCUMENT = 'No such document is available to you in this conversation.';
    const NO_FILE = 'No such file was attached to this conversation.';


    /** Обхватът на командата, която се изпълнява в момента; null - няма такава */
    protected static $scope = null;


    /**
     * Трябва ли потребителят да работи само в партньорски обхват
     */
    public static function isPartner($userId = null)
    {
        $userId = (int) ($userId ?? core_Users::getCurrent());

        return $userId > 0 && core_Users::isContractor($userId);
    }


    /**
     * Папките на контрагенти, споделени в момента с партньора
     *
     * @return array folderId => folderId
     */
    public static function getFolders($userId)
    {
        $userId = (int) $userId;
        if (!self::isPartner($userId) || !core_Packs::isInstalled('colab') || !core_Users::haveRole('partner', $userId)) return array();
        $res = array();
        foreach (colab_Folders::getSharedFolders($userId, false, 'crm_ContragentAccRegIntf') as $folderId) {
            if (doc_Folders::fetchField($folderId, 'state') !== 'closed') $res[(int) $folderId] = (int) $folderId;
        }

        return $res;
    }


    /**
     * Изпълнява команда за партньор
     *
     * @param string   $command
     * @param array    $args    проверени по вид от aida_Commands::run()
     * @param array    $context partner: {folderId, containerIds - създадените в разговора, files - качените в него, productTypes - предлаганите изделия (празно - всички)}
     *
     * @return array данните или грешка (виж aida_Commands::error())
     */
    public static function run($command, $args, $context)
    {
        $scope = self::getScope($context['partner'] ?? null);
        if (!$scope) return aida_Commands::error('forbidden', 'The user has no access to this conversation.');
        if (!isset(self::COMMANDS[$command])) return aida_Commands::error('forbidden', 'This action is not available here.');
        $args = array_filter($args, function ($value) { return $value !== null; });
        $extra = array_diff(array_keys($args), self::COMMANDS[$command]);
        if ($extra) return aida_Commands::error('invalid_params', 'Not available here: ' . implode(', ', $extra) . '.', array('invalidParams' => array_values($extra)));

        return self::within($scope, function () use ($command, $args, $context) {
            try {
                $res = self::execute($command, $args, $context);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);
                // Дали записът е минал, не се знае; текстът на грешката е вътрешен
                $res = aida_Commands::error('failed', 'The action could not be completed. Check the current state before repeating it.');
            }

            return self::cleanError($res);
        });
    }


    /**
     * Изпълнява с правата и контекста на обхвата и връща предишните след това
     */
    protected static function within($scope, $callback)
    {
        $previous = self::$scope;
        // Кешът на правата се отделя, за да не остане разрешение след командата
        aida_ReadAccess::attach(false);
        self::$scope = $scope;
        self::attachPlugin();
        // Формата на запитването взема фирмата от последната отворена папка
        Mode::push('lastActiveContragentFolder', $scope->folderId);
        try {
            return $callback();
        } finally {
            Mode::pop('lastActiveContragentFolder');
            self::$scope = $previous;
            aida_ReadAccess::restore();
        }
    }


    /**
     * Проверява обхвата наново при всяка команда: отнетият достъп важи веднага
     *
     * @return stdClass|null
     */
    protected static function getScope($partner)
    {
        $userId = (int) core_Users::getCurrent();
        $folderId = (int) ($partner['folderId'] ?? 0);
        if ($folderId <= 0 || !isset(self::getFolders($userId)[$folderId])) return null;

        return (object) array('userId' => $userId, 'folderId' => $folderId,
            'containerIds' => array_map('intval', array_values((array) ($partner['containerIds'] ?? array()))),
            'files' => array_map('strval', array_values((array) ($partner['files'] ?? array()))),
            'productTypes' => array_map('intval', array_values((array) ($partner['productTypes'] ?? array()))));
    }


    protected static function attachPlugin()
    {
        static $attached = false;
        if ($attached) return;
        foreach (self::TYPES as $class) cls::get('core_Plugins')->setPlugin($class, self::PLUGIN);
        $attached = true;
    }


    /**
     * Папката на разговора ли е: само тя е позволен контекст (виж aida_utility_Handles::getContext())
     */
    public static function hasFolder($folderId)
    {
        return self::$scope !== null && (int) $folderId === self::$scope->folderId && (int) core_Users::getCurrent() === self::$scope->userId;
    }


    /**
     * Какво дава обхватът за действие с документ
     *
     * @return string|null add - само към правата на модела; single - разрешава
     */
    public static function grants($mvc, $action, $rec, $userId)
    {
        if (self::$scope === null || (int) ($userId ?? core_Users::getCurrent()) !== self::$scope->userId) return null;
        if ($action === 'add') {
            if (!in_array($mvc->className ?? '', array('cat_Products', 'marketing_Inquiries2'), true)) return null;

            return !is_object($rec) || empty($rec->folderId) || (int) $rec->folderId === self::$scope->folderId ? 'add' : null;
        }
        if ($action !== 'single' || !$rec) return null;
        $rec = is_object($rec) && isset($rec->containerId, $rec->folderId, $rec->state) ? $rec : $mvc->fetch(is_object($rec) ? ($rec->id ?? 0) : $rec, 'id,containerId,folderId,state');

        if (!$rec || (int) ($rec->folderId ?? 0) !== self::$scope->folderId) return null;

        return self::isCreatedHere($rec) || self::isVisible($rec) ? 'single' : null;
    }


    /** Създаден ли е документът в този разговор и още ли е в папката му */
    protected static function isCreatedHere($rec)
    {
        return (int) ($rec->folderId ?? 0) === self::$scope->folderId && ($rec->state ?? null) !== 'rejected'
            && in_array((int) ($rec->containerId ?? 0), self::$scope->containerIds, true);
    }


    /**
     * Документът по хендъл, ако партньорът го вижда в портала или е създаден в този разговор
     *
     * @return stdClass|null {doc, mvc, rec, isOwn}
     */
    protected static function getDocument($handle)
    {
        $doc = aida_utility_Handles::findDocument(trim((string) $handle));
        if (!is_object($doc)) return null;
        $mvc = $doc->getInstance();
        if (!in_array($mvc->className ?? '', self::TYPES, true)) return null;
        $rec = $mvc->fetch($doc->that, '*', false);
        if (!is_object($rec) || (int) ($rec->folderId ?? 0) !== self::$scope->folderId) return null;
        $isOwn = self::isCreatedHere($rec);
        if (!$isOwn && !self::isVisible($rec)) return null;

        return (object) array('doc' => $doc, 'mvc' => $mvc, 'rec' => $rec, 'isOwn' => $isOwn);
    }


    /** Правилото на портала за документ в нишка (виж colab_Threads::act_Single()) */
    protected static function isVisible($rec)
    {
        $container = doc_Containers::fetch((int) $rec->containerId, '*', false);
        $thread = $container ? doc_Threads::fetch((int) $container->threadId, '*', false) : null;
        if (!$thread || ($container->visibleForPartners ?? null) !== 'yes' || ($container->state ?? null) === 'rejected') return false;
        if (($container->state ?? null) === 'draft' && !in_array((int) ($container->createdBy ?? 0), self::getColleagues(), true)) return false;

        return colab_Threads::haveRightFor('single', $thread, self::$scope->userId);
    }


    /** Партньорите със споделена папка: само техните чернови се виждат в портала */
    protected static function getColleagues()
    {
        return array_map('intval', array_merge(array_values(colab_Folders::getSharedUsers(self::$scope->folderId)), array(self::$scope->userId)));
    }


    protected static function execute($command, $args, $context)
    {
        switch ($command) {
            case 'documents.get':
                return self::read($args);
            case 'documents.search':
                return aida_utility_PartnerDocuments::search($args, self::$scope, self::getColleagues());
            case 'documents.getCreateForm':
                return self::getForm($args, $context);
            case 'documents.findFieldOptions':
                return self::findOptions($args, $context);
            case 'documents.create':
                return self::create($args, $context);
            case 'products.search':
                return aida_utility_PartnerDocuments::findProducts($args, self::$scope);
            case 'files.get':
                if (!self::hasFile($args['fh'])) return aida_Commands::error('not_found', self::NO_FILE);
                if (!in_array($args['format'] ?? 'markdown', array('markdown', 'text', 'raw'), true)) return aida_Commands::error('invalid_params', 'Invalid format. Use markdown, text or raw.');

                return cls::get('aida_command_Files')->run($command, $args, $context);
        }

        return aida_Commands::error('forbidden', 'This action is not available here.');
    }


    /** Качен ли е файлът в този разговор */
    protected static function hasFile($fh)
    {
        return in_array(trim((string) $fh), self::$scope->files, true);
    }


    /**
     * Може ли партньорът да види файла: за инструментите, които не са команди (view_image)
     */
    public static function canReadFile($partner, $fh)
    {
        $scope = self::getScope($partner);

        return $scope && in_array(trim((string) $fh), $scope->files, true);
    }


    /** Само текстът на документа: етикетите, харесванията, кой е активирал и следващите документи са вътрешни */
    protected static function read($args)
    {
        $found = self::getDocument($args['docHandle']);
        if (!$found) return aida_Commands::error('not_found', self::NO_DOCUMENT);
        $res = aida_utility_DocumentReader::read($args + array('withRelated' => false, 'withFolder' => false));
        if (isset($res['error'])) return $res;
        $res = array_intersect_key($res, array_flip(array('docHandle', 'class', 'content')));
        $res['state'] = $found->rec->state ?? '';
        // Служебните бележки са за служители: ценова политика, шаблон, изчисления
        $res['content'] = trim(preg_replace('/[ \t]*\[!bgERP: [^\]]*\]/u', '', (string) $res['content']));

        // Ролята на автора е вътрешна
        $res['content'] = preg_replace('/\A(.*\R[^:\n]+: [^(|\n]+?) \([^)\n]*\)/u', '$1', $res['content']);

        return $res;
    }


    /** Видът и папката на нов документ; отказът е в error */
    protected static function getTarget($args)
    {
        $type = trim((string) $args['type']);
        if (!in_array($type, self::TYPES, true)) return array('error' => aida_Commands::error('invalid_params', 'type must be one of ' . implode(', ', self::TYPES) . '.'));

        return array('type' => $type, 'folder' => '#' . ltrim(doc_Folders::getHandle(self::$scope->folderId), '#'), 'params' => (array) ($args['params'] ?? array()));
    }


    /** Отказ за полетата и файловете, които партньорът не може да подава */
    protected static function getParamsError($type, $params)
    {
        $allowed = aida_utility_PartnerDocuments::getFields($type, $params);
        $extra = array_diff_key($params, $allowed);
        if ($extra) return aida_Commands::error('invalid_params', 'These fields are not available: ' . implode(', ', array_keys($extra)) . '. Nothing was created.', array('invalidParams' => array_keys($extra)));
        foreach ($params as $name => $value) {
            if (($allowed[$name] ?? null) !== 'file') continue;
            foreach (is_array($value) ? $value : preg_split('/[\s,|]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $fh) {
                if (!self::hasFile($fh)) return aida_Commands::error('not_found', self::NO_FILE);
            }
        }
        if ($type === 'cat_Products' && isset($params['innerClass']) && !self::isOffered($params['innerClass'])) {
            return aida_Commands::error('conflict', 'This kind of product is not quoted automatically. Create an inquiry (marketing_Inquiries2) instead.', array('reason' => 'not_offered'));
        }

        return null;
    }


    /** Предлага ли се видът изделие с автоматична оферта */
    protected static function isOffered($driver)
    {
        if (!self::$scope->productTypes) return true;
        $id = is_numeric($driver) ? (int) $driver : (cls::load($driver, true) ? (int) cls::get($driver)->getClassId() : 0);

        return in_array($id, self::$scope->productTypes, true);
    }


    protected static function getForm($args, $context)
    {
        $target = self::getTarget($args);
        if (isset($target['error'])) return $target['error'];
        if ($target['type'] === 'sales_Quotations') return aida_Commands::error('invalid_params', 'A quotation has no form. Create it from the articles and their quantities.');
        $error = self::getParamsError($target['type'], $target['params']);
        if ($error) return $error;
        $res = cls::get('aida_command_Documents')->run('documents.getCreateForm',
            array('type' => $target['type'], 'contextHandle' => $target['folder'], 'params' => $target['params']), $context);
        if (empty($res['fields'])) return $res;

        $res = array_intersect_key($res, array_flip(array('documentType', 'singleTitle', 'canCreate', 'hasRefreshTriggers', 'providedParams', 'fields', 'minQuantity', 'quantityMeasure', 'error', 'reason')));
        $res['fields'] = array_intersect_key($res['fields'], aida_utility_PartnerDocuments::getFields($target['type'], $target['params']));
        if ($target['type'] === 'cat_Products' && isset($res['fields']['innerClass']) && self::$scope->productTypes) {
            // Само предлаганите изделия, изброени изцяло: без образец и търсене в останалите
            $res['fields']['innerClass'] = array_diff_key($res['fields']['innerClass'], array_flip(array('optionsSample', 'optionsTruncated', 'token')));
            $res['fields']['innerClass']['options'] = array_map('tr', array_intersect_key(cat_Products::getAvailableDriverOptions(self::$scope->userId), array_flip(self::$scope->productTypes)));
        }

        return $res;
    }


    /** Токенът на полето е общ за всички потребители, затова се проверява от коя форма е */
    protected static function findOptions($args, $context)
    {
        $meta = core_Permanent::get(trim($args['token']));
        $type = is_array($meta) ? ($meta['documentType'] ?? null) : null;
        $params = (array) ($meta['params'] ?? array());
        if (!in_array($type, array('cat_Products', 'marketing_Inquiries2'), true)
            || ltrim((string) ($meta['contextHandle'] ?? ''), '#') !== ltrim(doc_Folders::getHandle(self::$scope->folderId), '#')
            || !isset(aida_utility_PartnerDocuments::getFields($type, $params)[$meta['fieldName'] ?? ''])) {
            return aida_Commands::error('not_found', 'Expired or invalid token. Get the form again.');
        }

        return cls::get('aida_command_Documents')->run('documents.findFieldOptions', $args, $context);
    }


    protected static function create($args, $context)
    {
        $target = self::getTarget($args);
        if (isset($target['error'])) return $target['error'];
        $error = self::getParamsError($target['type'], $target['params']);
        if ($error) return $error;
        $identity = $context['identity'] ?? array();
        if ($target['type'] === 'sales_Quotations') {
            return self::createQuotation($target['params'], aida_utility_DocumentAuthor::getAidaId($identity));
        }

        // Запитването е от името на партньора, за да го вижда в портала и да мине по обичайния си ред; артикулът е на Аида
        return cls::get('aida_command_Documents')->run('documents.create', array('type' => $target['type'], 'contextHandle' => $target['folder'],
            'params' => $target['params'], 'author' => $target['type'] === 'marketing_Inquiries2' ? 'user' : 'ai') + array_intersect_key($args, array('force' => 1)), $context);
    }


    /** Издава офертата наведнъж и връща текста ѝ с цените */
    protected static function createQuotation($params, $aidaId)
    {
        $res = aida_utility_PartnerDocuments::createQuotation($params, self::$scope, $aidaId, function ($handle) {
            $found = self::getDocument($handle);
            if ($found) return $found->mvc instanceof cat_Products ? $found->rec : null;

            return aida_utility_PartnerDocuments::getStandardProduct($handle);
        });
        if (isset($res['error'])) return $res;
        // Новата оферта вече е от този разговор
        self::$scope->containerIds[] = (int) sales_Quotations::fetchField($res['document']['id'], 'containerId');
        $text = self::read(array('docHandle' => $res['document']['docHandle']));

        return $res + (isset($text['error']) ? array('hint' => 'The quotation is issued. Read it for the prices.') : array_intersect_key($text, array('content' => 1, 'state' => 1)));
    }


    /** Отказите на формите съветват и за потвърждения, каквито партньорът няма */
    protected static function cleanError($res)
    {
        if (!isset($res['error']) || !is_array($res['error'])) return $res;
        $res['error'] = array_intersect_key($res['error'], array_flip(array('code', 'message', 'reason', 'invalidParams', 'writeOutcome', 'data')));
        if (isset($res['error']['data'])) {
            $res['error']['data'] = array_intersect_key((array) $res['error']['data'], array_flip(array('errors', 'warnings', 'fields', 'missing', 'document')));
            if (!$res['error']['data']) unset($res['error']['data']);
        }

        return $res;
    }
}
