<?php


/**
 * Вградени обекти от мултимедийната библиотека към разговор: видове, форма, създаване, преглед и редакция.
 * Връща данни. Разговорът се подава от викащия, а правата са на текущия потребител.
 *
 * @category  bgerp
 * @package   aida
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_EmbeddedMedia extends aida_utility_FormSimulation
{
    const CONTEXT_PREFIX = 'embeddedMedia:';


    /**
     * Папка за снимките на диаграми във временната папка на системата
     */
    const IMAGE_DIR = 'aidaMedia';


    /**
     * Разрешените видове обекти. За стандартен драйвер е достатъчен ключ и class.
     * aliases свързва кратките аргументи с полета от формата, а jsonFields приема структурирани данни.
     */
    public static $drivers = array(
        'video' => array(
            'class' => 'mejs_VideoDriver',
            'aliases' => array('title' => 'mediaTitle', 'fileHandle' => 'source1'),
        ),
        'chart' => array(
            'class' => 'chartjs_ChartDriver',
            'aliases' => array('title' => 'chartTitle', 'chartType' => 'chartType', 'data' => 'chartData'),
            'jsonFields' => array(
                'chartData' => 'For line/bar supply labels (1-200 strings) and values (1-16 named series of finite numbers, one per label). For pie supply info (1-200 named nonnegative numbers with a positive total).',
            ),
        ),
    );


    /**
     * Разговорът и библиотеката
     *
     * @param array|callable|null $conversation classId и objectId на разговора или error и reason
     *
     * @return array mvc и access или error и reason
     */
    protected static function getContext($conversation)
    {
        if (is_callable($conversation)) $conversation = call_user_func($conversation);
        if (isset($conversation['error'])) return $conversation;
        if (empty($conversation['classId']) || empty($conversation['objectId'])) return self::refuse('Embedded objects are saved in a conversation, and there is none here.', 'not_available');
        if (!core_Packs::isInstalled('cms')) return self::refuse('The multimedia library package is unavailable.', 'not_available');

        return array('mvc' => cls::get('cms_Library'),
            'access' => (object) array('classId' => (int) $conversation['classId'], 'objectId' => (int) $conversation['objectId']));
    }


    protected static function refuse($message, $reason = 'invalid_params')
    {
        return array('error' => $message, 'reason' => $reason);
    }


    /**
     * Изпълнява едно действие
     *
     * @param array               $params
     * @param array|callable|null $conversation виж getContext()
     *
     * @return array
     */
    public static function run($params, $conversation)
    {
        $action = $params['action'] ?? 'create';
        if (!in_array($action, array('list', 'describe', 'create', 'get', 'objects', 'edit', 'image'), true)) {
            return array('error' => 'Unknown media action. Use list, describe, create, objects, get, edit or image.', 'reason' => 'invalid_params');
        }
        $context = self::getContext($conversation);
        if (isset($context['error'])) return $context + array('action' => $action, 'stage' => 'context');
        $mvc = $context['mvc'];
        $access = $context['access'];
        // По-стара библиотека няма достъп по таг
        if (in_array($action, array('get', 'objects', 'image', 'edit'), true) && !method_exists($mvc, 'getVisibleEmbedded')) {
            return array('error' => "{$action}: the installed multimedia library cannot look media up by tag. Update the bgerp code first.", 'reason' => 'not_available', 'action' => $action, 'stage' => 'context');
        }
        if (in_array($action, array('get', 'objects', 'image'), true)) {
            $allowed = $action === 'objects' ? array('action', 'limit', 'beforeId') : array('action', 'tag');
            $extra = array_diff_key(array_filter($params, function ($v) { return $v !== null; }), array_flip($allowed));
            if ($extra) return array('error' => $action . ' does not accept ' . mb_substr(implode(', ', array_keys($extra)), 0, 128) . '.', 'reason' => 'invalid_params');
            if ($action === 'objects') return self::listObjects($mvc, $access, $params);
            $rec = self::recordByTag($params, $action);
            if (is_array($rec)) return $rec;

            if ($action === 'image') return self::objectImage($rec);

            return self::readObject($mvc, $rec, $access);
        }

        if ($action === 'edit') {
            $result = self::withConversationLock($access, function () use ($mvc, $access, $params) {
                $existing = self::recordByTag($params, 'edit');
                if (is_array($existing)) return $existing;
                $type = self::objectType($existing);
                $reason = self::editRestriction($mvc, $existing, $access, $type);
                if ($reason !== null) return array('error' => $reason, 'reason' => 'no_rights', 'stage' => 'edit permission');
                if (isset($params['type']) && $params['type'] !== $type) return array('error' => 'The driver of an existing object cannot be changed.', 'reason' => 'fixed_at_creation');
                unset($params['tag']);
                $params['type'] = $type;
                $item = self::$drivers[$type] + array('id' => (int) ($existing->driverClass ?? 0));

                return self::runFormAction($mvc, $access, $params, array($type => $item), $existing);
            });
        } else {
            // Правото за добавяне зависи от разговора и драйвера, затова се проверява по типове.
            $drivers = self::availableDrivers($mvc, $access);
            if (!$drivers) {
                return array('error' => 'No media type is available here: the enabled drivers are not installed or the current user cannot add them in this conversation.', 'reason' => 'no_rights', 'action' => $action, 'stage' => 'permission');
            }
            $result = self::runFormAction($mvc, $access, $params, $drivers);
        }

        return isset($result['error']) ? $result + array('action' => $action) : $result;
    }


    private static function runFormAction($mvc, $access, $params, $drivers, $existing = null)
    {
        $action = $params['action'] ?? 'create';
        if ($action === 'list') {
            if (array_filter(array_diff_key($params, array('action' => true)), function ($value) { return $value !== null; })) {
                return array('error' => 'list accepts only action.', 'reason' => 'invalid_params');
            }
            $types = array();
            foreach ($drivers as $type => $item) $types[] = array('type' => $type, 'title' => $item['title']);

            return array('types' => $types);
        }
        $type = $params['type'] ?? null;
        if (!is_string($type) || !isset($drivers[$type])) return array('error' => 'Unknown or unavailable library type. Use action=list for the available type codes.', 'reason' => 'invalid_type');
        $item = $drivers[$type];
        $fields = $params['fields'] ?? array();
        if ($fields instanceof stdClass) $fields = (array) $fields;
        if (!is_array($fields) || ($fields && array_values($fields) === $fields)) return array('error' => 'fields must be an object with field names returned by describe.', 'reason' => 'invalid_params');
        $aliases = $item['aliases'] ?? array();
        foreach (array_diff_key($params, array_flip(array('action', 'type', 'fields'))) as $key => $value) {
            if ($value === null) continue;
            if (!isset($aliases[$key])) return array('error' => "Unknown parameter for {$type}: " . mb_substr($key, 0, 100), 'reason' => 'invalid_params');
            $field = $aliases[$key];
            if (array_key_exists($field, $fields)) return array('error' => "Provide {$field} only once.", 'reason' => 'invalid_params');
            $fields[$field] = $value;
        }
        if ($existing && !$fields) return array('error' => 'No driver fields were supplied for editing.', 'reason' => 'invalid_params');
        foreach (($item['jsonFields'] ?? array()) as $field => $description) {
            if (!array_key_exists($field, $fields)) continue;
            $value = $fields[$field];
            if (!($value instanceof stdClass) && (!is_array($value) || array_values($value) === $value)) {
                return array('error' => "{$field} must be a structured JSON object.", 'reason' => 'invalid_params');
            }
            $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false) return array('error' => "{$field}: " . json_last_error_msg(), 'reason' => 'invalid_params');
            $fields[$field] = $json;
        }
        $titleField = $aliases['title'] ?? null;
        if ($titleField && isset($fields[$titleField])) {
            if (!is_string($fields[$titleField])) return array('error' => "{$titleField} must be text.", 'reason' => 'invalid_params');
            $fields[$titleField] = aida_utility_GeneratedText::normalize($fields[$titleField]);
        }

        return self::runIsolatedForm(function () use ($mvc, $item, $access, $type, $action, $fields, $existing) {
            return self::handleForm($mvc, $item, $access, $type, $action, $fields, $existing);
        }, array('embeddedMediaAccess' => $access));
    }


    private static function readObject($mvc, $rec, $access)
    {
        $summary = self::objectSummary($mvc, $rec, $access);
        $item = self::$drivers[$summary['type'] ?? ''] ?? array();
        $prepared = self::prepareDriverForm($mvc, $rec->driverClass ?? null, array(), $rec);
        if (isset($prepared['error'])) return $prepared + array('action' => 'get', 'stage' => 'preparing the driver form');
        $fields = array();
        $driverFields = $mvc->getDriverFields($mvc->getDriver($rec), false, true);
        foreach (array_intersect_key($driverFields, $prepared['visible']) as $name => $field) {
            $value = $rec->{$name} ?? null;
            if (isset($item['jsonFields'][$name]) && $value !== null) {
                $value = json_decode($value);
                if (!$value instanceof stdClass) return array('error' => "get: stored {$name} is not a JSON object.", 'reason' => 'failed');
            } elseif (($field->type ?? null) instanceof fileman_type_Files) {
                $handles = array();
                foreach (keylist::toArray($value ?? '') as $id) $handles[] = fileman_Files::fetchField((int) $id, 'fileHnd');
                $value = $handles;
            }
            $fields[$name] = $value;
        }

        return $summary + array('fields' => $fields);
    }


    private static function objectImage($rec)
    {
        $class = cls::getClassName($rec->driverClass ?? null);
        if ($class === 'mejs_VideoDriver') {
            $fh = !empty($rec->source1) ? $rec->source1 : ($rec->source2 ?? null);
            if (!$fh) return array('error' => 'image: the video has no source file for frame extraction.', 'reason' => 'not_supported');

            return array('action' => 'image', 'fileHandle' => $fh, 'time' => 0);
        }
        if ($class !== 'chartjs_ChartDriver') return array('error' => 'image: only chart and video objects have an image preview.', 'reason' => 'not_supported');
        if (!core_Packs::isInstalled('chromephp')) return array('error' => 'image: chart capture requires the chromephp package, which is not installed.', 'reason' => 'not_available');
        if (!chromephp_Setup::loadLibrary()) return array('error' => 'image: the configured chromephp Composer library is unavailable.', 'reason' => 'not_available');
        if (!chromephp_Browser::getBinPath()) return array('error' => 'image: chromephp could not find an executable Chrome or Chromium browser.', 'reason' => 'not_available');
        if (!method_exists('chartjs_ChartDriver', 'getSnapshotHtml') || !method_exists('chromephp_Browser', 'capturePng')) {
            return array('error' => 'image: the installed chartjs or chromephp code cannot capture a chart. Update the bgerp code first.', 'reason' => 'not_available');
        }
        $stage = 'preparing the chart HTML';
        try {
            $html = chartjs_ChartDriver::getSnapshotHtml($rec);
            $stage = 'capturing the rendered Chart.js canvas';
            $dir = EF_TEMP_PATH . '/' . self::IMAGE_DIR;
            core_Os::forceDir($dir);
            $path = $dir . '/chart-' . bin2hex(random_bytes(12)) . '.png';
            cls::get('chromephp_Browser')->capturePng($html, '#chartReady', $path);

            return array('action' => 'image', 'path' => $path, 'name' => 'chart.png', 'tag' => cms_Library::getEmbedTag($rec));
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
            $reason = $e instanceof UnexpectedValueException ? $e->getMessage() : get_class($e);
            return array('error' => "image: failed while {$stage} (" . mb_substr($reason, 0, 180) . ').', 'reason' => 'failed');
        }
    }


    private static function recordByTag($params, $action)
    {
        $tag = $params['tag'] ?? null;
        if (!is_string($tag) || mb_strlen($tag) > 140 || strpos($tag, '-') === false) {
            return array('error' => "{$action}: supply the exact [elm=...] tag or its name-code value.", 'reason' => 'invalid_params');
        }

        return cms_Library::getVisibleEmbedded($tag) ?: array('error' => "{$action}: no media with this tag is visible to the current user.", 'reason' => 'not_found');
    }


    /** Кодът на типа за Аида или null за драйвер извън разрешените. */
    private static function objectType($rec)
    {
        $class = cls::getClassName($rec->driverClass ?? null);
        foreach (self::$drivers as $type => $item) {
            if ($item['class'] === $class) return $type;
        }

        return null;
    }


    private static function editRestriction($mvc, $rec, $access, $type)
    {
        if ((int) ($rec->accessClassId ?? 0) !== $access->classId || (int) ($rec->accessObjectId ?? 0) !== $access->objectId) {
            return 'Only media from the current conversation can be edited.';
        }
        if ($type === null) return 'Aida cannot edit objects of this driver.';
        if (!isset($mvc->getAvailableDriverOptions()[$rec->driverClass ?? 0])) return 'The current user cannot select this driver.';
        if (!$mvc->haveRightFor('edit', $rec)) return 'The current user lacks library edit rights on this record.';

        return null;
    }


    private static function objectSummary($mvc, $rec, $access)
    {
        $type = self::objectType($rec);
        $titleField = self::$drivers[$type ?? '']['aliases']['title'] ?? 'title';
        $dialogId = (int) ($rec->accessClassId ?? 0) === $access->classId ? (int) ($rec->accessObjectId ?? 0) : null;
        $summary = array('tag' => $mvc->getEmbedTag($rec), 'type' => $type, 'title' => $rec->{$titleField} ?? $rec->name ?? '',
            'dialogId' => $dialogId, 'createdOn' => $rec->createdOn ?? null, 'editable' => self::editRestriction($mvc, $rec, $access, $type) === null);
        // Обект от друг драйвер се описва с четимото му име, не с името на класа.
        if ($type === null) $summary['driver'] = cls::getTitle(cls::getClassName($rec->driverClass ?? null));

        return $summary;
    }


    private static function listObjects($mvc, $access, $params)
    {
        $limit = $params['limit'] ?? 20;
        $before = $params['beforeId'] ?? null;
        if (!is_int($limit) || $limit < 1 || $limit > 100 || ($before !== null && (!is_int($before) || $before < 1))) {
            return array('error' => 'objects: limit must be an integer from 1 to 100 and beforeId a positive integer from the previous page.', 'reason' => 'invalid_params');
        }
        $query = $mvc->getQuery();
        $query->where(array("#accessClassId = [#1#] AND #createdBy = [#2#] AND #state = 'active'", $access->classId, (int) core_Users::getCurrent()));
        $query->orderBy('id', 'DESC');
        $query->show('id,name,tag');
        $query->limit($limit + 1);
        $objects = array();
        $lastVisible = null;
        do {
            $page = clone $query;
            if ($before !== null) $page->where(array('#id < [#1#]', $before));
            $count = 0;
            while ($row = $page->fetch()) {
                $count++;
                $before = (int) ($row->id ?? 0);
                $rec = cms_Library::getVisibleEmbedded($mvc->getEmbedTag($row));
                if (!$rec) continue;
                if (count($objects) === $limit) return array('objects' => $objects, 'nextBeforeId' => $lastVisible);
                $objects[] = self::objectSummary($mvc, $rec, $access);
                $lastVisible = $before;
            }
        } while ($count > $limit);

        return array('objects' => $objects, 'nextBeforeId' => null);
    }


    /** Пресичаме разрешените от Аида типове с реалния избор в библиотеката за този потребител. */
    private static function availableDrivers($mvc, $access)
    {
        $options = $mvc->getAvailableDriverOptions();
        $result = array();
        foreach (self::$drivers as $type => $item) {
            $id = (int) core_Classes::getId($item['class'], true);
            if (!$id || !isset($options[$id]) || !cls::load($id, true)) continue;
            $rec = (object) array('driverClass' => $id, 'accessClassId' => $access->classId, 'accessObjectId' => $access->objectId);
            if ($mvc->haveRightFor('add', $rec)) {
                $result[$type] = $item + array('id' => $id, 'title' => $options[$id]);
            }
        }

        return $result;
    }


    /** Подготвя само полета, разрешени от драйвера при текущите стойности на формата. */
    private static function prepareDriverForm($mvc, $driverId, $fields, $existing = null)
    {
        // Формата зарежда по id и трябва да използва прясно проверения запис, включително при паралелна редакция.
        if ($existing) $mvc->_cachedRecords[(int) ($existing->id ?? 0) . '|*'] = clone $existing;
        $ctx = $existing ? (object) array('recId' => (int) ($existing->id ?? 0), 'formMode' => 'edit', 'submitCmd' => 'save') : (object) array('inject' => array('driverClass' => $driverId, 'name' => 'aida-' . bin2hex(random_bytes(12))));
        $sim = self::simulateDocForm($mvc, $ctx);
        $provided = array();
        // При refresh се появяват нови полета. В Request влизат само вече предложени от формата ключове.
        while (!isset($sim['error'])) {
            $form = $sim['form'];
            $visible = array_diff_key(self::getFormInputFields($form), $mvc->fields);
            $next = array_intersect_key(array_diff_key($fields, $provided), $visible);
            if (!$next) break;
            foreach ($next as $key => $value) {
                $error = self::fieldInputError($visible[$key], $value);
                if ($error !== null) return array('error' => "{$key}: {$error}", 'reason' => 'invalid_params');
            }
            $errors = self::collectNonEditableParams($form, $next, $mvc);
            if ($errors) return array('error' => implode(' ', array_column($errors, 'message')), 'reason' => 'invalid_params');
            $provided += $next;
            $sim = self::simulateDocForm($mvc, $ctx, self::normalizeKeylistParams($mvc, $provided, $form));
        }
        if (isset($sim['error'])) return $sim;
        $unknown = array_diff_key($fields, $visible);
        if ($unknown) return array('error' => 'Fields outside the current driver form: ' . mb_substr(implode(', ', array_keys($unknown)), 0, 256), 'reason' => 'invalid_params');
        return array('ctx' => $ctx, 'form' => $form, 'visible' => $visible, 'params' => self::normalizeKeylistParams($mvc, $provided, $form));
    }


    /** Формата за опциите на поле по токен - със същия разговор, драйвер и текущи права. */
    public static function prepareOptionForm($handle, $params, $fieldName, $conversation)
    {
        $context = self::getContext($conversation);
        if (isset($context['error'])) return $context;
        $access = $context['access'];
        $parts = explode(':', $handle);
        if (count($parts) !== 3 || $parts[1] !== (string) $access->objectId) {
            return array('error' => 'The options token belongs to a different conversation.', 'reason' => 'invalid_context');
        }
        $mvc = $context['mvc'];
        foreach (self::availableDrivers($mvc, $access) as $item) {
            if ($parts[2] !== (string) $item['id']) continue;
            return self::runIsolatedForm(function () use ($mvc, $item, $params, $fieldName, $access) {
                $prepared = self::prepareDriverForm($mvc, $item['id'], $params);
                if (isset($prepared['error'])) return $prepared;
                if (!isset($prepared['visible'][$fieldName])) return array('error' => 'This field is no longer available.', 'reason' => 'field_gone');

                return array('form' => $prepared['form'], 'modes' => array('embeddedMediaAccess' => $access));
            }, array('embeddedMediaAccess' => $access));
        }

        return array('error' => 'The library driver is no longer available.', 'reason' => 'invalid_type');
    }


    private static function handleForm($mvc, $item, $access, $type, $action, $fields, $existing)
    {
        $prepared = self::prepareDriverForm($mvc, $item['id'], $fields, $existing);
        if (isset($prepared['error'])) return $prepared;
        $form = $prepared['form'];
        $params = $prepared['params'];
        $ctx = $prepared['ctx'];
        if ($action === 'describe') {
            $handle = self::CONTEXT_PREFIX . $access->objectId . ':' . $item['id'];
            $schema = self::buildTitledFieldsSchema($mvc, $form, 'cms_Library', $handle, $fields);
            $described = array_intersect_key($schema['fields'], $prepared['visible']);
            foreach (($item['jsonFields'] ?? array()) as $key => $description) {
                if (isset($described[$key])) {
                    $described[$key]['type'] = 'object';
                    $described[$key]['info'] = $description;
                    if (is_string($described[$key]['value'] ?? null)) $described[$key]['value'] = json_decode($described[$key]['value']);
                    unset($described[$key]['valueVerbal']);
                }
            }
            return array('type' => $type, 'title' => $item['title'], 'fields' => $described, 'aliases' => (object) ($item['aliases'] ?? array()));
        }

        $submit = self::simulateDocCreateForm($mvc, $ctx, $params, false, self::collectFormValuesForResubmit($form));
        if (isset($submit['error'])) return $submit;
        $form = $submit['form'];
        $errors = self::collectNonEditableParams($form, $params, $mvc);
        if ($errors) return array('error' => implode(' ', array_column($errors, 'message')), 'reason' => 'invalid_params');
        $problem = self::getSubmitProblem($form, $params, $mvc, false);
        if ($problem !== null) return isset($problem['error']) ? $problem : self::refuse($problem['warnings'] . ' The media was not saved.', 'form_warning');
        $rec = $form->rec;
        $name = $existing ? ($existing->name ?? null) : $ctx->inject['name'];
        $right = $existing ? 'edit' : 'add';
        if ((int) ($rec->id ?? 0) !== (int) ($existing->id ?? 0) || (int) ($rec->accessClassId ?? 0) !== $access->classId
            || (int) ($rec->accessObjectId ?? 0) !== $access->objectId || (int) ($rec->driverClass ?? 0) !== $item['id']
            || ($rec->name ?? null) !== $name || ($existing && ($rec->tag ?? null) !== ($existing->tag ?? null)) || !$mvc->haveRightFor($right, $rec)) {
            return array('error' => 'The submitted form failed the record identity or permission check. Nothing was saved.', 'reason' => 'no_rights');
        }
        if ($existing) {
            // Формата може да е попълнила нови defaults за по-стари записи.
            foreach (array_keys($fields) as $name) $existing->{$name} = $rec->{$name} ?? null;
            if (!$mvc->save($existing, 'driverRec')) return array('error' => 'The library could not save the updated driver fields.', 'reason' => 'not_saved');
            $mvc->logWrite('Редакция на мултимедия от Аида', $rec->id);

            return array('tag' => $mvc->getEmbedTag($rec), 'libraryId' => (int) $rec->id, 'type' => $type, 'edited' => true);
        }

        return self::withConversationLock($access, function () use ($mvc, $rec, $type) {
            return self::saveMedia($mvc, $rec, $type);
        });
    }


    /** Проверяваме и суровите хендъли: fileman_type_Files пропуска невалидни стойности при fromVerbal. */
    private static function fieldInputError($field, $value)
    {
        if ($value === null || $value === '') return null;
        $ft = $field->type ?? null;
        if ($ft instanceof fileman_FileType) {
            $values = array($value);
        } elseif ($ft instanceof fileman_type_Files) {
            if (!is_array($value) || array_values($value) !== $value) return 'Provide a list of file handles.';
            $values = $value;
        } elseif (is_array($value) && $ft instanceof type_Table) {
            foreach ($value as $row) {
                if (!is_array($row) || array_filter($row, function ($cell) { return $cell !== null && !is_scalar($cell); })) {
                    return 'Provide table rows with scalar cell values.';
                }
            }
            return null;
        } elseif (is_array($value) && self::isMultipleOptionField($field)) {
            return array_filter($value, function ($part) { return !is_scalar($part); }) ? 'Provide a list of selectable values.' : null;
        } else {
            return is_scalar($value) ? null : 'A scalar field value is required.';
        }
        foreach ($values as $fh) {
            $error = cms_Library::getEmbeddedFileError($fh, $ft->params['bucket'] ?? null);
            if ($error !== null) return $error;
        }

        return null;
    }


    private static function withConversationLock($access, $callback)
    {
        $lock = 'embeddedMedia_' . $access->classId . '_' . $access->objectId;
        if (!core_Locks::obtain($lock, 30, 3, 3)) return array('error' => 'Another media request is saving in this conversation. Retry shortly.', 'reason' => 'busy');
        try {
            return $callback();
        } finally {
            core_Locks::release($lock);
        }
    }


    private static function saveMedia($mvc, $rec, $type)
    {
        // Същите полета (включително подразбиращите се стойности), които embed_Manager::save_ ще опакова.
        $fieldNames = array_keys($mvc->getDriverFields($mvc->getDriver($rec)));
        $wanted = self::driverValues($fieldNames, (array) $rec);
        $query = $mvc->getQuery();
        $query->where(array("#accessClassId = [#1#] AND #accessObjectId = [#2#] AND #driverClass = [#3#] AND #state = 'active'",
            $rec->accessClassId, $rec->accessObjectId, $rec->driverClass));
        $query->show('id,name,tag,driverRec');
        while ($existing = $query->fetch()) {
            $stored = self::driverValues($fieldNames, (array) ($existing->driverRec ?? array()));
            if ($stored === $wanted && !empty($existing->tag)) break;
        }
        if ($existing) {
            $rec = $existing;
        } else {
            $newId = $mvc->save($rec, null, 'IGNORE');
            if (!$newId || empty($rec->tag)) return array('error' => 'The multimedia library could not save the new object under its generated name.', 'reason' => 'not_saved');
            $mvc->logWrite('Добавяне на мултимедия от Аида', $newId);
        }

        return array('tag' => $mvc->getEmbedTag($rec), 'libraryId' => (int) ($rec->id ?? 0), 'type' => $type, 'created' => !$existing);
    }


    private static function driverValues($names, $fields)
    {
        $values = array();
        foreach ($names as $name) {
            $value = $fields[$name] ?? null;
            $values[$name] = $value === '' ? null : $value;
        }
        // Сериализацията сравнява и стойностите на вложените обекти, независимо от инстанциите им.
        return serialize($values);
    }
}
