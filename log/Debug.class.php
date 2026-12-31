<?php


/**
 * Сол за хеширане на файла в URL
 */
defIfNot('DEBUG_PROTECT_HASH', md5(EF_SALT . 'logDebug'));


/**
 * Клас 'log_Debug' - Мениджър за запис на действията на потребителите
 *
 *
 * @category  bgerp
 * @package   core
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class log_Debug extends core_Manager
{
    /**
     * Заглавие на мениджъра
     */
    public $title = 'Дебъг лог';
    
    
    /**
     * Кой може да листва и разглежда?
     */
    public $canRead = 'no_one';
    
    
    /**
     * Кой може да добавя, редактира и изтрива?
     */
    public $canWrite = 'no_one';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'debug';


    /**
     * Кой може да разглежда статистиката?
     */
    public $canStatistics = 'debug';
    
    
    /**
     * Кой може да репортва грешките
     */
    public $canReport = 'every_one';
    
    
    /**
     * Плъгини и MVC класове за предварително зареждане
     */
    public $loadList = 'plg_SystemWrapper';
    
    
    /**
     * При дъмп - колко нива преглеждаме
     */
    protected $dumpOpenLevels = 3;
    
    
    /**
     * При дъмп - колко нива са отворени
     */
    protected $dumpViewLevels = 5;



    
    
    /**
     * Връща линк към създаване на сигнал от грешката
     *
     * @param string      $debugFile
     * @param string      $btnName
     * @param string      $icon
     * @param NULL|string $class
     *
     * @return core_ET
     */
    public static function getReportLink($debugFile = '', $btnName = 'Сигнал', $icon = 'img/16/debug_bug.png', $class = null, $showDetail = false)
    {
        if (help_Setup::get('AUTO_FILL_USER_NAME_AND_EMAIL') == 'no') {
            $email = $name = '';
        } else {
            $email = email_Inboxes::getUserEmail();
            if (!$email) {
                $email = core_Users::getCurrent('email');
            }
            $name = core_Users::getCurrent('names');
        }

        $urlArr = array('log_Debug', 'report', 'debugFile' => $debugFile, 'name' => $name, 'email' => $email, 'ret_url' => true);
        
        $url = toUrl($urlArr);
        
        // Ако е мобилен/тесем режим
        if (Mode::is('screenMode', 'narrow')) {
            // Парамтери към отварянето на прозореца
            $args = 'resizable=yes,scrollbars=yes,status=no,location=no,menubar=no,location=no';
        } else {
            $args = 'width=450,height=600,resizable=yes,scrollbars=yes,status=no,location=no,menubar=no,location=no';
        }

        if ($showDetail) {
            $cUrl = toUrl(getCurrentUrl(), true);
            if ($cUrl && (mb_strlen($cUrl) > 495)) {
                $cUrl = mb_substr($cUrl, 0, 495);
            }
            $cUrl = urlencode($cUrl);
            $dTitle = 'dTitle = encodeURIComponent(document.title);';
            $dTitle .= 'if (dTitle && (dTitle.length > 495)) {dTitle = dTitle.substring(0, 495);dTitle += \'...\';}';
            $sysDomain = urlencode($_SERVER['HTTP_HOST']) . '/';
        } else {
            $cUrl = $sysDomain = '';
            // onClick използва dTitle и без детайли - иначе е недефинирана променлива
            $dTitle = "var dTitle = '';";
        }

        $attr = array('onClick' => "{$dTitle} openWindow('{$url}&title={$sysDomain}' + dTitle + '&url={$cUrl}', 'bgerp_tracer_report', '{$args}'); return false;", 'title' => 'Изпращане на сигнал към разработчиците на bgERP', 'translate' => 'no');
        
        if ($icon) {
            $attr['ef_icon'] = $icon;
        }

        if ($class) {
            $class .= ' debugReportLink hiddenToolbar';
            $attr['class'] = $class;
        }
        
        $attr['target'] = '_blank';
        
        $link = ht::createLink($btnName, $urlArr, false, $attr);

        // Показваме бутона след като потребителя е прекарал 5 мин от първото отваряне на страницата
        jquery_Jquery::run($link, 'if (showDebugReportLink = localStorage.getItem("showDebugReportLink")) {
                                                    if ((Date.now() - showDebugReportLink) > (1000 * 60 * 5)) {
                                                        $(".hiddenToolbar").removeClass("hiddenToolbar");
                                                    }
                                                } else {
                                                    localStorage.setItem("showDebugReportLink", Date.now());
                                                }', true);
        
        return $link;
    }
    
    
    /**
     * Показва дебъг лога
     */
    public function act_Default()
    {
        $this->requireRightFor('list');
        if (Mode::is('screenMode', 'wide')) {
            $tpl = new ET(tr('|*<div class="headerLine">[#SHOW_DEBUG_INFO#]<!--ET_BEGIN CREATED_DATE--><span style="margin-left: 20px;">[#CREATED_DATE#]</span><!--ET_END CREATED_DATE--><div class="aright"><span class="debugActions"> [#SIGNAL#]</span> <span class="debugActions"> [#DOWNLOAD_FILE#]</span> <span class="debugActions">[#BEFORE_LINK#]</span><span class="debugActions">[#AFTER_LINK#] </span></div><div style="clear: both;"></div></div><div class="debugHolder"><div class="debugList">[#LIST_FILE#]</div><div style="overflow:hidden; padding:2px;" class="debugPreview">[#ERR_FILE#]</div></div>'));
        } else {
            $tpl = new ET(tr('|*<div class="headerLine">[#SHOW_DEBUG_INFO#]<!--ET_BEGIN CREATED_DATE--><span>[#CREATED_DATE#]</span><!--ET_END CREATED_DATE--><div class="aright"><span class="debugActions"> [#SIGNAL#]</span> <span class="debugActions"> [#DOWNLOAD_FILE#]</span> <span class="debugActions">[#BEFORE_LINK#]</span><span class="debugActions">[#AFTER_LINK#] </span></div><div style="clear: both;"></div></div><div class="debugList">[#LIST_FILE#]</div><div class="debugPreview">[#ERR_FILE#]</div>'));
        }
        
        $debugFileName = null;
        if ($debugFile = Request::get('debugFile')) {
            core_Debug::$stopLoggingDebug = true;
            $debugFileName = $debugFile . '.debug';
        } else {
            core_Os::createDirectories(DEBUG_FATAL_ERRORS_PATH);
        }
        
        $data = new stdClass();
        $this->prepareDebugFilter($data, $debugFile);
        $form = $data->listFilter ?? null;
        expect($form);
        if ($form->gotErrors()) {
            return $this->renderWrapping($this->renderListFilter($data));
        }

        $tplList = new ET(tr('|*[#ListFilter#]<!--ET_BEGIN DEBUG_LINK--><div class="linksGroup">[#DEBUG_LINK#]</div><!--ET_END DEBUG_LINK-->'));
        $tplList->append($this->renderListFilter($data), 'ListFilter');
        
        $data->listFilter->showFields = arr::make($data->listFilter->showFields);
        
        if ($debugFile) {
            // Добавяме полето за търсене, което липсва за да не се рендира повторно
            $data->listFilter->showFields = array('search' => 'search') + $data->listFilter->showFields;
        }
        
        $otherFilesFromSameHit = array();
        
        $before = 25;
        $after = 25;
        
        $oDebugFileName = $debugFileName;
        
        $fPathStr = $this->getDebugFilePath($debugFileName, false);
        
        if ($debugFile && !file_exists($fPathStr) && strpos($debugFile, 'x') === false) {
            // Кодът на грешка от лога (без "_") не е име на дебъг файл
            $dFileNameArr = explode('_', $debugFile, 2);
            if (isset($dFileNameArr[1])) {
                $debugFileName = 'x_' . $dFileNameArr[1] . '_x.debug';
            }
        }
        
        $sArr = $data->debugSearch ?? array();

        // Вземаме файловете, които да се показват
        $fArr = $this->getDebugFilesArr($debugFileName, $before, $after, $otherFilesFromSameHit, $sArr);
        
        if ($oDebugFileName != $debugFileName) {
            list($debugFile) = explode('.', $debugFileName);
        }
        
        $fArrCnt = countR($fArr);
        
        $fLink = '';
        
        if ($fArrCnt > 1) {
            $fArr = array_reverse($fArr);
        }
        
        // Показваме линкове за навигиране
        $aPos = array_search($debugFileName, array_keys($fArr));
        
        $otherLinkUrl = array($this, 'Default', 'search' => $data->listFilter->rec->search ?? null);
        
        if ($debugFile) {
            // Ако има следващ дебъг файл
            $bLinkArr = array();
            if ($fArrCnt != ($aPos + 1)) {
                if ($bPosArr = array_slice($fArr, $aPos + 1, 1)) {
                    if ($fNameBefore = key($bPosArr)) {
                        $fNameBefore = fileman::getNameAndExt($fNameBefore);
                        if ($fNameBefore['name']) {
                            $bLinkArr = $otherLinkUrl;
                            $bLinkArr['debugFile'] = $fNameBefore['name'];
                            $bLinkArr += $sArr;
                        }
                    }
                }
            }
            $aLink = ht::createLink(tr(' << '), $bLinkArr);
            $tpl->replace($aLink, 'BEFORE_LINK');
            
            // Ако има предишен дебъг файл
            $aLinkArr = array();
            if ($aPos) {
                if ($aPosArr = array_slice($fArr, $aPos - 1, 1)) {
                    if ($fNameAfter = key($aPosArr)) {
                        $fPathStr = $this->getDebugFilePath($fNameAfter, false);
                        if (DEBUG_FATAL_ERRORS_FILE != $fPathStr) {
                            $fNameAfter = fileman::getNameAndExt($fNameAfter);
                            if ($fNameAfter['name']) {
                                $aLinkArr = $otherLinkUrl;
                                $aLinkArr['debugFile'] = $fNameAfter['name'];
                                $aLinkArr += $sArr;
                            }
                        }
                    }
                }
            }
            $bLink = ht::createLink(tr(' >> '), $aLinkArr);
            $tpl->replace($bLink, 'AFTER_LINK');
        }
        
        // Показваме всички файлове
        $mCnt = 0;
        foreach ($fArr as $fNameWithExt => $dummy) {
            list($fName) = explode('.', $fNameWithExt, 2);
            
            $fPathStr = $this->getDebugFilePath($fName);
            if (DEBUG_FATAL_ERRORS_FILE == $fPathStr) {
                continue;
            }
            
            $cls = 'debugLink';
            
            $linkUrl = array($this, 'Default', 'debugFile' => $fName);
            $linkUrl += $sArr;
            
            if (!empty($data->listFilter->rec->search)) {
                $linkUrl['search'] = $data->listFilter->rec->search;
            }
            
            if ($fName == $debugFile) {
                $cls .= ' current';
                $linkUrl = array();
            } elseif (!empty($otherFilesFromSameHit[$fNameWithExt])) {
                $cls .= ' same';
            }
            
            $fLink .= ht::createLink($fName, $linkUrl, false, array('class' => $cls, 'target' => '_parent'));
            
            if ($mCnt++ > 200) {
                break;
            }
        }
        
        $tplList->append($fLink, 'DEBUG_LINK');
        
        $tpl->append($tplList, 'LIST_FILE');
        
        $tpl->append('bgERP tracer', 'PAGE_TITLE');
        
        $this->logInAct('Листване', null, 'read');
        
        // Показва съдъражаниете на дебъга, ако е избран файла
        if ($debugFile) {
            $fPath = $this->getDebugFilePath($debugFile);
            if ($fPath) {
                $dUrl = $this->getDownalodUrl($debugFile);
                
                if ($dUrl) {
                    $tpl->replace(ht::createLink(tr('Сваляне'), $dUrl, null, 'ef_icon=img/16/debug_download.png'), 'DOWNLOAD_FILE');
                }
                
                $tpl->replace("<iframe class='debugIframe' style='width:100%; height: 100%;'  src='" . toUrl(array($this, 'ShowDebug', 'debugFile' => $debugFile)). "'>" . '</iframe>', 'ERR_FILE');
                
                $rArr = $this->getDebugFileInfoArr($fPath);
                $tpl->replace($rArr['_info'] ?? '', 'SHOW_DEBUG_INFO');
                
                if (is_file($fPath) && is_readable($fPath)) {
                    $date = @filemtime($fPath);
                    $date = dt::timestamp2Mysql($date);
                    $date = dt::mysql2verbal($date, 'smartTime');
                    
                    $tpl->replace($date, 'CREATED_DATE');
                }
            }
            
            if ($this->haveRightFor('report')) {
                $singal = $this->getReportLink($debugFile);
                
                $tpl->append($singal, 'SIGNAL');
            }
            
            Mode::set('wrapper', 'page_Empty');
            $tpl->push('css/debug.css', 'CSS');
            
            // Плъгин за лайаута
            jquery_Jquery::run($tpl, 'debugLayout();');
            
            // Рендираме страницата
            return  $tpl;
        }
        
        $allFArr = $this->getDebugFilesArr();
        $tpl->prepend(tr('Общо файлове') . ': ' . countR($allFArr));
        
        // Рендираме страницата
        return  $this->renderWrapping($tpl);
    }
    
    
    /**
     * Статистика върху всички имена, които отговарят на текущия филтър.
     */
    public function act_Statistics()
    {
        $this->requireRightFor('statistics');
        core_Debug::$stopLoggingDebug = true;

        $data = new stdClass();
        $this->prepareDebugFilter($data, null, true);
        $form = $data->listFilter ?? null;
        expect($form);
        $tpl = getTplFromFile('log/tpl/DebugStatistics.shtml');
        $tpl->append($this->renderListFilter($data), 'FILTER');
        $tpl->push('log/css/debugStatistics.css', 'CSS');
        $tpl->append(tr('Статистика на дебъг записите'), 'PAGE_TITLE');

        if (!$form->gotErrors()) {
            $filter = log_DebugStatistics::prepareFilter($data->debugSearch ?? array());
            $cacheKey = md5(serialize(array(3, DEBUG_FATAL_ERRORS_PATH, $filter)));
            $stats = core_Cache::get('log_DebugStatistics', $cacheKey);
            if ($stats === false) {
                $excludeName = defined('DEBUG_FATAL_ERRORS_FILE') ? basename(DEBUG_FATAL_ERRORS_FILE) : '';
                $stats = log_DebugStatistics::scan(DEBUG_FATAL_ERRORS_PATH, $filter, $excludeName);
                if ($stats !== false) {
                    core_Cache::set('log_DebugStatistics', $cacheKey, $stats, 1);
                }
            }
            if ($stats === false) {
                $tpl->append(tr('Директорията с дебъг файлове не е достъпна'), 'MESSAGE');
            } else {
                if ($form->cmd === 'exportLlm') {
                    header('Content-Type: text/plain; charset=UTF-8');
                    header('Content-Disposition: attachment; filename="debug_statistics_LLM_' . date('Ymd_His', $stats['generatedAt']) . '.txt"');
                    header('Cache-Control: private, no-store');
                    echo log_DebugStatistics::exportText($stats, $filter, $data->debugSearch ?? array());
                    core_App::shutdown();
                }
                $this->renderDebugStatistics($tpl, $stats);
            }
        }

        return $this->renderWrapping($tpl);
    }


    /**
     * Обобщение, графики и точни стойности за интервалите от филтъра.
     */
    protected function renderDebugStatistics($tpl, $stats)
    {
        $int = core_Type::getByName('int');
        $double = core_Type::getByName('double(decimals=2)');
        $groups = array('success' => 'Успешни', 'errors' => 'Грешки', 'pending' => 'Недовършени (000)', 'observations' => 'Наблюдения', 'other' => 'Други');
        $durations = array('00' => 'Бързи (0 - 1 сек.)', '05' => '2 - 5 сек.', '20' => '6 - 20 сек.', '50' => 'Над 20 сек.', 'errors' => 'Грешки', 'pending' => 'Недовършени (000)', 'unknown' => 'Други без продължителност');
        $total = $stats['totals']['total'];
        $summary = array('total' => 'Общо записи') + $groups;
        foreach ($summary as $key => $caption) {
            $card = ht::createElement('div', array('class' => 'debug-stat-card debug-stat-' . $key),
                ht::createElement('span', array(), tr($caption)) . ht::createElement('strong', array(), $int->toVerbal($stats['totals'][$key])));
            $tpl->append($card, 'SUMMARY');
        }
        $tpl->replace($double->toVerbal($stats['average']), 'AVERAGE');
        $tpl->replace($int->toVerbal(count($stats['intervals'])), 'INTERVAL_COUNT');
        $tpl->replace($int->toVerbal($stats['interval']), 'INTERVAL');
        $tpl->replace($double->toVerbal($total ? 100 * $stats['totals']['errors'] / $total : 0), 'ERROR_PERCENT');
        $tpl->replace($int->toVerbal($stats['ajax']), 'AJAX');
        $known = $total - $stats['durations']['unknown'];
        $tpl->replace($int->toVerbal($total), 'TOTAL');
        $tpl->replace($int->toVerbal($stats['totals']['errors']), 'TOTAL_ERRORS');
        $tpl->replace($int->toVerbal($stats['totals']['pending']), 'TOTAL_PENDING');
        $tpl->replace($int->toVerbal($known), 'KNOWN_DURATION');
        $tpl->replace($known ? $double->toVerbal(100 * $stats['durations']['00'] / $known) . '%' : '-', 'FAST_PERCENT');
        if (!$known) {
            $tpl->append(tr('В избрания филтър няма записи с данни за продължителност. Съотношение не може да се изчисли.'), 'RATIO_MESSAGE');
        }
        $tpl->replace(dt::mysql2verbal(dt::timestamp2Mysql($stats['generatedAt']), 'd.m.Y H:i:s'), 'GENERATED');

        $chart = array('labels' => array(), 'series' => array(), 'average' => $stats['average'], 'averageLabel' => tr('Средно записи на интервал'));
        $durationChart = array('labels' => array(), 'series' => array());
        $ratioChart = array('labels' => array(), 'percent' => true, 'fixedMax' => 100, 'average' => $known ? 100 * $stats['durations']['00'] / $known : null, 'averageLabel' => tr('Общ дял на бързите'), 'series' => array(
            'fast' => array('label' => tr('Бързи'), 'color' => '#4a9665', 'values' => array()),
            'slow' => array('label' => tr('Бавни'), 'color' => '#dc8135', 'values' => array()),
        ));
        $errorChart = array('labels' => array(), 'percent' => true, 'average' => $total ? 100 * $stats['totals']['errors'] / $total : null, 'averageLabel' => tr('Общ дял на грешките'), 'series' => array(
            'errors' => array('label' => tr('Грешки от всички записи'), 'color' => '#d35454', 'values' => array()),
        ));
        $sizeChart = array('labels' => array(), 'type' => 'line', 'unit' => 'KiB', 'series' => array(
            'average' => array('label' => tr('Среден размер'), 'color' => '#8a75b5', 'values' => array()),
            'max' => array('label' => tr('Максимален размер'), 'color' => '#dc8135', 'values' => array()),
        ));
        $colors = array('success' => '#4a9665', 'errors' => '#d35454', 'pending' => '#a5aab0', 'observations' => '#dda337', 'other' => '#8a75b5');
        $durationColors = array('00' => '#4a9665', '05' => '#dda337', '20' => '#dc8135', '50' => '#b65f18', 'errors' => $colors['errors'], 'pending' => $colors['pending'], 'unknown' => $colors['other']);
        foreach ($groups as $key => $caption) {
            $chart['series'][$key] = array('label' => tr($caption), 'color' => $colors[$key], 'values' => array());
        }
        foreach ($durations as $key => $caption) {
            $durationChart['series']['duration' . $key] = array('label' => tr($caption), 'color' => $durationColors[$key], 'values' => array());
        }
        foreach ($stats['intervals'] as $bucket => $values) {
            $minute = $bucket * $stats['interval'];
            $label = sprintf('%02d:%02d', (int) floor($minute / 60), $minute % 60);
            $chart['labels'][] = $label;
            $durationChart['labels'][] = $label;
            $ratioChart['labels'][] = $label;
            $errorChart['labels'][] = $label;
            $sizeChart['labels'][] = $label;
            $cells = ht::createElement('td', array(), $label);
            foreach (array('total' => 'Общо') + $groups as $key => $caption) {
                $cells->append(ht::createElement('td', array('class' => 'aright'), $int->toVerbal($values[$key])));
                if ($key !== 'total') {
                    $chart['series'][$key]['values'][] = $values[$key];
                }
            }
            $durationValues = log_DebugStatistics::getDurationBreakdown($values);
            foreach (array('00', '05', '20', '50', 'unknown') as $key) {
                $cells->append(ht::createElement('td', array('class' => 'aright'), $int->toVerbal($durationValues[$key])));
            }
            foreach ($durationValues as $key => $count) {
                $durationChart['series']['duration' . $key]['values'][] = $count;
            }
            $metrics = log_DebugStatistics::getIntervalMetrics($values);
            $fastPercent = $metrics['fastPercent'];
            $ratioChart['series']['fast']['values'][] = $fastPercent;
            $ratioChart['series']['slow']['values'][] = $fastPercent !== null ? 100 - $fastPercent : null;
            $cells->append(ht::createElement('td', array('class' => 'aright'), $fastPercent !== null ? $double->toVerbal($fastPercent) . '%' : '-'));
            $errorPercent = $metrics['errorPercent'];
            $errorChart['series']['errors']['values'][] = $errorPercent;
            $cells->append(ht::createElement('td', array('class' => 'aright'), $errorPercent !== null ? $double->toVerbal($errorPercent) . '%' : '-'));
            $sizes = $values['size'];
            $sizeValues = array('average' => $metrics['sizeAverage'] !== null ? $metrics['sizeAverage'] / 1024 : null, 'max' => $sizes['count'] ? $sizes['max'] / 1024 : null);
            foreach ($sizeValues as $key => $value) {
                $sizeChart['series'][$key]['values'][] = $value;
                $cells->append(ht::createElement('td', array('class' => 'aright'), $value !== null ? $double->toVerbal($value) : '-'));
            }
            $tpl->append(ht::createElement('tr', array(), $cells), 'ROWS');
        }
        $chartCaptions = array('CHART' => 'Дебъг записи по интервали; точните стойности са в таблицата', 'DURATION_CHART' => 'Бързина по интервали; точните стойности са в таблицата', 'RATIO_CHART' => 'Съотношение на бързи и бавни записи по интервали', 'ERROR_CHART' => 'Процент грешки по интервали', 'SIZE_CHART' => 'Среден и максимален размер на дебъг записите по интервали');
        foreach (array('CHART' => $chart, 'DURATION_CHART' => $durationChart, 'RATIO_CHART' => $ratioChart, 'ERROR_CHART' => $errorChart, 'SIZE_CHART' => $sizeChart) as $place => $chartData) {
            $caption = $chartCaptions[$place];
            $canvas = ht::createElement('canvas', array('class' => 'debug-stat-chart', 'data-stats' => json_encode($chartData), 'role' => 'img', 'aria-label' => tr($caption)), '', true);
            $tpl->replace($canvas, $place);
        }
        $tpl->push('chartjs/' . chartjs_Setup::get('VERSION') . '/Chart.min.js', 'JS');
        $tpl->push('log/js/debugStatistics.js', 'JS');
        jquery_Jquery::run($tpl, 'render_debugStatistics();');

        $durationTotals = log_DebugStatistics::getDurationBreakdown($stats['totals'] + array('durations' => $stats['durations']));
        foreach ($durations as $key => $caption) {
            $tpl->append(ht::createElement('tr', array(), ht::createElement('td', array(), tr($caption)) . ht::createElement('td', array('class' => 'aright'), $int->toVerbal($durationTotals[$key]))), 'DURATION_ROWS');
        }
        if (!$total) {
            $tpl->append(tr('Няма дебъг записи, отговарящи на филтъра'), 'MESSAGE');
        }
        if ($stats['ignored']) {
            $tpl->append(tr('Пропуснати неразпознати имена в директорията') . ': ' . $int->toVerbal($stats['ignored']), 'IGNORED');
        }
    }


    /**
     * Общ филтър за списъка и статистиката.
     */
    protected function prepareDebugFilter($data, $debugFile = null, $statistics = false)
    {
        $this->prepareListFilter($data);
        $form = $data->listFilter ?? null;
        expect($form);
        $form->layout = new ET("<form [#FORM_ATTR#]>[#FORM_ERROR#]<div class='search-fields'>[#FORM_SEARCH_FIELD#]</div><div class='other-fileds'>[#FORM_FIELDS#]</div>[#FORM_HIDDEN#]</form>\n");

        $form->action = toUrl(array($this, $statistics ? 'Statistics' : 'default'));
        $form->view = 'horizontal';

        // Рендираме бутона за търсене и полета, за да са заедно в отделен див
        $form->FNC('search', 'varchar', 'caption=Файл, input, silent');
        $form->toolbar->addSbBtn(' ', 'default', 'id=filter', 'ef_icon = img/16/find.png');
        if (!$statistics && $this->haveRightFor('statistics')) {
            $form->toolbar->addSbBtn('Статистика', 'statistics', array('ef_icon' => 'img/16/chart_bar.png', 'formaction' => toUrl(array($this, 'Statistics'))));
        }
        if ($statistics && $this->haveRightFor('list')) {
            $form->toolbar->addSbBtn('Дебъг', 'default', array('ef_icon' => 'img/16/debug_bug.png', 'formaction' => toUrl(array($this, 'default'))));
        }
        if ($statistics) {
            $form->toolbar->addSbBtn('LLM', 'exportLlm', 'ef_icon=fileman/icons/16/txt.png,title=Сваляне на статистиката като текстов файл за LLM');
        }

        if ($debugFile) {
            $form->input('search', true);
            $form->layout->append($form->renderFields(), 'FORM_SEARCH_FIELD');
            $form->layout->append($form->renderToolbar(), 'FORM_SEARCH_FIELD');
        } else {
            $form->layout->prepend($form->renderToolbar(), 'FORM_FIELDS');
        }

        $form->FNC('user', 'varchar', 'caption=Потребител, input, silent,class=debugField');
        $form->FNC('execTime', 'enum(,fast=0 - 1 сек.,slow=2 - 5 сек.,verySlow=6 - 20 сек., overTime=> 20 сек.)', 'caption=Изпълнение,placeholderType=all, input, silent,class=debugField');
        $form->FNC('execSize', 'enum(,small=< 100K, big=< 300K, veryBig=> 300K, veryBig5=> 500K)', 'caption=Размер,placeholderType=all, input, silent,class=debugField');
        $form->FNC('execTimeFrom', 'varchar', 'caption=Време->От, input, silent, suggestions=08:00|09:00|10:00|11:00|12:00|13:00|14:00|15:00|16:00|17:00|18:00,class=debugField');
        $form->FNC('execTimeTo', 'varchar', 'caption=Време->До, input, silent, suggestions=08:00|09:00|10:00|11:00|12:00|13:00|14:00|15:00|16:00|17:00|18:00,class=debugField');
        $form->FNC('status', 'enum(,2xx=Успешен, 8xx=Успешен по AJAX, 000=Недовършен, 150=Наблюдение, 404=Липсваща страница, 500|505|510|0=Изключение, 501|520=Грешка, 503=Прекъсване, 550=Грешка в БД)', 'caption=Статус,placeholderType=all, input, silent,class=debugField');
        $form->FNC('debugFile', 'varchar', 'caption=Файл, input=hidden, silent');
        $form->FNC('statInterval', 'enum(1=1 мин.,5=5 мин.,30=30 мин.,60=60 мин.)', 'caption=Интервал, silent, input=' . ($statistics ? 'input' : 'hidden') . ',class=debugField');
        $form->setDefault('statInterval', 60);
        if ($statistics) {
            $form->setField('status', 'autoFilter');
            $form->setField('statInterval', 'autoFilter');
        }

        $form->showFields = 'user, debugFile, execTime, execSize, execTimeFrom, execTimeTo, status, statInterval';

        if (!$debugFile) {
            // Добавяме полето за търсене
            $form->showFields = 'search, ' . $form->showFields;
        }

        // Опциите за потребители
        $uArr = core_Cache::get('log_Debug', 'userFilterOptions', 1000, 'core_Users');
        if (!$uArr) {
            $sysNick = core_Users::fetchField(-1, 'nick');
            $uArr = array();
            $uQuery = core_Users::getQuery();
            $uQuery->show('id, nick, names');
            $uQuery->orderBy('nick', 'ASC');
            $uArr[PHP_INT_MAX] = tr('Всички');
            $uArr['withoutSystemAndAnonymous'] = tr('Всички без @system и @anonym||All except @system and @anonym');
            $uArr[-1] = $sysNick;
            $uArr[0] = core_Users::fetchField(0, 'nick');
            $uArr[-2] = '@Aida';
            $allUArr = array();
            while ($uRec = $uQuery->fetch()) {
                $allUArr[$uRec->id ?? 0] = ($uRec->nick ?? '') . ' (' . core_Users::prepareUserNames($uRec->names ?? '') . ')';
            }

            $cUserId = core_Users::getCurrent();
            $cUserNames = $allUArr[$cUserId] ?? '';
            unset($allUArr[$cUserId]);
            $uArr[$cUserId] = $cUserNames;

            if (!empty($allUArr)) {
                $uArr += $allUArr;
            }

            core_Cache::set('log_Debug', 'userFilterOptions', $uArr, 1000, 'core_Users');
        }
        $form->setOptions('user', $uArr);

        $form->title = 'Дебъг';

        $form->setDefault('user', $debugFile ? core_Users::getCurrent() : PHP_INT_MAX);

        $form->input(null, true);

        foreach (array('execTimeFrom', 'execTimeTo') as $field) {
            if (log_DebugStatistics::parseTime($form->rec->{$field} ?? '') === false) {
                $form->setError($field, 'Въведете валиден час във формат ЧЧ:ММ или ЧЧ:ММ:СС');
            }
        }

        $data->debugSearch = array();
        foreach (array('search', 'user', 'execTime', 'execSize', 'execTimeFrom', 'execTimeTo', 'status', 'statInterval') as $field) {
            $data->debugSearch[$field] = $form->rec->{$field} ?? null;
        }
    }


    /**
     * Показва дебъг страницата
     */
    public function act_ShowDebug()
    {
        $this->requireRightFor('list');
        
        $debugFile = Request::get('debugFile');
        
        expect($debugFile);
        
        core_Debug::$stopLoggingDebug = true;
        
        $fPath = $this->getDebugFilePath($debugFile);
        
        $dFile = $this->getDebugFileInfo($fPath);
        
        echo $dFile;
        
        shutdown();
    }
    
    
    /**
     * Вика act_Default
     *
     * @see core_Manager::act_List()
     */
    public function act_List()
    {
        $res = $this->act_Default();
        
        return $res;
    }
    
    
    /**
     * Екшън за репортване на грешката
     *
     * @return Redirect|ET
     */
    public function act_Report()
    {
        $this->requireRightFor('report');
        
        $form = cls::get('core_Form');
        
        $form->FNC('title', 'varchar(128)', 'caption=Заглавие, mandatory, input, silent');
        $form->FNC('description', 'text(rows=10)', 'caption=Описание, mandatory, input');
        $form->FNC('name', 'varchar(64)', 'caption=Данни за обратна връзка->Име, mandatory, input, silent');
        $form->FNC('email', 'email', 'caption=Данни за обратна връзка->Имейл, mandatory, input, silent');
        $form->FNC('debugFile', 'varchar(64)', 'caption=Данни за обратна връзка->Файл, silent, input=hidden');
        $form->FNC('url', 'varchar(1024)', 'caption=Данни за обратна връзка->Файл, silent, input=url');

        $img = ht::createElement('img', array('src' => sbf('img/16/headset.png', '')));
        $form->title = '|*' . $img . '   |Сигнал към разработчиците на bgERP';
        
        $form->toolbar->addSbBtn('Изпрати', 'save', 'id=save, ef_icon = img/16/ticket.png,title=Изпращане на сигнала');
        
        $retUrl = getRetUrl();
        if (empty($retUrl)) {
            $retUrl = array('Portal', 'Show');
        }
        
        $form->toolbar->addBtn('Отказ', $retUrl, 'id=cancel, ef_icon = img/16/close-red.png,title=Отказ, onclick=self.close();');
        
        $email = null;
        if (core_Users::isPowerUser()) {
            $email = email_Inboxes::getUserEmail();
        }
        if (!$email) {
            $email = core_Users::getCurrent('email');
        }
        $name = core_Users::getCurrent('names');
        
        $form->setDefault('email', $email);
        $form->setDefault('name', $name);
        
        $form->input(null, true);
        
        $form->setDefault('title', $_SERVER['HTTP_HOST'] ?? '');
        
        $form->input();
        
        Mode::set('wrapper', 'page_Dialog');
        
        if ($form->isSubmitted()) {
            $dataArr = array();
            
            $fPath = $this->getDebugFilePath($form->rec->debugFile);
            
            if ($fPath && is_file($fPath)) {
                $data = @file_get_contents($fPath);
                
                if ($data) {
                    $dataArr['data'] = gzcompress($data);
                    $dataArr['fName'] = $form->rec->debugFile;
                }
            }
            
            $dataArr['name'] = $form->rec->name;
            $dataArr['email'] = $form->rec->email;
            $dataArr['description'] = gzcompress($form->rec->description);
            $dataArr['Lg'] = core_Lg::getCurrent();
            $dataArr['streamReport'] = true;
            $dataArr['title'] = $form->rec->title;
            $dataArr['url'] = $form->rec->url;

            // use key 'http' even if you send the request to https://...
            $options = array(
                'http' => array(
                    'header' => "Content-type: application/x-www-form-urlencoded\r\n",
                    'method' => 'POST',
                    'content' => http_build_query($dataArr),
                ),
                "ssl"=>array(
                    "verify_peer"=>false,
                    "verify_peer_name"=>false,
                )
            );
            $context = stream_context_create($options);
            $url = help_Setup::get('BGERP_SUPPORT_URL', true);
            $resStr = @file_get_contents($url, false, $context);
            
            
            if ($resStr == 'OK') {
                $closeAfter = 6;
                $tpl = getTplFromFile('log/tpl/ReportSuccess.shtml');
                $tpl->replace($closeAfter, 'SECONDS');
                $tpl->push('log/css/report.css', 'CSS');
                $tpl->push('log/js/report.js', 'JS');
                jquery_Jquery::run($tpl, "logReportSuccess({$closeAfter});");
            } else {
                $form->setError('description', 'Възникна грешка при изпращане на сигнала.');
                $tpl = $form->renderHtml();
            }
            
            $this->logInAct('Изпращане на сигнал');
        } else {
            $tpl = $form->renderHtml();
        }
        
        // Добавяме клас към бодито
        $tpl->append('dialog-window', 'BODY_CLASS_NAME');
        
        // Съобщението за успешно изпращане има собствено оформление
        if (empty($closeAfter) && core_page_Wrapper::getInternalTheme() === 'core_page_InternalV2') {
            cls::get('core_page_InternalV2')->applyDialogTheme($tpl);
        }
        
        $tpl->append("<button onclick='javascript:window.close();' class='dialog-close'>X</button>");
        
        return $tpl;
    }
    
    
    /**
     * Връща масив с данните
     *
     * @param string $fPath
     *
     * @return array|mixed
     */
    protected static function getDebugFileInfoArr($fPath)
    {
        expect($fPath);
        
        $rArr = array();
        
        if (is_file($fPath) && is_readable($fPath)) {
            $content = @file_get_contents($fPath);
            
            $rArr = @json_decode($content);
            
            // Вероятно не е json, a e сериализирано
            if (!$rArr) {
                $contentParts = explode(' ', $content, 3);
                $serializedContent = $contentParts[2] ?? null;
                $rArr = $serializedContent ? @unserialize($serializedContent) : null;
            }
            
            if ($rArr) {
                $rArr = (array) $rArr;
            }
        }
        
        return $rArr;
    }
    
    
    /**
     * Показва дебъг страницата
     *
     * @param string $fPath
     * @param array  $rArr
     */
    public function getDebugFileInfo($fPath)
    {
        $rArr = $this->getDebugFileInfoArr($fPath);
        expect($fPath);
        
        $res = null;

        // Рендираме лога
        if (!empty($rArr)) {
            $rArr = (array) $rArr;
            $rArr += array(
                'header' => '',
                'errType' => null,
                'GET' => null,
                'POST' => null,
                '_debugCode' => null,
                '_Ctr' => null,
                '_Act' => null,
                '_executionTime' => null,
            );
            
            $rArr['update'] = false;
            
            if (empty($rArr['contex'])) {
                $rArr['contex'] = (object) ($rArr['SERVER'] ?? []);
            } else {
                $rArr['contex'] = (object) $rArr['contex'];
                if (!empty($rArr['SERVER'])) {
                    $rArr['contex']->_SERVER = $rArr['SERVER'];
                }
            }
            
            if ($rArr['GET']) {
                $rArr['contex']->_GET = $rArr['GET'];
            }
            
            if ($rArr['POST']) {
                $rArr['contex']->_POST = $rArr['POST'];
            }
            
            if (empty($rArr['errType'])) {
                if (!empty($rArr['_debugCode'])) {
                    $rArr['header'] .= $rArr['_debugCode'];
                }
                
                if ($rArr['_Ctr']) {
                    $rArr['header'] .= ' ' . $rArr['_Ctr'];
                }
                
                if ($rArr['_Act']) {
                    $rArr['header'] .= ' » ' . $rArr['_Act'];
                }
                
                if ($rArr['_executionTime']) {
                    $rArr['header'] .= ' (' . number_format($rArr['_executionTime'], 2) . ' s)';
                }
                
                if (!trim((string) $rArr['header'])) {
                    if ($rArr['GET']) {
                        $rArr['header'] = is_object($rArr['GET'])
                            ? ($rArr['GET']->virtual_url ?? '')
                            : ($rArr['GET']['virtual_url'] ?? '');
                    }
                }
                
                if ($rArr['_debugCode'] && ($rArr['_debugCode'][0] == 2 || $rArr['_debugCode'][0] == 8)) {
                    $rArr['headerCls'] = 'okMsg';
                } else {
                    $rArr['headerCls'] = 'warningMsg';
                }
            }
            
            $rArr['_showDownloadUrl'] = false;
            
            $res = $this->getDebugPage($rArr);
        }
        
        if (!$res) {
            $res = '<p style="padding-left: 20px">' . tr('Възникна грешка при показване на') . ' ' . $fPath . '</p>';
        }
        
        return $res;
    }
    
    
    /**
     * Подготвя HTML страница с дебъг информация за съответното състояние
     *
     * @param array $state
     *
     * @return ET
     */
    protected function getDebugPage($state)
    {
        require_once(EF_APP_PATH . '/core/NT.class.php');
        require_once(EF_APP_PATH . '/core/ET.class.php');
        require_once(EF_APP_PATH . '/core/Sbf.class.php');
        require_once(EF_APP_PATH . '/core/Html.class.php');

        $state = (array) $state;
        $state += array(
            '_debugTime' => array(),
            '_executionTime' => null,
            '_cookie' => null,
            '_timers' => array(),
            '_breakFile' => null,
            '_breakLine' => null,
            '_debugFileName' => null,
            'httpStatusCode' => 500,
            'httpStatusMsg' => 'Internal Server Error',
            'background' => '#d22',
            'errTitle' => '',
            'errType' => null,
            'header' => '',
            'headerCls' => null,
        );
        
        $data = array();
        
        $data['errTitle'] = $data['tabContent'] = $data['tabNav'] = '';
        
        // Дъмп
        if (!empty($state['dump'])) {
            $data['tabNav'] .= ' <li><a href="#">Дъмп</a></li>';
            $data['tabContent'] .= '<div class="simpleTabsContent">' . core_Html::arrayToHtml($state['dump'], $this->dumpOpenLevels, $this->dumpViewLevels) . '</div>';
        }
        
        // Подготовка на стека
        if (isset($state['_stack'])) {
            $data['tabNav'] .= ' <li><a href="#">Стек</a></li>';
            $data['tabContent'] .= '<div class="simpleTabsContent">' . core_Debug::getTraceAsHtml($state['_stack']) . '</div>';
        }
        
        if (!empty($state['_code'])) {
            $data['code'] = $state['_code'];
        }
        
        // Контекст
        if (isset($state['contex'])) {
            $data['tabNav'] .= ' <li><a href="#">Контекст</a></li>';
            $data['tabContent'] .= '<div class="simpleTabsContent">' . core_Html::mixedToHtml($state['contex']) . '</div>';
        }
        
        // Лог
        if ($wpLog = $this->getwpLog($state['_debugTime'], $state['_executionTime'], $state['_cookie'])) {
            $data['tabNav'] .= ' <li><a href="#">Лог</a></li>';
            $data['tabContent'] .= '<div class="simpleTabsContent">' . $wpLog . '</div>';
        }
        
        // Времена
        if ($timers = core_Debug::getTimers((array) $state['_timers'])) {
            $data['tabNav'] .= ' <li><a href="#">Времена</a></li>';
            $data['tabContent'] .= '<div class="simpleTabsContent">' . $timers . '</div>';
        }
        
        $data['httpStatusCode'] = $state['httpStatusCode'];
        $data['httpStatusMsg'] = $state['httpStatusMsg'];
        $data['background'] = $state['background'];
        
        if (isset($state['errTitle'][0]) && $state['errTitle'][0] == '@') {
            $state['errTitle'] = substr($state['errTitle'], 1);
        }
        
        if (isset($state['errTitle'])) {
            $data['errTitle'] = $state['errTitle'];
        }
        
        $lineHtml = core_Debug::getEditLink($state['_breakFile'], $state['_breakLine'], $state['_breakLine']);
        $fileHtml = core_Debug::getEditLink($state['_breakFile']);
        
        if (empty($state['headerCls'])) {
            $data['headerCls'] = 'errorMsg';
        } else {
            $data['headerCls'] = $state['headerCls'];
        }
        
        if (isset($state['header'])) {
            $data['header'] = $state['header'];
        } else {
            if (!is_object($state['errType'])) {
                $data['header'] = $state['errType'];
            } else {
                $data['header'] = 'stdClass';
            }
            if ($state['_breakLine'] && !strpos($fileHtml, "eval()'d code")) {
                $data['header'] .= " на линия <i>{$lineHtml}</i>";
            }
            if ($state['_breakFile']) {
                $data['header'] .= " в <i>{$fileHtml}</i>";
            }
        }
        
        // Показваме линковете за работа със сигнала
        if (!empty($state['_debugFileName'])) {
            $bName = basename($state['_debugFileName'], '.debug');
            
            if ($bName) {
                $data['errTitle'] .= "<span class = 'errTitleLink'>";
                
                $canList = log_Debug::haveRightFor('list');
                $canReport = log_Debug::haveRightFor('report');
                
                if ($canList || $canReport) {
                    $data['errTitle'] .= ' - ';
                }
                
                if ($canList) {
                    $data['errTitle'] .= ht::createLink('разглеждане', array('log_Debug', 'default', 'debugFile' => $bName));
                    
                    $dUrl = $this->getDownalodUrl($bName);
                    if ($dUrl) {
                        $data['errTitle'] .= '|' . ht::createLink('сваляне', $dUrl);
                    }
                }
                
                if ($canReport) {
                    if ($canList) {
                        $data['errTitle'] .= '|';
                    }
                    
                    $data['errTitle'] .= log_Debug::getReportLink($bName, 'сигнал', false);
                }
                
                $data['errTitle'] .= '</span>';
            }
        }
        
        $tpl = new core_NT(getFileContent('core/tpl/Debug.shtml'));
        
        $res = $tpl->render($data);
        
        return $res;
    }
    
    
    /**
     * Връща защитено URL за сваляне на файла
     *
     * @param string $debugFile
     *
     * @return string
     */
    public static function getDownalodUrl($debugFile)
    {
        $debugFileHash = str::addHash($debugFile, 8, DEBUG_PROTECT_HASH);
        
        return toUrl(array(get_called_class(), 'Download', $debugFileHash), 'absolute');
    }
    
    
    /**
     * Екшън за сваляне на дебъг файла
     *
     * @return Redirect
     */
    public function act_Download()
    {
        $debugFile = Request::get('id');
        
        expect($debugFile);
        
        $debugFile = str::checkHash($debugFile, 8, DEBUG_PROTECT_HASH);
        
        $fPath = self::getDebugFilePath($debugFile);
        
        expect($debugFile);
        
        $dUrl = fileman_Download::getDownloadUrl($fPath, 1, 'path');
        
        return new Redirect($dUrl);
    }
    
    
    /**
     * Връща watch point лога
     *
     * @param array      $tArr
     * @param null|float $dExTime
     * @param null|array $cookie
     *
     * @return string
     */
    private static function getWpLog($tArr = array(), $dExTime = null, $cookie = null)
    {
        $html = '';
        
        if (!empty($tArr)) {
            if ($dExTime) {
                $dExTime = ' - ' . tr('време за изпълнение') . ': ' . $dExTime;
            }
            
            $html .= "\n<div class='debug_block' style=''>" .
                            "\n<div style='background-color:#FFFF33; padding:5px; color:black;'>Debug log{$dExTime}</div><ul><li style='padding:15px 0px 15px 0px;'>";
            
            $html .= core_Html::mixedToHtml($cookie) . '</li>';
            
            foreach ($tArr as $rec) {
                $rec->name = core_ET::escape($rec->name);
                $html .= "\n<li style='word-wrap:break-word;word-break:break-word;hyphens: auto;padding:15px 0px 15px 0px;border-top:solid 1px #cc3;'>" .  number_format(($rec->start), 5) . ': ' . @htmlentities($rec->name, ENT_QUOTES, 'UTF-8');
            }
            
            $html .= "\n</ul></div>";
        }
        
        return $html;
    }
    
    
    /**
     * Връща името/пътя на дебъг файла
     *
     * @param string   $errCode
     * @param string   $fileName
     * @param bool     $addPath
     * @param bool     $addExt
     * @param NULL|int $cu
     *
     * @return string
     */
    public static function getDebugLogFile($errCode, $fileName = '', $addPath = true, $addExt = true, $cu = null)
    {
        if (!isset($cu)) {
            $cu = (int) @core_Users::getCurrent();
        }
        $cu = str_pad($cu, 5, '0', STR_PAD_LEFT);
        
        list(, $dFileName) = explode('_', $fileName, 2);
        
        $debugFile = $errCode . '_' . $cu . '_' . $dFileName;
        
        $debugPath = self::getDebugFilePath($debugFile, $addExt, $addPath);
        
        return $debugPath;
    }
    
    
    /**
     * Връща пътя до дебъг файла
     *
     * @param string $debugFile
     * @param bool   $addExt
     * @param bool   $addPath
     *
     * @return string
     */
    protected static function getDebugFilePath($debugFile, $addExt = true, $addPath = true)
    {
        $fPath = '';
        if ($addPath && defined('DEBUG_FATAL_ERRORS_PATH')) {
            $fPath = rtrim(DEBUG_FATAL_ERRORS_PATH, '/') . '/';
        }
        
        $fPath .= $debugFile;
        
        if ($addExt) {
            $fPath .= '.debug';
        }
        
        return  $fPath;
    }
    
    
    /**
     * Връща файловете в дебъг директорията
     *
     * @param NULL|string $fName
     * @param NULL|int    $before
     * @param NULL|int    $after
     * @param array       $otherFilesFromSameHitArr
     * @param array       $searchArr
     *
     * @return array
     */
    protected static function getDebugFilesArr(&$fName = null, $before = null, $after = null, &$otherFilesFromSameHitArr = array(), $searchArr = array())
    {
        $fArr = array();
        
        if (!defined('DEBUG_FATAL_ERRORS_PATH')) {
            
            return $fArr;
        }
        
        $dir = DEBUG_FATAL_ERRORS_PATH;
        
        try {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir), RecursiveIteratorIterator::LEAVES_ONLY);
            
            $iterator->setFlags(FilesystemIterator::NEW_CURRENT_AND_KEY | FilesystemIterator::SKIP_DOTS);
        } catch (ErrorException $e) {
            self::logNotice('Не може да се обходи директорията', $dir);
            
            return $fArr;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable  $e) {
            self::logNotice('Не може да се обходи директорията', $dir);
            
            return $fArr;
        }
        
        // Намираме шаблонното име от файла
        $fNameTemplate = null;
        if (isset($fName)) {
            list($fNameTemplate) = explode('.', $fName, 2);
            
            $fNameTemplateArr = explode('_', $fNameTemplate);
            unset($fNameTemplateArr[0]);
            unset($fNameTemplateArr[1]);
            unset($fNameTemplateArr[6]);
            
            foreach ($fNameTemplateArr as $k => $t) {
                if ($t == 'x') {
                    unset($fNameTemplateArr[$k]);
                }
            }
            
            $fNameTemplate = implode('_', $fNameTemplateArr);
        }
        
        $sameFileArr = array();
        
        $filter = log_DebugStatistics::prepareFilter($searchArr);

        // Намираме всички файлове и им вземаме времето на създаване
        while ($iterator->valid()) {
            try {
                $mTime = null;
                $fileName = $iterator->key();
                $path = $iterator->current()->getPath();
                @$currentDepth = $iterator->getDepth();
                
                if (($currentDepth < 1) && !$iterator->isDir()) {
                    $fileInfo = log_DebugStatistics::parseName($fileName);
                    $canShow = log_DebugStatistics::matches($fileName, $fileInfo, $filter);

                    // Ако се търси определен файл и отговаря на изискванията - го показваме
                    if ($canShow) {
                        try {
                            $mTime = @$iterator->current()->getMTime();
                        } catch (core_exception_Redirect $e) {
                            throw $e;
                        } catch (Throwable  $e) {
                            $mTime = dt::now();
                        }
                        $fArr[$fileName] = $mTime . '|' . $fileName;
                    }
                    
                    if ($fName) {
                        if (!empty($fNameTemplate) && strpos($fileName, $fNameTemplate)) {
                            if (!isset($mTime)) {
                                try {
                                    $mTime = @$iterator->current()->getMTime();
                                } catch (core_exception_Redirect $e) {
                                    throw $e;
                                } catch (Throwable  $e) {
                                    $mTime = dt::now();
                                }
                            }
                            
                            if ($fileName != $fName) {
                                // Ако има друг файл от същия хит
                                $otherFilesFromSameHitArr[$fileName] = $mTime . '|' . $fileName;
                            } else {
                                $sameFileArr[$fileName] = $mTime . '|' . $fileName;
                            }
                        }
                    }
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Exception  $e) {
                // Не правим нищо
            } catch (Throwable  $e) {
                // Не правим нищо
            }
            
            $iterator->next();
        }
        
        if (($before || $after)) {
            if ($fName && !empty($otherFilesFromSameHitArr)) {
                // Премахваме файловете от същия хит - за да ги добавим по-късно
                $pregPattern = '/^' . preg_quote($fName, '/') . '$/';
                
                $pregPattern = str_replace('x', '.+', $pregPattern);
                
                $foundFName = false;
                
                if (!empty($fArr[$fName])) {
                    $foundFName = true;
                }
                
                foreach ($otherFilesFromSameHitArr as $sameFName => $time) {
                    // Ако в името има неизвестни стойности, намираме файла от системата
                    if (!$foundFName && preg_match($pregPattern, $sameFName)) {
                        $fName = $sameFName;
                        $fArr[$fName] = $time;
                        $foundFName = true;
                        unset($otherFilesFromSameHitArr[$fName]);
                        continue;
                    }
                    
                    unset($fArr[$sameFName]);
                }
            }
        }
        
        $aPos = false;
        if (!empty($fArr)) {
            if (($before || $after)) {
                $limit = $before + $after;
                asort($fArr);
                $slice = true;
                if ($fName) {
                    $aPos = array_search($fName, array_keys($fArr));
                    
                    if ($aPos !== false) {
                        $slice = false;
                        $nArr = $fArr;
                        
                        $fArrCnt = countR($fArr);
                        if ($fArrCnt > ($limit)) {
                            if ($fArrCnt > ($aPos + $before)) {
                                $bPos = $aPos - $before;
                            } else {
                                $bPos = $fArrCnt - $after - $before;
                            }
                            
                            $bPos = max(0, $bPos);
                            $nArr = array_slice($fArr, $bPos, $limit);
                        }
                    }
                }
                
                if ($slice) {
                    // Ако няма зададен файл, показваме по ограничение
                    $nArr = array_slice($fArr, -1 * ($limit));
                }
                
                // Добавяме файловете от същия хит
                if ($fName && !empty($otherFilesFromSameHitArr)) {
                    $nArr += $otherFilesFromSameHitArr;
                }
                
                $fArr = $nArr;
            }
        }
        
        if (($aPos === false) && !empty($sameFileArr)) {
            $fArr += $sameFileArr;
        }
        
        if (!empty($fArr)) {
            asort($fArr);
        }
        
        return $fArr;
    }
    
    
    /**
     * Изпълнява се след подготовката на ролите, които могат да изпълняват това действие.
     *
     * @param core_Mvc $mvc
     * @param string   $requiredRoles
     * @param string   $action
     * @param stdClass $rec
     * @param int      $userId
     */
    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        if (($action == 'list' || $action == 'statistics') && $requiredRoles != 'no_one') {
            if (!isDebug()) {
                $requiredRoles = 'no_one';
            }
            
            if ($requiredRoles != 'no_one') {
                if (!haveRole('user', $userId)) {
                    $requiredRoles = 'no_one';
                }
            }
            
            if ($requiredRoles != 'no_one') {
                if (!defined('DEBUG_FATAL_ERRORS_PATH')) {
                    $requiredRoles = 'no_one';
                }
            }

            if ($requiredRoles != 'no_one') {
                if (!defined('DEBUG_FATAL_ERRORS_FILE')) {
                    $requiredRoles = 'no_one';
                }
            }
        }
        
        if ($action == 'report' && $requiredRoles != 'no_one') {
            if ($requiredRoles != 'no_one') {
                $supportUrl = help_Setup::get('BGERP_SUPPORT_URL', true);
                if (!$supportUrl || strpos($supportUrl, '//') === false) {
                    $requiredRoles = 'no_one';
                }
            }

            // За да праща репорт от това устройство и/или това IP трябва да има поне едно логване
            if ($requiredRoles != 'no_one') {
                if (!haveRole('user', $userId)) {
                    if (!core_LoginLog::isLoggedBefore(core_Users::getRealIpAddr(), true)) {
                        $requiredRoles = 'no_one';
                    }
                }
            }
        }
    }
    
    
    /**
     * Крон метод за изтриване на старите дебъг файлове
     */
    public static function cron_clearOldDebugFiles()
    {
        $me = cls::get(get_called_class());
        
        $fArr = $me->getDebugFilesArr();
        
        if (empty($fArr)) {
            
            return ;
        }
        
        // Колко часа да се пазят грешките в директорията
        $delTimeMapArr = array('def' => 30, '000' => 30, '0' => 100, '150' => 100, '2' => 5, '8' => 5, '5' => 100, '404' => 5);
        
        $nowT = dt::mysql2timestamp();
        
        // Преобразуваме часовете в минути валидност
        $delTimeMapArr = array_map(function ($h) {
            $nowT = dt::mysql2timestamp();
            
            return ($nowT - ($h * 60 * 60));
        }, $delTimeMapArr);
        
        $cnt = 0;
        
        $allCnt = countR($fArr);
        
        foreach ($fArr as $fName => $cDate) {
            list($v) = explode('_', $fName, 2);
            
            $delOn = $delTimeMapArr[$v] ?? $delTimeMapArr[substr($v, 0, 1)] ?? $delTimeMapArr['def'];
            
            list($cDate) = explode('|', $cDate, 2);
            
            if ($delOn < $cDate) {
                continue;
            }
            
            $fPath = $me->getDebugFilePath($fName, false);
            
            $cnt++;
            
            if (!@unlink($fPath)) {
                $me->logWarning("Грешка при изтриване на файла: '{$fPath}'");
            }
        }
        
        if ($cnt) {
            $me->logNotice("Изтрити дебъг файлове {$cnt} от {$allCnt}");
        }
    }
    
    
    /**
     * Начално установяване на модела
     */
    public static function on_AfterSetupMVC($mvc, &$res)
    {
        // Нагласяване на Крон за изтриване на старите дебъг файлов
        $rec = new stdClass();
        $rec->systemId = 'Clear Old Debug Files';
        $rec->description = 'Изтриване на старите дебъг файлове';
        $rec->controller = $mvc->className;
        $rec->action = 'clearOldDebugFiles';
        $rec->period = 24 * 60;
        $rec->offset = rand(60, 180); // от 1h до 3h
        $rec->isRandOffset = true;
        $rec->delay = 0;
        $rec->timeLimit = 600;
        $res .= core_Cron::addOnce($rec);
        
        // Създаваме директорията, ако не съществува
        if (defined('DEBUG_FATAL_ERRORS_PATH')) {
            $res .= core_Os::createDirectories(DEBUG_FATAL_ERRORS_PATH);
        }
    }
}
