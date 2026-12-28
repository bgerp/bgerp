<?php


/**
 * Клас 'fileman_DialogWrapper' - опаковка на пакета 'fileman'
 *
 *
 * @category  vendors
 * @package   fileman
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fileman_DialogWrapper extends core_Plugin
{
    /**
     * @todo Чака за документация...
     */
    public function on_afterRenderDialog($invoker, &$tpl)
    {
        $conf = core_Packs::getConfig('core');
        
        if (strtolower(Request::get('Act')) == 'dialog') {
            Mode::set('wrapper', 'fileman_view_DialogWrapper');
            
            $tabs = cls::get('core_Tabs');
            
            Request::setProtected('callback,bucketId,validUntil');
            
            // Вземаме параметрите от заявката
            $bucketId = Request::get('bucketId', 'int');
            $callback = Request::get('callback', 'identifier');
            $validUntil = Request::get('validUntil', 'datetime');

            // Вземаме кофата
            $Buckets = cls::get('fileman_Buckets');
            
            $this->info = $Buckets->getAddFileInfo($bucketId);
            
            $tpl->prepend("<button type='button' onclick='filemanPicker.close()' class='upload-close'>X</button><div class='dialogTitle'>{$this->info->title}</div>");
            
            $tpl->append('<ul class="fm-limits"><li>' . tr('Макс. размер') . ": {$this->info->maxFileSize}</li>");

            if (empty($this->info->extensions)) {
                $this->info->extensions = '* (' . tr('всички') . ')';
            }
            
            $tpl->append('<li>' . tr('Разширения') . ": {$this->info->extensions}</li></ul>");

            if (!empty($this->info->accept)) {
                $tpl->replace("accept=\"{$this->info->accept}\"", 'ACCEPT');
            }
            
            $tabArr = $this->getTabsArr();
            cls::get('fileman_Files')->invoke('AfterPrepareAddFileTabs', array(&$tabArr, $bucketId));
            if (fileman_Blanks::templates($bucketId, $callback)) {
                $tabArr['fileman_Blanks'] = 'caption=Нов||New,Ctr=fileman_Upload,Act=Dialog';
            }

            $url = array(
                'bucketId' => $bucketId,
                'callback' => $callback,
                'validUntil' => $validUntil);
            
            foreach ($tabArr as $name => $params) {
                $params = arr::make($params);
                $url['Ctr'] = $params['Ctr'];
                $url['Act'] = $params['Act'];
                $url['selectedTab'] = $name;
                
                $title = $params['caption'];
                
                $tabs->TAB($name, $title, $url, $name);
            }

            $tabs->htmlClass = 'filemanUpload';

            $isNew = $invoker instanceof fileman_Upload && Request::get('selectedTab') === 'fileman_Blanks';
            $tpl = $tabs->renderHtml($tpl, $isNew ? 'fileman_Blanks' : $invoker->className);

            // $tpl->prepend('<br>');
            
            $tpl->prepend($this->info->title . ' « ' . $conf->EF_APP_TITLE, 'PAGE_TITLE');
            
            // Сетвама, таба който сме използвали
            static::setLastUploadTab($invoker->className);
            
            // Добавяме клас към бодито
            $tpl->append('dialog-window', 'BODY_CLASS_NAME');
            
            
            $tpl->push('css/dialog.css', 'CSS');
            $tpl->push('css/default-theme.css', 'CSS');
            $tpl->push('fileman/css/filePicker.css', 'CSS', true);
            $tpl->push('js/frameDialog.js', 'JS', true);
            $tpl->push('fileman/js/filePicker.js', 'JS', true);
            
            return true;
        }
    }
    
    
    /**
     * Сетва последно използвания таб
     *
     * @param string $className - Име на класа
     */
    public static function setLastUploadTab($className)
    {
        // Сетваме таба
        Mode::setPermanent('lastUploadTab', $className);
    }
    
    
    /**
     * Връща последно използвания таб
     */
    public static function getLastUploadTab()
    {
        // Взема последно използвания таб
        $lastUploadTab = Mode::get('lastUploadTab');
        
        // Ако няма
        if (!$lastUploadTab) {
            
            // Качването на файлове да е избран
            $lastUploadTab = 'fileman_Upload';
        }

        if ($lastUploadTab === 'minipaint_Editor' || strpos($lastUploadTab, 'fileman_Upload') !== false) {
            $lastUploadTab = 'fileman_Upload';
        }
        
        return $lastUploadTab;
    }
    
    
    /**
     * Прихваща извикването на getActionForAddFile
     * Връща името на екшъна за добавяне на файл
     *
     * @param core_Mvc $mvc
     * @param mixed $res
     */
    public static function on_AfterGetActionForAddFile($mvc, &$res)
    {
        // Ако не е сетнат
        if (!$res) {
            $res = 'Dialog';
        }
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function getTabsArr()
    {
        $tabs = array();

        if (fileman_Upload::haveRightFor('add')) {
            $tabs['fileman_Upload'] = 'caption=Качване,Ctr=fileman_Upload,Act=Dialog';
        }

        // Ако има права за добавяне
        if (fileman_Get::haveRightFor('add')) {
            $tabs['fileman_Get'] = 'caption=От URL,Ctr=fileman_Get,Act=Dialog';
        }
        
        // Ако има права за листване
        if (fileman_Log::haveRightFor('list')) {
            $tabs['fileman_Log'] = 'caption=Последни,Ctr=fileman_Log,Act=Dialog';
        }
        
        return $tabs;
    }
}
