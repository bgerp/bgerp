<?php


/**
 * Групите на Библиотеката: дърво, което подреждат отговорниците. Дървото е от plg_TreeObject.
 * Ролите на групата ограничават файловете в нея и в подгрупите ѝ
 *
 * @category  bgerp
 * @package   library
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class library_Groups extends core_Manager
{
    public $title = 'Групи в Библиотеката||Library groups';
    public $singleTitle = 'Група';
    public $loadList = 'plg_Created,plg_Modified,plg_State2,plg_RowTools2,plg_TreeObject,library_Wrapper';
    public $canList = library_Files::READERS;
    public $canAdd = library_Files::MASTERS;
    public $canEdit = library_Files::MASTERS;

    // И записите от инсталирането
    public $canEditsysdata = library_Files::MASTERS;
    public $canChangestate = library_Files::MASTERS;
    public $canMerge = library_Files::MASTERS;

    /** Подгрупа през Аида: от името на всеки колега */
    public $canAddsub = library_Files::READERS;
    public $canDelete = 'no_one';
    public $listFields = 'name,files=Файлове,roles,createdBy,createdOn,state';

    /** Групите не са счетоводни признаци */
    public $descendantsAsFeatures = false;

    /** Системната група, в която влизат файловете без избрана група. Може да се преименува, но не и да се затвори */
    const UNSORTED = 'unsorted';

    /** Забранените групи по потребител */
    private static $forbidden = array();


    public function description()
    {
        $this->FLD('name', 'varchar(64,ci)', 'caption=Име,mandatory');
        $this->FLD('parentId', 'key(mvc=library_Groups,select=name,allowEmpty)', 'caption=В групата||In group');
        $this->FLD('roles', 'keylist(mvc=core_Roles,select=role,groupBy=type,allowEmpty)', 'caption=Само за роли||Only for roles,hint=Празно - за всички|*, |които ползват Библиотеката|*. |Важи и за подгрупите');
        $this->FLD('sysId', 'varchar(32)', 'caption=Код,input=none');
        $this->setDbIndex('parentId');
        $this->setDbUnique('sysId');
    }


    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = $data->form;
        $rec = $form->rec;
        $parentId = !empty($rec->id) ? self::fetchField($rec->id, 'parentId') : null;
        $form->setOptions('parentId', array_diff_key(self::getPaths($parentId), !empty($rec->id) ? self::getDescendantArray($rec->id) : array()));

        // Качените без група файлове трябва да се виждат от всички
        if (!empty($rec->sysId)) $form->setField('roles', 'input=none');
    }


    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) return;
        $error = self::check($form->rec);
        if ($error) $form->setError(key($error), reset($error));
    }


    /** Общата проверка на формата и на инструментите */
    public static function check($rec)
    {
        $rec->name = trim(preg_replace('/\s+/u', ' ', $rec->name ?? ''));
        if ($rec->name === '') return array('name' => 'Въведете име на групата.');
        $id = (int) ($rec->id ?? 0);
        $parentId = (int) ($rec->parentId ?? 0);
        if ($parentId) {
            $parent = self::fetch($parentId);
            if (!$parent || ($parent->state !== 'active' && ($rec->state ?? 'active') === 'active')) return array('parentId' => 'Изберете действаща група.');
            if ($id && isset(self::getDescendantArray($id)[$parentId])) return array('parentId' => 'Групата не може да бъде в собствената си подгрупа.');
        }
        $query = self::getQuery();
        $query->where(array("#name = '[#1#]' AND #id != [#2#]", $rec->name, $id));
        $query->where($parentId ? "#parentId = {$parentId}" : '#parentId IS NULL');
        if ($query->fetch()) return array('name' => 'Вече има такава група на същото място.');

        return array();
    }


    public static function getUnsortedId()
    {
        return (int) self::fetchField(array("#sysId = '[#1#]'", self::UNSORTED), 'id');
    }


    /** Без избрана група файлът е несортиран, а с избрана вече не е */
    public static function normalize($groups)
    {
        $unsortedId = self::getUnsortedId();
        $groups = keylist::toArray($groups ?? '');
        if ($unsortedId) {
            unset($groups[0], $groups[$unsortedId]);
            if (!$groups) $groups = array($unsortedId => $unsortedId);
        }

        return $groups ? keylist::fromArray($groups) : null;
    }


    public function loadSetupData()
    {
        if (self::getUnsortedId()) return '';
        $rec = self::fetch("#name = 'Несортирани' AND #parentId IS NULL") ?: (object) array('name' => 'Несортирани');
        $rec->sysId = self::UNSORTED;
        $rec->state = 'active';
        self::save($rec);

        return "<li class='green'>Създадена група „Несортирани“</li>";
    }


    /**
     * Групите, които потребителят няма право да вижда, с подгрупите им
     *
     * @return array - id => id
     */
    public static function getForbidden($userId = null)
    {
        $userId = (int) ($userId ?? core_Users::getCurrent());
        if (!isset(self::$forbidden[$userId])) {
            $ids = array();
            if (!library_Files::isMaster($userId)) {
                $query = self::getQuery();
                $query->where("#roles IS NOT NULL AND #roles != ''");
                while ($rec = $query->fetch()) {
                    if (!core_Users::haveRole($rec->roles, $userId)) $ids[$rec->id] = $rec->id;
                }
            }
            self::$forbidden[$userId] = $ids ? self::getDescendantArray($ids) : array();
        }

        return self::$forbidden[$userId];
    }


    /** Групата или някоя над нея е само за определени роли */
    public static function isRestricted($id)
    {
        foreach (self::getParentsArray(array($id => $id)) as $groupId) {
            if (self::fetchField($groupId, 'roles')) return true;
        }

        return false;
    }


    /**
     * Действащите групи за избор с пътя им, например „Изложения » 2027“
     *
     * @param array|string|int|null $selected - вече избраните остават, дори да са затворени
     *
     * @return array - id => път
     */
    public static function getPaths($selected = null)
    {
        $ids = implode(',', array_filter(array_map('intval', keylist::toArray($selected))));
        $paths = cls::get(get_called_class())->makeArray4Select('name', "#state = 'active'" . ($ids ? " OR #id IN ({$ids})" : ''));

        return array_diff_key($paths, self::getForbidden());
    }


    /** Премества файловете и подгрупите в друга група и затваря празната. Отказ връща текст */
    public static function merge($fromId, $toId)
    {
        $from = self::fetch((int) $fromId);
        $to = self::fetch((int) $toId);
        if (!$from || !$to || $to->state !== 'active') return 'Изберете действаща група.';
        if (isset(self::getDescendantArray($from->id)[$to->id])) return 'Групата не може да се слее със себе си или със своя подгрупа.';
        $query = self::getQuery();
        $query->where("#parentId = {$from->id}");
        $children = $query->fetchAll();
        foreach ($children as $rec) {
            if (self::fetch(array("#parentId = {$to->id} AND #name = '[#1#]'", $rec->name))) return "И двете групи имат подгрупа „{$rec->name}“. Слейте първо нея.";
        }
        foreach ($children as $rec) {
            $rec->parentId = $to->id;
            self::save($rec, 'parentId');
        }
        $query = library_Files::getQuery();
        $query->likeKeylist('groups', keylist::addKey('', $from->id));
        while ($file = $query->fetch()) {
            $file->groups = keylist::addKey(keylist::removeKey($file->groups, $from->id), $to->id);
            library_Files::save($file, 'groups,searchKeywords');
        }
        $from->state = 'closed';
        self::save($from, 'state');
        self::logWrite('Сливане на група', $from->id);

        return null;
    }


    public function act_Merge()
    {
        $id = Request::get('id', 'int');
        $rec = $id ? $this->fetch($id) : null;
        $this->requireRightFor('merge', $rec);
        expect($rec);
        $form = cls::get('core_Form');
        $form->title = 'Сливане на група||Merge group|* „' . type_Varchar::escape($rec->name) . '“';
        $form->FNC('toId', 'key(mvc=library_Groups,select=name)', 'caption=С групата||Into group,input,mandatory');
        $form->setOptions('toId', array('' => '') + array_diff_key(self::getPaths(), self::getDescendantArray($rec->id)));
        $form->info = tr('Файловете и подгрупите се преместват в избраната група, а тази се затваря.');
        if (self::isRestricted($rec->id)) $form->info .= ' ' . tr('Ролите на тази група няма да важат за преместените файлове.');
        $form->input();
        if ($form->isSubmitted()) {
            $error = self::merge($rec->id, $form->rec->toId);
            if (!$error) return new Redirect(array($this, 'list'), 'Групите са слети');
            $form->setError('toId', $error);
        }
        $form->toolbar->addSbBtn('Сливане||Merge', 'save', 'ef_icon=img/16/arrow_join.png');
        $form->toolbar->addBtn('Отказ', getRetUrl() ?: array($this, 'list'), 'ef_icon=img/16/close-red.png');

        return $this->renderWrapping($form->renderHtml());
    }


    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if ($action === 'merge' && $rec && ($rec->state ?? null) !== 'active') $roles = 'no_one';
        if (in_array($action, array('merge', 'changestate'), true) && !empty($rec->sysId)) $roles = 'no_one';

        // Действаща подгрупа не може да остане в затворена група
        if ($action === 'changestate' && !empty($rec->id) && $roles !== 'no_one') {
            if (($rec->state ?? null) === 'active') {
                if (self::fetch("#parentId = {$rec->id} AND #state = 'active'")) $roles = 'no_one';
            } elseif (!empty($rec->parentId) && self::fetchField($rec->parentId, 'state') !== 'active') $roles = 'no_one';
        }
    }


    public static function on_BeforeSave($mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        $old = !empty($rec->id) ? self::fetch($rec->id, '*', false) : null;
        $rec->_isMoved = $old && ((property_exists($rec, 'name') && $rec->name !== $old->name)
            || (property_exists($rec, 'parentId') && (int) $rec->parentId !== (int) $old->parentId));
    }


    protected static function on_AfterSave($mvc, &$id, $rec, $fields = null, $mode = null)
    {
        self::$forbidden = array();
        if (empty($rec->_isMoved)) return;

        // Пътят на групата участва в търсенето на файловете в нея и в подгрупите
        $query = library_Files::getQuery();
        $query->likeKeylist('groups', keylist::fromArray(self::getDescendantArray($rec->id)));
        while ($file = $query->fetch()) library_Files::save($file, 'searchKeywords');
    }


    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->query->notIn('id', self::getForbidden());
    }


    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (!isset($fields['-list'])) return;
        $query = library_Files::getQuery();
        library_Files::applyFilter($query, (object) array('groupId' => $rec->id));
        $query->where("#state != 'rejected'");
        $row->files = ht::createLink($query->count(), library_Files::getGroupUrl($rec->id));
        if ($mvc->haveRightFor('merge', $rec)) {
            core_RowToolbar::createIfNotExists($row->_rowTools);
            $row->_rowTools->addLink('Сливане||Merge', array($mvc, 'merge', $rec->id, 'ret_url' => true), 'ef_icon=img/16/arrow_join.png');
        }
    }
}
