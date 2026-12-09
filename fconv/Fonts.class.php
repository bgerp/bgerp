<?php


/** Additional fonts for the local converter process. */
class fconv_Fonts
{
    public static function forPrograms($programs)
    {
        $cad = array_intersect($programs, array('dwg2bmp', 'dwg2pdf', 'dwg2svg'));
        if (!$cad && !array_intersect($programs, array('inkscape', 'rsvg-convert', 'gs', 'magick', 'convert'))) {
            return array();
        }

        $path = defined('PDFSCAN_FONTS_PATH') ? trim((string) PDFSCAN_FONTS_PATH) : '';
        $dir = $path !== '' ? realpath($path) : false;
        if (!$dir || !is_dir($dir) || !is_readable($dir)) {
            return array();
        }

        $gs = getenv('GS_FONTPATH');
        $env = array('GS_FONTPATH' => $dir . ($gs ? PATH_SEPARATOR . $gs : ''));
        // Keep configuration files outside the conversion job: fconv returns files in the job to its caller.
        $cache = EF_TEMP_PATH . '/fconv-fonts';
        if (!is_dir($cache) && !@mkdir($cache, 0775, true) && !is_dir($cache)) {
            return $env;
        }

        $xmlPath = function ($value) {
            return htmlspecialchars(str_replace('\\', '/', $value), ENT_QUOTES | ENT_XML1, 'UTF-8');
        };
        $base = getenv('FONTCONFIG_FILE') ?: 'fonts.conf';
        $xml = "<?xml version=\"1.0\"?>\n<fontconfig><include ignore_missing=\"yes\">" . $xmlPath($base)
            . '</include><dir>' . $xmlPath($dir) . '</dir><cachedir>' . $xmlPath($cache) . "</cachedir></fontconfig>\n";
        $file = $cache . '/' . md5($xml) . '.conf';
        if (!is_file($file)) {
            $tmp = tempnam($cache, 'fonts-');
            if ($tmp !== false) {
                if (file_put_contents($tmp, $xml) === strlen($xml)) {
                    chmod($tmp, 0644);
                    @rename($tmp, $file);
                }
                if (is_file($tmp)) @unlink($tmp);
            }
        }
        if (is_readable($file)) {
            $env['FONTCONFIG_FILE'] = $file;
            if (PHP_OS_FAMILY === 'Windows') {
                $env['PANGOCAIRO_BACKEND'] = 'fc';
            }
        }
        if ($cad && PHP_OS_FAMILY === 'Windows') {
            $system = getenv('QT_QPA_FONTDIR') ?: (getenv('SystemRoot') ?: 'C:/Windows') . '/Fonts';
            $env['QT_QPA_FONTDIR'] = self::qtDirectory($cache, $dir, $system);
        }

        return $env;
    }


    /** Qt's Windows offscreen plugin scans only one flat directory. Keep both sets of fonts available. */
    private static function qtDirectory($cache, $shared, $system)
    {
        $system = realpath($system) ?: $system;
        $target = $cache . '/qt-' . md5($shared . "\n" . $system);
        if (!is_dir($target) && !@mkdir($target, 0775, true) && !is_dir($target)) return $system;
        $stamp = $target . '/ready';
        if (@filemtime($stamp) > time() - 60) return $target;
        $lock = @fopen($target . '/index.lock', 'c');
        if (!$lock) return $system;
        try {
            if (!flock($lock, LOCK_EX)) return $system;
            clearstatcache(true, $stamp);
            if (@filemtime($stamp) > time() - 60) return $target;
            $keep = array();
            foreach (array_unique(array($shared, $system)) as $root) {
                if (!is_dir($root) || !is_readable($root)) continue;
                $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
                foreach ($files as $item) {
                    if (!$item->isFile() || !preg_match('/\.(ttf|otf|ttc|otc)$/iD', $item->getFilename())) continue;
                    $source = $item->getPathname();
                    $name = md5($source) . '-' . $item->getFilename();
                    $dest = $target . '/' . $name;
                    $keep[$name] = true;
                    if (is_file($dest) && filemtime($dest) == $item->getMTime() && filesize($dest) == $item->getSize()) continue;
                    $tmp = $dest . '.part';
                    if (is_file($tmp)) @unlink($tmp);
                    if (!@link($source, $tmp)) {
                        if (!@copy($source, $tmp)) continue;
                        touch($tmp, $item->getMTime());
                    }
                    if (!@rename($tmp, $dest)) @unlink($tmp);
                }
            }
            foreach (new FilesystemIterator($target) as $old) {
                $name = $old->getFilename();
                if (preg_match('/^[0-9a-f]{32}-/', $name) && !isset($keep[$name])) @unlink($old->getPathname());
            }
            touch($stamp);
        } finally {
            fclose($lock);
        }

        return $target;
    }
}
