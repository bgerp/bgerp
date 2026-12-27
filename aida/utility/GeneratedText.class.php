<?php


/**
 * Нормализиране на текста, който Аида пише: прави кавички и тирета, без латински букви в кирилска дума.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_GeneratedText
{
    /** Оригинални данни в текущото извикване на инструмент, включително вложени извиквания. */
    protected static $sourceScopes = array();


    public static function pushSources($texts)
    {
        self::$sourceScopes[] = (array) $texts;
    }


    public static function popSources()
    {
        array_pop(self::$sourceScopes);
    }


    /**
     * Нормализира само свободен генериран текст. Код, адреси, структура и
     * подадени оригинални фрагменти се запазват без промяна.
     * $restoreTag($tag, $sources) поправя самостоятелен таг [elm=aida-...] извън код и цитати, със същата дължина в байтове.
     */
    public static function normalize($text, $preservedTexts = array(), $restoreTag = null)
    {
        if (!is_string($text) || $text === '') {
            return $text;
        }

        $trimmed = ltrim($text);
        if (isset($trimmed[0]) && $trimmed[0] === '"') {
            json_decode($trimmed);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $text;
            }
        }

        // Без схема не можем да различим текст от идентификатор в JSON.
        // Запазваме и непълен JSON, за да не повредим последващото му възстановяване.
        // [1] пред текст е библиографска препратка, а самостоятелното [1] остава JSON.
        $startsWithCitation = preg_match('/\A\s*\[\d+\]\s*\S/u', $text);
        if (!$startsWithCitation && preg_match('/\A\s*(?:\{|\[\s*(?:[\[\]{}"0-9-]|true\b|false\b|null\b))/u', $text)) {
            return $text;
        }

        $replacements = array(
            "\u{2014}" => '-',
            "\u{2013}" => '-',
            "\u{201C}" => '"',
            "\u{201D}" => '"',
            "\u{201E}" => '"',
            "\u{2018}" => "'",
            "\u{2019}" => "'",
            "\u{201A}" => "'",
            "\u{2026}" => '...',
        );
        // Един проход запазва вложените граници (напр. обратни кавички в HTML атрибут).
        // Незатворен код/маркер пази остатъка, вместо да отгатва края му.
        $pattern = <<<'REGEX'
~
    ^[ \t]{0,3}(?<fence>`{3,}|\x7E{3,})[^\r\n]*\R[\s\S]*?(?:^[ \t]{0,3}\k<fence>(?:(?<=`)`*|(?<=\x7E)\x7E*)[ \t]*(?:\R|\z)|\z)
  | (?<!`)(?<ticks>`+)(?!`)[\s\S]*?(?:(?<!`)\k<ticks>(?!`)|\z)
  | \[code(?:=[^\]\r\n]*)?\][\s\S]*?(?:\[/code\]|\z)
  | <(?<raw>pre|code|script|style|textarea)\b(?:[^<>"']+|"[^"]*"|'[^']*')*>[\s\S]*?(?:</\k<raw>\s*>|\z)
  | (?<bq>\[quote(?:=[^\]\r\n]*)?\](?:(?&bq)|(?!\[/?quote(?:=|\]))[\s\S])*?(?:\[/quote\]|\z))
  | (?<hq><blockquote\b(?:[^<>"']+|"[^"]*"|'[^']*')*>(?:(?&hq)|(?!</?blockquote\b)[\s\S])*?(?:</blockquote\s*>|\z))
  | <!--[\s\S]*?(?:-->|\z)
  | <[!?/a-z](?:[^<>"']+|"[^"]*(?:"|\z)|'[^']*(?:'|\z))*(?:>|\z)
  | \]\((?:[^()\r\n]+|\([^()\r\n]*\))*(?:\)|\z)
  | ^[ \t]{0,3}>[^\r\n]*(?:\R[ \t]{0,3}>[^\r\n]*)*
  | ^(?:\t|[ ]{4})[^\r\n]+
  | (?:[a-z][a-z0-9+.-]*://|mailto:|www\.)[^\s<>"'`\[\]]+
  | \[(?:/?[a-z][a-z0-9_]*(?:=[^\]\r\n]*)?|\#[^\]\r\n]*\#)\]
  | \{\{[^\r\n]*?\}\}
  | &[a-z0-9\#]+;
  | (?<![\pL\pN_])[a-z_][a-z0-9_]*[\x{2013}\x{2014}][a-z0-9_]*[0-9][a-z0-9_-]*(?![\pL\pN_])
  | (?<![\pL\pN_])(?-i:[A-Z0-9_]+[\x{2013}\x{2014}][A-Z0-9_\x{2013}\x{2014}-]+)(?![\pL\pN_])
~imux
REGEX;
        if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE) === false) {
            return $text;
        }
        $sources = array_merge((array) $preservedTexts, ...self::$sourceScopes);
        $ranges = $checkedTags = array();
        foreach ($matches[0] as $match) {
            if ($restoreTag && strpos($match[0], '[elm=aida-') === 0) {
                $tag = $checkedTags[$match[0]] ??= call_user_func($restoreTag, $match[0], $sources);
                if ($tag !== $match[0]) $text = substr_replace($text, $tag, $match[1], strlen($match[0]));
            }
            $ranges[] = array($match[1], $match[1] + strlen($match[0]));
        }

        // Обединяваме защитените участъци, без да заменяме синтаксис с маркери.
        foreach ($sources as $source) {
            if (!is_string($source) || $source === ''
                || ($source === self::fixMixedScriptWords(strtr($source, $replacements)) && strpos($source, '«') === false)
                || ($source !== $text && !preg_match('/[\pL\pN]/u', $source))) {
                continue;
            }
            $offset = 0;
            while (($start = strpos($text, $source, $offset)) !== false) {
                $offset = $start + 1;
                $ranges[] = array($start, $start + strlen($source));
            }
        }
        usort($ranges, function ($a, $b) { return $a[0] <=> $b[0]; });
        $merged = array();
        foreach ($ranges as $range) {
            $last = count($merged) - 1;
            if ($last >= 0 && $range[0] <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $range[1]);
            } else {
                $merged[] = $range;
            }
        }
        $prefix = "\x1A" . md5($text) . ':';
        while (strpos($text, $prefix) !== false) $prefix .= ':';
        $protected = array();
        $result = '';
        $offset = 0;
        foreach ($merged as $range) {
            $key = $prefix . count($protected) . "\x1A";
            $protected[$key] = substr($text, $range[0], $range[1] - $range[0]);
            $result .= substr($text, $offset, $range[0] - $offset) . $key;
            $offset = $range[1];
        }
        $result .= substr($text, $offset);
        // Кавички около защитен участък също са част от свободния текст.
        return strtr(self::fixMixedScriptWords(strtr(self::straightenGuillemets($result), $replacements)), $protected);
    }


    /**
     * Латинските букви с кирилски двойник в иначе кирилска дума стават кирилски ("бpaк" -> "брак")
     */
    protected static function fixMixedScriptWords($text)
    {
        $map = array('a' => 'а', 'c' => 'с', 'e' => 'е', 'o' => 'о', 'p' => 'р', 'x' => 'х', 'y' => 'у',
            'A' => 'А', 'B' => 'В', 'C' => 'С', 'E' => 'Е', 'H' => 'Н', 'K' => 'К', 'M' => 'М', 'O' => 'О', 'P' => 'Р', 'T' => 'Т', 'X' => 'Х');

        $res = preg_replace_callback('/\p{L}*\p{Cyrillic}\p{L}*/u', function ($m) use ($map) {
            // Думата се пипа само ако цялата ѝ латиница има кирилски двойник
            if (!preg_match('/\p{Latin}/u', $m[0]) || preg_match('/[^\p{Cyrillic}aceopxyABCEHKMOPTX]/u', $m[0])) {
                return $m[0];
            }

            return strtr($m[0], $map);
        }, $text);

        return is_string($res) ? $res : $text;
    }


    /**
     * Оригинални текстови стойности и редове от вход или резултат на инструмент.
     * Не променя източника; списъкът служи само за защита на повторени фрагменти.
     */
    public static function getPreserved($values)
    {
        $result = array();
        $visit = function ($value) use (&$visit, &$result) {
            if (is_array($value) || is_object($value)) {
                foreach ((array) $value as $part) {
                    $visit($part);
                }
            } elseif (is_string($value) && $value !== '') {
                $decoded = json_decode($value, true);
                if (is_array($decoded) || is_string($decoded)) {
                    $visit($decoded);
                }
                foreach (array_merge(array($value), preg_split('/\R/u', $value) ?: array()) as $line) {
                    $line = trim($line);
                    if ($line !== '') {
                        $result[$line] = $line;
                    }
                }
            }
        };
        $visit($values);
        return array_values($result);
    }


    /**
     * Двойка « » са кавички; единичен » е разделител в имената на полетата (Настройки » ai).
     *
     * @param string $text
     *
     * @return string
     */
    protected static function straightenGuillemets($text)
    {
        return preg_replace('/\x{00AB}([^\x{00AB}\x{00BB}]*)\x{00BB}/u', '"$1"', $text) ?? $text;
    }
}
