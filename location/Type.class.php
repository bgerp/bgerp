<?php


cls::load('type_Varchar');


/**
 * Пътя до външния код за изчертаване на карти
 */
defIfNot('GMAP3_VERSION', '6.0');


/**
 * Клас 'location_Type' -
 *
 *
 * @category  vendors
 * @package   location
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 * @todo:     Да се документира този клас
 */
class location_Type extends type_Varchar
{
    /**
     * Празната стойност има смисъл на NULL
     */
    public $nullIfEmpty = true;
    
    
    /**
     * Параметър определящ максималната широчина на полето
     */
    public $maxFieldSize = 30;
    
    
    /**
     * Инициализиране на обекта
     */
    public function init($params = array())
    {
        parent::init($params);
        
        setIfNot($this->params['regexp'], '/^(-?\d{1,2}\.?\d{0,6}),(-?\d{1,3}\.?\d{0,6})$/');
    }
    
    
    /**
     * @todo Чака за документация...
     */
    public function renderInput_($name, $value = '', &$attr = array())
    {
        $attr['class'] = ($attr['class'] ?? '') . ' lnglat';
        
        if (empty($attr['id'])) {
            if (empty($attr['name'])) {
                $attr['name'] = 'lnglat';
            }
            ht::setUniqId($attr);
        }
        
        $stopGeolocation = false;
        
        if (!$value) {
            if (!($value = ($this->params['default'] ?? null))) {
                $conf = core_Packs::getConfig('location');
                $value = $conf->LOCATION_DEFAULT_REGION;
            }
        } else {
            $stopGeolocation = true;
        }
        
        if (($this->params['geolocation'] ?? null) == 'mobile' && !Mode::is('screenMode', 'narrow')) {
            $stopGeolocation = true;
        }
        
        $tpl = parent::createInput($name, $value, $attr);
        
        $conf = core_Packs::getConfig('google');
        $apiKey = $conf->GOOGLE_API_KEY;

        $keyString = '';
        if (isset($apiKey) && $apiKey != '') {
            $keyString = "key={$apiKey}&";
        }

        $tpl->appendOnce("\n<script type=\"text/javascript\" src=\"https://maps.google.com/maps/api/js?" . $keyString . 'language=' . core_Lg::getCurrent() . '"></script>', 'HEAD', true);
        
        $Lg = cls::get('core_Lg');
        
        if ($Lg->getCurrent() == 'bg') {
            $tpl->push('location/js/jquery.locationpicker-bg.js', 'JS');
        } else {
            $tpl->push('location/js/jquery.locationpicker.js', 'JS');
        }
        
        jquery_Jquery::run($tpl, '$(".location-input input").locationPicker();', true);
        
        $tpl->prepend("<div class='location-input'>");
        $tpl->append('</div>');
        
        if (!$stopGeolocation && ($this->params['geolocation'] ?? null)) {
            jquery_Jquery::run($tpl, "getEO().setPosition('{$attr['id']}');");
        }
        
        return $tpl;
    }
    
    
    public function toVerbal_($value)
    {
        $coords = explode(',', (string) $value);
        
        static $n;
        
        if (!$n) {
            $n = 0;
        }
        
        $n++;
        
        $id = 'map' . $n;
        
        setIfNot($width, $this->params['width'] ?? null, 400);
        setIfNot($height, $this->params['height'] ?? null, 400);
        
        $conf = core_Packs::getConfig('google');
        $apiKey = $conf->GOOGLE_API_KEY;

        $keyString = '';
        if (isset($apiKey) && $apiKey != '') {
            $keyString = "key={$apiKey}&";
        }
        $conf = core_Packs::getConfig('location');

        $res = new ET("<div class='location-map'><div style='width:{$width}px;height:{$height}px;' id=\"{$id}\"></div></div>");
        
        $res->appendOnce("\n<script type=\"text/javascript\" src=\"https://maps.google.com/maps/api/js?". $keyString. 'language=' . core_Lg::getCurrent() . '"></script>', 'HEAD', true);
        
        $res->push('location/' .  $conf->LOCATION_GMAP3_VERSION . '/gmap3.js', 'JS');
        
        // 7.2 е с друг API и гърми, ако елементът го няма
        if (version_compare($conf->LOCATION_GMAP3_VERSION, '7', '>=')) {
            $js = "\$('#{$id}').gmap3({center: [{$value}], zoom: 14}).marker({position: [{$value}]});";
        } else {
            $js = "\$('#{$id}').gmap3(
                          {
						    marker:{
						      latLng: [{$value}]
						    },
						    map:{
						      options:{
						        zoom: 14,
						         center: [{$value}]
						      }
						    }
						  });";
        }
        // Без заредения скрипт на Google Maps (блокиран при посетителя) картата не се показва
        jquery_Jquery::run($res, "if (typeof google !== 'undefined' && \$('#{$id}').length) { {$js} }");
        
        return $res;
    }
}
