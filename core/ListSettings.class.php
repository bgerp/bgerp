<?php


/**
 * Лични настройки на основните списъци във вътрешната тема v2.
 * Работим само с колоните, които моделът и плъгините вече са разрешили.
 */
class core_ListSettings
{
    const DEFAULT_LINES = 3;

    const PAGE_SIZE_TYPE = 'enum(default=Автоматично,10=10,20=20,40=40,50=50,100=100,200=200)';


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
        // Моделът може да обедини изгледа със съществуващата форма за настройки.
        $target = $data->listSettingsTarget ?? null;
        if ($target && $data->toolbar->haveButton($target['button'])) {
            $view['pageVar'] = $data->pager->pageVar ?? null;
            $url = core_Settings::getModifyUrl($target['key'], $target['class'], $view['user'], $view);
            $data->toolbar->changeBtnUrl($target['button'], $url);

            return;
        }
        if (count($columns) === 1 && !$view['pageVar'] && !$view['preview']) {
            return;
        }
        $caption = $data->toolbar->haveButton('Настройки') ? 'Изглед' : 'Настройки';
        $data->toolbar->addBtn($caption, self::getEditUrl($mvc, $view), array(
            'id' => 'btnListSettings', 'row' => 2, 'order' => 90,
            'class' => 'fright', 'ef_icon' => 'img/16/customize.png', 'title' => 'Настройки на списъка',
        ));
    }


    public static function getEditUrl($mvc, $view, $retUrl = true)
    {
        Request::setProtected('_listView');
        $url = toUrl(array($mvc, 'listSettings', '_listView' => $view, 'ret_url' => $retUrl));
        Request::removeProtected('_listView');

        return $url;
    }


    /**
     * Приема само колоните от списъка на текущия потребител и режим на екрана.
     */
    public static function getView($mvc)
    {
        Request::setProtected('_listView');
        $view = Request::get('_listView', false);
        if (is_array($view) && ($view['key'] ?? null) === self::getKey($mvc)
            && ($view['user'] ?? null) === core_Users::getCurrent()) {
            return $view;
        }

        return null;
    }


    /**
     * Видимост и преглед на колоните в самостоятелна или обща форма.
     */
    public static function addColumnFields($form, $view, $prefs, $group = '')
    {
        if ($view['preview']) {
            $form->FLD('lines', 'enum(default=Автоматично,1=1,2=2,3=3,4=4,5=5,6=6,8=8,10=10,all=Без ограничение)', "caption={$group}Максимум редове в клетка");
            $form->setDefault('lines', isset($prefs['lines']) ? ($prefs['lines'] ?: 'all') : 'default');
        }
        $columns = $view['columns'];
        if (count($columns) > 1) {
            $form->FLD('columns', 'set(maxChars=60,translate=none)', "caption={$group}Видими колони");
            $form->setSuggestions('columns', $columns);
            $form->setDefault('columns', implode(',', self::visibleColumns($columns, $prefs)));
        }
    }


    private static function visibleColumns($columns, $prefs)
    {
        $names = array_keys($columns);

        return array_diff($names, $prefs['hidden'] ?? array()) ?: $names;
    }


    public static function readPreferences($form, $view, $prefs, $editPageSize = true)
    {
        $new = $prefs;
        foreach (array('perPage' => $editPageSize && $view['pageVar'], 'lines' => $view['preview']) as $field => $enabled) {
            if (!$enabled) {
                continue;
            }
            $value = $form->rec->{$field} ?? 'default';
            if ($value === 'default') {
                unset($new[$field]);
            } else {
                $new[$field] = (int) $value;
            }
        }
        $columns = $view['columns'];
        if (count($columns) > 1) {
            $selected = array_intersect_key($columns, type_Set::toArray($form->rec->columns ?? null));
            if (!$selected) {
                $form->setError('columns', 'Изберете поне една колона');
            }
            // Филтърът може временно да е оставил само скрити колони.
            if (array_keys($selected) === array_values(self::visibleColumns($columns, $prefs))) {
                return $new;
            }
            // Пазим предпочитанията за колони, които текущият филтър е скрил.
            $other = array_diff($prefs['hidden'] ?? array(), array_keys($columns));
            $hidden = array_merge($other, array_keys(array_diff_key($columns, $selected)));
            unset($new['hidden']);
            if ($hidden) {
                $new['hidden'] = $hidden;
            }
        }

        return $new;
    }


    public static function savePreferences($view, $prefs, $new, &$retUrl)
    {
        if ($new != $prefs) {
            core_Settings::setValues($view['key'], $new, $view['user']);
        }
        if (($new['perPage'] ?? null) != ($prefs['perPage'] ?? null)) {
            unset($retUrl[$view['pageVar']], $retUrl['PerPage']);
        }
    }


    /**
     * Една форма за текущия потребител, модел и ширина на екрана.
     */
    public static function edit($mvc)
    {
        $view = self::getView($mvc);
        expect($view);
        $retUrl = getRetUrl() ?: array($mvc, 'list');
        $prefs = self::load($mvc);
        $form = cls::get('core_Form');
        $form->formAttr['id'] = 'listSettingsForm';
        $form->title = 'Настройки на списъка|* – ' . tr($mvc->title);

        if ($view['pageVar']) {
            $form->FLD('perPage', self::PAGE_SIZE_TYPE, 'caption=Записи на страница');
            $form->setDefault('perPage', $prefs['perPage'] ?? 'default');
        }
        self::addColumnFields($form, $view, $prefs);
        $form->input();
        if ($form->isSubmitted()) {
            expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
            $new = $form->cmd === 'reset' ? array() : self::readPreferences($form, $view, $prefs);
            if ($form->isSubmitted()) {
                self::savePreferences($view, $prefs, $new, $retUrl);

                return new Redirect($retUrl);
            }
        }

        $form->toolbar->addSbBtn('Запис', 'save', 'ef_icon=img/16/disk.png');
        $form->toolbar->addSbBtn('По подразбиране', 'reset', 'ef_icon=img/16/arrow_refresh.png');
        $form->toolbar->addBtn('Отказ', $retUrl, 'ef_icon=img/16/close-red.png');

        return $mvc->renderWrapping($form->renderHtml());
    }
}
