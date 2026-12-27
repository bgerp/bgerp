<?php


/**
 * Команди за нишките: отваряне, затваряне и преместване. Връщат данни.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Threads
{
    /**
     * Договорите на командите
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $int = array('type' => 'integer');

        return array(
            // state: opened - чака работа от нас, closed - готова или чака външен; документите не се променят
            'threads.setState' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('threadId' => $int, 'state' => $text),
                    'required'   => array('threadId', 'state'),
                ),
            ),
            // Нишката - с threadId или с документ от нея. force - след потвърждение, че достъпът ще се загуби
            'threads.move' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('threadId' => $int, 'docHandle' => $text, 'folderHandle' => $text, 'force' => array('type' => 'boolean')),
                    'required'   => array('folderHandle'),
                ),
            ),
        );
    }


    /**
     * Изпълнява командата
     *
     * @param string $command
     * @param array  $args
     * @param array  $context
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        try {
            return aida_Commands::fromRefusal($command === 'threads.move' ? aida_utility_ThreadChange::move($args) : aida_utility_ThreadChange::setState($args));
        } catch (core_exception_Expect $e) {
            wp('AIDA_THREADS_ERR', $e);
            log_System::logErr('AIDA_THREADS_ERR:' . $e->getMessage());

            return aida_Commands::error('failed', 'A problem occurred while changing the thread');
        }
    }
}
