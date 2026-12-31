<?php


/**
 * Unit тестове за формите
 *
 * @category  ef
 * @package   core
 *
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 */
class core_tests_Form extends unit_Class
{
    /**
     * Проверява групирането по първите две части на трикомпонентните кепшъни
     */
    public static function test_MiddleCaptionGrouping(core_Form $Form)
    {
        $fields = array(
            'first' => self::getField('first', 'Section->Shared group->Allow'),
            'different' => self::getField('different', 'Section->Other group->Choose'),
            'second' => self::getField('second', 'Section->Shared group->Alternative'),
            'otherSection' => self::getField('otherSection', 'Other section->Shared group->Allow'),
            'legacyFirst' => self::getField('legacyFirst', 'Legacy section->First'),
            'legacySecond' => self::getField('legacySecond', 'Legacy section->Second'),
        );

        $html = $Form->renderFieldsLayout($fields, array())->getContent();

        ut::expectEqual(substr_count($html, "<div class='formMiddleCaption'>Shared group</div>"), 2);
        ut::expectEqual(substr_count($html, "<div class='formMiddleCaption'>Other group</div>"), 1);
        ut::expectEqual(substr_count($html, '<div class="formGroup" >Section'), 1);
        ut::expectEqual(substr_count($html, '<div class="formGroup" >Legacy section'), 1);

        $firstPos = strpos($html, 'filed-first');
        $secondPos = strpos($html, 'filed-second');
        $differentPos = strpos($html, 'filed-different');
        ut::expectEqual($firstPos !== false && $firstPos < $secondPos, true);
        ut::expectEqual($secondPos !== false && $secondPos < $differentPos, true);
    }


    /**
     * Негрупираните полета след именувана секция получават автоматичен кепшън
     */
    public static function test_DefaultCaptionForUngroupedFields(core_Form $Form)
    {
        $fields = array(
            'first' => self::getField('first', 'First section->First'),
            'otherFirst' => self::getField('otherFirst', 'Other first'),
            'otherSecond' => self::getField('otherSecond', 'Other second'),
            'last' => self::getField('last', 'Last section->Last'),
        );

        Mode::push('screenMode', 'wide');
        try {
            $wideHtml = $Form->renderFieldsLayout($fields, array())->getContent();
        } finally {
            Mode::pop('screenMode');
        }

        Mode::push('screenMode', 'narrow');
        try {
            $narrowHtml = $Form->renderFieldsLayout($fields, array())->getContent();
        } finally {
            Mode::pop('screenMode');
        }

        $otherCaption = "<div class='formGroup'>" . tr('Други') . '</div>';
        ut::expectEqual(substr_count($wideHtml, $otherCaption), 1);
        ut::expectEqual(substr_count($narrowHtml, $otherCaption), 1);
        ut::expectEqual(strpos($wideHtml, "<div class='formGroup'>&nbsp;</div>") === false, true);
        ut::expectEqual(strpos($narrowHtml, "<div class='formGroup'>&nbsp;</div>") === false, true);
    }


    /**
     * Проверява allowEmpty радиогрупа в стандартна add/edit форма
     */
    public static function test_AllowEmptyRadioInStandardForm(core_Form $Form)
    {
        $editForm = clone $Form;
        $editForm->FLD('choice', 'varchar(allowEmpty)', 'caption=Избор,placeholderType=all');
        $editForm->setOptions('choice', array('first' => 'Първа', 'second' => 'Втора'));

        $html = self::renderInBulgarian($editForm);

        ut::expectEqual(substr_count($html, 'type="radio"'), 3);
        ut::expectEqual(strpos($html, '>Всички</label>') !== false, true);
        ut::expectEqual((bool) preg_match('/<input(?=[^>]*type="radio")(?=[^>]*value="")(?=[^>]*checked="checked")[^>]*>/', $html), true);
    }


    /**
     * Незадължителен enum, задължително поле и филтър с изричен надпис.
     */
    public static function test_ToggleRadioFields(core_Form $Form)
    {
        $form = clone $Form;
        $form->FLD('salutation', 'enum(,mr=Г-н,mrs=Г-жа,miss=Г-ца)', 'caption=Обръщение');
        $form->FLD('requiredChoice', 'enum(,first=Първа,second=Втора)', 'caption=Избор,mandatory');
        $form->FLD('status', 'enum(,yes=Да,no=Не)', 'caption=Статус,placeholderType=all');
        $html = self::renderInBulgarian($form);

        ut::expectEqual(substr_count($html, 'toggleRadioHolder'), 1);
        ut::expectEqual(substr_count($html, 'notAllowEmptyRadioHolder'), 1);
        ut::expectEqual(substr_count($html, 'name="salutation"'), 3);
        ut::expectEqual(substr_count($html, 'name="requiredChoice"'), 2);
        ut::expectEqual(strpos($html, '>Всички</label>') !== false, true);
        ut::expectEqual(strpos($html, '>Без избор</label>') === false, true);
    }


    /**
     * При refresh изчистваме само изпратената празна група. Изключените от
     * removeAndRefreshForm полета и другите стойности по подразбиране остават.
     */
    public static function test_ToggleRadioInput(core_Form $Form)
    {
        foreach (array('refresh', 'save', 'filter') as $cmd) {
            $form = clone $Form;
            $form->method = $cmd === 'filter' ? 'GET' : 'POST';
            $form->FLD('salutation', 'enum(,mr=Г-н,mrs=Г-жа)', 'caption=Обръщение,silent');
            $form->FLD('choice', 'varchar(allowEmpty)', 'caption=Избор,silent');
            $form->setOptions('choice', array('first' => 'Първа', 'second' => 'Втора'));
            $form->FLD('omitted', 'enum(,yes=Да,no=Не)', 'caption=Пропуснато,silent');
            $form->FLD('note', 'varchar', 'caption=Бележка');
            $form->rec = (object) array('salutation' => 'mrs', 'choice' => 'first', 'omitted' => 'yes', 'note' => 'old');
            $params = array('Cmd' => array($cmd => 1), 'salutation' => '', 'choice' => '', 'note' => '');
            if ($cmd === 'refresh') {
                $params['_emptyRadio'] = array('salutation', 'choice', 'omitted');
            }
            $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
            $_SERVER['REQUEST_METHOD'] = $form->method;
            Request::push($params, 'testRadioInput');
            try {
                $form->input(null, $cmd === 'filter');
            } finally {
                Request::pop('testRadioInput');
                if ($oldMethod === null) {
                    unset($_SERVER['REQUEST_METHOD']);
                } else {
                    $_SERVER['REQUEST_METHOD'] = $oldMethod;
                }
            }
            ut::expectEqual($form->gotErrors(), false);
            ut::expectEqual($form->rec->salutation === null, true);
            ut::expectEqual($form->rec->choice === '', true);
            if ($cmd !== 'save') {
                ut::expectEqual($form->rec->omitted, 'yes');
                ut::expectEqual($form->rec->note, 'old');
            }
        }
    }


    /**
     * Проверява стандартния select над лимита за радиогрупа в add/edit форма
     */
    public static function test_AllowEmptySelectInStandardForm(core_Form $Form)
    {
        $editForm = clone $Form;
        $editForm->FLD('choice', 'varchar(allowEmpty)', 'caption=Избор,placeholderType=all');
        $editForm->setOptions('choice', array(
            'first' => 'Първа',
            'second' => 'Втора',
            'third' => 'Трета',
            'fourth' => 'Четвърта',
        ));

        $html = self::renderInBulgarian($editForm);

        ut::expectEqual((bool) preg_match('/<select(?=[^>]*name="choice")[^>]*>/', $html), true);
        ut::expectEqual(strpos($html, '>Всички</option>') !== false, true);
        ut::expectEqual((bool) preg_match('/<input(?=[^>]*type="radio")(?=[^>]*name="choice")[^>]*>/', $html), false);
    }


    /**
     * Проверява ориентиращия текст за общата празна стойност в хоризонтален GET филтър
     */
    public static function test_AllPlaceholderInHorizontalFilter(core_Form $Form)
    {
        $filterForm = clone $Form;
        $filterForm->method = 'GET';
        $filterForm->view = 'horizontal';
        $filterForm->FLD('choice', 'varchar(allowEmpty)', 'caption=Артикул,placeholderType=all');
        $filterForm->setOptions('choice', array('first' => 'Първа', 'second' => 'Втора'));

        $html = self::renderInBulgarian($filterForm);

        ut::expectEqual(strpos($html, 'Артикул (всички)') !== false, true);
    }


    /**
     * Проверява, че конкретният placeholder има приоритет в хоризонтален GET филтър
     */
    public static function test_CustomPlaceholderInHorizontalFilter(core_Form $Form)
    {
        $filterForm = clone $Form;
        $filterForm->method = 'GET';
        $filterForm->view = 'horizontal';
        $filterForm->FLD('choice', 'varchar(allowEmpty)', 'caption=Група,placeholder=Всички групи');
        $filterForm->setOptions('choice', array('first' => 'Първа', 'second' => 'Втора'));

        $html = self::renderInBulgarian($filterForm);

        ut::expectEqual(strpos($html, 'Всички групи') !== false, true);
        ut::expectEqual(strpos($html, 'Група (всички)') !== false, false);
    }


    /**
     * Празният AJAX избор не свива редактора, а филтрите и общите редове запазват размерите си.
     */
    public static function test_Key2AjaxWidth(core_Form $Form)
    {
        if (!core_Packs::isInstalled('select2') || (defined('TEST_MODE') && TEST_MODE)) {
            return;
        }

        $type = 'key2(mvc=core_Users,select=nick,allowEmpty,forceAjax)';
        Mode::push('javascript', 'yes');
        try {
            foreach (array('vertical', 'horizontal') as $view) {
                foreach (array('POST', 'GET') as $method) {
                    $form = clone $Form;
                    $form->view = $view;
                    $form->method = $method;
                    $form->FLD('choice', $type, 'caption=Избор');
                    $form->FLD('longChoice', $type, 'caption=Име,placeholder=' . str_repeat('a', 60));
                    $form->FLD('fixed', $type, 'caption=Обект,class=contactData w50');
                    $form->FLD('first', $type, 'caption=От');
                    $form->FLD('second', $type, 'caption=До,inlineTo=first');

                    $html = $form->renderHtml()->getContent();
                    $edit = $method === 'POST' && $view === 'vertical';
                    $expected = array('choice' => $edit ? 'w75' : 'w25', 'longChoice' => 'w100',
                        'fixed' => 'w50', 'first' => 'w25', 'second' => 'w25');
                    foreach ($expected as $name => $width) {
                        $pattern = '/<select(?=[^>]*name="' . $name . '")[^>]*class="[^"]*\b' . $width . '\b/';
                        ut::expectEqual((bool) preg_match($pattern, $html), true);
                    }
                    ut::expectEqual(substr_count($html, 'key2AutoWidth'), $edit ? 2 : 0);
                    ut::expectEqual(strpos($html, '#keepWidth') === false, true);
                }
            }
        } finally {
            Mode::pop('javascript');
        }
    }


    /**
     * Общите грешки и предупрежденията трябва да останат в обобщението на формата.
     */
    public static function test_FieldErrorMarkup(core_Form $Form)
    {
        $form = clone $Form;
        $form->FLD('title', 'varchar', 'caption=Заглавие,mandatory');
        $form->FLD('note', 'varchar', 'caption=Бележка');
        $form->errors = array(
            'title' => (object) array('msg' => 'Невалидно заглавие'),
            'general' => (object) array('msg' => 'Обща грешка'),
            'note' => (object) array('msg' => 'Проверете бележката', 'ignorable' => true),
        );

        foreach (array('core_page_InternalModern' => 0, 'core_page_InternalV2' => 1) as $wrapper => $markers) {
            Mode::push('wrapper', $wrapper);
            try {
                $html = self::renderInBulgarian(clone $form);
            } finally {
                Mode::pop('wrapper');
            }

            ut::expectEqual(substr_count($html, "class='form-required-label'"), $markers);
            ut::expectEqual(substr_count($html, 'data-error-for='), $markers);
            ut::expectEqual(substr_count($html, 'data-error-for="title"'), $markers);
            ut::expectEqual(strpos($html, '<li>Обща грешка</li>') !== false, true);
            ut::expectEqual(strpos($html, '<li>Проверете бележката</li>') !== false, true);
        }
    }


    /** Във v2 номерата на секциите са локални за формата. */
    public static function test_FormGroupScope(core_Form $Form)
    {
        $form = clone $Form;
        $form->FLD('detail', 'varchar', 'caption=Подробности->Бележка,autohide=any');
        $handlers = array(
            'core_page_InternalModern' => 'toggleFormGroup(1);',
            'core_page_InternalV2' => "toggleFormGroup(1, this.closest('form'));",
        );
        foreach ($handlers as $wrapper => $handler) {
            Mode::push('wrapper', $wrapper);
            Mode::push('javascript', 'yes');
            try {
                $html = $form->renderFieldsLayout(array('detail' => $form->fields['detail']), array())->getContent();
                ut::expectEqual(strpos($html, $handler) !== false, true);
            } finally {
                Mode::pop('javascript');
                Mode::pop('wrapper');
            }
        }
    }


    /**
     * Служебната стойност запазва вече зададена mandatory парола
     */
    public static function test_MandatoryPasswordNoChangeOnEdit(core_Form $Form)
    {
        $editForm = clone $Form;
        $editForm->fields = array();
        $editForm->rec = (object) array('password' => 'old-secret');
        $editForm->FLD('password', 'password', 'caption=Парола,mandatory');
        $editForm->fields['password']->type->params['checkPassAfterLogin'] = false;

        $requestName = 'coreTestsFormPasswordNoChange';
        $hadRequestMethod = array_key_exists('REQUEST_METHOD', $_SERVER);
        $oldRequestMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        Request::push(array(
            'Cmd' => array('save' => 1),
            'password' => type_Password::EF_PASS_NO_CHANGE,
        ), $requestName);
        Mode::push('haveErrInAct', Mode::get('haveErrInAct'));

        try {
            $editForm->input();
        } finally {
            Mode::pop('haveErrInAct');
            Request::pop($requestName);
            if ($hadRequestMethod) {
                $_SERVER['REQUEST_METHOD'] = $oldRequestMethod;
            } else {
                unset($_SERVER['REQUEST_METHOD']);
            }
        }

        ut::expectEqual($editForm->gotErrors('password'), false);
        ut::expectEqual($editForm->rec->password, 'old-secret');
    }


    /**
     * Очакваните български надписи не трябва да зависят от езика на сесията
     */
    private static function renderInBulgarian(core_Form $form)
    {
        core_Lg::push('bg');
        try {
            return $form->renderHtml()->getContent();
        } finally {
            core_Lg::pop();
        }
    }


    /**
     * Създава минимално поле за проверка на общия рендер на формите
     */
    private static function getField($name, $caption)
    {
        return (object) array(
            'name' => $name,
            'kind' => 'FNC',
            'caption' => $caption,
            'input' => 'input',
        );
    }
}
