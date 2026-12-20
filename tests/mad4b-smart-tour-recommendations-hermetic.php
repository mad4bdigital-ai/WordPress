<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/../');
require_once __DIR__ . '/../wp-content/plugins/mad4b-experience/includes/class-mad4b-smart-tour-recommendations-v1.php';

function assert_same($expected, $actual, string $msg): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$msg}\nExpected: " . json_encode($expected) . "\nActual:   " . json_encode($actual) . "\n");
        exit(1);
    }
}

$current_terms = [
    'destinations'     => ['egypt', 'dubai', 'luxor'],
    'tour-types'       => ['combined-tours'],
    'tour-styles'      => ['cultural-tours', 'city-tours'],
    'duration-options' => ['12-days'],
    'good-for'         => ['couples'],
];

$candidates = [
    // Current tour (must be excluded)
    ['id' => 100, 'status' => 'publish', 'price' => 1000.0, 'terms' => $current_terms],
    // Draft tour (must be excluded)
    ['id' => 101, 'status' => 'draft',   'price' => 1000.0, 'terms' => $current_terms],
    // High taxonomy overlap + close price
    ['id' => 200, 'status' => 'publish', 'price' => 1050.0, 'terms' => ['destinations' => ['egypt', 'dubai'], 'tour-types' => ['combined-tours']]],
    // Same taxonomy overlap but very far price
    ['id' => 201, 'status' => 'publish', 'price' => 3500.0, 'terms' => ['destinations' => ['egypt', 'dubai'], 'tour-types' => ['combined-tours']]],
    // Unrelated tour, manually pinned (must appear FIRST)
    ['id' => 300, 'status' => 'publish', 'price' => 500.0,  'terms' => ['destinations' => ['spain']]],
    // Missing price but decent taxonomy match
    ['id' => 202, 'status' => 'publish', 'price' => null,   'terms' => ['destinations' => ['luxor']]],
    // Duplicate of 200 (must be deduped)
    ['id' => 200, 'status' => 'publish', 'price' => 1050.0, 'terms' => ['destinations' => ['egypt', 'dubai']]],
];

$ranked = Mad4b_Smart_Tour_Recommendations_V1::rank_candidates(
    100,
    [300, 100, 300],
    $current_terms,
    1000.0,
    $candidates,
    4
);

assert_same(4, count($ranked), 'Limit must return 4 items');
assert_same(300, $ranked[0]['id'], 'Manually pinned tour must rank first');
assert_same(true, $ranked[0]['manual'], 'First item must be marked manual');
assert_same(200, $ranked[1]['id'], 'Close-priced matching tour must beat far-priced tour');
assert_same(201, $ranked[2]['id'], 'Far-priced matching tour must rank above single-term match');
assert_same(202, $ranked[3]['id'], 'Missing-price tour must still rank cleanly without errors');

echo "PASS: mad4b-smart-tour-recommendations-hermetic (6/6 assertions passed)\n";
