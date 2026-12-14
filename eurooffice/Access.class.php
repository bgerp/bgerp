<?php


/**
 * Връзка между участник в Euro-Office и входа му в bgERP
 *
 * @category  vendors
 * @package   eurooffice
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class eurooffice_Access extends core_Plugin
{
    const TIMEOUT = 300;


    /**
     * Случаен маркер само за този вход. До редактора не стигат нито маркерът, нито бисквитката.
     */
    public static function current($create = false)
    {
        $userId = (int) core_Users::getCurrent();
        if ($userId <= 0) {

            return null;
        }
        $login = Mode::get('euroofficeLogin');
        if (!$login && $create) {
            $login = bin2hex(random_bytes(16));
            Mode::setPermanent('euroofficeLogin', $login);
        }
        if (!$login) {

            return null;
        }

        $until = time() + self::TIMEOUT;
        $lastHit = (int) core_Users::getCurrent('lastHitUT');
        if ($lastHit) {
            $until = min($until, $lastHit + (int) core_Setup::get('EF_USERS_SESS_TIMEOUT', true));
        }
        if (defined('BGERP_MYSQL_SESSION') && BGERP_MYSQL_SESSION === true) {
            $start = cls::get('core_DbSess')->getAll(true)['__startOn'] ?? null;
            if ($start) {
                $until = min($until, $start + (int) core_Setup::get('EF_USERS_SESS_LIFETIME', true));
            }
        }
        if ($until <= time()) {

            return null;
        }

        return array('userId' => $userId, 'login' => $login, 'until' => $until);
    }


    /**
     * Два различни входа на един и същ човек имат независими права в общия документ
     */
    public static function actor($key, $member)
    {
        expect($key && !empty($member['userId']) && !empty($member['login']));

        return substr(hash_hmac('sha256', $key . '|' . $member['userId'], $member['login']), 0, 32);
    }


    /**
     * При PHP сесии няма ред в core_DbSess, който да изчезне при изход
     */
    public static function on_BeforeLogout($mvc, &$tpl, $userId)
    {
        $login = Mode::get('euroofficeLogin');
        if (!isset($tpl) && $login && !(defined('BGERP_MYSQL_SESSION') && BGERP_MYSQL_SESSION === true)) {
            core_Permanent::set('euroofficeLogout_' . $login, true, ceil(self::TIMEOUT / 60) + 1);
        }
    }


    /**
     * Независима проверка при запис от сървъра, без да се удължава животът на потребителската сесия
     */
    public static function valid($member, $rec)
    {
        $userId = (int) ($member['userId'] ?? 0);
        $login = $member['login'] ?? '';
        if (!$login || $userId <= 0 || ($member['until'] ?? 0) <= time()) {

            return false;
        }
        if (defined('BGERP_MYSQL_SESSION') && BGERP_MYSQL_SESSION === true) {
            if (!core_DbSess::fetchField(array("#key = 'euroofficeLogin' AND #value = '[#1#]'", $login), 'id', false)) {

                return false;
            }
        } elseif (core_Permanent::get('euroofficeLogout_' . $login)) {

            return false;
        }

        // При повторната проверка след теглене haveRightFor може да ползва кеш от същата заявка.
        $user = core_Users::fetch($userId, 'state,roles', false);
        if (($user->state ?? null) !== 'active' || ($user->roles ?? null) !== core_Users::getRoles($userId)) {

            return false;
        }
        // Част от проверките на fileman ползват текущия потребител, включително за powerUser.
        $sudo = core_Users::sudo($userId);
        try {
            $files = array_filter(array($rec->fileHnd ?? '', $rec->conflictFh ?? ''));
            foreach ($files as $fh) {
                $file = fileman_Files::fetch(array("#fileHnd = '[#1#]'", $fh), '*', false);
                if (!$file || !eurooffice_Sessions::canOpen($file) || !eurooffice_Sessions::canEdit($file)) {

                    return false;
                }
                $bucketId = (int) ($file->bucketId ?? 0);
                $bucket = fileman_Buckets::fetch($bucketId, 'rolesForDownload', false);
                if (!$bucket || ($bucket->rolesForDownload ?? null) !== fileman_Buckets::fetchField($bucketId, 'rolesForDownload')) {

                    return false;
                }
            }

            return !empty($rec->fileHnd);
        } finally {
            core_Users::exitSudo($sudo);
        }
    }
}
