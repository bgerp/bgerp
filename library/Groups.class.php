<?php


/**
 * Групите на Библиотеката: дърво, което подреждат отговорниците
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
    public $title = 'Групи в Библиотеката';
    public $singleTitle = 'Група';
    public $loadList = 'plg_Created,plg_Modified,plg_State2,plg_RowTools2,plg_TreeObject,library_Wrapper';
    public $canList = 'powerUser';
    public $canAdd = 'libraryMaster,ceo,admin';
    public $canEdit = 'libraryMaster,ceo,admin';

    // И записите от инсталирането
    public $canEditsysdata = 'libraryMaster,ceo,admin';
    public $canChangestate = 'libraryMaster,ceo,admin';
    public $canMerge = 'libraryMaster,ceo,admin';

    /** Подгрупа през Аида: от името на всеки колега */
    public $canAddsub = 'powerUser';
    public $canDelete = 'no_one';
    public $listFields = 'name,files=Файлове,createdBy,createdOn,state';

    const SEPARATOR = ' » ';

    /** Системната група, в която влизат файловете без избрана група. Може да се преименува, но не и да се затвори */
    const UNSORTED = 'unsorted';


    public function description()
    {
        $this->FLD('name', 'varchar(64)', 'caption=Име,mandatory');
        $this->FLD('parentId', 'key(mvc=library_Groups,select=name,allowEmpty)', 'caption=В групата');
        $this->FLD('sysId', 'varchar(32)', 'caption=Код,input=none');
        $this->setDbIndex('parentId');
        $this->setDbUnique('sysId');
    }


    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $data->form->setField('makeDescendantsFeatures', 'input=none');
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
        $tree = self::getTree();
        $id = (int) ($rec->id ?? 0);
        for ($parent = (int) ($rec->parentId ?? 0), $seen = array(); $parent; $parent = (int) ($tree[$parent]->parentId ?? 0)) {
            if (!isset($tree[$parent])) return array('parentId' => 'Групата, в която я слагате, не съществува.');
            if ($parent === $id || isset($seen[$parent])) return array('parentId' => 'Групата не може да бъде в собствената си подгрупа.');
            $seen[$parent] = true;
        }
        foreach ($tree as $other) {
            if ((int) $other->id !== $id && (int) $other->parentId === (int) ($rec->parentId ?? 0) && mb_strtolower($other->name) === mb_strtolower($rec->name)) {

                return array('name' => 'Вече има такава група на същото място.');
            }
        }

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


    /** Всички групи: id => запис, по име */
    public static function getTree()
    {
        $query = self::getQuery();
        $query->orderBy('name', 'ASC');
        $tree = array();
        while ($rec = $query->fetch()) $tree[$rec->id] = $rec;

        return $tree;
    }


    /** Пътят до групата, например „Изложения » 2027“; null при затворена група по пътя */
    public static function getPath($id, $tree, $activeOnly = false)
    {
        $names = $seen = array();
        while ($id) {
            if (isset($seen[$id]) || !isset($tree[$id]) || ($activeOnly && $tree[$id]->state !== 'active')) return null;
            $seen[$id] = true;
            array_unshift($names, $tree[$id]->name);
            $id = (int) $tree[$id]->parentId;
        }

        return implode(self::SEPARATOR, $names);
    }


    /** Активните групи с пътя им, подредени като дърво. Вече избраните остават, дори да са затворени */
    public static function getPaths($selected = array())
    {
        $tree = self::getTree();
        $res = array();
        foreach ($tree as $id => $rec) {
            $path = self::getPath($id, $tree, !isset($selected[$id]));
            if ($path !== null) $res[$id] = $path;
        }
        asort($res, SORT_NATURAL | SORT_FLAG_CASE);

        return $res;
    }


    /** Групата и всички под нея */
    public static function getBranch($id)
    {
        $tree = self::getTree();
        $res = array();
        for ($pending = array((int) $id); $pending;) {
            $current = array_shift($pending);
            if (isset($res[$current])) continue;
            $res[$current] = $current;
            foreach ($tree as $rec) if ((int) $rec->parentId === $current) $pending[] = (int) $rec->id;
        }

        return $res;
    }


    /** Премества файловете и подгрупите в друга група и затваря празната. Отказ връща текст */
    public static function merge($fromId, $toId)
    {
        $from = self::fetch((int) $fromId);
        $to = self::fetch((int) $toId);
        if (!$from || !$to || $to->state !== 'active') return 'Изберете действаща група.';
        if (isset(self::getBranch($from->id)[$to->id])) return 'Групата не може да се слее със себе си или със своя подгрупа.';
        $tree = self::getTree();
        $names = array();
        foreach ($tree as $rec) if ((int) $rec->parentId === (int) $to->id) $names[mb_strtolower($rec->name)] = true;
        foreach ($tree as $rec) {
            if ((int) $rec->parentId === (int) $from->id && isset($names[mb_strtolower($rec->name)])) return "И двете групи имат подгрупа „{$rec->name}“. Слейте първо нея.";
        }
        foreach ($tree as $rec) {
            if ((int) $rec->parentId !== (int) $from->id) continue;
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
        $form->title = 'Сливане на група|* „' . type_Varchar::escape($rec->name) . '“';
        $form->FNC('toId', 'key(mvc=library_Groups,select=name)', 'caption=С групата,input,mandatory');
        $form->setOptions('toId', array('' => '') + array_diff_key(self::getPaths(), self::getBranch($rec->id)));
        $form->info = tr('Файловете и подгрупите се преместват в избраната група, а тази се затваря.');
        $form->input();
        if ($form->isSubmitted()) {
            $error = self::merge($rec->id, $form->rec->toId);
            if (!$error) return new Redirect(array($this, 'list'), 'Групите са слети');
            $form->setError('toId', $error);
        }
        $form->toolbar->addSbBtn('Сливане', 'save', 'ef_icon=img/16/arrow_join.png');
        $form->toolbar->addBtn('Отказ', getRetUrl() ?: array($this, 'list'), 'ef_icon=img/16/close-red.png');

        return $this->renderWrapping($form->renderHtml());
    }


    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if ($action === 'merge' && $rec && ($rec->state ?? null) !== 'active') $roles = 'no_one';
        if (in_array($action, array('merge', 'changestate'), true) && !empty($rec->sysId)) $roles = 'no_one';
    }


    protected static function on_AfterSave($mvc, &$id, $rec, $fields = null, $mode = null)
    {
        // Името на групата участва в търсенето на файловете
        if (empty($rec->_oldName) || $rec->_oldName === ($rec->name ?? null)) return;
        $query = library_Files::getQuery();
        $query->likeKeylist('groups', keylist::addKey('', $rec->id));
        while ($file = $query->fetch()) library_Files::save($file, 'searchKeywords');
    }


    public static function on_BeforeSave($mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        if (!empty($rec->id)) $rec->_oldName = self::fetchField($rec->id, 'name', false);
    }


    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (!isset($fields['-list'])) return;
        $query = library_Files::getQuery();
        library_Files::limitVisible($query);
        $query->where("#state != 'rejected'");
        $query->likeKeylist('groups', keylist::fromArray(self::getBranch($rec->id)));
        $count = $query->count();
        $row->files = ht::createLink($count, array('library_Files', 'list', 'groupId' => $rec->id));
        if ($mvc->haveRightFor('merge', $rec)) {
            core_RowToolbar::createIfNotExists($row->_rowTools);
            $row->_rowTools->addLink('Сливане', array($mvc, 'merge', $rec->id, 'ret_url' => true), 'ef_icon=img/16/arrow_join.png');
        }
    }
}
