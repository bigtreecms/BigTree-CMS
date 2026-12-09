<?php
	// Queues every page change for an AI summary, one batch of pages per request
	$admin->verifyCSRFToken();

	$batch_size = 25;
	$batch = max(1, intval($_POST["batch"] ?? 1));
	$ai_service = new BigTreeAIService;

	if (!$ai_service->isConfigured()) {
		echo BigTree::json(["complete" => true, "queued" => 0]);
		die();
	}

	$pages = BigTreeAdmin::getPageChangeSummaryBackfillPages();
	$batches = (int) ceil(count($pages) / $batch_size);

	BigTreeAdmin::backfillPageChangeSummaries(array_slice($pages, ($batch - 1) * $batch_size, $batch_size), true);

	if ($batch < $batches) {
		echo BigTree::json(["complete" => false, "batch" => $batch, "batches" => $batches]);
	} else {
		echo BigTree::json(["complete" => true, "queued" => BigTreeAdmin::getPageChangeSummaryQueueCount()]);
	}
