<?php


/** Read existing CMS revisions and domain actions without maintaining a parallel log. */
class seo_History
{
    const FIELDS = array('title'=>'Заглавие', 'vid'=>'Адрес', 'seoTitle'=>'SEO заглавие',
        'seoDescription'=>'SEO описание', 'seoKeywords'=>'Ключови думи', 'body'=>'Текст');


    public static function read($site, $page, $from, $to)
    {
        $articles = $rows = array();
        foreach (seo_Content::scan($site)['rows'] as $row) {
            if ($page !== '' && $row['key'] !== $page) continue;
            list($class, $id) = explode(':', $row['object']) + array('', '');
            if (in_array($class, array('cms_Articles', 'blogm_Articles'), true) && $id) {
                $articles[$class][(int) $id] = $row['key'];
            }
        }
        if ($page !== '' && !$articles) throw new InvalidArgumentException('За този адрес няма публикувана статия с версии.');

        // Title is saved on each revision. Fetch the other values only for a specific page.
        $fields = $page !== '' ? array_keys(self::FIELDS) : array('title');
        foreach ($articles as $class=>$urls) {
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
                while ($rec = $current->fetch()) {
                    if (!$class::haveRightFor('single', $rec)) {
                        if ($page !== '') throw new DomainException('Липсва достъп до историята на статията.');
                        continue;
                    }
                    $revisions = self::revisions($versions[$rec->id], $rec, $from, $to, $page !== '');
                    foreach ($revisions as $revision) {
                        $rows[] = array('key'=>$urls[$rec->id], 'object'=>$class . ':' . $rec->id) + $revision;
                    }
                }
            }
        }
        if ($page === '' && cms_Domains::haveRightFor('single', $site->cmsDomainId)) {
            $query = log_Data::getQuery();
            $query->where('#classCrc = ' . log_Classes::getClassCrc('cms_Domains'));
            $query->where('#objectId = ' . (int) $site->cmsDomainId);
            $query->where("#type = 'write'");
            $query->where('#time >= ' . dt::mysql2timestamp($from . ' 00:00:00'));
            $query->where('#time < ' . dt::mysql2timestamp(seo_Rules::shift($to, 1) . ' 00:00:00'));
            while ($log = $query->fetch()) {
                if (!log_Data::canViewUserLog($log->userId)) continue;
                $rows[] = array('key'=>'Домейн', 'object'=>'cms_Domains:' . $site->cmsDomainId,
                    'date'=>dt::timestamp2Mysql($log->time), 'author'=>core_Users::getNick($log->userId),
                    'note'=>log_Actions::getActionFromCrc($log->actionCrc));
            }
        }
        usort($rows, function ($a, $b) {
            return strcmp($b['date'], $a['date']) ?: strcmp($a['object'], $b['object']) ?: strnatcmp($b['version'] ?? '', $a['version'] ?? '');
        });

        return $rows;
    }


    /** change_Log stores the previous state. Attribute each edit to the following state. */
    private static function revisions($versions, $rec, $from, $to, $detail)
    {
        $rows = array();
        $next = $rec;
        $version = change_Log::getVersionStr($rec->version, $rec->subVersion);
        $author = $rec->changeModifiedBy ?? $rec->modifiedBy;
        $date = $rec->changeModifiedOn ?? $rec->modifiedOn;
        foreach (array_reverse($versions, true) as $previous=>$fields) {
            if (!isset($fields['title'])) continue;
            $old = (object) array_map(function ($item) { return $item->value; }, $fields);
            if (substr($date, 0, 10) >= $from && substr($date, 0, 10) <= $to) {
                $row = array('date'=>$date, 'author'=>core_Users::getNick($author),
                    'version'=>$previous . ' → ' . $version, 'note'=>'Промяна на статия');
                if (!$detail) {
                    $rows[] = $row;
                } else {
                    $changes = 0;
                    foreach (self::FIELDS as $field=>$label) {
                        if (!property_exists($old, $field) || !property_exists($next, $field)) continue;
                        if ((string) $old->{$field} === (string) $next->{$field}) continue;
                        $row['note'] = $label;
                        $rows[] = $row + self::excerpts($old->{$field}, $next->{$field});
                        ++$changes;
                    }
                    if (!$changes) $rows[] = $row;
                }
            }
            $next = $old;
            $version = $previous;
            $date = $fields['title']->createdOn;
            $author = $fields['title']->createdBy;
        }

        return $rows;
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
