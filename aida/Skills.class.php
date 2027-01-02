<?php


/**
 * Клас 'aida_Skills' - собствените умения на фирмата: как Аида да върши нещата тук
 *
 * Пазят се и се променят само тук. Сървърът държи копие, за да ги чете Аида без допълнителни заявки: с всеки въпрос
 * тръгва само отпечатъкът им, а текстът се качва, когато сървърът няма същия (виж aida_Turns).
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_Skills extends core_Master
{
    public $title = 'Умения на Аида';

    public $singleTitle = 'Умение';

    /** plg_Rejected е най-отпред, за да се включи последен (виж core_BaseClass::invoke()) */
    public $loadList = 'plg_Rejected, plg_Created, plg_Modified, plg_SaveAndNew, plg_Sorting, plg_Search, plg_RowTools2, plg_State2, ai_Wrapper';

    public $listFields = 'name,description,state,source,modifiedOn,modifiedBy';

    public $hideListFieldsIfEmpty = 'source';

    public $rowToolsSingleField = 'name';

    public $searchFields = 'name,description,content';

    public $singleLayoutFile = 'aida/tpl/SingleLayoutSkills.shtml';

    public $canList = 'aiMaster,admin';
    public $canSingle = 'aiMaster,admin';
    public $canAdd = 'aiMaster,admin';
    public $canEdit = 'aiMaster,admin';
    public $canChangestate = 'aiMaster,admin';
    public $canReject = 'aiMaster,admin';
    public $canRestore = 'aiMaster,admin';
    public $canDelete = 'no_one';


    /** Най-многото знаци текст в една заявка към сървъра */
    const BATCH = 600000;


    public function description()
    {
        $this->FLD('name', 'varchar(' . aida_utility_SkillSet::MAX_NAME . ')', 'caption=Име,mandatory,hint=Малки букви|*, |цифри и долна черта. С това име Аида го зарежда');
        $this->FLD('description', 'varchar(' . aida_utility_SkillSet::MAX_DESCRIPTION . ')', 'caption=Кога се ползва,mandatory,hint=По това Аида преценява дали умението е за въпроса');
        $this->FLD('content', 'text(size=' . aida_utility_SkillSet::MAX_CONTENT . ',rows=20)', 'caption=Указания,mandatory');
        $this->FLD('tools', 'varchar(1000)', 'caption=Инструменти,hint=Собствени инструменти на инсталацията|*, |разделени със запетая. Описанията им отиват при Аида с умението');
        $this->FLD('source', 'varchar(255)', 'caption=От файл,input=none');
        $this->setDbUnique('name');
    }


    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) return;
        $rec = $form->rec;
        $rec->name = preg_replace('/\s+/u', '_', mb_strtolower(trim($rec->name ?? '')));
        if (!aida_utility_SkillSet::isName($rec->name)) $form->setError('name', 'Името може да има само букви, цифри, тире и долна черта');
        if (mb_strlen($rec->content ?? '') > aida_utility_SkillSet::MAX_CONTENT) $form->setError('content', 'Указанията са твърде дълги. Разделете ги на няколко умения');
        $names = aida_utility_SkillFile::getNames($rec->tools ?? '');
        if ($unknown = array_diff($names, array_keys(aida_OwnTools::getAll()))) $form->setError('tools', 'Няма такъв инструмент|*: ' . implode(', ', $unknown));
        if (count($names) > aida_utility_SkillSet::MAX_TOOLS) $form->setError('tools', 'Инструментите са твърде много. Разделете ги на няколко умения');
        $rec->tools = implode(', ', $names);
        if (empty($rec->id) && count(self::getActive()) >= aida_utility_SkillSet::MAX_SKILLS) $form->setError('name', 'Активните умения са твърде много. Затворете ненужните');
    }


    protected static function on_AfterPrepareEditForm($mvc, &$data)
    {
        $tools = array_keys(aida_OwnTools::getAll());
        if (!$tools) $data->form->setField('tools', 'input=none');
        else $data->form->setSuggestions('tools', array('' => '') + array_combine($tools, $tools));
    }


    /** Умението от файл се променя във файла; тук може само да се спре */
    public static function on_AfterGetRequiredRoles($mvc, &$roles, $action, $rec = null, $userId = null)
    {
        if ($rec && !empty($rec->source) && in_array($action, array('edit', 'reject', 'restore'), true)) $roles = 'no_one';
    }


    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (isset($fields['-single'])) $row->tools = self::renderTools($rec);
        if (isset($fields['-single']) && !Mode::is('text', 'plain') && !empty($rec->content)) {
            $row->content = '<div class="richtext">' . core_ET::escape(hclean_Purifier::clean(markdown_Render::Convert($rec->content))) . '</div>';
        }
    }


    /** Инструментите с описанията, които отиват при Аида */
    protected static function renderTools($rec)
    {
        $res = '';
        foreach (self::getTools($rec) as $tool) {
            $params = json_encode($tool['params']['properties'] ?: new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            $res .= '<div><b>' . core_Type::escape($tool['name']) . '</b><br>' . core_Type::escape($tool['description']) . '<pre>' . core_Type::escape($params) . '</pre></div>';
        }

        return $res ? core_ET::escape($res) : null;
    }


    protected static function getTools($rec)
    {
        return aida_OwnTools::describe(aida_utility_SkillFile::getNames($rec->tools ?? ''));
    }


    // Уменията от файлове

    /** Прочита файловете на инсталираните пакети при инсталиране на пакета */
    public function loadSetupData()
    {
        $res = '';
        foreach (self::loadFiles($errors) as $index => $line) {
            $class = isset($errors[$index]) ? 'debug-error' : 'debug-new';
            $res .= "<li class='{$class}'>" . core_Type::escape($line) . '</li>';
        }

        return $res;
    }


    /** Обновените файлове и новите пакети се виждат без инсталиране */
    public function cron_LoadFiles()
    {
        foreach (self::loadFiles() as $line) self::logNotice($line);
    }


    /**
     * Изравнява уменията от файлове със самите файлове. Спряното тук остава спряно, а направено тук умение със същото име има предимство
     *
     * @param array $errors индексите на съобщенията за невалидни файлове
     * @return string[] какво е променено или пропуснато
     */
    public static function loadFiles(&$errors = null)
    {
        $log = $found = $errors = array();
        foreach (aida_utility_SkillFile::find(core_Packs::getUsedPacksNamesArr()) as $path => $file) {
            $source = (string) @file_get_contents($file);
            if (trim($source) === '') continue;
            $new = aida_utility_SkillFile::parse($source);
            // Умението за партньори не е за Аида на колегите
            if ($new && $new['audience'] === aida_utility_SkillFile::PARTNER) continue;
            if ($new && $new['audience'] === aida_utility_SkillFile::ALL) {
                $new['content'] = aida_utility_SkillFile::forAudience($new['content'], aida_utility_SkillFile::INTERNAL);
                $new['description'] = aida_utility_SkillFile::forAudience($new['description'], aida_utility_SkillFile::INTERNAL);
                if ($new['content'] === null || $new['description'] === null) $new = null;
            }
            $name = $new ? preg_replace('/\s+/u', '_', mb_strtolower(trim($new['name']))) : '';
            if (!aida_utility_SkillSet::isName($name) || $new['description'] === '' || mb_strlen($new['description']) > aida_utility_SkillSet::MAX_DESCRIPTION
                || $new['content'] === '' || mb_strlen($new['content']) > aida_utility_SkillSet::MAX_CONTENT) {
                $errors[count($log)] = true;
                $log[] = "Невалиден файл за умение: {$path}";
                continue;
            }
            foreach (aida_utility_SkillFile::getNames($new['requiresPacks']) as $pack) {
                if (!core_Packs::isInstalled($pack)) continue 2;
            }
            // Останалите имена са на инструменти, които не са от тази инсталация
            $tools = array_intersect(aida_utility_SkillFile::getNames($new['tools']), array_keys(aida_OwnTools::getAll()));
            $found += array($name => array('description' => $new['description'], 'content' => $new['content'], 'tools' => implode(', ', $tools), 'source' => $path));
        }
        foreach ($found as $name => $new) {
            $rec = self::fetch(array("#name = '[#1#]'", $name), '*', false) ?: (object) array('name' => $name, 'state' => 'active', 'source' => $new['source']);
            if (empty($rec->source)) continue;
            // Файлът се е върнал
            if ($rec->state === 'rejected') $new['state'] = $rec->exState ?: 'active';
            $changed = false;
            foreach ($new as $field => $value) {
                $changed = $changed || (string) ($rec->{$field} ?? '') !== $value;
                $rec->{$field} = $value;
            }
            if (!$changed && !empty($rec->id)) continue;
            $log[] = (empty($rec->id) ? 'Ново' : 'Обновено') . " умение от файл: {$name}";
            self::save($rec);
        }
        $query = self::getQuery();
        $query->where("#source IS NOT NULL AND #source != '' AND #state != 'rejected'");
        while ($rec = $query->fetch()) {
            if (isset($found[$rec->name])) continue;
            $rec->exState = $rec->state;
            $rec->state = 'rejected';
            self::save($rec, 'state,exState');
            $log[] = "Файлът на умението вече го няма: {$rec->name}";
        }

        return $log;
    }


    // Имената, под които ги вижда Аида

    /** @return string[] */
    public static function getKeys()
    {
        return array_keys(self::getActive());
    }


    /** Активните умения: името при сървъра => запис */
    public static function getActive()
    {
        $res = array();
        $query = self::getQuery();
        $query->where("#state = 'active'");
        $query->orderBy('name', 'ASC');
        $query->limit(aida_utility_SkillSet::MAX_SKILLS);
        while ($rec = $query->fetch()) $res[aida_utility_SkillSet::PREFIX . $rec->name] = $rec;

        return $res;
    }


    // Копието при сървъра

    /** Отпечатъкът на активните умения; тръгва с всеки въпрос */
    public static function getSetHash()
    {
        return aida_utility_SkillSet::getSetHash(array_column(self::describe(), 'hash', 'name'));
    }


    /** Уменията във вида за сървъра, без текста им: името, кога се ползва и отпечатък */
    protected static function describe()
    {
        $res = array();
        foreach (self::getActive() as $name => $rec) {
            $tools = self::getTools($rec);
            $res[$name] = array('name' => $name, 'description' => $rec->description, 'hash' => aida_utility_SkillSet::getHash($name, $rec->description, $rec->content, $tools)) + ($tools ? array('tools' => $tools) : array());
        }

        return $res;
    }


    /**
     * Изравнява копието при сървъра с активните умения. Качва се само текстът, който той няма
     *
     * @param int|null $serverId null - основният сървър
     *
     * @return bool
     */
    public static function sync($serverId = null)
    {
        $recs = self::getActive();
        $items = self::describe();
        $missing = array();
        for ($i = 0; $i <= aida_utility_SkillSet::MAX_SKILLS; $i++) {
            $sent = $items;
            $size = 0;
            foreach ($missing as $name) {
                if (!isset($recs[$name])) continue;
                $size += mb_strlen($recs[$name]->content);
                if ($size > self::BATCH && $size > mb_strlen($recs[$name]->content)) break;
                $sent[$name]['content'] = $recs[$name]->content;
            }
            $res = aida_Servers::call('skills.sync', array('skills' => array_values($sent)), $serverId);
            if (!isset($res['result'])) {
                self::logWarning('Уменията не стигнаха до сървъра на Аида: ' . $res['error']['code']);

                return false;
            }
            $last = $missing;
            $missing = array_filter((array) ($res['result']['missing'] ?? array()), 'is_string');
            if (!$missing) return true;
            // Качването не напредва
            if ($last && count($missing) >= count($last)) return false;
        }

        return false;
    }
}
