<?php


/**
 * Клас 'doc_Wrapper'
 *
 * Поддържа системното меню и табове-те на пакета 'doc'
 *
 *
 * @category  bgerp
 * @package   doc
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @link
 */
class doc_Wrapper extends plg_ProtoWrapper
{
    /**
     * Описание на опаковката от табове
     */
    public function description()
    {
        $this->TAB('doc_Folders', 'Папки', 'powerUser');
        
        // Зареждаме няколко променливи, определящи треда и папката от рекуеста
        $originId = Request::get('originId', 'int');
        $containerId = Request::get('containerId', 'int');
        $threadId = Request::get('threadId', 'int');
        $listFolderId = Request::get('folderId', 'key(mvc=doc_Folders,select=title)');
        
        if (!$threadId) {
            $threadId = $this->threadId ?? null;
        }
        
        if ($originId && !$threadId) {
            $threadId = doc_Containers::fetchField($originId, 'threadId');
        }
        
        // Ако е указан контейнера, опитваме се да определим нишката
        if ($containerId && !$threadId) {
            $threadId = doc_Containers::fetchField($containerId, 'threadId');
        }

        $threadFolderId = $threadId ? doc_Threads::fetchField($threadId, 'folderId') : null;
        $folderId = $threadId ? $threadFolderId : $listFolderId;

        // Вадим или запомняме последния отворен тред в сесията
        if (!$threadId) {
            $threadId = Mode::get('lastThreadId');
        } else {
            Mode::setPermanent('lastThreadId', $threadId);
        }

        // Вадим или запомняме последната отворена папка в сесията
        if (!$folderId) {
            $folderId = Mode::get('lastfolderId');
        } else {
            Mode::setPermanent('lastfolderId', $folderId);
        }

        $threadsUrl = array();

        if ($folderId && (doc_Folders::haveRightFor('single', $folderId))) {
            $threadsUrl = array('doc_Threads', 'list', 'folderId' => $folderId);
            
            // Записите за папката
            $folderRec = doc_Folders::fetch($folderId);
            
            // Ако състоянито е отхвърлено
            if ($folderRec->state == 'rejected') {
                
                // Линка да сочи в коша
                $threadsUrl['Rejected'] = 1;
            }
        }
        
        $this->TAB($threadsUrl, 'Теми', 'powerUser');
        
        $containersUrl = array();
        
        if ($threadId) {
            if (doc_Threads::haveRightFor('single', $threadId)) {
                $containersUrl = array('doc_Containers', 'list', 'threadId' => $threadId);
            }
        }
        
        $this->TAB($containersUrl, 'Нишка', 'powerUser');
        
        $this->TAB('doc_Search', 'Търсене', 'powerUser');
        
        $this->TAB('frame2_Reports', 'Справки', 'ceo, report, admin');

        $this->TAB(self::getFilesTabUrl($listFolderId, $threadFolderId), 'Файлове', 'powerUser');
        
        $this->TAB('doc_UnsortedFolders', 'Проекти->Списък', 'admin,ceo');
        $this->TAB('doc_UnsortedFolderSteps', 'Проекти->Етапи', 'admin,ceo');

        // Показва таба за Шаблони, само ако имаме права за листване
        $this->TAB('doc_TplManager', 'Изгледи||Views', 'ceo,admin');
        
        // Показва таба за Бележки, само ако имаме права за листване
        $this->TAB('doc_Notes', 'Дебъг->Бележки', 'debug');
        
        // Показва таба за коментари, само ако имаме права за листване
        $this->TAB('doc_Comments', 'Дебъг->Коментари', 'debug');
        
        $this->TAB('doc_View', 'Дебъг->Изгледи', 'debug');
        
        // Показва таба генерирани PDF файлове, ако имаме права
        $this->TAB('doc_PdfCreator', 'Дебъг->PDF файлове', 'debug');
        
        // Показва таба генерирани PDF файлове, ако имаме права
        $this->TAB('doc_ThreadUsers', 'Дебъг->Отношения', 'debug');
        
        $this->TAB('doc_Likes', 'Дебъг->Харесвания', 'debug');
        
        // Кеш за нишките от документи
        $this->TAB('doc_DocumentCache', 'Дебъг->Кеш', 'debug');
        $this->TAB('doc_Prototypes', 'Дебъг->Шаблони', 'debug');
        $this->TAB('doc_Linked', 'Дебъг->Връзки', 'debug');
        $this->TAB('doc_TplManagerHandlerCache', 'Дебъг->Обработвачи', 'debug');

        if(core_Packs::isInstalled('change')){
            $this->TAB('change_History', 'Дебъг->Версии на обекти', 'debug');
        }
    }


    /**
     * Само отворената папка, нишка или корица определя обхвата на „Файлове“.
     */
    private static function getFilesTabUrl($listFolderId, $threadFolderId)
    {
        $ctr = cls::getClassName(Request::get('Ctr'));
        $act = strtolower(Request::get('Act') ?: 'default');
        $folderId = null;

        if (in_array($act, array('list', 'default'))) {
            if ($ctr == 'doc_Threads') {
                $folderId = $listFolderId;
            } elseif ($ctr == 'doc_Containers') {
                $folderId = $threadFolderId;
            }
        } elseif ($act == 'single' && cls::haveInterface('doc_FolderIntf', $ctr) && ($id = Request::get('id', 'int'))) {
            $folderId = $ctr == 'doc_Folders' ? $id : $ctr::fetchField($id, 'folderId');
        }

        if ($folderId && doc_Folders::haveRightFor('single', $folderId)) {

            return array('doc_Files', 'range' => doc_Files::getFolderRange($folderId));
        }

        return 'doc_Files';
    }
}
