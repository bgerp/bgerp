<?php


/**
 * Нов документ или корица през формата им: къде може да се създаде, описание на формата, източници и запис като чернова.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DocumentForm extends aida_utility_FormSimulation
{
    /** Действието на източника и контекстът му в токените за търсене на опции */
    const SOURCE_CONTEXT_PREFIX = 'source:';


    /**
     * Формата за нов документ, корица или документ от източник
     *
     * @param array $args type, contextHandle, sourceHandle, sourceAction, params
     *
     * @return array описанието на формата или отказ
     */
    public static function getCreateForm($args)
    {
        $target = self::resolveTarget($args);
        if (isset($target['error'])) return $target;
        $source = $target['source'];
        $res = self::buildDocCreateSchema($target['type'], $target['contextHandle'], $target['params'], $source);
        if ($source) {
            $res['sourceHandle'] = $source->handle;
            $res['sourceAction'] = $source->action['id'];
            if (!empty($source->action['warning'])) $res['sourceWarning'] = $source->action['warning'];
        }

        return $res;
    }


    /**
     * Създава документ или корица
     *
     * @param array $args     като в getCreateForm(), а също force и author
     * @param array $identity виж createDocument()
     *
     * @return array
     */
    public static function create($args, $identity = array())
    {
        $target = self::resolveTarget($args);
        if (isset($target['error'])) return $target;
        $source = $target['source'];
        $force = !empty($args['force']);
        if (!empty($source->action['warning']) && !$force) {
            return array('error' => $source->action['warning'], 'reason' => 'warnings', 'hint' => 'Review the source button warning, then repeat with force=true to accept it.', 'stage' => 'source');
        }

        $res = self::createDocument($target['type'], $target['params'], $target['contextHandle'], $force, $args['author'] ?? null, $source, $identity);
        // Рецептата на артикул по шаблон се прави при shutdown, а питащият трябва да я види веднага
        if (!empty($res['document'])) aida_utility_DeferredUpdates::flush();

        return $res;
    }


    /**
     * Видът, източникът и контекстът на новия документ. Отказът е със stage=source, преди да е отваряна форма
     */
    protected static function resolveTarget($args)
    {
        $type = trim($args['type']);
        $params = $args['params'] ?? array();
        $contextHandle = isset($args['contextHandle']) ? trim($args['contextHandle']) : null;
        $error = null;
        $source = self::applySourceHandle($args['sourceHandle'] ?? null, $params, $contextHandle, $error, $type, $args['sourceAction'] ?? null);
        if ($error) return (is_array($error) ? $error : array('error' => $error)) + array('stage' => 'source');
        if (empty($contextHandle) && strcasecmp($type, 'frame2_Reports') !== 0 && strcasecmp($type, 'Rpt') !== 0 && !aida_utility_FolderCover::isCoverClass($type)) {
            return array('error' => 'Missing parameter "contextHandle"', 'stage' => 'source');
        }

        return array('type' => $type, 'params' => $params, 'contextHandle' => $contextHandle, 'source' => $source);
    }


    /**
     * Видовете документи, които потребителят може да създаде в контекста, с действията на документа-източник
     *
     * @param string $contextHandle
     *
     * @return array contextType, sourceHandle, types (id на класа => className, abbr, title, sourceHandle, sourceActions, variants) или отказ
     */
    public static function getCreatableTypes($contextHandle)
    {
        $ctx = aida_utility_Handles::getContext($contextHandle);
        // Невалиден или недостъпен хендъл - връщаме грешката, а не "няма права"
        if (($ctx->type ?? null) === 'error') {
            return self::refuse(!empty($ctx->error) ? $ctx->error : 'Invalid contextHandle', 'invalid_context');
        }

        // Събиране на налични документ-типове за създаване в контекста
        $docArr = core_Classes::getOptionsByInterface('doc_DocumentIntf');

        // Документ като контекст може да е и източник (originId), както бутоните в тулбара му
        $source = (($ctx->type ?? null) === 'thread' && strpos((string) $contextHandle, '#') === 0) ? self::resolveSourceDoc($contextHandle) : null;
        $sourceButtons = $source ? self::getSourceButtons($source) : array();
        if (isset($sourceButtons['error'])) return $sourceButtons + array('stage' => 'source');
        $addRec = (object) array('threadId' => $ctx->threadId ?? null, 'folderId' => $ctx->folderId ?? null);

        $creatable = array();
        // Цикъл проверяващ всеки клас дали има интерфейс и има ли права за добавяне
        foreach ($docArr as $id => $class) {
            $mvc = cls::get($class);

            // Варианти на бутона "Нов" (напр. задание за производство/разпад) - всеки със свои права
            $variants = $mvc->getNewBtnVariants($addRec);
            $sourceActions = $source ? self::getSourceActions($mvc, $source, $sourceButtons) : array();
            $canAdd = (bool) $sourceActions;
            $allowedVariants = array();
            foreach ($variants as $variant) {
                $variantRec = (object) ((array) ($variant['params'] ?? array()) + (array) $addRec);

                // Проверяваме права за добавяне на документ в нишката или папката.
                // За папка (без threadId) doc_DocumentPlg ползва canAddToFolder(),
                // т.е. дали документът може да започне нова нишка.
                $canVariant = self::canAddDoc($mvc, $variantRec);
                if (!$canVariant && $sourceActions) {
                    foreach ($sourceActions as $action) {
                        if (!array_diff_assoc($variant['params'] ?? array(), $action['params'])) {
                            $canVariant = true;
                            break;
                        }
                    }
                }
                if ($canVariant) {
                    $canAdd = true;
                    if (!empty($variant['params'])) {
                        // Командите вървят на английски, а потребителят вижда бутона на български
                        $title = tr($variant['title']);
                        $allowedVariants[] = array('title' => $title, 'params' => $variant['params']) + ($title !== $variant['title'] ? array('bgTitle' => $variant['title']) : array());
                    }
                }
            }

            if ($canAdd) {
                $creatable[$id] = array(
                    'className' => $mvc->className,
                    'abbr'      => $mvc->abbr,
                    'title'     => tr($mvc->singleTitle),
                );
                if ($sourceActions) {
                    $creatable[$id]['sourceHandle'] = $source->handle;
                    $creatable[$id]['sourceActions'] = $sourceActions;
                }
                if (countR($allowedVariants)) {
                    $creatable[$id]['variants'] = $allowedVariants;
                }
            }
        }

        // Сделката от оферта започва своя нишка, затова проверката в нишката на офертата я отказва
        $Deal = $source ? aida_utility_QuotationDeal::getCreatableDeal($source->handle) : null;
        if ($Deal) {
            $dealId = $Deal->getClassId();
            $creatable[$dealId] = array('sourceHandle' => $source->handle)
                + ($creatable[$dealId] ?? array('className' => $Deal->className, 'abbr' => $Deal->abbr, 'title' => tr($Deal->singleTitle)));
        }

        return array('contextType' => $ctx->type, 'sourceHandle' => $source ? $source->handle : null, 'types' => $creatable);
    }


    /** Отказ без запис */
    protected static function refuse($message, $reason)
    {
        return array('error' => $message, 'reason' => $reason);
    }


    /** Отказът на симулираната форма, с изборите, с които извикването може да се повтори */
    protected static function simulationRefusal($sim)
    {
        return self::refuse($sim['error'], $sim['reason'] ?? 'unknown') + self::simulationGuidance($sim);
    }


    /** Грешка при записа; document - ако INSERT вече е минал */
    protected static function saveFailure($e, $stage, $document)
    {
        return self::refuse(self::debugExceptionMsg($e, $stage), 'save_failed') + array('outcomeUnknown' => true, 'document' => $document);
    }


    /**
     * Подадените имена, които не са нито поле на формата или модела, нито параметър на варианта или източника
     *
     * @param core_Master   $mvc
     * @param core_Form     $form
     * @param array         $params
     * @param stdClass|null $ctx
     *
     * @return array име => array(code, message)
     */
    protected static function collectUnknownParams($mvc, $form, $params, $ctx = null)
    {
        $unknown = array_diff_key((array) $params, (array) ($form->fields ?? array()), (array) ($mvc->fields ?? array()),
            array_flip(array('id', 'threadId', 'folderId', 'originId')), (array) ($ctx->sourceParams ?? array()));
        if ($unknown && $ctx) {
            $rec = (object) array('threadId' => $ctx->threadId ?? null, 'folderId' => $ctx->folderId ?? null);
            foreach ((array) $mvc->getNewBtnVariants($rec) as $variant) $unknown = array_diff_key($unknown, (array) ($variant['params'] ?? array()));
        }
        $errors = array();
        foreach ($unknown as $name => $value) {
            $errors[$name] = array('code' => 'unknown_field', 'message' => "The form has no field '{$name}'. Remove it from params or use the matching field of the current form.");
        }

        return $errors;
    }


    /** Отказът при непознати полета */
    protected static function unknownParamsRefusal($unknown)
    {
        return self::refuse('the form has no field ' . implode(', ', array_keys($unknown)) . '. Nothing was created. Take the field names from ' . aida_Commands::name('documents.getCreateForm') . '.', 'unknown_field');
    }


    /**
     * Ако $type не е валидно име на bgERP клас, но съвпада с абревиатурата на
     * хендъл на документен клас (doc_Containers::getClassByAbbr() - същата
     * абревиатура, с която се строят хендъли като "Sal234"), връща истинското
     * име на класа. Ако $type вече е валиден клас, или абревиатурата не съвпада
     * с нищо, връща $type непроменено - последващата cls::load() проверка ще
     * върне обичайната грешка "Unknown document class".
     *
     * Абревиатурата се пробва само ако $type е до 3 символа - истинските имена
     * на bgERP класове са по-дълги, а абревиатурите на хендъли са до 3 символа.
     *
     * @param string $type
     *
     * @return string
     */
    protected static function resolveDocClassType($type)
    {
        $type = trim((string) $type);

        if (cls::load($type, true)) {
            return $type;
        }

        if (mb_strlen($type) <= 3 && ($docManager = doc_Containers::getClassByAbbr($type))) {
            return get_class($docManager);
        }

        return $type;
    }


    /**
     * Построява схема на полетата, които потребител би видял във формата за
     * създаване (екшън 'manage') на документ от подадения тип, в подаден контекст.
     *
     * @param string $type           име на документен клас (напр. 'cash_Pko')
     * @param string $contextHandle   хендлър на контекст (#docHandle / #F<id> / threadId)
     * @param array  $params          попълнени стойности (за refresh-пасове)
     * @param stdClass|null $source   freshly resolved native source action
     *
     * @return array
     */
    public static function buildDocCreateSchema($type, $contextHandle, $params = array(), $source = null)
    {
        $sourceParams = $source->params ?? array();
        // 1. Валидиране на типа документ
        $type = self::resolveDocClassType($type);
        if (!cls::load($type, true)) {
            return self::schemaErr("Unknown document class: {$type}", 'invalid_type');
        }

        $mvc = cls::get($type);

        if (!($mvc instanceof core_Master)) {
            return self::schemaErr("Class {$type} is not a document (core_Master)", 'not_a_document');
        }
        if (aida_utility_FolderCover::isCoverClass($mvc)) {
            return self::buildCoverCreateSchema($mvc, (array) $params);
        }

        $reportContext = aida_utility_ReportContext::resolve($mvc, $contextHandle, $params);
        if (isset($reportContext['error'])) {
            return self::schemaErr($reportContext['error'], 'invalid_context');
        }
        $contextHandle = $reportContext['contextHandle'];

        // appendSignature не е поле на формата - описва се отделно след полетата
        $signature = null;
        if (aida_utility_EmailSignature::isEmail($mvc)) {
            $params = (array) $params;
            $signature = aida_utility_EmailSignature::take($params);
            if (isset($signature['error'])) {
                return self::schemaErr($signature['error'], 'invalid_params');
            }
        }

        // Същата нормализация на keylist параметри като в createDoc() - иначе
        // схемата показва различна (грешна) стойност от тази, с която реално
        // ще се запише документът, ако питащият подаде JSON масив за multiref поле.
        $params = self::normalizeKeylistParams($mvc, $params);

        // 2. Резолвинг на контекста
        $ctx = aida_utility_Handles::getContext($contextHandle);

        if (!is_object($ctx) || ($ctx->type ?? null) === 'error') {
            $msg = (is_object($ctx) && !empty($ctx->error)) ? $ctx->error : 'Invalid context';
            return self::schemaErr($msg, 'invalid_context');
        }
        $ctx->sourceParams = $sourceParams;
        if (!empty($sourceParams['originId']) || !empty($params['originId'])) {
            $ctx->originId = $sourceParams['originId'] ?? $params['originId'];
        }
        $ctx->requestVars = $sourceParams + self::sourceRequestVars($mvc, $params);
        if ($driverError = self::normalizeDriverParam($mvc, $params)) {
            return self::schemaErr($driverError, 'invalid_params');
        }
        $ctx->choiceParams = array_intersect_key($sourceParams + (array) $params, self::requestChoiceFields($mvc));

        $sourceRestriction = self::schemaSourceRestriction($mvc, $ctx, $contextHandle);
        if ($sourceRestriction) {
            return self::schemaContextRestrictionResult($mvc, $type, $ctx, $sourceRestriction);
        }

        $choice = self::missingRequestChoice($mvc, $ctx, $params);
        if ($choice) {
            return array('documentType' => $type, 'singleTitle' => tr($mvc->singleTitle), 'context' => self::schemaContextToArr($ctx), 'canCreate' => false) + $choice;
        }

        // 3. Предварителна проверка дали документът изобщо може да се
        //    добавя в този ВИД контекст. Някои документи очакват специфичен
        //    източник/контекст и хвърлят expect() още в prepareEditForm(), ако
        //    им се подаде неподходяща папка или нишка. Ако чакаме до
        //    schemaCanCreate(), потребителят вижда сурово "500" вместо ясна
        //    контекстна причина.
        $ctxRestriction = self::schemaContextRestriction($mvc, $ctx);
        if ($ctxRestriction) {
            return self::schemaContextRestrictionResult($mvc, $type, $ctx, $ctxRestriction);
        }

        // 4. Симулиране на формата
        self::trace($mvc, 'schema: simulating form');
        $sim = self::simulateDocForm($mvc, $ctx, $params);

        if (isset($sim['error'])) {
            // Ако prepareEditForm() все пак гръмне преди да има форма, правим
            // втори опит да върнем смислена контекстна причина. Това пази командата
            // от технически expect()/500 съобщения при неподходящ folder/thread.
            $ctxRestriction = self::schemaContextRestriction($mvc, $ctx);
            if ($ctxRestriction) {
                return self::schemaContextRestrictionResult($mvc, $type, $ctx, $ctxRestriction);
            }

            // Тип само от източник (напр. протокол от задание или операция): формата му не се подготвя без него
            if (!$source && empty($ctx->originId) && !self::canAddWithoutSource($mvc, $ctx)) {
                return self::schemaContextRestrictionResult($mvc, $type, $ctx, array(
                    'error' => "`{$type}` is created only from a source document, not in a bare thread or folder.",
                    'reason' => 'requires_source',
                    'hint' => 'Call ' . aida_Commands::name('documents.getCreatableTypes') . ' with the source document as contextHandle (e.g. the Job or Operation) and pass the returned sourceHandle and sourceAction.',
                ));
            }

            return array(
                'documentType' => $type,
                'singleTitle'  => tr($mvc->singleTitle),
                'context'      => self::schemaContextToArr($ctx),
                'canCreate'    => false,
                'error'        => $sim['error'],
                'reason'       => $sim['reason'] ?? 'unknown',
            ) + self::simulationGuidance($sim);
        }

        $form = $sim['form'];

        // Някои стойности (напр. условни плащания/методи) не се материализират
        // в initial формата, а чак при реален save submit. Създаването вече ги
        // вижда през simulateDocCreateForm(); за схемата ги събираме отделно и
        // ги показваме като lateDefault, без да записваме документа.
        $parameterErrors = self::collectNonWritableProvidedParams($form, $params, $mvc);
        self::trace($mvc, 'schema: collecting late defaults');
        $lateDefaults = $parameterErrors ? array()
            : self::collectDocLateDefaultsForSchema($mvc, $ctx, $form, $params, $sim['createDefaults'] ?? null, $parameterErrors);

        $parameterErrors += self::collectUnknownParams($mvc, $form, $params, $ctx);

        // 4. Права върху резолвнатия rec (след prepareEditForm)
        self::trace($mvc, 'schema: checking rights');
        $reason = null;
        $canCreate = self::schemaCanCreate($mvc, $form->rec, $reason, $sourceParams);

        // 4b. Ако няма права - опитваме да дадем по-конкретна причина/подсказка
        //     (документ само в началото на нишка, папка без права за добавяне и т.н.)
        $hint = null;
        $detail = null;
        if (!$canCreate) {
            $ctxReason = self::schemaContextAddReason($mvc, $ctx, $hint, $detail);
            if ($ctxReason) {
                $reason = $ctxReason;
            }
            if (!$detail && $reason) {
                // Общ отказ от правата (не от контекста) - кажем поне коя проверка
                $detail = self::schemaNoRightsDetail($mvc, $form->rec, $reason);
            }
        }

        // 5. Схема на видимите полета.
        self::trace($mvc, 'schema: describing fields');
        $fieldContext = $source ? self::SOURCE_CONTEXT_PREFIX . json_encode(array($contextHandle, $source->handle, $source->action['id'])) : $contextHandle;
        $fieldsSchema = self::buildTitledFieldsSchema($mvc, $form, $type, $fieldContext, $params, $lateDefaults);
        if ($signature) {
            aida_utility_EmailSignature::describeInSchema($fieldsSchema['fields'], $ctx, $form->rec->originId ?? null, $signature['append']);
        }
        self::trace($mvc, 'schema: done');

        $result = array(
            'documentType'       => $type,
            'singleTitle'        => tr($mvc->singleTitle),
            'action'             => 'manage',
            'context'            => self::schemaContextToArr($ctx),
            'canCreate'          => $canCreate,
            'hasRefreshTriggers' => $fieldsSchema['hasRefreshTriggers'],
            'providedParams'     => array_keys((array) $params),
            'fields'             => $fieldsSchema['fields'],
        ) + aida_utility_ProductInfo::getOrderQuantity((array) $params);
        if ($parameterErrors) $result['parameterErrors'] = $parameterErrors;

        if (!$canCreate) {
            $result['reason'] = $reason;
            if ($hint) {
                $result['hint'] = $hint;
            }
            if ($detail) {
                $result['detail'] = $detail;
            }
        }

        return $result;
    }


    /**
     * Схема на формата за нова корица (фирма, лице, проект...) - без контекст, папката се създава при запис
     */
    protected static function buildCoverCreateSchema($mvc, $params)
    {
        $params = self::normalizeKeylistParams($mvc, $params);
        $sim = self::simulateDocForm($mvc, new stdClass(), $params);
        if (isset($sim['error'])) {
            return self::schemaErr($sim['error'], $sim['reason'] ?? 'unknown');
        }

        $form = $sim['form'];
        $parameterErrors = self::collectNonWritableProvidedParams($form, $params, $mvc) + self::collectUnknownParams($mvc, $form, $params);
        $reason = null;
        $canCreate = self::schemaCanCreate($mvc, $form->rec, $reason);
        $fieldsSchema = self::buildTitledFieldsSchema($mvc, $form, $mvc->className, aida_utility_FolderCover::NEW_COVER_CONTEXT, $params);

        $result = array(
            'documentType'       => $mvc->className,
            'singleTitle'        => tr($mvc->singleTitle ?? $mvc->title ?? ''),
            'action'             => 'manage',
            'createsFolder'      => true,
            'canCreate'          => $canCreate,
            'hasRefreshTriggers' => $fieldsSchema['hasRefreshTriggers'],
            'providedParams'     => array_keys($params),
            'fields'             => $fieldsSchema['fields'],
        );
        if ($parameterErrors) $result['parameterErrors'] = $parameterErrors;
        if (!$canCreate) $result['reason'] = $reason;

        return $result;
    }


    /**
     * Събира стойности, които initial схемата не вижда, но създаването би получило
     * при реалистичен save submit. Това покрива късни дефолти от плъгини/условия,
     * които се попълват при input()/AfterInputEditForm(), а не при първоначалното
     * prepareEditForm(). Документ не се записва.
     *
     * @param core_Master $mvc
     * @param stdClass    $ctx
     * @param core_Form   $initialForm
     * @param array       $params
     * @param array|null  $createDefaults Values captured before the initial input hooks.
     * @param array       $parameterErrors Native submit errors for fields already supplied.
     *
     * @return array [fieldName => value]
     */
    protected static function collectDocLateDefaultsForSchema($mvc, $ctx, $initialForm, $params = array(), $createDefaults = null, &$parameterErrors = array())
    {
        $lateDefaults = array();

        try {
            $params = self::normalizeKeylistParams($mvc, $params, $initialForm);
            $sim = self::simulateDocCreateForm($mvc, $ctx, $params, true, $createDefaults);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return $lateDefaults;
        }

        if (isset($sim['error']) || !is_object($sim['form'] ?? null)) {
            return $lateDefaults;
        }

        $lateForm = $sim['form'];
        foreach (array_intersect_key((array) ($lateForm->errors ?? array()), $params) as $name => $issue) {
            if (self::isIgnorableFormIssue($issue)) continue;
            $messages = self::uniqueCleanMessages(self::messagesToArray($issue));
            $parameterErrors[$name] = array('code' => 'invalid_value', 'message' => $messages
                ? implode(' ', $messages) : self::describeFormFieldIssue($lateForm, $name, 'error'));
        }
        if (!is_object($lateForm->rec ?? null)) {
            return $lateDefaults;
        }

        foreach ((array) ($initialForm->fields ?? array()) as $name => $field) {
            $currentValue = (is_object($initialForm->rec ?? null) && property_exists($initialForm->rec, $name))
                ? $initialForm->rec->{$name}
                : null;

            if (!self::shouldApplyLateDefault($name, $currentValue, $params, get_object_vars($lateForm->rec))) {
                continue;
            }

            $lateDefaults[$name] = $lateForm->rec->{$name};
        }

        return $lateDefaults;
    }


    /**
     * Преобразува резолвнатия контекст (от getRecFromContext) към масив
     * за връщане в схемата.
     *
     * @param stdClass $ctx
     *
     * @return array
     */
    protected static function schemaContextToArr($ctx)
    {
        return array(
            'type'     => $ctx->type ?? null,
            'threadId' => $ctx->threadId ?? null,
            'folderId' => $ctx->folderId ?? null,
        );
    }


    /**
     * Създава документ като чернова през формата, която описва buildDocCreateSchema()
     *
     * @param string        $type          документен клас (напр. sales_Sales)
     * @param array         $params        стойности на полетата
     * @param string        $contextHandle #документ / #F<id> / threadId
     * @param bool          $force         true = игнорира предупрежденията
     * @param string|null   $author        ai, user, ник на разрешен колега или null - по подразбиране за вида
     * @param stdClass|null $source        от applySourceHandle()
     * @param array         $identity      aidaId и authorId от контекста на командата (виж aida_utility_DocumentAuthor)
     *
     * @return array document (type, id, docHandle или folderHandle); error, reason...; needsConfirmation и warnings.
     *               След INSERT отказът пак носи document, за да не се създаде втори
     */
    public static function createDocument($type, $params, $contextHandle, $force = false, $author = null, $source = null, $identity = array())
    {
        $sourceParams = $source->params ?? array();
        $document = null;
        $type = trim((string) $type);
        $contextHandle = trim((string) $contextHandle);
        $params = is_array($params) ? $params : array();

        if (!strlen($type)) {
            return self::refuse('missing parameter "type".', 'invalid_params');
        }
        $type = self::resolveDocClassType($type);
        if (!cls::load($type, true)) {
            return self::refuse("unknown document class: {$type}.", 'invalid_type');
        }

        $mvc = cls::get($type);
        if (!($mvc instanceof core_Master)) {
            return self::refuse("class {$type} is not a document (core_Master).", 'not_a_document');
        }
        if (aida_utility_FolderCover::isCoverClass($mvc)) {
            return self::createCover($mvc, $params, $force);
        }

        $reportContext = aida_utility_ReportContext::resolve($mvc, $contextHandle, $params);
        if (isset($reportContext['error'])) {
            return self::refuse($reportContext['error'], 'invalid_context');
        }
        $contextHandle = $reportContext['contextHandle'];
        if (!strlen((string) $contextHandle)) {
            return self::refuse('missing parameter "contextHandle".', 'invalid_params');
        }

        $params = self::normalizeKeylistParams($mvc, $params);
        $given = $params;
        // Адресиран партньор: документът на Аида е видим за партньорите още във формата, без родното предупреждение
        if (!isset($params['visibleForPartners']) && self::sharesWithPartner($params['sharedUsers'] ?? '')
            && ($author ?? aida_utility_DocumentAuthor::getDefault($mvc, $params['driverClass'] ?? null)) === 'ai') {
            $params['visibleForPartners'] = 'yes';
        }

        $ctx = aida_utility_Handles::getContext($contextHandle);
        if (!is_object($ctx) || ($ctx->type ?? null) === 'error') {
            $msg = (is_object($ctx) && !empty($ctx->error)) ? $ctx->error : 'Invalid context';

            return self::refuse("{$msg}.", 'invalid_context');
        }
        $ctx->sourceParams = $sourceParams;
        if (!empty($sourceParams['originId']) || !empty($params['originId'])) {
            $ctx->originId = $sourceParams['originId'] ?? $params['originId'];
        }
        $ctx->requestVars = $sourceParams + self::sourceRequestVars($mvc, $params);
        $ctx->choiceParams = array_intersect_key($sourceParams + $params, self::requestChoiceFields($mvc));

        if (aida_utility_EmailSignature::isEmail($mvc)) {
            // Подписът е на колегата, от чието име задачата по разписание създава имейла
            $signerId = aida_utility_DocumentAuthor::getColleague($author, $identity);
            $params = aida_utility_EmailSignature::apply($params, $ctx, $signerId);
            if (is_string($params)) {
                return self::refuse($params, 'invalid_params');
            }
            unset($given[aida_utility_EmailSignature::PARAM]);
        }

        $sourceRestriction = self::schemaSourceRestriction($mvc, $ctx, $contextHandle);
        if ($sourceRestriction) {
            return $sourceRestriction;
        }

        if ($driverError = self::normalizeDriverParam($mvc, $params)) {
            return self::refuse($driverError, 'invalid_params');
        }

        $choice = self::missingRequestChoice($mvc, $ctx, $params);
        if ($choice) {
            return $choice;
        }

        // Преди да симулираме save, проверяваме дали този документ може да бъде
        // добавен точно в този ВИД контекст. Иначе класове, които очакват
        // специфичен източник/контекст, могат да хвърлят expect() в
        // prepareEditForm() и командата да върне техническо "500", вместо полезна
        // причина.
        $ctxRestriction = self::schemaContextRestriction($mvc, $ctx);
        if ($ctxRestriction) {
            return $ctxRestriction;
        }

        // Notes always start a new thread, including notes based on a source document.
        // Use the native cross-folder origin switch only for this form simulation.
        $keepNoteFolder = $type === 'doc_Notes' && ($ctx->type ?? null) === 'folder' && !empty($params['originId']);
        $hadOriginSwitch = property_exists($mvc, 'allowOriginFromDifferentFolder');
        $oldOriginSwitch = $mvc->allowOriginFromDifferentFolder ?? null;
        if ($keepNoteFolder) $mvc->allowOriginFromDifferentFolder = true;
        try {
            $sim = self::simulateDocCreateForm($mvc, $ctx, $params, $force);
        } finally {
            if ($keepNoteFolder) {
                if ($hadOriginSwitch) $mvc->allowOriginFromDifferentFolder = $oldOriginSwitch;
                else unset($mvc->allowOriginFromDifferentFolder);
            }
        }
        if (isset($sim['error'])) {
            $ctxRestriction = self::schemaContextRestriction($mvc, $ctx);
            if ($ctxRestriction) {
                return $ctxRestriction;
            }

            return self::simulationRefusal($sim);
        }

        $form = $sim['form'];

        $reason = null;
        if (!self::schemaCanCreate($mvc, $form->rec, $reason, $sourceParams)) {
            $hint = null;
            $detail = null;
            $errorText = null;
            $ctxReason = self::schemaContextAddReason($mvc, $ctx, $hint, $detail, $errorText);
            if ($ctxReason) {
                $reason = $ctxReason;
            }
            if (!$detail && $reason) {
                $detail = self::schemaNoRightsDetail($mvc, $form->rec, $reason);
            }

            return self::refuse($errorText ?: 'you do not have rights to create this document in the given context.', $reason ?: 'no_rights')
                + ($hint ? array('hint' => $hint) : array()) + ($detail ? array('detail' => $detail) : array());
        }

        $unknown = self::collectUnknownParams($mvc, $form, $given, $ctx);
        if ($unknown) return self::unknownParamsRefusal($unknown);

        // Невалиден или липсващ автор е отказ на инструмента, не авария при запис
        try {
            $authorId = aida_utility_DocumentAuthor::resolve($mvc, $author, $form->rec->driverClass ?? null, $identity);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Exception $e) {

            return self::refuse($e->getMessage(), 'invalid_author');
        }
        self::setPartnerVisibility($form->rec, aida_utility_DocumentAuthor::isAida($authorId, $identity), false, $params['sharedUsers'] ?? '', $form->fields);

        $problem = self::getSubmitProblem($form, $params, $mvc, $force);
        if ($problem !== null) {
            return $problem;
        }

        try {
            $rec = $form->rec;

            // Командата създава само чернова. Документните плъгини/събития
            // на save() остават активни, както при нормално записване през формата.
            $rec->state = 'draft';
            $rec->createdBy = $authorId;
            $rec->_aiAuthorId = $rec->createdBy;

            try {
                self::trace($mvc, 'saving');
                $id = aida_utility_ReportContext::withCalculationLanguage($mvc, $rec, function () use ($source, $mvc, $rec, $sourceParams) {
                    if (!$source) return $mvc->save($rec);

                    return self::runIsolatedForm(function () use ($mvc, $rec, $sourceParams) {
                        Request::push(array('Ctr' => $mvc->className, 'Act' => 'manage', 'Cmd' => 'save') + $sourceParams);
                        return $mvc->save($rec);
                    }, array(self::AI_TOOL_DOC_FORM_MODE => true), 'POST');
                });
                self::trace($mvc, 'saved');

                // Редовете от източника обновяват документа чак на shutdown, т.е. в края на разговора;
                // само чакащ документ, иначе известие със зададена сума остава с нулеви суми
                if (!empty($rec->id) && $mvc instanceof core_Master && $mvc->isInUpdateQueue($rec->id)) $mvc->flushUpdateQueue($rec->id);
            } finally {
                // The insert assigns rec->id before AfterSave hooks, which can still throw.
                if (!empty($rec->id)) $document = array('type' => $type, 'id' => $rec->id, 'docHandle' => null);
            }
            if (!empty($id)) {
                $rec->id = $id;
            } elseif (!empty($rec->id)) {
                $id = $rec->id;
            }

            if (empty($id)) {
                return self::refuse('the document was not saved.', 'not_saved');
            }

            $document = array('type' => $type, 'id' => $id, 'docHandle' => null);

            // Презареждаме записа след save(), защото document/container полетата
            // може да са допълнени от save събитията и да липсват в стария $form->rec.
            $freshRec = $mvc->fetch($id);
            if (is_object($freshRec)) {
                $rec = $freshRec;
            }

            $handle = '#' . $mvc->getHandle($rec);
            $document['docHandle'] = $handle;
            $mvc->logWrite('Създаден от AI', $rec->id);

            // При нормален request част от обновяването на нишката минава на shutdown.
            // При debug/bp shutdown-ът може да не се изпълни, затова го форсираме тук.
            if (!empty($rec->threadId)) {
                doc_Threads::doUpdateThread($rec->threadId);
                self::trace($mvc, 'thread updated');
            }
            log_Data::flush();

            return array('document' => $document);
        } catch (core_exception_Expect $e) {
            return self::saveFailure($e, 'createDoc/save', $document);
        } catch (core_exception_Redirect $e) {
            // Едновременен запис след проверката на правата: отказът преди INSERT има известен резултат.
            if (!$document && $mvc instanceof store_DocumentMaster) {
                $restriction = self::deliveryRestriction($mvc, $ctx->threadId ?? null);
                if ($restriction && $restriction['error'] === $e->statusMessage) return $restriction;
            }

            return aida_utility_CurrentContext::interrupt($e, true) + array('outcomeUnknown' => true, 'document' => $document);
        } catch (Throwable $e) {
            return self::saveFailure($e, 'createDoc/save', $document);
        }
    }


    /**
     * Създава корица през формата ѝ, както в UI, и папката към нея
     */
    protected static function createCover($mvc, $params, $force)
    {
        $params = self::normalizeKeylistParams($mvc, $params);
        $sim = self::simulateDocCreateForm($mvc, new stdClass(), $params, $force);
        if (isset($sim['error'])) {
            return self::simulationRefusal($sim);
        }
        $form = $sim['form'];

        $reason = null;
        if (!self::schemaCanCreate($mvc, $form->rec, $reason)) {
            return self::refuse('you do not have rights to create ' . tr($mvc->singleTitle ?? $mvc->title ?? $mvc->className) . '.', $reason ?: 'no_rights');
        }
        $unknown = self::collectUnknownParams($mvc, $form, $params);
        if ($unknown) return self::unknownParamsRefusal($unknown);
        $problem = self::getSubmitProblem($form, $params, $mvc, $force);
        if ($problem !== null) {
            return $problem + array('createsFolder' => true);
        }

        $document = null;
        try {
            $rec = $form->rec;
            $mvc->save($rec);
            if (empty($rec->id)) {
                return self::refuse('the record was not saved.', 'not_saved');
            }
            $document = array('type' => $mvc->className, 'id' => $rec->id, 'docHandle' => null);

            // Корици без autoCreateFolder получават папка като с бутона "Папка"
            $folderHandle = doc_Folders::getHandle($mvc->forceCoverAndFolder($rec->id));
            $document['folderHandle'] = $folderHandle;
            $mvc->logWrite('Създаден от AI', $rec->id);
            log_Data::flush();

            return array('document' => $document);
        } catch (core_exception_Redirect $e) {
            return aida_utility_CurrentContext::interrupt($e, true) + array('outcomeUnknown' => true, 'document' => $document);
        } catch (Throwable $e) {
            return self::saveFailure($e, 'createCover/save', $document);
        }
    }


    /**
     * Документ от името на Аида е видим за партньорите само когато тя адресира партньор (sharedWith
     * или @ник). Видимостта и споделянето със създателя на източника, които формата дава сама
     * (colab_plg_VisibleForPartners, doc_SharablePlg::autoShareOriginCreator), не се наследяват.
     *
     * @param stdClass   $rec         Записът от формата
     * @param bool       $isAida      Авторът е Аида
     * @param bool       $wasVisible  Записаният документ вече е видим за партньори
     * @param mixed      $explicit    Изрично споделените (keylist/масив); null = всички в $rec->sharedUsers
     * @param array      $fields      Полетата на формата - от ричтекста се вземат @никовете
     */
    protected static function setPartnerVisibility($rec, $isAida, $wasVisible = false, $explicit = null, $fields = array())
    {
        if (!$isAida || $wasVisible || !array_key_exists('visibleForPartners', (array) $rec)) {

            return;
        }
        if ($explicit !== null) {
            $allowed = array_flip(array_map('intval', (array) self::extractKeylistIds($explicit))) + self::mentionedUserIds($rec, $fields);
            $shared = (array) self::extractKeylistIds($rec->sharedUsers ?? '');
            $kept = array_filter($shared, function ($userId) use ($allowed) {
                return isset($allowed[(int) $userId]) || !core_Users::isContractor((int) $userId);
            });
            if (count($kept) !== count($shared)) {
                $kept = array_map('intval', $kept);
                $rec->sharedUsers = keylist::fromArray(array_combine($kept, $kept));
            }
        }
        $rec->visibleForPartners = self::sharesWithPartner($rec->sharedUsers ?? '') ? 'yes' : 'no';
    }


    /** Потребителите, споменати с @ник в ричтекст полетата на записа (както doc_SharablePlg) */
    protected static function mentionedUserIds($rec, $fields)
    {
        $ids = array();
        foreach ((array) $fields as $name => $field) {
            $type = is_object($field) ? ($field->type ?? null) : null;
            if (!($type instanceof type_Richtext) || ($type->params['nickToLink'] ?? null) == 'no' || !is_string($rec->{$name} ?? null)) continue;
            foreach (rtac_Plugin::getNicksArr($rec->{$name}) as $nick) {
                $id = core_Users::fetchField(array("LOWER(#nick) = '[#1#]'", strtolower($nick)), 'id');
                if ($id) $ids[(int) $id] = true;
            }
        }

        return $ids;
    }


    /** Има ли партньор сред споделените (keylist или масив с id-та) */
    protected static function sharesWithPartner($sharedUsers)
    {
        foreach ((array) self::extractKeylistIds($sharedUsers) as $userId) {
            if (core_Users::isContractor((int) $userId)) return true;
        }

        return false;
    }


    /**
     * Резолва достъпен документ-източник по хендъл.
     *
     * @param string      $handle
     * @param string|array|null $error (out)
     *
     * @return stdClass|null {containerId, threadId, folderId, handle}
     */
    public static function resolveSourceDoc($handle, &$error = null)
    {
        $error = null;
        $handle = is_string($handle) ? trim($handle) : '';
        if ($handle === '' || preg_match('/^#?F\d+$/i', $handle)) {
            $error = 'sourceHandle must be a document handle, e.g. #Art123.';

            return null;
        }

        try {
            $doc = doc_Containers::getDocumentByHandle(ltrim($handle, '#'));
            $rec = ($doc && $doc->haveRightFor('single')) ? $doc->fetch() : null;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $error = aida_utility_Handles::getTimeoutError($e);
            if ($error !== null) return null;

            $rec = null;
        }
        if (empty($rec->containerId)) {
            $error = "Source document {$handle} was not found or is not accessible.";

            return null;
        }

        return (object) array(
            'containerId' => (int) $rec->containerId,
            'threadId'    => (int) ($rec->threadId ?? 0),
            'folderId'    => (int) ($rec->folderId ?? 0),
            'handle'      => '#' . $doc->getHandle(),
        );
    }


    /**
     * Resolve a native source action and keep its trusted request values separate from
     * caller-supplied form fields. No URL is executed, and no origin is guessed.
     */
    public static function applySourceHandle($sourceHandle, &$params, &$contextHandle, &$error = null, $type = null, $sourceAction = null)
    {
        $error = null;
        if ($sourceHandle === null || $sourceHandle === '') {
            if ($sourceAction !== null) $error = 'sourceAction requires sourceHandle.';
            return null;
        }
        $source = self::resolveSourceDoc($sourceHandle, $error);
        if (!$source) return null;
        $type = self::resolveDocClassType($type);
        if (!$type || !cls::load($type, true)) {
            $error = 'Unknown document type.';
            return null;
        }
        $mvc = cls::get($type);
        $buttons = self::getSourceButtons($source);
        if (isset($buttons['error'])) {
            $error = $buttons;
            return null;
        }
        $actions = self::getSourceActions($mvc, $source, $buttons);
        if (!$actions) {
            if ($error = self::deliveryRestriction($mvc, $source->threadId ?? null)) return null;
            $error = "{$mvc->className} cannot be created from {$source->handle}: no available native creation action. "
                . (self::classDestinationHint($mvc) ?: 'Use ' . aida_Commands::name('documents.getCreatableTypes') . ' on the source document.');
            return null;
        }
        $candidates = $actions;
        if ($sourceAction !== null) {
            $candidates = array_filter($actions, function ($action) use ($sourceAction) { return aida_utility_ShortCode::matches($action['id'], $sourceAction); });
        } elseif (count($actions) > 1) {
            // Preserve the existing variant.params workflow when it identifies one action.
            $candidates = array_filter($actions, function ($action) use ($params) {
                foreach (array_intersect_key($params, $action['params']) as $name => $value) {
                    if ($value != $action['params'][$name]) return false;
                }
                return true;
            });
        }
        if (count($candidates) !== 1) {
            $error = array('error' => 'Choose an available sourceAction and repeat the schema and creation with it.',
                'reason' => $sourceAction !== null ? 'source_action_unavailable' : 'needs_source_action', 'sourceActions' => $actions);
            return null;
        }
        $action = reset($candidates);
        $source->action = $action;
        $source->params = $action['params'];
        foreach ($source->params as $name => $value) {
            $field = $mvc->fields[$name] ?? null;
            $editable = $field && !in_array($field->input ?? null, array('hidden', 'none', 'readonly', 'disabled'), true);
            if (array_key_exists($name, $params)) {
                if (!$editable && $params[$name] != $value) {
                    $error = "{$mvc->className} cannot be created from {$source->handle} with a different {$name}. Choose the native source action instead.";
                    return null;
                }
                if ($editable) $source->params[$name] = $params[$name];
                else unset($params[$name]);
            }
        }
        if (!empty($source->params['threadId'])) {
            $contextHandle = (string) $source->params['threadId'];
        } elseif (!empty($source->params['folderId'])) {
            $contextHandle = '#F' . $source->params['folderId'];
        } elseif (!is_string($contextHandle) || !preg_match('/^#F\d+$/', trim($contextHandle))) {
            $contextHandle = $source->handle;
        }
        return $source;
    }


    /**
     * Read native draft-creation buttons without dispatching their URLs. Prepare once per
     * discovery call; never cache across calls because rights and source state can change.
     * Custom actions keep their own adapters (e.g. quotation-to-deal and cloning).
     */
    public static function getSourceButtons($source)
    {
        try {
            $document = doc_Containers::getDocument($source->containerId);
            if (!$document->haveRightFor('single')) {
                return array('error' => 'The source document is no longer accessible.');
            }
            return self::runIsolatedForm(function () use ($document, $source) {
                $protected = Request::$protected;
                try {
                    $mvc = $document->getInstance();
                    $data = (object) array('rec' => clone $document->fetch(), 'row' => new stdClass());
                    Request::push(array('Ctr' => $mvc->className, 'Act' => 'single', 'id' => $data->rec->id));
                    $mvc->prepareSingleToolbar($data);
                    $actions = array();
                    foreach ((array) ($data->toolbar->buttons ?? array()) as $button) {
                        $url = $button->url ?? null;
                        // "Сигнал" минава през избор на система: всяка система е отделно действие за задача
                        if (is_array($url) && strtolower($url[1] ?? $url['Act'] ?? '') === 'selectissuefolder'
                            && empty($button->error) && empty($button->attr['disabled']) && cls::haveInterface('support_IssueCreateIntf', $mvc)) {
                            foreach ((array) cls::getInterface('support_IssueCreateIntf', $mvc)->getIssueSystemFolders($data->rec->id) as $folderId) {
                                $params = array('folderId' => $folderId, 'srcClass' => $mvc->getClassId(), 'srcId' => $data->rec->id);
                                $action = self::sourceAction('cal_Tasks', $button->title . '|*: ' . doc_Folders::getTitleById($folderId, false), $params, $source);
                                $actions['cal_Tasks'][$action['id']] = $action;
                            }
                            continue;
                        }
                        if (!is_array($url) || !in_array($button->type ?? 'button', array('button', 'link'), true)
                            || strtolower($url[1] ?? $url['Act'] ?? '') !== 'add'
                            || !empty($url[2]) || !empty($url['id'])) continue;
                        $class = $url[0] ?? $url['Ctr'] ?? null;
                        if (!$class || !cls::load($class, true) || !cls::haveInterface('doc_DocumentIntf', $class)) continue;
                        $class = cls::getClassName($class);
                        if (!isset($actions[$class])) $actions[$class] = array();
                        // An explicitly disabled button must not fall back to a source contract.
                        if (!empty($button->error) || !empty($button->attr['disabled'])) continue;
                        $params = array();
                        foreach ($url as $name => $value) {
                            // Navigation and command parameters must never become a simulated submit.
                            if (!is_string($name) || in_array(strtolower($name), array('app', 'ctr', 'act', 'id', 'ret_url', 'cmd', 'ignore', 'ajax_mode', 'protected', '#'), true)) continue;
                            if (is_scalar($value) || $value === null || is_array($value)) $params[$name] = $value;
                        }
                        $action = self::sourceAction($class, $button->title, $params, $source);
                        if (!empty($button->warning)) $action['warning'] = tr($button->warning);
                        $actions[$class][$action['id']] = $action;
                    }
                    return $actions;
                } finally {
                    Request::$protected = $protected;
                }
            }, array('printing' => false, 'text' => false, 'readOnly' => false), 'GET');
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            self::reportCreateDocException(self::getExceptionDebugDump($e, 'source toolbar'));
            return array('error' => 'Could not prepare the source document creation buttons.');
        }
    }


    /**
     * Stable selector independent of toolbar order and UI language. Values pointing at the
     * source itself stay out of it: the same button has one ID on every source of a type.
     */
    protected static function sourceAction($class, $title, $params, $source = null)
    {
        ksort($params);
        $key = $params;
        foreach ($source ? $key : array() as $name => $value) {
            if (!is_scalar($value)) continue;
            if ((string) $value === (string) $source->containerId) $key[$name] = '@container';
            elseif ($name === 'threadId' && (string) $value === (string) $source->threadId) $key[$name] = '@thread';
            elseif ($name === 'folderId' && (string) $value === (string) $source->folderId) $key[$name] = '@folder';
        }
        return array('id' => aida_utility_ShortCode::format(sha1($class . serialize($key))), 'title' => tr($title), 'params' => $params);
    }


    /** Native source actions allowed for this target, including its explicit source contract. */
    public static function getSourceActions($mvc, $source, $buttons)
    {
        $class = $mvc->className;
        $actions = $buttons[$class] ?? array();
        // Няколко начина за създаване от източника (напр. шаблонните операции и центровете на задание)
        if (!array_key_exists($class, $buttons) && method_exists($mvc, 'getAddVariantsFromSource')) {
            foreach ((array) $mvc::getAddVariantsFromSource($source->containerId) as $variant) {
                $action = self::sourceAction($class, $variant['title'], (array) ($variant['params'] ?? array()), $source);
                if (!empty($variant['warning'])) $action['warning'] = $variant['warning'];
                $actions[$action['id']] = $action;
            }
        }
        if (!array_key_exists($class, $buttons) && method_exists($mvc, 'getAddParamsFromSource')) {
            $params = $mvc::getAddParamsFromSource($source->containerId);
            if (is_array($params) && $params) {
                $rec = (object) ($params + array('threadId' => $source->threadId, 'folderId' => $source->folderId));
                foreach ($mvc->getNewBtnVariants($rec) as $variant) {
                    $action = self::sourceAction($class, $variant['title'], $params + ($variant['params'] ?? array()), $source);
                    $actions[$action['id']] = $action;
                }
            }
        }
        foreach ($actions as $key => $action) {
            $rec = (object) ($action['params'] + array('threadId' => $source->threadId, 'folderId' => $source->folderId));
            if (isset($action['params']['folderId']) && !isset($action['params']['threadId'])) unset($rec->threadId);
            $allowed = self::withOriginRequest($rec->originId ?? null, function () use ($mvc, $rec) {
                return self::canAddDoc($mvc, $rec);
            }, $action['params']);
            if (!$allowed) unset($actions[$key]);
        }
        return array_values($actions);
    }


    /**
     * Изпълнява проверка с originId в Request (или изрично празен, за да не изтече
     * амбиентният): canAddToThread() на cat_Products, planning_Jobs, dec_Tds и
     * др. чете източника от Request, а не от записа.
     *
     * @param int|null $originId
     * @param callable $callback
     * @param array    $vars     други параметри на източника (виж sourceRequestVars())
     *
     * @return mixed
     */
    protected static function withOriginRequest($originId, $callback, $vars = array())
    {
        $backupVars = Request::$vars;
        Request::push(array('originId' => $originId ?: '') + $vars);
        try {
            return $callback();
        } finally {
            Request::$vars = $backupVars;
        }
    }


    /**
     * Дали документ може да се добави спрямо $rec (threadId/folderId и евентуален originId).
     *
     * @param core_Master $mvc
     * @param stdClass    $rec
     *
     * @return bool
     */
    public static function canAddDoc($mvc, $rec)
    {
        try {
            return (bool) self::withOriginRequest($rec->originId ?? null, function () use ($mvc, $rec) {
                return $mvc->haveRightFor('add', $rec);
            }, self::sourceRequestVars($mvc, (array) $rec));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return false;
        }
    }


    /**
     * Скритите silent полета на документ (напр. purchaseId и type на заданието) идват
     * от URL-а на бутона, а canAddToThread() ги чете от Request - връщаме ги за push.
     *
     * @param core_Mvc $mvc
     * @param array    $values
     *
     * @return array
     */
    protected static function sourceRequestVars($mvc, $values)
    {
        $vars = array();
        if (!cls::haveInterface('doc_DocumentIntf', $mvc)) {

            return $vars;
        }

        foreach ((array) $values as $name => $value) {
            if (in_array($name, array('id', 'threadId', 'folderId', 'originId'), true) || !is_scalar($value) || $value === '') continue;
            $field = $mvc->fields[$name] ?? null;
            if (is_object($field) && !empty($field->silent) && ($field->input ?? null) === 'hidden') {
                $vars[$name] = $value;
            }
        }

        return $vars;
    }


    /**
     * Драйверът (напр. innerClass на артикула) се подава в URL-а като номер на клас; формата
     * не приема името му и отказва с общо "Некоректна стойност за входен параметър".
     * Името на съществуващ драйвер става номер, а непознатото - отказ с името на полето.
     *
     * @param core_Mvc $mvc
     * @param array    $params
     *
     * @return string|null
     */
    protected static function normalizeDriverParam($mvc, &$params)
    {
        $name = $mvc->driverClassField ?? null;
        if (!$name || !is_array($params) || !isset($params[$name]) || !is_scalar($params[$name])) return null;
        $value = trim((string) $params[$name]);
        if ($value === '' || ctype_digit($value)) return null;

        $field = $mvc->getField($name, false);
        if (is_object($field) && ($field->type ?? null) instanceof type_Class) {
            $type = clone $field->type;
            $type->error = null;
            $id = $type->fromVerbal($value);
            if ($id && empty($type->error) && ctype_digit((string) $id)) {
                $params[$name] = (string) $id;

                return null;
            }
        }
        $value = mb_substr($value, 0, 100);

        return "Invalid value for {$name}: \"{$value}\" is not an existing driver. Pass the numeric key of one of the {$name} options, as the create schema lists them.";
    }


    /**
     * Задължителните silent изброими полета: изборът, който UI прави на екран
     * преди формата и подава в URL-а (напр. операцията на вътрешния трансфер).
     *
     * @param core_Mvc $mvc
     *
     * @return array [name => field]
     */
    protected static function requestChoiceFields($mvc)
    {
        $fields = array();
        foreach ((array) ($mvc->fields ?? array()) as $name => $field) {
            if (is_object($field) && !empty($field->silent) && !empty($field->mandatory)
                && ($field->type ?? null) instanceof type_Enum && ($field->input ?? null) !== 'none') {
                $fields[$name] = $field;
            }
        }

        return $fields;
    }


    /**
     * Ако формата на нов документ не се подготвя без избора от екрана преди нея,
     * а с него тръгва, връща изборите за params вместо "контекстът не е приложим".
     *
     * @param core_Master $mvc
     * @param stdClass    $ctx    резолвнат контекст (папка или нишка)
     * @param array       $params
     *
     * @return array|null отказ needs_choice или null
     */
    protected static function missingRequestChoice($mvc, $ctx, $params)
    {
        $missing = array_diff_key(self::requestChoiceFields($mvc), (array) $params);
        if (!$missing || !in_array($ctx->type ?? null, array('folder', 'thread'), true)) {
            return null;
        }

        // Без избора формата се очаква да гръмне - това не е грешка за доклад
        self::$muteExceptionReport = true;
        try {
            $sim = self::simulateDocForm($mvc, $ctx, $params);
        } finally {
            self::$muteExceptionReport = false;
        }
        if (($sim['reason'] ?? null) !== 'context_not_applicable') {
            return null;
        }

        $choices = array();
        $probe = (array) $params;
        foreach ($missing as $name => $field) {
            $options = self::flattenOptions(self::extractFieldOptions($field));
            if (!$options) {
                return null;
            }
            $probe[$name] = key($options);
            $choices[$name] = array('caption' => self::schemaCaption($field->caption ?? $name), 'options' => $options);
        }

        // С избор формата трябва да стигне по-далеч, иначе пречката е друга
        $probeSim = self::simulateDocForm($mvc, $ctx, $probe);
        if (($probeSim['reason'] ?? null) === 'context_not_applicable') {
            return null;
        }

        return array(
            'error'       => 'The form first needs a choice that the UI asks on the screen before it: ' . implode(', ', array_column($choices, 'caption')) . '.',
            'reason'      => 'needs_choice',
            'choices'     => $choices,
            'instruction' => 'Repeat the call with these fields in params, set to the options that match the request. Ask the user if ambiguous.',
        );
    }


    /** Причината от bgERP за еднократна доставка (СР/ЕН), само за достъпна нишка. */
    public static function deliveryRestriction($mvc, $threadId, $ignoreContainerId = null)
    {
        if (!$threadId || !($mvc instanceof store_DocumentMaster) || !method_exists('deals_Helper', 'getSingleDeliveryError')
            || !doc_Threads::haveRightFor('single', $threadId)) return null;

        $message = deals_Helper::getSingleDeliveryError($threadId, $ignoreContainerId, false, $mvc->className);

        return $message ? array('reason' => 'single_delivery', 'error' => $message) : null;
    }


    /**
     * Дали текущият потребител може да създаде записа.
     *
     * За документ $contextRec е напълненият $form->rec (с threadId/folderId).
     * За бъдещ детайл може да се подаде мастър-rec, спрямо който се проверяват права.
     *
     * @param core_Manager $mvc
     * @param stdClass     $contextRec  запис, спрямо който се проверяват правата за 'add'
     * @param string       $reason      (out) машинна причина при липса на права
     *
     * @return bool
     */
    protected static function schemaCanCreate($mvc, $contextRec, &$reason, $requestVars = array())
    {
        $reason = null;
        try {
            $can = self::withOriginRequest($contextRec->originId ?? null, function () use ($mvc, $contextRec) {
                return $mvc->haveRightFor('add', $contextRec);
            }, $requestVars + self::sourceRequestVars($mvc, (array) $contextRec));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $reason = 'rights_check_failed';
            return false;
        }
        if (!$can) {
            $reason = 'no_add_rights';
            return false;
        }

        return true;
    }


    /**
     * Обяснява общ отказ на правата за 'add' (когато няма по-конкретна контекстна
     * причина): кои роли изисква документът за този контекст и дали изпълняващият
     * потребител ги има, затворена ли е папката. Без това питащият вижда само
     * "no_add_rights" и не може да каже на потребителя какво липсва.
     *
     * @param core_Master $mvc
     * @param stdClass    $rec
     * @param string      $reason
     *
     * @return string|null
     */
    protected static function schemaNoRightsDetail($mvc, $rec, $reason)
    {
        if ($reason === 'rights_check_failed') {
            return 'haveRightFor(add) threw an exception for this context (see the system log).';
        }
        if ($reason !== 'no_add_rights') {
            return null;
        }

        $parts = array();
        try {
            $required = $mvc->getRequiredRoles('add', $rec);
            if ($required === 'no_one' && $mvc instanceof core_Detail) {
                $parts[] = "the detail class returns required roles 'no_one' for this row (a class rule forbids it for these values, e.g. the chosen product or the document's state; the user's roles do not matter)";
            } elseif ($required === 'no_one') {
                $parts[] = "the document class returns required roles 'no_one' for this context (nobody may add it here: the folder/thread type, a closed folder or a class rule forbids it)";

                // Най-честата причина е състоянието на документа-източник (напр. фактура към чернова сделка)
                $source = null;
                if (!empty($rec->originId)) {
                    $source = doc_Containers::getDocument($rec->originId);
                } elseif (!empty($rec->threadId)) {
                    $source = doc_Threads::getFirstDocument($rec->threadId);
                }
                if ($source) {
                    $sourceState = $source->fetchField('state');
                    $parts[] = "its source document is #" . $source->getHandle() . ", state {$sourceState}" . ($sourceState !== 'active' ? ' (documents created from a deal, such as invoices and payments, need it active: activating it is a separate decision)' : '');
                }
            } elseif (is_string($required) && $required !== '') {
                $missing = array();
                foreach (arr::make($required, true) as $role => $dummy) {
                    if (!core_Users::haveRole($role)) {
                        $missing[] = $role;
                    }
                }
                $parts[] = "required roles: {$required}" . (countR($missing) ? '; the executing user lacks: ' . implode(',', $missing) : '; the executing user has them, so a plugin or class check denied the action');
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $parts[] = 'getRequiredRoles(add) threw: ' . self::schemaCleanMsg($e);
        }

        try {
            $folderId = $rec->folderId ?? null;
            if (!$folderId && !empty($rec->threadId)) {
                $folderId = doc_Threads::fetchField($rec->threadId, 'folderId');
            }
            if ($folderId) {
                $fState = doc_Folders::fetchField($folderId, 'state');
                if ($fState === 'closed' || $fState === 'rejected') {
                    $parts[] = "folder #F{$folderId} is {$fState}";
                }
            }
        } catch (core_exception_Redirect $ignore) {
            throw $ignore;
        } catch (Throwable $ignore) {
        }

        return countR($parts) ? implode('; ', $parts) . '.' : null;
    }


    /**
     * Контекстът е документ, а типът се създава само от документ-източник (TDS от
     * артикул, декларация от фактура): без originId нативните права отказват, а с
     * контекстния документ като източник - разрешават. Казваме на питащия да подаде sourceHandle.
     *
     * @param core_Master $mvc
     * @param stdClass    $ctx
     * @param string|null $contextHandle
     *
     * @return array|null ограничение във формата на schemaContextRestriction()
     */
    protected static function schemaSourceRestriction($mvc, $ctx, $contextHandle)
    {
        if (!empty($ctx->sourceParams) || !empty($ctx->originId) || ($ctx->type ?? null) !== 'thread' || !is_string($contextHandle)
            || strpos(trim($contextHandle), '#') !== 0) {
            return null;
        }

        $rec = (object) (($ctx->requestVars ?? array()) + array('threadId' => $ctx->threadId ?? null, 'folderId' => $ctx->folderId ?? null));
        if (self::canAddDoc($mvc, $rec)) {
            return null;
        }

        $source = self::resolveSourceDoc($contextHandle);
        if (!$source) {
            return null;
        }
        $buttons = self::getSourceButtons($source);
        if (isset($buttons['error']) || !self::getSourceActions($mvc, $source, $buttons)) {
            return null;
        }

        $typeName = $mvc->className ?? get_class($mvc);

        return array(
            'error'  => "`{$typeName}` is created from a source document, like the button on {$source->handle}. Pass sourceHandle={$source->handle}; contextHandle may be omitted.",
            'reason' => 'requires_source',
            'hint'   => "Call again with sourceHandle={$source->handle}.",
        );
    }


    /**
     * Връща структурирана причина, ако документът не може да се добави в този
     * ВИД контекст още преди prepareEditForm(). Това е важно за класове, които
     * хвърлят expect() при неподходящ folder/thread и иначе маскират смислената
     * причина с техническа 500 грешка.
     *
     * @param core_Master $mvc
     * @param stdClass    $ctx
     *
     * @return array|null
     */
    protected static function schemaContextRestriction($mvc, $ctx)
    {
        $hint = null;
        $detail = null;
        $errorText = null;
        $reason = self::schemaContextAddReason($mvc, $ctx, $hint, $detail, $errorText);
        if (!$reason) {
            return null;
        }

        // Конкретният текст казва къде документът може да се създаде; общите
        // формулировки остават само като резерва.
        if ($errorText) {
            $error = $errorText;
        } elseif ($reason === 'cannot_add_to_thread') {
            $error = 'This document type always starts a new thread; create it in the thread\'s folder instead.';
        } else {
            $error = 'The document cannot be added in the given context.';
        }

        $res = array(
            'error'  => $error,
            'reason' => $reason,
        );
        if ($hint) {
            $res['hint'] = $hint;
        }
        if ($detail) {
            $res['detail'] = $detail;
        }

        return $res;
    }


    /**
     * Форматира контекстно ограничение като schema резултат.
     *
     * @param core_Master $mvc
     * @param string      $type
     * @param stdClass    $ctx
     * @param array       $restriction
     *
     * @return array
     */
    protected static function schemaContextRestrictionResult($mvc, $type, $ctx, $restriction)
    {
        $res = array(
            'documentType' => $type,
            'singleTitle'  => tr($mvc->singleTitle),
            'context'      => self::schemaContextToArr($ctx),
            'canCreate'    => false,
            'error'        => $restriction['error'],
            'reason'       => $restriction['reason'],
        );
        if (!empty($restriction['hint'])) {
            $res['hint'] = $restriction['hint'];
        }
        if (!empty($restriction['detail'])) {
            $res['detail'] = $restriction['detail'];
        }

        return $res;
    }


    /**
     * Изяснява причината защо документ не може да се добави в дадения контекст,
     * за по-разбираемо съобщение към ИИ (преди да стигнем до общото 'no_add_rights').
     *
     * @param core_Master $mvc
     * @param stdClass    $ctx    резолвнат контекст (thread/folder)
     * @param string      $hint   (out) човешка подсказка
     * @param string      $detail (out) конкретната причина (кой expect/права/грешка), ако е известна
     *
     * @return string|NULL машинна причина или NULL ако няма явна пречка
     */
    protected static function schemaContextAddReason($mvc, $ctx, &$hint, &$detail = null, &$errorText = null)
    {
        $hint = null;
        $detail = null;
        $errorText = null;
        $type = $ctx->type ?? null;
        $typeName = is_object($mvc) ? ($mvc->className ?? get_class($mvc)) : (string) $mvc;

        try {
            if ($type === 'thread' && !empty($ctx->threadId)) {
                if ($restriction = self::deliveryRestriction($mvc, $ctx->threadId)) {
                    $errorText = $restriction['error'];

                    return $restriction['reason'];
                }
                $canAddToThread = self::withOriginRequest($ctx->originId ?? null, function () use ($mvc, $ctx) {
                    return $mvc->canAddToThread($ctx->threadId);
                }, $ctx->requestVars ?? array());
                if ($canAddToThread === false) {
                    $folderId = (int) ($ctx->folderId ?? 0);

                    // Тип, който се добавя в нишки (ЕН, разписка), е отказан от правилата на тази нишка, не защото винаги започва нова
                    if (empty($mvc->onlyFirstInThread)) {
                        $first = doc_Threads::getFirstDocument($ctx->threadId);
                        $firstInfo = $first ? ('#' . $first->getHandle() . ', state ' . ($first->fetchField('state') ?? '?')) : null;
                        $detail = 'canAddToThread() is false for this document class in this thread' . ($firstInfo ? "; its first document is {$firstInfo}" : '') . '.';
                        $hint = 'The thread\'s first document decides this: its type, its state and the operations it supports (e.g. a deal must be active and offer this warehouse or payment operation). Check them, or use a thread whose first document allows it.';
                        $errorText = "`{$typeName}` cannot be added to thread {$ctx->threadId}" . ($firstInfo ? " (first document {$firstInfo})" : '') . '.';

                        return 'cannot_add_to_thread_context';
                    }
                    $threadWhy = 'canAddToThread() is false for this document class'
                        . (!empty($mvc->onlyFirstInThread) ? ' (onlyFirstInThread: it can only start a new thread)' : '') . '.';

                    // Ако папката на нишката не е реално използваем алтернативен
                    // контекст, не подвеждаме AI-а с "подай папка". Проверяваме
                    // общо през правата и през безопасна симулация на folder-форма,
                    // без да правим изключение за конкретен клас.
                    $folderWhy = null;
                    if (!self::schemaCanUseFolderAsAlternative($mvc, $folderId, $folderWhy, $ctx->choiceParams ?? array(), $ctx->sourceParams ?? array())) {
                        $detail = $threadWhy . " Starting a new thread in folder #F{$folderId} also failed: " . $folderWhy;
                        $hint = self::contextFailureHint($folderWhy, self::allowedDestinationText($mvc, $folderId));
                        $errorText = self::folderFailureErrorText($mvc, $typeName, $folderId, $folderWhy, "`{$typeName}` always starts a new thread and cannot be added inside thread {$ctx->threadId}.");

                        return 'cannot_add_to_thread_or_folder';
                    }

                    $detail = $threadWhy;
                    $hint = "Pass the folder handle #F{$folderId} as contextHandle instead of this thread; the new document will start its own thread there.";
                    $errorText = "`{$typeName}` always starts a new thread and cannot be added inside thread {$ctx->threadId}. It can be created in this thread's folder #F{$folderId}.";

                    return 'cannot_add_to_thread';
                }
            } elseif ($type === 'folder' && !empty($ctx->folderId)) {
                $folderId = (int) $ctx->folderId;
                $folderWhy = null;
                if (!self::schemaCanUseFolderAsAlternative($mvc, $folderId, $folderWhy, $ctx->choiceParams ?? array(), $ctx->sourceParams ?? array())) {
                    $detail = $folderWhy;
                    $hint = self::contextFailureHint($folderWhy, self::allowedDestinationText($mvc, $folderId));
                    $errorText = self::folderFailureErrorText($mvc, $typeName, $folderId, $folderWhy, '');

                    return 'cannot_add_to_folder';
                }
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return null;
        }

        return null;
    }


    /**
     * Проверява дали папка е реално използваем алтернативен контекст за
     * директно създаване на документ като първи документ в нова нишка.
     *
     * Проверката е обща за всички документни класове:
     *  - първо пита стандартното canAddToFolder();
     *  - после прави безопасна симулация на edit-формата с folder-контекст,
     *    защото някои документи връщат права, но реално очакват по-специфичен
     *    източник и гърмят още при prepareEditForm().
     *
     * @param core_Master $mvc
     * @param int|null    $folderId
     * @param string      $why  (out) защо папката не е използваема: коя проверка е отказала и с какво съобщение
     * @param array       $choiceParams подадените избори от екрана преди формата (виж requestChoiceFields())
     * @param array       $sourceParams параметрите на действието от документ-източник (напр. originId)
     *
     * @return bool
     */
    protected static function schemaCanUseFolderAsAlternative($mvc, $folderId, &$why = null, $choiceParams = array(), $sourceParams = array())
    {
        $why = null;
        $folderId = (int) $folderId;
        if (!$folderId) {
            $why = 'no folder id is available for this context.';

            return false;
        }

        try {
            if (!$mvc->canAddToFolder($folderId)) {
                $why = "canAddToFolder(#F{$folderId}) is false: this document class does not accept the folder's cover type (e.g. it needs a contragent, project or other specific cover).";

                return false;
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $why = "canAddToFolder(#F{$folderId}) threw: " . self::schemaCleanMsg($e);

            return false;
        }

        // Параметрите на източника (напр. originId на заданието за операция) - без контекста му
        unset($sourceParams['threadId'], $sourceParams['folderId']);
        $folderCtx = (object) array(
            'type'     => 'folder',
            'threadId' => null,
            'folderId' => $folderId,
            'error'    => null,
            'sourceParams' => $sourceParams,
        );

        $sim = self::simulateDocForm($mvc, $folderCtx, (array) $choiceParams);

        // Липсващият текущ обект не е пречка на папката: формата го иска с изборите си
        if ((empty($sim['error']) && is_object($sim['form'] ?? null)) || ($sim['reason'] ?? null) === 'needs_current') {
            return true;
        }

        // Правата са ок, но реалната форма не може да се подготви в тази папка.
        // Това е точно случаят, в който общото "use a specialized mechanism" е
        // подвеждащо - казваме какво е гръмнало.
        $why = "the folder is allowed (canAddToFolder=true) but preparing the create form there failed [" . ($sim['reason'] ?? 'unknown') . '] '
            . ($sim['detail'] ?? $sim['error'] ?? 'no message');

        return false;
    }


    /**
     * Може ли документът да се добави в контекста без източник (originId), по правата за добавяне
     *
     * @param core_Master $mvc
     * @param stdClass    $ctx
     *
     * @return bool
     */
    protected static function canAddWithoutSource($mvc, $ctx)
    {
        try {
            return (bool) $mvc->haveRightFor('add', (object) array('folderId' => $ctx->folderId ?? null, 'threadId' => $ctx->threadId ?? null));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Правата без източник не се изчисляват - не твърдим, че той е нужен
            return true;
        }
    }


    /**
     * Текст на грешката за отказана папка: различава "папката е правилна, но
     * формата гърми" от "папката не приема този документ" и във втория случай
     * казва къде документът МОЖЕ да се създаде.
     *
     * @param core_Master $mvc
     * @param string      $typeName
     * @param int         $folderId
     * @param string|null $folderWhy
     * @param string      $prefix
     *
     * @return string
     */
    protected static function folderFailureErrorText($mvc, $typeName, $folderId, $folderWhy, $prefix)
    {
        $prefix = $prefix !== '' ? $prefix . ' ' : '';
        if (is_string($folderWhy) && strpos($folderWhy, 'canAddToFolder=true') !== false) {
            return $prefix . "Folder #F{$folderId} is a valid destination for `{$typeName}`, but its create form could not be prepared for the executing user (see detail). This is an installation or permissions problem, not a wrong context.";
        }

        return $prefix . "Folder #F{$folderId}" . self::folderCoverText($folderId) . " does not accept `{$typeName}` as a new thread. " . self::allowedDestinationText($mvc, $folderId);
    }


    /**
     * Къде може да се създаде документът: за сделки - папка на контрагент; за
     * останалите - общо описание плюс инструментът, с който да се провери.
     *
     * @param core_Master $mvc
     * @param int         $folderId
     *
     * @return string
     */
    protected static function allowedDestinationText($mvc, $folderId)
    {
        if ($hint = self::classDestinationHint($mvc)) {

            return $hint;
        }

        $where = 'a folder whose cover type accepts this document';
        try {
            if (is_a($mvc, 'deals_DealMaster') || is_a($mvc, 'deals_Document')) {
                $where = 'the folder of a company or person (a contragent folder, e.g. the customer\'s or supplier\'s folder)';
            }
        } catch (core_exception_Redirect $ignore) {
            throw $ignore;
        } catch (Throwable $ignore) {
        }

        return "Create it in {$where}: find it with " . aida_Commands::name('folders.find') . ' and confirm with ' . aida_Commands::name('documents.getCreatableTypes') . ' on that folder before requesting the schema.';
    }


    /**
     * Упътването на самия документ къде и от какво се създава (getAddDestinationHint()), ако има такова.
     * За документи с условия, които не личат от вида на папката - напр. само в една избрана папка.
     *
     * @param core_Master $mvc
     *
     * @return string|null
     */
    protected static function classDestinationHint($mvc)
    {
        if (!method_exists($mvc, 'getAddDestinationHint')) {

            return null;
        }

        try {
            $hint = $mvc::getAddDestinationHint();
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {

            return null;
        }

        return is_string($hint) && trim($hint) !== '' ? trim($hint) : null;
    }


    /**
     * " (cover: crm_Companies)" за папка, когато класът на коричката е известен.
     *
     * @param int $folderId
     *
     * @return string
     */
    protected static function folderCoverText($folderId)
    {
        try {
            $coverClass = doc_Folders::fetchCoverClassName($folderId);
            if (is_string($coverClass) && $coverClass !== '') {
                return " (cover: {$coverClass})";
            }
        } catch (core_exception_Redirect $ignore) {
            throw $ignore;
        } catch (Throwable $ignore) {
        }

        return '';
    }


    /**
     * Подсказка към питащия според това КАК е пропаднала папката като контекст:
     * при отказ от canAddToFolder e смислено да се търси друг контекст; при
     * гръмнала форма проблемът е в инсталацията/правата и трябва да се докладва,
     * а не да се търсят заобиколни пътища.
     *
     * @param string|null $folderWhy
     * @param string      $default
     *
     * @return string
     */
    protected static function contextFailureHint($folderWhy, $default)
    {
        if (is_string($folderWhy) && strpos($folderWhy, 'canAddToFolder=true') !== false) {
            return 'The folder itself is a valid destination for this document type, but its create form fails for the executing user/installation. '
                . 'Do not look for another context or a workaround: report the failure in "detail" verbatim so it can be fixed.';
        }

        return $default;
    }
}
