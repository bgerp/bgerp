<?php


/**
 * Искания от имейл за промяна на фирмени данни и потвърждението им до подателя
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_CompanyUpdates
{
    /** Полетата на crm_CompanyRegistry::FIELDS, за да се опише командата и при bgerp без този клас */
    const FIELDS = array('name', 'pCode', 'place', 'address');


    /**
     * Обработва искането от входящ имейл. Повторение със същия имейл връща вече записаното
     *
     * @param array $args mailHandle, companyId, полетата, effectiveOn и reviewNote
     *
     * @return array данните или error и reason
     */
    public static function process($args)
    {
        $doc = doc_Containers::getDocumentByHandle($args['mailHandle']);
        if (!$doc || !$doc->isInstanceOf('email_Incomings') || !$doc->haveRightFor('single')) return self::refuse('Incoming email not found or inaccessible. No write.', 'missing_document');
        $res = crm_CompanyUpdates::fromMail($args['companyId'], $doc->that, array_intersect_key($args, array_flip(self::FIELDS)),
            $args['effectiveOn'] ?? null, aida_utility_GeneratedText::normalize($args['reviewNote'] ?? ''));

        return isset($res['error']) ? $res + array('reason' => 'not_processed') : $res;
    }


    /**
     * Праща еднократно потвърждение до адреса от визитката, от който е дошло искането
     *
     * @param array $args     requestId, body и send - разрешено ли е изпращането
     * @param array $identity виж aida_Commands::run()
     *
     * @return array данните или error и reason
     */
    public static function confirm($args, $identity = array())
    {
        $id = $args['requestId'];
        $lock = 'companyUpdateReply' . $id;
        if (!core_Locks::obtain($lock, 180, 2, 2)) return self::refuse('Another confirmation is in progress. Inspect the request later.', 'busy');
        try {
            $rec = crm_CompanyUpdates::fetch($id, '*', false);
            if (!$rec || !$rec->mailId || $rec->state != 'applied' || !crm_CompanyUpdates::haveRightFor('review', $rec)) return self::refuse('No accessible applied mail request.', 'missing_record');
            $mail = email_Incomings::fetch($rec->mailId);
            $company = crm_Companies::fetch($rec->companyId);
            if (!$mail || !$company || $mail->folderId != $company->folderId || $mail->state == 'rejected' || !email_Incomings::haveRightFor('single', $mail)) {
                return self::refuse('Original company email unavailable.', 'missing_document');
            }
            $contact = crm_CompanyRegistry::contactAddress($company, $mail);
            if (!$contact) return self::refuse('The sender does not match an address on file. No confirmation sent.', 'no_recipient');
            $replyState = $rec->replyState ?? null;
            if ($replyState == 'sent') return array('sent' => true, 'alreadySent' => true);
            if (in_array($replyState, array('sending', 'uncertain'))) {
                return self::refuse('Inspect the existing outgoing email and send log; delivery or draft creation is uncertain.', 'not_confirmed') + array('outcomeUnknown' => true, 'outgoingId' => $rec->replyId ?? null);
            }
            if (empty($args['send'])) return self::refuse('Sending the confirmation is not authorized.', 'not_authorized');
            if (empty($rec->replyId)) {
                if (!trim($args['body'])) return self::refuse('Confirmation body is empty. No write.', 'invalid_params');
                // Преди черновата: прекъсване не бива да доведе до втора
                self::setReply($rec, 'sending');
                $created = aida_utility_QuickDocument::createEmail(array('where' => '#' . email_Incomings::getHandle($mail->id),
                    'to' => array($contact), 'cc' => array(), 'body' => $args['body']), $identity);
                $document = $created['document'] ?? null;
                if (isset($created['error']) || empty($document['docHandle'])) {
                    // Без номер на документ и с неизвестен край на записа също може да има чернова
                    $isUncertain = !empty($document['id']) || !empty($created['outcomeUnknown']);
                    self::setReply($rec, $isUncertain ? 'uncertain' : null, $document['id'] ?? null);

                    return $created + self::refuse('Unable to prepare the confirmation.', 'not_saved');
                }
                self::setReply($rec, 'prepared', $document['id']);
            }
            self::setReply($rec, 'sending');
            $sent = self::send(array('docHandle' => '#' . email_Outgoings::getHandle($rec->replyId), 'to' => array($contact), 'cc' => array()));
            self::setReply($rec, !empty($sent['sent']) ? 'sent' : (!empty($sent['outcomeUnknown']) ? 'uncertain' : 'prepared'));

            return $sent;
        } finally {
            core_Locks::release($lock);
        }
    }


    /** Изпраща черновата точно каквато е в момента */
    protected static function send($args)
    {
        $shown = aida_utility_EmailSending::run($args);

        return isset($shown['error']) ? $shown : aida_utility_EmailSending::run($args + array('expectedVersion' => $shown['version']));
    }


    /** Записва докъде е стигнал отговорът; без $replyId остава записаният */
    protected static function setReply($rec, $state, $replyId = null)
    {
        $rec->replyState = $state;
        if ($replyId) $rec->replyId = $replyId;
        crm_CompanyUpdates::save($rec, 'replyState' . ($replyId ? ',replyId' : ''));
    }


    protected static function refuse($message, $reason)
    {
        return array('error' => $message, 'reason' => $reason);
    }
}
