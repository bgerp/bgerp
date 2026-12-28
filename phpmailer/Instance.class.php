<?php


/**
 * Клас от EF, който агрегира PHP Mailer Lite
 *
 *
 * @category  vendors
 * @package   phpmailer
 *
 * @author    Milen Georgiev <milen@download.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class phpmailer_Instance extends core_BaseClass
{
    /**
     * Инициализиране на обекта
     */
    public function init($params = array())
    {
        $conf = core_Packs::getConfig('phpmailer');
        
        // Зареждаме phpmailer-а за избраната версия
        $pmlVersion = $conf->PML_VERSION;
        if (version_compare($pmlVersion, '6.0.0', '>=')) {
            // PHPMailer 6.x/7.x — без PHPMailerAutoload.php
            require_once $pmlVersion . '/Exception.php';
            require_once $pmlVersion . '/PHPMailer.php';
            require_once $pmlVersion . '/SMTP.php';
            $PML = new PHPMailer\PHPMailer\PHPMailer();
        } else {
            // PHPMailer 5.x — стария начин
            require_once $pmlVersion . '/PHPMailerAutoload.php';
            $PML = new PHPMailer();
        }
        
        // PHPMailer 5.2.8 не поддържа SMTPOptions.
        if (property_exists($PML, 'SMTPOptions')) {
            $PML->SMTPOptions = array(
                'ssl' => array(
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                )
            );
        }
        
        //TODO: да се сложи в конфигурацията?
        
        // Задаваме стойностите от конфигурацията
        $PML->Mailer = $conf->PML_MAILER;
        $PML->CharSet = $conf->PML_CHARSET;
        
        //      $PML->Encoding  = PML_ENCODING;
        $PML->From = $conf->PML_FROM_EMAIL;
        $PML->FromName = $conf->PML_FROM_NAME;
        $PML->Sendmail = $conf->SENDMAIL_PATH;
        $PML->Host = $conf->PML_HOST;
        $PML->Port = $conf->PML_PORT;
        // Стойността "FALSE" от enum е непразен низ и при обикновено преобразуване е true.
        $PML->SMTPAuth = filter_var($conf->PML_SMTPAUTH ?? false, FILTER_VALIDATE_BOOLEAN);
        $PML->SMTPSecure = $conf->PML_SMTPSECURE;
        $PML->Username = $conf->PML_USERNAME;
        $PML->Password = $conf->PML_PASSWORD;
        
        if (strpos($PML->From, '.') === false) {
            $PML->From .= '.com';
        }

        if (!is_array($params)) {
            $params = [];
        }

        if (!empty($params['emailTo'])) {
            list($user, $domain) = explode('@', $params['emailTo']);
            if ($domain && getmxrr($domain, $mxhosts, $mx_weight)) {
                if (countR($mxhosts) && empty($params['Host'])) {
                    $params['Host'] = $mxhosts[0];
                    $params['SMTPAuth'] = false;
                    $params['SMTPSecure'] = false;
                    $params['XMailer'] = 'bgERP direct SMTP';
                    $params['Mailer'] = 'smtp';
                }
            }
            unset($params['emailTo']);
        }
        
        // Добавяме динамичните параметри, които могат да
        // "препокрият" зададените конфигурационни стойности
        if (countR($params)) {
            foreach ($params as $name => $value) {
                $PML->{$name} = $value;
            }
        }
        
        // Тестовата инсталация не праща писма: адресът не съществува и send() връща грешка
        if (defined('DEV_SERVER') && (DEV_SERVER === true)) {
            $PML->Mailer = 'smtp';
            $PML->Host = 'dev-server.invalid';
            $PML->SMTPAuth = false;
            $PML->Username = $PML->Password = '';
        }
        
        // Връщаме създадения обект
        return $PML;
    }
}
