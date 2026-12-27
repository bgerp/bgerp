<?php


/**
 * Създаване на бележка, коментар и имейл с едно извикване, през формите на документите. Записва само чернова.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_QuickDocument
{
    /**
     * Бележка в нова нишка в папката
     *
     * @param array $args     folderHandle, title, body, author (ai или user), sourceHandle, sharedWith (никове)
     * @param array $identity виж aida_utility_DocumentAuthor
     *
     * @return array виж save()
     */
    public static function createNote($args, $identity = array())
    {
        $target = self::prepare($args, 'folderHandle');
        if (isset($target['error'])) return $target;
        if ($target['ctx']->type !== 'folder') return self::refuse('A note requires a folder handle and always starts a new thread.', 'invalid_context');
        $fields = array('body' => $args['body']);
        if (isset($args['sourceHandle'])) {
            $source = self::getSource($args['sourceHandle']);
            if (is_array($source)) return $source;
            $fields['originId'] = $source->fetchField('containerId');
        }
        if (trim($args['title']) === '') return self::refuse('title is required.', 'invalid_params');
        $fields['subject'] = $args['title'];

        return self::saveShared('doc_Notes', $fields, $target['where'], $args, $identity);
    }


    /**
     * Коментар в нишката; при документ той е произходът. С progress (0-100) е прогрес по задача
     *
     * @param array $args     where, body, author (ai или user), sharedWith (никове), progress
     * @param array $identity
     *
     * @return array виж save()
     */
    public static function createComment($args, $identity = array())
    {
        $target = self::prepare($args, 'where');
        if (isset($target['error'])) return $target;
        if ($target['ctx']->type !== 'thread') return self::refuse('A comment requires an existing document or thread.', 'invalid_context');
        $fields = array('body' => $args['body']);
        $source = null;
        if (self::isDocument($target['where'])) {
            $source = self::getSource($target['where']);
            if (is_array($source)) return $source;
            $fields['originId'] = $source->fetchField('containerId');
        }
        $button = null;
        if (isset($args['progress'])) {
            if ($args['progress'] < 0 || $args['progress'] > 100) return self::refuse('progress must be a number from 0 to 100.', 'invalid_params');
            if (!$source || !$source->isInstanceOf('cal_Tasks')) return self::refuse('progress requires where to be a task handle, e.g. #Tsk123.', 'invalid_context');
            $button = self::getProgressButton($target['where']);
            if (isset($button['error'])) return $button;
            $fields['progress'] = $args['progress'];
        }

        return self::saveShared('doc_Comments', $fields, $target['where'], $args, $identity, $button);
    }


    /**
     * Чернова на изходящ имейл от питащия или от разрешен колега, с цитирани файлове и документи и с подпис
     *
     * @param array $args     where, to, cc, subject, body, author, attachments, attachDocuments, appendSignature
     * @param array $identity
     *
     * @return array виж save(); citedNotAttached и notOfferedForSending - от aida_utility_EmailSending::notAttached()
     */
    public static function createEmail($args, $identity = array())
    {
        // Имейлът е от потребителя или от колега, разрешен от задачата по разписание - никога от Аида
        $author = $args['author'] ?? 'user';
        $colleagueId = aida_utility_DocumentAuthor::getColleague($author, $identity);
        if ($author !== 'user' && !$colleagueId) return self::refuse('Invalid author: omit it, pass "user" or, in a scheduled task, the nick of a colleague it allows.', 'invalid_author');
        $target = self::prepare($args, 'where');
        if (isset($target['error'])) return $target;
        $where = $target['where'];
        $fields = array('body' => $args['body']);
        $source = null;
        if (self::isDocument($where)) {
            $source = self::getSource($where);
            if (is_array($source)) return $source;
        }
        $reply = $source && $source->isInstanceOf('email_Incomings');
        if ($source && !$reply && !aida_utility_EmailSending::canBeOrigin($source)) {
            // Документ без бутон „Имейл“ не е произход - имейлът е само в нишката му
            $where = (string) $source->fetchField('threadId');
            $source = null;
        }
        if ($source) $fields['originId'] = $source->fetchField('containerId');
        // Темата на отговор идва от произхода в родната форма
        if (isset($args['subject'])) {
            if (trim($args['subject']) === '') return self::refuse('subject must be non-empty text.', 'invalid_params');
            $fields['subject'] = $args['subject'];
        } elseif (!$source) {
            return self::refuse('subject is required for a new email.', 'invalid_params');
        }
        foreach (array('to' => 'email', 'cc' => 'emailCc') as $input => $field) {
            // При друг документ-произход получателите по подразбиране идват от родната форма
            if (!isset($args[$input]) && $source && !$reply) continue;
            $resolved = aida_utility_EmailSending::resolveAddresses($args[$input] ?? ($input === 'to' && $reply ? array($source->fetchField('fromEml')) : array()));
            if (isset($resolved['error'])) return $resolved;
            $fields[$field] = $resolved['addresses'];
        }
        if (($fields['email'] ?? null) === '') return self::refuse('At least one recipient is required.', 'no_recipient');
        $files = aida_utility_EmailSending::resolveFiles($args['attachments'] ?? array());
        if (isset($files['error'])) return $files;
        foreach ($files['names'] as $fh => $fileName) {
            // Маркер, поставен до изречението за файла, не се повтаря в края
            if (strpos($fields['body'], "[file={$fh}]") === false) {
                $fields['body'] .= "\n[file={$fh}]" . str_replace(array('[', ']'), '', $fileName) . '[/file]';
            }
        }
        $docs = aida_utility_EmailSending::resolveDocuments($args['attachDocuments'] ?? array());
        if (isset($docs['error'])) return $docs;
        // Формата за изпращане предлага само документи, цитирани в текста
        foreach ($docs['handles'] as $handle) {
            if (!preg_match('/#' . preg_quote($handle, '/') . '(?![0-9])/i', $fields['body'])) $fields['body'] .= "\n#{$handle}";
        }
        // Подписът е последен и влиза в текста на черновата
        $signature = aida_utility_EmailSignature::PARAM;
        $fields = aida_utility_EmailSignature::apply($fields + array($signature => $args[$signature] ?? null), $target['ctx'], $colleagueId);
        if (is_string($fields)) return self::refuse($fields, 'invalid_params');

        return self::save('email_Outgoings', $fields + array($signature => false), $where, $author, $identity, null, function ($rec) use ($docs, $files) {
            return aida_utility_EmailSending::notAttached($rec->id, $docs['names'], $files['names']);
        });
    }


    /**
     * Общите проверки: текстът и мястото. Връща where и ctx или отказ
     */
    protected static function prepare($args, $place)
    {
        foreach (array('body', $place) as $name) {
            if (trim($args[$name]) === '') return self::refuse("{$name} is required.", 'invalid_params');
        }
        $where = trim($args[$place]);
        $ctx = aida_utility_Handles::getContext($where);

        return ($ctx->type ?? 'error') === 'error' ? self::refuse($ctx->error ?? 'Invalid context.', 'invalid_context') : array('where' => $where, 'ctx' => $ctx);
    }


    /** Дали мястото е документ, а не папка или номер на нишка */
    protected static function isDocument($where)
    {
        return (bool) preg_match('/^#(?!F\d+$)/', $where);
    }


    /**
     * Документът-източник или отказ
     *
     * @return core_ObjectReference|array
     */
    protected static function getSource($handle)
    {
        $source = doc_Containers::getDocumentByHandle($handle);

        return $source && $source->haveRightFor('single') ? $source : self::refuse('Source document not found or not accessible.', 'missing_document');
    }


    /**
     * Бутонът за прогрес на задачата: sourceHandle и sourceAction или отказ.
     * Обикновеният коментар също има originId, затова прогресът се избира изрично
     */
    protected static function getProgressButton($handle)
    {
        $error = null;
        $source = aida_utility_DocumentForm::resolveSourceDoc($handle, $error);
        if (!$source) return is_array($error) ? $error : self::refuse($error ?: 'The task is no longer accessible.', 'missing_document');
        $buttons = aida_utility_DocumentForm::getSourceButtons($source);
        if (isset($buttons['error'])) return $buttons;
        $comments = cls::get('doc_Comments');
        $driverField = $comments->driverClassField ?? 'driverClass';
        $driver = cal_Progresses::getClassId();
        $actions = array_filter(aida_utility_DocumentForm::getSourceActions($comments, $source, $buttons), function ($action) use ($driverField, $driver) {
            return ($action['params'][$driverField] ?? null) == $driver;
        });
        if (count($actions) !== 1) return self::refuse('This task does not offer a unique available progress action.', 'not_offered');
        $action = reset($actions);

        return array('sourceHandle' => $source->handle, 'sourceAction' => $action['id']);
    }


    /**
     * Записва бележка или коментар и проверява споделянето с колегите
     */
    protected static function saveShared($type, $fields, $where, $args, $identity, $button = null)
    {
        $author = $args['author'] ?? 'ai';
        if (!in_array($author, array('ai', 'user'), true)) return self::refuse('Invalid author.', 'invalid_author');
        $resolved = aida_utility_UserNicks::resolve($args['sharedWith'] ?? array());
        if (isset($resolved['error'])) return $resolved;
        $nicks = array_map(function ($user) { return $user->nick; }, $resolved['users']);
        if ($nicks) $fields['sharedUsers'] = keylist::fromArray(array_combine(array_keys($nicks), array_keys($nicks)));

        return self::save($type, $fields, $where, $author, $identity, $button, function ($rec) use ($nicks) {
            if (!$nicks) return array();
            // Отчитаме записаното споделяне, за да не се съобщава непроверено
            $missing = array_diff_key($nicks, keylist::toArray($rec->sharedUsers ?? ''));
            $res = array('sharedWith' => array_values(array_diff_key($nicks, $missing)));

            return $missing ? self::refuse('The draft was saved but not shared with: ' . implode(', ', $missing) . '.', 'not_shared') + $res : $res;
        });
    }


    /**
     * Записва черновата през формата на документа
     *
     * @param callable $describe по записания документ връща допълнителните данни или отказ
     *
     * @return array document (type, id, docHandle), state и данните от $describe. Отказът на формата е винаги с document,
     *               макар и null; needsConfirmation и warnings - формата предупреждава и нищо не е записано
     */
    protected static function save($type, $fields, $where, $author, $identity, $button, callable $describe)
    {
        $args = array('type' => $type, 'params' => $fields, 'contextHandle' => $where, 'author' => $author) + (array) $button;
        try {
            $res = aida_utility_CurrentContext::run(null, function () use ($args, $identity) { return aida_utility_DocumentForm::create($args, $identity); }, true);
        } catch (core_exception_Expect $e) {
            wp('AIDA_DOCUMENTS_ERR', $e);
            log_System::logErr('AIDA_DOCUMENTS_ERR:' . $e->getMessage());
            $res = self::refuse('A problem occurred while saving the document', 'failed');
        }
        if (is_array($res['error'] ?? null)) {
            // Пренасочване по време на записа
            $error = $res['error'];
            $res = array('error' => $error['message'], 'outcomeUnknown' => true) + array_diff_key($error, array('code' => true, 'message' => true, 'writeOutcome' => true));
        }
        if (empty($res['document']['docHandle'])) return $res + array('document' => null);

        $created = array('document' => $res['document'], 'state' => 'draft');
        try {
            $rec = cls::get($type)->fetch($res['document']['id'], '*', false);
            $created['state'] = $rec->state ?? 'draft';

            return isset($res['error']) ? $res + $created : $describe($rec) + $created;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Черновата вече я има: грешката я носи, за да не се създаде втора
            return self::refuse($e->getMessage(), 'check_failed') + $created;
        }
    }


    /** Отказ без запис */
    protected static function refuse($message, $reason)
    {
        return array('error' => $message, 'reason' => $reason);
    }
}
