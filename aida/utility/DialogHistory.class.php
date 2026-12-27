<?php


/**
 * Четене на собствените и изрично споделените разговори, на части
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DialogHistory
{
    const TEXT_BUDGET = 20000;
    const DIALOG_FIELDS = 'id,kind,subject,createdBy,createdOn,lastActivityOn,state,sharedUsers,parentDialogId,lastMessagePreview';

    /** Моделите с разговорите, ходовете и бележките */
    protected static $dialogs;
    protected static $turns;
    protected static $comments;


    /**
     * @param array $models класовете с разговорите, ходовете и бележките
     * @param array $params action, dialogId, messageId, search, includeRejected, cursor, limit, maxChars
     *
     * @return array данните или error и reason
     */
    public static function read($models, $params)
    {
        list(self::$dialogs, self::$turns, self::$comments) = $models;
        $action = $params['action'] ?? null;
        $allowed = array('action', 'cursor');
        if ($action === 'list') $allowed = array_merge($allowed, array('search', 'includeRejected', 'limit'));
        elseif ($action === 'read') $allowed = array_merge($allowed, array('dialogId', 'limit', 'maxChars'));
        elseif ($action === 'message') $allowed = array_merge($allowed, array('dialogId', 'messageId', 'maxChars'));
        else return self::error('invalid_parameters', 'action must be list, read or message.');
        if (array_diff(array_keys($params), $allowed)) return self::error('invalid_parameters', 'Unexpected parameters for this action.');
        $args = array('action' => $action);
        foreach (array('dialogId' => null, 'limit' => 20, 'maxChars' => $action === 'message' ? 8000 : 500) as $key => $default) {
            if (!in_array($key, $allowed, true)) continue;
            $value = $params[$key] ?? $default;
            $max = $key === 'limit' ? 50 : ($key === 'maxChars' ? self::TEXT_BUDGET : PHP_INT_MAX);
            if (!is_int($value) || $value < 1 || $value > $max) return self::error('invalid_parameters', "Invalid {$key}.");
            $args[$key] = $value;
        }
        if ($action === 'list') {
            $search = $params['search'] ?? '';
            $rejected = $params['includeRejected'] ?? false;
            if (!is_string($search) || mb_strlen($search, 'UTF-8') > 200 || !is_bool($rejected)) return self::error('invalid_parameters', 'Invalid search or includeRejected.');
            $args['search'] = trim($search);
            $args['includeRejected'] = $rejected;
        }
        if ($action === 'message') {
            $id = $params['messageId'] ?? '';
            if (!is_string($id) || !preg_match('/^(t[1-9][0-9]*:[qa]|c[1-9][0-9]*|t[1-9][0-9]*:ask)$/D', $id)) return self::error('invalid_parameters', 'Invalid messageId.');
            $args['messageId'] = $id;
        }
        $userId = (int) core_Users::getCurrent();
        if ($userId <= 0 || !core_Users::haveRole('ai', $userId)) return self::error('not_accessible', 'Conversation history is not accessible.');
        $cursor = $params['cursor'] ?? '';
        if (!is_string($cursor) || strlen($cursor) > 4096) return self::error('invalid_cursor', 'Invalid continuation.');
        $state = array();
        if ($cursor !== '') {
            $decoded = str::checkHash($cursor, 32, 'aida.dialogs.' . $userId);
            $state = $decoded === false ? null : json_decode(base64_decode($decoded, true) ?: '', true);
            if (!is_array($state) || ($state['args'] ?? null) !== $args || ($state['v'] ?? null) !== 1) return self::error('invalid_cursor', 'Use the returned continuation with the same arguments.');
        }
        if ($action === 'list') return self::listDialogs($args, $state);
        $dialog = self::$dialogs::fetch($args['dialogId'], self::DIALOG_FIELDS, false);
        // Human administrative access must never widen the personal retrieval scope.
        if (!self::$comments::canReadDialog($dialog, $userId)) return self::error('not_accessible', 'Conversation is missing or not accessible.');
        if ($action === 'message') return self::message($dialog, $args, $state);
        return self::messages($dialog, $args, $state);
    }

    protected static function error($code, $message)
    {
        return array('error' => $message, 'reason' => $code);
    }

    protected static function continuation($args, $state)
    {
        $state['v'] = 1;
        $state['args'] = $args;
        $args['cursor'] = str::addHash(base64_encode(json_encode($state)), 32, 'aida.dialogs.' . (int) core_Users::getCurrent());
        return $args;
    }

    protected static function person($id)
    {
        return array('id' => (int) $id, 'nick' => $id > 0 ? core_Users::getNick($id) : null);
    }

    protected static function header($dialog)
    {
        $shared = array();
        foreach ((array) keylist::toArray($dialog->sharedUsers ?? '') as $id) $shared[] = self::person($id);
        return array('dialogId' => (int) ($dialog->id ?? 0), 'subject' => $dialog->subject ?? '',
            'createdBy' => self::person($dialog->createdBy ?? 0), 'createdOn' => $dialog->createdOn ?? null,
            'lastActivityOn' => $dialog->lastActivityOn ?? null, 'state' => $dialog->state ?? null,
            'sharedWith' => $shared, 'url' => toUrl(array(self::$dialogs, 'single', $dialog->id ?? 0), 'absolute'));
    }

    protected static function listDialogs($args, $state)
    {
        $mvc = cls::get(self::$dialogs);
        $query = self::$dialogs::getQuery();
        $userId = (int) core_Users::getCurrent();
        $query->where("#kind = 'chat' AND (#createdBy = {$userId} OR LOCATE('|{$userId}|', #sharedUsers))");
        self::$dialogs::restrictToVisible($query, $userId);
        if (!$args['includeRejected']) $query->where("#state != 'rejected'");
        if ($args['search'] !== '') {
            $searchField = null;
            $mvc->invoke('BeforeApplyListSearch', array(&$searchField, $query, (object) $args));
            plg_Search::applySearch($args['search'], $query, $searchField);
        }
        if (isset($state['before'])) $query->where(array('#id < [#1#]', $state['before']));
        $query->show(self::DIALOG_FIELDS);
        $query->orderBy('id', 'DESC');
        $query->limit($args['limit'] + 1);
        $items = array();
        $lastId = null;
        $next = null;
        while ($rec = $query->fetch()) {
            if (count($items) >= $args['limit']) {
                $next = self::continuation($args, array('before' => $lastId));
                break;
            }
            $lastId = (int) ($rec->id ?? 0);
            if (!self::$comments::canReadDialog($rec, $userId)) continue;
            $item = self::header($rec);
            $preview = (string) ($rec->lastMessagePreview ?? '');
            $mvc->invoke('AfterPrepareHistoryPreview', array(&$preview, $rec));
            $item['preview'] = self::$dialogs::makePreview($preview, 200);
            if ($args['search'] !== '') $item['match'] = self::findExcerpt($lastId, $args['search']);
            $items[] = $item;
        }
        return array('dialogs' => $items, 'next' => $next);
    }

    /** Locate a literal search word in full source text; never label a fallback preview as a match. */
    protected static function findExcerpt($dialogId, $search)
    {
        $words = preg_split('/[^\p{L}\p{N}_]+/u', $search, -1, PREG_SPLIT_NO_EMPTY);
        $words = array_slice($words ?: array(), 0, 8);
        if (!$words) return null;
        foreach (array('question' => 'q', 'answer' => 'a') as $field => $part) {
            $before = null;
            do {
                $query = self::$turns::getQuery();
                $query->where(array('#dialogId = [#1#]', $dialogId));
                if ($before !== null) $query->where(array('#id < [#1#]', $before));
                $query->where("#{$field} IS NOT NULL AND #{$field} != ''");
                $query->show('id,' . $field);
                $query->orderBy('id', 'DESC');
                // Fetch the actual richtext field so its native type decompresses it.
                // Batches keep long conversations out of one buffered database result.
                $query->limit(20);
                $count = 0;
                while ($rec = $query->fetch()) {
                    $count++;
                    $before = (int) $rec->id;
                    $text = (string) ($rec->{$field} ?? '');
                    foreach ($words as $word) {
                        $position = mb_stripos($text, $word, 0, 'UTF-8');
                        if ($position !== false) {
                            return array('messageId' => 't' . $before . ':' . $part,
                                'text' => mb_substr($text, max(0, $position - 80), 200, 'UTF-8'));
                        }
                    }
                }
            } while ($count === 20);
        }
        return null;
    }

    protected static function lastRecord($class, $dialogId, $fields)
    {
        $query = $class::getQuery();
        $query->where(array('#dialogId = [#1#]', $dialogId));
        $query->show($fields);
        $query->orderBy('id', 'DESC');
        $query->limit(1);
        return $query->fetch();
    }

    protected static function messages($dialog, $args, $state)
    {
        if (!$state) {
            $turn = self::lastRecord(self::$turns, $args['dialogId'], 'id,state,finishedOn');
            $comment = self::lastRecord(self::$comments, $args['dialogId'], 'id');
            $state = array('turn' => (int) ($turn->id ?? 0), 'comment' => (int) ($comment->id ?? 0),
                'lastState' => $turn->state ?? null, 'lastFinished' => $turn->finishedOn ?? null);
        }
        // The last turn can still finish or be retried. Freeze its response boundary for this traversal.
        if (!empty($state['turn']) && !in_array($state['lastState'], array('pending', 'running'), true)) {
            $head = self::$turns::fetch($state['turn'], 'id,state,finishedOn', false);
            if (($head->state ?? null) !== $state['lastState'] || ($head->finishedOn ?? null) !== $state['lastFinished']) {
                return self::error('stale_cursor', 'The last exchange changed. Read the conversation again without a cursor.');
            }
        }
        $entries = array();
        foreach (array('q', 'a', 'ask', 'note') as $rank => $part) {
            $query = self::entryQuery($args['dialogId'], $part);
            $query->where(array('#id <= [#1#]', $part === 'note' ? $state['comment'] : $state['turn']));
            if (in_array($part, array('a', 'ask'), true) && in_array($state['lastState'], array('pending', 'running'), true)) {
                $query->where(array('#id < [#1#]', $state['turn']));
            }
            if (isset($state['after'])) {
                list($time, $lastRank, $id) = $state['after'];
                $sameTime = $rank > $lastRank ? '1 = 1' : ($rank === $lastRank ? '#id > ' . (int) $id : '1 = 2');
                $query->where(array("#entryOn > '[#1#]' OR (#entryOn = '[#1#]' AND ({$sameTime}))", $time));
            }
            $query->orderBy('entryOn', 'ASC');
            $query->orderBy('id', 'ASC');
            $query->limit($args['limit'] + 1);
            while ($rec = $query->fetch()) {
                $entry = self::entry($rec, $part, $dialog, 0, $args['maxChars']);
                $entry['_position'] = array($rec->entryOn ?? '', $rank, (int) ($rec->id ?? 0));
                $entries[] = $entry;
            }
        }
        usort($entries, function ($a, $b) { return $a['_position'] <=> $b['_position']; });
        $result = self::header($dialog);
        $result['messages'] = array();
        $result['next'] = null;
        $budget = self::TEXT_BUDGET;
        foreach ($entries as $entry) {
            $length = mb_strlen($entry['text'], 'UTF-8');
            if (count($result['messages']) >= $args['limit'] || $length > $budget) {
                $result['next'] = self::continuation($args, $state);
                break;
            }
            $state['after'] = $entry['_position'];
            unset($entry['_position'], $entry['_revision']);
            $budget -= $length;
            $result['messages'][] = $entry;
        }
        return $result;
    }

    /** Select native fields: richtext is compressed and cannot be sliced as text in SQL. */
    protected static function entryQuery($dialogId, $part)
    {
        $note = $part === 'note';
        $query = $note ? self::$comments::getQuery() : self::$turns::getQuery();
        $query->where(array('#dialogId = [#1#]', $dialogId));
        $query->show($note ? 'id,createdBy,sharedUsers,sharedViews' : 'id,createdBy,state,answerTo');
        $query->XPR('entryOn', 'datetime', in_array($part, array('a', 'ask'), true) ? 'COALESCE(#finishedOn, #startedOn, #createdOn)' : '#createdOn');
        $query->show('entryOn');
        if ($part === 'ask') {
            $query->where("#ask IS NOT NULL AND #ask != ''");
            $query->show('ask');
        } else {
            $field = $note ? 'body' : ($part === 'q' ? 'question' : 'answer');
            // Sharing-only entries have recipients and timestamps but no body.
            if (!$note) $query->where("#{$field} IS NOT NULL AND #{$field} != ''");
            $query->show($field);
        }
        if (in_array($part, array('a', 'ask'), true)) $query->where("#state NOT IN ('pending','running')");
        return $query;
    }

    protected static function entry($rec, $part, $dialog, $offset, $length)
    {
        $id = (int) ($rec->id ?? 0);
        $messageId = $part === 'note' ? 'c' . $id : 't' . $id . ':' . $part;
        $field = $part === 'note' ? 'body' : ($part === 'q' ? 'question' : 'answer');
        $text = (string) ($rec->{$field} ?? '');
        if ($part === 'ask') {
            $ask = (array) ($rec->ask ?? array());
            $text = (string) ($ask['question'] ?? '');
            foreach ((array) ($ask['options'] ?? array()) as $i => $option) $text .= "\n" . ($i + 1) . '. ' . $option;
            if (!empty($ask['allowFreeText'])) $text .= "\nFree-text answer allowed.";
            if (isset($ask['defaultAnswer'])) $text .= "\nDefault answer: " . $ask['defaultAnswer'];
        }
        $revision = md5($text);
        $total = mb_strlen($text, 'UTF-8');
        $slice = aida_utility_TextParts::slice($text, $offset, $length);
        $text = $slice['text'];
        $nextOffset = $offset + mb_strlen($text, 'UTF-8');
        $entry = array('messageId' => $messageId, 'role' => $part === 'note' ? 'note' : ($part === 'q' ? 'user' : 'assistant'),
            'kind' => $part === 'note' ? 'note' : ($part === 'ask' ? 'question' : 'message'),
            'createdOn' => $rec->entryOn ?? null, 'text' => $text, 'offset' => $offset,
            'totalChars' => $total, 'truncated' => $nextOffset < $total, 'more' => null);
        if ($part === 'note' || $part === 'q') $entry['createdBy'] = self::person($rec->createdBy ?? 0);
        if ($part !== 'note') $entry['turnState'] = $rec->state ?? null;
        if ($part === 'q' && !empty($rec->answerTo)) {
            $entry['replyTo'] = 't' . (int) $rec->answerTo . ':ask';
            $asked = self::$turns::fetch((int) $rec->answerTo, 'id,dialogId,ask', false);
            if ((int) ($asked->dialogId ?? 0) === (int) ($dialog->id ?? 0) && ($asked->ask['answeredBy'] ?? null) === 'default') {
                $entry['role'] = 'system';
                $entry['kind'] = 'default_answer';
                unset($entry['createdBy']);
            }
        }
        if ($part === 'note') {
            $entry['sharedWith'] = array();
            foreach (self::$comments::getSharedHistory($rec, $dialog) as $userId => $viewedOn) {
                $entry['sharedWith'][] = self::person($userId) + array('viewedOn' => $viewedOn);
            }
            if ($entry['sharedWith']) $entry['kind'] = 'sharing';
        }
        if ($entry['truncated']) {
            $entry['more'] = self::continuation(array('action' => 'message', 'dialogId' => (int) ($dialog->id ?? 0),
                'maxChars' => 8000, 'messageId' => $messageId), array('offset' => $nextOffset, 'revision' => $revision));
        }
        $entry['_revision'] = $revision;
        return $entry;
    }

    protected static function message($dialog, $args, $state)
    {
        $id = $args['messageId'];
        $part = $id[0] === 'c' ? 'note' : explode(':', $id)[1];
        $recordId = (int) substr($id, 1);
        $offset = $state['offset'] ?? 0;
        $query = self::entryQuery($args['dialogId'], $part);
        $query->where(array('#id = [#1#]', $recordId));
        $query->limit(1);
        $rec = $query->fetch();
        if (!$rec) return self::error('not_accessible', 'Entry is missing or not accessible.');
        $entry = self::entry($rec, $part, $dialog, $offset, $args['maxChars']);
        if (isset($state['revision']) && $state['revision'] !== $entry['_revision']) return self::error('stale_cursor', 'The entry changed. Read it again without a cursor.');
        if ($entry['truncated']) $entry['more'] = self::continuation($args, array('offset' => $offset + mb_strlen($entry['text'], 'UTF-8'), 'revision' => $entry['_revision']));
        unset($entry['_revision']);
        return array('dialogId' => $args['dialogId'], 'message' => $entry, 'url' => toUrl(array(self::$dialogs, 'single', $args['dialogId']), 'absolute'));
    }
}
