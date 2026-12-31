<?php


/**
 * Библиотеката без Аида: групи, запис, версии, права, търсене и формите. Записите на теста се изтриват накрая:
 * php /path/to/index.php APP library_tests_Registry run
 *
 * @category  bgerp
 * @package   library
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 * @since     v 0.1
 */
class library_tests_Registry
{
    private $checks = 0;
    private $tag;
    private $handles = array();


    private function check($condition, $message)
    {
        if (!$condition) throw new RuntimeException($message);
        ++$this->checks;
    }


    private function file($name, $content)
    {
        $fh = fileman::absorbStr($content, library_Files::INPUT_BUCKET, "{$this->tag} {$name}");
        $this->handles[] = $fh;

        return fileman_Files::fetchByFh($fh);
    }


    public function cli_Run()
    {
        $master = null;
        foreach (core_Users::getByRole('powerUser') as $id => $unused) {
            if (core_Users::fetchField($id, 'state') === 'active' && library_Files::isMaster($id)) {
                $master = $id;
                break;
            }
        }
        if (!$master) throw new RuntimeException('The test needs a library master.');
        $this->tag = 'libtest' . substr(md5(uniqid('', true)), 0, 8);
        $sudo = core_Users::sudo($master);
        try {
            $this->run();
        } finally {
            $this->clean();
            core_Users::exitSudo($sudo);
        }
        echo "library registry: {$this->checks} checks passed\n";
    }


    private function run()
    {
        $unsortedId = library_Groups::getUnsortedId();
        $this->check($unsortedId && library_Kinds::guess('JPG')->sysId === 'image', 'Seeded group and kinds');

        $ids = array();
        foreach (array('', 'А', 'Б') as $name) {
            $group = (object) array('name' => $name ?: $this->tag, 'parentId' => $ids[0] ?? null, 'state' => 'active');
            $this->check(!library_Groups::check($group), 'Group ' . $name);
            library_Groups::save($group);
            $ids[] = (int) $group->id;
        }
        $loop = library_Groups::fetch($ids[0], '*', false);
        $loop->parentId = $ids[1];
        $this->check(isset(library_Groups::check($loop)['parentId']), 'Group moved into its own subgroup');

        // Дървото от plg_TreeObject: всички разклонения, а не само първото дете на всяко ниво
        foreach (array('А1', 'А2') as $name) {
            $group = (object) array('name' => $name, 'parentId' => $ids[1], 'state' => 'active');
            library_Groups::save($group);
            $leaf = (object) array('name' => 'Лист ' . $name, 'parentId' => $group->id, 'state' => 'active');
            library_Groups::save($leaf);
            $leaves[] = (int) $leaf->id;
        }
        $branch = library_Groups::getDescendantArray($ids[0]);
        $this->check(countR($branch) === 7 && isset($branch[$leaves[0]], $branch[$leaves[1]]), 'All branches');
        $this->check(array_values(library_Groups::getParentsArray("|{$leaves[1]}|")) == array($leaves[1], (int) $group->id, $ids[1], $ids[0]), 'Parents');
        $this->check((library_Groups::getPaths()[$leaves[1]] ?? null) === "{$this->tag} » А » А2 » Лист А2", 'Path');
        $input = cls::get('library_Files')->getFieldType('groups')->renderInput('groups', "|{$leaves[1]}|");
        $this->check(strpos((string) $input, "data-pup=\"{$group->id}\"") !== false, 'Tree in the form');

        $source = $this->file('one.txt', "{$this->tag} first");
        $rec = (object) array('title' => $this->tag, 'kindId' => library_Kinds::byCode('other')->id, 'origin' => 'own', 'state' => 'active');
        $this->check(!library_Files::check($rec, $source) && $rec->groups === "|{$unsortedId}|", 'A file without a group is unsorted');
        $rec->_source = $source;
        library_Files::save($rec);
        $file = library_Files::fetch($rec->id, '*', false);
        $this->check((int) $file->version === 1 && $file->fileHnd !== $source->fileHnd && library_Files::byData($source->dataId)->id === $file->id, 'First version');
        $this->check(!fileman_Files::haveRightFor('edit', fileman_Files::fetchByFh($file->fileHnd)), 'The snapshot is locked');

        $file->groups = "|{$ids[1]}|";
        $file->code = "{$this->tag}.en";
        $file->_source = $this->file('two.txt', "{$this->tag} second");
        $file->expectedVersion = 1;
        $this->check(!library_Files::check($file, $file->_source), 'Second version');
        library_Files::save($file);
        $file = library_Files::resolve("{$this->tag}.en");
        $this->check($file && (int) $file->version === 2 && countR(library_Versions::getAll($file->id)) === 2, 'Read by code');

        $query = library_Files::getQuery();
        library_Files::applyFilter($query, (object) array('groupId' => $ids[0]));
        plg_Search::applySearch($this->tag, $query);
        $this->check(array_keys($query->fetchAll()) === array((int) $file->id), 'Search in the parent group');
        $this->check(library_Groups::merge($ids[1], $ids[2]) === null && library_Files::fetch($file->id, '*', false)->groups === "|{$ids[2]}|", 'Merge');

        // Изгледите
        $Files = cls::get('library_Files');
        $list = (object) array('recs' => array($file->id => $file));
        $html = null;
        $Files->invoke('BeforeRenderListTable', array(&$html, &$list));
        $this->check(strpos((string) $html, 'library-item') !== false, 'List');
        $row = library_Files::recToVerbal($file, arr::combine($Files->selectFields(), array('-single' => true)));
        $this->check(strpos((string) $row->history, 'v1') !== false && strpos((string) $row->groups, $this->tag) !== false, 'Single');

        $Files->reject($file);
        $this->check(library_Files::resolve("{$this->tag}.en") === null, 'A withdrawn file has no code');
    }


    private function clean()
    {
        $query = library_Versions::getQuery();
        $query->EXT('fileName', 'fileman_Files', array('externalName' => 'name', 'remoteKey' => 'fileHnd', 'externalFieldName' => 'fileHnd'));
        $query->where(array("#fileName LIKE '[#1#]%'", $this->tag));
        foreach ($query->fetchAll() as $version) {
            library_Versions::delete($version->id);
            library_Files::delete($version->fileId);
            $this->handles[] = $version->fileHnd;
        }
        $main = library_Groups::fetch(array("#name = '[#1#]'", $this->tag));
        if ($main) foreach (library_Groups::getDescendantArray($main->id) as $id) library_Groups::delete($id);
        foreach (array_filter($this->handles) as $fh) fileman_Files::delete(array("#fileHnd = '[#1#]'", $fh));
    }
}
