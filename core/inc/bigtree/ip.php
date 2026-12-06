<?php
	namespace BigTree;

	/**
	 * IPv4 / IPv6 address helpers.
	 *
	 * Addresses are handled in packed binary form (inet_pton output): 4 bytes for IPv4,
	 * 16 bytes for IPv6. Two packed addresses of the same family compare correctly with
	 * strcmp because they are fixed-length and big-endian, which is what range checks use.
	 *
	 * IPv4-mapped IPv6 addresses (::ffff:192.0.2.1) are always normalized to plain IPv4 so
	 * one client can't appear as two different addresses.
	 */
	class IP {

		/**
		 * Packs a printable IP address into binary form.
		 * @param string|null $ip An IPv4 or IPv6 address
		 * @return string|null 4 or 16 byte binary string, or null if the address is invalid
		 */
		public static function toBinary(?string $ip): ?string {
			$ip = trim((string) $ip);

			// Strip brackets ([2001:db8::1]) and IPv6 zone IDs (fe80::1%eth0)
			if (str_starts_with($ip, "[") && str_ends_with($ip, "]")) {
				$ip = substr($ip, 1, -1);
			}

			if (($zone = strpos($ip, "%")) !== false) {
				$ip = substr($ip, 0, $zone);
			}

			if ($ip === "" || !filter_var($ip, FILTER_VALIDATE_IP)) {
				return null;
			}

			$binary = inet_pton($ip);

			if ($binary === false) {
				return null;
			}

			// IPv4-mapped IPv6 -> IPv4
			if (strlen($binary) === 16 && str_starts_with($binary, str_repeat("\0", 10)."\xff\xff")) {
				$binary = substr($binary, 12);
			}

			return $binary;
		}

		/**
		 * Unpacks a binary address into printable form.
		 * @param string|null $binary 4 or 16 byte binary string
		 * @return string|null
		 */
		public static function toString(?string $binary): ?string {
			if ($binary === null || !in_array(strlen($binary), [4, 16], true)) {
				return null;
			}

			$ip = inet_ntop($binary);

			return $ip === false ? null : $ip;
		}

		/**
		 * Returns the key used to count failed logins and apply temporary bans for an address.
		 * IPv4 addresses are used as-is. IPv6 addresses are reduced to their /64 network, since
		 * a single client normally controls at least a /64 and can rotate through it freely.
		 * @param string|null $ip A printable IP address
		 * @return string|null Binary key, or null if the address is invalid
		 */
		public static function banKey(?string $ip): ?string {
			$binary = static::toBinary($ip);

			if ($binary === null) {
				return null;
			}

			if (strlen($binary) === 16) {
				return static::applyMask($binary, 64)[0];
			}

			return $binary;
		}

		/**
		 * Parses one security policy rule into an inclusive binary range.
		 * Accepted formats:
		 *   192.0.2.10                      single address
		 *   192.0.2.0/24, 2001:db8::/48     CIDR block
		 *   192.0.2.1, 192.0.2.128          start and end address (legacy format)
		 * @param string $rule
		 * @return array|null [start, end] binary strings of the same length, or null if invalid
		 */
		public static function parseRule(string $rule): ?array {
			$rule = trim($rule);

			if ($rule === "") {
				return null;
			}

			// Start, end range
			if (str_contains($rule, ",")) {
				$parts = explode(",", $rule);

				if (count($parts) !== 2) {
					return null;
				}

				$start = static::toBinary($parts[0]);
				$end = static::toBinary($parts[1]);

				if ($start === null || $end === null || strlen($start) !== strlen($end)) {
					return null;
				}

				// Allow ranges entered backwards
				return strcmp($start, $end) <= 0 ? [$start, $end] : [$end, $start];
			}

			// CIDR block
			if (str_contains($rule, "/")) {
				[$address, $prefix] = explode("/", $rule, 2);
				$prefix = trim($prefix);
				$binary = static::toBinary($address);

				if ($binary === null || !ctype_digit($prefix)) {
					return null;
				}

				$prefix = intval($prefix);

				// An IPv4-mapped CIDR (::ffff:10.0.0.0/104) is normalized to IPv4 above, so shift its prefix too
				if (strlen($binary) === 4 && str_contains($address, ":")) {
					$prefix -= 96;
				}

				if ($prefix < 0 || $prefix > strlen($binary) * 8) {
					return null;
				}

				return static::applyMask($binary, $prefix);
			}

			// Single address
			$binary = static::toBinary($rule);

			return $binary === null ? null : [$binary, $binary];
		}

		/**
		 * Checks whether an address falls inside a rule (see parseRule for the formats).
		 * Invalid addresses and invalid rules never match.
		 * @param string|null $ip A printable IP address
		 * @param string $rule
		 * @return bool
		 */
		public static function matches(?string $ip, string $rule): bool {
			$binary = static::toBinary($ip);
			$range = static::parseRule($rule);

			if ($binary === null || $range === null || strlen($binary) !== strlen($range[0])) {
				return false;
			}

			return strcmp($binary, $range[0]) >= 0 && strcmp($binary, $range[1]) <= 0;
		}

		/**
		 * Checks whether an address matches any rule in a newline-separated list (or array).
		 * Blank lines are ignored.
		 * @param string|null $ip A printable IP address
		 * @param string|array $rules
		 * @return bool
		 */
		public static function matchesAny(?string $ip, $rules): bool {
			foreach (static::splitRules($rules) as $rule) {
				if (static::matches($ip, $rule)) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Returns the non-blank rules in a list that can't be parsed.
		 * @param string|array $rules Newline-separated rules or an array of rules
		 * @return array
		 */
		public static function invalidRules($rules): array {
			$invalid = [];

			foreach (static::splitRules($rules) as $rule) {
				if (static::parseRule($rule) === null) {
					$invalid[] = $rule;
				}
			}

			return $invalid;
		}

		/**
		 * Splits a rule list into trimmed, non-blank rules.
		 * @param string|array|null $rules
		 * @return array
		 */
		public static function splitRules($rules): array {
			if (!is_array($rules)) {
				$rules = preg_split('/\r\n|\r|\n/', (string) $rules);
			}

			return array_values(array_filter(array_map("trim", $rules), fn($rule) => $rule !== ""));
		}

		/**
		 * Works out the client's address for a request.
		 *
		 * REMOTE_ADDR is used unless it belongs to a trusted proxy, because any client can send forwarding
		 * headers. When it is trusted, the configured header is read:
		 *   X-Forwarded-For / Forwarded: walked right to left, skipping trusted proxies; the first address
		 *     that isn't a trusted proxy is the client (entries further left were written by the client and
		 *     can't be trusted). If every entry is a trusted proxy, the left-most is used.
		 *   Any other header (CF-Connecting-IP, X-Real-IP, True-Client-IP...): taken as a single address.
		 * If the header is missing or unusable, REMOTE_ADDR is returned.
		 *
		 * @param array $server The $_SERVER array
		 * @param string|array $trusted_proxies Rules for trusted proxy addresses (see parseRule)
		 * @param string $header The header the trusted proxies set
		 * @return string|null Normalized printable address, or REMOTE_ADDR as-is if it can't be parsed
		 */
		public static function clientAddress(array $server, $trusted_proxies = [], string $header = "X-Forwarded-For"): ?string {
			$remote = isset($server["REMOTE_ADDR"]) ? trim((string) $server["REMOTE_ADDR"]) : "";

			if ($remote === "") {
				return null;
			}

			$normalized_remote = static::normalize($remote) ?? $remote;
			$proxies = static::splitRules($trusted_proxies);

			if (!count($proxies) || !static::matchesAny($remote, $proxies)) {
				return $normalized_remote;
			}

			$header = trim($header) ?: "X-Forwarded-For";
			$key = "HTTP_".strtoupper(str_replace("-", "_", $header));
			$value = trim((string) ($server[$key] ?? ""));

			if ($value === "") {
				return $normalized_remote;
			}

			$lower = strtolower($header);

			if ($lower !== "x-forwarded-for" && $lower !== "forwarded") {
				return static::normalize(static::stripPort($value)) ?? $normalized_remote;
			}

			$chain = ($lower === "forwarded") ? static::parseForwarded($value) : explode(",", $value);
			$client = $normalized_remote;

			// Walk back from the hop closest to us
			for ($i = count($chain) - 1; $i >= 0; $i--) {
				$address = static::normalize(static::stripPort($chain[$i]));

				// A junk entry ends the chain: keep the last good hop rather than trusting anything left of it
				if ($address === null) {
					break;
				}

				$client = $address;

				if (!static::matchesAny($address, $proxies)) {
					break;
				}
			}

			return $client;
		}

		/**
		 * Pre-4.6 client address detection, kept for installs that haven't configured trusted_proxies.
		 * Trusts forwarding headers from any client, so the result can be spoofed.
		 *
		 * Headers are checked in the historical order; the first one holding a valid address wins. For lists
		 * (X-Forwarded-For etc.) the left-most valid entry is used, as the old code intended -- it used to
		 * return the raw header, which broke as soon as a list had more than one entry.
		 *
		 * @param array $server The $_SERVER array
		 * @return string|null Normalized printable address, or REMOTE_ADDR as-is if nothing can be parsed
		 */
		public static function legacyClientAddress(array $server): ?string {
			foreach (static::LEGACY_HEADERS as $key) {
				$value = trim((string) ($server[$key] ?? ""));

				if ($value === "") {
					continue;
				}

				$entries = ($key === "HTTP_FORWARDED") ? static::parseForwarded($value) : explode(",", $value);

				foreach ($entries as $entry) {
					$address = static::normalize(static::stripPort($entry));

					if ($address !== null) {
						return $address;
					}
				}
			}

			$remote = trim((string) ($server["REMOTE_ADDR"] ?? ""));

			if ($remote === "") {
				return null;
			}

			return static::normalize($remote) ?? $remote;
		}

		/**
		 * The forwarding headers legacy detection trusts, in the order it checks them.
		 */
		public const LEGACY_HEADERS = [
			"HTTP_CLIENT_IP",
			"HTTP_X_FORWARDED_FOR",
			"HTTP_X_FORWARDED",
			"HTTP_FORWARDED_FOR",
			"HTTP_FORWARDED",
			"HTTP_X_CLUSTER_CLIENT_IP",
			"HTTP_CF_CONNECTING_IP",
		];

		/**
		 * Normalizes a printable address (e.g. ::ffff:1.2.3.4 -> 1.2.3.4, 2001:0db8::0001 -> 2001:db8::1).
		 * @param string|null $ip
		 * @return string|null
		 */
		public static function normalize(?string $ip): ?string {
			return static::toString(static::toBinary($ip));
		}

		/**
		 * Strips a port and quotes from an address as it appears in a forwarding header:
		 * "1.2.3.4:8080", "[2001:db8::1]:443", "\"[2001:db8::1]\"".
		 * @param string $value
		 * @return string
		 */
		protected static function stripPort(string $value): string {
			$value = trim(trim($value), "\"");

			if (preg_match('/^\[([^\]]+)\](:\d+)?$/', $value, $match)) {
				return $match[1];
			}

			if (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $value, $match)) {
				return $match[1];
			}

			return $value;
		}

		/**
		 * Extracts the for= values from an RFC 7239 Forwarded header, in order.
		 * Hops without a for= parameter are returned as empty strings so they still break the chain.
		 * @param string $value
		 * @return array
		 */
		protected static function parseForwarded(string $value): array {
			$addresses = [];

			foreach (explode(",", $value) as $element) {
				$for = "";

				foreach (explode(";", $element) as $pair) {
					$parts = explode("=", $pair, 2);

					if (count($parts) === 2 && strtolower(trim($parts[0])) === "for") {
						$for = trim($parts[1]);
					}
				}

				$addresses[] = $for;
			}

			return $addresses;
		}

		/**
		 * Returns the first and last address of the network a binary address belongs to.
		 * @param string $binary
		 * @param int $prefix
		 * @return array [start, end]
		 */
		protected static function applyMask(string $binary, int $prefix): array {
			$start = "";
			$end = "";

			for ($i = 0; $i < strlen($binary); $i++) {
				$bits = max(0, min(8, $prefix - $i * 8));
				$mask = (0xff << (8 - $bits)) & 0xff;
				$byte = ord($binary[$i]);
				$start .= chr($byte & $mask);
				$end .= chr(($byte & $mask) | (~$mask & 0xff));
			}

			return [$start, $end];
		}

	}
