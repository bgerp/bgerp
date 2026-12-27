<?php


/**
 * Команди за превоза. Връща данни.
 *
 * @category  bgerp
 * @package   aida
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Transport
{
    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');

        return array(
            // Чернова на търг в отделната търговска система. Без вид транспорт нищо не създава, а връща възможностите
            'transport.createAuction' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'transsrv',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'transMode' => $text, 'transUnit' => $text, 'deliveryTime' => $text, 'loadingTime' => $text,
                        'quantity' => array('type' => 'integer'), 'startingPrice' => array('type' => 'number')),
                    'required'   => array('docHandle'),
                ),
            ),
        );
    }


    /**
     * @param string $command
     * @param array  $args
     * @param array  $context
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        return aida_Commands::fromRefusal(aida_utility_TransportAuction::create($args));
    }
}
