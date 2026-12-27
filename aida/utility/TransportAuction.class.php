<?php


/**
 * Търг за превоз в търговската система от складов документ, с оторизацията на текущия потребител
 *
 * @category  bgerp
 * @package   aida
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_TransportAuction
{
    /**
     * Създава търга. Отказът на търговската система минава с данните си, например възможните видове транспорт
     *
     * @param array $params
     *
     * @return array
     */
    public static function create($params)
    {
        $resolved = aida_utility_Handles::getDocument($params['docHandle'] ?? '');
        if (isset($resolved->error)) {

            return array('error' => $resolved->error, 'reason' => $resolved->reason ?? 'not_found');
        }
        $mvc = $resolved->mvc;
        $rec = $mvc->fetch($resolved->masterId);
        if (!$mvc->hasPlugin('transsrv_plg_CreateAuction')) {

            return array('error' => 'Auctions are created only from shipment orders, receipts and transfers.', 'reason' => 'not_supported');
        }
        if (!$mvc->haveRightFor('createauction', $rec)) {

            return array('error' => 'The document must be a draft, pending or active and the user needs the officer role.', 'reason' => 'no_rights');
        }

        if (trim((string) transsrv_Setup::get('BID_DOMAIN')) === '') {

            return array('error' => 'No auction system URL is set in the transsrv package settings: an administrator must set it.', 'reason' => 'not_available');
        }
        $systemId = self::getBidSystemId();
        if (empty($systemId)) {

            return array('error' => 'The current user has no confirmed authorization to the auction system ' . transsrv_Setup::get('BID_DOMAIN') . ': the user sets it up in their profile (Оторизации). If the company uses another auction system, an administrator must change its URL in the transsrv package settings.', 'reason' => 'no_account');
        }
        $authRec = remote_Authorizations::fetch($systemId);

        $args = array('data' => self::getRemoteAuctionData($mvc, $rec));
        foreach (array('transMode', 'transUnit', 'deliveryTime', 'loadingTime', 'quantity', 'startingPrice') as $fld) {
            if (isset($params[$fld]) && $params[$fld] !== '') {
                $args[$fld] = $params[$fld];
            }
        }

        $res = remote_BgerpDriver::sendQuestion($authRec, 'transbid_Auctions', 'CreateAuction', $args);
        if (!is_array($res)) {

            return array('error' => 'The auction system did not answer: it may be unreachable or without the transbid package, or the answer timed out after the auction was created. Ask the user to check the auction system before trying again.', 'reason' => 'no_answer', 'outcomeUnknown' => true);
        }
        if (empty($res['auctionId'])) {
            $res['error'] = $res['error'] ?? 'The auction system returned no auction.';

            return $res + array('reason' => 'not_created');
        }

        // Търгът съществува и при грешка след записа му
        $url = rtrim($authRec->url, '/') . '/transbid_Auctions/single/' . $res['auctionId'];
        $result = array('auctionNumber' => $res['number'] ?? null, 'url' => $url, 'state' => $res['state'] ?? null, 'warnings' => $res['warnings'] ?? array());
        if (!empty($res['error'])) {
            $result += array('error' => $res['error'], 'reason' => 'incomplete');
        }
        $mvc->logWrite('Създаване на търг', $rec->id);

        return $result;
    }


    /**
     * Оторизацията на потребителя към търговата система
     *
     * По-стара версия няма transsrv_plg_CreateAuction::getBidSystemId(); адресът вече е проверен.
     *
     * @return int|null
     */
    protected static function getBidSystemId()
    {
        if (method_exists('transsrv_plg_CreateAuction', 'getBidSystemId')) {

            return transsrv_plg_CreateAuction::getBidSystemId();
        }

        return remote_Authorizations::getSystemId(trim((string) transsrv_Setup::get('BID_DOMAIN')));
    }


    /**
     * Данните за търга, които се пращат към търговата система
     *
     * По-стара версия няма transsrv_plg_CreateAuction::getRemoteAuctionData(), а в неговия код
     * домейнът се реже със str_replace, което от CLI изяжда наклонените черти.
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return array
     */
    protected static function getRemoteAuctionData($mvc, $rec)
    {
        if (method_exists('transsrv_plg_CreateAuction', 'getRemoteAuctionData')) {

            return transsrv_plg_CreateAuction::getRemoteAuctionData($mvc, $rec);
        }

        $d = $mvc->getAuctionData($rec);
        $selfUrl = core_App::getSelfURL();
        $d['ourReffDomainUrl'] = substr($selfUrl, 0, strlen($selfUrl) - strlen($_SERVER['REQUEST_URI'] ?? ''));

        return $d;
    }
}
