<?php
	/*
		Class: BigTreeSessionHandler
			A session handler for storing BigTree sessions in the database.

			The handler does not lock a session while a request runs, so overlapping requests for the same session
			each work on the copy they read. To keep a request that did not change the session from overwriting
			changes another request saved in the meantime, it implements updateTimestamp(): with session.lazy_write
			on (PHP's default), PHP calls it instead of write() when the data is unchanged, and it only refreshes
			last_accessed. Two overlapping requests that both change the session still overwrite each other.
	*/

	class BigTreeSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface {

		private static $BotAgents = [
			'Googlebot',
			'Bingbot',
			'Slurp',
			'DuckDuckBot',
			'YandexBot',
			'Baiduspider',
			'Sogou',
			'Exabot',
			'Facebot',
			'MJ12bot',
			'AhrefsBot',
			'SemrushBot',
			'DotBot',
			'BLEXBot',
			'archive.org_bot',
			'Gigabot',
			'Blexbot',
			'Cliqzbot',
			'Embedly',
			'W3C_Validator',
			'Amazon-Route53-Health-Check-Service',
			'ELB-HealthChecker',
			'Chrome Privacy Preserving Prefetch Proxy',
		];
		private static $Started = false;
		private static $Timeout = 3600;
		// The ID whose row read() found. session_regenerate_id() reads a new ID mid-request, so existence is tracked per ID.
		private $ExistingID = null;

		// These aren't needed as the SQL class handles the connection
		public function open($save_path, $session_name): bool {
			return true;
		}

		public function close(): bool {
			return true;
		}

		public function read($session_id): string {
			$session = SQL::fetch("SELECT * FROM bigtree_sessions WHERE id = ?", $session_id);

			if (!$session) {
				$this->ExistingID = null;

				return "";
			}

			$this->ExistingID = $session_id;

			// Invalidate a session that is too old's data
			if ($session["last_accessed"] < time() - self::$Timeout) {
				SQL::update("bigtree_sessions", $session_id, ["data" => "", "last_accessed" => time()]);

				return "";
			} else {
				SQL::update("bigtree_sessions", $session_id, ["last_accessed" => time()]);

				return $session["data"] ?? "";
			}
		}

		public function write($session_id, $session_data): bool {
			// A row read() didn't find may exist by now: BigTree renames the old row to the new ID after session_regenerate_id()
			if ($session_id !== $this->ExistingID && !SQL::exists("bigtree_sessions", $session_id)) {
				SQL::query("INSERT INTO bigtree_sessions (`id`, `last_accessed`, `data`, `ip_address`, `user_agent`) VALUES (?, ?, ?, ?, ?)", $session_id, time(), $session_data, BigTree::remoteIP(), $_SERVER["HTTP_USER_AGENT"] ?? "");
				$this->ExistingID = $session_id;
			} else {
				SQL::update("bigtree_sessions", $session_id, ["last_accessed" => time(), "data" => $session_data]);
			}

			return true;
		}

		// Called instead of write() when the request left the session data unchanged
		public function updateTimestamp($session_id, $session_data): bool {
			// A session whose row this request didn't read is saved by write(), which creates the row if needed
			if ($session_id !== $this->ExistingID) {
				return $this->write($session_id, $session_data);
			}

			// Don't write the data back -- another request may have changed it since this one read it
			SQL::update("bigtree_sessions", $session_id, ["last_accessed" => time()]);

			return true;
		}

		// Only called when session.use_strict_mode is on: accept IDs that have a session row
		public function validateId($session_id): bool {
			return (bool) SQL::exists("bigtree_sessions", $session_id);
		}

		public function destroy($session_id): bool {
			return SQL::delete("bigtree_sessions", $session_id);
		}

		public function gc($maxlifetime): int {
			// Return the number of deleted sessions, or 0 on error
			$affected = SQL::query("DELETE FROM bigtree_sessions WHERE last_accessed < ?", time() - $maxlifetime)->rows();

			return $affected !== null ? (int) $affected : 0;
		}

		static function start() {
			global $bigtree;

			if (static::$Started || session_status() === PHP_SESSION_ACTIVE) {
				return;
			}

			static::$Started = true;

			if (!empty($bigtree["config"]["session_lifetime"])) {
				static::$Timeout = intval($bigtree["config"]["session_lifetime"]);
			}

			if (!empty($bigtree["config"]["session_handler"]) && $bigtree["config"]["session_handler"] == "db") {
				// Ignore bot user agents from creating session spam
				foreach (static::$BotAgents as $agent) {
					if (stripos($_SERVER["HTTP_USER_AGENT"], $agent) !== false) {
						return;
					}
				}

				$handler = new BigTreeSessionHandler();
				session_set_save_handler($handler, true);
			}

			session_set_cookie_params([
				"lifetime" => 0,
				"path" => str_replace(DOMAIN, "", WWW_ROOT),
				"secure" => !empty($bigtree["config"]["ssl_only_session_cookie"]),
				"httponly" => true,
				"samesite" => !empty($bigtree["config"]["ssl_only_session_cookie"]) ? "None" : "Lax",
			]);

			// lazy_write makes PHP call updateTimestamp() rather than write() for unchanged sessions
			session_start(array("gc_maxlifetime" => static::$Timeout, "lazy_write" => true));
		}

	}
