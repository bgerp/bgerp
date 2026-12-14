<?php

/** Install-time extensions to the file detail and its toolbar. */
class proofview_Plugin extends core_Plugin
{
    public static function on_PublicLinkRegistryReady($mvc)
    {
        proofview_Links::importFileLinks();
    }

    public static function on_GetPublicLinkViewer($mvc, &$viewer, $file)
    {
        if (!$viewer && proofview_Links::canShare($file)) {
            $viewer = 'proofview_Viewer';
        }
    }

    public static function on_BeforeRender($mvc, &$res, $data)
    {
        if ($mvc instanceof cat_Products) {
            return;
        }
        $rec = $data->fRec ?? $data->rec ?? null;
        if (!$rec || empty($data->tabs) || Mode::is('printing') || Mode::is('pdf') || Mode::is('text', 'xhtml')
            || fileman_Files::isDanger($rec, 0.00001) || !fileman_Files::haveRightFor('single', $rec)
            || !proofview_Jobs::useForPreviewTab($rec)) {
            return;
        }
        $arrows = fileman_webdrv_Generic::getArrows($rec);
        $url = toUrl(array('proofview_Viewer', 'file', 'fh' => $rec->fileHnd));
        $iframe = ht::createElement('iframe', array('src' => $url, 'class' => 'webdrvIframe proofview-frame', 'id' => 'imgIframe',
            'frameborder' => '0', 'allowfullscreen' => 'allowfullscreen', 'title' => tr('Изглед||Preview')), ' ');
        // Hide the original path before fileman measures the selected preview. The viewer reuses its links.
        $tpl = new ET();
        $tpl->appendOnce('.filesContainer:has(> #fileDetail iframe.proofview-frame) > .filePath { display: none; }', 'STYLES');
        $data->tabs['preview'] = (object) array('title' => 'Изглед||Preview', 'order' => 2, 'tpl' => $tpl,
            'html' => "<div class='webdrvTabBody'><div class='webdrvFieldset'>" . $arrows['prevLink'] . $arrows['nextLink'] . $iframe . '</div></div>');
    }

    public static function on_AfterPrepareSingleToolbar($mvc, &$res, $data)
    {
        if (!($mvc instanceof fileman_Files)) {
            return;
        }
        if (!method_exists('bgerp_F', 'recordView') && !empty($data->rec) && proofview_Links::canShare($data->rec)) {
            $data->toolbar->addBtn('Линк за разглеждане||Viewing link',
                array('proofview_Links', 'create', 'fh' => $data->rec->fileHnd, 'ret_url' => true),
                'id=btn-proofview', 'row=2,order=9.1,ef_icon=img/16/link.png,title=Създаване на линк към растерния изглед');
        }
    }
}
