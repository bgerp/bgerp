<?php


/**
 * Durable receipts for retry-safe imports into sales and purchase contracts.
 *
 * @package ai
 * @license GPL 3
 */
class ai_DealDetailImports extends core_Manager
{
    public $title = 'AI импорти на редове с артикули';
    public $singleTitle = 'Импортиран ред';
    public $loadList = 'plg_Created, ai_Wrapper, plg_Sorting';
    public $canList = 'debug';
    public $canRead = 'debug';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'no_one';
    public $listFields = 'id,containerId,rowKey,state,detailType,detailId,createdOn,createdBy';


    public function description()
    {
        $this->FLD('containerId', 'key(mvc=doc_Containers)', 'caption=Документ,mandatory');
        $this->FLD('rowKey', 'varchar(128)', 'caption=Ред от източника,mandatory');
        $this->FLD('rowKeyHash', 'varchar(64)', 'caption=Ключ,column=none,mandatory');
        $this->FLD('paramsHash', 'varchar(64)', 'caption=Отпечатък,column=none');
        $this->FLD('detailType', 'varchar(64)', 'caption=Детайл');
        $this->FLD('detailId', 'int', 'caption=Ид на ред');
        $this->FLD('state', 'enum(pending=Записва се,saved=Записан,not_saved=Незаписан,uncertain=За проверка)', 'caption=Състояние');
        $this->FLD('result', 'blob(serialize,compress)', 'caption=Резултат,column=none');
        $this->setDbUnique('containerId,rowKeyHash');
    }
}
