<?php


defIfNot('EF_VENDOR_PATH', EF_ROOT_PATH . '/composer');

/**
 * Клас 'core_Composer' - Управление на външни пакети чрез Composer
 *
 *
 * @category  bgerp
 * @package   core
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class core_Composer extends core_Mvc
{
    /**
     * Описание на последната грешка
     */
    public static $error;
    

    /**
     * Текущо инсталираните пакети
     */
    static $packs = array();
    

    /**
     * Дали трябва да се използва Composer
     */
    public static function isInUse()
    {
        $res = false;
        if(defined('EF_VENDOR_PATH')) {
            $autoloaderPath = self::getAutoloadPath();
            
            if (file_exists($autoloaderPath)) {
                require_once($autoloaderPath);
                
                $res = true;
            }
        }

        return $res;
    }
    
    
    /**
     * Връща пътя до аутолоадера
     * 
     * @return string
     */
    public static function getAutoloadPath()
    {
        $vPath = rtrim(EF_VENDOR_PATH, '/');

        return $vPath . '/vendor/autoload.php';
    }


    /**
     * Стартира команда на Composer
     * Ако Composer не е инсталиран - прави опит да го инсталира
     */
    public static function run($command)
    {
        static $path;

        self::$error = null;
        $res = false;

        if(!defined('EF_VENDOR_PATH')) {

            self::$error = 'Error: Не е дефинирана константата `EF_VENDOR_PATH`';

            return false;
        }

        $vPath = rtrim(EF_VENDOR_PATH, '/');

        if (!$path) {
            $path = core_Cache::get('COMPOSER', 'PATH');
        }
        
        $phpCmd = core_Os::getPhpCmd();
            
        if (!$phpCmd) {
            self::$error = 'Error: Невъзможно да се определи изпълнимият файл за извикване на PHP от командна линия';
                
            return false;
        }

        if (!$path || !file_exists($path)) {
            
            if (!is_dir($vPath)) {
                if (!@mkdir($vPath)) {
                    self::$error = "Грешка: няма права за създаване на: " . EF_VENDOR_PATH;
                    
                    return false;
                }
            }
            $composerCmd = $vPath . '/composer.phar';
            $setupPath = $vPath . '/composer-setup.php';

            if (!file_exists($composerCmd)) {

                $sig = trim(file_get_contents('https://composer.github.io/installer.sig'));

                
                file_put_contents($setupPath, file_get_contents('https://getcomposer.org/installer'));
                
                if ($sig == hash_file('sha384', $setupPath)) {
                    $cmd =  '"' . $phpCmd . '" ' . $setupPath . ' --quiet --install-dir=' . $vPath;
                    putenv('COMPOSER_HOME=' . $vPath . '/.composer');
                    exec($cmd, $output, $returnvar);
                    if ($returnvar != 0) {
                        self::$error = "Грешка ({$cmd}):" . implode('; ', $output);

                        return false;
                    }
                } else {
                    self::$error = 'Грешка: неточна SHA384 сигнатура';

                    return false;
                }
            }

            if (file_exists($setupPath)) {
                unlink($setupPath);
            }
            
            if (file_exists($composerCmd)) {
                $path = $composerCmd;
                exec('"' . $phpCmd . '" ' . $composerCmd . ' self-update --quiet', $output, $returnvar);
                core_Cache::set('COMPOSER', 'PATH', $path, 20);
            } else {
                self::$error = "Composer не може да бъде инсталиран";

                return false;
            }
        }
        
        if($path) {
            // Изпълняваме командата
            $dir = '--working-dir=' . $vPath;
            
            putenv('COMPOSER_HOME=' . $vPath . '/.composer');

            $cmd = "{$phpCmd} {$path} {$dir} {$command} 2>&1";
 
            exec($cmd, $lines, $result);
           
            if ($result !== 0) {
                self::$error = 'Error: ' . implode('; ', $lines);
            } else {
                $res = $lines;
            }
        }
        
        return $res;
    }

    
    /**
     * Инсталира зададения пакет и версия
     *
     * @param string $pack
     * @param string $version
     * @param bool   $exactVersion - позволява връщане към избрана по-стара версия
     * @param array|null $repository - Composer описание на пакет извън Packagist
     * @return string
     */
    public static function install($pack, $version = '', $exactVersion = false, $repository = null)
    {
        if(self::isInstalled($pack, $version, $exactVersion)) {
            self::$error = null;

            return "<li><strong>Composer require</strong>: пакета `{$pack} {$version}` е бил инсталиран от по-рано</li>";
        }

        if ($repository !== null) {
            if (!is_file(rtrim(EF_VENDOR_PATH, '/') . '/composer.json')
                && self::run('init --no-interaction --name=bgerp/dependencies') === false) {
                return "<li class='debug-error'>" . core_Type::escape(self::$error ?? '') . '</li>';
            }
            $command = 'config ' . escapeshellarg('repositories.' . $pack) . ' ' . escapeshellarg(json_encode($repository));
            if (self::run($command) === false) {
                return "<li class='debug-error'>" . core_Type::escape(self::$error ?? '') . '</li>';
            }
        }

        $command = "--apcu-autoloader require {$pack} {$version}";
        $lines = self::run($command);

        // Без --minimal-changes повторният опит може да обнови и съвместими споделени зависимости.
        if ($lines === false && strpos(self::$error ?? '', '--with-all-dependencies (-W)') !== false) {
            $conflict = self::$error;
            $help = self::run('help require --no-ansi --no-plugins');
            if ($help === false) {
                self::$error = $conflict;
            } elseif (strpos(implode("\n", $help), '--minimal-changes') === false) {
                self::$error = 'Липсва поддръжка за --minimal-changes. Обновете до Composer 2.7 или по-нов и опитайте отново. ' . $conflict;
            } else {
                $lines = self::run($command . ' --update-with-dependencies --minimal-changes');
            }
        }

        if ($lines === false) {

            return "<li class='debug-error'>" . self::$error . '</li>';
        } else {
            core_Cache::remove('COMPOSER', 'INSTALLED-PACKS');
            self::$packs = null;

            return "<li class='debug-info'><strong>Composer</strong>: инсталиран е `{$pack} {$version}`";
        }
    }


    /**
     * Премахва зададения пакет
     *
     * @return string
     */
    public static function remove($pack)
    {
        if(!self::isInstalled($pack)) {

            return "<li><strong>Composer remove</strong>: пакета {$pack} не е бил инсталиран по-рано</li>";
        }

        $lines = self::run("--apcu-autoloader remove {$pack}");
        
        if ($lines === false) {
            
            return "<li class='debug-error'>" . self::$error . '</li>';
        } else {
            core_Cache::remove('COMPOSER', 'INSTALLED-PACKS');
            self::$packs = null;

            return "<li class='debug-info'><strong>Composer</strong>: премахнат е `{$pack}`";
        }
    }


    /**
     * Проверява дали даден пакет е инсталиран
     *
     * @param string      $pack
     * @param string|null $version
     * @param bool        $exactVersion - иначе се приема и по-нова версия
     * @return bool
     */
    public static function isInstalled($pack, $version = null, $exactVersion = false)
    {
        if(!countR(self::$packs)) {
            self::$packs = core_Cache::get('COMPOSER', 'INSTALLED-PACKS');
        }
        
        if(!countR(self::$packs)) { // В случая когато връща false
            
            $lines = self::run('show');
            
            if ($lines === false) {

                return false;
            }

            self::$packs = array();

            foreach($lines as $l) {
                $matches = array();

                // Пропускат се редовете, които не са пакет с версия (предупреждения, празни редове и т.н.)
                if (!preg_match("/^([a-z0-9\.\/\_\-]+)[ ]+([v0-9\.]+)/", $l, $matches)) {
                    continue;
                }

                $p = $matches[1];
                $ver = $matches[2];
                self::$packs[$p] = ltrim(trim($ver), 'v');
            }
 
            core_Cache::set('COMPOSER', 'INSTALLED-PACKS', self::$packs, 20);
        }
        
        $res = false;
        
        if(isset(self::$packs[$pack])) {
            $res = true;
            if ($version !== null && $version !== '' && !version_compare(trim(self::$packs[$pack]), ltrim($version, 'v'), $exactVersion ? '==' : '>=')) {

                $res = false;
            }
        }
        
        return $res;
    }
    
    
    /**
     * Инсталиране на пакет, чрез bowerphp
     */
    public static function installBower($pack, $version = null)
    {
        $vPath = rtrim(EF_VENDOR_PATH, '/');

        $bowerphp = $vPath . '/beelab/bowerphp/bin/bowerphp';
        if (!is_dir($bowerphp)) {
            $res = self::install('beelab/bowerphp');
            if (strlen($res)) {
                
                return $res;
            }
        }
        
        $phpCmd = core_Os::getPhpCmd();
        if (!$phpCmd) {
            
            return 'Грешка: Невъзможно да се определи изпълнимият файл за извикване на PHP от командна линия';
        }
        
        if ($version) {
            $pack = "{$pack}#{$version}";
        }
        
        $wd = '--working-dir=' . $vPath;
        $composerHome = 'COMPOSER_HOME=' . $vPath . '/.composer';
        $cmd = "{$composerHome} \"{$phpCmd}\" \"{$bowerphp}\" install {$pack} {$wd}";
        putenv('COMPOSER_HOME=' . $vPath . '/.composer');
        exec($cmd, $lines, $result);
        
        if ($result != 0) {
            
            return "Грешка ({$cmd}):" . implode('; ', $lines);
        }
    }
    
    
    /**
     * Помощна функция за тестване
     */
    public function act_Test()
    {
        requireTestMode();

        requireRole('debug');
        
        $pack = Request::get('pack');
        
        if (Request::get('bower')) {
            $res = self::installBower($pack);
        } else {
            $res = self::install($pack);
        }
        
        return $res;
    }
}
