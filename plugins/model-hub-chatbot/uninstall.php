<?php
if (!defined('ABSPATH')) exit;

// Borrar todas las opciones que guardaba el plugin
$opts = [
    'mhc_api_base',
    'mhc_api_key',
    'mhc_model',
    'mhc_max_tokens',
    'mhc_temperature',
    'mhc_default_model_label',
];

foreach ($opts as $opt) {
    delete_option($opt);
}