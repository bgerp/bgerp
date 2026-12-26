<?php


/**
 * Местните команди на Аида: договорът и изпълнението им, без описанията за модела (те са в smart).
 * Командата `users.get` е в `aida_command_Users`: частта преди точката е името на класа.
 * Всеки клас има getCommands() и run($command, $args, $context). Договорът е: version, write (променя ли данни),
 * params (JSON Schema) и по желание packs (нужните пакети) и secretFolders (false - чете и без границата за
 * секретни папки). Резултатът е масив с прости данни, който се записва в JSON.
 * Класовете в aida/ минават в bgerp, затова не ползват ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_Commands
{
    /**
     * Договорът на командата или null, ако я няма
     *
     * @param string $command
     *
     * @return array|null
     */
    public static function get($command)
    {
        $class = self::getClass($command);
        $contract = $class ? (cls::get($class)->getCommands()[$command] ?? null) : null;
        // Без изрично write командата се брои за записваща
        if ($contract) $contract['write'] = ($contract['write'] ?? true) !== false;

        return $contract;
    }


    /**
     * Проверява версията, пакетите и аргументите и изпълнява командата. Правата проверява самата тя
     *
     * @param string $command
     * @param int    $version
     * @param array  $args
     * @param array  $context - userId: кой пита, той е и текущият потребител; addedRoles: ролите, които Аида му
     *                          добавя само за четене; types: какво добавя към каталога на типовете; throughAida: функция за филтъра „през Аида“;
     *                          reactivationChecks: функция, която по id-та на фирми връща последните им проверки.
     *                          Попълва се в самата инсталация, не идва от сървъра
     *
     * @return array данните или array('error' => array('code', 'message', ...))
     */
    public static function run($command, $version, $args, $context)
    {
        $contract = self::get($command);
        if (!$contract) return self::error('unavailable', "Unknown command: {$command}");
        if ((int) $version !== (int) $contract['version']) return self::error('unsupported_version', "Unsupported version of {$command}: {$version}");
        foreach (arr::make($contract['packs'] ?? '', true) as $pack) {
            if (!core_Packs::isInstalled($pack)) return self::error('unavailable', "Package not installed: {$pack}");
        }
        $invalid = self::getInvalidParams($contract['params'], $args);
        if ($invalid) return self::error('invalid_params', implode(' ', $invalid), array('invalidParams' => array_keys($invalid)));
        // Част от проверките в ядрото са само за текущия потребител
        if ((int) ($context['userId'] ?? 0) !== (int) core_Users::getCurrent()) return self::error('forbidden', 'The asking user is not the current one.');

        $skipBoundary = ($contract['secretFolders'] ?? true) === false;
        if ($skipBoundary) Mode::push('aiSecretFolderCheck', true);
        try {
            return cls::get(self::getClass($command))->run($command, $args, $context);
        } finally {
            if ($skipBoundary) Mode::pop('aiSecretFolderCheck');
        }
    }


    /**
     * Грешка във вида от протокола
     *
     * @return array
     */
    public static function error($code, $message, $extra = array())
    {
        return array('error' => array('code' => $code, 'message' => $message) + $extra);
    }


    /**
     * Класът на командата или null
     */
    protected static function getClass($command)
    {
        if (!is_string($command) || !preg_match('/^([a-z][a-zA-Z0-9]*)\.[a-z][a-zA-Z0-9]*$/D', $command, $m)) return null;
        $class = 'aida_command_' . ucfirst($m[1]);

        return cls::load($class, true) ? $class : null;
    }


    /**
     * Липсващите, непознатите и грешните по вид аргументи: име => обяснение. null на незадължителен е като пропуснат
     */
    protected static function getInvalidParams($schema, $args)
    {
        $checks = array('string' => array('is_string', 'text'), 'integer' => array('is_int', 'an integer'), 'boolean' => array('is_bool', 'true or false'),
            'array' => array('is_array', 'an array'), 'object' => array('is_array', 'an object'), 'number' => array(null, 'a finite number'));
        $required = $schema['required'] ?? array();
        $invalid = array();
        foreach ($required as $name) {
            if (!isset($args[$name])) $invalid[$name] = "{$name} is required.";
        }
        foreach ($args as $name => $value) {
            if (isset($invalid[$name]) || ($value === null && isset($schema['properties'][$name]))) continue;
            $check = $checks[$schema['properties'][$name]['type'] ?? ''] ?? null;
            if (!$check) {
                $invalid[$name] = "Unknown parameter: {$name}.";
            } elseif (!($check[0] ? $check[0]($value) : (is_int($value) || is_float($value)))) {
                $invalid[$name] = "{$name} must be {$check[1]}.";
            }
        }

        return $invalid;
    }
}
