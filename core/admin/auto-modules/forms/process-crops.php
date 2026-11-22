<?php
	/**
	 * @global BigTreeCMS $cms
	 */
	
	if (empty($_SESSION["bigtree_admin"]["form_data"])) {
		BigTree::redirect($_SESSION["bigtree_admin"]["cropper_previous_page"]);
	}
	
	if (!empty($_POST["front_end_editor"])) {
		$bigtree["layout"] = "front-end";
	}
	
	$crops = $cms->cacheGet("org.bigtreecms.crops", $_POST["crop_key"]);
	$count = count($crops);
	
	// finish-crops/ cleans up the temporary source images; any other return page needs us to clean up first
	$needs_cleanup = !empty($_POST["return_page"]);
	$return_link = $needs_cleanup ? $_POST["return_page"] : $bigtree["form_root"]."finish-crops/";
?>
<div class="container">
	<header>
		<h2 class="cropper"><span>Processing Crops</span> <span class="count current">1</span> <span>of</span> <span class="count total"><?=$count?></span><div class="button_loader"></div></h2>
	</header>
	
	<section>
		<p>Please wait while all of your image crops are completed.</p>
	</section>
</div>

<script>
	(function() {
		var AllowedThreads = 3;
		var Counter = $(".container .current");
		var Completed = 0;
		var CropKey = <?=json_encode((string) $_POST["crop_key"])?>;
		var NeedsCleanup = <?=json_encode($needs_cleanup)?>;
		var ReturnLink = <?=json_encode($return_link)?>;
		var POST = <?=json_encode($_POST)?>;
		var Requested = 0;
		var Total = <?=$count?>;

		for (var index = 0; index < AllowedThreads; index++) {
			if (index < Total) {
				makeCropRequest(index);
			}
		}

		function makeCropRequest() {
			$.secureAjax("<?=ADMIN_ROOT?>ajax/auto-modules/process-crop/", {
				method: "POST",
				data: {
					crop_key: CropKey,
					index: Requested,
					x: POST.x[Requested],
					y: POST.y[Requested],
					width: POST.width[Requested],
					height: POST.height[Requested],
				}
			}).fail(function() {
				BigTree.growl("Cropping Images", "One of your image crops failed to process.", 5000, "error");
			}).always(function() {
				// Keep going on failure so the page doesn't stall and the temporary images still get cleaned up
				Completed++;
				Counter.html(Completed);

				if (Completed == Total) {
					finish();
				} else if (Requested < Total) {
					makeCropRequest();
				}
			});

			Requested++;
		}

		function finish() {
			window.onbeforeunload = null;

			if (NeedsCleanup) {
				$.secureAjax("<?=ADMIN_ROOT?>ajax/auto-modules/clean-crops/", {
					method: "POST",
					data: { crop_key: CropKey }
				}).always(function() {
					document.location.href = ReturnLink;
				});
			} else {
				document.location.href = ReturnLink;
			}
		}

		window.onbeforeunload = function(ev) {
			BigTree.growl("Cropping Images", "Please wait until all your images are finished cropping before leaving this page.", 5000, "error");
			return false;
		};
	})();
</script>