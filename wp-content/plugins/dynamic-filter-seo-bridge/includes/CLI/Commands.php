<?php
namespace DynamicFilterSEOBridge\CLI;

use DynamicFilterSEOBridge\Config\ProfileRegistry;
use DynamicFilterSEOBridge\SEO\PublicationRegistry;
use DynamicFilterSEOBridge\Diagnostics\BuildIdentity;
use DynamicFilterSEOBridge\Diagnostics\InventoryReconciler;
use DynamicFilterSEOBridge\Diagnostics\RuntimeInventory;

final class Commands {
	const MAX_PREVIOUS_BYTES = 2097152;
	private $inventory;
	private $reconciler;
	private $profiles;
	private $publication;

	public function __construct( RuntimeInventory $inventory, InventoryReconciler $reconciler, ProfileRegistry $profiles, ?PublicationRegistry $publication=null ) {
		$this->inventory = $inventory;
		$this->reconciler = $reconciler;
		$this->profiles = $profiles;
		$this->publication=$publication;
	}

	public function register(): void {
		if($this->publication){
            \WP_CLI::add_command('dfsb publication-browser-plan',array($this,'browserPlanCommand'));
            \WP_CLI::add_command('dfsb publication-browser-result',array($this,'browserResultCommand'));
        }
        \WP_CLI::add_command( 'dfsb inventory', array( $this, 'inventoryCommand' ) );
		\WP_CLI::add_command( 'etg-dfsb inventory', array( $this, 'inventoryCommand' ) );
		\WP_CLI::add_command( 'dfsb reconcile', array( $this, 'reconcileCommand' ) );
		\WP_CLI::add_command( 'etg-dfsb reconcile', array( $this, 'reconcileCommand' ) );
		\WP_CLI::add_command( 'dfsb build-identity', array( $this, 'buildIdentityCommand' ) );
		\WP_CLI::add_command( 'etg-dfsb build-identity', array( $this, 'buildIdentityCommand' ) );
	}

	/**
	 * Export the bounded non-authorizing runtime inventory to stdout.
	 */
	public function inventoryCommand( array $args, array $assocArgs ): void {
		unset( $args, $assocArgs );
		\WP_CLI::line( $this->encode( $this->inventory->collect() ) );
	}

	/**
	 * Report the deterministic, read-only source identity embedded in an installable package.
	 */
	public function buildIdentityCommand( array $args, array $assocArgs ): void {
		unset( $args, $assocArgs );
		\WP_CLI::line( $this->encode( BuildIdentity::collect() ) );
	}

	/**
	 * Reconcile current runtime inventory with configured profiles.
	 *
	 * ## OPTIONS
	 *
	 * [--previous=<file>]
	 * : Optional prior runtime inventory JSON. Limited to 2 MiB and used only for structural drift comparison.
	 */
	public function reconcileCommand( array $args, array $assocArgs ): void {
		unset( $args );
		$previous = array();
		if ( ! empty( $assocArgs['previous'] ) ) {
			$previous = $this->readPrevious( (string) $assocArgs['previous'] );
		}
		$current = $this->inventory->collect();
		$result = $this->reconciler->analyze( $current, $this->profiles->all(), $previous );
		\WP_CLI::line( $this->encode( $result ) );
		if ( 'blocked_drift' === (string) ( $result['state'] ?? '' ) ) {
			\WP_CLI::warning( 'Inventory reconciliation found blocking drift. No profile mutation was performed.' );
		}
	}

    /**
     * Claim the next browser diagnostic candidate.
     *
     * ## OPTIONS
     * [<profile>]
     * : Configured automatic publication profile; omit for automatic rotation.
     */
    public function browserPlanCommand(array $args,array $assocArgs):void{
        \WP_CLI::line($this->encode($this->publication->browserPlan((string)($args[0]??''))));
    }
    /**
     * Import the local browser operator's two viewport reports.
     *
     * ## OPTIONS
     * --file=<file>
     * : Local JSON report bound to the issued plan.
     */
    public function browserResultCommand(array $args,array $assocArgs):void{
        $result=$this->publication->browserResult($this->readPrevious((string)($assocArgs['file']??'')));
        \WP_CLI::line($this->encode($result));
        if(($result['state']??'')!=='stored')\WP_CLI::error('Browser evidence not stored.');
    }

	private function readPrevious( string $path ): array {
		$path = trim( $path );
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			\WP_CLI::error( 'Previous inventory file is not readable.' );
		}
		$size = filesize( $path );
		if ( false === $size || $size > self::MAX_PREVIOUS_BYTES ) {
			\WP_CLI::error( 'Previous inventory file exceeds the 2 MiB safety limit.' );
		}
		$raw = file_get_contents( $path );
		if ( ! is_string( $raw ) ) { \WP_CLI::error( 'Previous inventory file could not be read.' ); }
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) { \WP_CLI::error( 'Previous inventory file is not valid JSON.' ); }
		return $decoded;
	}

	private function encode( array $payload ): string {
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $json ) ? $json : '{}';
	}
}
