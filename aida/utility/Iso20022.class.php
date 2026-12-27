<?php


/**
 * Чете банкови извлечения по ISO 20022 (CAMT).
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_Iso20022 extends core_BaseClass
{
    public function canFormat($fileRec, $xml)
    {
        return (bool) preg_match('/xmlns(?::[a-z0-9_-]+)?\s*=\s*["\']urn:iso:std:iso:20022:/i', $xml);
    }


    public function format($fileRec, $xml)
    {
        $xml = preg_replace('/^\xEF\xBB\xBF/', '', $xml);
        $previous = libxml_use_internal_errors(true);
        try {
            $validXml = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if ($validXml === false) {
            return array(
                'status' => 'error',
                'content' => null,
                'message' => 'The ISO 20022 XML is malformed. No bank transactions were read.',
            );
        }

        $parsed = payment_ParserIso20022::getRecs($xml);
        if ($parsed === null || !empty($parsed->errors)) {
            // Причината от парсера, за да не се гадае защо извлечението е отхвърлено.
            $reason = $parsed ? implode('; ', array_unique((array) $parsed->errors)) : '';

            return array(
                'status' => 'error',
                'content' => null,
                'message' => 'The ISO 20022 XML could not be parsed. No bank transactions were read.' . ($reason !== '' ? ' Reason: ' . $reason : ''),
            );
        }

        if (empty($parsed->recs) && in_array('Грешка при парсиране на XML', (array) $parsed->warnings, true)) {
            return array(
                'status' => 'error',
                'content' => null,
                'message' => 'The ISO 20022 XML is malformed. No bank transactions were read.',
            );
        }

        return aida_utility_BankStatement::format($parsed, 'ISO 20022');
    }
}
