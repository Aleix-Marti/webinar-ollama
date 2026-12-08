/**
 * Model Hub Chatbot – Frontend logic
 * Depende: jQuery (WP core) + MHCConfig global
 */
(function ($) {
    'use strict';

    // ── Config inyectada por wp_localize_script ──
    const CONFIG = window.MHCConfig || {};

    document.addEventListener('DOMContentLoaded', function () {
        initWidgets();
    });

    /**
     * Inicializa todos los widgets encontrados en la página.
     */
    function initWidgets() {
        const widgets = document.querySelectorAll('.mhc-widget');

        if (!widgets.length) return;

        widgets.forEach(function (widget, idx) {
            // Si hay varios widgets, les damos ids únicos
            if (widgets.length > 1) {
                widget.id = widget.id ? widget.id : 'mhc-widget-' + idx;
            }

            const form      = widget.querySelector('.mhc-form') || widget.querySelector('#mhc-form');
            const textarea  = widget.querySelector('.mhc-input');
            const sendBtn   = widget.querySelector('.mhc-send');
            const bodyEl    = widget.querySelector('.mhc-body');
            const minBtn    = widget.querySelector('.mhc-minimize');

            // Historial local por widget
            let history = [];

            // ── Toggle minimizar ──
            if (minBtn) {
                minBtn.addEventListener('click', function () {
                    widget.classList.toggle('mhc-minimized');
                });
            }

            // ── Auto-resize del textarea ──
            if (textarea) {
                textarea.addEventListener('input', function () {
                    this.style.height = 'auto';
                    this.style.height = Math.min(this.scrollHeight, 120) + 'px';
                });

                // Enter envía, Shift+Enter salto de línea
                textarea.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter' && !e.shiftKey) {
                        e.preventDefault();
                        if (form) form.dispatchEvent(new Event('submit'));
                    }
                });
            }

            // ── Envío del formulario ──
            if (form) {
                form.addEventListener('submit', function (e) {
                    e.preventDefault();

                    const msg = textarea.value.trim();
                    if (!msg) return;

                    // Limpiar input
                    textarea.value = '';
                    textarea.style.height = 'auto';

                    // Mostrar mensaje del usuario
                    appendMessage(bodyEl, msg, 'user');
                    history.push({ role: 'user', content: msg });

                    // Deshabilitar mientras carga
                    setSending(state(true));

                    // Indicator "escribiendo"
                    const typingEl = showTyping(bodyEl);

                    // Llamada AJAX
                    $.post(CONFIG.ajaxUrl, {
                        action:  'mhc_send_message',
                        nonce:   CONFIG.nonce,
                        message: msg,
                        history: JSON.stringify(history.slice(-20)) // últimas 20
                    })
                    .done(function (res) {
                        $(typingEl).remove();

                        if (res.success) {
                            const reply = res.data.reply;
                            appendMessage(bodyEl, reply, 'bot');
                            history.push({ role: 'assistant', content: reply });
                        } else {
                            appendMessage(bodyEl, '⚠️ ' + (res.data.error || 'Error desconocido'), 'error');
                        }
                    })
                    .fail(function (xhr, status, err) {
                        $(typingEl).remove();
                        appendMessage(bodyEl, '⚠️ No se pudo conectar. Inténtalo más tarde.', 'error');
                        console.error('[MHC] AJAX error:', status, err);
                    })
                    .always(function () {
                        setSending(state(false));
                    });
                });
            }
        });
    }

    // ────────────────────────────────────────────
    // Helpers
    // ────────────────────────────────────────────

    function state(isSending) {
        return isSending ? true : false;
    }

    function setSending(on) {
        // Deshabilita todos los botones/envíos mientras carga
        $('.mhc-send').prop('disabled', on);
        $('.mhc-input').prop('readonly', on);
    }

    /**
     * Añade una burbuja al cuerpo del chat.
     * @param {HTMLElement} container
     * @param {string} text
     * @param {'user'|'bot'|'error'} type
     */
    function appendMessage(container, text, type) {
        const div = document.createElement('div');
        div.className = 'mhc-msg mhc-' + type;
        div.textContent = text; //textContent evita XSS
        container.appendChild(div);

        // Scroll automático
        container.scrollTop = container.scrollHeight;
    }

    /**
     * Muestra el indicador animado "escribiendo…".
     * Devuelve el elemento para poder retirarlo luego.
     */
    function showTyping(container) {
        const div = document.createElement('div');
        div.className = 'mhc-msg mhc-bot mhc-typing-wrapper';
        div.innerHTML =
            '<span class="mhc-typing"><span></span><span></span><span></span></span>';
        container.appendChild(div);
        container.scrollTop = container.scrollHeight;
        return div;
    }

})(jQuery);