<?php


/**
 * Редовете за разговорите с Аида в блока със статусите под хендъла на документа (пакет
 * docstatus): по един ред „Аида: тема“ за всеки разговор, в който потребителят е цитирал
 * документа или Аида го е създала или променила (ai_DialogReferences::getDocStatusKinds();
 * само прочетените или изброените в отговор документи не получават ред), който потребителят
 * вижда - Аида с връзка към профила си, темата с
 * връзка към разговора, после собственикът и последната активност. Нищо повече: как точно
 * разговорът е засегнал документа (създаден, променен, източник, споменат) остава вътрешно за
 * ai_DialogReferences - редът е само пътят към чата. Редовете се изчисляват при показването, а
 * не се записват като копия, така че видимостта им винаги следва споделянето на разговора.
 * Старите записи от документните форми се показват само на собственика им, с въпроса като тема.
 * Задача по разписание, създала или променила документа, също дава ред „Аида: задача“ - на
 * собственика ѝ и на колегата, от чието име е действала (ai_DialogExtras::getDocumentTasks()).
 *
 * Инсталира се върху docstatus_Notes (виж ai_Setup::loadSetupData()).
 *
 * @category  bgerp
 * @package   ai
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class ai_plg_DocStatusRows extends core_Plugin
{


    /**
     * Добавя редовете за разговорите към редовете на docstatus_Notes::prepareRows()
     */
    public static function on_AfterPrepareRows($mvc, &$rows, $containerId, $userId = null)
    {
        $userId = isset($userId) ? (int) $userId : (int) core_Users::getCurrent();
        $rows = (array) $rows;

        foreach (ai_DialogReferences::getDialogsFor($containerId, null, $userId, ai_DialogReferences::getDocStatusKinds()) as $item) {
            $dialog = $item->dialog;
            $time = !empty($dialog->lastActivityOn) ? $dialog->lastActivityOn : ($dialog->createdOn ?? null);

            // Темата на разговора; при старите документни диалози - краткият въпрос
            $subject = trim((string) ($dialog->subject ?? ''));
            if ($subject === '' && ($dialog->kind ?? null) !== 'chat') {
                $subject = ai_Dialogs::makeSubject($dialog->briefQuestion ?? '', 200);
            }
            $subject = type_Varchar::escape($subject !== '' ? $subject : tr('Без тема'));
            if (ai_Dialogs::haveRightFor('single', $dialog, $userId)) {
                $subject = ht::createLink($subject, array('ai_Dialogs', 'single', $dialog->id));
            }

            $rows[] = (object) array(
                'id'        => 'dialog' . $dialog->id,
                'severity'  => 'chat',
                'text'      => ai_DialogExtras::getAidaLink() . ': ' . $subject,
                'author'    => (string) crm_Profiles::createLink($dialog->createdBy),
                'time'      => $time ? (string) dt::mysql2verbal($time, 'smartTime') : '',
                'source'    => '',
                'closeUrl'  => null,
                'createdOn' => $time,
            );
        }

        // Задачите по разписание, създали или променили документа - на собственика и на колегата, от чието име са действали
        foreach (ai_DialogExtras::getDocumentTasks($containerId, $userId) as $item) {
            $title = type_Varchar::escape($item->title);
            if ($item->url) {
                $title = ht::createLink($title, $item->url);
            }
            $time = $item->createdOn;
            $rows[] = (object) array(
                'id'        => 'taskRun' . $item->sessionId,
                'severity'  => 'chat',
                'text'      => ai_DialogExtras::getAidaLink() . ': ' . $title,
                'author'    => (string) crm_Profiles::createLink($item->ownerId),
                'time'      => $time ? (string) dt::mysql2verbal($time, 'smartTime') : '',
                'source'    => '',
                'closeUrl'  => null,
                'createdOn' => $time,
            );
        }
    }
}
