<?php


/**
 * Детайл с действия към логическите блокове
 *
 *
 * @category  bgerp
 * @package   sens2
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class sens2_script_Actions extends core_Detail
{
    public $oldClassName = 'sens2_ScriptActions';
    
    
    /**
     * Необходими плъгини
     */
    public $loadList = 'plg_Created, plg_RowTools2, sens2_Wrapper, plg_State, plg_Search';
    
    
    /**
     * Заглавие
     */
    public $title = 'Редове към Логическите блокове';
    
    public $singleTitle = 'Действие';
    
    
    /**
     * Права за писане
     */
    public $canWrite = 'sensMaster';
    
    
    /**
     * Права за запис
     */
    public $canRead = 'ceo, sens, admin';
    
    
    /**
     * Кой може да го изтрие?
     */
    public $canDelete = 'sensMaster';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'ceo,admin,sens';
    
    
    /**
     * Кой може да разглежда сингъла на документите?
     */
    public $canSingle = 'ceo,admin,sens';
    
    
    /**
     * Ключ към матера
     */
    public $masterKey = 'scriptId';
    
    
    /**
     * Текущ таб
     */
    public $currentTab = 'Скриптове';
    
    
    public $listFields = 'order,action';
    
    
    public $rowToolsField = 'order';


    /**
     * Полета от които се генерират ключови думи за търсене (@see plg_Search)
     */
    public $searchFields = 'action, data, comment';

    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('order', 'int', 'caption=Ред №');
        $this->FLD('scriptId', 'key(mvc=sens2_Scripts,title=name)', 'caption=Блок,column=none,silent,oldFieldName=logicId');
        $this->FLD('action', 'class(interface=sens2_script_ActionIntf, select=title, allowEmpty)', 'caption=Действие,mandatory,silent,refreshForm');
        $this->FLD('state', 'enum(active,closed,stopped)', 'caption=Състояние,input=none');
        $this->FLD('data', 'blob(serialize)', 'caption=Данни,input=none');
        $this->FLD('comment', 'varchar(128)', 'caption=Допълнително->Коментар,after=minNotifyTime,cond');
    }
    
    
    /**
     * Преди показване на форма за добавяне/промяна.
     *
     * @param core_Manager $mvc
     * @param stdClass     $data
     */
    public static function on_AfterPrepareEditForm($mvc, &$res, $data)
    {
        $form = &$data->form;
        $rec = &$form->rec;
        
        if (!empty($rec->id)) {
            $form->setReadOnly('action');
            $data = (array) self::fetch($rec->id)->data;
            if (is_array($data)) {
                foreach ($data as $key => $value) {
                    $rec->{$key} = $value;
                }
            }
        }
        
        if (!empty($rec->action)) {
            $action = cls::get($rec->action);
            $action->prepareActionForm($form);
        } else {
            $form->setField('order', 'input=none');
        }
    }
    
    
    /**
     * Изпълнява се след въвеждането на данните от заявката във формата
     */
    public function on_AfterInputEditForm($mvc, $form)
    {
        if (!empty($form->rec->action) && empty($form->rec->order)) {
            $query = $mvc->getQuery();
            $query->orderBy('#order', 'DESC');
            $query->limit(1);
            $maxOrderRec = $query->fetch("#scriptId = {$form->rec->scriptId}");
            $maxOrder = (int) ($maxOrderRec->order ?? 0);
            $form->setDefault('order', round(($maxOrder + 1) / 10) * 10 + 10);
        }
        if ($form->isSubmitted() && !empty($form->rec->action)) {
            $action = cls::get($form->rec->action);
            $action->checkActionForm($form);
            self::checkExpressions($form);
            if (!$form->gotErrors()) {
                $dataFields = array_keys($form->selectFields("(#input == 'input' || #input == '') && !#notData"));
                $form->rec->data = new stdClass();
                foreach ($dataFields as $field) {
                    $form->rec->data->{$field} = $form->rec->{$field} ?? null;
                }
            }
        }
    }
    
    /**
     * Предупреждава за израз, който не се изчислява, защото при изпълнение такъв ред спира
     */
    private static function checkExpressions($form)
    {
        foreach (array('expr', 'cond') as $field) {
            if (!$form->getField($field, false)) continue;
            $expr = trim((string) ($form->rec->{$field} ?? ''));
            if ($expr === '' || ($field === 'cond' && self::extractButton($expr) !== null)) continue;
            if (sens2_Scripts::calcExpr($expr, $form->rec->scriptId) === sens2_Scripts::CALC_ERROR) {
                $form->setWarning($field, 'Изразът не може да се изчисли със сегашните стойности. Ако остане така, при изпълнение редът ще спира с грешка.');
            }
        }
    }


    /**
     * Посреждане
     */
    public static function on_BeforePrepareListRecs($mvc, &$res, $data)
    {
        $data->query->orderBy('#order', 'ASC');
    }
    
    
    public function on_AfterRecToVerbal($mvc, $row, $rec)
    {
        if (cls::load($rec->action, TRUE)) {
            $action = cls::get($rec->action);
            
            $rec->data->scriptId = $rec->scriptId;

            if(isset($rec->data->cond) && ($button = self::extractButton($rec->data->cond))) {
                $rec->data->cond = '';
                $context = sens2_Scripts::getContext($rec->scriptId);
                $button = strtr($button, $context);
                $go =  '<span style="padding-left:10px;">' . ht::createBtn($button, array('sens2_Scripts', 'Run', $rec->scriptId, 'startId' => $rec->order), 'Наистина ли искате да стартирате действието?') . '</span>';
            } else {
                $go = '';
            }
            
            $row->action = "<div style='font-family: Courier New,monospace !important; font-size:0.8em;'>" . $action->toVerbal($rec->data) . $go . '</div>';
            
            if(isset($rec->comment) && strlen($rec->comment)) {
                $row->action .= "<div style='padding-top:4px;font-size:0.9em;color:#696'>" . $mvc->getVerbal($rec, 'comment') . "</div>";
            }
        }

        if(Request::get('order') == $rec->order) {
            $row->ROW_ATTR['style'] = ($row->ROW_ATTR['style'] ?? '') . 'background-color:var(--ui-highlight, yellow) !important;';
        }
    }
    
    
    /**
     * Изпълнява указания скрипт
     */
    public static function runScript($scriptId)
    {
        // Вземаме лок, ако е IP
        $lockKey = 'RUN_SCRIPT_' . $scriptId;

        if (!core_Locks::obtain($lockKey, 5, 15, 5)) {

            return null;
        }

        try {
            sens2_script_Logs::add('run', $scriptId, null, null, null);

            $query = self::getQuery();
            $query->orderBy('#order', 'ASC');
            if($startId = Request::get('startId', 'int')) {
                $query->where("#order = {$startId}");
            } else {
                $startId = -1000;
            }
            while ($rec = $query->fetch("#scriptId = {$scriptId}")) {
                self::executeRow($rec, $startId == $rec->order);
            }
        } finally {
            core_Locks::release($lockKey);
        }
    }


    /**
     * Ignore runtime state changes when checking the reviewed button definition.
     */
    public static function buttonVersion($rec)
    {
        return hash('sha256', serialize(array($rec->id, $rec->scriptId, $rec->order, $rec->action, $rec->comment, $rec->data)));
    }


    /**
     * Run exactly one reviewed manual action under the same lock as the scheduler.
     */
    public static function runButton($scriptId, $rowId, $version)
    {
        $denied = array('reason' => 'no_rights', 'error' => 'No access to this script or action.');
        if (!sens2_Scripts::haveRightFor('list') || !self::haveRightFor('list')) return $denied;

        $lockKey = 'RUN_SCRIPT_' . (int) $scriptId;
        if (!core_Locks::obtain($lockKey, 60, 1, 1)) {
            return array('reason' => 'busy', 'error' => 'Script is busy. Button was not pressed.');
        }
        try {
            $script = sens2_Scripts::fetch((int) $scriptId, '*', false);
            $row = self::fetch((int) $rowId, '*', false);
            if (!$script || !$row || $row->scriptId != $script->id) {
                return array('reason' => 'missing_record', 'error' => 'Action not found in this script.');
            }
            if (!sens2_Scripts::haveRightFor('single', $script) || !self::haveRightFor('single', $row)) return $denied;
            $label = self::extractButton($row->data->cond ?? '');
            if (!$label || trim($label) === '') {
                return array('reason' => 'not_button', 'error' => 'Only a manual button can be pressed.');
            }
            if (self::buttonVersion($row) !== $version) {
                return array('reason' => 'stale_button', 'error' => 'Button changed. Review the script again.');
            }
            $logId = sens2_script_Logs::add('run', $script->id, $row->id, 'Button', null);
            if (!$logId) return array('reason' => 'audit_failed', 'error' => 'Cannot log the button press. Action cancelled.');
            $state = self::executeRow($row, true);
            $result = array('scriptId' => (int) $script->id, 'rowId' => (int) $row->id, 'label' => $label,
                'logId' => (int) $logId, 'state' => $state);
            if ($state === 'active') return $result + array('result' => 'processed');
            if ($state === 'closed') return $result + array('result' => 'skipped');

            return $result + array('reason' => 'action_failed', 'error' => 'Action failed or result unknown. Check the log before any further press.');
        } finally {
            core_Locks::release($lockKey);
        }
    }


    private static function executeRow($rec, $manual)
    {
        if (!cls::load($rec->action, TRUE)) {

            self::logWarning('Грешка с данните на екшъна', $rec->id);

            return null;
        }

        $action = cls::get($rec->action);
        $rec->data = clone $rec->data;
        $rec->data->scriptId = $rec->scriptId;
        $exState = $rec->state;
        // Ако изпълняваме точно този ред
        if ($manual && isset($rec->data->cond)) {
            $rec->data->cond = '1 == 1';
        }
        if(isset($rec->data->cond) && self::extractButton($rec->data->cond) !== null) {
            $rec->data->cond = '1 != 1';
        }
        $rec->data->id = $rec->id;
        try {
            $rec->state = $action->run($rec->data);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
            self::logWarning('Script action failed: ' . $e->getMessage(), $rec->id);

            return null;
        }

        if ($rec->state != $exState) {
            self::save($rec, 'state');
        }

        return $rec->state;
    }


    /**
     * Ако в стринга е дефиниран бутон, ограден с [] - връщаме го
     */
    public static function extractButton($str) 
    {
        $res = null;

        if(strlen($str) >= 3 && $str[0] == '[' && $str[strlen($str)-1] == ']') {
            $res = substr($str, 1, strlen($str)-2);
            if($res == 'go') {
                $res = 'Run';
            }
        }

        return $res;
    }
}
