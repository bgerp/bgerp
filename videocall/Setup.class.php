<?php


defIfNot('VIDEOCALL_PROVIDER', '');


/**
 * Видео срещи - регистър и покани. Услугата за разговора идва от пакет доставчик.
 *
 * @category  bgerp
 * @package   videocall
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class videocall_Setup extends core_ProtoSetup
{
    public $version = '0.1';
    public $info = 'Видео срещи';
    public $startCtr = 'videocall_Meetings';
    public $managers = array('videocall_Meetings');

    public $configDescription = array(
        'VIDEOCALL_PROVIDER' => array('class(interface=videocall_ProviderIntf,select=title,allowEmpty)',
            'caption=Видео разговори->Доставчик,hint=Ако е инсталиран само един доставчик той се използва автоматично'),
    );


    /**
     * Пакетът не се де-инсталира, докато има активен доставчик на видео разговори
     */
    public function canDeinstall()
    {
        if (core_Packs::isInstalled('videocall') && countR(videocall_Meetings::getProviders())) {

            return false;
        }

        return parent::canDeinstall();
    }


    /**
     * Защо пакетът не може да се де-инсталира
     */
    public function getCannotDeinstallHint()
    {
        return 'Пакетът не може да бъде де-инсталиран, докато се ползва от пакет за видео разговори. Първо деактивирайте него (например jitsi).';
    }
}
