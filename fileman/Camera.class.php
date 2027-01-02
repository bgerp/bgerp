<?php


/**
 * Клас 'fileman_Camera' - Снимане от браузъра и избор какво да се направи със снимката
 *
 * Действията идват от класовете с интерфейс fileman_CameraIntf.
 *
 * @category  bgerp
 * @package   fileman
 *
 * @author    Milen Georgiev <milen@experta.bg>
 * @copyright 2006 - 2027 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class fileman_Camera extends core_Manager
{
    /**
     * Място на манипулатора на снимката в адреса на действието
     */
    const FILE = '__FILE__';


    /**
     * Място на разпознатия баркод в адреса на действието
     */
    const CODE = '__CODE__';


    /**
     * Кофата за снимките
     */
    const BUCKET = 'camera';


    /**
     * Най-много снимки наведнъж
     */
    const MAX_PAGES = 30;


    /**
     * Заглавие
     */
    public $title = 'Камера||Camera';


    /**
     * Няма собствена таблица
     */
    public $loadList = '';


    /**
     * Поддържани интерфейси
     */
    public $interfaces = 'fileman_CameraIntf';


    /**
     * Екранът е и за партньорите
     */
    public $canList = 'user';


    /**
     * Никой не добавя записи
     */
    public $canAdd = 'no_one';


    /**
     * Никой не променя записи
     */
    public $canEdit = 'no_one';


    /**
     * Никой не изтрива записи
     */
    public $canDelete = 'no_one';


    /**
     * Няма модел в базата
     */
    public function setupMVC()
    {
        return core_Classes::add($this);
    }


    /**
     * Запазване на снимката при файловете на потребителя
     *
     * @see fileman_CameraIntf
     */
    public function getCameraActions()
    {
        if (!doc_Files::haveRightFor('list')) return array();

        return array('files' => array('title' => 'Запази във „Файлове“||Save to Files', 'icon' => 'img/16/folder_open_icon.png',
            'url' => array('doc_Files', 'list', 'range' => '__myFiles'), 'pages' => 'pdf', 'order' => 100));
    }


    /**
     * Действията на всички пакети за текущия потребител
     *
     * @return array - photo и code, подредени
     */
    public static function getActions()
    {
        $res = array('photo' => array(), 'code' => array());
        foreach (core_Classes::getOptionsByInterface('fileman_CameraIntf') as $classId => $className) {
            if (!cls::load($classId, true)) continue;

            try {
                $actions = cls::getInterface('fileman_CameraIntf', $classId)->getCameraActions();
            } catch (core_exception_Redirect $e) {
                throw $e;
            } catch (Throwable $e) {
                // Грешка в един пакет не спира камерата
                reportException($e);
                continue;
            }

            foreach ((array) $actions as $key => $action) {
                $action += array('type' => 'photo', 'order' => 50, 'icon' => '', 'pages' => 'files', 'crop' => '');
                $res[$action['type']][$key] = $action;
            }
        }

        foreach ($res as &$actions) {
            uasort($actions, function ($a, $b) {
                return $a['order'] <=> $b['order'];
            });
        }

        return $res;
    }


    /**
     * Снимките като елементи за поле с форматиран текст
     *
     * @param string|null $handles - един или няколко манипулатора, разделени със запетая
     *
     * @return string - без файловете, които не са качени от текущия потребител
     */
    public static function getFileTag($handles)
    {
        $res = array();
        foreach (is_string($handles) ? array_slice(explode(',', $handles), 0, self::MAX_PAGES) : array() as $fh) {
            $fRec = preg_match('/^[a-z0-9]{1,32}$/iD', $fh) ? fileman_Files::fetchByFh($fh) : null;
            if ($fRec && $fRec->createdBy == core_Users::getCurrent()) {
                $res[$fh] = "[file={$fh}]{$fRec->name}[/file]";
            }
        }

        return implode("\n", $res);
    }


    /**
     * Екранът за снимане
     */
    public function act_Default()
    {
        $this->requireRightFor('list');

        $actions = self::getActions();
        $rows = '';
        foreach ($actions['photo'] as $key => $action) {
            $icon = $action['icon'] ? ht::createImg(array('src' => sbf(ht::getThemeIcon($action['icon']), ''), 'alt' => '')) : '';
            $rows .= ht::createElement('button', array('type' => 'button', 'data-key' => $key, 'data-pages' => $action['pages'],
                'data-crop' => $action['crop'], 'data-url' => toUrl($action['url'])),
                $icon . '<span>' . type_Varchar::escape(tr($action['title'])) . '</span>');
        }
        $code = reset($actions['code']);

        $tpl = getTplFromFile('fileman/tpl/Camera.shtml');
        $tpl->replace($rows, 'ACTIONS');
        $tpl->replace(ht::escapeAttr(toUrl(array($this, 'upload'))), 'UPLOAD');
        $tpl->replace(self::MAX_PAGES, 'MAX_PAGES');
        $tpl->replace($code ? ht::escapeAttr(toUrl($code['url'])) : '', 'CODE_URL');
        $tpl->replace(ht::escapeAttr(toUrl(getRetUrl() ?: array('Portal', 'Show'))), 'CLOSE');
        $library = $code && getFullPath('barcode/js/html5-qrcode.min.js') ? sbf('barcode/js/html5-qrcode.min.js', '') : '';
        $tpl->replace(ht::escapeAttr($library), 'CODE_LIBRARY');
        $tpl->push('fileman/css/camera.css', 'CSS');
        $tpl->push('fileman/js/sha256.js', 'JS');
        $tpl->push('fileman/js/camera.js', 'JS');
        $tpl->append(tr('Камера||Camera'), 'PAGE_TITLE');
        jquery_Jquery::run($tpl, 'filemanCamera();');

        Mode::set('wrapper', 'page_Empty');

        return $tpl;
    }


    /**
     * Списъкът е самата камера
     */
    public function act_List()
    {
        return $this->act_Default();
    }


    /**
     * Приема снимката на части и връща манипулатора ѝ
     */
    public function act_Upload()
    {
        $errors = array();
        try {
            $this->requireRightFor('list');
            // Чужд сайт не може да изпрати тази хедърна стойност без разрешение от нас
            expect(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_SERVER['HTTP_X_CAMERA'] ?? '') === '1', 'Невалидно качване');
            expect($bucketId = fileman_Buckets::fetchByName(self::BUCKET), 'Липсва кофа за снимките');

            if (fileman_ChunkedUpload::getContentType() === 'application/json') {
                $files = fileman_ChunkedUpload::validateFiles(array(fileman_ChunkedUpload::readJson()), $bucketId, $errors);
                $result = fileman_ChunkedUpload::begin($files, array(), 'camera');
            } else {
                $result = fileman_ChunkedUpload::receive('camera', function ($files) {
                    $path = $files['tmp_name'][0];
                    $isPdf = strtolower(fileman_Files::getExt($files['name'][0])) === 'pdf';
                    expect($isPdf ? file_get_contents($path, false, null, 0, 5) === '%PDF-' : @getimagesize($path), 'Файлът не е снимка');

                    // Винаги отделен файл: при повторение би се върнал файлът на друг потребител
                    return array('ok' => true,
                        'fh' => fileman_Files::absorb($path, self::BUCKET, $files['name'][0], 'file', true));
                });
            }
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            if (!$errors) reportException($e);
            $result = array('ok' => false, 'error' => $errors ? strip_tags(implode("\n", array_map('tr', $errors)))
                : tr('Снимката не е качена. Опитайте отново||The photo was not uploaded. Please try again'));
        }

        core_App::outputJson($result);
    }
}
