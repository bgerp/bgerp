<?php


/**
 * Видовете файлове в Библиотеката: позволените формати, дали имат срок и дали са официални.
 * Нов вид е запис, а не нов модел
 *
 * @category  bgerp
 * @package   library
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class library_Kinds extends core_Manager
{
    public $title = 'Видове файлове||File types';
    public $singleTitle = 'Вид файл||File type';
    public $loadList = 'plg_Created,plg_Modified,plg_State2,plg_RowTools2,library_Wrapper';
    public $canList = 'libraryMaster,ceo,admin';
    public $canAdd = 'libraryMaster,ceo,admin';
    public $canEdit = 'libraryMaster,ceo,admin';

    // И записите от инсталирането
    public $canEditsysdata = 'libraryMaster,ceo,admin';
    public $canChangestate = 'libraryMaster,ceo,admin';
    public $canDelete = 'no_one';
    public $listFields = 'name,exts,official,hasExpiry,state';

    /** Началните видове: код => име, формати, официален, със срок */
    const DEFAULTS = array(
        'image' => array('Снимка или картинка', 'jpg,jpeg,png,webp,avif,gif,heic,tif,tiff,svg', 'no', 'no'),
        'video' => array('Видео', 'mp4,mov,webm,avi,mkv,m4v', 'no', 'no'),
        'logo' => array('Лого', 'svg,pdf,ai,eps,cdr,png,jpg,jpeg,webp', 'yes', 'no'),
        'letterhead' => array('Бланка', 'docx,dotx', 'yes', 'no'),
        'certificate' => array('Сертификат', 'pdf,jpg,jpeg,png', 'yes', 'yes'),
        'declaration' => array('Декларация', 'pdf,docx', 'yes', 'yes'),
        'brochure' => array('Каталог или брошура', 'pdf,pptx,indd,jpg,jpeg,png', 'no', 'no'),
        'template' => array('Образец', '', 'no', 'no'),
        'other' => array('Друго', '', 'no', 'no'),
    );


    public function description()
    {
        $this->FLD('name', 'varchar(64)', 'caption=Име,mandatory');
        $this->FLD('sysId', 'varchar(32)', 'caption=Код,input=none');
        $this->FLD('exts', 'varchar(255)', 'caption=Формати,hint=Разширения със запетая. Празно - всички');
        $this->FLD('official', 'enum(no=Не,yes=Да)', 'caption=Официален,notNull,value=no,maxRadio=2,hint=Файл с постоянен код от този вид се сменя само от отговорник на Библиотеката');
        $this->FLD('hasExpiry', 'enum(no=Не,yes=Да)', 'caption=Със срок,notNull,value=no,maxRadio=2');
        $this->setDbUnique('name');
        $this->setDbUnique('sysId');
    }


    public static function on_BeforeSave($mvc, &$id, $rec, &$fields = null, $mode = null)
    {
        if (!empty($rec->id) || !empty($rec->sysId)) return;
        $code = trim(substr(preg_replace('/[^a-z0-9]+/', '-', strtolower(str::utf2ascii($rec->name ?? ''))), 0, 28), '-') ?: 'kind';
        for ($i = 1, $rec->sysId = $code; self::fetch(array("#sysId = '[#1#]'", $rec->sysId)); $rec->sysId = $code . '-' . $i) ++$i;
    }


    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if ($form->isSubmitted()) $form->rec->exts = implode(',', self::getExts($form->rec));
    }


    public static function getExts($rec)
    {
        return array_values(array_unique(array_filter(preg_split('/[\s,.;]+/', strtolower($rec->exts ?? '')), 'strlen')));
    }


    public static function byCode($code)
    {
        return self::fetch(array("#sysId = '[#1#]' AND #state = 'active'", $code));
    }


    /** Видът по разширението, когато не е избран */
    public static function guess($ext)
    {
        foreach (array('image', 'video') as $code) {
            $rec = self::byCode($code);
            if ($rec && in_array(strtolower($ext), self::getExts($rec), true)) return $rec;
        }

        return self::byCode('other');
    }


    public static function getActive()
    {
        $query = self::getQuery();
        $query->where("#state = 'active'");
        $query->orderBy('id', 'ASC');
        $res = array();
        while ($rec = $query->fetch()) $res[$rec->id] = $rec->name;

        return $res;
    }


    public function loadSetupData()
    {
        $count = 0;
        foreach (self::DEFAULTS as $code => list($name, $exts, $official, $hasExpiry)) {
            // Променените от колегите видове остават
            if (self::fetch(array("#sysId = '[#1#]' OR #name = '[#2#]'", $code, $name))) continue;
            $rec = (object) array('sysId' => $code, 'name' => $name, 'exts' => $exts, 'official' => $official, 'hasExpiry' => $hasExpiry, 'state' => 'active');
            if (self::save($rec)) ++$count;
        }

        return $count ? "<li class='green'>Създадени видове файлове: {$count}</li>" : '';
    }
}
