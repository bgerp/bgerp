<?php


/**
 * Служебният потребител на Аида: от негово име са документите, които тя създава. Не може да влиза в системата
 *
 * Със smart номерът му е в настройките на пакета ai (виж ai_VirtualUser), а без smart - в тези на aida.
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_ServiceUser
{
    /** Пакетът и настройката с номера на потребителя и картинката за профила му */
    const PACK = 'aida';
    const CONFIG = 'AIDA_USER_ID';
    const IMAGE = 'aida/img/aida.png';


    public static function getId()
    {
        return (int) core_Packs::getConfigKey(static::PACK, static::CONFIG);
    }


    public static function isAida($userId)
    {
        return $userId > 0 && (int) $userId === static::getId();
    }


    /**
     * Връзка към профила на Aida - както всеки ник в системата; само името, докато служебният
     * потребител още не е създаден (виж ensure())
     *
     * @param string|null $title  Текст на връзката; по подразбиране никът на потребителя
     *
     * @return string
     */
    public static function getLink($title = null)
    {
        $title = isset($title) ? (string) $title : null;
        $id = static::getId();
        if ($id > 0 && core_Users::fetch($id, 'id', false)) {

            return (string) crm_Profiles::createLink($id, $title);
        }

        return $title ?? 'aida';
    }


    /**
     * Отбелязва Aida като активна в системата - никът ѝ се оцветява по последната активност,
     * както при всеки потребител. Вика се при започване и приключване на ход в разговор; както
     * core_Users за хората, записва най-много веднъж на две минути
     */
    public static function touchActivity()
    {
        $id = static::getId();
        $user = $id > 0 ? core_Users::fetch($id) : null;
        if (!$user) {

            return;
        }
        $now = dt::now();
        if (empty($user->lastActivityTime) || dt::mysql2timestamp($user->lastActivityTime) < time() - 2 * 60) {
            $user->lastActivityTime = $now;
            core_Users::save($user, 'lastActivityTime');
        }
    }


    /** Run only during package initialization, never as a side effect of a tool call. */
    public static function ensure()
    {
        $lock = 'ai_VirtualUser::ensure';
        expect(core_Locks::obtain($lock, 60, 5, 1), 'Неуспешно заключване при създаване на Aida');
        try {
            $id = static::getId();
            $user = $id > 0 ? core_Users::fetch($id) : null;
            expect(!$id || $user, 'Записаният AI потребител липсва', $id);
            if (!$user) {
                // Aida must never receive the first user's automatic CEO/team roles.
                expect(core_Users::fetch('1=1'), 'Създайте първо администратор на системата');
                $accounts = email_Accounts::getQuery();
                $accounts->where("#type = 'corporate' AND #state = 'active'");
                $accounts->orderBy('id', 'ASC');
                $account = $accounts->fetch();
                $domain = type_Email::domain($account->email ?? '') ?: 'bgerp.com';
                $suffix = 0;
                do {
                    $name = 'aida' . ($suffix ?: '');
                    $email = $name . '@' . $domain;
                    $nick = EF_USSERS_EMAIL_AS_NICK ? $email : $name;
                    $suffix++;
                } while (core_Users::fetch(array('#nick = \'[#1#]\' OR #email = \'[#2#]\'', $nick, $email)));

                $officer = core_Roles::fetchByName('officer');
                expect($officer, 'Липсва ранг officer');
                $user = (object) array(
                    'nick' => $nick, 'names' => 'Aida at bgERP', 'email' => $email,
                    'state' => 'active', 'rolesInput' => keylist::addKey('', $officer),
                    'ps5Enc' => bin2hex(random_bytes(64)),
                );
                try {
                    core_Users::save($user);
                } finally {
                    // Save the identity even if a profile hook failed after the INSERT.
                    if (!empty($user->id)) {
                        core_Packs::setConfig(static::PACK, array(static::CONFIG => $user->id));
                    }
                }
                expect(!empty($user->id), 'Неуспешно създаване на Aida');
            }

            static::ensureProfile($user);

            return $user->id;
        } finally {
            core_Locks::release($lock);
        }
    }


    protected static function ensureProfile($user)
    {
        $id = (int) ($user->id ?? 0);
        $profile = crm_Profiles::fetch(array('#userId = [#1#]', $id));
        $person = !empty($profile->personId) ? crm_Persons::fetch($profile->personId) : null;
        if (!$person) {
            $personId = crm_Profiles::syncPerson(null, $user);
            expect($personId, 'Неуспешно създаване на визитка за Aida');
            $profile = $profile ?: new stdClass();
            $profile->userId = $id;
            $profile->personId = $personId;
            crm_Profiles::save($profile);
            $person = crm_Persons::fetch($personId);
        }

        $fields = array();
        if (empty($person->info)) {
            $person->info = 'Агент с изкуствен интелект, който подпомага потребителите и изпълнява възложени задачи в bgERP.';
            $fields[] = 'info';
        }
        if (empty($person->photo)) {
            $person->photo = $user->avatar ?? null;
            if (!$person->photo) {
                $person->photo = fileman_Files::absorb(getFullPath(static::IMAGE), 'pictures');
            }
            expect($person->photo, 'Неуспешно зареждане на снимката на Aida');
            $fields[] = 'photo';
        }
        if ($fields) {
            $person->_skipUserUpdate = true;
            crm_Persons::save($person, implode(',', $fields));
        }
        if (empty($user->avatar)) {
            $avatar = (object) array('id' => $id, 'avatar' => $person->photo);
            core_Users::save($avatar, 'avatar');
        }
    }
}
