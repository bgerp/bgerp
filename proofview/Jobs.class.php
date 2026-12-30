<?php

/** Prepares raster pyramids once for each source and renderer revision. */
class proofview_Jobs extends core_Manager
{
    public $title = 'Подготовка на растерни изгледи';
    public $canRead = 'admin';
    public $canWrite = 'no_one';
    public $listFields = 'id,fileId,status,error,lastUse';
    const REVISION = 3;
    const CAD_REVISION = 5;
    const VECTOR_REVISION = 8;
    const CONVERTED_FORMATS = array('ai', 'eps', 'ps', 'svg', 'svgz', 'emf', 'wmf', 'emz', 'wmz', 'xps', 'oxps');
    const PRESENTATIONS = array('ppt', 'pptx');
    const TIMEOUT = 240;

    public function description()
    {
        $this->FLD('fileId', 'key(mvc=fileman_Files,select=name)', 'caption=Файл,mandatory');
        $this->FLD('dataId', 'int', 'mandatory');
        $this->FLD('ext', 'varchar(12)', 'mandatory');
        $this->FLD('revision', 'int', 'mandatory');
        $this->FLD('status', 'enum(queued=Чака,ready=Готов,error=Грешка,cold=Почистен)', 'caption=Състояние');
        $this->FLD('error', 'varchar(240)', 'caption=Причина');
        $this->FLD('fallbackAt', 'datetime', 'input=none');
        $this->FLD('lastUse', 'datetime', 'caption=Последно ползване');
        $this->setDbUnique('dataId,ext,revision');
        $this->setDbIndex('status');
        $this->setDbIndex('lastUse');
    }

    private static function minImagePixels()
    {
        return round((float) proofview_Setup::get('MIN_IMAGE_MEGAPIXELS') * 1000000);
    }

    public static function supports($file, $checkImageSize = true)
    {
        $dataId = $file->dataId ?? null;
        $name = $file->name ?? '';
        if (!$dataId || !$name) {
            return false;
        }
        return self::supportsSource($dataId, fileman_Files::getExt($name), $checkImageSize);
    }

    /** Keep Fileman's preview for inputs the raster viewer cannot handle. */
    public static function useForPreviewTab($file)
    {
        if (!self::supports($file) || !self::workerAvailable()) {
            return false;
        }
        $ext = fileman_Files::getExt($file->name ?? '');
        if ($ext === 'svg' || $ext === 'svgz') {
            return !self::minImagePixels() || !self::isSmallSvg(fileman_Data::fetchField($file->dataId ?? null, 'path'), $ext);
        }
        if (in_array($ext, array('emz', 'wmz', 'emf', 'wmf', 'hpgl', 'plt', 'cdr'), true)) {
            $minPixels = self::minImagePixels();
            if (!$minPixels) return true;
            $images = fileman_Indexes::getInfoContentByFh($file->fileHnd ?? '', 'jpg');
            $paths = self::rasterPaths($images, $file->dataId ?? null);
            foreach ($paths as $path) {
                $size = @getimagesize($path);
                if ($size && ($size[0] * $size[1] > $minPixels || max($size[0], $size[1]) >= 2000)) return true;
            }
            // Until the first conversion completes, a small Office metafile usually needs only fileman's preview.
            return !$paths && !in_array($ext, array('emz', 'wmz', 'emf', 'wmf'), true);
        }
        return $ext !== 'pdf' || self::previewMode($ext, $file->dataId ?? null) !== 'fileman';
    }

    /** Use the source format even if a public link has a different display name. */
    public static function previewMode($ext, $dataId)
    {
        if (in_array($ext, self::PRESENTATIONS, true)) return 'slides';
        if ($ext !== 'pdf') return 'proof';

        $cacheType = 'proofviewPdfKind3';
        $kind = core_Cache::get($cacheType, $dataId);
        if ($kind === false) {
            $path = fileman_Data::fetchField($dataId, 'path');
            try {
                $code = $path && is_file($path) ? self::executeWorker(array('--pdf-kind', $path), 5) : -1;
            } catch (Throwable $e) {
                $code = -1;
            }
            $modes = array(0 => 'text', 10 => 'proof', 11 => 'fileman');
            $kind = $modes[$code] ?? 'proof';
            core_Cache::set($cacheType, $dataId, $kind, isset($modes[$code]) ? 43200 : 10);
        }

        return $kind;
    }

    private static function isSmallSvg($path, $ext)
    {
        if (!$path || !is_readable($path) || !class_exists('XMLReader')) return false;
        $stream = $ext === 'svgz' ? @gzopen($path, 'rb') : @fopen($path, 'rb');
        if (!$stream) return false;
        try {
            $xml = $ext === 'svgz' ? gzread($stream, 32769) : fread($stream, 32769);
        } finally {
            $ext === 'svgz' ? gzclose($stream) : fclose($stream);
        }
        if (!$xml || strlen($xml) > 32768) return false;
        $reader = new XMLReader();
        if (!$reader->XML($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) return false;
        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) continue;
            if ($reader->localName !== 'svg') return false;
            $numbers = array();
            $units = array('' => 1, 'px' => 1, 'in' => 96, 'mm' => 96 / 25.4, 'cm' => 96 / 2.54,
                'pt' => 96 / 72, 'pc' => 16);
            foreach (array('width', 'height') as $dim) {
                $value = trim((string) $reader->getAttribute($dim));
                if (preg_match('/^(\d*\.?\d+)(px|in|mm|cm|pt|pc)?$/iD', $value, $m)) $numbers[] = (float) $m[1] * $units[strtolower($m[2] ?? '')];
                elseif ($value !== '' && substr($value, -1) !== '%') return false;
            }
            if (count($numbers) !== 2) {
                $box = preg_split('/[\s,]+/', trim((string) $reader->getAttribute('viewBox')));
                if (count($box) !== 4 || !is_numeric($box[2]) || !is_numeric($box[3])) return false;
                $numbers = array_merge($numbers, array((float) $box[2], (float) $box[3]));
            }
            return min($numbers) > 0 && max($numbers) <= 128;
        }
        return false;
    }

    private static function supportsSource($dataId, $ext, $checkImageSize)
    {
        if (self::isCad($ext)) {
            return (bool) proofview_Cad::program();
        }
        if ($ext === 'ppf') {
            return (bool) self::nodePath();
        }
        if (in_array($ext, self::PRESENTATIONS, true)) {
            return (bool) self::officePath();
        }
        if ($ext === 'emz' || $ext === 'wmz') {
            $path = fileman_Data::fetchField($dataId, 'path');
            // ZIP-based Media Player skins use the same suffix and retain their archive tab.
            return $path && @file_get_contents($path, false, null, 0, 2) === "\x1f\x8b";
        }
        if (self::supportsVectorDetail($ext) || in_array($ext, array('tif', 'tiff', 'cdr', 'plt', 'hpgl'), true)) {
            return true;
        }
        // Font and document preview drivers also inherit from the image driver.
        $images = array('png', 'apng', 'jpg', 'jpeg', 'jpe', 'jfif', 'webp', 'gif', 'bmp', 'dib', 'avif', 'heif', 'heic',
            'jp2', 'j2k', 'jxl', 'psd', 'psb', 'ico', 'pcx', 'tga', 'pbm', 'pgm', 'ppm', 'pnm',
            'dng', 'cr2', 'cr3', 'nef', 'arw', 'orf', 'rw2', 'raf');
        if (!in_array($ext, $images, true)) {
            return false;
        }
        $minPixels = $checkImageSize ? self::minImagePixels() : 0;
        if (!$minPixels) return true;
        $pixels = core_Cache::get('proofviewPixels', $dataId);
        if ($pixels === false) {
            $path = fileman_Data::fetchField($dataId, 'path');
            $size = $path && is_file($path) ? @getimagesize($path) : false;
            if (empty($size[0]) || empty($size[1])) {
                // Some formats expose their original pixel dimensions only in fileman's metadata.
                $index = fileman_Indexes::fetch(array("#dataId = [#1#] AND #type = 'metadata'", $dataId), 'content');
                $meta = $index ? fileman_Indexes::decodeContent($index->content) : null;
                if (!is_string($meta) || !preg_match('/^tiff:ImageWidth:[ \t]*([1-9]\d*)[ \t]*\r?$/mi', $meta, $width)
                    || !preg_match('/^tiff:ImageLength:[ \t]*([1-9]\d*)[ \t]*\r?$/mi', $meta, $height)) {
                    return false;
                }
                $size = array($width[1], $height[1]);
            }
            $pixels = (int) $size[0] * (int) $size[1];
            core_Cache::set('proofviewPixels', $dataId, $pixels, 1440);
        }

        return $pixels > $minPixels;
    }

    public static function supportsVectorDetail($ext)
    {
        return $ext === 'pdf' || in_array($ext, self::CONVERTED_FORMATS, true) || in_array($ext, self::PRESENTATIONS, true);
    }

    private static function revisionFor($ext)
    {
        if (self::supportsVectorDetail($ext)) return self::VECTOR_REVISION;
        return self::isCad($ext) ? self::CAD_REVISION : self::REVISION;
    }

    public static function ensure($file)
    {
        $ext = fileman_Files::getExt($file->name);
        $revision = self::revisionFor($ext);
        $where = array("#dataId = [#1#] AND #ext = '[#2#]' AND #revision = [#3#]", (int) $file->dataId, $ext, $revision);
        $job = self::fetch($where, '*', false);
        if (!$job) {
            // Revision 2 has the same page geometry and layer visibility. Its complete pyramids remain usable.
            $previous = self::fetch(array("#dataId = [#1#] AND #ext = '[#2#]' AND #revision = 2 AND #status = 'ready'",
                (int) $file->dataId, $ext), '*', false);
            if ($revision === self::REVISION && $previous && is_file(self::directory($previous) . '/manifest.json')) {
                return self::touch($previous);
            }
            $new = (object) array('fileId' => $file->id, 'dataId' => $file->dataId, 'ext' => $ext, 'revision' => $revision,
                'status' => 'queued', 'lastUse' => dt::now());
            self::save($new, null, 'IGNORE');
            $job = self::fetch($where, '*', false);
            expect($job);
        }
        return self::touch($job);
    }

    public static function touch($job, $file = null)
    {
        // Existing viewing links keep their grant when the source geometry changes.
        $revision = self::revisionFor($job->ext);
        if ($file && $revision !== self::REVISION && $job->revision < $revision) {
            return self::ensure($file);
        }
        if ($job->status === 'cold' || ($job->status === 'ready' && !is_file(self::directory($job) . '/manifest.json'))) {
            $job->status = 'queued';
            self::save($job, 'status');
        }
        if ($job->lastUse < dt::addSecs(-3600)) {
            $job->lastUse = dt::now();
            self::save($job, 'lastUse');
        }

        return $job;
    }

    public static function directory($job)
    {
        return self::cacheRoot() . '/' . (int) $job->id;
    }

    /** Пирамидите се трият само от cron_Clean, затова са извън EF_TEMP_PATH. */
    public static function cacheRoot()
    {
        static $root;
        if ($root === null) {
            $path = trim((string) proofview_Setup::get('CACHE_PATH'));
            $root = rtrim($path !== '' ? $path : EF_UPLOADS_PATH . '/proofview', '/\\');
        }

        return $root;
    }

    /** Подготвя отново готов изглед, от чиято публикувана пирамида липсват файлове. */
    public static function invalidate($job)
    {
        $lock = 'proofview-build-' . (int) $job->id;
        if (!core_Locks::obtain($lock, 60, 0, 0, false)) {
            return self::fetchField((int) $job->id, 'status', false) === 'queued';
        }
        try {
            $current = self::fetch((int) $job->id, '*', false);
            if (!$current || $current->status !== 'ready') {
                return $current && $current->status === 'queued';
            }
            $manifest = self::directory($current) . '/manifest.json';
            // Грешка в рендера не бива да подготвя същия изглед при всяка заявка.
            $built = @filemtime($manifest);
            if ($built !== false && $built > time() - 3600) {
                return false;
            }
            $current->status = 'queued';
            self::save($current, 'status');
            // build() подменя пирамида без manifest.json.
            @unlink($manifest);
            self::logWarning('Липсващи файлове в готов изглед - нова подготовка', $current->id);

            return true;
        } finally {
            core_Locks::release($lock);
        }
    }

    public static function build($id)
    {
        $lock = 'proofview-build-' . (int) $id;
        if (!core_Locks::obtain($lock, self::TIMEOUT + 45, 0, 0, false)) {
            return;
        }
        $tmp = null;
        $finished = false;
        try {
            $job = self::fetch((int) $id, '*', false);
            if (!$job || $job->status !== 'queued') {
                return;
            }
            // Промяната на прага не прекъсва вече заявени изгледи.
            if (!self::supportsSource($job->dataId ?? null, $job->ext ?? '', false)) {
                $job->status = 'cold';
                self::save($job, 'status');
                return;
            }
            $dir = self::directory($job);
            if (!is_file($dir . '/manifest.json')) {
                $src = fileman_Data::fetchField($job->dataId, 'path');
                if (!$src || !is_file($src)) {
                    throw new RuntimeException('Source file is unavailable.');
                }
                $tmp = $dir . '-' . bin2hex(random_bytes(8));
                if (!@mkdir($tmp, 0700, true) && !is_dir($tmp)) {
                    throw new RuntimeException('Cannot create raster cache.');
                }
                $inputs = array($src);
                $cad = self::isCad($job->ext);
                $localCad = $cad && proofview_Cad::program() !== 'dwg2bmp';
                if ($localCad) {
                    $code = self::renderLocalCad($tmp, $src, $job->ext);
                } else {
                    $code = $cad || $job->fallbackAt ? 65 : self::runWorker($tmp, $job->ext, $inputs);
                }
                if ($code === 65 && !$localCad) {
                    // A specialized fileman driver may already supply a raster for this format.
                    $file = fileman_Files::fetch($job->fileId);
                    $images = $file && $file->dataId == $job->dataId ?
                        fileman_Indexes::getInfoContentByFh($file->fileHnd, $cad ? proofview_Cad::$fileType : 'jpg') : null;
                    if ($images === false && !$job->fallbackAt) {
                        $drivers = $cad ? array(cls::get('proofview_Cad')) : fileman_Indexes::getDriver($job->ext, $file->name);
                        foreach ($drivers as $driver) {
                            if ($driver instanceof fileman_webdrv_Image || $driver instanceof fileman_webdrv_PostScript) {
                                $job->fallbackAt = dt::now();
                                self::save($job, 'fallbackAt');
                                $driver->convertToJpg($file);
                                break;
                            }
                        }
                    }
                    if ($images === false && $job->fallbackAt && $job->fallbackAt > dt::addSecs(-600)) {
                        return;
                    }
                    $inputs = self::rasterPaths($images, $job->dataId);
                    if ($inputs) {
                        @unlink($tmp . '/reason.txt');
                        $code = self::runWorker($tmp, $cad ? 'cad-raster' : 'raster', $inputs);
                    } elseif ($cad) {
                        throw new RuntimeException('QCAD did not produce the detailed drawing.');
                    }
                }
                if ($code !== 0 || !is_file($tmp . '/manifest.json')) {
                    $message = is_file($tmp . '/reason.txt') ? trim(file_get_contents($tmp . '/reason.txt', false, null, 0, 230)) : '';
                    throw new RuntimeException($message ?: 'Raster worker failed. Check Python and the installed image codecs.');
                }
                if (is_dir($dir) && !is_file($dir . '/manifest.json')) {
                    // A partially evicted cache must not prevent the replacement from being published.
                    core_Os::deleteDir($dir);
                }
                if (!rename($tmp, $dir)) {
                    throw new RuntimeException('Cannot publish the completed raster cache.');
                }
                $tmp = null;
            }
            $job->status = 'ready';
            $job->error = null;
            $job->fallbackAt = null;
            $finished = true;
        } catch (Throwable $e) {
            if (empty($job)) {
                throw $e;
            }
            $job->status = 'error';
            $job->error = mb_substr($e->getMessage(), 0, 235);
            $finished = true;
            self::logWarning($job->error, $job->id);
        } finally {
            try {
                if ($finished) {
                    self::save($job, 'status,error,fallbackAt');
                }
                if ($tmp && is_dir($tmp)) {
                    core_Os::deleteDir($tmp);
                }
            } finally {
                core_Locks::release($lock);
            }
        }
    }

    public static function preview($job, $file)
    {
        $path = self::directory($job) . '-preview.png';
        if (is_file($path)) {
            return $path;
        }
        $lock = 'proofview-preview-' . $job->id;
        if (!core_Locks::obtain($lock, 60, 2, 1, false)) {
            return is_file($path) ? $path : null;
        }
        $tmp = null;
        try {
            if (is_file($path)) {
                return $path;
            }
            $tmp = self::directory($job) . '-preview-' . bin2hex(random_bytes(8));
            if (!mkdir($tmp, 0700, true)) {
                return null;
            }
            $src = fileman_Data::fetchField($job->dataId, 'path');
            if (!$src || !is_file($src)) {
                return null;
            }
            // Reuse the first fileman thumbnail instead of launching a second Office conversion.
            $ext = $job->ext ?? '';
            $useThumbnail = self::isCad($ext) || in_array($ext, self::PRESENTATIONS, true);
            $code = $useThumbnail ? 65 : self::runWorker($tmp, $ext, array($src), self::previewMode($ext, $job->dataId));
            if ($code === 65) {
                $images = fileman_Indexes::getInfoContentByFh($file->fileHnd, 'jpg');
                $paths = self::rasterPaths(is_array($images) ? array_slice($images, 0, 1) : null, $job->dataId);
                if ($paths) {
                    $code = self::runWorker($tmp, 'raster', $paths, 'proof');
                }
            }
            return $code === 0 && is_file($tmp . '/preview.png') && rename($tmp . '/preview.png', $path) ? $path : null;
        } finally {
            if ($tmp && is_dir($tmp)) {
                core_Os::deleteDir($tmp);
            }
            core_Locks::release($lock);
        }
    }

    /** Render one private crop without adding another persistent pyramid. */
    public static function detail($job, $request, $source = 'original')
    {
        if ($source === 'converted') {
            $src = self::directory($job) . '/vector-source.pdf';
        } elseif ($source === 'original' && in_array($job->ext, array('pdf', 'ai'), true)) {
            $src = fileman_Data::fetchField($job->dataId, 'path');
        } else {
            return null;
        }
        if (!$src || !is_readable($src)) {
            if ($source === 'converted') {
                self::invalidate($job);
            }
            throw new RuntimeException('Source file is unavailable.');
        }
        // Bound simultaneous interactive workers independently of the background queue.
        for ($slot = 0; $slot < 4; $slot++) {
            $lock = 'proofview-detail-' . $slot;
            if (core_Locks::obtain($lock, 35, 0, 0, false)) break;
        }
        if ($slot === 4) return false;
        $tmp = null;
        try {
            $tmp = self::directory($job) . '-detail-' . bin2hex(random_bytes(8));
            if (!mkdir($tmp, 0700, true)) throw new RuntimeException('Cannot create detail directory.');
            $input = $tmp . '/input.json';
            file_put_contents($input, json_encode(array('ext' => 'pdf', 'paths' => array($src), 'detail' => $request), JSON_THROW_ON_ERROR));
            $code = self::executeWorker(array($input), 20);
            if ($code === 10) return null;
            $path = is_file($tmp . '/detail.webp') ? $tmp . '/detail.webp' : $tmp . '/detail.png';
            if ($code !== 0 || !is_file($path)) throw new RuntimeException('Detail is unavailable.');

            return file_get_contents($path);
        } finally {
            if ($tmp && is_dir($tmp)) core_Os::deleteDir($tmp);
            core_Locks::release($lock);
        }
    }

    private static function rasterPaths($images, $sourceId)
    {
        $paths = array();
        foreach (is_array($images) ? $images : array() as $fh) {
            $image = is_string($fh) ? fileman_Files::fetchByFh($fh) : null;
            if ($image && $image->dataId != $sourceId && in_array(fileman_Files::getExt($image->name), array('jpg', 'jpeg', 'png', 'bmp'), true)) {
                $path = fileman_Data::fetchField($image->dataId, 'path');
                if ($path && is_file($path)) $paths[] = $path;
            }
        }
        return $paths;
    }

    private static function isCad($ext)
    {
        return $ext === 'dwg' || $ext === 'dxf';
    }

    private static function renderLocalCad($tmp, $src, $ext)
    {
        // QCAD selects its importer by suffix; fileman stores content under extensionless names.
        $drawing = $tmp . '/drawing.' . $ext;
        $raster = $tmp . '/drawing.png';
        try {
            if (!@link($src, $drawing) && !copy($src, $drawing)) {
                throw new RuntimeException('Cannot prepare the CAD source.');
            }
            if (self::executeProcess(proofview_Cad::localCommand($drawing, $raster), 120, proofview_Cad::environment()) !== 0 || !is_file($raster)) {
                throw new RuntimeException('QCAD did not produce the detailed drawing.');
            }
            return self::runWorker($tmp, 'cad-raster', array($raster));
        } finally {
            @unlink($drawing);
            @unlink($raster);
        }
    }

    private static function nodePath()
    {
        return self::programPath('node', 'nodejs');
    }

    private static function officePath()
    {
        $program = defined('OFFICE_PACKET_PATH') ? trim(OFFICE_PACKET_PATH, ' "') : 'soffice';

        return self::programPath($program, 'LibreOffice/program');
    }

    private static function programPath($program, $windowsDir)
    {
        static $paths = array();
        if (isset($paths[$program])) return $paths[$program];
        if (strpbrk($program, '/\\') !== false) {
            return $paths[$program] = is_file($program) && is_executable($program) ? $program : false;
        }
        $dirs = explode(PATH_SEPARATOR, (string) getenv('PATH'));
        $name = $program;
        if (DIRECTORY_SEPARATOR === '\\') {
            $dirs[] = getenv('ProgramFiles') . '/' . $windowsDir;
            if (!pathinfo($name, PATHINFO_EXTENSION)) $name .= '.exe';
        }
        foreach ($dirs as $dir) {
            if (!strlen(trim($dir, ' "'))) continue;
            $path = rtrim(trim($dir, ' "'), '/\\') . '/' . $name;
            if (is_file($path) && is_executable($path)) {
                return $paths[$program] = $path;
            }
        }
        return $paths[$program] = false;
    }

    private static function runWorker($tmp, $ext, $inputs, $previewMode = null)
    {
        $jobPath = $tmp . '/input.json';
        $previewOnly = $previewMode !== null;
        $workers = $previewOnly ? 1 : (int) proofview_Setup::get('WORKERS');
        $job = array('ext' => $ext, 'paths' => $inputs, 'previewOnly' => $previewOnly, 'workers' => $workers);
        if ($previewMode === 'text') {
            $job['textPreview'] = true;
        }
        if (in_array($ext, array('ai', 'ps', 'eps'), true)) {
            $job['programs']['gs'] = fileman_Setup::get('GHOSTSCRIPT_PATH');
        } elseif (in_array($ext, array('svg', 'svgz', 'wmf', 'emf', 'wmz', 'emz'), true)) {
            $job['programs']['inkscape'] = fileman_Setup::get('INKSCAPE_PATH');
        } elseif (in_array($ext, self::PRESENTATIONS, true)) {
            $job['programs']['soffice'] = self::officePath();
        }
        if ($ext === 'ppf') {
            $job['node'] = self::nodePath();
            $inkFile = $tmp . '/inks.json';
            if (!$job['node'] || self::executeProcess(array($job['node'], __DIR__ . '/worker/ppf.cjs', 'inks', $inputs[0], $inkFile), 15)) {
                file_put_contents($tmp . '/reason.txt', 'Cannot read the embedded CIP3/PPF preview (limit 48 MiB).');
                return 1;
            }
            $inks = json_decode(file_get_contents($inkFile), true, 16, JSON_THROW_ON_ERROR);
            unlink($inkFile);
            $job['palette'] = fileman_webdrv_Ppf::getInkPalette($inks);
        }
        file_put_contents($jobPath, json_encode($job, JSON_THROW_ON_ERROR));
        try {
            return self::executeWorker(array($jobPath), $previewOnly ? 20 : self::TIMEOUT);
        } finally {
            @unlink($jobPath);
        }
    }

    private static function python()
    {
        $python = trim((string) proofview_Setup::get('PYTHON'));
        if ($python === '') {
            cls::load('core_Composer');
            $win = DIRECTORY_SEPARATOR === '\\';
            $base = defined('EF_VENDOR_PATH') ? EF_VENDOR_PATH : EF_ROOT_PATH . '/vendor';
            foreach (array($base . '/proofview', EF_ROOT_PATH . '/vendor/proofview', $base . '/pdfscan') as $venv) {
                $candidate = $venv . ($win ? '/Scripts/python.exe' : '/bin/python');
                if (is_file($candidate)) {
                    $python = $candidate;
                    break;
                }
            }
            if (!$python) {
                $python = $win ? 'python.exe' : 'python3';
            }
        }
        return $python;
    }

    /** Do not replace Fileman's working preview when the optional renderer is unavailable. */
    public static function workerAvailable($refresh = false)
    {
        if (!function_exists('proc_open')) return false;
        $python = self::python();
        $key = md5(php_uname('n') . '|' . PHP_SAPI . '|' . $python);
        $ready = $refresh ? false : core_Cache::get('proofviewRuntime', $key);
        if ($ready === false) {
            try {
                $ready = (int) (self::executeProcess(array($python, '-I', '-B', __DIR__ . '/worker/render.py', '--check'), 15) === 0);
            } catch (Throwable $e) {
                $ready = 0;
            }
            core_Cache::set('proofviewRuntime', $key, $ready, $ready ? 10 : 1);
        }

        return (bool) $ready;
    }

    /** Работна среда без HEIF остава годна за другите формати, но инсталаторът трябва да я допълни. */
    public static function workerComplete()
    {
        if (!function_exists('proc_open')) return false;
        try {
            return self::executeProcess(array(self::python(), '-I', '-B', __DIR__ . '/worker/render.py', '--check-all'), 15) === 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Only the package installer may provision the dedicated environment. */
    public static function installWorker()
    {
        cls::load('core_Composer');
        $dir = rtrim(EF_VENDOR_PATH, '/\\') . '/proofview';
        core_App::setTimeLimit(660);

        return self::executeProcess(array('/bin/bash', __DIR__ . '/install-ubuntu.sh', $dir, '--init'), 600);
    }

    private static function executeWorker($args, $seconds)
    {
        $python = self::python();
        $env = null;
        if (cls::load('pdfscan_RenderFonts', true) && ($fonts = pdfscan_RenderFonts::overrides())) {
            if ($helper = getFullPath('pdfscan/worker/render_fonts.py')) {
                $fonts['BGERP_PDFSCAN_WORKER'] = dirname($helper);
            }
            $env = array_merge(getenv(), $fonts);
        }
        return self::executeProcess(array_merge(array($python, '-I', '-B', __DIR__ . '/worker/render.py'), $args), $seconds, $env);
    }

    private static function executeProcess($command, $seconds, $environment = null)
    {
        $null = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        $proc = @proc_open($command,
            array(0 => array('file', $null, 'r'), 1 => array('file', $null, 'w'), 2 => array('file', $null, 'w')), $pipes,
            null, $environment, array('bypass_shell' => true, 'create_no_window' => true));
        if (!is_resource($proc)) {
            throw new RuntimeException('Cannot start the preview worker.');
        }
        $end = microtime(true) + $seconds;
        try {
            do {
                $state = proc_get_status($proc);
                if (!$state['running']) {
                    return (int) $state['exitcode'];
                }
                usleep(100000);
            } while (microtime(true) < $end);
            proc_terminate($proc, 9);
            throw new RuntimeException('PDF or image worker timed out.');
        } finally {
            proc_close($proc);
        }
    }

    public function cron_Render()
    {
        $q = self::getQuery();
        $q->where("#status = 'queued'");
        $q->orderBy('id', 'ASC');
        $start = time();
        while (time() - $start < 40 && $rec = $q->fetch()) {
            self::build($rec->id);
        }
    }

    public function cron_Clean()
    {
        proofview_Links::delete(array("#expiresOn <= '[#1#]'", dt::now()));
        $start = time();
        $q = self::getQuery();
        $q->where(array("#status != 'cold' AND #lastUse < '[#1#]'", dt::addSecs(-30 * 86400)));
        $q->orderBy('lastUse', 'ASC');
        $q->limit(1000);
        // Дневното изпълнение трябва да смогва и при много файлове на ден.
        while (time() - $start < 80 && $job = $q->fetch()) {
            $lock = 'proofview-build-' . $job->id;
            if (!core_Locks::obtain($lock, 120, 0, 0, false)) {
                continue;
            }
            try {
                $current = self::fetch($job->id, '*', false);
                if (!$current || $current->lastUse >= dt::addSecs(-30 * 86400)) {
                    continue;
                }
                $pinned = proofview_Links::fetch(array('#jobId = [#1#]', $job->id), 'id');
                if (!$pinned && method_exists('bgerp_F', 'recordView')) {
                    $pinned = bgerp_F::fetch(array("#dataId = [#1#] AND #viewer = 'proofview_Viewer' AND #revokedOn IS NULL
                        AND UNIX_TIMESTAMP(#createdOn) + #validity > [#2#]", $job->dataId, time()), 'id');
                }
                if ($pinned) {
                    $current->lastUse = dt::now();
                    self::save($current, 'lastUse');
                    continue;
                }
                // Keep the stable job id if a link is issued while its cache is being evicted.
                $current->status = 'cold';
                self::save($current, 'status');
                $dir = self::directory($job);
                if (is_file($dir . '-preview.png')) {
                    unlink($dir . '-preview.png');
                }
                if (is_dir($dir)) {
                    core_Os::deleteDir($dir);
                }
            } finally {
                core_Locks::release($lock);
            }
        }
        // PHP процес, спрян по време на рендера, оставя работната си папка.
        foreach (glob(self::cacheRoot() . '/*-*', GLOB_ONLYDIR | GLOB_NOSORT) ?: array() as $dir) {
            if (preg_match('/^[0-9]+-(?:preview-|detail-)?[a-f0-9]{16}$/D', basename($dir)) && @filemtime($dir) < time() - 86400) {
                core_Os::deleteDir($dir);
            }
        }
    }
}
