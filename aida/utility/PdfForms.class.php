<?php


/**
 * Четене и попълване на формуляри: PDF с полета, текстови и сканирани бланки. Работата върши pdfform_Api
 *
 * @category  bgerp
 * @package   aida
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_PdfForms
{
    /**
     * Кофа за попълнените файлове
     */
    const BUCKET = 'exportFiles';


    /**
     * Страниците, полетата и редовете на една страница, с места в проценти от нея
     *
     * @param array $params
     *
     * @return array
     */
    public static function read($params)
    {
        $fRec = self::fetchFile($params['fh'] ?? '');
        if (!$fRec) {

            return array('error' => 'File not found or not accessible.', 'reason' => 'not_found');
        }

        $page = $params['page'] ?? 1;
        $res = pdfform_Api::read($fRec->fileHnd ?? '', is_numeric($page) ? (int) $page : 1);
        if (!empty($res['error'])) return $res;

        foreach ($res['fields'] as &$field) {
            unset($field['fontSize'], $field['align']);
            $field['rect'] = self::rect($field['rect'] ?? null);
            foreach ($field['widgets'] ?? array() as $i => $widget) {
                $field['widgets'][$i]['rect'] = self::rect($widget['rect'] ?? null);
            }
        }
        unset($field);

        return array('fileName' => $fRec->name ?? '') + $res;
    }


    /**
     * Попълва формуляра като нов файл
     *
     * @param array $params
     *
     * @return array
     */
    public static function fill($params)
    {
        $fRec = self::fetchFile($params['fh'] ?? '');
        if (!$fRec) {

            return array('error' => 'File not found or not accessible.', 'reason' => 'not_found');
        }

        $items = $params['items'] ?? array();
        foreach ((array) $items as $i => $item) {
            if (is_array($item) && isset($item['image']) && !self::fetchFile($item['image'])) {

                return array('error' => 'items[' . ($i + 1) . ']: image file not found or not accessible.', 'reason' => 'not_found');
            }
        }

        $name = (string) ($params['file_name'] ?? '');
        if ($name === '') {
            $name = fileman_Files::getFileNameWithoutExt($fRec->fileHnd ?? '') . '_filled';
        }
        $name = aida_utility_FileInfo::cleanName($name, 'pdf', 'file', true);
        if (is_array($name)) return $name;

        $data = array('fields' => $params['fields'] ?? array(), 'items' => $items);
        if (isset($params['flatten'])) {
            $data['flatten'] = (bool) $params['flatten'];
        }

        $res = pdfform_Api::fill($fRec->fileHnd ?? '', $data, $name, self::BUCKET);
        if (!empty($res['error'])) return $res;

        return array('fileHandle' => $res['fh']) + array_intersect_key($res, array('fieldsFilled' => true, 'itemsDrawn' => true, 'flattened' => true, 'pageCount' => true));
    }


    /**
     * Файлът, ако съществува и текущият потребител има достъп до него
     *
     * @param mixed $fh
     *
     * @return stdClass|null
     */
    protected static function fetchFile($fh)
    {
        $fRec = (is_string($fh) && $fh !== '') ? fileman_Files::fetchByFh($fh) : null;

        return ($fRec && fileman_Files::haveRightFor('single', $fRec)) ? $fRec : null;
    }


    /**
     * Правоъгълник като обект с имена на координатите
     *
     * @param array|null $rect
     *
     * @return array|null
     */
    protected static function rect($rect)
    {
        if (!is_array($rect) || countR($rect) < 4) return null;

        return array('x' => $rect[0], 'y' => $rect[1], 'width' => $rect[2], 'height' => $rect[3]);
    }
}
