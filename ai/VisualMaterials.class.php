<?php


/** Images with reusable design lessons, stored through fileman. */
class ai_VisualMaterials extends core_Master
{
    public $title = 'Визуални материали';
    public $singleTitle = 'Визуален материал';
    public $loadList = 'plg_Rejected, plg_Created, plg_Modified, plg_State2, plg_Search, plg_RowTools2, ai_Wrapper';
    public $canList = 'ai,aiMaster,admin';
    public $canSingle = 'ai,aiMaster,admin';
    public $canAdd = 'aiMaster,admin';
    public $canEdit = 'aiMaster,admin';
    public $canDelete = 'no_one';
    public $canReject = 'aiMaster,admin';
    public $canRestore = 'aiMaster,admin';
    public $canChangestate = 'aiMaster,admin';
    public $searchFields = 'code,title,description,principle,usageNotes,tags';
    public $listFields = 'fileHnd,title,groupId,kind,principle,tags,state';
    public $singleLayoutStr = '<div class="singleView">[#SingleToolbar#]<h2>[#SingleTitle#]</h2><div>[#groupId#] · [#kind#] · [#state#]</div><div>[#fileHnd#]</div><!--ET_BEGIN beforeFile--><div>|Преди|* [#beforeFile#]</div><!--ET_END beforeFile--><h3>|Какво показва|*</h3>[#description#]<h3>|Дизайнерски принцип|*</h3>[#principle#]<!--ET_BEGIN usageNotes--><h3>|Кога и как се прилага|*</h3>[#usageNotes#]<!--ET_END usageNotes--><div>[#tags#]</div><div>[#sourceUrl#]</div><div>[#rights#] [#rightsNotes#]</div></div>';


    public function description()
    {
        $this->FLD('title', 'varchar(128)', 'caption=Заглавие,mandatory');
        $this->FLD('code', 'varchar(128)', 'caption=Постоянен код,mandatory');
        $this->FLD('groupId', 'key(mvc=ai_VisualGroups,select=name)', 'caption=Група,mandatory,silent');
        $this->FLD('fileHnd', 'fileman_FileType(bucket=aiVisuals)', 'caption=Изображение,mandatory');
        $this->FLD('beforeFile', 'fileman_FileType(bucket=aiVisuals)', 'caption=Преди,hint=Допълнително изображение за сравнение преди и след');
        $this->FLD('kind', 'enum(example=Добър пример,counterexample=Пример за проблем,beforeAfter=Преди и след,reference=Референция)', 'caption=Вид,mandatory,value=example');
        $this->FLD('description', 'text', 'caption=Какво показва,mandatory');
        $this->FLD('principle', 'text', 'caption=Дизайнерски принцип,mandatory');
        $this->FLD('usageNotes', 'text', 'caption=Кога и как се прилага');
        $this->FLD('tags', 'varchar(255)', 'caption=Тагове');
        $this->FLD('sourceUrl', 'varchar(1000)', 'caption=Източник');
        $this->FLD('rights', 'enum(reference=Само за изучаване,reusable=Разрешено използване,own=Собствен материал,unknown=Неуточнени)', 'caption=Използване,mandatory,value=reference');
        $this->FLD('rightsNotes', 'text', 'caption=Лиценз и условия');
        $this->setDbIndex('groupId');
        $this->setDbUnique('code');
    }


    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if ($action === 'changestate' && ($rec->state ?? null) === 'rejected') $roles = 'no_one';
    }


    /** Shared checks for UI input and agent writes. Never read inaccessible source files. */
    public static function validateMaterial($rec)
    {
        $errors = array();
        if (!preg_match('/\A[a-z][a-z0-9_.-]{0,127}\z/', $rec->code ?? '')) $errors['code'] = 'Използвайте малки латински букви, цифри, точка, тире или долна черта.';
        if (!ai_VisualGroups::getPath((int) ($rec->groupId ?? 0), ai_VisualGroups::getTree())) {
            $errors['groupId'] = 'Изберете активна група с активни родители.';
        }
        foreach (array('fileHnd', 'beforeFile') as $field) {
            $fh = $rec->{$field} ?? null;
            if (!$fh && $field === 'beforeFile') continue;
            $file = $fh ? fileman_Files::fetchByFh($fh) : null;
            if (!$file || !fileman_Files::haveRightFor('single', $file)) {
                $errors[$field] = 'Файлът не съществува или е недостъпен.';
            } elseif (!in_array(strtolower(fileman_Files::getExt($file->name)), array('png', 'jpg', 'jpeg', 'webp', 'gif', 'svg'), true)) {
                $errors[$field] = 'Използвайте PNG, JPEG, WebP, GIF или SVG.';
            }
        }
        if (($rec->kind ?? null) === 'beforeAfter' && empty($rec->beforeFile)) $errors['beforeFile'] = 'Посочете изображението преди промяната.';
        $url = $rec->sourceUrl ?? '';
        if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~\Ahttps?://~i', $url))) {
            $errors['sourceUrl'] = 'Посочете валиден HTTP или HTTPS адрес.';
        }
        return $errors;
    }


    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) return;
        foreach (self::validateMaterial($form->rec) as $field => $error) $form->setError($field, $error);
    }


    /** Resolve references at read time so moving a group never moves a file. */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (isset($fields['groupId'])) {
            if (!isset($mvc->_visualTree)) $mvc->_visualTree = ai_VisualGroups::getTree();
            $path = ai_VisualGroups::getPath((int) $rec->groupId, $mvc->_visualTree, false);
            $row->groupId = ht::createLink($path, array($mvc, 'list', 'groupId' => $rec->groupId));
        }
        foreach (array('fileHnd', 'beforeFile') as $field) {
            if (!isset($fields[$field]) || empty($rec->{$field})) continue;
            $file = fileman_Files::fetchByFh($rec->{$field});
            if (!$file || !fileman_Files::haveRightFor('single', $file)) $row->{$field} = tr('Недостъпен файл');
            elseif (strtolower(fileman_Files::getExt($file->name)) !== 'svg') {
                $thumb = new thumb_Img($rec->{$field}, 160, 120, 'fileman');
                $row->{$field} = ht::createLink($thumb->createImg(array('alt' => $rec->title)), array('fileman_Files', 'single', $rec->{$field}));
            }
        }
        if (isset($fields['sourceUrl']) && !empty($rec->sourceUrl) && preg_match('~\Ahttps?://~i', $rec->sourceUrl)) {
            $row->sourceUrl = ht::createLink($rec->sourceUrl, $rec->sourceUrl, false, array('target' => '_blank', 'rel' => 'noopener noreferrer'));
        }
    }


    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $form = $data->listFilter;
        $form->setFieldType('groupId', 'key(mvc=ai_VisualGroups,select=name,allowEmpty)');
        $form->setField('groupId', array('caption' => 'Директория', 'mandatory' => null));
        $form->showFields = 'groupId,search';
        $form->view = 'horizontal';
        $form->input(null, 'silent');
        if (!empty($form->rec->groupId)) {
            $ids = ai_VisualGroups::getBranchIds((int) $form->rec->groupId, ai_VisualGroups::getTree());
            if ($ids) $data->query->in('groupId', array_values($ids));
            else $data->query->where('1=2');
        }
        $form->toolbar->addSbBtn('Филтрирай', 'default', 'ef_icon=img/16/funnel.png');
        $data->query->orderBy('id', 'DESC');
    }
}
