<?php


class fileman_webdrv_Msg extends fileman_preview_Browser
{
    protected $previewScripts = array('lib/cfb-1.2.2/cfb.min.js', 'js/msgPreview.js');


    protected function renderPreview($rec)
    {
        $tpl = parent::renderPreview($rec);
        $tpl->push('css/default-theme.css', 'CSS');
        try {
            foreach (fileman_preview_MsgAttachments::getFiles($rec->dataId ?? null) as $id => $fh) {
                $link = fileman_Files::getLinkToSingle($fh, false, array('id' => 'msg-file-' . $id, 'target' => '_parent', 'class' => 'fileLink'));
                $tpl->append($link, 'attachmentLinks');
            }
        } catch (fileman_Exception | Archive_7z_Exception | ErrorException $e) {
            fileman_Files::logWarning('MSG: ' . $e->getMessage(), $rec->id ?? null);
        }

        return $tpl;
    }
}
