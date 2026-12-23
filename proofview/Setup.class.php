<?php

defIfNot('PROOFVIEW_PYTHON', '');
defIfNot('PROOFVIEW_WORKERS', 8);
defIfNot('PROOFVIEW_MIN_IMAGE_MEGAPIXELS', 1);
// Папка за готовите изгледи; празно означава EF_UPLOADS_PATH/proofview.
defIfNot('PROOFVIEW_CACHE_PATH', '');

/** Optional raster proof viewer for fileman. */
class proofview_Setup extends core_ProtoSetup
{
    public $version = '0.3';
    public $info = 'Разглеждане и споделяне на PDF и изображения като растер';
    public $startCtr = 'proofview_Links';
    public $managers = array('proofview_Jobs', 'proofview_Links', 'migrate::moveCache2651');
    public $configDescription = array(
        'PROOFVIEW_PYTHON' => array('varchar', 'caption=Python за растеризация->Изпълним файл'),
        'PROOFVIEW_WORKERS' => array('int(min=1,max=32)', 'caption=Растеризация->Максимален паралелизъм'),
        'PROOFVIEW_MIN_IMAGE_MEGAPIXELS' => array('double(min=0)', 'caption=Изображения->Праг за преглед,unit=MP,hint=При 0 се показват всички поддържани изображения'),
    );
    public $cronSettings = array(
        array('systemId' => 'proofviewRender', 'description' => 'Подготовка на растерните изгледи', 'controller' => 'proofview_Jobs', 'action' => 'Render', 'period' => 1, 'offset' => 0, 'timeLimit' => 300),
        array('systemId' => 'proofviewClean', 'description' => 'Почистване на растерните изгледи', 'controller' => 'proofview_Jobs', 'action' => 'Clean', 'period' => 1440, 'offset' => 187, 'timeLimit' => 120),
    );

    public function install()
    {
        if (cls::load('ai_ToolboxIntf', true)) {
            $this->defClasses = array('proofview_Toolbox');
        }
        $res = parent::install();
        if (PHP_OS_FAMILY === 'Linux' && !trim((string) self::get('PYTHON'))
            && function_exists('proc_open') && !proofview_Jobs::workerComplete()) {
            cls::load('core_Composer');
            $venv = rtrim(EF_VENDOR_PATH, '/\\') . '/proofview';
            $isNew = !file_exists($venv);
            try {
                $status = proofview_Jobs::installWorker();
                if ($status !== 0 || !proofview_Jobs::workerComplete()) {
                    $log = htmlspecialchars(rtrim(EF_VENDOR_PATH, '/\\') . '/proofview-install.log', ENT_QUOTES, 'UTF-8');
                    $res .= "<li class='debug-error'>Неуспешна подготовка на Python за ProofView (код {$status}). Подробности има в {$log}.</li>";
                }
            } catch (Throwable $e) {
                $res .= "<li class='debug-error'>Неуспешно стартиране на инсталатора на ProofView.</li>";
            }
            // Недовършена нова среда не трябва да измества работещата среда на pdfscan.
            if (!proofview_Jobs::workerAvailable(true) && $isNew && is_dir($venv)) {
                core_Os::deleteDir($venv);
                proofview_Jobs::workerAvailable(true);
            }
        }
        proofview_Links::importFileLinks();
        $plugins = cls::get('core_Plugins');
        // The catalog integration now owns the product toolbar button.
        $plugins->deinstallPlugin('proofview_Plugin', 'cat_Products');
        $res .= $plugins->forcePlugin('Растерен изглед на файл', 'proofview_Plugin', 'fileman_Indexes', 'private');
        $res .= $plugins->forcePlugin('Линк за разглеждане на файл', 'proofview_Plugin', 'fileman_Files', 'private');
        if (core_Packs::isInstalled('ai') && method_exists('ai_Tools', 'registerToolbox')) {
            $res .= ai_Tools::registerToolbox('proofview_Toolbox');
            $tools = ai_Tools::getQuery();
            $tools->where("#driverClass = 'proofview_Toolbox' AND #state = 'rejected'");
            $tools->where("#name = 'create_file_view_link'");
            while ($tool = $tools->fetch()) {
                $tool->state = 'active';
                ai_Tools::save($tool, 'state');
            }
        }

        return $res;
    }

    public function checkConfig($refresh = false)
    {
        if (!proofview_Jobs::workerAvailable($refresh)) {
            return 'Липсва работещ Python за ProofView. Проверете proc_open, пътя до Python и worker/requirements.txt. Fileman запазва стандартния изглед.';
        }
        // Почистването на временните файлове на всеки час трие неотваряните скоро плочки.
        $root = str_replace('\\', '/', proofview_Jobs::cacheRoot()) . '/';
        $temp = str_replace('\\', '/', rtrim(EF_TEMP_PATH, '/\\')) . '/';
        if (strpos($root, $temp) === 0) {
            return 'PROOFVIEW_CACHE_PATH е в EF_TEMP_PATH. Почистването на временните файлове трие части от готовите изгледи и те се подготвят отново. Задайте папка извън временните файлове.';
        }
    }

    /** Запазва изгледите от EF_TEMP_PATH, когато двата пътя са на една файлова система. */
    public function moveCache2651()
    {
        $old = rtrim(EF_TEMP_PATH, '/\\') . '/proofview';
        $new = proofview_Jobs::cacheRoot();
        if ($old === $new || !is_dir($old) || file_exists($new) || (!is_dir(dirname($new)) && !@mkdir(dirname($new), 0700, true))) {
            return;
        }
        // Между файлови системи изгледите се подготвят отново при отваряне; старото копие се трие с временните файлове.
        @rename($old, $new);
    }

    public function deinstall()
    {
        $res = parent::deinstall();
        if (core_Packs::isInstalled('ai') && method_exists('ai_Tools', 'unregisterToolbox')) {
            $res .= ai_Tools::unregisterToolbox('proofview_Toolbox');
        }

        return $res;
    }
}
