<?php


/**
 * Изпращане на чернова на имейл през родната форма „Изпращане“ и проверките преди него.
 * Дали потребителят е съгласен, решава питащият. Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_EmailSending
{
    /**
     * Проверява черновата, получателите и прикачените файлове и без $expectedVersion само показва какво ще тръгне.
     * Изпраща, когато $expectedVersion е version от показаното: тръгва точно това, на което питащият се е съгласил
     *
     * @param array $args docHandle, to, cc, from, attachments, attachDocuments, sendOn, expectedVersion
     *
     * @return array needsConfirmation, proposal, contentHash, version и fromOptions; резултатът на send() или отказ
     */
    public static function run($args)
    {
        $handle = trim($args['docHandle']);
        if ($handle === '') return self::refuse('docHandle is required.', 'invalid_params');
        $doc = doc_Containers::getDocumentByHandle($handle);
        if (!$doc || !$doc->haveRightFor('single') || !$doc->isInstanceOf('email_Outgoings')) return self::refuse('Outgoing email not found or not accessible.', 'missing_document');
        $mvc = cls::get('email_Outgoings');
        $rec = $mvc->fetch($doc->that, '*', false);
        $state = $rec ? ($rec->state ?? null) : null;
        if ($state !== 'draft') return self::refuse('Only a saved draft can be sent; this email is ' . ($state ?? 'missing') . '. Inspect it; do not send it again.', 'not_draft');
        if (!$mvc->haveRightFor('send', $rec)) return self::refuse('No permission to send this email.', 'no_rights');
        // Получателите на формата „Изпращане“: тези на черновата, освен ако не са подадени други
        $recipients = array('email' => (string) ($rec->email ?? ''), 'emailCc' => (string) ($rec->emailCc ?? ''));
        foreach (array('to' => 'email', 'cc' => 'emailCc') as $input => $field) {
            if (!isset($args[$input])) continue;
            $resolved = self::resolveAddresses($args[$input]);
            if (isset($resolved['error'])) return $resolved;
            $recipients[$field] = $resolved['addresses'];
        }
        if (trim($recipients['email']) === '') return self::refuse('The draft has no recipient. Supply to.', 'no_recipient');
        $files = self::resolveFiles($args['attachments'] ?? array());
        if (isset($files['error'])) return $files;
        $docs = self::resolveDocuments($args['attachDocuments'] ?? array());
        if (isset($docs['error'])) return $docs;
        $handle = '#' . $doc->getHandle();
        // Преди въпроса: потребителят не потвърждава писмо, което ще тръгне без файловете си
        if ($error = self::notOffered($rec, array_values($files['handles']), $docs['names'])) return array('docHandle' => $handle) + $error;
        $sendOn = null;
        if (($args['sendOn'] ?? '') !== '') {
            $parsed = self::parseSendOn($args['sendOn']);
            if (isset($parsed['error'])) return $parsed;
            $sendOn = $parsed['sendOn'];
        }
        $from = self::resolveSender($rec, $args['from'] ?? null);
        if (isset($from['error'])) return $from;
        $proposal = $recipients + array('docHandle' => $handle, 'from' => $from['email'], 'subject' => (string) ($rec->subject ?? ''), 'attachments' => array_values($files['names']))
            + ($docs['names'] ? array('attachDocuments' => $docs['names']) : array())
            + ($sendOn ? array('sendOn' => substr($sendOn, 0, 16) . ' ' . date_default_timezone_get()) : array());
        $contentHash = hash('sha256', ($rec->subject ?? '') . "\n" . ($rec->body ?? ''));
        $version = hash('sha256', serialize(array($proposal, array_values($files['handles']), $contentHash)));
        if (!isset($args['expectedVersion'])) {
            return array('needsConfirmation' => true, 'proposal' => $proposal, 'contentHash' => $contentHash, 'version' => $version, 'fromOptions' => array_values($from['options']));
        }
        if ($args['expectedVersion'] !== $version) return array('docHandle' => $handle) + self::refuse('Not sent: the email changed after it was shown for confirmation. Read it again.', 'stale_document');

        return array('docHandle' => $handle) + self::send($doc->that, array_values($files['handles']), $docs['names'], $recipients['email'], $recipients['emailCc'], $sendOn, $from['id']);
    }


    /** Отказ без изпращане */
    protected static function refuse($message, $reason)
    {
        return array('error' => $message, 'reason' => $reason);
    }


    /**
     * Поисканите файлове и документи, които родната форма няма да приложи, защото не са цитирани в текста:
     * тя пропуска файловете мълчаливо
     *
     * @param stdClass $rec       email_Outgoings
     * @param array    $files     манипулатори
     * @param array    $documents имена от resolveDocuments()
     *
     * @return array|null отказът или null
     */
    public static function notOffered($rec, $files, $documents)
    {
        if (!$files && !$documents) return null;
        $mvc = cls::get('email_Outgoings');
        $offered = (array) $mvc->GetPossibleTypeConvertings($rec->id);
        if ($missing = array_diff($documents, array_keys($offered))) {
            return array('sent' => false, 'reason' => 'not_offered', 'error' => 'The send form does not offer ' . implode(', ', $missing)
                . '. Only documents cited in the email body can be attached, in the formats the form offers.', 'offeredDocuments' => array_keys($offered));
        }
        if (!$files) return null;
        $offeredFiles = (array) $mvc->getAttachments($rec);
        // Като формата: предлагат се и файловете на цитираните документи
        foreach (array_diff($files, array_keys($offeredFiles)) ? array_keys($offered) : array() as $name) {
            $info = doc_RichTextPlg::getFileInfo($name);
            $class = $info['className'] ?? null;
            $docRec = $class ? $class::fetchByHandle($info) : null;
            if ($docRec) $offeredFiles += (array) $class::getAttachments($docRec->id);
        }
        $missing = array_diff($files, array_keys($offeredFiles));
        if (!$missing) return null;

        return array('sent' => false, 'reason' => 'not_cited', 'notCitedFiles' => array_values($missing), 'error' => 'Not sent: the email body does not cite ' . implode(', ', $missing)
            . ', so these files would not go out. Add each [file=XXXXXX]name.ext[/file] marker to the body with ' . aida_Commands::name('documents.edit') . ', then send.');
    }


    /**
     * Дали имейлът може да се основава на документа - като бутона „Имейл“ в изгледа му
     * (doc_EmailCreatePlg и правото sendemail); иначе имейлът е само в нишката му.
     */
    public static function canBeOrigin($doc)
    {
        $mvc = $doc->instance ?? null;
        if (!is_object($mvc) || !$mvc->hasPlugin('doc_EmailCreatePlg')) return false;
        // Същите подразбиращи се права като при бутона
        setPartIfNot($mvc, 'canEmailDraft', false);
        setPartIfNot($mvc, 'canSendemail', 'powerUser');

        return (bool) $mvc->haveRightFor('sendemail', $mvc->fetch($doc->that));
    }


    /**
     * Документи за прикачане: '#Sal12' или '#Msg7.eml' -> имена като в „Документи“ (SAL12.pdf)
     */
    public static function resolveDocuments($items)
    {
        if ($items === null) $items = array();
        if (!is_array($items)) return array('error' => 'attachDocuments must be an array of document handles.');
        $res = array('handles' => array(), 'names' => array());
        foreach ($items as $item) {
            if (!is_string($item) || !preg_match('/^#?([a-z]{1,3}[0-9]{1,10})(?:\.([a-z0-9]{2,5}))?$/i', trim($item), $m)) {
                return array('error' => 'Invalid document handle in attachDocuments: ' . (is_string($item) ? $item : gettype($item)) . '.');
            }
            $doc = doc_Containers::getDocumentByHandle('#' . $m[1]);
            if (!$doc || !$doc->haveRightFor('single')) return array('error' => "Document #{$m[1]} not found or not accessible.");
            $handle = $doc->getHandle();
            $res['handles'][$handle] = $handle;
            $name = strtoupper($handle) . '.' . strtolower($m[2] ?? 'pdf');
            $res['names'][$name] = $name;
        }
        $res['names'] = array_values($res['names']);

        return $res;
    }


    /**
     * Черновата само цитира документите и файловете: кои няма да тръгнат, ако не се посочат при изпращането
     *
     * @param int   $id        email_Outgoings
     * @param array $documents имена от resolveDocuments()
     * @param array $files     [манипулатор => име]
     *
     * @return array празен, когато няма такива
     */
    public static function notAttached($id, $documents, $files)
    {
        if (!$documents && !$files) return array();
        // Избраните по подразбиране във формата „Изпращане“ тръгват и без посочване (виж send())
        $offered = $documents ? (array) cls::get('email_Outgoings')->GetPossibleTypeConvertings($id) : array();
        $documents = array_filter($documents, function ($name) use ($offered) { return ($offered[$name] ?? null) !== 'on'; });
        $names = array_merge(array_values($documents), array_values($files));
        if (!$names) return array();
        $res = array('citedNotAttached' => $names);
        $missing = array_values(array_diff($documents, array_keys($offered)));

        return $missing ? $res + array('notOfferedForSending' => $missing) : $res;
    }


    /**
     * Отложено изпращане: '2026-11-03 08:59 Europe/Berlin' (местно време и зоната му) -> време на bgERP
     */
    public static function parseSendOn($value)
    {
        if (!is_string($value) || !preg_match('#^(\d{4}-\d{2}-\d{2} \d{2}:\d{2})\s+(\S+)$#', trim($value), $m)) {
            return array('reason' => 'invalid_params', 'error' => "sendOn must be 'YYYY-MM-DD HH:MM Area/City', e.g. '2026-11-03 08:59 Europe/Berlin'.");
        }
        try {
            $time = DateTime::createFromFormat('!Y-m-d H:i', $m[1], new DateTimeZone($m[2]));
        } catch (Exception $e) {
            // redirect-catch: terminal - само вградени DateTime/DateTimeZone; няма bgERP пренасочвания.
            $time = false;
        }
        // Обратната проверка хваща несъществуващи дати и часове (31.11, 25:00, преминаване към лятно време)
        if (!$time || $time->format('Y-m-d H:i') !== $m[1]) return array('reason' => 'invalid_params', 'error' => 'Invalid sendOn date, time or time zone: ' . $value . '.');
        $time->setTimezone(new DateTimeZone(date_default_timezone_get()));

        return array('sendOn' => $time->format('Y-m-d H:i:s'));
    }


    /** Имената на файловете, които формата е приела за прикачване */
    protected static function fileNames($set)
    {
        $res = array();
        foreach (type_Set::toArray($set) as $fh) {
            $file = fileman_Files::fetchByFh($fh);
            $res[] = $file->name ?? $fh;
        }

        return $res;
    }


    /**
     * Подателят от адресите на полето „От адрес“ в родната форма: поисканият или нейният по подразбиране.
     * Връща array(id, email, options => id => имейл) или error със списъка на позволените.
     */
    protected static function resolveSender($rec, $requested)
    {
        try {
            $options = (array) email_Inboxes::getFromEmailOptions($rec->folderId ?? null);
        } catch (core_exception_Expect $e) {
            // Като email_Outgoings::getDefaultInboxId(): без кутии няма избор
            $options = array();
        }
        if ($requested === null || $requested === '') {
            $id = email_Outgoings::getDefaultInboxId($rec->folderId ?? null);

            return array('id' => $id, 'email' => $id ? (string) ($options[$id] ?? email_Inboxes::fetchField($id, 'email')) : null, 'options' => $options);
        }
        if (!is_string($requested)) return array('error' => 'from must be an email address.');
        $id = array_search(strtolower(trim($requested)), array_map('strtolower', $options));
        if ($id === false) {
            return array('reason' => 'not_offered', 'error' => "The send form does not offer the sender {$requested}. Nothing was sent; choose one of fromOptions.", 'fromOptions' => array_values($options));
        }

        return array('id' => $id, 'email' => (string) $options[$id], 'options' => $options);
    }


    /** Файловите хендъли от аргумент: array(handles => fh, names => fh => име) или error. */
    public static function resolveFiles($files)
    {
        if (!is_array($files)) return array('error' => 'attachments must be an array of file handles.');
        $res = array('handles' => array(), 'names' => array());
        foreach ($files as $fh) {
            if (!is_string($fh)) return array('error' => 'Invalid file handle.');
            $file = fileman_Files::fetchByFh($fh);
            if (!$file || !fileman_Files::haveRightFor('single', $file)) return array('error' => 'Attachment not found or not accessible.');
            $res['handles'][$fh] = $fh;
            $res['names'][$fh] = $file->name ?? $fh;
        }

        return $res;
    }


    /**
     * Адресите от имейли и хендъли на контрагенти или папките им: array(addresses => низ) или error
     */
    public static function resolveAddresses($values)
    {
        if (is_string($values)) $values = array($values);
        if (!is_array($values)) return array('error' => 'Recipients must be email addresses or contact handles.');
        $emails = array();
        foreach ($values as $value) {
            if (!is_string($value)) return array('error' => 'Invalid recipient.');
            $value = trim($value);
            if (strpos($value, '#') === 0) {
                if (preg_match('/^#F\d+$/D', $value)) {
                    $folder = doc_Folders::getByHandle($value);
                    if (!$folder || !doc_Folders::haveRightToObject($folder, core_Users::getCurrent())) return array('error' => 'Contact folder not found or not accessible.');
                    $doc = doc_Folders::getCover($folder->id);
                } else {
                    $doc = doc_Containers::getDocumentByHandle($value);
                }
                if (!$doc || !$doc->haveRightFor('single') || (!$doc->isInstanceOf('crm_Companies') && !$doc->isInstanceOf('crm_Persons'))) return array('error' => 'Contact not found or not accessible.');
                $value = $doc->fetchField('email') ?: ($doc->isInstanceOf('crm_Persons') ? $doc->fetchField('buzEmail') : '');
            }
            $parsed = type_Emails::toArray($value);
            if (!$parsed) return array('error' => 'Recipient has no email address.');
            foreach ($parsed as $email) {
                if (!type_Email::isValidEmail($email)) return array('error' => 'Invalid email address.');
                $emails[strtolower($email)] = $email;
            }
        }

        return array('addresses' => implode(', ', $emails));
    }


    /**
     * Изпраща чернова през родната форма „Изпращане“. $to и $cc заместват адресите на черновата само
     * за това изпращане - както при промяна на полетата във формата. $sendOn (време на bgERP) е
     * полето „Отложено изпращане“: имейлът става заявка и тръгва в този час. $fromId е кутията
     * „От адрес“; без нея - тази по подразбиране на формата.
     */
    public static function send($id, $attachments, $documents = array(), $to = null, $cc = null, $sendOn = null, $fromId = null)
    {
        $mvc = cls::get('email_Outgoings');
        $rec = $mvc->fetch($id, '*', false);
        if (!$rec || !$mvc->haveRightFor('send', $rec)) return array('error' => 'No permission to send this email.', 'reason' => 'no_rights', 'sent' => false);
        // Същите документи като в родната форма: избраните по подразбиране плюс поисканите
        $offered = (array) $mvc->GetPossibleTypeConvertings($id);
        if ($error = self::notOffered($rec, $attachments, $documents)) return $error;
        $documentsSet = array_keys(array_filter($offered, function ($checked) { return $checked === 'on'; }));
        $documentsSet = array_values(array_unique(array_merge($documentsSet, $documents)));
        $request = Request::$vars;
        $protected = Request::$protected;
        $method = $_SERVER['REQUEST_METHOD'] ?? null;
        $started = false;
        $capture = (object) array('messages' => array());
        $plugins = cls::get('core_Plugins');
        cls::get('core_Statuses');
        $plugins->setPlugin('core_Statuses', 'aida_plg_StateActionStatus', 'private', 'aidaStateActionStatus');
        if (cls::load('status_Messages', true)) $plugins->setPlugin('status_Messages', 'aida_plg_StateActionStatus', 'private', 'aidaStateActionStatus');
        $modeDepth = count(Mode::$stack);
        Mode::push('aiDocumentStateAction', $capture);
        try {
            aida_utility_DocumentForm::resetRequest(array('_GET' => array(), '_POST' => array()));
            Request::$protected = array();
            $_SERVER['REQUEST_METHOD'] = 'POST';
            Request::push(array('Ctr' => 'email_Outgoings', 'Act' => 'send', 'id' => $id, 'Cmd' => 'send', 'Ignore' => '',
                'emailsTo' => $to ?? ($rec->email ?? ''), 'emailsCc' => $cc ?? ($rec->emailCc ?? ''),
                'boxFrom' => $fromId ?: email_Outgoings::getDefaultInboxId($rec->folderId), 'encoding' => 'utf-8',
                'attachmentsSet' => implode(',', $attachments), 'documentsSet' => implode(',', $documentsSet),
                'delay' => $sendOn ? date('d.m.Y H:i', strtotime($sendOn)) : '', 'waiting' => ''));
            $data = new stdClass();
            $mvc->prepareSendForm($data);
            $data->form->input();
            $mvc->invoke('AfterInputSendForm', array($data->form));
            if (!$data->form->isSubmitted() || $data->form->gotErrors()) {
                return array('sent' => false, 'reason' => 'form_errors', 'error' => 'The native send form did not accept the email. Open the created draft to review its validation messages.',
                    'validation' => aida_utility_Text::clean($data->form->renderHtml()->getContent()));
            }
            $mvc->requireRightFor('send', $data->rec);
            $lg = email_Outgoings::getLanguage($rec->originId ?? null, $rec->threadId ?? null, $rec->folderId ?? null, $rec->body ?? '');
            $started = true;
            $redirectUrl = null;
            $sendModeDepth = count(Mode::$stack);
            try {
                email_Outgoings::send($data->rec, $data->form->rec, $lg);
            } catch (core_exception_Redirect $e) {
                $redirectUrl = $e->url;
                if ($e->statusMessage !== null) {
                    $capture->messages[] = array('type' => $e->messageType, 'text' => trim(strip_tags(tr('|*' . $e->statusMessage))));
                }
            } finally {
                while (count(Mode::$stack) > $sendModeDepth) Mode::pop();
            }
            $fresh = $mvc->fetch($id, '*', false);
            $errors = array_filter($capture->messages, function ($m) { return in_array($m['type'], array('error', 'warning'), true); });
            $sent = !$errors && !empty($fresh->lastSendedOn) && in_array($fresh->state ?? null, array('closed', 'waiting'), true);
            // Отложеното изпращане оставя имейла заявка до часа си
            $scheduled = $sendOn && !$errors && ($fresh->state ?? null) === 'pending';
            $result = array('sent' => $sent, 'from' => (string) email_Inboxes::fetchField($data->form->rec->boxFrom ?? 0, 'email'),
                'state' => $fresh->state ?? null, 'attachedDocuments' => $documentsSet,
                'attachedFiles' => self::fileNames($data->form->rec->attachmentsSet ?? ''), 'messages' => $capture->messages);
            if ($sendOn) $result += array('scheduled' => $scheduled, 'sendOn' => substr($sendOn, 0, 16) . ' ' . date_default_timezone_get());
            if ($redirectUrl !== null) $result['redirectUrl'] = $redirectUrl;
            if (!$sent && !$scheduled) $result += array('reason' => 'not_confirmed', 'error' => 'Sending failed or was only partially confirmed. Inspect this outgoing email and its send log before any retry.', 'outcomeUnknown' => true);

            return $result;
        } catch (core_exception_Redirect $e) {
            return aida_utility_CurrentContext::interrupt($e, $started) + array('sent' => false, 'outcomeUnknown' => $started, 'id' => $id, 'messages' => $capture->messages);
        } catch (Throwable $e) {
            // Само „500 Грешка в сървъра“ не помага: кой expect() е спрял, с файла и реда
            return array('error' => $e->getMessage(), 'reason' => $started ? 'send_failed' : 'form_failed', 'sent' => false, 'outcomeUnknown' => $started,
                'messages' => $capture->messages, 'detail' => aida_utility_DocumentForm::debugExceptionMsg($e, $started ? 'send' : 'form'));
        } finally {
            // Журналът взима потребителя при запис: изпращането от името на колега остава негово
            if ($started) log_Data::flush();
            while (count(Mode::$stack) > $modeDepth) Mode::pop();
            Request::$vars = $request;
            Request::$protected = $protected;
            if ($method === null) unset($_SERVER['REQUEST_METHOD']);
            else $_SERVER['REQUEST_METHOD'] = $method;
        }
    }
}
