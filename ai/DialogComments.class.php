<?php


/** Human notes kept outside the conversation sent to Aida. */
class ai_DialogComments extends core_Manager
{
    public $title = 'Коментари по диалози';

    public $loadList = 'plg_Created';

    public $canList = 'no_one';
    public $canRead = 'no_one';
    public $canSingle = 'no_one';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'no_one';


    public function description()
    {
        $this->FLD('dialogId', 'key(mvc=ai_Dialogs)', 'caption=Диалог,mandatory,input=none');
        $this->FLD('turnId', 'key(mvc=ai_DialogTurns,allowEmpty)', 'caption=Ход,input=none');
        $this->FLD('body', 'richtext(rows=6,bucket=aiDialogs)', 'caption=Коментар,input=none');
        $this->FLD('sharedUsers', 'userList(showClosedUsers=no)', 'caption=Споделяне->Получатели,input=none,column=none');
        $this->FLD('sharedViews', 'blob(serialize,compress)', 'caption=Споделяне->Виждания,input=none,column=none');
        $this->setDbIndex('dialogId,turnId');
    }


    /** Administrative access to a dialog does not grant access to its private notes. */
    public static function canReadDialog($dialog, $userId = null)
    {
        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();

        return $dialog && ($dialog->kind ?? null) === 'chat' && $userId > 0
            && ((int) ($dialog->createdBy ?? 0) === $userId || ai_Dialogs::isSharedWith($dialog, $userId))
            && ai_Dialogs::haveRightFor('single', $dialog, $userId);
    }


    /** Comments are exposed only inside the checked dialog, never as a standalone list. */
    public static function requireRightFor($action, $rec = null, $userId = null, $retUrl = null)
    {
        error('403 Недостъпен ресурс');
    }


    public static function getForDialog($dialogId)
    {
        $dialog = ai_Dialogs::fetch((int) $dialogId, '*', false);
        if (!self::canReadDialog($dialog) && !(ai_Dialogs::isCeoChat($dialog) && ai_Dialogs::canReviewCeoChats())) {
            return array();
        }

        $query = self::getQuery();
        $query->where(array('#dialogId = [#1#]', (int) $dialogId));
        $query->orderBy('createdOn', 'ASC');
        $query->orderBy('id', 'ASC');

        $comments = array();
        while ($rec = $query->fetch()) {
            $comments[(int) ($rec->id ?? 0)] = $rec;
        }

        return $comments;
    }


    public static function addToDialog($dialogId, $body, $sharedUsers = '')
    {
        $dialog = ai_Dialogs::fetch((int) $dialogId, '*', false);
        ai_Dialogs::requireRightFor('comment', $dialog);
        expect($dialog && ($dialog->kind ?? null) === 'chat');
        $body = trim((string) $body);
        // Snapshot every selected recipient, including users who already have access.
        $sharedUsers = keylist::fromArray(array_intersect_key(keylist::toArray($sharedUsers), ai_Dialogs::getParticipants($dialog)));
        expect($body !== '' || $sharedUsers !== '', 'Въведете коментар или изберете потребител за споделяне');
        $turn = ai_DialogTurns::getLastTurn($dialogId);

        return self::save((object) array('dialogId' => (int) $dialogId,
            'turnId' => $turn->id ?? null, 'body' => $body, 'sharedUsers' => $sharedUsers));
    }


    /** Record the first displayed view, independently for each comment and reader. */
    public static function markViewed(&$rec, $dialog)
    {
        $userId = (int) core_Users::getCurrent();
        if (empty($rec->id) || (int) ($rec->dialogId ?? 0) !== (int) ($dialog->id ?? 0)
            || !self::canReadDialog($dialog, $userId)
            || !keylist::isIn($userId, $rec->sharedUsers ?? '')
            || !empty($rec->sharedViews[$userId])
            || (Request::get('ajax_mode') && (int) Request::get('idleTime', 'int') > ai_Dialogs::WATCHING_IDLE_SECS)) {
            return;
        }

        // Two readers must not overwrite each other's first-view timestamps.
        $lock = 'ai_comment_view_' . (int) $rec->id;
        if (!core_Locks::obtain($lock, 5, 0, 0)) {
            return;
        }
        try {
            $stored = self::fetch((int) $rec->id, '*', false);
            $views = (array) ($stored->sharedViews ?? array());
            if ($stored && empty($views[$userId])) {
                $views[$userId] = dt::now();
                self::save((object) array('id' => $rec->id, 'sharedViews' => $views), 'sharedViews');
            }
            $rec->sharedViews = $views;
        } finally {
            core_Locks::release($lock);
        }
    }


    /** Preserve this entry's recipients and receipts even if dialog access changes later. */
    public static function getSharedHistory($rec, $dialog)
    {
        $history = array();
        if (!self::canReadDialog($dialog)) {
            return $history;
        }
        foreach ((array) keylist::toArray($rec->sharedUsers ?? '') as $userId) {
            if ($userId > 0) {
                $history[$userId] = $rec->sharedViews[$userId] ?? null;
            }
        }

        return $history;
    }


    /** Consume comments up to the answer time; later notes remain below that answer. */
    public static function renderBefore(&$comments, $until = null, $dialog = null)
    {
        $html = new ET('');
        foreach ($comments as $id => $rec) {
            if ($until !== null && ($rec->createdOn ?? '') >= $until) {
                break;
            }
            $dialog = $dialog ?: ai_Dialogs::fetch((int) ($rec->dialogId ?? 0), '*', false);
            self::markViewed($rec, $dialog);
            $history = self::getSharedHistory($rec, $dialog);
            $footer = $history ? "<div class='aiChat-commentShared'>"
                . doc_SharablePlg::renderSharedHistory($history) . '</div>' : '';
            $row = self::recToVerbal($rec, 'body,createdOn');
            $hasBody = trim((string) ($rec->body ?? '')) !== '';
            $authorId = (int) ($rec->createdBy ?? 0);
            $head = tr($hasBody ? 'Коментар' : 'Споделяне') . ' · ' . crm_Profiles::createLink($authorId)
                . ' · ' . ($row->createdOn ?? '');
            if ($hasBody && $authorId !== (int) core_Users::getCurrent() && !Mode::isReadOnly() && !Mode::is('text', 'plain')
                && ai_Dialogs::haveRightFor('comment', $dialog) && self::canReadDialog($dialog, $authorId)
                && core_Users::isActiveUserId($authorId)) {
                $title = tr('Отговор на коментара||Reply to comment');
                $url = array('ai_Dialogs', 'share', $dialog->id ?? null, 'replyToUser' => $authorId);
                $head = ht::createLink('', $url, false, array('class' => 'aiChat-reply', 'title' => $title, 'aria-label' => $title)) . $head;
            }
            $body = $hasBody ? "<div class='aiChat-body'>" . ($row->body ?? '') . '</div>' : '';
            $html->append("<div class='aiChat-msg aiChat-comment aiChat-entry' id='aiChatComment" . (int) ($rec->id ?? 0)
                . "'><div class='aiChat-head'>{$head}</div>" . $body . $footer . '</div>');
            unset($comments[$id]);
        }

        return $html;
    }
}
