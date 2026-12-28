<?php


/** Review queue for general and folder-specific customer presentations. */
class presentation_Register extends core_Manager
{
    const BUCKET = 'exportFiles';
    const LANGUAGE_PATTERN = '/^[a-z]{2,3}(-[a-z]{2})?$/D';

    public $title = 'Регистър на презентациите';
    public $singleTitle = 'Презентация';
    public $loadList = 'plg_Created,plg_Modified,plg_Search,plg_RowTools2,ai_Wrapper';
    public $canList = 'ai,aiMaster,ceo,admin';
    public $canRead = 'aiMaster,ceo,admin';
    public $canEdit = 'aiMaster,ceo,admin';
    public $canAdd = 'no_one';
    public $canDelete = 'ai,aiMaster,ceo,admin';
    public $canDeletesysdata = 'ceo,admin';
    public $canLookup = 'ai,aiMaster,ceo,admin';
    public $canArchive = 'ai,aiMaster,ceo,admin';
    public $searchFields = 'title,language,keywords';
    public $listFields = 'title,folderId,language,audience,keywords,pdf,pptx,recipe,review,usageTerms,createdOn,createdBy,modifiedBy';


    public function description()
    {
        $this->FLD('title', 'varchar(180)', 'caption=Заглавие,mandatory');
        $this->FLD('language', 'varchar(10)', 'caption=Език,mandatory');
        $this->FLD('audience', 'enum(general=Обща,segment=Клиентски сегмент,individual=Конкретен клиент)', 'caption=Аудитория,input=none');
        $this->FLD('folderId', 'key(mvc=doc_Folders,select=title,allowEmpty)', 'caption=Папка,input=none');
        $this->FLD('keywords', 'varchar(255)', 'caption=Продукти и пазар');
        $this->FLD('pdf', 'fileman_FileType(bucket=exportFiles)', 'caption=PDF,input=none');
        $this->FLD('pptx', 'fileman_FileType(bucket=exportFiles)', 'caption=PowerPoint,input=none');
        $this->FLD('recipe', 'fileman_FileType(bucket=exportFiles)', 'caption=Рецепта,input=none');
        $this->FLD('fingerprint', 'varchar(64)', 'input=none,column=none');
        $this->FLD('review', 'enum(pending=За преглед,pdf=Одобрен PDF,pptx=Одобрен PowerPoint,retired=Спрян)', 'caption=Повторно използване,mandatory');
        $this->FLD('usageTerms', 'varchar(255)', 'caption=За кого и при какви условия,hint=Проверете правата за снимки и марки и поверителните данни. За PowerPoint проверете и бележките и скритите слайдове.');
        $this->setDbUnique('fingerprint');
        $this->setDbIndex('review,language');
        $this->setDbIndex('folderId,review');
        $this->setDbIndex('recipe');
        $this->setDbIndex('pdf');
        $this->setDbIndex('pptx');
    }


    /** Following an exported link must not bypass the customer folder boundary. */
    public static function canAccessSource($fh)
    {
        $query = self::getQuery();
        $query->where(array("#recipe = '[#1#]' AND #folderId IS NOT NULL", $fh));
        $query->show('folderId');
        while ($rec = $query->fetch()) {
            if ($rec->folderId && !self::accessibleFolder($rec->folderId)) return false;
        }

        return true;
    }


    /** Older exports have no marker. Trust only one exact, still valid archive association. */
    public static function archivedSource($fh, $format)
    {
        if (!in_array($format, array('pdf', 'pptx'), true) || !self::haveRightFor('list')) return null;
        $query = self::getQuery();
        self::restrictAuthor($query);
        $query->where(array("#{$format} = '[#1#]' AND #recipe IS NOT NULL", $fh));
        $found = null;
        while ($rec = $query->fetch()) {
            if (!$rec->recipe || ($rec->folderId && !self::accessibleFolder($rec->folderId))
                || self::fingerprint($rec, $rec->createdBy, false) !== $rec->fingerprint) continue;
            if ($found && $found !== $rec->recipe) return null;
            $found = $rec->recipe;
        }

        return $found;
    }


    /** Keep folder access independent of the user's rights to administer the register. */
    public static function accessibleFolder($folderId, $userId = null)
    {
        if (!$folderId) return null;
        $folder = doc_Folders::fetch((int) $folderId, '*', false);
        if (!$folder || $folder->state === 'rejected' || $folder->access === 'secret'
            || !doc_Folders::haveRightToObject($folder, $userId)) return null;

        return $folder;
    }


    protected static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if (!empty($rec->folderId) && !self::accessibleFolder($rec->folderId, $userId)) {
            $roles = 'no_one';
        } elseif ($action === 'delete' && $rec && $roles !== 'no_one') {
            $userId = $userId ?? core_Users::getCurrent();
            if ($userId <= 0 || (int) ($rec->createdBy ?? 0) !== (int) $userId) {
                $roles = 'ceo,admin';
            }
        }
    }


    private static function restrictAuthor($query)
    {
        if (!self::haveRightFor('read')) {
            $query->where(array('#createdBy = [#1#]', (int) core_Users::getCurrent()));
        }
    }


    /** Apply the same visibility rules to the list and the folder shortcut. */
    public static function restrictList($query, $folderId)
    {
        self::restrictAuthor($query);
        if ($folderId) {
            $query->where(self::accessibleFolder($folderId) ? array('#folderId = [#1#]', (int) $folderId) : '1=2');
        } else {
            $query->where('#folderId IS NULL');
        }
    }


    /** Bind the review to the actual versions in Fileman, even if a handle gets reused. */
    private static function fingerprint($rec, $author, $creating, &$invalidField = null)
    {
        $versions = array('author' => (int) $author);
        // Keep existing general fingerprints intact when upgrading.
        if (!empty($rec->folderId)) $versions['folderId'] = (int) $rec->folderId;
        $buckets = array(fileman_Buckets::fetchByName(self::BUCKET));
        // Без smart готовите файлове идват от сървъра на Аида при файловете от разговорите
        if (!cls::load('presentation_Toolbox', true)) $buckets[] = fileman_Buckets::fetchByName('aiDialogs');
        foreach (array('pdf' => '/\.pdf$/iD', 'pptx' => '/\.pptx$/iD', 'recipe' => '/\.presentation(?:_\d+)?\.json$/iD') as $field => $pattern) {
            if (empty($rec->{$field})) continue;
            $file = fileman_Files::fetchByFh($rec->{$field});
            if (!$file || !in_array($file->bucketId, array_filter($buckets)) || $file->state !== 'active'
                || !preg_match($pattern, $file->name) || !fileman_Files::haveRightFor('single', $file)
                || ($creating && $file->createdBy != $author)) {
                $invalidField = $field === 'recipe' ? 'source_fh' : $field . '_fh';
                return null;
            }
            $versions[$field] = (int) $file->dataId;
        }

        return isset($versions['pdf']) || isset($versions['pptx']) ? hash('sha256', json_encode($versions)) : null;
    }


    public static function archive($params, $folderId = null)
    {
        if (!self::haveRightFor('archive')) return array('error' => 'Archive access denied.', 'reason' => 'no_access');
        if (!in_array($params['final'] ?? false, array(true, 1, '1', 'true'), true)
            || !in_array($params['audience'] ?? '', array('general', 'segment', 'individual'), true)) {
            return array('status' => 'skipped', 'reason' => 'not_final_or_not_customer_facing');
        }
        // Без smart няма пакет presentation: пази се всичко, както е по подразбиране
        $mode = cls::load('presentation_Setup', true) ? presentation_Setup::get('ARCHIVE_MODE') : 'all';
        $requested = in_array($params['requested'] ?? false, array(true, 1, '1', 'true'), true);
        if (!$requested && $mode !== 'all' && !($mode === 'general' && $params['audience'] !== 'individual')) {
            return array('status' => 'skipped', 'reason' => 'archive_policy', 'mode' => $mode);
        }
        if ($params['audience'] === 'individual') {
            $folder = self::accessibleFolder($folderId);
            if (!$folder) return array('error' => 'An accessible customer folder is required. Specify folderHandle (#F...).',
                'reason' => 'folder_unavailable', 'field' => 'folderHandle');
        } elseif ($folderId || isset($params['folderHandle'])) {
            return array('error' => 'A folder is only valid for an individual customer presentation.',
                'reason' => 'folder_mismatch', 'field' => 'folderHandle');
        }
        $rec = (object) array(
            'title' => trim($params['title']),
            'language' => strtolower(trim($params['language'])),
            'audience' => $params['audience'],
            'folderId' => $folder->id ?? null,
            'keywords' => trim($params['keywords'] ?? ''),
            'pdf' => $params['pdf_fh'] ?? null,
            'pptx' => $params['pptx_fh'] ?? null,
            'recipe' => $params['source_fh'] ?? null,
            'review' => 'pending',
        );
        if ($rec->title === '' || !preg_match(self::LANGUAGE_PATTERN, $rec->language)) {
            return array('error' => 'Supply a title and a language code such as bg or en.', 'reason' => 'invalid_metadata',
                'field' => $rec->title === '' ? 'title' : 'language');
        }
        $rec->fingerprint = self::fingerprint($rec, core_Users::getCurrent(), true, $invalidField);
        if (!$rec->fingerprint) {
            return array('error' => 'Use your own accessible final PDF or PPTX and optional .presentation.json in exportFiles.',
                'reason' => 'invalid_export', 'field' => $invalidField ?? 'pdf_fh or pptx_fh');
        }

        // A retry must never change metadata or reopen a retired edition.
        $condition = array("#fingerprint = '[#1#]'", $rec->fingerprint);
        $saved = self::fetch($condition);
        if (!$saved) {
            self::save($rec, null, 'ignore');
            $saved = self::fetch($condition, '*', false);
        }

        if (!$saved) return array('error' => 'Could not verify the archive entry. Retry with the same files.',
            'reason' => 'unconfirmed_write', 'stage' => 'save', 'outcomeUnknown' => true);
        $receipt = array('materialId' => (int) $saved->id, 'status' => $saved->review);
        if (!empty($saved->folderId)) $receipt['folderHandle'] = doc_Folders::getHandle($saved->folderId);

        return $receipt;
    }


    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) return;
        $rec = $form->rec;
        $rec->language = strtolower(trim($rec->language));
        if (!preg_match(self::LANGUAGE_PATTERN, $rec->language)) {
            $form->setError('language', 'Въведете езиков код като bg или en.');
        }
        if (!in_array($rec->review, array('pdf', 'pptx'), true)) return;
        $stored = $mvc->fetch($rec->id);
        if (empty($stored->{$rec->review}) || self::fingerprint($stored, $stored->createdBy, false) !== $stored->fingerprint) {
            $form->setError('review', 'Избраният файл липсва, променен е или няма достъп до комплекта. Регистрирайте актуалната версия.');
        }
        if (trim($rec->usageTerms ?? '') === '') {
            $form->setError('usageTerms', 'Уточнете разрешената употреба на проверената версия.');
        }
    }


    /** A changed or inaccessible edition must not look approved in the review list either. */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (!isset($row->review) || !in_array($rec->review, array('pdf', 'pptx'), true)) return;
        if (self::fingerprint($rec, $rec->createdBy, false) !== $rec->fingerprint) {
            $row->review = tr('Променена или недостъпна версия');
        }
    }


    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $form = $data->listFilter;
        $form->setFieldType('folderId', 'key2(mvc=doc_Folders,allowEmpty,restrictViewAccess=yes,forceAjax,savePrevSearch=no)');
        $form->setField('folderId', 'input=input,silent,placeholder=Общи презентации,width=250px');
        $form->showFields = 'folderId,review,language,search';
        $form->view = 'horizontal';
        $form->setOptions('review', array('' => 'Всички') + $form->getFieldType('review')->options);
        $form->input(null, 'silent');
        self::restrictList($data->query, (int) ($form->rec->folderId ?? 0));
        foreach (array('review', 'language') as $field) {
            if (!empty($form->rec->{$field})) {
                $data->query->where(array("#{$field} = '[#1#]'", strtolower($form->rec->{$field})));
            }
        }
        $form->toolbar->addSbBtn('Филтрирай', 'default', 'ef_icon=img/16/funnel.png');
        $data->query->orderBy('id', 'DESC');
    }


    /** The refresh path is internal and always restricted to one accessible customer folder. */
    public static function findPresentations($params, $limit, $offset, $folderId = null)
    {
        if (!self::haveRightFor('lookup')) return array('error' => 'Register access denied.', 'reason' => 'no_access');
        $refresh = $params['kind'] === 'refresh';
        $folder = self::accessibleFolder($folderId);
        if (!$folder && ($refresh || $folderId || isset($params['folderHandle']))) {
            return array('error' => 'Specify one accessible customer folder (#F...) for this lookup.',
                'reason' => 'folder_unavailable', 'field' => 'folderHandle');
        }
        $query = self::getQuery();
        $query->in('review', $refresh ? array('pending', 'pdf', 'pptx') : array('pdf', 'pptx'));
        if (!$folder) {
            $query->where('#folderId IS NULL');
        } elseif ($refresh || isset($params['folderHandle'])) {
            $query->where(array('#folderId = [#1#]', $folder->id));
        } else {
            $query->where(array('(#folderId IS NULL OR #folderId = [#1#])', $folder->id));
        }
        if (!empty($params['language'])) $query->where(array("#language = '[#1#]'", strtolower($params['language'])));
        if (!empty($params['query'])) plg_Search::applySearch($params['query'], $query);
        $query->orderBy('id', 'DESC');
        $query->startFrom($offset);
        $query->limit($limit + 1);
        $items = array();
        $scanned = 0;
        while ($rec = $query->fetch()) {
            if (++$scanned > $limit) break;
            if (!$refresh && (empty($rec->usageTerms) || empty($rec->{$rec->review}))) continue;
            if (self::fingerprint($rec, $rec->createdBy, false) !== $rec->fingerprint) continue;
            $item = array('materialId' => (int) $rec->id, 'title' => $rec->title, 'language' => $rec->language,
                'createdOn' => $rec->createdOn, 'audience' => $rec->audience,
                'keywords' => $rec->keywords, 'usageTerms' => $rec->usageTerms ?? null, 'review' => $rec->review);
            if ($rec->folderId) {
                $item['folderHandle'] = doc_Folders::getHandle($folder);
                $item['customer'] = $folder->title;
            }
            if ($refresh) {
                foreach (array('recipe' => 'source_fh', 'pptx' => 'pptx_fh', 'pdf' => 'pdf_fh') as $field => $key) {
                    if (!empty($rec->{$field})) $item[$key] = $rec->{$field};
                }
            } else {
                $item['file'] = aida_utility_FileInfo::getReference($rec->{$rec->review});
            }
            $items[] = $item;
        }

        return array('items' => $items, 'nextOffset' => $scanned > $limit ? $offset + $limit : null);
    }
}
