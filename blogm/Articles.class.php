<?php


/**
 * Статии в блога - документи в папките на CMS менютата
 *
 *
 * @category  bgerp
 * @package   blogm
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class blogm_Articles extends core_Master
{
    /**
     * Заглавие на страницата
     */
    public $title = 'Блог статии';
    
    
    /**
     * Кофа за файловете на статиите
     */
    const FILE_BUCKET = 'blogmFiles';
    
    
    /**
     * Зареждане на необходимите плъгини
     */
    public $loadList = 'doc_DocumentPlg, doc_ActivatePlg, plg_RowTools2, plg_Printing, blogm_Wrapper, 
        plg_Search, cms_VerbalIdPlg, change_Plugin, doc_plg_SelectFolder';
    
    
    /**
     * Списък с корици и интерфейси, където може да се създава нов документ от този клас
     */
    public $coversAndInterfacesForNewDoc = 'cms_Content';
    
    
    /**
     * Без папка по подразбиране - избира се меню на блога
     */
    public $defaultFolder = false;
    
    
    /**
     * Абревиатура
     */
    public $abbr = 'Blg';
    
    
    /**
     * Група на бутона за нов документ в папката
     */
    public $newBtnGroup = '18.9|CMS меню';

    
    /**
     * Статията може да е само първи документ в нишката
     */
    public $onlyFirstInThread = true;
    
    
    /**
     * Поддържани интерфейси
     */
    public $interfaces = 'cms_SourceIntf, cms_FeedsSourceIntf';
    
    
    /**
     * Полета за листов изглед
     */
    public $listFields = 'id, title, categories, domainId=Домейн, commentsCnt, commentedOn, modifiedOn=Модифицирано||Modified->На, modifiedBy=Модифицирано||Modified->От||By';
    
    
    /**
     * Икона за единичния изглед
     */
    public $singleIcon = 'img/16/blog_post.png';
    
    
    /**
     * Шаблон за единичния изглед
     */
    public $singleLayoutFile = 'blogm/tpl/SingleLayoutArticle.shtml';
    
    
    /**
     * Поле за линк към единичния изглед
     */
    public $rowToolsSingleField = 'title';
    
    
    /**
     * Коментари и посещения на статията
     */
    public $details = 'blogm_Comments, Visits=blogm_Articles';
    
    
    /**
     * Полета, по които ще се търси
     */
    public $searchFields = 'title, author, body';
    
    
    /**
     * Кой може да листва и чете статии
     */
    public $canRead = 'cms, ceo, admin, blog';
    
    
    /**
     * Кой може да разглежда списъка?
     */
    public $canList = 'ceo, admin, cms, blog';
    
    
    /**
     * Кой може да разглежда статията?
     */
    public $canSingle = 'ceo, admin, cms, blog';
    
    
    /**
     * Кой може да добавя и редактира статии
     */
    public $canWrite = 'cms, ceo, admin, blog';
    
    
    /**
     * Кой може да активира статия
     */
    public $canActivate = 'cms, ceo, admin, blog';
    
    
    /**
     * Кой може да прави статията на заявка
     */
    public $canPending = 'cms, ceo, admin, blog';
    
    
    /**
     * Кой може да променя активните статии
     */
    public $canChangerec = 'cms, ceo, admin, blog';
    
    
    /**
     * Полета, които могат да се променят в активна статия
     */
    public $changableFields = 'author, publishedOn, title, categories, body, commentsMode, vid, seoTitle, seoDescription, seoKeywords, seoThumb';
    
    
    /**
     * Кой може да вижда публичните статии
     */
    public $canArticle = 'every_one';
    
    
    /**
     * Кой може да вижда посещенията на статията от сайта
     */
    public $canViewvisits = 'ceo, admin, cms';
    
    
    /**
     * Единично заглавие на документа
     */
    public $singleTitle = 'Блог статия';
    
    
    /**
     * Поле за филтриране от фийдовете
     */
    public $feedFilterField = 'categories';
    
    
    /**
     * Описание на модела
     */
    public function description()
    {
        $this->FLD('title', 'varchar(190)', 'caption=Заглавие, mandatory');
        $this->FLD('author', 'varchar(40)', 'caption=Автор, mandatory, notNull');
        $this->FLD('publishedOn', 'datetime', 'caption=Публикуване');
        $this->FLD('categories', 'keylist(mvc=blogm_Categories,select=title)', 'caption=Категории,mandatory');
        $this->FLD('body', 'richtext(bucket=' . self::FILE_BUCKET . ')', 'caption=Съдържание,mandatory');
        $this->FLD('state', 'enum(draft=Чернова,pending=Заявка,waiting=Чакащ,active=Активен,rejected=Оттеглен)', 'caption=Състояние,input=none');
        $this->FLD(
            'commentsMode',
            'enum(enabled=Разрешени,confirmation=С потвърждение,disabled=Забранени,stopped=Спрени)',
            'caption=Коментари,mandatory,maxRadio=' . (Mode::is('screenMode', 'narrow') ? 2 : 4)
        );
        $this->FLD('commentsCnt', 'int', 'caption=Коментари->Брой,value=0,notNul,input=none');
        $this->FLD('commentedOn', 'datetime(format=smartTime)', 'caption=Коментари->Последен,input=none');
        
        $this->setDbUnique('title');
        $this->setDbIndex('state,publishedOn');
    }
    
    
    /**
     * Обработка на вербалното представяне на статиите
     */
    protected function on_AfterRecToVerbal($mvc, &$row, $rec, $fields = array())
    {
        $rec->body = trim($rec->body);
        
        if (isset($fields['-browse'])) {

            $minLen = blogm_Setup::get('ARTICLE_ANNOTATION_MIN_LENGTH');
            $maxLen = blogm_Setup::get('ARTICLE_ANNOTATION_MAX_LENGTH');
            $row->annotation = ($rec->seoDescription ? $rec->seoDescription : cms_Content::getSeoDescription($rec->body, $minLen, $maxLen)) . ' ' .
                ht::createLink('...', self::getUrl($rec), null, array('title' => tr('Виж цялата статия')));
            
            $thumb = $rec->seoThumb;
            if (!$thumb) {
                $thumb = cms_Content::getSeoThumb($rec->body);
            }
            if ($thumb) {
                if (Mode::is('screenMode', 'narrow')) {
                    $size = 180;
                } else {
                    $size = 240;
                }
                $img = new thumb_Img(array($thumb, $size, $size, 'fileman'));
                $imageURL = $img->getUrl();
                $row->thumb = ht::createLink(ht::createElement('img', array('src' => $imageURL, 'alt' => $row->seoTitle, 'class' => 'blogmBrowseImg')), self::getUrl($rec));
            }
        }
     
        if ($q = Request::get('q', 'varchar')) {
            $row->body = plg_Search::highlight($row->body, $q, 'searchContent');
        }
        
        if (isset($fields['-browse']) || isset($fields['-article'])) {
            if ($row->commentsCnt == 1) {
                $row->commentsCnt .= '&nbsp;' . tr('коментар');
            } else {
                $row->commentsCnt .= '&nbsp;' . tr('коментара');
            }
        }

        if($rec->commentsMode == 'disabled'){
            unset($row->commentsCnt);
        }
        if (!$rec->publishedOn) {
            $rec->publishedOn = $rec->createdOn;
        }
        
        $row->publishedOn = dt::mysql2verbal($rec->publishedOn, 'smartTime');
        if (isset($fields['-browse']) || isset($fields['-article'])) {
            // Отделни формати на датата за шаблоните на темите
            $row->publishedOnFull = dt::mysql2verbal($rec->publishedOn, 'd.m.Y H:i');
            $row->publishedOnIso = dt::mysql2verbal($rec->publishedOn, 'Y-m-d') . 'T' . dt::mysql2verbal($rec->publishedOn, 'H:i:s');
            $row->publishedOnShort = dt::mysql2verbal($rec->publishedOn, 'd.m.y') . tr('г|*');
        }
        if ($rec->state == 'waiting' && !isset($fields['-article']) && !isset($fields['-browse'])) {
            // Без smartTime, чийто вграден цвят надделява над синия
            $publishedOn = dt::mysql2verbal($rec->publishedOn, 'd.m.Y H:i');
            $row->publishedOn = ht::createHint("<span class='blueText'>{$publishedOn}</span>", 'Ще бъде публикувана по разписание на тази дата', 'notice', false);
        }

        if (isset($fields['-single'])) {
            $row->commentsInfo = $mvc->getCommentsInfo($rec, $row);
        }
        
        // Категориите водят към списъка със статии, филтриран по тях
        if ((isset($fields['-list']) || isset($fields['-single'])) && !Mode::isReadOnly() && $mvc->haveRightFor('list')) {
            $catLinks = array();
            foreach (keylist::toArray($rec->categories) as $catId) {
                $catLinks[] = ht::createLink(blogm_Categories::getTitleById($catId), array($mvc, 'list', 'category' => $catId));
            }
            $row->categories = implode(', ', $catLinks);
        }

        if (isset($fields['-list'])) {
            if ($mvc->haveRightFor('article', $rec)) {
                $url = self::getUrl($rec);
                $url['cMenuId'] = static::getDefaultMenuId($rec);

                core_RowToolbar::createIfNotExists($row->_rowTools);
                $row->_rowTools->addLink('Преглед', $url, 'alwaysShow,ef_icon=img/16/monitor.png,title=Преглед във външната част');
            }
        }

        // Новините не показват автор само във външната част
        if ((isset($fields['-article']) || isset($fields['-browse'])) && blogm_Setup::get('TYPE') == 'news') {
            unset($row->author);
        }

        // Авторът води към всичките му статии
        if ((isset($fields['-article']) || isset($fields['-browse'])) && !empty($row->author) && !Mode::isReadOnly()) {
            $row->author = ht::createLink($row->author, self::getAuthorUrl($rec->author, $mvc->getDefaultMenuId($rec)));
        }

        // Ако се рендира статия във външната част
        if (isset($fields['-article'])) {
            $categories = keylist::toArray($rec->categories);
            $Category = cls::get('blogm_Categories');

            $cMenuId = Request::get('cMenuId', 'int');
            if(empty($cMenuId)){
                $cMenuId = static::getDefaultMenuId($rec);
            }

            $maxPath = blogm_Setup::get('ARTICLE_NAVIGATION_MAX_PATH');
            if($maxPath){
                // Показва се и навигацията във всичките категории дето е включена
                $navigationArr = $Category->getNestedTree($categories);
                $pathArr = $mvc->flattenNavPaths($navigationArr, $cMenuId);

                $leftPath = array();
                $count = 0;
                foreach ($pathArr as $element) {
                    $element .= " » " . "<span>" . strip_tags($row->title) . "</span>";

                    $leftPath[] = $element;
                    $count++;
                    if ($count >= $maxPath) {
                        break;
                    }
                }

                $row->articleNavBar = '';
                foreach ($leftPath as $path) {
                    $row->articleNavBar .= "<div class='pathRow'>{$path}</div>";
                }
            }
        }
    }


    /**
     * Вербализира пътя към навигацията
     *
     * @param array $navigation
     * @param int $menuId
     * @param array $prefix
     *
     * @return array $result
     */
    private function flattenNavPaths($navigation, $menuId, $prefix = array())
    {
        $result = array();

        foreach ($navigation as $id => $children) {
            $url = ht::createLink(blogm_Categories::getTitleById($id),  array('blogm_Articles', 'browse', 'cMenuId' => $menuId, 'category' => $id));
            $newPath = array_merge($prefix, [$url]);

            if (empty($children)) {
                // Стигнахме листо – запазваме целия път
                $result[] = implode(' » ', $newPath);
            } else {
                // Продължаваме надолу
                $childPaths = $this->flattenNavPaths($children, $menuId, $newPath);
                $result = array_merge($result, $childPaths);
            }
        }

        return $result;
    }


    /**
     * Активна статия с бъдеща дата на публикуване става чакаща
     */
    protected static function on_BeforeSave($mvc, &$id, $rec, $fields = null)
    {
        if ($fields) {
            
            return;
        }
        
        // При промяна на активна статия състоянието не идва от формата
        $oldState = !empty($rec->id) ? $mvc->fetchField($rec->id, 'state', false) : null;
        $state = $rec->state ?? $oldState;
        if (!in_array($state, array('active', 'waiting'))) {
            
            return;
        }
        
        // При активиране от нишката записът идва без датата на публикуване
        if (!property_exists($rec, 'publishedOn') && !empty($rec->id)) {
            $rec->publishedOn = $mvc->fetchField($rec->id, 'publishedOn', false);
        }
        
        // Статия с бъдеща дата чака публикуването си
        if (empty($rec->publishedOn)) {
            $rec->publishedOn = dt::now();
        }
        $rec->state = ($rec->publishedOn > dt::now()) ? 'waiting' : 'active';
        
        if ($rec->state == 'waiting' && $oldState != 'waiting') {
            core_Statuses::newStatus('|Статията ще бъде публикувана след|*' . ' ' . dt::mysql2verbal($rec->publishedOn), 'warning');
        }
    }
    
    
    /**
     * Брой и последен коментар, с режима на коментиране отстрани
     */
    private function getCommentsInfo($rec, $row)
    {
        $mode = $this->getVerbal($rec, 'commentsMode');
        if (($rec->commentsMode ?? null) == 'disabled') {
            
            return $mode;
        }
        
        $cnt = (int) ($rec->commentsCnt ?? 0);
        if ($cnt > 0) {
            $info = "<b>{$cnt}</b> " . tr(($cnt == 1) ? 'коментар' : 'коментара');
            if (!empty($rec->commentedOn)) {
                $info .= ', ' . tr('последен') . ' ' . $row->commentedOn;
            }
        } else {
            $info = tr('Няма коментари');
        }
        
        return $info . " <span class='quiet small'>(" . mb_strtolower($mode) . ')</span>';
    }
    
    
    /**
     * Търсенето намира статията и по неоттеглените ѝ коментари
     */
    protected static function on_AfterGetSearchKeywords($mvc, &$res, $rec)
    {
        if (empty($rec->id)) {
            
            return;
        }
        
        $cQuery = blogm_Comments::getQuery();
        $cQuery->where("#articleId = {$rec->id} AND #state != 'rejected'");
        $cQuery->show('name,comment');
        while ($cRec = $cQuery->fetch()) {
            $res .= ' ' . plg_Search::normalizeText($cRec->name . ' ' . $cRec->comment);
        }
    }
    
    
    /**
     * След обновяването на коментарите, обновяваме информацията в статията
     */
    protected static function on_AfterUpdateDetail(core_Master $mvc, $id, core_Manager $detailMvc)
    {
        if ($detailMvc->className == 'blogm_Comments') {
            $queryC = $detailMvc->getQuery();
            $queryC->where("#articleId = {$id} AND #state = 'active'");
            $rec = $mvc->fetch($id);
            if (is_object($rec)) {
                $rec->commentsCnt = $queryC->count();
                
                // Датата е на последния видим коментар, за да се връща назад при оттегляне
                $queryC->XPR('lastCommentOn', 'datetime', 'MAX(#createdOn)');
                $queryC->show('lastCommentOn');
                $lastRec = $queryC->fetch();
                $rec->commentedOn = is_object($lastRec) ? $lastRec->lastCommentOn : null;
                
                $mvc->save($rec, 'commentsCnt,commentedOn,searchKeywords');
            }
        }
    }
    
    
    /**
     * Заглавието на списъка е по избраната категория
     */
    protected function on_AfterPrepareListTitle($mvc, $data)
    {
        // Проверява имали избрана категория
        $category = Request::get('category', 'int');
        
        // Проверяваме имали избрана категория
        if (isset($category)) {
            
            // Ако е избрана се взима заглавието на категорията, което отговаря на посоченото id
            if ($catRec = blogm_Categories::fetch($category)) {
                $title = blogm_Categories::getVerbal($catRec, 'title');
                
                // В заглавието на list  изгледа се поставя името на избраната категория
                $data->title = 'Статии от категория: ' . $title;
            }
        }
    }
    
    
    /**
     * Подготовка на формата за добавяне/редактиране на статия
     */
    protected static function on_AfterPrepareEditForm($mvc, $res, $data)
    {
        $form = $data->form;
        
        if (empty($form->rec->id)) {
            $form->setDefault('author', core_Users::getCurrent('nick'));
            $form->setDefault('commentsMode', 'confirmation');
        }
        
        // Предлагат се категориите от менюто на папката
        $menuRec = !empty($form->rec->folderId) ? cms_Content::fetch(doc_Folders::fetchCoverId($form->rec->folderId)) : null;
        $domainId = is_object($menuRec) ? $menuRec->domainId : cms_Domains::getCurrent('id', false);
        $menuId = is_object($menuRec) ? $menuRec->id : null;
        $form->setSuggestions('categories', blogm_Categories::getCategoriesByDomain($domainId, $menuId, null, true));
        
        // Ако сме в тесен режим
        if (Mode::is('screenMode', 'narrow')) {
            // Да има само 2 колони
            $data->form->setField('categories', array('maxColumns' => 2));
            $data->form->setField('commentsMode', array('columns' => 2));
        }
    }
    
    
    /**
     * Филтриране на статиите по ключови думи и категория
     */
    protected static function on_AfterPrepareListFilter($mvc, $data)
    {
        $data->listFilter->title = 'Търсене';
        $data->listFilter->view = 'horizontal';
        $data->listFilter->toolbar->addSbBtn('Филтрирай', 'default', 'id=filter', 'ef_icon = img/16/funnel.png');
        $data->listFilter->FNC('category', 'key(mvc=blogm_Categories,select=title,allowEmpty)', 'caption=Категория,placeholderType=all,silent,autoFilter');
        $data->listFilter->FNC('stateFilter', 'enum(,draft=Чернова,pending=Заявка,waiting=Чакащ,active=Активен)', 'caption=Състояние,placeholderType=all,silent,autoFilter');
        $data->listFilter->showFields = 'search,domainId,category,stateFilter';
        
        // Подреждаме статиите по датата им на публикуане в низходящ ред
        $data->query->XPR('pubTime', 'datetime', 'IF(#publishedOn,#publishedOn,#createdOn)');
        $data->query->orderBy('#pubTime', 'DESC');
        
        // При линк към категория домейнът по подразбиране е нейният
        $categoryId = Request::get('category', 'int');
        $catDomainId = !empty($categoryId) ? blogm_Categories::fetchField($categoryId, 'domainId') : null;
        $domainId = cms_Domains::inputListFilterField($data->listFilter, $catDomainId ?: null);
        if (!empty($domainId)) {
            $categories = blogm_Categories::getCategoriesByDomain($domainId);
        } else {
            $categories = blogm_Categories::makeArray4Select('title', '#saoLevel <= 1');
        }
        
        if (!countR($categories) && !blogm_Categories::count()) {
            redirect(array('blogm_Categories'), false, '|Моля въведете категории за статиите в блога');
        }
        $data->listFilter->setOptions('category', $categories);
        
        // Активиране на филтъра
        $recFilter = $data->listFilter->input(null, 'silent');
        $recFilter->domainId = $domainId;
        
        // Колонката за домейна е излишна, ако е избран във филтъра
        if (!empty($domainId)) {
            unset($data->listFields['domainId']);
        }
        if (($cat = $recFilter->category ?? null) > 0) {
            $data->query->where("#categories LIKE '%|{$cat}|%'");
        } elseif (countR($categories)) {
            $data->query->likeKeylist('categories', keylist::fromArray($categories));
        } else {
            $data->query->where('1=2');
        }
        if (!empty($recFilter->stateFilter)) {
            $data->query->where(array("#state = '[#1#]'", $recFilter->stateFilter));
        }
        
        // Ако метода е 'browse' показваме само активните статии
        if (($data->action ?? null) == 'browse') {
            
            // Показваме само статиите които са активни
            $data->query->where("#state = 'active'");
        }
    }

    
    /**
     * Показва домейна на менюто от папката на статията
     */
    protected static function on_AfterPrepareListRows($mvc, $data)
    {
        if (!isset($data->listFields['domainId']) || !countR($data->recs)) {
            
            return;
        }
        
        $folderIds = array_filter(arr::extractValuesFromArray($data->recs, 'folderId'));
        if (!countR($folderIds)) {
            
            return;
        }
        
        $domains = array();
        $cQuery = cms_Content::getQuery();
        $cQuery->in('folderId', $folderIds);
        $cQuery->show('folderId,domainId');
        while ($cRec = $cQuery->fetch()) {
            $domains[$cRec->folderId] = cms_Domains::getHyperlink($cRec->domainId, true);
        }
        
        foreach ($data->rows as $id => $row) {
            $folderId = $data->recs[$id]->folderId ?? null;
            $row->domainId = $domains[$folderId] ?? null;
        }
    }


    /**
     * Кое е дефолтното меню на статията
     *
     * @param mixed $id
     * @return int $menuId
     */
    public function getDefaultMenuId($id)
    {
        $rec = static::fetchRec($id);

        $categories = keylist::toArray($rec->categories);
        $firstCategoryId = key($categories);
        if (empty($firstCategoryId)) {

            return null;
        }

        return blogm_Categories::fetchField($firstCategoryId, 'menuId');
    }


    /**
     * Екшън за публично преглеждане и коментиране на статия
     */
    public function act_Article()
    {
        // Имаме ли въобще права за Article екшън?
        $this->requireRightFor('article');
        
        // Очакваме да има зададено "id" на статията
        $id = Request::get('id', 'int');

        if (!$id) {
            $id = Request::get('articleId', 'int');
        }
        
        if (!$id) {

            return $this->act_Browse();
        }

        // Извличане на записа на статията
        $rec = $this->fetch($id);
        if(!$rec){

            return $this->act_Browse();
        }

        $cMenuId = Request::get('cMenuId', 'int');
        if(empty($cMenuId)){
            $cMenuId = static::getDefaultMenuId($rec);
        }

        $categoryId = Request::get('category', 'int');

        // Създаваме празен $data обект
        $data = new stdClass();
        $data->query = $this->getQuery();
        $data->articleId = $id;
        $data->menuId = $cMenuId;
        $data->category = $categoryId;
        $data->menuRec = $data->menuId ? cms_Content::fetch($data->menuId) : null;

        // При невалидно меню от URL-а се ползва това на статията
        if (empty($data->menuRec)) {
            $data->menuId = $cMenuId = static::getDefaultMenuId($rec);
            $data->menuRec = $data->menuId ? cms_Content::fetch($data->menuId) : null;
            expect404($data->menuRec);
        }

        $showAll = blogm_Setup::get('SHOW_EXPANDED_CATEGORIES_IN_NAV') == 'yes';
        $data->categories = blogm_Categories::getCategoriesByDomain($data->menuRec->domainId, $data->menuId, $data->category, $showAll);
        $data->rec = $rec;

        cms_Content::setCurrent($cMenuId);

        // Определяме езика на статията от първата и категория
        $catArr = keylist::toArray($data->rec->categories);
        $firstCatId = key($catArr);
        
        $domainId = blogm_Categories::fetchField($firstCatId, 'domainId');
        if ($domainId) {
            cms_Domains::setPublicDomain($domainId);
        }
        
        // Трябва да имаме права за да видим точно тази статия
        $this->requireRightFor('article', $data->rec);
        
        // Подготвяме данните за единичния изглед
        $this->prepareArticle($data);
        $data->row->categories = blogm_Categories::getCategoryLinks($rec->categories, $data->menuId);

        // Обработка на формата за добавяне на коментари
        if ($cForm = ($data->commentForm ?? null)) {
            
            // Зареждаме REQUEST данните във формата за коментар
            $cRec = $cForm->input();
            
            // Мениджърът на блог-коментарите
            $Comments = cls::get('blogm_Comments');
            
            // Генерираме събитие в $Comments, след въвеждането на формата
            $Comments->invoke('AfterInputEditForm', array($cForm));
            
            // Дали имаме права за това действие към този запис?
            $Comments->requireRightFor('add', $cRec, null);
            
            // Ако формата е успешно изпратена - запис, лог, редирект
            if ($cForm->isSubmitted()) {
                vislog_History::add('Нов коментар в блога');
                
                // Записваме данните
                if ($id = $Comments->save($cRec)) {
                    
                    // Правим запис в лога
                    $Comments->logWrite('Добавяне', $id);
                    
                    // Редиректваме към предварително установения адрес
                    return new Redirect(self::getUrl($data->rec), '|Благодарим за вашия коментар|*!');
                }
                
                // Връщане на СПАМ съобщение
                return new Redirect(self::getUrl($data->rec), '|За съжаление не успяхме да запишем коментара ви|*!');
            }
        }
        
        $layout = getTplFromFile(cms_ProtoTheme::getCurrent()->getTemplate('blogm/tpl/Article.shtml'));
        
        // Подготвяме SEO данните
        $rec = clone($data->rec);
        cms_Content::prepareSeo($rec, array('seoTitle' => $rec->title, 'seoDescription' => $rec->body));

        // Каноничният адрес е нужен и на бутоните за споделяне в статията
        $url = toUrl(self::getUrl($data->rec, true), 'absolute');
        cms_Content::addCanonicalUrl($url, $layout, true);

        // Рендираме статията във вид за публично разглеждане
        $tpl = $this->renderArticle($data, $layout);
        
        // Рендираме SEO данните
        cms_Content::renderSeo($tpl, $rec);
        
        // Записваме, че потребителя е разглеждал тази статия
        $this->logRead('Разгледана статия', $id);
        
        if (core_Packs::fetch("#name = 'vislog'")) {
            vislog_History::add($data->row->title);
        }

        return $tpl;
    }
    
    
    /**
     * Задава menuId от категориите
     */
    public function setMenuIdByRec($rec, $externalPage = true)
    {
        if (is_object($rec) && isset($rec->categories)) {
            $catId = (int) trim($rec->categories, '|');
            $catRec = blogm_Categories::fetch($catId);

            if ($catRec) {
                $menuId = cms_Content::getDefaultMenuId($this, $catRec->domainId);
                cms_Content::setCurrent($menuId, $externalPage);
            }
        }
    }
    
    
    /**
     * Моделен метод за подготовка на данните за публично показване на една статия
     */
    public function prepareArticle_(&$data)
    {
        $data->rec = $this->fetch($data->articleId);
        $fields = $this->selectFields('');
        $fields['-article'] = true;
        $data->row = $this->recToVerbal($data->rec, $fields);
        
        blogm_Comments::prepareComments($data);
        
        $data->selectedCategories = keylist::toArray($data->rec->categories);
        $this->prepareNavigation($data);
        
        if ($this->haveRightFor('single', $data->rec)) {
            $data->row->singleLink = ht::createLink('', array($this, 'single', $data->rec->id, 'ret_url' => true), false, "ef_icon={$this->singleIcon},title=Разглеждане на статията");
        }
        
        if ($this->haveRightFor('list')) {
            $data->workshop = array('blogm_Articles', 'list');
        }
    }
    
    
    /**
     * Рендиране на статия за публичната част на блога
     */
    public function renderArticle_($data, $layout)
    {
        // Блокът на коментара се отделя, за да не получи полетата на статията (напр. createdOn)
        $layout->getBlock('COMMENT');

        // Поставяме данните от реда
        $layout->placeObject($data->row);
        
        $layout->append($this->getPrevNextLink($data), 'prevNextLinks');
        $layout = blogm_Comments::renderComments($data, $layout);
        
        // Рендираме тулбара за споделяне
        $sharing = social_Sharings::getButtons();
        $layout->replace($sharing, 'SHARE_TOOLBAR');
        
        $this->renderNavigation($data, $layout);
        
        return $layout;
    }
    
    
    /**
     * Връща линкове за предишен и/или следващ постинг от същите категории
     */
    private function getPrevNextLink($data)
    {
        $res = '';
        $rec = $data->rec;

        if ($rec->categories) {
            $query = self::getQuery();
            $query->XPR('calcDate', 'datetime', "COALESCE(#publishedOn, #createdOn)");
            $query->likeKeylist('categories', $rec->categories);
            $query->orderBy('#calcDate');
            $query->orderBy('#id');

            $flagSelected = false;
            $prev = $next = null;
            $now = dt::now();
            
            while ($r = $query->fetch("#state = 'active' AND #calcDate  <= '{$now}'")) {
                if ($r->id == $rec->id) {
                    $flagSelected = true;
                } elseif (strlen($r->body)) {
                    if (!$flagSelected) {
                        $prev = $r;
                    }
                    if ($flagSelected && !$next) {
                        $next = $r;
                    }
                }
            }
            
            // Линкове за следваща/предишна статия
            $prevLink = $nextLink = '';
            if ($prev) {
                $prevUrl = self::getUrl($prev);
                $prevUrl['cMenuId'] = $data->menuId;
                $prevLink = ht::createLink('«&nbsp;' . $prev->title, $prevUrl);
            }
            if ($next) {
                $nextUrl = self::getUrl($next);
                $nextUrl['cMenuId'] = $data->menuId;
                $nextLink = ht::createLink($next->title . '&nbsp;»', $nextUrl);
            }
            
            if ($prevLink || $nextLink) {
                $res = "<div class='prevNextNav'><div style='float:left;margin-right:5px;'>{$prevLink}</div><div style='float:right;margin-left:5px;'>{$nextLink}</div></div>";
            }
        }
        
        return $res;
    }
    
    
    /**
     * Добавяме бутон за преглед на статията в публичната част на сайта
     */
    protected function on_AfterPrepareSingleToolbar($mvc, $data)
    {
        if ($mvc->haveRightFor('article', $data->rec)) {
            $data->toolbar->addBtn('Преглед', array($this, 'Article', $data->rec->id), 'order=19.9', 'ef_icon=img/16/monitor.png,title=Преглед във външната част');
        }
    }
    
    
    /**
     * Подготвя таба с посещенията на статията от сайта, групирани по IP и потребител
     */
    public function prepareVisits($data)
    {
        $masterRec = $data->masterData->rec;
        if (Mode::isReadOnly() || Mode::is('renderForLlm') || !$this->haveRightFor('viewvisits', $masterRec)) {
            
            return;
        }
        
        // Табът е до тези на историята, които се показват само за избрания документ
        if (Request::get('Cid', 'int') != $masterRec->containerId) {
            
            return;
        }
        
        $query = log_Data::getQuery();
        $query->where(array("#classCrc = '[#1#]' AND #objectId = '[#2#]' AND #type = 'read'", log_Classes::getClassCrc($this->className), $masterRec->id));
        $query->where(array("#actionCrc = '[#1#]'", log_Actions::getActionCrc('Разгледана статия')));
        $query->useIndex('object_id_class_crc');

        // Без посещения табът не се показва
        $existQuery = clone $query;
        $existQuery->show('id');
        $existQuery->limit(1);
        if (!$existQuery->fetch()) {

            return;
        }

        $data->TabCaption = 'Посещения';
        $data->Order = 1000;
        if (empty($data->isCurrent)) {

            return;
        }

        $query->XPR('cnt', 'int', 'COUNT(#id)');
        $query->XPR('lastTime', 'int', 'MAX(#time)');
        $query->groupBy('ipId,userId');
        $query->show('ipId,userId,cnt,lastTime');
        $query->orderBy('lastTime', 'DESC');
        
        $data->pager = cls::get('core_Pager', array('itemsPerPage' => 10, 'pageVar' => 'P_blogm_Visits'));
        $data->pager->setLimit($query);
        
        $data->rows = array();
        while ($rec = $query->fetch()) {
            $lastOn = dt::timestamp2Mysql($rec->lastTime);
            $ip = log_Ips::fetchField($rec->ipId, 'ip');
            $data->rows[] = (object) array(
                'ip' => type_Ip::decorateIp($ip, $lastOn, true),
                'userId' => ($rec->userId > 0) ? crm_Profiles::createLink($rec->userId) : '',
                'cnt' => $rec->cnt,
                'lastOn' => dt::mysql2verbal($lastOn, 'smartTime'),
            );
        }
    }
    
    
    /**
     * Рендира таба с посещенията със същия вид като историята
     */
    public function renderVisits($data)
    {
        if (empty($data->rows)) {
            
            return;
        }
        
        $tpl = doclog_Documents::getLogDetailTpl();
        $tpl->append(cls::get('core_TableView')->get($data->rows, 'lastOn=Последно, userId=Потребител, ip=IP, cnt=Посещения'), 'content');
        $tpl->append($data->pager->getHtml());
        
        return $tpl;
    }
    
    
    /**
     * Показва списък със статии и навигация по категории
     */
    public function act_Browse()
    {
        // Създаваме празен $data обект
        $data = new stdClass();
        $data->categoryId = Request::get('category', 'int');
        $data->menuId = Request::get('cMenuId', 'int');

        if(empty($data->menuId)){
            if(isset($data->categoryId)){
                $data->menuId = blogm_Categories::fetchField($data->categoryId, 'menuId');
            } else {
                $data->menuId = cms_Content::getDefaultMenuId($this);
            }
        }

        $data->menuRec = $data->menuId ? cms_Content::fetch($data->menuId) : null;
        expect404($data->menuRec);
        cms_Domains::setPublicDomain($data->menuRec->domainId);
        cms_Content::setCurrent($data->menuId);

        // Създаваме заявка към модела
        $data->query = $this->getQuery();
        $data->category = Request::get('category', 'int');

        $showAll = blogm_Setup::get('SHOW_EXPANDED_CATEGORIES_IN_NAV') == 'yes';
        $data->categories = blogm_Categories::getCategoriesByDomain($data->menuRec->domainId, $data->menuId, $data->categoryId, $showAll);

        // Статиите се филтрират по всички категории на менюто, като архива, независимо от разгъването на навигацията
        $data->contentCategories = blogm_Categories::getCategoriesByDomain($data->menuRec->domainId, $data->menuId, null, true);
        $data->query->likeKeylist('categories', keylist::fromArray($data->contentCategories));
        $data->q = Request::get('q', 'varchar');

        // Новините скриват автора, затова не се филтрират по него
        if (blogm_Setup::get('TYPE') != 'news') {
            $data->author = Request::get('author', 'varchar');
        }

        // Архив
        $data->archive = Request::get('archive', 'varchar');

        if (!empty($data->archive)) {
            // Без месец е архивът за цялата година
            list($data->archiveY, $data->archiveM) = explode('|', $data->archive) + array('', '');
            expect(is_numeric($data->archiveY) && ($data->archiveM === '' || is_numeric($data->archiveM)));
            if ($data->archiveM !== '') {
                $data->archiveM = str_pad($data->archiveM, 2, '0', STR_PAD_LEFT);
            }
        }

        // Подготвяме данните необходими за списъка със стаии
        $this->prepareBrowse($data);

        // Подготвяме seo параметрите
        $rec = new stdClass();
        cms_Content::prepareSeo($rec, array('seoTitle' => $data->title));

        // Рендираме списъка
        $tpl = $this->renderBrowse($data);
        
        // Задаваме SEO параметрите
        cms_Content::renderSeo($tpl, $rec);
        
        if (core_Packs::fetch("#name = 'vislog'")) {
            vislog_History::add($data->title ? str_replace('&nbsp;', ' ', strip_tags($data->title)) : tr('БЛОГ'));
        }
        
        // Записваме, че потребителя е разглеждал този списък
        $this->logRead('Листване');

        return $tpl;
    }
    
    
    /**
     * Подготвяме данните за показването на списъка с блог-статии
     */
    public function prepareBrowse($data)
    {
        $blogType = (blogm_Setup::get('TYPE') == 'blog');
        if (!empty($data->category)) {
            // Избраната категория показва и статиите от подкатегориите си
            $catIds = array($data->category => $data->category) + cls::get('blogm_Categories')->getDescendantsArr($data->category, true);
            $data->query->likeKeylist('categories', keylist::fromArray($catIds));
            $data->selectedCategories[$data->category] = true;
        } else {

            // Добавка, ако няма избрана категория, резултатите да се филтрират само по категориите, които са от текущия език
            $contentCategories = $data->contentCategories ?? $data->categories ?? array();
            if (countR($contentCategories)) {
                $data->query->likeKeylist('categories', keylist::fromArray($contentCategories));
            } else {
                $data->query->where("1=2");
            }
        }
        
        $data->query->XPR('pubTime', 'datetime', 'IF(#publishedOn,#publishedOn,#createdOn)');
        $data->query->orderBy('#pubTime', 'DESC');
        
        // Архивът се групира по дата на публикуване, затова и филтърът е по нея
        if (!empty($data->archive)) {
            $period = ($data->archiveM === '') ? $data->archiveY : "{$data->archiveY}-{$data->archiveM}";
            $data->query->where("#pubTime LIKE '{$period}-%'");
        }
        
        if (!empty($data->author)) {
            $data->query->where(array("#author = '[#1#]'", $data->author));
        }

        // Показваме само публикуваните статии
        $data->query->where("#state = 'active'");
        
        $fields = $this->selectFields('');
        $fields['-browse'] = true;
        
        $conf = core_Packs::getConfig('blogm');
        $data->pager = cls::get('core_Pager', array('itemsPerPage' => $conf->BLOGM_ARTICLES_PER_PAGE));
        $data->pager->setLimit($data->query);

        $data->recs = $data->rows = array();
        while ($rec = $data->query->fetch()) {
            $data->recs[$rec->id] = $rec;

            $row = self::recToVerbal($rec, $fields);
            $url = self::getUrl($rec);

            $url['q'] = $data->q;
            $url['cMenuId'] = $data->menuId;
            $row->title = ht::createLink($row->title, $url);
            $row->categories = blogm_Categories::getCategoryLinks($rec->categories, $data->menuId);

            $txt = explode("\n", $rec->body, 2);
            
            if (countR($txt) > 1) {
                $rec->body = trim($txt[0]);
                $rec->body .= ' [link=' . toUrl(self::getUrl($rec), 'absolute') . '][' . tr('още') . '][/link]';
            }
            
            $row->body = $this->getVerbal($rec, 'body');
            if($rec->commentsMode != 'disabled'){
                $row->commentsCnt = $this->getVerbal($rec, 'commentsCnt');
            }

            $data->rows[$rec->id] = $row;
        }
        
        if ($this->haveRightFor('list')) {
            $data->workshop = array('blogm_Articles', 'list');
        }
        
        // Определяне на титлата
        // Ако е посочено заглавие по-което се търси
        $showRoot = blogm_Setup::get('SHOW_ALL_ARTICLE_CAPTION');
        $data->descr = '';
        $data->emptyMessage = '';
        $data->title = null;
        if (!empty($data->q)) {
            $domainId = cms_Domains::getPublicDomain('id');
            $clsId = core_Classes::getId('blogm_Articles');
            
            $cRec = cms_Content::fetch("#domainId = {$domainId} AND #source = {$clsId}");
            
            $data->descr = cms_Content::renderSearchResults($cRec->id, $data->q);
            vislog_History::add("Търсене в блога: {$data->q}");
            
            $data->title = null;
            $data->rows = array();
        } elseif (!empty($data->archive)) {
            if ($data->archiveM === '') {
                $period = $data->archiveY;
                $label = 'Архив за година';
                $emptyMessage = $blogType ? 'Няма статии за тази година' : 'Няма новини за тази година';
            } else {
                $period = dt::getMonth($data->archiveM, Mode::is('screenMode', 'narrow') ? 'M' : 'F') . ' ' . $data->archiveY;
                $label = 'Архив за месец';
                $emptyMessage = $blogType ? 'Няма статии за този месец' : 'Няма новини за този месец';
            }
            $data->title = "<span class='blogm-browse-label'>" . tr($label) . "</span> <span class='blogm-browse-period'>{$period}</span>";
            if (!countR($data->rows)) {
                $data->emptyMessage = tr($emptyMessage);
            }
        } elseif (!empty($data->author)) {
            $author = core_Type::getByName('varchar')->toVerbal($data->author);
            $data->title = "<span class='blogm-browse-label'>" . tr('Статии от') . "</span> <span class='blogm-browse-author'>{$author}</span>";
            if (!countR($data->rows)) {
                $data->emptyMessage = tr('Няма статии от този автор');
            }
        } elseif (isset($data->category)) {
            $catRec = blogm_Categories::fetch($data->category);
            if (!$catRec) {
                error('404 Липсваща категория', array("Липсва категория:  {$data->category}"));
            }

            if($showRoot == 'yes'){
                $str = $blogType ? 'Статии в' : 'Новини в';
                $data->title = tr($str) .  ' "<b>' . blogm_Categories::getVerbal($catRec, 'title') . '</b>"';
            }

            $data->descr = blogm_Categories::getVerbal($catRec, 'description');
            if (!countR($data->rows)) {
                $str = (blogm_Setup::get('TYPE') == 'blog') ? 'Няма статии в тази категория' : 'Няма новини в тази категория';
                $data->emptyMessage = tr($str);
            }
        } else {
            if($showRoot == 'yes'){
                $data->title = tr(blogm_Setup::get('ALL_ARTICLES_IN_PAGE_TITLE'));
            }
            if (!countR($data->rows)) {
                $str = $blogType ? 'Няма статии в този блог' : 'Няма новини в този блог';
                $data->emptyMessage = tr($str);
            }
        }

        // Подготвяме данните за навигацията
        $this->prepareNavigation($data);
    }
    
    
    /**
     * Рендира списъка със статии за външната част
     */
    public function renderBrowse_($data)
    {
        $layout = getTplFromFile(cms_ProtoTheme::getCurrent()->getTemplate('blogm/tpl/Browse.shtml'));

        // Показва се и навигацията във всичките категории дето е включена
        $navigationArr = cls::get('blogm_Categories')->getNestedTree($data->categoryId);
        if(countR($navigationArr)){
            $pathArr = $this->flattenNavPaths($navigationArr, $data->menuId);
            if (!empty($data->title)) {
                $pathArr[0] .= " » <span>" . strip_tags($data->title) . "</span>";
            }
            $layout->replace($pathArr[key($pathArr)], 'navigationBar');
        }

        if (countR($data->rows)) {
            foreach ($data->rows as $row) {
                $rowTpl = $layout->getBlock('ROW');
                $rowTpl->placeObject($row);
                $rowTpl->append2master();
            }
        } else {
            $layout->removeBlock('ROW');
        }

        $layout->replace($data->title, 'BROWSE_HEADER');
        // Подменените в частни пакети шаблони може да нямат SEARCH_DESCR, EMPTY_MESSAGE и PAGER
        if ($data->descr instanceof core_ET || trim((string) $data->descr) !== '') {
            $descrPlace = (!empty($data->q) && $layout->isPlaceholderExists('SEARCH_DESCR')) ? 'SEARCH_DESCR' : 'BROWSE_DESCR';
            $layout->replace($data->descr, $descrPlace);
        }
        if (!empty($data->emptyMessage)) {
            if ($layout->isPlaceholderExists('EMPTY_MESSAGE')) {
                $layout->replace($data->emptyMessage, 'EMPTY_MESSAGE');
            } else {
                $layout->append("<p><b style='color:#666;'>" . $data->emptyMessage . '</b></p>', 'BROWSE_DESCR');
            }
        }
        if ($data->pager->getPagesCount() > 1) {
            list($olderLabel, $newerLabel) = cms_ProtoTheme::getCurrent()->getBlogPagerLabels();
            $pager = $data->pager->getPrevNext($olderLabel, $newerLabel);
            if ($layout->isPlaceholderExists('PAGER')) {
                $layout->replace($pager, 'PAGER');
            } else {
                $layout->append($pager);
            }
        }
        
        $this->renderNavigation($data, $layout);
        
        return $layout;
    }
    
    
    /**
     * Подготвяме навигационното меню
     */
    public function prepareNavigation_(&$data)
    {
        $this->prepareSearch($data);

        $this->prepareArchive($data);
        blogm_Links::prepareLinks($data);
    }
    
    
    /**
     * Рендира навигацията в местата от лейаута на страницата и задава самия лейаут
     */
    public function renderNavigation_($data, $tpl)
    {
        $tpl->append($this->renderSearch($data), 'SEARCH_FORM');
        if (cms_Domains::getNavigationPosition() != 'dropdown') {
            $tpl->append(blogm_Categories::renderCategories($data), 'CATEGORIES');
        }
        
        if ($data->workshop ?? null) {
            $data->workshop['ret_url'] = true;
            $tpl->append(ht::createBtn('Работилница', $data->workshop, null, null, 'ef_icon=img/16/application_edit.png'), 'WORKSHOP');
        }
        
        $tpl->replace($this->renderArchive($data), 'ARCHIVE');
        $tpl->replace(blogm_Links::renderLinks($data), 'LINKS');
        $tpl->push('blogm/tpl/styles.css', 'CSS');
        
        jquery_Jquery::run($tpl, 'toggleNarrowMenu();', true);
        
        $theme = cms_ProtoTheme::getCurrent();
        $theme->addAssets($tpl, 'blog');

        Mode::set('wrapper', 'cms_page_External');
        Mode::set('cmsLayout', $theme->getTemplate(Mode::is('screenMode', 'narrow') ? 'blogm/tpl/LayoutNarrow.shtml' : 'blogm/tpl/Layout.shtml'));
    }
    
    
    /**
     * Подготвяме формата за търсене
     */
    public function prepareSearch_(&$data)
    {
        $form = cls::get('core_Form', array('method' => 'GET'));
        $data->searchForm = $form;
    }
    
    
    /**
     * Рендираме формата за търсене
     */
    public function renderSearch_(&$data)
    {
        $data->searchForm->layout = new ET(tr(getFileContent('cms/tpl/SearchForm.shtml')));
        $data->searchForm->layout->replace(toUrl(array('blogm_Articles', 'Browse', 'cMenuId' => $data->menuId)), 'ACTION');
        $data->searchForm->layout->replace(sbf('img/16/find.png', ''), 'FIND_IMG');
        $data->searchForm->layout->replace(ht::escapeAttr($data->q ?? null), 'VALUE');
        $data->searchForm->setHidden('cMenuId', $data->menuId);

        return $data->searchForm->renderHtml();
    }
    
    
    /**
     * Подготвяме архива
     */
    public function prepareArchive_(&$data)
    {
        $data->archiveArr = array();
        $show = cms_Content::getSourceSetting($data->menuRec ?? null, 'archive', 'auto');
        if ($show == 'no') {
            
            return;
        }
        
        $query = $this->getQuery();
        $query->XPR('month', 'varchar', "CONCAT(YEAR(IF(#publishedOn,#publishedOn,#createdOn)), '|', MONTH(IF(#publishedOn,#publishedOn,#createdOn)))");
        $query->XPR('pubTime', 'datetime', 'IF(#publishedOn,#publishedOn,#createdOn)');
        $query->groupBy('month');
        $query->XPR('cnt', 'int', 'COUNT(#id)');
        $query->show('month,pubTime,cnt');
        $query->orderBy('#pubTime', 'DESC');
        $query->where("#state = 'active'");
        
        // Всички категории от менюто, вкл. подкатегориите
        $categories = blogm_Categories::getCategoriesByDomain($data->menuRec->domainId ?? null, $data->menuId ?? null, null, true);
        if (countR($categories)) {
            $query->likeKeylist('categories', keylist::fromArray($categories));
        } else {
            $query->where("1=2");
        }
        
        $total = 0;
        $data->archiveYears = array();
        while ($rec = $query->fetch()) {
            $data->archiveArr[] = $rec->month;
            $total += $rec->cnt;
            list($y, ) = explode('|', $rec->month);
            $data->archiveYears[$y] = ($data->archiveYears[$y] ?? 0) + $rec->cnt;
        }

        // Автоматично - само ако статиите не се събират на една страница и са от поне 2 години
        if ($show == 'auto') {
            $perPage = blogm_Setup::get('ARTICLES_PER_PAGE');
            if ($total <= $perPage || countR($data->archiveYears) < 2) {
                $data->archiveArr = array();
            }
        }
    }
    
    
    /**
     * Колко от последните години в архива се виждат, без да се разгъват по-старите
     */
    public $archiveRecentYears = 2;


    /**
     * Рендираме архива
     */
    public function renderArchive_(&$data)
    {
        if (countR($data->archiveArr)) {
            
            // При няколко години по месеци е само избраната или последната, другите са по един ред
            $years = $data->archiveYears ?? array();
            $openYear = !empty($data->archiveY) ? $data->archiveY : key($years);
            $byYears = countR($years) > 1;

            $parts = array();
            foreach ($data->archiveArr as $month) {
                list($y, $m) = explode('|', $month);

                if ($byYears && !isset($parts[$y])) {
                    $parts[$y] = new ET('');
                    $title = ht::createLink($y . ' (' . $years[$y] . ')', array('blogm_Articles', 'browse', 'cMenuId' => $data->menuId, 'archive' => $y));
                    $class = 'nav_item level2 blogm-archive-year' . ((($data->archive ?? null) === (string) $y) ? ' sel_page' : '');
                    $parts[$y]->append(ht::createElement('div', array('class' => $class), $title));
                }
                if ($byYears && $y != $openYear) {
                    continue;
                }

                $monthTitle = cms_ProtoTheme::getCurrent()->getArchiveMonthTitle($m, $y);
                $title = ht::createLink($monthTitle, array('blogm_Articles', 'browse', 'cMenuId' => $data->menuId, 'archive' => $month));
                $class = 'nav_item ' . ($byYears ? 'level3' : 'level2') . ((($data->archive ?? null) == $month) ? ' sel_page' : '');
                $parts[$y] = $parts[$y] ?? new ET('');
                $parts[$y]->append(ht::createElement('div', array('class' => $class), $title));
            }

            // Само последните години са видими, по-старите се разгъват при нужда
            $tpl = new ET('');
            $recent = array_slice($parts, 0, $this->archiveRecentYears, true);
            foreach ($recent as $part) {
                $tpl->append($part);
            }
            $older = array_diff_key($parts, $recent);
            if (countR($older)) {
                $olderTpl = new ET("<details class='blogm-archive-older'[#open#]><summary class='nav_item level2'>[#title#]</summary>[#items#]</details>");
                $olderTpl->replace(tr('По-стари години'), 'title');
                if (isset($older[$openYear]) && !empty($data->archiveY)) {
                    $olderTpl->replace(' open', 'open');
                }
                foreach ($older as $part) {
                    $olderTpl->append($part, 'items');
                }
                $tpl->append($olderTpl);
            }

            return $tpl;
        }
    }
    
    
    /**
     * Какви роли са необходими за посоченото действие?
     */
    public static function on_AfterGetRequiredRoles($mvc, &$roles, $act, $rec = null, $user = null)
    {
        if ($act == 'article' && isset($rec)) {
            if ($rec->state != 'active') {
                // Само тези, които могат да създават и редактират статии, могат да виждат статиите, които не са активни (публични)
                $roles = $mvc->getRequiredRoles('write', $rec);
            }
        }
    }
    
    
    /**
     * Статиите се създават само в папка на меню с източник блога
     */
    public static function canAddToFolder($folderId)
    {
        $Cover = doc_Folders::getCover($folderId);
        if (!$Cover->isInstanceOf('cms_Content')) {
            
            return false;
        }
        
        return $Cover->rec('source') == core_Classes::getId(get_called_class());
    }
    
    
    /**
     * Данни за показване на статията в нишката (doc_DocumentIntf)
     */
    public function getDocumentRow_($id)
    {
        $rec = $this->fetch($id);
        
        $row = new stdClass();
        $row->title = $this->getVerbal($rec, 'title');
        $row->subTitle = $this->getVerbal($rec, 'categories');
        $row->authorId = $rec->createdBy;
        $row->author = $this->getVerbal($rec, 'createdBy');
        $row->state = $rec->state;
        $row->recTitle = $rec->title;
        
        return $row;
    }
    
    
    /**
     * Имплементиране на интерфейсния метод getItems от cms_FeedsSourceIntf
     *
     * @param int    $itemsCnt
     * @param int    $domainId
     * @param string $like
     *
     * @return array
     */
    public function getItems($itemsCnt, $domainId, $like = null)
    {
        // Заявка за работа с модела
        $query = $this->getQuery();
        
        // Филтрираме, подреждаме и ограничаваме броя на резултатите
        $categories = blogm_Categories::getCategoriesByDomain($domainId);
        $query->likeKeylist('categories', keylist::fromArray($categories));
        
        if ($like) {
            $fldType = $this->getFieldType($this->feedFilterField);
            if ($fldType instanceof type_Keylist) {
                $query->likeKeylist($this->feedFilterField, $like);
            } else {
                $query->where("{$this->feedFilterField} = '{$like}'");
            }
        }
        
        $query->where("#state = 'active'");
        $query->XPR('pubTime', 'datetime', 'IF(#publishedOn,#publishedOn,#createdOn)');
        $query->orderBy('#pubTime', 'DESC');
        $query->limit($itemsCnt);
        
        $items = array();
        
        if ($query->count()) {
            $richText = cls::get('type_Richtext');
            while ($rec = $query->fetch()) {
                
                // Извличаме необходимите ни данни
                $item = new stdClass();
                $item->title = $rec->title;
                $item->link = toUrl(self::getUrl($rec), 'absolute');
                $item->date = $rec->pubTime;
                
                // Извличаме описанието на статията, като съкръщаваме тялото и
                $desc = explode("\n", $rec->body);
                if (countR($desc) > 1) {
                    $rec->body = ht::extractText($richText->toHtml($desc[0]));
                    $rec->body .= '[...]';
                }
                
                $item->description = $rec->body;
                
                // Натрупваме информацията за статиите
                $items[] = $item;
            }
        }
        
        return $items;
    }
    
    
    /**********************************************************************************************************
     *
     * Интерфейс cms_SourceIntf
     *
     **********************************************************************************************************/
    
    /**
     * Връща URL към себе си (блога)
     */
    public function getUrlByMenuId($cMenuId)
    {
        return array('blogm_Articles', 'Browse', 'cMenuId' => $cMenuId);
    }
    
    
    /**
     * Връща елементите за футър менюто
     *
     * @param stdClass $menuRec
     * @return array
     */
    public function getFooterMenuItems($menuRec)
    {
        $items = array();
        $query = blogm_Categories::getQuery();
        $query->where("#domainId = {$menuRec->domainId}");
        $query->where("#menuId = {$menuRec->id} OR LOCATE('|{$menuRec->id}|', #sharedMenus)");
        $query->where('#saoLevel <= 1');
        $query->orderBy('#saoLevel', 'ASC');
        $query->orderBy('#saoOrder', 'ASC');
        $query->orderBy('#id', 'ASC');

        while ($rec = $query->fetch()) {
            $items[] = (object) array('id' => $rec->id,
                                      'parentId' => 0,
                                      'title' => blogm_Categories::getVerbal($rec, 'title'),
                                      'url' => array('blogm_Articles', 'Browse', 'cMenuId' => $menuRec->id, 'category' => $rec->id),
            );
        }

        return $items;
    }
    
    
    /**
     * Добавя полетата за настройки на менюто, специфични за източника
     *
     * @param core_FieldSet $fieldset
     * @return void
     */
    public function addContentSettingsFields($fieldset)
    {
        $fieldset->FLD('archive', 'enum(auto=Автоматично,yes=Винаги,no=Никога)', 'caption=Настройки на блога->Архив,value=auto');
    }


    /**
     * Връща URL към вътрешната част (работилницата), отговарящо на посочената точка в менюто
     */
    public function getWorkshopUrl($menuId)
    {
        $url = array('blogm_Articles', 'list');
        
        return $url;
    }
    
    
    /**
     * Връща URL към посочената статия
     */
    public static function getUrl($rec, $canonical = false)
    {
        $res = array('A', 'B', $rec->vid ? urlencode($rec->vid) : $rec->id, 'PU' => (haveRole('powerUser') && !$canonical) ? 1 : null);
        
        return $res;
    }
    
    
    /**
     * Връща URL към статиите на посочения автор във външната част
     *
     * @param string   $author
     * @param int|null $menuId
     *
     * @return array
     */
    public static function getAuthorUrl($author, $menuId = null)
    {
        return array('blogm_Articles', 'browse', 'author' => $author, 'cMenuId' => $menuId);
    }


    /**
     * Връща кратко URL към статия от блога
     */
    public static function getShortUrl($url)
    {
        $vid = urldecode($url['id'] ?? '');
        $act = strtolower($url['Act'] ?? '');
        
        if ($vid && $act == 'article') {
            $id = cms_VerbalId::fetchId($vid, 'blogm_Articles');
            
            if (!$id) {
                $id = self::fetchField(array("#vid = '[#1#]'", $vid), 'id');
            }
            
            if (!$id && is_numeric($vid)) {
                $id = $vid;
            }

            if ($id) {
                $url['Ctr'] = 'A';
                $url['Act'] = 'b';
                $url['id'] = $id;
            }
        }
        
        unset($url['PU']);
        
        return $url;
    }
    
    
    /**
     * Връща масив със заглавия и URL-та, които отговарят на търсенето
     */
    public static function getSearchResults($menuId, $q, $maxResults = 15)
    {
        $res = array();
        $cRec = cms_Content::fetch($menuId);
        
        $gQuery = blogm_Categories::getQuery();
        $groupsArr = array();
        while ($gRec = $gQuery->fetch("#domainId = {$cRec->domainId}")) {
            $groupsArr[$gRec->id] = $gRec;
        }
        
        $queryM = self::getQuery();
        $queryM->where("#state = 'active'");
        $queryM->likeKeylist('categories', keylist::fromArray($groupsArr));
        $queryM->limit($maxResults);
        $queryM->orderBy('modifiedOn=DESC');
        
        $query = clone($queryM);
        plg_Search::applySearch($q, $query, null, 5, 64);
        
        while ($r = $query->fetch()) {
            $title = $r->title;
            $url = self::getUrl($r);
            $url['q'] = $q;
            
            $res[toUrl($url)] = (object) array('title' => $title, 'url' => $url);
        }
        
        if (countR($res) < $maxResults) {
            $query = clone($queryM);
            plg_Search::applySearch($q, $query, null, 9);
            while ($r = $query->fetch()) {
                $title = $r->title;
                $url = self::getUrl($r);
                $url['q'] = $q;
                
                $res[toUrl($url)] = (object) array('title' => $title, 'url' => $url);
            }
        }
        
        if (countR($res) < $maxResults) {
            $query = clone($queryM);
            plg_Search::applySearch($q, $query, null, 3);
            while ($r = $query->fetch()) {
                $title = $r->title;
                $url = self::getUrl($r);
                $url['q'] = $q;
                
                $res[toUrl($url)] = (object) array('title' => $title, 'url' => $url);
            }
        }
        
        return $res;
    }
    
    
    /**
     * Добавя ключовите думи от обектите в менюто към масива
     */
    public static function getAllSearchKeywords($menuId)
    {
        $kArr = array();
        $text = '';
        $cRec = cms_Content::fetch($menuId);
        
        $gQuery = blogm_Categories::getQuery();
        $groupsArr = array();
        while ($gRec = $gQuery->fetch("#domainId = {$cRec->domainId}")) {
            $groupsArr[$gRec->id] = $gRec;
        }
        
        if (countR($groupsArr)) {
            $query = self::getQuery();
            $query->where("#state = 'active'");
            $query->likeKeylist('categories', keylist::fromArray($groupsArr));
            $query->show('searchKeywords');
            $rt = cls::get('type_RichText');

            while ($rec = $query->fetch()) {
                $text .= ' ' . $rec->searchKeywords;
            }
        }
        
        if ($text) {
            $text = strtolower(str::canonize($text, ' '));
            $wArr = explode(' ', $text);
            foreach ($wArr as $w) {
                if (strlen($w) > 3) {
                    $kArr[$w] = true;
                }
            }
        }
        
        return $kArr;
    }
    
    
    /**
     * Изчиства нотификацията за статията при отварянето ѝ
     *
     * @param blogm_Articles $mvc
     * @param core_ET        $tpl
     * @param object         $data
     */
    protected function on_AfterRenderSingleLayout($mvc, &$tpl, $data)
    {
        // Оттегляне на нотификацията
        $url = array($mvc, 'single', $data->rec->id);
        bgerp_Notifications::clear($url);
    }
    
    
    /**
     * Публикува чакащите статии, на които им е дошло времето
     */
    public function cron_PublicPending()
    {
        $now = dt::verbal2mysql();
        
        $query = self::getQuery();
        $query->where("#state = 'waiting' AND #publishedOn <= '{$now}'");
        
        while ($rec = $query->fetch()) {
            $rec->state = 'active';
            self::save($rec);
        }
    }
    
    
    /**
     * Връща категориите на блога и статиите в тях за llms.txt
     *
     * @param int $menuId
     *
     * @return array
     */
    public function getLlmsEntries($menuId)
    {
        $menuId = (int) $menuId;
        $cRec = cms_Content::fetch($menuId);
        $categories = blogm_Categories::getCategoriesByDomain($cRec->domainId ?? null, $menuId, null, true);
        $res = $used = array();

        foreach ($categories as $id => $title) {
            $query = self::getQuery();
            $query->where("#state = 'active'");
            $query->likeKeylist('categories', $id);
            $query->orderBy('publishedOn', 'DESC');

            $articles = array();
            while ($rec = $query->fetch()) {
                // Статия в няколко категории е само под първата
                $articleId = (int) ($rec->id ?? 0);
                if (!empty($used[$articleId])) {
                    continue;
                }
                $used[$articleId] = true;
                // getUrl() кодира vid-а, а toUrl() го кодира пак - тук е кодиран веднъж
                $loc = $this->getUrl($rec, true);
                $loc[2] = urldecode((string) ($loc[2] ?? ''));

                $articles[] = (object) array('title' => $rec->title ?? null, 'loc' => $loc, 'description' => $rec->seoDescription ?? null, 'richtext' => $rec->body ?? null, 'date' => $rec->publishedOn ?? $rec->createdOn ?? null, 'level' => 1,
                    'sourceClass' => __CLASS__, 'sourceId' => $rec->id ?? null, 'seoTitle' => $rec->seoTitle ?? null);
            }

            if (countR($articles)) {
                $res[] = (object) array('title' => $title, 'loc' => array('blogm_Articles', 'browse', 'cMenuId' => $menuId, 'category' => $id), 'level' => 0);
                $res = array_merge($res, $articles);
            }
        }

        return $res;
    }


    /**
     * Връща масив с обекти, съдържащи връзки към публичните страници на блога
     */
    public function getSitemapEntries($menuId)
    {
        $cRec = cms_Content::fetch($menuId);
        $categories = blogm_Categories::getCategoriesByDomain($cRec->domainId);
        $res = $used = array();
        
        foreach ($categories as $id => $title) {
            $query = self::getQuery();
            $query->where("#state = 'active' AND #categories LIKE '%|{$id}|%'");
            $lastMod = '';
            while ($rec = $query->fetch()) {
                // Коментарите са част от страницата на статията
                $recLastMod = max($rec->modifiedOn, (string) $rec->commentedOn);
                $lastMod = max($lastMod, $recLastMod);
                if (!empty($used[$rec->id])) {
                    continue;
                }
                $used[$rec->id] = true;
                $resObj = new stdClass();
                $resObj->loc = $this->getUrl($rec, true);
                $resObj->lastmod = date('c', dt::mysql2timestamp($recLastMod));
                $resObj->priority = 0.5;
                $res[] = $resObj;
            }
            
            if ($lastMod) {
                $resObj = new stdClass();
                $resObj->loc = array('blogm_Articles', 'browse', 'cMenuId' => $menuId, 'category' => $id);
                $resObj->lastmod = date('c', dt::mysql2timestamp($lastMod));
                $resObj->priority = 0.5;
                $res[] = $resObj;
            }
        }
        
        return $res;
    }
}
