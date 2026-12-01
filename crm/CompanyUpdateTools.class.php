<?php


/**
 * Optional Aida adapter. CRM and the shop also work without the AI package.
 */
class crm_CompanyUpdateTools
{
    public $interfaces = 'ai_ToolboxIntf';


    public function discoverTools()
    {
        $text = array('type' => 'string');
        $properties = array('mailHandle' => $text, 'companyId' => array('type' => 'integer'));
        foreach (crm_CompanyRegistry::FIELDS as $field => $caption) $properties[$field] = $text;
        $properties['effectiveOn'] = $text;
        $properties['reviewNote'] = $text;

        return array(
            array('name' => 'process_company_update', 'description' => 'Process an actual incoming email about company particulars. Pass only explicitly requested fields, exact source values, the effective date if known (YYYY-MM-DD), and any sensitive or ambiguous requests in reviewNote. Returns persisted outcome and affected invoices. Replay by the same mail handle.',
                'systemGroups' => array(ai_ToolboxIntf::GROUP_DOCUMENTS_WRITE),
                'parameters' => array('type' => 'object', 'properties' => $properties, 'required' => array('mailHandle', 'companyId'), 'additionalProperties' => false)),
            array('name' => 'confirm_company_update', 'description' => 'Send one confirmation of an applied request to the matching contact address on file. Supply the short reply in the customer language. Uses the native send authorization and records uncertain delivery for manual reconciliation.',
                'systemGroups' => array(ai_ToolboxIntf::GROUP_DOCUMENTS_WRITE),
                'parameters' => array('type' => 'object', 'properties' => array('requestId' => array('type' => 'integer'), 'body' => $text),
                    'required' => array('requestId', 'body'), 'additionalProperties' => false)),
        );
    }


    public function useTool($name, $params)
    {
        $params = (array) $params;
        if ($name == 'confirm_company_update') {
            return $this->confirm((int) ($params['requestId'] ?? 0), (string) ($params['body'] ?? ''));
        }
        if ($name != 'process_company_update') return array('error' => 'Unknown company update tool.');
        $doc = doc_Containers::getDocumentByHandle((string) ($params['mailHandle'] ?? ''));
        if (!$doc || !$doc->isInstanceOf('email_Incomings') || !$doc->haveRightFor('single')) return array('error' => 'Incoming email not found or inaccessible. No write.');
        $note = ai_utility_Helper::normalizeText((string) ($params['reviewNote'] ?? ''));
        return crm_CompanyUpdates::fromMail((int) ($params['companyId'] ?? 0), $doc->that, array_intersect_key($params, crm_CompanyRegistry::FIELDS), $params['effectiveOn'] ?? null, $note);
    }


    private function confirm($id, $body)
    {
        $lock = 'companyUpdateReply' . $id;
        if (!core_Locks::obtain($lock, 180, 2, 2)) return array('error' => 'Another confirmation is in progress. Inspect the request later.');
        try {
            $rec = crm_CompanyUpdates::fetch($id, '*', false);
            if (!$rec || !$rec->mailId || $rec->state != 'applied' || !crm_CompanyUpdates::haveRightFor('review', $rec)) return array('error' => 'No accessible applied mail request.');
            $mail = email_Incomings::fetch($rec->mailId);
            $company = crm_Companies::fetch($rec->companyId);
            if (!$mail || !$company || $mail->folderId != $company->folderId || $mail->state == 'rejected' || !email_Incomings::haveRightFor('single', $mail)) {
                return array('error' => 'Original company email unavailable.');
            }
            $contact = crm_CompanyRegistry::contactAddress($company, $mail);
            if (!$contact) return array('error' => 'The sender does not match an address on file. No confirmation sent.');
            $replyState = $rec->replyState ?? null;
            if ($replyState == 'sent') return array('sent' => true, 'alreadySent' => true);
            if (in_array($replyState, array('sending', 'uncertain'))) return array('error' => 'Inspect the existing outgoing email and send log; delivery or draft creation is uncertain.', 'outcomeUnknown' => true, 'outgoingId' => $rec->replyId ?? null);
            $context = ai_Agents::getToolContext();
            $session = !empty($context['sessionId']) ? llm_Sessions::fetch($context['sessionId']) : null;
            if (!$session || !$session->scheduledTaskId || $session->parentSessionId) return array('error' => 'Automatic confirmation requires an authorized root scheduled task.');
            ai_ScheduledTasks::authorizeTool($session->id, 'send_email', array());
            $tools = cls::get('ai_toolbox_QuickDocs');
            if (empty($rec->replyId)) {
                if (!trim($body)) return array('error' => 'Confirmation body is empty. No write.');
                // Reserve before creating the reply so a crash cannot produce a second draft.
                $rec->replyState = 'sending';
                crm_CompanyUpdates::save($rec, 'replyState');
                $created = $tools->useTool('create_email', array('where' => '#' . email_Incomings::getHandle($mail->id),
                    'to' => array($contact), 'cc' => array(), 'body' => $body));
                $reply = !empty($created['docHandle']) ? doc_Containers::getDocumentByHandle($created['docHandle']) : null;
                if (!$reply || !$reply->isInstanceOf('email_Outgoings') || !empty($created['error'])) {
                    $rec->replyState = !empty($created['created']) ? 'uncertain' : null;
                    $rec->replyId = $reply ? $reply->that : ($created['id'] ?? null);
                    crm_CompanyUpdates::save($rec, 'replyState,replyId');
                    return $created + array('error' => 'Unable to prepare the confirmation.');
                }
                $rec->replyId = $reply->that;
                $rec->replyState = 'prepared';
                crm_CompanyUpdates::save($rec, 'replyId,replyState');
            }
            $rec->replyState = 'sending';
            crm_CompanyUpdates::save($rec, 'replyState');
            $sent = $tools->useTool('send_email', array('docHandle' => '#' . email_Outgoings::getHandle($rec->replyId), 'to' => array($contact), 'cc' => array()));
            $rec->replyState = !empty($sent['sent']) ? 'sent' : (!empty($sent['outcomeUnknown']) ? 'uncertain' : 'prepared');
            crm_CompanyUpdates::save($rec, 'replyState');
            return $sent;
        } finally {
            core_Locks::release($lock);
        }
    }
}
