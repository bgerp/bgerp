<?php


/**
 * Общата защита, в която Аида изпълнява инструмент или местна команда: правилата за четене, границата за секретни
 * папки, превръщането на предупрежденията и отказите в грешка и връщането на средата, както е била.
 * Кое чете и кое записва се знае от договора на командата; наследникът на smart го знае за инструментите.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_Protection
{
    // Класовете с правилата за четене, границата за секретни папки и последните файлове
    const READ_ACCESS = 'aida_ReadAccess';
    const SECRET_FOLDERS = 'aida_SecretFolders';
    const RECENT_FILES = 'aida_plg_RecentFiles';


    /**
     * Изпълнява в защитата. Възстановява Mode, Request и изходния буфер и при прекъсване.
     *
     * @param string   $name     Командата (в smart - инструментът): определя правата и дали прекъсването е безопасно
     * @param callable $callback Самото изпълнение
     *
     * @return mixed
     */
    public static function run($name, $callback)
    {
        // core_Debug::errorHandler() calls die() for reportable PHP warnings.
        // Convert them inside tools so existing catches can preserve write receipts
        // and return an error instead of leaving the session in waiting_tool.
        $previousHandler = null;
        $previousHandler = set_error_handler(function ($severity, $message, $file, $line) use (&$previousHandler) {
            // Заглушена с @: при false PHP я записва в error_get_last() и core_Debug::shutdownHandler() я показва в края на хита
            if (!(error_reporting() & $severity)) {

                return $previousHandler ? call_user_func($previousHandler, $severity, $message, $file, $line) : false;
            }
            $reporting = defined('CORE_ERROR_REPORTING_LEVEL') ? CORE_ERROR_REPORTING_LEVEL : error_reporting();
            if ($severity & $reporting) {
                throw new ErrorException($message . ' (' . basename($file) . ':' . $line . ')', 0, $severity, $file, $line);
            }

            // Keep native logging for notices that do not stop execution.
            return $previousHandler ? call_user_func($previousHandler, $severity, $message, $file, $line) : false;
        });
        $obLevel = ob_get_level();
        $modeDepth = count(Mode::$stack);
        $requestVars = Request::$vars;
        $requestProtected = Request::$protected;
        $started = false;
        ob_start();
        try {
            Mode::push('aiToolInvocation', true);
            Mode::push('stopOnReplicaOverload', static::isHeavySearch($name));
            // Аида работи от името на потребителя, но филтрите и изборите ѝ не стават негови запомнени
            Mode::push('preserveUserChoices', true);
            // „Наша фирма“ се задава изрично: иначе plg_Current избира единствената от holding и записва избора на потребителя
            if (!Mode::get('currentPlg_holding_Companies')) Mode::push('currentPlg_holding_Companies_unset', true);
            (static::READ_ACCESS)::attach(static::isReadOnly($name));
            (static::SECRET_FOLDERS)::attach();
            (static::RECENT_FILES)::attach();

            $started = true;
            return call_user_func($callback);
        } catch (fileman_exception_UnsafeFile $e) {
            $reason = $e->getMessage();
            $messages = array(
                'malware_risk' => 'bgERP recorded a malware risk. Any positive risk blocks use. The scanner is unspecified. Do not name a scanner or claim a confirmed infection.',
                'missing_data' => 'The file has no stored data.',
            );
            $message = $messages[$reason] ?? 'bgERP refused to process this file.';

            return array('error' => $message . ' Inform the user. Do not retry, copy, convert or use another tool for this file.',
                'tool' => $name, 'stage' => 'file_safety', 'reason' => $reason, 'written' => false);
        } catch (aida_exception_SecretFolder $e) {
            return array('error' => $e->getMessage());
        } catch (core_exception_Redirect $e) {
            return static::describeRedirect($e, $started && static::mayHaveWritten($name));
        } catch (aida_exception_Timeout $e) {
            return array('error' => 'Database search timed out. Narrow the search and try again.', 'reason' => 'timeout',
                'tool' => $name, 'dbErrorCode' => $e->getCode());
        } catch (RuntimeException $e) {
            if ($e->getCode() !== 1040 || !Mode::is('stopOnReplicaOverload')) throw $e;

            return array('error' => 'Too many database connections. Try again later.', 'tool' => $name, 'dbErrorCode' => 1040);
        } finally {
            restore_error_handler();
            (static::SECRET_FOLDERS)::storeShared();
            // Native код може да прекъсне след push на режим, език или sudo потребител.
            try {
                while (count(Mode::$stack) > $modeDepth) Mode::pop();
            } finally {
                (static::READ_ACCESS)::restore();
                Request::$vars = $requestVars;
                Request::$protected = $requestProtected;
                while (ob_get_level() > $obLevel) ob_end_clean();
            }
        }
    }


    /** Дали само чете; непозната команда се брои за записваща */
    protected static function isReadOnly($name)
    {
        $contract = aida_Commands::get($name);

        return $contract && !$contract['write'];
    }


    /** Дали започналото изпълнение може да е записало нещо преди прекъсването */
    protected static function mayHaveWritten($name)
    {
        return !static::isReadOnly($name);
    }


    /** Тежките търсения не се прехвърлят на основната база, когато репликата е претоварена */
    protected static function isHeavySearch($name)
    {
        return in_array($name, array('documents.search', 'folders.getThreads', 'records.find'), true);
    }


    /**
     * Кодът е поискал друг екран: резултат вместо пренасочване
     *
     * @param core_exception_Redirect $redirect
     * @param bool                    $mayHaveWritten
     *
     * @return array
     */
    protected static function describeRedirect($redirect, $mayHaveWritten)
    {
        list($message, $reason) = aida_utility_CurrentContext::describeRedirect($redirect);

        return array('error' => $message, 'reason' => $reason, 'redirectUrl' => $redirect->url, 'messageType' => $redirect->messageType,
            'outcomeUnknown' => $mayHaveWritten);
    }
}
