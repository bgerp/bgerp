<?php


/**
 * Търговските условия на фирма или лице (cond_ConditionsToCustomers) с правата на текущия потребител.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ContragentParams
{
    /**
     * Параметрите на контрагента, наследените от държавата му и тези, които могат да му се добавят
     *
     * @param string $folderHandle
     *
     * @return array
     */
    public static function get($folderHandle)
    {
        $contragent = self::resolve($folderHandle);
        if (isset($contragent['error'])) {
            return $contragent;
        }
        $classId = $contragent['classId'];
        $cId = $contragent['id'];

        $query = cond_ConditionsToCustomers::getQuery();
        $query->where(array('#cClass = [#1#] AND #cId = [#2#]', $classId, $cId));
        $rows = $used = array();
        while ($rec = $query->fetch()) {
            $pRec = cond_Parameters::fetch($rec->conditionId);
            if (!is_object($pRec)) {
                continue;
            }
            $used[$rec->conditionId] = $rec->conditionId;
            $rows[] = self::describe($pRec) + array(
                'suffix' => $pRec->suffix ?: null,
                'value' => $rec->value,
                'valueText' => self::valueText($pRec, $classId, $cId, $rec->value),
                'canEdit' => (bool) cond_ConditionsToCustomers::haveRightFor('edit', $rec),
            );
        }

        $addable = array();
        if (cond_ConditionsToCustomers::haveRightFor('add', (object) array('cClass' => $classId, 'cId' => $cId))) {
            $where = countR($used) ? '#id NOT IN (' . implode(',', $used) . ')' : '';
            foreach (cond_Parameters::makeArray4Select(null, $where) as $paramId => $title) {
                if (!is_scalar($title) || $paramId === '' || $paramId === null) {
                    continue;
                }
                $pRec = cond_Parameters::fetch($paramId);
                if (is_object($pRec)) {
                    $addable[] = self::describe($pRec);
                }
            }
        }

        return array(
            'folderHandle' => $contragent['folderHandle'],
            'contragent' => $contragent['title'],
            'params' => $rows,
            'inherited' => self::inherited($contragent, $used),
            'canAdd' => count($addable) > 0,
            'addable' => $addable,
        );
    }


    /**
     * Фирмата или лицето по хендъла на папката му, достъпни за изпълняващия потребител
     */
    public static function resolve($folderHandle)
    {
        $target = aida_utility_Handles::getFolderCover($folderHandle);
        if (isset($target->error)) {
            return aida_Commands::error(($target->reason ?? null) === 'no_rights' ? 'forbidden' : 'not_found', $target->error, array('reason' => $target->reason ?? 'missing_folder'));
        }
        if (!cls::haveInterface('crm_ContragentAccRegIntf', $target->mvc)) {
            return aida_Commands::error('invalid_params', 'folderHandle must be the folder of a company or a person (#F...).', array('reason' => 'not_a_contragent'));
        }

        return array(
            'id' => (int) $target->rec->id,
            'mvc' => $target->mvc,
            'classId' => (int) $target->mvc->getClassId(),
            'folderId' => (int) ($target->folderRec->id ?? 0),
            'folderHandle' => $target->handle,
            'title' => aida_utility_Text::plain($target->mvc->getTitleById($target->rec->id, false)),
        );
    }


    /**
     * Стойностите по подразбиране за държавата на контрагента (или за всички държави) за параметрите,
     * които той няма; тези за държавата заместват общите, както в единичния му изглед
     */
    protected static function inherited($contragent, $used)
    {
        $cData = $contragent['mvc']->getContragentData($contragent['id']);
        $countryId = $cData->countryId ?? null;

        $query = cond_Countries::getQuery();
        $query->where(array("#country = '[#1#]' OR #country IS NULL", $countryId));
        if (countR($used)) {
            $query->notIn('conditionId', array_keys($used));
        }
        $query->orderBy('createdBy', 'ASC');
        $byCountry = $global = array();
        while ($rec = $query->fetch()) {
            if (empty($rec->country)) {
                $global[$rec->conditionId] = $rec;
            } else {
                $byCountry[$rec->conditionId] = $rec;
            }
        }

        $res = array();
        foreach (array_keys($byCountry + $global) as $conditionId) {
            $rec = $byCountry[$conditionId] ?? $global[$conditionId];
            $pRec = cond_Parameters::fetch($conditionId);
            if (!is_object($pRec)) {
                continue;
            }
            $res[] = self::describe($pRec) + array(
                'valueText' => self::valueText($pRec, $contragent['classId'], $contragent['id'], $rec->value),
                'source' => isset($byCountry[$conditionId]) ? 'country' : 'all countries',
            );
        }

        return $res;
    }


    /**
     * Параметърът така, че да се различава от другите със същото име (напр. условие на доставка
     * за продажба и за покупка): id, sysId, група, име и тип
     */
    protected static function describe($pRec)
    {
        return array(
            'paramId' => (int) $pRec->id,
            'sysId' => $pRec->sysId ?: null,
            'group' => !empty($pRec->group) ? aida_utility_Text::plain(tr($pRec->group)) : null,
            'name' => aida_utility_Text::plain(tr($pRec->name)),
            'type' => !empty($pRec->driverClass) ? core_Classes::getName($pRec->driverClass) : null,
        );
    }


    /**
     * Стойността като в реда на търговските условия: четим текст с наставката на параметъра
     */
    protected static function valueText($pRec, $classId, $cId, $value)
    {
        $text = aida_utility_Text::plain(cond_Parameters::toVerbal($pRec, $classId, $cId, $value));
        if (!empty($pRec->suffix)) {
            $text .= ' ' . aida_utility_Text::plain(tr($pRec->suffix));
        }

        return $text;
    }
}
