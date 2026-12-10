<?php




/**
 * Пращане на SMSи от smsapi
 *
 * @category  vendors
 * @package   mobio
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */

class smsapi_SMS extends core_Manager
{
    /**
     * Кой има право да чете?
     */
    public $canRead = 'no_one';
    
    
    /**
     * Кой има право да променя?
     */
    public $canEdit = 'no_one';
    
    
    /**
     * Кой има право да добавя?
     */
    public $canAdd = 'no_one';
    
    
    /**
     * Кой има право да го види?
     */
    public $canView = 'no_one';
    
    
    /**
     * Кой може да го разглежда?
     */
    public $canList = 'no_one';
    
    
    /**
     * Кой има право да го изтрие?
     */
    public $canDelete = 'no_one';
    
    
    /**
     * Интерфейсния клас за изпращане на SMS
     */
    public $interfaces = 'callcenter_SentSMSIntf';
    
    
    public $title = 'SMSAPI';
    
    
    /**
     * Интерфейсен метод за изпращане на SMS' и
     *
     * @param string $number  - Номера на получателя
     * @param string $message - Текста на съобщението
     * @param string $sender  - От кого се изпраща съобщението
     *
     * @return array $nRes - Масив с информация, дали е получено
     *               $res['sendStatus'] string - Статус на изпращането - received, sended, receiveError, sendError, pending
     *               $nRes['uid'] string - Уникалното id на съобщението
     *               $nRes['msg'] - Статуса
     */
    public function sendSMS($number, $message, $sender)
    {
        return $this->sendCampaignSMS($number, $message, $sender, null);
    }


    /**
     * При посочена кампания SMSAPI пази номера от повторно подаване за 24 часа.
     */
    public function sendCampaignSMS($number, $message, $sender, $campaign)
    {
        // Конфигурацията на модула
        $conf = core_Packs::getConfig('smsapi');
        
        // Масива, който ще връщаме
        $nRes = array();
        
        // Ако константата за УРЛ-то е зададена
        if ($conf->SMSAPI_URL != '' && $conf->SMSAPI_TOKEN != '') {
            $number = self::prepareNumberStr($number);
            
            $params = array(
                'to'            => $number,     //destination number
                'from'          => '1511',
                'message'       => $message,    //message content
                'format'        => 'json',
            );
            if ($campaign !== null) {
                $params['idx'] = hash_hmac('sha256', $campaign . '|' . $number, EF_SALT);
                $params['check_idx'] = 1;
            }
            
            if (!empty($conf->SMSAPI_NOTIFY_URL)) {
                $params['notify_url'] = $conf->SMSAPI_NOTIFY_URL;
            }
            
            $c = curl_init();
            curl_setopt($c, CURLOPT_URL, $conf->SMSAPI_URL);
            curl_setopt($c, CURLOPT_POST, true);
            curl_setopt($c, CURLOPT_POSTFIELDS, $params);
            curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($c, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($c, CURLOPT_TIMEOUT, 20);
            curl_setopt($c, CURLOPT_HTTPHEADER, array(
                "Authorization: Bearer {$conf->SMSAPI_TOKEN}"
            ));
            
            $res = curl_exec($c);

            $http_status = curl_getinfo($c, CURLINFO_HTTP_CODE);
            
            curl_close($c);
            
            $res = is_string($res) ? json_decode($res) : null;
            $item = $res->list[0] ?? null;
            if ($campaign !== null && (int) ($res->error ?? 0) === 53) {
                $nRes['sendStatus'] = 'pending';
                $nRes['msg'] = '|SMSAPI вече е регистрирала този номер за кампанията';
            } elseif (isset($res->error)) {
                $nRes['sendStatus'] = 'sendError';
                $nRes['msg'] = '|SMSAPI отказа съобщението. Код|*: ' . (int) $res->error;
                self::logWarning('SMSAPI отказа съобщението. Код: ' . (int) $res->error);
            } elseif ($http_status != 200 || empty($item->id) || empty($item->status)) {
                $nRes['sendStatus'] = 'sendError';
                $nRes['msg'] = '|Няма потвърждение от SMSAPI. Проверете отчета при доставчика преди повторение';
                self::logWarning('Няма потвърждение от SMSAPI. HTTP: ' . $http_status);
            } else {
                $nRes['sendStatus'] = self::getLocalStatus($item->status);
                $nRes['uid'] = $item->id;
                $nRes['msg'] = '|Статус от SMSAPI|*: ' . core_Type::escape($item->status);
            }
        } else {
            // Сетваме грешки
            $nRes['sendStatus'] = 'sendError';
            $nRes['msg'] = "|Липсва token или URL";
            
            // Записваме в лога
            self::logAlert("Липсва token или URL");
        }
        
        return $nRes;
    }
    
    
    /**
     * Интерфейсен метод, който връща масив с настройките за услугата
     *
     * @return array $paramsArr
     *               enum $paramsArr['utf8'] - no|yes - Дали поддържа UTF-8
     *               integer $paramsArr['maxStrLen'] - Максималната дължина на стринга
     *               string $paramsArr['allowedUserNames'] - Масив с позволените имена за изпращач
     */
    public function getParams()
    {
        $conf = core_Packs::getConfig('smsapi');
        $paramsArr = array();
        $paramsArr['utf8'] = $conf->SMSAPI_SUPPORT_UTF8;
        $paramsArr['maxStrLen'] = $conf->SMSAPI_MAX_STRING_LEN;
        $paramsArr['allowedUserNames'] = arr::make($conf->SMSAPI_ALLOWED_USER_NAMES, true);
        
        return $paramsArr;
    }
    
    
    /**
     * Инрерфейсен метод
     * Подготвя номера на получателя
     *
     * @param string $number
     *
     * @return string
     */
    protected static function prepareNumberStr($number)
    {
        $number = drdata_PhoneType::getNumberStr($number, 0, '');
        
        return $number;
    }
    
    
    /**
     * Инрерфейсен метод
     * Връща статуса на съобщението от съоветната услуга
     *
     * @see callcenter_SentSMSIntf
     *
     * @param string $uid
     *
     * @return
     */
    public function getStatus($uid)
    {
    }


    protected static function getLocalStatus($code)
    {
        switch ($code) {
            case 'SENT':
            case 'ACCEPTED':
                return 'sended';
            case 'DELIVERED':
                return 'received';
            case 'QUEUE':
                return 'pending';
            case 'UNDELIVERED':
            case 'EXPIRED':
            case 'REJECTED':
                return 'receiveError';
            default:
                return 'sendError';
        }
    }
    
    
    /**
     * Отбелязване на статуса на съобщенито
     * Извиква се от външната програма след промяна на статуса на SMS'а
     */
    public function act_Delivery()
    {
        // Вземаме променливите
        $ids = explode(',', Request::get('MsgId', 'varchar') ?? '');
        $codes = explode(',', Request::get('status_name', 'varchar') ?? '');
        $times = explode(',', Request::get('donedate', 'varchar') ?: (Request::get('sent_at', 'varchar') ?? ''));
        $classId = $this->getClassId();
        foreach ($ids as $i => $uid) {
            if (!$uid || empty($codes[$i])) {
                continue;
            }
            $time = $times[$i] ?? '';
            $timestamp = ctype_digit($time) ? (int) $time : null;
            try {
                callcenter_SMS::update($classId, $uid, self::getLocalStatus($codes[$i]), $timestamp);
            } catch (core_exception_Expect $e) {
                reportException($e);
                self::logErr('Грешка при обновяване на статуса от SMSAPI: ' . $uid);
            }
        }
        
        die('OK');
    }
}
