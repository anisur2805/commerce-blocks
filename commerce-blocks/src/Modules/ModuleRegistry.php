<?php

namespace CommerceBlocks\Modules;

use CommerceBlocks\Contracts\Module;

class ModuleRegistry {
	private static ?self $instance = null;

	/** @var array<string, Module> */
	private array $modules = array();

	private function __construct() {}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function register( Module $module ): void {
		$this->modules[ $module->id() ] = $module;
	}

	public function boot_all(): void {
		foreach ( $this->modules as $module ) {
			$module->boot();
		}
	}

	/** @return bool */
	public function is_enabled( string $id ): bool {
		return isset( $this->modules[ $id ] );
	}

	/** @return array<string, Module> */
	public function get_all(): array {
		return $this->modules;
	}
}
