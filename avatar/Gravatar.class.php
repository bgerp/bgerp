<?php


/**
 * Клас 'avatar_Register' - Регистър на аватарите
 *
 * Поддържа информация за аватарите на вътрешни и външни лица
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
class avatar_Gravatar extends core_Manager
{
    /**
     * Заглавие на модула
     */
    public $title = 'Аватари от Gravatar';
    
    
    /**
     * Списък плъгини за зареждане
     */
    public $loadList = 'plg_Created';
    
    
    /**
     * Връща URL към аватара на посочения имейл
     *
     * @param string $email
     * @param int    $width
     * @param bool   $haveInitials - дали <img> елементът носи инициали от avatar_Plugin::getInitialsAttr()
     *
     * @return string
     */
    public static function getUrl($email, $width = 100, $haveInitials = false)
    {
        $md5 = md5(strtolower(trim($email ?? '')));

        $iconType = avatar_Setup::get('DEFAULT_ICON_TYPE');
        if ($iconType == 'initials') {
            // Gravatar няма такъв тип. Където инициалите не могат да се покажат, остава неутрална икона
            $iconType = self::showInitials($haveInitials) ? '404' : 'mp';
        }

        $imgUrl = "https://www.gravatar.com/avatar/{$md5}?d={$iconType}&s={$width}";

        $thumb = new thumb_Img(array($imgUrl, $width, $width, 'url', 'default' => self::getDefaultImage(false, $haveInitials)));
        
        return $thumb->getUrl();
    }


    /**
     * Дали липсващата снимка да се замени с инициалите от името
     */
    private static function showInitials($haveInitials)
    {
        if (!$haveInitials || avatar_Setup::get('DEFAULT_ICON_TYPE') != 'initials') {

            return false;
        }

        if (core_page_Wrapper::isInternalV2()) {

            return true;
        }

        // Партньорският портал ползва същия скрипт, но публичните страници, които партньорът разглежда - не
        $ctr = cls::getClassName(Request::get('Ctr'));

        return $ctr && cls::load($ctr, true) && is_subclass_of($ctr, 'core_BaseClass')
            && cms_ExternalWrapper::isPartnerPortalV2(cls::get($ctr));
    }


    /**
     * Връща изображението, което ще се използва по подразбиране
     *
     * @param bool $sbf
     * @param bool $haveInitials - дали <img> елементът носи инициали
     *
     * @return mixed|string
     */
    public static function getDefaultImage($sbf = false, $haveInitials = false)
    {
        // Прозрачният пиксел се заменя с инициалите в js/modernV2.js
        if (self::showInitials($haveInitials)) {

            return $sbf ? sbf('img/1x1.gif', '') : 'img/1x1.gif';
        }

        $defImage = avatar_Setup::get('NO_IMAGE_ICON');

        if (!$defImage) {
            $defImage = 'img/noimage120.gif';
            if ($sbf) {
                $defImage = sbf($defImage);
            }
        } else {
            if ($sbf) {
                $defImage = fileman_Download::getDownloadUrl($defImage, 100, 'handler', false);
            }
        }

        return $defImage;
    }

    
    /**
     * @todo Чака за документация...
     */
    public function act_Avatarco()
    {
        expect($name = Request::get('name', 'identifier'));
        
        expect($width = Request::get('width', 'int'));
        
        $av = cls::get('avatar_Avatarco');
        
        $av->init($name, $width);
        
        $av->showPicture();
        
        die;
    }
}
