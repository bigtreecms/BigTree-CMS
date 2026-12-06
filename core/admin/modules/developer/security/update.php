<?php
	$admin->verifyCSRFToken();

	BigTree::globalizePOSTVars();

	// Reject IP rules that can't be parsed -- a bad allow rule could lock everyone out and a bad ban rule bans no one
	$ip_errors = [];

	foreach (["allowed_ips" => $allowed_ips ?? "", "banned_ips" => $banned_ips ?? ""] as $field => $rules) {
		$invalid = BigTree\IP::invalidRules($rules);

		if (count($invalid)) {
			$ip_errors[$field] = "Invalid entries: ".implode(", ", $invalid);
		}
	}

	// Don't let a developer save an allowed list that locks themselves out
	$allowed_rules = BigTree\IP::splitRules($allowed_ips ?? "");

	if (empty($ip_errors["allowed_ips"]) && count($allowed_rules) && !BigTree\IP::matchesAny(BigTree::remoteIP(), $allowed_rules)) {
		$ip_errors["allowed_ips"] = "Your current IP address (".BigTree::remoteIP().") isn't in this list, so saving it would lock you out.";
	}

	if (count($ip_errors)) {
		$_SESSION["bigtree_admin"]["security_policy_errors"] = $ip_errors;
		// Keep everything that was entered so the form can be redrawn as submitted
		$_SESSION["bigtree_admin"]["security_policy_saved"] = $_POST;

		$admin->growl("Security", "Invalid IP Rules", "error");
		BigTree::redirect(DEVELOPER_ROOT."security/");
	}

	// Store one rule per line with blank lines removed
	$allowed_ips = implode("\n", BigTree\IP::splitRules($allowed_ips ?? ""));
	$banned_ips = implode("\n", BigTree\IP::splitRules($banned_ips ?? ""));

	$admin->updateInternalSettingValue("bigtree-internal-security-policy", array(
		"user_fails" => array(
			"count" => $user_fails["count"] ? intval($user_fails["count"]) : "",
			"time" => $user_fails["time"] ? intval($user_fails["time"]) : "",
			"ban" => $user_fails["ban"] ? intval($user_fails["ban"]) : ""
		),
		"ip_fails" => array(
			"count" => $ip_fails["count"] ? intval($ip_fails["count"]) : "",
			"time" => $ip_fails["time"] ? intval($ip_fails["time"]) : "",
			"ban" => $ip_fails["ban"] ? intval($ip_fails["ban"]) : ""
		),
		"password" => array(
			"invitations" => $password["invitations"] ? "on" : "",
			"length" => $password["length"] ? intval($password["length"]) : "",
			"mixedcase" => $password["mixedcase"] ? "on" : "",
			"numbers" => $password["numbers"] ? "on" : "",
			"nonalphanumeric" => $password["nonalphanumeric"] ? "on" : ""
		),
		"suspect_geo_check" => $suspect_geo_check ? "on" : "",
		"include_daily_bans" => $include_daily_bans ? "on" : "",
		"allowed_ips" => $allowed_ips,
		"banned_ips" => $banned_ips,
		"remember_disabled" => $remember_disabled ? "on" : "",
		"two_factor" => $two_factor,
		"logout_all" => $logout_all ? "on" : ""
	));
	
	$admin->growl("Security","Updated Policy");
	BigTree::redirect(DEVELOPER_ROOT);
