<?php


/**
 * Интерфейс за документи, чието активиране може да изисква одобрение
 *
 *
 * @category  bgerp
 * @package   doc
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @title     Документи с одобрение
 * @see       doc_ApprovalRules
 */
class doc_ApprovalIntf
{
    /**
     * Инстанция на класа имплементиращ интерфейса
     */
    public $class;


    /**
     * Какво се сравнява с прага на правилата за одобрение
     *
     * @return stdClass|null - обект с caption (напр. "Себестойност") и unit (напр. "BGN"); null ако документът още не поддържа правила
     */
    public function getApprovalMeasure()
    {
        return $this->class->getApprovalMeasure();
    }


    /**
     * Стойността на документа, която се сравнява с прага на правилото
     *
     * @param int|stdClass $rec - ид или запис на документа
     *
     * @return float|false|null - стойност; false ако не може да се определи (иска се одобрение); null ако няма ограничение
     */
    public function getApprovalValue($rec)
    {
        return $this->class->getApprovalValue($rec);
    }


    /**
     * Какво още ще се изпълни при одобрението (напр. избраните бързи действия)
     *
     * @param int|stdClass $rec - ид или запис на документа
     *
     * @return string|null
     */
    public function getApprovalNote($rec)
    {
        return $this->class->getApprovalNote($rec);
    }
}
