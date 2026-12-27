<?php


/**
 * Изпълнява действията на документ отделно от питащия процес, защото те завършват с пренасочване и обработка при спиране.
 * Процес, който сам е такъв (context['isolated']), го изпълнява направо; иначе - отделна заявка към същата инсталация.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_DocumentStateRunner extends core_BaseClass
{
    private static $context;
    private static $operationId;

    /** Изолираният CLI процес запазва резултата след native shutdown обработчиците. */
    private static $inWorker = false;
    private static $redirect;


    /**
     * @param array $params
     * @param array $context - isolated: този процес е само за действието и може да спре; continuation: вторият етап след
     *                         спиране преди оттегляне; worker: функцията, която подготвя отделната заявка, и данните ѝ;
     *                         identity: виж aida_utility_DocumentAuthor
     *
     * @return array
     */
    public static function call($params, $context = array())
    {
        if (core_Users::getCurrent() <= 0) return array('error' => 'A named execution user is required.');
        if (!empty($context['isolated'])) return self::runInWorker($params, $context);
        $messages = array();
        $previousState = null;
        for ($stage = 0; $stage < 2; $stage++) {
            $result = static::request($params, $stage === 1, $context);
            if ($stage === 0) $previousState = $result['previousState'] ?? null;
            $messages = array_merge($messages, $result['messages'] ?? array());
            $continue = !empty($result['_continueReject']);
            unset($result['_continueReject']);
            if (!$continue || $stage === 1) {
                if ($messages) $result['messages'] = $messages;
                if ($stage === 1 && $previousState !== null && isset($result['state'])) {
                    $result['previousState'] = $previousState;
                    $result['changed'] = $result['state'] !== $previousState;
                }
                return $result;
            }
            // Only a verified same-document stop-then-reject redirect may start a second action.
            $params['expectedState'] = $result['state'];
        }
    }


    protected static function request($params, $continueReject, $context)
    {
        if (!function_exists('curl_init')) return array('error' => 'Document state actions require PHP cURL.');
        $id = bin2hex(random_bytes(16));
        $token = bin2hex(random_bytes(32));
        $deadline = time() + 60;
        $job = array('tokenHash' => hash('sha256', $token), 'userId' => core_Users::getCurrent(),
            'params' => $params, 'continueReject' => $continueReject, 'expires' => $deadline,
            'language' => core_Lg::getCurrent(),
            'worker' => $context['worker'] ?? null, 'identity' => $context['identity'] ?? array());
        // Database, not core_Cache: APCu is not shared between a CLI caller and the web worker.
        core_Permanent::set('aidaStateJob_' . $id, $job, 2);
        $curl = null;
        try {
            // No caller cookies, arbitrary URLs, automatic redirects or transport retries.
            $url = toUrl(array('aida_DocumentStateRunner', 'Run'), 'absolute-force');
            $curl = curl_init($url);
            curl_setopt_array($curl, array(
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query(array('operationId' => $id, 'token' => $token)),
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 55,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                // Заявка към собствената инсталация: локалният hosts/vhost може да дава друг сертификат (както core_Url::start)
                CURLOPT_SSL_VERIFYHOST => 0, CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_RETURNTRANSFER => true,
            ));
            $body = curl_exec($curl);
            $errno = curl_errno($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);

            // The worker cannot be reached: the request never arrived, so nothing was executed.
            if (in_array($errno, array(6, 7, 35, 51, 58, 60, 77), true)) {
                return self::transportError($url, 'The document worker could not be reached: ' . curl_error($curl), false, $id);
            }

            // bgERP may close HTTP before its shutdown queues finish. The private result is
            // published by PHP shutdown, after the native application shutdown has run.
            // A response other than 200 gets only a short grace period for that result.
            $wait = ($errno || $status === 200) ? $deadline : min($deadline, time() + 3);
            do {
                $result = core_Permanent::get('aidaStateResult_' . $id);
                if (is_array($result)) return $result;
                if (time() >= $wait) break;
                usleep(100000);
            } while (true);
            if (!$errno && $status !== 200) {
                // Redirects and 4xx never reach the action; a 5xx can fail after it started.
                $detail = trim(mb_substr(strip_tags(is_string($body) ? $body : ''), 0, 300));
                return self::transportError($url, "The document worker answered HTTP {$status}" . ($detail !== '' ? ": {$detail}" : '.'), $status >= 500, $id);
            }
            return array('error' => 'The isolated document action did not return a final result.',
                'outcomeUnknown' => true, 'operationId' => $id, 'reason' => 'no_result');
        } finally {
            if ($curl) curl_close($curl);
            core_Permanent::remove('aidaStateJob_' . $id);
            core_Permanent::remove('aidaStateResult_' . $id);
            if (isset($params['action'])) aida_utility_DocumentState::forgetRecords();
        }
    }


    /** Transport failures are logged: production diagnostics exist only in the database. */
    protected static function transportError($url, $error, $outcomeUnknown, $operationId)
    {
        log_System::add(__CLASS__, $error . ' (' . parse_url($url, PHP_URL_HOST) . ', operation ' . $operationId . ')', null, 'warning');
        return array('error' => $error, 'outcomeUnknown' => $outcomeUnknown, 'operationId' => $operationId, 'reason' => $outcomeUnknown ? 'worker_failed' : 'not_executed');
    }


    /** One-use authorization grants only the server-stored tool parameters, never a URL. */
    public function act_Run()
    {
        expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST', 'POST required.');
        $id = Request::get('operationId', 'varchar');
        $token = Request::get('token', 'varchar');
        expect(is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id));
        expect(is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token));
        $job = core_Permanent::get('aidaStateJob_' . $id);
        expect(is_array($job) && hash_equals($job['tokenHash'] ?? '', hash('sha256', $token))
            && ($job['expires'] ?? 0) >= time(), 'Invalid or expired worker authorization.');
        expect(core_Locks::obtain('aidaStateJob_' . $id, 180, 0, 0), 'Worker already claimed.');
        $job = core_Permanent::get('aidaStateJob_' . $id);
        expect(is_array($job) && hash_equals($job['tokenHash'] ?? '', hash('sha256', $token))
            && ($job['expires'] ?? 0) >= time(), 'Worker authorization already consumed.');
        // Remove before execution, including before any action can redirect or fail.
        core_Permanent::remove('aidaStateJob_' . $id);
        self::$operationId = $id;
        self::$context = (object) array('messages' => array(), 'started' => false, 'completed' => false, 'identity' => $job['identity'] ?? array());
        register_shutdown_function(array(__CLASS__, 'finish'));
        core_Session::$mute = true;
        ignore_user_abort(true);
        core_App::setTimeLimit(60);
        try {
            $user = core_Users::fetch($job['userId'] ?? null);
            expect($user && ($user->state ?? null) === 'active', 'The execution user is not active.');
            expect(core_Users::sudo($user->id) == $user->id, 'Cannot assume the execution user.');
            // Остава до края на процеса, както потребителят - и за shutdown обновяванията
            if (!empty($job['worker'])) call_user_func($job['worker'][0], $user->id, $job['worker'][1]);
            core_Lg::push($job['language'] ?? 'en');
            // Съобщенията на действието носят оригиналните имена
            if (method_exists('core_Lg', 'pushOriginalNames')) core_Lg::pushOriginalNames();
            Mode::push('aiDocumentStateWorker', true);
            Mode::push('aiDocumentStateAction', self::$context);
            self::$context->result = aida_utility_DocumentState::execute($job['params'], self::$context, !empty($job['continueReject']));
            self::$context->completed = true;
        } catch (core_exception_Redirect $e) {
            self::captureRedirect($e);
            core_App::shutdown(false);
        } catch (Throwable $e) {
            self::$context->result = array('success' => false, 'error' => aida_utility_DocumentState::text($e->getMessage()), 'reason' => 'inspection_failed');
            self::$context->completed = true;
        }
        // Keep the execution identity until all document/thread/folder shutdown hooks finish.
        core_App::shutdown(false);
    }


    /** Публикуване след shutdown, включително при непредвидено exit или фатална грешка. */
    public static function finish()
    {
        $context = self::$context;
        if (!$context || !self::$operationId) return;
        try {
            $headers = self::$redirect !== null ? array('Location: ' . self::$redirect) : headers_list();
            $result = self::collect($context, $headers, error_get_last());
            if (!empty($context->started)) aida_utility_DocumentState::forgetRecords();
            if (!empty($context->lock)) core_Locks::release($context->lock);
            core_Permanent::set('aidaStateResult_' . self::$operationId, $result, 2);
        } catch (Throwable $e) {
            // redirect-catch: terminal - PHP shutdown няма външен обработчик; резултатът остава непотвърден.
            core_Permanent::set('aidaStateResult_' . self::$operationId, array('success' => false, 'outcomeUnknown' => true,
                'error' => 'The worker could not verify the final document state.', 'reason' => 'interrupted'), 2);
        }
    }


    /**
     * The process itself isolates the native action. A redirect ends it; whoever started
     * the process then takes the result from resultOnExit().
     */
    protected static function runInWorker($params, $context)
    {
        $carry = $context['continuation'] ?? null;
        if ($carry) $params['expectedState'] = $carry['expectedState'] ?? null;
        self::$inWorker = true;
        self::$redirect = null;
        self::$context = (object) array('messages' => array(), 'started' => false, 'completed' => false, 'carry' => $carry, 'identity' => $context['identity'] ?? array());
        // core_App::shutdown() after a native redirect expects a web request and an output buffer.
        $_SERVER['REQUEST_METHOD'] = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $obLevel = ob_get_level();
        ob_start();
        ob_start();
        Mode::push('aiDocumentStateWorker', true);
        Mode::push('aiDocumentStateAction', self::$context);
        try {
            self::$context->result = aida_utility_DocumentState::execute($params, self::$context, !empty($carry));
        } catch (core_exception_Redirect $e) {
            self::captureRedirect($e);
            core_App::shutdown(false);
        } catch (Throwable $e) {
            self::$context->result = array('success' => false, 'error' => aida_utility_DocumentState::text($e->getMessage()), 'reason' => 'inspection_failed');
        }
        self::$context->completed = true;
        Mode::pop('aiDocumentStateAction');
        Mode::pop('aiDocumentStateWorker');
        while (ob_get_level() > $obLevel) ob_end_clean();
        $result = self::workerResult();
        self::$context = null;
        self::$inWorker = false;

        return $result;
    }


    /** The worker ended during the native action: its result, or the second stage to start. */
    public static function resultOnExit()
    {
        if (!self::$inWorker || !self::$context) return null;
        $result = self::workerResult();
        self::$context = null;
        if (!empty($result['_continueReject'])) {
            return array('_continue' => array('expectedState' => $result['state'] ?? null,
                'messages' => $result['messages'] ?? array(), 'previousState' => $result['previousState'] ?? null));
        }
        unset($result['_continueReject']);

        return $result;
    }


    /**
     * Запазва дестинацията и преведения статус преди shutdown на документния работник.
     *
     * @param core_exception_Redirect $redirect
     * @return void
     */
    private static function captureRedirect(core_exception_Redirect $redirect)
    {
        self::$redirect = $redirect->url;
        if ($redirect->statusMessage !== null && trim($redirect->statusMessage) !== '') {
            self::$context->messages[] = array('type' => $redirect->messageType,
                'text' => aida_utility_DocumentState::text('|*' . $redirect->statusMessage));
        }
        error_clear_last();
    }


    protected static function workerResult()
    {
        $context = self::$context;
        $headers = self::$redirect !== null ? array('Location: ' . self::$redirect) : array();
        $result = self::collect($context, $headers, error_get_last());
        if (!empty($context->started)) aida_utility_DocumentState::forgetRecords();
        if (!empty($context->lock)) core_Locks::release($context->lock);
        $carry = $context->carry ?? null;
        if ($carry) {
            $messages = array_merge($carry['messages'] ?? array(), $result['messages'] ?? array());
            if ($messages) $result['messages'] = $messages;
            if (isset($carry['previousState'], $result['state'])) {
                $result['previousState'] = $carry['previousState'];
                $result['changed'] = $result['state'] !== $carry['previousState'];
            }
        }

        return $result;
    }


    public static function collect($context, $headers, $lastError = null)
    {
        $result = $context->result ?? array('success' => false, 'error' => 'The worker ended before returning a result.');
        $fatal = is_array($lastError) && in_array($lastError['type'] ?? 0, array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR), true);
        $location = null;
        foreach ($headers as $header) {
            if (stripos($header, 'Location:') === 0) $location = trim(substr($header, 9));
        }
        $failedTransition = false;
        if (!empty($context->started)) {
            $after = $context->mvc->fetch($context->rec->id, '*', false);
            $result['docHandle'] = '#' . $context->mvc->getHandle($context->rec->id);
            $result['previousState'] = $context->rec->state ?? null;
            $result['state'] = $after->state ?? null;
            $result['changed'] = $result['state'] !== $result['previousState'];
            $result['action'] = $context->transition['action'];
            $reached = aida_utility_DocumentState::hasReached($context->mvc, $context->rec->id, $result['state'], $context->transition);
            if (($context->transition['action'] ?? null) === 'makeCostObject') $result['costObject'] = $reached;
            if (($context->transition['action'] ?? null) === 'refresh') $result['lastRefreshed'] = $after->lastRefreshed ?? null;
            $result['success'] = !isset($result['error']) && !$fatal
                && (!empty($context->completed) || $location !== null) && $reached;
            $failedTransition = !$result['success'];
            unset($result['availableActions']);
        }
        if ($fatal || (empty($context->completed) && $location === null)) {
            $result['success'] = false;
            $result['outcomeUnknown'] = true;
            $result['error'] = 'The document worker was interrupted. Inspect the document before any retry.';
            $result['reason'] = 'interrupted';
        }
        // И след прекъснат процес: приключване, останало оттеглено, оставя сделката отворена
        if (!empty($context->reopenedDeals)) {
            $result['reopenedDeals'] = array_values($context->reopenedDeals);
            if (in_array(false, array_column($result['reopenedDeals'], 'closedAgain'), true)) {
                $result['warning'] = 'A closing document stayed withdrawn, so its deal is open.';
            }
        }
        $hasError = false;
        if (!empty($context->messages)) $result['messages'] = $context->messages;
        foreach ($context->messages ?? array() as $message) {
            if (($message['type'] ?? null) === 'error') {
                $hasError = true;
                $result['success'] = false;
                $result['error'] = $message['text'];
                $result['reason'] = $fatal ? 'interrupted' : 'action_error';
            }
        }
        // При пренасочване причината може да дойде едва със статусите на работника.
        if ($failedTransition) {
            aida_utility_DocumentState::markAwaitingApproval($context->mvc ?? null, $context->rec->id ?? null, $result);
            $result['error'] = $result['error'] ?? 'The action did not reach the requested state.';
            $result['reason'] = $result['reason'] ?? 'not_reached';
        }
        if (!$fatal && !$hasError && empty($context->completed) && $location !== null && !empty($context->rejectUrl)
            && self::sameRedirect($location, $context->rejectUrl)) {
            $result['_continueReject'] = true;
        }
        return $result;
    }


    /**
     * Активиран документ с бъдеща дата (статия, задача) чака момента си.
     * Едно правило след родното действие и след shutdown; грешките се проверяват отделно.
     */
    public static function hasReachedState($state, $expectedState)
    {
        return $state === $expectedState || ($expectedState === 'active' && $state === 'waiting');
    }


    /** Only compare with a URL generated by this worker; never execute a received Location. */
    private static function sameRedirect($actual, $expected)
    {
        $a = parse_url($actual);
        $b = parse_url($expected);
        if (!is_array($a) || !is_array($b)) return false;
        foreach (array('scheme', 'host', 'port') as $key) {
            if (isset($a[$key]) && $a[$key] !== ($b[$key] ?? null)) return false;
        }
        if (($a['path'] ?? '') !== ($b['path'] ?? '')) return false;
        parse_str($a['query'] ?? '', $aq);
        parse_str($b['query'] ?? '', $bq);
        unset($aq['hit_id'], $bq['hit_id']);
        ksort($aq); ksort($bq);
        return $aq === $bq;
    }
}
