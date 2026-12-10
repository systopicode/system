<?php

declare(strict_types=1);

namespace Systopic\System\Http;

/**
 * Steers or watches the addresses made by Sources while it is pushed. Each
 * method gets the address made so far and returns the one to use - the
 * same, to only watch.
 */
interface SourceContext
{
	/** A file below public/ (`var/original/…`, no query). */
	public function file(string $path, string $address): string;

	/** The start of a family of files the client completes itself. */
	public function prefix(string $path, string $address): string;

	/** A link to the page of node `$node`. */
	public function page(int $node, string $address): string;
}
