<?php


/**
 * Избраният обект (склад, каса...) само за една команда, без да се сменя изборът в браузъра.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_CurrentContext
{
    const MAX_OPTIONS = 50;
    const MAX_CURRENT = 5;

    const INVALID = 'Invalid or inaccessible current object. Use a selectable type and id from needs_current.';

    /** Изборите на текущите извиквания, от външното към вътрешното */
    protected static $active = array();


    /**
     * Изпълнява с временния избор. Липсващ избор и редирект стават грешка на командата, с обектите, които потребителят може да избере
     *
     * @param array|null $current Списък от type/id; null запазва наличния контекст
     * @param callable   $read
     * @param bool       $mayHaveWritten Дали редирект, стигнал дотук, може да е след запис
     *
     * @return array
     */
    public static function run($current, callable $read, $mayHaveWritten = false)
    {
        $records = self::select($current);
        if ($records === null) return aida_Commands::error('invalid_params', self::INVALID, array('reason' => 'invalid_current'));
        try {
            return self::with($records, $read);
        } catch (core_exception_Redirect $e) {
            // След възстановяването на езика и потребителя от native hooks
            $res = self::interrupt($e, $mayHaveWritten);
            $error = array_diff_key($res, array('error' => true));

            return aida_Commands::error($mayHaveWritten ? 'internal' : 'failed', $res['error'], $error + ($mayHaveWritten ? array('writeOutcome' => 'unknown') : array()));
        }
    }


    /**
     * Редиректът като отказ: съобщението, причината, накъде води и обектите, които потребителят може да избере.
     * След възможен запис повторението може да създаде втори запис, затова тогава без избора
     *
     * @return array error, reason, redirect и по желание current
     */
    public static function interrupt(core_exception_Redirect $e, $mayHaveWritten = false)
    {
        list($message, $reason) = self::describeRedirect($e);
        $options = $reason === 'needs_current' && !$mayHaveWritten ? self::getOptions($e->controller) : null;

        return array('error' => $message, 'reason' => $reason, 'redirect' => array('url' => $e->url, 'messageType' => $e->messageType))
            + ($options ? array('current' => $options) : array());
    }


    /**
     * Изборът като записи: клас => запис; null - невалиден или недостъпен
     *
     * @return array|null
     */
    protected static function select($current)
    {
        if ($current === null) $current = array();
        if (!is_array($current) || count($current) > self::MAX_CURRENT) return null;
        $records = array();
        foreach ($current as $selection) {
            $selection = is_object($selection) ? (array) $selection : $selection;
            if (!is_array($selection)) return null;
            $id = $selection['id'] ?? null;
            if ((!is_int($id) && !is_string($id)) || !preg_match('/^[1-9][0-9]*$/D', (string) $id)) return null;
            $mvc = self::model($selection['type'] ?? null);
            if (!$mvc || isset($records[$mvc->className])) return null;
            $rec = $mvc->fetch($id, '*', false);
            if (!$rec || !$mvc->haveRightFor('select', $rec)) return null;
            $records[$mvc->className] = $rec;
        }

        return $records;
    }


    /**
     * Изпълнява с временния избор и го връща и при грешка или редирект
     */
    protected static function with($records, callable $read)
    {
        $depth = count(Mode::$stack);
        $activeDepth = count(self::$active);
        try {
            foreach ($records as $type => $rec) {
                Mode::push('currentPlg_' . $type, $rec);
                Mode::push('currentPlg_' . $type . '_unset', true);
            }
            if ($records) {
                self::$active[] = array_map(function ($type, $rec) {
                    return array('type' => $type, 'id' => (int) $rec->id);
                }, array_keys($records), array_values($records));
            }

            return $read();
        } finally {
            while (count(Mode::$stack) > $depth) Mode::pop();
            while (count(self::$active) > $activeDepth) array_pop(self::$active);
        }
    }


    /**
     * Изричният избор на текущото извикване - за повторна симулация на същата форма (токените на опциите).
     *
     * @return array Списък от type/id или празен
     */
    public static function active()
    {
        return self::$active ? end(self::$active) : array();
    }


    /**
     * Обектите от типа, които потребителят може да избере; null - типът няма текущ обект
     *
     * @return array|null type, options (id, title), hasMore
     */
    protected static function getOptions($type)
    {
        $mvc = self::model($type);
        if (!$mvc) return null;
        $options = array();
        $hasMore = false;
        $query = $mvc->getQuery();
        $query->orderBy('id', 'ASC');
        while ($rec = $query->fetch()) {
            if (!$mvc->haveRightFor('select', $rec)) continue;
            if (count($options) === self::MAX_OPTIONS) {
                $hasMore = true;
                break;
            }
            $options[] = array('id' => (int) $rec->id, 'title' => aida_utility_Text::clean($mvc->getRecTitle($rec)));
        }

        return array('type' => $mvc->className, 'options' => $options, 'hasMore' => $hasMore);
    }


    /**
     * Съобщението на редиректа, както го показват UI статусите, и причината му
     *
     * @return array съобщение и needs_current|redirect
     */
    public static function describeRedirect(core_exception_Redirect $e)
    {
        $message = $e->statusMessage !== null ? trim(strip_tags(tr('|*' . $e->statusMessage))) : '';

        return array($message === '' ? 'The bgERP action requested a redirect to another screen.' : $message,
            strcasecmp((string) $e->action, 'selectcurrent') === 0 ? 'needs_current' : 'redirect');
    }


    /**
     * Разрешава само модели с plg_Current и право за избор на текущ обект.
     *
     * @param string $type Име на клас от параметъра или редиректа
     *
     * @return core_Manager|null
     */
    protected static function model($type)
    {
        if (!is_string($type) || !preg_match('/^[a-z][a-z0-9_]*$/iD', $type) || !cls::load($type, true)) return null;
        $mvc = cls::get($type);

        return $mvc instanceof core_Manager && $mvc->hasPlugin('plg_Current') && $mvc->haveRightFor('select') ? $mvc : null;
    }
}
