<?php


/**
 * Проверки на прогнозата в порталния календар
 *
 * @category  bgerp
 * @package   bgerp
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class bgerp_tests_drivers_Calendar extends unit_Class
{
    public function test_ForecastTemperatures()
    {
        $cases = array(
            array(1, 10, '1.0~10.0°C'),
            array('-12.36', 3.14, '-12.4~3.1°C'),
            array(-0.02, 0, '0.0~0.0°C'),
            array(null, 5.95, '-~6.0°C'),
        );
        foreach ($cases as list($low, $high, $expected)) {
            $forecast = (object) array('low' => $low, 'high' => $high);
            $html = bgerp_drivers_Calendar::renderForecast($forecast, 'forecast.png');
            ut::expectEqual(strip_tags($html), $expected);
        }
    }
}
