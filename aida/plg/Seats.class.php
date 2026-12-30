<?php


/**
 * Сверява потребителите с достъп до отдалечената Аида. Местата се управляват на сървъра.
 *
 * @category  bgerp
 * @package   aida
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 */
class aida_plg_Seats extends core_Plugin
{
    /** Промяната на наследяването и потребителските редакции ползват една и съща ключалка. */
    const LOCK = 'aidaUserSeats';

    /** При общото преизчисление вече е проверен целият набор. */
    private static $rebuilding = false;


    /** При свързване и периодично след това сверява и пропуснатите промени. */
    public static function synchronize($server)
    {
        if (!core_Packs::isInstalled('aida') || cls::load('ai_Setup', true)) return;
        if (!core_Locks::obtain(self::LOCK, 20, 1, 1)) return;
        try {
            self::sendUsers($server);
        } finally {
            core_Locks::release(self::LOCK);
        }
    }


    /** За избора на служебни акаунти изпращаме само номера и никове на активните с роля ai. */
    private static function activeUsers()
    {
        $ai = core_Roles::fetchByName('ai');
        if (!$ai) return array();
        $query = core_Users::getQuery();
        $query->where("#id > 0 AND #state = 'active'");
        $query->likeKeylist('roles', keylist::fromArray(array($ai => $ai)));
        $query->show('id,nick');
        $users = array();
        while ($rec = $query->fetch()) $users[(int) ($rec->id ?? 0)] = (string) ($rec->nick ?? '');

        return $users;
    }


    /** При прекъсване отнемането остава в сила локално до следващата сверка. */
    private static function sendUsers($server)
    {
        $users = self::activeUsers();
        $params = array('userIds' => array_keys($users), 'nicks' => $users);
        $reply = aida_Servers::call('seats.sync', $params, $server->id, 8);
        if (isset($reply['error'])) aida_Servers::logWarning('Неуспешна сверка на местата за Аида', $server->id);
    }


    /** Показва отказа във формата преди окончателната проверка при запис. */
    public static function on_AfterInputEditForm($mvc, $form)
    {
        if (!$form->isSubmitted()) return;
        $rec = clone $form->rec;
        if ($mvc instanceof core_Users) {
            if (isset($rec->roleRank) || isset($rec->roleTeams) || isset($rec->roleOthers)) {
                $rec->rolesInput = keylist::merge($rec->roleRank ?? '', $rec->roleTeams ?? '', $rec->roleOthers ?? '');
            }
            if (isset($rec->rolesInput)) $rec->roles = keylist::fromArray(core_Roles::expand($rec->rolesInput));
        }
        $server = self::serverForChange($mvc, $rec, null);
        if (!$server) return;
        $change = self::change($mvc, $rec, null);
        if ($change && ($error = self::check($server, $change))) {
            $form->setError($mvc instanceof core_Users ? 'roleOthers,state' : 'inheritInput,inheritAdd,inheritRemove', $error);
        }
    }


    /** Между потвърждението и записа друга редакция не трябва да заеме последното място. */
    public static function on_PrepareSaveOperation($mvc, &$operation, $rec, $fields = null, $mode = null)
    {
        $server = self::serverForChange($mvc, $rec, $fields);
        if (!$server) return;
        $save = $operation;
        $operation = function () use ($mvc, $server, $save, $rec, $fields) {
            if (!core_Locks::obtain(self::LOCK, 60, 10, 5)) error('503 ' . tr('Аида е заета. Опитайте отново след малко.'));
            try {
                $change = self::change($mvc, $rec, $fields);
                if (!$change) return $save();
                if ($error = self::check($server, $change)) error('403 ' . $error);
                $result = $save();
                if ($result === false) return $result;
                if ($mvc instanceof core_Roles) {
                    core_Roles::haveChanges();
                    self::$rebuilding = true;
                    try {
                        core_Roles::rebuildRoles();
                        core_Users::rebuildRoles();
                    } finally {
                        self::$rebuilding = false;
                    }
                    $mvc->recalcRoles = false;
                }
                self::sendUsers($server);

                return $result;
            } finally {
                core_Locks::release(self::LOCK);
            }
        };
    }


    /** Само за клиент с основна връзка към сървър, обявил поддръжка на местата. */
    private static function serverForChange($mvc, $rec, $fields)
    {
        if (self::$rebuilding || !core_Packs::isInstalled('aida') || cls::load('ai_Setup', true)) return null;
        $keys = $mvc instanceof core_Users ? 'roles,state,nick' : 'role,inheritInput,inheritAdd,inheritRemove';
        $written = $fields ? arr::make($fields, true) : (array) $rec;
        if (!array_intersect_key($written, arr::make($keys, true))) return null;
        $server = aida_Servers::getDefault();

        return $server && core_Permanent::get('aidaSeatSync' . $server->id) === 'yes' ? $server : null;
    }


    /** Връща добавяните акаунти и номерата на отпадналите според записваните полета. */
    private static function change($mvc, $rec, $fields)
    {
        $id = (int) ($rec->id ?? 0);
        $old = $id > 0 ? $mvc->fetch($id, '*', false) : null;
        $values = $fields ? array_intersect_key((array) $rec, arr::make($fields, true)) : (array) $rec;
        $candidate = (object) ($values + (array) $old);
        $ai = core_Roles::fetchByName('ai');
        if (!$ai || $id < 0) return null;
        if ($mvc instanceof core_Users) {
            $before = ($old->state ?? '') === 'active' && keylist::isIn($ai, $old->roles ?? '');
            $after = ($candidate->state ?? '') === 'active' && keylist::isIn($ai, $candidate->roles ?? '');
            if ($before === $after) {
                if (!$after || ($candidate->nick ?? '') === ($old->nick ?? '')) return null;

                // Преименуването изисква сверка след записа, без заявка за ново място.
                return array('add' => array(), 'remove' => array());
            }

            return array('add' => $after ? array($id => (string) ($candidate->nick ?? '')) : array(),
                'remove' => $before ? array($id => $id) : array());
        }

        // Роля без номер още няма потребители. Не обхождаме хората при несвързана редакция.
        if (!$old) return null;
        $roles = $mvc->getQuery()->fetchAll();
        $roles[$id] = $candidate;
        $expanded = array();
        core_Roles::expand(array($id), $expanded, array(), $roles);
        if (!isset($expanded[$ai]) && !keylist::isIn($ai, $old->inherit ?? '')) return null;
        $add = array();
        $remove = array();
        $query = core_Users::getQuery();
        $query->where("#id > 0 AND #state = 'active'");
        $query->show('id,nick,rolesInput,roles');
        while ($user = $query->fetch()) {
            $expanded = array();
            core_Roles::expand($user->rolesInput ?? '', $expanded, array(), $roles);
            $before = keylist::isIn($ai, $user->roles ?? '');
            if ($before && !isset($expanded[$ai])) $remove[$user->id] = (int) $user->id;
            if (!$before && isset($expanded[$ai])) $add[(int) ($user->id ?? 0)] = (string) ($user->nick ?? '');
        }

        return $add || $remove ? array('add' => $add, 'remove' => $remove) : null;
    }


    /** Само при даване на достъп се изисква потвърждение от сървъра преди запис. */
    private static function check($server, $change)
    {
        if (!$change['add']) return null;
        $users = array_diff_key(self::activeUsers(), $change['remove']);
        // Запазваме и броя за сървърите без поддръжка на изключения.
        $params = array('userIds' => array_keys($users), 'nicks' => $users, 'additional' => count($change['add']), 'adding' => $change['add']);
        $reply = aida_Servers::call('seats.sync', $params, $server->id, 8);
        // Между две проверки на връзката обслужването на други инсталации може да е спряно.
        if (($reply['error']['code'] ?? null) === 'not_serving') {
            core_Permanent::set('aidaSeatSync' . $server->id, 'no', 100000);

            return null;
        }
        if (($reply['result']['allowed'] ?? null) === true) return null;
        if (($reply['result']['allowed'] ?? null) === false) {
            return tr('Достигнат е максималният брой активни потребители с достъп до Аида') . ': ' . (int) ($reply['result']['limit'] ?? 0) . '.';
        }

        return tr('Сървърът не потвърди свободно място за Аида') . ': ' . type_Varchar::escape($server->name ?? $server->address);
    }
}
