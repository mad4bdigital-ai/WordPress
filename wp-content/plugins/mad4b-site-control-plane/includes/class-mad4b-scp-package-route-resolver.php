<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Read-only routing before any package plan. No grant, network call or install. */
final class MAD4B_SCP_Package_Route_Resolver {
    public static function resolve( $target, $environment, $certified_providers ) {
        $target = strtolower( trim( (string) $target ) );
        $environment = strtolower( trim( (string) $environment ) );
        $self = in_array( $target, array( 'mad4b', 'mad4b-site-control-plane', 'mad4b_site_control_plane' ), true );
        $route = 'none';
        $ability = '';
        $blockers = array();
        if ( '' === $target ) {
            $blockers[] = 'target_required';
        } elseif ( $self ) {
            // Local-first Host release router: the Host is the source resolver,
            // WordPress remains a non-authorizing consumer of signed handoffs.
            // No user path, direct archive, or unsigned Git receipt is accepted.
            $route = 'control_plane_host_local_git';
            // A Host operation is not a registered WordPress Ability.
            $ability = '';
        } elseif ( is_array( $certified_providers ) && array_key_exists( $target, $certified_providers ) ) {
            $route = 'certified_provider_package';
            $ability = 'mad4b/plugin-package-plan';
        } else {
            $blockers[] = 'uncertified_provider';
        }
        if ( 'staging' !== $environment ) $blockers[] = 'staging_required';
        if ( $self ) $blockers[] = 'independent_host_signed_release_required';
        return array(
            'contract' => 'mad4b.package-route-resolution.v1',
            'target' => $target,
            'environment' => $environment,
            'route' => $route,
            'plan_ability' => $ability,
            'blockers' => $blockers,
            'eligible_to_plan' => '' !== $ability && empty( $blockers ),
            'source_provider' => $self ? 'host_pinned_local_git' : 'certified_provider_registry',
            'host_operation_id' => $self ? 'host.source.release' : '',
            'host_route_is_external' => $self,
            'remote_git_required' => false,
            'github_fallback_automatic' => false,
            'host_release_signed_required' => $self,
            'host_release_certified' => false,
            'site_write_authorized' => false,
            'route_is_authority' => false,
            'auto_apply_allowed' => false,
            'caller_supplied_package_allowed' => false,
            'mutation_performed' => false,
        );
    }
}
