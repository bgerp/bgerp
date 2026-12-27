<?php


/**
 * Избира четец за XML файл, ако някой разпознава вида му.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_XmlContent
{
    /** Интерфейсът на допълнителните четци; регистриран е в базата с това име */
    const FORMATTER_INTERFACE = 'ai_XmlFileFormatterIntf';


    /**
     * Returns null when no formatter recognizes the file.
     */
    public static function format($fileRec)
    {
        if (!in_array(strtolower(fileman_Files::getExt($fileRec->name ?? '')), array('xml', 'camt'), true)) {
            return null;
        }

        try {
            $xml = fileman_Files::getContent($fileRec->fileHnd);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);

            return null;
        }

        if (!is_string($xml)) {
            return null;
        }

        // Извлеченията по ISO 20022 се четат винаги, другите формати - от регистрираните в системата класове
        $formatters = array('aida_utility_Iso20022');
        try {
            if (cls::load(self::FORMATTER_INTERFACE, true)) {
                $formatters = array_merge($formatters, array_values(array_diff((array) core_Classes::getOptionsByInterface(self::FORMATTER_INTERFACE), array('ai_xml_Iso20022'))));
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
        }

        foreach ($formatters as $className) {
            try {
                $formatter = $className === 'aida_utility_Iso20022' ? new aida_utility_Iso20022() : cls::getInterface(self::FORMATTER_INTERFACE, $className);
                $matches = $formatter->canFormat($fileRec, $xml);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);

                continue;
            }

            if (!$matches) {
                continue;
            }

            try {
                return $formatter->format($fileRec, $xml);
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                reportException($e);

                return array(
                    'status' => 'error',
                    'content' => null,
                    'message' => 'This XML file was recognized, but it could not be formatted. Its raw contents were not passed to the model.',
                );
            }
        }

        return null;
    }
}
