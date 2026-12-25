<?php


/**
 * Видовете справки (frame2), достъпни за текущия потребител, и полетата им. Описанията за модела са в smart (ai_utility_ReportCatalog).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @package aida
 * @license GPL 3
 */
class aida_utility_ReportCatalog
{
    /**
     * Recheck registry state, loaded repository and permissions on every call.
     * Optional repositories are discovered through core_App, never required by name.
     */
    public static function available()
    {
        $reports = array();
        foreach (core_Classes::getOptionsByInterface('frame2_ReportIntf') as $id => $name) {
            $record = core_Classes::fetch($id, 'id,name,state', false);
            if (!$record || ($record->state ?? null) !== 'active' || ($record->name ?? null) !== $name) continue;
            try {
                if (!cls::load($name, true)) continue;
                $reflection = new ReflectionClass($name);
                if ($reflection->isAbstract() || !$reflection->getFileName()) continue;
                $repo = self::repository($reflection->getFileName());
                if ($repo === null) continue;
                $driver = cls::get($name, array('Embedder' => cls::get('frame2_Reports')));
                if (!cls::haveInterface('frame2_ReportIntf', $driver)) continue;
                if (!$driver->canSelectDriver(core_Users::getCurrent())) continue;
                $reports[$name] = array('id' => (int) $id, 'class' => $name, 'repo' => $repo);
                // New or private drivers may supply their own English documentation
                $properties = $reflection->getDefaultProperties();
                if (!empty($properties['aiReportDescription'])) {
                    $reports[$name] += array('title' => $properties['aiReportTitle'] ?? null, 'description' => $properties['aiReportDescription']);
                }
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // A stale registration or unavailable optional dependency is not a usable report.
                continue;
            }
        }
        uasort($reports, function ($left, $right) {
            return strcmp($left['repo'], $right['repo']) ?: strcmp($left['class'], $right['class']);
        });

        return $reports;
    }


    private static function repository($file)
    {
        $file = str_replace('\\', '/', realpath($file) ?: $file);
        foreach (array_keys(core_App::getRepos()) as $root) {
            $root = rtrim(str_replace('\\', '/', realpath($root) ?: $root), '/');
            $matches = DIRECTORY_SEPARATOR === '\\' ? stripos($file, $root . '/') === 0 : strpos($file, $root . '/') === 0;
            if ($matches) return basename($root);
        }

        return null;
    }


    /**
     * Полетата на вид справка: настройки, общи за документа настройки и колони
     *
     * @param string $class - достъпен вид, виж available()
     *
     * @return array inputs, common, columns - всяко като от getFields()
     */
    public static function getDefinition($class)
    {
        $metadata = aida_utility_ReportSource::inspect($class);
        $common = aida_utility_ReportSource::calls(new ReflectionMethod('frame2_Reports', 'description'));
        $common = array_filter($common, function ($call) {
            return !in_array($call['args'][0] ?? '', array('data', 'log', 'lastRefreshed', 'lastRefreshDuration'), true);
        });
        if (method_exists('frame2_Reports', 'on_AfterPrepareEditForm')) {
            $common = array_merge($common, aida_utility_ReportSource::calls(new ReflectionMethod('frame2_Reports', 'on_AfterPrepareEditForm')));
        }

        return array('inputs' => self::getFields('inputs', $metadata['inputs']), 'common' => self::getFields('inputs', $common),
            'columns' => self::getFields('columns', $metadata['columns'], $metadata['settings']));
    }


    /**
     * Имената и видовете на полетата. Изразите от кода не излизат от системата
     *
     * @param string $kind     - inputs или columns
     * @param array  $calls    - от aida_utility_ReportSource
     * @param array  $settings
     *
     * @return array fields: списък от name, type и conditional; dynamic: има ли полета с имена, които зависят от избора
     */
    public static function getFields($kind, $calls, $settings = array())
    {
        if ($kind === 'inputs') $calls = aida_utility_ReportSource::inputFields($calls);
        if ($kind === 'columns' && is_array($settings['paramNames'] ?? null)) {
            foreach (array_keys($settings['paramNames']) as $field) {
                $calls[] = array('operation' => 'fld', 'args' => array($field));
            }
        }
        $fields = array();
        $dynamic = false;
        foreach ($calls as $call) {
            if (!in_array($call['operation'] ?? '', array('fld', 'fnc'), true)) continue;
            $args = $call['args'] ?? array();
            $field = $args[0] ?? '';
            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $field)) {
                $dynamic = true;
                continue;
            }
            if (isset($fields[$field])) continue;
            preg_match('/^\w+/', $args[1] ?? '', $type);
            $fields[$field] = array('name' => $field, 'type' => $type[0] ?? '', 'conditional' => !empty($call['conditionalInput']));
        }

        return array('fields' => array_values($fields), 'dynamic' => $dynamic);
    }
}
