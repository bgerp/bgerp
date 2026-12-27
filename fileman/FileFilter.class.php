<?php


/**
 * Филтри за тип и размер в „Файлове“ и „Последни“.
 */
class fileman_FileFilter
{
    /**
     * Групи разширения за филтъра по тип
     */
    protected static $typeGroups = array(
        'Картинки' => 'jpg,jpeg,png,gif,webp,bmp,tif,tiff,heic,svg,ico',
        'Документи' => 'pdf,doc,docx,odt,rtf,txt',
        'Таблици' => 'xls,xlsx,xlsm,ods,csv',
        'Презентации' => 'ppt,pptx,odp,pps,ppsx',
        'Дизайн и чертежи' => 'ai,eps,cdr,psd,indd,ps,dwg,dxf,evd,cf2,ard,dae',
        'Архиви' => 'zip,rar,7z,tar,gz,tgz',
        'Видео и аудио' => 'mp4,mov,avi,mkv,webm,wmv,mp3,wav,ogg,m4a',
        'Имейли' => 'eml,msg',
    );


    /**
     * Граници в MB за филтъра по размер: от (включително), до
     */
    protected static $sizeRanges = array(
        'small' => array(null, 1),
        'medium' => array(1, 10),
        'large' => array(10, 100),
        'huge' => array(100, null),
    );


    public static function addFields($form, $recent = false)
    {
        // В журнала fileSize е реално поле на записа.
        $size = $recent ? 'sizeRange' : 'fileSize';
        $form->FNC($size, 'enum(,small=до 1 MB,medium=1 - 10 MB,large=10 - 100 MB,huge=над 100 MB)', 'caption=Размер,input,silent,autoFilter,placeholder=Размер');

        $typeArr = array('' => '');
        foreach (array_keys(self::$typeGroups) as $group) {
            $group = tr($group);
            $typeArr[$group] = $group;
        }
        foreach (array('pdf', 'docx', 'xlsx', 'jpg', 'png', 'ai', 'eps', 'cdr', 'zip') as $ext) {
            $typeArr[$ext] = $ext;
        }
        $form->FNC('fileType', 'varchar(64)', 'caption=Тип,input,silent,autoFilter,placeholder=Тип');
        $form->setSuggestions('fileType', $typeArr);
    }


    /**
     * Разширенията от филтъра по тип: име на група или разширения, разделени със запетая или интервал
     *
     * @param string $type
     *
     * @return array|null - null, ако не се филтрира
     */
    public static function getExtensions($type)
    {
        $type = mb_strtolower(trim($type));
        if ($type === '') {

            return null;
        }

        foreach (self::$typeGroups as $group => $extensions) {
            if ($type == mb_strtolower($group) || $type == mb_strtolower(tr($group))) {

                return explode(',', $extensions);
            }
        }

        // Същите знаци като във fileman_Files::getExt()
        preg_match_all('/[a-z0-9_$]+/', $type, $matches);

        return $matches[0];
    }


    /**
     * В „Последни“ разпознаваме отделни условия като .pdf и >1,5 MB.
     * Пазим фразите в кавички и имената с точки за обичайното текстово търсене.
     */
    public static function applyRecent($query, $filter)
    {
        $extensions = self::getExtensions($filter->fileType ?? '');
        $suffixes = array();
        $pattern = '/"[^"]*"(*SKIP)(*F)|(?<!\S)(?:\*?\.([a-z0-9_$]{1,10})|'
            . '(>=|<=|>|<|=)\s*(\d{1,12}(?:[.,]\d+)?)\s*([kmgt]i?b|[кмгт]б|b|б)?)(?!\S)/iu';
        $search = preg_replace_callback($pattern, function ($m) use ($query, &$suffixes) {
            if ($m[1] !== '') {
                $suffixes[] = mb_strtolower($m[1]);
            } else {
                $number = str_replace(',', '.', $m[3]);
                $unit = str_ireplace('ib', 'B', $m[4] ?? 'B');
                $bytes = (float) $number == 0 ? 0 : cls::get('fileman_FileSize')->fromVerbal($number . $unit);
                if (!is_int($bytes) || $bytes < 0) return $m[0];
                $query->where("#fileSize {$m[2]} {$bytes}");
            }

            return '';
        }, $filter->search ?? '');

        if ($suffixes) {
            $extensions = isset($extensions) ? array_intersect($extensions, $suffixes) : $suffixes;
        }
        self::apply($query, $extensions, $filter->sizeRange ?? null);

        return trim($search);
    }


    /**
     * В „Последни“ името и размерът са налични без допълнителни връзки.
     */
    public static function apply($query, $extArr, $size)
    {
        $recent = $query->mvc instanceof fileman_Log;
        if (isset($extArr)) {
            if (!$extArr) {
                $query->where('1 = 0');

                return;
            }

            $nameField = 'name';
            if (!($query->mvc instanceof fileman_Files)) {
                $nameField = 'fileName';
                if (!$recent) {
                    $query->EXT($nameField, 'fileman_Files', 'externalName=name,externalKey=fileHnd,externalFieldName=fileHnd');
                }
            }
            if ($recent) $query->where("#fileName LIKE '%.%'");
            $list = implode("','", array_map(array($query->mvc->db, 'escape'), $extArr));
            $query->where("LOWER(SUBSTRING_INDEX(#{$nameField}, '.', -1)) IN ('{$list}')");
        }

        if (isset(self::$sizeRanges[$size])) {
            list($from, $to) = self::$sizeRanges[$size];
            $sizeField = $recent ? 'fileSize' : 'dataLen';
            if (!$recent) {
                $query->EXT('dataLen', 'fileman_Data', 'externalName=fileLen,externalKey=dataId');
            }
            if (isset($from)) {
                $query->where("#{$sizeField} >= " . $from * 1048576);
            }
            if (isset($to)) {
                $query->where("#{$sizeField} < " . $to * 1048576);
            }
        }
    }
}
