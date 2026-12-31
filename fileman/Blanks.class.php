<?php


/**
 * Празни начални файлове за редакторите на системата.
 */
class fileman_Blanks
{
    /** Само текущата бланка, с правата и настройките на съответния редактор. */
    public static function getEditUrl($ref, $file)
    {
        if (!fileman_Files::isBlank($file) || $ref !== ($file->fileHnd ?? null) || !empty($file->_version)
            || Mode::isReadOnly() || Mode::is('readOnly')) {
            return;
        }

        if (minipaint_Editor::canEdit($file)) {
            return toUrl(array('minipaint_Editor', 'edit', 'fh' => $ref));
        }
        foreach (array('eurooffice_Sessions', 'textedit_Sessions') as $editor) {
            if ($editor::canOpen($file) && $editor::canEdit($file)) {
                return toUrl(array($editor, 'edit', 'fh' => $ref));
            }
        }
    }


    /**
     * Същият списък се проверява и при запис. Пътят никога не идва от формата.
     */
    public static function templates($bucketId, $callback)
    {
        if (!$bucketId || !$callback || !haveRole('user') || !fileman_Upload::haveRightFor('add')
            || !fileman_Buckets::canAddFileToBucket($bucketId) || !fileman_Files::haveRightFor('editcontent')
            || !fileman_Files::haveRightFor('single')) {
            return array();
        }

        $bucket = fileman_Buckets::fetch($bucketId);
        if (!empty($bucket->rolesForDownload) && !haveRole($bucket->rolesForDownload)) {
            return array();
        }
        $allowed = arr::make(strtolower(trim((string) $bucket->extensions)), true);
        $formats = array();
        if (core_Packs::isInstalled('eurooffice') && eurooffice_Setup::get('URL')) {
            $office = arr::make(strtolower(eurooffice_Setup::get('EXTENSIONS')), true);
            $formats += array_intersect_key(array('docx' => 'Документ||Document', 'xlsx' => 'Таблица||Spreadsheet',
                'pptx' => 'Презентация||Presentation'), $office);
        }
        if (core_Packs::isInstalled('textedit') && textedit_Setup::get('MAX_SIZE') > 0) {
            $text = arr::make(strtolower(textedit_Setup::get('EXTENSIONS')), true);
            $formats += array_intersect_key(array('txt' => 'Текст||Text', 'md' => 'Markdown', 'csv' => 'Данни||Data'), $text);
        }
        if (core_Packs::isInstalled('minipaint')) {
            if ($callback === minipaint_Editor::IMAGE_CALLBACK) {
                return array();
            }
            foreach (minipaint_Editor::formatsFor($bucketId) as $ext => $mime) {
                $formats[$ext] = 'Изображение||Image';
            }
        }

        $templates = array();
        foreach ($formats as $ext => $caption) {
            if ($allowed && !isset($allowed[$ext])) {
                continue;
            }
            $path = null;
            $data = $ext === 'docx' ? eurooffice_Sessions::getWordTemplateData() : null;
            if (!$data && !in_array($ext, array('txt', 'md', 'csv'))) {
                $path = getFullPath('fileman/tpl/blank/blank.' . ($ext === 'jpeg' ? 'jpg' : $ext));
                if (!$path || !is_readable($path)) {
                    continue;
                }
            }
            $size = $data->fileLen ?? ($path ? filesize($path) : 1);
            if ($size <= $bucket->maxSize) {
                $templates[$ext] = (object) array('caption' => tr($caption), 'path' => $path, 'size' => $size, 'dataId' => $data->id ?? null);
            }
        }

        return $templates;
    }


    public static function render($bucketId, $callback, $token)
    {
        $templates = self::templates($bucketId, $callback);
        expect($templates);
        $ext = Request::get('blankFormat', 'identifier');
        $name = trim((string) Request::get('blankName', 'varchar'));
        $tpl = new ET('<form method="post" class="fm-blank">
            <input type="hidden" name="blankToken" value="[#TOKEN#]">
            [#RESULT#]
            <fieldset><legend>[#TITLE#]</legend><div class="fm-templates">[#TEMPLATES#]</div></fieldset>
            <label class="fm-blank-name">[#NAME#]<input type="text" name="blankName" maxlength="100" value="[#VALUE#]" placeholder="[#DEFAULT#]"></label>
            <p>[#HINT#]</p><button type="submit" [#DISABLED#]>[#CREATE#]</button>
        </form>');
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            expect(hash_equals($token, (string) Request::get('blankToken')) && isset($templates[$ext]));
            $template = $templates[$ext];
            $base = trim(preg_replace('/\.' . $ext . '$/i', '', $name));
            $base = trim(preg_replace('~[^\p{L}\p{N} _()-]+~u', ' ', $base));
            $filename = ($base === '' ? $template->caption : mb_substr($base, 0, 100)) . '.' . $ext;
            $errors = array();
            expect(fileman_Buckets::isValid($errors, $bucketId, $filename, $template->path, $template->size));
            // На споделената бланка ползваме само данните. Всеки нов файл има собствена история.
            $dataId = $template->dataId;
            if (!$dataId) {
                $dataId = $template->path ? fileman_Data::absorb($template->path)->id : fileman_Data::absorb("\n", 'string')->id;
            }
            $fh = fileman_Files::absorbData($dataId, $bucketId, $filename, true, $created, null, true);
            expect($fh && $created);
            $result = cls::get('fileman_Buckets')->getInfoAfterAddingFile($fh);
            $result->append(ht::createElement('span', array('hidden' => 'hidden', 'class' => 'fileman-url-result',
                'data-file-callback' => $callback, 'data-file-handle' => $fh, 'data-file-name' => fileman_Files::fetchByFh($fh, 'name')), ''));
            $tpl->replace($result, 'RESULT');
            $name = '';
            $ext = null;
        } else {
            $ext = $ext ?: key($templates);
        }

        foreach ($templates as $format => $template) {
            $tpl->append(new ET('<label><input type="radio" name="blankFormat" value="[#1#]" required [#2#]>'
                . '<span class="fm-format fm-format-[#1#]">[#3#]</span><strong>[#4#]</strong></label>',
                $format, $format === $ext ? 'checked' : '', strtoupper($format), $template->caption), 'TEMPLATES');
        }
        $tpl->replace($token, 'TOKEN');
        $tpl->replace(ht::escapeAttr($name), 'VALUE');
        $tpl->replace(tr('Изберете бланка||Choose a blank file'), 'TITLE');
        $tpl->replace(tr('Име на файла||File name'), 'NAME');
        $tpl->replace(tr('Автоматично име||Automatic name'), 'DEFAULT');
        $tpl->replace(tr('След прикачване отворете файла и запишете промените си преди заявка или активиране на документа.||After attaching, open the file and save your changes before requesting or activating the document.'), 'HINT');
        $tpl->replace(isset($templates[$ext]) ? '' : 'disabled', 'DISABLED');
        $tpl->replace(tr('Създай и добави||Create and add'), 'CREATE');

        return $tpl;
    }
}
