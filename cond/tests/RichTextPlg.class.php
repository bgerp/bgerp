<?php


/**
 * Тестове за richtext елементи в оформени пасажи.
 *
 * @category  bgerp
 * @package   cond
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class cond_tests_RichTextPlg extends unit_Class
{
    public function test_ImagesInPassages()
    {
        $texts = cls::get('cond_Texts');
        $cachedRecords = $texts->_cachedRecords;
        try {
            $texts->_cachedRecords['1|*'] = (object) array('id' => 1, 'view' => '<div class="passage">{{CONTENT}}</div>');
            $rt = new type_Richtext();
            $rt->load('cond_RichTextPlg');
            $first = '[img=https://example.test/first.png]First[/img]';
            $second = '[img=https://example.test/second.png]Second[/img]';
            $html = (string) $rt->toVerbal("[passage=1][li]One {$first}\n[li]Two {$second}[/passage]\n" .
                "{$first}\n[passage=1][b]A & B[/b][/passage]");
        } finally {
            $texts->_cachedRecords = $cachedRecords;
        }

        $doc = new DOMDocument();
        $doc->loadHTML($html);
        $xpath = new DOMXPath($doc);
        $passage = '//div[@class="passage"]';
        UT::expectEqual(strpos($doc->textContent ?? '', '[#richText') === false, true);
        UT::expectEqual($xpath->query($passage)->length, 2);
        UT::expectEqual($xpath->query($passage . '[1]//li[1]//img[@alt="First"]')->length, 1);
        UT::expectEqual($xpath->query($passage . '[1]//li[2]//img[@alt="Second"]')->length, 1);
        UT::expectEqual($xpath->query('//img[@alt="First" and not(ancestor::div[@class="passage"])]')->length, 1);
        UT::expectEqual($xpath->evaluate('string(' . $passage . '[2]//b)'), 'A & B');
    }


    public function test_ListsInAdjacentPassages()
    {
        $texts = cls::get('cond_Texts');
        $cachedRecords = $texts->_cachedRecords;
        $rt = new type_Richtext();
        $rt->load('cond_RichTextPlg');
        $titles = array(1 => 'NOTICE', 2 => 'DANGER', 3 => 'CAUTION');
        $source = '';
        try {
            foreach ($titles as $id => $title) {
                $view = '<div class="passage"><h3>' . $title . '</h3><div style="background-color: red">{{CONTENT}}</div></div>';
                $texts->_cachedRecords[$id . '|*'] = (object) array('id' => $id, 'view' => $view);
                $source .= "[passage={$id}]* {$title} one\n* [b]Two[/b]\n* [i]Three[/i][/passage]";
            }
            $source .= "\n[u]Outside[/u]";

            foreach (array('html', 'xhtml') as $mode) {
                Mode::push('text', $mode);
                try {
                    $html = (string) $rt->toVerbal($source);
                } finally {
                    Mode::pop('text');
                }

                $doc = new DOMDocument();
                $doc->loadHTML($html);
                $xpath = new DOMXPath($doc);
                $passages = '//div[@class="passage"]';
                UT::expectEqual($xpath->query($passages)->length, count($titles));
                foreach ($titles as $id => $title) {
                    $passage = '(' . $passages . ")[$id]";
                    $list = $passage . '/div[@style="background-color: red"]//ul/li';
                    UT::expectEqual($xpath->evaluate("string($passage/h3)"), $title);
                    UT::expectEqual($xpath->query($list)->length, 3);
                    UT::expectEqual($xpath->evaluate("normalize-space({$list}[1])"), $title . ' one');
                    UT::expectEqual($xpath->evaluate("string({$list}[2]/b)"), 'Two');
                    UT::expectEqual($xpath->evaluate("string({$list}[3]/i)"), 'Three');
                }
                UT::expectEqual($xpath->evaluate('string(//u[not(ancestor::div[@class="passage"])])'), 'Outside');
            }
        } finally {
            $texts->_cachedRecords = $cachedRecords;
        }
    }


    public function test_OrdinaryRichtextWithPassagePlugin()
    {
        $ordinary = new type_Richtext();
        $withPassages = new type_Richtext();
        $withPassages->load('cond_RichTextPlg');
        $source = "[b]A & B[/b]\n* [i]First[/i]\n* Second\n| A | B |\n| 1 | 2 |\n" .
            '[code][passage=1]Literal[/passage][/code]';

        foreach (array('html', 'xhtml', 'plain') as $mode) {
            Mode::push('text', $mode);
            try {
                $expected = (string) $ordinary->toVerbal($source);
                $actual = (string) $withPassages->toVerbal($source);
                UT::expectEqual($actual, $expected);
                UT::expectEqual(strpos($actual, '[passage=1]Literal[/passage]') !== false, true);
            } finally {
                Mode::pop('text');
            }
        }
    }
}
