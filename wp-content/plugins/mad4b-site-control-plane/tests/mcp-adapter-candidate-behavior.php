<?php
/**
 * Candidate-only behavioral probes of exact upstream PHP source.
 * WordPress dependencies are local fixtures, never a site or authorization.
 */
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
function __($text, $domain = '') { return $text; }
class WP_Error {}
function is_wp_error($value) { return $value instanceof WP_Error; }

class WP_Ability {
    public array $calls = [];
    public function get_input_schema() { return ['type' => 'object', 'default' => ['value' => 'default']]; }
    public function normalize_input($input) {
        $this->calls[] = 'normalize';
        return $input ?? ['value' => 'default'];
    }
    public function validate_input($input) {
        $this->calls[] = 'validate';
        return is_array($input) && isset($input['value']) ? true : new WP_Error();
    }
    public function check_permissions($input) {
        $this->calls[] = 'permission';
        return $input['value'] === 'default';
    }
}
class PreparedAbilityFixture extends WP_Ability {
    public function prepare_input($input) {
        $this->calls[] = 'prepare';
        $normalized = $this->normalize_input($input);
        $valid = $this->validate_input($normalized);
        return is_wp_error($valid) ? $valid : $normalized;
    }
}
function require_case($condition, string $name): void {
    if (!$condition) { throw new RuntimeException($name); }
    echo "PASS $name\n";
}
if ($argc !== 3) { throw new RuntimeException('Expected exact extracted source and capability JSON'); }
$root = $argv[1];
$cap = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR);
if (($cap['legacy_missing_protocol_header_accepted'] ?? false) === true) {
    foreach ([
        'vendor/wordpress/php-mcp-schema/src/Schemas.php',
        'includes/Core/McpVersionNegotiator.php',
        'includes/Transport/Infrastructure/McpWireOrchestrator.php',
        'includes/Infrastructure/ErrorHandling/McpErrorFactory.php',
        'includes/Transport/Infrastructure/HttpRequestHandler.php',
    ] as $file) { require $root . '/' . $file; }
    $class = new ReflectionClass(\WP\MCP\Transport\Infrastructure\HttpRequestHandler::class);
    $handler = $class->newInstanceWithoutConstructor();
    $method = $class->getMethod('validate_session_protocol_version');
    if (PHP_VERSION_ID < 80100) { $method->setAccessible(true); }
    foreach (['2024-11-05', '2025-06-18', '2025-11-25'] as $revision) {
        $params = ['protocolVersion' => $revision];
        require_case($method->invoke($handler, null, $params, 1) === null, "missing header $revision");
        require_case($method->invoke($handler, $revision, $params, 1) === null, "matching header $revision");
        $error = $method->invoke($handler, '2026-07-28', $params, 1);
        require_case(is_array($error) && isset($error['error']), "mismatching header $revision rejected");
    }
}
if (($cap['ability_input_prepared_before_permission'] ?? false) === true) {
    require $root . '/includes/Domain/Utils/AbilityArgumentNormalizer.php';
    require $root . '/includes/Domain/Utils/AbilityPermissionChecker.php';
    foreach ([WP_Ability::class, PreparedAbilityFixture::class] as $fixture) {
        $expected = $fixture === WP_Ability::class ? [] : ['prepare'];
        $ability = new $fixture();
        $result = \WP\MCP\Domain\Utils\AbilityPermissionChecker::check($ability, []);
        require_case($result === true && $ability->calls === array_merge($expected, ['normalize', 'validate', 'permission']), "$fixture default prepared before permission");
        $ability = new $fixture();
        $result = \WP\MCP\Domain\Utils\AbilityPermissionChecker::check($ability, ['invalid' => true]);
        require_case(is_wp_error($result) && $ability->calls === array_merge($expected, ['normalize', 'validate']), "$fixture invalid input never reaches permission");
        $ability = new $fixture();
        $result = \WP\MCP\Domain\Utils\AbilityPermissionChecker::check($ability, ['value' => 'denied']);
        require_case($result === false && $ability->calls === array_merge($expected, ['normalize', 'validate', 'permission']), "$fixture explicit denial preserved");
    }
}
echo "candidate-only behavioral evidence; no promotion authorized\n";
