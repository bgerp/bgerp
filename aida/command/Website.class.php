<?php


/**
 * Команди за нашия сайт. Връща данни; поясненията за модела са в smart (ai_toolbox_Web).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Website
{
    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        return array(
            'website.search' => array(
                'version' => 1,
                'write'   => false,
                'packs'   => 'cms',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('query' => array('type' => 'string')),
                    'required'   => array('query'),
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
        $query = trim($args['query']);
        if ($query === '') return aida_Commands::error('invalid_params', 'Missing parameter "query"');

        return array('query' => $query, 'results' => aida_utility_PublicPage::search($query));
    }
}
