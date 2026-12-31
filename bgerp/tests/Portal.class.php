<?php


/** Видимост на търсенето в списъците на портала. */
class bgerp_tests_Portal extends unit_Class
{
    public function test_SearchVisibility()
    {
        $mvc = cls::get('bgerp_Recently');
        $data = (object) array('listFilter' => true, 'pager' => new stdClass());
        $cases = array(
            // Страници, по-стари записи, търсене, видимост.
            array(0, false, '', false),
            array(1, false, '   ', false),
            array(2, false, '', true),
            array(1, true, '', true),
            array(0, false, 'тест', true),
            array(1, false, '0', true),
        );
        foreach ($cases as list($pages, $older, $search, $expected)) {
            $data->pager->pagesCount = $pages;
            $data->searchIncludesOlder = $older;
            Request::push(array($mvc->searchInputField => $search), 'portalTest');
            try {
                ut::expectEqual(bgerp_Portal::shouldShowSearch($mvc, $data), $expected);
            } finally {
                Request::pop('portalTest');
            }
        }
    }
}
