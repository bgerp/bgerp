<?php


/**
 * Проверки на представянето на документ в нишка
 *
 * @category  bgerp
 * @package   doc
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class doc_tests_DocumentPlg extends unit_Class
{
    public static function test_ThemeCacheKey()
    {
        $mvc = new class {
            public $className = 'doc_TestDocument';
            public function fetchRec($id) { return (object) array('containerId' => 17); }
            public function getHandle($id) { return 'TEST' . $id; }
        };
        $container = (object) array('id' => 17, 'state' => 'active', 'modifiedOn' => '2026-01-01 10:00:00');
        $getKey = function ($wrapper) use ($mvc, $container) {
            Mode::push('wrapper', $wrapper);
            try {
                $key = null;
                doc_DocumentPlg::on_AfterGenerateCacheKey($mvc, $key, 1, $container);

                return $key;
            } finally {
                Mode::pop('wrapper');
            }
        };

        $conf = doc_Setup::getConfig();
        $saved = $conf->_data;
        try {
            $conf->_data['DOC_CACHE_LIFETIME'] = 300;
            $classic = $getKey('core_page_InternalModern');
            $v2 = $getKey('core_page_InternalV2');
            ut::expectEqual($classic && $v2 && $classic !== $v2, true);
            ut::expectEqual($getKey('core_page_InternalModern'), $classic);

            $conf->_data['DOC_CACHE_LIFETIME'] = 0;
            ut::expectEqual($getKey('core_page_InternalModern'), false);
            ut::expectEqual($getKey('core_page_InternalV2'), false);
        } finally {
            $conf->_data = $saved;
        }
    }
}
