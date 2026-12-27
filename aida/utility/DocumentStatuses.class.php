<?php


/**
 * Статусите под документите: четене, добавяне с известие и затваряне
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DocumentStatuses
{
    /** Най-много известени колеги за един статус */
    const MAX_NOTIFY = 5;


    /**
     * Активните статуси на документа, видими за потребителя
     *
     * @param array $args docHandle
     *
     * @return array данните или error и reason
     */
    public static function read($args)
    {
        $doc = self::resolveDocument($args['docHandle']);
        if (is_array($doc)) return $doc;
        $statuses = array();
        foreach (docstatus_Notes::getFor($doc->containerId) as $rec) {
            $statuses[] = array(
                'id'        => (int) $rec->id,
                'severity'  => $rec->severity,
                'text'      => self::plainText($rec->text),
                'author'    => self::nickOf($rec->createdBy ?? null),
                'createdOn' => $rec->createdOn ?? null,
                'source'    => self::plainText(docstatus_Notes::getSourceVerbal($rec)) ?: null,
                'canClose'  => (bool) docstatus_Notes::haveRightFor('close', $rec),
            );
        }

        return array('docHandle' => $doc->docHandle, 'count' => count($statuses), 'statuses' => $statuses);
    }


    /**
     * Нов статус от името на потребителя. Получателите се проверяват преди записа
     *
     * @param array         $args    docHandle, severity, text, sharedWith, notify и quiet - без известяване
     * @param array         $source  sourceClass и sourceId: разговорът или сесията, от която е статусът
     * @param int|null      $aidaId  от чие име са известията
     * @param string|null   $reports класът, който известява (виж dialogs в aida_Commands::run())
     *
     * @return array данните или error и reason
     */
    public static function add($args, $source = array(), $aidaId = null, $reports = null)
    {
        $doc = self::resolveDocument($args['docHandle']);
        if (is_array($doc)) return $doc;
        $severity = $args['severity'];
        if (!in_array($severity, docstatus_Notes::getSeverities(), true)) return self::refuse('severity must be one of: message, warning, error.', 'invalid_params');
        $text = aida_utility_GeneratedText::normalize(trim($args['text']));
        if ($text === '') return self::refuse('text is required: one or two sentences about the document.', 'invalid_params');
        if (!preg_match('/^.{1,' . docstatus_Notes::MAX_TEXT_LEN . '}$/us', $text)) {
            return self::refuse('text is too long: keep it up to ' . docstatus_Notes::MAX_TEXT_LEN . ' characters.', 'invalid_params');
        }
        if (!docstatus_Notes::haveRightFor('add', (object) array('containerId' => $doc->containerId))) {
            return self::refuse('The current user may not add statuses to this document.', 'no_rights');
        }

        $userIds = array();
        foreach ($args['sharedWith'] ?? array() as $nick) {
            $nick = is_scalar($nick) ? trim((string) $nick) : '';
            $user = $nick !== '' ? core_Users::fetch(array("#nick = '[#1#]'", $nick)) : null;
            if (!$user) return self::refuse("Unknown user nick in sharedWith: {$nick}.", 'unknown_user');
            $userIds[$user->id] = $user->id;
        }
        $cannotOpen = array();
        $notify = self::resolveNotify($args['notify'] ?? array(), $doc, $userIds, $cannotOpen);
        if (isset($notify['error'])) return $notify;

        try {
            $id = docstatus_Notes::add($doc->containerId, $severity, $text, ($userIds ? array('sharedUsers' => $userIds) : array()) + $source);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return self::refuse('The status was not saved: ' . $e->getMessage(), 'not_saved');
        }

        $res = array('statusId' => (int) $id, 'docHandle' => $doc->docHandle, 'severity' => $severity, 'applied' => true);
        if ($cannotOpen) {
            $res['notNotified'] = array_values($cannotOpen);
            $res['notNotifiedReason'] = 'They cannot open this document, so they would not see the status: name them in your answer instead.';
        }
        if ($notify && !empty($args['quiet'])) {
            $res['notified'] = array();
            $res['notificationSuppressed'] = 'Scheduled results are delivered through the document status without a duplicate notification.';
        } elseif ($notify) {
            $res += self::notify($notify, $doc, $severity, $text, $aidaId, $reports);
        }

        return $res;
    }


    /**
     * Затваря статус - авторът или администратор
     *
     * @param array $args statusId
     *
     * @return array данните или error и reason
     */
    public static function close($args)
    {
        $id = $args['statusId'];
        if ($id < 1) return self::refuse('statusId is required: an id from ' . aida_Commands::name('docStatuses.list') . '.', 'invalid_params');
        $rec = docstatus_Notes::fetch($id, '*', false);
        if (!$rec || !docstatus_Notes::canAccessDocument($rec->containerId) || !docstatus_Notes::canSee($rec)) {
            return self::refuse('No status with this id is available to the current user.', 'missing_record');
        }
        if (($rec->state ?? null) !== 'active') return array('statusId' => $id, 'closed' => true, 'alreadyClosed' => true);
        if (!docstatus_Notes::haveRightFor('close', $rec)) return self::refuse('Only the author of the status or an administrator may close it.', 'no_rights');
        docstatus_Notes::close($id);

        return array('statusId' => $id, 'closed' => true);
    }


    /**
     * Документът, достъпен за потребителя
     *
     * @return stdClass|array containerId, docHandle, mvc и id; или отказ
     */
    protected static function resolveDocument($handle)
    {
        $resolved = aida_utility_Handles::getDocument($handle);
        if (isset($resolved->error)) return self::refuse($resolved->error, $resolved->reason ?? 'missing_document');
        $containerId = (int) $resolved->mvc->fetchField($resolved->masterId, 'containerId');
        if (!$containerId) return self::refuse('The document has no container and cannot carry statuses.', 'unsupported');

        return (object) array('containerId' => $containerId, 'docHandle' => '#' . $resolved->mvc->getHandle($resolved->masterId),
            'mvc' => $resolved->mvc, 'id' => $resolved->masterId);
    }


    /**
     * Получателите на известието: активни, виждат документа и статуса
     *
     * @param array    $nicks
     * @param stdClass $doc
     * @param array    $sharedUsers само те виждат статуса; празно - всички
     * @param array    $cannotOpen  никовете, които не могат да отворят документа
     *
     * @return array id => ник или отказ
     */
    protected static function resolveNotify($nicks, $doc, $sharedUsers, &$cannotOpen)
    {
        if (!$nicks) return array();
        $resolved = aida_utility_UserNicks::resolve($nicks);
        if (isset($resolved['error'])) return self::refuse('notify: ' . $resolved['error'], 'unknown_user');
        if (count($resolved['users']) > self::MAX_NOTIFY) return self::refuse('notify: at most ' . self::MAX_NOTIFY . ' users.', 'invalid_params');
        $res = array();
        foreach ($resolved['users'] as $userId => $user) {
            if ($sharedUsers && !in_array($userId, $sharedUsers)) {
                return self::refuse("notify: {$user->nick} is not in sharedWith and would not see the status. Nothing was saved.", 'invalid_params');
            }
            // Без право за документа (напр. склад през зоната) статусът се записва за останалите
            if ($doc->mvc->haveRightFor('single', $doc->id, $userId)) $res[$userId] = $user->nick;
            else $cannotOpen[$userId] = $user->nick;
        }

        return $res;
    }


    /**
     * Известие от името на Аида към отчета за документа за всеки получател
     *
     * @return array notified, а при грешка след записа и notifyError
     */
    protected static function notify($users, $doc, $severity, $text, $aidaId, $reports)
    {
        $res = array('notified' => array());
        if (!$aidaId || !$reports || !core_Users::isActiveUserId($aidaId)) return $res;
        $requester = core_Users::fetchField(core_Users::getCurrent(), 'nick');
        // Известието е до 255 знака
        $message = preg_replace('/^(.{255}).+$/us', '$1', "Аида (от {$requester}): {$doc->docHandle} - " . self::plainText($text));
        core_Users::sudo($aidaId);
        try {
            foreach ($users as $userId => $nick) {
                if ($reports::notify($message, array($doc->mvc, 'single', $doc->id), $userId, $severity === 'message' ? 'normal' : 'warning')) $res['notified'][] = $nick;
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Статусът вече е записан: отказ би довел до втори
            $res['notifyError'] = 'The status is saved, but not everyone was notified: ' . $e->getMessage();
        } finally {
            core_Users::exitSudo();
        }

        return $res;
    }


    /** Текст без HTML и bbCode, на един ред */
    protected static function plainText($text)
    {
        $text = preg_replace('/\[\/?[a-z][^\]]*\]/i', '', strip_tags((string) $text));

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES, 'UTF-8')));
    }


    protected static function nickOf($userId)
    {
        if (!$userId) return null;
        if ((int) $userId < 1) return 'system';

        return (string) (core_Users::fetchField($userId, 'nick') ?: $userId);
    }


    protected static function refuse($message, $reason)
    {
        return array('error' => $message, 'reason' => $reason);
    }
}
