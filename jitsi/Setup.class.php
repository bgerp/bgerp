<?php


defIfNot('JITSI_DOMAIN', 'meet.jit.si');
defIfNot('JITSI_APP_ID', '');
defIfNot('JITSI_APP_SECRET', '');


/**
 * Jitsi Meet като доставчик на видео разговори.
 *
 * @category  bgerp
 * @package   jitsi
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class jitsi_Setup extends core_ProtoSetup
{
    public $version = '0.1';
    public $info = 'Видео разговори с Jitsi Meet';
    public $depends = 'videocall=0.1';
    public $startCtr = 'videocall_Meetings';
    public $defClasses = 'jitsi_Provider';

    public $menuItems = array(
        array(1.99991, 'Документи', 'Видео срещи', 'videocall_Meetings', 'list', 'powerUser'),
    );

    public $configDescription = array(
        'JITSI_DOMAIN' => array('varchar(128)',
            'caption=Jitsi->Домейн,hint=Само хостът без https:// - публичният meet.jit.si или собствен сървър'),
        'JITSI_APP_ID' => array('varchar(64)',
            'caption=Подписване на достъпа->App ID,hint=JWT_APP_ID на собствения сървър. Празно - без подпис'),
        'JITSI_APP_SECRET' => array('password(show)',
            'caption=Подписване на достъпа->Таен ключ,hint=JWT_APP_SECRET на собствения сървър'),
    );


    public function deinstall()
    {
        $res = parent::deinstall();
        if ($this->canDeinstall()) {
            // Директно от таблицата - кешът на списъците още съдържа нашия клас
            $query = core_Classes::getQuery();
            $query->where("#state = 'active'");
            $query->like('interfaces', '|' . core_Interfaces::fetchByName('videocall_ProviderIntf') . '|');
            // Менюто сочи към videocall, затова не се маха заедно с пакета
            if (!$query->count()) {
                $res .= bgerp_Menu::remove('videocall');
            }
        }

        return $res;
    }
}
