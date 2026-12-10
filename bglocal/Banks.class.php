<?php 

/**
 * Клас 'drdata_Banks - Банки'
 *
 *
 * @category  bgerp
 * @package   bglocal
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class bglocal_Banks extends core_Manager
{
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'plg_Created, plg_RowTools2, bglocal_Wrapper';
    
    
    /**
     * Полета, които ще се показват в листов изглед
     */
    public $listFields = 'name, bic, address';
    
    
    /**
     * Заглавие
     */
    public $title = 'Банки';
    
    
    /**
     * Кой има право да чете?
     */
    public $canRead = 'admin, common';
    
    
    /**
     * Кой има право да променя?
     */
    public $canEdit = 'admin, common';
    
    
    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'admin, common';
    
    
    /**
     * Кой може да го изтрие?
     */
    public $canDelete = 'admin, common';
    
    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('name', 'varchar(255)', 'caption=Име, mandatory');
        $this->FLD('bic', 'varchar(8)', 'caption=BIC/SWIFT, mandatory');
        $this->FLD('address', 'varchar(255)', 'caption=Адрес');
        
        $this->setDbUnique('bic');
    }
    
    
    /**
     * Подреждаме банките по азбучен ред
     */
    public static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->query->orderBy('#name');
    }
    
    
    /**
     * Записи за инициализиране на таблицата
     *
     * @param core_Mvc $mvc
     * @param stdClass $res
     */
    public static function on_AfterSetupMvc($mvc, &$res)
    {
        $file = 'bglocal/data/Banks.csv';
        $fields = array(0 => 'name', 1 => 'bic', 2 => 'address');
        $cntObj = csv_Lib::importOnceFromZero($mvc, $file, $fields);
        $res .= $cntObj->html;
    }
    
    
    /**
     * Връща името на банката по зададен IBAN
     *
     * @param string $iban
     *
     * @return string|null
     */
    public static function getBankName($iban)
    {
        $rec = static::fetchByIban($iban);

        return $rec->name ?? null;
    }


    /**
     * Връща BIC-а на банката по зададен IBAN
     *
     * @param string $iban
     *
     * @return string|null
     */
    public static function getBankBic($iban)
    {
        $rec = static::fetchByIban($iban);

        return $rec->bic ?? null;
    }


    /**
     * Връща адреса на банката по зададен IBAN
     *
     * @param string $iban
     *
     * @return string|null
     */
    public static function getBankAddress($iban)
    {
        $rec = static::fetchByIban($iban);

        return !empty($rec->address) ? $rec->address : null;
    }


    /**
     * Банката по кода в IBAN-а
     *
     * @param string $iban
     *
     * @return stdClass|null
     */
    protected static function fetchByIban($iban)
    {
        if (preg_match('/^#/', $iban ?? '')) {

            return null;
        }
        $parts = iban_Type::getParts($iban);
        if (empty($parts['bank'])) {

            return null;
        }
        $rec = static::fetch(array("#bic LIKE '%[#1#]%'", $parts['bank']));

        return $rec ? $rec : null;
    }
}
