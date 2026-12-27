<?php


/**
 * Last time each user opened a conversation with Aida.
 *
 * @category bgerp
 * @package  ai
 */
class ai_DialogVisits extends core_Manager
{
    public $title = 'Последно отваряне на диалози';

    // These records are maintained by the conversation UI, not by user actions.
    public $canList = 'no_one';
    public $canSingle = 'no_one';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'no_one';


    public function description()
    {
        $this->FLD('dialogId', 'key(mvc=ai_Dialogs)', 'caption=Диалог, mandatory, input=none');
        $this->FLD('userId', 'user', 'caption=Потребител, mandatory, input=none');
        $this->FLD('lastOpenedOn', 'datetime(format=smartTime)', 'caption=Последно отваряне, mandatory, input=none');

        $this->setDbUnique('dialogId,userId');
    }


    /** Save one row per conversation and reader, also when two tabs open at once. */
    public static function markOpened($dialogId, $userId)
    {
        $dialogId = (int) $dialogId;
        $userId = (int) $userId;
        if ($dialogId <= 0 || $userId <= 0) {

            return;
        }

        self::save((object) array('dialogId' => $dialogId, 'userId' => $userId,
            'lastOpenedOn' => dt::now()), null, 'UPDATE');
    }


    /** Една и съща индикация за непрочетен разговор в списъка и портала. */
    public static function highlightUnread(&$rows, $recs, $userId)
    {
        if ((int) $userId <= 0) return;

        $chatIds = array();
        foreach ($recs as $id => $rec) {
            if (($rec->kind ?? null) === 'chat') {
                $chatIds[] = $id;
            }
        }
        if (!$chatIds) {

            return;
        }

        $lastOpened = self::getLastOpened($chatIds, $userId);
        foreach ($chatIds as $id) {
            $rec = $recs[$id];
            // ModifiedOn also covers renaming and sharing, which do not change the last message.
            $activityOn = max($rec->lastActivityOn ?? '', $rec->modifiedOn ?? '', $rec->createdOn ?? '');
            if (isset($rows[$id]) && (!isset($lastOpened[$id]) || ($activityOn && $activityOn > $lastOpened[$id]))) {
                $rows[$id]->subject = '<strong>' . $rows[$id]->subject . '</strong>';
            }
        }
    }


    /** Fetch the current reader's visits for one list page in a single query. */
    public static function getLastOpened($dialogIds, $userId)
    {
        $dialogIds = array_values(array_unique(array_filter(array_map('intval', (array) $dialogIds))));
        $userId = (int) $userId;
        if (!$dialogIds || $userId <= 0) {

            return array();
        }

        $query = self::getQuery();
        $query->where(array('#userId = [#1#]', $userId));
        $query->in('dialogId', $dialogIds);
        $query->show('dialogId,lastOpenedOn');
        $result = array();
        while ($rec = $query->fetch()) {
            $result[$rec->dialogId] = $rec->lastOpenedOn;
        }

        return $result;
    }
}
