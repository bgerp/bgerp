<?php


/**
 * Зарежда редактора заедно с поддръжката на избрания език.
 */
class codemirror_Editor
{
    public static function load($tpl, $language = 'text')
    {
        $tpl->push('codemirror/js/editor.min.js', 'JS', true);
        if (!in_array($language, array('text', 'js', 'ts', 'md', 'css', 'html', 'xml', 'json', 'yaml', 'ini', 'sql', 'php'), true)) {
            foreach (core_Classes::getOptionsByInterface('codemirror_LanguageIntf') as $class) {
                $provider = cls::getInterface('codemirror_LanguageIntf', $class);
                $scripts = $provider->getLanguages();
                if (isset($scripts[$language])) {
                    $tpl->push($scripts[$language], 'JS', true);
                    break;
                }
            }
        }

        return array('language' => $language, 'locale' => core_Lg::getCurrent());
    }
}
