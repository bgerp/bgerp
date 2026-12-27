<?php


/**
 * Допълнителни езици за CodeMirror от други пакети.
 */
class codemirror_LanguageIntf
{
    public $class;


    /**
     * @return array Име на език => JS файл, който вика bgCodeMirror.registerLanguage().
     */
    public function getLanguages()
    {
        return $this->class->getLanguages();
    }
}
