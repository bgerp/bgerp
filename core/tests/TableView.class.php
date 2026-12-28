<?php


/**
 * Проверки на подсказките и прегледа на клетките в табличния изглед.
 *
 * @category  ef
 * @package   core
 *
 * @author    Stefan Arsov <stefan.arsof@gmail.com> with Codex
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class core_tests_TableView extends unit_Class
{
    public static function test_ListPreferences(core_TableView $table)
    {
        $table = clone $table;
        $table->mvc = clone $table->mvc;
        $table->mvc->fields = array(
            'title' => (object) array('type' => core_Type::getByName('varchar')),
            'notes' => (object) array('type' => core_Type::getByName('blob(serialize,viewrows=4)'), 'tdClass' => 'td-clamp'),
            'amount' => (object) array('type' => core_Type::getByName('double')),
            'state' => (object) array('type' => core_Type::getByName('enum(active=Да)')),
        );
        $mvc = (object) array('listCellRows' => array());
        $fields = array('_rowTools' => 'Действия', 'title' => 'Име', 'notes' => 'Бележки',
            'amount' => 'Сума', 'state' => 'Състояние', 'summary' => 'Обобщение', 'detail' => '@');
        $data = (object) array('listFields' => $fields, 'listPreferences' => array());
        core_ListSettings::apply($mvc, $data, $table);
        ut::expectEqual($table->cellPreviewRows === array('title' => 3, 'notes' => 4, 'summary' => 3), true);

        $mvc->listCellRows = array('*' => 5, 'title' => 2, 'notes' => 0);
        core_ListSettings::apply($mvc, $data, $table);
        ut::expectEqual($table->cellPreviewRows === array('title' => 2, 'notes' => 0, 'summary' => 5), true);

        $data->listPreferences = array('lines' => 1, 'hidden' => array('notes', '_rowTools', 'private', 'detail'));
        core_ListSettings::apply($mvc, $data, $table);
        ut::expectEqual($table->cellPreviewRows === array('title' => 1, 'notes' => 0, 'summary' => 1), true);
        ut::expectEqual($data->listFields === array_diff_key($fields, array('notes' => 1)), true);

        // При друг филтър всички налични колони може да попаднат в скритите.
        $data->listFields = array('notes' => 'Бележки');
        $data->listPreferences['lines'] = 0;
        $mvc->listCellRows = array();
        core_ListSettings::apply($mvc, $data, $table);
        ut::expectEqual(isset($data->listFields['notes']), true);
        $html = $table->get(array((object) array('notes' => 'Текст')), $data->listFields)->getContent();
        ut::expectEqual(strpos($html, 'data-preview-rows') === false && strpos($html, 'data-viewrows') === false, true);
        ut::expectEqual(strpos($html, 'td-clamp') === false, true);
    }


    public static function test_ListSettingsForm(core_TableView $table)
    {
        $view = array('pageVar' => 'P_doc_Threads', 'preview' => true, 'columns' => array('title' => 'Заглавие', 'author' => 'Автор'));
        $prefs = array('perPage' => 50, 'lines' => 0, 'hidden' => array('author', 'filtered'));
        $form = cls::get('core_Form');
        core_ListSettings::addColumnFields($form, $view, $prefs, 'Изглед на темите->');
        ut::expectEqual($form->rec->columns ?? null, 'title');
        ut::expectEqual($form->rec->lines ?? null, 'all');

        // Промяната само за папката не презаписва общия брой за екрана.
        $form->rec->perPage = '10';
        ut::expectEqual(core_ListSettings::readPreferences($form, $view, $prefs, false) === $prefs, true);
        $form->rec->columns = 'title,author';
        $form->rec->lines = 'default';
        $new = core_ListSettings::readPreferences($form, $view, $prefs);
        ut::expectEqual($new, array('perPage' => 10, 'hidden' => array('filtered')));

        $form->rec->perPage = 'default';
        $form->rec->lines = '2';
        ut::expectEqual(core_ListSettings::readPreferences($form, $view, $prefs), array('lines' => 2, 'hidden' => array('filtered')));
        $form->rec->columns = 'filtered';
        core_ListSettings::readPreferences($form, $view, $prefs);
        ut::expectEqual($form->gotErrors(), true);

        // При показани временно всички скрити колони записът без промяна ги запазва.
        $prefs['hidden'][] = 'title';
        $form = cls::get('core_Form');
        core_ListSettings::addColumnFields($form, $view, $prefs);
        ut::expectEqual(core_ListSettings::readPreferences($form, $view, $prefs, false) === $prefs, true);
    }


    public static function test_CellPreviewRows(core_TableView $table)
    {
        $table = clone $table;
        $table->mvc = clone $table->mvc;
        $text = core_Type::getByName('text(viewrows=4)');
        $table->mvc->fields['info'] = $table->mvc->fields['notes'] = (object) array('type' => $text, 'tdClass' => 'leftCol td-clamp');
        $fields = array('code' => 'Код', 'name' => '<b>Име</b>', 'info' => 'Група->Данни', 'notes' => 'Бележки');
        $name = str_repeat('Дълго име ', 20);
        $rows = array((object) array('code' => '123', 'name' => '<a href="#123">' . $name . '</a>', 'info' => 'A', 'notes' => 'B'));
        $plain = $table->get($rows, $fields)->getContent();
        ut::expectEqual(substr_count($plain, 'data-viewrows'), 2);
        ut::expectEqual(substr_count($plain, 'td-clamp'), 2);
        ut::expectEqual(substr_count($plain, 'data-preview-rows'), 0);

        $table->cellPreviewRows = array('name' => 2, 'info' => true);
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">' . $table->get($rows, $fields)->getContent());
        $xpath = new DOMXPath($doc);
        ut::expectEqual($xpath->query('//td[@data-preview-rows]')->length, 2);
        ut::expectEqual($xpath->query('//td[@data-preview-rows and @data-viewrows]')->length, 0);
        ut::expectEqual($xpath->query('//td[@data-preview-rows and contains(@class, "td-clamp")]')->length, 0);
        ut::expectEqual($xpath->query('//td[@data-preview-rows and contains(@class, "leftCol")]')->length, 1);
        ut::expectEqual($xpath->query('//td[@data-viewrows and contains(@class, "td-clamp")]')->length, 1);
        ut::expectEqual($xpath->evaluate('string(//td[@data-preview-rows="2"]/a[@href="#123"])'), $name);
        ut::expectEqual($xpath->evaluate('string(//td[@data-preview-rows="4"]/@data-preview-label)'), tr('Данни'));
        ut::expectEqual($xpath->evaluate('string(//td[@data-viewrows="4"])'), 'B');
    }


    public static function test_CellHintFields(core_TableView $table)
    {
        $fields = 'code=Код,quantity=Количество,detail=@';
        $text = 'A & "B" <C> [#quantity#]';
        $rows = array(
            (object) array('code' => 'A', 'quantity' => 2, 'name' => $text, 'detail' => 'D', 'detailHint' => 'More'),
            array('code' => 'B', 'quantity' => 3, 'name' => 'Second'),
            array('code' => 'C', 'quantity' => 4),
            array('code' => 'D', 'quantity' => 5, 'name' => ''),
        );

        $table = clone $table;
        $plain = $table->get($rows, $fields)->getContent();
        $table->cellHintFields = array('code' => 'name', 'detail' => 'detailHint');
        $html = $table->get($rows, $fields)->getContent();
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        $xpath = new DOMXPath($doc);

        ut::expectEqual($xpath->evaluate('string(//tbody[1]/tr[1]/td[1]/@title)'), $text);
        ut::expectEqual($xpath->evaluate('string(//tbody[2]/tr[1]/td[1]/@title)'), 'Second');
        ut::expectEqual($xpath->evaluate('string(//tbody[1]/tr[2]/td[@colspan="2"]/@title)'), 'More');
        ut::expectEqual($xpath->query('//td[@title]')->length, 3);
        ut::expectEqual($xpath->query('//td[@data-cell-hint]')->length, 3);
        ut::expectEqual(preg_replace('/ data-cell-hint="text" title="[^"]*"/', '', $html), $plain);

        $rows[0]->name = array('Първа' => $text, 'Втора' => '—');
        $rows[1]['name'] = array();
        $doc->loadHTML('<?xml encoding="UTF-8">' . $table->get($rows, $fields)->getContent());
        $xpath = new DOMXPath($doc);
        $cells = $xpath->query('//td[@data-cell-hint="rows"]');
        ut::expectEqual($cells->length, 1);
        ut::expectEqual($xpath->evaluate('string(.//span[@class="cellHintValue"])', $cells->item(0)), 'A');

        $floatingHint = $xpath->evaluate('string(.//@data-hint)', $cells->item(0));
        if ($floatingHint !== '') {
            $doc->loadHTML('<?xml encoding="UTF-8">' . $floatingHint);
            $xpath = new DOMXPath($doc);
        }
        $parts = $xpath->query('//span[@class="cellHintRows"]/span');
        ut::expectEqual($parts->length, 4);
        ut::expectEqual($parts->item(0)->textContent, 'Първа:');
        ut::expectEqual($parts->item(1)->textContent, $text);
        ut::expectEqual($parts->item(3)->textContent, '—');
    }
}
