<?php


/**
 * Самостоятелна страница за разглеждане на файл - за партньорите.
 *
 * Само файлът, името му, връщане и сваляне. Служителите работят с пълния изглед.
 *
 * @category  bgerp
 * @package   fileman
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fileman_CleanView
{
    /**
     * Рендира страницата
     *
     * @param stdClass $data - подготвените данни за единичния изглед на файла
     *
     * @return core_ET
     */
    public static function render($data)
    {
        $rec = $data->rec;
        $data->currentTab = Request::get('currentTab');
        // Изгледът на файла има предимство пред таба по подразбиране на драйвера
        $data->bodyOnly = true;
        $body = fileman_Indexes::render($data);

        Mode::set('wrapper', 'page_Empty');
        $tpl = getTplFromFile('fileman/tpl/CleanView.shtml');
        $tpl->push('fileman/css/cleanView.css', 'CSS');
        $tpl->push('fileman/js/cleanView.js', 'JS');
        if ($body) {
            $tpl->append($body, 'BODY');
        }

        $name = core_ET::escape(core_Type::escape($rec->name ?? ''));
        if (!empty($rec->_version)) {
            $name .= ' (' . tr('версия') . ' ' . (int) $rec->_version . ')';
        }
        $tpl->replace($name, 'NAME');
        $tpl->prepend($name, 'PAGE_TITLE');

        $nav = self::getNavigation($rec);
        $tpl->replace(ht::createLink(tr('Назад||Back'), $nav['back'], false, array('class' => 'fileClean-back')), 'BACK');
        foreach (array('prev' => 'Предишен файл||Previous file', 'next' => 'Следващ файл||Next file') as $key => $title) {
            if (!empty($nav[$key])) {
                $tpl->append(ht::createLink($key == 'prev' ? '‹' : '›', $nav[$key], false, array('class' => 'fileClean-nav', 'title' => $title)), 'ACTIONS');
            }
        }
        // Собствените качени файлове могат да се преименуват
        if (empty($rec->_version) && fileman_Files::haveRightFor('editfile', $rec)) {
            $tpl->append(ht::createLink(tr('Преименуване'), array('fileman_Files', 'editFile', $rec->fileHnd, 'ret_url' => true), false, array('class' => 'fileClean-rename')), 'ACTIONS');
        }
        if (!fileman_Files::isDanger($rec, 0)) {
            $url = toUrl(array('fileman_Download', 'Download', 'fh' => $rec->fileHnd, 'forceDownload' => true));
            $tpl->append(ht::createLink(tr('Сваляне'), $url, false, array('class' => 'fileClean-download')), 'ACTIONS');
        }

        return $tpl;
    }


    /**
     * Откъде е отворен файлът и съседните му файлове в същия документ
     *
     * @param stdClass $rec
     *
     * @return array - back, prev, next
     */
    private static function getNavigation($rec)
    {
        $all = core_Cache::get('doc_Files', 'fileNavArr|' . core_Users::getCurrent());
        $nav = $all[$rec->_fileHnd ?? $rec->fileHnd] ?? array();
        $res = array('back' => array('Portal', 'Show'), 'prev' => $nav['prev'] ?? null, 'next' => $nav['next'] ?? null);

        if (!empty($nav['cid'])) {
            try {
                $doc = doc_Containers::getDocument($nav['cid']);
                if ($doc->haveRightFor('single')) {
                    $res['back'] = array($doc->getInstance(), 'single', $doc->that);
                }
            } catch (core_exception_Expect $e) {
                // Документът вече го няма - връщаме към портала
            }
        }

        return $res;
    }
}
