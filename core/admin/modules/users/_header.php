<?php
	/**
	 * @global BigTreeAdmin $admin
	 * @global array $bigtree
	 * @global string $inc
	 */

	// Decide based on the file the router resolved rather than the raw URL segments. The router treats
	// extra segments as commands, so URLs like /users/create/password/ or /users//update/ still load
	// create.php / update.php and must not be able to skip the administrator check.
	// Only the profile section (a user editing their own account) is open to non-administrators.
	$users_resolved_file = isset($inc) && is_string($inc) ? preg_replace("#/+#", "/", str_replace("\\", "/", $inc)) : "";

	if ($users_resolved_file === "" || strpos($users_resolved_file, "/admin/modules/users/profile/") === false) {
		$admin->requireLevel(1);
	}

	$policy = array_filter((array)$bigtree["security-policy"]["password"]) ? $bigtree["security-policy"]["password"] : false;
	$policy_text = "";
	
	if (!empty($policy["length"]) || !empty($policy["mixedcase"]) || !empty($policy["numbers"]) || !empty($policy["nonalphanumeric"]))  {
		$policy_text = "<p>Requirements</p><ul>";
		
		if ($policy["length"]) {
			$policy_text .= "<li>Minimum length &mdash; ".$policy["length"]." characters</li>";
		}
		
		if ($policy["mixedcase"]) {
			$policy_text .= "<li>Both upper and lowercase letters</li>";
		}
		
		if ($policy["numbers"]) {
			$policy_text .= "<li>At least one number</li>";
		}
		
		if ($policy["nonalphanumeric"]) {
			$policy_text .= "<li>At least one special character (i.e. $%*)</li>";
		}
		
		$policy_text .= "</ul>";
	}
