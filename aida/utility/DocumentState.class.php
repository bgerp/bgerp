<?php


/**
 * Действията на документа, които предлага екранът му: активиране, оттегляне, приключване и други, с добавките на пакетите.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DocumentState
{
    /** Общият въпрос на бутона „Активиране“ (doc_ActivatePlg) само пази от случаен клик. */
    const PLAIN_ACTIVATE_QUESTION = 'Наистина ли искате да активирате документа?';

    /** Общият въпрос при активиране на производствени документи (planning_plg_StateManager). */
    const PLAIN_PLANNING_ACTIVATE_QUESTION = 'Сигурни ли сте, че искате да активирате документа|*?';

    /** Общият въпрос на бутона „Оттегляне“ (doc_DocumentPlg): оттегля се само по изрично искане. */
    const PLAIN_REJECT_QUESTION = 'Наистина ли желаете да оттеглите документа?';


    /** Only the isolated worker may enter native actions that can terminate PHP. */
    public static function execute($params, $context, $continueReject = false)
    {
        expect(Mode::is('aiDocumentStateWorker'), 'Document actions require an isolated worker.');
        $handle = $params['docHandle'] ?? null;
        $action = $params['action'] ?? null;
        if (!is_string($handle) || trim($handle) === '') return array('error' => 'docHandle is required.');
        if ($action !== null && (!is_string($action) || $action === '')) return array('error' => 'Use an action from availableActions, or omit action to inspect.');
        foreach (array('confirmWarnings', 'includeThread', 'reopenClosedDeals') as $flag) {
            if (isset($params[$flag]) && !is_bool($params[$flag])) return array('error' => $flag . ' must be a boolean.');
        }
        if (isset($params['reason']) && !is_string($params['reason'])) return array('error' => 'reason must be text.');
        $merge = !empty($params['_merge']);
        // „Разходен обект“ е действие на документа: състоянието остава, а отказът има своя причина
        $costObject = $action === 'makeCostObject';
        if ($merge && isset($params['mergeWith']) && (!is_array($params['mergeWith']) || !$params['mergeWith'])) return array('error' => 'mergeWith must be a non-empty list of deal handles.');
        try {
            $document = doc_Containers::getDocumentByHandle(trim($handle));
        } catch (core_exception_Expect $e) {
            $document = null;
        }
        if (!$document || !$document->haveRightFor('single')) return array('error' => 'Document not found or not accessible.', 'reason' => 'missing_document');
        $mvc = $document->getInstance();
        $id = $document->that ?? null;
        $rec = $mvc->fetch($id, '*', false);
        if (!$rec || empty($rec->containerId)) return array('error' => 'This record is not a document.', 'reason' => 'missing_document');
        $result = array('docHandle' => '#' . $document->getHandle(), 'state' => $rec->state ?? null, 'changed' => false);
        if ($action !== null && !is_string($params['expectedState'] ?? null)) {
            return array('error' => 'expectedState is required: pass the state returned by the inspection (docHandle alone).') + $result;
        }
        if ($action !== null && $params['expectedState'] !== ($rec->state ?? null)) {
            return array('error' => 'The state changed. Inspect the document again before executing.', 'reason' => 'stale_document') + $result;
        }

        // A caller may itself be inside a submitted form; never inherit its Cmd, id or force flags.
        $request = Request::$vars;
        $protected = Request::$protected;
        $requestMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        // Statuses are not a singleton: attach to newly created instances for this request.
        cls::get('core_Statuses');
        $plugins = cls::get('core_Plugins');
        $plugins->setPlugin('core_Statuses', 'aida_plg_StateActionStatus', 'private', 'aidaStateActionStatus');
        if (cls::load('status_Messages', true)) $plugins->setPlugin('status_Messages', 'aida_plg_StateActionStatus', 'private', 'aidaStateActionStatus');
        $depth = count(Mode::$stack);
        Mode::push('aiDocumentStateAction', $context);
        Mode::push('redirectMsg', null);
        $started = false;
        $lock = 'aiDocumentState_' . $mvc->getClassId() . '_' . $id;
        try {
            aida_utility_FormSimulation::resetRequest(array('_GET' => array(), '_POST' => array()));
            Request::push(array('Ctr' => $mvc->className, 'Act' => 'single', 'id' => $id, 'Cmd' => ''));
            return call_user_func(function () use ($mvc, $id, $rec, $action, $params, $context, $continueReject, $merge, $costObject, &$result, &$started, $lock) {
                $transitions = self::getTransitions($mvc, $rec, $merge);
                if ($mvc instanceof store_DocumentMaster && ($action === null || in_array($action, array('pending', 'activate'), true))
                    && in_array($rec->state ?? null, array('draft', 'pending'), true)) {
                    $restriction = aida_utility_DocumentForm::deliveryRestriction($mvc, $rec->threadId ?? null, $rec->containerId);
                    if ($restriction) {
                        unset($transitions['pending'], $transitions['activate']);
                        $result['restriction'] = $restriction;
                    }
                }
                $result['availableActions'] = array_values(array_map(function ($transition) {
                    unset($transition['_url']);
                    return $transition;
                }, $transitions));
                if ($merge) {
                    if (!$transitions) return array('error' => self::mergeRefusal($mvc, $rec), 'reason' => 'not_offered') + $result;
                    $result['candidates'] = self::mergeCandidates($mvc, $rec);
                }
                if ($costObject && !isset($transitions['makeCostObject']) && self::canBeCostObject()) {
                    if (self::isCostObject($mvc, $id)) {
                        unset($result['availableActions']);
                        return $result + array('costObject' => true, 'info' => 'The document is already a cost object; nothing to do.');
                    }
                    return array('error' => self::costObjectRefusal($mvc, $rec), 'reason' => 'not_offered') + $result;
                }
                if ($action === null) {
                    if (!isset($transitions['makeCostObject']) && self::canBeCostObject() && self::isCostObject($mvc, $id)) $result['costObject'] = true;
                    if (isset($transitions['activate']) && $mvc instanceof planning_DirectProductionNote) {
                        $preview = self::productionPreview($mvc, $rec);
                        if ($preview) $result['postingPreview'] = $preview;
                    }

                    return $result;
                }
                if (!isset($transitions[$action])) {
                    if (isset($result['restriction'])) return $result['restriction'] + $result;
                    // Без нито едно действие питащият няма права, а не липсва действие
                    if (!$transitions) return array('error' => 'The user has no action on this document.', 'reason' => 'no_rights') + $result;

                    return array('error' => 'This action is not currently offered by the document.', 'reason' => 'not_offered') + $result;
                }
                $transition = $transitions[$action];
                if (!empty($transition['error'])) return array('error' => $transition['error'], 'reason' => 'blocked') + $result;
                if (!empty($transition['requiresUI'])) return array('requiresUI' => true, 'error' => 'This action requires the document UI or a device; its special workflow cannot be bypassed.', 'reason' => 'requires_ui') + $result;
                if (!empty($transition['affectsThread']) && empty($params['includeThread'])) {
                    return array('error' => 'This action can affect the entire thread. Use includeThread=true only when that scope is authorized.') + $result;
                }
                if (!empty($transition['warning']) && empty($params['confirmWarnings'])) {
                    return array('warning' => $transition['warning'], 'requiresConfirmation' => true) + $result;
                }
                $url = $transition['_url'];
                if ($action === 'reject' && !empty($params['includeThread'])) $url['type'] = 'rejected';
                if ($continueReject) {
                    expect($action === 'reject' && !empty($params['includeThread']));
                    $url['stop'] = 1;
                }
                if (!empty($transition['requiresReason']) && trim($params['reason'] ?? '') === '') {
                    return array('error' => 'This action requires a reason. Supply reason using the business context.') + $result;
                }
                if (isset($transition['postingOptions'])) {
                    $selected = $params['postingActions'] ?? null;
                    if (!is_array($selected)) return array('error' => 'Choose postingActions explicitly from postingOptions; [] means activation only, without immediate shipment or payment.') + $result;
                    foreach ($selected as $choice) {
                        if (!is_string($choice) || !array_key_exists($choice, $transition['postingOptions'])) return array('error' => 'Unknown posting action.') + $result;
                    }
                    $url['action'] = implode(',', array_unique($selected));
                    $url['Cmd'] = 'save';
                    // Only the UI's explicit warning acknowledgement; validation errors still block.
                    $url['Ignore'] = !empty($params['confirmWarnings']) ? 1 : 0;
                } elseif (!empty($params['postingActions'])) {
                    return array('error' => 'postingActions is only accepted for an action with postingOptions.') + $result;
                }
                if (isset($transition['unitPrimeCost'])) {
                    $cost = $params['unitPrimeCost'] ?? null;
                    if ((!is_int($cost) && !is_float($cost)) || !is_finite((float) $cost) || $cost < 0) {
                        return array('reason' => 'unit_prime_cost_required', 'error' => 'This document has no material rows, so posting it needs unitPrimeCost: '
                            . 'a number >= 0, per one unit, as described in unitPrimeCost of the action. Nothing was posted.') + $result;
                    }
                    // Точка за десетичен знак и без експонента, както я приема полето на формата
                    $url['debitPrice'] = rtrim(rtrim(sprintf('%.6F', $cost), '0'), '.');
                    $url['Cmd'] = 'save';
                    // Only the form's own warning acknowledgement; its errors still block.
                    $url['Ignore'] = !empty($params['confirmWarnings']) ? 1 : 0;
                } elseif (isset($params['unitPrimeCost'])) {
                    return array('error' => 'unitPrimeCost is only accepted for an action that lists unitPrimeCost in availableActions; this document takes its cost from its rows.') + $result;
                }
                if ($merge) {
                    $ids = self::resolveMergeDeals($mvc, $rec, $params['mergeWith'] ?? null, $error);
                    if (!$ids) return array('error' => $error) + $result;
                    $url['closeWith'] = $ids;
                    $url['Cmd'] = 'save';
                    // Only the form's own warning acknowledgement; its errors still block.
                    $url['Ignore'] = !empty($params['confirmWarnings']) ? 1 : 0;
                    $result['mergeWith'] = array_map(function ($dealId) use ($mvc) {
                        return '#' . $mvc->getHandle($dealId);
                    }, array_values($ids));
                }
                if (isset($params['reason'])) $url['reason'] = $params['reason'];
                if (!core_Locks::obtain($lock, 120, 0, 0)) return array('error' => 'Another document-state operation is running. Inspect again later.', 'reason' => 'busy') + $result;
                $context->lock = $lock;
                $fresh = $mvc->fetch($id, '*', false);
                if (($fresh->state ?? null) !== ($rec->state ?? null)) return array('error' => 'The document state changed. Inspect again.', 'reason' => 'stale_document') + $result;
                // Only an explicit author="ai" changes attribution; native execution rights stay intact.
                aida_plg_DocumentActionAudit::attach($mvc, $context, $params['author'] ?? null);
                $started = true;
                // Kept outside the stack: native redirect()/exit skips PHP finally blocks.
                $context->started = true;
                $context->mvc = $mvc;
                $context->rec = $rec;
                $context->transition = $transition;
                $context->result = $result;
                if ($action === 'refresh') $mvc->load('aida_plg_StateActionStatus');
                if ($action === 'reject' && !empty($params['includeThread']) && !$continueReject) {
                    $context->rejectUrl = toUrl(array($mvc, 'reject', $id, 'stop' => 1), 'absolute-force');
                }
                // Затворена сделка в контировката: приключването ѝ се оттегля и след действието се възстановява
                $toRestore = array();
                try {
                    if (!empty($params['reopenClosedDeals']) && !$merge) {
                        $closings = self::closedDealClosings($mvc, $id, $refusal);
                        if ($refusal !== null) return array('error' => $refusal, 'reason' => 'closed_item') + $result;
                        $context->reopenedDeals = array();
                        foreach ($closings as $i => $closing) {
                            $context->reopenedDeals[$i] = $closing['entry'];
                            // Hook може да хвърли изключение след вече записаното оттегляне.
                            $toRestore[$i] = $closing;
                            $messages = self::runClosing($closing, 'reject', $context);
                            if ($messages !== null) {
                                unset($toRestore[$i], $context->reopenedDeals[$i]);
                                return array('error' => "The closing document {$closing['entry']['closing']} of {$closing['entry']['deal']} could not be withdrawn (rights, a closed accounting period or another restriction); the action was not run.", 'reason' => 'closed_item',
                                    'closingMessages' => $messages) + $result;
                            }
                        }
                    }
                    $response = isset($transition['unitPrimeCost']) ? self::postWithPrimeCost($url, $mvc, $rec, $result, $context) : self::dispatch($url, $mvc, $rec);
                } finally {
                    if ($toRestore) self::closeAgain($toRestore, $context);
                }
                $after = $mvc->fetch($id, '*', false);
                $result['previousState'] = $rec->state ?? null;
                $result['state'] = $after->state ?? null;
                $result['changed'] = $result['state'] !== $result['previousState'];
                $result['success'] = self::hasReached($mvc, $id, $result['state'], $context->transition);
                if ($costObject) $result['costObject'] = self::isCostObject($mvc, $id);
                if ($action === 'refresh') $result['lastRefreshed'] = $after->lastRefreshed ?? null;
                $result['action'] = $action;
                unset($result['availableActions']);
                if ($response instanceof core_Redirect) {
                    $message = Mode::get('redirectMsg');
                    if (is_array($message) && !empty($message['msg'])) $context->messages[] = array('type' => $message['type'] ?? 'notice', 'text' => self::text($message['msg']));
                } elseif ($response instanceof core_ET && !$result['success']) {
                    // Формата се връща при грешка или предупреждение, без действието да е започнало
                    $html = (string) $response->getContent();
                    $formErrors = self::formMessages($html, 'formError');
                    $formWarnings = self::formMessages($html, 'formWarning');
                    if ($formErrors) $result['formErrors'] = $formErrors;
                    if ($formWarnings) $result['formWarnings'] = $formWarnings;
                    if ($formErrors || $formWarnings) {
                        $result['reason'] = $formErrors ? 'form_errors' : 'form_warnings';
                    } else {
                        if ($merge) $result['reason'] = 'form_refused';
                        else $result['requiresUI'] = true;
                        $result['detail'] = mb_substr(self::text($html), 0, 3000);
                    }
                }
                if ($context->messages) $result['messages'] = $context->messages;
                foreach ($context->messages as $message) {
                    if (($message['type'] ?? null) === 'error') {
                        $result['success'] = false;
                        $result['error'] = $message['text'] ?? 'The action reported an error.';
                        $result['reason'] = 'action_error';
                    }
                }
                if (!$result['success']) {
                    self::markAwaitingApproval($mvc, $id, $result);
                    $result['error'] = $result['error'] ?? 'The action did not reach the requested state. Review messages and current state before any retry.';
                    $result['reason'] = $result['reason'] ?? 'not_reached';
                }
                return $result;
            });
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            // An exception can occur after a save or journal operation: never promise rollback.
            reportException($e);
            $after = $mvc->fetch($id, '*', false);
            $result['state'] = $after->state ?? null;
            $result['changed'] = $result['state'] !== ($rec->state ?? null);
            $result['success'] = false;
            $result['error'] = self::text($e->getMessage());
            // "500 Грешка в сървъра" alone is useless: the failing expect() with file, line and caller
            $result['detail'] = aida_utility_FormSimulation::debugExceptionMsg($e, $started ? 'action' : 'inspection');
            $result['reason'] = $started ? 'action_failed' : 'inspection_failed';
            if ($context->messages) $result['messages'] = $context->messages;
            return $result;
        } finally {
            try {
                // Native log entries are buffered and take the current user when written: write them while
                // the performer is current (Aida's audit context or the colleague under sudo), not at worker shutdown.
                if ($started) log_Data::flush();
            } finally {
                // The worker retains its lock through native shutdown updates and releases it there.
                Request::$vars = $request;
                Request::$protected = $protected;
                if ($requestMethod === null) unset($_SERVER['REQUEST_METHOD']);
                else $_SERVER['REQUEST_METHOD'] = $requestMethod;
                while (count(Mode::$stack) > $depth) Mode::pop();
                if ($started) self::forgetRecords();
            }
        }
    }


    /** Inspect the final toolbar, including replacements made immediately before rendering. */
    protected static function getTransitions($mvc, $rec, $merge = false)
    {
        // Some document plugins need prepared fields/details before they finalize toolbar actions.
        $data = (object) array('rec' => clone $rec, 'details' => arr::make($mvc->details ?? array()));
        $mvc->prepareSingle($data);
        // The whole native render: plugins pair their hooks around the toolbar (doc_plg_TplManager
        // pushes the template language for the layout and pops it only for the toolbar).
        $mvc->renderSingle($data);
        $toolbar = $data->toolbar ?? null;
        $transitions = array();
        foreach (is_object($toolbar) ? ($toolbar->buttons ?? array()) : array() as $buttonId => $button) {
            $url = $button->url ?? null;
            $entry = self::describeButton($mvc, $rec, $buttonId, $button);
            if (!$entry) continue;
            $entry['label'] = self::text($button->title ?? '');
            $entry['_url'] = $url;
            if (!empty($button->error)) $entry['error'] = self::text($button->error);
            // Заявка и Чернова се връщат обратно без счетоводство: въпросът на бутона пази само от случаен клик
            $clickGuard = in_array($entry['action'], array('pending', 'draft'), true)
                || ($entry['action'] === 'activate' && in_array($button->warning ?? null, array(self::PLAIN_ACTIVATE_QUESTION, self::PLAIN_PLANNING_ACTIVATE_QUESTION), true))
                || ($entry['action'] === 'reject' && ($button->warning ?? null) === self::PLAIN_REJECT_QUESTION);
            if (!empty($button->warning) && !$clickGuard) $entry['warning'] = trim(($entry['warning'] ?? '') . ' ' . self::text($button->warning));
            $transitions[$entry['action']] = $entry;
        }
        // Обединяването е отделна команда: не е сред обикновените действия
        if ($merge) return array_intersect_key($transitions, array('merge' => 1));

        return array_diff_key($transitions, array('merge' => 1));
    }


    /** Има ли счетоводство, в което документ може да е разходен обект */
    protected static function canBeCostObject()
    {
        return class_exists('acc_Items') && core_Packs::isInstalled('acc');
    }


    /** Документът позиция ли е в номенклатура „Разходни обекти“ */
    public static function isCostObject($mvc, $id)
    {
        return acc_Items::isItemInList($mvc, $id, 'costObjects');
    }


    /** Кой одобрява документа и кога одобрението е причината за спряното активиране. */
    public static function markAwaitingApproval($mvc, $id, &$result)
    {
        if (!empty($result['success']) || ($result['state'] ?? null) !== 'pending') return;
        // Както родната проверка: само видове с одобрение; без правила и заявки няма какво да се добави
        if (!cls::load('doc_ApprovalIntf', true) || !cls::haveInterface('doc_ApprovalIntf', $mvc)) return;
        if (cls::getInterface('doc_ApprovalIntf', $mvc)->getApprovalMeasure() === null) return;
        $containerId = $mvc->fetchField($id, 'containerId', false);
        $reqRec = $containerId ? doc_ApprovalRequests::getLast($containerId) : false;
        if (!is_object($reqRec) || ($reqRec->state ?? null) !== 'waiting') return;

        $approvers = doc_ApprovalRequests::getApproversNames($reqRec->approvers ?? '');
        $result['awaitingApproval'] = $approvers;
        // Чакащото одобрение не обяснява отказ на друго действие или конкретна грешка при активиране.
        if (($result['action'] ?? null) !== 'activate' || isset($result['error']) || isset($result['reason']) || !empty($result['requiresUI'])) return;

        $result['error'] = "The document is a request (Заявка) awaiting approval by: {$approvers}.";
        $result['reason'] = 'awaiting_approval';
    }


    /** Целта на действието: за разходен обект - позицията в номенклатурата, иначе - състоянието. */
    public static function hasReached($mvc, $id, $state, $transition)
    {
        if (($transition['action'] ?? null) === 'makeCostObject') return self::isCostObject($mvc, $id);
        if (($transition['action'] ?? null) === 'refresh') {
            // Две успешни обновявания могат да имат еднакъв lastRefreshed до секунда.
            return !empty($transition['_refreshSaved']);
        }

        return aida_DocumentStateRunner::hasReachedState($state, $transition['resultingState'] ?? null);
    }


    /** Защо документът не предлага „Разходен обект“: една причина, в реда на родните проверки. */
    protected static function costObjectRefusal($mvc, $rec)
    {
        if (!keylist::isIn($mvc->getClassId(), acc_Setup::get('COST_OBJECT_DOCUMENTS'))) return 'not_allowed_type: documents of this type cannot be cost objects here; the allowed types are set in the accounting settings.';
        $state = $rec->state ?? null;
        if (in_array($state, array('draft', 'pending', 'waiting', 'closed', 'stopped', 'rejected', 'template'), true)) return "not_active: only an active document can become a cost object; this one is {$state}.";
        if (!$mvc->haveRightFor('forceexpenseitem')) return 'no_rights: the user lacks the role to make documents cost objects (' . ($mvc->canForceexpenseitem ?? 'ceo,acc,purchase') . ').';

        return 'not_offered: the document does not offer the action, e.g. a production note of a convertible or fixed-asset product, or one whose costs already go to another cost object.';
    }


    /** Why the document offers no merge: one reason, in the order of the native closewith checks. */
    protected static function mergeRefusal($mvc, $rec)
    {
        $state = $rec->state ?? null;
        if (!in_array($state, array('draft', 'pending', 'active'), true)) return 'not_mergeable_state: only a draft deal, or an active one that already merges others, can merge deals.';
        if ($state === 'active' && empty($rec->closedDocuments)) return 'active_not_merging: this deal is active and merges nothing yet, so it cannot take other deals. Merge into a new empty draft deal of the same folder instead.';
        if ($state === 'pending' && $mvc->hasPlugin('acc_plg_Contable')) return 'pending: a deal in request state cannot merge; return it to draft first.';
        if ($state !== 'active') {
            $Detail = !empty($mvc->mainDetail) ? cls::get($mvc->mainDetail) : null;
            $masterKey = $Detail ? ($Detail->masterKey ?? null) : null;
            $hasRows = $masterKey && $Detail->fetch(array("#{$masterKey} = [#1#]", $rec->id));
            $hasDiscount = class_exists('price_DiscountsPerDocuments') && price_DiscountsPerDocuments::haveDiscount($mvc, $rec->id);
            if ($hasRows || $hasDiscount) return 'draft_not_empty: the merging draft must have no item rows and no document discount; the merged deals bring their content. Delete them from the draft first.';
        }
        if (!countR($mvc->getDealsToCloseWith($rec))) return 'no_candidates: no other active deal that merges nothing yet exists in the same folder with the same currency (EUR also accepts BGN) and the same delivery term as this deal.';
        if (!$mvc->haveRightFor('closewith')) return 'no_merge_right: the user lacks the right to merge deals (role dealJoin or ceo).';
        if ($mvc->hasPlugin('acc_plg_Contable') && $state !== 'active') {
            $period = acc_Periods::fetchByDate($mvc->getValiorValue($rec));
            if (($period->state ?? null) == 'closed') return 'closed_period: the accounting period of this deal\'s date is closed.';
        }
        if (!$mvc->haveRightFor('closewith', $rec)) return 'no_deal_right: the user lacks the sales or purchase role needed for this merge.';
        return 'not_offered: the document does not offer the merge.';
    }


    /** @return array handle => title of the deals the native form offers */
    protected static function mergeCandidates($mvc, $rec)
    {
        $candidates = array();
        foreach ($mvc->getDealsToCloseWith($rec) as $dealId => $title) {
            $candidates['#' . $mvc->getHandle($dealId)] = self::text($title);
        }
        return $candidates;
    }


    /** @return array|null id => id of the requested deals; null and an error when any is not offered */
    protected static function resolveMergeDeals($mvc, $rec, $handles, &$error)
    {
        $error = null;
        if (!is_array($handles) || !$handles) {
            $error = 'mergeWith is required: choose handles from candidates.';
            return null;
        }
        $offered = $mvc->getDealsToCloseWith($rec);
        $ids = array();
        foreach ($handles as $handle) {
            try {
                $document = is_string($handle) ? doc_Containers::getDocumentByHandle(trim($handle)) : null;
            } catch (core_exception_Expect $e) {
                $document = null;
            }
            $dealId = $document ? ($document->that ?? null) : null;
            if (!$document || $document->getInstance()->className !== $mvc->className || !isset($offered[$dealId])) {
                $error = 'Not a candidate for this merge: ' . (is_string($handle) ? $handle : '?') . '. Use handles from candidates.';
                return null;
            }
            $ids[$dealId] = $dealId;
        }
        return $ids;
    }


    protected static function describeButton($mvc, $rec, $buttonId, $button)
    {
        $url = $button->url ?? null;
        $state = $rec->state ?? null;
        $contable = $mvc->hasPlugin('acc_plg_Contable') || cls::haveInterface('acc_TransactionSourceIntf', $mvc);
        if ($buttonId === 'btnConto' && (!is_array($url) || ($button->type ?? null) === 'function')) {
            return array('action' => 'activate', 'resultingState' => 'active', 'requiresUI' => true);
        }
        if (!is_array($url)) return null;
        $controller = cls::getClassName($url[0] ?? $url['Ctr'] ?? '');
        $action = strtolower($url[1] ?? $url['Act'] ?? '');
        $own = $controller === $mvc->className;
        if ($own && (int) ($url[2] ?? $url['id'] ?? 0) !== (int) ($rec->id ?? 0)) return null;
        if ($controller === 'acc_Journal' && ((int) ($url['docId'] ?? 0) !== (int) ($rec->id ?? 0)
            || cls::getClassName($url['docType'] ?? '') !== $mvc->className)) return null;
        if ($controller === 'doc_Containers' && (int) ($url['containerId'] ?? 0) !== (int) ($rec->containerId ?? 0)) return null;
        // Протокол за производство без материали: „Контиране“ първо иска единична себестойност във форма
        $primeCostForm = $own && $action === 'adddebitamount';
        if ($primeCostForm && !self::canEnterPrimeCost($rec)) {
            // Без право да вижда цени формата сама определя стойността
            return array('action' => 'activate', 'resultingState' => 'active', 'accounting' => true, 'requiresUI' => true);
        }
        $entry = null;
        if (($controller === 'acc_Journal' && $action === 'conto') || ($own && $action === 'chooseaction' && $contable) || $primeCostForm) {
            $entry = array('action' => 'activate', 'resultingState' => 'active', 'accounting' => true);
            if ($primeCostForm) $entry['unitPrimeCost'] = self::primeCostTerms($mvc, $rec);
            $error = $mvc->getContoBtnErrStr($rec);
            if ($error) $entry['error'] = self::text($error);
            $warning = $mvc->getContoWarning($rec->id ?? null, $rec->isContable ?? null);
            if (is_array($warning)) {
                if (($warning['severity'] ?? 'notice') === 'error') $entry['error'] = self::text($warning['text'] ?? '');
                elseif (($warning['severity'] ?? 'notice') !== 'notice') $entry['warning'] = self::text($warning['text'] ?? '');
            } elseif ($warning) $entry['warning'] = self::text($warning);
            if ($action === 'chooseaction') $entry['postingOptions'] = array_map(array(__CLASS__, 'text'), $mvc->getContoOptions($rec));
        } elseif ($controller === 'doc_Containers' && $action === 'activate' && !$contable) {
            $entry = array('action' => 'activate', 'resultingState' => 'active');
        } elseif ($own && in_array($action, array('reject', 'restore'), true)) {
            $entry = array('action' => $action, 'resultingState' => $action === 'reject' ? 'rejected' : ($rec->brState ?? 'draft'));
            $thread = doc_Threads::fetch($rec->threadId ?? null);
            $entry['affectsThread'] = $thread && ($thread->firstContainerId ?? null) == ($rec->containerId ?? null) && ($thread->allDocCnt ?? 0) > 1;
            if ($entry['affectsThread']) $entry['warning'] = 'Changing the first document can reject or restore other documents and their accounting entries in this thread.';
        } elseif ($own && $action === 'forceexpenseitem') {
            // Състоянието остава; успехът се проверява по номенклатурата (hasReached)
            $entry = array('action' => 'makeCostObject', 'resultingState' => $state);
        } elseif ($own && $action === 'refresh' && $mvc instanceof frame2_Reports) {
            // Бутонът „Обновяване“ на справката: успехът е записът на преизчислените данни.
            $entry = array('action' => 'refresh', 'resultingState' => $state);
        } elseif ($own && $action === 'closewith') {
            $entry = array('action' => 'merge', 'resultingState' => 'active', 'affectsOthers' => true);
        } elseif ($own && $action === 'changepending') {
            $entry = array('action' => $state === 'pending' ? 'draft' : 'pending', 'resultingState' => $state === 'pending' ? 'draft' : 'pending');
        } elseif ($own && $action === 'changestate') {
            $type = $url['type'] ?? null;
            if ($mvc->hasPlugin('planning_plg_StateManager')) {
                $states = array('close' => 'closed', 'stop' => 'stopped', 'wakeup' => 'wakeup', 'activateAgain' => $rec->brState ?? 'active', 'activate' => 'active');
                if (!isset($states[$type])) return null;
                $entry = array('action' => $type === 'activateAgain' ? 'resume' : $type, 'resultingState' => $states[$type]);
                $entry['requiresReason'] = in_array($type, $mvc->demandReasonChangeState ?? array(), true);
            } elseif ($mvc->hasPlugin('doc_plg_Close')) {
                $restored = !empty($rec->brState) ? $rec->brState : (!empty($rec->exState) ? $rec->exState : 'active');
                // doc_plg_Close normalizes a restored stopped/closed/rejected state to active.
                if (in_array($restored, array('stopped', 'closed', 'rejected'), true)) $restored = 'active';
                $entry = array('action' => $state === 'closed' ? 'reopen' : 'close', 'resultingState' => $state === 'closed' ? $restored : 'closed');
            } elseif ($mvc->hasPlugin('plg_State2') && !$contable) {
                $states = aida_utility_RecordAccess::state2States($mvc);
                if (!$states) return null;
                $entry = array('action' => $state === $states['closed'] ? 'reopen' : 'close', 'resultingState' => $state === $states['closed'] ? $states['active'] : $states['closed']);
            }
        }
        if ($entry && isset($button->attr['onclick']) && !in_array($action, array('conto', 'refresh'), true)) $entry['requiresUI'] = true;
        if ($entry && !empty($button->attr['disabled'])) $entry['error'] = 'The document action is disabled.';
        return $entry;
    }


    /**
     * Документите за приключване на затворените сделки в контировката на документа.
     * Друго затворено перо (не сделка с активно приключване) дава $refusal.
     */
    protected static function closedDealClosings($mvc, $id, &$refusal)
    {
        $refusal = null;
        if (!$mvc->hasPlugin('acc_plg_RejectContoDocuments')) return array();
        try {
            $items = $mvc->getClosedItemsInTransaction($id);
        } catch (acc_journal_Exception $e) {
            // Без контировка няма какво да се отваря: грешката ще я даде самото действие
            return array();
        }
        $closings = array();
        foreach ((array) $items as $itemId) {
            $item = acc_Items::fetch($itemId);
            $closing = $item ? self::activeClosing($item->classId, $item->objectId) : null;
            if (!$closing) {
                $refusal = 'closed_item: ' . self::text(acc_Items::getVerbal($itemId, 'title')) . ' is closed and is not a deal with an active closing document; reopenClosedDeals cannot reopen it.';

                return array();
            }
            $closings[] = $closing;
        }

        return $closings;
    }


    /** Активният документ за приключване (deals_ClosedDeals) на сделката, в нейната нишка */
    protected static function activeClosing($dealClassId, $dealId)
    {
        $Deal = cls::get($dealClassId);
        $threadId = $Deal->fetchField($dealId, 'threadId');
        if (!$threadId) return null;
        $query = doc_Containers::getQuery();
        $query->where(array("#threadId = [#1#] AND #state = 'active'", $threadId));
        while ($cRec = $query->fetch()) {
            $Closing = cls::get($cRec->docClass);
            if (!($Closing instanceof deals_ClosedDeals)) continue;
            $closingRec = $Closing->fetch($cRec->docId);
            if (!$closingRec || $closingRec->docClassId != $dealClassId || $closingRec->docId != $dealId) continue;

            return array('class' => $Closing->className, 'id' => (int) $closingRec->id, 'state' => $closingRec->state,
                'entry' => array('deal' => '#' . $Deal->getHandle($dealId), 'closing' => '#' . $Closing->getHandle($closingRec->id), 'closedAgain' => false));
        }

        return null;
    }


    /**
     * Оттегля или възстановява документа за приключване през родното му действие.
     * Съобщенията му не се смесват с тези на главното действие.
     *
     * @return array|null  null при успех, иначе съобщенията на отказа
     */
    protected static function runClosing($closing, $act, $context)
    {
        $Closing = cls::get($closing['class']);
        $closingRec = $Closing->fetch($closing['id'], '*', false);
        if ($act === 'restore' && ($closingRec->state ?? null) === $closing['state']) return null;
        $context->messages ??= array();
        $count = count($context->messages);
        $depth = count(Mode::$stack);
        try {
            self::dispatch(array($Closing, $act, $closing['id'], 'stop' => 1), $Closing, $closingRec);
        } catch (core_exception_Redirect $e) {
            if ($e->statusMessage !== null && trim($e->statusMessage) !== '') {
                $context->messages[] = array('type' => $e->messageType, 'text' => self::text('|*' . $e->statusMessage));
            }
        } finally {
            while (count(Mode::$stack) > $depth) Mode::pop();
            Mode::set('redirectMsg', null);
            $messages = array_splice($context->messages, $count);
        }
        $state = $Closing->fetch($closing['id'], '*', false)->state ?? null;

        return $state === ($act === 'reject' ? 'rejected' : $closing['state']) ? null : $messages;
    }


    /** Възстановява оттеглените приключвания, и след неуспешно действие */
    protected static function closeAgain($closings, $context)
    {
        foreach ($closings as $i => $closing) {
            try {
                $messages = self::runClosing($closing, 'restore', $context);
                $context->reopenedDeals[$i]['closedAgain'] = $messages === null;
                if ($messages) $context->reopenedDeals[$i]['messages'] = $messages;
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // Възстановяването на останалите сделки не зависи от този отказ.
                reportException($e);
                $context->reopenedDeals[$i]['closedAgain'] = false;
                $context->reopenedDeals[$i]['messages'][] = array('type' => 'error', 'text' => self::text($e->getMessage()));
            }
        }
    }


    /** Може ли изпълнителят да въведе себестойността: формата я приема от потребител с цени, а по операция е винаги 0. */
    protected static function canEnterPrimeCost($rec)
    {
        if (self::isOperationNote($rec)) return true;

        return haveRole('seePrice,ceo');
    }


    /** Протокол по операция: формата заключва себестойността на 0, разходите остават в незавършеното производство. */
    protected static function isOperationNote($rec)
    {
        if (empty($rec->originId)) return false;
        try {
            return doc_Containers::getDocument($rec->originId)->isInstanceOf('planning_Tasks');
        } catch (core_exception_Expect $e) {
            return false;
        }
    }


    /** За какво е единичната себестойност от формата: валута, без ДДС, за една основна мярка и за какво количество. */
    protected static function primeCostTerms($mvc, $rec)
    {
        $terms = array('required' => true, 'per' => 'one unit of the produced product in its base measure', 'vat' => 'excluded');
        if (isset($rec->quantity)) $terms['quantity'] = (float) $rec->quantity;
        // Себестойността от драйвера, която формата предлага
        if (self::isOperationNote($rec)) {
            $terms['default'] = 0.0;
            $terms['fixed'] = 'An operation\'s note is always received at 0: pass 0, the costs stay in work in progress.';
        } elseif ($mvc instanceof planning_DirectProductionNote) {
            $default = $mvc::getDefaultDebitPrice($rec);
            if (isset($default)) $terms['default'] = round((float) $default, 6);
        }
        if (!empty($rec->productId) && cls::load('cat_Products', true) && cls::load('cat_UoM', true)) {
            $measureId = cat_Products::fetchField($rec->productId, 'measureId');
            if ($measureId) $terms['measure'] = self::text(cat_UoM::getShortName($measureId));
        }
        // Формата приема сумата само в основната валута за периода на вальора
        if (method_exists('acc_Periods', 'getBaseCurrencyCode')) $terms['currency'] = acc_Periods::getBaseCurrencyCode($rec->valior ?? null);

        return $terms;
    }


    /**
     * Какво ще запише контирането на протокол за производство: сумите, известни преди него, материалите,
     * които балансът оценява при контирането, и минусите в незавършеното производство
     */
    protected static function productionPreview($mvc, $rec)
    {
        try {
            $transaction = cls::getInterface('acc_TransactionSourceIntf', $mvc)->getTransaction($rec->id);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            return null;
        }

        $known = $materials = $fromWip = array();
        $productId = (int) ($rec->productId ?? 0);
        foreach ((array) ($transaction->entries ?? array()) as $entry) {
            $debit = $entry['debit'] ?? array();
            $credit = $entry['credit'] ?? array();
            $debitProduct = (int) (($debit[2][0] ?? null) === 'cat_Products' ? $debit[2][1] : (($debit[1][0] ?? null) === 'cat_Products' ? $debit[1][1] : 0));
            if (($credit[0] ?? null) === '61101' && ($credit[1][0] ?? null) === 'cat_Products' && !isset($entry['amount'])) {
                $materialId = (int) $credit[1][1];
                $fromWip[$materialId] = ($fromWip[$materialId] ?? 0) + (float) ($credit['quantity'] ?? 0);
                continue;
            }
            if (isset($entry['amount']) && $debitProduct === $productId && (float) $entry['amount'] != 0) {
                $reason = self::text($entry['reason'] ?? '');
                $known[$reason] = round(($known[$reason] ?? 0) + (float) $entry['amount'], 2);
            }
        }
        foreach ($fromWip as $materialId => $quantity) {
            $materials[] = array('product' => self::text(cat_Products::getTitleById($materialId, false)), 'handle' => '#' . cat_Products::getHandle($materialId),
                'quantity' => $quantity, 'inWorkInProgress' => (float) (planning_WorkInProgress::getQuantities($materialId)[$materialId] ?? 0));
        }
        if (!$known && !$materials) return null;

        $preview = array('currency' => acc_Periods::getBaseCurrencyCode($rec->valior ?? null), 'quantity' => (float) ($rec->quantity ?? 0));
        if ($known) {
            $preview['knownAmounts'] = $known;
            $preview['knownTotal'] = round(array_sum($known), 2);
        }
        if ($materials) {
            $preview['materialsFromWorkInProgress'] = $materials;
        }
        $negative = planning_WorkInProgress::getContoRedirectError($fromWip);
        if ($negative) {
            // Същото право като при контиране на протокола за производство.
            $preview[store_Setup::canDoShippingWhenStockIsNegative() ? 'warning' : 'blockingError'] = strip_tags(self::text($negative));
        }

        return $preview;
    }


    /**
     * Формата за себестойност записва сумата и препраща към родното контиране: същите две стъпки като от екрана.
     * Адресът на контирането се взима от документа, никога от полученото препращане.
     */
    protected static function postWithPrimeCost($url, $mvc, $rec, &$result, $context)
    {
        $vars = Request::$vars;
        try {
            return self::dispatch($url, $mvc, $rec);
        } catch (core_exception_Redirect $e) {
            $contoUrl = $mvc->getContoUrl($rec->id);
            $saved = $mvc->fetch($rec->id, '*', false);
            $toConto = is_array($contoUrl) && strtolower((string) ($e->action ?? '')) === strtolower((string) ($contoUrl[1] ?? $contoUrl['Act'] ?? ''))
                && cls::getClassName($e->controller ?? '') === cls::getClassName($contoUrl[0] ?? $contoUrl['Ctr'] ?? '');
            // Отказ на формата (напр. липсваща себестойност) също препраща, но не към контирането
            if (!$toConto || !isset($saved->debitAmount)) throw $e;
            $result['primeCostAmount'] = (float) $saved->debitAmount;
            // И когато контирането завърши с препращане: резултатът се сглобява от контекста
            $context->result['primeCostAmount'] = $result['primeCostAmount'];
            // Подадените към формата стойности не се наследяват от контирането
            Request::$vars = $vars;

            return self::dispatch($contoUrl, $mvc, $rec);
        }
    }


    /** Run the original action; redirects terminate only the isolated worker. */
    protected static function dispatch($url, $mvc, $rec)
    {
        $controller = cls::get($url[0] ?? $url['Ctr']);
        $action = strtolower($url[1] ?? $url['Act']);
        $vars = $url;
        unset($vars[0], $vars[1], $vars[2], $vars['ret_url']);
        $vars['Ctr'] = $controller->className;
        $vars['Act'] = $action;
        $vars['id'] = $url[2] ?? $url['id'] ?? null;
        $vars['ret_url'] = array($mvc, 'single', $rec->id ?? null);
        // Като в заявка от браузъра: ret_url е хеширано локално URL, не масив
        Request::addUrlHash($vars);
        $vars['Cmd'] = $vars['Cmd'] ?? '';
        if ($vars['Cmd'] !== '') $_SERVER['REQUEST_METHOD'] = 'POST';
        aida_utility_FormSimulation::resetRequest(array('_GET' => array(), '_POST' => array()));
        Request::push($vars);
        if ($action === 'refresh') {
            return aida_utility_ReportContext::withCalculationLanguage($controller, $rec, function () use ($controller, $action) {
                return $controller->action($action);
            });
        }
        return $controller->action($action);
    }


    /**
     * Действието може да е минало в друг процес: кешираните тук записи (напр. липсващото
     * перо на сделката преди активирането ѝ) са отпреди него
     */
    public static function forgetRecords()
    {
        foreach (core_Cls::$singletons as $obj) {
            if ($obj instanceof core_Mvc) {
                $obj->_cachedRecords = array();
                $obj->lastFetchedRec = null;
            }
        }
    }


    /** Редовете от блока грешки или предупреждения на core_Form::renderError_() */
    protected static function formMessages($html, $class)
    {
        $html = html_entity_decode($html ?? '', ENT_QUOTES, 'UTF-8');
        if (!preg_match('/<div class="' . $class . '">(.*?)<\/ul>/su', $html, $block)) return array();
        preg_match_all('/<li>(.*?)<\/li>/su', $block[1], $rows);

        return array_values(array_filter(array_map(array('aida_utility_Text', 'clean'), $rows[1])));
    }


    public static function text($value)
    {
        return aida_utility_Text::clean(tr((string) $value));
    }
}
