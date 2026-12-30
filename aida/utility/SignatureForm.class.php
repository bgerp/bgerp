<?php


/**
 * Графичните подписи и печати на документ (пакет gsign): схема и промяна,
 * както от бутона „Подпис“. Без инсталиран gsign не се поддържа
 *
 * @category  bgerp
 * @package   aida
 *
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class aida_utility_SignatureForm extends aida_utility_FormSimulation
{
    /**
     * Суфиксът на полето за печат на мястото
     */
    const STAMP_SUFFIX = '.stamp';


    /**
     * Аргументите на командите с тази форма
     */
    const ARGS = 'params and expectedVersion';


    /**
     * Поддържат ли се подписите в тази инсталация
     *
     * @return bool
     */
    public static function isSupported()
    {
        return core_Packs::isInstalled('gsign') && cls::load('gsign_DocumentSignatures', true);
    }


    /**
     * Документът, ако има места за подпис
     *
     * @param string $docHandle
     *
     * @return object {mvc, rec, handle} | {error, reason}
     */
    public static function resolve($docHandle)
    {
        if (!self::isSupported()) {

            return (object) array('error' => 'Graphic signatures are not installed in this bgERP.', 'reason' => 'not_supported');
        }

        $resolved = aida_utility_Handles::getDocument($docHandle);
        if (isset($resolved->error)) {

            return $resolved;
        }

        $mvc = $resolved->mvc;
        if (!cls::haveInterface('gsign_SignableIntf', $mvc)) {

            return (object) array('error' => 'This document type has no places for graphic signatures.', 'reason' => 'not_supported');
        }

        $rec = $mvc->fetch($resolved->masterId, '*', false);

        return (object) array('mvc' => $mvc, 'rec' => $rec, 'handle' => '#' . $resolved->doc->getHandle());
    }


    /**
     * Схемата: по едно поле за подписа и за печата на всяко място
     *
     * @param object $target от resolve()
     *
     * @return array
     */
    public static function buildSchema($target)
    {
        $fields = array();
        foreach (self::getPlaces($target) as $placeholder => $place) {
            $readOnly = $place->canEdit ? array() : array('readOnly' => true, 'lockedReason' => $place->lockedReason);
            if (!$place->stampOnly) {
                $options = array('' => 'No signature') + $place->signatureOptions;
                $fields[$placeholder] = array(
                    'caption' => "Signature on place {$placeholder}" . ($place->name ? " (signer {$place->name})" : ''),
                    'type'    => 'enum',
                    'value'   => $place->signatureId ? (int) $place->signatureId : '',
                    'options' => $options,
                ) + $readOnly;
            }
            if ($place->stampField) {
                $fields[$placeholder . self::STAMP_SUFFIX] = array(
                    'caption' => "Company stamp on place {$placeholder}",
                    'type'    => 'enum',
                    'value'   => $place->stamp ? 'yes' : 'no',
                    'options' => array('yes' => 'Yes', 'no' => 'No'),
                ) + $readOnly;
            }
        }

        return array(
            'docHandle'       => $target->handle,
            'form'            => 'signatures',
            'documentState'   => $target->rec->state,
            'expectedVersion' => self::signaturesVersion($target),
            'fields'          => $fields,
        );
    }


    /**
     * Полага, променя или маха подписите и печатите, както бутонът „Подпис“
     *
     * @param object $target от resolve()
     * @param array  $params променените полета
     * @param string $expectedVersion от buildSchema()
     *
     * @return array
     */
    public static function submit($target, $params, $expectedVersion)
    {
        $notSaved = ' Nothing was saved.';
        if (!aida_utility_ShortCode::matches(self::signaturesVersion($target), $expectedVersion)) {

            return array('docHandle' => $target->handle, 'reason' => 'stale_document',
                'error' => 'The signatures changed since the schema. Read ' . aida_Commands::name('documents.getEditForm') . ' with form=signatures again.' . $notSaved);
        }

        $params = is_array($params) ? $params : array();
        if (!countR($params)) {

            return array('docHandle' => $target->handle, 'error' => 'Nothing to change: pass the changed fields in params.', 'reason' => 'invalid_params');
        }

        $places = self::getPlaces($target);
        $changes = array();
        $errors = array();
        foreach ($params as $field => $value) {
            $field = (string) $field;
            $isStamp = substr($field, -strlen(self::STAMP_SUFFIX)) === self::STAMP_SUFFIX;
            $placeholder = $isStamp ? substr($field, 0, -strlen(self::STAMP_SUFFIX)) : $field;
            $place = $places[$placeholder] ?? null;
            if (!$place || ($isStamp ? !$place->stampField : $place->stampOnly)) {
                $errors[] = "Unknown field {$field}.";
                continue;
            }
            if (!isset($changes[$placeholder])) {
                $changes[$placeholder] = array('signatureId' => $place->signatureId ? (int) $place->signatureId : null, 'stamp' => $place->stamp);
            }

            if ($isStamp) {
                $stamp = self::toBool($value);
                if ($stamp === null) {
                    $errors[] = "{$field} takes yes or no.";
                    continue;
                }
                $changes[$placeholder]['stamp'] = $stamp;
            } else {
                if (in_array($value, array('', null, 0, '0'), true)) {
                    $changes[$placeholder]['signatureId'] = null;
                } elseif ((is_int($value) || is_string($value)) && (int) $value > 0 && (string) (int) $value === (string) $value) {
                    $changes[$placeholder]['signatureId'] = (int) $value;
                } else {
                    $errors[] = "{$field} takes a signature id from its options or \"\".";
                }
            }
        }

        foreach ($changes as $placeholder => $new) {
            $place = $places[$placeholder];

            // Без подпис не остава и печат, освен на мястото само за печат
            if (!$place->stampOnly && empty($new['signatureId'])) {
                if (!empty($new['stamp']) && isset($params[$placeholder . self::STAMP_SUFFIX])) {
                    $errors[] = "A stamp on place {$placeholder} needs a signature.";
                }
                $changes[$placeholder]['stamp'] = $new['stamp'] = false;
            }
            if ($new['signatureId'] == $place->signatureId && $new['stamp'] == $place->stamp) {
                unset($changes[$placeholder]);
                continue;
            }

            if (!$place->canEdit) {
                $errors[] = "Place {$placeholder} cannot be changed: {$place->lockedReason}";
                continue;
            }
            if (!empty($new['signatureId']) && !isset($place->selectable[$new['signatureId']])) {
                $errors[] = "Signature {$new['signatureId']} cannot be placed on {$placeholder}: only one from the field's options (the user's own or shared for the signer).";
            }
            if (!empty($new['stamp']) && !$place->canStamp) {
                $errors[] = "Place {$placeholder} takes no stamp.";
            }
        }

        if (countR($errors)) {

            return array('docHandle' => $target->handle, 'reason' => 'invalid_params', 'error' => implode(' ', $errors) . $notSaved);
        }
        if (!countR($changes)) {

            return array('docHandle' => $target->handle, 'reason' => 'invalid_params', 'error' => 'The values are already the same: nothing to change.');
        }

        // След началото на записа резултатът при грешка е неизвестен: не се повтаря наслуки
        $containerId = $target->rec->containerId;
        try {
            foreach ($changes as $placeholder => $new) {
                if (empty($new['signatureId']) && empty($new['stamp'])) {
                    gsign_DocumentSignatures::unsign($containerId, $placeholder);
                } else {
                    gsign_DocumentSignatures::sign($containerId, $placeholder, $new['signatureId'], !empty($new['stamp']), $places[$placeholder]->name);
                }
            }
        } catch (core_exception_Redirect $e) {

            return aida_utility_CurrentContext::interrupt($e, true) + array('docHandle' => $target->handle, 'outcomeUnknown' => true);
        } catch (Throwable $e) {
            reportException($e);

            return array('docHandle' => $target->handle, 'error' => 'The save did not finish normally: ' . self::debugExceptionMsg($e, 'signatureForm/save'), 'reason' => 'save_failed', 'outcomeUnknown' => true);
        }

        $schema = self::buildSchema($target);

        return array(
            'docHandle'       => $target->handle,
            'saved'           => true,
            'fields'          => array_map(function ($f) { return $f['value']; }, $schema['fields']),
            'expectedVersion' => $schema['expectedVersion'],
        );
    }


    /**
     * Местата за подпис на документа с положеното на тях и какво може потребителят
     *
     * @param object $target
     *
     * @return array placeholder => {name, signatureId, stamp, stampOnly, canStamp, stampField, canEdit, lockedReason, signatureOptions, selectable}
     */
    protected static function getPlaces($target)
    {
        $mvc = $target->mvc;
        $rec = $target->rec;
        $stampImg = gsign_Setup::get('STAMP_IMG');

        $res = array();
        foreach ((array) $mvc->getSignableData($rec) as $placeholder => $data) {
            if (!is_array($data)) continue;

            $exRec = gsign_DocumentSignatures::get($rec->containerId, $placeholder);
            $place = (object) array(
                'name'        => !empty($data['name']) ? $data['name'] : core_Users::getCurrent('names'),
                'signatureId' => $exRec->signatureId ?? null,
                'stamp'       => !empty($exRec->stamp),
                'stampOnly'   => !empty($data['stampOnly']),
                'canStamp'    => (!empty($data['stampable']) || !empty($data['stampOnly'])) && !empty($stampImg),
                'canEdit'     => core_Users::haveRole($mvc->getRequiredRoles('editsignature', (object) array('id' => $rec->id, 'placeholder' => $placeholder))),
                'signatureOptions' => array(),
                'selectable'  => array(),
            );
            $place->stampField = $place->canStamp || $place->stamp;
            $place->lockedReason = $place->canEdit ? null : self::getLockedReason($mvc, $rec, $data);

            if (!$place->stampOnly) {
                foreach (gsign_Signatures::getSelectableSignatures($rec->containerId, $place->name) as $sRec) {
                    $place->signatureOptions[$sRec->id] = self::signatureTitle($sRec);
                }
                $place->selectable = $place->signatureOptions;

                // Положеният чужд подпис се показва, но не може да се избере наново
                if ($place->signatureId && !isset($place->signatureOptions[$place->signatureId])) {
                    $place->signatureOptions = array((int) $place->signatureId => self::signatureTitle(gsign_Signatures::fetch($place->signatureId)) . ' (placed, not selectable)') + $place->signatureOptions;
                }
            }
            $res[$placeholder] = $place;
        }

        return $res;
    }


    /**
     * Защо мястото не може да се променя - по правилата на gsign_plg_Sign за editsignature
     *
     * @param core_Mvc $mvc
     * @param stdClass $rec
     * @param array    $data данните на мястото от getSignableData()
     *
     * @return string
     */
    protected static function getLockedReason($mvc, $rec, $data)
    {
        $state = $mvc->fetchField($rec->id, 'state', false);
        if ($state == 'rejected') {

            return 'the document is rejected.';
        }
        if (!core_Users::haveRole($data['roles'] ?? 'no_one')) {

            return 'only users with one of the roles ' . ($data['roles'] ?? '') . ' may sign it.';
        }
        if (in_array($state, array('active', 'closed')) && empty($data['editWhenActive'])) {

            return 'the document is posted and the signature on this place is final; nobody can change it in bgERP.';
        }

        return 'the user cannot change it now.';
    }


    /**
     * Заглавие на подпис: името, чий е и кога е създаден
     *
     * @param stdClass|false $sRec
     *
     * @return string
     */
    protected static function signatureTitle($sRec)
    {
        if (!is_object($sRec)) {

            return 'Deleted signature';
        }

        return trim(($sRec->name ?? '') . ', by ' . core_Users::getNick($sRec->createdBy ?? null) . ', ' . substr((string) ($sRec->createdOn ?? ''), 0, 16), ', ');
    }


    /**
     * Да/Не като bool; null при невалидна стойност
     *
     * @param mixed $value
     *
     * @return bool|null
     */
    protected static function toBool($value)
    {
        if (is_bool($value)) {

            return $value;
        }
        $value = strtolower(trim((string) $value));
        if (in_array($value, array('yes', 'true', '1'), true)) {

            return true;
        }
        if (in_array($value, array('no', 'false', '0', ''), true)) {

            return false;
        }

        return null;
    }


    /**
     * Отпечатък на подписите и състоянието на документа, за да не се запише върху чужда промяна
     *
     * @param object $target
     *
     * @return string
     */
    protected static function signaturesVersion($target)
    {
        $state = $target->mvc->fetchField($target->rec->id, 'state', false);

        return aida_utility_ShortCode::format(hash('sha256', serialize(array($state, aida_utility_DocumentReader::getSignatures($target->rec->containerId)))));
    }
}
