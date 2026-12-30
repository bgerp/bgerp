<?php


/** Render live CMS data for the current reader of a frame2 report. */
class seo_View
{
    const COLUMNS = array('key'=>'Група', 'date'=>'Дата', 'pages'=>'Страници', 'issues'=>'За преглед', 'missing'=>'С пропуски',
        'duplicates'=>'С повторения', 'object'=>'Запис', 'author'=>'Автор', 'version'=>'Версии', 'note'=>'Промяна',
        'before'=>'Преди', 'after'=>'След', 'referrals'=>'Реферирания', 'previous'=>'Предходен период');
    const FIELDS = array('view','from','to','comparison','page','query','channel');
    const CHANNELS = array('google'=>'Google', 'search'=>'Друга търсачка', 'referral'=>'Препратка',
        'internal'=>'Вътрешен', 'direct'=>'Неизвестен');


    public static function fields($form)
    {
        $form->FLD('view', 'varchar(20)', 'caption=Справка,mandatory,silent,after=seoSiteId,single=none,removeAndRefreshForm=query|page|channel|comparison');
        $form->setOptions('view', seo_Analytics::views());
        if ($form instanceof core_Form) $form->setDefault('view', 'inventory');
        $form->FLD('query', 'varchar(255)', 'caption=Търсене в съдържанието,after=view');
        $form->FLD('page', 'varchar(1800)', 'caption=Страница,after=query,hint=Адрес или път на страница за подробна история или съдържание');
        $form->FLD('from', 'date', 'caption=От,after=page,single=none');
        $form->FLD('to', 'date', 'caption=До,after=from,single=none');
        $form->FLD('comparison', 'enum(previous=Предходен период,year=Преди година)', 'caption=Сравнение,after=to,maxRadio=0');
        $form->FLD('channel', 'varchar(16)', 'caption=Източник,after=comparison');
        $form->setOptions('channel', array(''=>'') + self::CHANNELS);
    }


    public static function filters($view)
    {
        if ($view === 'changes') return array('view', 'from', 'to', 'page');
        if ($view === 'history' || $view === 'searches') return array('view', 'from', 'to');
        if ($view === 'landing' || $view === 'referrals') return array('view', 'from', 'to', 'channel', 'comparison');

        return array('view', 'page', 'query');
    }


    public static function options($rec)
    {
        $fields = self::filters($rec->view ?? 'inventory');

        return array_filter(array_intersect_key((array) $rec, array_flip($fields)), function ($v) { return $v !== null && $v !== ''; });
    }


    private static function escape($text)
    {
        return core_ET::escape(htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }


    private static function servesDefault($domainId)
    {
        if (PHP_SAPI === 'cli' || empty($_SERVER['HTTP_HOST']) || empty($_SERVER['SERVER_NAME'])
            || core_Cron::getCurrentRec() || Mode::is('readOnly') || Mode::is('printing') || Mode::is('pdf')) return false;
        $current = strtolower((string) parse_url('http://' . $_SERVER['HTTP_HOST'], PHP_URL_HOST));
        if (!$current || $current !== strtolower($_SERVER['SERVER_NAME'])) return false;
        foreach (cms_Domains::findPublicDomainRecs() as $domain) {
            if ((int) $domain->id === $domainId && $domain->domain === 'localhost' && $domain->state === 'active') return true;
        }

        return false;
    }


    private static function contentTable($rows, $domainId)
    {
        $canLinkPath = null;
        $table = '<table class="listTable seo-content"><thead><tr>';
        foreach (array('Страница','Заглавие и описание','За преглед') as $label) {
            $table .= '<th>' . self::escape(tr($label)) . '</th>';
        }
        $table .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $title = self::escape($row['name'] ?: $row['key']);
            if ($row['object'] && !Mode::is('readOnly')) {
                list($class, $id) = explode(':', $row['object']);
                $id = (int) $id;
                if (in_array($class, array('cms_Articles','blogm_Articles'), true) && $class::haveRightFor('changerec', $id)) {
                    $title = ht::createLink($title, array($class, 'changeFields', $id, 'ret_url'=>true));
                } elseif ($class::haveRightFor('edit', $id)) {
                    $title = ht::createLink($title, array($class, 'edit', $id, 'ret_url'=>true));
                }
            }
            $info = array_filter(array($row['type'], $row['menu']));
            $addr = self::escape(rawurldecode(parse_url($row['key'], PHP_URL_PATH)));
            $link = $row['key'];
            if ($link[0] === '/') {
                if ($canLinkPath === null) $canLinkPath = self::servesDefault($domainId);
                if (!$canLinkPath) $link = null;
            }
            $table .= '<tr><td><strong>' . $title . '</strong><br><small>' . self::escape(implode(' · ', $info)) . '</small><br>'
                . ($link ? ht::createLink($addr, $link, false, array('target'=>'_blank','rel'=>'noopener')) : $addr) . '</td>';
            $text = $row['hasTextField']
                ? 'В текста: ' . (int) $row['words'] . ' думи · ' . (int) $row['links'] . ' връзки · ' . (int) $row['images'] . ' изображения'
                : 'Източникът не подава текст';
            $table .= '<td><b>' . self::escape($row['title'] ?: '—') . '</b><br>' . self::escape($row['description'] ?: '—')
                . '<br><small>Заглавие: ' . self::escape($row['titleOrigin']) . ' · Описание: ' . self::escape($row['origin'])
                . '<br>' . $text . '</small></td>';
            $table .= '<td>' . self::escape($row['issues'] ?: '—') . '</td></tr>';
        }

        return $table . '</tbody></table>';
    }


    /** A public link for the visitor's query and a separate, unlogged count on demand. */
    private static function searchesTable($result, $reportId)
    {
        $check = Request::get('seoCheck', 'varchar');
        $live = !Mode::is('readOnly') && !Mode::is('printing') && !Mode::is('pdf');
        $table = '<table class="listTable seo-searches"><thead><tr><th>' . tr('Търсен израз') . '</th><th>' . tr('Търсения')
            . '</th><th>' . tr('Намерени сега') . '</th></tr></thead><tbody>';
        $local = null;
        foreach ($result['rows'] as $row) {
            $term = self::escape($row['key']);
            $link = $row['url'];
            if ($link && $link[0] === '/') {
                if ($local === null) $local = self::servesDefault($result['domainId']);
                if (!$local) $link = null;
            }
            if ($link) $term = ht::createLink($term, $link, false, array('target'=>'_blank', 'rel'=>'noopener noreferrer'));
            $key = md5($reportId . '|' . $result['siteId'] . '|' . $row['key']);
            $cell = '—';
            if ($live && $row['url']) {
                if ($check === $key) {
                    try {
                        $now = seo_Analytics::compare($result['siteId'], array('view'=>'searches', 'query'=>$row['key'], 'limit'=>1));
                        $cell = (string) $now['foundNow'];
                        if ($now['effectiveQuery'] !== $row['key']) $cell .= ' · ' . self::escape($now['effectiveQuery']);
                    } catch (core_exception_Redirect $e) {
                        throw $e;
                    } catch (Throwable $e) {
                        reportException($e);
                        $cell = tr('Неуспешна проверка');
                    }
                } else {
                    $url = getCurrentUrl();
                    $url['seoCheck'] = $key;
                    $url['#'] = 'seo' . $key;
                    $cell = ht::createLink(tr('Провери'), $url);
                }
            }
            $table .= '<tr id="seo' . $key . '"><td>' . $term . '</td><td class="aright">'
                . (int) $row['searches'] . '</td><td>' . $cell . '</td></tr>';
        }

        return $table . '</tbody></table>';
    }


    public static function render($id, $params, $reportId = null)
    {
        try {
            $pager = cls::get('core_Pager', array('itemsPerPage'=>50, 'exactPaging'=>true));
            $pager->setPageVar('frame2_Reports', $reportId);
            $result = seo_Analytics::compare($id, $params, $pager);
        } catch (LogicException $e) {
            return new core_ET('<p>' . self::escape($e->getMessage()) . '</p>');
        }
        $tpl = new core_ET('<div class="seo-report">[#SUMMARY#]<div style="overflow-x:auto">[#TABLE#]</div>[#NAV#]</div>');
        $tpl->push('seo/css/reports.css', 'CSS');
        $tpl->append('<b>' . self::escape($result['site']) . ' · ' . self::escape(tr(seo_Analytics::VIEWS[$result['view']])) . '</b>', 'SUMMARY');
        if (isset($result['pages'])) {
            $tpl->append('<p><b>Страници в CMS: ' . $result['pages'] . '</b> · За преглед: ' . $result['issues']
                . ' · ' . self::escape($result['coverage']) . '</p>', 'SUMMARY');
            $tpl->append('<p>Без заглавие: ' . $result['missingTitle'] . ' · Без описание: ' . $result['missingDescription']
                . ' · С описание от домейна: ' . $result['domainDescription']
                . '<br>Страници с повтарящо се заглавие: ' . $result['duplicateTitle']
                . ' · С повтарящо се описание: ' . $result['duplicateDescription']
                . ' · С еднакъв адрес: ' . $result['duplicateUrl'] . '</p>', 'SUMMARY');
            if ($result['unsupported']) $tpl->append('<p>Без опис на страници — ' . self::escape(implode(', ', $result['unsupported'])) . '</p>', 'SUMMARY');
        } elseif (isset($result['metric'])) {
            $metric = tr(self::COLUMNS[$result['metric']]);
            $comparison = $result['comparable'] ? 'Сравнение с ' . $result['previousFrom'] . ' – ' . $result['previousTo']
                : 'Без сравнение. ' . self::escape($result['previousCoverage']);
            $tpl->append('<p><b>' . self::escape($metric) . '</b> · ' . $result['from'] . ' – ' . $result['to']
                . ' · ' . $comparison . '<br>' . self::escape($result['coverage']) . '</p>', 'SUMMARY');
        } else {
            $tpl->append('<p>' . $result['from'] . ' – ' . $result['to'] . '</p>', 'SUMMARY');
        }
        if (!$result['rows']) {
            $tpl->append('<p>' . tr('Няма налични редове за този избор') . '</p>', 'SUMMARY');
            return $tpl;
        }
        if ($result['view'] === 'searches') {
            $tpl->append('<p>' . tr('Търсенията са от дневника. „Провери“ показва колко резултата би видял посетителят сега.') . '</p>', 'SUMMARY');
            $tpl->append(self::searchesTable($result, $reportId), 'TABLE');
        } elseif (in_array($result['view'], array('inventory','opportunities'), true)) {
            $tpl->append(self::contentTable($result['rows'], $result['domainId']), 'TABLE');
        } else {
            $keys = array();
            foreach ($result['rows'] as $row) $keys += $row;
            $columns = array_intersect_key(self::COLUMNS, $keys);
            if (isset($columns['key'])) {
                $columns['key'] = array('changes'=>'Страница', 'landing'=>'Ресурс', 'referrals'=>'Източник', 'menu'=>'Меню')[$result['view']] ?? 'Група';
            }
            $table = '<table class="listTable"><thead><tr>';
            foreach ($columns as $label) $table .= '<th>' . self::escape(tr($label)) . '</th>';
            $table .= '</tr></thead><tbody>';
            foreach ($result['rows'] as $row) {
                $table .= '<tr>';
                foreach ($columns as $field=>$label) {
                    $value = $row[$field] ?? '—';
                    if ($field === 'key' && $result['view'] === 'referrals') $value = self::CHANNELS[$value] ?? $value;
                    $min = $field === 'key' ? 'min-width:9em;' : '';
                    $table .= '<td style="' . $min . 'overflow-wrap:anywhere;max-width:36em">' . self::escape($value) . '</td>';
                }
                $table .= '</tr>';
            }
            $tpl->append($table . '</tbody></table>', 'TABLE');
        }
        $tpl->append($pager->getHtml(), 'NAV');

        return $tpl;
    }
}
