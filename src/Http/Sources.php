<?php

declare(strict_types=1);

namespace Systopic\System\Http;

/**
 * The one place where the address of a file below public/ and the link to
 * a page are made - so that a context can steer them and see them.
 *
 *   Sources::url('var/original/001/00023/film.mp4')    <root>var/original/…
 *   Sources::href('var/avatars/7.png')                  <siteUrl>var/avatars/…
 *   Sources::prefix('var/formats/001/00023/bild--')     a family of files the
 *                                                       client completes itself
 *   Sources::page(42, '/insel_01/')                     a link to page node 42
 *   Sources::address('/…/public/assets/sys/x.css?t=1')  an address made elsewhere
 *                                                       (Assets::href)
 *
 * Without a context the address is the usual one. A context (SourceContext)
 * is pushed for a stretch of work and may change the address - a CDN host,
 * the folder of a signage version - or only write down what was used: the
 * signage builder records the files and pages each page needs while it
 * renders (systopic/signage, plan §12). The innermost context goes first.
 *
 * `$path` is relative to public/, without a query; a caller that versions
 * its file (`?v=<mtime>`) appends that to the address it gets back.
 */
final class Sources
{
	/** @var list<SourceContext> */
	private static array $contexts = [];

	/** The address of a file below public/, from the root of the site (`/projects/x/public/var/…`). */
	public static function url(string $path): string
	{
		$path = self::clean($path);
		return self::file($path, (string) \http::$root . $path);
	}

	/** The same, absolute - for everything that leaves the house (mail, feeds, share images). */
	public static function href(string $path): string
	{
		$path = self::clean($path);
		return self::file($path, (string) \http::$siteUrl . $path);
	}

	/**
	 * An address made elsewhere (Assets: `/…/public/assets/sys/x.css`, maybe
	 * with a query) - steered like url() when it lies below the root of the
	 * site, unchanged when not (another host, the originals outside public/).
	 */
	public static function address(string $address): string
	{
		$root = (string) \http::$root;
		if (self::$contexts === [] || $root === '' || !str_starts_with($address, $root)) {
			return $address;
		}
		[$encoded, $query] = array_pad(explode('?', substr($address, strlen($root)), 2), 2, null);
		return self::file(rawurldecode($encoded), $root . $encoded) . ($query === null ? '' : '?' . $query);
	}

	/**
	 * The start of the addresses of a family of files the client completes
	 * itself (the sizes of a picture: `<stem>--` + `2mp16by9.webp`).
	 */
	public static function prefix(string $path): string
	{
		$path = self::clean($path);
		$address = (string) \http::$root . $path;
		foreach (array_reverse(self::$contexts) as $context) {
			$address = $context->prefix($path, $address);
		}
		return $address;
	}

	/** A link to a page of the site: the node and the address made for it. */
	public static function page(int $node, string $address): string
	{
		foreach (array_reverse(self::$contexts) as $context) {
			$address = $context->page($node, $address);
		}
		return $address;
	}

	public static function push(SourceContext $context): void
	{
		self::$contexts[] = $context;
	}

	/** Takes the context off again (and whatever was pushed after it). */
	public static function pop(SourceContext $context): void
	{
		$at = array_search($context, self::$contexts, true);
		if ($at !== false) {
			array_splice(self::$contexts, (int) $at);
		}
	}

	/** Is any context active? */
	public static function steered(): bool
	{
		return self::$contexts !== [];
	}

	private static function file(string $path, string $address): string
	{
		foreach (array_reverse(self::$contexts) as $context) {
			$address = $context->file($path, $address);
		}
		return $address;
	}

	private static function clean(string $path): string
	{
		return ltrim(str_replace('\\', '/', $path), '/');
	}
}
