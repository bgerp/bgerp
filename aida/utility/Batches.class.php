<?php


/**
 * Видовете партиди и партидността на артикулите
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Batches
{
    /**
     * Най-много артикули в един отговор на getDefinitions()
     */
    const MAX_PRODUCTS = 20;


    /**
     * Видовете партиди и партидността на артикул (ако е подаден)
     *
     * @param array $params docHandle или docHandles (по избор), templates - видовете и при подадени артикули
     *
     * @return array
     */
    public static function getDefinitions($params)
    {
        $res = array();
        $handle = trim((string) ($params['docHandle'] ?? ''));
        if ($handle !== '') {
            $product = aida_utility_ProductParams::resolveProduct($handle);
            if (isset($product['error'])) {
                return $product;
            }
            $res['product'] = self::describeProduct($product);
        }

        // Партидностите на няколко аналогични артикула; грешката е по артикул
        $handles = $params['docHandles'] ?? null;
        if (is_array($handles)) {
            $res['products'] = array();
            foreach (array_slice(array_values(array_unique($handles)), 0, self::MAX_PRODUCTS) as $h) {
                $product = aida_utility_ProductParams::resolveProduct($h);
                $res['products'][] = isset($product['error']) ? array('docHandle' => $h, 'error' => $product['error']['message']) : self::describeProduct($product);
            }
        }

        // При подадени артикули видовете само при изрично искане
        if (($handle !== '' || is_array($handles)) && empty($params['templates'])) {
            return $res;
        }

        $templates = array();
        $query = batch_Templates::getQuery();
        $query->where("#state = 'active'");
        $query->orderBy('id', 'ASC');
        $query->limit(200);
        while ($rec = $query->fetch()) {
            $templates[] = self::describeTemplate($rec);
        }
        $res['templates'] = $templates;

        return $res;
    }


    /**
     * Задава партидност на артикул, който още няма
     *
     * @param array $params docHandle, templateId (по избор), batchCaption, alwaysRequire, onlyExistingBatches
     *
     * @return array
     */
    public static function setDefinition($params)
    {
        $product = aida_utility_ProductParams::resolveProduct($params['docHandle'] ?? null);
        if (isset($product['error'])) {
            return aida_utility_ProductParams::refuse($product['error']['reason'], $product['error']['message']);
        }
        $productId = $product['id'];

        $options = array();
        foreach (array('alwaysRequire', 'onlyExistingBatches') as $name) {
            $value = $params[$name] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            if (!is_string($value) || !in_array($value, array('auto', 'no', 'yes'), true)) {
                return aida_utility_ProductParams::refuse('invalid_value', "{$name} must be one of auto, no, yes.");
            }
            $options[$name] = $value;
        }
        $caption = $params['batchCaption'] ?? null;
        if ($caption !== null && $caption !== '') {
            if (!is_string($caption)) {
                return aida_utility_ProductParams::refuse('invalid_value', 'batchCaption must be a string.');
            }
            $caption = trim(aida_utility_GeneratedText::normalize($caption));
            if (mb_strlen($caption) > 20) {
                return aida_utility_ProductParams::refuse('invalid_value', 'batchCaption is at most 20 characters.');
            }
            if ($caption !== '') {
                $options['batchCaption'] = $caption;
            }
        }

        $templateId = $params['templateId'] ?? null;
        if ($templateId !== null && $templateId !== '') {
            $templateId = ctype_digit((string) $templateId) ? (int) $templateId : 0;
            $tRec = $templateId ? batch_Templates::fetch($templateId) : null;
            if (!is_object($tRec) || ($tRec->state ?? null) !== 'active') {
                return aida_utility_ProductParams::refuse('unknown_template', 'No active batch type with this templateId. Use ' . aida_Commands::name('batches.getDefinitions') . ' to see the types.');
            }
        } else {
            $templateId = null;
        }

        $lock = 'aida_batchdef_' . $productId;
        if (!core_Locks::obtain($lock, 60, 2, 1)) {
            return aida_utility_ProductParams::refuse('busy', 'The batch type of this product is being changed. Read ' . aida_Commands::name('batches.getDefinitions') . ' before retrying.');
        }
        try {
            $current = batch_Defs::fetch(array("#productId = [#1#]", $productId), '*', false);
            if (is_object($current)) {
                return aida_utility_ProductParams::refuse('already_defined', 'The product already has a batch type; changing it is done in the product UI.') + array('product' => self::describeProduct($product));
            }
            if (cat_Products::fetchField($productId, 'canStore') !== 'yes') {
                return aida_utility_ProductParams::refuse('not_storable', 'Only storable products can have batches.');
            }
            $newRec = (object) array('productId' => $productId);
            if (!batch_Defs::haveRightFor('add', $newRec)) {
                $roles = batch_Defs::getRequiredRoles('add', $newRec);

                return aida_utility_ProductParams::refuse('no_rights', "You do not have rights to add a batch type to {$product['docHandle']}." . ($roles && $roles !== 'no_one' ? " Required roles: {$roles}." : ' It is not allowed for this product.'));
            }

            try {
                // Без templateId: по драйвера на артикула, прототипа или категорията
                $defId = batch_Defs::force($productId, $templateId, $options);
                if (empty($defId)) {
                    return aida_utility_ProductParams::refuse('no_default', 'The product has no default batch type. Pass templateId from ' . aida_Commands::name('batches.getDefinitions') . '.');
                }
                batch_Defs::$cache = array();
                cls::get('batch_Defs')->logWrite('Добавена партидност от AI', $defId);
                log_Data::flush();
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);

                return array('success' => false, 'outcomeUnknown' => true, 'error' => 'The write failed; read ' . aida_Commands::name('batches.getDefinitions') . ' before any retry.', 'docHandle' => $product['docHandle']);
            }

            return array('success' => true, 'created' => true, 'product' => self::describeProduct($product));
        } finally {
            core_Locks::release($lock);
        }
    }


    /**
     * Описание на артикула и текущата му партидност
     */
    protected static function describeProduct($product)
    {
        $productId = $product['id'];
        $res = array(
            'docHandle' => $product['docHandle'],
            'name' => cat_Products::getTitleById($productId, false),
            'storable' => cat_Products::fetchField($productId, 'canStore') === 'yes',
            'canSet' => false,
            'definition' => null,
        );

        $def = batch_Defs::fetch(array("#productId = [#1#]", $productId), '*', false);
        if (is_object($def)) {
            $template = batch_Templates::fetch($def->templateId);
            // Видът и параметрите - името на типа само по себе си не казва какъв е номерът
            $described = is_object($template) ? self::describeTemplate($template) : array();
            $res['definition'] = array(
                'templateId' => (int) $def->templateId,
                'name' => is_object($template) ? $template->name : null,
                'type' => $described['type'] ?? null,
                'params' => $described['params'] ?? array(),
                'batchCaption' => $def->batchCaption ?: null,
                'alwaysRequire' => $def->alwaysRequire ?? 'auto',
                'onlyExistingBatches' => $def->onlyExistingBatches ?? 'auto',
                'batchesInUse' => (bool) batch_Items::fetchField(array("#productId = [#1#]", $productId)),
            );
        } else {
            $res['canSet'] = (bool) batch_Defs::haveRightFor('add', (object) array('productId' => $productId));
        }

        return $res;
    }


    /**
     * Описание на вид партида
     */
    protected static function describeTemplate($rec)
    {
        $params = array();
        foreach ((array) ($rec->driverRec ?? array()) as $name => $value) {
            if (is_scalar($value) && $value !== '' && !preg_match('/History$/', $name)) {
                $params[$name] = html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8');
            }
        }

        $caption = null;
        try {
            $Driver = batch_Templates::getDriver($rec);
            $caption = is_object($Driver) ? ($Driver->fieldCaption ?? null) : null;
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $caption = null;
        }

        return array(
            'templateId' => (int) $rec->id,
            'name' => $rec->name,
            'type' => aida_utility_Text::plain(core_Classes::getTitleById($rec->driverClass)),
            'driverClass' => core_Classes::getName($rec->driverClass),
            'caption' => $caption ?: null,
            'params' => $params,
            'autoAllocate' => $rec->autoAllocate ?? null,
            'uniqueProduct' => $rec->uniqueProduct ?? null,
            'alwaysRequire' => $rec->alwaysRequire ?? null,
            'onlyExistingBatches' => $rec->onlyExistingBatches ?? null,
        );
    }
}
