<?php


/**
 * Известяване за разговор и споделянето му, до пет известия в един ход
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DialogSharing
{
    /**
     * @param array    $models  класовете с разговорите, ходовете, бележките и отчетите
     * @param int|null $aidaId  от чие име са известията
     * @param array    $params  dialogId, key - повторение със същия ключ връща готовия резултат; nick, message, priority или nicks
     * @param bool     $sharing
     *
     * @return array данните или error и reason
     */
    public static function run($models, $aidaId, $params, $sharing)
    {
        list($dialogs, $turns, , $reports) = $models;
        $dialog = !empty($params['dialogId']) ? $dialogs::fetch($params['dialogId'], '*', false) : null;
        if (!$dialog || !$dialogs::haveRightFor('single', $dialog)) return array('error' => 'No accessible current conversation.', 'reason' => 'no_access');
        $turn = $turns::getActiveTurn($dialog->id);
        if (!$turn) return array('error' => 'Notifications require an active conversation turn.', 'reason' => 'conflict');
        if ($sharing && !$dialogs::haveRightFor('share', $dialog)) return array('error' => 'Only the owner may share this conversation.', 'reason' => 'no_rights');
        $resolved = aida_utility_UserNicks::resolve($sharing ? $params['nicks'] : array($params['nick']));
        if (isset($resolved['error'])) return $resolved;
        $priority = $params['priority'] ?? 'normal';
        if (!in_array($priority, array('normal', 'warning', 'alert'), true)) return array('error' => 'Invalid priority.');
        $message = $params['message'] ?? '';
        if (!$sharing && (trim($message) === '' || mb_strlen($message) > 1000)) return array('error' => 'message must contain 1 to 1000 characters.');
        if (!$sharing && (!$aidaId || !core_Users::isActiveUserId($aidaId))) return array('error' => 'An active Aida user is required for notifications.', 'reason' => 'unavailable');
        $key = 'aiDialogNotifications_' . $turn->id;
        $lock = $dialogs::SHARING_LOCK_PREFIX . $dialog->id;
        if (!core_Locks::obtain($lock, 30, 1)) return array('error' => 'Another notification or share is in progress for this conversation. Try again.', 'reason' => 'busy');
        try {
            // UI shares use this dialog lock too. The notification budget remains per turn.
            $dialog = $dialogs::fetch($dialog->id, '*', false);
            if (!$dialogs::haveRightFor($sharing ? 'share' : 'single', $dialog)) return array('error' => 'Conversation access changed.', 'reason' => 'no_rights');
            $before = keylist::toArray($dialog->sharedUsers ?? '');
            $newUsers = array();
            foreach ($resolved['users'] as $id => $user) {
                if (!core_Users::haveRole('ai', $id)) return array('error' => 'Recipient cannot open conversations: the ai role is required.', 'reason' => 'no_access');
                $member = (int) ($dialog->createdBy ?? 0) === (int) $id || $dialogs::isSharedWith($dialog, $id);
                if (!$sharing && (!$member || !$dialogs::haveRightFor('single', $dialog, $id))) return array('error' => 'Recipient has no access to this conversation. Use ' . aida_Commands::name('dialogs.share') . ' with the owner\'s permission (sharing notifies automatically), or create a note/comment with sharedWith or @nick.', 'reason' => 'no_access');
                if (!$sharing || !$member) $newUsers[$id] = $user;
            }
            $budget = core_Permanent::get($key) ?: array('count' => 0, 'calls' => array());
            $callId = $params['key'] ?? null;
            if ($callId && isset($budget['calls'][$callId])) return $budget['calls'][$callId];
            if ($budget['count'] + count($newUsers) > 5) return array('error' => 'At most five notifications are allowed in one conversation turn, including sharing notifications.', 'reason' => 'limit');
            $result = array('dialogId' => $dialog->id, 'notified' => array(), 'sharedWith' => array(),
                'url' => toUrl(array($dialogs, 'single', $dialog->id), 'absolute'));
            // Reserve before side effects: an interrupted call cannot evade the turn limit.
            $budget['count'] += count($newUsers);
            if ($callId) $budget['calls'][$callId] = array('error' => 'This notification call was already attempted. Inspect the conversation; do not repeat automatically.', 'outcomeUnknown' => true);
            core_Permanent::set($key, $budget, 10080);
            if ($sharing && $newUsers) {
                $ids = array_unique(array_merge(array_values($before), array_keys($newUsers)));
                $dialog->sharedUsers = keylist::fromArray(array_combine($ids, $ids));
                $dialogs::save($dialog, 'sharedUsers');
                $result['sharedWith'] = array_values(array_map(function ($user) { return $user->nick; }, $newUsers));
                $dialogs::notifyNewShares($dialog, $before);
            }
            $requester = core_Users::fetchField($turn->createdBy ?? $dialog->createdBy, 'nick');
            foreach ($newUsers as $id => $user) {
                if (!$sharing) {
                    $text = 'Аида (от ' . $requester . '): ' . trim(strip_tags($message));
                    // Native notifications ignore the executing user. Attribute only the
                    // notification to Aida, after all requester rights checks have passed.
                    if (!$aidaId || $aidaId == $id) return array('error' => 'Aida cannot notify this recipient.', 'reason' => 'failed', 'notified' => $result['notified']);
                    core_Users::sudo($aidaId);
                    try {
                        if (!$reports::notify($text, array($dialogs, 'single', $dialog->id), $id, $priority)) throw new RuntimeException('Report delivery failed.');
                    } finally {
                        core_Users::exitSudo();
                    }
                }
                $result['notified'][] = $user->nick;
            }
            $result['notificationsRemaining'] = 5 - $budget['count'];
            if ($callId) $budget['calls'][$callId] = $result;
            core_Permanent::set($key, $budget, 10080);

            return $result;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return array('error' => $e->getMessage(), 'outcomeUnknown' => true) + ($result ?? array());
        } finally {
            core_Locks::release($lock);
        }
    }
}
