# Office конвертори в bgERP

За новия адаптер вижте [Unoserver 3.7](UNOSERVER.md). JODConverter и Unoconv остават налични.

Проверено на 27.10.2026 г. Добавена е стабилната [JODConverter 5.1.1](https://github.com/jodconverter/jodconverter/releases/tag/v5.1.1) чрез общия Composer проект. Нови JAR/ZIP файлове не се добавят в Git. Включената `3.0b4` остава непроменена, както и defaults:

```php
OFFICE_CONVERTER_CLASS = 'docoffice_Jodconverter'
OFFICE_JODCONVERTER_VERSION = '3.0b4'
```

Версията на bgERP setup остава `0.1`. Премахната е невалидната setup зависимост `permanent=0.1`: използваният `core_Permanent` е част от ядрото, а отделен пакет `permanent` няма.

## Избор и инсталиране

1. В `core_Packs` отворете настройките на `docoffice`, оставете класа JodConverter и изберете `5.1.1`.
2. Запишете настройките; активният пакет се инициализира автоматично и инсталира избраната дистрибуция чрез Composer.
3. Проверете собствен тестов Office документ във файловия мениджър. Връщането към `3.0b4` става от същото поле, като новата Composer доставка се премахва.

Изборът е само за съответната инсталация. Полето за версия се показва само при JodConverter и запазва стойността си при превключване на класа.

Нужни са Java **17 или по-нова**, инсталиран LibreOffice/OpenOffice, достъпни за уеб/CLI потребителя, и права за временни файлове и локална Office връзка. [Изискването за Java е от upstream 5.x](https://jodconverter.github.io/jodconverter/latest/migration-guides/migration-guide-5.0.0/). PHP адаптерът е съвместим с PHP 7.4 и 8.2, защото Java работи като отделен процес. Няма нови PHP runtime зависимости.

Setup проверява Java и изпълнимия `OFFICE_PACKET_PATH --version`. При липса показва стандартната грешка на `core_Packs` и спира преди Composer. CLI открива Office инсталацията автоматично; нестандартни/portable Office разположения не са проверени. На отделен сървър за конвертиране също трябва да има подходяща Java, Office и дистрибуция. За стандартния PDF към JPG preview е необходим и Ghostscript, както досега. Съществуващият helper за свободен порт използва `netstat`.

За инсталиране са нужни интернет или валиден Composer cache, Composer и PHP zip/unzip. [jodconverter-package.json](jodconverter-package.json) описва официалния архив с точна версия и checksum. `core_Composer::install()` добавя това описание в общия проект `EF_VENDOR_PATH` и инсталира `vendor/bgerp/jodconverter-cli/`. Това е локална Composer декларация, не официален PHP wrapper. Няма отделен Composer проект или втори autoloader.

Записването на настройките на активния пакет инициализира избрания конвертор. След успешна инсталация на JODConverter Composer доставката на Unoserver се премахва; при избор на Unoserver се премахва новият JODConverter. При вграден JODConverter 3.0b4 или системен Unoconv се премахват и двете нови доставки. Вградените стари файлове и скритите настройки се запазват. За връщане към нов конвертор Composer го добавя отново. Не се изпълнява общо `composer update`; конвертиранията не стартират Composer.

## Нов CLI и лиценз

Новият CLI се стартира с classpath към целия `lib/` и `org.jodconverter.cli.Convert`, защото няма `Main-Class` за старото `java -jar`. Управлява собствен временен Office процес, използва свободен порт и `--existing-process-action fail`, за да не прекратява чужд процес на зает порт. Запазени са `fconv_Script`, callback-ите, файловите индекси и общите ключалки. При изключена мрежова защита `3.0b4` и Unoconv запазват досегашната подготовка и брояч.

## Мрежова защита под Linux

В настройките на `fconv` включете [забраната на изходящите връзки](UNOSERVER.md#изходящи-връзки-на-локалните-конвертори).
При JODConverter 3.0b4, 5.1.1 и Unoconv всяка нова задача стартира LibreOffice през
`fconv/offline.py` с отделен профил и временен порт на `127.0.0.1`. При Unoconv това
добавя време за стартиране на Office. Не е необходима постоянна услуга.
Временната директория трябва да позволява символни връзки за JODConverter.
Unoconv трябва да поддържа `--no-launch`. Ако защитеният Office не стартира, задачата
приключва с грешка. При инициализация на старите адаптери се проверяват версиите,
без да се стартира или спира споделен Office процес.

За да ограничите и самите Java и Python клиенти до локалния порт на задачата,
проверете [изискванията за клиентския филтър](UNOSERVER.md#локални-връзки-на-java-и-python)
и включете `FCONV_RESTRICT_OFFICE_CLIENTS` в настройките на `fconv`.
Изборът ["Да с ключ за всяка задача"](UNOSERVER.md#проверка-на-ключ-за-всяка-задача)
ограничава и входящите връзки към временните портове.

За да ограничите и четенето и записа на файлове, вижте
[файловата изолация за всяка задача](UNOSERVER.md#файлова-изолация-на-локалните-конвертори).
Настройката `FCONV_RESTRICT_FILES` е изключена по подразбиране.

За тест с наличните програми изпълнете от главната директория на bgERP следните команди.
Последната изисква налична доставка на JODConverter 5.1.1 в посочената Composer директория.
За да проверите и клиентския филтър, добавете `BGERP_TEST_CLIENTS=1` пред всяка
команда за конвертиране, включително при теста на Unoserver. За проверка на
режима с ключ задайте `BGERP_TEST_CLIENTS=private`. За проверка на файловата
изолация добавете `BGERP_TEST_FILES=1`. При Linux тестът на XLS експорта
използва CSV чрез символна връзка към файл без разширение, както във fileman.

```sh
python3 -B docoffice/tests/restrictedOffice.py
BGERP_TEST_OFFLINE=1 php docoffice/tests/convert.php unoconv "$(mktemp -d)"
BGERP_TEST_OFFLINE=1 php docoffice/tests/convert.php 3.0b4 "$(mktemp -d)"
BGERP_TEST_OFFLINE=1 BGERP_TEST_INSTALLED=1 BGERP_TEST_VENDOR_PATH="$PWD/../composer" php docoffice/tests/convert.php 5.1.1 "$(mktemp -d)"
```

Преди всяко отваряне тестът проверява отказ за TCP и UDP в процеса, който изпълнява
LibreOffice. За браузърна проверка създайте нов XLSX с кирилица и формула и го
отворете във файловия мениджър. В "Страници" трябва да се виждат текстът и
изчислената стойност. За всеки адаптер използвайте различно съдържание заради кеша.

[Новостите в 5.1.1](https://jodconverter.github.io/jodconverter/latest/release-notes/release-notes-5.1.1/) включват по-точно съобщаване на грешна парола, еднакви размери при експорт на слайдове без зададен размер, по-подходящо ниво на Office stderr логовете и отделно изключение при несъществуваща страница. Те са upstream възможности; bgERP не добавя нови настройки за тях в този пакет.

Старият включен изходен код на 3.0b4 е LGPL-3.0-or-later. [JODConverter 5.1.1 е Apache-2.0](https://jodconverter.github.io/jodconverter/latest/license/). [Apache-2.0 е съвместим с GPLv3](https://www.apache.org/licenses/GPL-compatibility.html). Composer запазва целия официален комплект с LICENSE, NOTICE и лицензите в зависимостите. Java комплектът включва JODConverter core/local/remote/cli 5.1.1, UNO библиотеките 4.1.2, Commons IO 2.22.0, Commons CLI 1.11.0, Gson 2.14.0, SLF4J 2.0.20, Log4j 2.26.1, SnakeYAML Engine 3.2 и Error Prone annotations 2.48.0. Те са отделни от PHP autoloader-а на приложението.

Използван е [официалният ZIP](https://github.com/jodconverter/jodconverter/releases/download/v5.1.1/jodconverter-cli-5.1.1.zip). Провереният SHA-256 е `9def3e0b9dc0b1bfbde5fd4d1e09e02bf16b804b493a1986a716d6137a41fb46`, съвпадащ с digest на release asset. Composer проверява фиксирания SHA-1 `dist.shasum`. Detached PGP подписът не е проверяван.

## Повторими тестове

От корена на хранилището, с Java, LibreOffice, `pdftotext`, PHP mbstring и zip:

```sh
php docoffice/tests/config.php
jod_test_dir=$(mktemp -d)
BGERP_TEST_COMPOSER="$jod_composer_phar" php docoffice/tests/convert.php 5.1.1 "$jod_test_dir"
jod_old_dir=$(mktemp -d)
php docoffice/tests/convert.php 3.0b4 "$jod_old_dir"
```

`jod_composer_phar` трябва да сочи към наличен Composer PHAR. Тестът пропуска bootstrap/self-update. Използва отделен Composer проект в изходната директория; `BGERP_TEST_VENDOR_PATH` може да зададе друга тестова база. Незадължителен трети аргумент на `convert.php` е предишният `Jodconverter.class.php` за сравнение. Не се използва база данни. Framework/fconv услугите са изолирани, а Java и Office са реални.

Проверени са PHP 7.4.33 + Java 21.0.12.1 + LibreOffice 24.2.7.2 и PHP 8.2.34 + Java 17.0.21 + LibreOffice 7.4.7. За всяка среда са изпълнени шест конвертирания с новата версия, шест със старата през променения адаптер и шест с предишния адаптер: HTML, RTF, DOCX, DOCX с кирилско име/интервал/апостроф, XLSX и HTML с 500 реда. Проверени са кирилицата, `00123`, `37,50 EUR`, таблицата и краят на големия документ. PDF страниците са визуално прегледани за новата версия. Допълнително са проверени CSV -> XLS -> PDF с 3.0b4 и 5.1.1 на двата PHP runtime-а: BIFF сигнатура, кирилица и числови суми. Office тестовете в среди със споделен списък от процеси се изпълняват последователно, за да не се пресичат временните Office портове.

Старата версия дава точно същия извлечен текст през предишния и променения адаптер и на двата PHP runtime-а. Новата запазва текста. В средата с LibreOffice 7.4 големият HTML има различно страниране: 19 A4 вместо 20 Letter; разликата в текста е само в разделителите на страниците. Новият CLI използва `C.UTF-8`, старият запазва `en_US.UTF-8`. За стария CLI трябва да е наличен този locale, включително за кирилски файлови имена. Оформлението зависи от Office, locale и наличните шрифтове; не се обещава двоично идентичен PDF.

`config.php` проверява липсваща/неразпозната Java, Java 8/11/17/21, липсващ Office, отказ преди Composer и запазване на defaults/стария конвертор/Unoconv. Общият installer е проверен и с `apachetika/tests/install.php` на PHP 7.4 и 8.2: чиста/повторна инсталация, превключване/премахване/повторно добавяне, checksum отказ и запазване на чуждите зависимости.

Браузърната проверка използва синтетичен DOCX, действителни `fileman_webdrv_Office::convertToFile()`, `fconv_Script` и асинхронен callback със запазване на PDF. На двата runtime-а са проверени новата версия и връщане `5.1.1 -> 3.0b4 -> 5.1.1`. Проверен е и стандартният графичен preview (Office -> PDF -> Ghostscript -> JPG) с 5.1.1 на двата runtime-а. Проверена е стандартната грешка в `core_Packs` със симулирана Java 11 само в тестовата заявка. За повторение създавайте документ с ново съдържание след смяна на версията, за да не сравнявате кеширан PDF.

Не са проверявани всички Office формати, защитени с парола документи, OpenOffice, Windows, отдалечени конвертиращи сървъри и конкурентно натоварване. Тези проверки не са гаранция за идентично оформление на всички бизнес документи.

При обновяване от доставката с отделни Composer проекти инициализирайте съответния пакет, за да се инсталира избраният архив в общия vendor. След успешна проверка старите генерирани Composer директории могат да се премахнат. Setup не изтрива произволни директории от предишни инсталации.
