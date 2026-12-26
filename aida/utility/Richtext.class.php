<?php


/**
 * Текстът от модела като richtext на системата: останалият Markdown, разкъсаните тагове и хендлърите.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Richtext
{
    /**
     * Поправя дефектно AI оформление след JSON декодирането на richtext поле: разкъсани
     * bbCode тагове, [info] вместо [bInfo] и двойно ескейпнати нови редове (\n) в текст с абзаци.
     * Общо за отговорите на агентите (ai_AutoReply) и за разговорите с Аида.
     *
     * @param string $text
     *
     * @return string
     */
    public static function normalize($text)
    {
        $text = (string) $text;
        $tags = 'b|i|u|h[1-6]|aleft|acenter|aright|ajustify|bQuote|bError|bOk|bTip|bInfo|bWarn|bQuestion';
        // Останал Markdown става bbCode, извън [code], [md] и inline код; преди защитата на адресите,
        // защото Markdown връзката съдържа адреса си
        $protectedBlocks = '\[code(?:=[^\]]*)?\].*?(?:\[/code\]|\z)|\[md\].*?(?:\[/md\]|\z)'
            . '|\x60{3}.*?(?:\x60{3}|\z)|\x60{2}.*?\x60{2}|(?m:^[ \t]{0,3}\x7E{3,}[^\r\n]*\R.*?(?:^[ \t]{0,3}\x7E{3,}[ \t]*\r?$|\z))';
        $blocks = preg_split('~(' . $protectedBlocks . '|\x60[^\x60\n]*\x60)~is', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $hasInfo = false;
        foreach ($blocks as $i => $block) {
            if ($i % 2 === 0) {
                $block = self::fromMarkdown(self::plainHandles($block));
                // След Markdown връзките, за да запазим етикета на [info](url).
                $blocks[$i] = preg_replace('~\[\s*(/?)\s*info\s*\]~i', '[$1bInfo]', $block, -1, $count);
                $hasInfo = $hasInfo || $count;
            }
        }
        // Поправяме двойно ескейпнато оформление само при текст с bbCode и абзаци.
        $escapedLayout = strpos($text, "\n") === false
            && preg_match('/(?:\\\\r\\\\n|\\\\n){2}/', $text)
            && ($hasInfo || preg_match('~\[\s*/?\s*(?:' . $tags . ')\s*\]~i', $text));
        $text = implode('', $blocks);

        // Кодът, Markdown блоковете, адресите и файловите пътища могат да съдържат буквални \n.
        $parts = preg_split('~(' . $protectedBlocks . '|\x60[^\x60]*\x60|(?:https?|ftp)://[^\s<>\[\]]+|[A-Za-z]:\\\\[^\s<>\[\]]+|\\\\\\\\[^\s<>\[\]]+)~is',
            $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            if ($i % 2) {
                continue;
            }
            if ($escapedLayout) {
                $part = str_replace(array('\r\n', '\n', '\r'), "\n", $part);
            }
            $parts[$i] = preg_replace('~\[\s*(/?)\s*(' . $tags . ')\s*\]~i', '[$1$2]', $part);
        }

        return implode('', $parts);
    }


    /**
     * Хендлъри, оформени като Markdown връзка или в квадратни скоби, като чист хендлър:
     * [#Msg123](#Msg123) и [#Msg123] стават #Msg123, [текст](#Msg123) - „текст (#Msg123)“
     *
     * @param string $text
     *
     * @return string
     */
    public static function plainHandles($text)
    {
        $handle = '#[A-Za-z]{1,6}\d+!?';
        $text = preg_replace_callback('~\[([^\[\]]+)\]\((' . $handle . ')\)~', function ($m) {
            return trim($m[1]) === $m[2] ? $m[2] : $m[1] . ' (' . $m[2] . ')';
        }, $text);

        return preg_replace('~\[(' . $handle . ')\](?!\()~', '$1', $text);
    }


    /**
     * Обръща маркдаун в bbCode (само в рамките на един ред): **bold**, [текст](url) и
     * заглавия от # до ######
     *
     * @param string $text
     *
     * @return string
     */
    public static function fromMarkdown($text)
    {
        // Замяна на **bold** с [b]bold[/b] (само в рамките на реда)
        $text = preg_replace('/\*\*([^*\n]+?)\*\*/', '[b]$1[/b]', $text);

        // Замяна на [текст](url) с [link=url]текст[/link]; само за адреси, не за bbCode тагове
        $text = preg_replace('/\[([^\[\]\/=][^\[\]]*)\]\(((?:https?|ftp|mailto):[^)\s]+)\)/', '[link=$2]$1[/link]', $text);

        // Markdown списък с тире в началото на реда - bbCode списък
        $text = preg_replace('/^(\s*)- (?=\S)/m', '$1* ', $text);

        // Замяна на Markdown заглавия (от # до ######); интервалът е задължителен, за да не се
        // бърка с хендлър (#Sal123) в началото на реда
        $text = preg_replace_callback('/^(#{1,6}) +(.+)$/m', function ($matches) {
            $level = strlen($matches[1]);
            return "[h{$level}]{$matches[2]}[/h{$level}]";
        }, $text);

        return $text;
    }
}
