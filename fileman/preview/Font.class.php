<?php


abstract class fileman_preview_Font extends fileman_preview_Browser
{
    public function act_Preview()
    {
        $rec = $this->getPreviewRecord();
        $ext = fileman_Files::getExt($rec->name);
        if (Request::get('fontData', 'int')) {
            mejs_Stream::sendFile(fileman_Files::fetchByFh($rec->fileHnd, 'path'), 'font/' . $ext, true);
        }

        Mode::set('wrapper', 'page_Empty');
        $tpl = getTplFromFile('fileman/tpl/FontPreview.shtml');
        $tpl->replace(ht::escapeAttr(toUrl(array($this, 'preview', $rec->fileHnd, 'fontData' => 1))), 'fontUrl');
        $collection = in_array($ext, array('ttc', 'otc'), true);
        $tpl->replace($collection ? '1' : '0', 'isCollection');
        if ($collection) {
            $tpl->push('fileman/js/fontCollection.js', 'JS');
        }
        $tpl->push('fileman/js/fontPreview.js', 'JS');
        jquery_Jquery::run($tpl, 'showFontPreview()');

        return $tpl;
    }
}
