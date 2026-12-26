<?php


/**
 * Контекстът на въпрос към Аида: документът, нишката или папката, от които потребителят пита
 * (бутоните „Аида“ в документа и под списъка на папката), или запис на друг мениджър
 * (objectClassId + objectId) от бутон на пакета му. Идентификаторите от заявката се
 * проверяват срещу правата на питащия (verify()) и се пазят в хода; на модела се описват
 * текстово (describe()) с проверените стойности и идентификаторите, които инструментите
 * приемат; на потребителя се показват като връзка (getLink()).
 *
 * @category  bgerp
 * @package   ai
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_DialogContext
{
    /** Името на началната нишка или папка се показва само при текущ достъп до нея. */
    public static function getOriginLink($context, $userId)
    {
        $context = (array) $context;
        try {
            if (!empty($context['threadId'])) {
                $thread = doc_Threads::fetch((int) $context['threadId'], '*', false);
                if ($thread && doc_Threads::haveRightFor('single', $thread, $userId)
                    && !ai_DialogExtras::isSecretFolder($thread->folderId ?? null)) {
                    $title = self::plain(doc_Threads::getThreadTitle($thread));

                    return tr('Нишка') . ': ' . ht::createLink(type_Varchar::escape(str::limitLen($title, 50)),
                        array('doc_Containers', 'list', 'threadId' => (int) $context['threadId']), false,
                        array('title' => '|*' . type_Varchar::escape($title)));
                }
            }
            if (!empty($context['folderId'])) {
                $folder = doc_Folders::fetch((int) $context['folderId'], '*', false);
                if ($folder && doc_Folders::haveRightFor('single', $folder, $userId)
                    && ($folder->access ?? null) !== 'secret') {
                    return tr('Папка') . ': ' . doc_Folders::getLink((int) $context['folderId'], 50,
                        array('title' => '|*' . type_Varchar::escape($folder->title ?? '')));
                }
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Липсващ обект не трябва да скрива останалите разговори.
        }

        return '';
    }


    /** Началният контекст на една страница с вече проверени за достъп разговори. */
    public static function getOriginLinks($dialogIds, $userId)
    {
        $result = array();
        foreach (self::getOriginContexts($dialogIds) as $dialogId => $context) {
            $result[$dialogId] = self::getOriginLink($context, $userId);
        }

        return $result;
    }


    /** Контекстът на първия въпрос, само за вече проверени за достъп разговори. */
    protected static function getOriginContexts($dialogIds)
    {
        if (!$dialogIds) return array();

        $query = ai_DialogTurns::getQuery();
        $query->in('dialogId', $dialogIds);
        $query->where('#no = 1');
        $query->show('dialogId,context');
        $result = array();
        while ($turn = $query->fetch()) {
            $result[(int) ($turn->dialogId ?? 0)] = (array) ($turn->context ?? array());
        }

        return $result;
    }


    /** Copy the verified first question's context, never subsequent tool references. */
    public static function applyOrigin($dialog, $context)
    {
        foreach (array('containerId', 'threadId', 'folderId') as $key) {
            $dialog->{'origin' . ucfirst($key)} = (int) ($context[$key] ?? 0) ?: null;
        }
    }


    /** Starting scope; document matches take priority within the same thread. */
    public static function filterByOrigin($query, $context)
    {
        $containerId = (int) ($context['containerId'] ?? 0);
        $threadId = (int) ($context['threadId'] ?? 0);
        $folderId = (int) ($context['folderId'] ?? 0);
        if ($threadId) {
            $query->where(array('#originThreadId = [#1#]', $threadId));
        } elseif ($containerId) {
            $query->where(array('#originContainerId = [#1#]', $containerId));
        } elseif ($folderId) {
            $query->where(array('#originFolderId = [#1#]', $folderId));
        } else {
            $query->where('1 = 2');
        }
        if ($containerId) {
            $query->XPR('sameOriginDocument', 'int', "CASE WHEN #originContainerId = {$containerId} THEN 1 ELSE 0 END");
            $query->orderBy('sameOriginDocument', 'DESC');
        }
    }


    /** A bounded list shared by the welcome form and the initial model context. */
    public static function getRecentDialogs($context, $limit = 6, $excludeDialogId = 0)
    {
        if (empty($context['containerId']) && empty($context['threadId']) && empty($context['folderId'])) return array();
        if (!ai_Dialogs::haveRightFor('list')) return array();
        // Workers can run after access has changed since the form was submitted.
        try {
            $context = self::verify($context);
        } catch (core_exception_Expect $e) {
            return array();
        }
        $userId = (int) core_Users::getCurrent();
        if ($userId <= 0) return array();
        $query = ai_Dialogs::getQuery();
        $query->where("#kind = 'chat'");
        $query->where("#state != 'rejected' OR #state IS NULL");
        $query->where("#createdBy = {$userId} OR LOCATE('|{$userId}|', #sharedUsers)");
        ai_Dialogs::restrictToVisible($query, $userId);
        self::filterByOrigin($query, $context);
        if ($excludeDialogId) $query->where(array('#id != [#1#]', (int) $excludeDialogId));
        ai_Dialogs::orderByLastQuestion($query);
        $query->orderBy('id', 'DESC');
        $query->show('id,kind,subject,createdBy,sharedUsers,state,originContainerId,lastMessagePreview');
        $query->limit(max(1, min(6, (int) $limit)));
        $result = array();
        while ($dialog = $query->fetch()) {
            if (ai_DialogComments::canReadDialog($dialog, $userId)) $result[$dialog->id] = $dialog;
        }

        return $result;
    }


    /**
     * Последните разговори за същия документ или нишка - справка за модела при първия въпрос
     *
     * @return array  [{dialogId, scope, subject, lastMessagePreview}]
     */
    public static function getRecentData($context, $excludeDialogId)
    {
        // A folder alone groups different topics and must not imply a continuation.
        if (empty($context['containerId']) && empty($context['threadId'])) return array();
        $items = array();
        foreach (self::getRecentDialogs($context, 5, $excludeDialogId) as $dialog) {
            $items[] = array('dialogId' => (int) $dialog->id,
                'scope' => !empty($context['containerId']) && (int) ($dialog->originContainerId ?? 0) === (int) $context['containerId'] ? 'same document' : 'same thread',
                'subject' => mb_substr((string) ($dialog->subject ?? ''), 0, 200, 'UTF-8'),
                'lastMessagePreview' => mb_substr((string) ($dialog->lastMessagePreview ?? ''), 0, 400, 'UTF-8'));
        }

        return $items;
    }


    /** Последните разговори във вече проверения контекст на формата за нов въпрос. */
    public static function renderRecentDialogs($context)
    {
        $threadId = (int) ($context['threadId'] ?? 0);
        $folderId = $threadId ? 0 : (int) ($context['folderId'] ?? 0);
        if ((!$threadId && !$folderId) || !ai_Dialogs::haveRightFor('list')) return '';

        $userId = core_Users::getCurrent();
        $dialogs = self::getRecentDialogs($context);
        if (!$dialogs) return '';
        $hasMore = count($dialogs) > 5;
        $dialogs = array_slice($dialogs, 0, 5, true);

        $origins = $folderId ? self::getOriginContexts(array_keys($dialogs)) : array();
        $groups = $threadLinks = array();
        foreach ($dialogs as $id => $dialog) {
            $originThreadId = (int) ($origins[$id]['threadId'] ?? 0);
            if (!$originThreadId) continue;
            if (!array_key_exists($originThreadId, $threadLinks)) {
                $threadLinks[$originThreadId] = '';
                if ((int) doc_Threads::fetchField($originThreadId, 'folderId') === $folderId) {
                    $threadLinks[$originThreadId] = self::getOriginLink(array('threadId' => $originThreadId), $userId);
                }
            }
            if ($threadLinks[$originThreadId] !== '') $groups[$originThreadId][] = $id;
        }

        $items = $rendered = array();
        foreach ($dialogs as $id => $dialog) {
            $subject = trim((string) ($dialog->subject ?? ''));
            if ($subject === '') $subject = tr('Разговор||Conversation');
            $items[$id] = '<li>' . ht::createLink(type_Varchar::escape(str::limitLen($subject, 80)),
                array('ai_Dialogs', 'single', $id, 'ret_url' => true), false,
                array('title' => '|*' . type_Varchar::escape($subject))) . '</li>';
        }
        $html = "<div class='aiChat-recentDialogs'><strong>"
            . tr($threadId ? 'Последни разговори в нишката||Recent conversations in this thread' : 'Последни разговори в папката||Recent conversations in this folder')
            . '</strong><ul>';
        foreach ($dialogs as $id => $dialog) {
            if (isset($rendered[$id])) continue;
            $originThreadId = (int) ($origins[$id]['threadId'] ?? 0);
            if (count($groups[$originThreadId] ?? array()) > 1) {
                $html .= '<li>' . $threadLinks[$originThreadId] . '<ul>';
                foreach ($groups[$originThreadId] as $groupId) {
                    $html .= $items[$groupId];
                    $rendered[$groupId] = true;
                }
                $html .= '</ul></li>';
            } else {
                $html .= $items[$id];
            }
        }
        $html .= '</ul>';
        if ($hasMore) {
            $url = array('ai_Dialogs', 'list', 'userId' => '', 'originOnly' => 1);
            $url[$threadId ? 'threadId' : 'folderId'] = $threadId ?: $folderId;
            $html .= ht::createLink('+ ' . tr('още||more'), $url);
        }

        return $html . '</div>';
    }


    /**
     * Ключовете на контекста
     */
    const KEYS = array('containerId', 'threadId', 'folderId', 'objectClassId', 'objectId');


    /**
     * Ориентир за следващия въпрос от панела. Без пълен URL и данни от редовете.
     * Каталогът на инструментите се проверява при изпращане, а не при всяко отваряне на списък.
     */
    public static function getPageContext()
    {
        $ctr = (string) Request::get('Ctr');
        $act = strtolower((string) Request::get('Act'));
        if (in_array($act, array('', 'default', 'list'), true)) {
            $keys = array('doc_threads' => 'folderId', 'doc_containers' => 'threadId');
            $key = $keys[strtolower($ctr)] ?? null;
            if (!$key) {
                if (!$ctr || !cls::load($ctr, true) || !cls::isSubclass($ctr, 'core_Manager')) return array();

                $type = get_class(cls::get($ctr));

                return self::withListFilter(array('listType' => $type), $type);
            }
            $id = Request::get($key, 'int');
        } elseif ($act === 'single' && ($recId = Request::get('id', 'int')) && cls::load($ctr, true)) {
            $mvc = cls::get($ctr);
            if (!($mvc instanceof core_Master)) return array();
            if (!$mvc->hasPlugin('doc_DocumentPlg')) {
                $classId = core_Classes::getId($mvc, true);

                return $classId ? array('objectClassId' => (int) $classId, 'objectId' => (int) $recId) : array();
            }
            $key = 'containerId';
            $id = $mvc->fetchField($recId, 'containerId');
        } else {
            return array();
        }

        $page = self::verifyPageHint(array($key => (int) $id));

        return isset($page['folderId']) ? self::withListFilter($page, 'doc_Threads') : $page;
    }


    /** Само приложените стойности от полетата на основния филтър, включително запомнените. */
    protected static function withListFilter($page, $type)
    {
        $form = Mode::get('pageListFilter');
        if (($form->mvc->className ?? null) !== $type || !empty($form->hide) || empty($form->showFields)) return $page;

        $ref = array('doc_Folders' => 'folderId', 'doc_Threads' => 'threadId', 'doc_Containers' => 'containerId');
        $filter = $references = $convert = array();
        $incomplete = false;
        foreach ($form->selectFields('', $form->showFields) as $name => $field) {
            if (($field->input ?? null) === 'hidden' || $field->type instanceof type_Password
                || preg_match('/password|passwd|secret|token|api_?key|^Cmd$|^ret_url$|^Rejected$/i', $name)) continue;
            // При търсене на папки doc_Folders не ограничава резултата до избраните потребители.
            if ($type === 'doc_Folders' && $name === 'users' && !empty($form->rec->search)) continue;
            $value = $form->rec->{$name} ?? null;
            if ($value === null || $value === '') {
                // Изрично изчистено поле може да замества непразен филтър по подразбиране.
                if (Request::get($name) !== null) $filter[$name] = '';
                continue;
            }
            if (!is_scalar($value)) {
                $incomplete = true;
                continue;
            }
            $filter[$name] = $value;
            // За тези типове стойността в rec се различава от входа на списъците за Аида.
            if ($field->type instanceof type_Users || $field->type instanceof type_Percent
                || $field->type instanceof type_Time || $field->type instanceof planning_type_Operators) {
                $convert[$name] = $field;
            }
            $mvc = $field->type->params['mvc'] ?? null;
            if (is_string($mvc) && isset($ref[$mvc])) $references[$name] = $ref[$mvc];
        }
        if ($convert) {
            $inputs = clone $form;
            $inputs->fields = $convert;
            $inputs->showFields = array_keys($convert);
            try {
                $filter = ai_DialogExtras::collectFormValues($inputs) + $filter;
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);
                $incomplete = true;
            }
        }
        if ($type === 'doc_Threads' && !empty($filter['documentClassId'])) {
            $filter['type'] = core_Classes::getName((int) $filter['documentClassId']);
            unset($filter['documentClassId']);
        }
        $selection = array();
        if ($incomplete) $selection['incomplete'] = true;
        if ($filter) $selection['filter'] = $filter;
        if (!empty($form->rec->Rejected)) $selection['rejected'] = true;
        if (!$selection) return $page;
        if ($references) $selection['references'] = $references;

        // Филтърът пътува през браузъра. Обвързваме го с потребителя и конкретния изглед.
        $json = json_encode($selection, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!$json || strlen($json) > 4096) $json = '{"incomplete":true}';
        $page['selection'] = str::addHash(base64_encode($json), 32, self::selectionKey($page));

        return $page;
    }


    protected static function selectionKey($page)
    {
        return 'ai.page.' . core_Users::getCurrent() . '.' . ($page['listType'] ?? ('#F' . $page['folderId'])) . '.';
    }


    /** При смяна на правата не показваме недостъпни обекти и не твърдим, че списъкът е точен. */
    protected static function listSelection($page)
    {
        if (!is_string($page['selection']) || strlen($page['selection']) > 5600) return array();
        $encoded = str::checkHash($page['selection'], 32, self::selectionKey($page));
        if ($encoded === false) return array();
        $selection = json_decode(base64_decode($encoded, true), true);
        foreach ($selection['references'] ?? array() as $name => $key) {
            $value = $selection['filter'][$name];
            $ids = is_numeric($value) ? array($value) : keylist::toArray($value);
            if (count($ids) > 30) return array('incomplete' => true);
            foreach ($ids as $id) {
                if (!self::verifyPageHint(array($key => (int) $id))) return array('incomplete' => true);
            }
        }
        unset($selection['references']);

        return $selection;
    }


    /**
     * Непозната или вече недостъпна страница не пречи на самия въпрос.
     * Без производни папки и нишки или параметри извън филтъра.
     */
    protected static function verifyPageHint($page, &$selection = null)
    {
        if (!is_array($page) || !$page) return array();
        try {
            $hint = array();
            if (isset($page['listType'])) {
                $type = $page['listType'];
                // Папките имат собствен списък за Аида.
                if (is_string($type) && ($type === 'doc_Folders' || ai_DialogExtras::canListType($type))
                    && cls::get($type)->haveRightFor('list')) {
                    $hint = array('listType' => $type);
                }
            } elseif (isset($page['objectClassId'], $page['objectId'])) {
                $classId = $page['objectClassId'];
                $id = $page['objectId'];
                if (is_int($classId) && is_int($id) && $classId > 0 && $id > 0 && ($class = core_Classes::getName($classId))
                    && ai_DialogExtras::canReadRecordType($class)) {
                    return self::verify(array('objectClassId' => $classId, 'objectId' => $id));
                }
            } else {
                foreach (array('containerId', 'threadId', 'folderId') as $key) {
                    if (!isset($page[$key])) continue;
                    if (!is_int($page[$key]) || $page[$key] <= 0) return array();
                    $verified = self::verify(array($key => $page[$key]));
                    $hint = array($key => $verified[$key]);
                    break;
                }
            }
            if (isset($page['selection']) && (isset($hint['listType']) || isset($hint['folderId']))) {
                $hint['selection'] = $page['selection'];
                $selection = self::listSelection($hint);
                if (!$selection) return array();
            }

            return $hint;
        } catch (core_exception_Expect $e) {
            // Достъпът до подсказката е независим от правото за разговор.
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
        }

        return array();
    }


    /** Страницата, от която е въпросът: идентификаторът ѝ и приложените филтри (selection) */
    protected static function getPageData($page)
    {
        $page = self::verifyPageHint($page, $selection);
        if (!$page) return null;
        $item = array('type' => 'page');
        if (isset($page['listType'])) {
            $item['list'] = $page['listType'];
        } elseif (isset($page['objectClassId'])) {
            $item['record'] = array('type' => core_Classes::getName($page['objectClassId']), 'id' => $page['objectId']);
        } elseif (isset($page['containerId'])) {
            $item['handle'] = '#' . ltrim(doc_Containers::getDocument($page['containerId'])->getHandle(), '#');
        } elseif (isset($page['threadId'])) {
            $item['threadId'] = $page['threadId'];
        } else {
            $item['folderId'] = $page['folderId'];
        }
        if ($selection) $item['selection'] = $selection;

        return $item;
    }


    /**
     * Максимална дължина на пренесения контекст от предишен разговор (знаци)
     */
    const HANDOVER_MAX_LEN = 30000;


    /**
     * Контекстът от заявката (бутон „Аида“) - само проверени идентификатори
     *
     * @return array
     */
    public static function fromRequest()
    {
        $context = array();
        foreach (self::KEYS as $key) {
            if ($value = (int) Request::get($key, 'int')) {
                $context[$key] = $value;
            }
        }
        $page = Request::get('aidaPage');
        if (!$context && is_string($page) && strlen($page) <= 6000 && !Request::get('answerTo', 'int')) {
            $context['pageHint'] = json_decode($page, true, 3);
        }

        return self::verify($context);
    }


    /**
     * Проверява контекста срещу правата на текущия потребител и връща само проверените
     * идентификатори. Документът трябва да е достъпен (иначе грешка); нишката и папката му се
     * вземат от него, не от заявката, и влизат само ако са достъпни. Нишка или папка без
     * документ трябва да са достъпни (иначе грешка); папката на нишката се допълва.
     *
     * @param array|null $context
     *
     * @return array
     */
    public static function verify($context)
    {
        $context = (array) $context;
        if (!ai_DialogExtras::allowsContext($context)) error('403 Аида няма достъп до този контекст');
        $res = array();
        $derived = array();

        $containerId = (int) ($context['containerId'] ?? 0);
        if ($containerId > 0) {
            $cRec = doc_Containers::fetch($containerId, '*', false);
            if (!$cRec || empty($cRec->docClass) || empty($cRec->docId)) {
                error('Липсва документ');
            }
            if (!doc_Containers::getDocument($cRec)->haveRightFor('single')) {
                error('Нямате достъп до документа');
            }
            $res['containerId'] = $containerId;
            $derived['threadId'] = (int) ($cRec->threadId ?? 0);
            $derived['folderId'] = (int) ($cRec->folderId ?? 0);
        }

        $threadId = isset($derived['threadId']) ? $derived['threadId'] : (int) ($context['threadId'] ?? 0);
        if ($threadId > 0) {
            $tRec = doc_Threads::fetch($threadId, '*', false);
            $allowed = $tRec && doc_Threads::haveRightFor('single', $tRec);
            if (!$allowed && !isset($derived['threadId'])) {
                error($tRec ? 'Нямате достъп до нишката' : 'Липсва нишка');
            }
            if ($allowed) {
                $res['threadId'] = $threadId;
                if (!isset($derived['folderId'])) {
                    $derived['folderId'] = (int) ($tRec->folderId ?? 0);
                }
            }
        }

        $folderId = isset($derived['folderId']) ? $derived['folderId'] : (int) ($context['folderId'] ?? 0);
        if ($folderId > 0) {
            $fRec = doc_Folders::fetch($folderId, '*', false);
            $allowed = $fRec && doc_Folders::haveRightFor('single', $fRec);
            if (!$allowed && !isset($derived['folderId'])) {
                error($fRec ? 'Нямате достъп до папката' : 'Липсва папка');
            }
            if ($allowed) {
                $res['folderId'] = $folderId;
            }
        }

        if (!empty($context['objectClassId']) || !empty($context['objectId'])) {
            $object = self::object($context);
            if (!$object) {
                error('Обектът липсва или нямате достъп до него');
            }
            $res['objectClassId'] = (int) $context['objectClassId'];
            $res['objectId'] = (int) ($object->rec->id ?? 0);
        }

        if (!$res && !empty($context['pageHint']) && ($hint = self::verifyPageHint($context['pageHint']))) {
            $res['pageHint'] = $hint;
        }

        $domain = self::domain($context);
        if ($domain) {
            $res['domainId'] = (int) $domain->id;
        }

        $ownCompany = self::ownCompany($context);
        if ($ownCompany) {
            $res['ownCompanyId'] = (int) $ownCompany->id;
        }

        // Пренесеното от предишен разговор: текст за модела, който не се показва
        $handover = trim((string) ($context['handover'] ?? ''));
        if ($handover !== '') {
            $res['handover'] = mb_substr($handover, 0, self::HANDOVER_MAX_LEN);
        }

        return $res;
    }


    /**
     * Провереният контекст като данни: само това, до което потребителят има достъп. Текста към модела
     * съставя ai_DialogEngine. Празен масив без контекст или без достъп
     *
     * @param array|null $context
     *
     * @return array  Елементи с type: handover, object, document, thread, domain, ownCompany, folder, page
     */
    public static function getData($context)
    {
        if (!ai_DialogExtras::allowsContext($context)) return array();
        $context = (array) $context;
        $items = array();
        if (!empty($context['handover'])) {
            $items[] = array('type' => 'handover', 'text' => $context['handover']);
        }
        try {
            if ($object = self::object($context)) {
                $mvc = $object->mvc;
                $id = (int) ($object->rec->id ?? 0);
                $item = array('type' => 'object', 'kind' => self::plain(tr($mvc->singleTitle ?? $mvc->title ?? '')), 'id' => $id,
                    'title' => self::plain($mvc->getTitleById($id)));
                if (method_exists($mvc, 'getAiContext')) {
                    $item['hints'] = self::plain($mvc->getAiContext($object->rec));
                }
                if (($mvc instanceof crm_Companies || $mvc instanceof crm_Persons) && !empty($object->rec->folderId) && empty($context['threadId']) && empty($context['containerId'])) {
                    $item['notes'] = ai_DialogExtras::getFolderNotes($object->rec->folderId);
                }
                $items[] = $item;
            }
            if (!empty($context['containerId']) && class_exists('doc_Containers')) {
                $doc = doc_Containers::getDocument((int) $context['containerId']);
                if ($doc->haveRightFor('single')) {
                    $inst = $doc->getInstance();
                    $rec = $doc->rec();
                    $row = $doc->getDocumentRow();
                    $handle = '#' . ltrim((string) $doc->getHandle(), '#');
                    $item = array('type' => 'document', 'handle' => $handle, 'hasNotes' => ai_DialogExtras::hasNotes($handle),
                        'kind' => self::plain(tr($inst->singleTitle ?? $inst->title ?? '')));
                    if (!empty($row->title)) {
                        $item['title'] = self::plain($row->title);
                    }
                    if (!empty($rec->state)) {
                        $item['state'] = self::plain($inst->getVerbal($rec, 'state'));
                    }
                    if (!empty($row->author)) {
                        $item['author'] = self::plain($row->author);
                    }
                    if (!empty($rec->createdOn)) {
                        $item['createdOn'] = substr((string) $rec->createdOn, 0, 16);
                    }
                    $items[] = $item;
                }
            }
            if (!empty($context['threadId']) && class_exists('doc_Threads')) {
                $tRec = doc_Threads::fetch((int) $context['threadId'], '*', false);
                if ($tRec && doc_Threads::haveRightFor('single', $tRec)) {
                    $items[] = array('type' => 'thread', 'id' => (int) $tRec->id, 'title' => self::plain(doc_Threads::getThreadTitle($tRec, true)),
                        'hasNotes' => ai_DialogExtras::hasNotes('thread:' . (int) $tRec->id), 'documents' => (int) ($tRec->allDocCnt ?? 0));
                }
            }
            if ($domain = self::domain($context)) {
                $items[] = array('type' => 'domain', 'id' => (int) $domain->id, 'name' => self::plain(($domain->domain ?? '') . ', ' . ($domain->lang ?? '')));
            }
            if ($ownCompany = self::ownCompany($context)) {
                $company = crm_Companies::fetch($ownCompany->companyId ?? 0, '*', false);
                $items[] = array('type' => 'ownCompany', 'name' => self::plain($company->name ?? ''), 'folderId' => (int) ($company->folderId ?? 0));
            }
            if (!empty($context['folderId']) && class_exists('doc_Folders')) {
                $fRec = doc_Folders::fetch((int) $context['folderId'], '*', false);
                if ($fRec && doc_Folders::haveRightFor('single', $fRec)) {
                    $item = array('type' => 'folder', 'id' => (int) $fRec->id, 'hasNotes' => ai_DialogExtras::hasNotes('#F' . $fRec->id),
                        'title' => self::plain(cls::get('doc_Folders')->getVerbal($fRec, 'title')));
                    try {
                        $item['kind'] = self::plain(tr(doc_Folders::getCover($fRec)->getInstance()->singleTitle ?? ''));
                    } catch (core_exception_Redirect $e) {
                        throw $e;
                    } catch (Throwable $e) {
                    }
                    $items[] = $item;
                }
            }
            if (!empty($context['pageHint']) && ($item = self::getPageData($context['pageHint']))) {
                $items[] = $item;
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
        }

        return $items;
    }


    /** Брифът на контрагента от папката на контекста; подава се веднъж, в началото на разговора */
    public static function describeBrief($context)
    {
        $context = (array) $context;
        if (empty($context['folderId']) || !ai_DialogExtras::allowsContext($context)) return '';
        try {
            // Разговор от картона на контрагента го има в getData()
            $object = self::object($context);
            if ($object && ($object->mvc instanceof crm_Companies || $object->mvc instanceof crm_Persons)
                && empty($context['threadId']) && empty($context['containerId'])) return '';

            return ai_DialogExtras::getCounterpartyNotes(array($context['folderId']), 1);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);

            return '';
        }
    }


    /**
     * Връзка към обекта на контекста за показване при въпроса: документът със заглавието си, иначе
     * папката; '' без контекст или без достъп
     *
     * @param array|null $context
     *
     * @return string
     */
    public static function getLink($context)
    {
        if (!ai_DialogExtras::allowsContext($context)) return '';
        $context = (array) $context;
        try {
            if ($object = self::object($context)) {
                $id = (int) ($object->rec->id ?? 0);

                return (string) ht::createLink($object->mvc->getTitleById($id), array($object->mvc, 'single', $id));
            }
            if (!empty($context['containerId']) && class_exists('doc_Containers')) {
                $doc = doc_Containers::getDocument((int) $context['containerId']);
                if ($doc->haveRightFor('single')) {

                    $link = (string) $doc->getLink(false);

                    // Документ без заглавие - хендълът е по-добър от празна връзка
                    return trim(strip_tags($link)) !== '' ? $link : (string) $doc->getLink(0);
                }
            }
            if (!empty($context['threadId']) && empty($context['containerId'])) {
                return self::getOriginLink($context, null);
            }
            if (!empty($context['folderId']) && class_exists('doc_Folders') && doc_Folders::haveRightFor('single', (int) $context['folderId'])) {

                return (string) doc_Folders::getLink((int) $context['folderId'], 50,
                    array('title' => '|*' . type_Varchar::escape(doc_Folders::fetchField((int) $context['folderId'], 'title') ?? '')));
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
        }

        return '';
    }


    /**
     * Избраният в сесията на потребителя домейн на сайта (без автоматичния публичен)
     *
     * @return int|null
     */
    public static function getSessionDomainId()
    {
        $current = Mode::get('currentPlg_cms_Domains');

        return self::domain(array('domainId' => is_object($current) ? ($current->id ?? null) : null)) ? (int) $current->id : null;
    }


    /**
     * Домейнът от контекста, ако съществува и потребителят може да го избере
     *
     * @param array $context
     *
     * @return stdClass|null
     */
    protected static function domain($context)
    {
        $id = (int) ($context['domainId'] ?? 0);
        if ($id <= 0 || !cls::load('cms_Domains', true)) {

            return null;
        }
        $rec = cms_Domains::fetch($id, '*', false);

        return $rec && cms_Domains::haveRightFor('select', $rec) ? $rec : null;
    }


    /**
     * Избраната в сесията на потребителя „Наша фирма“ (holding) - записът в holding_Companies
     *
     * @return int|null
     */
    public static function getSessionOwnCompanyId()
    {
        $current = Mode::get('currentPlg_holding_Companies');
        $id = is_object($current) ? (int) ($current->id ?? 0) : 0;

        return self::ownCompany(array('ownCompanyId' => $id)) ? $id : null;
    }


    /**
     * Нашата фирма от контекста, ако пакетът holding е инсталиран, тя е активна и потребителят може да я избере
     *
     * @param array $context
     *
     * @return stdClass|null
     */
    protected static function ownCompany($context)
    {
        $id = (int) ($context['ownCompanyId'] ?? 0);
        if ($id <= 0 || !class_exists('holding_Companies') || !core_Packs::isInstalled('holding')) {

            return null;
        }
        $rec = holding_Companies::fetch($id, '*', false);

        return $rec && ($rec->state ?? null) === 'active' && holding_Companies::haveRightFor('select', $rec) ? $rec : null;
    }


    /**
     * Обектът от контекста (objectClassId + objectId) на произволен мениджър, ако е достъпен.
     * Мениджърът може да добави указания за модела с getAiContext($rec)
     *
     * @param array $context
     *
     * @return stdClass|null - mvc и rec
     */
    protected static function object($context)
    {
        $classId = (int) ($context['objectClassId'] ?? 0);
        $id = (int) ($context['objectId'] ?? 0);
        $class = $classId > 0 ? core_Classes::getName($classId) : null;
        if ($id <= 0 || !$class || !cls::load($class, true) || !cls::isSubclass($class, 'core_Manager')) {

            return null;
        }

        $mvc = cls::get($class);
        $rec = $mvc->fetch($id, '*', false);

        return $rec && $mvc->haveRightFor('single', $rec) ? (object) array('mvc' => $mvc, 'rec' => $rec) : null;
    }


    /** Текст без HTML, на един ред */
    protected static function plain($text)
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8')));
    }
}
