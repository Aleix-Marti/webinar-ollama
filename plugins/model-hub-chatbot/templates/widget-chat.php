<?php
/**
 * Plantilla del widget chatbot.
 * Variables disponibles: $width, $height, $title
 */
?>
<div class="mhc-widget" style="width:<?php echo esc_attr($width); ?>; height:<?php echo esc_attr($height); ?>">

    <!-- Cabecera -->
    <div class="mhc-header">
        <span class="mhc-avatar">🤖</span>
        <span class="mhc-title"><?php echo esc_html($title); ?></span>
        <button class="mhc-minimize" aria-label="Minimizar">−</button>
    </div>

    <!-- Cuerpo / mensajes -->
    <div class="mhc-body" id="mhc-body-<?php echo esc_attr(wp_rand()); ?>">
        <div class="mhc-msg mhc-bot">
            <p><?php _e('¡Hola! ¿En qué puedo ayudarte?', 'model-hub-chatbot'); ?></p>
        </div>
    </div>

    <!-- Zona de entrada -->
    <form class="mhc-footer" id="mhc-form" autocomplete="off">
        <textarea class="mhc-input" rows="1"
                  placeholder="<?php esc_attr_e('Escribe tu mensaje…', 'model-hub-chatbot'); ?>"></textarea>
        <button type="submit" class="mhc-send" aria-label="Enviar">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 2L11 13"/>
                <path d="M22 2l-7 20-4-9-9-4z"/>
            </svg>
        </button>
    </form>
</div>