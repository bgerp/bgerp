<?php


/**
 * Умение на Аида във файл на пакет: {пакет}/skills/*.skill.txt
 *
 * Редовете name, description, по избор audience (partner - за Аида в портала за партньори, all - за двете), requiresPacks, tools, requires и visualGroups, накрая content.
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
    /** За кого е умението: за Аида на колегите, само за Аида в портала за партньори или за двете */
    const INTERNAL = 'internal';
    const PARTNER = 'partner';
    const ALL = 'all';


    /**
     * @param string $source
     *
     * @return array|null частите като текст; null - не е в този формат
     */
    public static function parse($source)
    {
        $source = preg_replace('/^\xEF\xBB\xBF/', '', str_replace(array("\r\n", "\r"), "\n", (string) $source));
        if (!preg_match('/\A\s*name:[ \t]*([^\n]+)\n\s*description:[ \t]*(.*?)\n\s*(?:audience:[ \t]*([^\n]*)\n\s*)?(?:requiresPacks:[ \t]*(.*?)\n\s*)?(?:tools:[ \t]*(.*?)\n\s*)?(?:requires:[ \t]*(.*?)\n\s*)?(?:visualGroups:[ \t]*(.*?)\n\s*)?content:[ \t]*\n(.*)\z/s', $source, $m)) return null;

        return array('name' => $m[1], 'description' => trim(self::joinLines($m[2])), 'audience' => strtolower(trim($m[3])) ?: self::INTERNAL,
            'requiresPacks' => self::joinLines($m[4]), 'tools' => $m[5], 'requires' => $m[6], 'visualGroups' => $m[7], 'content' => trim(self::joinLines($m[8])));
    }


    /**
     * Текстът на общо умение за едната Аида: без частите между <internal> и </internal> или <partner> и </partner>,
     * които са за другата
     *
     * @param string $text
     * @param string $audience INTERNAL или PARTNER
     *
     * @return string|null null - сбъркани тагове
     */
    public static function forAudience($text, $audience)
    {
        $res = '';
        $open = null;
        // Тагът, който е сам на ред, не оставя празен ред
        foreach (preg_split('~((?:(?<=\n)|\A)[ \t]*</?(?:internal|partner)>[ \t]*(?:\n|\z)|</?(?:internal|partner)>)~i', str_replace(array("\r\n", "\r"), "\n", (string) $text), -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
            if ($i % 2 === 0) {
                if ($open === null || $open === $audience) $res .= $part;
                continue;
            }
            $tag = strtolower(trim($part));
            $name = trim($tag, '</>');
            if (($tag[1] === '/') !== ($open !== null) || ($open !== null && $open !== $name)) return null;
            $open = $open === null ? $name : null;
        }
        // Написан с грешка таг не бива да остави вътрешен текст в общата част
        if ($open !== null || preg_match('~<\s*/?\s*(?:internal|partner)\b~i', $res)) return null;

        return trim(preg_replace('/\n{3,}/', "\n\n", $res));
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
