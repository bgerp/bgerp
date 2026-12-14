<?php

defIfNot('PROOFVIEW_PYTHON', '');
defIfNot('PROOFVIEW_WORKERS', 8);

/** Optional raster proof viewer for fileman. */
class proofview_Setup extends core_ProtoSetup
{
    public $version = '0.3';
    public $info = 'Разглеждане и споделяне на PDF и изображения като растер';
    public $startCtr = 'proofview_Links';
    public $managers = array('proofview_Jobs', 'proofview_Links');
    public $configDescription = array(
        'PROOFVIEW_PYTHON' => array('varchar', 'caption=Python за растеризация->Изпълним файл'),
        'PROOFVIEW_WORKERS' => array('int(min=1,max=32)', 'caption=Растеризация->Максимален паралелизъм'),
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
            && function_exists('proc_open') && !proofview_Jobs::workerAvailable(true)) {
            try {
                $status = proofview_Jobs::installWorker();
                if ($status !== 0 || !proofview_Jobs::workerAvailable(true)) {
                    $res .= "<li class='debug-error'>Неуспешна подготовка на Python за ProofView (код {$status}). Проверете python3, venv и достъпа до пакетите.</li>";
                }
            } catch (Throwable $e) {
                $res .= "<li class='debug-error'>Неуспешно стартиране на инсталатора на ProofView.</li>";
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
