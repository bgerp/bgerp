<?php


/**
 * Библиотеката с визуални примери: групи, търсене, четене и запис
 *
 * @category  bgerp
 * @package   aida
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_VisualLibrary
{
    /** Моделите с групите и с материалите */
    protected static $groups;
    protected static $materials;


    /**
     * @param array  $models    класовете с групите и с материалите
     * @param string $operation listGroups, search, read или save
     * @param array  $params
     *
     * @return array данните или error и reason
     */
    public static function run($models, $operation, $params)
    {
        list(self::$groups, self::$materials) = $models;
        if (!self::$materials::haveRightFor($operation === 'save' ? 'add' : 'list')) return array('error' => 'Visual library access denied.', 'reason' => 'no_access');
        try {
            if ($operation === 'read') return self::readMaterial((int) $params['materialId']);
            $tree = self::$groups::getTree();
            $rootId = null;
            if (isset($params['root'])) {
                foreach ($tree as $rec) {
                    if ($rec->code === $params['root'] && self::$groups::getPath($rec->id, $tree)) $rootId = (int) $rec->id;
                }
                if (!$rootId) return array('error' => 'Visual group is missing or inactive.', 'reason' => 'group_not_found');
            }
            if ($operation === 'save') return self::saveMaterial($params, $rootId);
            $recursive = $params['recursive'] ?? ($operation === 'search');
            $limit = max(1, min(30, $params['limit'] ?? 12));
            $offset = max(0, min(100000, $params['offset'] ?? 0));
            $ids = $rootId ? self::$groups::getBranchIds($rootId, $tree, $recursive) : array();
            if ($operation === 'listGroups') {
                $items = array();
                foreach ($tree as $rec) {
                    $inScope = $recursive && $rootId ? isset($ids[$rec->id]) && (int) $rec->id !== $rootId : (int) ($rec->parentId ?? 0) === (int) $rootId;
                    if ($inScope && ($path = self::$groups::getPath($rec->id, $tree))) {
                        $items[] = array('code' => $rec->code, 'name' => $rec->name, 'path' => $path, 'description' => mb_substr($rec->description ?? '', 0, 500));
                    }
                }
                return array('groups' => array_slice($items, $offset, $limit), 'nextOffset' => count($items) > $offset + $limit ? $offset + $limit : null);
            }
            $query = self::$materials::getQuery();
            $query->where("#state = 'active'");
            $query->in('groupId', array_values($ids));
            if (trim($params['query'] ?? '') !== '') plg_Search::applySearch($params['query'], $query);
            $query->orderBy('id', 'DESC');
            $query->limit($limit + 1);
            $query->startFrom($offset);
            $items = array();
            $scanned = 0;
            while ($rec = $query->fetch()) {
                if (++$scanned > $limit) break;
                if (!self::canRead($rec)) continue;
                $items[] = array('materialId' => (int) $rec->id, 'title' => $rec->title, 'path' => self::$groups::getPath($rec->groupId, $tree),
                    'kind' => $rec->kind, 'principle' => mb_substr($rec->principle, 0, 500), 'tags' => $rec->tags,
                    'rights' => $rec->rights, 'image' => self::describeFile($rec->fileHnd));
            }
            // Advance by scanned rows so inaccessible files cannot hide later results.
            return array('materials' => $items, 'nextOffset' => $scanned > $limit ? $offset + $limit : null);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            reportException($e);
            return array('error' => 'Visual library operation failed. Inspect the application log before retrying a write.', 'reason' => 'operation_failed',
                'detail' => mb_substr(strip_tags($e->getMessage()), 0, 400), 'outcomeUnknown' => $operation === 'save');
        }
    }


    /** Check image access before returning descriptions or file markers. */
    protected static function canRead($rec)
    {
        if (!self::$materials::haveRightFor('single', $rec) || ($rec->state ?? null) !== 'active') return false;
        foreach (array('fileHnd', 'beforeFile') as $field) {
            if (empty($rec->{$field})) continue;
            $file = fileman_Files::fetchByFh($rec->{$field});
            if (!$file || !fileman_Files::haveRightFor('single', $file)) return false;
        }
        return true;
    }


    protected static function readMaterial($id)
    {
        $rec = self::$materials::fetch($id);
        $path = $rec ? self::$groups::getPath($rec->groupId, self::$groups::getTree()) : null;
        if (!$rec || !$path || !self::canRead($rec)) return array('error' => 'Visual material is missing, inactive or inaccessible.', 'reason' => 'not_found');
        $result = array('materialId' => (int) $rec->id, 'path' => $path);
        foreach (array('code', 'title', 'kind', 'description', 'principle', 'usageNotes', 'tags', 'sourceUrl', 'rights', 'rightsNotes') as $field) $result[$field] = $rec->{$field};
        $result['image'] = self::describeFile($rec->fileHnd);
        if (!empty($rec->beforeFile)) $result['beforeImage'] = self::describeFile($rec->beforeFile);
        return $result;
    }


    protected static function saveMaterial($params, $rootId)
    {
        if (!preg_match('/\A[a-z][a-z0-9_.-]{0,127}\z/', $params['code'])) return array('error' => 'Use a stable lowercase ASCII material code.', 'reason' => 'invalid_arguments');
        $old = self::$materials::fetch(array("#code = '[#1#]'", $params['code']));
        $id = (int) ($params['materialId'] ?? 0);
        if ($old && !$id) return array('materialId' => (int) $old->id, 'created' => false, 'code' => 'already_exists', 'note' => 'Read the existing material before requesting an update.');
        if ($id && (!$old || (int) $old->id !== $id || !self::$materials::haveRightFor('edit', $old) || ($old->state ?? null) === 'rejected')) {
            return array('error' => 'Update requires a matching accessible materialId and code.', 'reason' => 'no_access');
        }
        $rec = (object) array('groupId' => $rootId, 'code' => $params['code']);
        foreach (array('title', 'description', 'principle', 'usageNotes', 'tags', 'fileHnd', 'beforeFile', 'kind', 'sourceUrl', 'rights', 'rightsNotes') as $field) {
            $value = $params[$field] ?? '';
            $type = clone cls::get(self::$materials)->getFieldType($field);
            $rec->{$field} = $type->fromVerbal($value);
            if ($type->error) return array('error' => 'Invalid material field.', 'reason' => 'invalid_arguments', 'field' => $field, 'detail' => strip_tags($type->error));
        }
        foreach (array('title', 'description', 'principle') as $field) {
            if (trim($rec->{$field}) === '') return array('error' => 'Material field cannot be empty.', 'reason' => 'invalid_arguments', 'field' => $field);
        }
        $errors = self::$materials::validateMaterial($rec);
        if ($errors) return array('error' => 'Visual material validation failed.', 'reason' => 'invalid_arguments', 'fields' => $errors, 'created' => false);
        if ($id) $rec->id = $id;
        else $rec->state = 'active';
        self::$materials::save($rec, null, $id ? null : 'IGNORE');
        // The unique code makes retries and concurrent creates converge on one record.
        $saved = self::$materials::fetch(array("#code = '[#1#]'", $params['code']));
        if (!$saved) return array('error' => 'Visual material was not saved.', 'reason' => 'save_failed', 'created' => false);
        if (!$id && (int) ($rec->id ?? 0) !== (int) $saved->id) {
            return array('materialId' => (int) $saved->id, 'created' => false, 'code' => 'already_exists', 'note' => 'Another request saved this code. Read the existing material before updating it.');
        }
        self::$materials::logWrite($id ? 'Обновен визуален материал' : 'Записан визуален материал', $saved->id);
        return array('materialId' => (int) $saved->id, 'saved' => true, 'created' => !$id && (int) ($rec->id ?? 0) === (int) $saved->id);
    }


    protected static function describeFile($fh)
    {
        $file = fileman_Files::fetchByFh($fh);
        $size = isset($file->fileLen) ? (int) $file->fileLen : null;

        return array('fileHandle' => $fh, 'fileName' => $file->name, 'size' => $size,
            'marker' => fileman_RichTextPlg::getLlmTag($fh, str_replace(array('[', ']'), '', (string) $file->name), $size));
    }
}
