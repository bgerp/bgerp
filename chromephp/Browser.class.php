<?php
use HeadlessChromium\BrowserFactory;
use HeadlessChromium\Communication\Message;

/**
 * Дефинира име на папка в която ще се съхраняват временните данни
 */
defIfNot('CHROMEPHP_TEMP_DIR', EF_TEMP_PATH . '/chromephp');

/**
 *
 *
 * @category  bgerp
 * @package   chromephp
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 *
 * @title    Chrome PHP конвертиране
 */
class chromephp_Browser extends core_BaseClass
{

    /**
     * Какви интерфейси поддържа този мениджър
     */
    public $interfaces = 'doc_ConvertToPdfIntf';


    /**
     * Конвертира html към pdf файл
     *
     * @param string $html       - HTML стинга, който ще се конвертира
     * @param string $fileName   - Името на изходния pdf файл
     * @param string $bucketName - Името на кофата, където ще се записват данните
     * @param array  $jsArr      - Масив с JS и JQUERY_CODE
     *
     * @return string|NULL $fh - Файлов манипулатор на новосъздадения pdf файл
     *
     * @see doc_ConvertToPdfIntf
     */
    public function convert($html, $fileName, $bucketName, $jsArr = array())
    {
        expect($this->isEnabled());

        // Без window.print() от обвивката - Chrome отказва PDF, докато страницата се печата
        Mode::push('runPrinting', false);
        try {
            $wrapperTpl = cls::get('page_Print');
        } finally {
            Mode::pop('runPrinting');
        }

        // Обхождаме масива с JS файловете
        foreach ((array) ($jsArr['JS'] ?? array()) as $js) {

            // Добавяме в шаблона
            $wrapperTpl->push($js, 'JS');
        }

        // Обхождаме масива с JQUERY кодовете
        if (isset($jsArr['JQUERY_CODE']) && countR((array) $jsArr['JQUERY_CODE'])) {

            // Обхождаме JQuery кодовете
            foreach ((array) $jsArr['JQUERY_CODE'] as $jquery) {

                // Добавяме кодовете
                jquery_Jquery::run($wrapperTpl, $jquery);
            }
        }

        // Изпращаме на изхода опаковано съдържанието
        $wrapperTpl->replace($html, 'PAGE_CONTENT');

        // Вземаме съдържанието
        // Трети параметър трябва да е TRUE, за да се вземе и CSS
        $html = $wrapperTpl->getContent(null, 'CONTENT', true);

        $offline = chromephp_Setup::isOffline();
        if ($offline) {
            $html = webkittopdf_Resources::embed($html);
        }
        $browser = self::startBrowser(self::getResponseTimeout(), $offline);
        try {
            $pdf = $this->renderPdf($browser, $html);
            if ($offline) {
                expect(is_string($pdf) && substr($pdf, 0, 5) === '%PDF-', 'Неуспешно генериране на PDF с мрежова защита');
            }

            return fileman::absorbStr($pdf, $bucketName, $fileName);
        } finally {
            $browser->close();
        }
    }


    /** Използва същия браузър и резервен режим при експорт и при ръчната проба. */
    private static function startBrowser($timeout, $offline = false, $startupTimeout = 30, &$seconds = null)
    {
        $binary = self::getBinPath() ?: null;
        $options = [
            'ignoreCertificateErrors' => true,
            'enableImages' => true,
            // Под натоварване новият таб и печатът отговарят по-бавно от стандартните 5 секунди
            'sendSyncDefaultTimeout' => $timeout,
            'startupTimeout' => $startupTimeout,
            // Разрешава WebSocket връзката на chrome-php към Chrome DevTools.
            // По-новите версии на Chrome иначе могат да върнат 403 при handshake-а.
            // Без JIT: услугата на Apache в Ubuntu 26.04 е с MemoryDenyWriteExecute и табът иначе не отговаря
            'customFlags' => ['--remote-allow-origins=*', '--js-flags=--jitless'],
        ];
        if ($offline) {
            // И при резервния старт през същата фабрика филтърът се зарежда преди Chrome.
            $guard = chromephp_Setup::getNetworkGuard();
            expect($guard && $binary, 'Недостъпна мрежова защита за Chrome PDF');
            $options['envVariables'] = ['BGERP_PDF_CHROME' => $binary];
            $options['customFlags'][] = '--remote-debugging-address=127.0.0.1';
            $binary = $guard;
        }
        $browserFactory = new BrowserFactory($binary);
        $browserFactory->addOptions($options);

        return self::measureStep('createBrowser', $timeout, function () use ($browserFactory) {
            try {
                return $browserFactory->createBrowser();
            } catch (\RuntimeException $e) {
                // Chrome sandbox-а изисква user namespaces, които често са забранени за www-data
                $browserFactory->addOptions(['noSandbox' => true]);

                return $browserFactory->createBrowser();
            }
        }, $seconds);
    }


    /** Снимка на готов HTML елемент в екранен режим. Селекторът е на извикващия драйвер. */
    public function capturePng($html, $selector, $path)
    {
        $browser = self::startBrowser(self::getResponseTimeout());
        try {
            $page = $browser->createPage();
            $page->setViewport(720, 720)->await();
            $page->setHtml($html, max(1, (int) chromephp_Setup::get('LOAD_TIMEOUT')) * 1000);
            $node = $page->dom()->querySelector($selector);
            $clip = $node ? $node->getClip() : null;
            if (!$clip || !$clip->getWidth() || !$clip->getHeight()) {
                throw new UnexpectedValueException('The rendered element is missing or has no visible area.');
            }
            $page->screenshot(array('format' => 'png', 'clip' => $clip))->saveToFile($path);
        } finally {
            $browser->close();
        }
    }


    /** Времето е достъпно и за администратор без включен debug режим. */
    private static function measureStep($name, $responseTimeout, $operation, &$seconds = null)
    {
        $timer = 'CHROMEPHP_' . $name;
        core_Debug::startTimer($timer);
        $start = hrtime(true);
        try {
            return $operation();
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $errorClass = get_class($e);
            throw $e;
        } finally {
            $seconds = round((hrtime(true) - $start) / 1e9, 2);
            core_Debug::stopTimer($timer);
            if (isset($errorClass)) {
                log_System::add(__CLASS__, sprintf('%s: %.2f s, responseTimeout=%d ms, %s, %s',
                    $name, $seconds, $responseTimeout, chromephp_Setup::getRuntimeInfo(), $errorClass), null, 'warning');
            }
        }
    }


    /** Милисекунди за изчакване на отговор от Chrome. */
    protected static function getResponseTimeout()
    {
        return max(5, (int) chromephp_Setup::get('RESPONSE_TIMEOUT')) * 1000;
    }


    /** Генерира PDF със съществуващите правила за A4 и широки справки. */
    protected function renderPdf($browser, $html)
    {
        // Подава се изрично, защото не всички версии на chrome-php ползват общата настройка
        $timeout = self::getResponseTimeout();
        $page = self::measureStep('createPage', $timeout, array($browser, 'createPage'));

        // A4 размери и използваема ширина при зададените по-долу PDF полета
        $paperWidth = 8.27;
        $paperHeight = 11.69;
        $horizontalMargin = 0.1;
        $verticalMargin = 0.2;
        $portraitWidth = (int) round(($paperWidth - 2 * $horizontalMargin) * 96);
        $portraitHeight = (int) round(($paperHeight - 2 * $verticalMargin) * 96);
        $landscapeWidth = (int) round(($paperHeight - 2 * $horizontalMargin) * 96);
        $landscapeHeight = (int) round(($paperWidth - 2 * $verticalMargin) * 96);
        $page->setViewport($portraitWidth, $portraitHeight)->await($timeout);
        $page->getSession()->sendMessage(
            new Message('Emulation.setEmulatedMedia', array('media' => 'print'))
        )->waitForResponse($timeout);

        // Съдържанието е заредено, а таймаутът е от бавен ресурс (картинка, скрипт) - печата се каквото е заредено
        try {
            $page->setHtml($html, max(1, (int) chromephp_Setup::get('LOAD_TIMEOUT')) * 1000);
        } catch (HeadlessChromium\Exception\OperationTimedOut $e) {
            log_System::add(get_called_class(), 'PDF без изчакване на всички ресурси: ' . $e->getMessage(), null, 'warning');
        }

        $reportColumnCount = (int) $page->evaluate(
            "(() => {
                let maxColumns = 0;
                document.querySelectorAll(\".reportHolder table.frame2Table tr\").forEach((row) => {
                    let columns = 0;
                    Array.from(row.cells).forEach((cell) => {
                        columns += cell.colSpan || 1;
                    });
                    maxColumns = Math.max(maxColumns, columns);
                });

                return maxColumns;
            })()"
        )->getReturnValue($timeout);
        $useWideReportLayout = $reportColumnCount > 6;

        if ($useWideReportLayout) {
            // Нормализиране на инлайннатия screen layout само за широки PDF справки
            $page->evaluate(
                "document.querySelectorAll(\"html, body, .printing, .printing > .wide, .singleView, .document\").forEach((element) => {
                    element.style.setProperty(\"width\", \"100%\", \"important\");
                    element.style.setProperty(\"max-width\", \"none\", \"important\");
                    element.style.setProperty(\"margin-left\", \"0\", \"important\");
                    element.style.setProperty(\"margin-right\", \"0\", \"important\");
                    element.style.setProperty(\"padding-left\", \"0\", \"important\");
                    element.style.setProperty(\"padding-right\", \"0\", \"important\");
                    element.style.setProperty(\"box-sizing\", \"border-box\", \"important\");
                });
                document.querySelectorAll(\".singleView\").forEach((element) => {
                    element.style.setProperty(\"display\", \"block\", \"important\");
                });
                document.querySelectorAll(\".reportHolder\").forEach((holder) => {
                    holder.style.setProperty(\"width\", \"100%\", \"important\");
                    holder.style.setProperty(\"max-width\", \"none\", \"important\");
                    holder.style.setProperty(\"margin-left\", \"0\", \"important\");
                    holder.style.setProperty(\"margin-right\", \"0\", \"important\");
                    holder.style.setProperty(\"overflow\", \"visible\", \"important\");
                    holder.style.setProperty(\"overflow-x\", \"visible\", \"important\");
                    holder.style.setProperty(\"overflow-y\", \"visible\", \"important\");
                });
                document.querySelectorAll(\".reportHolder table.frame2Table\").forEach((table) => {
                    table.style.setProperty(\"display\", \"table\", \"important\");
                    table.style.setProperty(\"width\", \"100%\", \"important\");
                    table.style.setProperty(\"max-width\", \"none\", \"important\");
                    table.style.setProperty(\"table-layout\", \"auto\", \"important\");
                    table.style.setProperty(\"margin-left\", \"0\", \"important\");
                });"
            )->waitForResponse($timeout);
        } else {
            // Стандартни A4 полета и оригинална ширина за малките справки
            $horizontalMargin = 0.4;
            $verticalMargin = 0.4;
            $portraitWidth = (int) round(($paperWidth - 2 * $horizontalMargin) * 96);
            $portraitHeight = (int) round(($paperHeight - 2 * $verticalMargin) * 96);
            $page->setViewport($portraitWidth, $portraitHeight)->await($timeout);
        }

        $optArr = array();
        $optArr["printBackground"] = true;
        $optArr["displayHeaderFooter"] = false;
        $optArr["paperWidth"] = $paperWidth;
        $optArr["paperHeight"] = $paperHeight;
        $optArr["marginLeft"] = $horizontalMargin;
        $optArr["marginRight"] = $horizontalMargin;
        $optArr["marginTop"] = $verticalMargin;
        $optArr["marginBottom"] = $verticalMargin;

        if ($useWideReportLayout) {
            // Адаптиране на широките таблици, без да се променя подредбата на клетките
            $reportTableWidthScript = "(() => {
                let maxWidth = 0;
                document.querySelectorAll(\".reportHolder table.frame2Table\").forEach((table) => {
                    const rect = table.getBoundingClientRect();
                    const tableWidth = Math.max(table.scrollWidth, rect.width);
                    const rightEdge = rect.right - Math.min(0, rect.left);
                    maxWidth = Math.max(maxWidth, tableWidth, rightEdge);
                });

                return maxWidth;
            })()";
            $reportTableWidth = (float) $page->evaluate($reportTableWidthScript)->getReturnValue($timeout);

            if ($reportTableWidth > $portraitWidth) {
                $portraitScale = $portraitWidth / $reportTableWidth;

                if ($portraitScale >= 0.8) {
                    $optArr["scale"] = round(0.98 * $portraitScale, 3);
                } else {
                    $optArr["landscape"] = true;
                    $page->setViewport($landscapeWidth, $landscapeHeight)->await($timeout);
                    $reportTableWidth = (float) $page->evaluate($reportTableWidthScript)->getReturnValue($timeout);
                    $landscapeScale = min(1, 0.99 * $landscapeWidth / $reportTableWidth);
                    $optArr["scale"] = round(max(0.1, $landscapeScale), 3);
                }
            }
        }

        // ЧМР е едностраничен формуляр; мащабираме и по височина, без да изрязваме данни.
        $cmrScale = (float) $page->evaluate(
            "(() => {
                if (document.querySelectorAll('.cmr-holder .cmr-form').length !== 1) return 1;
                const body = document.body;
                const width = Math.max(body.scrollWidth, body.getBoundingClientRect().right);
                const height = Math.max(body.scrollHeight, body.getBoundingClientRect().bottom);
                return Math.min(1, 0.97 * {$portraitWidth} / width, 0.97 * {$portraitHeight} / height);
            })()"
        )->getReturnValue($timeout);
        if ($cmrScale > 0 && $cmrScale < 1) {
            $optArr['scale'] = max(0.1, floor($cmrScale * 1000) / 1000);
        }

        if (chromephp_Setup::get('SHOW_PAGE_NUMBERS') == 'yes') {
            $optArr['displayHeaderFooter'] = true;
            $optArr['footerTemplate'] = '<style type="text/css">.footer{font-size:8px;width:100%;text-align:center;color:#000;padding-left:0.65cm;}</style><div class="footer"><span class="pageNumber"></span> / <span class="totalPages"></span></div>';
            $optArr['headerTemplate'] = '<span></span>';
        }
        core_Debug::startTimer('CHROMEPHP_CONVERT_TO_PDF');
        try {
            return base64_decode($page->pdf($optArr)->getBase64($timeout));
        } finally {
            core_Debug::stopTimer('CHROMEPHP_CONVERT_TO_PDF');
        }
    }


    /**
     * Проверява дали има функция за конвертиране
     *
     * @return bool
     *
     * @see doc_ConvertToPdfIntf
     */
    public function isEnabled()
    {
        $pVersion = phpversion();
        if ((version_compare($pVersion, '7.4') < 0)) {

            return false;
        }

        if (!chromephp_Setup::loadLibrary()) {

            return false;
        }

        return (bool) self::getBinPath();
    }


    /** Проверява празен таб със записаните настройки в средата на уеб потребителя. */
    public function act_CheckBrowser()
    {
        requireRole('admin');
        expect(Request::isConfirmed());

        $result = array('time' => dt::now(), 'runtime' => chromephp_Setup::getRuntimeInfo());
        $step = 'chrome-php';
        try {
            if (!$this->isEnabled()) {
                throw new RuntimeException('Липсва избраната библиотека или изпълнимият файл на Chrome.');
            }
            // Кратка проба независимо от по-дългия лимит за печат на истински документ.
            $timeout = 5000;
            $step = 'createBrowser';
            $browser = self::startBrowser($timeout, chromephp_Setup::isOffline(), 5, $result['startup']);
            $step = 'Browser.getVersion';
            $version = $browser->getConnection()->sendMessageSync(new Message($step), $timeout);
            $result['product'] = $version['result']['product'] ?? '';
            $step = 'createPage';
            self::measureStep($step, $timeout, array($browser, 'createPage'), $result['page']);
        } catch (core_exception_Redirect $e) {
            throw $e;
        } catch (Throwable $e) {
            $result['error'] = $step . ': ' . mb_substr($e->getMessage(), 0, 500);
        } finally {
            if (isset($browser)) {
                try {
                    $browser->close();
                } catch (core_exception_Redirect $e) {
                    throw $e;
                } catch (Throwable $e) {
                    $result['error'] = trim(($result['error'] ?? '') . ' close: ' . mb_substr($e->getMessage(), 0, 500));
                }
            }
        }

        Mode::setPermanent('chromephpLastProbe', $result);

        return new Redirect(array('core_Packs', 'config', 'pack' => 'chromephp'));
    }


    /**
     * Връща пътя до работещ изпълним файл на Chrome или FALSE, ако няма такъв
     *
     * @return string|FALSE
     */
    public static function getBinPath()
    {
        static $binPath = null;

        if (isset($binPath)) {

            return $binPath;
        }

        $binPath = false;

        // Зададеният в конфигурацията бинарник
        $confPath = trim((string) chromephp_Setup::get('BIN_PATH'));
        if (is_file($confPath) && is_executable($confPath)) {

            return $binPath = $confPath;
        }

        $paths = self::getSystemBinPaths();

        return $binPath = reset($paths);
    }


    /** Открива изпълнимите файлове в PATH без стартиране на процеси. */
    public static function getSystemBinPaths()
    {
        $paths = array();
        $directories = explode(PATH_SEPARATOR, (string) getenv('PATH'));
        foreach (array('chrome', 'google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser') as $bin) {
            foreach ($directories as $directory) {
                $path = $directory . '/' . $bin;
                if ($directory !== '' && is_file($path) && is_executable($path)) {
                    $paths[$path] = $path;
                    break;
                }
            }
        }

        return $paths;
    }
}
