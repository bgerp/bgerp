<?php


/**
 * Банковите движения от извлечение (MT940, ISO 20022) като текст.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_BankStatement
{
    /**
     * Bound the read itself; non-MT940 text retains its generic representation.
     */
    public static function readMt940($fh, $required, &$text)
    {
        if ($text !== null || !cls::load('payment_ParserMt940', true)) {
            return self::formatMt940($text, $required);
        }
        $path = fileman_Files::fetchByFh($fh, 'path');
        if (!$path || !is_readable($path)) {
            return array('status' => 'error', 'content' => null,
                'message' => 'The statement file cannot be read. No bank transactions were read.');
        }
        $limit = payment_ImportFiles::MAX_XML_BYTES;
        if ($required && filesize($path) > $limit) return self::sizeError();

        $text = file_get_contents($path, false, null, 0, $limit + 1);
        $result = self::formatMt940($text, $required);
        // A non-statement TXT must not be returned as silently truncated text.
        if ($result === null && is_string($text) && strlen($text) > $limit) $text = null;

        return $result;
    }


    /**
     * Ordinary text remains on the generic file-reading path.
     */
    public static function formatMt940($text, $required = false)
    {
        if (!cls::load('payment_ParserMt940', true)) {
            return $required ? array('status' => 'error', 'content' => null,
                'message' => 'Update the bgERP MT940 parser before reading bank statements.') : null;
        }
        if (!is_string($text) || !payment_ParserMt940::isCandidate($text)) {
            return $required ? array('status' => 'error', 'content' => null,
                'message' => 'The file is not a recognized MT940 statement. No bank transactions were read.') : null;
        }
        if (strlen($text) > payment_ImportFiles::MAX_XML_BYTES) {
            return self::sizeError();
        }

        $parsed = payment_ParserMt940::getRecs($text);
        if ($parsed === null || !empty($parsed->errors)) {
            return array('status' => 'error', 'content' => null,
                'message' => 'The MT940 statement could not be parsed. No bank transactions were read. '
                    . self::value(implode('; ', (array) ($parsed->errors ?? array()))));
        }

        return self::format($parsed, 'MT940');
    }


    public static function format($parsed, $format)
    {
        if (!isset($parsed->recordCurrencies) || count($parsed->recordCurrencies) !== count((array) ($parsed->recs ?? array()))) {
            return array(
                'status' => 'error',
                'content' => null,
                'message' => 'Update the bgERP ' . $format . ' parser before reading bank statements. The currency of the transactions cannot be verified.',
            );
        }

        $lines = array('# ' . $format . ' bank statement', '', 'Parsed transactions: ' . count((array) ($parsed->recs ?? array())));
        $accounts = array();
        foreach ((array) ($parsed->recs ?? array()) as $index => $rec) {
            $accountId = (int) ($rec->ownAccountId ?? 0);
            if (!isset($accounts[$accountId])) {
                $accounts[$accountId] = bank_OwnAccounts::getOwnAccountInfo($accountId);
            }
            $account = $accounts[$accountId];
            $currency = $parsed->recordCurrencies[$index] ?? '';

            $lines[] = '';
            $lines[] = '## Transaction ' . ($index + 1);
            $lines[] = '- Bank reference: ' . self::value($rec->bankReference ?? '');
            $lines[] = '- Own account: ' . self::value($account->iban ?? '') . ' (ID ' . $accountId . ')';
            $lines[] = '- Value date: ' . self::value($rec->valior ?? '');
            $lines[] = '- Direction: ' . self::value($rec->type ?? '');
            $lines[] = '- Amount: ' . self::value($rec->amount ?? '') . ' ' . self::value($currency);
            $lines[] = '- Counterparty: ' . self::value($rec->contragentName ?? '');
            $lines[] = '- Counterparty IBAN: ' . self::value($rec->contragentIban ?? '');
            $lines[] = '- Reason: ' . self::value($rec->reason ?? '');
        }

        if (!empty($parsed->warnings)) {
            $lines[] = '';
            $lines[] = '## Parser warnings';
            foreach ($parsed->warnings as $warning) {
                $lines[] = '- ' . self::value($warning);
            }
        }

        return array('status' => 'ready', 'content' => implode("\n", $lines));
    }


    private static function sizeError()
    {
        return array('status' => 'error', 'content' => null,
            'message' => 'The MT940 statement exceeds the bank import size limit. No bank transactions were read.');
    }


    private static function value($value)
    {
        $value = preg_replace('/[ \t]+/', ' ', str_replace(array("\r", "\n"), ' ', trim((string) $value)));
        $value = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return str_replace(array('\\', '`', '*', '_', '[', ']', '|'), array('\\\\', '\\`', '\\*', '\\_', '\\[', '\\]', '\\|'), $value);
    }
}
