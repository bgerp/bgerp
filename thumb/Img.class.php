<?php


defIfNot('JPEGOPTIM_CMD', 'jpegoptim -q [#path#]');

defIfNot('JPEGTRAN_CMD', 'jpegtran -copy none -optimize -outfile [#path#] [#path#]');

defIfNot('OPTIPNG_CMD', 'optipng [#path#] 1> /dev/null');

defIfNot('PNGQUANT_CMD', 'pngquant --quality=65-80 --ext .png --force [#path#]');


/**
 * Клас 'thumb_Img' - За работа с умалени изображения
 *
 *
 * @category  vendors
 * @package   img
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 *
 */
class thumb_Img
{
    /**
     * Масив със забраненете разширения за файловете
     */
    protected $blockedExtArr = array('ade' => 'ade', 'adp' => 'adp', 'bat' => 'bat', 'chm' => 'chm', 'cmd' => 'cmd', 'com' => 'com', 'cpl' => 'cpl', 'exe' => 'exe', 'hta' => 'hta', 'ins' => 'ins', 'isp' => 'isp', 'jar' => 'jar', 'js' => 'js', 'jse' => 'jse', 'lib' => 'lib', 'lnk' => 'lnk', 'mde' => 'mde', 'msc' => 'msc', 'msi' => 'msi', 'msp' => 'msp', 'mst' => 'mst', 'nsh' => 'nsh', 'pif' => 'pif', 'scr' => 'scr', 'sct' => 'sct', 'shb' => 'shb', 'sys' => 'sys', 'vb' => 'vb', 'vbe' => 'vbe', 'vbs' => 'vbs', 'vxd' => 'vxd', 'wsc' => 'wsc', 'wsf' => 'wsf', 'wsh' => 'wsh');


    /**
     * Масив с позволените разширения за генериране на thumbnail
     */
    protected static $allowedExtArr = array('jpg' => 'jpg', 'jpeg' => 'jpeg', 'png' => 'png', 'gif' => 'gif', 'bmp' => 'bmp', 'ico' => 'ico', 'webp' => 'webp');


    /**
     * Сол за генериране на ключ за криптиране
     */
    const KEY_SALT = 'IMAGE THUMBNAILS';


    /**
     * @var int Широчина на контейнера за скалираното изображение
     */
    protected $boxWidth;


    /**
     * @var int Височина на контейнера за скалираното скалираното изображение
     */
    protected $boxHeight;


    /**
     * @var string Изходното изображение
     */
    protected $source;


    /**
     * @var string Тип на данните за оригиналното изображение: url, path, fileman, string, gdRes
     */
    protected $sourceType;


    /**
     * @var resource Съдържание на картинката, като GD ресурс
     */
    protected $gdRes;


    /**
     * @var int Широчина на изходното изображение
     */
    protected $width;


    /**
     * @var int Височина на изходното изображение
     */
    protected $height;


    /**
     * @var string Съдържание на картинката, като стринг
     */
    protected $imgAsString;


    /**
     * var @string Вербално име на умалената картинка
     */
    protected $verbalName;


    /**
     * @var string|FALSE Графичен формат на резултатното изображение: png, jpg или gif
     */
    protected $format;


    /**
     * @var int макс. секунди изчакване при вземане от URL
     */
    protected $timeout;


    /**
     * @var string
     *
     * small-no-change  изображениео трябва да се вмести в boxWidth x boxHeight. Ако е по-малко да не се увеличава
     * small-fit        изображениео трябва да се вмести в boxWidth x boxHeight, като поне едната му страна трябва да прилепне
     * large-no-change  изображениео трябва да покрие boxWidth x boxHeight. Ако и двете му страни са по-големи, да не се променя
     * large-fit        изображениео трябва да покрие boxWidth x boxHeight. Поне една от страните му да прилепне на box
     */
    protected $mode;


    /**
     * @var int колко секунди да е жив кешът за това изображение
     */
    protected $expirationTime;


    /**
     * @var bool дали генерираното URL да е абсолютно
     */
    protected $isAbsolute;


    /**
     * var int (0 - 100) колко процента да е качеството на jpeg изображенията
     */
    protected $quality;


    /**
     * var string на коя страна е възможно да се завърти изображението ('left' или 'right')
     */
    protected $possibleRotation;


    /**
     * Широчина на скалираното изображение
     */
    protected $scaledWidth;


    /**
     * Височина на скалираното изображение
     */
    protected $scaledHeight;


    /**
     * Коефициент на скалиране
     */
    protected $ratio;


    /**
     * Завъртане на скалираното изображение
     */
    protected $rotation;


    /**
     * @var string Пътят във файловата система, където да бъде записано изображението
     */
    protected $thumbPath;

    protected $thumbName;

    protected $hash;

    protected $thumbUrl;

    /**
     * @var string Дефолтен път до файла от системата, който да се използва, при липса на изображение
     */
    protected $default;

    /**
     * @var thumb_Img Копие на обекта с дройно по-големи рамери
     */
    private $size2x;


    /**
     * Какви параметри има този клас
     */
    public static $argumentList = 'source, boxWidth, boxHeight, sourceType, verbalName, format, timeout, mode, expirationTime, isAbsolute, quality, possibleRotation, thumbPath, default';


    /**
     * Конструктор, който създава обект от изображение
     */
    public function __construct(
        $source,
                            $boxWidth = null,
                            $boxHeight = null,
                            $sourceType = 'fileman',
                            $verbalName = null,
                            $format = null,
                            $timeout = 3,
                            $mode = 'small-no-change',
                            $expirationTime = null,
                            $isAbsolute = null,
                            $quality = null,
                            $possibleRotation = null,
                            $thumbPath = null,
                            $default = null
    ) {
        if(!$quality) {
            $quality = thumb_Setup::get('QUALITY');
        }

        // Дефинираните променливи
        $def = get_defined_vars();

        // Първия елемент дали е масив? Ако да - очакваме там да са аргументите
        $isArraySource = is_array($source);

        foreach (arr::make(self::$argumentList) as $i => $argName) {
            if ($isArraySource && isset($source[$i])) {
                $this->{$argName} = $source[$i];
            } elseif ($isArraySource && isset($source[$argName])) {
                $this->{$argName} = $source[$argName];
            } else {
                $this->{$argName} = $def[$argName];
            }
        }

        expect($this->boxWidth > 0 && $this->boxHeight > 0, $this);

        // Времена за кеширане на умалени изображения
        if (!$this->expirationTime) {
            switch ($this->sourceType) {
                case 'url':
                    $this->expirationTime = 2 * 2 * 24 * 60 * 60;
                    break;
                case 'string':
                case 'path':
                    $this->expirationTime = 20 * 24 * 60 * 60;
                    break;
                case 'fileman':
                case 'gdRes':
                    $this->expirationTime = 2000 * 24 * 60 * 60;
                    break;
                default:
                    expect(false, 'Непознат тип за източник на графичен файл', $this->sourceType);
            }
        }

        if ($this->boxWidth && $this->boxHeight) {
            $this->size2x = clone($this);
            $this->size2x->boxWidth *= 2;
            $this->size2x->boxHeight *= 2;
        }
    }


    /**
     * Връща имиджа като стринг
     */
    public function getAsString()
    {
        if (!$this->imgAsString) {
            switch ($this->sourceType) {
                case 'url':
                    $ctx = stream_context_create(array('http' => array('timeout' => $this->timeout)));
                    $this->imgAsString = @file_get_contents($this->source, 0, $ctx);
                    if ($this->imgAsString === false) {
                        if ($this->default) {
                            if ($fPath = getFullPath($this->default)) {
                                $this->imgAsString = @file_get_contents($fPath);
                            } else {
                                $this->imgAsString = fileman_Files::getContent($this->default);
                            }
                        }

                        log_System::add('thumb_Img', "Грешка при вземане на изображение от URL: {$this->source}", null, 'notice');
                    }
                    break;
                case 'string':
                    $this->imgAsString = $this->source;
                    break;
                case 'fileman':
                    try {
                        $this->imgAsString = fileman_Files::getContent($this->source);
                    } catch (core_exception_Expect $e) {
                        // Нищо не правим, ако има грешка
                    }
                    break;
                case 'path':
                    $this->imgAsString = @file_get_contents($this->source);
                    break;
                case 'gdRes':
                    ob_start();
                    switch ($this->getThumbFormat()) {
                        case 'webp':
                            @imagewebp($this->source, null, $this->quality);
                            break;
                        case 'jpg':
                            @imagejpeg($this->source, null, $this->quality);
                            break;
                        case 'gif':
                            @imagegif($this->source);
                            break;
                        default:
                            @imagepng($this->source);
                    }
                    $this->imgAsString = ob_get_contents();
                    ob_end_clean();
                    break;
                default:
                    expect(false, 'Непознат тип за източник на графичен файл', $this->sourceType);
            }
        }

        return $this->imgAsString;
    }


    /**
     * Прави хеш, с голяма вероятност уникален, спрямо картинката и параметрите на мащабирането
     */
    public function getHash()
    {
        if (empty($this->hash)) {
            switch ($this->sourceType) {
                case 'url':
                case 'string':
                    $param = $this->source;
                    break;
                case 'fileman':
                    // При разпознаване на формата уточняваме и размера преди хеширането.
                    $this->getThumbFormat();
                    // При редакция и манипулаторът, и номерът на версията могат да останат същите.
                    $param = 'fileman' . $this->source . '|' . fileman_Files::fetchByFh($this->source, 'dataId');
                    break;
                case 'path':
                    $param =  $this->source . filemtime($this->source);
                    break;
                case 'gdRes':
                    $param = crc32($this->getAsString($this->source));
            }

            $this->hash = md5($param .  '|' . $this->sourceType  . '|' . $this->boxWidth . '|' .
                $this->boxHeight . '|' . $this->mode . '|' . $this->quality . '|' . $this->possibleRotation . EF_SALT);
        }

        return $this->hash;
    }


    /**
     * Връща GD ресурс, създаден от картинката
     */
    public function getGdRes()
    {
        if (!$this->gdRes) {
            if ($this->sourceType == 'gdRes') {
                $this->gdRes = $this->source;
            } else {
                if ($asString = $this->getAsString()) {
                    if ($this->format == 'webp') {
                        $fName = $this->thumbName ? $this->thumbName : 'webp.webp';
                        $webpFile = fileman::addStrToFile($asString, $fName);
                        $this->gdRes = @imagecreatefromwebp($webpFile);
                        fileman::deleteTempPath($webpFile);
                    } else {
                        $this->gdRes = @imagecreatefromstring($asString);
                    }

                    if (thumb_Setup::get('OPTIMIZATORS')) {
                        // Ако е от URL и е определно грешно разширението го киригираме, за да може да се не гърми при оптимизиране
//                         if(!in_array($this->format, array('png', 'jpg', 'gif', 'jpeg')) || (stripos($this->source, 'gravatar'))) {
                        if ($this->sourceType == 'url') {
                            $fileName = rtrim(EF_TEMP_PATH, '/');
                            $fileName .= '/' . str::getRand();
                            if (!@file_put_contents($fileName, $asString)) {
                                log_System::add('thumb_Img', 'Грешка при създаване на файла: ' . $fileName, null, 'warning');
                            }
                            if (is_file($fileName)) {
                                $fimg = new thumb_FastImageSize($fileName);
                                $this->format = $fimg->getType();
                            }
                            @unlink($fileName);
                        }

//                         }
                    }
                }
            }
        }

        return $this->gdRes;
    }


    /**
     * Задаваме височината и широчината
     */
    public function setWidthAndHeight()
    {
        // Ако не са зададени
        if (!$this->width || !$this->height) {
            if (!$this->gdRes) {
                if ($this->sourceType == 'string') {
                    if ($this->format == 'webp') {
                        $fName = $this->thumbName ? $this->thumbName : 'webp.webp';
                        $webpFile = fileman::addStrToFile($this->source, $fName);
                        $this->gdRes = @imagecreatefromwebp($webpFile);
                        fileman::deleteTempPath($webpFile);
                    } else {
                        $this->gdRes = @imagecreatefromstring($this->source);
                    }

                } elseif ($this->sourceType == 'gdRes') {
                    $this->gdRes = $this->source;
                }
            }

            if ($this->gdRes) {
                $this->width = imagesx($this->gdRes);
                $this->height = imagesy($this->gdRes);
            } else {
                switch ($this->sourceType) {
                    case 'url':
                    case 'path':
                        $uri = $this->source;
                        break;
                    case 'fileman':
                        $uri = fileman_Files::fetchByFh($this->source, 'path');
                        break;
                    default:
                        expect(false, 'Непознат тип за източник на графичен файл', $this->sourceType);
                }

                expect($uri);
                if (is_readable($uri)) {
                    $fimg = new thumb_FastImageSize($uri);
                    list($this->width, $this->height) = $fimg->getSize();
                } else {
                    log_Data::logWarning('Няма достъп до файла: ' . $uri);
                }
            }
        }
    }


    /**
     * Връща размера на изображението
     */
    public function getSize()
    {
        $this->setWidthAndHeight();

        if (!$this->scaledWidth || !$this->scaledHeight || !$this->ratio) {

            $rotation = null;
            // Опитваме се да определим ротацията от изображението
            if (empty($this->rotation) && thumb_Setup::get('FIX_ORIENTATION') == 'yes') {
                if ($this->sourceType == 'fileman') {
                    if ($this->source && ($exif = exif_Reader::get($this->source))) {
                        if (($exif['Orientation'] ?? null) == '3') {
                            $rotation = 180;
                        } else {
                            if (($exif['Orientation'] ?? null) == '6') {
                                $rotation = 270;
                            }
                            if (($exif['Orientation'] ?? null) == '8') {
                                $rotation = 90;
                            }

                            if ($rotation) {
                                $w = $this->boxWidth;
                                $this->boxWidth = $this->boxHeight;
                                $this->boxHeight = $w;

                                $w = $this->width;
                                $this->width = $this->height;
                                $this->height = $w;

                                $w = $this->scaledWidth;
                                $this->scaledWidth = $this->scaledHeight;
                                $this->scaledHeight = $w;

                                $this->possibleRotation = false;
                            }
                        }
                    }
                }
            }

            list($this->scaledWidth, $this->scaledHeight, $this->ratio, $this->rotation) = self::scaleSize($this->width, $this->height, $this->boxWidth, $this->boxHeight, $this->mode, (boolean) $this->possibleRotation) + [null, null, null, null];
            if (isset($rotation)) {
                $this->rotation = $rotation;
            }
        }

        return array($this->width, $this->height);
    }


    /** Четем само заглавната част, по веднъж за всички размери в заявката. */
    private static function getImageInfo($path)
    {
        static $sizes = array();
        if (!isset($sizes[$path])) {
            $sizes[$path] = @getimagesize($path);
        }

        return $sizes[$path];
    }


    /**
     * Еднаквите умаления на един файл ползват една рамка и в отложения URL.
     * Не променяме именувани превюта, изрично зададени формати или ротации.
     */
    private function normalizeFilemanBox($size)
    {
        if ($this->mode != 'small-no-change' || $this->possibleRotation || $this->verbalName || $this->rotation
            || empty($size[0]) || empty($size[1])) {
            return;
        }

        list($this->width, $this->height) = $size;
        list($width, $height) = self::scaleSize($this->width, $this->height, $this->boxWidth, $this->boxHeight);
        // Запазваме съществуващите квадратни ключове, включително за неквадратни снимки.
        $side = min(max($this->width, $this->height), max($width, $height));
        list($squareWidth, $squareHeight) = self::scaleSize($this->width, $this->height, $side, $side);
        if ($squareWidth == $width && $squareHeight == $height) {
            $this->boxWidth = $this->boxHeight = $side;
        } else {
            $this->boxWidth = min($this->boxWidth, $width);
            $this->boxHeight = min($this->boxHeight, $height);
        }
    }


    /**
     * Връща формата на умаленото изображение
     */
    public function getThumbFormat($isForSave = false)
    {
        if (!$this->format) {
            $uri = '';
            switch ($this->sourceType) {
                case 'url':
                case 'path':
                    $this->format = fileman_Files::getExt($this->source);
                    $uri = $this->source;
                break;
                case 'fileman':
                    $this->format = fileman_Files::getExt(fileman_Files::fetchByFh($this->source, 'name'));
                    $uri = fileman_Files::fetchByFh($this->source, 'path');
                break;
            }

            // Ако от името не можем да опрределим формата - пробваме съдържанието
            if (strlen($uri ?? '') && is_readable($uri)) {
                $info = $this->sourceType == 'fileman' ? self::getImageInfo($uri) : false;
                if ($info && in_array($info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_BMP, IMAGETYPE_WEBP))) {
                    $this->normalizeFilemanBox($info);
                    $format = image_type_to_extension($info[2], false);
                } else {
                    $fimg = new thumb_FastImageSize($uri);
                    $format = $fimg->getType();
                }
                if ($format) {
                    $this->format = $format;
                }
            } else {
                if (strlen($uri ?? '') && $this->sourceType != 'url') {
                    log_System::add('thumb_Img', 'Грешка при прочитане на URI: ' . $uri, null, 'warning');
                }
            }

            if ($this->format == 'jpeg' || empty($this->format)) {
                $this->format = 'jpg';
            }

            $lFormat = strtolower($this->format);
            if (!empty($this->blockedExtArr[$lFormat])) {
                $this->format = 'png';
            }
        }

        if(Mode::is('pdf') && $this->format == 'webp') {

             return 'jpg';
        }

        if(self::canUseWebP() && $this->format != 'gif') {

            return 'webp';
        }

        return $this->format;
    }


    /**
     * Връща името на умалената картинка
     */
    public function getThumbName()
    {
        if (empty($this->thumbName)) {
            $this->thumbName = '';
            if (!empty($this->verbalName)) {
                $this->thumbName = fileman_Files::normalizeFileName($this->verbalName) . '-';
            }
            $this->thumbName .= substr($this->getHash(), 0, 8);
            $this->thumbName .= '-' . $this->boxWidth;
            $this->thumbName .= '.' . $this->getThumbFormat();
        }

        return $this->thumbName;
    }


    /**
     * Връща пътя до умалената картинка
     */
    public function getThumbPath()
    {
        if (empty($this->thumbPath)) {
            $conf = core_Packs::getConfig('thumb');
            $this->thumbPath = $conf->THUMB_IMG_PATH . '/' . $this->getThumbName();
        }

        return $this->thumbPath;
    }


    /**
     * Форсира свалянето на скалираното изображение
     */
    public function forceDownload()
    {
        $url = $this->getPreviewUrlOverride();
        if ($url !== null) {
            redirect($url);
        }

        // Записваме картинакта
        $this->saveThumb();

        // Пътя до картинката
        $path = $this->getThumbPath();

        // Размер на файла
        $fileLen = filesize($path);

        // Име на файла
        $fileName = !empty($this->verbalName) ? $this->verbalName . '.' . $this->getThumbFormat() : basename($path);

        // Задаваме хедърите
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename=' . $fileName);
        header('Content-Transfer-Encoding: binary');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Content-Length: ' . $fileLen);
        header('Connection: close');
        header('Pragma: public'); // Нужен е когато се използва SSL връзка в браузъри на IE <= 8 версия

        // Предизвикваме сваляне на файла
        readfile($path);

        shutdown();
    }


    /**
     * Връща URL до умалената картинка
     */
    protected function getThumbUrl()
    {
        if (empty($this->thumbUrl)) {
            $conf = core_Packs::getConfig('thumb');
            $this->thumbUrl = sbf($conf->THUMB_IMG_DIR . '/' . $this->getThumbName(), '', $this->isAbsolute);
        }

        return $this->thumbUrl;
    }


    /**
     * Връща ключа за криптиране на отложение връзки
     */
    public static function getCryptKey()
    {
        $key = sha1(EF_SALT . self::KEY_SALT);
    }


    /** При пропуснато фоново генериране адресът създава картинката при поискване. */
    protected function getDeferredUrl($warmUp = false)
    {
        foreach (arr::make(self::$argumentList) as $i => $argName) {
            $state[$argName] = $this->{$argName};
        }

        if ($warmUp && $this->sourceType == 'fileman' && $this->expirationTime > 0
            && !Mode::is('text', 'xhtml') && !Mode::is('printing') && !Mode::is('pdf')) {
            $path = $state['thumbPath'];
            unset($state['thumbPath']);
            cls::get('thumb_M')->queueThumbnail($path, $state);
            $state['redirectToStatic'] = true;
        }

        $id = core_Crypt::encodeVar($state, thumb_Img::getCryptKey()) . '.' . $this->getThumbFormat();

        if ($this->isAbsolute) {
            $type = 'absolute';
        } else {
            $type = 'relative';
        }

        return toUrl(array('thumb_M', 'R', 't' => $id), $type);
    }


    /** Като при качване в галерията оставяме място за оригинала и работно копие. */
    public function canWarmUp()
    {
        if ($this->sourceType != 'fileman' || $this->getPreviewUrlOverride() !== null) {
            return false;
        }
        $path = fileman_Files::fetchByFh($this->source, 'path');
        if (!$path || !is_readable($path)) {
            return false;
        }
        $info = self::getImageInfo($path);
        if (empty($info[0]) || empty($info[1])) {
            return false;
        }
        $limit = core_Os::getBytesFromMemoryLimit();
        $pixels = max($info[0] * $info[1], $this->boxWidth * $this->boxHeight);

        return $limit <= 0 || $pixels * 8 + filesize($path) <= $limit - memory_get_usage(true);
    }


    /**
     * Позволява на файловата политика да замени публичното превю с контролиран адрес.
     *
     * @return string|null null запазва стандартното генериране и кеширане
     */
    public function getPreviewUrlOverride()
    {
        $url = null;
        if (cls::get('fileman_Files')->invoke('BeforeGetPreviewUrl',
            array(&$url, $this->source, $this->sourceType, $this->isAbsolute)) === false) {
            return $url;
        }

        return null;
    }


    /**
     * Връща урл към умаленото изображение
     *
     * @param string $mode Режим за генериране на URL: 'auto', 'deferred', 'forced', 'forceDeferred'
     *
     * $return string
     */
    public function getUrl($mode = 'auto')
    {
        $url = $this->getPreviewUrlOverride();
        if ($url !== null) {
            return $url;
        }

        if ($mode == 'forced') {
            // Предизвикваме взимането на път от конфигурацията
            unset($this->thumbPath);
        }

        $path = $this->getThumbPath();

        if ($mode == 'forceDeferred') {
            $url = $this->getDeferredUrl();

            return $url;
        }

        if (!file_exists($path) || (filemtime($path) + $this->expirationTime < time())) {
            if (($this->sourceType != 'gdRes') && ($mode == 'deferred' || ($mode == 'auto' && !Mode::is('text', 'xhtml')))) {
                return $this->getDeferredUrl(true);
            }
            $this->saveThumb();
        }

        if (!file_exists($path)) {
            $url = sbf('img/1x1.gif', '');
        } else {
            $url = $this->getThumbUrl();
        }

        return $url;
    }


    /**
     * създава и записва thumb изображението
     */
    protected function saveThumb()
    {
        // ToDo: Ако картинката е зададена като файл, размерите и съответстват на изходните, няма ротация и форматите са едни и същи,
        // можем да направим само копиране на файла, вместо да минаваме през GD

        if ($gdRes = $this->getGdRes()) {
            $path = $this->getThumbPath();

            $this->getSize();

            // Склаираме, само ако имаме пропорция, различна от 1 или ротираме
            $newGdRes = null;
            if ($this->ratio != 1 || $this->rotation || self::canUseWebP()) {
                if ($this->rotation) {
                    if ($this->rotation == 180) {
                        $newGdRes = self::scaleGdImg($gdRes, $this->scaledWidth, $this->scaledHeight, $this->getThumbFormat());
                    } else {
                        $newGdRes = self::scaleGdImg($gdRes, $this->scaledHeight, $this->scaledWidth, $this->getThumbFormat());
                    }
                    $white = imagecolorallocatealpha($newGdRes, 255, 255, 255, 127);

                    if (is_numeric($this->rotation)) {
                        $angle = $this->rotation;
                    } else {
                        $angle = $this->possibleRotation == 'left' ? 90 : 270;
                    }

                    $newGdRes = imagerotate($newGdRes, $angle, $white);
                } else {
                    $newGdRes = self::scaleGdImg($gdRes, $this->scaledWidth, $this->scaledHeight, $this->getThumbFormat());
                }
            } elseif ($this->sourceType == 'gdRes') {
                $newGdRes = $gdRes;
            }

            $type = $this->getThumbFormat();
            core_Os::forceDir(dirname($path));
            // Браузърът не трябва да види и кешира недовършен файл.
            $tmp = dirname($path) . '/thumb-' . bin2hex(random_bytes(12)) . '.tmp';
            try {
                if (!$newGdRes) {
                    $data = $this->getAsString();
                    $ok = $data && file_put_contents($tmp, $data) === strlen($data);
                } elseif ($type == 'webp') {
                    $ok = imagewebp($newGdRes, $tmp, $this->quality);
                } elseif ($type == 'jpg') {
                    $ok = imagejpeg($newGdRes, $tmp, $this->quality);
                } elseif ($type == 'gif') {
                    $ok = imagegif($newGdRes, $tmp);
                } else {
                    $pngQuality = round(abs(($this->quality - 100) / 11.111111));
                    $ok = imagepng($newGdRes, $tmp, $pngQuality);
                }

                if (!$ok || !is_file($tmp) || !filesize($tmp) || !rename($tmp, $path)) {
                    return;
                }
            } finally {
                if ($newGdRes) {
                    imagedestroy($newGdRes);
                }
                if (is_file($tmp)) {
                    unlink($tmp);
                }
            }

            if (!$type && $path) {
                $type = fileman_Files::getExt($path);
            }

            if (thumb_Setup::get('OPTIMIZATORS') && !empty($path) && $type) {
                $M = cls::get('thumb_M');
                $M->forOptimization[$path] = $type;
            }
        }
    }


    /**
     * Записва умалените изображения (1x и 2x) още сега, ако още ги няма.
     *
     * За HTML, който трябва да се кешира със статични адреси още при първия
     * показ. Фоновото генериране не може да промени вече записан HTML.
     */
    public function warmUp()
    {
        try {
            $this->getUrl('forced');

            if ($this->size2x) {
                $this->size2x->getUrl('forced');
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Загряването е оптимизация - провалът му не бива да чупи страницата
        }
    }


    /**
     * Връща умаленото изображение, като html <img> таг
     *
     * @param attr array Допълнителни атрибути за html тага
     *
     * @return string
     */
    public function createImg($attr = array())
    {
        setPartIfNot($attr, 'src', $this->getUrl());

        $this->getSize();
        setPartIfNot($attr, 'width', $attr['imgWidth'] ?? null, $this->scaledWidth ?? null);
        setPartIfNot($attr, 'height', $attr['imgHeight'] ?? null, $this->scaledHeight ?? null);

        if ((log_Browsers::isRetina() && $this->size2x) || (Mode::get('screenWidth') > 1024)) {
            // За случаите, когато имаме дисплей с по-висока плътност
            $url2x = $this->size2x->getUrl();
            $attr['srcset'] = "{$url2x} 1.2x";
        }

        setPartIfNot($attr, 'alt', $this->verbalName);

        unset($attr['isAbsolute']);

        $img = ht::createImg($attr);

        return $img;
    }


    /**
     * Мащабира входни размери на правоъгълник, така, че да се запази пропорцията и
     * всеки един от новите размери е по-малък или равен на зададените максимални
     *
     * @param int  $width       Широчина на изходното изображение
     * @param int  $height      Височина на изходното изображение
     * @param int  $boxWidth    Максимална широчина
     * @param int  $boxHeight   Максимална широчина
     * @param bool $mode        Увеличаване или намаляване?
     * @param bool $allowRotate Трябва ли да се ротира
     *
     * @return array ($newWidth, $newHeight, $ratio)
     */
    public static function scaleSize($width, $height, $boxWidth, $boxHeight, $mode = 'small-no-change', $allowRotate = false)
    {
        if ($width == 0 || $height == 0) {

            return array($boxWidth, $boxHeight, 1);
        }

        $wRatio = $boxWidth / $width;
        $hRatio = $boxHeight / $height;

        switch ($mode) {
            case 'small-fit':
                $ratio = min($wRatio, $hRatio);
                break;
            case 'small-no-change':
                $ratio = min($wRatio, $hRatio, 1);
                break;
            case 'large-fit':
                $ratio = max($wRatio, $hRatio);
                break;
            case 'large-no-change':
                $ratio = max($wRatio, $hRatio, 1);
                break;
            default:
                expect(false);
        }

        if ($allowRotate) {
            list($rW, $rH, $rR) = self::scaleSize($height, $width, $boxWidth, $boxHeight, $mode);
            expect($ratio);
            $rK = ($rR < 1) ? 1 / $rR : $rR;
            $nK = ($ratio < 1) ? 1 / $ratio : $ratio;

            if ($rK < $nK) {
                $ratio = $rR;
                $tempWidth = $width;
                $width = $height;
                $height = $tempWidth;
                $rotate = true;
            }
        }
        // Премахваме грешката на плаващата запетая преди ceil (383 / 1240 * 1240 > 383).
        $newHeight = ceil(round($ratio * $height, 9));
        $newWidth = ceil(round($ratio * $width, 9));

        return array($newWidth, $newHeight, $ratio ?? null, $rotate ?? null, $rK ?? null, $nK ?? null);
    }


    /**
     * Скалира изображение, към нова широчина и височина
     *
     * @param GD resource $im       Начално изображение
     * @param int         $dstWidth Нова широчина
     * @param int         $dstWidth Нова височина
     *
     * @return GD resource                 Резултатно изображение
     */
    public static function scaleGdImg($im, $dstWidth, $dstHeight, $format = null)
    {
        $width = imagesx($im);
        $height = imagesy($im);

        $newImg = imagecreatetruecolor($dstWidth, $dstHeight);

        // Само на gif и png изображенията запазваме прозрачността
        if ($format == 'gif' || $format == 'png' || $format == 'webp') {
            $transparentIndex = -1;

            if ($format == 'gif') {
                $transparentIndex = imagecolortransparent($im);
            }

            if ($transparentIndex >= 0) {
                imagepalettecopy($im, $newImg);
                imagefill($newImg, 0, 0, $transparentIndex);
                imagecolortransparent($newImg, $transparentIndex);
                imagetruecolortopalette($newImg, true, 256);
            } else {

                // За случаите, когато не може да се определи $transparentIndex при някои png файлове

                imagecolortransparent($newImg, imagecolorallocatealpha($newImg, 0, 0, 0, 127));
                imagealphablending($newImg, false);
                imagesavealpha($newImg, true);
            }
        }

        imagecopyresampled($newImg, $im, 0, 0, 0, 0, $dstWidth, $dstHeight, $width, $height);

        return $newImg;
    }


    /**
     * Връща скалиран GD
     */
    public function getScaledGdRes()
    {
        $this->getSize();
        $imageGd = $this->getGdRes();
        $newImage = $this->scaleGdImg($imageGd, $this->scaledWidth, $this->scaledHeight, $this->getThumbFormat());

        return $newImage;
    }


    /**
     * Проверява дали от файла може да се генерира thumbnail
     *
     * @param fileHnd $fh - Манипулатор на файла
     */
    public static function isAllowedForThumb($fh)
    {
        // Вземаме записа за файла
        $fRec = fileman_Files::fetchByFh($fh);

        // Вземаме името на файла
        $fileName = $fRec->name;

        // Вземаме разширението на файла
        $ext = mb_strtolower(fileman_Files::getExt($fileName));

        // Вземаме масива с допустимите разширения за генериране на thumbnail
        $imgArr = self::$allowedExtArr;

        // Ако е в масива
        if (!empty($imgArr[$ext])) {

            return true;
        }
    }

    /**
     * Дали всички картинки кожем да ги заменим с webp фирмат
     */
    public static function canUseWebP()
    {
        // Проверката е обратна - по подразбиране webp, освен ако браузърът не е
        // от малкото, които не го поддържат.
        //
        // Accept хедърът не върши работа за целта: Firefox праща image/webp
        // само в заявките за картинки, но не и в тази за самия документ. Заради
        // това форматът на thumb-а зависеше от браузъра, кешът се раздвояваше
        // на webp и jpg, а при Firefox всяка картинка излизаше с отложен
        // /thumb_M/R/?t=... адрес вместо със статичен път.
        //
        // Писмата, бюлетините и PDF-ите минават през xhtml режим и остават на
        // стария формат - там webp не е сигурен.
        if (thumb_Setup::get('WEBP') == 'yes' && function_exists('imagewebp')) {
            if (!Mode::is('text', 'xhtml') && !self::isWebPUnsupported()) {

                return true;
            }
        }
    }


    /**
     * Браузърът от текущата заявка ли е от онези, които не разбират webp?
     *
     * Поддръжката тръгва с Chrome 32, Firefox 65, Edge 18 и Safari 14, тоест
     * извън обхват остават само IE11 и iOS 13 и по-стари. Затова списъкът е на
     * изключенията, а не на поддържащите.
     *
     * Непознат или празен User-Agent се смята за поддържащ - иначе всеки бот
     * или warmer би напълнил кеша с jpg вариант.
     *
     * @return bool
     */
    protected static function isWebPUnsupported()
    {
        $ua = log_Browsers::getUserAgent();

        if ($ua === '') {

            return false;
        }

        // IE11 и по-стари
        if (stripos($ua, 'Trident/') !== false || stripos($ua, 'MSIE ') !== false) {

            return true;
        }

        // iOS/iPadOS преди 14 - "CPU iPhone OS 13_5" или "CPU OS 13_5"
        if (preg_match('/(?:iPhone |CPU )OS (\d+)/i', $ua, $m) && $m[1] < 14) {

            return true;
        }

        // Safari преди 14. Chrome, Edge и Opera също носят "Safari" в UA-то,
        // затова първо ги изключваме.
        if (stripos($ua, 'Safari/') !== false
            && stripos($ua, 'Chrome/') === false
            && stripos($ua, 'Chromium/') === false
            && stripos($ua, 'Edg/') === false
            && preg_match('/Version\/(\d+)/i', $ua, $m) && $m[1] < 14) {

            return true;
        }

        return false;
    }
}
