<?php


/**
 * История на файловете
 *
 * @category  bgerp
 * @package   bgerp
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class bgerp_F extends core_Manager
{
    /**
     * Заглавие
     */
    public $title = 'Издадени линкове към файлове';
    
    
    /**
     * Да не се кодират id-тата
     */
    public $protectId = false;
    
    
    public $loadList = 'plg_Created';
    
    
    public $canAdd = 'no_one';
    
    
    public $canDelete = 'no_one';
    
    
    public $canEdit = 'no_one';
    public $canRevoke = 'user';

    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if ($action == 'revoke' && $rec) {
            $file = fileman_Files::fetchByFh($rec->fileHnd);
            if (!self::isActiveLink($rec) || !$file || !fileman_Files::haveRightFor('single', $file, $userId)
                || ($rec->createdBy != $userId && !haveRole('admin', $userId))) {
                $roles = 'no_one';
            }
        }
    }
    
    
    public function description()
    {
        cls::get('fileman_Files');
        
        // Линкът към стара версия пази и номера след манипулатора.
        $this->FLD('fileHnd', 'varchar(48)', 'notNull, caption=Манипулатор, input=none');
        $this->FLD('key', 'varchar(64)', 'notNull, caption=Ключ, input=none,column=none');
        $this->FLD('validity', 'time(suggestions=1 ден|1 седмица|1 месец|1 година)', 'notNull, caption=Валидност, mandatory');
        // Imported viewing links may have a lifetime longer than a signed 32-bit interval.
        $this->getFieldType('validity')->dbFieldType = 'bigint';
        $this->FLD('linkType', 'enum(download=Сваляне,view=Разглеждане)', 'caption=Предназначение,input=none,value=download');
        $this->FLD('displayName', 'varchar(128)', 'caption=Име за клиента,input=none');
        $this->FLD('viewer', 'varchar(64)', 'input=none,column=none');
        $this->FLD('viewData', 'blob(serialize)', 'input=none,column=none');
        $this->FLD('dataId', 'key(mvc=fileman_Data)', 'input=none,column=none');
        $this->FLD('origin', 'varchar(96)', 'input=none,column=none');
        $this->FLD('revokedOn', 'datetime', 'caption=Оттеглен на,input=none');
        $this->setDbIndex('fileHnd,id');
        $this->setDbIndex('key');
        $this->setDbIndex('dataId,viewer');
        $this->setDbUnique('origin');
    }
    
    
    /**
     * Екшън за показване на файловете, на нерегистрираните потребители
     */
    public function act_S()
    {
        $mid = Request::get('id', 'varchar');
        $name = Request::get('n', 'varchar');
        expect404($mid && is_string($name) && $name !== '');
        $bucketId = Request::get('b');
        $name = mb_strtolower($name);
        
        // Очакваме да има изпратен документ с mid' а
        $actRec = doclog_Documents::getActionRecForMid($mid, false);
        $cid = (int) ($actRec->containerId ?? 0);
        expect404($cid > 0);
        
        // Записваме, ако не е записоно, че файла е отворено от ip
        doclog_Documents::opened($cid, $mid);
        $doc = doc_Containers::getDocument($cid);
        
        // Ако екшъна не е за изпращане вземаме него
        if (($actRec->action ?? null) != doclog_Documents::ACTION_SEND) {
            $actRecSend = doclog_Documents::getActionRecForMid($mid, doclog_Documents::ACTION_SEND);
            
            if ($actRecSend) {
                $actRec = $actRecSend;
            }
        }
        
        self::setBrowserEmail($actRec);
        
        // Записа на файла
        $docRec = $doc->fetch();
        
        expect($docRec);
        
        // Оттегленият документ не се показва навън, а черновата - да: печатът или PDF-ът ѝ вече са у получателя
        if (($docRec->state ?? '') == 'rejected') {
            requireRole('powerUser');
        }
        
        // Извличаме връзките като изпращача, но връщаме файла с правата на получателя.
        Mode::push('saveObjectsToCid', $cid);
        $sudo = false;
        try {
            $userId = (int) ($actRec->createdBy ?? 0);
            if ($userId) {
                $options = bgerp_L::getDocOptions($cid, $mid);
                $userId = (int) ($options['__userId'] ?? 0);
            }
            if ($userId > 0) {
                $sudo = core_Users::sudo($userId);
            }
            $linkedFiles = $doc->getLinkedFiles();
        } finally {
            if ($sudo) {
                core_Users::exitSudo();
            }
            Mode::pop('saveObjectsToCid');
        }
        
        $resFileHnd = '';
        
        foreach ((array) $linkedFiles as $fh => $fName) {
            $fName = mb_strtolower($fName ?? '');
            
            if ($name == $fName) {
                $fRec = fileman_Files::fetchByFh($fh);
                
                // TODO - remove !isset($bucketId)
                if ($fRec && (!isset($bucketId) || ($fRec->bucketId ?? null) == $bucketId)) {
                    $resFileHnd = $fh;
                    
                    break;
                }
            }
        }
        
        // Ако файлът липсва в подадения масив
        // Проверяваме записите
        if (!$resFileHnd) {
            foreach ((array) $linkedFiles as $fh => $fName) {
                $fRec = fileman_Files::fetchByFh($fh);
                
                if ($fRec && mb_strtolower($fRec->name ?? '') == $name) {
                    // TODO - remove !isset($bucketId)
                    if (!isset($bucketId) || ($fRec->bucketId ?? null) == $bucketId) {
                        $resFileHnd = $fh;
                        
                        break;
                    }
                }
            }
        }
        
        expect404($resFileHnd);
        
        $time = doc_Files::getFilesTime($docRec);
        $download = core_Users::isPowerUser() ? null : self::openSharedDownload($resFileHnd, $time ?? $actRec->createdOn ?? null);
        
        // Записваме в лога за файлове, информация за свалянето
        doclog_Documents::downloaded($mid, $resFileHnd);
        
        if ($download) {
            return fileman_Download::sendDownload($download);
        }

        $url = fileman_Files::generateUrl_(fileman_Versions::getHnd($resFileHnd, $time), true);

        return new Redirect($url);
    }
    
    
    /**
     * Екшън за показване на картинки на нерегистрирани потребители
     */
    public function act_T()
    {
        // MID на изпратената картинка
        $mid = Request::get('id');
        
        // Името на картинката
        $name = Request::get('n');
        expect($name, 'Липсва име на файл');
        
        // Ако няма MID, трябва да е регистриран потребител
        if (!$mid) {
            requireRole('user');
        } else {
            
            // Опитваме се да определим изпращенето от MID'a
            expect(($actRec = doclog_Documents::getActionRecForMid($mid, false)) && ($actRec->containerId), 'Няма информация.');
            
            // Записваме, ако не е записоно, че файла е отворено от ip
            doclog_Documents::opened($actRec->containerId, $mid);
            
            // Вземаме документа
            $doc = doc_Containers::getDocument($actRec->containerId);
            
            // Ако екшъна не е за изпращане вземаме него
            if ($actRec->action != doclog_Documents::ACTION_SEND) {
                $actRecSend = doclog_Documents::getActionRecForMid($mid, doclog_Documents::ACTION_SEND);
                
                if ($actRecSend) {
                    $actRec = $actRecSend;
                }
            }
            
            self::setBrowserEmail($actRec);
            
            // Запис за документа
            $docRec = $doc->fetch();
            
            // Ако е оттеглен
            if ($docRec->state == 'rejected') {
                
                // Само логнати могат да разглеждат
                requireRole('powerUser');
            }
            
            // Вземаме линкнатите файлове в документите
            $linkedImages = $doc->getLinkedImages();
            
            // Очакваме зададения да е във файла
            expect(!empty($linkedImages[$name]), 'Няма информация за файла');
        }
        
        // Запис за картинката
        $imgRec = cms_GalleryImages::fetch(array("#title = '[#1#]'", $name));
        expect($imgRec, 'Няма информация за файла');
        
        // Запис за групата
        $groupRec = cms_GalleryGroups::fetch($imgRec->groupId);
        expect($groupRec, 'Няма информация за файла');
        
        // Широчината и височината на картинката
        $width = ($groupRec->width) ? $groupRec->width : 900;
        $height = ($groupRec->height) ? $groupRec->height : 900;
        
        if ($mid) {
            $isAbsolute = false;
        } else {
            $isAbsolute = true;
        }
        
        // Генерираме thumbnail
        $Img = new thumb_Img(array($imgRec->src, $width, $height, 'fileman', 'isAbsolute' => $isAbsolute, 'mode' => 'small-no-change', 'verbalName' => $name));
        
        // Ако има MID
        if ($mid) {
            // Форсираме свалянето му
            $Img->forceDownload();
        } else {
            if (cms_GalleryImages::haveRightFor('single', $imgRec)) {
                
                // Вземаме деферед URL
                $url = $Img->getUrl('deferred');
                
                return new Redirect($url);
            }
            
            expect(false);
        }
    }
    
    
    /**
     * Сваля подадения файл
     */
    public function act_D()
    {
        $fileHnd = Request::get('id');
        
        $fName = fileman_Files::fetchByFh($fileHnd, 'name');
        
        header("Content-Disposition: attachment; filename={$fName}");
        
        return Request::forward(array('fileman_Download', 'download', 'fh' => $fileHnd, 'forceDownload' => true));
    }
    
    
    /**
     *
     *
     * @param string $key
     * @param string $name
     *
     * @return string
     */
    public static function getShortLink($key, $name)
    {
        $url = toUrl(array('F', 'G', $key, 'n' => $name), 'absolute', true, array('n'));
        return preg_replace('~^(https?://)[^/]*@~i', '$1', $url);
    }

    /** Store a viewer's immutable resource and, during migration, preserve its original issuance. */
    public static function recordView($file, $viewer, $viewData, $ttl, $name, $legacy = null)
    {
        $rec = (object) array('fileHnd' => $file->fileHnd, 'linkType' => 'view', 'viewer' => $viewer,
            'viewData' => $viewData, 'dataId' => $file->dataId, 'displayName' => mb_substr(trim(strip_tags($name)), 0, 128) ?: 'Preview',
            'key' => bin2hex(random_bytes(16)), 'validity' => (int) $ttl);
        if ($legacy) {
            $rec->origin = $legacy->origin;
            $rec->createdOn = $legacy->createdOn;
            $rec->createdBy = $legacy->createdBy;
            $rec->key = $legacy->digest;
            self::save($rec, null, 'IGNORE');
            return self::fetch(array("#origin = '[#1#]'", $rec->origin), '*', false);
        }
        expect($rec->validity > 0 && self::save($rec));
        return $rec;
    }

    private static function viewToken($rec)
    {
        return $rec->id . '-' . substr(hash_hmac('sha256', 'file-view|' . $rec->id . '|' . $rec->key, EF_SALT), 0, 32);
    }

    public static function viewUrl($rec)
    {
        $slug = trim(preg_replace('/[^a-z0-9_.-]+/i', '-', str::utf2ascii($rec->displayName)), '.-') ?: 'Preview';
        $url = toUrl(array('F', self::viewToken($rec), $slug), 'absolute-base', false);
        return preg_replace('~^(https?://)[^/]*@~i', '$1', $url);
    }

    public function action_($act)
    {
        if (!preg_match('/^([1-9][0-9]*)-[a-f0-9]{32}$/D', $act, $m)) {
            return parent::action_($act);
        }
        $rec = self::fetch((int) $m[1]);
        expect404($rec && $rec->linkType == 'view' && hash_equals(self::viewToken($rec), $act));
        return self::openView($rec);
    }

    public static function expiresOn($rec)
    {
        if ($rec->linkType == 'view') {
            return dt::timestamp2Mysql(strtotime($rec->createdOn) + $rec->validity);
        }
        return dt::addSecs($rec->validity, $rec->createdOn);
    }

    public static function isActiveLink($rec)
    {
        return $rec && empty($rec->revokedOn) && self::expiresOn($rec) > dt::now();
    }

    /** Viewer actions must recheck the grant before serving each protected resource. */
    public static function getGrantedView($id, $viewer)
    {
        $grant = core_Session::get('fileViewGrant' . $id);
        $rec = $grant && $id > 0 ? self::fetch($id) : null;
        return self::isActiveLink($rec) && $rec->linkType == 'view' && $rec->viewer === $viewer
            && hash_equals(self::viewToken($rec), $grant) ? $rec : null;
    }

    public static function openView($rec)
    {
        expect404(self::isActiveLink($rec) && $rec->linkType == 'view');
        $viewer = $rec->viewer;
        $pack = explode('_', $viewer)[0];
        expect404(core_Packs::isInstalled($pack) && cls::load($viewer, true) && method_exists($viewer, 'openPublishedView'));
        core_Session::set('fileViewGrant' . $rec->id, self::viewToken($rec));
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        return $viewer::openPublishedView($rec);
    }
    
    
    /**
     *
     *
     * @param string $fileHnd
     * @param string $expireOn
     *
     * @return NULL|string
     */
    public static function getLink($fileHnd, &$expireOn = '')
    {
        $query = self::getQuery();
        $query->where(array("#fileHnd = '[#1#]'", $fileHnd));
        $query->where("#linkType = 'download' AND #revokedOn IS NULL");

//         $query->where(array("#createdBy = '[#1#]'", core_Users::getCurrent()));
        $query->XPR('expireOn', 'datetime', 'DATE_ADD(#createdOn, INTERVAL #validity SECOND)');
        $query->where(array("#expireOn > '[#1#]'", dt::now()));
        
        $query->limit(1);
        
        $query->orderBy('expireOn', 'DESC');
        
        $rec = $query->fetch();
        
        if (!$rec) {
            
            return ;
        }
        
        $expireOn = $rec->expireOn;
        
        $fRec = fileman_Files::fetchByFh($fileHnd);
        
        return self::getShortLink($rec->key, $fRec->name);
    }
    
    
    /**
     * Екшън за генериране на линк за сваляне на файл с валидност
     */
    public function act_GetLink()
    {
        $fh = Request::get('fileHnd');
        
        $fRec = fileman_Files::fetchByFh($fh);
        
        expect($fRec);
        
        fileman_Files::requireRightFor('single', $fRec);
        
        $form = $this->getForm();
        
        $form->title = 'Линк към файл|* ' . core_Type::escape($fRec->name);
        $viewer = null;
        // A file plugin can supply a provider with issueFileView(file, ttl, name) and openPublishedView(link).
        cls::get('fileman_Files')->invoke('GetPublicLinkViewer', array(&$viewer, $fRec));
        if ($viewer) {
            $form->FNC('purpose', 'enum(download=Сваляне,view=Разглеждане)', 'caption=Предназначение,input,mandatory,radio,silent,removeAndRefreshForm=displayName,before=validity');
            $form->setDefault('purpose', 'download');
            $form->input('purpose', 'silent');
            if ($form->rec->purpose == 'view') {
                $form->setField('displayName', 'input');
                $form->setDefault('displayName', $fRec->name);
            }
        }
        
        $form->setDefault('validity', 86400 * 7);
        
        $retUrl = getRetUrl();
        
        if (empty($retUrl)) {
            $retUrl = array('fileman_Files', 'single', $fh);
        }
        
        $form->input();
        
        // Ако линка ще сочи към частна мрежа, показваме предупреждение
        if (core_App::checkCurrentHostIsPrivate()) {
            $host = defined('BGERP_ABSOLUTE_HTTP_HOST') ? BGERP_ABSOLUTE_HTTP_HOST : $_SERVER['HTTP_HOST'];
            
            $form->info = "<div class='formNotice'>" . tr("Внимание|*! |Понеже линкът сочи към локален адрес|* ({$host}), |той няма да е достъпен от други компютри в Интернет|*.") . '</div>';
        }
        
        if ($form->isSubmitted()) {
            $ttl = $form->rec->validity;
            if ($ttl <= 0) {
                $form->setError('validity', 'Въведете положителен срок');
            } elseif (!$viewer && Request::get('purpose') === 'view') {
                $form->setError('validity', 'Разглеждането вече не е достъпно за този файл');
            } elseif ($viewer && $form->rec->purpose == 'view') {
                $result = $viewer::issueFileView($fRec, $ttl, $form->rec->displayName ?? null);
                if (empty($result['url'])) {
                    $form->setError('purpose', $result['error'] ?? 'Изгледът е недостъпен');
                } else {
                    $url = $result['url'];
                }
            } else {
                $rec = (object) array('key' => bin2hex(random_bytes(16)), 'fileHnd' => $fh,
                    'linkType' => 'download', 'validity' => $ttl, 'displayName' => $fRec->name);
                expect(self::save($rec));
                fileman_Files::logWrite('Генериране на линк за сваляне', $fRec->id);
                self::logWrite('Генериран линк', $rec->id);
                $url = self::getShortLink($rec->key, $fRec->name);
            }
        }
        if (isset($url)) {
            $form->info .= ht::createElement('input', array('type' => 'text', 'value' => $url,
                'readonly' => 'readonly', 'onclick' => 'this.select()', 'style' => 'width:100%'));
            $form->setField('validity', 'input=none');
            $form->setField('displayName', 'input=none');
            if ($viewer) {
                $form->setField('purpose', 'input=none');
            }
            $form->toolbar->addBtn('Затваряне', $retUrl, 'ef_icon = img/16/close-red.png, title=' . tr('Връщане към файла') . ', class=fright');
            
            $form->title = (($form->rec->purpose ?? '') == 'view' ? 'Линк за разглеждане' : 'Линк за сваляне')
                . '|* · ' . $form->getFieldType('validity')->toVerbal($ttl);
            
            // Споделеният файл влиза в последните файлове на потребителя
            fileman_Log::updateLogInfo($fRec, 'preview');
        } else {
            $form->toolbar->addSbBtn('Създаване', 'save', 'ef_icon = img/16/world_link.png, title = ' . tr('Създаване на линк към файла'));
            $form->toolbar->addBtn('Отказ', $retUrl, 'ef_icon = img/16/close-red.png, title= ' . tr('Прекратяване на действията'));
        }
        
        Mode::set('pageMenu', 'Система');
        Mode::set('pageSubMenu', 'Файлове');
        $fInst = cls::get('fileman_Files');
        $fInst->currentTab = 'Файлове';
        
        return $fInst->renderWrapping($form->renderHtml());
    }
    
    
    /**
     * След проверка на MID или срочен ключ отваряме данните на избраната версия.
     * Без момент - текущите данни, а при манипулатор X-N - точно тази версия.
     */
    private static function openSharedDownload($fh, $time = null)
    {
        expect404($fh);
        $file = fileman_Files::fetchByFh($fh, null, $time);
        $download = fileman_Download::openDownload($file);
        fileman_Log::updateLogInfo($file, 'preview');

        return $download;
    }


    /**
     * Екшън за сваляне на файла - с валидност
     */
    public function act_G()
    {
        $key = Request::get('id');
        
        expect($key);
        
        $rec = self::fetch(array("#key = '[#1#]' AND #linkType = 'download'", $key));
        
        if (!self::isActiveLink($rec)) {
            
            return new Redirect(array('Index'), '|Изтекла или липсваща връзка', 'error');
        }
        
        $fh = $rec->fileHnd ?? '';
        if (!core_Users::isPowerUser()) {

            // Връзката е към файла, не към момента на създаването си, както и за вътрешните потребители
            return fileman_Download::sendDownload(self::openSharedDownload($fh));
        }

        $fName = fileman_Files::fetchByFh($fh, 'name');
        header("Content-Disposition: attachment; filename={$fName}");
        
        return Request::forward(array('fileman_Download', 'download', 'fh' => $fh, 'forceDownload' => true));
    }
    
    
    /**
     * Извиква се от крона. Премахва изтеклите връзки
     */
    public function cron_removeOldDownloadLinks()
    {
        // Older installations may still have this job scheduled before setup.
        return 0;
    }

    public function act_Revoke()
    {
        expect($rec = self::fetch(Request::get('id', 'int')));
        $this->requireRightFor('revoke', $rec);
        $ret = array('fileman_Files', 'single', $rec->fileHnd, 'currentTab' => 'info');
        $form = cls::get('core_Form');
        $form->title = 'Оттегляне на линк|* · ' . core_Type::escape($rec->displayName ?: $rec->fileHnd);
        $form->info = tr('След оттегляне клиентът няма да може да отвори този линк.');
        $form->input();
        if ($form->isSubmitted()) {
            $rec->revokedOn = dt::now();
            self::save($rec, 'revokedOn');
            self::logWrite('Оттегляне на линк', $rec->id);
            return new Redirect($ret);
        }
        $form->toolbar->addSbBtn('Оттегляне', 'save');
        $form->toolbar->addBtn('Отказ', $ret);
        return cls::get('fileman_Files')->renderWrapping($form->renderHtml());
    }

    public static function renderFileHistory($file)
    {
        if (!$file || !core_Users::isPowerUser() || !fileman_Files::haveRightFor('single', $file)) {
            return '';
        }
        $query = self::getQuery();
        $query->where(array("#fileHnd = '[#1#]'", $file->fileHnd));
        $query->orderBy('id', 'DESC');
        $pager = cls::get('core_Pager', array('itemsPerPage' => 20));
        $pager->setLimit($query);
        $rows = '';
        $columns = array_map('tr', array('Име', 'Предназначение', 'Издал', 'Създаден на', 'Валиден до', 'Състояние'));
        while ($rec = $query->fetch()) {
            $view = $rec->linkType == 'view';
            $type = tr($view ? 'Разглеждане' : 'Сваляне');
            $name = $rec->displayName ?: $file->name;
            $caption = core_Type::escape($name);
            $status = tr('Изтекъл');
            if (!empty($rec->revokedOn)) {
                $status = tr('Оттеглен');
            } elseif (self::isActiveLink($rec)) {
                $status = tr('Активен');
                $url = $view ? self::viewUrl($rec) : self::getShortLink($rec->key, $name);
                $caption = ht::createLink($caption, $url, null, array('target' => '_blank', 'rel' => 'noreferrer'));
                if (self::haveRightFor('revoke', $rec)) {
                    $status .= ' ' . ht::createLink('', array('F', 'revoke', $rec->id), null,
                        array('ef_icon' => 'img/16/close-red.png', 'title' => 'Оттегляне', 'target' => '_parent'));
                }
            }
            $cells = array($caption, $type, self::getVerbal($rec, 'createdBy'),
                dt::mysql2verbal($rec->createdOn ?? null), dt::mysql2verbal(self::expiresOn($rec)), $status);
            $rows .= '<tr>';
            foreach ($cells as $i => $value) {
                $rows .= '<td data-label="' . ht::escapeAttr($columns[$i]) . '">' . $value . '</td>';
            }
            $rows .= '</tr>';
        }
        if (!$rows) {
            return '';
        }
        $head = '';
        foreach ($columns as $column) {
            $head .= '<th scope="col">' . $column . '</th>';
        }
        // The file info iframe opens document links in its parent, but paging stays inside the tab.
        $pages = str_replace('<a href=', '<a target="_self" href=', (string) $pager->getHtml());
        return '<section class="fileLinkHistory" style="white-space:normal;overflow-x:auto;margin:0.75em 0">'
            . '<b>' . tr('Издадени линкове') . '</b><table class="listTable"><thead><tr>' . $head
            . '</tr></thead><tbody>' . $rows . '</tbody></table>' . $pages . '</section>';
    }
    
    
    /**
     * Запомня в браузъра имейла, до който е изпратен документът
     */
    private static function setBrowserEmail($actRec)
    {
        $actData = $actRec->data ?? null;
        $sentTo = is_object($actData) ? ($actData->to ?? null) : null;
        if (!empty($sentTo)) {
            log_Browsers::setVars(array('email' => $sentTo), false, false);
        }
    }
    
    
    /**
     * Изпълнява се след създаването на модела
     */
    public static function on_AfterSetupMVC($mvc, &$res)
    {
        core_Cron::delete("#systemId = 'removeOldDownloadLinks'");
        cls::get('fileman_Files')->invoke('PublicLinkRegistryReady');
    }
}
