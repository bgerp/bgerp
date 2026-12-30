<?php


/**
 * Документи за приключване на митнически декларации за внос
 *
 *
 * @category  bgerp
 * @package   purchase
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class purchase_ClosedCustomsDeclarations extends deals_ClosedDeals
{
    /**
     * Заглавие
     */
    public $title = 'Документи за приключване на митнически декларации за внос';


    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Приключване на митническа декларация за внос';


    /**
     * Абревиатура
     */
    public $abbr = 'Ccd';


    /**
     * Поддържани интерфейси
     */
    public $interfaces = 'doc_DocumentIntf, acc_TransactionSourceIntf=purchase_transaction_CloseCustomsDeclaration';


    /**
     * Плъгини за зареждане
     */
    public $loadList = 'purchase_Wrapper, acc_plg_Contable, plg_RowTools2, plg_Sorting, doc_DocumentPlg, doc_plg_HidePrices, plg_Search';


    /**
     * Клас на приключваните сделки
     */
    public $dealClass = 'purchase_CustomsDeclarations';


    /**
     * Кой има право да чете?
     */
    public $canRead = 'ceo,acc,purchase';


    /**
     * Кой има право да променя?
     */
    public $canEdit = 'ceo,acc,purchase';


    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'ceo,acc,purchase';


    /**
     * Кой може да контира документите?
     */
    public $canConto = 'ceo,acc,purchase';


    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ceo,acc,purchase';


    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'ceo,acc,purchase';


    /**
     * Групиране на документите
     */
    public $newBtnGroup = '4.4|Логистика';


    /**
     * Полета свързани с цени
     */
    public $priceFields = 'costAmount, incomeAmount';


    /**
     * Списък с роли на потребители, при действията на които с дадения документ
     * абонираните потребители не се нотифицират
     */
    public $muteNotificationsBy = 'system';


    /**
     * Кои са сметките за извънредни приходи и разходи
     */
    protected $incomeAndCostAccounts = array('debit' => '6913', 'credit' => '7913');


    /**
     * Имплементиране на интерфейсен метод
     *
     * @see deals_ClosedDeals::getDocumentRow()
     */
    public function getDocumentRow_($id)
    {
        $row = parent::getDocumentRow_($id);
        $row->title = "Приключване на митническа декларация #{$row->saleId}";
        $row->recTitle = $row->title;

        return $row;
    }


    /**
     * След преобразуване на записа в четим за хора вид
     */
    public static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        $row->DOC_NAME = tr('МИТНИЧЕСКА ДЕКЛАРАЦИЯ');
    }


    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие
     */
    public static function on_AfterGetRequiredRoles($mvc, &$res, $action, $rec = null, $userId = null)
    {
        if ($res == 'no_one' || !isset($rec) || !in_array($action, array('add', 'conto', 'restore'))) {

            return;
        }

        // При салдо над допустимото се искат по-големи права, както при покупките
        $origin = $mvc->getOrigin($rec);
        if ($origin && $origin->isInstanceOf($mvc->dealClass)) {
            $originRec = $origin->fetch();

            // Прехвърлената към посредник се приключва от покупката, а дължимото не се отписва
            if (!empty($originRec->agentPurchaseId)) {
                $res = 'no_one';
            } elseif ($originRec->state == 'active' && !purchase_ClosedDeals::isPurchaseDiffAllowed($originRec)) {
                $res = 'ceo,purchaseMaster';
            }
        }
    }


    /**
     * Може да се добавя само в нишка, породена от митническа декларация за внос
     */
    public static function canAddToThread($threadId)
    {
        if (!parent::canAddToThread($threadId)) {

            return false;
        }
        $firstDoc = doc_Threads::getFirstDocument($threadId);

        return $firstDoc->isInstanceOf('purchase_CustomsDeclarations') && !$firstDoc->fetchField('agentPurchaseId');
    }
}
