<?php


/**
 * Етикетите на документ: наличните за потребителя, добавяне и махане.
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_DocumentTags
{
    /** Empty changes list the available tags; additions/removals preserve all other tags. */
    public static function change($params)
    {
        $handle = $params['docHandle'] ?? null;
        if (!is_string($handle) || trim($handle) === '') {
            return array('error' => 'docHandle must be a document handle.');
        }
        if (!core_Packs::isInstalled('tags')) {
            return array('error' => 'Document tagging is not installed.', 'reason' => 'not_available');
        }
        $changes = array();
        foreach (array('addTagIds', 'removeTagIds') as $key) {
            $ids = $params[$key] ?? array();
            if (!is_array($ids)) return array('error' => $key . ' must be an array of positive integer tag IDs.');
            foreach ($ids as $id) {
                if (!is_int($id) || $id < 1) return array('error' => $key . ' must contain positive integer tag IDs.');
            }
            $changes[$key] = array_unique($ids);
        }
        if (array_intersect($changes['addTagIds'], $changes['removeTagIds'])) {
            return array('error' => 'A tag cannot be added and removed in the same call.');
        }
        try {
            $document = doc_Containers::getDocumentByHandle(trim($handle));
        } catch (core_exception_Expect $e) {
            $document = null;
        }
        if (!$document || !$document->haveRightFor('single')) {
            return array('error' => 'Document not found or not accessible.', 'reason' => 'missing_document');
        }
        $rec = $document->fetch();
        if (empty($rec->containerId) || !tags_Logs::haveRightFor('tag', $rec)) {
            return array('error' => 'The user is not allowed to tag this document.', 'reason' => 'no_rights');
        }

        $form = cls::get('core_Form');
        tags_Logs::prepareFormForTag($form, $rec->containerId);
        $oldIds = $form->_oldTagArr ?? array();
        $options = tags_Tags::getTagsOptions($oldIds, $document->getClassId());
        $available = array();
        foreach (array('common', 'personal') as $type) {
            foreach ($options[$type] ?? array() as $id => $option) {
                // Keep stored names, including punctuation, independent of UI translation.
                $available[] = array('id' => (int) $id, 'name' => tags_Tags::fetchField($id, 'name'), 'type' => $type);
            }
        }
        foreach ($changes['addTagIds'] as $id) {
            if (!isset($options['all'][$id]) && !isset($oldIds[$id])) {
                return array('error' => 'Tag ' . $id . ' is not active or not allowed for this document.', 'availableTags' => $available);
            }
        }
        foreach ($changes['removeTagIds'] as $id) {
            if (!isset($oldIds[$id]) && !isset($options['all'][$id])) {
                return array('error' => 'Tag ' . $id . ' is not applied or available for this document.', 'availableTags' => $available);
            }
        }
        $newIds = $oldIds;
        foreach ($changes['addTagIds'] as $id) $newIds[$id] = $id;
        foreach ($changes['removeTagIds'] as $id) unset($newIds[$id]);
        $changed = count(array_diff_key($oldIds, $newIds)) || count(array_diff_key($newIds, $oldIds));
        if ($changed) {
            $personal = $common = array();
            foreach ($newIds as $id) {
                if (tags_Tags::fetchField($id, 'type') === 'personal') {
                    $personal[$id] = $id;
                } else {
                    $common[$id] = $id;
                }
            }
            $form->rec->personalTags = keylist::fromArray($personal);
            $form->rec->commonTags = keylist::fromArray($common);
            tags_Logs::onSubmitFormForTag($form, $rec->containerId);
            doc_Containers::logWrite('Промяна на таг', $rec->containerId);
        }

        $result = array('changed' => (bool) $changed, 'docHandle' => '#' . $document->getHandle(), 'tags' => aida_utility_DocumentReader::getTagNames($document));
        // Списъкът е нужен само за избора: след промяна стига резултатът
        if (!$changes['addTagIds'] && !$changes['removeTagIds']) $result['availableTags'] = $available;

        return $result;
    }
}
