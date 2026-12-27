# CodeMirror 6 в bgERP

Пакетът регистрира плъгин за `type_Text`. Само поле с изрично зададен редактор зарежда JavaScript.

```php
$this->FLD('script', 'text(rows=20,editor=codemirror,language=json)', 'caption=Скрипт');
```

Без `language` редакторът работи с обикновен текст. Вградените режими са `md`, `js`, `ts`, `json`, `html`, `css`, `xml`, `yaml`, `php`, `sql` и `ini`. Полето запазва своя тип и оригиналната си textarea за изпращане на формата.

За самостоятелен редактор `codemirror_Editor::load($tpl, $language)` зарежда ресурсите и връща настройките за `bgCodeMirror.create(parent, options)`. Пакетът `textedit` показва употребата с файлове.

## Допълнителен език

Пакетът на езика регистрира в `$defClasses` клас с `$interfaces = 'codemirror_LanguageIntf'`. Методът `getLanguages()` връща масив от име на език към относителен път на неговия JS файл. Скриптът регистрира функция, която връща разширения за CodeMirror. Например за тестовия език `sample` е достатъчно следното.

```js
bgCodeMirror.registerLanguage("sample", ({autocompletion, completeFromList}) =>
    autocompletion({override: [completeFromList(["Width", "Height"])]})
)
```

Така езикът ползва същите модули на CodeMirror. За предложения от сървъра класът на съответния пакет проверява правата за данните. Изборът на езика във форма става с `language=sample`.

## Обновяване

Интеграцията с bgERP е в `src/editor.js`. CodeMirror и езиковите модули идват от npm, всеки със собствена версия. `package.json` посочва точните версии на преките зависимости, а `package-lock.json` фиксира и косвените.

Текущата сборка се възпроизвежда с две команди в директорията `codemirror/`.

```sh
npm ci
npm run build
```

За обновяване проверете версиите с `npm outdated`. За всеки избран модул задайте конкретна версия с `npm install --save-exact <пакет>@<версия>`. За инструмента за сборка добавете `--save-dev`. После повторете чистата сборка и пуснете [тестовете на textedit](../textedit/README.md#проверки).

`build.mjs` използва esbuild и генерира `js/editor.min.js` и `LICENSE`. При обновяване включете двата файла в същия комит с променените `package.json` и `package-lock.json`. Не редактирайте генерираните файлове ръчно.

bgERP зарежда готовия JavaScript локално. На сървъра не са нужни Node.js, npm или връзка с CDN. Плъгинът `minify` пропуска готовия файл при копиране в SBF. Пакетът `tinymce` си служи със своя отделна версия на CodeMirror.
