<?php


/**
 * Формите на bgERP извън екрана: подготовка и попълване като в нативния екран, схема на полетата,
 * опции, проверка на стойностите и съобщенията им. Основа за командите, които добавят и променят записи.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_FormSimulation extends aida_utility_FormValues
{
    const MAX_INLINE_OPTIONS = 40;


    /**
     * Колко време (мин) да живее токенът за търсене в опции на поле.
     */
    const FIELD_TOKEN_KEEP_MIN = 120;


    /**
     * Подразбиращ се лимит при търсене на опции.
     */
    const FIELD_OPTIONS_DEFAULT_LIMIT = 20;


    /**
     * Без доклад за грешките - при проба, от която се очаква да гръмне
     */
    protected static $muteExceptionReport = false;


    /**
     * Максимален лимит при търсене на опции.
     */
    const FIELD_OPTIONS_MAX_LIMIT = 100;


    /**
     * Толкова секунди след създаването си запис може още да липсва в репликата, през която
     * се търсят опциите на key2 (напр. cat_Products::getProductOptions())
     */
    const REPLICA_LAG_SECONDS = 600;


    /**
     * Mode флаг за форми, симулирани от AI tool-овете за схема/създаване на документи.
     * Плъгини, които добавят UI-only поведение, могат да го проверят и да се изключат.
     */
    const AI_TOOL_DOC_FORM_MODE = 'aiToolCreateDoc';


    /**
     * Колони, които плъгините пишат при всеки запис: не са поискана промяна
     */
    const AUTO_SAVED_FIELDS = array('modifiedOn', 'modifiedBy', 'searchKeywords', 'version', 'subVersion', 'changeModifiedOn', 'changeModifiedBy', 'lastUsedOn');


    /**
     * Чистите типове на полетата по модел, за restoreTypes()
     */
    protected static $pristineTypes = array();


    /**
     * Максимален брой екипи, които изреждаме в дървото на userlist преди да
     * паднем към "само токен за търсене".
     */
    const MAX_USERLIST_GROUPS = 25;


    /**
     * Почистените съобщения: collectFormMessages() ги връща чисти, а след това ги чистят пак,
     * и вторият tr() би рязал отвесните черти в текста им
     */
    protected static $cleanedMessages = array();


    /**
     * Схема на полетата с активни Mode флагове от prepareEditTitle().
     *
     * prepareEditTitle() се вика в act_Manage() след prepareEditForm и ПРЕДИ
     * рендера. Някои плъгини (напр. holding_plg_Deals::on_AfterPrepareEditTitle)
     * бутат тук Mode флагове (cash_Cases_selectIds, store_Stores_selectIds...),
     * които стесняват опциите на reference полетата при материализирането им.
     * Флаговете се бутат без pop в плъгина, затова връщаме стека след схемата.
     *
     * @return array ['order' => ..., 'fields' => ..., 'hasRefreshTriggers' => bool]
     */
    protected static function buildTitledFieldsSchema($mvc, $form, $type, $contextHandle, $params = array(), $lateDefaults = array())
    {
        $modeStackDepth = countR(core_Mode::$stack);
        try {
            try {
                Mode::push(self::AI_TOOL_DOC_FORM_MODE, true);
                $titleData = new stdClass();
                $titleData->form = $form;
                $titleData->action = 'manage';
                $titleData->singleTitle = $mvc->singleTitle ?? null;
                // Заглавието на детайла иска мастъра, както в schema на детайл ред към документ
                if ($mvc instanceof core_Detail && is_string($mvc->masterKey ?? null) && strlen($mvc->masterKey)) {
                    $titleData->masterMvc = $mvc->getMasterMvc($form->rec);
                    $titleData->masterKey = $mvc->masterKey;
                    $titleData->masterId = $form->rec->{$mvc->masterKey} ?? null;
                }
                $mvc->prepareEditTitle($titleData);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // Заглавието/флаговете не са критични - продължаваме без стеснение
            }

            $fieldsSchema = self::buildFieldsSchema($mvc, $form, $type, $contextHandle, $params, $lateDefaults);
        } finally {
            while (countR(core_Mode::$stack) > $modeStackDepth) {
                Mode::pop();
            }
        }

        $fieldsSchema['hasRefreshTriggers'] = false;
        foreach ($fieldsSchema['fields'] as $f) {
            if (!empty($f['refreshesSchema'])) {
                $fieldsSchema['hasRefreshTriggers'] = true;
                break;
            }
        }

        return $fieldsSchema;
    }


    /**
     * Подготвя формата на документа: за създаване/редакция или "Промяна" (change_Plugin).
     */
    protected static function prepareDocForm($mvc, $ctx, $data)
    {
        // Нативните hooks получават действието на формата без URL контекста на викащата страница.
        $formMode = $ctx->formMode ?? null;
        $action = $formMode === 'change' ? 'changefields' : ($formMode === 'clone' ? 'clonefields' : 'manage');
        Request::push(array('Act' => $action));

        self::restoreTypes($mvc);
        if (($ctx->formMode ?? null) === 'clone') {
            self::prepareCloneForm($mvc, $ctx, $data);

            return;
        }
        if (($ctx->formMode ?? null) !== 'change') {
            $mvc->prepareEditForm($data);
            if (empty($ctx->recId)) {
                self::alignTemplateWithContragentLang($data);
            }

            return;
        }

        // Само полетата, които плъгинът позволява, плюс версията - както в act_ChangeFields
        $logFields = aida_utility_ChangeForm::prepare($mvc, $data);
        $data->form->showFields = $logFields + array('version' => 'version');
        $data->form->aiChangeLogFields = $logFields;
    }


    /**
     * Формата за клониране, както я подготвя plg_Clone при бутона „Клониране“:
     * записът на източника без полетата за неклониране, после AfterPrepareEditForm
     *
     * @param core_Master $mvc
     * @param stdClass    $ctx  recId е източникът
     * @param stdClass    $data
     */
    protected static function prepareCloneForm($mvc, $ctx, $data)
    {
        $data->action = 'clone';
        $mvc->prepareEditForm_($data);
        $form = $data->form;
        $form->rec->clonedFromId = (int) $ctx->recId;
        plg_Clone::unsetFieldsNotToClone($mvc, $form->rec, $mvc->fetch($ctx->recId, '*', false));
        $mvc->invoke('AfterPrepareEditForm', array(&$data, &$data));
        $form->setAction($mvc, 'clonefields');
        $form->_cloneForm = true;
    }


    /**
     * Формата клонира полетата, но типовете остават общи с модела: isValid() оставя в тях
     * error, а setReadOnly() - isReadOnly и една опция. Преди всяка форма в процеса
     * типовете се връщат от копието, запомнено при първото им виждане
     *
     * @param core_Mvc $mvc
     */
    protected static function restoreTypes($mvc)
    {
        $className = cls::getClassName($mvc);
        foreach ((array) ($mvc->fields ?? array()) as $name => $field) {
            $type = is_object($field) ? ($field->type ?? null) : null;
            if (!($type instanceof core_Type)) {
                continue;
            }
            if (!isset(self::$pristineTypes[$className][$name])) {
                $pristine = clone $type;
                $pristine->error = '';
                self::$pristineTypes[$className][$name] = $pristine;
            }
            $field->type = clone self::$pristineTypes[$className][$name];
        }
    }


    /**
     * Дефолтният шаблон да е на езика на контрагента на папката (България -> bg, друго -> en),
     * както в UI на продажбите. Изрично подаден шаблон не се пипа.
     *
     * @param stdClass $data
     */
    protected static function alignTemplateWithContragentLang($data)
    {
        $form = $data->form ?? null;
        $rec = is_object($form) ? ($form->rec ?? null) : null;
        if (!is_object($rec) || empty($rec->template) || empty($rec->folderId) || !isset($form->fields['template'])) {
            return;
        }
        if (Request::get('template')) {
            return;
        }

        $cData = doc_Folders::getContragentData($rec->folderId);
        if (empty($cData->countryId)) {
            return;
        }
        $bgId = drdata_Countries::fetchField("#commonName = 'Bulgaria'", 'id');
        $lang = ($cData->countryId == $bgId) ? 'bg' : 'en';

        $cur = doc_TplManager::fetch($rec->template, 'lang,docClassId,toggleFields');
        if (!$cur || $cur->lang == $lang) {
            return;
        }

        // Най-малкият шаблон на езика; при равенство предпочитаме същия вид (с/без цени)
        $query = doc_TplManager::getQuery();
        $query->where(array("#docClassId = [#1#] AND #state = 'active' AND #lang = '[#2#]'", $cur->docClassId, $lang));
        $query->orderBy('id', 'ASC');
        $best = null;
        while ($t = $query->fetch()) {
            if (!$best) {
                $best = $t->id;
            }
            if (empty($t->toggleFields) == empty($cur->toggleFields)) {
                $best = $t->id;
                break;
            }
        }
        if ($best) {
            $rec->template = $best;
        }
    }


    protected static function isEditableTextField($form, $name)
    {
        $fields = self::getFormInputFields($form);
        $field = $fields[$name] ?? null;
        $type = is_object($field) ? ($field->type ?? null) : null;

        // type_Html (напр. текстът на Изглед): точкова смяна вместо целия HTML; без нормализация на прозата
        return is_object($type) && in_array(get_class($type), array('type_Varchar', 'type_Text', 'type_Richtext', 'type_Html'), true)
            && empty($field->options) && empty($type->options) && empty($field->readOnly)
            && !in_array($field->input ?? null, array('readonly', 'disabled'), true)
            && empty($type->params['isReadOnly']) && empty($type->params['readonly']);
    }


    /** Parameter fields added by cat_GeneralProductDriver carry both this marker and an exact ID. */
    protected static function categoryParamId($field, $name)
    {
        return !empty($field->categoryParams) && preg_match('/^paramcat([1-9][0-9]*)$/D', $name, $match)
            ? (int) $match[1] : null;
    }


    /** Only declared prose roles are normalized; a generic text type can also hold exact data. */
    protected static function isProseField($field, $name)
    {
        $type = is_object($field) ? ($field->type ?? null) : null;
        if (!is_object($type) || !in_array(get_class($type), array('type_Varchar', 'type_Text', 'type_Richtext'), true)
            || !empty($field->options) || !empty($type->options)) {
            return false;
        }

        if ($paramId = self::categoryParamId($field, $name)) {
            $param = cat_Params::fetch($paramId);

            return is_object($param) && aida_utility_ProductParams::isProseParameter($param, $type);
        }

        // Richtext is a prose editor. Names and other varchar identifiers remain exact,
        // even when they can be translated (e.g. a counterparty's registered name).
        return get_class($type) === 'type_Richtext' || in_array($name, array(
            'title', 'subject', 'body', 'notes', 'note', 'description', 'info', 'reason',
            'message', 'text', 'summary', 'comment', 'comments', 'instructions', 'lineNotes', 'additionalInfo',
            'others', 'moreReason', 'subTitle', 'vopIssueReason', 'vopVatReason',
        ), true);
    }


    /** Preserve untouched whitespace without changing the manager's shared field types. */
    protected static function prepareTextEditInputs($form, $values)
    {
        foreach ($values as $name => $value) {
            if (!self::isEditableTextField($form, $name)) continue;
            $form->fields[$name] = clone $form->fields[$name];
            $form->fields[$name]->type = clone $form->fields[$name]->type;
            $form->fields[$name]->type->params['noTrim'] = true;
        }
    }


    /**
     * При редакция се приемат само видимите и редактируеми полета - скритите/silent
     * полета (нишка, папка, източник) не се сменят през формата.
     * С $allowSilent (нов запис) silent полетата са контекст на формата, както при създаване на документ.
     */
    protected static function collectNonEditableParams($form, $params, $mvc, $allowSilent = false)
    {
        $errors = self::collectNonWritableProvidedParams($form, $params, $mvc);
        $visible = self::getFormInputFields($form);
        foreach ((array) $params as $name => $value) {
            if (isset($errors[$name]) || isset($visible[$name])) continue;
            if ($allowSilent && !empty($form->fields[$name]->silent)) continue;
            $errors[$name] = array(
                'code' => 'not_writable',
                'message' => "Field '{$name}' is not editable in the current form. Remove it from params; use only editable fields from the current schema.",
            );
        }

        return $errors;
    }


    /**
     * АГНОСТИЧНО ЯДРО: симулира подготовката и въвеждането на edit-форма БЕЗ запис.
     *
     * Не знае нищо за "документ" или "детайл" - получава какво да инжектира в
     * Request и callback, който подготвя формата. Така ядрото (инжекция + input +
     * AfterInputEditForm + лов на изключения + restore на Request/Mode) се споделя
     * между документния и бъдещия детайлен инструмент.
     *
     * @param core_Manager $mvc
     * @param array        $injectVars  стойности за Request::push (контекст + params)
     * @param bool         $isRefresh   true -> добавя Cmd=refresh
     * @param callable     $prepareCb   function(core_Manager $mvc, stdClass $data): void
     *                                  подготвя $data->form (за документ -> prepareEditForm)
     * @param array        $modesToPush  допълнителни Mode флагове [name => value]
     *
     * @return array ['form' => core_Form] | ['error' => ..., 'reason' => ...]
     */
    public static function simulateForm($mvc, $injectVars, $isRefresh, $prepareCb, $modesToPush = array())
    {
        // stopRenderOrigin спира тежкото рендиране на оригинала в doc_DocumentPlg.
        // Подава се по подразбиране; детайлният туул може да добави свои режими.
        $modesToPush = arr::make($modesToPush);
        if (!array_key_exists('stopRenderOrigin', $modesToPush)) {
            $modesToPush['stopRenderOrigin'] = true;
        }

        // Only tool context and parameters may populate this form, never the caller's id or fields.
        $redirect = null;
        $result = self::runIsolatedForm(function () use ($mvc, $injectVars, $isRefresh, $prepareCb, &$redirect) {
            $result = null;

            try {
                foreach ((array) $injectVars as $k => $v) {
                    if ($v === null) {
                        continue;
                    }
                    Request::push(array($k => $v));
                }

                if ($isRefresh) {
                    Request::push(array('Cmd' => 'refresh'));
                } else {
                    // Агентът работи вътре в реална HTTP заявка (напр. POST на формата
                    // за коментар с Cmd=save). Без изрично празен Cmd core_Form::input()
                    // вижда амбиентния Cmd, смята симулираната форма за ИЗПРАТЕНА,
                    // презаписва скритите полета (contragentClassId...) с празни
                    // стойности от Request и AfterInputEditForm гърми (
                    // cls::get('') -> '/Index.class.php'). Празен низ е "има Cmd, но
                    // без команда" - initial pass, точно както при отваряне на формата.
                    Request::push(array('Cmd' => ''));
                }

                Request::push(array('Act' => 'manage'));

                $data = new stdClass();
                $data->action = 'manage';

                // Подготовка на формата чрез подадения callback (документ/детайл специфично)
                $pass = $isRefresh ? 'refresh' : 'initial';
                self::trace($mvc, "simulate {$pass}: preparing");
                self::restoreTypes($mvc);
                call_user_func($prepareCb, $mvc, $data);
                self::trace($mvc, "simulate {$pass}: prepared");

                if (!is_object($data->form ?? null)) {
                    $result = array('error' => 'The form was not created', 'reason' => 'no_form');
                } else {
                    $form = $data->form;

                    // initial пас (без Cmd) -> input() връща рано, дефолтите са вече в rec;
                    // refresh пас (Cmd=refresh) -> празните зависими полета не се записват
                    self::inputFormWithChoiceDefaults($form);
                    self::trace($mvc, "simulate {$pass}: input done");

                    // Save simulation needs the defaults before AfterInputEditForm changes them.
                    $createDefaults = (!$isRefresh && empty($form->cmd) && $mvc instanceof core_Master)
                        ? self::collectFormValuesForResubmit($form) : null;

                    // toggle-ите извън isSubmitted() (напр. cash_Document показва 'amount')
                    $mvc->invoke('AfterInputEditForm', array($form));
                    self::trace($mvc, "simulate {$pass}: AfterInputEditForm done");

                    $result = array('form' => $form, 'createDefaults' => $createDefaults);
                }
            } catch (core_exception_Redirect $e) {
                $redirect = $e;
            } catch (core_exception_Expect $e) {
                // Кой expect() е гръмнал и къде - иначе причината остава скрита
                // зад общото "контекстът не е приложим" и нито моделът, нито
                // разработчикът могат да я видят.
                $stage = self::simulationStage($mvc, $injectVars, 'expect');
                $result = array(
                    'error'  => self::schemaCleanMsg($e),
                    'reason' => 'context_not_applicable',
                    'detail' => self::debugExceptionMsg($e, $stage),
                );

            } catch (Error $e) {
                $stage = self::simulationStage($mvc, $injectVars, 'Error');
                $result = array(
                    'error'  => 'Internal error while preparing the form',
                    'reason' => 'internal_error',
                    'detail' => self::debugExceptionMsg($e, $stage),
                );
            } catch (Throwable $e) {
                $stage = self::simulationStage($mvc, $injectVars, 'Throwable');
                $result = array(
                    'error'  => 'Error while preparing the form',
                    'reason' => 'exception',
                    'detail' => self::debugExceptionMsg($e, $stage),
                );
            }

            return $result;
        }, $modesToPush);

        return $redirect ? static::interrupted($redirect) : $result;
    }


    /**
     * Изпълнява симулация на форма с празен Request и подадените Mode флагове, а при
     * $requestMethod - и с този метод на заявката; връща ги каквито са били след нея
     *
     * @param callable    $callback
     * @param array       $modesToPush   [name => value]
     * @param string|null $requestMethod напр. POST, защото core_Form::isSubmitted() го проверява
     *
     * @return mixed резултатът от $callback
     */
    protected static function runIsolatedForm($callback, $modesToPush = array(), $requestMethod = null)
    {
        $backupVars = Request::$vars;
        $backupMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $modeStackDepth = count(Mode::$stack);
        foreach ((array) $modesToPush as $mName => $mVal) {
            Mode::push($mName, $mVal);
        }
        if (isset($requestMethod)) {
            $_SERVER['REQUEST_METHOD'] = $requestMethod;
        }

        try {
            self::resetRequest();

            return call_user_func($callback);
        } finally {
            while (count(Mode::$stack) > $modeStackDepth) Mode::pop();
            Request::$vars = $backupVars;
            if (isset($requestMethod)) {
                if ($backupMethod === null) {
                    unset($_SERVER['REQUEST_METHOD']);
                } else {
                    $_SERVER['REQUEST_METHOD'] = $backupMethod;
                }
            }
        }
    }


    /**
     * Изчиства Request за симулирана нативна заявка, но App остава като в уеб заявката:
     * без него локалните URL-та (напр. на известията) са различни и не се изчистват
     *
     * @param array $vars Началните слоеве на Request
     */
    public static function resetRequest($vars = array())
    {
        Request::$vars = $vars;
        if (defined('EF_APP_NAME')) {
            Request::push(array('App' => EF_APP_NAME));
        }
    }


    /**
     * Кратко описание на симулацията (клас + контекст) за етикета на грешката в лога
     * и в отговора към извикващия.
     *
     * @param core_Mvc $mvc
     * @param array    $injectVars
     * @param string   $kind
     *
     * @return string
     */
    protected static function simulationStage($mvc, $injectVars, $kind)
    {
        $ctxParts = array();
        foreach (array('threadId', 'folderId') as $k) {
            if (!empty($injectVars[$k])) {
                $ctxParts[] = "{$k}={$injectVars[$k]}";
            }
        }
        foreach ((array) $injectVars as $k => $v) {
            if (in_array($k, array('threadId', 'folderId')) || !is_scalar($v) || $v === '') continue;
            $ctxParts[] = "{$k}={$v}";
            break; // masterKey на детайл или първи параметър е достатъчен за ориентация
        }
        $className = is_object($mvc) ? ($mvc->className ?? get_class($mvc)) : (string) $mvc;

        return "simulateForm/{$kind} {$className}" . (countR($ctxParts) ? ' ' . implode(' ', $ctxParts) : '');
    }


    /**
     * СПОДЕЛЕНО ЯДРО за симулиране на edit-форма (документ ИЛИ детайл) с коректна
     * refresh-каскада. Изнесено от simulateDocForm, за да се преизползва от
     * детайлите без да се дублира трудно изпипаната refresh-логика.
     *
     * Получава какво да инжектира като КОНТЕКСТ (thread/folder за документ;
     * masterKey за детайл) и оставя самото решение за refresh pass да е общо.
     *
     * @param core_Manager  $mvc
     * @param array         $contextInject  Request-стойности за контекста
     * @param array         $params         подадени стойности (вкл. silent дискриминатор)
     * @param array         $modesToPush    Mode флагове
     * @param callable|null $prepareCb      по подразбиране -> $mvc->prepareEditForm($data)
     * @param array         $preservedText  приложени textEdits, които не се нормализират повторно
     *
     * @return array ['form' => core_Form] | ['error' => ..., 'reason' => ...]
     */
    protected static function simulateManagedForm($mvc, $contextInject, $params, $modesToPush, $prepareCb = null, $preservedText = array())
    {
        $params = self::normalizePeriodParams($mvc, $params);
        $params = self::resolveKeyTitleParams($mvc, $params);
        $contextInject = (array) $contextInject;

        // Документната/детайлната подготовка минава през стандартния prepareEditForm,
        // който фира on_Before/AfterPrepareEditForm на класа и плъгините.
        if ($prepareCb === null) {
            $prepareCb = function ($mvc, $data) {
                $mvc->prepareEditForm($data);
            };
        }

        // Контекстът има приоритет пред едноименен подаден параметър.
        $injectVars = $contextInject + $params;

        // Решаваме дали изобщо да правим refresh pass.
        //
        // ВАЖНО: refresh pass (Cmd=refresh) кара cond_plg_DefaultValues да НЕ
        // презарежда контекстните дефолти (виж prepareDefaultValues:
        // if($form->cmd=='refresh' && dontReloadDefaultsOnRefresh) continue).
        // Затова НЕ бива да минаваме в refresh само защото има подадени params -
        // иначе подаването на едно най-обикновено поле (напр. valior) убива
        // дефолтите на всички останали (валута, условие на доставка и т.н.).
        //
        // Refresh има смисъл само когато поне едно ПОДАДЕНО поле е реален
        // refreshesSchema тригер (removeAndRefreshForm/refreshForm) - тогава
        // формата трябва да се преподготви, за да се появят/изчистят зависимите
        // полета. За целта първо подготвяме формата в initial режим, четем кои
        // полета са тригери, и ако сред тях има подадено - правим refresh pass.

        if (!countR($params)) {
            // Няма подадени стойности -> чист initial pass (всички дефолти живи)
            return self::simulateForm($mvc, $injectVars, false, $prepareCb, $modesToPush);
        }

        // 1) Initial pass, за да видим кои полета са refresh-тригери
        $initial = self::simulateForm($mvc, $injectVars, false, $prepareCb, $modesToPush);
        if (isset($initial['error'])) {
            return $initial;
        }

        // Полета като 'contragent' на справките идват от ЕМБЕДНАТ frame2 driver
        // и се появяват едва в $initial['form']->fields - $mvc->getFieldType()
        // не ги вижда изобщо преди тази точка. Пре-нормализираме params спрямо
        // готовата форма; ако нещо се промени, повтаряме initial pass, за да не
        // изтекат грешните (напр. "|0|") стойности по-нататък в схемата/refresh-а.
        $normalizedParams = self::normalizeKeylistParams($mvc, $params, $initial['form'], $preservedText);
        if ($normalizedParams !== $params) {
            $params = $normalizedParams;
            $injectVars = $contextInject + $params;
            $initial = self::simulateForm($mvc, $injectVars, false, $prepareCb, $modesToPush);
            if (isset($initial['error'])) {
                return $initial;
            }
        }

        $triggerFields = self::collectRefreshTriggerFields($initial['form']);

        // 2) Има ли подадено поле, което е тригер?
        $providedTrigger = false;
        foreach (array_keys($params) as $pName) {
            if (isset($triggerFields[$pName])) {
                $providedTrigger = true;
                break;
            }
        }

        // Няма подаден тригер -> initial формата вече е коректна (с дефолти +
        // наложените подадени стойности). Връщаме нея, без да губим дефолтите.
        if (!$providedTrigger) {
            return $initial;
        }

        // 3) Подаден е тригер -> правим истински refresh pass, за да се
        //    преподготвят зависимите полета.
        //
        // ВАЖНО: при refresh cond_plg_DefaultValues НЕ презарежда дефолтите. Това
        // е правилно за полетата, които потребителят е сменил - но реалната
        // форма при refresh праща ОБРАТНО всички текущи стойности (вкл. дефолтите,
        // които вече са видими). Ако пратим само подадените params, refresh-
        // полетата, които ИИ не е препредал (напр. валута, условие на доставка),
        // ще отидат празни и дефолтите им ще се загубят. Затова правим "снимка"
        // на стойностите от initial формата (вкл. материализираните дефолти) и я
        // препредаваме заедно с подадените params (params отгоре).
        $snapshot = self::collectFormValuesForResubmit($initial['form']);

        // Полетата от removeAndRefreshForm на подадения trigger се държат като
        // изчистени от формата, освен ако AI не ги е подал изрично в params.
        $clearedByProvidedTriggers = self::collectClearedFieldsForProvidedTriggers($initial['form'], $params);
        foreach ($clearedByProvidedTriggers as $clearName => $dummy) {
            if (!array_key_exists($clearName, $params)) {
                unset($snapshot[$clearName]);
            }
        }

        $refreshInject = $contextInject;
        $refreshInject += $snapshot;        // дефолтите от initial формата
        foreach ($params as $pName => $pVal) {
            $refreshInject[$pName] = $pVal; // подадените стойности - отгоре
        }

        $refreshed = self::simulateForm($mvc, $refreshInject, true, $prepareCb, $modesToPush);
        $refreshed['createDefaults'] = $initial['createDefaults'] ?? null;

        return $refreshed;
    }


    /**
     * Симулира edit-формата на ДОКУМЕНТ (тънка обвивка над simulateManagedForm).
     *
     * Поведението е идентично с предишната самостоятелна реализация - само
     * refresh-логиката е изнесена в общото ядро. Мастър схемата
     * (buildDocCreateSchema) минава през абсолютно същия път.
     *
     * @param core_Master $mvc
     * @param stdClass    $ctx     резултат от getRecFromContext (thread/folder)
     * @param array       $params
     * @param array       $preservedText приложени textEdits при редакция; пазят оригиналните части на текста
     *
     * @return array ['form' => core_Form] | ['error' => ..., 'reason' => ...]
     */
    public static function simulateDocForm($mvc, $ctx, $params = array(), $preservedText = array())
    {
        // Схемата е AI-tool вход: плъгините могат да изключат UI-only поведение по този Mode.
        $modesToPush = array(self::AI_TOOL_DOC_FORM_MODE => true);

        // Редакция: prepareEditForm зарежда записа по id; нишка, папка и
        // originId идват от него, а не от Request.
        if (!empty($ctx->recId)) {
            $prepareCb = function ($mvc, $data) use ($ctx, $preservedText) {
                self::prepareDocForm($mvc, $ctx, $data);
                if (is_object($data->form ?? null)) {
                    self::prepareTextEditInputs($data->form, $preservedText);
                }
            };

            return self::simulateManagedForm($mvc, array('id' => $ctx->recId), $params, $modesToPush, $prepareCb, $preservedText);
        }

        // Нов ред на детайл: контекстът е ключът към мастъра, а не нишка и папка
        if (!empty($ctx->inject)) {

            return self::simulateManagedForm($mvc, array('id' => '') + (array) $ctx->inject, $params, $modesToPush);
        }

        // Документен контекст -> инжектираме thread/folder.
        //
        // ВАЖНО: '' (не null) когато липсва. simulateForm() пропуска Request::push()
        // за null стойности (за да не бута празни AI params върху формата), но
        // thread/folder КОНТЕКСТЪТ трябва винаги изрично да презапише амбиентния
        // Request - иначе истинската HTTP заявка, в която работи агентът (напр.
        // страница за коментар по конкретна нишка), може вече да носи чужд
        // threadId/folderId, който да изтече в симулацията вместо резолвнатия тук
        // контекст (виж buildDocCreateSchema() - водеше до грешен canAddToThread()).
        // Празно id: при създаване params не може да отвори съществуващ запис.
        $contextInject = array('id' => '') + ($ctx->sourceParams ?? array()) + array(
            'threadId' => $ctx->threadId ?? '',
            'folderId' => $ctx->folderId ?? '',
        );

        // originId е silent поле на всички документи: ако изтече от амбиентната
        // заявка (коментар/отговор към документ), doc_DocumentPlg ще сложи
        // документа в нишката на този origin вместо в подадения контекст.
        // Неутрализираме го, освен когато AI изрично го подава в params.
        if (!array_key_exists('originId', $contextInject) && !array_key_exists('originId', (array) $params)) {
            $contextInject['originId'] = '';
        }

        return self::simulateManagedForm($mvc, $contextInject, $params, $modesToPush);
    }


    /**
     * Връща имената на полетата във формата, които при промяна преподготвят
     * формата (refreshesSchema тригери: removeAndRefreshForm / refreshForm).
     *
     * @param core_Form $form
     *
     * @return array [fieldName => true]
     */
    protected static function collectRefreshTriggerFields($form)
    {
        $triggers = array();

        if (!is_object($form) || empty($form->fields)) {
            return $triggers;
        }

        foreach ($form->fields as $name => $field) {
            if (!empty($field->removeAndRefreshForm) || !empty($field->refreshForm)) {
                $triggers[$name] = true;
            }
        }

        return $triggers;
    }


    /**
     * Парсва списък от полета за изчистване/refresh.
     * Във формите често идва като "a|b|c", а arr::make() би го върнал като
     * един елемент. За AI схемата и resubmit-а ни трябват отделните имена.
     *
     * @param string|array $list
     *
     * @return array
     */
    protected static function parseRefreshFieldList($list)
    {
        $res = array();

        if (is_array($list)) {
            $items = $list;
        } else {
            $items = preg_split('/[|,]+/', trim((string) $list, '|,'));
        }

        foreach ((array) $items as $item) {
            $item = trim((string) $item);
            if (strlen($item)) {
                $res[$item] = $item;
            }
        }

        return array_values($res);
    }


    /**
     * Връща полетата, които подадените refresh-тригери трябва да изчистят.
     * Ако AI е подал самото изчиствано поле в params, неговата стойност се пази.
     *
     * @param core_Form $form
     * @param array     $params
     *
     * @return array [fieldName => true]
     */
    protected static function collectClearedFieldsForProvidedTriggers($form, $params)
    {
        $cleared = array();
        $params = (array) $params;

        if (!is_object($form) || empty($form->fields)) {
            return $cleared;
        }

        foreach ($params as $pName => $dummy) {
            $field = $form->fields[$pName] ?? null;
            if (!is_object($field) || empty($field->removeAndRefreshForm)) {
                continue;
            }

            foreach (self::parseRefreshFieldList($field->removeAndRefreshForm) as $clearName) {
                $cleared[$clearName] = true;
            }
        }

        return $cleared;
    }


    /**
     * Построява схемата на видимите полета.
     *
     * @param core_Manager $mvc
     * @param core_Form    $form
     * @param string       $type           за токена
     * @param string       $contextHandle  за токена
     * @param array        $params         за токена/произход на стойности
     *
     * @return array ['order' => [...], 'fields' => [...]]
     */
    protected static function buildFieldsSchema($mvc, $form, $type, $contextHandle, $params = array(), $lateDefaults = array())
    {
        $fields = array();
        $order = array();

        $visible = self::getFormInputFields($form);

        foreach ($visible as $name => $field) {
            // Последното поле в лога е това, чиито опции висят
            self::trace($mvc, "schema field {$name}");

            // hideIfOne с една опция -> формата не го рендира
            if (!empty($field->hideIfOne)) {
                $opts = self::extractFieldOptions($field, true);
                if (is_array($opts) && countR($opts) <= 1) {
                    continue;
                }
            }

            $fields[$name] = self::describeField($mvc, $form, $name, $field, $type, $contextHandle, $params, $lateDefaults);
            $order[] = $name;
        }

        return array('order' => $order, 'fields' => $fields);
    }


    protected static function getFormInputFields($form)
    {
        if (!empty($form->showFields)) {
            return $form->selectFields("#input != 'hidden' && #input != 'none'", $form->showFields);
        }

        return $form->selectFields("#input == 'input' || (#kind == 'FLD' && #input != 'none' && #input != 'hidden')");
    }


    /**
     * Полетата, които записът е променил. Поле само на формата (напр. „Условия“ на фактурата)
     * няма стойност в записа: моделът го пише в свои колони, затова тогава се сравняват и те
     *
     * @param core_Mvc  $mvc
     * @param core_Form $form
     * @param stdClass  $before
     * @param stdClass  $after
     * @param array     $skip   входни полета, които не се сравняват
     *
     * @return array
     */
    protected static function getChangedFields($mvc, $form, $before, $after, $skip = array())
    {
        $before = is_object($before) ? $before : new stdClass();
        $after = is_object($after) ? $after : new stdClass();
        $inputs = self::getFormInputFields($form);
        $names = array_diff(array_keys($inputs), $skip);

        $formOnly = false;
        foreach ($names as $name) {
            $formOnly = $formOnly || (!property_exists($before, $name) && !property_exists($after, $name));
        }
        if ($formOnly) {
            foreach (array_keys($mvc->selectFields("#kind == 'FLD'")) as $column) {
                if (!isset($inputs[$column]) && !in_array($column, self::AUTO_SAVED_FIELDS, true)) {
                    $names[] = $column;
                }
            }
        }

        $changed = array();
        foreach ($names as $name) {
            $type = $mvc->fields[$name]->type ?? $inputs[$name]->type ?? null;
            if (self::valuesDiffer($before->{$name} ?? null, $after->{$name} ?? null, $type)) {
                $changed[] = $name;
            }
        }

        return $changed;
    }


    /**
     * Дали стойността е сменена; шумът в последните знаци на число от повторно изчисление не е промяна
     *
     * @param mixed $old
     * @param mixed $new
     * @param core_Type|null $type
     *
     * @return bool
     */
    protected static function valuesDiffer($old, $new, $type)
    {
        if (is_numeric($old) && is_numeric($new)) {
            if ($type instanceof type_Double && !($type instanceof type_Decimal)) {
                // Отчитаме точността на double, но пазим разлики дори до една милионна.
                $roundoff = PHP_FLOAT_EPSILON * max(abs($old), abs($new));
                return abs($old - $new) > max(1e-9, min($roundoff, 1e-7));
            }

            return (string) $old !== (string) $new;
        }

        return serialize($old) !== serialize($new);
    }


    /**
     * Reuse the current schema's input policy; silent fields remain lifecycle parameters.
     */
    protected static function collectNonWritableProvidedParams($form, $params, $mvc = null)
    {
        $errors = array();
        if (!is_object($form) || empty($form->fields) || !countR($params)) return $errors;

        $visible = self::getFormInputFields($form);
        foreach ((array) $params as $name => $value) {
            $field = $form->fields[$name] ?? null;
            if ($value === null || !is_object($field)) continue;

            $fieldType = $field->type ?? null;
            $readOnly = (is_object($fieldType) && !empty($fieldType->params['isReadOnly']))
                || in_array($field->input ?? null, array('readonly', 'disabled'), true);
            // Variant/context parameters need not be rendered fields; existing handlers validate them.
            // A silent field the form made read-only (e.g. a delivery term fixed by the rows) is not one.
            if (!empty($field->silent) && !$readOnly) continue;
            if (isset($visible[$name]) && !$readOnly) continue;
            if ($readOnly && isset($form->rec) && property_exists($form->rec, $name)) {
                $current = self::fieldValueToRequestValue($field, $form->rec->{$name});
                $provided = self::normalizeKeylistParams($mvc, array($name => $value), $form);
                if (($provided[$name] ?? null) == $current) continue;
                if ($fieldType instanceof type_Time && is_scalar($value) && is_numeric($form->rec->{$name})) {
                    $seconds = (clone $fieldType)->fromVerbal($value);
                    if (is_numeric($seconds) && $seconds == $form->rec->{$name}) continue;
                }
                if (($fieldType instanceof cat_type_Uom) && is_array($provided[$name] ?? null)) {
                    $base = (clone $fieldType)->fromVerbal($provided[$name]);
                    if ($base !== false && abs((float) $base - (float) $form->rec->{$name}) < 1e-9) continue;
                }
            }

            $errors[$name] = array(
                'code' => 'not_writable',
                'message' => "Field '{$name}' is not editable in the current form. Remove it from params; use only editable fields from the current schema.",
            );
        }

        return $errors;
    }


    /**
     * Описва едно поле от формата.
     */
    protected static function describeField($mvc, $form, $name, $field, $type, $contextHandle, $params, $lateDefaults = array())
    {
        $fType = $field->type;
        $rec   = $form->rec;

        $value = $rec->{$name} ?? null;
        if (!array_key_exists($name, (array) $params) && $value !== null && $value !== '') {
            $sent = self::browserChoiceValue($field, $value);
            $value = ($sent === '') ? null : $sent;
        }
        $lateDefaultApplied = false;
        if (self::shouldApplyLateDefault($name, $value, $params, $lateDefaults)) {
            $value = $lateDefaults[$name];
            $lateDefaultApplied = true;
        }

        $isReadOnly = !empty($fType->params['isReadOnly'])
            || ($field->input ?? null) === 'disabled'
            || ($field->input ?? null) === 'readonly';

        // Началният пас (без Cmd) не въвежда нетихите полета: показва се подаденото, а не подразбиращото се
        $providedUser = self::isSingleUserType($fType) && array_key_exists($name, (array) $params);
        if ($providedUser && !$isReadOnly && !empty($fType->params['allowEmpty']) && self::isSchemaEmptyValue($params[$name])) {
            $value = null;
        } elseif (!$isReadOnly && empty($field->silent) && empty($form->cmd) && !$lateDefaultApplied
            && is_scalar($params[$name] ?? null) && (string) $params[$name] !== ''
            && self::isRequestValueInternal($fType)) {
            $value = $params[$name];
        }

        // Селект без празна опция от интерфейса не може да се изпрати празен
        $mandatory = self::isMandatoryField($field) || self::getImplicitChoiceDefault($field) !== null;

        $refreshes = false;
        $clearsFields = array();
        if (!$isReadOnly) {
            if (!empty($field->removeAndRefreshForm)) {
                $refreshes = true;
                $clearsFields = self::parseRefreshFieldList($field->removeAndRefreshForm);
            } elseif (!empty($field->refreshForm)) {
                $refreshes = true;
            }
        }

        $schema = array(
            'caption'     => self::schemaCaption($field->caption),
            'type'        => self::normalizeType($fType),
            'mandatory'   => $mandatory,
            'readOnly'    => $isReadOnly,
            'value'       => self::schemaScalarize($value),
            'valueVerbal' => $providedUser ? null : self::schemaSafeVerbal($fType, $value),
            'isProvided'  => array_key_exists($name, (array) $params),
            'valueSource' => $lateDefaultApplied ? 'lateDefault' : self::schemaValueSource($name, $value, $params),
        );

        if ($lateDefaultApplied) {
            $schema['lateDefault'] = true;
        }

        if ($fType instanceof type_Date) {
            $schema['format'] = $fType instanceof type_Datetime ? 'YYYY-MM-DD HH:MM:SS' : 'YYYY-MM-DD';
        }

        // type_Time пази секунди, но число на входа е в мерната единица на полето (напр. дни)
        if ($fType instanceof type_Time) {
            $uom = $fType->params['uom'] ?? null;
            $uom = $uom ? $uom : 'seconds';
            // Моделът връщаше стойността в секунди и тя ставаше дни
            $schema['valueFormat'] = ($uom == 'seconds')
                ? 'A number of seconds, or a duration in words such as "5 weeks". valueVerbal shows it readably.'
                : "A number of {$uom} (e.g. 35), or a duration in words such as \"5 weeks\". Never send seconds: value is stored in seconds, but a number you send is read as {$uom}; valueVerbal shows it readably.";
        }

        // Нормата е число с мярка за време; разрешените мерки са от настройките на производството
        if ($fType instanceof planning_type_ProductionRate) {
            $schema['valueFormat'] = 'A number with a rate unit: {"cL": 8, "cR": "minPer1"} = 8 minutes per unit; a plain number is seconds per unit (secsPer1); value as shown ("480|minPer1", seconds|unit) is accepted too. Units enabled in this system: '
                . self::describeProductionRateUnits($fType, $value)
                . '. Additional units are enabled by an administrator in the production settings, option "Допълнителни разрешени производствени норми освен \"Секунди за (мярка)\"".';
        }

        // Скритата опция "Автоматично" генерира следващия свободен EAN от диапазона в настройките
        if (($fType instanceof gs1_TypeEan) && isset($fType->suggestions[gs1_TypeEan::AUTO_GENERETE_STRING])) {
            $schema['valueFormat'] = 'An EAN code, or "' . gs1_TypeEan::AUTO_GENERETE_STRING . '" to generate the next free EAN-13 from the configured range.';
        }

        // Publish the prepared type's bounds, including conditional changes from form hooks.
        // core_Type treats lowercase min/max as inclusive and uppercase Min/Max as exclusive.
        if (in_array($schema['type'], array('int', 'double', 'percent'), true)) {
            foreach (array('min' => 'minimum', 'max' => 'maximum', 'Min' => 'exclusiveMinimum', 'Max' => 'exclusiveMaximum') as $param => $key) {
                $bound = $fType->params[$param] ?? null;
                if (is_numeric($bound) && is_finite((float) $bound)) {
                    // Percent inputs use percentage points; their stored bounds use fractions.
                    $schema[$key] = ($bound + 0) * ($fType instanceof type_Percent ? 100 : 1);
                }
            }
        }

        if (!empty($field->placeholder)) {
            $schema['placeholder'] = tr($field->placeholder);
        }
        // При избор от списък без примерна стойност плейсхолдърът казва какво значи празното поле
        if (isset($schema['placeholder']) && $schema['valueSource'] === 'empty' && !$mandatory && !$isReadOnly) {
            if (mb_substr($schema['placeholder'], 0, 1) === '≈') {
                $schema['emptyMeans'] = 'the same as: ' . trim(mb_substr($schema['placeholder'], 1));
            } elseif ($fType instanceof type_Enum) {
                $schema['emptyMeans'] = $schema['placeholder'];
            }
            if (isset($schema['emptyMeans'])) unset($schema['placeholder']);
        }
        if (!empty($field->hint)) {
            $schema['hint'] = tr($field->hint);
        }
        if (!empty($field->unit)) {
            $schema['unit'] = tr($field->unit);
        }

        // Записът е в основната мярка (метри, килограми), а входът - в мярката до полето
        $unitRec = ($fType instanceof cat_type_Uom) ? self::uomInputUnit($fType) : null;
        if (is_object($unitRec)) {
            $units = array_values(array_filter(cat_UoM::getSameTypeMeasures($unitRec->id, true, false)));
            $schema['type'] = 'measure';
            $schema['unit'] = $unitRec->shortName;
            if (is_numeric($value)) {
                $schema['value'] = round(cat_UoM::convertFromBaseUnit($value, $unitRec->id), 6);
            }
            $schema['valueFormat'] = "A number in {$unitRec->shortName}, or with a unit of the same kind (" . implode(', ', $units) . "), e.g. \"32 {$unitRec->shortName}\".";
        }

        if ($fType instanceof type_Percent) {
            if (is_numeric($value)) {
                $schema['value'] = self::fieldValueToRequestValue($field, $value);
            }
            $schema['unit'] = '%';
            $schema['valueFormat'] = 'Percent input, values and limits: 15 = 15%, 0.15 = 0.15%.';
        }

        if ($refreshes) {
            $schema['refreshesSchema'] = true;
            if (countR($clearsFields)) {
                $schema['clearsFields'] = $clearsFields;
            }
        }

        // ---- Тип-специфични добавки ----

        // Композитна таблица
        if ($fType instanceof type_Table) {
            $schema['valueFormat'] = 'Provide an array of rows, each an object keyed by column (e.g. [{"col1":"a","col2":"5"}]); [] for no rows.';
            try {
                $schema['value'] = ($value === null || $value === '') ? array() : array_values(array_map(function ($row) {
                    return (array) $row;
                }, type_Table::toArray($value)));
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // Остава суровата стойност
            }
            $schema['columns'] = self::describeTableColumns($fType);
            if (!empty($fType->params['maxRows'])) {
                $schema['maxRows'] = $fType->params['maxRows'];
            }
            return $schema;
        }

        // Файлове - хендъли вместо опции (fileman_type_Files е keylist към всички файлове)
        if ($fileKind = self::fileFieldKind($field)) {
            self::describeFileField($schema, $field, $fileKind, $value, $params[$name] ?? null);

            return $schema;
        }

        // Референтни типове
        $isRef = ($fType instanceof type_Key) || ($fType instanceof type_Key2) || ($fType instanceof type_Keylist);
        if ($isRef) {
            $refMvc = $fType->params['mvc'] ?? null;
            if ($refMvc) {
                $schema['refClass'] = $refMvc;
            }
            $schema['multiple'] = self::isMultipleOptionField($field);
            if ($fType instanceof type_Users) {
                $schema['value'] = self::usersOptionKey($field, $value);
            }

            self::attachReferenceOptions($schema, $field, $name, $type, $contextHandle, $params);

            if (!empty($fType->params['allowEmpty'])) {
                $schema['allowEmpty'] = true;
            }

            // Плейсхолдър, съвпадащ с избираема опция, е стойността при празно поле (напр. политиката на клиента)
            if (isset($schema['placeholder']) && $schema['valueSource'] == 'empty'
                && in_array($schema['placeholder'], self::flattenOptions($field->options ?? null), true)) {
                $schema['emptyMeans'] = $schema['placeholder'];
                unset($schema['placeholder']);
            }
            self::annotateProvidedOptionValidity($schema, $field, $params[$name] ?? null);
            // Името на подаден потребител се показва само след проверка на избора.
            if ($providedUser && !empty($schema['valueIsValid'])) {
                $schema['valueVerbal'] = self::schemaSafeVerbal($fType, $value);
            }
            return $schema;
        }

        // Enum/Set - винаги малък набор, връщаме inline
        if (($fType instanceof type_Enum) || ($fType instanceof type_Set)) {
            if ($fType instanceof type_Set) {
                $schema['multiple'] = true;
                $schema['valueFormat'] = 'Provide comma-separated option keys (e.g. "sales,articles"), or a single option key.';
            }
            $options = self::extractFieldOptions($field);
            if (is_array($options) && countR($options)) {
                $schema['options'] = self::flattenOptions($options);
            }
            if (!empty($fType->params['allowEmpty'])) {
                $schema['allowEmpty'] = true;
            }
            self::annotateProvidedOptionValidity($schema, $field, $params[$name] ?? null);
            return $schema;
        }

        // Общ случай: поле от произволен тип (int/varchar/...) с опции, зададени
        // чрез setOptions() във формата. core_FieldSet::setOptions ги слага в
        // $field->options. Ако още нямаме опции в схемата - добавяме ги.
        if (empty($schema['options']) && !empty($field->options) && is_array($field->options ?? null)) {
            $count = 0;
            $flat = self::flattenOptions($field->options, self::MAX_INLINE_OPTIONS, $count);
            if ($count) {
                if ($count <= self::MAX_INLINE_OPTIONS) {
                    $schema['options'] = $flat;
                } else {
                    // Рядко за не-reference поле, но за всеки случай - sample + токен
                    $schema['optionsSample'] = array_slice($flat, 0, self::MAX_INLINE_OPTIONS, true);
                    $schema['optionsCount'] = $count;
                    $token = self::makeFieldToken($type, $contextHandle, $name, $params);
                    self::attachOptionsSearchInfo($schema, $token);
                }
            }
        }

        self::annotateProvidedOptionValidity($schema, $field, $params[$name] ?? null);

        return $schema;
    }


    /**
     * Прикача машинно-четима информация как да се търсят още опции за поле.
     *
     * optionsSearchTool е името на командата, а optionsToken е токенът,
     * който трябва да се подаде като параметър token.
     *
     * @param array  &$schema
     * @param string  $token
     *
     * @return void
     */
    protected static function attachOptionsSearchInfo(&$schema, $token)
    {
        $schema['optionsToken'] = $token;
        $schema['optionsSearchTool'] = aida_Commands::name('documents.findFieldOptions');
        $schema['optionsSearchLimit'] = self::FIELD_OPTIONS_DEFAULT_LIMIT;
    }


    /**
     * Прикача опции към референтно поле: inline ако са <= MAX_INLINE_OPTIONS,
     * иначе sample + токен за търсене (searchFieldOptions).
     */
    protected static function attachReferenceOptions(&$schema, $field, $name, $type, $contextHandle, $params)
    {
        $fType = $field->type;

        // 0) type_UserList - специално третиране. Опциите са групирани (екипи ->
        //    членове) с композитни ключове roleId_userId, а един потребител се
        //    повтаря в няколко екипа. За ИИ преобразуваме в дърво от екипи с чисти
        //    userId => ник (fromVerbal_ усвоява голи user id-та обратно), плюс
        //    токен за търсене по име. Така ИИ вижда групите (за "сподели със
        //    счетоводството") и може да търси конкретно име.
        if ($fType instanceof type_UserList) {
            self::attachUserListOptions($schema, $field, $name, $type, $contextHandle, $params);
            $schema['valueFormat'] = 'Provide an array of user ids (e.g. [42, 51]).';
            if (!empty($fType->params['allowEmpty'])) {
                $schema['allowEmpty'] = true;
            }
            return;
        }

        // type_User има ред екип_потребител за всеки екип, а записът приема само id на потребителя
        if (self::isSingleUserType($fType)) {
            $users = self::getFullOptionsForValidation($field);
            $count = countR($users);
            if ($count <= self::MAX_INLINE_OPTIONS) {
                $schema['options'] = $users;
            } else {
                $schema['optionsSample'] = array_slice($users, 0, self::MAX_INLINE_OPTIONS, true);
                $schema['optionsCount'] = $count;
                self::attachOptionsSearchInfo($schema, self::makeFieldToken($type, $contextHandle, $name, $params));
            }

            return;
        }

        // 0.1) type_Keylist/type_Keylist2 (multiref, но не type_UserList) - подаден
        //      JSON списък от id-та (напр. ["41","57"]) се пренормализира от
        //      normalizeKeylistParams() в id-индексиран масив, преди да стигне до
        //      формата - вижте коментара там за защо не бива да е string.
        if ($fType instanceof type_Users) {
            $schema['valueFormat'] = 'Provide one exact option key (a string), selecting a user, team or All. Do not provide an array of user ids. Only the returned options are allowed.';
        } elseif ($fType instanceof type_Keylist) {
            $schema['valueFormat'] = 'Provide an array of ids (e.g. [41] for a single value, [41, 57] for multiple).';
        }
        if (($fType->params['mvc'] ?? null) === 'doc_Folders') {
            $schema['valueFormat'] = ($schema['valueFormat'] ?? 'Provide one id.')
                . ' Use doc_Folders folder ids (the numeric part of #F...), not crm_Companies or crm_Persons record ids. Only ids from the current field options are allowed.';
        }

        // 1) Опции, сетнати директно на полето във формата (setOptions/setSuggestions)
        //    имат приоритет - това е реалното, което потребителят вижда.
        //    Изключение: reference класове, филтрирани през Mode::*_selectIds /
        //    *_notSelectIds. Там $field->options може вече да е материализиран
        //    преди prepareEditTitle() да е бутнал Mode флаговете и трябва да се
        //    извади наново през makeArray4Select().
        $ignoreFieldOptions = self::shouldRefreshOptionsForModeFilteredRef($fType);
        $formOptions = null;
        if (!$ignoreFieldOptions && !empty($field->options) && is_array($field->options ?? null)) {
            $formOptions = $field->options;
        }

        // type_Key2 е lazy - не материализираме всичко, взимаме sample през getOptions()
        if (($fType instanceof type_Key2) && $formOptions === null) {
            $sample = array();
            try {
                $sample = $fType->getOptions(self::MAX_INLINE_OPTIONS);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                $sample = array();
            }
            $sampleFlat = self::flattenOptions($sample);

            // Винаги даваме токен за key2 - има потенциално много опции зад ajax
            $token = self::makeFieldToken($type, $contextHandle, $name, $params);
            $schema['optionsSample'] = $sampleFlat;
            self::attachOptionsSearchInfo($schema, $token);
            return;
        }

        // Голям модел - последните записи и търсене със заявка, без цялата таблица
        if ($formOptions === null && self::isLargeReferenceField($field)) {
            $schema['optionsSample'] = self::queryReferenceOptions($field, '', self::MAX_INLINE_OPTIONS);
            self::attachOptionsSearchInfo($schema, self::makeFieldToken($type, $contextHandle, $name, $params));

            return;
        }

        // Класически key/keylist (или key2 с вече сетнати опции на полето)
        $options = ($formOptions !== null) ? $formOptions : self::extractFieldOptions($field, false, $ignoreFieldOptions);

        if (!is_array($options)) {
            // Не можахме да извлечем - даваме само токен за всеки случай
            $token = self::makeFieldToken($type, $contextHandle, $name, $params);
            self::attachOptionsSearchInfo($schema, $token);
            return;
        }

        $count = 0;
        $flat = self::flattenOptions($options, self::MAX_INLINE_OPTIONS, $count);

        if ($count <= self::MAX_INLINE_OPTIONS) {
            $schema['options'] = $flat;
            return;
        }

        // Над прага - sample + токен
        $sample = array_slice($flat, 0, self::MAX_INLINE_OPTIONS, true);
        $token = self::makeFieldToken($type, $contextHandle, $name, $params);

        $schema['optionsSample'] = $sample;
        $schema['optionsCount'] = $count;
        self::attachOptionsSearchInfo($schema, $token);
    }


    /**
     * Прикача към схемата групираната структура на type_UserList:
     * дърво { teams: [ {team, members: {userId: ник}} ], ... } + токен за търсене.
     * Членовете са с ЧИСТИ user id (не композитните roleId_userId ключове),
     * защото type_UserList::fromVerbal_ усвоява масив от голи user id.
     *
     * @param array  &$schema
     * @param object  $field
     * @param string  $name
     * @param string  $type
     * @param string  $contextHandle
     * @param array   $params
     */
    protected static function attachUserListOptions(&$schema, $field, $name, $type, $contextHandle, $params)
    {
        $fType = $field->type;

        // Опитваме да напълним suggestions (type_UserList ги пълни лениво в
        // prepareSuggestions, иначе getSuggestions връща празно).
        $suggestions = array();
        try {
            if (method_exists($fType, 'prepareSuggestions')) {
                $fType->prepareSuggestions();
            }
            $suggestions = $fType->suggestions ?? array();
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $suggestions = $fType->suggestions ?? array();
        }

        // Токен за търсене по име - винаги полезен за userlist
        $token = self::makeFieldToken($type, $contextHandle, $name, $params);
        self::attachOptionsSearchInfo($schema, $token);

        if (!is_array($suggestions) || !countR($suggestions)) {
            return;
        }

        // Обхождаме групираните suggestions: group-обект (->group=true) открива нов
        // екип; следващите скаларни редове са негови членове до следващата група.
        $teams = array();
        $allUsers = array();
        $currentTeam = null;
        $currentMembers = array();

        $flush = function () use (&$teams, &$currentTeam, &$currentMembers) {
            if ($currentTeam !== null && countR($currentMembers)) {
                $teams[] = array('team' => $currentTeam, 'members' => $currentMembers);
            }
            $currentMembers = array();
        };

        foreach ($suggestions as $key => $val) {
            if (is_object($val) && !empty($val->group)) {
                // нова група
                $flush();
                $currentTeam = strip_tags((string) tr($val->title ?? ''));
                continue;
            }

            // член: ключът е roleId_userId (или просто userId) -> взимаме userId
            $userId = self::userIdFromKey($key);
            if (!$userId) {
                continue;
            }
            $nick = is_object($val) ? ($val->title ?? '') : $val;
            $nick = strip_tags((string) $nick);
            if (!strlen($nick)) {
                continue;
            }

            $currentMembers[$userId] = $nick;
            $allUsers[$userId] = $nick;
        }
        $flush();

        $schema['userCount'] = countR($allUsers);

        // Bound member entries too: the same user may occur in many large teams.
        $memberCount = 0;
        foreach ($teams as $team) {
            $memberCount += count($team['members']);
        }
        if (countR($teams) > self::MAX_USERLIST_GROUPS || $memberCount > self::MAX_INLINE_OPTIONS) {
            $sample = array_slice($teams, 0, self::MAX_USERLIST_GROUPS);
            $remaining = self::MAX_INLINE_OPTIONS;
            foreach ($sample as &$team) {
                $team['membersCount'] = count($team['members']);
                $team['members'] = array_slice($team['members'], 0, $remaining, true);
                $remaining -= count($team['members']);
            }
            unset($team);
            $schema['teamsSample'] = $sample;
            $schema['teamsCount'] = countR($teams);
            $schema['info'] = 'Team members are a limited sample, not complete team membership. Search more users with optionsToken and a user or team name.';
            return;
        }

        $schema['teams'] = $teams;
    }


    /**
     * Създава непрозрачен токен и записва координатите на полето в core_Permanent
     * (core_Permanent преживява обновяване на системата, за разлика от core_Cache).
     */
    protected static function makeFieldToken($type, $contextHandle, $fieldName, $params)
    {
        // Случаен, неотгатваем токен. Не ползваме pattern на getRand, за да не
        // зависим от конкретните placeholder-символи; вместо това хешваме
        // случайност + координатите на полето.
        $token = 'aiFld_' . substr(md5(uniqid('', true) . '|' . $type . '|' . $fieldName . '|' . $contextHandle), 0, 16);

        core_Permanent::set($token, array(
            'documentType'  => $type,
            'contextHandle' => $contextHandle,
            'fieldName'     => $fieldName,
            'params'        => (array) $params,
            'current'       => aida_utility_CurrentContext::active(),
        ), self::FIELD_TOKEN_KEEP_MIN);

        return $token;
    }


    /**
     * Нормализира bgERP тип към прост стринг.
     */
    protected static function normalizeType($type)
    {
        $map = array(
            // Наследниците ПРЕДИ родителите си, защото instanceof хваща първия
            // съвпадащ в реда на масива:
            //   type_Key2     extends type_Int      -> иначе се хваща като 'int'
            //   type_UserList extends type_Keylist  -> иначе се хваща като 'multiref'
            //   type_Time     extends type_Varchar  -> иначе се хваща като 'text'
            'type_UserList' => 'userlist',
            'type_Users'    => 'reference',
            'type_Keylist'  => 'multiref',
            'type_Key2'     => 'reference',
            'type_Key'      => 'reference',
            'type_Time'     => 'time',
            'type_Int'      => 'int',
            'type_Percent'  => 'percent',
            'type_Double'   => 'double',
            'type_Richtext' => 'richtext',
            'type_Varchar'  => 'text',
            'type_Text'     => 'text',
            'type_Datetime' => 'datetime',
            'type_DateTime' => 'datetime',
            'type_Date'     => 'date',
            'type_Enum'     => 'enum',
            'type_Set'      => 'set',
            'type_Table'    => 'table',
            'type_Password' => 'password',
            'type_Blob'     => 'blob',
        );

        foreach ($map as $cls => $simple) {
            if ($type instanceof $cls) {
                return $simple;
            }
        }

        return str_replace('type_', '', get_class($type));
    }


    /**
     * Описва колоните на type_Table (getColumns/getOptions).
     */
    protected static function describeTableColumns($type)
    {
        $cols = array();
        try {
            $columns = $type->getColumns();
            $options = $type->getOptions();
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return $cols;
        }

        foreach ($columns as $field => $obj) {
            $col = array(
                // Надписите на type_Table са HTML („Тегло&#44;&nbsp;гр“), а tr() ги ескейпва още веднъж
                'caption'   => aida_utility_Text::clean(tr($obj->caption ?? $field)),
                'mandatory' => !empty($obj->mandatory),
            );
            if (isset($options[$field]) && is_array($options[$field] ?? null)) {
                $opt = $options[$field];
                if (countR($opt) > self::MAX_INLINE_OPTIONS) {
                    $col['optionsTruncated'] = true;
                    $col['optionsCount'] = countR($opt);
                } else {
                    $col['options'] = self::flattenOptions($opt);
                }
            }
            $cols[$field] = $col;
        }

        return $cols;
    }


    /**
     * Дали дадено поле трябва да приеме late default от save симулацията.
     * Прилагаме го само ако полето не е подадено от AI и initial стойността е
     * празна, за да не презапишем нормалните дефолти/избраните стойности.
     *
     * @param string $name
     * @param mixed  $currentValue
     * @param array  $params
     * @param array  $lateDefaults
     *
     * @return bool
     */
    protected static function shouldApplyLateDefault($name, $currentValue, $params, $lateDefaults)
    {
        if (array_key_exists($name, (array) $params)) {
            return false;
        }

        if (!self::isSchemaEmptyValue($currentValue)) {
            return false;
        }

        if (!array_key_exists($name, (array) $lateDefaults)) {
            return false;
        }

        return !self::isSchemaEmptyValue($lateDefaults[$name]);
    }


    /**
     * Празна стойност за целите на схемата. Не ползваме empty(), защото '0' е
     * валидна стойност за някои enum/reference полета.
     *
     * @param mixed $value
     *
     * @return bool
     */
    protected static function isSchemaEmptyValue($value)
    {
        return ($value === null || $value === '');
    }


    /**
     * Стойността от заявката съвпада ли с вътрешната стойност на типа (ключ, число, текст, дата)
     *
     * @param core_Type $type
     *
     * @return bool
     */
    protected static function isRequestValueInternal($type)
    {
        if ($type instanceof type_Percent || $type instanceof type_Keylist) {
            return false;
        }

        return $type instanceof type_Enum || $type instanceof type_Key || $type instanceof type_Key2
            || $type instanceof type_Int || $type instanceof type_Double || $type instanceof type_Varchar
            || ($type instanceof type_Date && !($type instanceof type_Datetime));
    }


    /**
     * Връща произхода на стойността на поле: 'provided' (подадена в params),
     * 'default' (дефолт от контекст/стратегия/плъгин), 'lateDefault'
     * (дефолт, появил се при save-simulation) или 'empty' (празна).
     *
     * @param string $name
     * @param mixed  $value
     * @param array  $params
     *
     * @return string
     */
    protected static function schemaValueSource($name, $value, $params)
    {
        if (array_key_exists($name, (array) $params)) {
            return 'provided';
        }
        if ($value === null || $value === '') {
            return 'empty';
        }
        return 'default';
    }


    /**
     * Прави стойността безопасна за JSON. Скаларите и NULL минават директно;
     * масивите (напр. от type_Table) се оставят както са.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    protected static function schemaScalarize($value)
    {
        if (is_scalar($value) || is_null($value)) {
            return $value;
        }
        if (is_string($value)) {
            return $value;
        }
        return $value;
    }


    /**
     * Безопасно вербализиране на стойност чрез типа - не хвърля и винаги
     * връща старата стойност на 'text' режима (pop), дори при изключение.
     *
     * @param core_Type $type
     * @param mixed     $value
     *
     * @return string|NULL
     */
    protected static function schemaSafeVerbal($type, $value)
    {
        if ($value === null || $value === '') {
            return null;
        }
        $modeStackDepth = count(Mode::$stack);
        try {
            Mode::push('text', 'plain');
            $verbal = $type->toVerbal($value);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return null;
        } finally {
            while (count(Mode::$stack) > $modeStackDepth) Mode::pop();
        }
        if ($verbal === null) {
            return null;
        }
        return str::limitLen(strip_tags((string) $verbal), 255);
    }


    /**
     * Изчиства заглавието на поле, като запазва секцията от caption-а.
     *
     * В bgERP caption може да е подаден като параметри
     * "caption=Допълнително->Валидност,...". Затова първо го нормализираме
     * с arr::make(), вместо да го парсваме ръчно. Секцията преди '->' се
     * запазва, защото е важна за AI схемата.
     *
     * @param string $caption
     *
     * @return string
     */
    protected static function schemaCleanCaption($caption)
    {
        $caption = ltrim($caption ?? '', '@');

        if (strpos($caption, '=') !== false) {
            $captionParams = arr::make($caption, true);
            if (!empty($captionParams['caption'])) {
                $caption = $captionParams['caption'];
                $caption = ltrim($caption, '@');
            }
        }

        if (strpos($caption, '->') !== false) {
            $parts = array();
            foreach (explode('->', $caption) as $part) {
                $part = trim($part);
                if (strlen($part)) {
                    $parts[] = $part;
                }
            }
            $caption = implode(' » ', $parts);
        }

        return $caption;
    }


    /**
     * Преведено заглавие за схемата. Всяка секция се превежда отделно: tr() върху
     * "Вложки||Inserts » На дъното||In the bottom" слепва двата езика в последната секция.
     *
     * @param string $caption
     *
     * @return string
     */
    protected static function schemaCaption($caption)
    {
        $parts = explode(' » ', self::schemaCleanCaption($caption));

        // tr() връща HTML: „Хостове|*&#44; |до които…“ иначе стига до модела с ентитета
        return implode(' » ', array_map(function ($part) {
            return aida_utility_Text::clean(tr($part));
        }, $parts));
    }


    /**
     * Describe the units and validation supported by the installed production rate type.
     */
    protected static function describeProductionRateUnits($type, $value)
    {
        // The older type builds its options privately and does not warn on disabled units.
        if (!method_exists($type, 'getEnabledRates')) {
            $enabled = array('secsPer1' => 'secsPer1') + type_Set::toArray(planning_Setup::get('PRODUCTION_RATE_DEFAULT_MEASURE'));
            $input = self::productionRateInput($value);
            $current = is_array($input) ? ($input['cR'] ?? null) : null;

            return implode(', ', array_keys($enabled))
                . (is_string($current) && $current !== '' && !isset($enabled[$current]) ? '. Current unit (no longer enabled): ' . $current : '');
        }

        $enabled = $type->getEnabledRates();
        $units = $disabled = array();
        foreach ($type->getRateOptions($value) as $unit => $caption) {
            $text = "{$unit} = \"" . strip_tags($caption) . '"';
            if (isset($enabled[$unit])) {
                $units[] = $text;
            } else {
                $disabled[] = $text;
            }
        }

        return implode(', ', $units)
            . ($disabled ? '. Current unit (no longer enabled): ' . implode(', ', $disabled) : '')
            . '. Saving a known but disabled unit requires confirmation';
    }


    /**
     * Норма за производство от входа на AI: JSON низ или записаният вид "секунди|мярка"
     *
     * @param mixed $value
     *
     * @return mixed
     */
    protected static function productionRateInput($value)
    {
        if (!is_string($value)) return $value;

        $text = trim($value);
        if (substr($text, 0, 1) === '{') {
            $decoded = json_decode($text, true);

            return is_array($decoded) ? $decoded : $value;
        }

        // Записаният вид е в секунди; типът очаква минути при мярка "min..."
        if (preg_match('/^([0-9]+(?:[.,][0-9]+)?)\|([A-Za-z0-9]+)$/', $text, $m)) {
            $left = (float) str_replace(',', '.', $m[1]);
            if (strpos($m[2], 'min') !== false) {
                $left /= 60;
            }

            return array('cL' => (string) $left, 'cR' => $m[2]);
        }

        return $value;
    }


    /**
     * Нормализира params стойности за multiref полета (type_Keylist/type_Keylist2,
     * но не type_UserList - за него type_UserList::fromVerbal_() вече прекодира
     * подадения списък сама).
     *
     * AI моделите не спазват стабилно точния формат от valueFormat подсказката
     * в схемата - на практика са подавани JSON масив (["41"]), гол scalar id
     * (41 или "41"), comma-separated string ("41,57") и legacy internen keylist
     * низ ("|41|"). Затова тук разпознаваме всички тези форми (extractKeylistIds())
     * и ги пресглобяваме в id-индексиран масив (array_combine($ids, $ids)), все
     * едно идва от истинска чекбокс форма с name="field[id]".
     *
     * ВАЖНО: резултатът трябва да остане МАСИВ, не string. И type_Keylist::
     * fromVerbal_(), и type_Keylist2::fromVerbal_() приемат само масив
     * (`if (!is_array($value)) return;`) - вътрешният "|id1|id2|" низ е само
     * съхраняващият формат в $rec, никога валиден вход за формата. Затова тук
     * НЕ викаме keylist::fromArray() върху резултата.
     *
     * ВАЖНО #2: полета като 'contragent' на справките (frame2_Reports) не са
     * собствени полета на $mvc - добавят се динамично от ембеднатия driver
     * (напр. sales_reports_SoldProductsRep::addFields()) едва след като формата
     * е построена през prepareEditForm(). $mvc->getFieldType() не ги вижда и
     * нормализацията щеше мълчаливо да ги пропусне. Затова, ако е подаден готов
     * $form (вече минал prepareEditForm), типът се търси първо там.
     * Полетата с описателен текст минават през normalizeText()
     * преди валидацията и записа. Точните данни и подаден отново оригинал не се променят.
     *
     * @param core_FieldSet  $mvc
     * @param array          $params
     * @param core_Form|null $form   готова форма (след prepareEditForm), ако има -
     *                               за коректно намиране на динамично добавени полета
     *
     * @return array
     */
    protected static function normalizeKeylistParams($mvc, $params, $form = null, $preservedText = array())
    {
        $params = (array) $params;
        $source = null;
        $sourceLoaded = false;

        foreach ($params as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $fType = null;
            if (is_object($form) && isset($form->fields[$name]) && is_object($form->fields[$name]->type ?? null)) {
                $fType = $form->fields[$name]->type;
            } else {
                $fType = $mvc->getFieldType($name, false);
            }

            // Артикул по хендлър (#Art123) или код - моделът ги има от документите, не id-то
            $productRef = self::resolveProductReference($fType, $value);
            if (!empty($productRef['id'])) {
                $params[$name] = (string) $productRef['id'];
                continue;
            }

            // Общ вход за създаване/редактиране, включително бързите инструменти.
            // Само описателен текст: кодове, имена, URL и селектори остават точни.
            $field = $form->fields[$name] ?? $mvc->fields[$name] ?? null;
            // Чакаме готовата форма: prepareEditForm() може да добави options
            // към varchar, който в описанието на модела изглежда като свободен текст.
            if (is_object($form) && is_string($value) && self::isProseField($field, $name)
                && !in_array($field->input ?? null, array('hidden', 'none', 'readonly', 'disabled'), true)
                && empty($field->readOnly) && empty($fType->params['isReadOnly']) && empty($fType->params['readonly'])) {
                if (array_key_exists($name, $preservedText) && $preservedText[$name] === $value) {
                    continue;
                }
                if (self::categoryParamId($field, $name)) {
                    // Native non-silent paramcat fields still contain the prepared default/clone value.
                    // Their values live outside the product record, in cat_products_Params.
                    $original = $form->rec->{$name} ?? null;
                } else {
                    if (!$sourceLoaded) {
                        $sourceId = (int) (($form->rec->id ?? null) ?: ($form->rec->clonedFromId ?? 0));
                        $source = $sourceId > 0 && is_object($mvc) && method_exists($mvc, 'fetch') ? $mvc->fetch($sourceId) : null;
                        $sourceLoaded = true;
                    }
                    $original = $source->{$name} ?? null;
                }
                if ($original !== $value) {
                    $params[$name] = static::normalizeText($value, $original);
                }
                continue;
            }

            if ($fType instanceof type_Users) {
                $field = $form->fields[$name] ?? (object) array('type' => $fType);
                $params[$name] = self::usersOptionKey($field, $value);
                continue;
            }

            // Таблица: моделите подават редове, а type_Table::fromVerbal() очаква колони
            if ($fType instanceof type_Table) {
                $params[$name] = self::tableRowsToColumns($fType, $value);
                continue;
            }

            // Един файл: хендъл и от [file=fh] таг или едноелементен масив
            if ($fType instanceof fileman_FileType) {
                $handles = self::fileHandleList($value);
                $params[$name] = countR($handles) ? $handles[0] : $value;
                continue;
            }

            if ($fType instanceof type_UserList) {
                $params[$name] = self::providedOptionValue((object) array('type' => $fType), $value);
                continue;
            }

            // Клас по име: ид-тата в core_Classes са различни за всяка инсталация
            if (($fType instanceof type_Class) && is_string($value) && !is_numeric($value)) {
                $classId = core_Classes::getId($value, true);
                if ($classId) {
                    $params[$name] = (string) $classId;
                    continue;
                }
            }

            // Нормата идва и като JSON низ, и във вида от схемата ("1200|minPer1000")
            if ($fType instanceof planning_type_ProductionRate) {
                $params[$name] = self::productionRateInput($value);
                continue;
            }

            // Голо число е в мярката, която формата показва до полето; "32 cm" се разбира от типа
            if ($fType instanceof cat_type_Uom) {
                // type_Double приема и десетична запетая; самото преобразуване остава в типа.
                $number = is_string($value) ? str_replace(',', '.', trim($value)) : $value;
                $unitRec = is_numeric($number) ? self::uomInputUnit($fType) : null;
                if (is_object($unitRec)) {
                    $params[$name] = array('lP' => (string) $value, 'rP' => $unitRec->id ?? null);
                }
                continue;
            }

            // Опциите на изборните полета често идват от формата (setOptions)
            if (!($fType instanceof type_Keylist)) {
                if (is_object($form) && isset($form->fields[$name])) {
                    $params[$name] = self::providedOptionValue($form->fields[$name], $value);
                }
                continue;
            }
            // Текстът е код, а структурираният вход запазва ID-тата до валидацията на типа.
            if ($fType instanceof planning_type_Operators) {
                if (is_string($value) && keylist::isKeylist($value)) {
                    $value = keylist::toArray($value);
                }
                if (!is_string($value) && !(is_array($value) && array_key_exists('operatorRefs', $value))) {
                    $params[$name] = array('operatorRefs' => is_array($value) ? array_values($value) : array($value));
                }
                continue;
            }
            // fileman_type_Files::fromVerbal_() очаква хендъли, не id-та
            if ($fType instanceof fileman_type_Files) {
                $params[$name] = self::fileHandleList($value);
                continue;
            }

            $ids = self::extractKeylistIds($value);
            if ($ids === null) {
                continue;
            }

            $params[$name] = countR($ids) ? array_combine($ids, $ids) : array();
        }

        return $params;
    }


    /**
     * Стойност на поле към cat_Products, подадена като хендлър (#Art123) или код на артикул
     *
     * @param core_Type|null $fType
     * @param mixed          $value
     *
     * @return array ['id' => разпознатото id] или празен масив, ако стойността не е хендлър или код
     */
    protected static function resolveProductReference($fType, $value)
    {
        if (!(($fType instanceof type_Key) || ($fType instanceof type_Key2)) || ($fType->params['mvc'] ?? null) !== 'cat_Products'
            || !(is_string($value) || is_int($value))) {

            return array();
        }
        $value = ltrim(trim((string) $value), '#');
        if ($value === '') {

            return array();
        }

        if (preg_match('/^art(\d+)$/i', $value, $m)) {
            $id = cat_Products::fetchField((int) $m[1], 'id');

            return $id ? array('id' => (int) $id) : array();
        }

        // Съществуващо id си остава id: схемата подава id-та, а кратките кодове съвпадат с тях
        if (type_Int::isInt($value) && cat_Products::fetchField((int) $value, 'id')) {

            return array();
        }

        $byCode = cat_Products::getByCode($value);

        return (is_object($byCode) && empty($byCode->packagingId)) ? array('id' => (int) $byCode->productId) : array();
    }


    /**
     * Select the native manual period when the caller supplies date boundaries.
     * plg_SelectPeriod validates its selector during prepareEditForm(), before
     * the non-silent date fields are read. Normalize before preparation and before
     * merging defaults so a previous period cannot replace explicit dates.
     */
    protected static function normalizePeriodParams($mvc, $params)
    {
        $params = (array) $params;
        if (empty($mvc->useFilterDateOnEdit) || array_key_exists('selectPeriod', $params)) {
            return $params;
        }

        $fromField = ($mvc->filterDateFrom ?? null) ?: 'from';
        $toField = ($mvc->filterDateTo ?? null) ?: 'to';
        if (array_key_exists($fromField, $params) || array_key_exists($toField, $params)) {
            $params['selectPeriod'] = 'select';
        }

        return $params;
    }


    /**
     * Име на опция вместо id в key поле се заменя с id-то преди подготовката на формата.
     * Нативните hooks четат такива полета от Request като числа още в BeforePrepareEditForm
     * (напр. държавата в crm_Companies), преди типът на полето да е превел името.
     * Името се търси на текущия език, на български и на английски и трябва да съвпада
     * точно с една опция; иначе стойността остава за проверката на типа.
     *
     * @param core_FieldSet $mvc
     * @param array         $params
     *
     * @return array
     */
    protected static function resolveKeyTitleParams($mvc, $params)
    {
        $params = (array) $params;
        foreach ($params as $name => $value) {
            if (!is_string($value) || trim($value) === '' || is_numeric(trim($value))) {
                continue;
            }
            $field = is_object($mvc) ? ($mvc->fields[$name] ?? null) : null;
            $fType = is_object($field) ? ($field->type ?? null) : null;
            // Key2, потребителите и класовете имат собствен вход; големите таблици не се зареждат
            if (!($fType instanceof type_Key) || ($fType instanceof type_Key2) || ($fType instanceof type_CustomKey)
                || ($fType instanceof type_Class) || ($fType instanceof type_User) || self::isLargeReferenceField($field)) {
                continue;
            }
            // Готовият списък не се презарежда. При selectBg вече сравняваме двете заглавия.
            $useCurrentOptions = (!empty($fType->params['select']) && !empty($fType->params['selectBg']))
                || (is_array($field->options ?? null) && countR($field->options))
                || (is_array($fType->options ?? null) && countR($fType->options));
            $current = core_Lg::getCurrent();
            foreach ($useCurrentOptions ? array(null) : array(null, 'bg', 'en') as $lg) {
                if ($lg === $current) {
                    continue;
                }
                if ($lg !== null) {
                    core_Lg::push($lg);
                }
                try {
                    // Копие: зареденият списък и грешките не остават в типа на модела
                    $probe = clone $field;
                    $probe->type = clone $fType;
                    $key = self::optionLabelsToKeys($probe, $value);
                } finally {
                    if ($lg !== null) {
                        core_Lg::pop();
                    }
                }
                if ($key !== $value) {
                    $params[$name] = $key;
                    break;
                }
            }
        }

        return $params;
    }


    /**
     * Извлича списък от id-та от произволната форма, в която AI би подало
     * multiref/keylist стойност: JSON масив (["41","57"]), гол scalar (41,
     * "41"), comma-separated string ("41,57") или legacy internal keylist
     * низ ("|41|57|"). NULL означава непознат/неразпознаваем вход - оставяме
     * оригиналната стойност непроменена, за да си проличи проблема през
     * обичайната form validation.
     *
     * @param mixed $value
     *
     * @return array|null
     */
    protected static function extractKeylistIds($value)
    {
        if (is_array($value)) {
            $ids = array_values($value);
        } elseif (is_int($value)) {
            $ids = array($value);
        } elseif (is_string($value)) {
            $trimmed = trim($value);
            if (!strlen($trimmed)) {
                return array();
            }
            if (strpos($trimmed, '|') !== false) {
                // Legacy вътрешен keylist формат "|41|57|".
                $ids = array_values((array) keylist::toArray($trimmed));
            } elseif (strpos($trimmed, ',') !== false) {
                $ids = array_map('trim', explode(',', $trimmed));
            } else {
                $ids = array($trimmed);
            }
        } else {
            return null;
        }

        return array_values(array_filter($ids, function ($id) {
            return $id !== null && $id !== '' && is_numeric($id);
        }));
    }


    /** Виж aida_utility_RecordAccess */
    protected static function editVersion($rec)
    {
        return aida_utility_RecordAccess::getVersion($rec);
    }


    /**
     * Match the browser's first selection for finite choices without an empty option.
     * Use the prepared options, including driver restrictions, rather than type defaults.
     */
    protected static function getImplicitChoiceDefault($field)
    {
        $type = $field->type;
        if (!empty($type->params['allowEmpty']) || !empty($type->params['isReadOnly'])
            || in_array($field->input ?? null, array('none', 'hidden', 'readonly', 'disabled'), true)
            || self::isMultipleOptionField($field) || $type instanceof type_Key || $type instanceof type_Key2
            || $type instanceof type_Keylist) {
            return null;
        }

        // Suggestions and lazy references are not fixed-choice controls.
        $options = !empty($field->options) ? $field->options : ($type instanceof type_Enum ? $type->options : null);
        if (!is_array($options) || array_key_exists('', $options) || array_key_exists(' ', $options)) {
            return null;
        }
        // The special on/off enum is rendered as a checkbox, not a select or radio group.
        if ($type instanceof type_Enum && count($options) == 2 && ($options['off'] ?? null) === 'off') {
            return null;
        }
        // Като core_Form::renderFields: празно notNull поле показва value= на полето, не първата опция
        $fieldValue = $field->value ?? null;
        if (!empty($field->notNull) && is_scalar($fieldValue) && (string) $fieldValue !== ''
            && array_key_exists((string) $fieldValue, $options)) {

            return (string) $fieldValue;
        }
        foreach ($options as $key => $option) {
            if (is_object($option) && (!empty($option->group) || !empty($option->attr['disabled']))) continue;

            return (string) $key;
        }

        return null;
    }


    /**
     * Стойността на поле, заключено със setReadOnly($name, $value): то има само тази опция
     * и браузърът я изпраща, макар да не е в $form->rec (напр. вносителят на ПКО/ПБД)
     */
    protected static function getReadOnlyChoiceValue($field)
    {
        // Същото условие като в ht::createSmartSelect за скрития input на единствената опция
        if (empty($field->type->params['isReadOnly']) || !empty($field->type->params['allowEmpty'])
            || in_array($field->input ?? null, array('none', 'hidden'), true)) {
            return null;
        }
        $options = !empty($field->options) ? $field->options : ($field->type->options ?? null);
        if (!is_array($options) || countR($options) != 1) {
            return null;
        }
        $key = (string) key($options);

        return ($key === '' || $key === ' ') ? null : $key;
    }


    /**
     * Materialize UI-only defaults in schemas and feed them through native input on submit.
     */
    protected static function inputFormWithChoiceDefaults($form)
    {
        $submitted = !empty(Request::get('Cmd'));
        // Initial input prepares optionsFunc choices even when there is no submit command.
        if (!$submitted) $form->input();

        foreach (self::getFormInputFields($form) as $name => $field) {
            $value = $form->rec->{$name} ?? null;
            $requested = Request::get($name, false);
            if (($submitted && $requested !== null && $requested !== '')
                || (!$submitted && $value !== null && $value !== '')) continue;
            $readOnlyValue = self::getReadOnlyChoiceValue($field);
            $default = $readOnlyValue ?? self::getImplicitChoiceDefault($field);
            if ($default === null) continue;

            if ($submitted) {
                $value = ($value !== null && $value !== '') ? self::fieldValueToRequestValue($field, $value) : $default;
                Request::push(array($name => $value));
            } elseif (isset($readOnlyValue) && ($field->type instanceof type_Key || $field->type instanceof type_Key2)) {
                $form->rec->{$name} = $readOnlyValue;
            } else {
                $form->rec->{$name} = $field->type->fromVerbal($default);
            }
        }

        if ($submitted) $form->input();
    }


    /**
     * Мярката, в която формата показва поле с мярка (cat_type_Uom)
     */
    protected static function uomInputUnit($fType)
    {
        // Като cat_type_Uom::renderInput(): мярката на полето, ако е активна, иначе основната
        $unitRec = cat_UoM::fetchBySysId($fType->params['unit'] ?? '');
        if (!is_object($unitRec)) {

            return null;
        }
        if (array_key_exists($unitRec->id, cat_UoM::getSameTypeMeasures($unitRec->id, true))) {

            return $unitRec;
        }

        return cat_UoM::fetch($unitRec->baseUnitId ?: $unitRec->id);
    }


    /**
     * Проверява дали симулираната AI форма е успешно submit-ната, без да вика
     * core_Form::isSubmitted(). При ръчен debug тест през GET isSubmitted()
     * прави expect(), защото формата е POST, а заявката е GET.
     *
     * @param core_Form $form
     *
     * @return bool
     */
    protected static function isAiFormSubmitted($form)
    {
        // core_Form::gotErrors() е TRUE и при warnings, докато не са игнорирани.
        // При създаване warnings се обработват отделно: при force=false ги връщаме
        // към AI, а при force=true продължаваме. Тук блокираме само hard errors.
        return !empty($form->cmd) && $form->cmd != 'refresh' && !self::hasHardFormErrors($form);
    }


    /**
     * Подготвя edit-форма като submit за създаване (или редакция при $ctx->recId)
     * на документ, без да я записва.
     * Следва реда в core_Manager::act_Manage(): prepareEditForm -> input ->
     * isUnique -> AfterInputEditForm. Разликата е, че save() се прави отделно
     * в createDoc(), за да може предупрежденията да бъдат върнати към AI.
     *
     * @param core_Master $mvc
     * @param stdClass    $ctx
     * @param array       $params
     * @param bool        $force
     * @param array|null  $createDefaults Reuse the initial schema preparation when available.
     *
     * @return array ['form' => core_Form] | ['error' => ..., 'reason' => ...]
     */
    protected static function simulateDocCreateForm($mvc, $ctx, $params = array(), $force = false, $createDefaults = null, $preservedText = array())
    {
        $params = self::normalizePeriodParams($mvc, $params);
        $params = self::resolveKeyTitleParams($mvc, $params);
        $backupVars = Request::$vars;
        $backupRequestMethod = $_SERVER['REQUEST_METHOD'] ?? null;

        // Симулираме реален submit на POST форма. При ръчен debug през GET
        // core_Form::isSubmitted() прави expect(POST != GET), включително още
        // в prepareEditForm()->input(null, 'silent').
        $_SERVER['REQUEST_METHOD'] = 'POST';

        // Изчистваме Request от URL параметрите на викащия екшън (напр. action=Run,
        // mvc=<този клас>). Те остават в долните слоеве на стека и
        // плъгини/типове могат да ги прочетат, давайки различен вход при различни
        // debug екшъни. finally блокът ги възстановява.
        self::resetRequest();

        $modeStackDepth = count(Mode::$stack);
        Mode::push('stopRenderOrigin', true);
        Mode::push(self::AI_TOOL_DOC_FORM_MODE, true);

        // Редакция (recId): prepareEditForm зарежда записа по id, иначе празно id
        // пази създаването от отваряне на съществуващ запис през params.
        $contextInject = !empty($ctx->recId) ? array('id' => $ctx->recId) : (!empty($ctx->inject) ? array('id' => '') + (array) $ctx->inject : array('id' => '') + ($ctx->sourceParams ?? array()) + array(
            'threadId' => $ctx->threadId ?? null,
            'folderId' => $ctx->folderId ?? null,
        ));

        $redirect = null;
        try {
            // Schema preparation already collected these defaults before input hooks.
            if ($createDefaults === null) {
                $prepInjectVars = $contextInject;
                $prepInjectVars += (array) $params;

                foreach ($prepInjectVars as $k => $v) {
                    if ($v === null) {
                        continue;
                    }
                    Request::push(array($k => $v));
                }

                $prepData = new stdClass();
                $prepData->action = 'manage';
                self::trace($mvc, 'form pass 1: preparing');
                self::prepareDocForm($mvc, $ctx, $prepData);
                self::trace($mvc, 'form pass 1: prepared');

                $prepForm = $prepData->form ?? null;
                if (!is_object($prepForm)) {
                    return array('error' => 'The form was not created', 'reason' => 'no_form');
                }

                // Embedded driver fields are only known after form preparation.
                self::prepareTextEditInputs($prepForm, $preservedText);
                $params = self::normalizeKeylistParams($mvc, $params, $prepForm, $preservedText);
                self::inputFormWithChoiceDefaults($prepForm);
                self::trace($mvc, 'form pass 1: input done');
                $createDefaults = self::collectFormValuesForResubmit($prepForm);
            }

            // Нулираме Request преди save pass-а — не $backupVars, защото той
            // съдържа URL параметрите на викащия екшън.
            self::resetRequest();
            $_SERVER['REQUEST_METHOD'] = 'POST';

            // Сглобяваме пълния набор стойности за save: подготвените стойности
            // от формата (вкл. дефолтите) + подадените params отгоре.
            $saveValues = $createDefaults;
            foreach ((array) $params as $pName => $pVal) {
                $saveValues[$pName] = $pVal;
            }

            // --- PASS 2: Същински save pass с пълните стойности в Request ---
            $injectVars = $contextInject;
            $injectVars['Cmd'] = $ctx->submitCmd ?? 'save';

            // core_Form проверява Request::get('Ignore') за предупрежденията.
            // Без force го зануляваме изрично, за да не изтече "Игнорирай" от
            // амбиентната HTTP заявка, в която работи агентът.
            $injectVars['Ignore'] = $force ? 1 : '';

            // Амбиентен originId би превърнал документа в отговор към чужд
            // документ (виж simulateDocForm); зануляваме го, ако не е подаден.
            if (!array_key_exists('originId', $injectVars) && !array_key_exists('originId', $saveValues)) {
                $injectVars['originId'] = '';
            }

            // Стойностите (дефолти + params) се бутат в Request, за да ги види
            // input() при save. Cmd/Ignore остават отгоре.
            foreach ($saveValues as $k => $v) {
                if ($v === null) {
                    $v = '';
                }
                Request::push(array($k => $v));
            }
            foreach ($injectVars as $k => $v) {
                if ($v === null) {
                    continue;
                }
                Request::push(array($k => $v));
            }

            $data = new stdClass();
            $data->action = 'manage';

            self::trace($mvc, 'form pass 2: preparing');
            self::prepareDocForm($mvc, $ctx, $data);
            self::trace($mvc, 'form pass 2: prepared');
            if (!is_object($data->form ?? null)) {
                return array('error' => 'The form was not created', 'reason' => 'no_form');
            }

            $form = $data->form;

            // Както в core_Manager::act_Manage(), hidden/silent грешките са hard error,
            // но core_Form::gotErrors() връща TRUE и при ignorable warnings.
            // Затова тук проверяваме само реални, неигнорируеми грешки.
            $fieldsH = $mvc->selectFields("#input == 'hidden'");
            if (self::hasHardFormErrors($form, array_keys((array) $fieldsH))) {
                $hiddenErrors = implode(' ', self::collectFormMessages($form, 'error'));
                if (!strlen($hiddenErrors)) {
                    $hiddenErrors = 'There are errors in the silent/hidden fields of the form';
                }

                return array(
                    'error'  => $hiddenErrors,
                    'reason' => 'hidden_field_errors',
                );
            }

            self::prepareTextEditInputs($form, $preservedText);
            self::inputFormWithChoiceDefaults($form);
            self::trace($mvc, 'form pass 2: input done');
            $isClone = (($ctx->formMode ?? null) === 'clone');
            if (!empty($ctx->recId) && !$isClone) {
                self::keepUnrequestedSavedValues($mvc, $form, $ctx->recId, $params);
            }
            $rec = &$form->rec;

            // Проверка за уникалност, както при нормалното act_Manage(); клонингът я прави върху новия запис
            if ($rec && !$isClone && self::isAiFormSubmitted($form)) {
                $fields = null;
                if (method_exists($mvc, 'isUnique') && !$mvc->isUnique($rec, $fields)) {
                    $form->setError($fields, 'A record with the same data already exists');
                }
            }

            // Както act_ChangeFields: плъгините различават промяната от редакцията по този флаг
            if (($ctx->formMode ?? null) === 'change') {
                $form->rec->__isBeingChanged = true;
            }

            // Повечето документни валидации/предупреждения са в AfterInputEditForm.
            $mvc->invoke('AfterInputEditForm', array($form));
            self::trace($mvc, 'form pass 2: validated');

            return array('form' => $form);
        } catch (core_exception_Redirect $e) {
            $redirect = $e;
        } catch (core_exception_Expect $e) {

            return array('error' => self::debugExceptionMsg($e, 'simulateDocCreateForm'), 'reason' => 'expect_exception');

        } catch (Error $e) {
            return array('error' => self::debugExceptionMsg($e, 'simulateDocCreateForm/Error'), 'reason' => 'internal_error');
        } catch (Throwable $e) {
            return array('error' => self::debugExceptionMsg($e, 'simulateDocCreateForm/Throwable'), 'reason' => 'exception');
        } finally {
            while (count(Mode::$stack) > $modeStackDepth) Mode::pop();
            Request::$vars = $backupVars;
            if ($backupRequestMethod === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $backupRequestMethod;
            }
        }

        return static::interrupted($redirect);
    }


    /**
     * При редакция връща записаните стойности на непоисканите полета, които повторното
     * подаване през формата е изчистило или отхвърлило (напр. потребител или опция,
     * които вече не се предлагат). Изпълнява се преди AfterInputEditForm, за да могат
     * куките да изчислят производните полета от поисканите промени.
     *
     * @param core_Mvc  $mvc
     * @param core_Form $form
     * @param int       $recId
     * @param array     $params
     *
     * @return array имената на върнатите полета
     */
    protected static function keepUnrequestedSavedValues($mvc, $form, $recId, $params)
    {
        $saved = $mvc->fetch($recId, '*', false);
        if (!is_object($saved) || !is_object($form->rec ?? null)) {
            return array();
        }

        // Полетата, които сменен тригер изчиства (напр. валутата при друга сметка), се преизчисляват
        $changedTriggers = array();
        foreach ((array) $params as $pName => $pValue) {
            if (!is_scalar($pValue) || (string) $pValue !== (string) ($saved->{$pName} ?? '')) {
                $changedTriggers[$pName] = $pValue;
            }
        }
        $recomputed = self::collectClearedFieldsForProvidedTriggers($form, $changedTriggers);

        $fields = !empty($form->showFields) ? $form->selectFields('', $form->showFields) : $form->selectFields("#input != 'none'");
        $kept = array();
        foreach ((array) $fields as $name => $field) {
            // FNC полето не е записано: fetch() го смята във вида за базата (цена без ДДС, в основна валута), а формата - във вида за показване
            if (array_key_exists($name, (array) $params) || isset($recomputed[$name]) || !property_exists($saved, $name)
                || ($field->kind ?? 'FLD') === 'FNC') {
                continue;
            }
            $value = $saved->{$name};
            // An empty legacy value cannot undo a selection that the UI always submits.
            if (($value === null || $value === '') && self::getImplicitChoiceDefault($field) !== null) {
                continue;
            }
            $error = $form->errors[$name] ?? null;
            if (is_object($error) && empty($error->ignorable)) {
                // Празна записана стойност при задължително поле е истинско изискване на формата
                if ($value === null || $value === '') {
                    continue;
                }
                unset($form->errors[$name]);
            } elseif (serialize($form->rec->{$name} ?? null) === serialize($value)) {
                continue;
            }
            $form->rec->{$name} = $value;
            $kept[] = $name;
        }

        if (countR($kept)) {
            self::trace($mvc, 'edit: kept saved values of ' . implode(', ', $kept));
        }

        return $kept;
    }


    /**
     * Проверява дали запис за грешка от core_Form е ignorable warning.
     * setWarning() ги пази като грешки с флаг ignorable, затова gotErrors()
     * остава TRUE до подаване на Ignore=1.
     *
     * @param mixed $errRec
     *
     * @return bool
     */
    protected static function isIgnorableFormIssue($errRec)
    {
        if (is_object($errRec)) {
            return !empty($errRec->ignorable);
        }

        if (is_array($errRec)) {
            return !empty($errRec['ignorable']);
        }

        return false;
    }


    /**
     * Има ли формата реални, неигнорируеми грешки.
     *
     * Не използваме директно gotErrors(), защото то става TRUE и при warnings,
     * докато warnings не бъдат игнорирани с Ignore=1.
     *
     * @param core_Form $form
     * @param array|null $fieldNames  ако е подадено, гледа само тези полета
     *
     * @return bool
     */
    protected static function hasHardFormErrors($form, $fieldNames = null)
    {
        $fieldNames = is_array($fieldNames) ? $fieldNames : null;

        if (isset($form->errors) && is_array($form->errors ?? null)) {
            foreach ($form->errors as $fieldName => $errRec) {
                if ($fieldNames !== null && !self::formErrorFieldMatches($fieldName, $fieldNames)) {
                    continue;
                }

                if (!self::isIgnorableFormIssue($errRec)) {
                    return true;
                }
            }

            return false;
        }

        // Само ако няма достъпна структура errors, падаме към стандартната проверка.
        // В нормалния случай това няма да се ползва за warnings, защото те са в errors.
        try {
            if (method_exists($form, 'gotErrors')) {
                return $fieldNames === null ? $form->gotErrors() : $form->gotErrors($fieldNames);
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
        }

        return false;
    }


    /**
     * Проверява дали key от $form->errors се отнася за някое от подадените полета.
     * Понякога грешките са записани за списък от полета, а не за единично име.
     *
     * @param string $errorFieldName
     * @param array  $fieldNames
     *
     * @return bool
     */
    protected static function formErrorFieldMatches($errorFieldName, $fieldNames)
    {
        if (in_array($errorFieldName, $fieldNames, true)) {
            return true;
        }

        $errorFieldName = (string) $errorFieldName;
        foreach ($fieldNames as $fieldName) {
            $fieldName = (string) $fieldName;
            if ($fieldName !== '' && preg_match('/(^|[^A-Za-z0-9_])' . preg_quote($fieldName, '/') . '([^A-Za-z0-9_]|$)/', $errorFieldName)) {
                return true;
            }
        }

        return false;
    }


    /**
     * Събира грешки/предупреждения от форма. В core_Form предупрежденията са
     * ignorable грешки в $form->errors, зададени чрез setWarning().
     *
     * @param core_Form $form
     * @param string    $kind  'error' или 'warning'
     *
     * @return array
     */
    protected static function collectFormMessages($form, $kind)
    {
        $messages = array();
        $wantWarning = ($kind == 'warning');
        $hasErrorsArray = false;
        $hasMatchingErrorRec = false;
        // Подсказката за опресняващите полета - веднъж, иначе обща грешка по няколко полета я повтаря
        $seenTriggers = array();

        if (isset($form->errors) && is_array($form->errors ?? null)) {
            $hasErrorsArray = true;

            foreach ($form->errors as $fieldName => $errRec) {
                $isWarning = self::isIgnorableFormIssue($errRec);
                if ($isWarning != $wantWarning) {
                    continue;
                }

                $hasMatchingErrorRec = true;
                $fieldMessages = self::messagesToArray($errRec);
                $hasFieldMessage = false;
                foreach ($fieldMessages as $msg) {
                    if ($msg === false || !strlen(trim((string) $msg))) {
                        continue;
                    }
                    // Текстът на предупреждението често не казва полето, а на формата то се вижда до полето
                    if ($wantWarning && isset($form->fields[$fieldName])) {
                        $msg = '|*' . rtrim(trim(tr((string) $msg)), '.') . '. ' . self::describeFormFieldIssue($form, $fieldName, $kind);
                    } elseif (!$wantWarning && isset($form->fields[$fieldName])) {
                        $msg = '|*' . rtrim(trim(tr((string) $msg)), '.!') . '. ' . self::describeErrorFieldKey($form, $fieldName, null, $seenTriggers);
                    }
                    $messages[] = $msg;
                    $hasFieldMessage = true;
                }

                // При обща грешка core_Form пази текста само веднъж, но всяко поле има свои зависимости.
                if (!$hasFieldMessage) {
                    $msg = self::describeFormFieldIssue($form, $fieldName, $kind);
                    if (!$wantWarning && isset($form->fields[$fieldName])) {
                        $msg = self::describeErrorFieldKey($form, $fieldName, $msg, $seenTriggers);
                    }
                    $messages[] = $msg;
                }
            }
        }

        // Допълнителни нестандартни места, ако някой клас ги е сетнал директно.
        $props = $wantWarning ? array('warnings', 'warning') : array('error');
        foreach ($props as $prop) {
            if (isset($form->{$prop})) {
                $messages = array_merge($messages, self::messagesToArray($form->{$prop}));
            }
        }

        // Важно: core_Form::gotErrors() връща TRUE и при ignorable warnings.
        // Затова НЕ трябва при kind='error' да връщаме общото
        // "Формата съдържа грешки", ако в $form->errors има само warnings.
        // Иначе createDoc() спира като hard error и никога не стига до
        // collectFormMessages($form, 'warning'), където трябва да върне
        // игнорируемото предупреждение и инструкцията за force=true.
        if ($kind == 'error' && !countR($messages) && self::hasHardFormErrors($form)) {
            $messages[] = 'The form contains errors.';
        }

        return self::uniqueCleanMessages($messages);
    }


    /**
     * Връща информативно съобщение, когато формата има грешка/предупреждение
     * за поле, но core_Form не е оставил текст в errRec->msg.
     *
     * @param core_Form $form
     * @param string    $fieldName
     * @param string    $kind
     *
     * @return string
     */
    protected static function describeFormFieldIssue($form, $fieldName, $kind)
    {
        $caption = $fieldName;

        if (isset($form->fields[$fieldName])) {
            $field = $form->fields[$fieldName];
            $caption = self::schemaCaption($field->caption ?? $fieldName);
        }

        $prefix = ($kind == 'warning') ? 'Warning' : 'Error';

        return "{$prefix} in field '{$caption}' ({$fieldName}).";
    }


    /**
     * Ключът на полето с грешка и полетата, чиято промяна го опреснява във формата
     *
     * @param core_Form $form
     * @param string    $fieldName
     * @param string|null $note Готово описание, ако вече включва ключа на полето
     * @param array       $seenTriggers вече описаните набори от опресняващи полета
     *
     * @return string
     */
    protected static function describeErrorFieldKey($form, $fieldName, $note = null, &$seenTriggers = array())
    {
        $triggers = array();
        foreach ($form->fields as $name => $field) {
            if ($name !== $fieldName && in_array($fieldName, self::parseRefreshFieldList($field->removeAndRefreshForm ?? ''), true)) {
                $triggers[] = $name;
            }
        }

        $note ??= "Field key: {$fieldName}.";
        $key = implode(',', $triggers);
        if (countR($triggers) && !isset($seenTriggers[$key])) {
            $seenTriggers[$key] = true;
            $note .= ' Setting ' . implode(', ', $triggers) . ' refreshes this field; if the schema did not show it, read the schema again with them in params.';
        }

        return $note;
    }


    /**
     * Нормализира произволна структура от съобщения до масив от текстове.
     *
     * @param mixed $messages
     *
     * @return array
     */
    protected static function messagesToArray($messages)
    {
        $res = array();

        if ($messages === false || $messages === null) {
            return $res;
        }

        if (is_string($messages) || is_numeric($messages)) {
            if (strlen(trim((string) $messages))) {
                $res[] = (string) $messages;
            }

            return $res;
        }

        if (is_array($messages)) {
            foreach ($messages as $msg) {
                $res = array_merge($res, self::messagesToArray($msg));
            }

            return $res;
        }

        if (is_object($messages)) {
            foreach (array('msg', 'message', 'text', 'title', 'error') as $prop) {
                if (isset($messages->{$prop})) {
                    return self::messagesToArray($messages->{$prop});
                }
            }
            if (method_exists($messages, '__toString')) {
                return self::messagesToArray((string) $messages);
            }
        }

        return $res;
    }


    /**
     * Validate the caller's selection against complete prepared choices, even
     * when the schema shows only a sample. Do not translate all option labels.
     *
     * @param array $schema
     * @param object $field
     * @param mixed $providedValue
     *
     * @return void
     */
    protected static function annotateProvidedOptionValidity(&$schema, $field, $providedValue)
    {
        // Предложенията са лица. Текстовият вход е операторски код и се проверява от типа.
        if ($field->type instanceof planning_type_Operators) {
            $schema['valueFormat'] = 'A number or list of person IDs, or operator codes as a comma-separated string. A numeric string is a code.';
            if (!empty($schema['isProvided'])) {
                $type = clone $field->type;
                $schema['valueIsValid'] = $type->fromVerbal($providedValue) !== false;
                if (!$schema['valueIsValid']) {
                    $schema['error'] = aida_utility_Text::clean(tr((string) $type->error));
                }
            }
            return;
        }
        if (empty($schema['isProvided'])) {
            return;
        }

        // UserList uses team_user keys internally and exposes deduplicated user ids.
        // Its raw suggestions are not an equivalent flat validation dictionary.
        if ($field->type instanceof type_UserList) {
            return;
        }
        if (self::isLazyReferenceField($field) || self::isUnmaterializedKeyField($field) || self::isLargeReferenceField($field)) {
            // Без материализиране на цялата таблица (напр. originId към doc_Containers)
            $values = self::optionValueList($providedValue, self::isMultipleOptionField($field));
            $invalid = self::isLazyReferenceField($field)
                ? self::filterInvalidLazyReferenceValues($field, $values)
                : self::filterInvalidKeyValues($field, $values);
            $schema['valueIsValid'] = !countR($invalid);
            if (countR($invalid)) {
                $schema['invalidValues'] = array_values($invalid);
                $schema['error'] = tr('The provided value is not among the allowed options');
            }
            return;
        }
        $options = self::getFullOptionsForValidation($field);
        if ($options === null) {
            return;
        }
        if ($field->type instanceof type_Users) {
            $providedValue = self::usersOptionKey($field, $providedValue);
        }
        $providedValue = self::providedOptionValue($field, $providedValue);
        $values = self::optionValueList($providedValue, self::isMultipleOptionField($field));
        if (!countR($values)) {
            $schema['valueIsValid'] = true;
            return;
        }

        $invalid = self::filterInvalidOptionValues($values, $options);
        if (countR($invalid)) {
            $schema['valueIsValid'] = false;
            $schema['invalidValues'] = array_values($invalid);
            $schema['error'] = tr('The provided value is not among the allowed options');
        } else {
            $schema['valueIsValid'] = true;
        }
    }


    /**
     * Validate against the complete prepared choices, independently of schema
     * sampling. Lazy references use targeted lookups instead of a full list.
     *
     * @param core_Form    $form
     * @param array        $params
     * @param core_Manager $mvc
     *
     * @return array [fieldName => message]
     */
    protected static function collectInvalidProvidedOptionValues($form, $params, $mvc = null)
    {
        $res = array();
        $params = (array) $params;

        if (!is_object($form) || empty($form->fields) || !countR($params)) {
            return $res;
        }

        foreach (self::collectNonWritableProvidedParams($form, $params, $mvc) as $name => $error) {
            $res[$name] = $error['message'];
        }

        foreach ($params as $name => $providedValue) {
            if (isset($res[$name])) {
                continue;
            }

            $field = $form->fields[$name] ?? null;
            if (!is_object($field)) {
                continue;
            }

            $caption = isset($field->caption) ? self::schemaCaption($field->caption) : $name;
            // type_Table изпуска тихо ред с празна задължителна колона
            if (isset($field->type) && ($field->type instanceof type_Table)) {
                try {
                    $sent = countR(type_Table::toArray(self::tableRowsToColumns($field->type, $providedValue)));
                    $kept = countR(type_Table::toArray($form->rec->{$name} ?? null));
                } catch (core_exception_Redirect $e) {
                    throw $e;
                } catch (Throwable $e) {
                    $sent = $kept = 0;
                }
                if ($kept < $sent) {
                    $required = implode(', ', array_keys(array_filter((array) $field->type->getColumns(), function ($col) {
                        return !empty($col->mandatory);
                    })));
                    $res[$name] = "Invalid value for field '{$caption}' ({$name}). " . ($sent - $kept) . " of {$sent} rows were dropped because a mandatory column is empty. Fill in every row: {$required}.";
                }
                continue;
            }
            if (self::fileFieldKind($field)) {
                $invalid = self::filterInvalidFileHandles(self::fileHandleList($providedValue));
                if (countR($invalid)) {
                    $res[$name] = "Invalid value for field '{$caption}' ({$name}). No file with handle '" . implode(', ', $invalid) . "'. Provide existing file handles.";
                }
                continue;
            }

            // Операторите се подават като кодове и самият тип казва кой код няма оператор
            if (isset($field->type) && ($field->type instanceof planning_type_Operators)) {
                continue;
            }
            if (isset($field->type) && ($field->type instanceof type_Users)) {
                $providedValue = self::usersOptionKey($field, $providedValue);
            }
            $providedValue = self::providedOptionValue($field, $providedValue);
            $values = self::optionValueList($providedValue, self::isMultipleOptionField($field));
            if (!countR($values)) {
                continue;
            }

            $invalid = array();
            $options = null;

            if (self::isLazyReferenceField($field)) {
                $invalid = self::filterInvalidLazyReferenceValues($field, $values);
            } elseif (self::isUnmaterializedKeyField($field) || self::isLargeReferenceField($field)) {
                // key(mvc=doc_Containers) и подобни: пълният списък опции е цялата таблица
                $invalid = self::filterInvalidKeyValues($field, $values);
            } else {
                $options = self::getFullOptionsForValidation($field);
                if ($options === null) {
                    continue;
                }
                // Validation needs selectable keys only, not thousands of translated labels.
                $invalid = self::filterInvalidOptionValues($values, $options);
            }

            if (!countR($invalid)) {
                continue;
            }

            // При key2 причината обикновено е в самия запис (затворен, несъществуващ)
            if (self::isLazyReferenceField($field)) {
                $reasons = array_filter(array_map(function ($value) use ($field) {
                    return self::describeRejectedKey2Value($field, $value);
                }, array_values($invalid)));
                if (countR($reasons) === countR($invalid)) {
                    $res[$name] = "Invalid value for field '{$caption}' ({$name}). " . implode(' ', $reasons);
                    continue;
                }
            }

            $invalidText = implode(', ', array_values($invalid));
            $expectedIds =($field->type->params['mvc'] ?? null) === 'doc_Folders'
                ? ' Expected doc_Folders folder ids (the numeric part of #F...), not crm_Companies or crm_Persons record ids.' : '';
            // Малък списък се връща веднага, без още едно извикване за опциите
            $allowed = self::describeAllowedOptions($options);
            $allowedText = ($allowed !== '') ? " Allowed: {$allowed}." : '';
            $res[$name] = "Invalid value for field '{$caption}' ({$name}). Value '{$invalidText}' is not among the allowed options for the current form.{$expectedIds}{$allowedText} Use " . aida_Commands::name('documents.findFieldOptions') . " and provide ids from the returned options.";
        }

        return $res;
    }


    /**
     * Позволените опции като "ключ = заглавие"; празно, ако са повече от $max
     *
     * @param array|null $options
     * @param int        $max
     *
     * @return string
     */
    protected static function describeAllowedOptions($options, $max = 30)
    {
        if (!is_array($options)) {

            return '';
        }

        $parts = array();
        foreach ($options as $key => $title) {
            if ($key === '' || $key === ' ' || (is_object($title) && !empty($title->group))) {
                continue;
            }
            if (countR($parts) >= $max) {

                return '';
            }
            $title = is_object($title) ? ($title->title ?? '') : $title;
            $parts[] = $key . ' = ' . strip_tags((string) $title);
        }

        return implode('; ', $parts);
    }


    /**
     * Дали полето е lazy reference, което няма пълен options списък в схемата.
     * В момента това е type_Key2 - валидира се чрез същия getOptions($limit, $query)
     * механизъм, който стои зад търсенето на опции.
     *
     * @param object $field
     *
     * @return bool
     */
    protected static function isLazyReferenceField($field)
    {
        return is_object($field)
            && is_object($field->type ?? null)
            && ($field->type instanceof type_Key2);
    }


    /**
     * Хендълите, които не са на съществуващ файл
     *
     * @param array $handles
     *
     * @return array
     */
    protected static function filterInvalidFileHandles($handles)
    {
        $invalid = array();
        foreach ((array) $handles as $fh) {
            try {
                $exists = (bool) fileman_Files::fetchByFh($fh, 'id');
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                $exists = false;
            }
            if (!$exists) {
                $invalid[$fh] = $fh;
            }
        }

        return array_values($invalid);
    }


    /**
     * Описва поле за файлове: хендъли вместо опции, без да се зарежда таблицата на файловете
     *
     * @param array  &$schema
     * @param object $field
     * @param string $kind   files|file
     * @param mixed  $value  Стойността в rec
     * @param mixed  $providedValue
     *
     * @return void
     */
    protected static function describeFileField(&$schema, $field, $kind, $value, $providedValue)
    {
        $schema['type'] = $kind;
        $schema['multiple'] = ($kind === 'files');
        if ($kind === 'files' && $value !== null && $value !== '') {
            try {
                // В rec е keylist от id-та, формата очаква хендъли
                $schema['value'] = self::fileHandleList($field->type->toHidden($value));
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                $schema['value'] = null;
            }
        }
        $schema['valueFormat'] = ($kind === 'files')
            ? 'Provide an array of file handles (e.g. ["U9YL2D"]).'
            : 'Provide one file handle (e.g. "U9YL2D").';
        if (!empty($schema['isProvided'])) {
            $invalid = self::filterInvalidFileHandles(self::fileHandleList($providedValue));
            $schema['valueIsValid'] = !countR($invalid);
            if (countR($invalid)) {
                $schema['invalidValues'] = $invalid;
                $schema['error'] = tr('No file with this handle');
            }
        }
    }


    /**
     * Проверява стойности на key поле с директна заявка по id или полето key (и условието where на типа),
     * както прави и самата форма в type_Key::fromVerbal(). Невъзможна проверка (липсващ
     * модел) не отхвърля стойността - формата вече я е валидирала.
     *
     * @param object $field
     * @param array  $values
     *
     * @return array  невалидните стойности
     */
    protected static function filterInvalidKeyValues($field, $values)
    {
        $invalid = array();
        $type = $field->type;
        $mvcName = $type->params['mvc'] ?? null;
        try {
            $mvc = $mvcName ? cls::get($mvcName) : null;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $mvc = null;
        }
        if (!is_object($mvc)) {
            return $invalid;
        }
        $where = trim((string) ($type->params['where'] ?? ''));

        // customKey(key=code) пази кода, не id-то
        $keyField = !empty($type->params['key']) ? $type->params['key'] : 'id';
        foreach ((array) $values as $value) {
            $exists = false;
            if ($keyField != 'id') {
                $cond = "#{$keyField} = '" . $mvc->db->escape((string) $value) . "'";
                $doCheck = ((string) $value !== '');
            } else {
                $id = is_numeric($value) ? (int) $value : 0;
                $cond = "#id = {$id}";
                $doCheck = ($id > 0);
            }
            if ($doCheck) {
                $cond .= ($where !== '' ? " AND ({$where})" : '');
                try {
                    $exists = (bool) $mvc->fetch($cond, 'id', false);
                } catch (core_exception_Redirect $e) {
                    throw $e;
                } catch (Throwable $e) {
                    $exists = false;
                }
            }
            if (!$exists) {
                $invalid[(string) $value] = (string) $value;
            }
        }

        return $invalid;
    }


    /**
     * Връща стойностите на lazy reference поле, които не могат да бъдат
     * потвърдени през реалното търсене на опциите за текущия form/context.
     *
     * @param object $field
     * @param array  $values
     *
     * @return array
     */
    protected static function filterInvalidLazyReferenceValues($field, $values)
    {
        $invalid = array();

        foreach ((array) $values as $value) {
            if ($value === null || $value === '') {
                continue;
            }

            if (!self::isLazyReferenceValueAllowed($field, $value)) {
                $invalid[] = (string) $value;
            }
        }

        return array_values(array_unique($invalid));
    }


    /**
     * Потвърждава една стойност на type_Key2 чрез същия search механизъм като
     * търсенето на опции. Това пази записа от "забито"
     * id, което съществува в таблицата, но не е допустимо в конкретната форма
     * (клиент, листа, права, metaProducts, контекст и т.н.).
     *
     * @param object     $field
     * @param string|int $value
     *
     * @return bool
     */
    protected static function isLazyReferenceValueAllowed($field, $value)
    {
        if (!self::isLazyReferenceField($field)) {
            return false;
        }

        $value = trim((string) $value);
        if (!strlen($value)) {
            return true;
        }

        // Ако в полето вече има материализирани опции/предложения, първо
        // проверяваме тях. При key2 обикновено това е sample, но ако стойността
        // е вътре, тя е потвърдена.
        if (!empty($field->options) && is_array($field->options ?? null)) {
            $flat = self::flattenOptions($field->options);
            if (array_key_exists($value, $flat)) {
                return true;
            }
        }

        if (self::lazyReferenceSearchConfirms($field, $value)) {
            return true;
        }

        return self::isFreshKey2Value($field, $value);
    }


    /**
     * Дали търсенето на опциите намира стойността
     *
     * @param object $field
     * @param string $value
     *
     * @return bool
     */
    protected static function lazyReferenceSearchConfirms($field, $value)
    {
        foreach (self::lazyReferenceValidationQueries($field, $value) as $query) {
            if (!strlen($query)) {
                continue;
            }

            $options = self::searchOptionsForField($field, $query, self::FIELD_OPTIONS_MAX_LIMIT);
            if (array_key_exists($value, (array) $options)) {
                return true;
            }
        }

        return false;
    }


    /**
     * Записът зад числова стойност на key2, прочетен от основната база
     *
     * @param object     $field
     * @param string|int $value
     *
     * @return stdClass|null
     */
    protected static function fetchKey2Record($field, $value)
    {
        $mvcName = $field->type->params['mvc'] ?? null;
        if (!ctype_digit(trim((string) $value)) || !$mvcName || !cls::load($mvcName, true)) {
            return null;
        }
        try {
            $rec = cls::get($mvcName)->fetch((int) $value);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return null;
        }

        return is_object($rec) ? $rec : null;
    }


    /**
     * Току-що създаден активен запис се потвърждава със същото филтрирано
     * търсене в основната база, когато ядрото поддържа callWithoutReplica().
     *
     * @param object     $field
     * @param string|int $value
     *
     * @return bool
     */
    protected static function isFreshKey2Value($field, $value)
    {
        $rec = self::fetchKey2Record($field, $value);
        if (!$rec || empty($rec->createdOn) || (isset($rec->state) && $rec->state !== 'active')) {
            return false;
        }
        if (dt::secsBetween(dt::now(), $rec->createdOn) > self::REPLICA_LAG_SECONDS) {
            return false;
        }

        // По-старото ядро няма този метод
        if (method_exists('core_Manager', 'callWithoutReplica')) {
            try {
                return (bool) core_Manager::callWithoutReplica(function () use ($field, $value) {
                    return self::lazyReferenceSearchConfirms($field, (string) $value);
                });
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                return false;
            }
        }

        return false;
    }


    /**
     * Защо стойност на key2 е отказана, когато причината е в самия запис: липсва или не е активен
     *
     * @param object     $field
     * @param string|int $value
     *
     * @return string|null
     */
    protected static function describeRejectedKey2Value($field, $value)
    {
        if (!ctype_digit(trim((string) $value))) {
            return null;
        }
        $rec = self::fetchKey2Record($field, $value);
        $state = $rec->state ?? null;
        if ($rec && ($state === null || $state === 'active')) {
            return null;
        }
        $hint = self::key2CodeHint($field, $value);
        if (!$rec) {
            return "No record with id {$value} exists." . $hint;
        }
        $handle = self::key2Handle($field, $value);
        if ($hint === '') {
            $hint = $state === 'closed' ? ' Reopen it with ' . aida_Commands::name('documents.changeState') . ' (action reopen) and repeat, or choose another value.' : ' Choose another value.';
        }

        return "{$handle} is in state '{$state}' and only active records can be selected.{$hint}";
    }


    /**
     * Хендлър на документ зад id на key2, иначе самото id
     *
     * @param object     $field
     * @param string|int $id
     *
     * @return string
     */
    protected static function key2Handle($field, $id)
    {
        $handle = (string) $id;
        try {
            $Ref = cls::get($field->type->params['mvc']);
            if (cls::haveInterface('doc_DocumentIntf', $Ref)) {
                $handle = '#' . $Ref->getHandle($id);
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
        }

        return $handle;
    }


    /**
     * Числото се чете като id, но може да е кодът на друг допустим за полето запис
     *
     * @param object     $field
     * @param string|int $value
     *
     * @return string Подсказка с водещ интервал или празен низ
     */
    protected static function key2CodeHint($field, $value)
    {
        $mvcName = $field->type->params['mvc'] ?? null;
        $code = trim((string) $value);
        if (!$mvcName || !cls::load($mvcName, true)) {
            return '';
        }
        try {
            $Ref = cls::get($mvcName);
            if (!$Ref->getField('code', false)) {
                return '';
            }
            $fields = $Ref->getField('state', false) ? 'id,state' : 'id';
            $byCode = $Ref->fetch(array("#code = '[#1#]'", $code), $fields, false);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return '';
        }
        $id = (int) ($byCode->id ?? 0);
        if (!$id || $id === (int) $code || (isset($byCode->state) && $byCode->state !== 'active')) {
            return '';
        }
        // Кодът сам по себе си не отчита ограниченията на формата за контрагент, листа и права.
        if (!self::isLazyReferenceValueAllowed($field, $id)) {
            return '';
        }
        $handle = self::key2Handle($field, $id);

        return " '{$code}' is also the code of {$handle}: numeric values are read as ids, so pass {$id} if you meant that code.";
    }


    /**
     * Подготвя query варианти за потвърждаване на key2 стойност. Започваме с
     * вербалното представяне и заглавието от референтния MVC, защото чистото id
     * рядко е част от човешкия search индекс.
     *
     * @param object     $field
     * @param string|int $value
     *
     * @return array
     */
    protected static function lazyReferenceValidationQueries($field, $value)
    {
        $queries = array();
        $fType = $field->type;

        try {
            $verbal = self::schemaSafeVerbal($fType, $value);
            if (strlen((string) $verbal)) {
                $queries[] = (string) $verbal;
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
        }

        $refMvc = $fType->params['mvc'] ?? null;
        if ($refMvc && cls::load($refMvc, true)) {
            try {
                $Ref = cls::get($refMvc);

                if (method_exists($Ref, 'getTitleById')) {
                    $title = $Ref->getTitleById($value);
                    if (strlen((string) $title)) {
                        $queries[] = (string) $title;
                    }
                }

                $selectFields = array();
                foreach (array('select', 'titleFld') as $paramName) {
                    if (!empty($fType->params[$paramName])) {
                        $selectFields[] = $fType->params[$paramName];
                    }
                }
                foreach (array_unique($selectFields) as $selectField) {
                    if (method_exists($Ref, 'fetch')) {
                        $rec = $Ref->fetch($value);
                        if (is_object($rec) && isset($rec->{$selectField}) && strlen((string) $rec->{$selectField})) {
                            $queries[] = (string) $rec->{$selectField};
                        }
                    }
                    if (method_exists($Ref, 'getVerbal')) {
                        try {
                            $verbal = $Ref->getVerbal($value, $selectField);
                            if (strlen((string) $verbal)) {
                                $queries[] = (string) $verbal;
                            }
                        } catch (core_exception_Redirect $e) {
                            throw $e;
                        } catch (Throwable $e) {
                        }
                    }
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
            }
        }

        // Последен fallback: самото id. Това няма да потвърди всички валидни
        // записи, но помага при класове, чието search поле включва id/code.
        $queries[] = (string) $value;

        $res = array();
        foreach ($queries as $query) {
            $query = aida_utility_Text::clean($query);
            if (!strlen($query)) {
                continue;
            }
            $res[$query] = $query;
        }

        return array_values($res);
    }


    /**
     * Нормализира стойност/стойности за проверка срещу options.
     *
     * @param mixed $value
     * @param bool  $multiple
     *
     * @return array
     */
    protected static function optionValueList($value, $multiple = false)
    {
        if ($value === null || $value === '') {
            return array();
        }

        if (is_array($value)) {
            $res = array();
            foreach ($value as $k => $v) {
                if (is_array($v) || is_object($v)) {
                    continue;
                }
                $candidate = ($v === true || $v === 1 || $v === '1') ? $k : $v;
                if ($candidate === null || $candidate === '') {
                    continue;
                }
                $res[] = (string) $candidate;
            }

            return array_values(array_unique($res));
        }

        $value = trim((string) $value);
        if (!strlen($value)) {
            return array();
        }

        if ($multiple && strpos($value, '|') !== false) {
            try {
                $arr = keylist::toArray($value);
                if (is_array($arr) && countR($arr)) {
                    return array_values(array_unique(array_map('strval', array_values($arr))));
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
            }
        }

        if ($multiple && strpos($value, ',') !== false) {
            $parts = array();
            foreach (explode(',', $value) as $part) {
                $part = trim($part);
                if (strlen($part)) {
                    $parts[] = $part;
                }
            }

            return array_values(array_unique($parts));
        }

        return array($value);
    }


    /**
     * Връща стойностите, които не присъстват като ключ в options.
     *
     * @param array $values
     * @param array $options
     *
     * @return array
     */
    protected static function filterInvalidOptionValues($values, $options)
    {
        $options = (array) $options;
        $invalid = array();
        foreach ((array) $values as $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if ($value === ' ' || !array_key_exists($value, $options)
                || (is_object($options[$value]) && !empty($options[$value]->group))) {
                $invalid[] = (string) $value;
            }
        }

        return array_values(array_unique($invalid));
    }


    /**
     * Стойност на type_Table от редове ([{col: v}], JSON текст с тях или []) към колоните,
     * които очаква fromVerbal() ({col: [v1, v2]}). Стойност по колони остава същата
     *
     * @param type_Table $type
     * @param mixed      $value
     *
     * @return mixed
     */
    protected static function tableRowsToColumns($type, $value)
    {
        $rows = $value;
        if (is_string($rows)) {
            $decoded = json_decode($rows, true);
            if (!is_array($decoded)) {

                return $value;
            }
            $rows = $decoded;
        }
        if (is_object($rows)) {
            $rows = (array) $rows;
        }
        if (!is_array($rows)) {

            return $value;
        }
        if (!countR($rows)) {

            return '';
        }
        $columns = array_keys((array) $type->getColumns());
        // По колони ({col: [..]}): ключовете са имена на колони
        if (!array_diff(array_map('strval', array_keys($rows)), $columns)) {

            return $value;
        }
        foreach ($rows as $row) {
            if (!is_array($row) && !is_object($row)) {

                return $value;
            }
        }

        $res = array();
        $i = 0;
        foreach ($rows as $row) {
            $row = (array) $row;
            foreach ($columns as $col) {
                $cell = $row[$col] ?? '';
                $res[$col][$i] = is_bool($cell) ? ($cell ? '1' : '') : (string) $cell;
            }
            $i++;
        }

        return $res;
    }


    /**
     * Задължително ли е полето. При type_Table параметърът mandatory е списъкът
     * задължителни колони на ред (виж columns в схемата), а не задължителност на полето
     *
     * @param object $field
     *
     * @return bool
     */
    protected static function isMandatoryField($field)
    {
        $fType = $field->type ?? null;
        if (!empty($field->mandatory)) {

            return true;
        }

        return is_object($fType) && !($fType instanceof type_Table) && !empty($fType->params['mandatory']);
    }


    /**
     * Събира липсващи задължителни видими полета.
     *
     * @param core_Form    $form
     *
     * @return array [fieldName => caption]
     */
    protected static function collectMissingMandatoryFields($form)
    {
        $missing = array();

        if (!empty($form->showFields)) {
            $visible = $form->selectFields("#input != 'hidden' && #input != 'none'", $form->showFields);
        } else {
            $visible = $form->selectFields("#input == 'input' || (#kind == 'FLD' && #input != 'none' && #input != 'hidden')");
        }

        foreach ($visible as $name => $field) {
            $fType = $field->type;
            $mandatory = self::isMandatoryField($field);
            if (!$mandatory) {
                continue;
            }

            $isReadOnly = !empty($fType->params['isReadOnly'])
                || ($field->input ?? null) === 'disabled'
                || ($field->input ?? null) === 'readonly';
            if ($isReadOnly) {
                continue;
            }

            $value = $form->rec->{$name} ?? null;
            if (self::isEmptyFormValue($value)) {
                $missing[$name] = self::schemaCaption($field->caption ?? $name);
            }
        }

        return $missing;
    }


    /**
     * Дали стойността е празна за целите на задължително поле.
     *
     * @param mixed $value
     *
     * @return bool
     */
    protected static function isEmptyFormValue($value)
    {
        if ($value === null || $value === '') {
            return true;
        }
        if (is_array($value) && !countR($value)) {
            return true;
        }

        return false;
    }


    /**
     * Дедупликира и чисти съобщения за връщане към AI.
     *
     * @param array $messages
     *
     * @return array
     */
    protected static function uniqueCleanMessages($messages)
    {
        $res = array();
        foreach ((array) $messages as $msg) {
            $msg = (string) $msg;
            if (!isset(self::$cleanedMessages[$msg])) {
                $msg = aida_utility_Text::clean(tr($msg));
                if (!strlen($msg)) {
                    continue;
                }
                $msg = str::limitLen($msg, 1000);
                // Съобщенията се съединяват с интервал; без точка две грешки се четат като едно изречение
                if (!preg_match('/[.!?:;…]$/u', $msg)) {
                    $msg .= '.';
                }
                self::$cleanedMessages[$msg] = true;
            }
            $res[$msg] = $msg;
        }

        return array_values($res);
    }


    /**
     * Почистените съобщения като един текст за aiToolErrorText()/aiToolWarningText(): техният tr() реже
     * отвесните черти от съдържанието (set(1|2, ...)), затова те минават като ентитет, който cleanText() връща
     *
     * @param array $messages
     *
     * @return string
     */
    protected static function cleanMessagesText($messages)
    {
        return str_replace('|', '&#124;', implode(' ', self::uniqueCleanMessages($messages)));
    }


    /**
     * Стъпка от симулацията или записа за дебъг лога (виж aida_Commands::$trace): показва докъде
     * се е стигнало, когато процесът увисне
     *
     * @param core_Mvc|string $mvc
     * @param string          $message
     */
    protected static function trace($mvc, $message)
    {
        if (aida_Commands::$trace) call_user_func(aida_Commands::$trace, 'createDoc ' . (is_object($mvc) ? get_class($mvc) : (string) $mvc) . ': ' . $message);
    }


    /**
     * Отказът на форма, която иска друг екран или избор на текущ обект; преди да е записано нещо.
     * Наследник може да го допълни
     *
     * @return array error, reason...
     */
    protected static function interrupted(core_exception_Redirect $redirect)
    {
        return aida_utility_CurrentContext::interrupt($redirect);
    }


    /**
     * Нормализира генериран текст, като пази непроменените части от оригинала
     */
    protected static function normalizeText($value, $original)
    {
        return aida_utility_GeneratedText::normalize($value, aida_utility_GeneratedText::getPreserved($original));
    }


    /**
     * Текст от HTML на форма или на драйвера ѝ
     */
    protected static function htmlToText($html)
    {
        $html = is_object($html) ? $html->getContent() : (string) $html;

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
    }


    /**
     * Какво пречи попълнената форма да се запише; null - може да се запише
     *
     * @return array|null error и reason или needsConfirmation и warnings
     */
    protected static function getSubmitProblem($form, $params, $mvc, $force)
    {
        $errors = self::collectFormMessages($form, 'error');
        if (!countR($errors)) {
            foreach (self::collectMissingMandatoryFields($form) as $fieldName => $caption) {
                $errors[] = "Missing required field '{$caption}' ({$fieldName}).";
            }
        }
        foreach (self::collectInvalidProvidedOptionValues($form, $params, $mvc) as $msg) {
            $errors[] = $msg;
        }
        if (countR($errors)) return array('error' => self::cleanMessagesText($errors), 'reason' => 'invalid_values');

        $warnings = self::collectFormMessages($form, 'warning');
        if (countR($warnings) && !$force) return array('needsConfirmation' => true, 'warnings' => self::cleanMessagesText($warnings));

        return self::isAiFormSubmitted($form) ? null
            : array('error' => 'the form was not successfully submitted. Check the required fields and the values in params.', 'reason' => 'not_submitted');
    }


    /**
     * Ключовете на отказ, с които извикването може да се повтори: изборът на текущ
     * обект или на стойност от екрана преди формата.
     *
     * @param array $sim резултат на симулация с error
     *
     * @return array
     */
    protected static function simulationGuidance($sim)
    {
        if (!isset($sim['current']) && !isset($sim['choices'])) {
            return array();
        }

        return array_intersect_key((array) $sim, array_flip(array('current', 'choices', 'instruction')));
    }


    /**
     * Репортва exception-а през системния механизъм.
     *
     * @param array $dump
     *
     * @return void
     */
    protected static function reportCreateDocException($dump)
    {
        try {
            if (function_exists('wp')) {
                wp('Грешка при симулиране на форма', $dump);
            }
        } catch (core_exception_Redirect $ignore) {
            throw $ignore;
        } catch (Throwable $ignore) {
        }
    }


    /**
     * Връща подробен debug текст за изключение при подготовка или запис на форма.
     *
     * Ако заявката има debugCreateDoc=1, прави bp() с пълния dump, за да се
     * види expect контекстът директно в debug екрана. Иначе връща съкратен,
     * но достатъчно информативен текст към извикващия.
     *
     * @param Throwable $e
     * @param string    $stage
     *
     * @return string
     */
    public static function debugExceptionMsg($e, $stage = '')
    {
        $dump = self::getExceptionDebugDump($e, $stage);

        $doBp = false;
        try {
            if (class_exists('Request') && Request::get('debugCreateDoc')) {
                $doBp = true;
            }
        } catch (core_exception_Redirect $ignore) {
            throw $ignore;
        } catch (Throwable $ignore) {
        }

        if ($doBp && function_exists('bp')) {
            bp($dump);
        } elseif (!self::$muteExceptionReport) {
            self::reportCreateDocException($dump);
        }

        $msg = isset($dump['message']) && strlen(trim($dump['message'])) ? $dump['message'] : get_class($e);
        $file = isset($dump['file']) ? basename($dump['file']) : '';
        $line = $dump['line'] ?? '';

        $res = $msg;
        if ($stage) {
            $res .= " | stage={$stage}";
        }
        if ($file || $line) {
            $res .= " | {$file}:{$line}";
        }

        // Аргументите на expect()/error() носят конкретиката (напр. името на
        // липсващ файл или клас) - без тях съобщението често е неизползваемо.
        // Даваме ги винаги, но кратко; пълният dump/trace е в лога.
        $expectArgs = self::expectArgsText($e);
        if ($expectArgs !== '') {
            $res .= ' | args=' . str::limitLen($expectArgs, 300);
        }

        // Откъде е извикано: първите смислени рамки от стека (без error/expect/
        // cls::*), за да е ясно КОЙ метод е подал лошата стойност.
        $at = self::exceptionTraceSummary($e);
        if ($at !== '') {
            $res .= ' | at=' . $at;
        }

        if ($doBp && !empty($dump['expectDump'])) {
            $expectTxt = aida_utility_Text::clean(print_r($dump['expectDump'], true));
            $res .= ' | expectDump=' . str::limitLen($expectTxt, 400);
        }

        return str::limitLen($res, 1000);
    }


    /**
     * Кратък стек: до 4 рамки "Class::method(File.php:line)" от кода, който е
     * довел до изключението, без служебните рамки (error, expect, bp, cls::*,
     * invoke). Празен низ, ако няма какво да се покаже.
     *
     * @param Throwable $e
     * @param int       $maxFrames
     *
     * @return string
     */
    protected static function exceptionTraceSummary($e, $maxFrames = 4)
    {
        try {
            if (!($e instanceof Throwable)) {
                return '';
            }
            $skipFunctions = array('error', 'expect', 'bp', 'wp', 'invoke', 'call_user_func', 'call_user_func_array');
            $skipClasses = array('cls', 'core_cls', 'core_baseclass');

            $frames = array();
            foreach ($e->getTrace() as $frame) {
                $fn = $frame['function'] ?? '';
                $class = $frame['class'] ?? '';
                if (in_array($fn, $skipFunctions, true) || in_array(strtolower($class), $skipClasses, true)) {
                    continue;
                }
                if ($class === '' && $fn === '') {
                    continue;
                }
                // Рамките от самата симулация вече не носят информация за причината
                if ($class !== '' && is_a($class, self::class, true)) {
                    break;
                }
                $where = '';
                if (!empty($frame['file'])) {
                    $where = '(' . basename($frame['file']) . (isset($frame['line']) ? ':' . $frame['line'] : '') . ')';
                }
                $frames[] = ($class !== '' ? $class . ($frame['type'] ?? '::') : '') . $fn . $where;
                if (countR($frames) >= $maxFrames) {
                    break;
                }
            }

            return str::limitLen(implode(' <- ', $frames), 400);
        } catch (core_exception_Redirect $ignore) {
            throw $ignore;
        } catch (Throwable $ignore) {
            return '';
        }
    }


    /**
     * Компактен текст на аргументите, подадени на expect()/error() (свойството
     * `dump` на core_exception_Expect). Празен низ, ако няма такива.
     *
     * @param Throwable $e
     *
     * @return string
     */
    protected static function expectArgsText($e)
    {
        try {
            if (!is_object($e) || !property_exists($e, 'dump')) {
                return '';
            }
            $args = $e->dump;
            if ($args === null || $args === array() || $args === '') {
                return '';
            }
            $flat = self::debugScalarizeValue($args, 2);
            if (is_array($flat)) {
                $parts = array();
                foreach ($flat as $k => $v) {
                    if (is_string($v)) {
                        $txt = $v;
                    } elseif (is_scalar($v) || $v === null) {
                        $txt = var_export($v, true);
                    } else {
                        $txt = json_encode($v, JSON_UNESCAPED_UNICODE);
                    }
                    $parts[] = (is_int($k) ? '' : "{$k}=") . $txt;
                }
                $flat = implode(', ', $parts);
            }

            return aida_utility_Text::clean((string) $flat);
        } catch (core_exception_Redirect $ignore) {
            throw $ignore;
        } catch (Throwable $ignore) {
            return '';
        }
    }


    /**
     * Прави структуриран dump на exception, включително protected/private
     * свойства чрез Reflection. При core_exception_Expect често там са
     * полезните данни от expect().
     *
     * @param Throwable $e
     * @param string    $stage
     *
     * @return array
     */
    protected static function getExceptionDebugDump($e, $stage = '')
    {
        $dump = array(
            'class'   => get_class($e),
            'stage'   => $stage,
            'message' => $e->getMessage(),
            'code'    => $e->getCode(),
            'file'    => $e->getFile(),
            'line'    => $e->getLine(),
            'trace'   => $e->getTraceAsString(),
        );

        $props = array();
        try {
            $ref = new ReflectionObject($e);
            do {
                foreach ($ref->getProperties() as $prop) {
                    $prop->setAccessible(true);
                    $name = $prop->getName();
                    if (array_key_exists($name, $props)) {
                        continue;
                    }
                    $props[$name] = self::debugScalarizeValue($prop->getValue($e), 3);
                }
                $ref = $ref->getParentClass();
            } while ($ref);
        } catch (core_exception_Redirect $ignore) {
            throw $ignore;
        } catch (Throwable $ignore) {
        }

        if (countR($props)) {
            $dump['expectDump'] = $props;
        }

        return $dump;
    }


    /**
     * Съкращава стойности за debug dump, за да не се върне огромен обект.
     *
     * @param mixed $value
     * @param int   $depth
     *
     * @return mixed
     */
    protected static function debugScalarizeValue($value, $depth = 2)
    {
        if ($depth <= 0) {
            if (is_object($value)) {
                return 'object(' . get_class($value) . ')';
            }
            if (is_array($value)) {
                return 'array(' . countR($value) . ')';
            }
            return $value;
        }

        if (is_scalar($value) || $value === null) {
            return $value;
        }

        if (is_array($value)) {
            $res = array();
            $i = 0;
            foreach ($value as $k => $v) {
                if ($i++ >= 20) {
                    $res['...'] = 'truncated';
                    break;
                }
                $res[$k] = self::debugScalarizeValue($v, $depth - 1);
            }

            return $res;
        }

        if (is_object($value)) {
            $res = array('__class' => get_class($value));
            $i = 0;
            foreach (get_object_vars($value) as $k => $v) {
                if ($i++ >= 20) {
                    $res['...'] = 'truncated';
                    break;
                }
                $res[$k] = self::debugScalarizeValue($v, $depth - 1);
            }

            return $res;
        }

        return (string) $value;
    }


    /**
     * Изчиства съобщението от изключение/текст от технически детайли.
     *
     * @param Throwable|string $e
     *
     * @return string
     */
    protected static function schemaCleanMsg($e)
    {
        if ($e instanceof Throwable) {
            $msg = $e->getMessage();
        } else {
            $msg = (string) $e;
        }
        if (!strlen(trim($msg ?? ''))) {
            $msg = 'The context is not applicable for this document';
        }

        return str::limitLen(strip_tags(tr((string) $msg)), 200);
    }


    /**
     * Връща структуриран отговор-грешка с човешко съобщение и машинна причина.
     *
     * @param string $msg
     * @param string $reason
     *
     * @return array
     */
    protected static function schemaErr($msg, $reason)
    {
        return array('error' => $msg, 'reason' => $reason);
    }
}
