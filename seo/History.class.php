<?php


/** Read existing CMS revisions and domain actions without maintaining a parallel log. */
class seo_History
{
    const FIELDS = array('title'=>'Заглавие', 'vid'=>'Адрес', 'seoTitle'=>'SEO заглавие',
        'seoDescription'=>'SEO описание', 'seoKeywords'=>'Ключови думи', 'body'=>'Текст');


    /** Only explicit public settings. Never return the serialized theme, keys or other plugin data. */
    const DOMAIN_FIELDS = array('domain'=>'Домейн', 'lang'=>'Език', 'theme'=>'Кожа', 'siteName'=>'Име на сайта',
        'siteAltNames'=>'Други имена', 'homeTitle'=>'Заглавие на началната страница', 'seoTitle'=>'Подпис в заглавията',
        'seoDescription'=>'SEO описание', 'seoKeywords'=>'Ключови думи', 'sitemap'=>'Карта на сайта', 'llmsTxt'=>'llms.txt',
        'mandatoryAgreeText'=>'Текст за съгласие', 'navigationPosition'=>'Навигация', 'searchPosition'=>'Търсачка',
        'colorPalette'=>'Цветова палитра', 'menuPosition'=>'Позиция на менюто', 'title'=>'Заглавие на банера',
        'subtitle'=>'Подзаглавие на банера', 'shared'=>'Споделяне', 'headerColor'=>'Цвят на заглавната част',
        'bannerBgColor'=>'Фон под банера', 'baseColor'=>'Основен цвят', 'activeColor'=>'Активен цвят',
        'bgColor'=>'Фон', 'titleColor'=>'Цвят на заглавието', 'innerColor'=>'Вътрешен цвят',
        'buttonEffect'=>'Ефект на бутоните', 'productHoverEffect'=>'Ефект при посочване на продукт',
        'imageRevealEffect'=>'Поява на изображенията', 'productRevealEffect'=>'Поява на продуктите',
        'fadeDelay'=>'Задържане на банера', 'fadeTransition'=>'Преход между банерите');

    const DOMAIN_FILES = array('favicon'=>'Икона', 'editFavicon'=>'Икона за редактиране', 'wrFiles'=>'Статични файлове',
        'nImg'=>'Банер за телефон', 'interframeImage'=>'Междинно изображение', 'colabImg'=>'Банер за партньори',
        'wImg1'=>'Банер 1', 'wImg2'=>'Банер 2', 'wImg3'=>'Банер 3', 'wImg4'=>'Банер 4',
        'wImg5'=>'Банер 5', 'wImg6'=>'Банер 6', 'wImg7'=>'Банер 7', 'wImg8'=>'Банер 8');


    public static function read($site, $page, $from, $to)
    {
        $objects = $rows = $domainEdits = array();
        foreach (seo_Content::scan($site)['rows'] as $row) {
            if ($page !== '' && $row['key'] !== $page) continue;
            list($class, $id) = explode(':', $row['object']) + array('', '');
            if (in_array($class, array('cms_Articles', 'blogm_Articles'), true) && $id) {
                $objects[$class][(int) $id] = $row['key'];
            }
        }
        if ($page !== '' && !$objects) throw new InvalidArgumentException('За този адрес няма публикувана статия с версии.');

        // Title is saved on each revision. Fetch the other values only for a specific page.
        $withDomain = $page === '' && cms_Domains::haveRightFor('single', $site->cmsDomainId);
        if ($withDomain) $objects['cms_Domains'][(int) $site->cmsDomainId] = 'Домейн';
        foreach ($objects as $class=>$urls) {
            $domain = $class === 'cms_Domains';
            $labels = $domain ? self::DOMAIN_FIELDS + self::DOMAIN_FILES : self::FIELDS;
            $fields = $domain || $page !== '' ? array_keys($labels) : array('title');
            foreach (array_chunk(array_keys($urls), 100) as $ids) {
                $logs = change_Log::getQuery();
                $logs->where('#docClass = ' . (int) $class::getClassId());
                $logs->in('docId', $ids);
                $logs->in('field', $fields);
                $logs->orderBy('id');
                $versions = array();
                while ($log = $logs->fetch()) {
                    foreach ((array) $log->value as $old) {
                        $version = change_Log::getVersionStr($old->version, $old->subVersion);
                        $versions[$log->docId][$version][$log->field] = $old;
                    }
                }
                if (!$versions) continue;
                $current = $class::getQuery();
                $current->in('id', array_keys($versions));
                if ($domain) {
                    $current->show('version,subVersion,changeModifiedBy,changeModifiedOn,form');
                    $current->show(implode(',', array_intersect($fields, array_keys(cls::get($class)->fields))));
                }
                while ($rec = $current->fetch()) {
                    if (!$class::haveRightFor('single', $rec)) {
                        if ($page !== '') throw new DomainException('Липсва достъп до историята на статията.');
                        continue;
                    }
                    if ($domain) {
                        foreach ($fields as $field) {
                            if (!property_exists($rec, $field)) $rec->{$field} = $rec->form->{$field} ?? null;
                        }
                    }
                    $revisions = self::revisions($versions[$rec->id], $rec, $from, $to, $domain || $page !== '', $labels);
                    foreach ($revisions as $revision) {
                        if ($domain) $domainEdits[$revision['date']][$revision['author']] = true;
                        $rows[] = array('key'=>$urls[$rec->id], 'object'=>$class . ':' . $rec->id) + $revision;
                    }
                }
            }
        }
        if ($withDomain) {
            $query = log_Data::getQuery();
            $query->where('#classCrc = ' . log_Classes::getClassCrc('cms_Domains'));
            $query->where('#objectId = ' . (int) $site->cmsDomainId);
            $query->where("#type = 'write'");
            $query->where('#time >= ' . dt::mysql2timestamp($from . ' 00:00:00'));
            $query->where('#time < ' . dt::mysql2timestamp(seo_Rules::shift($to, 1) . ' 00:00:00'));
            while ($log = $query->fetch()) {
                if (!log_Data::canViewUserLog($log->userId)) continue;
                $action = log_Actions::getActionFromCrc($log->actionCrc);
                $date = dt::timestamp2Mysql($log->time);
                $author = core_Users::getNick($log->userId);
                if (isset($domainEdits[$date][$author]) && in_array($action, array('Промяна', 'Променен от AI'), true)) continue;
                $rows[] = array('key'=>'Домейн', 'object'=>'cms_Domains:' . $site->cmsDomainId,
                    'date'=>$date, 'author'=>$author, 'note'=>$action);
            }
        }
        usort($rows, function ($a, $b) {
            return strcmp($b['date'], $a['date']) ?: strcmp($a['object'], $b['object']) ?: strnatcmp($b['version'] ?? '', $a['version'] ?? '');
        });

        return $rows;
    }


    /** change_Log stores the previous state. Attribute each edit to the following state. */
    private static function revisions($versions, $rec, $from, $to, $detail, $labels)
    {
        $anchor = array_key_first($labels);
        $rows = array();
        $next = $rec;
        $version = change_Log::getVersionStr($rec->version, $rec->subVersion);
        $author = $rec->changeModifiedBy ?? $rec->modifiedBy;
        $date = $rec->changeModifiedOn ?? $rec->modifiedOn;
        foreach (array_reverse($versions, true) as $previous=>$fields) {
            if (!isset($fields[$anchor])) continue;
            $old = (object) array_map(function ($item) { return $item->value; }, $fields);
            if (substr($date, 0, 10) >= $from && substr($date, 0, 10) <= $to) {
                $row = array('date'=>$date, 'author'=>core_Users::getNick($author),
                    'version'=>$previous . ' → ' . $version, 'note'=>$anchor === 'domain' ? 'Промяна на настройките на домейна' : 'Промяна на статия');
                if (!$detail) {
                    $rows[] = $row;
                } else {
                    $changes = 0;
                    foreach ($labels as $field=>$label) {
                        if (!property_exists($old, $field) || !property_exists($next, $field)) continue;
                        if ((string) $old->{$field} === (string) $next->{$field}) continue;
                        $row['note'] = $label;
                        $before = $old->{$field};
                        $after = $next->{$field};
                        if ($anchor === 'domain') {
                            $before = self::domainValue($field, $before);
                            $after = self::domainValue($field, $after);
                        }
                        $rows[] = $row + self::excerpts($before, $after);
                        ++$changes;
                    }
                    if (!$changes) $rows[] = $row;
                }
            }
            $next = $old;
            $version = $previous;
            $date = $fields[$anchor]->createdOn;
            $author = $fields[$anchor]->createdBy;
        }

        return $rows;
    }


    /** Имена вместо вътрешни идентификатори и манипулатори на файлове. */
    private static function domainValue($field, $value)
    {
        if ($value === null || $value === '') return '';
        if (isset(self::DOMAIN_FILES[$field])) {
            $file = fileman_Files::fetchByFh($value);

            return $file && fileman_Files::haveRightFor('single', $file) ? $file->name : 'Файл без достъп';
        }
        if ($field === 'shared') {
            return implode(', ', array_map(array('core_Users', 'getNick'), keylist::toArray($value)));
        }
        if ($field === 'theme') return core_Classes::fetchField((int) $value, 'title') ?: $value;

        return $value;
    }


    /** Keep the first edit visible even when two long articles start with the same text. */
    private static function excerpts($before, $after)
    {
        $before = (string) $before;
        $after = (string) $after;
        $i = 0;
        while (isset($before[$i], $after[$i]) && $before[$i] === $after[$i]) ++$i;
        $start = max(0, $i - 120);
        $excerpt = function ($text) use ($start) {
            $part = mb_strcut($text, $start, 1000, 'UTF-8');

            return ($start ? '…' : '') . $part . ($start + strlen($part) < strlen($text) ? '…' : '');
        };

        return array('before'=>$excerpt($before), 'after'=>$excerpt($after));
    }
}
