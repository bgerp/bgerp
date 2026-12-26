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
