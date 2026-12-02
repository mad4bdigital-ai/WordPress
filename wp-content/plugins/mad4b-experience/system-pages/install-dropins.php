<?php
/**
 * Optional CLI installer for WordPress emergency drop-ins.
 * Usage: php install-dropins.php --wp-content=/absolute/path/wp-content [--apply]
 * Dry-run by default. Never replaces an existing destination file.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
$options = getopt('', ['wp-content:', 'apply']);
$target = isset($options['wp-content']) && is_string($options['wp-content'])
    ? realpath($options['wp-content']) : false;
if ($target === false || !is_dir($target)) {
    fwrite(STDERR, "Provide an existing --wp-content directory.\n");
    exit(2);
}
$sourceRoot = __DIR__ . '/dropins';
$apply = array_key_exists('apply', $options);
$pending = [];
$renderer = $target . '/plugins/mad4b-experience/system-pages/render.php';
if ($apply && (!is_file($renderer) || !is_readable($renderer))) {
    fwrite(STDERR, "REFUSED: target site does not have the MAD4B Experience emergency renderer.\\n");
    exit(6);
}
foreach (['maintenance.php', 'db-error.php', 'php-error.php'] as $name) {
    $source = $sourceRoot . '/' . $name;
    $destination = $target . DIRECTORY_SEPARATOR . $name;
    if (!is_file($source) || !is_readable($source)) {
        fwrite(STDERR, "Missing template: $name\n");
        exit(3);
    }
    if (file_exists($destination) || is_link($destination)) {
        echo "PRESERVE $destination (existing file)\n";
        continue;
    }
    $pending[] = [$source, $destination];
    echo ($apply ? 'INSTALL ' : 'DRY-RUN ') . $destination . "\n";
}
if (!$apply) {
    echo "No files written. Add --apply to install missing files only.\n";
    exit;
}
foreach ($pending as [$source, $destination]) {
    // Exclusive create prevents overwriting a file created concurrently.
    $input = fopen($source, 'rb');
    $output = @fopen($destination, 'xb');
    if (!$input || !$output) {
        if ($input) fclose($input);
        fwrite(STDERR, "Unable to create $destination safely\n");
        exit(4);
    }
    $copied = stream_copy_to_stream($input, $output);
    fclose($input);
    fclose($output);
    if ($copied !== filesize($source)) {
        @unlink($destination);
        fwrite(STDERR, "Incomplete copy: $destination\n");
        exit(5);
    }
}
echo "Install completed; existing drop-ins preserved.\n";
