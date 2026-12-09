<?php
	$admin->verifyCSRFToken();

	$settings = $cms->getSetting("bigtree-internal-ai-service");

	if (!is_array($settings)) {
		$settings = ["service" => "", "settings" => []];
	}

	// Remember what was configured before so we know whether summaries should be regenerated
	$previous_service = $settings["service"] ?? "";
	$previous_key = $previous_service ? ($settings["settings"][$previous_service."_key"] ?? "") : "";
	$previous_model = $previous_service ? ($settings["settings"][$previous_service."_model"] ?? "") : "";

	$service = $_POST["service"] ?? "";

	if (!isset(BigTreeAIService::$Services[$service])) {
		$service = "";
	}

	if ($service) {
		$settings["settings"][$service."_key"] = trim($_POST[$service."_key"] ?? "");
		$settings["settings"][$service."_model"] = trim($_POST[$service."_model"] ?? "");
	}

	$settings["service"] = $service;

	$admin->updateInternalSettingValue("bigtree-internal-ai-service", $settings, true);

	// Verify the credentials and model work with a tiny request
	if ($service) {
		$ai_service = new BigTreeAIService;
		$response = $ai_service->complete("Reply with the single word OK.", "", 1024);

		if ($response === false) {
			$error = substr(trim(preg_replace('/\s+/', " ", strval($ai_service->Error))), 0, 200);
			$admin->growl("Developer", "AI Service Saved, Test Failed: ".$error, "error");
			BigTree::redirect(DEVELOPER_ROOT."ai/");
		}
	}

	$admin->growl("Developer", "Updated AI Service");

	// A newly working AI setup (new service, key, or model) can rewrite existing change summaries, so ask the user
	$changed = $service && (
		$service != $previous_service ||
		$settings["settings"][$service."_key"] != $previous_key ||
		$settings["settings"][$service."_model"] != $previous_model
	);

	if ($changed && count(BigTreeAdmin::getPageChangeSummaryBackfillPages())) {
		BigTree::redirect(DEVELOPER_ROOT."ai/regenerate/");
	}

	BigTree::redirect(DEVELOPER_ROOT);
