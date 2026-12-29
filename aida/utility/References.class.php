<?php


/**
 * Ид-тата зад вербалната стойност на ключово поле, във вида, с който моделът продължава:
 * хендлър за документ, #F за папка или корица, ид за запис от менюто
 * Класът минава в bgerp, затова не ползва ai_* и llm_*.
 *
 * @category  bgerp
 * @package   aida
 * @author    Yusein Yuseinov <y.yuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
class aida_utility_References
{
    // Най-много толкова препратки от една стойност на keylist
    const MAX_IDS = 20;


    /**
     * Целевият модел на ключово поле и какво се показва за него
     *
     * @param core_Type|null $Type
     *
     * @return array|null ['class' => ..., 'kind' => document|container|folder|cover|record]
     */
    public static function getTarget($Type)
    {
        return self::getClassTarget(self::targetClass($Type));
    }


    /**
     * Като getTarget(), по името на модела
     *
     * @param string|null $class
     *
     * @return array|null
     */
    public static function getClassTarget($class)
    {
        $target = self::handleTarget($class);
        if ($target !== null) {

            return $target;
        }

        return ($class !== null && aida_utility_TypeCatalog::getRecordBlock($class) === null) ? array('class' => $class, 'kind' => 'record') : null;
    }


    /**
     * Обект, зададен с клас и ид (classId + objectId): препратката и класът му за [objectId=...];
     * ред на детайл, който не се отваря сам, се казва с обекта, към който принадлежи
     *
     * @param mixed $classId
     * @param mixed $objectId
     *
     * @return string|null напр. "#Art12", "7 crm_Locations" или "3108 cat_products_Packagings of #Art12"
     */
    public static function objectKey($classId, $objectId)
    {
        $objectId = (int) $objectId;
        if (empty($classId) || $objectId <= 0 || !cls::load($classId, true)) {

            return null;
        }
        $class = cls::getClassName($classId);
        $target = self::getClassTarget($class);
        $refs = self::format($target, $objectId);
        if ($refs !== null) {

            return trim($refs . ' ' . self::label($target));
        }

        $key = "{$objectId} {$class}";
        $Class = cls::get($class);
        $masterKey = ($Class instanceof core_Detail) ? ($Class->masterKey ?? null) : null;
        $Master = $masterKey ? ($Class->Master ?? null) : null;
        if (is_object($Master)) {
            $masterTarget = self::getClassTarget($Master->className);
            $masterRefs = self::format($masterTarget, $Class->fetchField($objectId, $masterKey));
            if ($masterRefs !== null) {
                $key .= ' of ' . trim($masterRefs . ' ' . self::label($masterTarget));
            }
        }

        return $key;
    }


    /**
     * Целта на поле, което се показва и подава с хендлър (документ, контейнер, папка, корица), без каталога на менюто
     *
     * @param core_Type|null $Type
     *
     * @return array|null като getTarget()
     */
    public static function getHandleTarget($Type)
    {
        return self::handleTarget(self::targetClass($Type));
    }


    /**
     * Като getHandleTarget(), по името на модела
     *
     * @param string|null $class
     *
     * @return array|null
     */
    protected static function handleTarget($class)
    {
        if ($class === null) {

            return null;
        }
        if ($class === 'doc_Folders') {
            $kind = 'folder';
        } elseif ($class === 'doc_Containers') {
            $kind = 'container';
        } elseif (cls::haveInterface('doc_DocumentIntf', $class)) {
            $kind = 'document';
        } elseif (cls::haveInterface('doc_FolderIntf', $class)) {
            $kind = 'cover';
        } else {

            return null;
        }

        return array('class' => $class, 'kind' => $kind);
    }


    /**
     * Моделът, към който сочи ключово поле; null за потребители, класове и непознати модели
     */
    protected static function targetClass($Type)
    {
        // Класовете и потребителите се виждат по име и ник
        if (!($Type instanceof type_Key || $Type instanceof type_Key2 || $Type instanceof type_Keylist)
            || $Type instanceof type_Class || $Type instanceof type_Classes || $Type instanceof type_User || $Type instanceof type_Users || $Type instanceof type_UserList) {

            return null;
        }
        $class = is_string($Type->params['mvc'] ?? null) ? $Type->params['mvc'] : '';
        if ($class === '' || !cls::load($class, true)) {

            return null;
        }
        $class = cls::getClassName($class);

        return ($class === 'core_Users') ? null : $class;
    }


    /**
     * Препратките на суровата стойност, разделени със запетая; null - няма какво да се покаже
     *
     * @param array $target от getTarget()
     * @param mixed $value  стойността от записа
     *
     * @return string|null
     */
    public static function format($target, $value)
    {
        if (!is_array($target) || $value === null || $value === '') {

            return null;
        }
        $ids = is_numeric($value) ? array($value) : (keylist::isKeylist((string) $value) ? keylist::toArray($value) : array());
        // Отрицателните и нулата в keylist са служебни стойности (напр. "всички"), не ид-та
        $ids = array_values(array_filter(array_map('intval', $ids), function ($id) { return $id > 0; }));
        if (!countR($ids)) {

            return null;
        }
        $more = countR($ids) - self::MAX_IDS;
        $refs = array();
        foreach (array_slice($ids, 0, self::MAX_IDS) as $id) {
            $ref = self::ref($target, $id);
            if ($ref !== null) {
                $refs[] = $ref;
            }
        }
        if (!countR($refs)) {

            return null;
        }

        return implode(',', $refs) . ($more > 0 ? ",…+{$more}" : '');
    }


    /**
     * Една препратка; за запис от менюто - голото ид, класът се казва веднъж до полето
     */
    protected static function ref($target, $id)
    {
        switch ($target['kind']) {
            case 'folder':

                return "#F{$id}";
            case 'record':

                return (string) $id;
        }

        $Target = cls::get($target['class']);
        $rec = $Target->fetch($id);
        if (!is_object($rec)) {

            return null;
        }
        if ($target['kind'] === 'document') {

            return '#' . $Target->getHandle($id);
        }
        if ($target['kind'] === 'container') {
            if (empty($rec->docClass) || empty($rec->docId) || !cls::load($rec->docClass, true)) {

                return null;
            }

            return '#' . cls::get($rec->docClass)->getHandle($rec->docId);
        }

        // Корица: папката е по-полезна от ид-то; без папка - като запис, ако е достъпен
        if (!empty($rec->folderId)) {

            return '#F' . (int) $rec->folderId;
        }

        return aida_utility_TypeCatalog::getRecordBlock($target['class']) === null ? "{$target['class']}:{$id}" : null;
    }


    /**
     * Обратното на ref(): хендлърът, с който моделът връща препратката, към записаното ид
     *
     * @param array|null $target от getHandleTarget()
     * @param mixed      $value
     *
     * @return string|array|null ид, ['error' => ...] или null, ако стойността не е хендлър
     */
    public static function toId($target, $value)
    {
        $kind = is_array($target) ? $target['kind'] : null;
        $handle = is_string($value) ? trim($value) : '';
        if (in_array($kind, array('folder', 'cover'), true) && preg_match('/^#?F\d+$/', $handle)) {
            $folderRec = doc_Folders::getByHandle($handle);
            if (!is_object($folderRec)) {

                return array('error' => "no folder {$handle}.");
            }
            if ($kind === 'folder') {

                return (string) $folderRec->id;
            }
            if (!empty($folderRec->coverId) && cls::load($folderRec->coverClass ?? null, true) && cls::getClassName($folderRec->coverClass) === $target['class']) {

                return (string) $folderRec->coverId;
            }

            return array('error' => "{$handle} is not a folder of {$target['class']}.");
        }
        if (!in_array($kind, array('document', 'container'), true) || strpos($handle, '#') !== 0) {

            return null;
        }
        $doc = doc_Containers::getDocumentByHandle(ltrim($handle, '#'));
        if (!is_object($doc)) {

            return array('error' => "no document {$handle}.");
        }
        if ($kind === 'container') {

            return (string) $doc->rec('containerId');
        }

        return $doc->isInstanceOf($target['class']) ? (string) $doc->that : array('error' => "{$handle} is not a {$target['class']} document.");
    }


    /**
     * Записът от голям списък (type_Key2) по id, хендъл или точно име. Самият тип взема всеки текст за id,
     * не го намира и връща първия запис в списъка
     *
     * @param type_Key2 $Type
     * @param string    $value
     *
     * @return string|array id или array('error' => ...)
     */
    public static function findRecord($Type, $value)
    {
        $id = self::toId(self::getHandleTarget($Type), $value);
        if ($id !== null) return $id;

        $matches = ctype_digit($value) ? self::recordTitles($Type->getOptions(1, '', $value, true)) : array();
        // „Име (id)“, както го показва формата
        if (preg_match('/^(.+) \((\d+)\)$/su', $value, $m)) {
            $byId = self::recordTitles($Type->getOptions(1, '', $m[2], true));
            if (isset($byId[$m[2]]) && in_array(mb_strtolower($byId[$m[2]]), array(mb_strtolower($m[1]), mb_strtolower($value)), true)) return $m[2];
        }
        $found = self::recordTitles($Type->getOptions(100, $value));
        foreach ($found as $id => $title) {
            if (mb_strtolower($title) === mb_strtolower($value)) $matches[$id] = $title;
        }
        // Държавите се избират по английското име, а се пишат и на български или с код
        if (!$matches && ($Type->params['mvc'] ?? null) === 'drdata_Countries') {
            $id = drdata_Countries::fetchField(array("#commonNameBg = '[#1#]' OR #commonName = '[#1#]' OR #formalName = '[#1#]' OR #letterCode2 = '[#1#]' OR #letterCode3 = '[#1#]'", $value), 'id');
            if ($id) $matches = self::recordTitles($Type->getOptions(1, '', $id, true));
        }
        // Код в началото на името („39232100-- От полимери...“)
        if (!$matches && preg_match('/^\d{6,}$/D', $value)) {
            $matches = array_filter($found, function ($title) use ($value) { return preg_match("/^{$value}(?!\d)/", $title); });
        }
        if (count($matches) === 1) return (string) key($matches);

        $list = array();
        foreach (array_slice($matches ?: $found, 0, 40, true) as $id => $title) $list[] = "{$title} ({$id})";

        return array('error' => $matches ? 'Several records match. Pass one of them exactly: ' . implode('; ', $list)
            : 'No record with this name. Pass its exact name or id' . ($list ? '; similar: ' . implode('; ', $list) : '') . '.');
    }


    /**
     * Опциите на type_Key2 като id => име
     */
    protected static function recordTitles($options)
    {
        $res = array();
        foreach ((array) $options as $id => $title) {
            if (is_object($title)) $title = !empty($title->group) ? null : ($title->title ?? null);
            if (ctype_digit((string) $id) && is_scalar($title)) $res[$id] = aida_utility_Text::plain($title);
        }

        return $res;
    }


    /**
     * Класът, който се казва до полето: само за записи от менюто, другите препратки го носят в себе си
     *
     * @param array|null $target
     *
     * @return string
     */
    public static function label($target)
    {
        return (is_array($target) && $target['kind'] === 'record') ? $target['class'] : '';
    }


    /**
     * Клетка на таблица с препратките пред вербалната стойност; скрита клетка остава както е
     *
     * @param array|null $target
     * @param mixed      $value  стойността от записа
     * @param string     $cell   готовата клетка
     *
     * @return string
     */
    public static function cell($target, $value, $cell)
    {
        if ($cell === aida_utility_ListView::HIDDEN_CELL) {

            return $cell;
        }
        $refs = self::format($target, $value);
        if ($refs === null || $cell === '') {

            return $refs ?? $cell;
        }

        return ($target['kind'] === 'record') ? "{$refs}: {$cell}" : "{$refs} {$cell}";
    }


    /**
     * Заглавие на колона с класа на записите от менюто
     *
     * @param array|null $target
     * @param string     $caption
     *
     * @return string
     */
    public static function caption($target, $caption)
    {
        $label = self::label($target);

        return ($label === '') ? $caption : "{$caption} [{$label}]";
    }
}
