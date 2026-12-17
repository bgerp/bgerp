<?php


/** CIP3 preview with optional spot-color catalogs supplied by plugins. */
class fileman_webdrv_Ppf extends fileman_webdrv_ImageT
{
    public static function startProcessing($fRec)
    {
        fileman_webdrv_Generic::startProcessing($fRec);
    }


    public static function getInkPalette($inks)
    {
        $palette = array();
        if ($inks) {
            cls::get(__CLASS__)->invoke('GetPpfInkPalette', array(&$palette, $inks));
        }

        return $palette;
    }


    public function act_Preview()
    {
        $this->requireRightFor('view');
        $fh = Request::get('id') ?: Request::get('fileHnd');
        expect($fh && ($rec = fileman_Files::fetchByFh($fh)));
        $this->requireRightFor('view', $rec);
        expect(fileman_Files::getExt($rec->name ?? '') === 'ppf');

        if ($inks = Request::get('inks', 'varchar')) {
            core_App::outputJson(self::getInkPalette(array_slice(explode('|', $inks), 0, 32)));
        }
        $path = fileman_Files::fetchByFh($fh, 'path');
        if (!$path || !is_readable($path) || filesize($path) > 48 * 1024 * 1024) {
            Mode::set('wrapper', 'page_PreText');

            return tr('Файлът не може да се прочете или надхвърля 48 MiB.');
        }
        if (Request::get('source', 'int')) {
            core_Session::pause();
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store');
            readfile($path);
            exit;
        }

        Mode::set('wrapper', 'page_Empty');
        $tpl = getTplFromFile('fileman/tpl/PpfPreview.shtml');
        $tpl->replace(ht::escapeAttr(toUrl(array($this, 'preview', $fh, 'source' => 1))), 'source');
        $tpl->replace(ht::escapeAttr(toUrl(array($this, 'preview', $fh))), 'palette');
        $tpl->push('fileman/js/ppfPreview.js', 'JS');
        jquery_Jquery::run($tpl, 'showPpfPreview()');

        return $tpl;
    }
}
