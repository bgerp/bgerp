<?php


/**
 * Умение на Аида във файл на пакет: {пакет}/skills/*.skill.txt
 *
 * Редовете name, description, по избор requiresPacks, tools, requires и visualGroups, накрая content.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_SkillFile
{
    /**
     * @param string $source
     *
     * @return array|null частите като текст; null - не е в този формат
     */
    public static function parse($source)
    {
        $source = preg_replace('/^\xEF\xBB\xBF/', '', str_replace(array("\r\n", "\r"), "\n", (string) $source));
        if (!preg_match('/\A\s*name:[ \t]*([^\n]+)\n\s*description:[ \t]*(.*?)\n\s*(?:requiresPacks:[ \t]*(.*?)\n\s*)?(?:tools:[ \t]*(.*?)\n\s*)?(?:requires:[ \t]*(.*?)\n\s*)?(?:visualGroups:[ \t]*(.*?)\n\s*)?content:[ \t]*\n(.*)\z/s', $source, $m)) return null;

        return array('name' => $m[1], 'description' => trim(self::joinLines($m[2])), 'requiresPacks' => self::joinLines($m[3]), 'tools' => $m[4], 'requires' => $m[5], 'visualGroups' => $m[6], 'content' => trim(self::joinLines($m[7])));
    }


    /** Маха продълженията с \ и отстъпа на следващия ред, без да добавя интервал */
    public static function joinLines($text)
    {
        return preg_replace('/\\\\\R[ \t]*/', '', (string) $text);
    }


    /** @return string[] имената от ред като tools */
    public static function getNames($line)
    {
        return preg_split('/[\s,]+/', self::joinLines($line), -1, PREG_SPLIT_NO_EMPTY);
    }


    /**
     * Файловете с умения на пакетите: с едно име печели първото хранилище, както при класовете
     *
     * @param string[] $packs
     *
     * @return array път от пакета нататък => файл
     */
    public static function find($packs)
    {
        $res = array();
        foreach ($packs as $pack) {
            if (!preg_match('/\A[a-z][a-z0-9_]*\z/i', (string) $pack)) continue;
            foreach (array_keys(core_App::getRepos()) as $base) {
                foreach (glob("{$base}/{$pack}/skills/*.skill.txt") ?: array() as $file) $res += array("/{$pack}/skills/" . basename($file) => $file);
            }
        }

        return $res;
    }
}
