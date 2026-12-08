<?php

define('ABSPATH', __DIR__);
$GLOBALS['rate_editor_test'] = [
    'admin' => false,
    'capability' => false,
    'options' => [],
    'writes' => [],
];

function add_action(...$args) {}
function add_filter(...$args) {}
function is_admin(): bool { return $GLOBALS['rate_editor_test']['admin']; }
function current_user_can(string $capability): bool {
    if ($capability !== 'manage_options') {
        throw new RuntimeException('Unexpected capability check: '.$capability);
    }
    return $GLOBALS['rate_editor_test']['capability'];
}
function get_option(string $name, $default = null) {
    return $GLOBALS['rate_editor_test']['options'][$name] ?? $default;
}
function update_option(string $name, $value, $autoload = null): bool {
    $GLOBALS['rate_editor_test']['writes'][] = [$name, $value, $autoload];
    $GLOBALS['rate_editor_test']['options'][$name] = $value;
    return true;
}

require dirname(__DIR__, 2).'/mad4b-experience/src/presentation/modules/141-mad4b-tour-rate-view-inheritance.php';

function rate_editor_expect(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$class = 'MAD4B_Tour_Rate_View_Inheritance_V1';
$option = 'jet_engine_meta_boxes';
$box = 'mad4b_tour_layout_page_options';

$GLOBALS['rate_editor_test']['options'][$option] = [
    $box => ['meta_fields' => [['name' => 'existing_field', 'default_val' => 'keep']]],
    'unrelated_box' => ['meta_fields' => [['name' => 'unrelated']]],
];

// Frontend requests and unauthorised admin requests must not persist config.
$GLOBALS['rate_editor_test']['admin'] = false;
$GLOBALS['rate_editor_test']['capability'] = true;
$class::register_tour_editor();
rate_editor_expect($GLOBALS['rate_editor_test']['writes'] === [], 'frontend invocation wrote configuration');

$GLOBALS['rate_editor_test']['admin'] = true;
$GLOBALS['rate_editor_test']['capability'] = false;
$class::register_tour_editor();
rate_editor_expect($GLOBALS['rate_editor_test']['writes'] === [], 'unauthorised admin invocation wrote configuration');

// An authorised invocation adds one exact override field and preserves other data.
$GLOBALS['rate_editor_test']['capability'] = true;
$class::register_tour_editor();
rate_editor_expect(count($GLOBALS['rate_editor_test']['writes']) === 1, 'authorised invocation did not make exactly one write');
$stored = $GLOBALS['rate_editor_test']['options'][$option];
$fields = $stored[$box]['meta_fields'];
$matches = array_values(array_filter($fields, static fn($field) => ($field['name'] ?? '') === 'mad4b_rate_view_override_v1'));
rate_editor_expect(count($matches) === 1, 'override field was not added exactly once');
rate_editor_expect($stored['unrelated_box']['meta_fields'][0]['name'] === 'unrelated', 'unrelated option data was not preserved');
rate_editor_expect($GLOBALS['rate_editor_test']['writes'][0][2] === false, 'option autoload contract changed');

// Repeated registration is idempotent and does not overwrite an authored field.
$class::register_tour_editor();
rate_editor_expect(count($GLOBALS['rate_editor_test']['writes']) === 1, 'repeat registration performed another write');

// Missing or malformed native schema is a safe no-op.
$GLOBALS['rate_editor_test']['options'][$option] = [];
$class::register_tour_editor();
rate_editor_expect(count($GLOBALS['rate_editor_test']['writes']) === 1, 'missing schema caused a write');
$GLOBALS['rate_editor_test']['options'][$option] = [$box => ['meta_fields' => 'malformed']];
$class::register_tour_editor();
rate_editor_expect(count($GLOBALS['rate_editor_test']['writes']) === 1, 'malformed schema caused a write');

echo "tour rate editor registration capability/configuration contract PASS\n";
