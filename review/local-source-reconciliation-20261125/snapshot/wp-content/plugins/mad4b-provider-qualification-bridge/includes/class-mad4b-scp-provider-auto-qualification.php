<?php
defined('ABSPATH') || exit;

/**
 * Generic demand-driven qualification of each exact native provider ability.
 * This is a native-owner execution handoff policy, not an alternative writer,
 * queue, approval authority, provider receipt, or synthetic certification.
 */
final class MAD4B_SCP_Provider_Auto_Qualification {
    const CONTRACT = 'mad4b.provider-auto-qualification.v1';
    const LIMIT = 96;


    /**
     * Demand-time content observation of the canonical active plugin identity.
     * This is diagnostic evidence only; not part of native write eligibility.
     */

    /**
     * Compare observed bytes against the original exact-version contract only.
     * Critical-file coverage is not automatically complete package coverage.
     */
    private static function compare_original_manifest(string $provider, array $obs, array $files): array {
        $out = array(
            'state'=>'ORIGINAL_EXACT_VERSION_REFERENCE_MISSING',
            'reference_version'=>(string)($obs['installed_version'] ?? ''),
            'archive_sha256'=>'', 'manifest_sha256'=>'',
            'manifest_file_count'=>0, 'matched_count'=>0,
            'missing_count'=>0, 'mismatched_count'=>0,
            'uncovered_count'=>count($files), 'full_tree_match'=>false,
            'source_git_commit_verified'=>false,
            'authorizing'=>false,
        );
        if (!class_exists('MAD4B_SCP_Provider_Contracts')
            || !method_exists('MAD4B_SCP_Provider_Contracts','get_for_version')
            || $provider === '' || $out['reference_version'] === '') return $out;
        $contract = MAD4B_SCP_Provider_Contracts::get_for_version($provider,$out['reference_version']);
        if (!is_array($contract) || ($contract['version'] ?? '') !== $out['reference_version']
            || ($contract['plugin_file'] ?? '') !== ($obs['plugin_file'] ?? '')
            || !empty($contract['components'])) return $out;
        $manifest = $contract['critical_files'] ?? null;
        if (!is_array($manifest) || !$manifest) {
            $out['state']='ORIGINAL_MANIFEST_MISSING';
            return $out;
        }
        $normalized=array();
        foreach ($manifest as $name=>$sha) {
            if (!is_string($name) || !preg_match('#^[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*$#D',$name)
                || preg_match('#(?:^|/)[.]{1,2}(?:/|$)#',$name)
                || !is_string($sha) || !preg_match('/^[a-fA-F0-9]{64}$/D',$sha)) {
                $out['state']='ORIGINAL_MANIFEST_INVALID'; return $out;
            }
            $normalized[$name]=strtolower($sha);
        }
        ksort($normalized,SORT_STRING);
        $out['manifest_file_count']=count($normalized);
        $out['manifest_sha256']=hash('sha256',json_encode((object)$normalized,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        $archive=(string)($contract['archive_sha256'] ?? '');
        if (preg_match('/^[a-fA-F0-9]{64}$/D',$archive)) $out['archive_sha256']=strtolower($archive);
        foreach ($normalized as $name=>$sha) {
            if (!isset($files[$name])) ++$out['missing_count'];
            elseif (!hash_equals($sha,$files[$name])) ++$out['mismatched_count'];
            else ++$out['matched_count'];
        }
        $out['uncovered_count']=count(array_diff_key($files,$normalized));
        if ($out['missing_count'] || $out['mismatched_count']) {
            $out['state']='ORIGINAL_MANIFEST_CONTENT_DRIFT';
        } elseif ($out['uncovered_count']) {
            $out['state']='ORIGINAL_CRITICAL_FILES_MATCH_PARTIAL_COVERAGE';
        } else {
            $out['state']='ORIGINAL_MANIFEST_FULL_TREE_MATCH';
            $out['full_tree_match']=true;
        }
        return $out;
    }

    private static function release_tree_observation(string $provider, array $artifact): array {
        $out = array(
            'contract'=>'mad4b.provider-release-tree-observation.v1',
            'state'=>'ACTIVE_PLUGIN_TREE_UNAVAILABLE',
            'tree_sha256'=>'', 'file_count'=>0,
            'source_tree_comparison'=>'NOT_ESTABLISHED',
            'repository_contract_reported_current'=>!empty($artifact['exact_repository_certified']),
            'observation_only'=>true, 'release_certified'=>false, 'installation_authorized'=>false,
        );
        $obs = (array)($artifact['installed_artifact_observation'] ?? array());
        $file = (string)($obs['plugin_file'] ?? '');
        $sha = (string)($obs['main_file_sha256'] ?? '');
        if (($obs['contract'] ?? '') !== 'mad4b.provider-installed-artifact.v1'
            || ($obs['bound'] ?? false) !== true || ($obs['state'] ?? '') !== 'exact_active_plugin_observed'
            || !defined('WP_PLUGIN_DIR') || !preg_match('#^[A-Za-z0-9_-]+/[A-Za-z0-9_.-]+[.]php$#D', $file)
            || !preg_match('/^[a-f0-9]{64}$/D', $sha)) return $out;
        $base = realpath(WP_PLUGIN_DIR);
        if ($base === false) return $out;
        $dir = $base . DIRECTORY_SEPARATOR . dirname($file);
        $main = $base . DIRECTORY_SEPARATOR . $file;
        if (is_link($dir) || realpath($dir) !== $dir || is_link($main)
            || !is_file($main) || hash_file('sha256', $main) !== $sha) return $out;
        try {
            $scan = static function() use ($dir) {
                $items = array(); $bytes = 0; $entries = 0;
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::SELF_FIRST
                );
                foreach ($iterator as $item) {
                    if (++$entries > 768 || $item->isLink()) throw new RuntimeException('tree_boundary');
                    if ($item->isDir()) continue;
                    if (!$item->isFile() || !$item->isReadable()) throw new RuntimeException('file_unavailable');
                    $path = $item->getPathname();
                    clearstatcache(true, $path);
                    $before = stat($path);
                    if (!$before || $before['size'] > 16*1024*1024
                        || ($bytes += $before['size']) > 64*1024*1024) throw new RuntimeException('tree_limit');
                    $hash = hash_file('sha256', $path);
                    clearstatcache(true, $path);
                    $after = stat($path);
                    if (!$after || !is_string($hash) || $before['ino'] !== $after['ino']
                        || $before['size'] !== $after['size'] || $before['mtime'] !== $after['mtime'])
                        throw new RuntimeException('tree_changed');
                    $items[substr($path, strlen($dir)+1)] = $hash;
                }
                ksort($items, SORT_STRING);
                return $items;
            };
            $files = $scan();
            if (!$files || $files !== $scan() || ($files[basename($file)] ?? '') !== $sha)
                throw new RuntimeException('tree_changed');
            $encoded = json_encode((object)$files, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $out['state'] = 'ACTIVE_PLUGIN_TREE_OBSERVED';
            $out['tree_sha256'] = hash('sha256', $encoded);
            $out['file_count'] = count($files);
            $out['original_manifest_comparison'] = self::compare_original_manifest($provider,$obs,$files);
            $out['source_tree_comparison'] = $out['original_manifest_comparison']['state'];
        } catch (Throwable $e) {
            $out['state'] = 'ACTIVE_PLUGIN_TREE_UNAVAILABLE_OR_CHANGED';
        }
        return $out;
    }

    public static function plan(array $assessment, $required_ability = '', array $runtime = array()) {
        $provider = (string)($assessment['provider_id'] ?? $assessment['provider'] ?? '');
        $artifact = (array)($assessment['artifact'] ?? array());
        $capabilities = (array)($assessment['capabilities'] ?? array());
        $required_ability = trim((string)$required_ability);
        $out = array();
        $counts = array();
        foreach ($capabilities as $capability_id => $capability) {
            if (count($out) >= self::LIMIT) break;
            if (!is_array($capability)) continue;
            $abilities = array_values(array_filter((array)($capability['mounted_abilities'] ?? array()), 'is_string'));
            if ($required_ability !== '' && !in_array($required_ability, $abilities, true)) continue;
            $risk = (string)($capability['risk'] ?? 'unknown');
            $bound = !empty($capability['artifact_authority_bound']);
            $structural = !empty($capability['structural_compatible']);
            $available = !empty($assessment['available']);
            $reversible = !empty($capability['reversible']);
            $native_write_eligible = !empty($capability['write_eligible']);
            $behavioral = (array)($capability['behavioral_evidence'] ?? array());
            $verified = !empty($behavioral['behavioral_verified']);
            $rollback_verified = !empty($behavioral['rollback_verified']);
            $is_write = $risk !== 'read';
            $state = 'WAITING_DEPENDENCY';
            $next = 'native_provider_discovery';
            $reason = 'provider_not_available';
            if (empty($abilities)) {
                $state = 'SKIPPED_NOT_APPLICABLE';
                $next = 'none';
                $reason = 'ability_not_exposed_by_original_adapter';
            } elseif (!$available) {
                $next = 'native_provider_runtime_reconcile';
            } elseif (!$structural) {
                $state = 'NEEDS_RECONCILIATION';
                $next = 'native_structural_compatibility_reconcile';
                $reason = 'structural_contract_failed';
            } elseif (!$bound && $is_write) {
                $state = 'RECOVERING';
                $next = 'auto_resolve_exact_active_provider_artifact';
                $reason = 'provider_artifact_identity_unresolved';
            } elseif (!$is_write) {
                $state = 'READY';
                $next = 'native_read_execution_and_readback';
                $reason = 'read_compatible_not_execution_receipt';
            } elseif ($native_write_eligible) {
                // The native provider certificate is read, not created here.
                $state = 'READY';
                $next = 'native_mutation_preflight_with_original_grants';
                $reason = 'native_provider_write_certified';
            } elseif ($risk === 'high_risk_write') {
                $state = 'WAITING_PREFLIGHT';
                $next = 'native_canary_and_activation_lifecycle';
                $reason = 'high_risk_native_canary_required';
            } elseif (!$reversible) {
                $state = 'WAITING_PREFLIGHT';
                $next = 'native_provider_nonreversible_review';
                $reason = 'no_declared_reversible_probe';
            } elseif (!$verified || !$rollback_verified) {
                $provenance = (string)($runtime['build_provenance_state'] ?? 'unknown');
                if ($provenance !== 'exact_current') {
                    $state = 'RECOVERING';
                    $next = 'auto_reconcile_native_build_provenance';
                    $reason = 'build_provenance_not_exact';
                } else {
                    $state = 'WAITING_PREFLIGHT';
                    $next = 'native_provider_behavioral_recertify_with_exact_approval';
                    $reason = 'native_reversible_probe_pending';
                }
            } else {
                // Behavioral receipt exists but activation/revalidation is still
                // owned by the canonical compatibility certification.
                $state = 'WAITING_PREFLIGHT';
                $next = 'native_receipt_activation_and_reassessment';
                $reason = 'native_write_activation_pending';
            }
            $out[] = array(
                'provider_id' => $provider,
                'capability_id' => (string)$capability_id,
                'native_abilities' => $abilities,
                'risk' => $risk,
                'state' => $state, 'reason' => $reason,
                'next_native_action' => $next,
                'artifact_fingerprint' => (string)($artifact['runtime_artifact_fingerprint'] ?? ''),
                'capability_contract_digest' => (string)($capability['capability_contract_digest'] ?? ''),
                'structural_compatible' => $structural,
                'artifact_identity_bound' => $bound,
                'reversible' => $reversible,
                'behavioral_verified' => $verified,
                'rollback_verified' => $rollback_verified,
                'native_write_eligible' => $native_write_eligible,
                'required_for_task' => $required_ability !== '',
                'native_executor' => $next,
                'no_automatic_mutation_without_existing_authority' => true,
                'dispatch_performed' => false,
                'blind_retry_allowed' => false,
                'mutation_performed' => false,
            );
            $counts[$state] = ($counts[$state] ?? 0) + 1;
        }
        return array(
            'contract' => self::CONTRACT,
            'release_tree_observation' => self::release_tree_observation($provider,$artifact),
            'provider_id' => $provider,
            'required_ability' => $required_ability,
            'matched_count' => count($out),
            'states' => $counts,
            'capabilities' => $out,
            'automatic_discovery' => true,
            'automatic_qualification_planning' => true,
            'automatic_native_dependency_reconciliation' => true,
            'native_handoff_when_authorized' => true,
            'automatic_new_grants' => false,
            'automatic_synthetic_certification' => false,
            'automatic_unapproved_write_probe' => false,
            'runtime_authorized_by_this_plan' => false,
            'mutation_performed' => false,
            'read_only' => true,
        );
    }
}
