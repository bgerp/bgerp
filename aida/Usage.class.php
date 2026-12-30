<?php


/**
 * Клиентски разход по дни и последна месечна снимка от всеки свързан сървър.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_Usage extends core_Mvc
{
    /** Навигация при самостоятелна инсталация на клиента. */
    public $loadList = 'ai_Wrapper';

    /** Оставяме обвивката да избере таба по текущия контролер. */
    public $currentTab = false;


    /** Кешът не се наследява при подмяна на връзката или на инсталацията зад нея. */
    private static function cacheKey($server, $suffix)
    {
        return 'aidaUsage' . md5(implode('|', array($server->id, $server->address, $server->installationRef,
            $server->envFingerprint, $server->token, $suffix)));
    }


    /** Приемаме само крайни неотрицателни числа от протокола. */
    private static function amounts($row, $fields)
    {
        if (!is_array($row)) return null;
        $result = array();
        foreach ($fields as $field) {
            $value = $row[$field] ?? null;
            if ((!is_float($value) && !is_int($value)) || !is_finite($value) || $value < 0) return null;
            $result[$field] = $value;
        }

        return $result;
    }


    /** При невалиден отговор остава предишната снимка с действителния ѝ час. */
    public static function remember($server, $usage)
    {
        if (!is_array($usage) || !is_array($usage['users'] ?? null) || !self::validTime($usage['asOf'] ?? null)) return;
        $summary = self::amounts($usage, array('used', 'reserved', 'available'));
        if (!$summary) return;
        $summary['asOf'] = $usage['asOf'];
        $summary['users'] = array();
        foreach ($usage['users'] as $id => $row) {
            $amounts = self::amounts($row, array('used', 'reserved'));
            if (!is_int($id) || $id <= 0 || !$amounts) return;
            $summary['users'][$id] = $amounts;
        }
        core_Permanent::set(self::cacheKey($server, 'month'), $summary, 7 * 1440);
    }


    /** Само собственото потребление на посетителя и отделно фирмените числа за aiMaster. */
    public static function portalData()
    {
        $result = array();
        $userId = core_Users::getCurrent();
        if ($userId <= 0 || !haveRole('ai') || !core_Packs::isInstalled('aida') || cls::load('ai_Setup', true)) return $result;
        foreach (aida_Servers::usageServers() as $server) {
            $data = core_Permanent::get(self::cacheKey($server, 'month'));
            if (!is_array($data)) continue;
            $row = array('server' => $server->name, 'asOf' => $data['asOf'],
                'personal' => $data['users'][$userId] ?? array('used' => 0, 'reserved' => 0));
            if (haveRole('aiMaster')) $row['company'] = array_intersect_key($data, array('used' => 1, 'reserved' => 1, 'available' => 1));
            $result[] = $row;
        }

        return $result;
    }


    /** Проверява формата на датата без автоматично прехвърляне в следващия месец. */
    private static function validDate($value)
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }


    /** Момент на справката по часовника на сървъра. */
    private static function validTime($value)
    {
        return is_string($value) && preg_match('/^(.{10}) (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D', $value, $parts)
            && self::validDate($parts[1]);
    }


    /** До една година включително високосна, с включен последен ден. */
    public static function validPeriod($from, $to)
    {
        return self::validDate($from) && self::validDate($to) && $from <= $to && $to < '9999-12-31'
            && dt::daysBetween($to, $from) < 366;
    }


    /** Фирмен отчет само за собствената инсталация, по една връзка наведнъж. */
    public function act_Default()
    {
        requireRole('admin,aiMaster');
        expect(core_Packs::isInstalled('aida') && !cls::load('ai_Setup', true), '403 Недостъпен ресурс');
        $servers = aida_Servers::usageServers();
        if (!$servers) return $this->renderWrapping(new ET(tr('Няма свързан сървър на Аида')));
        $form = cls::get('core_Form');
        $form->FLD('serverId', 'int', 'caption=Сървър,mandatory');
        $form->setOptions('serverId', array_column($servers, 'name', 'id'));
        $form->setDefault('serverId', key($servers));

        return $this->renderWrapping(self::report($form, function ($rec) use ($servers, $form) {
            $server = $servers[$rec->serverId ?? 0] ?? null;
            if (!$server) return null;
            $key = self::cacheKey($server, $rec->from . '/' . $rec->to);
            $last = core_Cache::get('aidaUsageReport', $key);
            if (!$form->isSubmitted()) return $last;
            $res = aida_Servers::call('usage.report', array('from' => $rec->from, 'to' => $rec->to), $server->id, 8);
            if (isset($res['error'])) return self::unavailable(!empty($res['error']['retryable']) ? $last : null);
            $report = $res['result'] ?? null;
            if (!self::validTime($report['asOf'] ?? null) || !is_array($report['days'] ?? null)) return self::unavailable($last);
            $days = array();
            foreach ($report['days'] as $day => $row) {
                $values = self::amounts($row, array('used', 'reserved', 'uncertain'));
                if (!self::validDate($day) || $day < $rec->from || $day > $rec->to || !$values) return self::unavailable($last);
                $days[$day] = $values;
            }
            $data = array('days' => $days, 'asOf' => $report['asOf']);
            core_Cache::set('aidaUsageReport', $key, $data, 1440);

            return $data;
        }));
    }


    /** Недостъпен отчет не означава нулев разход. */
    private static function unavailable($last)
    {
        return array('unavailable' => true) + (is_array($last) ? $last : array());
    }


    /** Еднаква справка по дата на заявката за оператора и за клиента. */
    public static function report($form, $load)
    {
        $form->title = 'Потребление на Аида по дни';
        $form->method = 'GET';
        $form->view = 'horizontal';
        $form->FLD('from', 'date', 'caption=От,mandatory');
        $form->FLD('to', 'date', 'caption=До,mandatory');
        $form->setDefault('from', substr(dt::today(), 0, 7) . '-01');
        $form->setDefault('to', dt::today());
        $form->toolbar->addSbBtn('Покажи', 'show', 'ef_icon=img/16/report.png');
        $form->input(array_keys($form->fields), 'silent');
        if (!$form->gotErrors() && !self::validPeriod($form->rec->from ?? null, $form->rec->to ?? null)) {
            $form->setError('from,to', 'Изберете валиден период до 366 дни');
        }
        $tpl = $form->renderHtml();
        if ($form->gotErrors()) return $tpl;
        $data = $load($form->rec);
        if (!empty($data['unavailable'])) $tpl->append('<p class="warning">' . tr('Неуспешно обновяване на отчета') . '</p>');
        if (!isset($data['days'])) return $tpl;
        $tpl->append('<p>' . str::mbUcfirst(tr('данни към')) . ' ' . dt::mysql2verbal($data['asOf'], 'd.m.Y H:i') . '</p>');
        $rows = $data['days'];
        $total = array('used' => 0, 'reserved' => 0, 'uncertain' => 0);
        foreach ($rows as $row) {
            foreach ($total as $field => $sum) $total[$field] += $row[$field];
        }
        $rows['total'] = $total;
        $money = core_Type::getByName('double(smartRound,maxDecimals=6)');
        foreach ($rows as $day => $row) {
            $line = (object) array('day' => $day === 'total' ? tr('Общо') : dt::mysql2verbal($day, 'd.m.Y'));
            foreach ($row as $field => $value) $line->{$field} = $money->toVerbal($value);
            $rows[$day] = $line;
        }
        $table = cls::get('core_TableView');
        $tpl->append($table->get($rows, 'day=Дата,used=Начислено EUR,reserved=Резервирано EUR,uncertain=От резерва за уточняване EUR'));

        return $tpl;
    }
}
