<?php


/**
 * Отложените до края на процеса обновявания на bgERP (рецептата на артикул по шаблон, броячите и детайлите на транспортните линии).
 * Командите се изпълняват в един процес, затова ги правят веднага. Обработчиците изваждат чакащото преди изпълнение, така че shutdown не ги повтаря.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DeferredUpdates
{
    /**
     * Изпълнява чакащите обновявания на заредените мениджъри
     *
     * @return void
     */
    public static function flush()
    {
        if (!class_exists('core_Cls', false)) return;

        try {
            $Products = core_Cls::$singletons['cat_Products'] ?? null;
            if ($Products && method_exists($Products, 'processCreatedProducts')) {
                $Products->processCreatedProducts();
            }

            if (cls::load('trans_plg_LinesPlugin', true) && method_exists('trans_plg_LinesPlugin', 'flushLineUpdates')) {
                foreach (core_Cls::$singletons as $instance) {
                    if (isset($instance->syncLineDetails) || isset($instance->updateLines) || isset($instance->recalcAutoDates)) {
                        trans_plg_LinesPlugin::flushLineUpdates($instance);
                    }
                }
            }
        } catch (Throwable $e) {
            // redirect-catch: terminal - командата вече е изпълнена; грешка в обновяването не я прави неуспешна
            reportException($e);
        }
    }
}
