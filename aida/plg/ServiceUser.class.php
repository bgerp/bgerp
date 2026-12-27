<?php


/** Служебният потребител на Аида не може да влиза в системата; ролите на задачите по разписание (инсталация без smart) */
class aida_plg_ServiceUser extends core_Plugin
{
    public static function on_BeforeLogin($mvc, &$userRec, $inputs = false, $refresh = false)
    {
        expect(!aida_ServiceUser::isAida($userRec->id ?? null), 'Служебният потребител на Аида не може да влиза в системата');
    }


    /** Допълнителните роли на задача по разписание, докато работи нейна команда (виж aida_TaskGrants) */
    public static function on_AfterRead($mvc, &$rec)
    {
        if (!isset($rec->id) || !property_exists($rec, 'roles')) return;
        $extra = aida_TaskGrants::rolesFor($rec->id);
        if ($extra !== '') $rec->roles = keylist::merge($rec->roles, $extra);
    }
}
