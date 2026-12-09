<?php


/** Shared presentation of JSON in rich text and file previews. */
class core_JsonView
{
    const MAX_BYTES = 1000000;


    public static function render($source)
    {
        $notice = '';
        if (strlen($source) > self::MAX_BYTES) {
            $source = mb_strcut($source, 0, self::MAX_BYTES, 'UTF-8');
            $notice = tr('Показана е част от съдържанието');
        }
        if (substr($source, 0, 3) === "\xef\xbb\xbf") $source = substr($source, 3);
        if ($notice === '') {
            json_decode($source, true);
            if (json_last_error() !== JSON_ERROR_NONE) $notice = tr('Невалиден JSON') . ' (' . json_last_error_msg() . ')';
        }
        $body = $notice === '' ? self::highlight($source) : null;
        if ($body === null) $body = self::escape($source);
        $block = type_Richtext::wrapCodeBlock("<pre class='rich-text json-view no-spell-check'>{$body}</pre>");

        return ($notice === '' ? '' : '<small>' . self::escape($notice) . '</small>') . $block;
    }


    private static function escape($text)
    {
        return core_ET::escape(htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }


    /** Format tokens rather than decoded PHP values so even very large numbers remain exact. */
    private static function highlight($source)
    {
        $out = '';
        $depth = 0;
        $previous = '';
        $length = strlen($source);
        $tokens = 0;
        for ($offset = 0; $offset < $length;) {
            $offset += strspn($source, " \r\n\t", $offset);
            if ($offset === $length) break;
            if (!preg_match('~\G(?:"(?:[^"\\\\]++|\\\\.)*+"|[{}\[\],:]|[^\s{}\[\],:"]++)~s', $source, $match, 0, $offset)) return null;
            $token = $match[0];
            $offset += strlen($token);
            $closing = $token === '}' || $token === ']';
            $opened = $previous === '{' || $previous === '[';
            if ($closing) $depth--;
            if ($previous === ',' || ($closing && !$opened) || ($opened && !$closing)) {
                $out .= "\n" . str_repeat('  ', $depth);
            }
            if (strlen($token) === 1 && strpos('{}[],:', $token) !== false) {
                $out .= $token === ':' ? ': ' : $token;
            } else {
                $char = $token[0];
                if ($char === '"') {
                    $next = $offset + strspn($source, " \r\n\t", $offset);
                    $class = ($source[$next] ?? '') === ':' ? 'key' : 'string';
                } else {
                    $class = ($char === '-' || ctype_digit($char)) ? 'number' : 'literal';
                }
                $out .= "<span class='json-{$class}'>" . self::escape($token) . '</span>';
            }
            if ($token === '{' || $token === '[') $depth++;
            $previous = $token;
            // Bound markup expansion for dense or deeply nested data.
            if (++$tokens > 50000 || strlen($out) > 4 * self::MAX_BYTES) return null;
        }

        return $out;
    }
}
