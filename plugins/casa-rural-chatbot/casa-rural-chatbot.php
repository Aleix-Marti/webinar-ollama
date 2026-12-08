<?php
/**
 * Plugin Name: Chatbot Casa Rural
 * Description: Asistente virtual para resolver consultas de un alojamiento rural. Funciona con cualquier API compatible con OpenAI: Ollama (en tu servidor) o el AI Model Hub de IONOS.
 * Version:     1.0.0
 * Author:      Aleix Martí
 * License:     GPL v2 or later
 * Text Domain: casa-rural-chatbot
 */

if (!defined('ABSPATH')) {
    exit;
}

define('CRC_VERSION', '1.0.0');
define('CRC_URL', plugin_dir_url(__FILE__));

final class Casa_Rural_Chatbot
{
    const OPT = 'crc_settings';

    public static function init(): void
    {
        add_shortcode('casa_rural_chatbot', [__CLASS__, 'shortcode']);
        add_action('wp_ajax_crc_chat', [__CLASS__, 'ajax_chat']);
        add_action('wp_ajax_nopriv_crc_chat', [__CLASS__, 'ajax_chat']);
        add_action('admin_menu', [__CLASS__, 'admin_menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_post_crc_test', [__CLASS__, 'test_connection']);
        add_action('admin_notices', [__CLASS__, 'test_notice']);
    }

    // ─────────────────────────────────────────
    // AJUSTES
    // ─────────────────────────────────────────

    public static function defaults(): array
    {
        return [
            'api_base'    => 'https://ollama.tudominio.com/v1',
            'api_key'     => '',
            'model'       => 'gemma3:4b',
            'temperature' => 0,
            'max_tokens'  => 300,
            'timeout'     => 120,
            'title'       => 'Recepción Casa Rural El Olivar',
            'welcome'     => '¡Hola! Soy el asistente de la casa. Pregúntame por reservas, horarios, mascotas o servicios.',
            'fallback'    => 'No dispongo de esa información. Puede escribir a reservas@elolivar.example.',
            'suggestions' => "¿Hay algún teléfono de contacto?\n¿Puedo llevar mi perro?\n¿Cuál es la política de cancelación?\n¿A qué hora es el check-out?",
            'ficha'       => self::default_ficha(),
        ];
    }

    private static function default_ficha(): string
    {
        return <<<TXT
- Alojamientos: Casa Grande (8 personas, 220 € noche temporada baja / 310 € alta); El Pajar (4 personas, 120 € / 165 €); Casa completa (12 personas, 320 € / 450 €).
- Temporada alta: 1 julio-31 agosto, Semana Santa y 23 diciembre-6 enero.
- Estancia mínima: 2 noches en temporada baja; 5 noches en julio y agosto; 3 noches en Semana Santa y Navidad. 7 noches o más: 10 % de descuento.
- Reserva: depósito del 30 % en un máximo de 48 horas; el 70 % restante, 7 días antes de la llegada. Pago por transferencia, tarjeta o Bizum. Fianza de 200 € bloqueada en tarjeta a la llegada.
- Cancelación: 30 días o más antes, devolución del 100 %; entre 29 y 15 días, se devuelve el 50 % del depósito y el resto pagado; entre 14 y 7 días, se pierde el depósito; menos de 7 días, sin devolución.
- Check-in: de 17:00 a 21:00 (hasta las 23:00 con aviso, 25 €). Check-out: antes de las 11:00 (hasta las 14:00 por 40 €).
- Mascotas: solo perros, solo en El Pajar, máximo 2, 15 € por estancia. No se admiten en la Casa Grande.
- Piscina: del 1 de junio al 30 de septiembre, de 10:00 a 20:00, sin socorrista.
- Silencio: de 23:00 a 8:00.
- Teléfono de incidencias: 600 000 111 (de 8:00 a 22:00).
- Reservas y facturas: Laia Ferrer, reservas@elolivar.example (lunes a viernes, 9:00-14:00).
TXT;
    }

    public static function get(): array
    {
        $saved = get_option(self::OPT, []);
        return wp_parse_args(is_array($saved) ? $saved : [], self::defaults());
    }

    public static function register_settings(): void
    {
        register_setting('crc_group', self::OPT, [
            'type'              => 'array',
            'sanitize_callback' => [__CLASS__, 'sanitize'],
        ]);
    }

    public static function sanitize($in): array
    {
        $old = self::get();
        $in  = is_array($in) ? $in : [];
        return [
            'api_base'    => esc_url_raw(trim($in['api_base'] ?? '')),
            // Si el campo de la clave se deja vacío, se conserva la anterior.
            'api_key'     => ($in['api_key'] ?? '') !== '' ? sanitize_text_field($in['api_key']) : $old['api_key'],
            'model'       => sanitize_text_field($in['model'] ?? ''),
            'temperature' => min(2, max(0, (float) ($in['temperature'] ?? 0))),
            'max_tokens'  => min(4096, max(50, absint($in['max_tokens'] ?? 300))),
            'timeout'     => min(600, max(10, absint($in['timeout'] ?? 120))),
            'title'       => sanitize_text_field($in['title'] ?? ''),
            'welcome'     => sanitize_textarea_field($in['welcome'] ?? ''),
            'fallback'    => sanitize_textarea_field($in['fallback'] ?? ''),
            'suggestions' => sanitize_textarea_field($in['suggestions'] ?? ''),
            'ficha'       => sanitize_textarea_field($in['ficha'] ?? ''),
        ];
    }

    public static function admin_menu(): void
    {
        add_options_page('Chatbot Casa Rural', 'Chatbot Casa Rural', 'manage_options', 'crc-settings', [__CLASS__, 'settings_page']);
    }

    public static function settings_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $o = self::get();
        $n = self::OPT;
        ?>
        <div class="wrap">
            <h1>Chatbot Casa Rural</h1>
            <p>Inserta el chat en cualquier página con el shortcode <code>[casa_rural_chatbot]</code>.</p>

            <form action="options.php" method="post">
                <?php settings_fields('crc_group'); ?>
                <h2>Conexión con el modelo</h2>
                <table class="form-table" role="presentation">
                    <tr>
                        <th><label for="crc_api_base">URL base de la API</label></th>
                        <td>
                            <input type="url" id="crc_api_base" class="regular-text" name="<?php echo esc_attr($n); ?>[api_base]" value="<?php echo esc_attr($o['api_base']); ?>">
                            <p class="description">Ollama: <code>https://ollama.tudominio.com/v1</code> · AI Model Hub: <code>https://openai.inference.de-txl.ionos.com/v1</code></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="crc_api_key">Clave de la API</label></th>
                        <td>
                            <input type="password" id="crc_api_key" class="regular-text" name="<?php echo esc_attr($n); ?>[api_key]" value="" autocomplete="new-password" placeholder="<?php echo $o['api_key'] ? '•••••••• (guardada)' : ''; ?>">
                            <p class="description">Déjalo vacío para mantener la clave guardada. La clave nunca se envía al navegador.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="crc_model">Modelo</label></th>
                        <td>
                            <input type="text" id="crc_model" class="regular-text" name="<?php echo esc_attr($n); ?>[model]" value="<?php echo esc_attr($o['model']); ?>">
                            <p class="description">Ollama: <code>gemma3:4b</code> · AI Model Hub: p. ej. <code>mistralai/Mistral-Small-24B-Instruct</code></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="crc_temperature">Temperatura</label></th>
                        <td><input type="number" id="crc_temperature" step="0.1" min="0" max="2" name="<?php echo esc_attr($n); ?>[temperature]" value="<?php echo esc_attr($o['temperature']); ?>">
                            <p class="description">0 = respuestas siempre iguales y fieles a la ficha.</p></td>
                    </tr>
                    <tr>
                        <th><label for="crc_max_tokens">Longitud máxima de la respuesta (tokens)</label></th>
                        <td><input type="number" id="crc_max_tokens" min="50" max="4096" name="<?php echo esc_attr($n); ?>[max_tokens]" value="<?php echo esc_attr($o['max_tokens']); ?>"></td>
                    </tr>
                    <tr>
                        <th><label for="crc_timeout">Tiempo máximo de espera (segundos)</label></th>
                        <td><input type="number" id="crc_timeout" min="10" max="600" name="<?php echo esc_attr($n); ?>[timeout]" value="<?php echo esc_attr($o['timeout']); ?>">
                            <p class="description">Con Ollama en un servidor sin GPU, deja al menos 120.</p></td>
                    </tr>
                </table>

                <h2>Contenido del asistente</h2>
                <table class="form-table" role="presentation">
                    <tr>
                        <th><label for="crc_title">Título del chat</label></th>
                        <td><input type="text" id="crc_title" class="regular-text" name="<?php echo esc_attr($n); ?>[title]" value="<?php echo esc_attr($o['title']); ?>"></td>
                    </tr>
                    <tr>
                        <th><label for="crc_welcome">Mensaje de bienvenida</label></th>
                        <td><textarea id="crc_welcome" class="large-text" rows="2" name="<?php echo esc_attr($n); ?>[welcome]"><?php echo esc_textarea($o['welcome']); ?></textarea></td>
                    </tr>
                    <tr>
                        <th><label for="crc_ficha">Ficha del alojamiento</label></th>
                        <td><textarea id="crc_ficha" class="large-text code" rows="14" name="<?php echo esc_attr($n); ?>[ficha]"><?php echo esc_textarea($o['ficha']); ?></textarea>
                            <p class="description">Todo lo que el asistente sabe. Si un dato no está aquí, responderá con el mensaje de abajo.</p></td>
                    </tr>
                    <tr>
                        <th><label for="crc_fallback">Respuesta cuando no sabe algo</label></th>
                        <td><textarea id="crc_fallback" class="large-text" rows="2" name="<?php echo esc_attr($n); ?>[fallback]"><?php echo esc_textarea($o['fallback']); ?></textarea></td>
                    </tr>
                    <tr>
                        <th><label for="crc_suggestions">Preguntas sugeridas</label></th>
                        <td><textarea id="crc_suggestions" class="large-text" rows="4" name="<?php echo esc_attr($n); ?>[suggestions]"><?php echo esc_textarea($o['suggestions']); ?></textarea>
                            <p class="description">Una por línea. Aparecen como botones en el chat.</p></td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>

            <hr>
            <h2>Probar la conexión</h2>
            <p>Consulta la lista de modelos disponibles con la URL y la clave guardadas.</p>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="crc_test">
                <?php wp_nonce_field('crc_test'); ?>
                <?php submit_button('Probar conexión', 'secondary', 'submit', false); ?>
            </form>
        </div>
        <?php
    }

    public static function test_connection(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Sin permiso');
        }
        check_admin_referer('crc_test');
        $o   = self::get();
        $res = wp_remote_get(rtrim($o['api_base'], '/') . '/models', [
            'timeout' => 20,
            'headers' => ['Authorization' => 'Bearer ' . $o['api_key']],
        ]);
        if (is_wp_error($res)) {
            $msg = ['error', 'No se pudo conectar: ' . $res->get_error_message()];
        } elseif (wp_remote_retrieve_response_code($res) !== 200) {
            $msg = ['error', 'La API respondió con el código HTTP ' . wp_remote_retrieve_response_code($res) . '. Revisa la URL y la clave.'];
        } else {
            $data = json_decode(wp_remote_retrieve_body($res), true);
            $ids  = array_slice(array_column($data['data'] ?? [], 'id'), 0, 15);
            $ok   = in_array($o['model'], $ids, true) ? ' El modelo configurado está disponible.' : ' Atención: el modelo configurado no aparece en la lista.';
            $msg  = ['success', 'Conexión correcta. Modelos: ' . implode(', ', $ids) . '.' . $ok];
        }
        set_transient('crc_test_' . get_current_user_id(), $msg, 60);
        wp_safe_redirect(admin_url('options-general.php?page=crc-settings'));
        exit;
    }

    public static function test_notice(): void
    {
        $msg = get_transient('crc_test_' . get_current_user_id());
        if (!$msg) {
            return;
        }
        delete_transient('crc_test_' . get_current_user_id());
        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($msg[0]), esc_html($msg[1]));
    }

    // ─────────────────────────────────────────
    // SHORTCODE
    // ─────────────────────────────────────────

    public static function shortcode($atts = []): string
    {
        $o    = self::get();
        $atts = shortcode_atts(['height' => '520px'], $atts, 'casa_rural_chatbot');

        wp_enqueue_style('crc-chatbot', CRC_URL . 'assets/crc-chatbot.css', [], CRC_VERSION);
        wp_enqueue_script('crc-chatbot', CRC_URL . 'assets/crc-chatbot.js', [], CRC_VERSION, true);
        // Solo datos públicos: la URL de la API y la clave se quedan en el servidor.
        wp_localize_script('crc-chatbot', 'CRC', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('crc_chat'),
            'i18n'    => [
                'error'   => 'No he podido responder ahora mismo. Inténtalo de nuevo en unos segundos.',
                'tooLong' => 'El mensaje es demasiado largo.',
            ],
        ]);

        $suggestions = array_filter(array_map('trim', explode("\n", $o['suggestions'])));

        ob_start();
        ?>
        <div class="crc-chat" style="height: <?php echo esc_attr($atts['height']); ?>">
            <div class="crc-header">
                <span class="crc-dot" aria-hidden="true"></span>
                <span class="crc-title"><?php echo esc_html($o['title']); ?></span>
            </div>
            <div class="crc-body" role="log" aria-live="polite">
                <div class="crc-msg crc-bot"><?php echo esc_html($o['welcome']); ?></div>
            </div>
            <?php if ($suggestions) : ?>
                <div class="crc-suggestions">
                    <?php foreach ($suggestions as $s) : ?>
                        <button type="button" class="crc-chip"><?php echo esc_html($s); ?></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <form class="crc-form" autocomplete="off">
                <label class="screen-reader-text" for="crc-input">Escribe tu pregunta</label>
                <input type="text" id="crc-input" class="crc-input" maxlength="500" placeholder="Escribe tu pregunta…">
                <button type="submit" class="crc-send">Enviar</button>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }

    // ─────────────────────────────────────────
    // AJAX: conversación
    // ─────────────────────────────────────────

    public static function ajax_chat(): void
    {
        check_ajax_referer('crc_chat', 'nonce');

        if (!self::rate_ok()) {
            wp_send_json_error(['message' => 'Demasiadas preguntas seguidas. Espera unos minutos.'], 429);
        }

        $message = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));
        if ($message === '' || mb_strlen($message) > 500) {
            wp_send_json_error(['message' => 'Mensaje vacío o demasiado largo.'], 400);
        }

        // Historial: solo turnos de usuario y asistente, los últimos 6, recortados.
        $history = json_decode(wp_unslash($_POST['history'] ?? '[]'), true);
        $clean   = [];
        foreach (is_array($history) ? array_slice($history, -6) : [] as $h) {
            $role = $h['role'] ?? '';
            if (in_array($role, ['user', 'assistant'], true) && is_string($h['content'] ?? null)) {
                $clean[] = ['role' => $role, 'content' => mb_substr(sanitize_textarea_field($h['content']), 0, 1000)];
            }
        }

        $reply = self::ask($message, $clean);
        if (is_wp_error($reply)) {
            error_log('[Chatbot Casa Rural] ' . $reply->get_error_message());
            wp_send_json_error(['message' => 'No he podido responder ahora mismo.'], 502);
        }
        wp_send_json_success(['reply' => $reply]);
    }

    private static function system_prompt(array $o): string
    {
        return "Eres el recepcionista virtual del alojamiento rural. Responde SIEMPRE en el idioma del cliente, en 1-3 frases, usando SOLO los datos de la FICHA.\n"
            . "Si la pregunta no se puede responder con la FICHA, responde exactamente: \"{$o['fallback']}\"\n"
            . "No inventes nunca teléfonos, precios, horarios ni nombres.\n\nFICHA\n" . $o['ficha'];
    }

    private static function ask(string $message, array $history)
    {
        $o = self::get();
        if (!$o['api_base'] || !$o['model']) {
            return new WP_Error('config', 'Falta la URL o el modelo en los ajustes.');
        }

        $messages   = [['role' => 'system', 'content' => self::system_prompt($o)]];
        $messages   = array_merge($messages, $history);
        $messages[] = ['role' => 'user', 'content' => $message];

        $res = wp_remote_post(rtrim($o['api_base'], '/') . '/chat/completions', [
            'timeout' => (int) $o['timeout'],
            'headers' => [
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $o['api_key'],
            ],
            'body' => wp_json_encode([
                'model'       => $o['model'],
                'messages'    => $messages,
                'temperature' => (float) $o['temperature'],
                'max_tokens'  => (int) $o['max_tokens'],
            ]),
        ]);

        if (is_wp_error($res)) {
            return $res;
        }
        $code = wp_remote_retrieve_response_code($res);
        if ($code !== 200) {
            return new WP_Error('http', 'HTTP ' . $code . ': ' . mb_substr(wp_remote_retrieve_body($res), 0, 300));
        }
        $data  = json_decode(wp_remote_retrieve_body($res), true);
        $reply = $data['choices'][0]['message']['content'] ?? '';
        // Por si un modelo que razona devuelve el razonamiento dentro del texto.
        $reply = trim(preg_replace('/<think>.*?<\/think>/s', '', (string) $reply));

        return $reply !== '' ? $reply : new WP_Error('empty', 'Respuesta vacía del modelo.');
    }

    /** Límite sencillo: 20 preguntas cada 10 minutos por visitante. */
    private static function rate_ok(): bool
    {
        $key   = 'crc_rate_' . md5($_SERVER['REMOTE_ADDR'] ?? 'x');
        $count = (int) get_transient($key);
        if ($count >= 20) {
            return false;
        }
        set_transient($key, $count + 1, 10 * MINUTE_IN_SECONDS);
        return true;
    }
}

Casa_Rural_Chatbot::init();
