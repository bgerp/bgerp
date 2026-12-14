<?php

/** Request a separate, full-detail raster from the same QCAD converter as fileman. */
class proofview_Cad extends fileman_webdrv_Inkscape
{
    public static $fileType = 'proofviewCad8192v3';
    const OPTIONS = '-platform offscreen -a -c -background=white -x 8192 -y 8192';
    public $bitmapCommand;

    public function init($params = array())
    {
        parent::init($params);
        // fconv resolves this template on the converter host, which may have different fonts.
        $options = self::OPTIONS;
        foreach (self::fontSubstitutions() as $source => $target) {
            $options .= ' -fs ' . escapeshellarg($source) . ' ' . escapeshellarg($target);
        }
        $prefix = cls::load('pdfscan_RenderFonts', true) ? pdfscan_RenderFonts::commandPrefix(pdfscan_RenderFonts::overrides(true)) : '';
        if ($prefix === '' && self::needsWindowsFontDir()) $prefix = 'set "QT_QPA_FONTDIR=%SystemRoot%\Fonts" && ';
        $this->bitmapCommand = $prefix . 'dwg2bmp ' . $options . ' -outfile=[#OUTPUTF#] [#INPUTF#]';
    }

    private static function needsWindowsFontDir()
    {
        return PHP_OS_FAMILY === 'Windows' && !getenv('QT_QPA_FONTDIR') && is_dir(getenv('SystemRoot') . '/Fonts');
    }

    public static function environment()
    {
        if (cls::load('pdfscan_RenderFonts', true) && ($extra = pdfscan_RenderFonts::overrides(true))) {
            return array_merge(getenv(), $extra);
        }
        if (!self::needsWindowsFontDir()) return null;
        // The offscreen Qt plugin otherwise searches the directory of the machine that compiled Qt.
        $env = getenv();
        $env['QT_QPA_FONTDIR'] = getenv('SystemRoot') . '/Fonts';
        return $env;
    }

    private static function fontSubstitutions()
    {
        $files = array('Arial Narrow' => 'arialn.ttf', 'Liberation Sans Narrow' => 'LiberationSansNarrow-Regular.ttf',
            'Arial' => 'arial.ttf', 'Liberation Sans' => 'LiberationSans-Regular.ttf', 'DejaVu Sans' => 'DejaVuSans.ttf');
        $have = array();
        if (PHP_OS_FAMILY === 'Windows') {
            $env = self::environment();
            $dir = $env['QT_QPA_FONTDIR'] ?? (getenv('QT_QPA_FONTDIR') ?: getenv('SystemRoot') . '/Fonts');
            foreach ($files as $family => $file) {
                if (is_file($dir . '/' . $file) || glob($dir . '/*-' . $file)) $have[$family] = true;
            }
        } else {
            $lines = array();
            $prefix = cls::load('pdfscan_RenderFonts', true) ? pdfscan_RenderFonts::commandPrefix(pdfscan_RenderFonts::overrides()) : '';
            exec($prefix . "fc-list --format='%{family}\n' 2>/dev/null", $lines);
            foreach ($lines as $line) {
                foreach (explode(',', $line) as $family) $have[trim($family)] = true;
            }
        }
        $substitutions = array();
        $fallbacks = array('Arial Narrow' => array('Liberation Sans Narrow', 'Arial', 'Liberation Sans', 'DejaVu Sans'),
            'Arial' => array('Liberation Sans', 'DejaVu Sans'));
        foreach ($fallbacks as $source => $choices) {
            if (isset($have[$source])) continue;
            foreach ($choices as $target) {
                if (isset($have[$target])) {
                    $substitutions[$source] = $target;
                    break;
                }
            }
        }
        return $substitutions;
    }

    public static function program()
    {
        static $program;
        if (isset($program)) return $program;
        if (fconv_Remote::fetchField("#command = 'dwg2bmp'", 'id')) {
            return $program = 'dwg2bmp';
        }
        $win = DIRECTORY_SEPARATOR === '\\';
        $dirs = array();
        if (defined('QCAD_PATH') && QCAD_PATH) $dirs[] = QCAD_PATH;
        if ($win) $dirs[] = getenv('ProgramFiles') . '/QCAD';
        foreach (array_merge($dirs, explode(PATH_SEPARATOR, (string) getenv('PATH'))) as $dir) {
            if (!strlen(trim($dir, ' "'))) continue;
            $path = rtrim(trim($dir, ' "'), '/\\') . ($win ? '/qcadcmd.com' : '/dwg2bmp');
            if (is_file($path) && is_executable($path)) return $program = $path;
        }
        return $program = false;
    }

    public static function localCommand($input, $output)
    {
        $command = array(self::program());
        if (strtolower(substr($command[0], -4)) === '.com') {
            // This is the command behind QCAD's Windows dwg2bmp.bat launcher.
            array_push($command, '-no-gui', '-allow-multiple-instances', '-autostart', 'scripts/Pro/Tools/Dwg2Bmp/Dwg2Bmp.js', 'dwg2bmp');
        }
        $command = array_merge($command, explode(' ', self::OPTIONS));
        foreach (self::fontSubstitutions() as $source => $target) {
            array_push($command, '-fs', $source, $target);
        }
        return array_merge($command, array('-outfile=' . $output, $input));
    }

    public static function startConvertingToPng($fRec, $params)
    {
        $script = cls::get('fconv_Script');
        $script->setProgram('dwg2bmp', 'dwg2bmp');
        $script->setCheckProgramsArr('dwg2bmp');
        $script->setFile('INPUTF', $fRec->fileHnd);
        $script->outFilePath = $script->tempDir . 'drawing.png';
        $script->setFile('OUTPUTF', $script->outFilePath);
        $params['errFilePath'] = self::getErrLogFilePath($script->outFilePath);
        $script->lineExec('proofview_Cad::bitmapCommand', array('errFilePath' => $params['errFilePath']));
        $script->callBack($params['callBack']);
        $script->params = serialize($params);
        $script->fh = $fRec->fileHnd;
        if ($script->run() === false) {
            fileman_Indexes::createError($params);
            core_Locks::release($params['lockId']);
        }
    }
}
