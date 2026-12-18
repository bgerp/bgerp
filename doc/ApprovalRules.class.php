<?php


/**
 * Правила за одобрение на документи
 *
 *
 * @category  bgerp
 * @package   doc
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class doc_ApprovalRules extends core_Manager
{
    /**
     * Заглавие
     */
    public $title = 'Правила за одобрение';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Правило за одобрение';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_RowTools2, plg_Created, plg_Modified, plg_SystemWrapper, plg_Sorting, plg_SaveAndNew';


    /**
     * Кой може да го разглежда?
     */
    public $canList = 'admin';


    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'admin';


    /**
     * Кой има право да променя?
     */
    public $canEdit = 'admin';


    /**
     * Кой може да го изтрие?
     */
    public $canDelete = 'admin';


    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'docClassId,folders,users,roles,threshold,approvers,notificationPriority,createdOn,createdBy';


    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('docClassId', 'class(interface=doc_ApprovalIntf,select=title,allowEmpty)', 'caption=Документ,mandatory,silent,removeAndRefreshForm=threshold');
        $this->FLD('folders', 'keylist2(mvc=doc_Folders,select=title,allowEmpty,restrictViewAccess=no)', 'caption=Папки,placeholder=Всички,class=w100,hint=Правило с избрани папки изключва общите правила за тези папки');
        $this->FLD('users', 'users(roles=powerUser,rolesForTeams=ceo|admin,rolesForAll=ceo|admin)', 'caption=Важи за->Потребители,hint=Потребителят, който активира документа, е избран или има някоя от ролите');
        $this->FLD('roles', 'keylist(mvc=core_Roles,select=role,groupBy=type,orderBy=orderByRole)', 'caption=Важи за->Роли,placeholderType=all,hint=Потребителят, който активира документа, е избран или има някоя от ролите');
        $this->FLD('threshold', 'double(smartRound,Min=0)', 'caption=Праг,placeholder=Винаги');
        $this->FLD('approvers', 'userList(showClosedUsers=no)', 'caption=Одобряващи,mandatory');
        $this->FLD('notificationPriority', 'enum(normal=Нормална,warning=Спешна,alert=Критична)', 'caption=Нотификация,notNull,value=normal,maxRadio=3');

        $this->setDbIndex('docClassId');
    }


    /**
     * Документите, за които може да има правила
     *
     * @return array $res - classId => заглавие
     */
    public static function getDocumentOptions()
    {
        $res = array();
        $options = core_Classes::getOptionsByInterface('doc_ApprovalIntf', 'title');
        foreach ($options as $classId => $title) {
            if (!cls::load($classId, true)) continue;

            $Intf = cls::getInterface('doc_ApprovalIntf', $classId);
            if ($Intf->getApprovalMeasure() !== null) {
                $res[$classId] = $title;
            }
        }

        return $res;
    }


    /**
     * Подготовка на формата за редакция
     */
    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $form = &$data->form;
        $rec = $form->rec;

        $options = self::getDocumentOptions();
        $form->setOptions('docClassId', array('' => '') + $options);

        // При един вид документ той се избира, за да се покаже мярката на прага
        if (countR($options) == 1) {
            $form->setDefault('docClassId', key($options));
        }

        // Прагът се показва след избор на документ, с неговата мярка
        if (!empty($rec->docClassId) && cls::load($rec->docClassId, true)) {
            $measure = cls::getInterface('doc_ApprovalIntf', $rec->docClassId)->getApprovalMeasure();
            if (is_object($measure)) {
                $form->setField('threshold', array('caption' => $measure->caption ?? 'Праг', 'unit' => $measure->unit ?? null));
            }
        } else {
            $form->setField('threshold', 'input=none');
        }
    }


    /**
     * Филтър на списъка по документ и папка
     */
    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->listFilter->FLD('folder', 'key2(mvc=doc_Folders,select=title,allowEmpty,restrictViewAccess=no)', 'caption=Папка,placeholderType=all');
        $data->listFilter->setFieldTypeParams('docClassId', array('allowEmpty' => 'allowEmpty'));
        $data->listFilter->setField('docClassId', array('placeholderType' => 'all', 'removeAndRefreshForm' => null));
        $data->listFilter->setOptions('docClassId', array('' => '') + self::getDocumentOptions());
        $data->listFilter->showFields = 'docClassId,folder';
        $data->listFilter->view = 'horizontal';
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        $data->listFilter->input('docClassId,folder', 'silent');

        $rec = $data->listFilter->rec;
        if (!empty($rec->docClassId)) {
            $data->query->where(array("#docClassId = [#1#]", $rec->docClassId));
        }
        if (!empty($rec->folder)) {
            $data->query->likeKeylist('folders', '|' . (int) $rec->folder . '|');
        }
    }


    /**
     * Проверка за правило със същия праг за същия документ и папки
     */
    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) {

            return;
        }

        $rec = $form->rec;
        $query = self::getQuery();
        $query->where(array("#docClassId = [#1#]", $rec->docClassId));
        if (isset($rec->threshold)) {
            $query->where(array("#threshold = [#1#]", $rec->threshold));
        } else {
            $query->where('#threshold IS NULL');
        }
        if (!empty($rec->id)) {
            $query->where(array("#id != [#1#]", $rec->id));
        }

        // Общите правила се засичат с общи, а тези с папки - при обща папка; същото и за потребителите/ролите
        $folders = keylist::toArray($rec->folders ?? null);
        while ($exRec = $query->fetch()) {
            if (!self::isSameAudience($rec, $exRec)) continue;

            $exFolders = keylist::toArray($exRec->folders ?? null);
            $bothGeneral = !countR($folders) && !countR($exFolders);
            if ($bothGeneral || countR(array_intersect_key($folders, $exFolders))) {
                $form->setError('threshold,folders,users,roles', 'Вече има правило със същия праг - добавете одобряващите в него|*!');
                break;
            }
        }

        // Празният праг лесно се пропуска, а означава одобрение на всеки документ
        $thresholdInput = $form->getField('threshold')->input ?? null;
        if (!$form->gotErrors() && !isset($rec->threshold) && $thresholdInput != 'none') {
            $form->setWarning('threshold', 'Без праг правилото важи за всеки документ от този вид, независимо от стойността|*!');
        }
    }


    /**
     * Дали две правила засягат едни и същи хора: и двете за всички или с общ потребител/роля
     */
    private static function isSameAudience($rec1, $rec2)
    {
        $isGeneral1 = empty($rec1->users) && empty($rec1->roles);
        $isGeneral2 = empty($rec2->users) && empty($rec2->roles);
        if ($isGeneral1 || $isGeneral2) {

            return $isGeneral1 && $isGeneral2;
        }

        $sameUsers = array_intersect_key(keylist::toArray($rec1->users ?? null), keylist::toArray($rec2->users ?? null));
        $sameRoles = array_intersect_key(keylist::toArray($rec1->roles ?? null), keylist::toArray($rec2->roles ?? null));

        return countR($sameUsers) || countR($sameRoles);
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (empty($rec->folders)) {
            $row->folders = tr('Всички');
        }
        if (empty($rec->users) && empty($rec->roles)) {
            $row->users = tr('Всички');
        }

        if (!isset($rec->threshold)) {
            $row->threshold = tr('Винаги');
        } elseif (cls::load($rec->docClassId, true)) {
            $measure = cls::getInterface('doc_ApprovalIntf', $rec->docClassId)->getApprovalMeasure();
            if (is_object($measure)) {
                $row->threshold = tr($measure->caption ?? '') . ': ' . $row->threshold . " <span class='quiet'>" . tr($measure->unit ?? '') . '</span>';
            }
        }
    }


    /**
     * Правилата за вида документ в папката, които важат за потребителя (с общите)
     *
     * @param int      $classId  - ид на класа на документа
     * @param int|null $folderId - папка на документа
     * @param int|null $userId   - потребителят, който активира документа (null за текущия)
     *
     * @return array $res
     */
    public static function getRules($classId, $folderId, $userId = null)
    {
        $query = self::getQuery();
        $query->where(array("#docClassId = [#1#]", $classId));
        $query->where("#folders IS NULL OR #folders = ''");
        if (!empty($folderId)) {
            $query->likeKeylist('folders', '|' . (int) $folderId . '|', true);
        }

        // Важи, ако потребителят е избран изрично или има някоя от ролите (с наследените)
        $userId = $userId ?? core_Users::getCurrent();
        $userRoles = keylist::toArray(core_Users::getRoles($userId));
        $res = array();
        foreach ($query->fetchAll() as $id => $rRec) {
            if (empty($rRec->users) && empty($rRec->roles)) {
                $rRec->_userLevel = 0;
            } elseif (keylist::isIn($userId, $rRec->users ?? null)) {
                $rRec->_userLevel = 2;
            } elseif (countR(array_intersect_key(keylist::toArray($rRec->roles ?? null), $userRoles))) {
                $rRec->_userLevel = 1;
            } else {
                continue;
            }
            $res[$id] = $rRec;
        }

        return $res;
    }


    /**
     * Избира правилото, което се прилага за стойността
     *
     * Печелят най-конкретните правила: с папка пред без папка, после избран потребител пред роля пред всички;
     * от тях - най-високият надвишен праг
     *
     * @param array            $rules - правила от getRules()
     * @param float|false|null $value - стойност на документа
     *
     * @return stdClass|null $res
     */
    public static function selectRule($rules, $value)
    {

        $maxLevel = 0;
        foreach ($rules as $rRec) {
            $maxLevel = max($maxLevel, self::getSpecificity($rRec));
        }

        $res = null;
        foreach ($rules as $rRec) {
            if (self::getSpecificity($rRec) != $maxLevel) continue;

            $threshold = $rRec->threshold ?? 0;
            if ($value !== false && isset($rRec->threshold) && $value <= $threshold) continue;

            if (!$res || $threshold > ($res->threshold ?? 0)) {
                $res = $rRec;
            }
        }

        return $res;
    }


    /**
     * Колко конкретно е правилото: папката тежи повече от изрично избрания потребител, а той - от ролята
     */
    private static function getSpecificity($rRec)
    {
        return (empty($rRec->folders) ? 0 : 3) + ($rRec->_userLevel ?? 0);
    }
}
