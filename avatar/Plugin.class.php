<?php


/**
 * Клас 'avatar_Plugin' -
 *
 *
 * @category  vendors
 * @package   avatar
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2014 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class avatar_Plugin extends core_Plugin
{
    /**
     * Извиква се след описанието на модела
     */
    public function on_AfterDescription(&$mvc)
    {
        if (!isset($mvc->fields['avatar'])) {
            $mvc->FLD('avatar', 'fileman_FileType(bucket=Avatars)', 'caption=Лице->Аватар,after=email');
        }
    }
    
    
    /**
     * Извиква се преди извличането на вербална стойност за поле от запис
     */
    public function on_BeforeGetVerbal($mvc, &$avatar, $rec, $field)
    {
        if ($field == 'avatar') {
            $avatar = self::getImg($rec->id);
            
            return false;
        }
    }
    
    
    /**
     * Извиква се след подготовката на колоните ($data->listFields)
     */
    public function on_AfterPrepareListFields($mvc, $data)
    {
        $data->listFields = array('avatar' => 'Аватар') + $data->listFields;
    }
    
    
    /**
     * Връща html <img> елемент, отговарящ на аватара на потребителя
     */
    public static function getImg($userId, $email = null, $width = null, $minHeight = null)
    {
        if (!$width) {
            $width = Mode::is('screenMode', 'narrow') ? 60 : 100;
        }
        
        $attr = array();

        if (!$minHeight) {
            $minHeight = $width;
        }
        $attr['style'] = "width: {$width}px; min-height: {$minHeight}px";
        
        if ($userId > 0) {
            $userRec = core_Users::fetch($userId);
            $attr += self::getInitialsAttr($userRec->names ?? $userRec->nick ?? '');
        }
        $haveInitials = !empty($attr['data-avatar-initials']);
        $attr['src'] = self::getUrl($userId, $email, $width, $haveInitials);
        
        // За малките аватари браузърът избира според текущия екран и увеличението,
        // дори когато още нямаме devicePixelRatio или той се е променил.
        $compactAvatar = $userId > 0 && $width <= 60 && !Mode::isReadOnly()
            && core_page_Wrapper::getInternalTheme() === 'core_page_InternalV2';
        if ($compactAvatar || log_Browsers::isRetina()) {
            $urlX2 = self::getUrl($userId, $email, $width * 2, $haveInitials);
            $attr['srcset'] = "{$urlX2} 2x";
            if ($compactAvatar) {
                $urlX4 = self::getUrl($userId, $email, $width * 4, $haveInitials);
                $attr['srcset'] .= ", {$urlX4} 4x";
            }
        }
        
        $attr['alt'] = '';
        unset($attr['baseName']);
        
        unset($attr['isAbsolute']);
        
        $img = ht::createElement('img', $attr);
        
        return $img;
    }


    /**
     * Инициали за заместване на незаредена снимка в съвременната тема.
     */
    public static function getInitialsAttr($names)
    {
        if (!$names || core_page_Wrapper::getInternalTheme() !== 'core_page_InternalV2') {
            return array();
        }

        $parts = str::parsePersonName($names);
        $initials = mb_substr($parts['first'] ?? '', 0, 1) . mb_substr($parts['last'] ?? '', 0, 1);

        return $initials !== '' ? array('data-avatar-initials' => mb_strtoupper($initials)) : array();
    }
    
    
    /**
     * Връща URL към аватара с посочените параметри
     */
    public static function getUrl($userId, $email = null, $width = null, $haveInitials = false)
    {
        $imgUrl = null;
        if ($userId < 0) {
            // Ако става дума за системния потребител
            $imgUrl = sbf('img/100/system.png', '');
        } elseif ($userId > 0) {
            // Ако се търси аватара на потребител на системата
            $userRec = core_Users::fetch($userId);
            
            if (!empty($userRec->avatar)) {
                $key = md5($userId . '@/@' . EF_SALT) . "_{$width}.png";
                $imgInst = new thumb_Img(array($userRec->avatar, $width, round($width * 1.5), 'fileman', 'isAbsolute' => false, 'mode' => 'small-no-change', 'verbalName' => $key));
                $imgUrl = $imgInst->getUrl('forced');
            } else {
                $imgUrl = avatar_Gravatar::getUrl($userRec->email ?? '', $width, $haveInitials);
            }
        } elseif ($email = strtolower(trim($email ?? ''))) {
            $imgUrl = avatar_Gravatar::getUrl($email, $width);
        }
        
        if (empty($imgUrl)) {
            $imgUrl = sbf('img/100/noavatar.png', '');
        }
        
        return $imgUrl;
    }
    
    
    /**
     * Изпълнява се след създаване на формата за добавяне/редактиране
     */
    public static function on_AfterPrepareEditForm($mvc, $data)
    {
        // При добавяне на първия потребител в core_Users
        if (($mvc->className == 'core_Users') && (!$mvc->fetch('1=1'))) {
            
            // Да не се показва полето за аватар
            $data->form->setField('avatar', 'input=none');
        }
    }
}
