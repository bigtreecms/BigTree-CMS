<?php
	$ai_service = new BigTreeAIService;

	if (!$ai_service->isConfigured()) {
		BigTree::redirect(DEVELOPER_ROOT."ai/");
	}

	$page_count = count(BigTreeAdmin::getPageChangeSummaryBackfillPages());
	$revision_count = intval(SQL::fetchSingle("SELECT COUNT(*) FROM bigtree_page_revisions"));
	$service_name = BigTreeAIService::$Services[$ai_service->Service];
	$counts = BigTreeAdmin::getPageChangeSummaryCounts();
?>
<div class="container">
	<summary>
		<h2>Regenerate Change Summaries</h2>
	</summary>
	<section>
		<p>Your pages have <strong><?=number_format($revision_count)?></strong> revisions across <strong><?=number_format($page_count)?></strong> pages.
			<?=number_format($counts["ai"])?> change summaries have been written by AI and <?=number_format($counts["queued"])?> are waiting for AI.
			The rest were written without AI, for example "Jane Doe updated Page Title and Header."</p>
		<?php if ($counts["queued"]) { ?>
		<p>Would you like <?=$service_name?> (<?=htmlspecialchars($ai_service->getModel())?>) to write the <?=number_format($counts["queued"])?> waiting summaries now? This sends one request per summary to <?=$service_name?>, including the content of each revision.</p>
		<?php } else { ?>
		<p>Would you like <?=$service_name?> (<?=htmlspecialchars($ai_service->getModel())?>) to rewrite them with descriptions of what changed? Summaries already written by AI are kept. This sends up to <?=number_format($revision_count + $page_count - $counts["ai"])?> requests to <?=$service_name?>, including the content of each revision.</p>
		<?php } ?>
		<p>Summaries are generated while this page is open. If you leave, the rest are generated in the background each time cron runs.</p>
		<p class="regenerate_status" style="display: none;"></p>
	</section>
	<footer>
		<a class="button blue regenerate_start" href="#"><?=$counts["queued"] ? "Resume" : "Regenerate Summaries"?></a>
		<a class="button regenerate_skip" href="<?=DEVELOPER_ROOT?>">Not Now</a>
	</footer>
</div>
<script>
	(function() {
		var root = "<?=ADMIN_ROOT?>ajax/developer/ai/";
		var status = $(".regenerate_status");
		// Resuming an existing queue skips the preparation step, so finished summaries aren't rebuilt
		var total = <?=intval($counts["queued"])?>;
		var running = false;

		function showStatus(html) {
			status.html(html).show();
		}

		function fail(message) {
			running = false;
			showStatus('<span class="error_message">' + $("<span>").text(message).html() + '</span>');
			$(".regenerate_start").text("Try Again").show();
		}

		function queueBatch(batch) {
			$.secureAjax(root + "queue-summaries/", { type: "POST", dataType: "json", data: { batch: batch } }).done(function(json) {
				if (json.complete) {
					total = json.queued;

					if (total === 0) {
						running = false;
						showStatus("There are no changes to summarize.");
						$(".regenerate_skip").text("Done");
					} else {
						processBatch();
					}
				} else {
					showStatus("Preparing revisions… (" + json.batch + " of " + json.batches + ")");
					queueBatch(batch + 1);
				}
			}).fail(function() {
				fail("An error occurred while preparing revisions. Please try again.");
			});
		}

		function processBatch() {
			$.secureAjax(root + "process-summaries/", { type: "POST", dataType: "json" }).done(function(json) {
				var done = Math.max(total - json.remaining, 0);

				if (json.busy) {
					showStatus("Summaries are being generated in the background… " + done + " of " + total + " complete.");
					setTimeout(processBatch, 10000);
				} else if (json.error) {
					fail("Stopped after " + done + " of " + total + " summaries: " + json.error + " The rest will be retried when cron runs.");
				} else if (json.remaining > 0) {
					showStatus("Generating summaries… " + done + " of " + total + " complete.");
					processBatch();
				} else {
					running = false;
					showStatus("<strong>Finished.</strong> Generated " + total + " change summaries.");
					$(".regenerate_skip").text("Done");
				}
			}).fail(function() {
				fail("An error occurred while generating summaries (most likely a timeout). Please try again.");
			});
		}

		$(".regenerate_start").click(function(ev) {
			ev.preventDefault();

			if (running) {
				return;
			}

			running = true;
			$(this).hide();
			showStatus("Preparing revisions…");

			// After a failure, pick up the remaining queue instead of starting over
			if (total) {
				processBatch();
			} else {
				queueBatch(1);
			}
		});
	})();
</script>
