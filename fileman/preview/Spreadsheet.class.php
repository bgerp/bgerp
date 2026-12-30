<?php


/** Shared read-only spreadsheet preview. Keep the Office preview for printed pages. */
class fileman_preview_Spreadsheet extends fileman_webdrv_Office
{
    public static function getTabs($fRec)
    {
        $tabs = parent::getTabs($fRec);
        if (!self::isPrintFrame()) {
            $tabs['pages'] = $tabs['preview'];
            $tabs['pages']->title = 'Страници||Pages';
            $tabs['pages']->order = 2.5;
            $tabs['preview'] = self::gridTab($fRec);
        }

        return $tabs;
    }


    public static function isPrintFrame()
    {
        return strcasecmp(Request::get('Act') ?? '', 'PrintFrame') === 0;
    }


    public static function gridTab($rec)
    {
        $links = self::getArrows($rec);
        $url = ht::escapeAttr(toUrl(array(__CLASS__, 'grid', $rec->fileHnd ?? null)));
        $title = ht::escapeAttr(tr('Таблица||Table'));

        return (object) array(
            'title' => 'Таблица||Table',
            'html' => "<div class='webdrvTabBody' style='min-width:0;max-width:none'>"
                . "<div class='webdrvFieldset fm-sheet-preview' style='display:block;min-width:0;min-height:0;padding:0;overflow:visible'>"
                . ($links['prevLink'] ?? '') . ($links['nextLink'] ?? '')
                . "<iframe class='webdrvIframe' style='display:block;min-width:0;min-height:300px;height:72vh' src='{$url}' title='{$title}'></iframe></div></div>",
            'order' => 2,
        );
    }


    public function act_Grid()
    {
        $this->requireRightFor('view');
        expect($fh = Request::get('id'));
        expect($rec = fileman_Files::fetchByFh($fh));
        $this->requireRightFor('view', $rec);
        $ext = fileman_Files::getExt($rec->name ?? '');
        expect(in_array($ext, array('csv', 'xlsx', 'xlsm', 'xltx', 'ods', 'ots', 'xls', 'xlt', 'xlsb'), true));

        $binary = in_array($ext, array('xls', 'xlt', 'xlsb'), true);
        // The XLS worker reads the original file. A preview right alone must never expose it.
        $source = in_array($ext, array('xls', 'xlt'), true) && fileman_Files::haveRightFor('download', $rec);
        if (Request::get('sheetData', 'int')) {
            $path = fileman_Files::fetchByFh($fh, 'path');
            if ($source && !Request::get('indexed', 'int')) {
                if (!$path || !is_file($path) || filesize($path) > 32 * 1024 * 1024) {
                    core_App::outputJson(array('error' => 'size'));
                }
                mejs_Stream::sendFile($path, 'application/octet-stream', true);
            }
            $index = (int) Request::get('sheetIndex', 'int');
            expect($index >= 0);
            core_Session::pause();
            try {
                $data = $binary ? fileman_preview_SheetData::fromIndex($fh, $index)
                    : fileman_preview_SheetData::read($path, $ext, $index);
            } catch (LengthException $e) {
                $data = array('error' => 'size');
            } catch (RuntimeException $e) {
                $data = array('error' => 'format');
            }
            core_App::outputJson($data);
        }

        Mode::set('wrapper', 'page_Empty');
        $tpl = getTplFromFile('fileman/tpl/Spreadsheet.shtml');
        $tpl->replace(ht::escapeAttr(toUrl(array(__CLASS__, 'grid', $fh, 'sheetData' => 1))), 'dataUrl');
        if ($source) {
            $tpl->replace(ht::escapeAttr(sbf('fileman/lib/cfb-1.2.2/cfb.min.js', '')), 'cfb');
            $tpl->replace(ht::escapeAttr(sbf('fileman/js/xlsWorker.js', '')), 'worker');
        }
        $tpl->push('fileman/css/spreadsheet.css', 'CSS');
        $tpl->push('fileman/js/spreadsheet.js', 'JS');
        jquery_Jquery::run($tpl, 'showSpreadsheet()');

        return $tpl;
    }
}
