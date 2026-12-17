<?php


/**
 * Клас 'gdocs_Plugin'
 *
 * Плъгин за добавяне на бутона за преглед на документи в google docs
 * Разширения: doc,docx,xls,xlsx,ppt,pptx,pdf,pages,ai,tiff,dxf,svg,eps,ps,ttf,xps,zip,rar
 *
 * @category  vendors
 * @package   gdocs
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class gdocs_Plugin extends core_Plugin
{
    /**
     * Добавя бутон за разглеждане на документи
     */
    public function on_AfterPrepareSingleToolbar($mvc, &$res, &$data)
    {
        $rec = $data->rec ?? null;
        $toolbar = $data->toolbar ?? null;
        if (is_object($rec) && $toolbar && $mvc->haveRightFor('single', $rec)) {
            try {
                //Разширението на файла
                $ext = fileman_Files::getExt($rec->name ?? '');
                
                if (in_array($ext, arr::make('doc,docx,xls,xlsx,ppt,pptx,pdf,pages,ai,tiff,dxf,svg,eps,ps,ttf,xps,zip,rar,pps,odt,ods,odp,sxw,sxc,sxi,wpd,rtf,csv,tsv'))) {
                    $downloadUrl = fileman_Download::getDownloadUrl($rec->fileHnd ?? '', 1);
                    if (!$downloadUrl) {
                        return;
                    }
                    $url = 'https://docs.google.com/viewer?url=' . rawurlencode($downloadUrl);
                    
                    // Щом файлът се отваря в Euro-Office, Google Docs е в скритото меню
                    $row = (core_Packs::isInstalled('eurooffice') && eurooffice_Sessions::canOpen($rec)) ? 2 : 1;
                    
                    // Добавяме бутона
                    $toolbar->addBtn(
                        'Отвори',
                        $url,
                        "id='btn-gdocs', checkPrivateHost, ef_icon=gdocs/img/drive.png, title=Разглеждане с GOOGLE DOCS",
                        array('target' => '_blank', 'order' => '20', 'row' => $row)
                    );
                }
            } catch (core_Exception_Expect $expect) {
            }
        }
    }
    
    
    /**
     * Ембедва URL-то от параметрите в iframe
     *
     * @param array $params
     *
     * @return mixed
     */
    public static function getOembedRes($params)
    {
        $url = $params['url'] ?? '';
        
        if ($editPos = strripos($url, '/edit')) {
            $editLen = 5;
            $url = trim($url);
            $replaceEdit = false;
            if (($editPos + $editLen) == strlen($url)) {
                $replaceEdit = true;
            } else {
                $afterEdit = $url[$editLen + $editPos];
                if ($afterEdit == '?' || $afterEdit == '/') {
                    $replaceEdit = true;
                }
            }
            
            if ($replaceEdit) {
                if (stripos($url, '/presentation/')) {
                    $url = substr_replace($url, '/pub', $editPos, $editLen);
                }
            }
        }
        
        // Ако е презентация, трябва да се промени линка
        $isForm = strpos($url, '/forms/');
        if (strpos($url, '/presentation/')) {
            $url = str_replace('/pub', '/embed', $url);
        } elseif (strpos($url, '/drawings/') || strpos($url, '/file/') || $isForm) {
            $urlArr = parse_url($url);
            if (!is_array($urlArr)) {
                $urlArr = array();
            }
            
            $urlPathArr = explode('/', $urlArr['path'] ?? '');
            
            $lastElementOfArray = array_slice($urlPathArr, -1, 1, true);
            
            $lastKey = key($lastElementOfArray);
            
            $lastKeyName = $isForm ? 'viewform' : 'preview';
            
            if ((($lastKey == 4) || ($lastKey == 5)) && (
                    ($urlPathArr[$lastKey] == 'preview') ||
                    ($urlPathArr[$lastKey] == 'edit') ||
                    ($urlPathArr[$lastKey] == 'view') ||
                    ($urlPathArr[$lastKey] == 'viewform') ||
                    ($urlPathArr[$lastKey] == 'prefill') ||
                    ($urlPathArr[$lastKey] == 'pub') ||
                    ($urlPathArr[$lastKey] == 'share')
            
            )
                ) {
                $urlPathArr[$lastKey] = $lastKeyName;
            } else {
                $urlPathArr[] = $lastKeyName;
            }
            
            $urlArr['path'] = implode('/', $urlPathArr);
            
            $url = $urlArr['scheme'] ?? '';
            if ($url) {
                $url .= '://';
            }
            
            $url .= $urlArr['host'] ?? '';
            $url .= $urlArr['path'];
        } else {
            
            // Добавяме необходимите параметри
            $url = core_Url::change($url, array('widget' => 'true', 'embedded' => 'true'));
        }
        
        $conf = core_Packs::getConfig('gdocs');
        
        $width = $params['width'] ?? $conf->GDOCS_DEFAULT_WIDTH;
        $height = $params['height'] ?? $conf->GDOCS_DEFAULT_HEIGHT;
        
        // Резултатния HTML
        $res['html'] = "<iframe src='{$url}' frameborder='0' width='{$width}' height='{$height}' allowfullscreen='true' mozallowfullscreen='true' webkitallowfullscreen='true'></iframe>";
        
        // Колко време да се кешира
        $res['cache_age'] = $params['cache_age'] ?? null;
        
        // Ако трябва да се връща като JSON
        if (($params['format'] ?? null) == 'json') {
            $res = json_encode($res);
        }
        
        return $res;
    }
}
