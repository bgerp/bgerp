<?php


/**
 * Команди за типовете и записите от менюто: какво може потребителят, лист с филтри и суми, един запис,
 * формата му, запис през нея, изтриване и експорт на лист. Връщат данни.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Records
{
    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $int = array('type' => 'integer');
        $bool = array('type' => 'boolean');
        $list = array('type' => 'array');
        $object = array('type' => 'object');

        return array(
            'records.getTypes' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('search' => $text, 'kind' => $text),
                ),
            ),
            // maxSeconds: таван за заявката; fullText: и пълният текст на всеки ред, за търсене в него
            'records.find' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('type' => $text, 'current' => $list, 'describe' => $bool, 'filter' => array('type' => 'object'), 'search' => $list,
                        'where' => $list, 'columns' => $list, 'sort' => $list, 'page' => $int, 'perPage' => $int, 'aggregate' => $list, 'groupBy' => $list,
                        'rows' => $bool, 'refs' => $bool, 'throughAida' => $text, 'rejected' => $bool, 'maxSeconds' => array('type' => 'number'), 'fullText' => $bool),
                    'required'   => array('type'),
                ),
            ),
            'records.get' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('type' => $text, 'id' => $int, 'page' => $int, 'perPage' => $int, 'tab' => $text, 'current' => $list),
                    'required'   => array('type', 'id'),
                ),
            ),
            // Без id - формата за нов запис; detail (type, id) - ред от детайла на записа
            'records.getForm' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('type' => $text, 'id' => $int, 'detail' => $object, 'params' => $object, 'current' => $list),
                    'required'   => array('type'),
                ),
            ),
            // expectedVersion е от формата и е задължителна при промяна; force - запис въпреки предупрежденията
            'records.save' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('type' => $text, 'id' => $int, 'detail' => $object, 'params' => $object, 'expectedVersion' => $text, 'force' => $bool,
                        'state' => $text, 'current' => $list),
                    'required'   => array('type', 'params'),
                ),
            ),
            // action: describe - драйверите и формата им, export - създава файла; paramSearch е само за артикули
            'records.export' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('type' => $text, 'action' => $text, 'current' => $list, 'filter' => $object, 'search' => $list, 'where' => $list, 'sort' => $list,
                        'rejected' => $bool, 'driver' => $text, 'params' => $object, 'ids' => $list, 'paramSearch' => $object, 'fileName' => $text, 'maxSeconds' => array('type' => 'number')),
                    'required'   => array('type', 'action'),
                ),
            ),
            'records.delete' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('type' => $text, 'id' => $int, 'detail' => $object, 'expectedVersion' => $text),
                    'required'   => array('type', 'id'),
                ),
            ),
        );
    }


    /**
     * Изпълнява команда с проверени аргументи
     *
     * @param string $command
     * @param array  $args
     * @param array  $context
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        aida_utility_TypeCatalog::$access = $context['types'] ?? array();
        try {
            if ($command === 'records.getTypes') return array('types' => aida_utility_TypeCatalog::getTypes($args['kind'] ?? 'all', $args['search'] ?? ''));

            $writes = in_array($command, array('records.save', 'records.delete'), true);
            $res = aida_utility_CurrentContext::run($args['current'] ?? null, function () use ($command, $args, $context) {
                // Нула и отрицателно id са като липсващо
                $id = ($args['id'] ?? 0) > 0 ? $args['id'] : null;
                if ($command === 'records.getForm') return aida_utility_RecordForm::buildSchema($args['type'], $id, $args['params'] ?? array(), $args['detail'] ?? null);
                if ($command === 'records.save') {

                    return aida_utility_RecordForm::save($args['type'], $id, $args['params'], !empty($args['force']), $args['expectedVersion'] ?? null, $args['detail'] ?? null, $args['state'] ?? null);
                }
                if ($command === 'records.delete') return aida_utility_RecordForm::delete($args['type'], $id, $args['expectedVersion'] ?? null, $args['detail'] ?? null);
                if ($command === 'records.get') {

                    return aida_utility_RecordView::read($args['type'], $args['id'], $args['page'] ?? 1, $args['perPage'] ?? aida_utility_RecordView::DEFAULT_DETAIL_PER_PAGE, $args['tab'] ?? null);
                }
                aida_utility_ListView::$maxSeconds = $args['maxSeconds'] ?? null;
                aida_utility_ListView::$throughAida = $context['throughAida'] ?? null;

                return $command === 'records.export' ? aida_utility_ListExport::run($args) : aida_utility_ListView::withSelection($args);
            }, $writes);
        } catch (core_exception_Expect $e) {
            wp('AIDA_RECORDS_ERR', $e);
            log_System::logErr('AIDA_RECORDS_ERR:' . $e->getMessage());

            return aida_Commands::error('failed', 'A problem occurred while retrieving the information');
        }

        return is_string($res['error'] ?? null) ? $this->error($res) : $res;
    }


    /**
     * Грешката от листа или записа във вида от протокола; data - полетата и филтъра, които идват с нея
     */
    protected function error($res)
    {
        $codes = array('no_rights' => 'forbidden', 'admin_only' => 'forbidden', 'missing_record' => 'not_found', 'stale_record' => 'conflict', 'timeout' => 'unavailable');
        $keys = array('reason' => true, 'hint' => true, 'hintType' => true);
        $data = array_diff_key($res, $keys, array('error' => true, 'outcomeUnknown' => true));
        $unknown = !empty($res['outcomeUnknown']);

        return aida_Commands::error($unknown ? 'internal' : ($codes[$res['reason'] ?? ''] ?? 'invalid_params'), $res['error'],
            array_intersect_key($res, $keys) + ($unknown ? array('writeOutcome' => 'unknown') : array()) + ($data ? array('data' => $data) : array()));
    }
}
