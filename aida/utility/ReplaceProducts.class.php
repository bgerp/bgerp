<?php


/**
 * С какво може да се замени артикулът в ред на документ - действието "Заместване" на реда (planning_plg_ReplaceProducts).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Ivelin Dimov <ivelin_pdimov@abv.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_ReplaceProducts
{
    /**
     * Има ли редът "Заместване": плъгинът в bgerp вече дава формата и записа му
     *
     * @param core_Mvc $Detail
     * @param string|null $reason Reason the action is unavailable on this core or detail.
     *
     * @return bool
     */
    public static function isAvailable($Detail, &$reason = null)
    {
        if (!($Detail instanceof core_Detail) || !$Detail->hasPlugin('planning_plg_ReplaceProducts')) {
            $reason = 'this detail does not support product replacement';
            return false;
        }
        if (!cls::load('planning_plg_ReplaceProducts', true) || !method_exists('planning_plg_ReplaceProducts', 'replace')) {
            $reason = 'the installed bgERP version does not support product replacement here';
            return false;
        }

        $reason = null;
        return true;
    }


    /**
     * Възможните заместители на реда за схемата му, или null без "Заместване"
     *
     * @param core_Detail $Detail
     * @param stdClass    $rec
     *
     * @return array|null
     */
    public static function describe($Detail, $rec)
    {
        if (!self::isAvailable($Detail) || !$Detail->haveRightFor('replaceproduct', $rec)) {
            return null;
        }

        $productId = $rec->{$Detail->replaceProductFieldName};
        $genericId = planning_GenericProductPerDocuments::getRec($Detail, $rec->id);
        $res = array(
            'product' => self::productText($productId),
            'isGeneric' => cat_Products::fetchField($productId, 'generic') == 'yes',
            'generic' => $genericId ? self::productText($genericId) : null,
            'options' => array(),
        );
        foreach (self::getOptions($Detail, $rec) as $option) {
            $res['options'][] = array('product' => self::productText($option[0]), 'generic' => self::productText($option[1]));
        }

        return $res;
    }


    /**
     * Опциите на формата като ключ => [ид на артикула, ид на генеричния]
     *
     * @return array
     */
    protected static function getOptions($Detail, $rec)
    {
        $res = array();
        $productId = $rec->{$Detail->replaceProductFieldName};
        foreach (planning_plg_ReplaceProducts::getReplaceOptions($Detail, $rec->id, $productId) as $key => $title) {
            if (is_object($title)) continue;
            list($pId, $gId) = explode('|', $key) + array('', '');
            $res[$key] = array((int) $pId, (int) $gId);
        }

        return $res;
    }


    /**
     * Хендъл и име на артикула
     *
     * @param int $productId
     *
     * @return string|null
     */
    protected static function productText($productId)
    {
        if (empty($productId)) {
            return null;
        }

        return '#' . cls::get('cat_Products')->getHandle($productId) . ' ' . cat_Products::getTitleById($productId, false);
    }


    /**
     * Замества артикула в реда през формата на действието: валидацията на детайла, записът и преизчислението са родните
     *
     * @param core_Detail $Detail
     * @param stdClass    $rec
     * @param string      $replaceWith стойност от options.product, хендъл или ид на заместителя
     * @param string|null $generic     стойност от options.generic, хендъл или ид на генеричния
     * @param bool        $force
     * @param object      $resolved    мастърът от aida_utility_Handles::getDocument()
     *
     * @return array detailType, detailId, changed (празно - артикулът е същият) и replaced; needsConfirmation; или error и reason
     */
    public static function replace($Detail, $rec, $replaceWith, $generic, $force, $resolved)
    {
        $label = "Row {$rec->id} ({$Detail->className})";
        $about = array('detailType' => $Detail->className, 'detailId' => (int) $rec->id);
        if (!self::isAvailable($Detail, $reason)) {
            return self::refuse("{$label} cannot be replaced: {$reason}. Nothing was replaced.", 'not_available');
        }
        if (!$Detail->haveRightFor('replaceproduct', $rec)) {
            return self::refuse("{$label} cannot be replaced: no rights, the document is closed or rejected, or the product has no equivalents in \"Съответствия с генерични артикули\". Nothing was replaced.", 'no_rights');
        }

        // Заместителят е само от опциите на реда, както в падащия списък на формата
        $options = self::getOptions($Detail, $rec);
        $productId = self::toProductId($replaceWith, $options, 0);
        $genericId = self::toProductId($generic, $options, 1);
        $keys = array();
        foreach ($options as $key => $option) {
            if ($option[0] === $productId && ($genericId === null || $option[1] === $genericId)) {
                $keys[] = $key;
            }
        }
        if (countR($keys) !== 1) {
            if ($keys) {
                $error = 'the product is offered under several generics; pass generic.';
            } elseif (in_array($productId, array_column($options, 0), true)) {
                $error = 'generic is not among the options for this replacement product.';
            } else {
                $error = 'replaceWith is not among the replace options of the row.';
            }
            $options = json_encode(self::describe($Detail, $rec)['options'] ?? array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return self::refuse("{$error} Options: {$options}. Nothing was replaced.", 'invalid_params');
        }
        $exRec = clone $rec;

        $vars = Request::$vars;
        $method = $_SERVER['REQUEST_METHOD'] ?? null;
        $depth = count(Mode::$stack);
        try {
            aida_utility_FormSimulation::resetRequest(array('_GET' => array(), '_POST' => array()));
            $_SERVER['REQUEST_METHOD'] = 'POST';

            // Скритото поле на мастъра идва от формата, както при изпращането ѝ от браузъра
            Request::push(array('Ctr' => $Detail->className, 'Act' => 'replaceproduct', 'id' => $rec->id,
                $Detail->masterKey => $rec->{$Detail->masterKey}, 'replaceProduct' => reset($keys), 'Cmd' => 'replaceproduct', 'Ignore' => $force ? 1 : ''));

            $form = planning_plg_ReplaceProducts::prepareReplaceForm($Detail, $rec);
            $errors = $warnings = array();
            foreach ((array) ($form->errors ?? array()) as $err) {
                if (empty($err->msg)) continue;
                if (empty($err->ignorable)) {
                    $errors[] = aida_utility_Text::clean(tr((string) $err->msg));
                } else {
                    $warnings[] = aida_utility_Text::clean(tr((string) $err->msg));
                }
            }
            if ($errors) {
                return self::refuse(implode(' ', array_unique($errors)) . ' Nothing was replaced.', 'invalid_values');
            }
            if ($warnings && !$force) {
                return $about + array('needsConfirmation' => true, 'warnings' => implode(' ', array_unique($warnings)), 'replaced' => array());
            }
            if (empty($form->cmd)) {
                return self::refuse('the replace form was not submitted. Nothing was replaced.', 'not_submitted');
            }

            $nFields = array();
            $status = planning_plg_ReplaceProducts::replace($Detail, $form->rec, $exRec, $nFields);
            if ($status == 'unchanged') {
                return $about + array('replaced' => array(), 'changed' => array());
            }
            if ($status == 'duplicate') {
                return self::refuse('the document already has a row with the same data. Nothing was replaced.', 'duplicate');
            }
            aida_utility_RowEdit::flushMasterUpdate($resolved->mvc, $resolved->masterId);
            $masterRec = $resolved->doc->fetch();
            if (!empty($masterRec->threadId)) {
                doc_Threads::doUpdateThread($masterRec->threadId);
            }
            log_Data::flush();

            $fresh = $Detail->fetch($rec->id, '*', false);
            $changed = array($Detail->replaceProductFieldName);
            foreach (array($Detail->packagingFld ?? null, $Detail->quantityFld ?? null) as $fld) {
                if (!empty($fld) && isset($fresh->{$fld}) && ($exRec->{$fld} ?? null) != $fresh->{$fld}) {
                    $changed[] = "{$fld}: " . ($exRec->{$fld} ?? 'null') . " -> {$fresh->{$fld}}";
                }
            }

            return $about + array('changed' => $changed, 'replaced' => array('field' => $Detail->replaceProductFieldName,
                'from' => self::productText($exRec->{$Detail->replaceProductFieldName}), 'to' => self::productText($fresh->{$Detail->replaceProductFieldName})));
        } catch (core_exception_Redirect $e) {
            return aida_utility_CurrentContext::interrupt($e, true) + array('outcomeUnknown' => true) + $about;
        } catch (Throwable $e) {
            reportException($e);

            return self::refuse('the replace failed; read the row with ' . aida_Commands::name('documents.getRowEditForm') . ' before any retry.', 'failed') + array('outcomeUnknown' => true) + $about;
        } finally {
            while (count(Mode::$stack) > $depth) Mode::pop();
            Request::$vars = $vars;
            $_SERVER['REQUEST_METHOD'] = $method;
        }
    }


    /**
     * Разпознава хендъл, ид или пълния надпис от схемата. Сверява надписи само за предложените артикули.
     *
     * @param mixed $value
     * @param array $options опциите от формата на реда
     * @param int   $column  0 за заместител, 1 за генеричен артикул
     *
     * @return int|null
     */
    protected static function toProductId($value, $options, $column)
    {
        if ($value !== null && !is_scalar($value)) {
            return 0;
        }
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }
        if (preg_match('/^#?Art(\d+)$/i', $value, $m) || preg_match('/^(\d+)$/', $value, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/^#Art(\d+) /i', $value, $m)) {
            $id = (int) $m[1];
            if ($id > 0 && in_array($id, array_column($options, $column), true) && $value === trim(self::productText($id))) {
                return $id;
            }
        }

        return 0;
    }


    /** Отказ с причината */
    protected static function refuse($message, $reason)
    {
        return array('error' => $message, 'reason' => $reason);
    }
}
