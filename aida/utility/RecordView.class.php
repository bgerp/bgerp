<?php


/**
 * Единичният изглед на запис от менюто, който не е документ: prepareSingle() на модела (права,
 * скриване на цени, детайли) и полетата, с действията, позволени на потребителя.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_RecordView
{
    /**
     * Максимална дължина на стойност на поле
     */
    const MAX_VALUE_LENGTH = 1000;


    /**
     * Редове на страница на детайл по подразбиране - като при documents.get
     */
    const DEFAULT_DETAIL_PER_PAGE = 10;


    /**
     * Най-много редове на страница на детайл
     */
    const MAX_DETAIL_PER_PAGE = 100;


    /**
     * Записът, ако потребителят може да го разглежда
     *
     * @param string      $type
     * @param int         $id
     * @param int         $page    страница на детайлите, от 1
     * @param int         $perPage
     * @param string|null $tab     само този таб
     *
     * @return array type, id, actions, expectedVersion, url, folderId (на контрагент) и record (виж render()) или ['error' => ..., 'reason' => ...]
     */
    public static function read($type, $id, $page = 1, $perPage = self::DEFAULT_DETAIL_PER_PAGE, $tab = null)
    {
        $target = aida_utility_RecordAccess::resolve($type, $id);
        if (isset($target->error)) return (array) $target;
        $mvc = $target->mvc;
        $rec = $target->rec;
        if (!$mvc->haveRightFor('single', $rec)) {

            return array('error' => "You do not have rights to view {$mvc->className} #{$target->id}.", 'reason' => 'no_rights');
        }
        if ($page < 1 || $perPage < 1 || $perPage > self::MAX_DETAIL_PER_PAGE) {

            return array('error' => 'page must be a positive integer; perPage must be an integer from 1 to ' . self::MAX_DETAIL_PER_PAGE . '.');
        }
        if ($tab !== null && !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $tab)) {

            return array('error' => 'tab must be a detail tab name from the record.');
        }

        $backupVars = Request::$vars;
        $modeDepth = count(Mode::$stack);
        Mode::push('textDateFormat', 'Y-m-d');
        // Като при документите: richtext като bbCode с [file=...], файловете и хинтовете във вида за модела
        Mode::push('renderForLlm', true);
        try {
            $record = self::render($mvc, $rec, $page, $perPage, $tab);
        } finally {
            while (count(Mode::$stack) > $modeDepth) Mode::pop();
            Request::$vars = $backupVars;
        }
        if (isset($record['error'])) return $record;
        $mvc->logRead('Виждане от AI', $target->id);

        $res = array(
            'type'            => $mvc->className,
            'id'              => $target->id,
            'actions'         => aida_utility_RecordAccess::getActions($mvc, $rec),
            'expectedVersion' => aida_utility_RecordAccess::getVersion($rec),
        );
        $url = aida_utility_RecordAccess::getSingleUrl($mvc, $target->id);
        if ($url !== '') $res['url'] = $url;
        if (($mvc instanceof crm_Companies || $mvc instanceof crm_Persons) && !empty($rec->folderId)) $res['folderId'] = (int) $rec->folderId;

        return $res + array('record' => $record);
    }


    /**
     * Richtext в renderForLlm е ескейпнат bbCode: връща се суров, с редовете и отрязан до MAX_VALUE_LENGTH
     *
     * @param mixed $value
     *
     * @return string
     */
    protected static function richText($value)
    {
        $value = ($value instanceof core_ET) ? $value->getContent() : (string) $value;
        $value = trim(str_replace(array("\r\n", "\r"), "\n", html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if (mb_strlen($value) > self::MAX_VALUE_LENGTH) {
            $value = mb_substr($value, 0, self::MAX_VALUE_LENGTH - 1) . '…';
        }

        return str_replace("\n", "\n  ", $value);
    }


    /**
     * Полетата и детайлите: core_Master минава през prepareSingle(), останалите през recToVerbal()
     *
     * @return array title, fields (caption, key, value), sections (title, name и таблица header/rows, text или empty; pages - показана
     *               и последна страница на всеки пейджър) и tabs (name, caption, shown)
     */
    protected static function render($mvc, $rec, $page, $perPage, $tab = null)
    {
        $data = new stdClass();
        $tabs = array();
        if ($mvc instanceof core_Master) {
            $data = self::prepareSingle($mvc, $rec, $perPage, array(), $tab);
            $tabs = self::getDetailTabs($data);
            if ($tab !== null && !isset($tabs[$tab])) {
                $names = countR($tabs) ? implode(', ', array_keys($tabs)) : 'none';

                return array('error' => "{$mvc->className} has no detail tab {$tab}. Tabs: {$names}.", 'reason' => 'invalid_tab');
            }
            // Детайлите са известни след подготовката (хуковете може да ги сменят), а страницата им - по името им
            if ($page > 1) {
                $pageVars = array();
                foreach (arr::make($data->details ?? null) as $var => $class) {
                    $pageVars[core_Pager::getPageVar($mvc->className, $rec->id, $class)] = $page;
                    // Пейджърите в данните на детайла (под-таблици, историята на таба...) със собствена променлива
                    foreach (self::getPagers($data->{$var} ?? null) as $pager) {
                        $pageVar = $pager->pageVar ?? null;
                        if (is_string($pageVar) && $pageVar !== '') $pageVars[$pageVar] = $page;
                    }
                }
                $data = self::prepareSingle($mvc, $rec, $perPage, $pageVars, $tab);
            }
            $fields = arr::make($data->singleFields ?? array(), true);
            $row = $data->row ?? new stdClass();
        } else {
            $fields = array();
            foreach ($mvc->selectFields("#single != 'none'") as $name => $field) {
                $fields[$name] = $field->caption ?? $name;
            }
            $row = $mvc->recToVerbal($rec, array_keys($fields));
        }

        $title = aida_utility_ListView::cellText($mvc->getTitleById($rec->id, false));
        $res = array('title' => tr($mvc->singleTitle ?? $mvc->title ?? $mvc->className) . ($title !== '' ? ": {$title}" : ''),
            'fields' => array(), 'sections' => array(), 'tabs' => array());
        // plg_ExpandInput: показва се избраното във формата, без разгънатото копие и индекса му
        if (!empty($mvc->expandFieldName) && !empty($mvc->expandInputFieldName)) {
            unset($fields[$mvc->expandFieldName], $fields[$mvc->expandFieldName . '36']);
        }
        foreach ($fields as $name => $caption) {
            $field = $mvc->fields[$name] ?? null;
            if (!is_string($name) || $name === '' || $name[0] === '_' || (is_object($field) && aida_utility_ListView::isSensitive($name, $field, $mvc))) continue;
            $value = aida_utility_ListView::cellText($row->{$name} ?? '', self::MAX_VALUE_LENGTH);
            if ($value !== '' && $value !== aida_utility_ListView::HIDDEN_CELL && is_object($field) && ($field->type instanceof type_Richtext)) {
                $value = self::richText($row->{$name});
            }
            if ($value === '') continue;
            $key = $name;
            // Обект по клас и ид (напр. източникът на серия етикети): без класа ид-то не казва нищо
            $objectKey = null;
            if ($name === 'objectId' && $value !== aida_utility_ListView::HIDDEN_CELL && (($mvc->fields['classId']->type ?? null) instanceof type_Class)) {
                $objectKey = aida_utility_References::objectKey($rec->classId ?? null, $rec->objectId ?? null);
            }
            if ($objectKey !== null) {
                $key = "{$name}={$objectKey}";
            } elseif ($value !== aida_utility_ListView::HIDDEN_CELL) {
                $target = aida_utility_References::getTarget(is_object($field) ? $field->type : null);
                $refs = aida_utility_References::format($target, $rec->{$name} ?? null);
                if ($refs !== null) {
                    $key = trim("{$name}={$refs} " . aida_utility_References::label($target));
                }
            }
            $res['fields'][] = array('caption' => aida_utility_ListView::captionText($caption), 'key' => $key, 'value' => $value);
        }

        $shown = array();
        foreach (arr::make($data->details ?? null) as $var => $class) {
            // При поискан таб от табовете се показва само той
            if ($tab !== null && isset($tabs[$var]) && $var !== $tab) continue;
            $detail = $data->{$var} ?? null;
            if (!is_object($detail)) continue;
            $Detail = $mvc->{$var} ?? null;
            if (is_array($detail->rows ?? null)) {
                $caption = is_object($Detail) ? tr($Detail->title ?? $class) : $class;
                $sections = self::renderTable($detail, is_object($Detail) ? $Detail : null, $caption, $class, $page, $perPage);
            } else {
                // Детайл от няколко таблици (напр. Ресурси: оборудване и оператори), всяка със свой страньор
                $sections = array();
                foreach (self::getSubTables($detail) as $name => $sub) {
                    $SubMvc = $sub->listTableMvc ?? $sub->mvc ?? null;
                    $SubMvc = ($SubMvc instanceof core_Mvc) ? $SubMvc : null;
                    $subClass = $SubMvc ? $SubMvc->className : "{$class}.{$name}";
                    $subCaption = $SubMvc ? tr($SubMvc->title ?? $SubMvc->className) : $subClass;
                    $sections = array_merge($sections, self::renderTable($sub, $SubMvc, $subCaption, $subClass, $page, $perPage));
                }
            }
            // Поисканият таб без таблица (напр. Права, История) - както го рендира единичният изглед
            if (!$sections && $var === $tab) {
                $sections = self::renderTab($mvc, $var, $class, $detail);
            }
            if (!$sections) continue;
            $res['sections'] = array_merge($res['sections'], $sections);
            $shown[$var] = true;
        }
        if ($tab !== null && !isset($shown[$tab])) {
            $res['sections'][] = array('title' => $tabs[$tab], 'name' => $tab, 'empty' => true);
            $shown[$tab] = true;
        }

        // Табовете се изброяват, за да може да се поиска и онзи, който не е подготвен без избор
        foreach ($tabs as $name => $caption) {
            $res['tabs'][] = array('name' => $name, 'caption' => $caption, 'shown' => isset($shown[$name]));
        }

        return $res;
    }


    /**
     * Таблицата на детайл с показаната и последната ѝ страница; празен списък - няма редове
     */
    protected static function renderTable($detail, $Detail, $caption, $class, $page, $perPage)
    {
        $columns = aida_utility_ListView::listColumns($detail->listFields ?? array());
        if (!countR($columns)) return array();

        $rows = $detail->rows;
        $pager = $detail->pager ?? $detail->Pager ?? null;
        if ($pager instanceof core_Pager) {
            // Страницата, която pager-ът действително показа: отвъд последната той показва последната
            $shown = max(1, (int) $pager->getPage());
            $pages = max(1, (int) $pager->getPagesCount());
        } else {
            $pages = max(1, (int) ceil(countR($rows) / $perPage));
            $shown = min($page, $pages);
            $rows = array_slice($rows, ($shown - 1) * $perPage, $perPage, true);
        }
        if (!countR($rows)) return array();

        $targets = array();
        foreach (array_keys($columns) as $name) {
            $DetailField = is_object($Detail) ? ($Detail->fields[$name] ?? null) : null;
            $targets[$name] = aida_utility_References::getTarget(is_object($DetailField) ? $DetailField->type : null);
            $columns[$name] = aida_utility_References::caption($targets[$name], $columns[$name]);
        }
        $detailRecs = is_array($detail->recs ?? null) ? $detail->recs : array();
        $body = array();
        foreach ($rows as $id => $detailRow) {
            $cells = aida_utility_ListView::rowCells($detailRow, $columns, self::MAX_VALUE_LENGTH);
            $detailRec = $detailRecs[$id] ?? null;
            foreach (array_keys($columns) as $i => $name) {
                if (is_object($detailRec)) {
                    $cells[$i] = aida_utility_References::cell($targets[$name], $detailRec->{$name} ?? null, $cells[$i]);
                }
            }
            $body[] = array_merge(array((string) $id), $cells);
        }

        return array(array('title' => $caption, 'name' => $class, 'header' => array_merge(array('id'), array_values($columns)), 'rows' => $body,
            'pages' => array(array('shown' => $shown, 'last' => $pages))));
    }


    /**
     * Таб на детайл през render метода му, превърнат от HTML в Markdown; празен списък - няма съдържание
     */
    protected static function renderTab($mvc, $var, $class, $detail)
    {
        $Detail = $mvc->{$var} ?? null;
        $method = ($var == $class) ? 'renderDetail' : 'render' . $var;
        if (!is_object($Detail) || !is_callable(array($Detail, $method))) return array();
        $html = $Detail->{$method}($detail);
        $html = ($html instanceof core_ET) ? $html->getContent() : (string) $html;
        $markdown = trim(aida_utility_DocumentContent::convertHtmlToLlmMarkdown(self::removeActionLinks($html)));
        if ($markdown === '') return array();
        $caption = $detail->TabCaption ?? $var;
        $caption = ($caption instanceof core_ET) ? $caption->getContent() : tr($caption);

        $pages = array();
        foreach (self::getPagers($detail) as $pager) {
            $pages[] = array('shown' => max(1, (int) $pager->getPage()), 'last' => max(1, (int) $pager->getPagesCount()));
        }

        return array(array('title' => trim(strip_tags($caption)), 'name' => $var, 'text' => $markdown, 'pages' => $pages));
    }


    /**
     * Табовете на детайлите от подготвения изглед: име => заглавие
     */
    protected static function getDetailTabs($data)
    {
        $tabs = array();
        foreach (arr::make($data->details ?? null) as $var => $class) {
            $detail = $data->{$var} ?? null;
            $caption = is_object($detail) ? ($detail->TabCaption ?? null) : null;
            if (empty($caption) || !empty($detail->disabled) || ($detail->Order ?? null) === -1) continue;
            $caption = ($caption instanceof core_ET) ? $caption->getContent() : tr($caption);
            $tabs[$var] = trim(strip_tags($caption));
        }

        return $tabs;
    }


    /**
     * Маха линковете към други екрани и действия (Още..., Добавяне...): в текста те остават само надпис
     * без данни; единичните изгледи (профили, документи) и файловете остават
     */
    protected static function removeActionLinks($html)
    {
        return preg_replace_callback('/<a\b[^>]*\bhref="[^"]*?\/([A-Za-z0-9]+_[A-Za-z0-9_]+)\/([A-Za-z]+)(?:[\/?#][^"]*)?"[^>]*>.*?<\/a>/su', function ($m) {
            $act = strtolower($m[2]);
            $keep = ($act === 'single') || (stripos($m[1], 'fileman_') === 0);

            return $keep ? $m[0] : '';
        }, $html);
    }


    /**
     * Пейджърите на детайла: неговият и тези в данните му от първо ниво
     */
    protected static function getPagers($detail)
    {
        $res = array();
        if (!is_object($detail)) return $res;
        $holders = array($detail);
        foreach (get_object_vars($detail) as $name => $value) {
            if (in_array($name, array('masterData', 'masterMvc'), true) || !is_object($value) || $value instanceof core_BaseClass) continue;
            $holders[] = $value;
        }
        foreach ($holders as $holder) {
            foreach (array('pager', 'Pager') as $name) {
                $pager = $holder->{$name} ?? null;
                if ($pager instanceof core_Pager && !in_array($pager, $res, true)) $res[] = $pager;
            }
        }

        return $res;
    }


    /**
     * Под-таблиците на детайл без собствени редове: данни с редове, полета и модел на таблицата
     */
    protected static function getSubTables($detail)
    {
        $res = array();
        if (!is_object($detail) || is_array($detail->rows ?? null)) return $res;
        foreach (get_object_vars($detail) as $name => $value) {
            if (in_array($name, array('masterData', 'masterMvc'), true) || !is_object($value) || $value instanceof core_BaseClass) continue;
            if (is_array($value->rows ?? null) && is_array($value->listFields ?? null)) {
                $res[$name] = $value;
            }
        }

        return $res;
    }


    /**
     * prepareSingle() като в act_Single(), с id, размера на страницата и страниците на детайлите в Request
     */
    protected static function prepareSingle($mvc, $rec, $perPage, $pageVars, $tab = null)
    {
        Request::$vars = array();
        $vars = array('id' => $rec->id, 'PerPage' => $perPage) + $pageVars;
        // Някои табове (напр. Ресурси на център на дейност) подготвят данни само ако са избрани
        if ($tab !== null) {
            $vars['Tab'] = $tab;
        }
        Request::push($vars);

        $data = new stdClass();
        $data->rec = clone $rec;
        $data->details = arr::make($mvc->details ?? null);
        $mvc->prepareSingle($data);

        return $data;
    }
}
