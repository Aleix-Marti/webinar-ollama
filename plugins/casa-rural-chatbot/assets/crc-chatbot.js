/* Chatbot Casa Rural · frontend (sin dependencias) */
(function () {
    'use strict';

    function init(chat) {
        var body = chat.querySelector('.crc-body');
        var form = chat.querySelector('.crc-form');
        var input = chat.querySelector('.crc-input');
        var send = chat.querySelector('.crc-send');
        var chips = chat.querySelectorAll('.crc-chip');
        var history = [];
        var busy = false;

        function add(text, who) {
            var div = document.createElement('div');
            div.className = 'crc-msg crc-' + who;
            div.textContent = text; // textContent: evita inyectar HTML
            body.appendChild(div);
            body.scrollTop = body.scrollHeight;
            return div;
        }

        function setBusy(on) {
            busy = on;
            send.disabled = on;
            input.disabled = on;
            chips.forEach(function (c) { c.disabled = on; });
        }

        function ask(text) {
            text = (text || '').trim();
            if (!text || busy) return;
            if (text.length > 500) { add(CRC.i18n.tooLong, 'error'); return; }

            add(text, 'user');
            input.value = '';
            setBusy(true);
            var typing = add('', 'bot');
            typing.classList.add('crc-typing');
            typing.innerHTML = '<span></span><span></span><span></span>';

            var data = new FormData();
            data.append('action', 'crc_chat');
            data.append('nonce', CRC.nonce);
            data.append('message', text);
            data.append('history', JSON.stringify(history.slice(-6)));

            fetch(CRC.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    typing.remove();
                    if (res && res.success) {
                        add(res.data.reply, 'bot');
                        history.push({ role: 'user', content: text });
                        history.push({ role: 'assistant', content: res.data.reply });
                    } else {
                        add((res && res.data && res.data.message) || CRC.i18n.error, 'error');
                    }
                })
                .catch(function () {
                    typing.remove();
                    add(CRC.i18n.error, 'error');
                })
                .finally(function () {
                    setBusy(false);
                    input.focus();
                });
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            ask(input.value);
        });
        chips.forEach(function (chip) {
            chip.addEventListener('click', function () { ask(chip.textContent); });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.crc-chat').forEach(init);
    });
})();
