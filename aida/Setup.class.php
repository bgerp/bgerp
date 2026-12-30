<?php


/**
 * Сървърът, който обслужва Аида. Важи само при първото инсталиране: после е записът в aida_Servers
 */
defIfNot('AIDA_DEFAULT_SERVER', 'https://smart.bgerp.com');


/**
 * Код за активиране, записан предварително в конфигурацията: инсталацията сама го сменя с токен
 */
defIfNot('AIDA_ACTIVATION_CODE', '');


/**
 * Какво може да прави Аида: промяна, изтриване и изпращане навън
 */
defIfNot('AIDA_ALLOW_CHANGE', 'yes');
defIfNot('AIDA_ALLOW_DELETE', 'yes');
defIfNot('AIDA_ALLOW_SEND', 'yes');


/**
 * Служебният потребител, от чието име Аида създава документи (виж aida_ServiceUser)
 */
defIfNot('AIDA_USER_ID', 0);


/**
 * Пакетът на Аида за инсталация без smart: разговорите с нея и данните им
 *
 * Класовете на разговора са с имена ai_* (папката ai). Когато има пакет ai от smart, той
 * създава и поддържа всичко това: тогава aida не се показва в списъка с пакетите и не променя нищо.
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_Setup extends core_ProtoSetup
{
    /**
     * Версия на пакета
     */
    public $version = '0.1';


    /**
     * Мениджър - входна точка в пакета
     */
    public $startCtr = 'ai_Dialogs';


    /**
     * Необходими пакети
     */
    public $depends = 'docstatus=0.1,export=0.1';


    /**
     * Описание на модула
     */
    public $info = 'Аида - разговори с ИИ асистента';


    /** Блокът ползва само последната сверка със сървъра. */
    public $defClasses = 'aida_drivers_PortalUsage';


    /**
     * Списък с мениджърите, които съдържа пакета
     */
    public $managers = array(
        'aida_Servers',
        'aida_Turns',
        'aida_CommandRuns',
        'aida_Skills',
        'ai_Dialogs',
        'ai_DialogAccess',
        'ai_DialogVisits',
        'ai_DialogTurns',
        'ai_DialogComments',
        'ai_DialogReferences',
        'ai_DealDetailImports',
        'ai_FileDrafts',
        'ai_CompanyReactivations',
        'ai_Memories',
        'ai_Briefs',
        'ai_VisualGroups',
        'ai_VisualMaterials',
        'presentation_Register',
        'ai_ScheduledTasks',
        'ai_ScheduledTaskRuns',
        'ai_ScheduledTaskDocuments',
        'ai_ScheduledTaskWatches',
        'ai_ScheduledTaskReferences',
        'ai_Reports',
    );


    /**
     * Какво може да прави Аида тук, каквото и да поиска сървърът ѝ; правата на питащия важат винаги
     */
    public $configDescription = array(
        'AIDA_ALLOW_CHANGE' => array('enum(yes=Да,no=Не)', 'caption=Какво може да прави Аида->Създаване и промяна'),
        'AIDA_ALLOW_DELETE' => array('enum(yes=Да,no=Не)', 'caption=Какво може да прави Аида->Изтриване'),
        'AIDA_ALLOW_SEND' => array('enum(yes=Да,no=Не)', 'caption=Какво може да прави Аида->Изпращане навън,hint=Имейли|*, |товарителници|*, |търгове за превоз и бутони на контролери'),
        'AIDA_USER_ID' => array('int', 'input=none,caption=Потребителят на Аида'),
    );


    /**
     * Роли за достъп до модула
     */
    public $roles = array(
        array('ai'), array('aiMaster', 'ai'),
    );


    /**
     * Връзки от менюто, сочещи към модула
     */
    public $menuItems = array(
        array(1.9999, 'Документи', 'Аида✨', 'ai_Dialogs', 'default', 'ai'),
    );


    /**
     * Настройки за Cron
     */
    public $cronSettings = array(
        array('systemId' => 'Maintain AI dialog turns', 'description' => 'Приключва увиснали ходове в разговорите с Аида и възстановява отговори от приключили сесии',
            'controller' => 'ai_DialogTurns', 'action' => 'Maintain', 'period' => 1, 'offset' => 0, 'timeLimit' => 50),
        array('systemId' => 'Maintain AI file drafts', 'description' => 'Изтрива файловите чернови на Аида без промяна повече от 30 дни',
            'controller' => 'ai_FileDrafts', 'action' => 'Maintain', 'period' => 1440, 'offset' => 90, 'timeLimit' => 60),
        array('systemId' => 'Run scheduled AI tasks', 'description' => 'Стартира и отчита самостоятелните задачи на Аида',
            'controller' => 'ai_ScheduledTasks', 'action' => 'RunDue', 'period' => 1, 'offset' => 0, 'timeLimit' => 50),
        array('systemId' => 'Delete old AI scheduled task runs', 'description' => 'Пази последните 100 приключили изпълнения на всяка задача по разписание',
            'controller' => 'ai_ScheduledTaskRuns', 'action' => 'DeleteOld', 'period' => 60, 'offset' => 17, 'timeLimit' => 60),
        array('systemId' => 'Delete old AI scheduled task documents', 'description' => 'Изтрива старите приключени документи от опашките на задачите по разписание',
            'controller' => 'ai_ScheduledTaskDocuments', 'action' => 'DeleteOld', 'period' => 1440, 'offset' => 75, 'timeLimit' => 120),
        array('systemId' => 'Close expired AI document watches', 'description' => 'Спира следенето на документи с изтекъл срок',
            'controller' => 'ai_ScheduledTaskWatches', 'action' => 'CloseExpired', 'period' => 60, 'offset' => 23, 'timeLimit' => 60),
        array('systemId' => 'Maintain Aida server turns', 'description' => 'Взема отговорите на прекъснатите въпроси до сървъра на Аида и чисти старите',
            'controller' => 'aida_Turns', 'action' => 'Maintain', 'period' => 1, 'offset' => 0, 'timeLimit' => 50),
        array('systemId' => 'Maintain Aida commands', 'description' => 'Чисти стария журнал на командите на Аида',
            'controller' => 'aida_CommandRuns', 'action' => 'Maintain', 'period' => 1440, 'offset' => 85, 'timeLimit' => 60),
        array('systemId' => 'Check Aida server', 'description' => 'Проверява връзката на Аида с нейния сървър',
            'controller' => 'aida_Servers', 'action' => 'Check', 'period' => 10, 'offset' => 3, 'timeLimit' => 45),
        array('systemId' => 'Load Aida skill files', 'description' => 'Обновява уменията на Аида от файловете на пакетите',
            'controller' => 'aida_Skills', 'action' => 'LoadFiles', 'period' => 10, 'offset' => 2, 'timeLimit' => 45),
    );


    /**
     * При smart пакетът няма какво да инсталира
     */
    public function __construct()
    {
        $this->noInstall = self::hasSmart();
    }


    /** Дали разговорите идват от пакета ai на smart */
    protected static function hasSmart()
    {
        return (bool) cls::load('ai_Setup', true);
    }


    /**
     * Инсталиране на пакета
     */
    public function install()
    {
        if (self::hasSmart()) {

            return "<li class='debug-info'>Разговорите с Аида се поддържат от пакета ai</li>";
        }

        return parent::install();
    }


    /**
     * Зареждане на данните
     */
    public function loadSetupData($itr = '')
    {
        if (self::hasSmart()) return '';

        $res = parent::loadSetupData($itr);
        $Plugins = cls::get('core_Plugins');
        $res .= $Plugins->installPlugin('AI редове в статусите на документи', 'ai_plg_DocStatusRows', 'docstatus_Notes', 'private');
        $res .= $Plugins->installPlugin('Бутон Аида в документите', 'ai_plg_AidaButton', 'core_Master', 'family');
        $res .= $Plugins->installPlugin('Бутон Аида в папките', 'ai_plg_AidaButton', 'doc_Threads', 'private');
        $res .= $Plugins->installPlugin('Служебен потребител на Аида', 'aida_plg_ServiceUser', 'core_Users', 'private');
        $res .= $Plugins->installPlugin('Места за Аида при потребителите', 'aida_plg_Seats', 'core_Users', 'private');
        $res .= $Plugins->installPlugin('Места за Аида при ролите', 'aida_plg_Seats', 'core_Roles', 'private');
        $res .= $Plugins->installPlugin('Редактиране на черновите на Аида', 'aida_plg_DocumentRights', 'core_Master', 'family');
        $res .= $Plugins->installPlugin('Последни файлове без работата на Аида', 'aida_plg_RecentFiles', 'fileman_Log', 'private');
        $res .= $Plugins->installPlugin('Клиентски презентации в папката', 'presentation_plg_FolderPresentations', 'doc_Threads', 'private');
        foreach (array('crm_Companies', 'crm_Persons') as $cover) {
            $res .= $Plugins->installPlugin('Отношения с контрагента ' . $cover, 'ai_plg_ContragentProfile', $cover, 'private');
        }
        aida_ServiceUser::ensure();
        $driver = aida_drivers_PortalUsage::getClassId();
        $scope = type_UserOrRole::getAllSysTeamId();
        if (!bgerp_Portal::fetch(array('#driverClass = [#1#] AND #userOrRole = [#2#]', $driver, $scope), 'id')) {
            bgerp_Portal::save((object) array('driverClass' => $driver, 'userOrRole' => $scope,
                'column' => 'right', 'order' => 400, 'color' => 'lightgray', 'state' => 'yes', 'title' => 'Потребление на Аида'));
        }
        $Buckets = cls::get('fileman_Buckets');
        $res .= $Buckets->createBucket('aiDialogs', 'Прикачени файлове в разговорите с Аида', null, '100MB', 'user', 'user');
        $res .= $Buckets->createBucket('aiVisuals', 'Визуални учебни материали', 'png,jpg,jpeg,webp,gif,svg', '20MB', 'aiMaster,admin', 'ai,aiMaster,admin');
        $res .= $Buckets->createBucket('aiVisualExports', 'Експорт на визуални материали', 'zip', '100MB', 'aiMaster,admin', 'aiMaster,admin');

        return $res;
    }


    /**
     * Де-инсталиране на пакета заедно с класовете на разговора (ai_*)
     */
    public function deinstall()
    {
        $res = parent::deinstall();
        if (self::hasSmart()) return $res;

        $res .= bgerp_Menu::remove('ai') . core_Interfaces::deinstallPack('ai') . core_Cron::deinstallPack('ai');
        foreach (array('ai', 'presentation') as $pack) $res .= core_Classes::deinstallPack($pack) . core_Plugins::deinstallPack($pack);

        return $res;
    }
}
