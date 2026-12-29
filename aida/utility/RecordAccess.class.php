<?php


/**
 * Записите от менюто, които не са документи: намиране, действията на потребителя с тях, адрес и версия.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_RecordAccess
{
    /**
     * Записът (или новият запис) на тип от менюто, който не е документ
     *
     * @param string   $type
     * @param int|null $id   null - нов запис
     *
     * @return object {mvc, rec, id} | {error, reason, hint}
     */
    public static function resolve($type, $id = null)
    {
        $type = is_string($type) ? trim($type) : '';
        if ($type === '' || !cls::load($type, true)) {

            return (object) array('error' => "Unknown type '{$type}'.", 'reason' => 'invalid_type', 'hint' => 'type');
        }
        $type = cls::getClassName($type);
        if (cls::haveInterface('doc_DocumentIntf', $type)) {

            return (object) array('error' => "{$type} is a document.", 'reason' => 'document', 'hint' => 'document');
        }
        if (aida_utility_TypeCatalog::getRecordBlock($type) !== null) {
            $adminOnly = aida_utility_TypeCatalog::getAdminOnlyError($type);
            if ($adminOnly !== null) {

                return (object) array('error' => $adminOnly, 'reason' => 'admin_only');
            }

            return (object) array('error' => "{$type} is not a record type the executing user reaches from the menu.", 'reason' => 'no_rights', 'hint' => 'menu');
        }

        $mvc = cls::get($type);
        if ($id === null) {

            return (object) array('mvc' => $mvc, 'rec' => null, 'id' => null);
        }
        $rec = (is_numeric($id) && (int) $id > 0) ? $mvc->fetch((int) $id, '*', false) : null;
        if (!is_object($rec)) {

            return (object) array('error' => "No {$type} record with id {$id}.", 'reason' => 'missing_record');
        }

        return (object) array('mvc' => $mvc, 'rec' => $rec, 'id' => (int) $rec->id);
    }


    /**
     * Действията, които текущият потребител може да направи със записа
     *
     * @return array view, edit, delete
     */
    public static function getActions($mvc, $rec)
    {
        $actions = array();
        foreach (array('view' => 'single', 'edit' => 'edit', 'delete' => 'delete') as $name => $action) {
            if ($action === 'edit' ? (self::getEditMode($mvc, $rec) !== null) : $mvc->haveRightFor($action, $rec)) {
                $actions[] = $name;
            }
        }

        return $actions;
    }


    /**
     * Как се променя съществуващ запис: редакция или, когато тя е забранена, "Промяна"
     * (change_Plugin, напр. cms_Articles); без $rec - за типа
     *
     * @return string|null edit, change или null - не може
     */
    public static function getEditMode($mvc, $rec = null)
    {
        if ($mvc->haveRightFor('edit', $rec)) {

            return 'edit';
        }
        if ($mvc->hasPlugin('change_Plugin') && $mvc->haveRightFor('changerec', $rec)) {

            return 'change';
        }

        return null;
    }


    /**
     * Линк към единичния изглед, ако потребителят го вижда; иначе празен стринг
     */
    public static function getSingleUrl($mvc, $id)
    {
        if (!($mvc instanceof core_Master) || empty($id) || !$mvc->haveRightFor('single', $id)) {

            return '';
        }

        // Път от корена без приложението: richtext го допълва с хоста и приложението на зрителя,
        // а абсолютният URL от фоновия процес може да е с грешен хост
        $local = toUrl(array($mvc, 'single', $id), 'local');
        $parts = explode('/', (string) $local, 2);

        return '/' . ($parts[1] ?? '');
    }


    /**
     * Версия на записа: записът не бива да се е сменил между четенето и промяната му
     */
    public static function getVersion($rec)
    {
        // Полетата, които системата сменя без редакция (първо виждане, ключови думи, употреба), не остаряват версията
        if (is_object($rec)) {
            $rec = clone $rec;
            unset($rec->sharedViews, $rec->searchKeywords, $rec->lastUsedOn, $rec->modifiedOn, $rec->modifiedBy);
        }

        return aida_utility_ShortCode::format(hash('sha256', serialize($rec)));
    }


    /**
     * Активното и затвореното състояние на модел с plg_State2; null - моделът няма такива
     *
     * @return array|null ['active' => ..., 'closed' => ...]
     */
    public static function state2States($mvc)
    {
        if (!$mvc->hasPlugin('plg_State2')) return null;

        // Older State2 versions do not return their private mapping. Use its enum
        // convention and explicit overrides; actual mutation still belongs to State2.
        $options = $mvc->getFieldType('state')->options ?? array();
        $states = array('active' => $mvc->activeState ?? null, 'closed' => $mvc->closedState ?? null);
        foreach (array('active' => array('active', 'opened', 'free'), 'closed' => array('closed', 'stopped', 'rejected')) as $key => $candidates) {
            foreach ($candidates as $candidate) {
                if ($states[$key] === null && !empty($options[$candidate])) $states[$key] = $candidate;
            }
        }

        return ($states['active'] && $states['closed']) ? $states : null;
    }
}
