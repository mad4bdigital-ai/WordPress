<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Pure, observational comparison of sanitized native runtime samples. */
final class MAD4B_SCP_Runtime_Performance_Analysis {
    const CONTRACT = 'mad4b.runtime-performance-analysis.v1';

    private static function median( array $values ) {
        sort( $values, SORT_NUMERIC );
        $n = count( $values );
        if ( ! $n ) return null;
        $i = (int) floor( $n / 2 );
        return $n % 2 ? (float) $values[$i] : $values[$i - 1] / 2 + $values[$i] / 2;
    }

    private static function metrics( array $row ) {
        $out = array();
        foreach ( array( 'php_elapsed_ms', 'pre_plugin_ms', 'module_load_ms', 'hook_registration_ms',
            'rest_authentication_ms', 'rest_dispatch_ms' ) as $key ) {
            if ( isset( $row[$key] ) ) $out['request.' . $key] = $row[$key];
        }
        foreach ( $row['phases_ms'] ?? array() as $key => $value ) $out['phase.' . $key] = $value;
        foreach ( array( 'callback_spans', 'observed_db', 'observed_http' ) as $group ) {
            foreach ( $row[$group] ?? array() as $key => $value ) {
                if ( isset( $value['ms'] ) ) $out[$group . '.' . $key] = $value['ms'];
            }
        }
        return $out;
    }

    private static function comparable( array $a, array $b ) {
        // Old rows lacking method/build identity are visible but cannot form a baseline.
        foreach ( array( 'family', 'version', 'build_sha256', 'method', 'http_status' ) as $key ) {
            if ( ! isset( $a[$key], $b[$key] ) || '' === $a[$key] || $a[$key] !== $b[$key] ) return false;
        }
        return true;
    }

    /** Inputs are projected by the native capture class, not arbitrary request data. */
    public static function analyze( array $samples ) {
        $out = array();
        foreach ( MAD4B_SCP_Runtime_Phase_Diagnostics::FAMILIES as $family ) {
            $rows = array();
            foreach ( $samples[$family] ?? array() as $row ) {
                $row = MAD4B_SCP_Runtime_Phase_Diagnostics::project( $row );
                if ( $row && $family === $row['family'] ) $rows[] = $row;
            }
            usort( $rows, static function( $a, $b ) { return $a['at'] <=> $b['at']; } );
            $latest = array_pop( $rows );
            if ( ! $latest ) { $out[$family] = array( 'state' => 'NO_SAMPLES' ); continue; }
            $prior = array_values( array_filter( $rows, static function( $row ) use ( $latest ) {
                return $row['at'] < $latest['at'] && self::comparable( $row, $latest );
            } ) );
            $summary = array( 'state' => 'INSUFFICIENT_COMPARABLE_HISTORY', 'latest_at' => $latest['at'],
                'version' => $latest['version'], 'method' => $latest['method'], 'http_status' => $latest['http_status'],
                'baseline_count' => count( $prior ), 'metrics' => array(), 'ranked_increases' => array() );
            if ( count( $prior ) < 3 ) { $out[$family] = $summary; continue; }
            $history = array();
            foreach ( $prior as $row ) {
                foreach ( self::metrics( $row ) as $key => $value ) $history[$key][] = $value;
            }
            foreach ( self::metrics( $latest ) as $key => $value ) {
                $values = $history[$key] ?? array();
                if ( count( $values ) < 3 ) continue;
                $median = self::median( $values );
                $mad = self::median( array_map( static function( $x ) use ( $median ) { return abs( $x - $median ); }, $values ) );
                // No absolute latency threshold: report observed distribution and
                // a robust descriptive envelope, at least as wide as prior max.
                $upper = max( max( $values ), $median + 3 * $mad );
                $delta = $value - $median;
                $summary['metrics'][$key] = array(
                    'sample_count' => count( $values ), 'latest_ms' => $value,
                    'median_ms' => round( $median, 2 ), 'mad_ms' => round( $mad, 2 ),
                    'upper_observed_envelope_ms' => round( $upper, 2 ), 'delta_ms' => round( $delta, 2 ),
                    'above_envelope' => $value > $upper,
                );
                if ( $value > $upper && 'request.php_elapsed_ms' !== $key )
                    $summary['ranked_increases'][] = array( 'metric' => $key, 'delta_ms' => round( $delta, 2 ) );
            }
            usort( $summary['ranked_increases'], static function( $a, $b ) {
                return $b['delta_ms'] <=> $a['delta_ms'] ?: strcmp( $a['metric'], $b['metric'] );
            } );
            $total = $summary['metrics']['request.php_elapsed_ms'] ?? null;
            $summary['state'] = ! $total ? 'INSUFFICIENT_TOTAL_HISTORY' :
                ( $total['above_envelope'] ? 'ABOVE_HISTORICAL_ENVELOPE' : 'WITHIN_HISTORICAL_ENVELOPE' );
            $out[$family] = $summary;
        }
        return array( 'contract' => self::CONTRACT, 'families' => $out,
            'absolute_latency_threshold' => false, 'minimum_comparable_samples' => 3,
            'method_build_status_matched' => true, 'workload_equivalence_verified' => false,
            'nested_metrics_can_overlap' => true, 'ranked_increases_are_not_causal_proof' => true,
            'root_cause_proven' => false, 'automatic_repair' => false, 'read_only' => true );
    }
}
