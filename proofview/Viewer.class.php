<?php

/** Fileman and public sessions share the same raster transport. */
class proofview_Viewer extends core_Manager
{
    public $canRead = 'no_one';
    public $canWrite = 'no_one';

    private static function unavailable()
    {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: private, no-store');
        $internal = Request::get('share') === null && Request::get('fh') !== null;
        echo $internal ? tr('Изгледът на файла е недостъпен.||The file preview is unavailable.')
            : tr('Изгледът е недостъпен или срокът на линка е изтекъл.||The view is unavailable or the link has expired.');
        exit;
    }

    /** Докато пирамидата се подготвя отново, разглеждачът повтаря същите плочки след Retry-After. */
    private static function preparing()
    {
        http_response_code(503);
        header('Retry-After: 30');
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: private, no-store');
        echo tr('Изгледът се подготвя отново.||The view is being prepared again.');
        exit;
    }

    public function act_Open()
    {
        self::openLink(Request::get('key', 'varchar'));
    }

    public static function issueFileView($file, $ttl, $name)
    {
        return proofview_Links::issue($file, $ttl, $name);
    }

    public static function openPublishedView($rec)
    {
        header('Location: ' . toUrl(array('proofview_Viewer', empty($rec->viewData->productId) ? 'file' : 'box',
            'share' => 'f' . $rec->id)), true, 303);
        exit;
    }

    public static function openLink($key)
    {
        if (!core_Packs::isInstalled('proofview') || !is_string($key) || !preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{64})$/D', $key)) {
            self::unavailable();
        }
        if (method_exists('bgerp_F', 'recordView')) {
            $imported = bgerp_F::fetch(array("#viewer = 'proofview_Viewer' AND #key = '[#1#]'", hash('sha256', $key)));
            if ($imported) {
                if (!bgerp_F::isActiveLink($imported)) {
                    self::unavailable();
                }
                return bgerp_F::openView($imported);
            }
        }
        $link = proofview_Links::fetch(array("#digest = '[#1#]' AND #expiresOn > '[#2#]'", hash('sha256', $key), dt::now()));
        if (!$link) {
            self::unavailable();
        }
        core_Session::set('proofviewGrant' . $link->id, $link->digest);
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        header('Location: ' . toUrl(array('proofview_Viewer', empty($link->productId) ? 'file' : 'box', 'share' => $link->id)), true, 303);
        exit;
    }

    private static function sharedLink($share)
    {
        if (is_string($share) && preg_match('/^f([1-9][0-9]*)$/D', $share, $m)) {
            $issued = method_exists('bgerp_F', 'getGrantedView') ? bgerp_F::getGrantedView((int) $m[1], __CLASS__) : null;
            if (!$issued || !core_Packs::isInstalled('proofview')) {
                self::unavailable();
            }
            $link = $issued->viewData;
            $link->displayName = $issued->displayName;
            $link->expiresOn = bgerp_F::expiresOn($issued);
            return $link;
        }
        if (!ctype_digit((string) $share)) {
            self::unavailable();
        }
        $grant = core_Session::get('proofviewGrant' . $share);
        $link = $grant && $share > 0 && core_Packs::isInstalled('proofview') ? proofview_Links::fetch($share) : null;
        if (!$link || $link->expiresOn <= dt::now() || !hash_equals($link->digest, $grant)) {
            self::unavailable();
        }
        if (method_exists('bgerp_F', 'recordView')) {
            $issued = bgerp_F::fetch(array("#origin = '[#1#]'", 'proofview:' . $link->id));
            if ($issued && !bgerp_F::isActiveLink($issued)) {
                self::unavailable();
            }
        }

        return $link;
    }

    public function act_Box()
    {
        $share = Request::get('share', 'varchar');
        $link = self::sharedLink($share);
        // Keep the original viewer and its grant for existing /v/ and /F/ links.
        $provider = !empty($link->productId) ? proofview_Links::modelProvider() : null;
        $file = $provider ? fileman_Files::fetch($link->fileId) : null;
        if (!$file || !$link->modelDataId || $file->dataId != $link->modelDataId || fileman_Files::isDanger($file, 0.00001)) {
            self::unavailable();
        }
        core_Session::pause();
        if (Request::get('model', 'int') == 1) {
            $path = fileman_Data::fetchField($link->modelDataId, 'path');
            if (!$path || !is_readable($path)) {
                self::unavailable();
            }
            self::headers('application/octet-stream');
            readfile($path);
            exit;
        }
        self::headers('text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src data:; connect-src 'self'; frame-ancestors 'self'; base-uri 'none'");
        $modelUrl = toUrl(array($this, 'box', 'share' => $share, 'model' => 1));
        echo $provider::render($link->displayName, $modelUrl);
        exit;
    }

    private static function access()
    {
        if (!core_Packs::isInstalled('proofview')) {
            self::unavailable();
        }
        // Check presence before varchar conversion turns a missing parameter into an empty string.
        if (Request::get('share') !== null) {
            $share = Request::get('share', 'varchar');
            $link = self::sharedLink($share);
            if (!empty($link->productId)) {
                self::unavailable();
            }
            $job = proofview_Jobs::fetch($link->jobId);
            $file = fileman_Files::fetch($link->fileId);
            // Прагът за нови линкове не променя валидността на издадените.
            if (!$job || !$file || (int) ($file->dataId ?? 0) !== (int) ($job->dataId ?? 0) || fileman_Files::isDanger($file, 0.00001)
                || !proofview_Jobs::supports($file, false) || ($job->ext ?? '') !== fileman_Files::getExt($file->name ?? '')) {
                self::unavailable();
            }

            return array($file, proofview_Jobs::touch($job, $file), array('share' => $share), $link->expiresOn, $link->displayName ?: $file->name);
        }
        $fh = Request::get('fh', 'varchar');
        $file = $fh ? fileman_Files::fetchByFh($fh) : null;
        if (!$file || !fileman_Files::haveRightFor('single', $file) || fileman_Files::isDanger($file, 0.00001) || !proofview_Jobs::supports($file)) {
            self::unavailable();
        }

        return array($file, proofview_Jobs::ensure($file), array('fh' => $file->fileHnd), null, $file->name);
    }

    /** Links and partners get only the public views; employees see every layer. */
    private static function publicOnly($scope)
    {
        return isset($scope['share']) || core_Users::isContractor();
    }

    private static function headers($type, $cacheControl = 'private, no-store')
    {
        header('Content-Type: ' . $type);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: ' . $cacheControl);
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
    }

    public function act_File()
    {
        list($file, $job, $scope, $expiresOn, $name) = self::access();
        self::headers('text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; connect-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
        $tpl = getTplFromFile('proofview/tpl/Viewer.shtml');
        // The first view starts without a separate manifest request. Layer names must not form template places.
        $tpl->replace(str_replace('[', '&#91;', ht::escapeAttr(self::manifestJson($job, $scope, $expiresOn))), 'MANIFEST_DATA');
        $urls = array('MANIFEST' => 'manifest', 'TILE' => 'tile', 'TILES' => 'tiles', 'PREVIEW' => 'preview');
        foreach ($urls as $slot => $action) {
            $tpl->replace(ht::escapeAttr(toUrl(array($this, $action) + $scope)), $slot);
        }
        $tpl->replace(proofview_Jobs::supportsVectorDetail($job->ext) ? ht::escapeAttr(toUrl(array($this, 'detail') + $scope)) : '', 'DETAIL');
        $internal = !isset($scope['share']);
        $tpl->replace($internal ? ht::escapeAttr(toUrl(array($this, 'prepare') + $scope)) : '', 'PREPARE');
        $tpl->replace(hash_hmac('sha256', 'proofview-background|' . $file->id . '|' . $file->dataId, EF_SALT), 'BACKGROUND_KEY');
        $tpl->replace(proofview_Jobs::previewMode($job->ext, $job->dataId), 'MODE');
        $tpl->replace(core_Type::escape($name), 'NAME');
        $tpl->replace(core_Lg::getCurrent() == 'bg' ? 'bg' : 'en', 'LANG');
        $tpl->replace(ht::escapeAttr(sbf('fileman/icons/16/' . $job->ext . '.png', '')), 'ICON');
        foreach (array('CSS' => 'css/viewer.css', 'JS' => 'js/viewer.js', 'OSD' => 'js/openseadragon-6.1.1.min.js') as $slot => $path) {
            $tpl->replace(ht::escapeAttr(sbf('proofview/' . $path, '')), $slot);
        }
        echo $tpl->getContent();
        exit;
    }

    public function act_Prepare()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || Request::get('share') !== null ||
            ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
            self::unavailable();
        }
        list($file, $job) = self::access();
        core_Session::pause();
        if ($job->status === 'error' && Request::get('retry', 'int') == 1) {
            $job->status = 'queued';
            $job->fallbackAt = null;
            proofview_Jobs::save($job, 'status,fallbackAt');
        }
        if ($job->status === 'queued') {
            core_App::setTimeLimit(proofview_Jobs::TIMEOUT + 20);
            proofview_Jobs::build($job->id);
        }
        self::headers('application/json');
        echo '{}';
        exit;
    }

    private static function manifest($job)
    {
        $path = proofview_Jobs::directory($job) . '/manifest.json';
        $data = is_file($path) ? json_decode(file_get_contents($path), true) : null;

        return is_array($data) && !empty($data['pages']) ? $data : null;
    }

    public function act_Preview()
    {
        list($file, $job, $scope, $expiresOn) = self::access();
        core_Session::pause();
        try {
            $path = proofview_Jobs::preview($job, $file);
        } catch (RuntimeException $e) {
            $path = null;
        }
        if (!$path || ($expiresOn && $expiresOn <= dt::now())) {
            self::unavailable();
        }
        self::headers('image/png');
        readfile($path);
        exit;
    }

    public function act_Manifest()
    {
        list($file, $job, $scope, $expiresOn) = self::access();
        self::headers('application/json; charset=utf-8');
        echo self::manifestJson($job, $scope, $expiresOn);
        exit;
    }

    /** The manifest as the viewer sees it: only the public views for a shared link. */
    private static function manifestJson($job, $scope, $expiresOn)
    {
        $data = $job->status === 'ready' ? self::manifest($job) : null;
        if (!$data) {
            $data = array('status' => $job->status === 'ready' ? 'error' : $job->status);
            if ($job->status === 'queued' && $job->fallbackAt && !isset($scope['share'])) {
                $data['waitingForConversion'] = true;
            }
            if ($job->status === 'error' && !self::publicOnly($scope)) {
                $data['error'] = $job->error;
            }
        } else {
            $data['status'] = 'ready';
            unset($data['vectorSource']);
            foreach ($data['pages'] as &$page) {
                if (self::publicOnly($scope)) {
                    if (!empty($page['omittedInks'])) {
                        $page['note'] = 'partialInks';
                        unset($page['omittedInks']);
                    }
                    $page['views'] = array_values(array_filter($page['views'], function ($view) { return $view['public']; }));
                }
            }
            unset($page);
            if (self::publicOnly($scope)) {
                $data['pages'] = array_values(array_filter($data['pages'], function ($page) { return !empty($page['views']); }));
            }
        }
        if ($expiresOn) {
            $data['expiresIn'] = max(0, strtotime($expiresOn) - time());
        }

        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function act_Detail()
    {
        list($file, $job, $scope, $expiresOn) = self::access();
        core_Session::pause();
        if (!proofview_Jobs::supportsVectorDetail($job->ext) || $job->status !== 'ready') self::unavailable();
        $manifest = self::manifest($job);
        $page = $manifest['pages'][Request::get('p', 'int')] ?? null;
        $id = Request::get('v', 'int');
        $views = $page ? array_column($page['views'], null, 'id') : array();
        $view = $views[$id] ?? null;
        $shared = self::publicOnly($scope);
        if (!$view || ($shared && !$view['public'])) self::unavailable();
        $box = array();
        foreach (array('x', 'y', 'right', 'bottom') as $key) {
            $value = Request::get($key, 'int');
            if ($value === null || $value < 0) self::unavailable();
            $box[] = $value;
        }
        if ($box[0] >= $box[2] || $box[1] >= $box[3] || $box[2] > $page['width'] || $box[3] > $page['height']) self::unavailable();
        // Older manifests also support detail. Names may repeat or be truncated in the viewer.
        $occurrence = 0;
        foreach ($views as $candidate) {
            if ($candidate['id'] == $id) break;
            if ($candidate['id'] && $candidate['name'] === $view['name']) $occurrence++;
        }
        $image = null;
        // Existing PDF caches use the original file and predate the source marker.
        $source = $manifest['vectorSource'] ?? ($job->ext === 'pdf' ? 'original' : null);
        if ($source && ($view['detail'] ?? true)) {
            try {
                $image = proofview_Jobs::detail($job, array('page' => $page['id'], 'layer' => $id ? $view['name'] : null,
                    'occurrence' => $occurrence, 'shared' => $shared, 'box' => $box, 'size' => array($page['width'], $page['height']),
                    'thin' => Request::get('thin', 'int') === 1, 'outline' => Request::get('outline', 'int') === 1,
                    'screenWidth' => max(1, min(8192, (int) Request::get('screenWidth', 'int')))), $source);
            } catch (RuntimeException $e) {
                self::unavailable();
            }
        }
        if ($expiresOn && $expiresOn <= dt::now()) self::unavailable();
        self::headers(is_string($image) && substr($image, 8, 4) === 'WEBP' ? 'image/webp' : 'image/png');
        if ($image === false) {
            http_response_code(503);
            header('Retry-After: 2');
        } elseif ($image === null) {
            http_response_code(204);
        } else {
            echo $image;
        }
        exit;
    }

    /** Access, page and layer checks shared by the single and batched tile requests. */
    private static function tileView()
    {
        list($file, $job, $scope, $expiresOn) = self::access();
        core_Session::pause();
        $pageId = Request::get('p', 'int');
        $viewId = Request::get('v', 'int');
        $manifest = $job->status === 'ready' ? self::manifest($job) : null;
        if (!$manifest && $job->status === 'queued') {
            self::preparing();
        }
        $page = $manifest['pages'][$pageId] ?? null;
        $views = $page ? array_column($page['views'], null, 'id') : array();
        if ($viewId === null || !isset($views[$viewId]) || (self::publicOnly($scope) && !$views[$viewId]['public'])) {
            self::unavailable();
        }

        return (object) array('job' => $job, 'manifest' => $manifest, 'page' => $page, 'view' => $views[$viewId],
            'directory' => proofview_Jobs::directory($job) . '/' . (int) $pageId . '/' . (int) $viewId,
            'root' => proofview_Jobs::directory($job), 'expiresOn' => $expiresOn,
            'format' => ($manifest['tileFormat'] ?? 'png') === 'webp' ? 'webp' : 'png');
    }

    /** Път до плочка; null, ако е извън страницата, false, ако липсва от публикуваната пирамида. */
    private static function tilePath($tiles, $z, $x, $y)
    {
        $page = $tiles->page;
        if ($z === null || $x === null || $y === null || $z < 0 || $z > $page['maxLevel'] || $x < 0 || $y < 0) {
            return null;
        }
        $path = $tiles->directory . '/' . (int) $z . '/' . (int) $x . '_' . (int) $y . '.' . $tiles->format;
        if (is_file($path)) {
            return $path;
        }
        $span = $tiles->manifest['tileSize'] * (1 << ($page['maxLevel'] - $z));
        $columns = (int) ceil($page['width'] / $span);
        if (empty($tiles->manifest['sparse']) || $x >= $columns || $y >= ceil($page['height'] / $span)) {
            return null;
        }
        // Текущите пирамиди описват всяка прозрачна плочка, затова неописаната трябва да съществува.
        if (isset($tiles->view['empty']) && !in_array($y * $columns + $x, $tiles->view['empty'][$z] ?? array(), true)) {
            return false;
        }
        $path = $tiles->root . '/empty.' . $tiles->format;

        return is_file($path) ? $path : false;
    }

    /** Отговаря с 503, докато повредена пирамида се подготвя отново, иначе с 404. */
    private static function lostTile($tiles)
    {
        if (proofview_Jobs::invalidate($tiles->job)) {
            self::preparing();
        }
        self::unavailable();
    }

    /** Sends the cache headers and answers 304 when the browser already has this version. */
    private static function cacheable($type, $etag)
    {
        self::headers($type, 'private, no-cache');
        header('Vary: Cookie', false);
        header('ETag: ' . $etag);
        // Apache compression returns the tag with -gzip or -br before the closing quote.
        $tags = array();
        foreach (explode(',', $_SERVER['HTTP_IF_NONE_MATCH'] ?? '') as $tag) {
            $tags[] = preg_replace('/^W\/|-(?:gzip|br)(?="$)/', '', trim($tag));
        }
        if (in_array($etag, $tags, true) || in_array('*', $tags, true)) {
            http_response_code(304);
            exit;
        }
    }

    public function act_Tile()
    {
        $tiles = self::tileView();
        $path = self::tilePath($tiles, Request::get('z', 'int'), Request::get('x', 'int'), Request::get('y', 'int'));
        if ($path === false) {
            self::lostTile($tiles);
        }
        if (!$path) {
            self::unavailable();
        }
        // Validate the actual tile after the access and layer checks, including on conditional requests.
        $image = file_get_contents($path);
        if ($image === false || ($tiles->expiresOn && $tiles->expiresOn <= dt::now())) self::unavailable();
        self::cacheable('image/' . $tiles->format, '"' . hash('sha256', $image) . '"');
        echo $image;
        exit;
    }

    /**
     * Up to 64 tiles of one level in one response, so a settled view costs one request.
     * Each tile is a 4-byte big-endian length followed by the image; length 0 marks a missing tile.
     */
    public function act_Tiles()
    {
        $tiles = self::tileView();
        $z = Request::get('z', 'int');
        $list = Request::get('t');
        if (!is_string($list) || !preg_match('/^\d{1,6}\.\d{1,6}(?:,\d{1,6}\.\d{1,6}){0,63}$/D', $list)) {
            self::unavailable();
        }
        $paths = array();
        $stamp = $tiles->format;
        foreach (explode(',', $list) as $pair) {
            list($x, $y) = explode('.', $pair);
            $path = self::tilePath($tiles, $z, (int) $x, (int) $y);
            if ($path === false) {
                self::lostTile($tiles);
            }
            $paths[] = $path;
            // Tiles are written once per cache directory, so size and time identify the content.
            $stamp .= '|' . ($path ? $path . ':' . filesize($path) . ':' . filemtime($path) : '-');
        }
        if ($tiles->expiresOn && $tiles->expiresOn <= dt::now()) self::unavailable();
        self::cacheable('application/octet-stream', '"' . hash('sha256', $stamp) . '"');
        foreach ($paths as $path) {
            $image = $path ? file_get_contents($path) : false;
            echo pack('N', $image === false ? 0 : strlen($image)), $image === false ? '' : $image;
        }
        exit;
    }
}
