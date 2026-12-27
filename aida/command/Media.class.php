<?php


/**
 * Команди за вградените обекти от мултимедийната библиотека и за картинките от галерията. Връщат данни.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_command_Media
{
    /**
     * Командите на класа (виж aida_Commands)
     *
     * @return array
     */
    public function getCommands()
    {
        $text = array('type' => 'string');
        $int = array('type' => 'integer');
        $fields = array('type' => 'object');

        return array(
            // action: list - видовете; describe - формата; create (по подразбиране); objects - създадените от потребителя;
            // get, image и edit - по tag. image връща файла и секундата на видеото или path на снимката на диаграмата
            'media.embed' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'cms',
                'params'  => array(
                    'type'       => 'object',
                    'properties' => array('action' => $text, 'tag' => $text, 'limit' => $int, 'beforeId' => $int, 'type' => $text, 'fields' => $fields,
                        'title' => $text, 'fileHandle' => $text, 'chartType' => $text, 'data' => $fields),
                    'required'   => array(),
                ),
            ),
            // Таг за картинката от галерията към файла; при липса я добавя
            'media.getImageTag' => array(
                'version' => 1,
                'write'   => true,
                'packs'   => 'cms',
                'params'  => array('type' => 'object', 'properties' => array('fh' => $text), 'required' => array('fh')),
            ),
        );
    }


    /**
     * @param string $command
     * @param array  $args
     * @param array  $context conversation - виж aida_utility_EmbeddedMedia::getContext()
     *
     * @return array
     */
    public function run($command, $args, $context)
    {
        if ($command === 'media.getImageTag') {
            return aida_utility_CurrentContext::run(null, function () use ($args) {
                return $this->getImageTag(trim($args['fh']));
            }, true);
        }

        $isWrite = in_array($args['action'] ?? 'create', array('create', 'edit'), true);

        return aida_utility_CurrentContext::run(null, function () use ($args, $context) {
            return aida_Commands::fromRefusal(aida_utility_EmbeddedMedia::run($args, $context['conversation'] ?? null));
        }, $isWrite);
    }


    /**
     * Тагът за картинката от галерията към файла; при липса я добавя
     *
     * @param string $fh
     *
     * @return array tag, galleryImageId, created; или грешка
     */
    protected function getImageTag($fh)
    {
        $fileRec = $fh === '' ? null : fileman_Files::fetchByFh($fh);
        if (empty($fileRec) || !fileman_Files::haveRightFor('single', $fileRec)) return aida_Commands::error('not_found', 'File not found or not accessible.');

        $mimeType = (string) fileman_Mimes::getMimeByExt(fileman_Files::getExt($fileRec->name ?? ''));
        if (strpos($mimeType, 'image/') !== 0) return aida_Commands::error('invalid_params', "The file is not an image ({$fileRec->name}).");

        // Една и съща картинка не се дублира в галерията
        $query = cms_GalleryImages::getQuery();
        $query->where(array("#src = '[#1#]'", $fh));
        $query->orderBy('id', 'DESC');
        $imgRec = $query->fetch();
        $created = empty($imgRec);

        if ($created) {
            if (!cms_GalleryImages::haveRightFor('add')) return aida_Commands::error('forbidden', 'The user may not add pictures to the gallery.');
            $groupId = cms_GalleryGroups::getDefaultGroupId();
            if (empty($groupId)) return aida_Commands::error('unavailable', 'There is no default gallery group: an administrator must create one.');

            $imgRec = (object) array('src' => $fh, 'groupId' => $groupId);
            cms_GalleryImages::save($imgRec);
            cms_GalleryImages::logWrite('Добавяне на картинка от AI', $imgRec->id);
        }

        return array('tag' => "[img=#{$imgRec->title}]", 'galleryImageId' => (int) $imgRec->id, 'created' => $created);
    }
}
