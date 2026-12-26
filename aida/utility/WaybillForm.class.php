<?php


/**
 * Формата за товарителница към куриер (cond_CourierApiIntf): попълване, изчисляване, изпращане и отказване
 * през драйвера и store_plg_CourierApiShipment - същия път като бутона на документа.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_WaybillForm extends aida_utility_FormSimulation
{
    /**
     * Контекст в токените за опции: bol:<хендъл на документа>
     */
    const CONTEXT_PREFIX = 'bol:';


    /**
     * Документът и куриерското му API, ако потребителят може да изпраща товарителница от него.
     * С $courier се смята с друг куриер само в паметта: документът не се променя
     *
     * @param string      $docHandle
     * @param string|null $courier   заглавие на куриер (напр. Speedy, CVC) вместо избрания в документа
     *
     * @return object {mvc, rec, Driver, handle, courier, courierOverride} | {error, reason}
     */
    public static function resolve($docHandle, $courier = null)
    {
        $resolved = aida_utility_Handles::getDocument($docHandle);
        if (isset($resolved->error)) {

            return $resolved;
        }

        $mvc = $resolved->mvc;
        $rec = $mvc->fetch($resolved->masterId);
        if (!$mvc->hasPlugin('store_plg_CourierApiShipment')) {

            return (object) array('error' => 'Waybills are created only from shipment orders and quick sales with shipping.', 'reason' => 'not_supported');
        }

        // Преди куриера: иначе съветът да се избере куриер води до излишна промяна на документа
        if ($mvc instanceof sales_Sales && !isset(type_Set::toArray($rec->contoActions ?? '')['ship'])) {

            return (object) array('error' => 'This sale is not a quick sale with shipping: send the waybill from its shipment order.', 'reason' => 'not_supported');
        }
        if (($rec->state ?? null) != 'active') {

            return (object) array('error' => 'The document must be posted (active) first; waybills and prices are not available in this state.', 'reason' => 'not_active');
        }

        $driverId = $mvc->getCourierApi4Document($rec);
        $courierOverride = false;
        if (strlen(trim((string) $courier))) {
            $overrideId = self::findCourierId($courier);
            if (empty($overrideId)) {

                return (object) array('error' => "Unknown or inactive courier: {$courier}.", 'reason' => 'unknown_courier', 'couriers' => self::getCourierChoices($mvc, $rec));
            }
            if ($overrideId != $driverId) {
                $rec->courierApi = $overrideId;
                $driverId = $overrideId;
                $courierOverride = true;
            }
        }
        if (empty($driverId)) {
            $offTitle = self::getInactiveCourierTitle($mvc, $rec);
            if (isset($offTitle)) {

                return (object) array('error' => "The courier {$offTitle} chosen for this document is switched off in this system (its package is not active); an administrator can activate it.", 'reason' => 'courier_inactive', 'couriers' => self::getCourierChoices($mvc, $rec));
            }

            return (object) array('error' => 'No courier is chosen for this document. It is the field Куриерско Api of the shipment order or of its sale (or a delivery term with a courier).', 'reason' => 'no_courier', 'couriers' => self::getCourierChoices($mvc, $rec));
        }
        $Driver = cls::getInterface('cond_CourierApiIntf', $driverId);
        $courier = $Driver->class->title ?? cls::getTitle($driverId);

        if (!$mvc->haveRightFor('requestwaybill', $rec)) {
            $blocker = self::getUserBlocker($Driver, $courier, $mvc, $rec);
            if (empty($blocker)) {
                $blocker = array('reason' => 'no_rights', 'error' => 'The user cannot create waybills for this document.');
            }

            return (object) $blocker;
        }

        return (object) array('mvc' => $mvc, 'rec' => $rec, 'Driver' => $Driver, 'courier' => $courier,
            'handle' => '#' . $resolved->doc->getHandle(), 'courierOverride' => $courierOverride,
            'driverId' => $driverId);
    }


    /**
     * Ид на активен куриер по заглавие или част от него (Speedy, CVC)
     *
     * @param string $courier
     *
     * @return int|null
     */
    protected static function findCourierId($courier)
    {
        $courier = mb_strtolower(trim((string) $courier));
        foreach (core_Classes::getOptionsByInterface('cond_CourierApiIntf', 'title') as $classId => $title) {
            $title = mb_strtolower((string) $title);
            if ($title === $courier || mb_strpos($title, $courier) !== false || mb_strpos($courier, $title) !== false) {

                return $classId;
            }
        }

        return null;
    }


    /**
     * Контекстът на токените за опции: bol:<хендъл>, с @<куриер> при смятане с друг куриер
     */
    protected static function getTokenContext($target)
    {
        return self::CONTEXT_PREFIX . $target->handle . (empty($target->courierOverride) ? '' : '@' . $target->driverId);
    }


    /**
     * Защо потребителят не може да ползва куриера: липсваща роля или акаунт
     *
     * @param cond_CourierApiIntf $Driver
     * @param string              $courier
     * @param core_Mvc            $mvc
     * @param stdClass            $rec
     *
     * @return array|null {reason, error}
     */
    protected static function getUserBlocker($Driver, $courier, $mvc, $rec)
    {
        $roles = $Driver->class->requireRoles ?? '';
        if (!strlen($roles) || !haveRole($roles)) {

            return array('reason' => 'no_rights', 'error' => "The user lacks the role for {$courier} waybills ({$roles}); an administrator assigns it.");
        }
        if (!$Driver->canRequestWayBill($mvc, $rec)) {

            return array('reason' => 'no_account', 'error' => "No {$courier} account is set for the user in the courier package settings.");
        }

        return null;
    }


    /**
     * Активните куриери и дали потребителят може да издава товарителници с тях
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return array [заглавие => 'usable' | причина]
     */
    protected static function getCourierChoices($mvc, $rec)
    {
        $res = array();
        foreach (core_Classes::getOptionsByInterface('cond_CourierApiIntf', 'title') as $classId => $title) {
            $Driver = cls::getInterface('cond_CourierApiIntf', $classId);
            $blocker = self::getUserBlocker($Driver, $title, $mvc, $rec);
            $res[$title] = empty($blocker) ? 'usable' : $blocker['error'];
        }

        return $res;
    }


    /**
     * Заглавието на избрания в документа или продажбата му куриер, ако класът му е изключен
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     *
     * @return string|null
     */
    protected static function getInactiveCourierTitle($mvc, $rec)
    {
        $classId = $rec->courierApi ?? null;
        if (empty($classId) && $mvc instanceof store_ShipmentOrders) {
            $firstDoc = doc_Threads::getFirstDocument($rec->threadId);
            if ($firstDoc && $firstDoc->isInstanceOf('sales_Sales')) {
                $rec = $firstDoc->fetch();
                $classId = $rec->courierApi ?? null;
            }
        }
        if (empty($classId) && !empty($rec->deliveryTermId)) {
            $classId = cond_DeliveryTerms::fetchField($rec->deliveryTermId, 'courierApi');
        }
        if (empty($classId)) {

            return null;
        }

        $classRec = core_Classes::fetch((int) $classId);
        if (empty($classRec) || $classRec->state == 'active') {

            return null;
        }

        return $classRec->title ?? $classRec->name;
    }


    /**
     * Формата: попълнените от системата стойности, опциите, грешките, издадените товарителници и
     * неизясненият предишен опит (pendingCheck)
     *
     * @param object $target от resolve()
     * @param array  $params променените стойности
     *
     * @return array
     */
    public static function getForm($target, $params)
    {
        $sim = self::simulate($target, $params);
        if (isset($sim['error'])) {

            return $sim + array('docHandle' => $target->handle);
        }
        $form = $sim['form'];
        $params = $sim['params'];

        // Без изпращане refresh-ът връща подразбиращата се стойност на изчистено поле, а изпращането го оставя празно
        foreach ($params as $name => $value) {
            if (($value === '' || $value === null) && isset($form->fields[$name])) {
                $form->rec->{$name} = null;
            }
        }
        $fieldsSchema = self::buildFieldsSchema($target->mvc, $form, $target->mvc->className, self::getTokenContext($target), $params);

        $result = array(
            'docHandle'          => $target->handle,
            'courier'            => $target->courier,
            'courierOverride'    => !empty($target->courierOverride),
            'couriers'           => self::getCourierChoices($target->mvc, $target->rec),
            'waybills'           => self::getIssued($target),
            'hasRefreshTriggers' => false,
            'providedParams'     => array_keys($params),
            'fields'             => $fieldsSchema['fields'],
        );
        foreach ($fieldsSchema['fields'] as $f) {
            if (!empty($f['refreshesSchema'])) {
                $result['hasRefreshTriggers'] = true;
                break;
            }
        }

        $attempt = self::getAttempt($target);
        if ($attempt) {
            $result['pendingCheck'] = $attempt;
        }
        $errors = self::collectFieldErrors($form);
        if (countR($errors)) {
            $result['errors'] = $errors;
        }
        $parameterErrors = self::collectNonWritableProvidedParams($form, $params, $target->mvc);
        if ($parameterErrors) {
            $result['parameterErrors'] = $parameterErrors;
        }

        $result['fields'] = self::keepOptionKeys($result['fields']);

        return $result;
    }


    /**
     * Опции с ключове 0, 1, 2... в JSON стават списък и ключовете се губят (напр. типа комплекс на Speedy),
     * затова такива остават обект
     *
     * @param array $fields
     *
     * @return array
     */
    public static function keepOptionKeys($fields)
    {
        foreach ($fields as $name => $field) {
            $options = $field['options'] ?? null;
            if (is_array($options) && countR($options) && array_keys($options) === range(0, countR($options) - 1)) {
                $fields[$name]['options'] = (object) $options;
            }
        }

        return $fields;
    }


    /**
     * Изчислява цената (calc) или изпраща товарителницата (save) през формата
     *
     * @param object    $target        от resolve()
     * @param array     $params        променените стойности
     * @param string    $cmd           calc или save
     * @param bool      $allowExisting дали да се изпрати и при вече издадена товарителница
     *
     * @return array при calc - price и details; при save - status, number, file и price; или отказ
     */
    public static function submit($target, $params, $cmd, $allowExisting)
    {
        // С друг куриер само се смята цена; изпращането е с куриера на документа
        if ($cmd == 'save' && !empty($target->courierOverride)) {

            return self::refuse("The document's courier is not {$target->courier}: a waybill is sent only with the courier of the document.", 'courier_not_chosen')
                + array('docHandle' => $target->handle, 'courier' => $target->courier);
        }

        $startedOn = dt::now();
        $sim = self::simulate($target, $params, $cmd, function ($form, $params) use ($target, $cmd, $allowExisting) {
            $parameterErrors = self::collectNonWritableProvidedParams($form, $params, $target->mvc);
            if ($parameterErrors) {

                return self::refuse(implode(' ', array_column($parameterErrors, 'message')), 'not_writable');
            }
            $problem = self::getSubmitProblem($form, $params, $target->mvc, false);
            if ($problem !== null) {
                // Предупреждението на куриера се потвърждава само от човек във формата на документа
                if (!isset($problem['error'])) $problem = self::refuse($problem['warnings'], 'form_warning');

                return $problem + array('fieldErrors' => self::collectFieldErrors($form));
            }

            // Проверката на цена не записва цената в документа
            $res = store_plg_CourierApiShipment::submitWayBill($target->mvc, $target->rec, $target->Driver, $form, $allowExisting, $cmd != 'calc');

            return ($cmd == 'calc') ? self::calcResult($target, $form, $res) : self::sendResult($target, $form, $res);
        });

        if (isset($sim['error'])) {
            $result = $sim + array('docHandle' => $target->handle);

            // Прекъсване по време на изпращането: опитът остава за сверяване
            $attempt = store_plg_CourierApiShipment::getPendingAttempt($target->rec->containerId);
            if ($cmd == 'save' && $attempt && $attempt->createdOn >= $startedOn) {
                $result['status'] = cond_CourierApiIntf::BOL_UNKNOWN;
                $result['error'] .= ' The waybill may have been created at the courier.';
                $result['outcomeUnknown'] = true;
            }

            return $result;
        }

        return $sim['submit'] + array('docHandle' => $target->handle, 'courier' => $target->courier);
    }


    /**
     * Отказва издадена товарителница на документа при куриера
     *
     * @param object $target от resolve()
     * @param string $number номер на товарителницата
     * @param string $reason причина
     *
     * @return array status и alreadyCancelled или отказ; outcomeUnknown - куриерът не е отговорил ясно
     */
    public static function cancel($target, $number, $reason)
    {
        $number = trim((string) $number);
        $reason = trim((string) $reason);
        $result = array('docHandle' => $target->handle, 'courier' => $target->courier, 'number' => $number);
        if (!strlen($number) || !strlen($reason)) return self::refuse('number and reason are required.', 'invalid_params') + $result;

        $res = $target->Driver->cancelWayBill($target->rec->containerId, $number, $reason);
        if (!is_object($res)) return self::refuse("{$target->courier} waybills cannot be cancelled from bgERP.", 'unsupported') + $result + array('status' => 'unsupported');

        $result['status'] = $res->status;
        switch ($res->status) {
            case cond_CourierApiIntf::BOL_CANCELLED:
                return $result + (empty($res->already) ? array() : array('alreadyCancelled' => true));
            case 'notFound':
                return self::refuse("The document has no {$target->courier} waybill {$number}.", 'not_found') + $result + array('waybills' => self::getIssued($target));
            case 'noRights':
                return self::refuse("The user has no right to cancel {$target->courier} waybills.", 'no_rights') + $result;
            case cond_CourierApiIntf::BOL_UNKNOWN:
                return self::refuse('The courier gave no clear answer: the waybill may be cancelled or not.', 'unknown') + $result + array('outcomeUnknown' => true);
        }

        return self::refuse('The courier refused the cancellation: ' . ($res->error ?? ''), 'rejected') + $result;
    }


    /**
     * Наново симулира формата от токена за опции (виж aida_utility_FieldOptions) с проверка на правата
     *
     * @return array ['form' => core_Form] | ['error' => ..., 'reason' => ...]
     */
    public static function simulateForToken($contextHandle, $params)
    {
        list($handle, $courierId) = explode('@', substr((string) $contextHandle, strlen(self::CONTEXT_PREFIX))) + array('', null);
        $courier = isset($courierId) ? (core_Classes::fetchField((int) $courierId, 'title') ?: null) : null;
        $target = self::resolve($handle, $courier);
        if (isset($target->error)) {

            return array('error' => $target->error, 'reason' => $target->reason ?? 'invalid_context');
        }

        // Формата не е на модела и няма негово заглавие
        return self::simulate($target, (array) $params) + array('withoutTitle' => true);
    }


    /**
     * Симулира формата като браузъра: отваряне, refresh с подадените стойности и submit с $cmd.
     * $onSubmit се вика в симулацията, защото core_Form::isSubmitted() иска POST заявка
     *
     * @param object        $target
     * @param array         $params
     * @param string|null   $cmd      calc, save или null само за схема
     * @param callable|null $onSubmit function(core_Form $form, array $params): array
     *
     * @return array ['form' => core_Form, 'params' => array, 'submit' => mixed] | ['error' => ..., 'reason' => ...]
     */
    protected static function simulate($target, $params, $cmd = null, $onSubmit = null)
    {
        return self::runIsolatedForm(function () use ($target, $params, $cmd, $onSubmit) {
            try {
                $form = self::prepareForm($target, array(), '');
                $params = self::normalizeKeylistParams($target->mvc, (array) $params, $form);

                if (countR($params) || isset($cmd)) {
                    // Полетата, които подаден тригер изчиства, не се препращат, освен ако не са подадени
                    $values = self::collectFormValuesForResubmit($form);
                    foreach (self::collectClearedFieldsForProvidedTriggers($form, $params) as $name => $dummy) {
                        if (!array_key_exists($name, $params)) {
                            unset($values[$name]);
                        }
                    }

                    // Refresh преподготвя зависимите полета, както при смяна на поле в браузъра
                    $form = self::prepareForm($target, $params + $values, 'refresh');
                    if (isset($cmd)) {
                        $form = self::prepareForm($target, $params + self::collectFormValuesForResubmit($form), $cmd);
                    }
                }

                $result = array('form' => $form, 'params' => $params);
                if (isset($onSubmit)) {
                    $result['submit'] = call_user_func($onSubmit, $form, $params);
                }

                return $result;
            } catch (core_exception_Redirect $e) {

                return self::interrupted($e);
            } catch (Throwable $e) {

                return array('error' => self::debugExceptionMsg($e, 'courierForm'), 'reason' => 'exception');
            }
        }, array(self::AI_TOOL_DOC_FORM_MODE => true), 'POST');
    }


    /**
     * Подготвя и въвежда формата на драйвера със стойностите в Request, както on_BeforeAction()
     */
    protected static function prepareForm($target, $values, $cmd)
    {
        self::resetRequest();
        foreach ((array) $values as $name => $value) {
            Request::push(array($name => $value ?? ''));
        }
        Request::push(array('objectId' => $target->rec->id, 'Cmd' => $cmd, 'Ignore' => ''));

        $form = cls::get('core_Form');
        $target->Driver->addFieldToWayBillForm($target->mvc, $target->rec, $form);
        self::inputFormWithChoiceDefaults($form);

        // Поле само за четене с една опция браузърът изпраща с нея (напр. акаунтът на Speedy)
        foreach ((array) $form->fields as $name => $field) {
            $options = $field->options ?? null;
            if (!empty($field->type->params['isReadOnly']) && is_array($options) && countR($options) == 1
                && (string) key($options) !== '' && !isset($form->rec->{$name})) {
                $form->rec->{$name} = key($options);
            }
        }
        $target->Driver->inputWayBillForm($target->mvc, $target->rec, $form);

        return $form;
    }


    /**
     * Резултатът от изчисляването на цената
     */
    protected static function calcResult($target, $form, $res)
    {
        // Без цена изчислението е неуспешно, дори драйверът да е върнал шаблон с грешката (CVC)
        $price = self::priceArr($res->price ?? null);
        if (!isset($price['total']) || !is_numeric($price['total'])) {
            $info = is_object($res->tpl ?? null) ? $res->tpl : ($form->info ?? '');
            $result = self::refuse(trim('The courier did not calculate a price. ' . self::htmlToText($info)), 'no_price');
            $errors = self::collectFieldErrors($form);
            if (countR($errors)) {
                $result['fieldErrors'] = $errors;
            }

            return $result;
        }

        $result = array('price' => $price);
        if (is_object($res->tpl ?? null)) {
            $result['details'] = self::htmlToText($res->tpl);
        }

        return $result;
    }


    /**
     * Резултатът от изпращането според състоянието от store_plg_CourierApiShipment::submitWayBill()
     */
    protected static function sendResult($target, $form, $res)
    {
        $result = array('status' => $res->status);
        switch ($res->status) {
            case cond_CourierApiIntf::BOL_ISSUED:
                return $result + array('number' => $res->number, 'file' => aida_utility_Waybills::getFileTag($res->fh), 'price' => self::priceArr($res->price));
            case cond_CourierApiIntf::BOL_ISSUED_NO_PDF:
                return $result + array('number' => $res->number, 'price' => self::priceArr($res->price));
            case 'exists':
                return self::refuse('The document already has a waybill.', 'exists') + $result + array('waybills' => self::getIssued($target));
            case 'pendingCheck':
                return self::refuse('A previous attempt got no clear answer from the courier and may have created a waybill.', 'pending_check')
                    + $result + array('attempt' => self::getAttempt($target));
            case 'unsupported':
                return self::refuse('This courier integration cannot list issued waybills, so a duplicate cannot be ruled out.', 'unsupported') + $result;
            case 'busy':
                return self::refuse('Another waybill is being sent for this document right now.', 'busy') + $result;
            case 'noRights':
                return self::refuse('The user cannot create waybills for this document.', 'no_rights') + $result;
            case cond_CourierApiIntf::BOL_UNKNOWN:
                return self::refuse('The courier gave no clear answer: the waybill may have been created.', 'unknown') + $result + array('outcomeUnknown' => true);
        }

        $result += self::refuse('The courier refused the waybill.', 'rejected');
        $errors = self::collectFieldErrors($form);
        if (countR($errors)) {
            $result['fieldErrors'] = $errors;
        }

        return $result;
    }


    /**
     * Неизясненият предишен опит: кога и от кого; null - няма
     */
    protected static function getAttempt($target)
    {
        $attempt = store_plg_CourierApiShipment::getPendingAttempt($target->rec->containerId);
        if (!$attempt) return null;

        return array('on' => is_object($attempt) ? ($attempt->createdOn ?? '') : '',
            'by' => is_object($attempt) && !empty($attempt->createdBy) ? (string) core_Users::fetchField($attempt->createdBy, 'nick') : '');
    }


    /**
     * Издадените товарителници към документа; null, ако куриерът не поддържа проверката
     */
    protected static function getIssued($target)
    {
        return aida_utility_Waybills::getIssued($target->Driver, $target->rec->containerId);
    }


    /**
     * Грешките на формата по полета
     */
    protected static function collectFieldErrors($form)
    {
        $res = array();
        foreach ((array) ($form->errors ?? array()) as $name => $errRec) {
            if (self::isIgnorableFormIssue($errRec)) continue;

            $messages = self::uniqueCleanMessages(self::messagesToArray($errRec));
            $res[$name] = $messages[0] ?? self::describeFormFieldIssue($form, $name, 'error');
        }

        return $res;
    }


    /**
     * Текст от HTML-а на драйвера (сметка или грешка)
     */
    protected static function htmlToText($html)
    {
        $html = is_object($html) ? $html->getContent() : (string) $html;

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
    }


    /**
     * Цената от драйвера
     */
    protected static function priceArr($price)
    {
        if (!is_object($price)) {

            return null;
        }

        return array('total' => $price->total ?? null, 'currency' => $price->currency ?? null);
    }


    /** Отказ без изпращане */
    protected static function refuse($message, $reason)
    {
        return array('error' => $message, 'reason' => $reason);
    }
}
