<?php


/**
 * Клас 'bgerp_type_Hotkey' - Клавишна комбинация, която се въвежда с натискането ѝ
 *
 * Допустими са Ctrl+буква, Ctrl+Shift+буква, F1-F12 и двоен Shift. Стойността е "Ctrl+K", "F2", "Shift+Shift" или "none" (изключено).
 *
 *
 * @category  bgerp
 * @package   bgerp
 *
 * @author    Mustafa Mustafov <mmustafov084@gmail.com>
 * @copyright 2006 - 2026 Experta OOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class bgerp_type_Hotkey extends type_Varchar
{
    /**
     * Комбинации, които са на браузъра или на редактирането на текст
     */
    const RESERVED = '/^(Ctrl\+(Shift\+)?[ACNRTVWXYZ]|F5|F11|F12)$/';


    /**
     * Дължина на полето в mySql таблица
     */
    public $dbFieldLen = 16;


    /**
     * Рендира HTML инпут поле
     */
    public function renderInput_($name, $value = '', &$attr = array())
    {
        $off = tr('Изключено||Disabled');

        $attr['readonly'] = 'readonly';
        $attr['onkeydown'] = 'return hotkeyInput(event, this);';
        $attr['data-off'] = $off;
        $attr['data-reserved'] = trim(self::RESERVED, '/');

        $tpl = $this->createInput($name, $value == 'none' ? $off : $value, $attr);
        $tpl->append(' <small>' . tr('Щракнете и натиснете комбинацията. Backspace - изключено||Click and press the keys. Backspace - disabled') . '</small>');

        return $tpl;
    }


    /**
     * Преобразува от вербално към вътрешно представяне
     */
    public function fromVerbal_($value)
    {
        $value = parent::fromVerbal_($value);

        if ($value === false || !strlen($value ?? '')) {

            return $value;
        }

        if ($value == 'none' || $value == tr('Изключено||Disabled')) {

            return 'none';
        }

        if (!preg_match('/^(Ctrl\+(Shift\+)?[A-Z]|F([1-9]|1[0-2])|Shift\+Shift)$/', $value)) {
            $this->error = 'Изберете Ctrl и буква, функционален клавиш или двоен Shift';

            return false;
        }

        if (preg_match(self::RESERVED, $value)) {
            $this->error = 'Комбинацията се ползва от браузъра';

            return false;
        }

        return $value;
    }


    /**
     * Преобразува от вътрешно към вербално представяне
     */
    public function toVerbal_($value)
    {

        return $value == 'none' ? tr('Изключено||Disabled') : parent::toVerbal_($value);
    }
}
