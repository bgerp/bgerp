<?php


/** Hierarchical subjects for annotated visual learning materials. */
class ai_VisualGroups extends core_Master
{
    public $title = 'Групи за визуални материали';
    public $singleTitle = 'Визуална група';
    public $loadList = 'plg_Created, plg_Modified, plg_RowTools2, plg_Search, plg_TreeObject, plg_State2, ai_Wrapper';
    public $canList = 'ai,aiMaster,admin';
    public $canSingle = 'ai,aiMaster,admin';
    public $canAdd = 'aiMaster,admin';
    public $canEdit = 'aiMaster,admin';
    public $canDelete = 'aiMaster,admin';
    public $canChangestate = 'aiMaster,admin';
    public $canExportlibrary = 'aiMaster,admin';
    public $listFields = 'name,code,description,state';
    public $searchFields = 'name,code,description';


    public function description()
    {
        $this->FLD('name', 'varchar(128)', 'caption=Име,mandatory');
        $this->FLD('parentId', 'key(mvc=ai_VisualGroups,select=name,allowEmpty)', 'caption=В групата');
        $this->FLD('code', 'varchar(64)', 'caption=Код,mandatory,hint=Постоянен код с латински букви цифри точка тире или долна черта');
        $this->FLD('description', 'text', 'caption=Кога се използва');
        $this->setDbUnique('code');
        $this->setDbIndex('parentId');
    }


    /** A stable code survives renaming and moving a directory. */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $data->form->setField('makeDescendantsFeatures', 'input=none');
        if (!empty($data->form->rec->id)) $data->form->setReadOnly('code');
    }


    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) return;
        if (!preg_match('/\A[a-z][a-z0-9_.-]{0,63}\z/', $form->rec->code ?? '')) {
            $form->setError('code', 'Използвайте малки латински букви, цифри, точка, тире или долна черта.');
        }
        $id = (int) ($form->rec->id ?? 0);
        $seen = array();
        $parent = (int) ($form->rec->parentId ?? 0);
        while ($parent) {
            if ($parent === $id || isset($seen[$parent])) {
                $form->setError('parentId', 'Групата не може да бъде в собственото си поддърво.');
                break;
            }
            $seen[$parent] = true;
            $rec = self::fetch($parent);
            if (!$rec) {
                $form->setError('parentId', 'Родителската група не съществува.');
                break;
            }
            $parent = (int) ($rec->parentId ?? 0);
        }
    }


    /** Never orphan a child directory, material or skill binding. */
    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if ($action === 'delete' && !empty($rec->id)) {
            $id = (int) $rec->id;
            if (self::fetch("#parentId = {$id}") || ai_VisualMaterials::fetch("#groupId = {$id}")
                || ai_DialogExtras::isVisualGroupUsed($id)) $roles = 'no_one';
        }
    }


    /** Build one request-local tree snapshot; paths use stable codes. */
    public static function getTree()
    {
        $query = self::getQuery();
        $query->orderBy('name', 'ASC');
        $tree = array();
        while ($rec = $query->fetch()) $tree[$rec->id] = $rec;
        return $tree;
    }


    /** Closed ancestors hide the whole branch from the visual learning tools. */
    public static function getPath($id, $tree, $activeOnly = true)
    {
        $parts = $seen = array();
        while ($id) {
            if (isset($seen[$id]) || !isset($tree[$id])) return null;
            $rec = $tree[$id];
            if ($activeOnly && ($rec->state ?? null) !== 'active') return null;
            $seen[$id] = true;
            array_unshift($parts, $rec->code);
            $id = (int) ($rec->parentId ?? 0);
        }
        return implode('/', $parts);
    }


    /** Include every descendant, including branches with several siblings. */
    public static function getBranchIds($rootId, $tree, $recursive = true)
    {
        if (!self::getPath($rootId, $tree)) return array();
        $ids = array($rootId => $rootId);
        if (!$recursive) return $ids;
        $children = array();
        foreach ($tree as $rec) $children[(int) ($rec->parentId ?? 0)][] = $rec;
        $pending = array($rootId);
        for ($i = 0; $i < count($pending); $i++) {
            foreach ($children[$pending[$i]] ?? array() as $rec) {
                if (($rec->state ?? null) !== 'active' || isset($ids[$rec->id])) continue;
                $ids[$rec->id] = $rec->id;
                $pending[] = $rec->id;
            }
        }
        return $ids;
    }


    protected static function on_AfterPrepareSingleToolbar($mvc, $data)
    {
        if (ai_VisualMaterials::haveRightFor('list')) {
            $data->toolbar->addBtn('Материали', array('ai_VisualMaterials', 'list', 'groupId' => $data->rec->id), 'ef_icon=img/16/pictures.png');
        }
        if ($mvc->haveRightFor('exportlibrary', $data->rec)) {
            $data->toolbar->addBtn('Експорт ZIP', array($mvc, 'exportlibrary', $data->rec->id), 'ef_icon=img/16/download.png');
        }
    }


    /** Export a branch as real directories and a portable annotated manifest. */
    public function act_Exportlibrary()
    {
        $id = Request::get('id', 'int');
        $rec = $id ? $this->fetch($id) : null;
        $this->requireRightFor('exportlibrary', $rec);
        expect($rec);
        $tree = self::getTree();
        $ids = self::getBranchIds($id, $tree);
        expect($ids && class_exists('ZipArchive'), 'Необходим е активен клон и PHP ZipArchive');
        $path = tempnam(sys_get_temp_dir(), 'visuals');
        $zip = new ZipArchive();
        $opened = false;
        try {
            $opened = $zip->open($path, ZipArchive::OVERWRITE) === true;
            expect($opened, 'Архивът не може да бъде създаден');
            $manifest = array('format' => 'bgerp-visual-library', 'version' => 1, 'groups' => array(), 'materials' => array());
            foreach ($ids as $groupId) {
                $group = $tree[$groupId];
                $directory = self::getPath($groupId, $tree);
                expect(preg_match('~\A[a-z][a-z0-9_.-]*(?:/[a-z][a-z0-9_.-]*)*\z~', $directory));
                expect($zip->addEmptyDir($directory));
                $manifest['groups'][] = array('code' => $group->code, 'name' => $group->name, 'path' => $directory, 'description' => $group->description);
            }
            $query = ai_VisualMaterials::getQuery();
            $query->in('groupId', array_values($ids));
            $query->where("#state = 'active'");
            $bytes = $count = 0;
            while ($material = $query->fetch()) {
                if (!ai_VisualMaterials::haveRightFor('single', $material)) continue;
                $files = array();
                foreach (array('fileHnd', 'beforeFile') as $field) {
                    if (empty($material->{$field})) continue;
                    $file = fileman_Files::fetchByFh($material->{$field});
                    if (!$file || !fileman_Files::haveRightFor('single', $file)) continue 2;
                    $files[$field] = $file;
                }
                $entry = array('group' => $tree[$material->groupId]->code);
                foreach (array('code', 'title', 'kind', 'description', 'principle', 'usageNotes', 'tags', 'sourceUrl', 'rights', 'rightsNotes') as $field) $entry[$field] = $material->{$field};
                expect(preg_match('/\A[a-z][a-z0-9_.-]{0,127}\z/', $material->code));
                foreach ($files as $field => $file) {
                    $bytes += (int) $file->fileLen;
                    expect(++$count <= 500 && $bytes <= 83886080, 'Изберете по-малка група: лимит 500 файла или 80 MB');
                    $filePath = self::getPath($material->groupId, $tree) . '/' . $material->code . '/' . $field . '.' . strtolower(fileman_Files::getExt($file->name));
                    expect($zip->addFromString($filePath, fileman_Files::getContent($file->fileHnd)));
                    $entry[$field] = $filePath;
                }
                $manifest['materials'][] = $entry;
            }
            expect($zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
            expect($zip->close());
            $opened = false;
            $fh = fileman_Files::absorb($path, 'aiVisualExports', $rec->code . '-visuals.zip');
            expect($fh);
            return new Redirect(array('fileman_Files', 'single', $fh));
        } finally {
            if ($opened) $zip->close();
            if (is_file($path)) unlink($path);
        }
    }
}
