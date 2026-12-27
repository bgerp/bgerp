<?php


/**
 * Лични настройки на основните списъци във вътрешната тема v2.
 * Работим само с колоните, които моделът и плъгините вече са разрешили.
 */
class core_ListSettings
{
    const DEFAULT_LINES = 3;


    public static function enabled($mvc)
    {
        return $mvc->listCellRows !== false && !Mode::isReadOnly() && !Mode::is('text', 'plain')
            && !Mode::is('renderForAI') && !Mode::is('exporting') && !Request::get('Export')
            && !Mode::is('noToolbar') && !Mode::is('noWrapper') && !Mode::get('dialogOpened')
            && !Mode::get('isReorder') && core_page_Wrapper::getInternalTheme() === 'core_page_InternalV2'
            && core_Users::getCurrent() > 0 && core_Users::isPowerUser();
    }


    /**
     * Тесният и широкият изглед имат различно място и често различни колони.
     */
    public static function getKey($mvc)
    {
        $prefix = Mode::is('screenMode', 'narrow') ? 'LVn_' : 'LVw_';

        return str::convertToFixedKey($prefix . cls::getClassName($mvc), 16, 11);
    }


    public static function load($mvc)
    {
        return core_Settings::fetchKeyNoMerge(self::getKey($mvc), core_Users::getCurrent());
    }


    /**
     * null оставя клетката непроменена, 0 показва целия текст и изключва старото свиване.
     */
    public static function getLines($name, $field, $defaults, $preferences)
    {
        $type = $field->type ?? null;
        $override = $defaults[$name] ?? null;
        if ($override === 0 || $override === false) {
            return 0;
        }

        if ($override === null && $type && !($type instanceof type_Varchar || $type instanceof type_Text
            || $type instanceof type_Blob || $type instanceof type_Keylist || $type instanceof type_Set
            || $type instanceof type_Key || $type instanceof type_Key2)) {
            return null;
        }
        if ($type instanceof type_Html || $type instanceof type_Time || $type instanceof type_Password
            || (!$type && in_array($name, array('state', 'status', 'actions'), true))
            || !empty($field->smartCenter)) {
            return null;
        }
        if (isset($preferences['lines'])) {
            return (int) $preferences['lines'];
        }
        if ($override === true) {
            return (int) ($type->viewrows ?? self::DEFAULT_LINES);
        }

        return (int) ($override ?? $type->params['viewrows'] ?? $defaults['*'] ?? self::DEFAULT_LINES);
    }


    /**
     * Прилага се след rightBeforeRenderListTable, включително за изчисляемите колони.
     */
    public static function apply($mvc, $data, $table)
    {
        $preferences = $data->listPreferences;
        $columns = array();
        foreach ($data->listFields as $name => $caption) {
            $field = $table->mvc->fields[$name] ?? null;
            if (!$caption || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $name)
                || isset($field->singleRow) || isset($table->mvc->rowToolsColumn[$name])) {
                continue;
            }

            $parts = is_array($caption) ? $caption : explode('->', (string) $caption);
            if (substr((string) reset($parts), 0, 1) === '@') {
                continue;
            }
            $labels = array();
            foreach ($parts as $part) {
                $label = trim(html_entity_decode(strip_tags(tr($part)), ENT_QUOTES, 'UTF-8'));
                if ($label !== '') {
                    $labels[] = $label;
                }
            }
            if (!$labels) {
                continue;
            }
            $columns[$name] = implode(' / ', $labels);
            $limit = self::getLines($name, $field, $mvc->listCellRows, $preferences);
            if ($limit !== null) {
                $table->cellPreviewRows[$name] = $limit;
            }
        }

        // Скриваме, без да добавяме полета от настройките. Новите колони остават видими.
        $hidden = array_intersect_key($columns, array_flip($preferences['hidden'] ?? array()));
        if (count($hidden) < count($columns)) {
            $data->listFields = array_diff_key($data->listFields, $hidden);
        }

        if (!$columns || empty($data->toolbar) || !($data->toolbar instanceof core_Toolbar)) {
            return;
        }

        // Подаваме само имената и заглавията, без данни от редовете или повторно изпълнение на списъка.
        $view = array(
            'key' => self::getKey($mvc),
            'user' => core_Users::getCurrent(),
            'columns' => $columns,
            'pageVar' => empty($data->fixedPageSize) ? ($data->pager->pageVar ?? null) : null,
            'preview' => !empty($table->cellPreviewRows),
        );
        if (count($columns) === 1 && !$view['pageVar'] && !$view['preview']) {
            return;
        }
        Request::setProtected('_listView');
        $url = toUrl(array($mvc, 'listSettings', '_listView' => $view, 'ret_url' => true));
        Request::removeProtected('_listView');
        // В папките „Настройки“ вече отваря настройките на самата папка.
        $caption = $data->toolbar->haveButton('Настройки') ? 'Изглед' : 'Настройки';
        $data->toolbar->addBtn($caption, $url, array(
            'id' => 'btnListSettings', 'row' => 2, 'order' => 90,
            'class' => 'fright', 'ef_icon' => 'img/16/customize.png', 'title' => 'Настройки на списъка',
        ));
    }


    /**
     * Една форма за текущия потребител, модел и ширина на екрана.
     */
    public static function edit($mvc)
    {
        Request::setProtected('_listView');
        $view = Request::get('_listView', false);
        $key = self::getKey($mvc);
        $userId = core_Users::getCurrent();
        expect(is_array($view) && $view['key'] === $key && $view['user'] === $userId);
        $retUrl = getRetUrl() ?: array($mvc, 'list');
        $prefs = self::load($mvc);
        $form = cls::get('core_Form');
        $form->formAttr['id'] = 'listSettingsForm';
        $form->title = 'Настройки на списъка|* – ' . tr($mvc->title);

        if ($view['pageVar']) {
            $form->FLD('perPage', 'enum(default=Автоматично,10=10,20=20,40=40,50=50,100=100,200=200)', 'caption=Записи на страница');
            $form->setDefault('perPage', $prefs['perPage'] ?? 'default');
        }
        if ($view['preview']) {
            $form->FLD('lines', 'enum(default=Автоматично,1=1,2=2,3=3,4=4,5=5,6=6,8=8,10=10,all=Без ограничение)', 'caption=Максимум редове в клетка');
            $form->setDefault('lines', isset($prefs['lines']) ? ($prefs['lines'] ?: 'all') : 'default');
        }
        $columns = $view['columns'];
        if (count($columns) > 1) {
            $form->FLD('columns', 'set(maxChars=60,translate=none)', 'caption=Видими колони');
            $form->setSuggestions('columns', $columns);
            $visible = array_diff(array_keys($columns), $prefs['hidden'] ?? array());
            $form->setDefault('columns', implode(',', $visible ?: array_keys($columns)));
        }
        $form->input();
        if ($form->isSubmitted()) {
            expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
            $new = $prefs;
            if ($form->cmd === 'reset') {
                $new = array();
            } else {
                if ($view['pageVar']) {
                    unset($new['perPage']);
                    if ($form->rec->perPage !== 'default') {
                        $new['perPage'] = (int) $form->rec->perPage;
                    }
                }
                if ($view['preview']) {
                    unset($new['lines']);
                    if ($form->rec->lines !== 'default') {
                        $new['lines'] = (int) $form->rec->lines;
                    }
                }
                if (count($columns) > 1) {
                    $selected = type_Set::toArray($form->rec->columns ?? null);
                    if (!array_intersect_key($columns, $selected)) {
                        $form->setError('columns', 'Изберете поне една колона');
                    }
                    // Пазим предпочитанията за колони, които текущият филтър е скрил.
                    $other = array_diff($prefs['hidden'] ?? array(), array_keys($columns));
                    $hidden = array_merge($other, array_keys(array_diff_key($columns, $selected)));
                    unset($new['hidden']);
                    if ($hidden) {
                        $new['hidden'] = $hidden;
                    }
                }
            }
            if ($form->isSubmitted()) {
                if ($new != $prefs) {
                    core_Settings::setValues($key, $new, $userId);
                }
                if (($new['perPage'] ?? null) != ($prefs['perPage'] ?? null)) {
                    unset($retUrl[$view['pageVar']], $retUrl['PerPage']);
                }

                return new Redirect($retUrl);
            }
        }

        $form->toolbar->addSbBtn('Запис', 'save', 'ef_icon=img/16/disk.png');
        $form->toolbar->addSbBtn('По подразбиране', 'reset', 'ef_icon=img/16/arrow_refresh.png');
        $form->toolbar->addBtn('Отказ', $retUrl, 'ef_icon=img/16/close-red.png');

        return $mvc->renderWrapping($form->renderHtml());
    }
}
