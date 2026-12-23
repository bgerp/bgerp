<?php


/**
 *
 *
 * @category  bgerp
 * @package   zxcvbn
 *
 * @author    Yusein Yuseinov <yyuseinov@gmail.com>
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 *
 * @since     v 0.1
 */
class zxcvbn_Plugin extends core_Plugin
{


    /**
     *
     * Изпълнява се след рендирането на input
     *
     * @param core_Mvc $invoker
     * @param core_Et  $tpl
     * @param string   $name
     * @param string   $value
     * @param array    $attr
     */
    public function on_AfterRenderInput(&$mvc, &$tpl, $name, $value, $attr = array())
    {
        $checkPassAfterLogin = !empty($mvc->params['checkPassAfterLogin']);
        $loginMode = $checkPassAfterLogin ? zxcvbn_Setup::get('CHECK_ON_LOGIN') : null;
        if ($loginMode === 'no') {

            return;
        }

        $minPoints = (int) zxcvbn_Setup::get('MIN_SCORE');

        if ($minPoints < 1) {

            return;
        }

        $tpl->push('zxcvbn/dropboxLib/zxcvbn.js', 'JS', true);

        $warningTxt = tr('Паролата е много слаба.') . "\n";
        if ($checkPassAfterLogin) {
            $warningTxt .= tr('Използвайте бутона "Забравена парола".');
        } else {
            $warningTxt .= tr('Опитайте да добавите големи и малки букви и/или специални символи.');
        }

        $warningTxt = json_encode($warningTxt, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        $blockWeak = $loginMode === 'yes' ? 'false' : 'true';
        $js = "document.querySelectorAll('.checkPass').forEach(function(el) {
                    var form = el.form;
                    var blockWeak = {$blockWeak};
                    var colors = ['#8B0000', '#FF4500', '#FFD700', '#9ACD32', '#008000'];
                    var passColor = '';
                    var warningOpen = false;
                    var resumingLogin = false;

                    function showColor() {
                        if (el.classList.contains('colorPass')) {
                            el.style.backgroundColor = passColor;
                        }
                    }

                    function checkPass() {
                        var score = el.value ? zxcvbn(el.value).score : null;
                        var weak = score !== null && score < {$minPoints};

                        passColor = score === null ? '' : colors[weak ? score : 4];
                        showColor();
                        if (blockWeak && form) {
                            form.querySelectorAll('.checkPassDisable').forEach(function(button) {
                                button.disabled = weak;
                            });
                        }

                        return !weak;
                    }

                    function showWarning(button) {
                        if (warningOpen) {
                            return;
                        }

                        warningOpen = true;
                        efConfirm({$warningTxt}, {
                            severity: blockWeak ? 'error' : 'warning',
                            okOnly: true,
                            okText: efConfirmText('okOnly')
                        }).then(function(ok) {
                            warningOpen = false;
                            if (blockWeak || !ok) {
                                // Enter за затваряне на диалога не трябва да задейства onkeypress на полето.
                                setTimeout(function() { el.focus(); }, 0);
                                return;
                            }

                            // Повтаряме входа през оригиналния бутон, за да се хешира паролата.
                            resumingLogin = true;
                            try {
                                if (button) {
                                    button.click();
                                } else {
                                    form.requestSubmit();
                                }
                            } finally {
                                resumingLogin = false;
                            }
                        });
                    }

                    function beforeSubmit(event) {
                        if (resumingLogin || (!warningOpen && checkPass())) {
                            return;
                        }
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        var button = event.type === 'click' ? event.currentTarget : event.submitter;
                        showWarning(button || form.querySelector('.checkPassDisable'));
                    }

                    // При режим само с предупреждение изчакваме опита за вход.
                    if (blockWeak) {
                        el.addEventListener('input', checkPass);
                        el.addEventListener('change', function() {
                            if (!checkPass()) {
                                showWarning();
                            }
                        });

                        // colorByLen променя фона след input и при излизане от полето.
                        el.addEventListener('keyup', showColor);
                        el.addEventListener('blur', showColor);
                    }

                    if (form) {
                        // Преди onsubmit да хешира паролата и да изчисти полетата.
                        form.addEventListener('submit', beforeSubmit, true);

                        // Директното form.submit() при вход не предизвиква събитие submit.
                        form.querySelectorAll('.checkPassDisable[type=button]').forEach(function(button) {
                            button.addEventListener('click', beforeSubmit, true);
                        });
                        if (el.onkeypress) {
                            el.addEventListener('keypress', function(event) {
                                if (event.key === 'Enter' || event.keyCode === 13) {
                                    beforeSubmit(event);
                                }
                            }, true);
                        }
                    }
                });";

        $tpl->appendOnce($js, 'SCRIPTS');
    }
}
