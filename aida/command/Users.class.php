<?php


/**
 * Команди за потребителите. Връщат данни; текстът за модела е в smart (ai_utility_Users).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Users
{
    /** Рангове от най-високия към най-ниския */
    const RANKS = array('ceo', 'manager', 'officer', 'executive', 'powerPartner', 'partner');

    /** Видове роли, показвани като "достъп" */
    const ACCESS_TYPES = array('job', 'system', 'position', 'external');

    /** Документите за отсъствия в hr: клас => (вид, начало, край); от тях се показват само видът, датите и заместниците */
    const ABSENCE_DOCS = array(
        'hr_Leaves'     => array('leave', 'leaveFrom', 'leaveTo'),
        'hr_Sickdays'   => array('sick leave', 'startDate', 'toDate'),
        'hr_Trips'      => array('business trip', 'startDate', 'toDate'),
        'hr_HomeOffice' => array('home office', 'startDate', 'toDate'),
    );

    /** Болничните - само текущите и до толкова дни напред, както в профила: по-далечните говорят за здравето */
    const SICK_DAYS_AHEAD = 14;

    /** Предстоящите отсъствия по подразбиране в търсенето - колкото показва профилът */
    const ABSENCE_DAYS = 14;

    const MAX_ABSENCE_DAYS = 366;
    const SEARCH_LIMIT = 50;
    const ACTIVITY_PER_PAGE = 20;
    const MAX_ABSENCES = 5;
    const MAX_ABOUT_LEN = 1500;


    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        return array(
            'users.get' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('nick' => array('type' => 'string')),
                    'required'   => array('nick'),
                ),
            ),
            'users.search' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('search' => array('type' => 'string'), 'role' => array('type' => 'string'), 'absent' => array('type' => 'boolean'),
                        'absentFrom' => array('type' => 'string'), 'absentTo' => array('type' => 'string')),
                ),
            ),
            'users.getActivity' => array(
                'version' => 1,
                'write'   => false,
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('nick' => array('type' => 'string'), 'page' => array('type' => 'integer')),
                    'required'   => array('nick'),
                ),
            ),
        );
    }


    /**
     * Изпълнява команда с проверени аргументи
     *
     * @param string $command
     * @param array  $args
     * @param array  $context - userId: кой пита
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        switch ($command) {
            case 'users.search':

                return $this->search($args, $context['userId'] ?? null);
            case 'users.getActivity':

                return $this->getActivity($args['nick'], $args['page'] ?? 1);
            default:

                return $this->getUser($args['nick'], $context['userId'] ?? null);
        }
    }


    /**
     * Профил по ник: array('user' => ...) или грешка
     */
    protected function getUser($nick, $userId)
    {
        $rec = core_Users::fetch(array("#nick = '[#1#]'", mb_strtolower($nick)));
        if (!$rec) return aida_Commands::error('not_found', 'User not found.');

        // Профилите на колегите са само за служители; своя вижда всеки. Без питащ ядрото би взело текущия потребител
        if ($rec->id != $userId && (!$userId || !crm_Profiles::haveRightFor('list', null, $userId))) {

            return aida_Commands::error('forbidden', 'Only employees can view other users\' profiles.');
        }

        $user = self::collect(array($rec), dt::today())[$rec->id];
        $user['former'] = in_array($user['state'], array('closed', 'rejected'), true);
        if ($user['former']) $user['phone'] = $user['absence'] = '';

        return array('user' => $user);
    }


    /**
     * Активните колеги, последно активните първи
     *
     * @return array total и users (до SEARCH_LIMIT) или грешка
     */
    protected function search($params, $userId)
    {
        $search = trim($params['search'] ?? '');
        $role = trim($params['role'] ?? '');
        $absent = !empty($params['absent']);
        $from = trim($params['absentFrom'] ?? '');
        $to = trim($params['absentTo'] ?? '');
        $today = dt::today();
        $period = array($today, dt::addDays(self::ABSENCE_DAYS, $today, false));
        if ($from !== '' || $to !== '') {
            $period = aida_utility_Period::get($from, $to, self::MAX_ABSENCE_DAYS, true);
            if (isset($period['error'])) {
                $period['error']['message'] = strtr($period['error']['message'], array('dateFrom' => 'absentFrom', 'dateTo' => 'absentTo'));

                return $period;
            }
        }
        if (!$userId || !crm_Profiles::haveRightFor('list', null, $userId)) return aida_Commands::error('forbidden', 'Only employees can search users.');
        if ($from !== '' || $to !== '') {
            // Миналите отсъствия не се показват
            if ($period[1] < $today) return aida_Commands::error('invalid_params', 'Past absences are not shown: pass today or a later date.');
            $period[0] = max($period[0], $today);
            $absent = true;
        }

        $roles = self::roles();
        $roleId = null;
        if ($role !== '') {
            foreach ($roles as $id => $r) {
                if (mb_strtolower($r->role) === mb_strtolower($role)) $roleId = $id;
            }
            if (!$roleId) {
                $teams = array();
                foreach ($roles as $r) {
                    if ($r->type === 'team' && $r->state !== 'closed') $teams[] = $r->role;
                }
                sort($teams);

                return aida_Commands::error('invalid_params', "Unknown role '{$role}'. Teams: " . implode(', ', $teams) . '.');
            }
        }

        $query = core_Users::getQuery();
        $query->where("#state = 'active'");
        if ($roleId) $query->likeKeylist('roles', "|{$roleId}|");
        $users = self::collect($query->fetchAll(), $period[0], $period[1]);

        $words = $search === '' ? array() : preg_split('/\s+/', plg_Search::normalizeText($search), -1, PREG_SPLIT_NO_EMPTY);
        $users = array_filter($users, function ($u) use ($words, $absent) {
            if ($absent && $u['absence'] === '') return false;
            $haystack = plg_Search::normalizeText(implode(' ', array($u['nick'], $u['names'], $u['position'], $u['rank'],
                implode(' ', $u['teams']), implode(' ', $u['access']), $u['about'])));
            foreach ($words as $word) {
                if (strpos($haystack, $word) === false) return false;
            }

            return true;
        });
        uasort($users, function ($a, $b) { return strcmp($b['lastActive'], $a['lastActive']); });

        $total = count($users);

        return array('total' => $total, 'users' => array_map(function ($u) {
            // Представянето участва в търсенето, но е дълго за списък
            return array_diff_key($u, array('about' => true));
        }, array_values(array_slice($users, 0, self::SEARCH_LIMIT))));
    }


    /**
     * Действията на потребителя от лога, най-новите първи, както в таба "Действия" на профила
     *
     * @return array user (nick, names), page, hasNext, actions (time, type, text, docHandle) или грешка
     */
    protected function getActivity($nick, $page)
    {
        if ($page < 1) return aida_Commands::error('invalid_params', 'page must be an integer from 1.');
        $user = core_Users::fetch(array("#nick = '[#1#]'", mb_strtolower($nick)));
        if (!$user) return aida_Commands::error('not_found', 'User not found.');

        // Същите права като таба в профила
        $profile = crm_Profiles::fetch(array('#userId = [#1#]', $user->id));
        $allowed = $profile ? crm_Profiles::haveRightFor('viewlogact', $profile) : log_Data::canViewUserLog($user->id);
        if (!$allowed) return aida_Commands::error('forbidden', "You are not allowed to view the action log of '{$user->nick}'.");

        $query = log_Data::getQuery();
        $query->where(array('#userId = [#1#]', $user->id));
        $query->orderBy('time', 'DESC');
        $query->orderBy('id', 'DESC');
        $query->startFrom(($page - 1) * self::ACTIVITY_PER_PAGE);
        $query->limit(self::ACTIVITY_PER_PAGE + 1);

        $actions = array();
        $hasNext = false;
        $fields = array('text' => 'text', 'actTime' => 'actTime');
        while ($rec = $query->fetch()) {
            if (count($actions) == self::ACTIVITY_PER_PAGE) {
                $hasNext = true;
                break;
            }
            $row = log_Data::recToVerbal($rec, $fields);
            $actions[] = array(
                'time' => $rec->time ? dt::timestamp2Mysql($rec->time) : '',
                'type' => $rec->type ?? '',
                'text' => html_entity_decode(strip_tags((string) ($row->text ?? '')), ENT_QUOTES, 'UTF-8'),
                'docHandle' => self::getLogObjectHandle(log_Classes::getClassFromCrc($rec->classCrc), $rec->objectId),
            );
        }

        return array('user' => array('nick' => $user->nick, 'names' => trim($user->names ?? '')), 'page' => $page, 'hasNext' => $hasNext, 'actions' => $actions);
    }


    /**
     * Манипулатор на документа от записа в лога, ако текущият потребител може да го отвори
     *
     * @param string|null $className
     * @param int|null    $objectId
     *
     * @return string
     */
    protected static function getLogObjectHandle($className, $objectId)
    {
        static $cache = array();

        if (!$className || !$objectId) {

            return '';
        }
        $key = "{$className}|{$objectId}";
        if (isset($cache[$key])) {

            return $cache[$key];
        }
        $cache[$key] = '';

        try {
            if (!cls::load($className, true)) {

                return '';
            }

            // Нишката се представя от първия си документ
            if ($className == 'doc_Threads') {
                $containerId = doc_Threads::fetchField($objectId, 'firstContainerId');
            } elseif ($className == 'doc_Containers') {
                $containerId = $objectId;
            } elseif (cls::haveInterface('doc_DocumentIntf', $className)) {
                $containerId = cls::get($className)->fetchField($objectId, 'containerId');
            } else {

                return '';
            }
            if (!$containerId) {

                return '';
            }

            $doc = doc_Containers::getDocument($containerId);
            if ($doc->haveRightFor('single')) {
                $cache[$key] = '#' . $doc->getHandle();
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // Изтрит или повреден обект - остава само текстът от лога
        }

        return $cache[$key];
    }


    /**
     * Данните за показване на потребителите, по id.
     *
     * @param stdClass[]  $userRecs
     * @param string      $absenceFrom - отсъствията от тази дата
     * @param string|null $absenceTo   - до тази дата; null - всички предстоящи
     *
     * @return array
     */
    public static function collect($userRecs, $absenceFrom, $absenceTo = null)
    {
        $userIds = array();
        foreach ($userRecs as $rec) $userIds[$rec->id] = $rec->id;
        if (!$userIds) return array();

        $profiles = $persons = array();
        $pQuery = crm_Profiles::getQuery();
        $pQuery->in('userId', $userIds);
        $pQuery->show('userId,personId');
        while ($pRec = $pQuery->fetch()) $profiles[$pRec->userId] = $pRec;

        $personIds = $substituteIds = array();
        foreach ($profiles as $pRec) {
            if (!empty($pRec->personId)) $personIds[$pRec->personId] = $pRec->personId;
        }
        $absences = self::absences($personIds, $absenceFrom, $absenceTo);
        foreach ($absences as $list) {
            foreach ($list as $a) $substituteIds += keylist::toArray($a['substitutes']);
        }
        if ($personIds) {
            $query = crm_Persons::getQuery();
            $query->in('id', $personIds);
            $query->show('buzPosition,buzTel,mobile,tel,info');
            while ($person = $query->fetch()) $persons[$person->id] = $person;
        }
        $substitutes = self::personNicks($substituteIds);

        $roles = self::roles();
        $today = dt::today();
        $res = array();
        foreach ($userRecs as $rec) {
            $profile = $profiles[$rec->id] ?? null;
            $person = $persons[$profile->personId ?? 0] ?? null;

            $expanded = keylist::toArray($rec->roles ?? null);
            $direct = keylist::toArray($rec->rolesInput ?? null) ?: $expanded;
            $rank = '';
            $byName = array();
            foreach ($expanded as $roleId) {
                if (isset($roles[$roleId])) $byName[$roles[$roleId]->role] = $roles[$roleId];
            }
            foreach (self::RANKS as $r) {
                if (isset($byName[$r])) {
                    $rank = $r;
                    break;
                }
            }
            $teams = $access = array();
            foreach ($byName as $name => $r) {
                if ($r->type === 'team' && $r->state !== 'closed') $teams[] = $name;
            }
            foreach ($direct as $roleId) {
                $r = $roles[$roleId] ?? null;
                if ($r && $r->state !== 'closed' && in_array($r->type, self::ACCESS_TYPES, true)) $access[] = $r->role;
            }
            sort($teams);
            sort($access);

            $phones = array();
            foreach (array('buzTel', 'mobile', 'tel') as $field) {
                $phone = trim($person->{$field} ?? '');
                if ($phone !== '') $phones[$phone] = $phone;
            }

            $about = trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $person->info ?? '')));
            if (mb_strlen($about) > self::MAX_ABOUT_LEN) $about = rtrim(mb_substr($about, 0, self::MAX_ABOUT_LEN)) . '…';

            $last = max((string) ($rec->lastActivityTime ?? ''), (string) ($rec->lastLoginTime ?? ''));

            $res[$rec->id] = array(
                'nick'       => (string) ($rec->nick ?? ''),
                'names'      => (string) ($rec->names ?? ''),
                'state'      => (string) ($rec->state ?? ''),
                'position'   => trim($person->buzPosition ?? ''),
                'rank'       => $rank,
                'teams'      => $teams,
                'access'     => $access,
                'phone'      => implode(', ', $phones),
                'absence'    => self::absenceText($absences[$profile->personId ?? 0] ?? array(), $substitutes, $today),
                'lastActive' => substr($last, 0, 16),
                'about'      => $about,
            );
        }

        return $res;
    }


    /**
     * Активните отсъствия на лицата в периода, по лице и по начало. Профилът пази само най-близкото до 14 дни,
     * затова се четат документите - без бележките, диагнозите и сумите в тях
     *
     * @return array personId => [[type, from, to, substitutes, system], ...]
     */
    protected static function absences($personIds, $from, $to = null)
    {
        $res = array();
        if (!$personIds || !core_Packs::isInstalled('hr')) return $res;

        $sickLimit = dt::addDays(self::SICK_DAYS_AHEAD, dt::today(), false) . ' 23:59:59';
        foreach (self::ABSENCE_DOCS as $class => $def) {
            list($type, $startField, $endField) = $def;
            if (!cls::load($class, true)) continue;
            $query = $class::getQuery();
            $query->where("#state = 'active'");
            $query->in('personId', $personIds);
            $query->where(array("#{$endField} >= '[#1#]'", $from));
            if ($to !== null) $query->where(array("#{$startField} <= '[#1#]'", "{$to} 23:59:59"));
            if ($class === 'hr_Sickdays') $query->where(array("#{$startField} <= '[#1#]'", $sickLimit));
            $query->show("personId,{$startField},{$endField},alternatePersons,answerSystem");
            while ($rec = $query->fetch()) {
                $res[$rec->personId][] = array(
                    'type'        => $type,
                    'from'        => substr((string) ($rec->{$startField} ?? ''), 0, 10),
                    'to'          => substr((string) ($rec->{$endField} ?? ''), 0, 10),
                    'substitutes' => $rec->alternatePersons ?? null,
                    'system'      => $rec->answerSystem ?? null,
                );
            }
        }
        foreach ($res as &$list) {
            usort($list, function ($a, $b) { return strcmp($a['from'], $b['from']); });
        }
        unset($list);

        return $res;
    }


    /**
     * Отсъствията на един потребител като текст: вид, дати, заместници, достъп до системата
     */
    protected static function absenceText($absences, $substitutes, $today)
    {
        $parts = array();
        foreach (array_slice($absences, 0, self::MAX_ABSENCES) as $a) {
            $text = $a['type'] . ' ' . ($a['from'] === $a['to'] ? $a['from'] : "{$a['from']}..{$a['to']}") . ' (' . ($a['from'] <= $today ? 'now' : 'upcoming') . ')';
            $names = array_intersect_key($substitutes, keylist::toArray($a['substitutes']));
            if ($names) $text .= ', substitutes: ' . implode(', ', $names);
            // Отговаря в системата е обичайното - казва се само другото
            if (!empty($a['system']) && $a['system'] !== 'yes') $text .= ", system access: {$a['system']}";
            $parts[] = $text;
        }
        if (count($absences) > self::MAX_ABSENCES) $parts[] = 'and ' . (count($absences) - self::MAX_ABSENCES) . ' more';

        return implode('; ', $parts);
    }


    /**
     * Заместниците по визитка: ник, ако са потребители, иначе име.
     */
    protected static function personNicks($personIds)
    {
        if (!$personIds) return array();
        $res = array();
        $query = crm_Persons::getQuery();
        $query->in('id', $personIds);
        $query->show('name');
        while ($person = $query->fetch()) $res[$person->id] = $person->name ?? '';

        $pQuery = crm_Profiles::getQuery();
        $pQuery->in('personId', $personIds);
        $pQuery->show('userId,personId');
        while ($pRec = $pQuery->fetch()) {
            $nick = core_Users::fetchField($pRec->userId, 'nick');
            if ($nick) $res[$pRec->personId] = $nick;
        }

        return $res;
    }


    /**
     * Всички роли: id => (role, type, state)
     */
    public static function roles()
    {
        static $roles;
        if ($roles === null) {
            $roles = array();
            $query = core_Roles::getQuery();
            $query->show('role,type,state');
            while ($rec = $query->fetch()) {
                $roles[$rec->id] = (object) array('role' => (string) ($rec->role ?? ''), 'type' => (string) ($rec->type ?? ''), 'state' => (string) ($rec->state ?? ''));
            }
        }

        return $roles;
    }
}
