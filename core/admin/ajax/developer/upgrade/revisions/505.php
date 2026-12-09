<?php
	// BigTree 4.7 -- page change summaries (batched for AJAX upgrades)
	$batch_size = 25;

	// First request: add the columns and work out how many batches of pages there are
	if (empty($_GET["page"])) {
		// change_summary describes the update that produced each copy of a page; change_summary_queue holds updates waiting for AI summaries
		if (!SQL::fetchSingle("SHOW COLUMNS FROM `bigtree_pages` LIKE 'change_summary'")) {
			SQL::query("ALTER TABLE `bigtree_pages` ADD COLUMN `change_summary` TEXT NULL AFTER `last_edited_by`, ADD COLUMN `change_summary_queue` LONGTEXT NULL AFTER `change_summary`");
		}

		if (!SQL::fetchSingle("SHOW COLUMNS FROM `bigtree_page_revisions` LIKE 'change_summary'")) {
			SQL::query("ALTER TABLE `bigtree_page_revisions` ADD COLUMN `change_summary` TEXT NULL AFTER `has_deleted_resources`, ADD COLUMN `change_summary_queue` LONGTEXT NULL AFTER `change_summary`");
		}

		// change_summary_source records which AI service and model wrote a summary (empty for simple summaries)
		foreach (["bigtree_pages", "bigtree_page_revisions"] as $table) {
			if (!SQL::fetchSingle("SHOW COLUMNS FROM `$table` LIKE 'change_summary_source'")) {
				SQL::query("ALTER TABLE `$table` ADD COLUMN `change_summary_source` VARCHAR(255) NULL AFTER `change_summary_queue`");
			}
		}

		$total_pages = (int) ceil(count(BigTreeAdmin::getPageChangeSummaryBackfillPages()) / $batch_size);

		if ($total_pages === 0) {
			$admin->updateInternalSettingValue("bigtree-internal-revision", 505);

			echo BigTree::json([
				"complete" => true,
				"response" => "Upgrading to BigTree 4.6 (page change summaries)"
			]);
		} else {
			echo BigTree::json([
				"complete" => false,
				"response" => "Writing change summaries for existing page revisions...",
				"pages" => $total_pages
			]);
		}

		die();
	}

	// Following requests: write simple (non-AI) summaries for one batch of pages
	$page = intval($_GET["page"]);
	$total_pages = intval($_GET["total_pages"]);
	$pages = array_slice(BigTreeAdmin::getPageChangeSummaryBackfillPages(), ($page - 1) * $batch_size, $batch_size);

	BigTreeAdmin::backfillPageChangeSummaries($pages);

	if ($page < $total_pages) {
		echo BigTree::json([
			"complete" => false,
			"response" => "Writing change summaries for existing page revisions: batch $page of $total_pages complete."
		]);
	} else {
		$admin->updateInternalSettingValue("bigtree-internal-revision", 505);

		echo BigTree::json([
			"complete" => true,
			"response" => "Upgrading to BigTree 4.6 (page change summaries)"
		]);
	}
