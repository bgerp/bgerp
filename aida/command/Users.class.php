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
        return $this->getUser($args['nick'], $context['userId'] ?? null);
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
