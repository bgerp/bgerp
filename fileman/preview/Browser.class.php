<?php


/** File previews rendered in the protected preview frame. */
abstract class fileman_preview_Browser extends fileman_webdrv_ImageT
{
    protected $previewTemplate = 'FormatPreview';
    protected $previewScripts = array();
    protected $sourceMime = 'application/octet-stream';


    public static function startProcessing($fRec)
    {
        fileman_webdrv_Generic::startProcessing($fRec);
    }


    protected function getPreviewRecord()
    {
        $this->requireRightFor('view');
        $fh = Request::get('id') ?: Request::get('fileHnd');
        expect($fh);
        expect($rec = fileman_Files::fetchByFh($fh));
        $this->requireRightFor('view', $rec);
        expect(strcasecmp(get_class($this), 'fileman_webdrv_' . fileman_Files::getExt($rec->name)) === 0);

        return $rec;
    }


    public function act_Source()
    {
        $rec = $this->getPreviewRecord();
        mejs_Stream::sendFile(fileman_Files::fetchByFh($rec->fileHnd, 'path'), $this->sourceMime, true);
    }


    public function act_Preview()
    {
        return $this->renderPreview($this->getPreviewRecord());
    }


    protected function renderPreview($rec)
    {
        Mode::set('wrapper', 'page_Empty');
        $tpl = getTplFromFile('fileman/tpl/' . $this->previewTemplate . '.shtml');
        $tpl->replace(ht::escapeAttr(toUrl(array($this, 'source', $rec->fileHnd))), 'sourceUrl');
        $tpl->replace(ht::escapeAttr($this->sourceMime), 'sourceMime');
        foreach ($this->previewScripts as $script) {
            $tpl->push('fileman/' . $script, 'JS');
        }
        if ($this->previewScripts) {
            $tpl->push('fileman/js/formatPreview.js', 'JS');
            jquery_Jquery::run($tpl, 'showFileFormatPreview()');
        }

        return $tpl;
    }
}
