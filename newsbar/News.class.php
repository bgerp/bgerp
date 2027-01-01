<?php 

/**
 * Лента с топ новини
 *
 *
 * @category  bgerp
 * @package   newsbar
 *
 * @author    Gabriela Petrova <gpetrova@experta.bg> и Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class newsbar_News extends core_Master
{
    /**
     * Заглавие
     */
    public $title = 'Новини';
    
    
    /**
     * Заглавие в единствено число
     */
    public $singleTitle = 'Новина';
    
    
    /**
     * Разглеждане на листов изглед
     */
    public $canSingle = 'cms, newsbar, admin, ceo';
    
    
    /**
     * Плъгини за зареждане
     */
    public $loadList = 'newsbar_Wrapper, plg_Created, plg_State2, plg_RowTools2, newsbar_Plugin';
    
    
    /**
     * Полета за листовия изглед
     */
    public $listFields = 'news=Новина,position=Позиция,moving,newStartTime,newEndTime,domainId,color,transparency,state';
    
    
    /**
     * Поле за инструментите на реда
     */
    public $rowToolsField = '✍';
    
    
    /**
     * Кой има право да чете?
     */
    public $canRead = 'cms, newsbar, admin, ceo';
    
    
    /**
     * Кой може да пише?
     */
    public $canWrite = 'cms, newsbar, admin, ceo';
    
    
    /**
     * Единичният изглед е в карта
     */
    public $singleLayoutStr = "\n<div class='singleView'>[#SingleToolbar#]<div class='folder-cover cms-cover [#STATE_CLASS#] {{class}}'><div class='inner-folder'>" .
            "<div class='block_title [#STATE_CLASS#] special-title'>[#SingleTitle#]</div>" .
            "\n<div class='groupList'><table class='listTable' style='border:none;width:100%;'>{{fieldsHtml}}\n</table></div>\n" .
            '<!--ET_BEGIN DETAILS-->[#DETAILS#]<!--ET_END DETAILS--></div></div></div>';


    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('news', 'richtext(rows=2,bucket=Notes)', 'caption=Новина->Текст');
        $this->FLD('newsHtml', 'html(rows=2,tinyEditor=no,balance)', 'caption=Новина->HTML');
        $this->FLD('moving', 'enum(yes=Да, no=Не)', 'caption=Новина->Движение,notNull,mandatory');
        $this->FLD('startTime', 'datetime(format=smartTime)', 'caption=Показване на новината->Начало, mandatory');
        $this->FLD('endTime', 'datetime(defaultTime=23:59:59,format=smartTime)', 'caption=Показване на новината->Край,mandatory');
        $this->FLD('repeat', 'enum(no=Няма,weekly=Ежеседмично,monthly=Ежемесечно,monthlyEnd=Ежемесечно спрямо края на месеца,yearly=Ежегодно,yearlyEaster=Ежегодно спрямо Великден)', 'caption=Показване на новината->Повторение');
        $this->FLD('newStartTime', 'datetime(format=smartTime)', 'caption=Показване на новината->Начало, input=hidden,silent,column=none');
        $this->FLD('newEndTime', 'datetime(defaultTime=23:59:59,format=smartTime)', 'caption=Показване на новината->Край,input=hidden,silent,column=none');
        
        $this->FLD('domainId', 'key(mvc=cms_Domains, select=titleExt)', 'caption=Показване в->Домейн,notNull,defValue=bg,mandatory,autoFilter, removeAndRefreshForm=menu|eshopProducts|position, silent');
        $this->FLD('position', 'enum(topPage=В началото,bottomHeader=Над менюто,topContent=Преди съдържанието, bottomContent=След съдържанието, topNav=Над навигацията, bottomNav=Под навигацията, beforeFooter=Преди футър, afterFooter=След футър)', 'caption=Показване в->Позиция, notNull, mandatory');
        $this->FLD('menu', 'keylist(mvc=cms_Content,select=menu)', 'caption=Филтриране при показване->Меню');
        $this->FLD('articles', 'keylist(mvc=cms_Articles,select=title)', 'caption=Филтриране при показване->Статии');
        $this->FLD('eshopGroups', 'keylist(mvc=eshop_Groups,select=name)', 'caption=Филтриране при показване->Продуктови групи');
        $this->FLD('eshopProducts', 'keylist(mvc=eshop_Products,select=name)', 'caption=Филтриране при показване->Продукти');
        
        $this->FLD('textColor', 'color_Type', 'caption=Оформление->Текст,unit=rgb');
        $this->FLD('color', 'color_Type', 'caption=Оформление->Фон,unit=rgb');
        $this->FLD('transparency', 'percent(min=0,max=1,decimals=0)', 'caption=Оформление->Непрозрачност');
        $this->FLD('border', 'color_Type', 'caption=Оформление->Бордер,unit=rgb');
        $this->FLD('padding', 'int', 'caption=Оформление->Падинг');
    }
    
    
    /**
     * Изпълнява се след подготовката на формата за филтриране
     *
     * @param newsbar_News $mvc
     * @param stdClass     $data
     */
    public function on_AfterPrepareListFilter($mvc, $data)
    {
        $data->listFilter->addAttr('domainId', array('refreshForm' => 'refreshForm'));
        
        $data->listFilter->fields['domainId']->type->params['allowEmpty'] = 'allowEmpty';
        
        $data->listFilter->fields['domainId']->caption = 'Домейн';
        $data->listFilter->setField('domainId', 'placeholderType=all');
        
        $data->listFilter->title = 'Търсене';
        $data->listFilter->view = 'horizontal';
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        
        $data->listFilter->showFields = 'domainId';
        
        $data->listFilter->input($data->listFilter->showFields);
        
        $rec = $data->listFilter->rec;
        
        if (!empty($rec->domainId)) {
            $data->query->where(array("#domainId = '[#1#]'", $rec->domainId));
        }
        
        $data->query->orderBy('#createdOn', 'DESC');
    }
    
    
    /**
     * Създаване на лентата за новини
     */
    public static function getTopNews()
    {
        $news = static::getAllNews();
        
        return reset($news);
    }
    
    
    /**
     * Създаване на лентата за новини
     *
     * @return array
     */
    public static function getAllNews()
    {
        static $resArr = null;
        
        if (!isset($resArr)) {
            // Правим заявка към базата
            $query = static::getQuery();
            
            $nowTime = dt::now();
            
            $domainId = cms_Domains::getPublicDomain('id');
            $query->where("#state = 'active'");
            $query->where(array("#startTime <= '[#1#]' AND (#endTime >= '[#1#]' OR #repeat != 'no')", $nowTime));
            $query->where(array("#domainId = '[#1#]'", $domainId));
            
            $query->XPR('order', 'double', 'RAND()');
            $query->orderBy('order');
            
            $resArr = array();
            while ($rec = $query->fetch()) {
                list($start, $end) = self::getPeriod($rec, $nowTime);
                if ($start <= $nowTime && $end >= $nowTime) {
                    $resArr[$rec->id] = $rec;
                }
            }
        }
        
        return $resArr;
    }
    
    
    /**
     * Превръщане на цвят от 16-тичен към RGB
     */
    public static function hex2rgb($hex)
    {
        $hex = str_replace('#', '', $hex);
        
        if (strlen($hex) == 3) {
            $r = hexdec(substr($hex, 0, 1).substr($hex, 0, 1));
            $g = hexdec(substr($hex, 1, 1).substr($hex, 1, 1));
            $b = hexdec(substr($hex, 2, 1).substr($hex, 2, 1));
        } else {
            $r = hexdec(substr($hex, 0, 2));
            $g = hexdec(substr($hex, 2, 2));
            $b = hexdec(substr($hex, 4, 2));
        }
        $rgb = array($r, $g, $b);
        
        return $rgb;
    }
    
    
    /**
     * Пренасочва URL за връщане след запис към лист изгледа
     */
    public function on_AfterPrepareRetUrl($mvc, $res, $data)
    {
        // Ако е субмитната формата
        if (!empty($data->form) && $data->form->isSubmitted()) {
            
            // Променяма да сочи към list'a
            $data->retUrl = toUrl(array($mvc, 'list'));
        }
    }
    
    
    /**
     * Извиква се след въвеждането на данните от Request във формата ($form->rec)
     */
    public static function on_AfterInputEditForm($mvc, &$form)
    {
        if ($form->isSubmitted()) {
            if (empty($form->rec->startTime)) {
                
                // Сетваме грешката
                $form->setError('startTime', 'Непопълнено начално време за видимост на новината');
            }
            
            if (empty($form->rec->endTime)) {
                
                // Сетваме грешката
                $form->setError('endTime', 'Непопълнено крайно време за видимост на новината');
            }
        }
        
        if ($form->isSubmitted()) {
            if (empty($form->rec->news) && empty($form->rec->newsHtml)) {
                $form->setError('news, newsHtml', 'Трябва да има попълнен текст за новина');
            }
        }
        
        if ($form->isSubmitted()) {
            if (empty($form->rec->news) && empty($form->rec->newsHtml)) {
                $form->setError('news, newsHtml', 'Трябва да има попълнен текст за новина');
            }
            
            if (!$form->gotErrors()) {
                list($form->rec->newStartTime, $form->rec->newEndTime) = self::getPeriod($form->rec);
            }
        }
    }
    
    
    /**
     * Извиква се след подготовката на формата за редактиране/добавяне $data->form
     */
    public static function on_AfterPrepareEditForm($mvc, $data)
    {
        $form = &$data->form;
        $rec = &$form->rec;
        
        if (empty($form->rec->id)) {
            $form->setDefault('domainId', cms_Domains::getCurrent());
        }

        // Темата на домейна на новината, не на текущия
        $theme = !empty($rec->domainId) ? cms_Domains::getDriver($rec->domainId) : null;
        if ($theme instanceof cms_ProtoTheme) {
            $defaultPositions = $form->fields['position']->type->options;
            $positions = $defaultPositions;
            $theme->prepareNewsbarPositions($positions, $rec);
            if ($positions !== $defaultPositions) {
                $form->setOptions('position', $positions);
            }
        }
        
        if (empty($form->rec->padding)) {
            $form->setDefault('padding', 10);
        }
        
        $progressArr = array('' => '');
        
        for ($i = 0; $i <= 100; $i += 10) {
            if (($rec->transparency ?? 0) > ($i / 100)) {
                continue;
            }
            $p = $i . ' %';
            $progressArr[$p] = $p;
        }
        $form->setSuggestions('transparency', $progressArr);
        
        if (empty($rec->color)) {
            $form->setDefault('color', '#000000');
        }
        
        if (empty($rec->transparency)) {
            $form->setDefault('transparency', 0.5);
        }

        $cArr = array();

        // Спрямо избрания домейн, показваме менютата
        $cQuery = cms_Content::getQuery();
        $cQuery->where("#state = 'active'");
        if (!empty($data->form->rec->domainId)) {
            $cQuery->where(array("#domainId = '[#1#]'", $data->form->rec->domainId));
            $cQuery->likeKeylist('sharedDomains', $data->form->rec->domainId, true);
        }
        $cQuery->show('id, menu');

        while ($cRec = $cQuery->fetch()) {
            $cArr[$cRec->id] = $cRec->menu;
        }
        $data->form->setSuggestions('menu', $cArr);

        // Спрямо избрания домейн, показваме продуктите
        $pQuery = eshop_Products::getQuery();
        $pQuery->where("#state = 'active'");
        if (!empty($data->form->rec->domainId)) {
            $pQuery->where(array("#domainId = '[#1#]'", $data->form->rec->domainId));
        }
        $pQuery->show('id, name');
        $pArr = array();
        while ($pRec = $pQuery->fetch()) {
            $pArr[$pRec->id] = $pRec->name;
        }
        $data->form->setSuggestions('eshopProducts', $pArr);

        // Показваме статиите до преди 2 год и текущата, която се редактира
        $aQuery = cms_Articles::getQuery();
        $aQuery->where("#state = 'active'");
        if (!empty($data->form->rec->articles)) {
            $aQuery->orWhere(array("#id = '[#1#]'", $data->form->rec->articles));
        }

        $before = dt::addDays(-2 * 365);
        $aQuery->where(array("#modifiedOn >= '[#1#]'", $before));
        if (!empty($data->form->rec->articles)) {
            $aQuery->orWhere(array("#id = '[#1#]'", $data->form->rec->articles));
        }

        if ($cArr) {
            $aQuery->in('menuId', array_keys($cArr));
        }
        if (!empty($data->form->rec->articles)) {
            $aQuery->orWhere(array("#id = '[#1#]'", $data->form->rec->articles));
        }
        $aQuery->orderBy('modifiedOn', 'DESC');
        $aArr = array();
        while ($aRec = $aQuery->fetch()) {
            $aArr[$aRec->id] = $aRec->title;
        }
        $data->form->setSuggestions('articles', $aArr);

        if (!empty($cArr)) {
            // Спрямо менютата от избрания домейн, показваме продуктовите групи
            $gQuery = eshop_Groups::getQuery();
            $gQuery->where("#state = 'active'");
            $aQuery->in('menuId', array_keys($cArr));
            $cQuery->show('id, name');

            $gArr = array();
            while ($cRec = $cQuery->fetch()) {
                $gArr[$cRec->id] = $cRec->name;
            }
            $data->form->setSuggestions('eshopGroups', $gArr);
        }
    }
    
    
    /**
     * След преобразуване на записа в четим за хора вид.
     *
     * @param core_Mvc $mvc
     * @param stdClass $row Това ще се покаже
     * @param stdClass $rec Това е записа в машинно представяне
     */
    public static function on_AfterRecToVerbal($mvc, &$row, $rec)
    {
        $row->news = self::generateHTML($rec)->getContent();
        
        // Записаният период е от последната редакция, затова показваме текущия
        if (($rec->repeat ?? 'no') != 'no' && !empty($rec->startTime) && !empty($rec->endTime)) {
            list($start, $end) = self::getPeriod($rec);
            $row->newStartTime = $mvc->getFieldType('newStartTime')->toVerbal($start);
            $row->newEndTime = $mvc->getFieldType('newEndTime')->toVerbal($end);
        }
    }
    
    
    /**
     * Генериране на HTML код за лентата на нюзбара
     * ще я използваме както вътре, така и вънка
     *
     * @param stdClass $rec
     *
     * @return ET
     */
    public static function generateHTML($rec)
    {
        $rgb = static::hex2rgb($rec->color);
        $hexTransparency = dechex((int) ($rec->transparency * 255));
        $forIE = '#'. $hexTransparency. str_replace('#', '', $rec->color);
        
        $text = '';
        
        if ($rec->news) {
            $rt = cls::get('type_Richtext');
            $textColor = $rec->textColor ?  $rec->textColor : 'white';
            $text = $rt->toHtml("[color={$textColor}]{$rec->news}[/color]");
        }
        
        if ($rec->newsHtml) {
            // HTML-ът на новината не трябва да засяга страницата около лентата
            $text .= ht::balanceTags($rec->newsHtml);
        }
        
        $html = new ET("<div class=\"[#class#]\" style=\"padding: [#padding#]px;background-color: rgb([#r#], [#g#], [#b#]);
            										   background-color: rgba([#r#], [#g#], [#b#], [#transparency#]);
                                                       border: [#borderWidth#]px solid [#borderColor#];
                          filter:progid:DXImageTransform.Microsoft.gradient(startColorstr=[#ie#], endColorstr=[#ie#]);
                          -ms-filter: 'progid:DXImageTransform.Microsoft.gradient(startColorstr=[#ie#], endColorstr=[#ie#])';
                          zoom: 1;\">
            [#marquee#][#1#][#marquee2#]
            </div><div class='clearfix21'></div>", $text);
        
        $html->replace($rgb[0], 'r');
        $html->replace($rgb[1], 'g');
        $html->replace($rgb[2], 'b');
        $html->replace($rec->transparency, 'transparency');
        $html->replace(empty($rec->border) ? 0 : 1, 'borderWidth');
        $html->replace($rec->border ?: 'transparent', 'borderColor');
        $html->replace((int) ($rec->padding ?? 0), 'padding');
        $html->replace($forIE, 'ie');
        
        return $html;
    }
    
    
    /**
     * Текущият период на показване, а ако е минал - следващият според повторението
     *
     * @param stdClass    $rec
     * @param string|null $now
     *
     * @return array - начало и край
     */
    public static function getPeriod($rec, $now = null)
    {
        $now = $now ?: dt::now();
        $start = $rec->startTime ?? null;
        $end = $rec->endTime ?? null;
        $repeat = $rec->repeat ?? 'no';
        
        if (!$repeat || $repeat == 'no' || !$start || !$end || $end >= $now) {
            
            return array($start, $end);
        }
        
        list($year, $month) = explode('-', $start);
        list($nowYear, $nowMonth) = explode('-', $now);
        
        switch ($repeat) {
            case 'weekly':
                $num = (int) floor(self::getDaysBetween($now, $start) / 7);
                break;
            case 'monthly':
            case 'monthlyEnd':
                $num = ($nowYear - $year) * 12 + $nowMonth - $month;
                break;
            default:
                $num = $nowYear - $year;
        }
        
        // Предишното повторение може още да тече, например през Нова година
        $num = max($num - 1, 0);
        do {
            $newStart = self::getRepeatStart($start, $repeat, $num++);
            
            // Местим с цели дни, за да се запази часът при смяна на лятното време
            $newEnd = dt::addDays(self::getDaysBetween($newStart, $start), $end);
        } while ($newEnd < $now);
        
        return array($newStart, $newEnd);
    }
    
    
    /**
     * Началото на поредното повторение
     *
     * @param string $start  - първото начало
     * @param string $repeat
     * @param int    $num    - кое поред е повторението
     *
     * @return string
     */
    protected static function getRepeatStart($start, $repeat, $num)
    {
        switch ($repeat) {
            case 'weekly':
                
                return dt::addDays(7 * $num, $start);
            case 'monthly':
                
                return dt::addMonths($num, $start);
            case 'monthlyEnd':
                list($date, $time) = explode(' ', $start) + array('', '00:00:00');
                $toEnd = date('t', strtotime($date)) - date('j', strtotime($date));
                $month = strtotime(dt::addMonths($num, date('Y-m-01', strtotime($date)), false));
                
                return date('Y-m-', $month) . str_pad(max(date('t', $month) - $toEnd, 1), 2, '0', STR_PAD_LEFT) . ' ' . $time;
            case 'yearlyEaster':
                $year = (int) $start;
                $method = newsbar_Setup::get('EASTER') == 'Easter' ? 'getEasterTms' : 'getOrthodoxEasterTms';
                $days = self::getDaysBetween(date('Y-m-d', dt::$method($year + $num)), date('Y-m-d', dt::$method($year)));
                
                return dt::addDays($days, $start);
            default:
                
                return dt::addMonths(12 * $num, $start);
        }
    }
    
    
    /**
     * Дните между две дати без часовете - с тях закръгляването се мести при лятно време
     *
     * @param string $date1
     * @param string $date2
     *
     * @return int
     */
    protected static function getDaysBetween($date1, $date2)
    {
        return (int) dt::daysBetween(substr($date1, 0, 10), substr($date2, 0, 10));
    }
}
