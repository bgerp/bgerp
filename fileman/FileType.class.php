<?php


cls::load('fileman_Setup');


/**
 * Клас 'fileman_FileType' -
 *
 *
 * @category  bgerp
 * @package   fileman
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2019 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @todo:     Да се документира този клас
 */
class fileman_FileType extends type_Varchar
{
    // Еднакъв край на името при отваряне на формата и при избор на нов файл.
    const NAME_TAIL_LENGTH = 9;


    /**
     * Дължина на полето в mySql таблица
     */
    public $dbFieldLen = FILEMAN_HANDLER_LEN;


    /** Включва и файлове, записани програмно извън документите. */
    public function toMysql($value, $db, $notNull, $defValue)
    {
        fileman_UploadUndo::claim($value);

        return parent::toMysql($value, $db, $notNull, $defValue);
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function toVerbal($fh)
    {
        if (!$fh) {
            
            return '';
        }

        if(Mode::is('printLabel')) return $fh;

        return fileman_Files::getLink($fh);
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function renderInput_($name, $value = '', &$attr = array())
    {
        $fileName = null;
        $html = null;
        if ($value) {
            $fileName = fileman_Files::fetchByFh($value, 'name');
        }
        
        unset($attr['ondblclick']);
        
        $attrInp = $attr;
        $attrInp['id'] = $name . '_file_name_id';
        $attrInp['style'] = 'font-weight:bold;';
        
        if ($fileName) {
            $crossImg = '<img src=' . sbf('img/16/delete.png') . ' align="absmiddle" title="' . tr('Премахване на файла') . '" alt="">';
            $link = Mode::is('printLabel') ? $value : fileman_Files::getLink($value, null, null, true);
            $html = $link . "<a style=\"color:red;\" href=\"javascript:void(0)\" onclick=\"unsetInputFile('" . $name . "')\">" . $crossImg . '</a>';
        }
        
        $tpl = ht::createElement('span', $attrInp, $html, true);
        
        $tpl->append("<input name='{$name}' value='{$value}' id='{$name}_id' type='hidden'>");
        
        $focus = ($this->params['focus'] ?? null) != 'none' ? 'focus' : '';
        self::wrapInput($tpl, $this->params['bucket'], 'setInputFile' . $name, $focus, 'Добавяне или промяна на файл');

        $this->addJavascript($tpl, $name);
        
        return $tpl;
    }


    /** Бутонът остава до името и при тесни полета. */
    public static function wrapInput($tpl, $bucket, $callback, $class, $title)
    {
        $bucketId = fileman_Buckets::fetchByName($bucket);
        expect($bucketId, 'Очаква се валидна кофа', $bucket);
        $tpl->prepend(cls::get('fileman_Files')->makeBtnToAddFile('+', $bucketId, $callback, array('class' => 'noicon ' . $class, 'title' => $title)));
        $tpl->prepend("<span class='fm-file-field'>");
        $tpl->append('</span>');
    }


    /**
     * @todo Чака за документация...
     */
    public function addJavascript($tpl, $name)
    {
        self::addDownloadLinkScript($tpl);
        $tpl->appendOnce("
            function setInputFile(name, fh, fName) {
                var divFileName = document.getElementById(name + '_file_name_id');
                var crossImg = '<img src=" . sbf('img/16/delete.png') . " align=\"absmiddle\" alt=\"\">';
                divFileName.innerHTML = getDownloadLink(fName, fh) + 
                '<a style=\"color:red;\" href=\"javascript:void(0)\" onclick=\"unsetInputFile(\'' + name + '\')\">' + crossImg + '</a>';

                var inputFileHnd = document.getElementById(name + '_id');
                inputFileHnd.value = fh;
            }

        ", 'SCRIPTS');
        
        $tpl->appendOnce("
            function unsetInputFile(name) {
                var divFileName = document.getElementById(name + '_file_name_id');
                divFileName.innerHTML = '';

                var inputFileHnd = document.getElementById(name + '_id');
                inputFileHnd.value = '';
            }
        ", 'SCRIPTS');
        
        $tpl->appendOnce("
            function setInputFile{$name}(fh, fName)
            {
                return setInputFile('{$name}', fh, fName);
            }
        ", 'SCRIPTS');

        $tpl->appendOnce("var focusElements = document.getElementsByClassName('focus'); if (focusElements && focusElements.length) { focusElements[0].focus(); } ", 'SCRIPTS');
    }


    /** Името е текст и в двата вида файлови полета. */
    public static function addDownloadLinkScript($tpl)
    {
        $url = toUrl(array('fileman_Download', 'Download', 'fh' => 'FILEHANDLE'));
        $tpl->appendOnce("
            function getDownloadLink(fName, fh) {
                var link = document.createElement('a');
                link.href = " . json_encode($url, JSON_HEX_TAG) . ".replace('FILEHANDLE', encodeURIComponent(fh));
                link.target = '_blank';
                link.className = 'fm-file-name';
                link.title = fName;
                var chars = Array.from(fName);
                var tail = -" . self::NAME_TAIL_LENGTH . ";
                var start = document.createElement('span');
                start.textContent = chars.slice(0, tail).join('');
                link.append(start, chars.slice(tail).join(''));
                return link.outerHTML;
            }
        ", 'SCRIPTS');
    }
    
    
    /**
     * 
     * 
     * @param string $value
     * 
     * @see core_Type::isValid()
     */
    public function isValid($value)
    {
        $res = parent::isValid($value);
        
        if (!empty($this->params['allowedExtensions']) && $value) {
            setIfNot($res, array());
            
            $eArr = explode('|', strtolower($this->params['allowedExtensions']));
            
            $eArr = arr::make($eArr, true);
            
            $fRec = fileman::fetchByFh($value);
            
            $ext = fileman::getExt($fRec->name ?? '');
            if (!isset($eArr[$ext])) {
                $res['error'] = "Разширението на файла не е в допустимите|*: " . implode(', ', $eArr);
                
                if ($res['error']) {
                    $this->error = $res['error'];
                }
            }
        }
        
        if ($value !== null) {
            
            return $res;
        }
    }
}
