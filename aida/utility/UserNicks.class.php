<?php


/** Resolve explicit nicknames without accepting arbitrary user IDs. */
class aida_utility_UserNicks
{
    public static function resolve($nicks)
    {
        if (!is_array($nicks)) return array('error' => 'Expected an array of user nicknames.');
        $users = array();
        foreach ($nicks as $nick) {
            if (!is_string($nick) || trim($nick) === '') return array('error' => 'Every nickname must be non-empty text.');
            $nick = ltrim(trim($nick), '@');
            $user = core_Users::fetch(array("#nick = '[#1#]'", $nick));
            if (!$user || ($user->state ?? null) !== 'active') return array('error' => "Unknown or inactive user: {$nick}.");
            $users[$user->id] = $user;
        }

        return array('users' => $users);
    }


    /**
     * Потребител за филтър (автор, отговорник) по ник, в което и да е състояние.
     * Цяло число се приема като id само за съвместимост със стари сесии.
     * Системният потребител (напр. автор на онлайн поръчките) се подава с ника си.
     *
     * @return int|array|null id, null без филтър, или array('error' => ...)
     */
    public static function resolveFilter($value, $param)
    {
        if ($value === null || $value === '') return null;
        if (is_int($value)) {
            if ($value > 0 && core_Users::fetchField($value)) return $value;
            if ($value === core_Users::SYSTEM_USER) return $value;
        }
        if (is_string($value) && ($nick = ltrim(trim($value), '@')) !== '') {
            $id = core_Users::fetchField(array("#nick = '[#1#]'", mb_strtolower($nick)), 'id');
            if ($id) return (int) $id;
            // Системният потребител не е запис в core_Users; никът му е в настройките на ядрото
            $systemNick = ltrim(trim((string) core_Users::getNick(core_Users::SYSTEM_USER)), '@');
            if ($systemNick !== '' && mb_strtolower($nick) === mb_strtolower($systemNick)) return core_Users::SYSTEM_USER;

            return array('error' => "{$param}: unknown user nick '{$nick}'. Use " . aida_Commands::name('users.search') . ' to find the nick.');
        }

        return array('error' => "{$param} must be an existing user nick.");
    }
}
