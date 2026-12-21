<?php


/**
 * Инициатори на изходящите оферти - партньорите, които са ги поискали
 *
 * Отделен модел, за да не се добавя колона в голямата таблица на офертите.
 * При продажба от офертата се пренася в нейния инициатор (initiatorId).
 *
 *
 * @category  bgerp
 * @package   sales
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class sales_QuotationRequesters extends core_Manager
{
    /**
     * Заглавие
     */
    public $title = 'Инициатори на оферти';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'sales_Wrapper';


    /**
     * Кой има право да променя?
     */
    public $canEdit = 'no_one';


    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'no_one';


    /**
     * Кой може да го разглежда?
     */
    public $canList = 'debug';


    /**
     * Кой може да го изтрие?
     */
    public $canDelete = 'no_one';


    /**
     * Описание на модела (таблицата)
     */
    public function description()
    {
        $this->FLD('quotationId', 'key(mvc=sales_Quotations)', 'mandatory,caption=Оферта');
        $this->FLD('userId', 'key(mvc=core_Users,select=nick)', 'mandatory,caption=Инициатор');

        $this->setDbUnique('quotationId');
    }


    /**
     * Записва инициатора на офертата
     *
     * @param int $quotationId
     * @param int $userId
     */
    public static function add($quotationId, $userId)
    {
        $rec = (object) array('quotationId' => $quotationId, 'userId' => $userId);
        $exId = self::fetchField(array("#quotationId = '[#1#]'", $quotationId), 'id');
        if ($exId) {
            $rec->id = $exId;
        }

        self::save($rec);
    }


    /**
     * Инициаторът на офертата
     *
     * @param int|null $quotationId
     *
     * @return int|null
     */
    public static function getUserId($quotationId)
    {
        if (empty($quotationId)) {

            return;
        }

        $userId = self::fetchField(array("#quotationId = '[#1#]'", $quotationId), 'userId');

        return $userId ? $userId : null;
    }
}
