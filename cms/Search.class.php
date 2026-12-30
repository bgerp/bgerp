<?php


/** Spelling suggestions for public CMS searches. The ERP search syntax stays intact. */
class cms_Search
{
    /** Keep the spelling used in public titles alongside the transliterated index. */
    public static function addWords(&$words, $indexed, $title, &$labels)
    {
        foreach (explode(' ', (string) $indexed) as $word) {
            if (strlen($word) > 3 && ctype_alpha($word)) $words[$word] = true;
        }
        if (is_array($labels) && preg_match_all('/\p{L}{4,}/u', mb_strtolower(strip_tags((string) $title)), $matches)) {
            foreach ($matches[0] as $label) {
                $word = plg_Search::normalizeText($label);
                if (!isset($words[$word])) continue;
                if (isset($labels[$word]) && $labels[$word] !== $label) {
                    // A Latin title and a Cyrillic title may have the same ASCII index key.
                    if (preg_match('/\p{Cyrillic}/u', $label)) {
                        $labels['cyrillic:' . $word] = $label;
                        continue;
                    }
                    $labels['cyrillic:' . $word] = $labels[$word];
                }
                $labels[$word] = $label;
            }
        }
    }


    /** At most two edits, including adjacent transpositions. The search index is ASCII. */
    private static function distance($a, $b, $limit)
    {
        $d = levenshtein($a, $b);
        if ($d < 2 || $d > 2 * $limit) return $d;
        $n = strlen($a);
        $m = strlen($b);
        for ($i = 0; $i + 1 < $n; ++$i) {
            if ($a[$i] === ($b[$i] ?? null)) continue;
            $swap = $a;
            $swap[$i] = $a[$i + 1];
            $swap[$i + 1] = $a[$i];
            if ($swap === $b) return 1;
            if ($limit === 1 || $d === 2) return $d;
            if (levenshtein($swap, $b) === 1) return 2;
            if ($n === $m && self::distance($swap, $b, 1) === 1) return 2;
            // A deletion or substitution may precede the transposition.
            if ($m > $n) return self::distance($b, $a, $limit);
            if ($n > $m) return 1 + self::distance(substr($a, $i + 1), substr($b, $i), 1);

            return 1 + self::distance(substr($a, $i + 1), substr($b, $i + 1), 1);
        }

        return $d;
    }


    private static function closest($word, &$dictionary)
    {
        $len = strlen($word);
        $best = $len >= 8 ? 2 : 1;
        $matches = array();
        foreach ($dictionary as $lengths) {
            for ($n = max(4, $len - $best); $n <= $len + $best; ++$n) {
                foreach ($lengths[$n] ?? array() as $candidate) {
                    $d = self::distance($word, $candidate, $best);
                    if ($d > $best) continue;
                    if ($d < $best) {
                        $matches = array();
                        $best = $d;
                    }
                    $matches[$candidate] = $candidate;
                }
            }
        }

        return array_values($matches);
    }


    /** Never drop an unknown word or correct codes, numbers, exclusions or quoted phrases. */
    public static function correct($query, $dictionary, $labels, &$suggestions)
    {
        $suggestions = array();
        $tokens = preg_split('/(\s+|"[^"]*(?:"|$))/u', $query, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (!$tokens) return null;
        $known = function ($word) use (&$dictionary) {
            return $word !== '' && in_array($word, $dictionary[$word[0]][strlen($word)] ?? array(), true);
        };
        $choices = array();
        $attempts = 0;
        foreach (array_keys($tokens) as $i) {
            $token = $tokens[$i];
            if (!preg_match("/^\p{L}+(?:['’]\p{L}+)?$/uD", $token) || preg_match('/^[A-Z]{2,}$/D', $token)) continue;
            $word = plg_Search::normalizeText(str_replace('’', "'", $token), array("'"));
            if (!$word || $known($word)) continue;
            $prefix = preg_match('/\p{Cyrillic}/u', $token) ? 'cyrillic:' : '';
            if (isset($tokens[$i+2]) && trim($tokens[$i+1]) === '' && preg_match('/^\p{L}+$/uD', $tokens[$i+2])
                && !preg_match('/^[A-Z]{2,}$/D', $tokens[$i+2])) {
                $joined = $word . plg_Search::normalizeText($tokens[$i+2]);
                if ($known($joined)) {
                    $tokens[$i] = $token . $tokens[$i+2];
                    $tokens[$i+1] = $tokens[$i+2] = '';
                    continue;
                }
            }
            if (mb_strlen($token) < 4 || strlen($word) > 40 || ++$attempts > 8) continue;
            $stem = preg_replace('/(te|to|ta|at|yat|ska)$/D', '', $word);
            $matches = $stem !== $word && $known($stem) ? array($stem) : self::closest($word, $dictionary);
            if (count($matches) === 1) {
                $tokens[$i] = $labels[$prefix . $matches[0]] ?? $labels[$matches[0]] ?? $matches[0];
            } elseif ($matches) {
                if ($choices) return null;
                foreach ($matches as $match) {
                    if (isset($labels[$match])) $choices[$i][] = $labels[$prefix . $match] ?? $labels[$match];
                }
            }
        }
        foreach ($choices as $i=>$options) {
            foreach (array_slice($options, 0, 3) as $option) {
                $tokens[$i] = $option;
                $suggestions[] = implode('', $tokens);
            }

            return null;
        }
        $result = implode('', $tokens);

        return $result !== $query ? $result : null;
    }
}
