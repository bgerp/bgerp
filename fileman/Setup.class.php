<?php


/**
 * Какъв е шаблона за манипулатора на файла?
 */
defIfNot('FILEMAN_HANDLER_PTR', '$*****');


/**
 * Каква да е дължината на манипулатора на файла?
 */
defIfNot('FILEMAN_HANDLER_LEN', strlen(FILEMAN_HANDLER_PTR));


/**
 * Минималната големина на файла в байтове, за който ще се показва размера на файла след името му
 * в narrow режим. По подразбиране е 100KB
 */
defIfNot('LINK_NARROW_MIN_FILELEN_SHOW', 102400);


/**
 * Кой освен служителите прави нови файлове и ги променя в редакторите
 */
defIfNot('FILEMAN_EDIT_CONTENT_ROLES', '');


/**
 * Широчината на preview' то
 */
defIfNot('FILEMAN_PREVIEW_WIDTH', 848);


/**
 * Височината на preview' то
 */
defIfNot('FILEMAN_PREVIEW_HEIGHT', 1000);


/**
 * Широчината на preview' то в мобилен режим
 */
defIfNot('FILEMAN_PREVIEW_WIDTH_NARROW', 547);


/**
 * Височината на preview' то в мобилен режим
 */
defIfNot('FILEMAN_PREVIEW_HEIGHT_NARROW', 700);


/**
 * Максималната разрешена памет за използване
 */
defIfNot('FILEMAN_DRIVER_MAX_ALLOWED_MEMORY_CONTENT', '2048M');


/**
 * Път до gnu командата 'file'
 */
defIfNot('FILEMAN_FILE_COMMAND', core_Os::isWindows() ? '"C:/Program Files (x86)/GnuWin32/bin/file.exe"' : 'file');


/**
 * Минималната големина на файла, до която ще се търси баркод
 * 1kB
 */
defIfNot('FILEINFO_MIN_FILE_LEN_BARCODE', 1024);


/**
 * Максималната големина на файла, до която ще се търси баркод
 * 3 mB
 */
defIfNot('FILEINFO_MAX_FILE_LEN_BARCODE', 3145728);



/**
 * Максимален размер на файловете в които автоматично ще се търси за баркод
 */
defIfNot('FILEMAN_MAX_BARCODE_AUTO_FIND', 3145728);


/**
 * Разширения на файловете, в които няма да се търси баркод
 */
defIfNot('FILEINFO_EXCLUDE_FILE_EXT_BARCODE', '');


/**
 * Максимален брой на страниците при показване на превю
 */
defIfNot('FILEINFO_MAX_PREVIEW_PAGES', 20);


/**
 * Пътя до gs файла
 */
defIfNot('FILEMAN_GHOSTSCRIPT_PATH', 'gs');


/**
 * Път до програмата Inkscape
 */
defIfNot('FILEMAN_INKSCAPE_PATH', defined('INKSCAPE_PATH') ? INKSCAPE_PATH : 'inkscape');


/**
 * Версия на Inkscape: от 1.0 записът е с --export-filename вместо --export-png и подобните
 */
defIfNot('FILEMAN_INKSCAPE_VERSION', '0.92');


/**
 * След колко време да се изтрие от индекса, записа (грешката) за съответния тип на файла
 */
defIfNot('FILEMAN_WEBDRV_ERROR_CLEAN', 300);


/**
 * Увеличаване на размера на картинката при превю
 */
defIfNot('FILEMAN_WEBDRV_PREVIEW_MULTIPLIER', 2);


/**
 * Коя програма да се използва за OCR обработка
 */
defIfNot('FILEMAN_OCR', '');


/**
 * Коя програма да се използва за извличане на съдържанието на файловете в markdown
 */
defIfNot('FILEMAN_MARKDOWN', '');


/**
 * Директория, в която ще се държат екстрактнатите файлове
 */
defIfNot('FILEMAN_TEMP_PATH', EF_TEMP_PATH . '/fileman');


/**
 * Колко време да се съхраняват индексите на файлвое - 2 години
 */
defIfNot('FILEMAN_INDEXES_KEEP_DAYS', 63113904);


/**
 * Изтриване на неизползвани файлове след
 * 2 години
 */
defIfNot('FILEMAN_DELETE_UNUSED_AFTER', 63113904);


/**
 * По подразбиране пазим цялата история на файловете
 */
defIfNot('FILEMAN_DELETE_UNUSED_VERSIONS', 'no');


/**
 * Максимален размер на част от файл при качване
 * 2MB
 */
defIfNot('FILEMAN_CHUNK_SIZE', 2097152); // 2MB


/**
 * Клас 'fileman_Setup' - Начално установяване на пакета 'fileman'
 *
 *
 * @category  vendors
 * @package   fileman
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fileman_Setup extends core_ProtoSetup
{
    /**
     * Версия на пакета
     */
    public $version = '0.1';
    
    
    /**
     * Контролер на връзката от менюто core_Packs
     */
    public $startCtr = 'fileman_Files';
    
    
    /**
     * Екшън на връзката от менюто core_Packs
     */
    public $startAct = 'default';
    
    
    /**
     * Описание на модула
     */
    public $info = 'Мениджър на файлове: качване, съхранение и използване';
    
    
    /**
     * Дали пакета е системен
     */
    public $isSystem = true;
    
    
    /**
     * Пътища до папки, които трябва да бъдат създадени
     */
    protected $folders = array(FILEMAN_TEMP_PATH);
    
    
    /**
     * Описание на конфигурационните константи
     */
    public $configDescription = array(

        'FILEMAN_PREVIEW_WIDTH' => array('int', 'caption=Размер на изгледа в широк режим->Широчина,unit=pix'),
        
        'FILEMAN_PREVIEW_HEIGHT' => array('int', 'caption=Размер на изгледа в широк режим->Височина,unit=pix'),
        
        'FILEMAN_PREVIEW_WIDTH_NARROW' => array('int', 'caption=Размер на изгледа в мобилен режим->Широчина,unit=pix'),
        
        'FILEMAN_PREVIEW_HEIGHT_NARROW' => array('int', 'caption=Размер на изгледа в мобилен режим->Височина,unit=pix'),
        
        'LINK_NARROW_MIN_FILELEN_SHOW' => array('fileman_FileSize', 'caption=Показване размера на файла в мобилен режим при големина->Повече от, suggestions=50 KB|100 KB|200 KB|300 KB'),
        
        'FILEINFO_MIN_FILE_LEN_BARCODE' => array('fileman_FileSize', 'caption=Размер на файловете|*&comma;|* |в които ще се търси баркод->Минимален, suggestions=5KB|15 KB|30 KB|50 KB'),
        
        'FILEINFO_MAX_FILE_LEN_BARCODE' => array('fileman_FileSize', 'caption=Размер на файловете|*&comma;|* |в които ще се търси баркод->Максимален, suggestions=500 KB|1 MB|2 MB|3 MB'),

        'FILEMAN_MAX_BARCODE_AUTO_FIND' => array('fileman_FileSize', 'caption=Максимален размер на файловете в които автоматично ще се търси за баркод->Размер, suggestions=500 KB|1 MB|2 MB|3 MB'),

        'FILEINFO_EXCLUDE_FILE_EXT_BARCODE' => array('varchar', 'caption=Разширения на файловете|*&comma;|* |в които няма да се търси баркод->Тип'),
        
        'FILEINFO_MAX_PREVIEW_PAGES' => array('int(min=1)', 'caption=Максимален брой на страниците|*&comma;|* |които ще се показват в изгледа->Брой'),
        
        'FILEMAN_WEBDRV_ERROR_CLEAN' => array('time(suggestions=1 мин.|5 мин.|10 мин.|30 мин.|1 час)', 'caption=Време за живот на грешка при индексиране на файл->Време'),
        
        'FILEMAN_WEBDRV_PREVIEW_MULTIPLIER' => array('int(min=0, max=10)', 'caption=Увеличаване на размера на картинката при превю->Пъти'),
        
        'FILEMAN_OCR' => array('class(interface=fileman_OCRIntf,select=title, allowEmpty)', 'caption=Програма по подразбиране за OCR обработка->Програма'),

        'FILEMAN_MARKDOWN' => array('class(interface=fileman_MarkdownIntf,select=title, allowEmpty)', 'caption=Програма по подразбиране за извличане на съдържанието в markdown->Програма'),

        'FILEMAN_INDEXES_KEEP_DAYS' => array('time(suggestions=1 година|2 години|3 години,unit=days)', 'caption=Време за съхранение на индексите на файловете->Време'),

        'FILEMAN_DELETE_UNUSED_AFTER' => array('time(suggestions=1 година|2 години|5 години,unit=year)', 'canView=debug, caption=Изтриване на неизползваните файлове->Време'),

        'FILEMAN_DELETE_UNUSED_VERSIONS' => array('enum(no=Не,yes=Да)', 'caption=Версии на файловете->Изтриване на неизползваните версии,hint=При включване се запазват текущата версия и версиите с вътрешни бележки или използвани от активирани документи. Другите стари версии се изтриват безвъзвратно.'),

        'FILEMAN_EDIT_CONTENT_ROLES' => array('keylist(mvc=core_Roles,select=role,groupBy=type)', 'caption=Създаване и редактиране на файлове в браузъра->И за роли,hint=Служителите имат това право винаги. Добавете например partner за партньорите'),

        'FILEMAN_CHUNK_SIZE' => array('fileman_FileSize', 'caption=Максимален размер на част от файл при качване->Размер'),

    );
    
    
    /**
     * Списък с мениджърите, които съдържа пакета
     */
    public $managers = array(
        
        // Установяваме папките;
        'fileman_Buckets',
        
        // Установяваме файловете;
        'fileman_Files',
        
        // Установяване на детайлите на файловете
        'fileman_FileDetails',
        
        // Установяваме версиите;
        'fileman_Versions',
        'fileman_VersionNotes',
        
        // Установяваме данните;
        'fileman_Data',
        'fileman_DataHashes',
        'fileman_ChunkHashes',
        
        // Установяваме свалянията;
        'fileman_Download',
        
        // Установяваме индексите на файловете
        'fileman_Indexes',
        
        // Установяваме модела за хранилища
        'fileman_Repositories',
        
        // Установяваме модела за последни файлове
        'fileman_Log',
        'fileman_Deletes',

        'fileman_import_Base64',

        // Снимане от браузъра
        'fileman_Camera',

        'migrate::fixLastUse2338',
        'migrate::numberVersions2651',
        'migrate::markFileHistory2651',
    );
    
    
    /**
     * Описание на системните действия
     */
    public $systemActions = array(
        array('title' => 'Регенериране', 'url' => array('fileman_Indexes', 'regenerate', 'ret_url' => true), 'params' => array('title' => 'Регенериране на ключови думи и индексирани записи')),
    );
    
    
    /**
     * Инсталиране на пакета
     */
    public function install()
    {
        $html = parent::install();
        
        // Кофа
        $Buckets = cls::get('fileman_Buckets');
        
        // Установяваме файловете;
        $Files = cls::get('fileman_Files');
        
        // Конвертира старите имена, които са на кирилица
        if (Request::get('Full')) {
            $query = $Files->getQuery();
            
            while ($rec = $query->fetch()) {
                if (STR::utf2ascii($rec->name) != $rec->name) {
                    $rec->name = $Files->getPossibleName($rec->name, $rec->bucketId);
                    $Files->save($rec, 'name');
                }
            }
        }
        
        // Зареждаме мениджъра на плъгините
        $Plugins = cls::get('core_Plugins');
        
        $conf = core_Packs::getConfig('fileman');
        
        // Инсталираме
        if ($conf->FILEMAN_FILE_COMMAND) {
            $html .= $Plugins->installPlugin('SetExtension', 'fileman_SetExtensionPlg', 'fileman_Files', 'private', 'active', true);
            $html .= $Plugins->installPlugin('SetExtension2', 'fileman_SetExtensionPlg2', 'fileman_Files', 'private', 'active', true);
        }
        
        // Инсталираме плъгина за качване на файлове в RichEdit
        $html .= $Plugins->installPlugin('Files in RichEdit', 'fileman_RichTextPlg', 'type_Richtext', 'private');
        
        // Кофа за файлове качени от архиви
        $html .= $Buckets->createBucket('archive', 'Качени от архив', '', '100MB', 'user', 'user');
        
        // Кофа за файлове качени от архиви
        $html .= $Buckets->createBucket('fileIndex', 'Генерирани от разглеждането на файловете', '', '100MB', 'user', 'user');

        // Кофа за снимките от екрана „Камера“
        $html .= $Buckets->createBucket(fileman_Camera::BUCKET, 'Снимки от камерата', 'jpg,pdf', '100MB', 'user', 'user');

        $rec = new stdClass();
        $rec->systemId = 'DeleteOldIndexes';
        $rec->description = 'Изтриване на старите индекси на файлове';
        $rec->controller = 'fileman_Indexes';
        $rec->action = 'DeleteOldIndexes';
        $rec->period = 24 * 60;
        $rec->timeLimit = 50;
        $rec->offset = mt_rand(0, 300);
        $rec->isRandOffset = true;
        $html .= core_Cron::addOnce($rec);

        $rec = new stdClass();
        $rec->systemId = 'DeleteOldFiles';
        $rec->description = 'Изтриване на старите файлове';
        $rec->controller = 'fileman_Deletes';
        $rec->action = 'deleteOldFiles';
        $rec->period = 24 * 60;
        $rec->timeLimit = 500;
        $rec->offset = mt_rand(0, 300);
        $rec->isRandOffset = true;
        $html .= core_Cron::addOnce($rec);

        $rec = new stdClass();
        $rec->systemId = 'DeleteUnusedFileVersions';
        $rec->description = 'Изтриване на версиите на файлове, които не се ползват';
        $rec->controller = 'fileman_Versions';
        $rec->action = 'DeleteUnused';
        $rec->period = 24 * 60;
        $rec->timeLimit = 100;
        $rec->offset = mt_rand(0, 300);
        $rec->isRandOffset = true;
        $html .= core_Cron::addOnce($rec);
        
        return $html;
    }
    
    
    /**
     * Проверява дали са инсталирани необходимите пакети и дали версиите им са коректни
     *
     * @see core_ProtoSetup
     */
    public function checkConfig()
    {
        $conf = core_Packs::getConfig('fileman');
        
        // Показваме предупреждение ако мястото за качване на файлове е намаляло
        if (!defined('FILEMAN_UPLOADS_PATH')) {
            if (cls::load('fileman_Files', true)) {
                cls::get('fileman_Files');
            }
        }
        if (defined('FILEMAN_UPLOADS_PATH')) {
            $freeUploadSpace = core_Os::getFreePathSpace(FILEMAN_UPLOADS_PATH);
            
            if (isset($freeUploadSpace)) {
                if ($freeUploadSpace < 100000) {
                    
                    return 'Много малко свободно място за качване на файлове в ' . FILEMAN_UPLOADS_PATH;
                }
            }
            
            // Гледаме и процентно да не се доближаваме към запълване
            $freeUploadSpacePercent = core_Os::getFreePathSpace(FILEMAN_UPLOADS_PATH, true);
            $freeUploadSpacePercent = rtrim($freeUploadSpacePercent, '%');
            if ($freeUploadSpacePercent <= 100) {
                if ($freeUploadSpacePercent >= 95) {
                    
                    return 'Почти е запълнено мястото за качване на файлове в ' . FILEMAN_UPLOADS_PATH . " - {$freeUploadSpacePercent}%";
                }
            }
        }
        
        // Ако не е инсталиране
        if (!static::isEnabled()) {
            
            return 'GhostScript не се стартира с "' . type_Varchar::escape($conf->FILEMAN_GHOSTSCRIPT_PATH) . '"';
        }
        
        // Версиите на пакета
        $versionArr = static::getVersionAndSubVersion();
        
        if ($versionArr) {
            
            // Ако версията 8.71
            if (($versionArr['version'] == 8) && ($versionArr['subVersion'] == 71) || ($versionArr['version'] == 9) && ($versionArr['subVersion'] == 18)) {
                
                // Добавяме съобщение
                return 'Версията на GhostScript "' . type_Varchar::escape($conf->FILEMAN_GHOSTSCRIPT_PATH) . "\" e {$versionArr['version']}.{$versionArr['subVersion']}. С тази версия има проблеми. Моля да я обновите.";
            }
        }

        return static::checkGhostscriptAccess();
    }


    /**
     * Проверява дали AppArmor позволява на GhostScript да чете качените файлове
     * и да пише във временната папка на fconv (профилът /etc/apparmor.d/gs в Ubuntu 26.04)
     *
     * @return string|null - съобщение с командата за поправка или null
     */
    public static function checkGhostscriptAccess()
    {
        if (!@file_exists('/etc/apparmor.d/gs') || !defined('FILEMAN_UPLOADS_PATH') || !defined('EF_TEMP_PATH')) {

            return;
        }

        $conf = core_Packs::getConfig('fileman');
        $tempPath = defined('FCONV_TEMP_PATH') ? FCONV_TEMP_PATH : EF_TEMP_PATH . '/fconv';
        $rand = str::getRand();
        $dir = rtrim($tempPath, '/') . '/gsCheck' . $rand;

        // Без разширение като файловете в качените - профилът разрешава някои разширения в HOME
        $src = rtrim(FILEMAN_UPLOADS_PATH, '/') . '/.gsCheck' . $rand;

        if (!core_Os::forceDir($dir) || !@file_put_contents($src, "%!PS\nshowpage\n")) {
            if (is_dir($dir)) {
                core_Os::deleteDir($dir);
            }

            return;
        }

        // Както във fconv_Script - входът е символна връзка към файла в качените
        $link = $dir . '/check.ps';
        $out = $dir . '/check.jpg';
        @symlink($src, $link);

        $cmd = escapeshellcmd($conf->FILEMAN_GHOSTSCRIPT_PATH) . ' -q -dSAFER -dBATCH -dNOPAUSE -sDEVICE=jpeg -r10 -sOutputFile=' . escapeshellarg($out) . ' ' . escapeshellarg($link) . ' 2>&1';
        @exec($cmd, $output, $code);
        $isOk = ($code === 0) && @filesize($out);

        @unlink($src);
        core_Os::deleteDir($dir);

        if ($isOk) {

            return;
        }

        // AppArmor проверява реалния път, затова правилата са за него
        $uploadsPath = @realpath(FILEMAN_UPLOADS_PATH) ?: FILEMAN_UPLOADS_PATH;
        $rules = 'file r ' . rtrim($uploadsPath, '/') . '/**,';

        // /tmp и /var/tmp са разрешени от профила за файлове на собственика
        $realTempPath = @realpath($tempPath) ?: $tempPath;
        if (!preg_match('#^/(var/)?tmp/#', rtrim($realTempPath, '/') . '/')) {
            $rules .= '\n' . 'file rw ' . rtrim($realTempPath, '/') . '/**,';
        }

        $fix = "printf '" . $rules . "\\n' >> /etc/apparmor.d/local/gs && apparmor_parser -r /etc/apparmor.d/gs";

        return 'GhostScript няма достъп до качените файлове или временната папка (AppArmor профил "gs") и прегледите на PDF не се генерират. Поправка като root: ' . type_Varchar::escape($fix);
    }
    
    
    /**
     * Проверява дали програмата е инсталирана в сървъра
     *
     * @return bool
     */
    public static function isEnabled()
    {
        $conf = core_Packs::getConfig('fileman');
        
        $gs = escapeshellcmd($conf->FILEMAN_GHOSTSCRIPT_PATH);
        
        // Опитваме се да стартираме програмата
        $res = @exec($gs . ' --help', $output, $code);
        
        if ($code === 0) {
            
            return true;
        } elseif ($code === 127) {
            
            return false;
        }
    }


    /**
     * Връща масив с версията и подверсията
     *
     * @return array
     *               ['version']
     *               ['subVersion']
     */
    public static function getVersionAndSubVersion()
    {
        // Вземаме конфига
        $confWebkit = core_Packs::getConfig('fileman');

        // Опитваме се да вземем версията на ghostscript
        @exec(escapeshellarg($confWebkit->FILEMAN_GHOSTSCRIPT_PATH) . ' --version', $resArr, $erroCode);

        $trimRes = trim($resArr[0]);

        if (!$trimRes) {

            return ;
        }

        // Вземаме версията и подверсията
        list($version, $subVersion) = explode('.', $trimRes);

        // Ако не може да се открие версията/подверсията
        if (!isset($version) || !isset($subVersion)) {

            return ;
        }

        $versionArr = array();
        $versionArr['version'] = $version;
        $versionArr['subVersion'] = $subVersion;

        return $versionArr;
    }


    /**
     * Миграция за поправка на времето на последно използване на файловете
     */
    public static function fixLastUse2338()
    {
        $query = fileman_Data::getQuery();
        $query->where(array("#lastUse > '[#1#]'", dt::now()));
        $query->show('id');
        while ($rec = $query->fetch()) {
            fileman_Data::updateLastUse($rec->id);
        }
    }
    
    
    /**
     * Миграция: номера 1, 2, 3 на старите версии и запис за текущата
     */
    public static function numberVersions2651()
    {
        $query = fileman_Versions::getQuery();
        $query->where('#version IS NULL');
        $query->groupBy('fileHnd');
        $query->show('fileHnd');
        $fhs = array();
        while ($rec = $query->fetch()) {
            $fhs[] = $rec->fileHnd;
        }
        
        foreach ($fhs as $fh) {
            fileman_Versions::convertLegacy($fh);
        }
    }


    /** Пренасяме наличните положителни оценки и върху файловете с по-нови версии. */
    public static function markFileHistory2651()
    {
        if (core_Packs::isInstalled('vtotal')) {
            $checks = vtotal_Checks::getQuery();
            $checks->where("#rateByVT REGEXP '^[1-9]'");
            $checks->show('filemanDataId,rateByVT');
            while ($check = $checks->fetch()) {
                fileman_FileSafety::markData($check->filemanDataId ?? null, fileman_FileSafety::vtRate($check->rateByVT ?? ''));
            }
        }

        $files = fileman_Files::getQuery();
        $files->where('#dangerRate > 0');
        $files->show('dataId');
        $checked = array();
        while ($file = $files->fetch()) {
            $dataId = (int) ($file->dataId ?? 0);
            if ($dataId && !isset($checked[$dataId])) {
                $checked[$dataId] = fileman_FileSafety::getDataRisk($dataId);
                fileman_FileSafety::markData($dataId, $checked[$dataId]);
            }
            if (empty($checked[$dataId])) {
                fileman_Download::revokePublicFile((int) ($file->id ?? 0), true);
            }
        }
    }
}
