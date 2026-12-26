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

    public $listFields = 'name,description,state,modifiedOn,modifiedBy';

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
        $this->setDbUnique('name');
    }


    protected static function on_AfterInputEditForm($mvc, &$form)
    {
        if (!$form->isSubmitted()) return;
        $rec = $form->rec;
        $rec->name = preg_replace('/\s+/u', '_', mb_strtolower(trim($rec->name ?? '')));
        if (!aida_utility_SkillSet::isName($rec->name)) $form->setError('name', 'Името може да има само букви, цифри, тире и долна черта');
        if (mb_strlen($rec->content ?? '') > aida_utility_SkillSet::MAX_CONTENT) $form->setError('content', 'Указанията са твърде дълги. Разделете ги на няколко умения');
        if (empty($rec->id) && count(self::getActive()) >= aida_utility_SkillSet::MAX_SKILLS) $form->setError('name', 'Активните умения са твърде много. Затворете ненужните');
    }


    protected static function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        if (isset($fields['-single']) && !Mode::is('text', 'plain') && !empty($rec->content)) {
            $row->content = '<div class="richtext">' . core_ET::escape(hclean_Purifier::clean(markdown_Render::Convert($rec->content))) . '</div>';
        }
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
            $res[$name] = array('name' => $name, 'description' => $rec->description, 'hash' => aida_utility_SkillSet::getHash($name, $rec->description, $rec->content));
        }

        return $res;
    }


    /**
     * Изравнява копието при сървъра с активните умения. Качва се само текстът, който той няма
     *
     * @return bool
     */
    public static function sync()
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
            $res = aida_Servers::call('skills.sync', array('skills' => array_values($sent)));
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
