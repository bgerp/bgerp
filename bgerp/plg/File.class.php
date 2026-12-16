<?php


/**
 * Плъгин за работа с файлове
 *
 * @category  bgerp
 * @package   bgerp
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class bgerp_plg_File extends core_Plugin
{
    /**
     * Прихващаме генерирането на имейл.
     * Ако мода е xhtml, тогава сработва и прекъсва по нататъшното изпълнение на функцията.
     */
    public static function on_BeforeGenerateUrl($mvc, &$res, $fh, $isAbsolute)
    {
        $fRec = fileman_Files::fetchByFh($fh);
        
        if ($fRec) {
            // Добавяме файла към списъка
            if ($cId = Mode::get('saveObjectsToCid')) {
                doc_UsedInDocs::addObject(array($fh => $fRec->name), $cId, 'files');
                
                if (!Mode::isReadOnly()) {
                    try {
                        $doc = doc_Containers::getDocument($cId);
                        
                        // Партньорът може да вижда старата версия в документа, но не и текущата.
                        $visible = $doc && core_Users::isContractor()
                            ? fileman_Files::fetchByFh($fh, null, doc_Files::getFilesTime($doc->fetch())) : $fRec;
                        if ($doc && $visible && fileman::haveRightFor('single', $visible) && $doc->haveRightFor('single')) {
                            $res = array($doc, 'viewFile', $cId, 'fh' => $fh);
                            
                            return false;
                        }
                    } catch (core_Exception_Expect $e) {
                    }
                }
            }
        }
        
        $mode = Mode::get('text');
        
        // Ако не се изпраща имейла, да не сработва
        if ($mode != 'xhtml' && $mode != 'plain' && !Mode::is('exporting') && !Mode::is('printing') && !Mode::is('pdf')) {

            return ;
        }
        
        // При печат действието вече е записано, а документът подменя MID и за връзките, и за QR кода.
        $printing = Mode::is('printing') && Request::get('Printing') && ($ctr = Request::get('Ctr'))
            && cls::haveInterface('doc_DocumentIntf', $ctr);
        if (!$fRec || (!$printing && !doclog_Documents::getAction())) {

            return;
        }

        $res = toUrl(array('F', 'S', doc_DocumentPlg::getMidPlace(), 'b' => $fRec->bucketId ?? null, 'n' => $fRec->name ?? ''), $printing || $isAbsolute, true, array('b', 'n'));
        
        return false;
    }
}
