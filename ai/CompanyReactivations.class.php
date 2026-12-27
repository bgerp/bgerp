<?php


/**
 * Проверки на фирми за подновяване на отношенията
 *
 * Фонов регистър за Аида: кога и с какъв резултат подагентът е проучил фирма, за да не
 * се проверява отново скоро. Хората питат Аида; списъкът е само за дебъг.
 *
 * @category  bgerp
 * @package   ai
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_CompanyReactivations extends core_Manager
{
    const MAX_SUMMARY_LEN = 2000;

    public $title = 'Проверки за реактивация';
    public $singleTitle = 'Проверка за реактивация';
    public $loadList = 'plg_Created, plg_Sorting, plg_RowTools2, ai_Wrapper';
    public $canList = 'debug';
    public $canRead = 'debug';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'debug';
    public $listFields = 'id=№,companyId,verdict,priority,summary,sessionId,createdOn,createdBy';


    public function description()
    {
        $this->FLD('companyId', 'key(mvc=crm_Companies,select=name)', 'caption=Фирма,mandatory');
        $this->FLD('verdict', 'enum(recommended=Препоръчана,notRecommended=Не си заслужава,conflict=Конфликт,inactive=Неактивна,unclear=Неустановено)', 'caption=Резултат,mandatory');
        $this->FLD('priority', 'enum(high=Висок,medium=Среден,low=Нисък)', 'caption=Приоритет,allowEmpty');
        $this->FLD('summary', 'text', 'caption=Резюме');
        $this->FLD('sessionId', ai_DialogEngine::getKeyType('session'), 'caption=Сесия,input=none');
        $this->setDbIndex('companyId');
        $this->setDbIndex('sessionId');
    }


    /**
     * Записва резултата от проверка; повторен запис от същата сесия я обновява
     *
     * @return int|null
     */
    public static function record($companyId, $verdict, $priority, $summary)
    {
        $sessionId = ai_DialogEngine::getCurrentSession()['id'] ?? 0;
        $rec = $sessionId ? self::fetch(array('#companyId = [#1#] AND #sessionId = [#2#]', $companyId, $sessionId)) : null;
        $rec = $rec ?: (object) array('companyId' => $companyId, 'sessionId' => $sessionId ?: null);
        $rec->verdict = $verdict;
        $rec->priority = $priority ?: null;
        $rec->summary = $summary;

        return self::save($rec);
    }


    /**
     * Последната проверка на фирмите, по ID на фирма
     *
     * @param array $companyIds
     *
     * @return array companyId => {createdOn, verdict, priority, summary}
     */
    public static function getLastChecks($companyIds)
    {
        $res = array();
        if (!$companyIds) {

            return $res;
        }
        $query = self::getQuery();
        $query->in('companyId', $companyIds);
        $query->orderBy('createdOn', 'DESC');
        $query->show('companyId,createdOn,verdict,priority,summary');
        while ($rec = $query->fetch()) {
            if (!isset($res[$rec->companyId])) {
                $res[$rec->companyId] = $rec;
            }
        }

        return $res;
    }


    /**
     * Най-новите проверки отгоре и филтър по резултат
     */
    protected static function on_AfterPrepareListFilter($mvc, &$data)
    {
        $data->listFilter->showFields = 'verdict';
        $data->listFilter->view = 'horizontal';
        $data->listFilter->setFieldType('verdict', 'enum(,recommended=Препоръчана,notRecommended=Не си заслужава,conflict=Конфликт,inactive=Неактивна,unclear=Неустановено)');
        $data->listFilter->setField('verdict', 'mandatory=,autoFilter');
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon=img/16/funnel.png');
        $data->listFilter->input();

        $verdict = $data->listFilter->rec->verdict ?? null;
        if (!empty($verdict)) {
            $data->query->where(array("#verdict = '[#1#]'", $verdict));
        }
        $data->query->orderBy('createdOn', 'DESC');
    }


    /**
     * Фирмата се показва като връзка към визитката, ако потребителят има достъп
     */
    protected static function on_AfterRecToVerbal($mvc, &$row, $rec)
    {
        $companyId = $rec->companyId ?? null;
        if ($companyId && crm_Companies::haveRightFor('single', $companyId)) {
            $row->companyId = ht::createLink(crm_Companies::getVerbal($companyId, 'name'), array('crm_Companies', 'single', $companyId));
        }
    }
}
