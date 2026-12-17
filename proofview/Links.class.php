<?php

/** Expiring publications for a single immutable file revision. */
class proofview_Links extends core_Manager
{
    public $title = 'Линкове за разглеждане';
    public $loadList = 'plg_Created,plg_RowTools2';
    public $canRead = 'admin';
    public $canList = 'user';
    public $canWrite = 'no_one';
    public $canDelete = 'user';
    public $listFields = 'displayName,fileId,productId,expiresOn,createdBy,createdOn';
    const DEFAULT_TTL = 604800;
    const INVALID_TTL = 'Enter a positive lifetime in seconds within the supported date range.';

    public static function on_AfterPrepareListFilter($mvc, &$data)
    {
        if (!haveRole('admin')) {
            $data->query->where(array('#createdBy = [#1#]', core_Users::getCurrent()));
        }
    }

    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if ($action === 'delete' && method_exists('bgerp_F', 'recordView')) {
            $roles = 'no_one';
        }
        if ($action === 'delete' && $rec && $rec->createdBy != $userId && !haveRole('admin', $userId)) {
            $roles = 'no_one';
        }
    }

    public function description()
    {
        $this->FLD('fileId', 'key(mvc=fileman_Files,select=name)', 'caption=Файл,mandatory');
        $this->FLD('jobId', 'key(mvc=proofview_Jobs)', 'caption=Изглед');
        $this->FLD('productId', 'key(mvc=cat_Products)', 'caption=Артикул');
        $this->FLD('modelDataId', 'key(mvc=fileman_Data)', 'input=none,column=none');
        $this->FLD('displayName', 'varchar(128)', 'caption=Име за клиента');
        $this->FLD('digest', 'varchar(64)', 'input=none,column=none,single=none');
        $this->FLD('expiresOn', 'datetime', 'caption=Валиден до,mandatory');
        $this->setDbUnique('digest');
        $this->setDbIndex('jobId,expiresOn');
        $this->setDbIndex('expiresOn');
    }

    public static function canShare($file)
    {
        return $file && core_Packs::isInstalled('proofview') && haveRole('user') && !core_Users::isContractor()
            && fileman_Files::haveRightFor('single', $file) && !fileman_Files::isDanger($file, 0.00001)
            && proofview_Jobs::supports($file) && proofview_Jobs::workerAvailable();
    }

    /** Preserve the old token, author, expiry and frozen model when upgrading either package first. */
    public static function importFileLinks()
    {
        if (!method_exists('bgerp_F', 'recordView')) {
            return;
        }
        $legacy = cls::get('proofview_Links');
        $registry = cls::get('bgerp_F');
        if (!$legacy->db->isFieldExists($legacy->dbTableName, str::phpToMysqlName('modelDataId'))
            || !$registry->db->isFieldExists($registry->dbTableName, 'origin')) {
            return;
        }
        $query = self::getQuery();
        while ($rec = $query->fetch()) {
            $origin = 'proofview:' . $rec->id;
            if (bgerp_F::fetch(array("#origin = '[#1#]'", $origin), 'id')) {
                continue;
            }
            $file = fileman_Files::fetch($rec->fileId);
            if (!$file) {
                continue;
            }
            $rec->origin = $origin;
            $context = (object) array('fileId' => $rec->fileId, 'jobId' => $rec->jobId,
                'productId' => $rec->productId ?? null, 'modelDataId' => $rec->modelDataId ?? null);
            bgerp_F::recordView($file, 'proofview_Viewer', $context, strtotime($rec->expiresOn) - strtotime($rec->createdOn),
                $rec->displayName ?: $file->name, $rec);
        }
    }

    public static function issue($file, $ttl, $name = null)
    {
        if (!self::canShare($file)) {
            return array('error' => 'Viewing links are unavailable for this file or user.');
        }
        if (!self::validLifetime($ttl)) {
            return array('error' => self::INVALID_TTL);
        }
        $job = proofview_Jobs::ensure($file);
        $result = self::publish((object) array('fileId' => $file->id, 'jobId' => $job->id), $name ?: $file->name, $ttl);
        if (isset($result['url'])) {
            fileman_Files::logWrite('Създаден линк за разглеждане', $file->id);
        }

        return $result;
    }

    /** The catalog integration supplies the model template, renderer and snapshot generator. */
    public static function modelProvider()
    {
        $provider = null;
        cls::get('cat_Products')->invoke('GetPublicModelProvider', array(&$provider));

        return $provider;
    }

    public static function productTemplate($product, &$provider = null)
    {
        if (!$product || !haveRole('user') || core_Users::isContractor() || !core_Packs::isInstalled('proofview')
            || !cat_Products::haveRightFor('single', $product)) {
            return null;
        }
        $provider = self::modelProvider();

        return $provider ? $provider::getTemplate($product) : null;
    }

    public static function issueProduct($product, $ttl, $name = null, &$modelFh = null)
    {
        $key = self::productTemplate($product, $provider);
        if (!self::validLifetime($ttl)) {
            return array('error' => self::INVALID_TTL);
        }
        try {
            $model = $key ? $provider::prepare($key) : null;
        } catch (Throwable $e) {
            reportException($e);
            return array('error' => 'The client 3D model could not be prepared.');
        }
        if (!$model) {
            return array('error' => 'No client 3D view is available for this product.');
        }
        $result = self::publish((object) array('productId' => $product->id, 'fileId' => $model->id,
            'modelDataId' => $model->dataId), $name ?: $product->name, $ttl);
        if (isset($result['url'])) {
            cat_Products::logWrite('Създаден клиентски 3D линк', $product->id);
            $modelFh = $model->fileHnd;
        }

        return $result;
    }

    private static function validLifetime($ttl)
    {
        $seconds = filter_var($ttl, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
        return $seconds !== false && $seconds <= 253402214400 - time();
    }

    private static function publish($rec, $name, $seconds)
    {
        if (method_exists('bgerp_F', 'recordView')) {
            $file = fileman_Files::fetch($rec->fileId);
            $link = bgerp_F::recordView($file, 'proofview_Viewer', $rec, $seconds, $name);
            return array('url' => bgerp_F::viewUrl($link), 'name' => $link->displayName,
                'expiresAt' => date(DATE_ATOM, strtotime(bgerp_F::expiresOn($link))));
        }
        $token = bin2hex(random_bytes(16));
        $rec->digest = hash('sha256', $token);
        $rec->expiresOn = date('Y-m-d H:i:s', time() + $seconds);
        $rec->displayName = mb_substr(trim(strip_tags($name)), 0, 128) ?: 'Preview';
        expect(self::save($rec));

        $slug = trim(preg_replace('/[^a-z0-9_.-]+/i', '-', str::utf2ascii($rec->displayName)), '.-') ?: 'Preview';
        $url = toUrl(array('v', $token, $slug), 'absolute-base', false);
        // Core absolute URLs can carry the current request's HTTP Basic credentials.
        if (!empty($_SERVER['PHP_AUTH_USER'])) {
            $auth = $_SERVER['PHP_AUTH_USER'] . ':' . ($_SERVER['PHP_AUTH_PW'] ?? '') . '@';
            $url = str_replace('://' . $auth, '://', $url);
        }

        return array('url' => $url, 'name' => $rec->displayName,
            'expiresAt' => date(DATE_ATOM, strtotime($rec->expiresOn)));
    }

    public function act_Create()
    {
        $productId = Request::get('productId', 'int');
        $product = $productId ? cat_Products::fetch($productId) : null;
        $file = $productId ? null : fileman_Files::fetchByFh(Request::get('fh', 'varchar'));
        expect($productId ? self::productTemplate($product) : self::canShare($file), '403');
        if (!$productId && method_exists('bgerp_F', 'recordView')) {
            return new Redirect(array('F', 'GetLink', 'fileHnd' => $file->fileHnd, 'purpose' => 'view', 'ret_url' => getRetUrl()));
        }
        $form = cls::get('core_Form');
        $form->title = 'Линк за разглеждане||Viewing link';
        $form->FLD('validity', 'time(suggestions=1 час|1 ден|1 седмица|30 дни)', 'caption=Валидност||Lifetime,mandatory');
        $form->setDefault('validity', self::DEFAULT_TTL);
        $form->FLD('displayName', 'varchar(128)', 'caption=Име за клиента');
        $form->setDefault('displayName', $productId ? $product->name : $file->name);
        $form->input();
        $ret = getRetUrl() ?: ($productId ? array('cat_Products', 'single', $productId) : array('fileman_Files', 'single', $file->fileHnd));
        if ($form->isSubmitted()) {
            $link = $productId ? self::issueProduct($product, $form->rec->validity, $form->rec->displayName, $modelFh)
                : self::issue($file, $form->rec->validity, $form->rec->displayName);
            if (isset($link['error'])) {
                $form->setError('validity', $link['error']);
            } else {
                $form->setField('validity', 'input=none');
                $form->setField('displayName', 'input=none');
                $form->info = ht::createElement('input', array('type' => 'text', 'value' => $link['url'],
                    'readonly' => 'readonly', 'onclick' => 'this.select()', 'style' => 'width:100%', 'aria-label' => tr('Линк||Link'))) .
                    '<p>' . tr('Валиден до||Valid until') . ' ' . dt::mysql2verbal(date('Y-m-d H:i:s', strtotime($link['expiresAt']))) . '</p>';
                $form->toolbar->addBtn('Затваряне||Close', $ret, 'ef_icon=img/16/close-red.png');
                if (method_exists('bgerp_F', 'recordView')) {
                    $form->toolbar->addBtn('Издадени линкове||Issued links', array('fileman_Files', 'single', $modelFh, 'currentTab' => 'info'), 'ef_icon=img/16/link.png');
                } else {
                    $form->toolbar->addBtn('Издадени линкове||Issued links', array('proofview_Links'), 'ef_icon=img/16/link.png');
                }
            }
        }
        if (!$form->isSubmitted() || isset($link['error'])) {
            $form->toolbar->addSbBtn('Създай линк||Create link', 'save', 'ef_icon=img/16/link.png');
            $form->toolbar->addBtn('Отказ||Cancel', $ret, 'ef_icon=img/16/close-red.png');
        }

        return cls::get('fileman_Files')->renderWrapping($form->renderHtml());
    }
}
