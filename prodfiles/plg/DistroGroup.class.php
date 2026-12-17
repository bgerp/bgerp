<?php


/**
 * Бутон „От артикула“ във файловата група (distro_Group) на задание: внася файлове от регистъра „Файлове“ на артикула
 *
 * @category  bgerp
 * @package   prodfiles
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class prodfiles_plg_DistroGroup extends core_Plugin
{
    /**
     * Бутонът е там, където потребителят може да внесе файлове (виж prodfiles_Files::on_AfterGetRequiredRoles)
     */
    public static function on_AfterPrepareSingleToolbar($mvc, &$data)
    {
        $id = $data->rec->id ?? null;
        if ($id && prodfiles_Files::haveRightFor('togroup', (object) array('groupId' => $id))) {
            $data->toolbar->addBtn('От артикула||From the article', array('prodfiles_Files', 'togroup', 'groupId' => $id, 'ret_url' => true),
                'ef_icon=img/16/import.png', array('title' => 'Файлове от регистъра „Файлове“ на артикула на заданието||Files from the Files register of the job\'s article'));
        }
    }
}
