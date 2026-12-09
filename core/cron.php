<?php
	if (!isset($server_root)) {
		$server_root = str_replace("core/cron.php","",strtr(__FILE__, "\\", "/"));
	}

	// A wrapper script may have already bootstrapped BigTree before including this file
	if (!defined("BIGTREE_VERSION")) {
		include $server_root."custom/environment.php";
		include $server_root."custom/settings.php";
		include $server_root."core/bootstrap.php";
	}

	include_once $server_root."core/inc/bigtree/sitemap.php";

	$admin = new BigTreeAdmin;

	// Send out Daily Digests and Content Alerts
	$last_sent = intval($cms->getSetting("bigtree-internal-daily-digest-last-sent"));

	if ((time() - $last_sent) > (24 * 60 * 60)) {
		$admin->emailDailyDigest();
		$admin->updateInternalSettingValue("bigtree-internal-daily-digest-last-sent", time());
	}

	// Everything else here only needs to happen once a day, so cron can be scheduled more often to keep up with AI change summaries
	$daily_last_run = intval($cms->getSetting("bigtree-internal-cron-daily-last-run"));

	if ((time() - $daily_last_run) > (24 * 60 * 60) - 300) {
		$admin->updateInternalSettingValue("bigtree-internal-cron-daily-last-run", time());

		// Update tag reference counts
		$admin->updateTagReferenceCounts();

		// Remove temporary upload images and crop data left behind by abandoned crop screens / failed requests
		$admin->cleanTemporaryFiles();

		// Cache Google Analytics Information
		$analytics = new BigTreeGoogleAnalytics4;

		if (!empty($analytics->Settings["credentials"])) {
			$analytics->cacheInformation();
		}

		// Ping bigtreecms.org with current version stats
		if (empty($bigtree["config"]["disable_ping"])) {
			BigTree::cURL("https://www.bigtreecms.org/ajax/ping/?www_root=".urlencode(WWW_ROOT)."&version=".urlencode(BIGTREE_VERSION));
		}

		// Re-generate sitemap.xml.
		$sitemap = new BigTreeSitemapGenerator;
		$xml = $sitemap->generateSitemap();
		$sitemap->saveFile($xml);

		// If we're using database-based sessions, do a garbage cleanup (as some server setups will have random gc turned off)
		if (!empty($bigtree["config"]["session_handler"]) && $bigtree["config"]["session_handler"] == "db") {
			$session_handler = new BigTreeSessionHandler;
			$session_handler->gc(ini_get("session.gc_maxlifetime"));
		}
	}

	// Tell the admin we've ran cron recently.
	$admin->updateInternalSettingValue("bigtree-internal-cron-last-run", time());

	// Generate AI change summaries last, since a large backlog can take a while (stops after 30 minutes, the rest waits for the next run)
	BigTreeAdmin::runPageChangeSummaryQueue(1800, php_sapi_name() == "cli");
