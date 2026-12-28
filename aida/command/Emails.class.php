<?php


/**
 * Команди за изходящите имейли. Връщат данни.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Emails
{
    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $list = array('type' => 'array');

        return array(
            // Само чернова. where - папка, нишка или документ, на който се отговаря; author - user или ник на разрешен колега
            'emails.create' => array(
                'version' => 1,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('where' => $text, 'to' => $list, 'subject' => $text, 'body' => $text, 'author' => $text, 'cc' => $list,
                        'attachments' => $list, 'attachDocuments' => $list, 'appendSignature' => array('type' => 'boolean')),
                    'required'   => array('where', 'body'),
                ),
            ),
            // Без expectedVersion само показва какво ще тръгне; с version от показаното - изпраща точно него.
            // userWords - думите, с които потребителят иска изпращането: клиентът ги проверява преди командата (aida_SendConsent)
            'emails.send' => array(
                'version' => 2,
                'write'   => true,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('docHandle' => $text, 'to' => $list, 'cc' => $list, 'from' => $text, 'attachments' => $list,
                        'attachDocuments' => $list, 'sendOn' => $text, 'expectedVersion' => $text, 'userWords' => $text),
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
        if ($command === 'emails.send') return aida_Commands::fromRefusal(aida_utility_EmailSending::run($args));

        return aida_Commands::fromRefusal(aida_utility_QuickDocument::createEmail($args, $context['identity'] ?? array()));
    }
}
