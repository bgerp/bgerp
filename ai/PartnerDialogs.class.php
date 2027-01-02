<?php


/**
 * Разговорите с Аида в портала за партньори
 *
 * Видът е този на разговора при колегите: общи са chat.css, chat.js и частите от ai_Dialogs и ai_DialogTurns; в partner.css
 * е само разположението в портала.
 *
 * Тънка страница над ai_DialogTurns: собствените разговори на партньора, въпрос и отговор. Не дава права в ai_Dialogs,
 * а какво вижда и записва Аида се решава в aida_PartnerAccess. Служител с роля aiMaster чете разговорите в ai_Dialogs.
 * Работи само при включена настройка и за партньор с ръчно дадената роля (виж getSettings()).
 *
 * @category  bgerp
 * @package   ai
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2027 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class ai_PartnerDialogs extends core_Manager
{
    public $title = 'Аида в портала за партньори';

    public $singleTitle = 'Разговор';

    public $loadList = 'cms_ExternalWrapper';

    // Моделът няма таблица: записите са в ai_Dialogs, а достъпът се проверява в действията
    public $canList = 'no_one';
    public $canSingle = 'no_one';
    public $canAdd = 'no_one';
    public $canEdit = 'no_one';
    public $canDelete = 'no_one';

    const LIST_LIMIT = 50;

    const NOT_SENT = 'Въпросът не е изпратен. Опитайте отново след малко||The question was not sent. Please try again shortly';


    /** @return array|null null - изключена (виж ai_DialogEngine::getPartnerSettings()) */
    public static function getSettings()
    {
        static $settings = false;
        if ($settings === false) $settings = ai_DialogEngine::getPartnerSettings();

        return $settings;
    }


    /**
     * Папките, в които партньорът може да говори с Аида; празно - няма достъп
     *
     * @return array folderId => folderId
     */
    public static function getFolders($userId = null)
    {
        $userId = (int) ($userId ?? core_Users::getCurrent());
        $settings = $userId > 0 ? self::getSettings() : null;
        if (!$settings || !core_Users::haveRole($settings['role'], $userId)) return array();

        return aida_PartnerAccess::getFolders($userId);
    }


    /** Спира, ако текущият потребител няма достъп до Аида в тази папка */
    public static function requireUse($folderId)
    {
        if (!isset(self::getFolders()[(int) $folderId])) error('403 Нямате достъп до Аида');
    }


    /** Записът е на ai_Dialogs: така известията проверяват дали разговорът го има */
    public static function fetch($cond, $fields = '*', $cache = true)
    {
        $rec = is_numeric($cond) ? ai_Dialogs::fetch((int) $cond, $fields, $cache) : null;

        return $rec && ai_DialogAccess::isPartner((int) $cond) ? $rec : false;
    }


    /** Правото зависи само от достъпа на партньора */
    public static function haveRightFor($action, $rec = null, $userId = null)
    {
        $action = strtolower((string) $action);
        if ($action === 'list') return self::canAsk(null, $userId);
        if ($action !== 'single' || !$rec) return false;
        $dialog = ai_Dialogs::fetch(is_object($rec) ? (int) ($rec->id ?? 0) : (int) $rec, '*', false);

        return $dialog && self::canAsk($dialog, $userId);
    }


    /** Само в собствен партньорски разговор, чиято папка още е споделена; без разговор - за нов */
    public static function canAsk($dialog = null, $userId = null)
    {
        $userId = (int) ($userId ?? core_Users::getCurrent());
        $folders = self::getFolders($userId);
        if (!$dialog) return (bool) $folders;

        return ($dialog->kind ?? null) === 'chat' && ($dialog->state ?? null) !== 'rejected' && (int) ($dialog->createdBy ?? 0) === $userId
            && isset($folders[(int) ai_DialogAccess::getFolderId($dialog->id)]);
    }


    /**
     * Стойностите за промпта на агента: само това, което партньорът и без това знае, и текстовете от настройките
     *
     * @return array Име => текст
     */
    public static function getPromptValues($folderId)
    {
        $settings = self::getSettings();
        $user = core_Users::fetch(core_Users::getCurrent());

        return array('userName' => $user->names ?? '', 'company' => doc_Folders::getTitleById($folderId, false),
            // Само името: общата стойност за агентите съдържа и другите ни фирми, и вътрешни указания
            'ownCompany' => crm_Companies::fetchOurCompany()->name ?? '',
            'contact' => $settings['contact'] !== '' ? $settings['contact'] : 'the trader of the partner');
    }


    /** Само за партньор с достъп; служителите имат своя екран */
    protected static function prepareAction()
    {
        requireRole('user');
        if (!self::canAsk()) error('403 Нямате достъп до Аида');
        Mode::set('currentExternalTab', 'cms_Profiles');
    }


    /** Разговорът, ако е на текущия партньор */
    protected static function fetchOwn($id)
    {
        $dialog = $id ? ai_Dialogs::fetch((int) $id, '*', false) : null;
        // Еднакъв отказ за чужд и за липсващ разговор
        if (!self::canAsk($dialog ?: (object) array('id' => 0))) error('404 Няма такъв разговор');

        return $dialog;
    }


    public function act_Default()
    {
        return $this->act_List();
    }


    /** Нов въпрос и досегашните разговори */
    public function act_List()
    {
        if (core_Users::isPowerUser() && ai_Dialogs::haveRightFor('list')) return new Redirect(array('ai_Dialogs', 'list'));

        self::prepareAction();
        $form = $this->getAskForm(null, null);
        // Споделеното към приложението чака в полето, докато партньорът го изпрати
        if (($key = Request::get('shareKey', 'varchar')) && core_Packs::isInstalled('pwa') && ($shared = pwa_Share::consumeSharedText($key))) {
            $form->setDefault('question', $shared['body'] ?? '');
        }
        if (cls::load('fileman_Camera', true) && ($fileTag = fileman_Camera::getFileTag(Request::get('fh', 'varchar')))) {
            $form->setDefault('question', $fileTag);
        }
        if ($turn = $this->submit($form, null)) return new Redirect(array($this, 'single', $turn->dialogId, '#' => 'aiChatEnd'));

        $tpl = new ET("<div class='aiChat aiPartner'>[#FORM#][#DIALOGS#]</div>");
        $tpl->append($form->renderHtml(), 'FORM');
        $tpl->append($this->renderDialogs(), 'DIALOGS');

        return $this->renderPage($tpl, 'aiChatInitMessages();');
    }


    /** Приветствието и примерните въпроси; изборът само попълва полето (aiChatInitSuggestion()) */
    protected static function renderWelcome()
    {
        $settings = self::getSettings();
        $greeting = $settings['greeting'] !== '' ? $settings['greeting']
            : 'Изкуствен интелект съм. Мога да подготвя оферта, да намеря ваш документ или да предам запитване на колега.'
                . '||I am an AI assistant. I can prepare a quotation, find a document of yours or pass an inquiry to a colleague.';
        $html = "<div class='aiChat-welcome'>" . ai_Dialogs::renderWelcomeHeader(tr('Здравейте, аз съм Аида||Hello, I am Aida'), nl2br(type_Varchar::escape(tr($greeting))));
        $samples = '';
        foreach ($settings['questions'] as $question) $samples .= "<button type='button'>" . type_Varchar::escape(tr($question)) . '</button>';
        if ($samples !== '') {
            $html .= "<div class='aiChat-suggestion' data-turn='start' hidden><span>" . tr('Опитайте например||Try for example')
                . ":</span><div class='aiChat-suggestionOptions'>{$samples}</div></div>";
        }

        return $html . '</div>';
    }


    /**
     * Последните разговори на текущия партньор, общи за списъка и за левия панел
     *
     * @return array [id, subject, date, status (active, waiting или празно), statusText]
     */
    public static function getRecent()
    {
        $folders = self::getFolders();
        if (!$folders) return array();
        $query = ai_Dialogs::getQuery();
        $query->where(array("#createdBy = [#1#] AND #kind = 'chat' AND #state != 'rejected'", core_Users::getCurrent()));
        $query->orderBy('#lastActivityOn', 'DESC');
        $query->limit(self::LIST_LIMIT);
        $recs = $query->fetchAll();
        if (!$recs) return array();

        // Панелът е на всяка страница, затова достъпът и състоянията са с по една заявка за всички
        $allowed = array();
        $query = ai_DialogAccess::getQuery();
        $query->in('dialogId', array_keys($recs));
        while ($access = $query->fetch()) {
            if ($access->mode === ai_DialogAccess::PARTNER && isset($folders[(int) $access->folderId])) $allowed[(int) $access->dialogId] = true;
        }
        $last = $active = array();
        $query = ai_DialogTurns::getQuery();
        $query->in('dialogId', array_keys($recs));
        $query->orderBy('#no', 'ASC');
        $query->show('dialogId,state,no');
        while ($turn = $query->fetch()) {
            $last[(int) $turn->dialogId] = $turn->state;
            if (!ai_DialogTurns::isTerminal($turn->state)) $active[(int) $turn->dialogId] = true;
        }

        $res = array();
        foreach ($recs as $id => $rec) {
            if (!isset($allowed[(int) $id])) continue;
            $status = isset($active[(int) $id]) ? 'active' : (($last[(int) $id] ?? null) === 'waiting' ? 'waiting' : '');
            $res[] = (object) array('id' => (int) $id, 'subject' => $rec->subject ?: tr('Разговор'), 'date' => dt::mysql2verbal($rec->lastActivityOn, 'smartTime'), 'status' => $status,
                'statusText' => $status === 'active' ? tr('Аида работи||Aida is working') : ($status ? tr('Чака отговор от вас||Waiting for your reply') : ''));
        }

        return $res;
    }


    /** Разговорите са в левия панел на портала (само в съвременната тема и с bgerp, който го има) */
    protected function hasPanel()
    {
        return method_exists('cms_ExternalWrapper', 'renderPanel') && cms_ExternalWrapper::isPartnerPortalV2($this);
    }


    protected function renderDialogs()
    {
        if ($this->hasPanel()) return '';
        $rows = '';
        foreach (self::getRecent() as $row) {
            $status = $row->status ? "<span class='aiChat-listStatus aiChat-listStatus-" . ($row->status === 'active' ? 'active' : 'pending') . "'>{$row->statusText}</span>" : '';
            $rows .= "<li><div>{$status}" . ht::createLink(type_Varchar::escape($row->subject), array($this, 'single', $row->id))
                . "</div><span class='aiPartner-date'>{$row->date}</span></li>";
        }

        return $rows === '' ? '' : "<div class='aiPartner-title' role='heading' aria-level='2' id='aiPartnerDialogs'>" . tr('Вашите разговори||Your conversations') . "</div><ul class='aiPartner-dialogs'>{$rows}</ul>";
    }


    /** Разговорите за левия панел; видът е в cms/css/partnerPanel.css */
    public static function renderPanelDialogs()
    {
        $current = is_a(cls::getClassName(Request::get('Ctr')), __CLASS__, true) ? Request::get('id', 'int') : null;
        $rows = '';
        foreach (self::getRecent() as $row) {
            $info = $row->status ? "<span class='partner-itemStatus is-{$row->status}'>{$row->statusText}</span>" : "<span class='partner-itemDate'>{$row->date}</span>";
            $attr = array('class' => 'partner-item' . ($row->id === $current ? ' selected' : ''), 'title' => $row->subject);
            if ($row->id === $current) $attr['aria-current'] = 'page';
            $rows .= ht::createLink("<span class='partner-itemText'>" . type_Varchar::escape($row->subject) . "</span>{$info}", array(__CLASS__, 'single', $row->id), false, $attr);
        }

        return $rows;
    }

    /** Разговорът и полето за следващ въпрос */
    public function act_Single()
    {
        $id = Request::get('id', 'int');
        // Служител с достъп до разговора го вижда във вътрешния екран
        if ($id && core_Users::isPowerUser() && ($rec = self::fetch($id)) && ai_Dialogs::haveRightFor('single', $rec)) {
            return new Redirect(array('ai_Dialogs', 'single', $id));
        }

        self::prepareAction();
        $dialog = self::fetchOwn($id);
        $url = array($this, 'single', $dialog->id);
        bgerp_Notifications::clear($url);

        $active = ai_DialogTurns::getActiveTurn($dialog->id);
        $waiting = $active ? null : ai_DialogTurns::getWaitingTurn($dialog->id);
        $form = $active ? null : $this->getAskForm($dialog, $waiting);
        if ($form && $this->submit($form, $dialog->id)) return new Redirect($url + array('#' => 'aiChatEnd'));

        $tpl = new ET("<div class='aiChat aiPartner'><div class='aiPartner-head'>[#AVATAR#]<div class='aiPartner-subject' role='heading' aria-level='2'>[#SUBJECT#]</div>"
            . "<!--ET_BEGIN LINKS--><div class='aiPartner-links'>[#LINKS#]</div><!--ET_END LINKS--></div><div id='aiChatTurns'>[#TURNS#]</div>[#FORM#]<div id='aiChatEnd'></div></div>");
        $tpl->append(ai_Dialogs::renderAidaAvatar(), 'AVATAR');
        $tpl->append(type_Varchar::escape($dialog->subject ?? ''), 'SUBJECT');
        if (!$this->hasPanel()) {
            $tpl->append(ht::createLink(tr('Нов разговор||New conversation'), array($this, 'list'), false, 'class=aiPartner-btn'), 'LINKS');
            $tpl->append(ht::createLink(tr('Вашите разговори||Your conversations'), array($this, 'list', '#' => 'aiPartnerDialogs'), false, 'class=aiPartner-btn'), 'LINKS');
        }
        $tpl->append($this->renderTurns($dialog), 'TURNS');
        if ($form && (!$waiting || empty($waiting->ask['options']) || !empty($waiting->ask['allowFreeText']))) $tpl->append($form->renderHtml(), 'FORM');
        $js = 'aiChatInitMessages(); aiChatInitLive(); aiChatScrollToLatestOnEntry();';
        if ($active) {
            $status = md5(ai_DialogTurns::getWorkingStatus($dialog, $active));
            // Името е това, което aiChatInitEarlyChecks() пита и на 2-рата и 5-ата секунда
            core_Ajax::subscribe($tpl, array($this, 'refresh', $dialog->id, 'turnId' => $active->id, 'statusSig' => $status), 'aiDialogRefresh' . $dialog->id, 3000);
            $js .= ' aiChatKeepPolling();';
        }

        return $this->renderPage($tpl, $js);
    }


    /** Докато Аида работи: какво прави в момента; готовият отговор зарежда страницата наново */
    public function act_Refresh()
    {
        self::prepareAction();
        $dialog = self::fetchOwn(Request::get('id', 'int'));
        // Прекъснат ход се приключва и без крона
        $active = ai_DialogTurns::maintainDialog($dialog->id);
        if (!$active || (int) $active->id !== Request::get('turnId', 'int')) {
            // Презареждане, а не пренасочване: при разлика само в котвата адресът не се зарежда наново
            // Скрит таб изчаква, за да не изчисти известието за отговора, преди да е стигнало до телефона
            return array((object) array('func' => 'js', 'arg' => array('js' => "typeof render_reloadVisible == 'function' ? render_reloadVisible() : document.location.reload();")));
        }
        $status = ai_DialogTurns::getWorkingStatus($dialog, $active);
        $key = 'partner_' . $dialog->id . '_' . Request::get('hitId') . '_' . core_Users::getCurrent();
        if (md5($status) === (core_Cache::get('ai_Dialogs', $key) ?: Request::get('statusSig'))) return array();
        core_Cache::set('ai_Dialogs', $key, md5($status), 60);

        return array((object) array('func' => 'js', 'arg' => array('js' => 'aiChatSetWorkingStatus(' . json_encode(tr($status), JSON_UNESCAPED_UNICODE) . ');')));
    }


    /** Избран бутон от въпроса на Аида */
    public function act_Answer()
    {
        $dialog = self::fetchPosted();
        $waiting = ai_DialogTurns::getWaitingTurn($dialog->id);
        $option = $waiting ? ($waiting->ask['options'][Request::get('option', 'int')] ?? null) : null;
        if ($option !== null && (int) $waiting->id === Request::get('turnId', 'int')) {
            ai_DialogTurns::ask($dialog->id, $option, array(), 'partner-answer-' . $waiting->id, array('answerTo' => $waiting->id));
        }

        return new Redirect(array($this, 'single', $dialog->id, '#' => 'aiChatEnd'));
    }


    /** „Спри“: извършеното дотук не се отменя */
    public function act_Stop()
    {
        $dialog = self::fetchPosted();
        $active = ai_DialogTurns::getActiveTurn($dialog->id);
        // Междувременно готов отговор просто се показва
        if ($active && (int) $active->id === Request::get('turnId', 'int')) ai_DialogTurns::cancel($dialog->id, $active->id);

        return new Redirect(array($this, 'single', $dialog->id, '#' => 'aiChatEnd'));
    }


    /** Същият въпрос отново след неуспешен или спрян отговор */
    public function act_Retry()
    {
        $dialog = self::fetchPosted();
        $last = ai_DialogTurns::getLastTurn($dialog->id);
        $url = array($this, 'single', $dialog->id, '#' => 'aiChatEnd');
        if (!self::canRetry($last) || (int) $last->id !== Request::get('turnId', 'int')) return new Redirect($url);
        try {
            ai_DialogTurns::retry($last->id);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);

            return new Redirect($url, self::NOT_SENT, 'error');
        }

        return new Redirect($url);
    }


    protected static function canRetry($turn)
    {
        return in_array($turn->state ?? null, array('failed', 'cancelled'), true);
    }


    /** Разговорът на действие с бутон */
    protected static function fetchPosted()
    {
        self::prepareAction();
        expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');

        return self::fetchOwn(Request::get('id', 'int'));
    }


    /**
     * @param stdClass|null $dialog
     * @param stdClass|null $waiting Ходът с въпроса на Аида, на който се отговаря
     *
     * @return core_Form
     */
    protected function getAskForm($dialog, $waiting)
    {
        $form = cls::get('core_Form');
        $form->mvc = $this;
        $form->action = toUrl($dialog ? array($this, 'single', $dialog->id) : array($this, 'list'));
        $label = $waiting ? 'Отговор||Answer' : 'Въпрос||Question';
        $form->FLD('question', 'richtext(rows=4, bucket=aiDialogs)', array('caption' => $label, 'mandatory' => 'mandatory'));
        if ($dialog) {
            ai_Dialogs::setFollowUpLayout($form, $label);
        } else {
            $form->class = 'aiChat-newDialog';
            $form->info = self::renderWelcome();
            ai_Dialogs::setStartLayout($form);
            $folders = array('crm_Companies' => array());
            foreach (self::getFolders() as $folderId) $folders[doc_Folders::fetchCoverClassName($folderId)][$folderId] = doc_Folders::getTitleById($folderId, false);
            // Личната папка на партньора е споделена с него, но работата е от името на фирмата
            $folders = $folders['crm_Companies'] ?: array_reduce($folders, function ($all, $part) { return $all + $part; }, array());
            $many = count($folders) > 1;
            $form->FLD('folderId', 'int', 'caption=Фирма||Company,mandatory' . ($many ? '' : ',input=hidden'));
            $form->setOptions('folderId', $folders);
            if ($many) $form->fieldsLayout->prepend("<div class='aiPartner-folder'><label>" . tr('Фирма||Company') . ':</label> [#folderId#]</div>');
            $last = (int) colab_FolderToPartners::getLastSharedContragentFolder();
            $form->setDefault('folderId', isset($folders[$last]) ? $last : key($folders));
        }
        // Повторно изпращане на същата форма не създава втори въпрос
        $form->FLD('clientKey', 'varchar(64)', 'input=hidden');
        $form->setDefault('clientKey', md5(uniqid('', true)));
        $form->FLD('answerTo', 'int', 'input=hidden');
        $form->setDefault('answerTo', (int) ($waiting->id ?? 0));
        $form->toolbar->addSbBtn('Изпращане||Send', 'save');

        return $form;
    }


    /** @return stdClass|null Ходът, ако формата е изпратена успешно */
    protected function submit($form, $dialogId)
    {
        $rec = $form->input();
        if (!$form->isSubmitted()) return null;
        try {
            $options = array('answerTo' => (int) ($rec->answerTo ?? 0));
            if (!$dialogId) $options['partnerFolderId'] = (int) $rec->folderId;

            return ai_DialogTurns::ask($dialogId, $rec->question, array(), $rec->clientKey, $options);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
            $form->setError('question', self::NOT_SENT);

            return null;
        }
    }


    /** Балоните са като в ai_DialogTurns::renderDetail_(), но без вътрешното: причини за грешка, коментари, обекти, износ */
    protected function renderTurns($dialog)
    {
        $Turns = cls::get('ai_DialogTurns');
        $Type = core_Type::getByName('richtext(bucket=aiDialogs)');
        $res = new ET("<div class='aiChat-turns'>");
        $turns = ai_DialogTurns::getTurns($dialog->id);
        $last = end($turns);
        $answers = array();
        foreach ($turns as $turn) {
            if (!empty($turn->answerTo)) $answers[(int) $turn->answerTo] = $turn;
        }
        $aida = ai_Dialogs::renderAidaAvatar(28) . '<strong>' . tr('Аида||Aida') . '</strong>';
        foreach ($turns as $turn) {
            $id = (int) $turn->id;
            $state = $turn->state ?? null;
            $isLast = $last && $id === (int) $last->id;
            $question = ai_DialogTurns::renderMessageBody('aiChatQuestion' . $id, $Type->toVerbal($turn->question ?? ''));
            $res->append("<div class='aiChat-msg aiChat-user aiChat-entry'><div class='aiChat-head'>" . tr('Вие||You') . ' · ' . $Turns->getVerbal($turn, 'createdOn')
                . ai_DialogTurns::renderCopyButton() . "</div>{$question}</div>");

            if (!ai_DialogTurns::isTerminal($state) && $state !== 'waiting') {
                $res->append("<div class='aiChat-msg aiChat-aida'><div class='aiChat-head'>{$aida} · " . ai_DialogTurns::renderElapsed($turn) . "</div><div class='aiChat-body'>"
                    . ai_DialogTurns::renderWorking($dialog, $turn) . "<div class='aiPartner-hint'>"
                    . tr('Офертата с изчисляване на цена отнема повече време. Може да затворите страницата - ще получите известие||A quotation with a price calculation takes longer. You may close this page - you will be notified') . '</div>'
                    . $this->renderPostBtn('stop', $turn, 'Спри||Stop', 'aiPartner-btn') . '</div></div>');
                continue;
            }

            $body = trim((string) ($turn->answer ?? '')) !== '' ? (string) $Type->toVerbal($turn->answer) : '';
            if ($state === 'waiting' || ($state === 'cancelled' && !empty($turn->ask))) {
                $render = $state === 'waiting' && $isLast ? function ($i, $label) use ($turn) { return $this->renderPostBtn('answer', $turn, $label, 'aiChat-cardBtn', $i); } : null;
                $body .= ai_DialogTurns::renderAskCard($turn, $dialog, $answers[$id] ?? null, $state === 'cancelled', $render);
            } elseif ($state === 'failed') {
                // Причината е вътрешна; остава в журнала и за служителите
                $body .= "<div class='aiChat-error'>" . tr('Не успях да отговоря докрай. Опитайте отново или се обърнете към търговеца си||I could not finish the answer. Please try again or contact your trader') . '.</div>';
            } elseif ($state === 'cancelled') {
                $body .= "<div class='aiChat-pending'>" . tr('Отговорът е спрян||The answer was stopped') . '</div>';
            }
            if ($isLast && self::canRetry($turn)) $body .= $this->renderPostBtn('retry', $turn, 'Опитай пак||Try again', 'aiPartner-btn');
            $res->append("<div class='aiChat-msg aiChat-aida aiChat-entry'><div class='aiChat-head'>{$aida} · " . $Turns->getVerbal($turn, !empty($turn->finishedOn) ? 'finishedOn' : 'startedOn')
                . ai_DialogTurns::renderCopyButton() . '</div>' . ai_DialogTurns::renderMessageBody('aiChatAnswer' . $id, $body, true) . '</div>');
        }
        $res->append('</div>');

        return $res;
    }


    /** Бутон, който променя нещо по разговора; $option - готов надпис от renderAskCard() */
    protected function renderPostBtn($action, $turn, $label, $class, $option = null)
    {
        $html = "<form method='post' class='aiPartner-action' action='" . toUrlEsc(array($this, $action, $turn->dialogId)) . "'><input type='hidden' name='turnId' value='" . (int) $turn->id . "'>";
        if ($option !== null) $html .= "<input type='hidden' name='option' value='" . (int) $option . "'>";

        return $html . "<button type='submit' class='{$class}'>" . ($option === null ? tr($label) : $label) . '</button></form>';
    }


    protected function renderPage($tpl, $js)
    {
        $tpl->push('ai/css/chat.css', 'CSS');
        $tpl->push('ai/css/partner.css', 'CSS');
        $tpl->push('ai/js/chat.js', 'JS');
        jquery_Jquery::run($tpl, $js, true);

        return $this->renderWrapping($tpl);
    }
}
