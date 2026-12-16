<?php


/**
 * Детайли на изгледите
 *
 *
 * @category  bgerp
 * @package   floor
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class floor_ViewDetails extends core_Detail {


    /**
     * Име на поле от модела, външен ключ към мастър записа
     */
    public $masterKey = 'viewId';


   /**
     * Необходими плъгини
     */
    public $loadList = 'plg_Created, plg_RowTools2, plg_State2, plg_Rejected, floor_Wrapper, plg_SaveAndNew, plg_StructureAndOrder';
    
    
    /**
     * Заглавие
     */
    public $title = 'Планове в изглед';
    

    /**
     * Заглавие в единичния изглед
     */
    public $singleTitle = 'План в изглед';
    

    /**
     * Права за писане
     */
    public $canWrite = 'floor,admin,ceo';
    
    
    /**
     * Права за запис
     */
    public $canRead = 'floor,admin,ceo';
    
    
    /**
     * Кой може да го изтрие?
     */
    public $canDelete = 'floor,admin,ceo';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'floor,admin,ceo';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'floor,admin,ceo';
    
      
    /**
     * Икона за единичния изглед
     */
    public $singleIcon = 'img/16/wooden-box.png';
    
      
    /**
     * Полета, които ще се показват в листов изглед
     */
    // public $listFields = 'order,name,state';
    
    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('viewId', 'key(mvc=floor_Views,select=name)', 'caption=Изглед, mandatory,column=none');
        $this->FLD('planId', 'key(mvc=floor_Plans,select=name)', 'caption=План, mandatory');
        $this->setDbUnique('viewId, planId');
    }


    /**
     * Само декораторите с обзор променят таблицата в сингъла на изгледа.
     */
    protected static function on_AfterPrepareDetail($mvc, $res, $data)
    {
        $viewId = (int) ($data->masterId ?? 0);
        if (!$viewId || empty($data->rows) || !haveRole('admin,floor') || Mode::isReadOnly()) {
            return;
        }

        $planIds = array();
        foreach ($data->recs ?? array() as $id => $rec) {
            $planId = (int) ($rec->planId ?? 0);
            if ($planId > 0 && ($rec->state ?? null) == 'active' && (int) ($rec->viewId ?? 0) === $viewId) {
                $planIds[$id] = $planId;
            }
        }
        if (!$planIds) {
            return;
        }

        list($overview, $summaries) = self::getOverview($planIds);
        if (!$overview) {
            return;
        }

        unset($data->listFields['createdOn'], $data->listFields['createdBy']);
        arr::insert($data->listFields, 'planId', array('connection' => 'Връзка||Online', 'signals' => 'Сигнали и наблюдения||Signals and observations'), true);
        $all = array();
        $missing = 0;
        foreach ($data->rows as $id => $row) {
            $planId = $planIds[$id] ?? null;
            if (!$planId) {
                continue;
            }
            $url = array('floor_Views', 'View', $viewId, 'planId' => $planId);
            $created = trim(strip_tags(($row->createdOn ?? '') . ' ' . ($row->createdBy ?? '')));
            $row->planId = ht::createLink($row->planId ?? '', $url, false, array('target' => '_blank',
                'class' => 'floor-plan', 'title' => 'Създаване||Created|* ' . $created));
            $rooms = $overview[$planId] ?? array();
            if (!$rooms) {
                $missing++;
                $row->connection = '-';
                $row->signals = "<span class='floor-no-data'>" . tr('Няма показания||No readings') . '</span>';
                continue;
            }

            $all += $rooms;
            $online = count(array_filter(array_column($rooms, 'online')));
            $color = $online < count($rooms) ? 'floor-error' : '';
            $row->connection = "<span class='floor-count {$color}'>{$online} / " . count($rooms) . '</span>';
            $row->signals = self::renderSignals($rooms, $url);
        }
        $data->overviewTotal = count($all);
        $data->overviewOnline = count(array_filter(array_column($all, 'online')));
        $data->overviewMissing = $missing;
        $data->overviewSummaries = $summaries;
    }


    /**
     * Декораторът на обекта има предимство пред този на плана, както във floor_Plans.
     */
    private static function getOverview($planIds)
    {
        $query = floor_Objects::getQuery();
        $query->EXT('planDecorator', 'floor_Plans', 'externalName=decorator,externalKey=planId');
        $query->in('planId', $planIds);
        $query->where("#state = 'active'");
        $query->show('planId,name,sysName,decorator,planDecorator');
        $query->orderBy('name');

        $names = $plans = $overview = $summaries = array();
        while ($rec = $query->fetch()) {
            $decorator = (int) (!empty($rec->decorator) ? $rec->decorator : ($rec->planDecorator ?? 0));
            $objectId = (int) ($rec->id ?? 0);
            if ($decorator && $objectId) {
                $names[$decorator][$objectId] = !empty($rec->sysName) ? $rec->sysName : ($rec->name ?? '');
                $plans[$objectId] = (int) ($rec->planId ?? 0);
            }
        }

        foreach ($names as $classId => $objects) {
            if (!cls::load($classId, true)) {
                continue;
            }
            $decorator = cls::get($classId);
            if (!method_exists($decorator, 'getViewOverview')) {
                continue;
            }
            $statuses = $decorator->getViewOverview($objects);
            // Общите показания на декоратора са за целия изглед, независимо от броя планове.
            if ($statuses && method_exists($decorator, 'getViewSummary')) {
                $summaries[] = $decorator->getViewSummary();
            }
            foreach ($objects as $objectId => $name) {
                $planId = $plans[$objectId];
                $overview[$planId] ??= array();
                $room = $statuses[$objectId] ?? null;
                if (!empty($room['deviceId'])) {
                    // При няколко обекта на един контролер броим само първия.
                    $key = $classId . ':' . $room['deviceId'];
                    $overview[$planId][$key] ??= array('id' => $objectId, 'name' => $name) + $room;
                }
            }
        }

        return array($overview, $summaries);
    }


    /**
     * Стаите с еднакъв сигнал и подробности споделят един ред.
     */
    private static function renderSignals($rooms, $url)
    {
        $groups = array();
        foreach ($rooms as $room) {
            if (empty($room['signals'])) {
                continue;
            }
            $link = ht::createLink(type_Varchar::escape($room['name']), $url + array('#' => $room['id']), false,
                array('target' => '_blank', 'class' => 'floor-room', 'title' => 'Покажи стаята на плана||Show room on plan'));
            foreach ($room['signals'] as $type => $signal) {
                $groups[$type] ??= array('total' => 0, 'lines' => array()) + $signal;
                $groups[$type]['total'] += $signal['count'];
                $groups[$type]['lines'][$signal['text']][] = $link;
            }
        }
        if (!$groups) {
            return "<span class='floor-ok'>" . tr('Без сигнали||No alerts') . '</span>';
        }

        uasort($groups, function ($a, $b) {
            return $a['order'] <=> $b['order'];
        });
        $tags = $lines = '';
        foreach ($groups as $group) {
            $icon = ht::createImg(array('path' => $group['icon'], 'width' => 15, 'height' => 15, 'alt' => ''));
            $level = ht::escapeAttr($group['level']);
            $tags .= "<span class='floor-{$level}'>{$icon} {$group['caption']} <b>{$group['total']}</b></span>";
            foreach ($group['lines'] as $text => $links) {
                $lines .= "<div class='floor-signal floor-{$level}'><div>" . implode(' ', $links) . '</div><div>'
                    . nl2br(type_Varchar::escape($text)) . '</div></div>';
            }
        }

        return "<details class='floor-signals' name='floor-overview'><summary>{$tags}</summary>{$lines}</details>";
    }


    protected static function on_AfterRenderListSummary($mvc, &$tpl, $data)
    {
        if (!isset($data->overviewTotal)) {
            return;
        }
        $tpl = new ET("<div class='floor-overview-total'>[#label#] <b>[#online#] / [#total#]</b> · [#noData#] <b>[#missing#]</b></div>");
        $tpl->replace(tr('Връзка през последния час||Online in the last hour'), 'label');
        $tpl->replace($data->overviewOnline ?? 0, 'online');
        $tpl->replace($data->overviewTotal ?? 0, 'total');
        $tpl->replace(tr('Планове без показания||Plans without readings'), 'noData');
        $tpl->replace($data->overviewMissing ?? 0, 'missing');
        $tpl->push('floor/css/viewDetails.css', 'CSS');
        foreach ($data->overviewSummaries ?? array() as $summary) {
            $tpl->append($summary);
        }
    }


    /**
     * Необходим метод за подреждането
     */
    public static function getSaoItems($rec)
    {
        $res = array();
        $viewId = $rec->viewId ?? null;
        if (!$viewId) {
            return $res;
        }

        $query = self::getQuery();
        $query->where(array("#viewId = '[#1#]'", $viewId));
        while ($rec = $query->fetch()) {
            $res[$rec->id] = $rec;
        }

        return $res;
    }
}
