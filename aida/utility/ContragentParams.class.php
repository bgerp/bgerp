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


    /**
     * Добавя параметър към контрагент или сменя стойността му
     *
     * @param array $params folderHandle, paramId или paramName, value
     *
     * @return array
     */
    public static function set($params)
    {
        $contragent = self::resolve($params['folderHandle'] ?? null);
        if (isset($contragent['error'])) {
            return aida_utility_ProductParams::refuse($contragent['error']['reason'], $contragent['error']['message']);
        }
        $classId = $contragent['classId'];
        $cId = $contragent['id'];

        $value = $params['value'] ?? null;
        if (!is_string($value) || trim($value) === '') {
            return aida_utility_ProductParams::refuse('invalid_value', 'value must be a non-empty string; for a choice pass its name as shown in the form.');
        }
        $value = trim($value);

        $pRec = self::resolveParam($params);
        if (isset($pRec['error'])) {
            return $pRec;
        }
        $pRec = $pRec['rec'];

        $paramId = (int) ($pRec->id ?? 0);
        $paramName = aida_utility_Text::plain(tr($pRec->name ?? ''));
        $lock = 'aida_contragentparam_' . md5($classId . '|' . $cId . '|' . $paramId);
        if (!core_Locks::obtain($lock, 60, 2, 1)) {
            return aida_utility_ProductParams::refuse('busy', 'This parameter is being changed. Read ' . aida_Commands::name('contragents.getParams') . ' before retrying.');
        }
        try {
            // Четенето и изборът add/edit са под същото заключване като записа.
            $existing = cond_ConditionsToCustomers::fetch(array('#cClass = [#1#] AND #cId = [#2#] AND #conditionId = [#3#]', $classId, $cId, $paramId), '*', false);
            $previousValue = $existing->value ?? null;
            $rec = $existing ?: (object) array('cClass' => $classId, 'cId' => $cId, 'conditionId' => $paramId);
            $action = $existing ? 'edit' : 'add';
            if (!cond_ConditionsToCustomers::haveRightFor($action, $rec)) {
                $roles = cond_ConditionsToCustomers::getRequiredRoles($action, $rec);

                return aida_utility_ProductParams::refuse('no_rights', "You do not have rights to {$action} the parameter '{$paramName}' of {$contragent['folderHandle']}." . ($roles && $roles !== 'no_one' ? " Required roles: {$roles}." : ' It is not allowed for this contragent or parameter.'));
            }

            $Type = cond_Parameters::getTypeInstance($paramId, $classId, $cId, $previousValue);
            if (!is_object($Type)) {
                return aida_utility_ProductParams::refuse('unsupported', 'The type of this parameter cannot be loaded.');
            }
            $value = aida_utility_ProductParams::normalizeProse($pRec, $Type, $value, $previousValue);
            $parsed = aida_utility_ProductParams::parseValue($Type, $value);
            if (isset($parsed['error'])) {
                return $parsed;
            }
            $newValue = $parsed['value'];

            $receipt = array('folderHandle' => $contragent['folderHandle'], 'paramId' => $paramId, 'name' => $paramName);
            if ($existing && (string) $previousValue === (string) $newValue) {
                return array('success' => true, 'changed' => false, 'value' => $newValue) + $receipt;
            }

            try {
                $rec->value = $newValue;
                cond_ConditionsToCustomers::save($rec);
                log_Data::flush();
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);

                return array('success' => false, 'outcomeUnknown' => true, 'error' => 'The write failed; read ' . aida_Commands::name('contragents.getParams') . ' before any retry.') + $receipt;
            }

            return array('success' => true, 'changed' => true, 'created' => !$existing, 'value' => $newValue, 'previousValue' => $previousValue) + $receipt;
        } finally {
            core_Locks::release($lock);
        }
    }


    /**
     * Параметърът по paramId или по име/sysId
     */
    protected static function resolveParam($params)
    {
        if (!empty($params['paramId'])) {
            $rec = cond_Parameters::fetch((int) $params['paramId']);
        } elseif (!empty($params['paramName']) && is_string($params['paramName'])) {
            $name = trim($params['paramName']);
            $query = cond_Parameters::getQuery();
            $query->where(array("(#name = '[#1#]' OR #sysId = '[#1#]') AND #state != 'rejected'", $name));
            $found = $query->fetchAll();
            if (count($found) > 1) {
                $list = array();
                foreach ($found as $f) {
                    $list[] = $f->id . ' ' . (!empty($f->group) ? "{$f->group} » " : '') . $f->name . ' (' . $f->sysId . ')';
                }

                return aida_utility_ProductParams::refuse('ambiguous_param', 'Several parameters match; pass paramId: ' . implode('; ', $list));
            }
            $rec = $found ? reset($found) : null;
        } else {
            return aida_utility_ProductParams::refuse('invalid_param', 'Pass paramId or paramName.');
        }
        if (!is_object($rec) || $rec->state === 'rejected') {
            return aida_utility_ProductParams::refuse('unknown_param', 'No such parameter. Use ' . aida_Commands::name('contragents.getParams') . ' to see the parameter names.');
        }

        return array('rec' => $rec);
    }
}
