<?php


/**
 * Документите, които изпълнение на задача по разписание е създало или променило. Под всеки от тях
 * ai_plg_DocStatusRows показва задачата - на собственика ѝ и на колегата, от чието име е действала.
 */
class ai_ScheduledTaskReferences extends core_Manager
{
    public $title = 'Документи, засегнати от задачи по разписание';
    public $loadList = 'plg_Created, ai_Wrapper';
    // Общият списък е за администратора, без таб; под документа редът е в ai_plg_DocStatusRows.
    public $canList = 'admin';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'no_one';
    public $listFields = 'taskId,containerId,kind,userId,sessionId,createdOn';


    public function description()
    {
        $this->FLD('taskId', 'key(mvc=ai_ScheduledTasks,select=title)', 'caption=Задача,input=none');
        $this->FLD('sessionId', ai_DialogEngine::getKeyType('session'), 'caption=Изпълнение,input=none');
        // doc_Containers е голяма таблица - пази се само номерът.
        $this->FLD('containerId', 'int', 'caption=Документ,input=none');
        $this->FLD('kind', 'enum(created=Създаден,modified=Променен)', 'caption=Вид,input=none');
        $this->FLD('userId', 'key(mvc=core_Users,select=nick)', 'caption=От името на,input=none');
        $this->setDbUnique('sessionId,containerId');
        $this->setDbIndex('containerId');
    }


    /**
     * Записва документите, създадени или променени от изпълнение
     *
     * @param int    $taskId
     * @param int    $sessionId главната сесия на изпълнението
     * @param int    $userId    от чието име е действала задачата
     * @param string $kind      created или modified
     * @param array  $handles   хендлъри на документи
     *
     * @return array id-та на връзките
     */
    public static function add($taskId, $sessionId, $userId, $kind, $handles)
    {
        $ids = array();
        if (!in_array($kind, array('created', 'modified'), true)) return $ids;
        foreach (array_unique($handles) as $handle) {
            $containerId = ai_DialogReferences::resolveHandle($handle);
            if (!$containerId) continue;
            // Първото действие в изпълнението определя реда; следващите не го дублират
            $rec = self::fetch(array('#sessionId = [#1#] AND #containerId = [#2#]', (int) $sessionId, $containerId), '*', false);
            if (!$rec) {
                $rec = (object) array('taskId' => (int) $taskId, 'sessionId' => (int) $sessionId,
                    'containerId' => $containerId, 'kind' => $kind, 'userId' => (int) $userId);
                self::save($rec);
                // Редовете над документа се рендират в персоналния му кеш (виж ai_plg_DocStatusRows)
                if (class_exists('doc_DocumentCache')) doc_DocumentCache::cacheInvalidation($containerId);
            }
            $ids[] = (int) $rec->id;
        }

        return $ids;
    }


    /**
     * Документите, които изпълнението е записало от името на колега, а не на собственика
     *
     * @param int|null $sessionId - изпълнението (основната сесия)
     * @param int      $ownerId
     *
     * @return array userId => [containerId]
     */
    public static function onBehalfOf($sessionId, $ownerId)
    {
        $res = array();
        if (empty($sessionId)) return $res;
        $query = self::getQuery();
        $query->where(array('#sessionId = [#1#]', (int) $sessionId));
        $query->show('containerId,userId');
        while ($rec = $query->fetch()) {
            if ((int) $rec->userId !== (int) $ownerId) $res[(int) $rec->userId][] = (int) $rec->containerId;
        }

        return $res;
    }


    /**
     * Задачите, засегнали документа, които потребителят вижда под него: собственикът и колегата,
     * от чието име е действала задачата
     *
     * @param int $containerId
     * @param int $userId
     *
     * @return array [{task, rec}] - с последната връзка на всяка задача
     */
    public static function getTasksFor($containerId, $userId)
    {
        $res = array();
        $query = self::getQuery();
        $query->where(array('#containerId = [#1#]', (int) $containerId));
        $query->orderBy('id', 'DESC');
        while ($rec = $query->fetch()) {
            $task = ai_ScheduledTasks::fetch((int) $rec->taskId);
            if (!$task || ((int) $task->ownerId !== (int) $userId && (int) $rec->userId !== (int) $userId)) continue;
            $res[] = (object) array('task' => $task, 'rec' => $rec);
        }

        return $res;
    }
}
