<?php 

/**
 * Хармонизирана система за описание и кодиране на стоките
 *
 *
 * @category  bgerp
 * @package   drdata
 *
 * @author    Gabriela Petrova <gpetrova@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class drdata_HScode extends core_Master
{
    /**
     * Заглавие
     */
    public $title = 'Комбинирана митническа номенклатура';
    
    
    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'HS';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_RowTools2, plg_Printing,plg_Search,plg_SaveAndNew,acc_WrapperSettings';
    
    
    /**
     *  Полета по които ще се търси
     */
    public $searchFields = 'title,cnCode,headingName,chapterName,sectionName';
    
    
    /**
     * Кой има право да чете?
     */
    public $canRead = 'ceo,admin,accMaster';
    
    
    /**
     * Кой може да пише?
     */
    public $canWrite = 'ceo,admin,accMaster';
   
    
    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'ceo,admin,accMaster';


    /**
     * За конвертиране на съществуващи MySQL таблици от предишни версии
     */
    public $oldClassName = 'saft_HScode';
    
    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('sectionId', 'varchar(4)', 'caption=Раздел->код');
        $this->FLD('sectionName', 'text', 'caption=Раздел->име');
        $this->FLD('chapterId', 'varchar(10)', 'caption=Глава->код');
        $this->FLD('chapterName', 'text', 'caption=Глава->име');
        $this->FLD('headingId', 'varchar(4)', 'caption=Подглава->код');
        $this->FLD('headingName', 'text', 'caption=Подглава->име');
        $this->FLD('level', 'int(4)', 'caption=Степен->Степен на подробност на съответния код на продукта');
        $this->FLD('cnCode', 'varchar(8)', 'caption=Стока->Код по КН');
        $this->FLD('title', 'text', 'caption=Стока->Описание на стоката');
       
        
        $this->titleField = 'cnCode';
        
        $this->setDbUnique('cnCode');

    }
    

    
    /**
     * Изпълнява се след подготовката на формата за филтриране
     */
    protected static function on_AfterPrepareListFilter($mvc, $data)
    {
        $form = $data->listFilter;
        $form->view = 'horizontal';
        $form->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        $form->showFields = 'search';
        
        $form->input();
        
    }


    /**
     * Извиква се след SetUp-а на таблицата за модела
     */
    public function loadSetupData()
    {
        $file = 'drdata/data/HScode.csv';
        $fields = array(0 => 'sectionId', 1 => 'sectionName', 2 =>'chapterId', 3 => 'chapterName',
                        4 => 'headingId', 5 => 'headingName',6 => 'level',7 => 'cnCode',8 => 'title');
        $cntObj = csv_Lib::largeImportOnce($this, $file, $fields);

        $res = '';
        $res .= $cntObj->html;
        
        return $res;
    }

    
    /**
     * Подготовка на опции за key2
     */
    public static function getSelectArr($params, $limit = null, $q = '', $onlyIds = null, $includeHiddens = false)
    {
        $options = array();
        
        $query = self::getQuery();
        $query->orderBy('cnCode', 'ASC');
        
        // филтриране
        
        if (is_array($onlyIds)) {
            if (!countR($onlyIds)) {
                return array();
            }
            
            $ids = implode(',', $onlyIds);
            expect(preg_match("/^[0-9\,]+$/", $ids), $ids, $onlyIds);
            
            $query->where("#id IN ({$ids})");
            
        } elseif (ctype_digit("{$onlyIds}")) {
            
            $query->where("#id = {$onlyIds}");
        }
        $isValidation = !empty($onlyIds);
        
        // търсене
        
        $xpr = "CONCAT(' ', #title, ' ', #cnCode)";
        $query->XPR('searchFieldXpr', 'text', $xpr);
        $query->XPR('searchFieldXprLower', 'text', "LOWER({$xpr})");
        
        if ($q) {
            
            $strict = false;
            if ($q[0] == '"') {
                $strict = true;
            }
            
            $q = trim(preg_replace("/[^a-z0-9\p{L}]+/ui", ' ', $q) ?? $q);
            $q = mb_strtolower($q);
            
            if ($strict) {
                $qArr = array(str_replace(' ', '.*', $q));
            } else {
                $qArr = explode(' ', $q);
            }
            
            $pBegin = type_Key2::getRegexPatterForSQLBegin();
            
            foreach ($qArr as $w) {
                if (!$w) continue;
                
                $query->where(array(
                    "#searchFieldXprLower REGEXP '(" . $pBegin . "){1}[#1#]'",
                    $w
                ));
            }
        }
        
        // limit само при нормален dropdown без search и без validation
        if ($limit && !$q && !$onlyIds) {
            $query->limit($limit);
        }
        
        $query->show('id, sectionName, chapterName, headingName, cnCode, title, searchFieldXpr');
        
        // показване
        
        $lastSection = '';
        $lastHeading = '';
        
        while ($rec = $query->fetch()) {
            
            if (strlen($rec->cnCode) != 8) continue;
            
            $sectionLabel = $rec->sectionName . ' / ' . $rec->chapterName;
            
            if (!$isValidation) {
                /* ===== SECTION ===== */
                
                if ($sectionLabel !== $lastSection) {
                    
                    $lastSection = $sectionLabel;
                    $lastHeading = '';
                    
                    $options['sec_' . md5($sectionLabel)] = (object) array(
                        'group' => true,
                        'title' => $sectionLabel
                    );
                }
                
                /* ===== HEADING ===== */
                
                if ($rec->headingName !== $lastHeading) {
                    
                    $lastHeading = $rec->headingName;
                    
                    $options['head_' . md5($sectionLabel . $lastHeading)] = (object) array(
                        'group' => true,
                        'title' => '— ' . $lastHeading
                    );
                }
            }
            
            /* ===== SELECTABLE ITEM ===== */
            
            $options[$rec->id] = $rec->cnCode . $rec->title;
        }
   
        return $options;
    }
         
    
    /**
     * Връща HS кода, който най-точно съвпада с подадения префикс:
     * - кодът трябва да започва с $input
     * - избира се този с най-малко допълнителни цифри
     * - при равни дължини: най-близкият числово до $input, паднат с нули до дължината на кода
     *
     * @param string $input Подаден стринг/префикс (може да съдържа и други символи)
     * @param array  $codes Масив от HS кодове (стрингове)
     * @return string|null  Намереният код (почистен като оригиналния е trim-нат) или null ако няма съвпадение
     */
    public static function findBestHsCode(string $input, array $codes = array(), int $minLen = 8)
    {
        // Нормализираме входа до цифри
        $needle = preg_replace('/\D+/', '', $input);
        if ($needle === '') return null;

        // Ако не са подадени - зареждаме всички кодове
        if (empty($codes)) {
            $hsQuery = self::getQuery();
            $hsQuery->show('id,cnCode');
            while ($hsRec = $hsQuery->fetch()) {
                $codes[$hsRec->id] = $hsRec->cnCode;
            }
        }

        // Нормализираме кодовете и правим индекс: normCode => оригинален код
        $map = array();
        foreach ($codes as $code) {
            $orig = trim((string)$code);
            $norm = preg_replace('/\D+/', '', $orig);
            if ($norm === '') continue;

            // Ако има дубликати след нормализация - пазим първия
            if (!isset($map[$norm])) {
                $map[$norm] = $orig;
            }
        }

        $len = strlen($needle);

        // Ако входът е >= 8 цифри: режем отдясно и търсим ТОЧНО съвпадение
        if ($len >= $minLen) {
            for ($tryLen = $len; $tryLen >= $minLen; $tryLen--) {
                $candidate = substr($needle, 0, $tryLen);
                if (isset($map[$candidate])) {
                    return $map[$candidate];
                }
            }

            return null;
        }

        // Ако входът е < 8 цифри: няма как да "режем до 8".
        // По избор: връщаме най-късия код, който започва с входа (практично за частично въведени кодове).
        $bestOrig = null;
        $bestExtra = null;
        $bestNorm = null;

        foreach ($map as $norm => $orig) {
            if (strpos($norm, $needle) !== 0) continue;

            $extra = strlen($norm) - $len; // колко цифри добавя кодът след входа
            if ($bestOrig === null || $extra < $bestExtra || ($extra === $bestExtra && strcmp($norm, $bestNorm) < 0)) {
                $bestOrig = $orig;
                $bestExtra = $extra;
                $bestNorm = $norm;
            }
        }

        return $bestOrig;
    }
    
    /**
     * Поддръжка на стари инсталации, при които
     * номенклатурата все още е в bglocal
     */
    protected static function on_BeforeSetupMVC($mvc, &$html)
    {
        $saftTable = EF_DB_TABLE_PREFIX
        . str::phpToMysqlName('saft_HScode');
        
        $bgTable = EF_DB_TABLE_PREFIX
        . str::phpToMysqlName('bglocal_HScode');
        
        if (!$mvc->db->tableExists($mvc->dbTableName)
            && !$mvc->db->tableExists($saftTable)
            && $mvc->db->tableExists($bgTable)) {
                
                $mvc->oldClassName = 'bglocal_HScode';
            }
    }
}
