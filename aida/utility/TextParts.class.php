<?php


/**
 * Порции и участъци от дълъг текст (файл, страница): позиции в знаци и редове, без бележки за модела.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_TextParts
{
    /**
     * Знаци около всяко съвпадение при четене с match (get_file, fetch_url)
     */
    const MATCH_CONTEXT = 1000;

    /**
     * Докъде (байтове) се търси край на ред, за да не се реже ред от таблица в участък
     */
    const MATCH_LINE_REACH = 500;


    /**
     * Изрязва порция от текст за подаване към модела, така че порцията да завършва на край на ред
     * (таблиците от електронни таблици не се късат по средата на ред). Когато в прозореца няма край
     * на ред, или той е толкова рано, че рязането там би върнало по-малко от половината прозорец
     * (много дълъг ред), се реже на точния брой символи.
     *
     * @param string $text   Целият текст
     * @param int    $offset Отместване (символи) на началото на порцията
     * @param int    $maxLen Максимална дължина на порцията (символи)
     *
     * @return array Масив с ключове:
     *               - text        (string) порцията (със завършващия я нов ред, ако е рязана на край на ред)
     *               - from        (int)    начално отместване
     *               - to          (int)    крайно отместване (изключително) - началото на следващата порция
     *               - truncated   (bool)   дали след порцията има още текст
     *               - totalLength (int)    обща дължина на текста в символи
     *               - lineFrom    (int)    номер на първия ред в порцията (от 1)
     *               - lineTo      (int)    номер на последния (евентуално непълен) ред в порцията
     *               - totalLines  (int)    общ брой редове в текста
     */
    public static function slice($text, $offset, $maxLen): array
    {
        $text = (string) $text;
        $totalLength = mb_strlen($text);
        $totalLines = ($totalLength === 0) ? 0 : substr_count($text, "\n") + (substr($text, -1) === "\n" ? 0 : 1);
        $offset = max(0, (int) $offset);
        $maxLen = max(1, (int) $maxLen);

        if ($offset >= $totalLength) {

            return array('text' => '', 'from' => $offset, 'to' => $offset, 'truncated' => false, 'totalLength' => $totalLength,
                         'lineFrom' => $totalLines, 'lineTo' => $totalLines, 'totalLines' => $totalLines);
        }

        $chunk = mb_substr($text, $offset, $maxLen);
        $truncated = ($offset + mb_strlen($chunk)) < $totalLength;

        // Рязане на последния край на ред в прозореца - само ако така остава поне половината
        // прозорец, иначе един много дълъг ред би давал почти празни порции
        if ($truncated) {
            $pos = mb_strrpos($chunk, "\n");
            if ($pos !== false && ($pos + 1) >= ($maxLen / 2)) {
                $chunk = mb_substr($chunk, 0, $pos + 1);
            }
        }

        $lineFrom = substr_count(mb_substr($text, 0, $offset), "\n") + 1;
        $lineTo = $lineFrom + substr_count($chunk, "\n") - (substr($chunk, -1) === "\n" ? 1 : 0);

        return array(
            'text'        => $chunk,
            'from'        => $offset,
            'to'          => $offset + mb_strlen($chunk),
            'truncated'   => $truncated,
            'totalLength' => $totalLength,
            'lineFrom'    => $lineFrom,
            'lineTo'      => $lineTo,
            'totalLines'  => $totalLines,
        );
    }


    /**
     * Регулярният израз на match: тялото без ограничители, без значение на главни и малки букви.
     *
     * @param string      $pattern Изразът, както е подаден
     * @param string|null $error   Причината, ако изразът не става - за модела
     *
     * @return string|null
     */
    public static function matchRegex($pattern, &$error = null)
    {
        $error = null;
        $regex = '~' . preg_replace('/(?<!\\\\)~/', '\\\\~', (string) $pattern) . '~iu';
        try {
            $found = @preg_match($regex, '');
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $found = false;
        }
        if ($found === false) {
            $error = 'Invalid match: give a PCRE regular expression without delimiters or flags, e.g. paypercut|paynetics.';

            return null;
        }
        if ($found === 1) {
            $error = 'The match pattern also matches empty text; give words or a pattern that needs at least one character.';

            return null;
        }

        return $regex;
    }


    /**
     * Само участъците от дълъг текст около съвпаденията на match: по MATCH_CONTEXT знака от двете
     * страни, до цели редове, слети при застъпване, всеки с позицията си за дочитане с offset.
     * Търси се от $offset; ако някои съвпадения не се побират в $maxLen, nextOffset сочи първото от тях.
     * Единично съвпадение над лимита се дава като обикновена порция (part), без повторно търсене.
     *
     * @param string $text    Целият текст
     * @param string $pattern Изразът на match (виж matchRegex())
     * @param int    $offset  Знакът, от който започва търсенето
     * @param int    $maxLen  Таван на общата дължина на участъците (знаци)
     *
     * @return array offset, totalLength, matchCount, items (from, to, lineFrom, lineTo, first, last, text), shown, nextOffset, part;
     *               или error и totalLength при неподходящ израз
     */
    public static function excerpts($text, $pattern, $offset, $maxLen): array
    {
        $text = (string) $text;
        $totalLength = mb_strlen($text);
        $offset = min(max(0, (int) $offset), $totalLength);
        $maxLen = max(1, (int) $maxLen);
        $regex = self::matchRegex($pattern, $error);
        $byteOffset = strlen(mb_substr($text, 0, $offset));
        // Броим без масив от всички съвпадения; после четем само нужните за откъсите.
        $count = $regex !== null ? iterator_count(self::textMatches($regex, $text, $byteOffset, $error)) : 0;
        if ($error !== null) {

            return array('error' => $error, 'totalLength' => $totalLength);
        }

        $res = array('offset' => $offset, 'totalLength' => $totalLength, 'matchCount' => $count, 'items' => array(), 'shown' => $count, 'nextOffset' => null, 'part' => null);
        if (!$count) return $res;

        // Прозорците са в байтове (PCRE дава байтове); знаците и редовете се броят еднократно напред
        $used = 0;
        $cursor = array(0, 0, 1);
        $next = null;
        $nextByte = null;
        $window = null;
        $matches = self::textMatches($regex, $text, $byteOffset, $error);
        for ($i = 0; $i <= $count; $i++) {
            if ($i < $count) {
                $match = $matches->current();
                $start = $match[1];
                $end = $start + strlen($match[0]);
                $largeMatch = mb_strlen($match[0]) > $maxLen;
                $matches->next();
                list($from, $to) = self::matchWindow($text, $start, $end);
                if (!$largeMatch && $window && $from <= $window['to']) {
                    // Близкото съвпадение влиза в участъка с контекста си, докато има място;
                    // вече попадналото в него влиза и без място - само до края на реда си
                    if ($window['chars'] + self::matchChars($text, $window['to'], $to) <= $maxLen) {
                        self::growMatchWindow($text, $window, $to, $i);
                        continue;
                    }
                    if ($start < $window['to']) {
                        self::growMatchWindow($text, $window, self::matchLineEnd($text, $end), $i);
                        continue;
                    }
                }
            }
            if ($window) {
                $item = self::describeWindow($text, $window, $cursor);
                $length = mb_strlen(self::formatExcerpt($item, $count));
                if ($res['items'] && $used + $length > $maxLen) {
                    $next = $window['first'];
                    $nextByte = $window['matchStart'];
                    break;
                }
                $res['items'][] = $item;
                $used += $length;
            }
            if ($i < $count) {
                if ($largeMatch) {
                    if ($res['items']) {
                        $next = $i;
                        $nextByte = $start;
                        break;
                    }
                    // Повторното търсене от средата може да пропусне остатъка (напр. BEGIN.*END).
                    $res['part'] = self::slice($text, self::matchChars($text, 0, $start), $maxLen);

                    return $res;
                }
                $from = $window ? max($from, $window['to']) : $from;
                $window = array('from' => $from, 'to' => $to, 'first' => $i, 'last' => $i, 'matchStart' => $start, 'chars' => self::matchChars($text, $from, $to));
            }
        }

        if ($next !== null) {
            self::advanceMatchCursor($text, $cursor, $nextByte);
            $res['shown'] = $next;
            $res['nextOffset'] = $cursor[0];
        }

        return $res;
    }


    /**
     * Участъкът със заглавие, както влиза в текста за модела. По дължината му excerpts() пълни порцията
     */
    public static function formatExcerpt($item, $count): string
    {
        $which = $item['first'] === $item['last'] ? 'match ' . $item['first'] : 'matches ' . $item['first'] . '-' . $item['last'];

        return "[Excerpt: characters {$item['from']}-{$item['to']} (lines {$item['lineFrom']}-{$item['lineTo']}), {$which} of {$count}]\n"
            . aida_utility_ExternalData::wrap($item['text']);
    }


    /** Последователни PCRE съвпадения с байтови позиции, без натрупване на текста и подгрупите. */
    protected static function textMatches($regex, $text, $offset, &$error): Generator
    {
        // Една UTF-8 проверка, вместо повторна проверка на целия текст при всяка позиция.
        if (preg_match('//u', $text) === false) {
            $error = 'The match pattern is too complex for this content; use simpler words or alternatives.';

            return;
        }
        // След празно съвпадение PCRE първо търси непразно на същото място.
        // NO_JIT запазва NOTEMPTY_ATSTART и при PCRE на PHP 7.4.
        $retryRegex = '~(*NO_JIT)(*NOTEMPTY_ATSTART)' . substr($regex, 1) . 'A';
        $retry = false;
        $length = strlen($text);
        while ($offset <= $length) {
            $found = preg_match($retry ? $retryRegex : $regex, $text, $match, PREG_OFFSET_CAPTURE, $offset);
            if ($found === false) {
                $error = 'The match pattern is too complex for this content; use simpler words or alternatives.';

                return;
            }
            if (!$found) {
                if (!$retry || $offset === $length) return;
                // Прескачаме един цял UTF-8 знак само ако непразната алтернатива липсва.
                $offset++;
                while ($offset < $length && (ord($text[$offset]) & 0xc0) === 0x80) $offset++;
                $retry = false;
                continue;
            }

            yield $match[0];
            $offset = $match[0][1] + strlen($match[0][0]);
            $retry = $match[0][0] === '';
        }
    }


    /**
     * Байтовете на участъка около едно съвпадение: MATCH_CONTEXT знака от двете страни,
     * разширени до краищата на редовете им, ако са по-близо от MATCH_LINE_REACH байта.
     */
    protected static function matchWindow($text, $start, $end)
    {
        $reach = 4 * self::MATCH_CONTEXT;
        $base = max(0, $start - $reach);
        $before = preg_replace('/^[\x80-\xBF]+/', '', substr($text, $base, $start - $base));
        $from = $start - strlen(mb_substr($before, -self::MATCH_CONTEXT));
        $to = $end + strlen(mb_substr(substr($text, $end, $reach), 0, self::MATCH_CONTEXT));
        if ($from > 0 && $text[$from - 1] !== "\n") {
            $base = max(0, $from - self::MATCH_LINE_REACH);
            $newLine = strrpos(substr($text, $base, $from - $base), "\n");
            if ($newLine !== false) $from = $base + $newLine + 1;
        }

        return array($from, self::matchLineEnd($text, $to));
    }


    /** Байтът след края на реда, ако той е по-близо от MATCH_LINE_REACH; иначе самият $to. */
    protected static function matchLineEnd($text, $to)
    {
        if ($to >= strlen($text) || $text[$to - 1] === "\n") return $to;
        $newLine = strpos(substr($text, $to, self::MATCH_LINE_REACH), "\n");

        return $newLine === false ? $to : $to + $newLine + 1;
    }


    /** Брой знаци между два байта на текста; 0, ако краят не е след началото. */
    protected static function matchChars($text, $from, $to)
    {
        return $to > $from ? mb_strlen(substr($text, $from, $to - $from)) : 0;
    }


    /** Разширява участъка до байта $to и добавя съвпадението $i към него. */
    protected static function growMatchWindow($text, &$window, $to, $i)
    {
        $window['chars'] += self::matchChars($text, $window['to'], $to);
        $window['to'] = max($window['to'], $to);
        $window['last'] = $i;
    }


    /** Данните за участъка: позицията му в знаци и редове, кои съвпадения съдържа и текстът му. */
    protected static function describeWindow($text, $window, &$cursor)
    {
        self::advanceMatchCursor($text, $cursor, $window['from']);
        $body = substr($text, $window['from'], $window['to'] - $window['from']);

        return array('from' => $cursor[0], 'to' => $cursor[0] + mb_strlen($body), 'lineFrom' => $cursor[2],
            'lineTo' => $cursor[2] + substr_count($body, "\n") - (substr($body, -1) === "\n" ? 1 : 0),
            'first' => $window['first'] + 1, 'last' => $window['last'] + 1, 'text' => rtrim($body, "\r\n"));
    }


    /** Премества курсора (знак, байт, ред) напред до байта; участъците вървят само напред. */
    protected static function advanceMatchCursor($text, &$cursor, $byte)
    {
        if ($byte <= $cursor[1]) return;
        $segment = substr($text, $cursor[1], $byte - $cursor[1]);
        $cursor = array($cursor[0] + mb_strlen($segment), $byte, $cursor[2] + substr_count($segment, "\n"));
    }
}
