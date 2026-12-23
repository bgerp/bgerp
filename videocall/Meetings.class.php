<?php


/**
 * Регистър на видео срещите и покани към тях.
 *
 * @category  bgerp
 * @package   videocall
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class videocall_Meetings extends core_Manager
{
    public $title = 'Видео срещи';


    public $singleTitle = 'Видео среща';


    public $loadList = 'plg_Created, videocall_Wrapper, plg_Sorting';


    public $canList = 'powerUser';


    public $canAdd = 'powerUser';


    /** Само авторът и поканените - виж on_AfterGetRequiredRoles() */
    public $canJoin = 'powerUser';


    public $canEdit = 'no_one';


    public $canDelete = 'no_one';


    public $listFields = 'topic,startsAt,invited,externalLink,createdBy,createdOn';


    public function description()
    {
        $this->FLD('topic', 'varchar(100)', 'caption=Тема,mandatory');
        $this->FLD('startsAt', 'datetime', 'caption=Начало,hint=Празно - разговорът е от сега');
        $this->FLD('invited', 'userList(showClosedUsers=no)', 'caption=Покани->Потребители');
        $this->FLD('providerId', 'class(interface=videocall_ProviderIntf,select=title)', 'caption=Доставчик,input=none,column=none');
        $this->FLD('room', 'varchar(64)', 'caption=Стая,input=none,column=none');
        $this->FNC('externalLink', 'varchar', 'caption=Линк за външни участници');
    }


    /** @return array id => име на активните доставчици */
    public static function getProviders()
    {
        return core_Classes::getOptionsByInterface('videocall_ProviderIntf', 'title');
    }


    /**
     * Доставчикът за нова среща според настройката на пакета.
     *
     * @return array ('provider' => адаптер, 'providerId' => id) или ('code', 'error')
     */
    public static function getDefaultProvider()
    {
        $providers = self::getProviders();
        $id = (int) videocall_Setup::get('PROVIDER');
        if (!$id && countR($providers) > 1) {

            return array('code' => 'provider_required', 'error' => tr('Изберете доставчик в настройките на videocall.||Choose a provider in the videocall settings.'));
        }

        // При спрян избран доставчик не прехвърляме разговора към друга услуга
        $id = $id ?: (int) key($providers);
        $provider = isset($providers[$id]) ? self::getProvider($id) : null;
        if (!$provider) {

            return array('code' => 'provider_unavailable', 'error' => tr('Няма достъпен доставчик за видео разговори. Инсталирайте пакет за видео разговори, например jitsi.||No video call provider is available. Install a video call package, e.g. jitsi.'));
        }

        return array('provider' => $provider, 'providerId' => $id);
    }


    protected static function getProvider($classId)
    {
        $class = $classId ? core_Classes::getName($classId) : null;

        return $class && cls::load($class, true) ? cls::getInterface('videocall_ProviderIntf', $class, null, true) : null;
    }


    /**
     * Адресът на стаята в услугата на доставчика
     *
     * @param stdClass $rec
     * @param bool     $join с достъпа на текущия потребител
     * @return string|null
     */
    public static function getRoomUrl($rec, $join = false)
    {
        $provider = self::getProvider($rec->providerId ?? null);
        $room = $rec->room ?? '';
        $url = $provider ? ($join ? $provider->getJoinUrl($room) : $provider->getUrl($room)) : null;

        return is_string($url) && strpos($url, 'https://') === 0 && filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }


    /**
     * Създава среща за текущия потребител.
     *
     * @param string      $topic
     * @param string|null $startsAt MySQL дата и час
     * @param int[]       $userIds  поканени
     * @return array ('rec' => запис) или ('code', 'error')
     */
    public static function createMeeting($topic, $startsAt = null, $userIds = array())
    {
        if (!haveRole('powerUser')) {

            return array('code' => 'forbidden', 'error' => tr('Нямате право да създавате видео срещи.||You cannot create video meetings.'));
        }
        $default = self::getDefaultProvider();
        if (isset($default['error'])) {

            return $default;
        }
        $rec = (object) array('topic' => $topic, 'startsAt' => $startsAt,
            'invited' => keylist::fromArray(array_combine($userIds, $userIds)),
            'providerId' => $default['providerId'], 'room' => $default['provider']->createRoom());
        if (!self::getRoomUrl($rec)) {

            return array('code' => 'invalid_url', 'error' => tr('Проверете настройките на доставчика - адресът на срещата не е валиден.||Check the provider settings - the meeting address is not valid.'));
        }
        self::save($rec);

        return array('rec' => $rec);
    }


    public static function on_AfterGetRequiredRoles($mvc, &$requiredRoles, $action, $rec = null, $userId = null)
    {
        // Без доставчик (деинсталиран пакет) регистърът е скрит
        if (!countR(self::getProviders())) {
            $requiredRoles = 'no_one';
        }
        if ($requiredRoles == 'no_one' || $action != 'join' || !is_object($rec)) {

            return;
        }
        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();
        if ((int) ($rec->createdBy ?? 0) !== $userId && !keylist::isIn($userId, $rec->invited ?? '')) {
            $requiredRoles = 'no_one';
        }
    }


    public static function on_AfterInputEditForm($mvc, &$form)
    {
        if ($form->isSubmitted()) {
            $default = self::getDefaultProvider();
            if (isset($default['error'])) {
                $form->setError('topic', $default['error']);

                return;
            }
            $form->rec->providerId = $default['providerId'];
            $form->rec->room = $default['provider']->createRoom();
            if (!self::getRoomUrl($form->rec)) {
                $form->setError('topic', 'Проверете настройките на доставчика - адресът на срещата не е валиден');
            }
        }
    }


    public static function on_BeforeSave($mvc, &$id, $rec, $fields = null)
    {
        if (empty($rec->id) && empty($rec->startsAt)) {
            $rec->startsAt = dt::now();
        }
    }


    /** Кани поканените с известие */
    public static function on_AfterCreate($mvc, $rec)
    {
        $author = (int) ($rec->createdBy ?? core_Users::getCurrent());
        $message = '|*' . core_Users::getNick($author) . ' |ви кани на видео среща|*: ' . ($rec->topic ?? '');
        foreach (keylist::toArray($rec->invited ?? '') as $userId) {
            if ((int) $userId !== $author) {
                bgerp_Notifications::add($message, array('videocall_Meetings', 'join', $rec->id), $userId, 'normal');
            }
        }
    }


    /** Всеки вижда срещите, които е създал или на които е поканен */
    public static function on_AfterPrepareListFilter($mvc, &$res, $data)
    {
        $data->query->where(array("#createdBy = [#1#] OR LOCATE('|[#1#]|', #invited)", (int) core_Users::getCurrent()));
        $data->query->orderBy('startsAt', 'DESC');
    }


    public static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (empty($rec->id) || !$mvc->haveRightFor('join', $rec)) {

            return;
        }
        $row->topic = ht::createLink($row->topic ?? '', array($mvc, 'join', $rec->id), false,
            array('target' => '_blank', 'ef_icon' => 'img/16/webcam.png', 'title' => 'Влизане в разговора'));
        $url = self::getRoomUrl($rec);
        if ($url) {
            $row->externalLink = type_Richtext::wrapCodeBlock("<pre class='rich-text' style='white-space:pre-wrap;overflow-wrap:anywhere'>"
                . core_Type::escape($url) . '</pre>');
        }
    }


    /** Проверява правата и отваря стаята в услугата на доставчика */
    public function act_Join()
    {
        expect($id = Request::get('id', 'int'));
        expect($rec = $this->fetch($id));
        $this->requireRightFor('join', $rec);

        $url = self::getRoomUrl($rec, true);
        if (!$url) {

            return new Redirect(array($this, 'list'), '|Проверете настройките на доставчика на видео разговори', 'error');
        }
        bgerp_Notifications::clear(array('videocall_Meetings', 'join', $id));
        $this->logRead('Влизане във видео среща', $id);

        return new Redirect($url);
    }
}
