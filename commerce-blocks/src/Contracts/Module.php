<?php

namespace CommerceBlocks\Contracts;

interface Module {
	public function id(): string;
	public function boot(): void;
}
