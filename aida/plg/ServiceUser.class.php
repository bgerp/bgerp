<?php


/** Служебният потребител на Аида не може да влиза в системата (инсталация без smart) */
class aida_plg_ServiceUser extends core_Plugin
{
    public static function on_BeforeLogin($mvc, &$userRec, $inputs = false, $refresh = false)
    {
        expect(!aida_ServiceUser::isAida($userRec->id ?? null), 'Служебният потребител на Аида не може да влиза в системата');
    }
}
