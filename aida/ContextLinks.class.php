<?php


/**
 * Връзките към системата във въпроса, описани за сървъра на Аида (инсталация без smart)
 *
 * @category  bgerp
 * @package   aida
 *
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_ContextLinks extends aida_utility_InternalLinks
{
    /** Документът, нишката или папката с номера и заглавието */
    protected static function describeContext($context)
    {
        $lines = array();
        foreach (ai_DialogContext::getData($context) as $item) {
            $id = $item['handle'] ?? (isset($item['id']) ? ($item['type'] === 'folder' ? '#F' : '') . $item['id'] : '');
            $line = trim($item['type'] . ' ' . $id . (isset($item['kind']) ? ' (' . $item['kind'] . ')' : ''));
            if (isset($item['title'])) $line .= ': ' . json_encode($item['title'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            $lines[] = $line . (isset($item['state']) ? '; state: ' . $item['state'] : '');
        }

        return implode("\n", $lines);
    }


    /** Сървърът слага името, което моделът знае (виж aida_CommandRuns::nameCommands()) */
    protected static function name($command)
    {
        return '{{cmd:' . $command . '}}';
    }
}
