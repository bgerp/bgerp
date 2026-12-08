<?php


/**
 * Проверки на автоматичните SEO описания.
 *
 * @category  bgerp
 * @package   cms
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class cms_tests_Content extends unit_Class
{
    public function test_AutomaticDescriptionOmitsEmails()
    {
        $cases = array(
            "[h2]Контакти[/h2]\n[b]Имейл:[/b] office@example.org\nТелефон: 02 000 0000" => 'Контакти Телефон: 02 000 0000',
            'Email: sales+web@example.org, support@example.net; Office hours' => 'Office hours',
            '[html]<p>E-mail: <a href="mailto:qa@example.org">qa&#64;example.org</a></p><p>Office &amp; shop</p>[/html]' => 'Office &amp; shop',
            "Имейл:\noffice@example.org\nРаботно време" => 'Работно време',
            'Email: new@example.org (original@example.net).' => '',
            'Имейл: office [аt] example.org' => '',
            'За новини следвайте @example.' => 'За новини следвайте @example.',
        );
        foreach ($cases as $body => $expected) {
            ut::expectEqual(cms_Content::getSeoDescription($body), $expected);
        }

        ut::expectEqual(cms_Content::getSeoDescription("long.address@example.org\nРаботно време", 10, 15), 'Работно време');
    }


    public function test_ExplicitDescriptionKeepsEmail()
    {
        $rec = (object) array('seoDescription' => 'Contact qa@example.org', 'seoKeywords' => 'test');
        Mode::push('SOC_TITLE', null);
        Mode::push('SOC_SUMMARY', null);
        try {
            cms_Content::prepareSeo($rec, array('seoDescription' => 'Email: other@example.org'));
            ut::expectEqual($rec->seoDescription, 'Contact qa@example.org');
            ut::expectEqual(Mode::get('SOC_SUMMARY'), 'Contact qa@example.org');
        } finally {
            Mode::pop('SOC_SUMMARY');
            Mode::pop('SOC_TITLE');
        }
    }
}
