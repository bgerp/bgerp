<?php


/**
 * Команди за типовете и записите от менюто: какво може потребителят, лист с филтри и суми и един запис.
 * Връщат данни; текстът за модела е в smart.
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

            $res = aida_utility_CurrentContext::run($args['current'] ?? null, function () use ($command, $args, $context) {
                if ($command === 'records.get') {

                    return aida_utility_RecordView::read($args['type'], $args['id'], $args['page'] ?? 1, $args['perPage'] ?? aida_utility_RecordView::DEFAULT_DETAIL_PER_PAGE, $args['tab'] ?? null);
                }
                aida_utility_ListView::$maxSeconds = $args['maxSeconds'] ?? null;
                aida_utility_ListView::$throughAida = $context['throughAida'] ?? null;

                return aida_utility_ListView::withSelection($args);
            });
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
        $codes = array('no_rights' => 'forbidden', 'admin_only' => 'forbidden', 'missing_record' => 'not_found', 'timeout' => 'unavailable');
        $keys = array('reason' => true, 'hint' => true, 'hintType' => true);
        $data = array_diff_key($res, $keys, array('error' => true));

        return aida_Commands::error($codes[$res['reason'] ?? ''] ?? 'invalid_params', $res['error'], array_intersect_key($res, $keys) + ($data ? array('data' => $data) : array()));
    }
}
