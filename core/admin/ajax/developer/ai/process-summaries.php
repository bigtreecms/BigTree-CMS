<?php
	// Generates a batch of queued AI change summaries per request (sent to the AI service in parallel) so the browser can show progress
	$admin->verifyCSRFToken();

	// Two rounds of parallel requests; allow time for a slow round
	set_time_limit(300);

	$before = BigTreeAdmin::getPageChangeSummaryQueueCount();
	$generated = BigTreeAdmin::processPageChangeSummaryQueue(16);
	$remaining = BigTreeAdmin::getPageChangeSummaryQueueCount();
	$error = BigTreeAdmin::$ChangeSummaryError;

	// The queue didn't shrink and nothing was reported, so it's stuck
	if (!$error && $remaining && $remaining >= $before) {
		$error = "No summaries could be generated.";
	}

	echo BigTree::json([
		"generated" => $generated,
		"remaining" => $remaining,
		"error" => $error ?: false
	]);
