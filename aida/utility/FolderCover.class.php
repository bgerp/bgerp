<?php


/**
 * Данните на корицата на папка (фирма, лице, проект, склад...) с правата на текущия потребител.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_FolderCover
{
    // Служебни полета, които не носят данни за корицата
    const SKIPPED_FIELDS = array('id', 'folderId', 'searchKeywords', 'nameList');


    /** Контекст в токените за опции от формата за нова корица */
    const NEW_COVER_CONTEXT = 'newCover';


    /**
     * Дали класът е корица на папка (фирма, лице, проект...), а не документ
     */
    public static function isCoverClass($class)
    {
        $name = is_object($class) ? ($class->className ?? get_class($class)) : trim((string) $class);
        if ($name === '' || $name === 'doc_Folders' || !cls::load($name, true)) return false;

        return cls::haveInterface('doc_FolderIntf', $name) && !cls::haveInterface('doc_DocumentIntf', $name);
    }


    /**
     * Корица, която текущият потребител може да редактира (виж aida_utility_DocumentEdit::resolveEditableDoc())
     */
    public static function getEditable($folderHandle)
    {
        $target = aida_utility_Handles::getFolderCover($folderHandle);
        if (isset($target->error)) return $target;
        if (!$target->mvc->haveRightFor('edit', $target->rec)) {
            return (object) array('error' => "You do not have rights to edit the cover of {$target->handle}.", 'reason' => 'no_rights');
        }
        $target->formMode = 'edit';
        $target->submitCmd = 'save';
        $target->isCover = true;

        return $target;
    }


    /**
     * Корицата по хендъл на папка
     *
     * @param string $folderHandle
     *
     * @return array folder, class, id, kind (company, person или null), type, title, canEdit, tabs (null без единичен изглед с детайли),
     *               listings (условията по листване), similarNote, fields и resources; или грешка
     */
    public static function read($folderHandle)
    {
        if (trim($folderHandle) === '') return aida_Commands::error('invalid_params', 'Missing parameter "folderHandle"');
        $target = aida_utility_Handles::getFolderCover($folderHandle);
        if (isset($target->error)) return aida_Commands::error(($target->reason ?? null) === 'no_rights' ? 'forbidden' : 'not_found', $target->error);

        $Cover = $target->mvc;
        $rec = $target->rec;
        $fields = self::getFields($Cover, $rec);
        core_Lg::push('en');
        Mode::push('text', 'plain');
        // Като documents.get: richtext като bbCode с [file=...], файловете и хинтовете във вида за модела
        Mode::push('renderForLlm', true);
        try {
            $res = array(
                'folder' => array('id' => (int) $target->folderRec->id, 'handle' => $target->handle),
                'class' => $Cover->className,
                'id' => (int) $rec->id,
                'kind' => $Cover instanceof crm_Companies ? 'company' : ($Cover instanceof crm_Persons ? 'person' : null),
                'type' => tr($Cover->singleTitle ?? $Cover->title ?? ''),
                'title' => aida_utility_Text::clean($Cover->getTitleById($rec->id, false)),
                'canEdit' => (bool) $Cover->haveRightFor('edit', $rec),
                'tabs' => self::getTabs($Cover),
                'listings' => array(),
                // Корицата не минава през единичния изглед, затова дубликатите се добавят тук
                'similarNote' => ($Cover instanceof crm_Companies && method_exists('crm_Companies', 'getSimilarLlmNote')) ? (string) crm_Companies::getSimilarLlmNote($rec->id) : '',
            );
            if (cls::haveInterface('crm_ContragentAccRegIntf', $Cover)) {
                foreach (array(false, true) as $forPurchase) {
                    $listing = aida_utility_CustomerListing::getTerms($Cover->getClassId(), $rec->id, $forPurchase);
                    if ($listing) $res['listings'][] = $listing;
                }
            }
            $res['fields'] = self::getValues($Cover, $rec, $fields);
        } finally {
            Mode::pop('renderForLlm');
            Mode::pop('text');
            core_Lg::pop();
        }
        $res['resources'] = $res['kind'] ? array() : self::getResources($Cover, $rec);

        return $res;
    }


    /**
     * Попълнените полета от единичния изглед: име => поле
     */
    protected static function getFields($Cover, $rec)
    {
        $skipped = self::SKIPPED_FIELDS;
        // plg_ExpandInput: показва се избраното във формата, без разгънатото копие и индекса му
        if (!empty($Cover->expandFieldName) && !empty($Cover->expandInputFieldName)) {
            $skipped[] = $Cover->expandFieldName;
            $skipped[] = $Cover->expandFieldName . '36';
        }
        $fields = array();
        foreach ($Cover->selectFields("#single != 'none'") as $name => $field) {
            // type_Richtext и type_Table наследяват type_Blob, но са данни за потребителя
            $isBinary = ($field->type instanceof type_Blob) && !($field->type instanceof type_Richtext) && !($field->type instanceof type_Table);
            if (in_array($name, $skipped, true) || $isBinary) continue;
            $value = $rec->{$name} ?? null;
            if ($value === null || (is_scalar($value) && trim((string) $value) === '')) continue;
            $fields[$name] = $field;
        }

        return $fields;
    }


    /**
     * Полетата като текст: name, caption, value
     */
    protected static function getValues($Cover, $rec, $fields)
    {
        $res = array();
        $row = $Cover->recToVerbal($rec, array_keys($fields));
        foreach ($fields as $name => $field) {
            $value = trim(strip_tags((string) ($row->{$name} ?? '')));
            // В renderForLlm richtext е ескейпнат bbCode
            if ($field->type instanceof type_Richtext) $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($value === '') continue;
            // Групираните полета са "Група->Поле"; еднаквите части се показват веднъж
            $captions = array_unique(array_map(function ($part) {
                return tr(trim(ltrim($part, '@')));
            }, explode('->', (string) ($field->caption ?? $name))));
            $res[] = array('name' => $name, 'caption' => aida_utility_Text::clean(implode(' » ', $captions)), 'value' => str_replace(array("\r\n", "\r"), "\n", $value));
        }

        return $res;
    }


    /**
     * Имената на детайлите в единичния изглед, без подготовката им; null, ако няма
     */
    protected static function getTabs($Cover)
    {
        if (!($Cover instanceof core_Master)) return null;
        $details = arr::make($Cover->details ?? null);
        if (!$details) return null;

        return array_values(array_filter(array_keys($details), function ($alias) {
            return is_string($alias) && preg_match('/^[A-Za-z]+$/', $alias);
        }));
    }


    /**
     * Ресурсите на папката (оборудване и оператори) като в таба "Ресурси": връзките им не са поле на корицата
     *
     * @param core_Mvc $Cover
     * @param stdClass $rec
     *
     * @return array списък от kind, class, total, items (id, title, canOpen)
     */
    public static function getResources($Cover, $rec)
    {
        $details = arr::make($Cover->details ?? null);
        if (($details['Resources'] ?? null) !== 'doc_FolderResources' || !cls::existsMethod($Cover, 'getResourceTypeArray')) return array();

        $data = (object) array('masterMvc' => $Cover, 'masterId' => $rec->id, 'masterData' => (object) array('rec' => $rec));
        // Табът се подготвя само когато е избран
        Request::push(array('Tab' => 'Resources'), 'aidaCoverResources');
        try {
            cls::get('doc_FolderResources')->prepareResources($data);
        } finally {
            Request::pop('aidaCoverResources');
        }

        $res = array();
        foreach (array('aData' => array('equipment', 'planning_AssetResources'), 'eData' => array('operators', 'planning_Hr')) as $var => $section) {
            if (!isset($data->{$var})) continue;
            list($kind, $class) = $section;
            $recs = (array) ($data->{$var}->recs ?? array());
            $items = array();
            foreach ($recs as $id => $resource) {
                // Видимостта в таба не гарантира достъп до единичния запис
                $items[] = array('id' => (int) $id, 'title' => aida_utility_Text::clean($class::getTitleById($id, false)), 'canOpen' => (bool) $class::haveRightFor('single', $resource));
            }
            $res[] = array('kind' => $kind, 'class' => $class, 'items' => $items,
                'total' => ($data->{$var}->Pager ?? null) instanceof core_Pager ? (int) $data->{$var}->Pager->itemsCount : count($recs));
        }

        return $res;
    }
}
